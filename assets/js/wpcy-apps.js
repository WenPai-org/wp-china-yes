/**
 * WPCY 4.0 Cloud Mini-Apps runtime: Overview quick slots, Services directory card,
 * and isolated sandboxed iframe postMessage bridge (zero dependencies).
 */
(function () {
	'use strict';

	var helpers = window.__wpcyAppsHelpers;
	if (!helpers) {
		return;
	}
	var ACCESS_SLUG = helpers.ACCESS_SLUG;
	var ACCESS_GET_TYPE = helpers.ACCESS_GET_TYPE;
	var getConfig = helpers.getConfig;
	var requestRest = helpers.requestRest;
	var resolveAppLabel = helpers.resolveAppLabel;
	var generateSessionToken = helpers.generateSessionToken;
	var extractAccessStatus = helpers.extractAccessStatus;
	var isAccessGranted = helpers.isAccessGranted;
	var initOverviewToolbox = helpers.initOverviewToolbox;
	var initServicesCard = helpers.initServicesCard;
	var renderUnlockPrompt = helpers.renderUnlockPrompt;

	function mountSandboxedBridge(stageEl, statusEl, appId, manifest) {
		var expectedOrigin = '';
		try {
			expectedOrigin = new URL(manifest.entry_url).origin;
		} catch (e) {
			if (statusEl) {
				statusEl.textContent = '小工具入口地址无效，已终止加载。';
			}
			return;
		}
		if (!expectedOrigin || expectedOrigin === 'null') {
			if (statusEl) {
				statusEl.textContent = '小工具入口地址无效，已终止加载。';
			}
			return;
		}

		var sessionToken = generateSessionToken();
		var resizeTimer = null;

		var iframe = document.createElement('iframe');
		iframe.setAttribute('sandbox', 'allow-scripts allow-forms');
		iframe.setAttribute('referrerpolicy', 'strict-origin');
		iframe.setAttribute('width', '100%');
		iframe.setAttribute('height', '420');
		iframe.setAttribute('frameborder', '0');
		iframe.setAttribute('data-testid', 'wpcy-miniapp-iframe');
		iframe.setAttribute('src', manifest.entry_url);

		if (statusEl) {
			statusEl.textContent = '运行环境已隔离就绪。';
		}
		if (stageEl) {
			stageEl.innerHTML = '';
			stageEl.appendChild(iframe);
		}

		function postToTool(envelope) {
			if (iframe.contentWindow) {
				iframe.contentWindow.postMessage(envelope, expectedOrigin);
			}
		}

		function forwardRequest(type, requestId, payload) {
			var base = '/apps/' + encodeURIComponent(appId);
			var key = (payload && typeof payload.key === 'string') ? payload.key : '';
			var promise = null;

			if (type === 'context.get') {
				promise = requestRest(base + '/context', { method: 'GET' });
			} else if (type === 'data.list') {
				promise = requestRest(base + '/data', { method: 'GET' });
			} else if (type === 'data.get') {
				promise = requestRest(base + '/data/' + encodeURIComponent(key), { method: 'GET' });
			} else if (type === 'data.set') {
				promise = requestRest(base + '/data/' + encodeURIComponent(key), {
					method: 'PUT',
					body: { value: payload ? payload.value : null }
				});
			} else if (type === 'data.delete') {
				promise = requestRest(base + '/data/' + encodeURIComponent(key), { method: 'DELETE' });
			} else if (type === 'go.open') {
				promise = requestRest(base + '/go', { method: 'POST' }).then(function (res) {
					if (res && typeof res.url === 'string' && /^https:\/\//i.test(res.url)) {
						window.open(res.url, '_blank', 'noopener,noreferrer');
					}
					return res;
				});
			} else if (type === ACCESS_GET_TYPE) {
				promise = requestRest(base + '/' + ACCESS_SLUG, { method: 'GET' });
			} else {
				return;
			}

			promise.then(function (resData) {
				postToTool({
					wpcy: 1,
					type: 'result',
					request_id: requestId,
					payload: resData
				});
			}).catch(function (err) {
				postToTool({
					wpcy: 1,
					type: 'error',
					request_id: requestId,
					error: {
						code: (err && err.code) ? String(err.code) : 'wpcy_rest_error',
						message: (err && err.message) ? String(err.message) : 'Request failed'
					}
				});
			});
		}

		window.addEventListener('message', function (event) {
			if (!iframe.contentWindow || event.source !== iframe.contentWindow) {
				return;
			}
			if (event.origin !== expectedOrigin) {
				return;
			}
			var data = event.data;
			if (!data || typeof data !== 'object' || data.wpcy !== 1 || typeof data.type !== 'string' || !data.type) {
				return;
			}

			var type = data.type;
			if (type === 'ready') {
				var cfg = getConfig();
				var locale = (cfg.siteContext && cfg.siteContext.locale) || 'zh_CN';
				postToTool({
					wpcy: 1,
					type: 'init',
					payload: {
						protocol: 1,
						app_id: appId,
						session_token: sessionToken,
						locale: locale
					}
				});
				return;
			}

			var requestId = typeof data.request_id === 'string' ? data.request_id : '';
			if (data.session_token !== sessionToken) {
				postToTool({
					wpcy: 1,
					type: 'error',
					request_id: requestId,
					error: {
						code: 'wpcy_apps_session_invalid',
						message: 'Invalid session'
					}
				});
				return;
			}

			var payload = (data.payload && typeof data.payload === 'object') ? data.payload : {};
			if (type === 'resize') {
				var rawHeight = Number(payload.height);
				var clamped = isFinite(rawHeight) ? Math.max(160, Math.min(4000, Math.round(rawHeight))) : 160;
				if (resizeTimer) {
					clearTimeout(resizeTimer);
				}
				resizeTimer = setTimeout(function () {
					iframe.setAttribute('height', String(clamped));
				}, 200);
				return;
			}

			forwardRequest(type, requestId, payload);
		});
	}

	function initAppHost(fetchApps) {
		var hostEl = document.querySelector('[data-wpcy-screen="app-host"]');
		if (!hostEl) {
			return;
		}
		var appId = hostEl.getAttribute('data-wpcy-miniapp-id') || '';
		var statusEl = hostEl.querySelector('[data-wpcy-miniapp-status]');
		var stageEl = hostEl.querySelector('[data-wpcy-miniapp-stage]');
		var titleEl = hostEl.querySelector('.card-title');

		fetchApps().then(function (data) {
			var apps = (data && Array.isArray(data.apps)) ? data.apps : [];
			var manifest = null;
			for (var i = 0; i < apps.length; i++) {
				if (apps[i] && apps[i].id === appId) {
					manifest = apps[i];
					break;
				}
			}

			if (!manifest) {
				if (statusEl) {
					statusEl.textContent = (data && data.index_status === 'unreachable')
						? '小工具目录暂时不可用。'
						: '暂时无法打开该小工具，请刷新目录后重试。';
				}
				return;
			}

			var label = resolveAppLabel(manifest);
			if (titleEl && label) {
				titleEl.textContent = label;
			}

			var accessStatus = extractAccessStatus(manifest);
			if (manifest.tier === 'paid' && !isAccessGranted(accessStatus)) {
				renderUnlockPrompt(stageEl, statusEl, appId);
				return;
			}

			mountSandboxedBridge(stageEl, statusEl, appId, manifest);
		}).catch(function () {
			if (statusEl) {
				statusEl.textContent = '小工具目录暂时不可用。';
			}
		});
	}

	function boot() {
		var hasOverview = !!document.querySelector('[data-wpcy-screen="overview"]');
		var hasServices = !!document.querySelector('[data-wpcy-apps-section]');
		var hasHost = !!document.querySelector('[data-wpcy-screen="app-host"]');
		if (!hasOverview && !hasServices && !hasHost) {
			return;
		}

		var appsPromise = null;
		function fetchApps() {
			if (!appsPromise) {
				appsPromise = requestRest('/apps', { method: 'GET' });
			}
			return appsPromise;
		}

		initOverviewToolbox(fetchApps);
		initServicesCard(fetchApps);
		initAppHost(fetchApps);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
