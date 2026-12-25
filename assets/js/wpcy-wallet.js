/**
 * WPCY Passport wallet balance updates and calm recharge card redemption handler.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit || typeof kit.api !== 'function') {
		return;
	}

	function formatPoints(value) {
		const num = Number(value);
		if (!isFinite(num) || num < 0) {
			return '0';
		}
		return Math.floor(num).toLocaleString('zh-CN');
	}

	function buildBreakdownText(wallet) {
		if (!wallet || !wallet.configured) {
			return '暂未同步余额，可核销充值卡或在控制台查看。';
		}
		const available = wallet.available_for_service != null ? wallet.available_for_service : wallet.balance;
		const bd = wallet.breakdown || {};
		const parts = [];
		if (Number(bd.scoped_promo) > 0) {
			parts.push('定向体验 ' + formatPoints(bd.scoped_promo));
		}
		if (Number(bd.gift) > 0) {
			parts.push('通用赠送 ' + formatPoints(bd.gift));
		}
		if (Number(bd.cash) > 0) {
			parts.push('通用实付 ' + formatPoints(bd.cash));
		}
		if (parts.length > 0) {
			return '可用总积分：' + formatPoints(available) + '（含' + parts.join(' + ') + '）';
		}
		return '可用总积分：' + formatPoints(available);
	}

	function updateWalletUi(card, wallet) {
		if (!card || !wallet) {
			return;
		}
		const available = wallet.available_for_service != null ? wallet.available_for_service : wallet.balance;
		const pill = card.querySelector('[data-wpcy-wallet-row] .pill');
		if (pill) {
			pill.textContent = wallet.configured ? (formatPoints(available) + ' 积分') : '待同步';
			let tone = 'ok';
			if (!wallet.configured) {
				tone = 'mute';
			} else if (wallet.status === 'critical' || wallet.status === 'low') {
				tone = 'warn';
			} else if (wallet.status === 'insufficient') {
				tone = 'bad';
			}
			pill.className = 'pill ' + tone;
		}
		const desc = card.querySelector('[data-wpcy-wallet-row] .d, [data-wpcy-wallet-row] .wenpai-row__desc');
		if (desc) {
			desc.textContent = buildBreakdownText(wallet);
		}
	}

	function initWalletRedeem() {
		const card = document.querySelector('[data-wpcy-wallet-card="1"]');
		if (!card) {
			return;
		}

		window.addEventListener('wpcy:binding-changed', function (ev) {
			if (ev && ev.detail && ev.detail.status === 'revoked') {
				card.setAttribute('hidden', 'hidden');
			}
		});

		const form = card.querySelector('[data-wpcy-wallet-redeem-form="1"]');
		const input = card.querySelector('[data-wpcy-wallet-code="1"]');
		const btn = card.querySelector('[data-wpcy-wallet-redeem-btn="1"]');
		const msgEl = card.querySelector('[data-wpcy-wallet-redeem-msg="1"]');
		if (!form || !input || !btn) {
			return;
		}

		let cachedCodeKey = '';
		let cachedIdemKey = '';

		function normalizeCodeKey(raw) {
			return String(raw || '').toUpperCase().replace(/[\s\-_\u2013\u2014]+/g, '');
		}

		function createIdempotencyKey() {
			if (window.crypto && typeof window.crypto.randomUUID === 'function') {
				return 'redeem_' + window.crypto.randomUUID();
			}
			return 'redeem_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 12);
		}

		input.addEventListener('input', function () {
			if (normalizeCodeKey(input.value) !== cachedCodeKey) {
				cachedCodeKey = '';
				cachedIdemKey = '';
			}
		});

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			const rawCode = String(input.value || '').trim();
			if (!rawCode) {
				if (msgEl) {
					msgEl.textContent = '请输入充值卡密后再提交。';
				}
				input.focus();
				return;
			}

			const codeKey = normalizeCodeKey(rawCode);
			if (!cachedIdemKey || codeKey !== cachedCodeKey) {
				cachedCodeKey = codeKey;
				cachedIdemKey = createIdempotencyKey();
			}

			btn.disabled = true;
			btn.classList.add('is-busy');
			if (msgEl) {
				msgEl.textContent = '正在核销充值卡…';
			}

			kit.api('/wallet/redeem', {
				method: 'POST',
				body: {
					code: rawCode,
					source_service: 'wp-china-yes',
					idempotency_key: cachedIdemKey
				}
			})
				.then(function (data) {
					cachedCodeKey = '';
					cachedIdemKey = '';
					input.value = '';
					if (data && data.wallet_status) {
						updateWalletUi(card, data.wallet_status);
					}
					const added = data && Number(data.points_added) > 0
						? '核销成功，已入账 ' + formatPoints(data.points_added) + ' 积分。'
						: '充值卡核销成功，积分余额已更新。';
					if (msgEl) {
						msgEl.textContent = added;
					}
					kit.toast('ok', added);
				})
				.catch(function (err) {
					const text = err && err.message ? err.message : '暂时无法完成充值卡核销，请核对卡密或稍后重试。';
					if (msgEl) {
						msgEl.textContent = text;
					}
					kit.toast('bad', text);
				})
				.finally(function () {
					btn.disabled = false;
					btn.classList.remove('is-busy');
				});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initWalletRedeem);
	} else {
		initWalletRedeem();
	}
})();
