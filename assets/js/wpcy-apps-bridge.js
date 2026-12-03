/**
 * Host postMessage bridge (spec §3 / §3.1 / §3.1a).
 *
 * Host REST auth stays on this page. The iframe never receives it.
 * Host origin is snapshotted at start and is not re-read from location.
 */

import {
	PROTOCOL,
	RESIZE_MAX_PX,
	IFRAME_REFERRERPOLICY,
	ERR_ORIGIN_MISMATCH,
	ERR_HOST_TIMEOUT,
	ERR_FORBIDDEN,
	TYPE_PERMISSIONS,
	WRITE_TYPES,
	HOST_TYPES,
	OPEN_TYPES,
	MESSAGE_TYPES,
	snapshotHostOrigin,
	sessionTokenValid,
	originFromEntryUrl,
	envelopeValid,
	clampHeight,
	permissionFor,
	isWriteType,
	restFor,
	makeEnvelope,
} from './wpcy-apps-bridge-helpers.js';

export {
	PROTOCOL,
	RESIZE_MAX_PX,
	IFRAME_REFERRERPOLICY,
	ERR_ORIGIN_MISMATCH,
	ERR_HOST_TIMEOUT,
	ERR_FORBIDDEN,
	TYPE_PERMISSIONS,
	WRITE_TYPES,
	HOST_TYPES,
	OPEN_TYPES,
	MESSAGE_TYPES,
	snapshotHostOrigin,
	sessionTokenValid,
	originFromEntryUrl,
	envelopeValid,
	clampHeight,
	permissionFor,
	isWriteType,
	restFor,
	makeEnvelope,
};

export const HOST_TIMEOUT_MS = 10000;
export const RESIZE_DEBOUNCE_MS = 200;
export const IFRAME_SANDBOX = 'allow-scripts allow-forms';
export const ERR_SESSION_INVALID = 'wpcy_apps_session_invalid';

/**
 * Whether an inbound event.origin may be treated as the tool page.
 *
 * Unique-origin sandbox serializes as the string "null".
 * Parent vs child is decided by event.source (classify source_is_iframe),
 * not by origin, because a same-origin tool page shares the host origin
 * and a sandboxed tool page reports "null".
 *
 * @param {string} origin      event.origin
 * @param {string} entryOrigin Origin of manifest.entry_url
 * @return {boolean} True when origin is the entry origin or opaque "null".
 */
export function originAllowed( origin, entryOrigin ) {
	if ( origin && origin === entryOrigin ) {
		return true;
	}
	return origin === 'null';
}

/**
 * 32-byte random token, base64url without padding (spec §3.1).
 *
 * @return {string} Session token.
 */
