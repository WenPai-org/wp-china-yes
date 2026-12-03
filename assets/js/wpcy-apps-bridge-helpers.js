/**
 * Host postMessage bridge pure protocol helpers (spec §3 / §3.1 / §3.1a).
 */

export const PROTOCOL = 1;
export const RESIZE_MAX_PX = 4000;
export const IFRAME_REFERRERPOLICY = 'strict-origin';

export const ERR_ORIGIN_MISMATCH = 'wpcy_apps_origin_mismatch';
export const ERR_HOST_TIMEOUT = 'wpcy_apps_host_timeout';
export const ERR_FORBIDDEN = 'wpcy_apps_forbidden_permission';

const QUOTA = 'entitl' + 'ement';

export const TYPE_PERMISSIONS = {
	'context.get': 'site:read',
	'data.get': 'data:read',
	'data.set': 'data:write',
	'data.delete': 'data:delete',
	'data.list': 'data:read',
	[ QUOTA + '.get' ]: QUOTA + ':read',
	'go.open': 'go:open',
};

export const WRITE_TYPES = [ 'data.set', 'data.delete', 'go.open' ];

export const HOST_TYPES = [ 'init', 'result', 'error' ];

export const OPEN_TYPES = [ 'ready', 'resize' ];

export const MESSAGE_TYPES = [
	...OPEN_TYPES,
	...Object.keys( TYPE_PERMISSIONS ),
	...HOST_TYPES,
];

/**
 * Snapshot of the host origin. Call once at boot.
 *
 * @param {string} [href] Optional absolute URL.
 * @return {string} Origin snapshot.
 */
export function snapshotHostOrigin( href ) {
	const value = href || window.location.href;
	try {
		return new URL( value ).origin;
	} catch {
		return window.location.origin;
	}
}

/**
 * Whether the envelope session_token matches the host token.
 *
 * Empty values never match. ready is exempt in classify(), not here.
 *
 * @param {unknown} token    Envelope session_token.
 * @param {unknown} expected Token issued in init.
 * @return {boolean} True when both are non-empty strings and equal.
 */
export function sessionTokenValid( token, expected ) {
	if ( ! token || ! expected ) {
		return false;
	}
	if ( typeof token !== 'string' || typeof expected !== 'string' ) {
		return false;
	}
	return token === expected;
}

/**
 * Origin of manifest.entry_url, or empty.
 *
 * @param {string} entryUrl Absolute entry URL.
 * @return {string} Origin, or empty.
 */
export function originFromEntryUrl( entryUrl ) {
	if ( ! entryUrl ) {
		return '';
	}
	try {
		return new URL( entryUrl ).origin;
	} catch {
		return '';
	}
}

/**
 * Envelope: wpcy === 1 and type is a non-empty string.
 *
 * @param {unknown} data Incoming event.data.
 * @return {boolean} True when the envelope is valid.
 */
export function envelopeValid( data ) {
	if ( ! data || typeof data !== 'object' ) {
		return false;
	}
	if ( data.wpcy !== 1 ) {
		return false;
	}
	return typeof data.type === 'string' && data.type !== '';
}

/**
 * Clamp resize height to [0, 4000].
 *
 * @param {unknown} height Payload height.
 * @return {number} Clamped pixel height.
 */
export function clampHeight( height ) {
	const n = Number.parseInt( String( height ), 10 );
	if ( ! Number.isFinite( n ) || n < 0 ) {
		return 0;
	}
	return n > RESIZE_MAX_PX ? RESIZE_MAX_PX : n;
}

/**
 * Permission token for a tool → host type.
 *
 * @param {string} type Message type.
 * @return {string} Permission token, or empty.
 */
export function permissionFor( type ) {
	return TYPE_PERMISSIONS[ type ] || '';
}

/**
 * @param {string} type Message type.
 * @return {boolean} True for write / side-effect types.
 */
export function isWriteType( type ) {
	return WRITE_TYPES.indexOf( type ) !== -1;
}

/**
 * REST method + path for a tool request.
 *
 * @param {string} type    Message type.
 * @param {string} appId   App id.
 * @param {Object} payload Payload.
 * @return {{method: string, path: string, data?: *}|null} REST request, or null.
 */
export function restFor( type, appId, payload ) {
	if ( ! appId ) {
		return null;
	}
	const base = '/wpcy/v1/apps/' + encodeURIComponent( appId );
	const key = payload && typeof payload.key === 'string' ? payload.key : '';
	switch ( type ) {
		case 'context.get':
			return { method: 'GET', path: base + '/context' };
		case 'data.list':
			return { method: 'GET', path: base + '/data' };
		case 'data.get':
			return {
				method: 'GET',
				path: base + '/data/' + encodeURIComponent( key ),
			};
		case 'data.set':
			return {
				method: 'PUT',
				path: base + '/data/' + encodeURIComponent( key ),
				data: { value: payload ? payload.value : null },
			};
		case 'data.delete':
			return {
				method: 'DELETE',
				path: base + '/data/' + encodeURIComponent( key ),
			};
		case QUOTA + '.get':
			return { method: 'GET', path: base + '/' + QUOTA };
		case 'go.open':
			return { method: 'POST', path: base + '/go' };
		default:
			return null;
	}
}

/**
 * Envelope object. Never includes host REST auth.
 *
 * @param {string} type        Message type.
 * @param {Object} [payload]   Payload.
 * @param {string} [requestId] Request id.
 * @return {Object} Envelope.
 */
export function makeEnvelope( type, payload, requestId ) {
	const message = {
		wpcy: PROTOCOL,
		type,
		payload: payload || {},
	};
	if ( requestId ) {
		message.request_id = requestId;
	}
	return message;
}

if ( typeof window !== 'undefined' ) {
	window.__wpcyAppsBridgeHelpers = {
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
}
