/**
 * WPCY 4.0 Settings & Feature forms progressive enhancement:
 * instant toggles, White-Label toggles, and unified settings save.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const api = kit.api;
	const notify = kit.notify;
	const showToast = kit.showToast;
	const settingsEndpoint = kit.settingsEndpoint;

	function initSettings() {
		const form = document.getElementById('wpcy-settings-form');
		const isNetwork = !!(form && form.getAttribute('data-wpcy-network') === '1');

		let profilePresets = {};
		if (form && form.getAttribute('data-wpcy-profile-presets')) {
			try {
				profilePresets = JSON.parse(form.getAttribute('data-wpcy-profile-presets') || '{}');
			} catch (e) {
				profilePresets = {};
			}
		}

		const initialCheckedProf = form ? form.querySelector('input[name="profile"]:checked') : null;
		let savedProfile = initialCheckedProf ? initialCheckedProf.value : (typeof kit.siteProfile === 'function' ? kit.siteProfile() : 'domestic');

		function activeDefaultScope(profileOverride) {
			const checkedProf = form ? form.querySelector('input[name="profile"]:checked') : null;
			const prof = profileOverride || (checkedProf ? checkedProf.value : savedProfile);
			if (typeof kit.defaultPublicAssetsScope === 'function') {
				return kit.defaultPublicAssetsScope(prof);
			}
			return prof === 'crossborder' ? 'admin' : 'both';
		}

		function setSwitchState(input, checked) {
			if (!input || input.disabled || input.hasAttribute('data-wpcy-net-locked')) return;
			input.checked = !!checked;
			const labelEl = input.parentElement && input.parentElement.querySelector('.wenpai-switch__state');
			if (labelEl) labelEl.textContent = input.checked ? '已开启' : '未开启';
		}

		function syncScopeBadges() {
			if (!form) return;
			const selScope = form.querySelector('select[name="public_assets_scope"]');
			const selPhoto = form.querySelector('select[name="icon_photos_mode"]');
			const cdnEl = form.querySelector('input[name="public_assets_enabled"]');
			const fontEl = form.querySelector('input[name="windfonts_fonts_enabled"]');
			const photoEl = form.querySelector('input[name="icon_photos_enabled"]');
			const paScope = selScope ? selScope.value : 'both';
			const photoScope = selPhoto ? selPhoto.value : 'off';

			const cdnBadge = form.querySelector('[data-wpcy-scope-badge="public_assets_enabled"]');
			if (cdnBadge) {
				cdnBadge.hidden = !(paScope === 'admin' && (!cdnEl || cdnEl.checked));
			}
			const fontBadge = form.querySelector('[data-wpcy-scope-badge="windfonts_fonts_enabled"]');
			if (fontBadge) {
				fontBadge.hidden = !(paScope === 'admin' && (!fontEl || fontEl.checked));
			}
			const photoBadge = form.querySelector('[data-wpcy-scope-badge="icon_photos_enabled"]');
			if (photoBadge) {
				photoBadge.hidden = !(photoScope === 'admin' && (!photoEl || photoEl.checked));
			}
		}

		function syncAdvSummary() {
			if (!form) return;
			const summaryEl = form.querySelector('[data-wpcy-adv-summary="1"]');
			if (!summaryEl) return;
			const autoEl = form.querySelector('input[name="auto_recommend"]');
			const selMirror = form.querySelector('select[name="wporg_mirror"]');
			const selScope = form.querySelector('select[name="public_assets_scope"]');
			const chkHb = form.querySelector('input[name="heartbeat"]');
			const isAuto = !!(autoEl && autoEl.checked);
			const mirror = selMirror ? selMirror.value : 'auto';
			const scope = selScope ? selScope.value : 'both';
			const hb = !!(chkHb && chkHb.checked);
			const parts = [];
			if (isAuto) parts.push('自动推荐');
			parts.push(mirror === 'off' ? '直连官方源' : '国内镜像');
			if (scope === 'off') {
				parts.push('前端库未开启');
			} else if (scope === 'admin') {
				parts.push('前端库仅后台');
			} else if (scope === 'frontend') {
				parts.push('前端库仅前台');
			} else {
				parts.push('前端库已开启');
			}
			parts.push(hb ? '心跳已降频' : '默认心跳频率');
			summaryEl.textContent = parts.join(' · ');
		}

		function applyPresetToControls(prof) {
			if (!form) return;
			const preset = profilePresets[prof];
			if (!preset) return;
			const selMirror = form.querySelector('select[name="wporg_mirror"]');
			const selScope = form.querySelector('select[name="public_assets_scope"]');
			const selAvatar = form.querySelector('select[name="avatar_source"]');
			const selPhoto = form.querySelector('select[name="icon_photos_mode"]');
			const selCaptcha = form.querySelector('select[name="captcha_mode"]');
			const chkHb = form.querySelector('input[name="heartbeat"]');
			const chkFeeds = form.querySelector('input[name="dashboard_feeds"]');
			if (selMirror && !selMirror.hasAttribute('data-wpcy-net-locked')) selMirror.value = preset.wordpress_org;
			if (selScope && !selScope.hasAttribute('data-wpcy-net-locked')) selScope.value = preset.public_assets;
			if (selAvatar && !selAvatar.hasAttribute('data-wpcy-net-locked')) selAvatar.value = preset.avatar;
			if (selPhoto && !selPhoto.hasAttribute('data-wpcy-net-locked')) selPhoto.value = preset.icon_photos;
			if (selCaptcha && !selCaptcha.hasAttribute('data-wpcy-net-locked') && typeof preset.captcha === 'string') {
				selCaptcha.value = preset.captcha;
			}
			if (chkHb && !chkHb.hasAttribute('data-wpcy-net-locked')) chkHb.checked = !!preset.heartbeat;
			if (chkFeeds && !chkFeeds.hasAttribute('data-wpcy-net-locked')) chkFeeds.checked = !!preset.dashboard_feeds;

			setSwitchState(form.querySelector('input[name="wporg_enabled"]'), preset.wordpress_org !== 'off');
			setSwitchState(form.querySelector('input[name="public_assets_enabled"]'), preset.public_assets !== 'off');
			setSwitchState(form.querySelector('input[name="windfonts_fonts_enabled"]'), preset.public_assets !== 'off');
			setSwitchState(form.querySelector('input[name="avatar_enabled"]'), preset.avatar !== 'off');
			setSwitchState(form.querySelector('input[name="icon_photos_enabled"]'), preset.icon_photos !== 'off');
			if (typeof preset.captcha === 'string') {
				setSwitchState(form.querySelector('input[name="captcha_enabled"]'), preset.captcha !== 'off');
			}
			if (preset.woocommerce && typeof preset.woocommerce === 'object') {
				setSwitchState(form.querySelector('input[name="wc_payment_bypass"]'), !!preset.woocommerce.payment_bypass);
				setSwitchState(form.querySelector('input[name="wc_geoip_accel"]'), !!preset.woocommerce.geoip_accel);
				setSwitchState(form.querySelector('input[name="wc_block_admin_noise"]'), !!preset.woocommerce.block_admin_noise);
			}
		}

		function syncAutoRecommendUi(applyValues, forcePreset) {
			if (!form) return;
			const autoEl = form.querySelector('input[name="auto_recommend"]');
			const manualWrap = form.querySelector('[data-wpcy-adv-manual="1"]');
			const hintEl = form.querySelector('[data-wpcy-auto-recommend-hint="1"]');
			if (!autoEl || !manualWrap) return;
			const isAuto = !!autoEl.checked;
			if (hintEl) hintEl.hidden = !isAuto;
			manualWrap.classList.toggle('wpcy-adv-manual--locked', isAuto);
			if ((isAuto && applyValues) || forcePreset) {
				const checkedProf = form.querySelector('input[name="profile"]:checked');
				const prof = checkedProf ? checkedProf.value : 'domestic';
				applyPresetToControls(prof);
			}
			manualWrap.querySelectorAll('select, input').forEach(function (ctrl) {
				const netLocked = ctrl.hasAttribute('data-wpcy-net-locked');
				ctrl.disabled = isAuto || netLocked;
			});
			syncScopeBadges();
			syncAdvSummary();
		}

		if (form) {
			const sceneDirtyHint = form.querySelector('[data-wpcy-scene-dirty-hint="1"]');
			form.querySelectorAll('input[name="profile"]').forEach(function (radio) {
				radio.addEventListener('change', function () {
					form.querySelectorAll('.choice').forEach(function (lbl) {
						lbl.classList.toggle('is-on', !!lbl.querySelector('input:checked'));
					});
					syncAutoRecommendUi(true, true);
					if (sceneDirtyHint) {
						sceneDirtyHint.hidden = radio.value === savedProfile;
					}
				});
			});
			const autoRecEl = form.querySelector('input[name="auto_recommend"]');
			if (autoRecEl) {
				autoRecEl.addEventListener('change', function () {
					syncAutoRecommendUi(true, false);
				});
			}
			const manualWrap = form.querySelector('[data-wpcy-adv-manual="1"]');
			if (manualWrap) {
				manualWrap.querySelectorAll('select, input').forEach(function (ctrl) {
					ctrl.addEventListener('change', function () {
						syncScopeBadges();
						syncAdvSummary();
					});
				});
			}
		}

		document.querySelectorAll('input[data-wpcy-instant="1"]').forEach(function (input) {
			input.addEventListener('change', function () {
				const checked = input.checked;
				const labelEl = input.parentElement && input.parentElement.querySelector('.wenpai-switch__state');
				if (labelEl) labelEl.textContent = checked ? '已开启' : '未开启';

				const patch = {};
				if (input.name === 'wporg_enabled') {
					patch.connectivity = { auto_recommend: false, wordpress_org: checked ? 'auto' : 'off' };
					const sel = form && form.querySelector('select[name="wporg_mirror"]');
					if (sel) sel.value = checked ? 'auto' : 'off';
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false); }
				} else if (input.name === 'public_assets_enabled' || input.name === 'windfonts_fonts_enabled') {
					const cdnEl = form && form.querySelector('input[name="public_assets_enabled"]');
					const fontEl = form && form.querySelector('input[name="windfonts_fonts_enabled"]');
					const cdnOn = cdnEl ? !!cdnEl.checked : true;
					const fontOn = fontEl ? !!fontEl.checked : true;
					const nextItems = [];
					if (fontOn) nextItems.push('google_fonts');
					if (cdnOn) nextItems.push('google_ajax', 'cdnjs', 'jsdelivr', 'emoji');
					const sel = form && form.querySelector('select[name="public_assets_scope"]');
					const defaultScope = activeDefaultScope();
					const curScope = sel ? sel.value : defaultScope;
					const nextScope = nextItems.length === 0 ? 'off' : (curScope === 'off' ? defaultScope : curScope);
					patch.connectivity = {
						auto_recommend: false,
						public_assets: { scope: nextScope, items: nextItems }
					};
					if (sel) sel.value = nextScope;
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false); }
				} else if (input.name === 'avatar_enabled') {
					patch.connectivity = { auto_recommend: false, avatar: checked ? 'cravatar_cn' : 'off' };
					const sel = form && form.querySelector('select[name="avatar_source"]');
					if (sel) sel.value = checked ? 'cravatar_cn' : 'off';
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false); }
				} else if (input.name === 'icon_photos_enabled') {
					patch.connectivity = { auto_recommend: false, icon_photos: { enabled: checked ? 'on' : 'off' } };
					const sel = form && form.querySelector('select[name="icon_photos_mode"]');
					if (sel) sel.value = checked ? 'on' : 'off';
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false, false); }
				} else if (input.name === 'captcha_enabled') {
					patch.connectivity = { auto_recommend: false, captcha: checked ? 'recaptcha_net' : 'off' };
					const sel = form && form.querySelector('select[name="captcha_mode"]');
					if (sel) sel.value = checked ? 'recaptcha_net' : 'off';
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false, false); }
				} else if (input.name === 'wc_payment_bypass' || input.name === 'wc_geoip_accel' || input.name === 'wc_block_admin_noise') {
					const wcKeyMap = {
						wc_payment_bypass: 'payment_bypass',
						wc_geoip_accel: 'geoip_accel',
						wc_block_admin_noise: 'block_admin_noise'
					};
					const wcPatch = {};
					wcPatch[wcKeyMap[input.name]] = checked;
					patch.connectivity = { auto_recommend: false, woocommerce: wcPatch };
					const autoEl = form && form.querySelector('input[name="auto_recommend"]');
					if (autoEl && autoEl.checked) { autoEl.checked = false; syncAutoRecommendUi(false, false); }
				} else if (input.name === 'admin_locale_follow') {
					patch.connectivity = { admin_locale_follow: checked };
					const card = input.closest('[data-wpcy-core-card]');
					const iconEl = card && card.querySelector('.tile, .wenpai-row-ico');
					if (iconEl) iconEl.classList.toggle('ok', checked);
				} else if (input.name === 'admin_news_enabled') {
					patch.admin = { news_enabled: checked };
					const card = input.closest('[data-wpcy-core-card]');
					const iconEl = card && card.querySelector('.tile, .wenpai-row-ico');
					if (iconEl) iconEl.classList.toggle('ok', checked);
				} else if (input.name === 'admin_group_suite_menus') {
					patch.admin = { group_suite_menus: checked };
				} else if (input.name === 'wl_agency_mode') {
					patch.admin = { whitelabel: { agency_mode: checked } };
				} else if (input.name === 'allow_site_override') {
					patch.allow_site_override = checked;
				}
				syncScopeBadges();
				syncAdvSummary();
				api(settingsEndpoint(isNetwork), { method: 'PUT', body: patch })
					.then(function () {
						if (form) form.dispatchEvent(new Event('wenpai:saved', { bubbles: true }));
						showToast('已保存', 'ok');
						if (input.name === 'admin_group_suite_menus' || input.name === 'wl_agency_mode') {
							setTimeout(function () { window.location.reload(); }, 350);
						}
					})
					.catch(function (err) {
						input.checked = !checked;
						if (labelEl) labelEl.textContent = input.checked ? '已开启' : '未开启';
						syncScopeBadges();
						syncAdvSummary();
						notify('bad', err.message);
					});
			});
		});

		document.querySelectorAll('input[data-wpcy-service-plan-switch="1"]').forEach(function (sw) {
			sw.addEventListener('change', function () {
				const planForm = sw.closest('form[data-wpcy-service-plan="1"]');
				if (!planForm) return;
				const valInput = planForm.querySelector('input[data-wpcy-service-plan-value="1"]');
				if (valInput) valInput.value = sw.checked ? '1' : '0';
				planForm.submit();
			});
		});

		document.querySelectorAll('[data-wpcy-naming-mode="1"] input[type="radio"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (!radio.checked) return;
				const mode = radio.value === 'functional' ? 'functional' : 'brand';
				api(settingsEndpoint(isNetwork), { method: 'PUT', body: { admin: { menu_naming_mode: mode } } })
					.then(function () {
						showToast(mode === 'functional' ? '已切换为功能名称，正在刷新…' : '已切换为品牌名称，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						notify('bad', (err && err.message) || '切换菜单名称风格失败，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-icon-mode="1"] input[type="radio"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (!radio.checked || radio.disabled) return;
				const style = radio.value === 'font' ? 'font' : 'brand';
				api(settingsEndpoint(isNetwork), { method: 'PUT', body: { admin: { whitelabel: { icon_style: style } } } })
					.then(function () {
						showToast(style === 'font' ? '已切换为字体图标，正在刷新…' : '已切换为品牌图标，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						notify('bad', (err && err.message) || '切换图标风格失败，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-enable-hide-promo="1"]').forEach(function (promoBtn) {
			promoBtn.addEventListener('click', function () {
				if (promoBtn.disabled) return;
				promoBtn.disabled = true;
				promoBtn.classList.add('is-busy');
				api(settingsEndpoint(isNetwork), { method: 'PUT', body: { admin: { hide_promo: true } } })
					.then(function () {
						showToast('已开启后台去广告，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						promoBtn.disabled = false;
						promoBtn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '开启后台去广告失败，请稍后重试。');
					});
			});
		});

		const applyPresetBtn = form ? form.querySelector('[data-wpcy-apply-preset="1"]') : null;
		if (applyPresetBtn) {
			applyPresetBtn.addEventListener('click', function () {
				const checkedProfile = form.querySelector('input[name="profile"]:checked');
				const prof = checkedProfile ? checkedProfile.value : 'domestic';
				const labels = { domestic: '国内站', crossborder: '跨境站', mixed: '混合站' };
				applyPresetBtn.disabled = true;
				applyPresetBtn.classList.add('is-busy');
				api(settingsEndpoint(isNetwork), { method: 'PUT', body: { profile: prof, apply_defaults: true } })
					.then(function () {
						showToast('已应用「' + (labels[prof] || prof) + '」推荐设置，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						applyPresetBtn.disabled = false;
						applyPresetBtn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '应用推荐设置失败，请稍后重试。');
					});
			});
		}

		const wlToggleEl = form ? form.querySelector('[data-wpcy-wl-toggle]') : null;
		const wlFieldsEl = form ? form.querySelector('[data-wpcy-wl-fields]') : null;
		if (wlToggleEl && wlFieldsEl) {
			wlToggleEl.addEventListener('change', function () {
				const on = wlToggleEl.checked;
				wlFieldsEl.hidden = !on;
				const lbl = wlToggleEl.parentElement && wlToggleEl.parentElement.querySelector('.wenpai-switch__state');
				if (lbl) lbl.textContent = on ? '已开启' : '未开启';
			});
		}

		const wlPromoHiddenEl = form ? form.querySelector('input[name="wl_promo_hidden"]') : null;
		const wlPromoFieldsEl = form ? form.querySelector('[data-wpcy-wl-promo-fields]') : null;
		if (wlPromoHiddenEl && wlPromoFieldsEl) {
			wlPromoHiddenEl.addEventListener('change', function () {
				wlPromoFieldsEl.hidden = wlPromoHiddenEl.checked;
			});
		}

		const wlStudioModeEl = form ? form.querySelector('input[name="wl_studio_mode"]') : null;
		const wlStudioFieldsEl = form ? form.querySelector('[data-wpcy-wl-studio-fields]') : null;
		if (wlStudioModeEl && wlStudioFieldsEl) {
			wlStudioModeEl.addEventListener('change', function () {
				wlStudioFieldsEl.hidden = !wlStudioModeEl.checked;
			});
		}

		const wlAgencyModeEl = form ? form.querySelector('input[name="wl_agency_mode"]') : null;
		const wlAgencyFieldsEl = form ? form.querySelector('[data-wpcy-wl-agency-fields]') : null;
		if (wlAgencyModeEl && wlAgencyFieldsEl) {
			wlAgencyModeEl.addEventListener('change', function () {
				wlAgencyFieldsEl.hidden = !wlAgencyModeEl.checked;
			});
		}

		if (!form) return;

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			const fd = new FormData(form);
			const autoEl = form.querySelector('input[name="auto_recommend"]');
			const autoRec = autoEl ? !!autoEl.checked : null;
			let connPatch;
			if (autoRec === true) {
				connPatch = { auto_recommend: true };
			} else {
				const submitProfile = String(fd.get('profile') || savedProfile || 'domestic');
				connPatch = {
					wordpress_org: String(fd.get('wporg_mirror') || 'auto'),
					public_assets: { scope: String(fd.get('public_assets_scope') || activeDefaultScope(submitProfile)) },
					avatar: String(fd.get('avatar_source') || 'cravatar_cn'),
					heartbeat: fd.get('heartbeat') ? 'on' : 'off',
					dashboard_feeds: fd.get('dashboard_feeds') ? 'block' : 'allow'
				};
				if (autoRec === false) {
					connPatch.auto_recommend = false;
				}
				if (form.querySelector('select[name="icon_photos_mode"]')) {
					connPatch.icon_photos = { enabled: String(fd.get('icon_photos_mode') || 'off') };
				}
				if (form.querySelector('select[name="captcha_mode"]')) {
					connPatch.captcha = String(fd.get('captcha_mode') || 'recaptcha_net');
				}
				const wcPayEl = form.querySelector('input[name="wc_payment_bypass"]');
				const wcGeoEl = form.querySelector('input[name="wc_geoip_accel"]');
				const wcNoiseEl = form.querySelector('input[name="wc_block_admin_noise"]');
				if (wcPayEl || wcGeoEl || wcNoiseEl) {
					connPatch.woocommerce = {
						payment_bypass: wcPayEl ? !!wcPayEl.checked : true,
						geoip_accel: wcGeoEl ? !!wcGeoEl.checked : true,
						block_admin_noise: wcNoiseEl ? !!wcNoiseEl.checked : true
					};
				}
			}
			const payload = {
				profile: String(fd.get('profile') || 'domestic'),
				apply_defaults: autoRec === true,
				connectivity: connPatch
			};
			if (isNetwork) {
				const allowOverrideEl = form.querySelector('input[name="allow_site_override"]');
				if (allowOverrideEl) {
					payload.allow_site_override = !!allowOverrideEl.checked;
				}
				const lockInputs = form.querySelectorAll('input[name="_wenpai_locked_keys[]"]');
				if (lockInputs.length > 0) {
					payload._wenpai_locked_keys = Array.prototype.slice.call(lockInputs)
						.filter(function (el) { return el.checked; })
						.map(function (el) { return el.value; });
				}
				const hideMenuEl = form.querySelector('input[type="checkbox"][name="_wenpai_hide_subsite_menu"]');
				if (hideMenuEl) {
					payload._wenpai_hide_subsite_menu = !!hideMenuEl.checked;
				}
			}
			if (form.querySelector('input[name="noise_form"]')) {
				payload.modules = { notice_control: !!fd.get('notice_control') };
				const exemptInputs = form.querySelectorAll('input[name="promo_exempt_slugs[]"]');
				const noiseAdmin = { hide_promo: !!fd.get('hide_promo') };
				if (exemptInputs.length > 0) {
					noiseAdmin.promo_exempt_slugs = Array.prototype.slice.call(exemptInputs)
						.filter(function (el) { return el.checked; })
						.map(function (el) { return el.value; })
						.filter(Boolean);
				}
				payload.admin = noiseAdmin;
			}
			const wlToggle = form.querySelector('input[name="wl_enabled"]');
			if (wlToggle && !wlToggle.disabled) {
				const wlEnabled = wlToggle.type === 'checkbox' ? wlToggle.checked : wlToggle.value === '1';
				payload.admin = Object.assign({}, payload.admin || {}, {
					whitelabel: {
						enabled: wlEnabled,
						brand_name: String(fd.get('wl_brand_name') || '').trim(),
						help_url: String(fd.get('wl_help_url') || '').trim(),
						feedback_url: String(fd.get('wl_feedback_url') || '').trim(),
						docs_url: String(fd.get('wl_docs_url') || '').trim(),
						news_feed_url: String(fd.get('wl_news_feed_url') || '').trim(),
						logo_url: String(fd.get('wl_logo_url') || '').trim(),
						hide_logo: !!fd.get('wl_hide_logo'),
						hide_links: !!fd.get('wl_hide_links'),
						promo_hidden: !!fd.get('wl_promo_hidden'),
						promo_badge: String(fd.get('wl_promo_badge') || '').trim(),
						promo_title: String(fd.get('wl_promo_title') || '').trim(),
						promo_desc: String(fd.get('wl_promo_desc') || '').trim(),
						promo_cta_label: String(fd.get('wl_promo_cta_label') || '').trim(),
						promo_cta_url: String(fd.get('wl_promo_cta_url') || '').trim(),
						studio_mode: !!fd.get('wl_studio_mode'),
						workspace_name: String(fd.get('wl_workspace_name') || '').trim(),
						workspace_url: String(fd.get('wl_workspace_url') || '').trim(),
						status_page_url: String(fd.get('wl_status_page_url') || '').trim(),
						ticket_url: String(fd.get('wl_ticket_url') || '').trim(),
						icon_style: String(fd.get('wl_icon_style') || 'brand') === 'font' ? 'font' : 'brand',
						author_name: String(fd.get('wl_author_name') || '').trim(),
						author_uri: String(fd.get('wl_author_uri') || '').trim(),
						agency_mode: !!fd.get('wl_agency_mode'),
						agency_key: String(fd.get('wl_agency_key') || '').trim()
					}
				});
			}
			api(settingsEndpoint(isNetwork), { method: 'PUT', body: payload })
				.then(function () {
					savedProfile = payload.profile;
					const dirtyHintEl = form.querySelector('[data-wpcy-scene-dirty-hint="1"]');
					if (dirtyHintEl) dirtyHintEl.hidden = true;
					form.dispatchEvent(new Event('wenpai:saved', { bubbles: true }));
					notify('ok', '设置已保存。');
					if (payload.admin && payload.admin.whitelabel) {
						setTimeout(function () { window.location.reload(); }, 450);
					}
				})
				.catch(function (err) { notify('bad', err.message); });
		});
	}

	kit.registerInit(initSettings);
})();