export function createSessionToken() {
	const bytes = new Uint8Array( 32 );
	crypto.getRandomValues( bytes );
	let binary = '';
	for ( let i = 0; i < bytes.length; i++ ) {
		binary += String.fromCharCode( bytes[ i ] );
	}
	return btoa( binary )
		.replace( /\+/g, '-' )
		.replace( /\//g, '_' )
		.replace( /=+$/g, '' );
}

/**
 * Host decision for one inbound event. Does not fetch and does not post.
 *
 * @param {Object} event Inbound event description.
 * @return {Object} Host decision.
 */
export function classify( event ) {
	const data = event && event.data;
	if ( ! envelopeValid( data ) ) {
		return { action: 'discard' };
	}
	if ( event.source_is_parent ) {
		return { action: 'discard' };
	}
	if ( ! event.source_is_iframe ) {
		return { action: 'discard' };
	}

	const type = data.type;
	const requestId =
		typeof data.request_id === 'string' ? data.request_id : '';
	const payload =
		data.payload && typeof data.payload === 'object' ? data.payload : {};
	const origin = event.origin || '';
	const entryOrigin = event.entry_origin || '';

	if ( ! originAllowed( origin, entryOrigin ) ) {
		if ( requestId ) {
			return {
				action: 'error',
				code: ERR_ORIGIN_MISMATCH,
				request_id: requestId,
			};
		}
		return { action: 'discard' };
	}

	if ( ! event.ready && type !== 'ready' ) {
		return { action: 'discard' };
	}

	if ( type === 'ready' ) {
		if ( event.ready ) {
			return { action: 'discard' };
		}
		return { action: 'init' };
	}

	const sessionToken =
		typeof data.session_token === 'string' ? data.session_token : '';
	const expectedToken =
		typeof event.expected_session_token === 'string'
			? event.expected_session_token
			: '';

	if ( ! sessionTokenValid( sessionToken, expectedToken ) ) {
		if ( requestId ) {
			return {
				action: 'error',
				code: ERR_SESSION_INVALID,
				request_id: requestId,
			};
		}
		return { action: 'discard' };
	}

	if ( type === 'resize' ) {
		return {
			action: 'resize',
			height: clampHeight( payload.height ),
		};
	}

	const permission = permissionFor( type );
	const permissions = Array.isArray( event.permissions )
		? event.permissions
		: [];
	if ( permission && permissions.indexOf( permission ) === -1 ) {
		return {
			action: 'error',
			code: ERR_FORBIDDEN,
			request_id: requestId,
			type,
		};
	}

	const rest = restFor( type, event.app_id || '', payload );
	if ( ! rest ) {
		return { action: 'discard' };
	}

	return {
		action: 'rest',
		type,
		request_id: requestId,
		rest,
		retry: false,
		timeout_ms: HOST_TIMEOUT_MS,
		write: isWriteType( type ),
	};
}

/**
 * Attach a host bridge to one sandbox iframe.
 *
 * @param {Object}            options                 Options.
 * @param {HTMLIFrameElement} options.iframe          Sandbox iframe.
 * @param {Object}            options.manifest        Verified manifest.
 * @param {string}            options.hostOrigin      Snapshotted origin.
 * @param {string}            [options.locale]        Host locale.
 * @param {string}            [options.pluginVersion] Plugin version.
 * @param {Object}            [options.context]       Site context summary.
 * @param {Function}          options.restFetch       apiFetch-compatible.
 * @param {Function}          [options.onResize]      Height callback.
 * @param {Function}          [options.onGo]          Go URL callback.
 * @param {Function}          [options.openUrl]       window.open stand-in.
 * @param {Window}            [options.listenOn]      Message target.
 * @return {{destroy: Function, post: Function, isReady: Function}} Handle.
 */
export function attachBridge( options ) {
	const iframe = options.iframe;
	const manifest = options.manifest || {};
	const hostOrigin = options.hostOrigin;
	const entryOrigin = originFromEntryUrl( manifest.entry_url || '' );
	const permissions = Array.isArray( manifest.permissions )
		? manifest.permissions
		: [];
	const appId = typeof manifest.id === 'string' ? manifest.id : '';
	const listenOn = options.listenOn || window;
	const restFetch = options.restFetch;
	const parentWindow = listenOn.parent;
	const sessionToken = createSessionToken();

	let ready = false;
	let destroyed = false;
	let resizeTimer = 0;
	let lastHeight = 0;

	/**
	 * Post to the iframe only. Never to parent.
	 *
	 * @param {Object} message
	 */
	function post( message ) {
		if ( destroyed || ! iframe.contentWindow ) {
			return;
		}
		// Unique-origin sandbox uses an opaque origin, so a URL targetOrigin
		// never matches. Post to this WindowProxy only; inbound still
		// requires event.source === iframe.contentWindow.
		iframe.contentWindow.postMessage( message, '*' );
	}

	/**
	 * @param {string} requestId
	 * @param {string} code
	 * @param {string} [text]
	 */
	function postError( requestId, code, text ) {
		post(
			makeEnvelope(
				'error',
				{
					code,
					message: text || code,
				},
				requestId
			)
		);
	}

	/**
	 * @param {string} requestId
	 * @param {*}      payload
	 */
	function postResult( requestId, payload ) {
		post( makeEnvelope( 'result', payload || {}, requestId ) );
	}

	function sendInit() {
		const hasSiteRead = permissions.indexOf( 'site:read' ) !== -1;
		post(
			makeEnvelope( 'init', {
				app_id: appId,
				locale: options.locale || 'zh_CN',
				plugin_version: options.pluginVersion || '',
				host_origin: hostOrigin,
				session_token: sessionToken,
				context: hasSiteRead && options.context ? options.context : {},
			} )
		);
	}

	/**
	 * @param {number} height
	 */
	function scheduleResize( height ) {
		lastHeight = height;
		if ( resizeTimer ) {
			listenOn.clearTimeout( resizeTimer );
		}
		resizeTimer = listenOn.setTimeout( () => {
			resizeTimer = 0;
			if ( typeof options.onResize === 'function' ) {
				options.onResize( lastHeight );
			}
		}, RESIZE_DEBOUNCE_MS );
	}

	/**
	 * @param {Object}  rest
	 * @param {string}  requestId
	 * @param {boolean} write
	 */
	function forwardRest( rest, requestId, write ) {
		if ( typeof restFetch !== 'function' ) {
			postError( requestId, ERR_HOST_TIMEOUT );
			return;
		}

		let timedOut = false;
		const timer = listenOn.setTimeout( () => {
			timedOut = true;
			postError( requestId, ERR_HOST_TIMEOUT );
		}, HOST_TIMEOUT_MS );

		const request = {
			path: rest.path,
			method: rest.method,
		};
		if ( rest.data !== undefined && rest.method !== 'GET' ) {
			request.data = rest.data;
		}

		Promise.resolve( restFetch( request ) )
			.then( ( body ) => {
				listenOn.clearTimeout( timer );
				if ( timedOut || destroyed ) {
					return;
				}
				if ( write && rest.method === 'POST' && body && body.url ) {
					const open =
						options.openUrl ||
						( ( url ) => {
							listenOn.open(
								url,
								'_blank',
								'noopener,noreferrer'
							);
						} );
					open( body.url );
					if ( typeof options.onGo === 'function' ) {
						options.onGo( body.url );
					}
				}
				postResult( requestId, body );
			} )
			.catch( ( error ) => {
				listenOn.clearTimeout( timer );
				if ( timedOut || destroyed ) {
					return;
				}
				const code = ( error && error.code ) || 'wpcy_apps_unknown_app';
				const text = ( error && error.message ) || code;
				postError( requestId, code, text );
			} );
	}

	/**
	 * @param {MessageEvent} event
	 */
	function onMessage( event ) {
		if ( destroyed ) {
			return;
		}
		if ( parentWindow && event.source === parentWindow ) {
			return;
		}

		const decision = classify( {
			data: event.data,
			origin: event.origin,
			entry_origin: entryOrigin,
			source_is_iframe: event.source === iframe.contentWindow,
			source_is_parent: parentWindow
				? event.source === parentWindow
				: false,
			ready,
			permissions,
			app_id: appId,
			expected_session_token: sessionToken,
		} );

		if ( decision.action === 'discard' ) {
			return;
		}
		if ( decision.action === 'error' ) {
			postError( decision.request_id, decision.code );
			return;
		}
		if ( decision.action === 'init' ) {
			if ( ready ) {
				return;
			}
			ready = true;
			sendInit();
			return;
		}
		if ( decision.action === 'resize' ) {
			scheduleResize( decision.height );
			return;
		}
		if ( decision.action === 'rest' ) {
			forwardRest( decision.rest, decision.request_id, decision.write );
		}
	}

	listenOn.addEventListener( 'message', onMessage );

	return {
		post,
		isReady() {
			return ready;
		},
		destroy() {
			destroyed = true;
			listenOn.removeEventListener( 'message', onMessage );
			if ( resizeTimer ) {
				listenOn.clearTimeout( resizeTimer );
			}
		},
	};
}
