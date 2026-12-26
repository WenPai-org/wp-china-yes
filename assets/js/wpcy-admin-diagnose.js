/**
 * WPCY 4.0 Diagnose, Services, Site Blocklist, URL Tester, and Outbound Overview interactions.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const api = kit.api;
	const makePill = kit.makePill;
	const notify = kit.notify;
	const showToast = kit.showToast;
	const copyTextToClipboard = kit.copyTextToClipboard;
	const updateStatusListRow = kit.updateStatusListRow;
	const helpers = window.__wpcyAdminDiagnoseHelpers;
	if (!helpers) return;
	const renderServerTargets = helpers.renderServerTargets;
	const runBrowserProbes = helpers.runBrowserProbes;

	function initDiagnoseAndServices() {
		const btn = document.querySelector('[data-wpcy-action="diagnose"]');
		const srvList = document.querySelector('[data-wpcy-diag-server]');
		const browserList = document.querySelector('[data-wpcy-diag-browser]');

		function triggerRun(showNotice) {
			if (btn) {
				btn.classList.add('is-busy');
				btn.setAttribute('aria-busy', 'true');
			}
			runBrowserProbes(browserList);
			api('/diagnostics/run', { method: 'POST' })
				.then(function (data) {
					renderServerTargets(srvList, data && data.targets);
					if (showNotice) notify('ok', '服务器与浏览器双向连通性检测已完成。');
				})
				.catch(function (err) {
					if (showNotice) notify('bad', err.message);
				})
				.finally(function () {
					if (btn) {
						btn.classList.remove('is-busy');
						btn.removeAttribute('aria-busy');
					}
				});
		}

		if (srvList) {
			api('/diagnostics').then(function (data) {
				const targets = Array.isArray(data && data.targets) ? data.targets : [];
				if (targets.length) {
					renderServerTargets(srvList, targets);
					runBrowserProbes(browserList);
				} else {
					triggerRun(false);
				}
			}).catch(function () {});
		}

		if (btn) {
			btn.addEventListener('click', function () {
				triggerRun(true);
			});
		}

		document.querySelectorAll('[data-wpcy-action="recovery-on"], [data-wpcy-action="recovery-off"]').forEach(function (el) {
			el.addEventListener('click', function () {
				const enable = el.getAttribute('data-wpcy-action') === 'recovery-on';
				if (enable && el.hasAttribute('data-wenpai-confirm') && !el.hasAttribute('data-wenpai-confirm-bypass')) {
					return;
				}
				api('/recovery', { method: 'POST', body: { action: enable ? 'disable_rewrites' : 'exit' } })
					.then(function () {
						notify('ok', enable ? '已进入安全恢复模式。' : '已恢复正常加速运行。');
						window.location.reload();
					})
					.catch(function (err) { notify('bad', err.message); });
			});
		});

		const bindButtons = Array.prototype.slice.call(document.querySelectorAll('[data-wpcy-action="bind"]'));
		if (bindButtons.length) {
			const UNBIND_CONFIRM_TEXT = '解除绑定后将清除本站已下发的服务令牌与钱包缓存，并断开与文派通行证的关联。确定继续？';
			let bindPollTimer = null;

			function clearBindPoll() {
				if (bindPollTimer) {
					window.clearTimeout(bindPollTimer);
					bindPollTimer = null;
				}
			}

			function setUnbindConfirmAttrs(btn, bound) {
				const bindMode = btn.getAttribute('data-wpcy-bind-mode') || '';
				if (bound && bindMode !== 'oem-sync' && bindMode !== 'services-head') {
					btn.setAttribute('data-wenpai-confirm', UNBIND_CONFIRM_TEXT);
					btn.setAttribute('data-wenpai-confirm-title', '解除站点绑定');
					btn.setAttribute('data-wenpai-confirm-ok', '解除绑定');
					btn.setAttribute('data-wenpai-confirm-danger', '1');
				} else {
					btn.removeAttribute('data-wenpai-confirm');
					btn.removeAttribute('data-wenpai-confirm-title');
					btn.removeAttribute('data-wenpai-confirm-ok');
					btn.removeAttribute('data-wenpai-confirm-danger');
				}
			}

			function applyBindingSnapshot(snap, fromTransition) {
				const status = snap && (snap.status || snap.state) ? String(snap.status || snap.state) : 'unbound';
				const isBound = status === 'bound';
				const errMsg = snap && snap.last_error && snap.last_error.message ? String(snap.last_error.message) : '';

				bindButtons.forEach(function (btn) {
					if (!btn.dataset.wpcyBindLabel) {
						btn.dataset.wpcyBindLabel = btn.dataset.wpcyBound === '1' ? '绑定本站' : String(btn.textContent || '绑定本站').trim();
					}
					const bindMode = btn.getAttribute('data-wpcy-bind-mode') || '';
					const oemSync = bindMode === 'oem-sync';
					const servicesHead = bindMode === 'services-head';
					if (isBound) {
						btn.dataset.wpcyBound = '1';
						if (oemSync) {
							btn.hidden = true;
						} else if (servicesHead) {
							btn.textContent = '查看通行证';
							btn.classList.remove('btn-primary');
							btn.classList.add('btn-secondary');
						} else {
							btn.textContent = '解除绑定';
							btn.classList.remove('btn-primary');
							btn.classList.add('btn-secondary');
						}
						setUnbindConfirmAttrs(btn, true);
					} else {
						btn.dataset.wpcyBound = '0';
						btn.hidden = false;
						btn.textContent = btn.dataset.wpcyBindLabel || '绑定本站';
						if (!oemSync) {
							btn.classList.remove('btn-secondary');
							btn.classList.add('btn-primary');
						}
						setUnbindConfirmAttrs(btn, false);
					}
				});

				const passportPill = document.querySelector('[data-wpcy-licenses-passport] .pill');
				if (passportPill) {
					if (isBound) {
						passportPill.className = 'pill ok';
						passportPill.textContent = '已绑定';
					} else if (status === 'pending') {
						passportPill.className = 'pill warn';
						passportPill.textContent = '验证中…';
					} else if (status === 'failed') {
						passportPill.className = 'pill bad';
						passportPill.textContent = '绑定失败';
					} else {
						passportPill.className = 'pill mute';
						passportPill.textContent = '未绑定';
					}
				}

				const passportRow = document.querySelector('[data-wpcy-passport-row]');
				const passportDesc = passportRow ? passportRow.querySelector('.d') : null;
				if (passportDesc) {
					if (!passportDesc.dataset.wpcyDefaultDesc) {
						if (passportRow && passportRow.dataset.wpcyDefaultDesc) {
							passportDesc.dataset.wpcyDefaultDesc = passportRow.dataset.wpcyDefaultDesc;
						} else if (status !== 'failed') {
							passportDesc.dataset.wpcyDefaultDesc = passportDesc.textContent || '';
						}
					}
					if (status === 'failed') {
						const fallbackHint = (passportRow && passportRow.dataset.wpcyFailedFallback)
							|| '上次站点连接未完成，请确认本站公网可访问后点击「绑定本站」重试。';
						passportDesc.textContent = errMsg || fallbackHint;
					} else if (passportDesc.dataset.wpcyDefaultDesc) {
						passportDesc.textContent = passportDesc.dataset.wpcyDefaultDesc;
					}
				}

				if (isBound) {
					const passportSug = document.querySelector('[data-wpcy-sug-row="sug.passport"]');
					if (passportSug) {
						passportSug.hidden = true;
					}
				}

				if (fromTransition && isBound) {
					const isLicenses = !!document.querySelector('[data-wpcy-screen="licenses"]');
					const hasWallet = !!document.querySelector('[data-wpcy-wallet-card="1"]');
					const isOem = !!document.querySelector('[data-wpcy-screen="feature-whitelabel"]');
					if ((isLicenses && !hasWallet) || isOem) {
						window.setTimeout(function () { window.location.reload(); }, 300);
					}
				}
			}

			function pollBindingStatus(attempt) {
				clearBindPoll();
				if (attempt > 5) {
					notify('warn', '公网回调验证仍在进行中，系统将在后台继续确认，请稍后刷新查看。');
					return;
				}
				bindPollTimer = window.setTimeout(function () {
					api('/binding')
						.then(function (snap) {
							const st = snap && snap.status ? String(snap.status) : 'unbound';
							if (st === 'bound') {
								applyBindingSnapshot(snap, true);
								notify('ok', '站点通行证绑定成功。');
								window.dispatchEvent(new CustomEvent('wpcy:binding-changed', { detail: { status: 'bound' } }));
								return;
							}
							if (st === 'failed') {
								applyBindingSnapshot(snap, true);
								const errMsg = snap && snap.last_error && snap.last_error.message ? String(snap.last_error.message) : '站点绑定回调验证失败，请确认站点公网可达后重试。';
								notify('bad', errMsg);
								window.dispatchEvent(new CustomEvent('wpcy:binding-changed', { detail: { status: 'failed' } }));
								return;
							}
							applyBindingSnapshot(snap, false);
							pollBindingStatus(attempt + 1);
						})
						.catch(function () {
							pollBindingStatus(attempt + 1);
						});
				}, 5000);
			}

			api('/binding').then(function (snap) {
				if (snap) {
					applyBindingSnapshot(snap, false);
				}
			}).catch(function () {});

			bindButtons.forEach(function (el) {
				el.addEventListener('click', function () {
					if (el.disabled) {
						return;
					}
					if (el.dataset.wpcyBound === '1' && el.getAttribute('data-wpcy-bind-mode') === 'services-head') {
						const licensesHref = el.getAttribute('data-wpcy-licenses-url');
						if (licensesHref) {
							window.location.href = licensesHref;
						}
						return;
					}
					if (el.dataset.wpcyBound === '1' && el.hasAttribute('data-wenpai-confirm') && !el.hasAttribute('data-wenpai-confirm-bypass')) {
						return;
					}
					clearBindPoll();
					el.classList.add('is-busy');
					if (el.dataset.wpcyBound === '1') {
						api('/binding', { method: 'DELETE' })
							.then(function (snap) {
								applyBindingSnapshot(snap || { status: 'revoked' }, true);
								notify('ok', '已解除当前站点绑定。');
								window.dispatchEvent(new CustomEvent('wpcy:binding-changed', { detail: { status: 'revoked' } }));
							})
							.catch(function (err) { notify('bad', err.message); })
							.finally(function () { el.classList.remove('is-busy'); });
						return;
					}
					api('/binding/start', { method: 'POST' })
						.then(function (data) {
							if (data && data.status === 'bound') {
								applyBindingSnapshot(data, true);
								notify('ok', '站点通行证绑定成功。');
								window.dispatchEvent(new CustomEvent('wpcy:binding-changed', { detail: { status: 'bound' } }));
							} else if (data && data.status === 'pending') {
								applyBindingSnapshot(data, false);
								const detail = data.last_error && data.last_error.message ? ('（' + data.last_error.message + '）') : '';
								notify('warn', '已发起绑定请求，正在等待公网回调验证…' + detail);
								pollBindingStatus(1);
							} else {
								applyBindingSnapshot(data || { status: 'failed' }, true);
								notify('bad', (data && data.last_error && data.last_error.message) || '暂时无法完成站点绑定，请稍后重试。');
							}
						})
						.catch(function (err) { notify('bad', err.message); })
						.finally(function () { el.classList.remove('is-busy'); });
				});
			});
		}

		document.querySelectorAll('[data-wpcy-catalog-filter]').forEach(function (box) {
			const chips = box.querySelectorAll('[data-wpcy-cat]');
			const items = box.querySelectorAll('[data-wpcy-cat-item]');
			chips.forEach(function (chip) {
				chip.addEventListener('click', function () {
					const cat = chip.getAttribute('data-wpcy-cat') || 'all';
					chips.forEach(function (c) { c.classList.toggle('is-active', c === chip); });
					items.forEach(function (it) {
						const match = cat === 'all' || it.getAttribute('data-wpcy-cat-item') === cat;
						it.hidden = !match;
					});
				});
			});
		});

		const auditCard = document.querySelector('[data-wpcy-audit-card]');
		if (auditCard) {
			const scoreEl = auditCard.querySelector('[data-wpcy-audit-score]');
			const fixBtn = auditCard.querySelector('[data-wpcy-audit-fix]');
			const refreshBtn = auditCard.querySelector('[data-wpcy-audit-refresh]');
			const summaryFoot = auditCard.querySelector('[data-wpcy-audit-summary]');

			function renderAuditSnapshot(audit) {
				if (!audit || !Array.isArray(audit.items)) return;
				const score = Number(audit.score) || 0;
				const tone = audit.status || 'ok';
				const fixCount = Number(audit.fixable_count) || 0;
				if (scoreEl) {
					scoreEl.className = 'pill ' + tone;
					scoreEl.textContent = score + ' 分';
				}
				if (fixBtn) {
					fixBtn.disabled = fixCount === 0;
					fixBtn.textContent = fixCount > 0 ? ('自动修复（' + fixCount + ' 项）') : '已全部优化';
					fixBtn.classList.toggle('btn-primary', fixCount > 0);
					fixBtn.classList.toggle('btn-secondary', fixCount === 0);
				}
				audit.items.forEach(function (it) {
					const row = auditCard.querySelector('[data-wpcy-audit-item="' + it.id + '"]');
					if (!row) return;
					const pill = row.querySelector('.pill');
					if (pill) {
						pill.className = 'pill ' + (it.status || 'mute');
						pill.textContent = it.pill || '';
					}
					const desc = row.querySelector('.d');
					if (desc && it.detail) {
						desc.textContent = it.detail;
					}
					const tipPop = row.querySelector('.wenpai-tip__pop');
					if (tipPop && it.detail) {
						tipPop.textContent = it.detail;
					}
				});
				if (summaryFoot) {
					const metaEl = summaryFoot.querySelector('.meta') || summaryFoot.firstElementChild;
					if (metaEl) {
						metaEl.textContent = fixCount > 0
							? ('发现 ' + fixCount + ' 项可自动优化的国内化配置，自动修复不影响第三方插件。')
							: '国内化核心配置已就绪，修复动作始终可逆。';
					}
				}
			}

			if (fixBtn) {
				fixBtn.addEventListener('click', function () {
					fixBtn.classList.add('is-busy');
					fixBtn.disabled = true;
					api('/tools/audit/fix', { method: 'POST' })
						.then(function (res) {
							if (res && res.audit) {
								renderAuditSnapshot(res.audit);
							}
							const before = res && typeof res.before_score === 'number' ? res.before_score : 0;
							const after = res && typeof res.after_score === 'number' ? res.after_score : before;
							const cnt = res && typeof res.fixed_count === 'number' ? res.fixed_count : 0;
							showToast(
								cnt > 0
									? ('已自动修复 ' + cnt + ' 项配置，国内化体检评分 ' + before + ' → ' + after + ' 分')
									: '当前配置已就绪，无需额外修复',
								'ok'
							);
						})
						.catch(function (err) {
							showToast((err && err.message) || '自动修复未完成，请稍后重试', 'bad');
							fixBtn.disabled = false;
						})
						.finally(function () {
							fixBtn.classList.remove('is-busy');
						});
				});
			}

			if (refreshBtn) {
				refreshBtn.addEventListener('click', function () {
					refreshBtn.classList.add('is-busy');
					refreshBtn.disabled = true;
					api('/tools/audit')
						.then(function (res) {
							renderAuditSnapshot(res);
							showToast('国内化体检结果已刷新', 'ok');
						})
						.catch(function (err) {
							showToast((err && err.message) || '刷新体检结果失败，请稍后重试', 'bad');
						})
						.finally(function () {
							refreshBtn.classList.remove('is-busy');
							refreshBtn.disabled = false;
						});
				});
			}
		}

		const secCard = document.querySelector('[data-wpcy-security-card]');
		const secBtns = document.querySelectorAll('[data-wpcy-action="security-scan"]');
		if (secCard && secBtns.length) {
			const checkedEl = secCard.querySelector('[data-wpcy-security-checked]');
			const findingsWrap = document.querySelector('[data-wpcy-security-findings]');

			function renderSecuritySnapshot(snap) {
				if (!snap || !Array.isArray(snap.items)) return;
				if (checkedEl && snap.checked_at) {
					checkedEl.textContent = '上次自检：' + snap.checked_at;
				}
				snap.items.forEach(function (it) {
					const row = secCard.querySelector('[data-wpcy-security-item="' + it.id + '"]');
					if (!row) return;
					const right = row.querySelector('.r');
					if (right) {
						const valEl = right.querySelector('.meta');
						if (valEl && typeof it.value === 'string') {
							valEl.textContent = it.value;
						}
						const pill = right.querySelector('.pill');
						if (pill) {
							pill.className = 'pill ' + (it.state || 'mute');
							pill.textContent = it.pill || '';
						}
					}
					const tipPop = row.querySelector('.wenpai-tip__pop');
					if (tipPop && typeof it.tip === 'string') {
						tipPop.textContent = it.tip;
					}
				});
				if (findingsWrap) {
					const list = Array.isArray(snap.findings) ? snap.findings : [];
					const secTab = document.querySelector('.wenpai-subnav a[href*="section=security"]');
					if (secTab) {
						let badge = secTab.querySelector('.wenpai-subnav__badge, .badge, .pill');
						if (list.length > 0) {
							if (!badge) {
								badge = document.createElement('span');
								badge.className = 'badge';
								secTab.appendChild(badge);
							}
							badge.textContent = String(list.length);
						} else if (badge) {
							badge.remove();
						}
					}
					findingsWrap.textContent = '';
					if (list.length) {
						const card = document.createElement('section');
						card.className = 'card';
						const head = document.createElement('div');
						head.className = 'card-head';
						const h = document.createElement('h2');
						h.textContent = '待核查安全明细（' + list.length + ' 项）';
						head.appendChild(h);
						card.appendChild(head);
						list.forEach(function (f) {
							const row = document.createElement('div');
							row.className = 'simple-row is-static';
							const body = document.createElement('div');
							const t = document.createElement('div');
							t.className = 't';
							t.textContent = f.target || '';
							const d = document.createElement('div');
							d.className = 'd';
							d.textContent = f.summary || '';
							body.appendChild(t);
							body.appendChild(d);
							const r = document.createElement('div');
							r.className = 'r';
							const p = makePill('bad', f.category === 'wp_integrity' ? '核心文件差异' : '依赖漏洞告警');
							r.appendChild(p);
							row.appendChild(body);
							row.appendChild(r);
							card.appendChild(row);
						});
						findingsWrap.appendChild(card);
					}
				}
			}

			secBtns.forEach(function (secBtn) {
				secBtn.addEventListener('click', function () {
					secBtns.forEach(function (b) {
						b.classList.add('is-busy');
						b.disabled = true;
					});
					api('/diagnostics/security/run', { method: 'POST' })
						.then(function (snap) {
							renderSecuritySnapshot(snap);
							const cnt = snap && Array.isArray(snap.findings) ? snap.findings.length : 0;
							showToast(
								cnt > 0
									? ('安全自检完成，发现 ' + cnt + ' 项待核查明细')
									: '运行时与安全自检已完成，未发现异常',
								cnt > 0 ? 'warn' : 'ok'
							);
						})
						.catch(function (err) {
							showToast((err && err.message) || '安全自检未能完成，请稍后重试', 'bad');
						})
						.finally(function () {
							secBtns.forEach(function (b) {
								b.classList.remove('is-busy');
								b.disabled = false;
							});
						});
				});
			});
		}

		document.querySelectorAll('[data-wpcy-tool]').forEach(function (toolBtn) {
			toolBtn.addEventListener('click', function () {
				const kind = toolBtn.getAttribute('data-wpcy-tool');
				if (kind === 'toggle-maintenance' && toolBtn.hasAttribute('data-wenpai-confirm') && !toolBtn.hasAttribute('data-wenpai-confirm-bypass')) {
					return;
				}
				toolBtn.disabled = true;
				toolBtn.classList.add('is-busy');

				if (kind === 'flush-updates') {
					Promise.all([
						api('/tools/catalog/refresh', { method: 'POST' }).catch(function () {}),
						api('/diagnostics/run', { method: 'POST' })
					]).then(function () {
						showToast('更新、目录与镜像检测缓存已刷新', 'ok');
					}).catch(function (err) {
						showToast((err && err.message) || '刷新缓存失败，请稍后重试', 'bad');
					}).finally(function () {
						toolBtn.disabled = false;
						toolBtn.classList.remove('is-busy');
					});
				} else if (kind === 'clear-transients') {
					api('/tools/clear-transients', { method: 'POST' }).then(function (res) {
						const deleted = res && typeof res.deleted === 'number' ? res.deleted : 0;
						showToast(
							deleted > 0
								? ('已清理 ' + deleted + ' 条过期瞬态缓存并刷新对象缓存')
								: '未发现过期瞬态缓存，已刷新对象缓存',
							'ok'
						);
					}).catch(function (err) {
						showToast((err && err.message) || '清理瞬态缓存失败，请稍后重试', 'bad');
					}).finally(function () {
						toolBtn.disabled = false;
						toolBtn.classList.remove('is-busy');
					});
				} else if (kind === 'reset-fallback') {
					api('/diagnostics/run', { method: 'POST' }).then(function () {
						showToast('回退锁定已重置并完成重测', 'ok');
					}).catch(function (err) {
						showToast((err && err.message) || '重置回退失败，请稍后重试', 'bad');
					}).finally(function () {
						toolBtn.disabled = false;
						toolBtn.classList.remove('is-busy');
					});
				} else if (kind === 'toggle-maintenance') {
					const nextOn = toolBtn.getAttribute('data-wpcy-maint-state') !== '1';
					api('/tools/maintenance', { method: 'POST', body: { enabled: nextOn } }).then(function (res) {
						const active = !!(res && res.enabled);
						toolBtn.setAttribute('data-wpcy-maint-state', active ? '1' : '0');
						toolBtn.textContent = active ? '关闭维护' : '开启维护';
						toolBtn.classList.toggle('btn-secondary', active);
						toolBtn.classList.toggle('btn-danger', !active);
						if (active) {
							toolBtn.removeAttribute('data-wenpai-confirm');
							toolBtn.removeAttribute('data-wenpai-confirm-title');
							toolBtn.removeAttribute('data-wenpai-confirm-ok');
							toolBtn.removeAttribute('data-wenpai-confirm-primary');
						} else {
							toolBtn.setAttribute('data-wenpai-confirm', '开启后，未登录的前台访客将看到 HTTP 503 维护提示；管理员登录、后台、REST API 与计划任务不受影响。确定现在开启？');
							toolBtn.setAttribute('data-wenpai-confirm-title', '开启前台维护模式');
							toolBtn.setAttribute('data-wenpai-confirm-ok', '开启维护');
							toolBtn.setAttribute('data-wenpai-confirm-primary', '1');
						}
						const row = toolBtn.closest('[data-wpcy-maint-row]');
						const pill = row && row.querySelector('[data-wpcy-maint-pill]');
						if (pill) {
							pill.className = 'pill ' + (active ? 'warn' : 'mute');
							pill.textContent = active ? '维护中' : '未开启';
						}
						const ico = row && row.querySelector('.wenpai-row-ico');
						if (ico) {
							ico.classList.toggle('warn', active);
						}
						showToast(
							active
								? '已开启前台维护模式（管理员后台不受影响）'
								: '已关闭维护模式，前台恢复正常访问',
							'ok'
						);
					}).catch(function (err) {
						showToast((err && err.message) || '切换维护模式失败，请稍后重试', 'bad');
					}).finally(function () {
						toolBtn.disabled = false;
						toolBtn.classList.remove('is-busy');
					});
				} else if (kind === 'site-snapshot') {
					api('/tools/snapshot').then(function (res) {
						const text = (res && res.text) ? String(res.text) : '';
						if (!text) {
							throw new Error('环境快照生成为空');
						}
						return copyTextToClipboard(text).then(function () {
							showToast(
								'已复制环境快照（WP ' + (res.wp_version || '-') + ' / PHP ' + (res.php_version || '-') + ' / ' + (res.active_plugins || 0) + ' 款插件）',
								'ok'
							);
						});
					}).catch(function (err) {
						showToast((err && err.message) || '复制环境快照失败，请稍后重试', 'bad');
					}).finally(function () {
						toolBtn.disabled = false;
						toolBtn.classList.remove('is-busy');
					});
				} else {
					toolBtn.disabled = false;
					toolBtn.classList.remove('is-busy');
				}
			});
		});

		document.querySelectorAll('[data-wpcy-bundle-install]').forEach(function (bundleBtn) {
			bundleBtn.addEventListener('click', function () {
				const raw = String(bundleBtn.getAttribute('data-wpcy-bundle-install') || '');
				const slugs = raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
				if (!slugs.length) return;
				const origLabel = bundleBtn.textContent;
				bundleBtn.disabled = true;
				bundleBtn.classList.add('is-busy');

				let installed = 0;
				let failed = 0;
				let chain = Promise.resolve();
				slugs.forEach(function (slug, idx) {
					chain = chain.then(function () {
						bundleBtn.textContent = '正在安装 ' + (idx + 1) + '/' + slugs.length + '…';
						return api('/suite/install', { method: 'POST', body: { slug: slug } })
							.then(function () { installed += 1; })
							.catch(function () { failed += 1; });
					});
				});
				chain.finally(function () {
					bundleBtn.classList.remove('is-busy');
					if (failed === 0 && installed > 0) {
						bundleBtn.textContent = '已全部启用';
						const row = bundleBtn.closest('[data-wpcy-bundle-row]');
						const pill = row && row.querySelector('.pill');
						if (pill) {
							pill.className = 'pill ok';
							pill.textContent = '已全部启用';
						}
						if (typeof window.wenpaiToast === 'function') {
							window.wenpaiToast('组合装机包 ' + installed + ' 款组件已安装并启用，正在刷新…', 'ok');
						}
						window.setTimeout(function () { window.location.reload(); }, 900);
					} else {
						bundleBtn.disabled = false;
						bundleBtn.textContent = origLabel;
						const msg = installed > 0
							? ('已安装 ' + installed + ' 款，' + failed + ' 款失败，请稍后重试')
							: '组合安装未完成，请检查服务器写入权限或稍后重试';
						showToast(msg, 'bad');
					}
				});
			});
		});

		const svcScreen = document.querySelector('[data-wpcy-screen="services"]');
		if (svcScreen) {
			api('/diagnostics').then(function (data) {
				const targets = Array.isArray(data && data.targets) ? data.targets : [];
				const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
				const lblWporg = isWl ? '国内镜像' : 'WenPai.org';
				const lblPub = isWl ? '公共静态库' : 'adminCDN';
				const lblAva = isWl ? '公共头像' : 'Cravatar';
				const map = {
					'api.wenpai.net': ['wporg', lblWporg],
					'cdnjs.admincdn.com': ['admincdn', lblPub],
					'cravatar.com': ['cravatar', lblAva],
					'cn.cravatar.com': ['cravatar', lblAva],
					wporg_mirror: ['wporg', lblWporg],
					public_assets: ['admincdn', lblPub],
					cravatar: ['cravatar', lblAva]
				};
				targets.forEach(function (t) {
					const m = t && map[t.target];
					if (!m || typeof t.latency_ms !== 'number' || t.latency_ms <= 0) return;
					const el = svcScreen.querySelector('[data-wpcy-core-metric-text="' + m[0] + '"]');
					const sw = svcScreen.querySelector('[data-wpcy-service-toggle="' + m[0] + '"]');
					if (el && sw && sw.checked) {
						el.textContent = Math.round(t.latency_ms) + ' ms · ' + m[1];
					}
				});
			}).catch(function () {});
		}

		document.querySelectorAll('[data-wpcy-service-toggle]').forEach(function (input) {
			input.addEventListener('change', function () {
				const id = input.getAttribute('data-wpcy-service-toggle');
				const on = input.checked;
				const card = input.closest('[data-wpcy-core-card]');
				const iconEl = card && card.querySelector('.tile, .wenpai-row-ico');
				const dotEl = card && card.querySelector('.wenpai-module-card__dot');
				const metricEl = card && card.querySelector('[data-wpcy-core-metric-text]');
				const labelEl = input.parentElement && input.parentElement.querySelector('.wenpai-switch__state');

				let patch = {};
				let nextMetric = '';
				const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
				if (id === 'wporg') {
					patch = { connectivity: { wordpress_org: on ? 'auto' : 'off' } };
					nextMetric = on ? (isWl ? '国内加速镜像 · 异常自动回退' : 'WenPai.org 镜像 · 异常自动回退') : '直连 WordPress.org 官方源';
				} else if (id === 'admincdn') {
					const defaultScope = typeof kit.defaultPublicAssetsScope === 'function' ? kit.defaultPublicAssetsScope() : 'both';
					const nextScope = on ? defaultScope : 'off';
					patch = { connectivity: { public_assets: { scope: nextScope } } };
					nextMetric = on ? (nextScope === 'admin' ? '仅后台加速' : '后台与前台同时加速') : '未开启';
				} else if (id === 'cravatar') {
					patch = { connectivity: { avatar: on ? 'cravatar_cn' : 'off' } };
					nextMetric = on ? (isWl ? '国内加速线路' : 'Cravatar 中国线路') : '未开启（原始 Gravatar）';
				} else if (id === 'noise') {
					patch = { connectivity: { heartbeat: on ? 'on' : 'off', dashboard_feeds: on ? 'block' : 'allow' } };
					nextMetric = on ? '心跳降频与外部源屏蔽已生效' : '保持 WordPress 默认行为';
				}

				if (labelEl) labelEl.textContent = on ? '已开启' : '未开启';
				if (iconEl) iconEl.classList.toggle('accent', on);
				if (dotEl) dotEl.classList.toggle('is-ok', on);
				if (metricEl && nextMetric) metricEl.textContent = nextMetric;

				api('/settings', { method: 'PUT', body: patch })
					.then(function () {
						showToast('已保存', 'ok');
					})
					.catch(function (err) {
						input.checked = !on;
						if (labelEl) labelEl.textContent = input.checked ? '已开启' : '未开启';
						if (iconEl) iconEl.classList.toggle('accent', input.checked);
						notify('bad', err.message || '暂时无法保存设置，请稍后重试。');
					});
			});
		});
	}

	kit.registerInit(initDiagnoseAndServices);
	kit.registerInit(helpers.initSiteBlocklist);
	kit.registerInit(helpers.initUrlTester);
	kit.registerInit(helpers.initOutboundOverview);
})();
