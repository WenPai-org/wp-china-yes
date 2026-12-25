/**
 * WPCY 4.0 Overview screen progressive enhancement: stat hub, trend chart,
 * latency metric tiles, events/news tag feed, and quick tools.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const api = kit.api;
	const notify = kit.notify;
	const showToast = kit.showToast;
	const setStatbarCell = kit.setStatbarCell;
	const formatShortTime = kit.formatShortTime;
	const formatShortDate = kit.formatShortDate;
	const copyTextToClipboard = kit.copyTextToClipboard;
	const helpers = window.__wpcyAdminOverviewHelpers;
	if (!helpers) return;
	const renderTrendSvg = helpers.renderTrendSvg;
	const setMetricTile = helpers.setMetricTile;
	const applyTargetsToOverview = helpers.applyTargetsToOverview;
	const measureOverviewBrowser = helpers.measureOverviewBrowser;
	const eventMeta = helpers.eventMeta;
	const buildTagFeedRow = helpers.buildTagFeedRow;
	const wrapScrollableFeed = helpers.wrapScrollableFeed;
	const syncMaintenanceTile = helpers.syncMaintenanceTile;

	function initOverview() {
		const statsEl = document.querySelector('[data-wpcy-stats]');
		const trendEl = document.querySelector('[data-wpcy-trend]');
		const trendSumEl = document.querySelector('[data-wpcy-trend-summary]');
		const trendLegendEl = document.querySelector('[data-wpcy-trend-legend]');
		const tilesEl = document.querySelector('[data-wpcy-latency]');
		const quotasEl = document.querySelector('[data-wpcy-quotas]');
		const checkedAtEl = document.querySelector('[data-wpcy-checked-at]');
		const probeBtn = document.querySelector('[data-wpcy-overview-probe]');
		const eventsEl = document.querySelector('[data-wpcy-events]');
		const newsEl = document.querySelector('[data-wpcy-news]');
		const feedCardEl = document.querySelector('[data-wpcy-feed-card]');
		const newsManageEl = document.querySelector('[data-wpcy-news-manage]');
		const migEl = document.querySelector('[data-wpcy-migration-banner]');

		let cachedEvents = [];
		let cachedNotices = [];
		let ssrSugNodes = eventsEl ? Array.prototype.slice.call(eventsEl.querySelectorAll('li[data-wpcy-sug-row]')) : [];

		if (statsEl || trendEl) {
			api('/stats?days=7').then(function (data) {
				const totals = (data && data.totals) ? data.totals : {};
				const wporgCnt = Number(totals.wporg_rewrites) || 0;
				const pubCnt = Number(totals.public_asset_rewrites) || 0;
				const avaCnt = Number(totals.avatar_rewrites) || 0;
				const totalAcc = wporgCnt + pubCnt + avaCnt;
				if (statsEl) {
					setStatbarCell(statsEl, 0, totalAcc, '次');
					setStatbarCell(statsEl, 2, avaCnt, '次');
					setStatbarCell(statsEl, 3, Number(totals.blocked_outbound) || 0, '次');
				}
				if (trendSumEl) {
					trendSumEl.textContent = '累计 ' + totalAcc + ' 次请求';
				}
				if (trendLegendEl) {
					const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
					trendLegendEl.textContent = totalAcc > 0
						? ('静态库 ' + pubCnt + ' 次 · ' + (isWl ? '公共头像 ' : 'Cravatar 头像 ') + avaCnt + ' 次 · 更新镜像 ' + wporgCnt + ' 次')
						: '等待首批加速请求 · 产生访问后按日汇总';
				}
				if (quotasEl && pubCnt > 0) {
					const firstNum = quotasEl.querySelector('.wenpai-quota-item__num');
					if (firstNum && /(?:基础)?免费额度/.test(firstNum.textContent || '')) {
						firstNum.textContent = '近 7 日 ' + pubCnt + ' 次加速';
					}
				}
				if (trendEl) {
					const plot = trendEl.querySelector('.wenpai-chart__plot') || trendEl;
					plot.innerHTML = renderTrendSvg(data && data.series);
				}
			}).catch(function () {});
		}


		ssrSugNodes.forEach(function (li) {
			const sugId = li.getAttribute('data-wpcy-sug-row') || '';
			const fixBtn = li.querySelector('[data-wpcy-fix-sug]');
			if (fixBtn) {
				fixBtn.addEventListener('click', function () {
					const fixKind = fixBtn.getAttribute('data-wpcy-fix-sug');
					let patch = null;
					let okMsg = '已开启';
					if (fixKind === 'dashboard_feeds') {
						patch = { connectivity: { dashboard_feeds: 'block' } };
						okMsg = '已开启仪表盘高速动态小工具替换';
					} else if (fixKind === 'wporg_mirror') {
						patch = { connectivity: { wordpress_org: 'auto' } };
						okMsg = '已开启国内更新镜像加速';
					} else if (fixKind === 'public_assets') {
						patch = { connectivity: { public_assets: { scope: 'both' } } };
						okMsg = '已开启公共静态库国内加速';
					}
					if (patch) {
						fixBtn.disabled = true;
						api('/settings', { method: 'PUT', body: patch })
							.then(function () {
								ssrSugNodes = ssrSugNodes.filter(function (n) { return n !== li; });
								renderEventsAndNews();
								showToast(okMsg, 'ok');
							})
							.catch(function (err) {
								fixBtn.disabled = false;
								notify('bad', err.message);
							});
					}
				});
			}
			const disBtn = li.querySelector('[data-wpcy-dismiss-sug]');
			if (disBtn && sugId) {
				disBtn.addEventListener('click', function () {
					api('/announcements/' + encodeURIComponent(sugId) + '/dismiss', { method: 'POST' })
						.finally(function () {
							ssrSugNodes = ssrSugNodes.filter(function (n) { return n !== li; });
							renderEventsAndNews();
						});
				});
			}
		});

		function renderEventsAndNews() {
			if (eventsEl) {
				const ul = document.createElement('ul');
				ul.className = 'wenpai-tag-feed';
				ssrSugNodes.forEach(function (li) {
					ul.appendChild(li);
				});
				const pinned = cachedNotices.find(function (n) {
					return n && (n.pinned || n.tone === 'warn' || n.category === 'security');
				});
				if (pinned) {
					ul.appendChild(buildTagFeedRow(
						'通知',
						pinned.tone === 'warn' ? 'warn' : 'accent',
						pinned.title || pinned.message || '重要维护通知',
						pinned.url || '',
						'',
						formatShortDate(pinned.published_at || pinned.date || ''),
						function () {
							api('/announcements/' + encodeURIComponent(pinned.id) + '/dismiss?per_page=15', { method: 'POST' })
								.finally(function () {
									cachedNotices = cachedNotices.filter(function (n) { return n.id !== pinned.id; });
									renderEventsAndNews();
								});
						}
					));
				}
				let lastDedupeKey = '';
				cachedEvents.slice(0, 20).forEach(function (ev) {
					const rawType = ev.type || '';
					const meta = eventMeta[rawType] || { tag: '记录', tone: '', text: '运行状态记录' };
					let rowTitle = String(ev.title || meta.text || ev.summary || rawType)
						.replace(/([\u4e00-\u9fa5])\s+([\u4e00-\u9fa5])/g, '$1$2')
						.trim();
					const detail = String(ev.detail || '').trim();
					if ((rawType === 'first_check' || /首次线路检查/.test(rowTitle)) && detail && detail.length <= 16) {
						rowTitle = rowTitle.replace(/^首次线路检查完成$/, '线路巡检完成') + ' · ' + detail;
					}
					const dedupeKey = rawType + '|' + rowTitle;
					if (dedupeKey === lastDedupeKey) {
						return;
					}
					lastDedupeKey = dedupeKey;
					ul.appendChild(buildTagFeedRow(
						meta.tag,
						meta.tone,
						rowTitle,
						'',
						'',
						formatShortTime(ev.at || ev.when || ''),
						null
					));
				});
				if (!ul.children.length) {
					ul.appendChild(buildTagFeedRow('就绪', '', '各加速通道正按当前站点策略平稳运行', '', '', '', null));
				}
				eventsEl.innerHTML = '';
				eventsEl.appendChild(wrapScrollableFeed(ul));
			}

			if (newsEl) {
				const ul = document.createElement('ul');
				ul.className = 'wenpai-tag-feed';
				const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
				if (!cachedNotices.length) {
					if (isWl) {
						ul.appendChild(buildTagFeedRow('动态', 'accent', '当前没有未读公告与维护通知', '', '', '', null));
					} else {
						ul.appendChild(buildTagFeedRow('茶馆', 'accent', '当前没有未读社区动态与维护通知', 'https://wptea.com/', '', '', null));
					}
				} else {
					cachedNotices.slice(0, 15).forEach(function (item) {
						const src = item.source || '';
						const tag = item.category === 'release'
							? '版本'
							: (item.tone === 'warn'
								? '公告'
								: (src === 'wptea' ? (isWl ? '动态' : '茶馆') : (src === 'one' ? '官方' : '动态')));
						const tone = item.tone === 'warn' ? 'warn' : ((tag === '版本' || tag === '茶馆') ? 'accent' : '');
						ul.appendChild(buildTagFeedRow(
							tag,
							tone,
							item.title || item.message || '社区更新动态',
							item.url || '',
							'',
							formatShortDate(item.published_at || item.date || ''),
							item.id ? function () {
								api('/announcements/' + encodeURIComponent(item.id) + '/dismiss?per_page=15', { method: 'POST' })
									.finally(function () {
										cachedNotices = cachedNotices.filter(function (n) { return n.id !== item.id; });
										renderEventsAndNews();
									});
							} : null
						));
					});
				}
				newsEl.innerHTML = '';
				newsEl.appendChild(wrapScrollableFeed(ul));
			}
		}

		function loadEvents() {
			if (!eventsEl) return;
			api('/events?per_page=20').then(function (data) {
				cachedEvents = Array.isArray(data && data.events) ? data.events : [];
				renderEventsAndNews();
			}).catch(function () {
				renderEventsAndNews();
			});
		}

		loadEvents();

		if (eventsEl || quotasEl) {
			api('/binding').then(function (snap) {
				if (snap && (snap.status === 'bound' || snap.state === 'bound')) {
					const prevLen = ssrSugNodes.length;
					ssrSugNodes = ssrSugNodes.filter(function (li) { return li.getAttribute('data-wpcy-sug-row') !== 'sug.passport'; });
					const quotaTab = document.querySelector('[data-wenpai-tabs="wpcy-side"] [data-wenpai-tab="quota"]');
					if (quotaTab) {
						const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
						quotaTab.setAttribute('data-wenpai-foot-meta', isWl ? '已关联云端账号 · 额度自动同步' : '已关联文派云通行证 · 额度自动同步');
					}
					if (ssrSugNodes.length !== prevLen) {
						renderEventsAndNews();
					}
				}
			}).catch(function () {});
		}

		if (feedCardEl && feedCardEl.getAttribute('data-wpcy-news-enabled') !== '0') {
			api('/announcements?per_page=15').then(function (data) {
				cachedNotices = Array.isArray(data && data.items) ? data.items : [];
				renderEventsAndNews();
			}).catch(function () {
				renderEventsAndNews();
			});
		}

		document.addEventListener('wenpai:tab-change', function (e) {
			if (newsManageEl && e.detail && e.detail.group === 'wpcy-feed') {
				newsManageEl.hidden = e.detail.tab !== 'news';
			}
		});

		function triggerOverviewProbe(toastMsg) {
			if (probeBtn) {
				probeBtn.classList.add('is-busy');
				probeBtn.setAttribute('aria-busy', 'true');
				probeBtn.disabled = true;
			}
			if (checkedAtEl) checkedAtEl.textContent = '测速中…';
			setMetricTile(tilesEl, 'browser', null, '', '测速中…');
			return Promise.all([
				api('/diagnostics/run', { method: 'POST' }),
				measureOverviewBrowser(tilesEl)
			]).then(function (res) {
				const fresh = res[0];
				applyTargetsToOverview(fresh && fresh.targets, statsEl, tilesEl, checkedAtEl);
				if (checkedAtEl) checkedAtEl.textContent = '刚刚更新 · 自动回退';
				loadEvents();
				if (toastMsg) {
					showToast(toastMsg, 'ok');
				}
			}).catch(function (err) {
				notify('bad', err.message || '节点测速未完成，请稍后重试。');
			}).finally(function () {
				if (probeBtn) {
					probeBtn.classList.remove('is-busy');
					probeBtn.removeAttribute('aria-busy');
					probeBtn.disabled = false;
				}
			});
		}

		if (tilesEl) {
			measureOverviewBrowser(tilesEl);
		}

		if (statsEl || tilesEl) {
			api('/diagnostics').then(function (data) {
				const targets = Array.isArray(data && data.targets) ? data.targets : [];
				if (targets.length) {
					applyTargetsToOverview(targets, statsEl, tilesEl, checkedAtEl);
				} else {
					api('/diagnostics/run', { method: 'POST' }).then(function (fresh) {
						applyTargetsToOverview(fresh && fresh.targets, statsEl, tilesEl, checkedAtEl);
						loadEvents();
					}).catch(function () {});
				}
			}).catch(function () {});
		}

		if (probeBtn) {
			probeBtn.addEventListener('click', function () {
				triggerOverviewProbe('节点测速已更新');
			});
		}

		const dismissFleetBtn = document.querySelector('[data-wpcy-dismiss-fleet="1"]');
		if (dismissFleetBtn) {
			dismissFleetBtn.addEventListener('click', function () {
				if (dismissFleetBtn.disabled) return;
				dismissFleetBtn.disabled = true;
				api('/tools/dismiss-fleet-promo', { method: 'POST' })
					.then(function () {
						showToast('已隐藏该多站推荐提示', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						dismissFleetBtn.disabled = false;
						notify('bad', (err && err.message) || '操作未完成，请稍后重试。');
					});
			});
		}

		document.querySelectorAll('[data-wpcy-quick]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const kind = btn.getAttribute('data-wpcy-quick');
				if (kind === 'flush-updates') {
					api('/tools/catalog/refresh', { method: 'POST' }).catch(function () {});
					triggerOverviewProbe('更新、目录与镜像检测缓存已刷新');
				} else if (kind === 'reset-fallback') {
					triggerOverviewProbe('回退锁定已重置并完成重测');
				} else if (kind === 'scan-outbound') {
					measureOverviewBrowser(tilesEl).then(function () {
						showToast('静态源与访客侧可达性检测完成', 'ok');
					});
				} else if (kind === 'copy-report') {
					const summary = [
						'Plugin: WenPai Leaf 4.0',
						'Stats: ' + (trendSumEl ? trendSumEl.textContent : ''),
						'Status: ' + (checkedAtEl ? checkedAtEl.textContent : '')
					].join('\n');
					copyTextToClipboard(summary).then(function () {
						showToast('脱敏诊断摘要已复制', 'ok');
					}).catch(function () {
						showToast('复制失败，请检查浏览器剪贴板权限', 'bad');
					});
				} else if (kind === 'clear-transients') {
					btn.disabled = true;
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
						btn.disabled = false;
					});
				} else if (kind === 'toggle-maintenance') {
					if (btn.hasAttribute('data-wenpai-confirm') && !btn.hasAttribute('data-wenpai-confirm-bypass')) {
						return;
					}
					const nextOn = btn.getAttribute('data-wpcy-maint-state') !== '1';
					btn.disabled = true;
					api('/tools/maintenance', { method: 'POST', body: { enabled: nextOn } }).then(function (res) {
						const active = !!(res && res.enabled);
						syncMaintenanceTile(btn, active);
						showToast(
							active
								? '已开启前台维护模式（管理员后台不受影响）'
								: '已关闭维护模式，前台恢复正常访问',
							'ok'
						);
					}).catch(function (err) {
						showToast((err && err.message) || '切换维护模式失败，请稍后重试', 'bad');
					}).finally(function () {
						btn.disabled = false;
					});
				} else if (kind === 'site-snapshot') {
					btn.disabled = true;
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
						btn.disabled = false;
					});
				} else if (kind === 'reserved-slot') {
					const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
					showToast(isWl ? '快捷工具预留位，后续版本按需接入' : '文派轻便工具箱预留位，后续版本按需接入', 'ok');
				}
			});
		});

		if (migEl) {
			api('/migration/report').then(function (rep) {
				if (!rep || rep.status === 'none') return;
				migEl.hidden = false;
				const div = document.createElement('div');
				div.className = 'notice info';
				const ver = rep.source_version ? ' ' + rep.source_version : '';
				const migratedCount = Array.isArray(rep.migrated) ? rep.migrated.length : 0;
				const span = document.createElement('span');
				const brand = typeof kit.brandName === 'function' ? kit.brandName() : '文派叶子';
				span.textContent = '已从旧版' + brand + ver + ' 平滑导入 ' + migratedCount + ' 项兼容设置，原有配置已自动留存备份。';
				div.appendChild(span);
				migEl.appendChild(div);
			}).catch(function () {});
		}
	}

	kit.registerInit(initOverview);
})();
