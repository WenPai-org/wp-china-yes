/**
 * WPCY 4.0 shared admin core utilities (REST client, notices, formatters, DOM helpers).
 */
(function () {
	'use strict';

	const cfg = window.wpcyAdmin || {};
	const restRoot = (cfg.restRoot || '').replace(/\/+$/, '');
	const nonce = cfg.nonce || '';
	const initializers = [];

	function makePill(tone, label) {
		const sp = document.createElement('span');
		sp.className = ['pill', tone || 'mute'].join(' ');
		sp.appendChild(document.createTextNode(label));
		return sp;
	}

	function notify(level, text) {
		if (window.wenpaiAdmin && typeof window.wenpaiAdmin.notice === 'function') {
			window.wenpaiAdmin.notice({ level: level, text: text, fade: true });
			return;
		}
		if (level === 'bad') {
			console.error('[wpcy]', text);
		}
	}

	function toast(level, text) {
		if (!text) return;
		if (typeof window.wenpaiToast === 'function') {
			window.wenpaiToast(text, level === 'bad' || level === 'warn' ? 'bad' : 'ok');
			return;
		}
		notify(level, text);
	}

	function showToast(msg, tone) {
		if (typeof window.wenpaiToast === 'function') {
			window.wenpaiToast(msg, tone || 'ok');
		} else {
			notify(tone || 'ok', msg);
		}
	}

	function stashFlashToast(level, text) {
		try {
			window.sessionStorage.setItem('wpcy_flash_toast', JSON.stringify({ level: level, text: text }));
		} catch (e) {}
	}

	function consumeFlashToast() {
		try {
			const raw = window.sessionStorage.getItem('wpcy_flash_toast');
			if (!raw) return;
			window.sessionStorage.removeItem('wpcy_flash_toast');
			const item = JSON.parse(raw);
			if (item && item.text) {
				setTimeout(function () {
					toast(item.level || 'ok', String(item.text));
				}, 120);
			}
		} catch (e) {}
	}

	async function api(path, options) {
		const opts = Object.assign({ method: 'GET', headers: {} }, options || {});
		opts.headers['X-WP-Nonce'] = nonce;
		if (opts.body && typeof opts.body !== 'string') {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(opts.body);
		}
		let fullPath = '/wpcy/v1' + path;
		if (restRoot.indexOf('?') !== -1 && fullPath.indexOf('?') !== -1) {
			fullPath = fullPath.replace('?', '&');
		}
		const res = await fetch(restRoot + fullPath, opts);
		const data = await res.json().catch(function () { return {}; });
		if (!res.ok) {
			const msg = (data && data.message) ? data.message : '暂时无法完成请求，请稍后重试。';
			throw new Error(msg);
		}
		return data;
	}

	function settingsEndpoint(isNetwork) {
		return isNetwork ? '/network-settings' : '/settings';
	}

	function setStatbarCell(statsEl, idx, numStr, unitStr) {
		const dds = statsEl.querySelectorAll('.wenpai-statbar__item dd');
		const dd = dds[idx];
		if (!dd) return;
		dd.classList.remove('is-none');
		dd.textContent = unitStr ? (String(numStr) + ' ') : String(numStr);
		if (unitStr) {
			const sm = document.createElement('small');
			sm.textContent = unitStr;
			dd.appendChild(sm);
		}
	}

	function formatShortTime(raw) {
		if (!raw) return '';
		const d = new Date(raw);
		if (isNaN(d.getTime())) return '';
		const pad = function (n) { return n < 10 ? '0' + n : String(n); };
		return pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
	}

	function formatShortDate(raw) {
		if (!raw) return '';
		const d = new Date(raw);
		if (isNaN(d.getTime())) return '';
		const pad = function (n) { return n < 10 ? '0' + n : String(n); };
		return pad(d.getMonth() + 1) + '-' + pad(d.getDate());
	}

	function updateStatusListRow(dl, idx, valueText, state, stateLabel) {
		const rows = dl ? dl.querySelectorAll('.wenpai-status-list__row') : [];
		const row = rows[idx];
		if (!row) return;
		const dd = row.querySelector('dd');
		if (!dd) return;
		dd.textContent = valueText + ' ';
		if (state) {
			const sp = document.createElement('span');
			sp.className = 'wenpai-status-list__state is-' + state;
			sp.textContent = stateLabel || state;
			dd.appendChild(sp);
		}
	}

	function copyTextToClipboard(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			try {
				const ta = document.createElement('textarea');
				ta.value = text;
				ta.setAttribute('readonly', 'readonly');
				ta.className = 'screen-reader-text';
				document.body.appendChild(ta);
				ta.select();
				const ok = document.execCommand('copy');
				document.body.removeChild(ta);
				if (ok) resolve();
				else reject(new Error('copy failed'));
			} catch (err) {
				reject(err);
			}
		});
	}

	window.wpcyAdminKit = {
		cfg: cfg,
		isWhiteLabel: function () {
			const wl = (cfg && cfg.siteContext && cfg.siteContext.whitelabel) || (cfg && cfg.settings && cfg.settings.admin && cfg.settings.admin.whitelabel) || {};
			return !!wl.enabled;
		},
		brandName: function () {
			const wl = (cfg && cfg.siteContext && cfg.siteContext.whitelabel) || (cfg && cfg.settings && cfg.settings.admin && cfg.settings.admin.whitelabel) || {};
			const name = typeof wl.brand_name === 'string' ? wl.brand_name.trim() : '';
			if (wl.enabled) return name || '站点加速';
			return name || '文派叶子';
		},
		siteProfile: function () {
			const p = (cfg && cfg.siteContext && cfg.siteContext.profile) || (cfg && cfg.settings && cfg.settings.profile) || 'domestic';
			return String(p || 'domestic');
		},
		defaultPublicAssetsScope: function (profileOverride) {
			if (typeof profileOverride === 'string' && profileOverride) {
				return profileOverride === 'crossborder' ? 'admin' : 'both';
			}
			const localized = cfg && cfg.siteContext && cfg.siteContext.default_public_assets_scope;
			if (localized === 'admin' || localized === 'both') {
				return localized;
			}
			const p = (cfg && cfg.siteContext && cfg.siteContext.profile) || (cfg && cfg.settings && cfg.settings.profile) || 'domestic';
			return p === 'crossborder' ? 'admin' : 'both';
		},
		makePill: makePill,
		notify: notify,
		toast: toast,
		showToast: showToast,
		stashFlashToast: stashFlashToast,
		consumeFlashToast: consumeFlashToast,
		api: api,
		settingsEndpoint: settingsEndpoint,
		setStatbarCell: setStatbarCell,
		formatShortTime: formatShortTime,
		formatShortDate: formatShortDate,
		updateStatusListRow: updateStatusListRow,
		copyTextToClipboard: copyTextToClipboard,
		registerInit: function (fn) {
			if (typeof fn === 'function') {
				initializers.push(fn);
			}
		},
		boot: function () {
			consumeFlashToast();
			initializers.forEach(function (fn) {
				try {
					fn();
				} catch (err) {
					if (typeof console !== 'undefined' && console.error) {
						console.error('[wpcy]', err);
					}
				}
			});
		}
	};

	document.addEventListener('DOMContentLoaded', function () {
		if (window.location.hash !== '#wenpai-diagnostics') return;
		const el = document.getElementById('wenpai-diagnostics');
		if (!el) return;
		el.open = true;
		el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	});
})();
