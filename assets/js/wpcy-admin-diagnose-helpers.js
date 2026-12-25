/**
 * WPCY 4.0 Diagnose probes, Site Blocklist, URL Tester, and Outbound Overview helpers.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const api = kit.api;
	const makePill = kit.makePill;
	const notify = kit.notify;
	const updateStatusListRow = kit.updateStatusListRow;

	function renderServerTargets(srvList, targets) {
		if (!srvList || !Array.isArray(targets) || !targets.length) return;
		const map = {};
		targets.forEach(function (t) { if (t && t.target) map[t.target] = t; });
		const picks = [
			map['api.wenpai.net'],
			map['downloads.wenpai.net'],
			map['cravatar.com'] || map['cn.cravatar.com'] || targets.find(function (t) { return t && /cravatar/i.test(t.target); }),
			map['cdnjs.admincdn.com'] || map['jsd.admincdn.com']
		];
		picks.forEach(function (item, idx) {
			if (!item) return;
			const ms = item.latency_ms != null ? (item.latency_ms + 'ms') : '—';
			const state = item.result === 'ok' ? 'ok' : (item.result === 'fallback' ? 'warn' : 'bad');
			const label = item.result === 'ok' ? '已连接' : (item.result === 'fallback' ? '已回退' : '未连接');
			updateStatusListRow(srvList, idx, ms, state, label);
		});
	}

	async function runBrowserProbes(browserList) {
		if (!browserList) return;
		const probes = [
			{ idx: 0, url: 'https://cn.cravatar.com/avatar/00000000000000000000000000000000?d=mp&s=16' },
			{ idx: 1, url: 'https://cdnjs.admincdn.com/ajax/libs/jquery/3.7.1/jquery.min.js' },
			{ idx: 2, url: 'https://cn.windfonts.com/' },
			{ idx: 3, url: 'https://cdn.motucloud.com/healthz' },
			{ idx: 4, url: 'https://captcha.wenpai.net/healthz' }
		];
		for (let i = 0; i < probes.length; i++) {
			const p = probes[i];
			const t0 = performance.now();
			try {
				await fetch(p.url, { mode: 'no-cors', cache: 'no-store' });
				const ms = Math.max(1, Math.round(performance.now() - t0));
				const state = ms > 1000 ? 'warn' : 'ok';
				const label = ms > 1000 ? '响应偏慢' : '已连接';
				updateStatusListRow(browserList, p.idx, ms + 'ms', state, label);
			} catch (e) {
				updateStatusListRow(browserList, p.idx, '连接超时', 'bad', '未连接');
			}
		}
	}

	function initSiteBlocklist() {
		const root = document.querySelector('[data-wpcy-blocklist]');
		if (!root) return;
		const chk = root.querySelector('[data-wpcy-bl-enabled]');
		const hostInput = root.querySelector('[data-wpcy-bl-host]');
		const matchSelect = root.querySelector('[data-wpcy-bl-match]');
		const noteInput = root.querySelector('[data-wpcy-bl-note]');
		const addBtn = root.querySelector('[data-wpcy-bl-add]');
		const listEl = root.querySelector('[data-wpcy-bl-list]');

		let state = { enabled: false, hosts: [] };

		function renderList() {
			if (chk) {
				chk.checked = !!state.enabled;
				const lbl = chk.parentElement && chk.parentElement.querySelector('.wenpai-switch__state');
				if (lbl) lbl.textContent = state.enabled ? '已开启' : '未开启';
			}
			if (!listEl) return;
			listEl.innerHTML = '';
			if (!state.hosts.length) {
				const li = document.createElement('li');
				li.className = 'wpcy-host-item';
				const span = document.createElement('span');
				span.className = 'wpcy-host-item__note';
				span.textContent = '尚未添加自定义拦截域名，需要屏蔽慢源时可在上方输入域名后添加。';
				li.appendChild(span);
				listEl.appendChild(li);
				return;
			}
			state.hosts.forEach(function (item, idx) {
				const li = document.createElement('li');
				li.className = 'wpcy-host-item';
				const main = document.createElement('div');
				main.className = 'wpcy-host-item__main';
				const code = document.createElement('code');
				code.textContent = item.host;
				const badge = makePill('mute', item.match === 'suffix' ? '含子域名' : '精确匹配', false);
				main.appendChild(code);
				main.appendChild(badge);
				if (item.note) {
					const note = document.createElement('span');
					note.className = 'wpcy-host-item__note';
					note.textContent = item.note;
					main.appendChild(note);
				}
				const rm = document.createElement('button');
				rm.type = 'button';
				rm.className = 'btn btn-ghost btn-sm';
				rm.textContent = '移除域名';
				rm.addEventListener('click', function () {
					const next = {
						enabled: state.enabled,
						hosts: state.hosts.filter(function (_, i) { return i !== idx; })
					};
					saveBlocklist(next, '已移除拦截域名。');
				});
				li.appendChild(main);
				li.appendChild(rm);
				listEl.appendChild(li);
			});
		}

		function saveBlocklist(next, msg) {
			api('/site-blocklist', { method: 'PUT', body: next })
				.then(function (saved) {
					state = {
						enabled: !!(saved && saved.enabled),
						hosts: Array.isArray(saved && saved.hosts) ? saved.hosts : []
					};
					renderList();
					if (msg) notify('ok', msg);
				})
				.catch(function (err) {
					renderList();
					const rawMsg = (err && err.message) ? String(err.message) : '';
					if (rawMsg.indexOf('文派服务不可拦截') !== -1 || (err && err.code === 'wpcy_blocklist_protected_host')) {
						notify('warn', '该域名为系统必要服务域名，无法加入拦截表。');
						return;
					}
					notify('bad', rawMsg || '暂时无法保存拦截列表，请稍后重试。');
				});
		}

		api('/site-blocklist').then(function (data) {
			state = {
				enabled: !!(data && data.enabled),
				hosts: Array.isArray(data && data.hosts) ? data.hosts : []
			};
			renderList();
		}).catch(function () {});

		if (chk) {
			chk.addEventListener('change', function () {
				saveBlocklist({ enabled: chk.checked, hosts: state.hosts }, chk.checked ? '已开启自定义外链拦截表。' : '已关闭自定义外链拦截表。');
			});
		}

		if (addBtn) {
			addBtn.addEventListener('click', function () {
				const host = hostInput ? hostInput.value.trim().toLowerCase() : '';
				if (!host) {
					notify('warn', '请先输入需要拦截的域名。');
					return;
				}
				const entry = {
					host: host,
					match: matchSelect ? matchSelect.value : 'exact',
					note: noteInput ? noteInput.value.trim() : ''
				};
				const next = {
					enabled: state.enabled || true,
					hosts: state.hosts.concat([entry])
				};
				saveBlocklist(next, '已添加拦截域名：' + host);
				if (hostInput) hostInput.value = '';
				if (noteInput) noteInput.value = '';
			});
		}

		root.querySelectorAll('[data-wpcy-bl-preset]').forEach(function (chip) {
			chip.addEventListener('click', function () {
				if (hostInput) hostInput.value = chip.getAttribute('data-wpcy-bl-preset') || '';
				if (noteInput) noteInput.value = chip.getAttribute('data-wpcy-bl-preset-note') || '';
				if (hostInput) hostInput.focus();
			});
		});

		const fetchBtn = document.querySelector('[data-wpcy-bl-fetch]');
		const presetsPanel = root.querySelector('[data-wpcy-bl-presets-panel]');
		if (fetchBtn && presetsPanel) {
			function renderPresetsPanel(data) {
				const presets = Array.isArray(data && data.presets) ? data.presets : [];
				const maxHosts = (data && Number(data.max_hosts)) || 20;
				const shujuCnt = (data && Number(data.shuju_feed_count)) || 0;
				const fromShuju = data && data.source === 'wenpai_shuju';
				const existing = {};
				state.hosts.forEach(function (h) {
					if (h && h.host) existing[String(h.host).toLowerCase()] = true;
				});

				presetsPanel.textContent = '';
				presetsPanel.hidden = false;

				const bar = document.createElement('div');
				bar.className = 'wpcy-chips';

				const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
				const info = document.createElement('span');
				info.textContent = fromShuju && shujuCnt > 0
					? ((isWl ? '推荐规则已同步（' : '文派数聚已同步（') + shujuCnt + ' 套公开规则索引）· 点击单条添加：')
					: '推荐慢源与追踪清单 · 点击单条添加：';
				bar.appendChild(info);

				const missingWp = [];
				presets.forEach(function (item) {
					if (!item || !item.host) return;
					const h = String(item.host).toLowerCase();
					const already = !!existing[h];
					if (item.group === 'wp' && !already) {
						missingWp.push({ host: h, match: item.match || 'exact', note: item.note || '' });
					}
					const chip = document.createElement('button');
					chip.type = 'button';
					chip.className = 'wpcy-chip' + (already ? ' is-active' : '');
					chip.disabled = already;
					chip.title = item.note || h;
					chip.textContent = already ? (h + '（已添加）') : ('+ ' + h);
					chip.addEventListener('click', function () {
						if (state.hosts.length >= maxHosts) {
							notify('warn', '自定义外链拦截表最多支持 ' + maxHosts + ' 条域名。');
							return;
						}
						const next = {
							enabled: true,
							hosts: state.hosts.concat([{ host: h, match: item.match || 'exact', note: item.note || '' }])
						};
						saveBlocklist(next, '已添加推荐域名：' + h);
						chip.disabled = true;
						chip.classList.add('is-active');
						chip.textContent = h + '（已添加）';
					});
					bar.appendChild(chip);
				});

				if (missingWp.length > 0) {
					const importBtn = document.createElement('button');
					importBtn.type = 'button';
					importBtn.className = 'btn btn-secondary btn-sm';
					importBtn.textContent = '一键导入 ' + missingWp.length + ' 条常用 WP 慢源';
					importBtn.addEventListener('click', function () {
						const room = Math.max(0, maxHosts - state.hosts.length);
						if (room <= 0) {
							notify('warn', '自定义外链拦截表已达上限（' + maxHosts + ' 条）。');
							return;
						}
						const batch = missingWp.slice(0, room);
						saveBlocklist(
							{ enabled: true, hosts: state.hosts.concat(batch) },
							'已导入 ' + batch.length + ' 条常用 WordPress 慢源并开启拦截表。'
						);
						presetsPanel.hidden = true;
					});
					bar.appendChild(importBtn);
				}

				presetsPanel.appendChild(bar);
			}

			fetchBtn.addEventListener('click', function () {
				fetchBtn.disabled = true;
				fetchBtn.classList.add('is-busy');
				api('/site-blocklist/presets?refresh=1')
					.then(function (data) {
						renderPresetsPanel(data);
					})
					.catch(function (err) {
						notify('bad', (err && err.message) || '拉取推荐清单失败，请稍后重试。');
					})
					.finally(function () {
						fetchBtn.disabled = false;
						fetchBtn.classList.remove('is-busy');
					});
			});
		}
	}

	function initUrlTester() {
		const root = document.querySelector('[data-wpcy-url-tester]');
		if (!root) return;
		const input = root.querySelector('[data-wpcy-url-input]');
		const btn = root.querySelector('[data-wpcy-url-submit]');
		const out = root.querySelector('[data-wpcy-url-output]');

		const layerLabels = {
			l0: '核心业务白名单（始终放行）',
			l1: '内置镜像与连接规则',
			l2: '自定义外链拦截表',
			noise_block: '后台慢源过滤规则',
			none: '未命中特殊规则'
		};
		const actionMap = {
			allow: { text: '直连放行', cls: 'mute' },
			reroute: { text: '走国内镜像加速', cls: 'ok' },
			record: { text: '放行并记录频次', cls: 'warn' },
			block: { text: '阻断请求', cls: 'bad' },
			ignore: { text: '直接放行', cls: 'mute' }
		};

		function runTest() {
			const url = input ? input.value.trim() : '';
			if (!url) {
				notify('warn', '请输入完整的 http:// 或 https:// 网址。');
				return;
			}
			if (btn) btn.classList.add('is-busy');
			api('/residency/test', { method: 'POST', body: { url: url } })
				.then(function (res) {
					if (!out) return;
					const layer = layerLabels[res && res.layer] || String(res && res.layer || 'none');
					const act = actionMap[res && res.action] || { text: String(res && res.action || 'allow'), cls: 'mute' };
					out.hidden = false;
					out.innerHTML = '';
					const left = document.createElement('span');
					left.textContent = (res && res.host ? res.host + ' · ' : '') + layer;
					const pill = makePill(act.cls, act.text, true);
					out.appendChild(left);
					out.appendChild(pill);
				})
				.catch(function (err) {
					notify('bad', err.message || '暂时无法完成网址检测，请确认输入了完整网址。');
				})
				.finally(function () {
					if (btn) btn.classList.remove('is-busy');
				});
		}

		if (btn) btn.addEventListener('click', runTest);
		if (input) {
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					runTest();
				}
			});
		}
		root.querySelectorAll('[data-wpcy-url-sample]').forEach(function (chip) {
			chip.addEventListener('click', function () {
				if (input) {
					input.value = chip.getAttribute('data-wpcy-url-sample') || '';
					runTest();
				}
			});
		});
	}

	function initOutboundOverview() {
		const layersEl = document.querySelector('[data-wpcy-outbound-layers]');
		if (layersEl) {
			api('/residency/protected').then(function (snap) {
				const l0Count = snap && snap.l0 && Array.isArray(snap.l0.hosts) ? snap.l0.hosts.length : 0;
				const l1Num = snap && snap.l1 && (snap.l1.ruleset_version || snap.l1.version);
				const l1Ver = l1Num ? ('内置 v' + String(l1Num)) : '内置默认版';
				const noiseOn = !!(snap && snap.noise_block && snap.noise_block.enabled);
				const noiseCount = snap && snap.noise_block && Array.isArray(snap.noise_block.hosts) ? snap.noise_block.hosts.length : 0;
				updateStatusListRow(layersEl, 0, l0Count + ' 个核心业务域名', 'ok', '始终放行');
				updateStatusListRow(layersEl, 1, l1Ver, 'ok', '已生效');
				if (noiseCount > 0) {
					updateStatusListRow(layersEl, 2, noiseCount + ' 个常见慢源域名', noiseOn ? 'ok' : 'mute', noiseOn ? '已开启' : '未开启');
				} else {
					updateStatusListRow(layersEl, 2, '待云端签名规则下发', 'mute', '暂无规则');
				}
			}).catch(function () {
				const rows = layersEl.querySelectorAll('.wenpai-status-list__row');
				rows.forEach(function (row, idx) {
					const dd = row.querySelector('dd');
					if (dd && String(dd.textContent || '').indexOf('正在读取') !== -1) {
						updateStatusListRow(layersEl, idx, '暂未获取规则快照', 'mute', '请刷新重试');
					}
				});
			});
		}

		const logEl = document.querySelector('[data-wpcy-outbound-log]');
		if (logEl) {
			api('/residency/log?per_page=10').then(function (data) {
				const items = Array.isArray(data && data.items) ? data.items : [];
				if (!items.length) {
					logEl.innerHTML = '<p class="meta">近期没有触发记录的外部请求，产生外部连接时会自动汇总在此。</p>';
					return;
				}
				const ul = document.createElement('ul');
				ul.className = 'wpcy-host-list';
				items.forEach(function (row) {
					const li = document.createElement('li');
					li.className = 'wpcy-host-item';
					const main = document.createElement('span');
					main.className = 'wpcy-host-item__main';
					const code = document.createElement('code');
					code.textContent = row.host || '';
					const badge = makePill('mute', (row.count || 0) + ' 次', false);
					main.appendChild(code);
					main.appendChild(badge);
					const note = document.createElement('span');
					note.className = 'wpcy-host-item__note';
					note.textContent = (row.data_class || '') + (row.last_seen ? ' · ' + row.last_seen : '');
					li.appendChild(main);
					li.appendChild(note);
					ul.appendChild(li);
				});
				logEl.innerHTML = '';
				logEl.appendChild(ul);
			}).catch(function () {
				logEl.innerHTML = '<p class="meta">近期没有触发记录的外部请求，产生外部连接时会自动汇总在此。</p>';
			});
		}
	}

	window.__wpcyAdminDiagnoseHelpers = {
		renderServerTargets: renderServerTargets,
		runBrowserProbes: runBrowserProbes,
		initSiteBlocklist: initSiteBlocklist,
		initUrlTester: initUrlTester,
		initOutboundOverview: initOutboundOverview
	};
})();
