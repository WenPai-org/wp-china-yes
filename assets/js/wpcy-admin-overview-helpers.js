/**
 * WPCY 4.0 Overview screen shared DOM, SVG, latency, and feed helpers.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const setStatbarCell = kit.setStatbarCell;
	const formatShortTime = kit.formatShortTime;

	function renderTrendSvg(series) {
		const days = Array.isArray(series) && series.length ? series.slice(-7) : [];
		const pts = days.length ? days.map(function (r) {
			const total = (Number(r.wporg_rewrites) || 0) + (Number(r.public_asset_rewrites) || 0) + (Number(r.avatar_rewrites) || 0);
			return { label: String(r.date || '').slice(5) || '—', val: total };
		}) : [
			{ label: '6天前', val: 0 }, { label: '5天前', val: 0 }, { label: '4天前', val: 0 },
			{ label: '3天前', val: 0 }, { label: '前天', val: 0 }, { label: '昨天', val: 0 }, { label: '今天', val: 0 }
		];
		const maxVal = Math.max(10, Math.max.apply(null, pts.map(function (p) { return p.val; })));
		const x0 = 44;
		const x1 = 612;
		const yTop = 26;
		const yBot = 148;
		const step = pts.length > 1 ? (x1 - x0) / (pts.length - 1) : 0;
		const coords = pts.map(function (p, i) {
			const x = Math.round(x0 + i * step);
			const y = Math.round(yBot - (p.val / maxVal) * (yBot - yTop));
			return { x: x, y: y, label: p.label, val: p.val };
		});
		const poly = coords.map(function (c) { return c.x + ',' + c.y; }).join(' ');
		const area = 'M ' + coords[0].x + ' ' + yBot + ' L ' + coords.map(function (c) { return c.x + ' ' + c.y; }).join(' L ') + ' L ' + coords[coords.length - 1].x + ' ' + yBot + ' Z';
		let circles = '';
		let labels = '';
		coords.forEach(function (c) {
			circles += '<circle cx="' + c.x + '" cy="' + c.y + '" r="3.5" fill="var(--wenpai-accent)"/>';
			labels += '<text x="' + c.x + '" y="168" text-anchor="middle">' + c.label + '</text>';
		});
		return '<svg data-wenpai-art viewBox="0 0 640 180" width="100%" height="180" role="img" aria-label="近 7 日加速趋势">'
			+ '<defs><linearGradient id="wpcy-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="var(--wenpai-accent)" stop-opacity="0.18"/><stop offset="100%" stop-color="var(--wenpai-accent)" stop-opacity="0.0"/></linearGradient></defs>'
			+ '<g stroke="var(--wenpai-line-soft)" stroke-width="1">'
			+ '<line x1="44" y1="26" x2="612" y2="26"/><line x1="44" y1="87" x2="612" y2="87"/><line x1="44" y1="148" x2="612" y2="148"/>'
			+ '</g>'
			+ '<path d="' + area + '" fill="url(#wpcy-g)"/>'
			+ '<polyline fill="none" stroke="var(--wenpai-accent)" stroke-width="2" points="' + poly + '"/>'
			+ circles
			+ '<g fill="var(--wenpai-ink-3)" font-size="12">'
			+ '<text x="36" y="30" text-anchor="end">' + maxVal + '</text>'
			+ '<text x="36" y="91" text-anchor="end">' + Math.round(maxVal / 2) + '</text>'
			+ '<text x="36" y="152" text-anchor="end">0</text>'
			+ labels
			+ '</g></svg>';
	}

	function setMetricTile(tilesEl, key, ms, state, subText) {
		if (!tilesEl) return;
		const tile = tilesEl.querySelector('[data-wpcy-tile="' + key + '"]');
		const valEl = tilesEl.querySelector('[data-wpcy-tile-val="' + key + '"]');
		const subEl = tilesEl.querySelector('[data-wpcy-tile-sub="' + key + '"] span');
		if (tile) {
			tile.classList.toggle('is-warn', state === 'warn');
			tile.classList.toggle('is-bad', state === 'bad');
		}
		if (valEl) {
			valEl.innerHTML = '';
			if (ms != null) {
				valEl.appendChild(document.createTextNode(String(ms)));
				const sm = document.createElement('small');
				sm.textContent = 'ms';
				valEl.appendChild(sm);
			} else {
				valEl.textContent = state === 'bad' ? '超时' : '—';
			}
		}
		if (subEl && subText) {
			subEl.textContent = subText;
		}
	}

	function setChannelCell(key, isIssue, okLabel) {
		const cell = document.querySelector('[data-wpcy-channel="' + key + '"]');
		const val = document.querySelector('[data-wpcy-channel-val="' + key + '"]');
		if (val && val.getAttribute('data-wpcy-takeover') === '1') {
			if (cell) {
				cell.classList.remove('is-warn');
			}
			return;
		}
		if (cell) {
			cell.classList.toggle('is-warn', !!isIssue);
		}
		if (val && okLabel) {
			const ssrOk = val.getAttribute('data-wpcy-ok-label') || okLabel;
			val.textContent = isIssue ? '探测波动 · 已自动回退' : ssrOk;
		}
	}

	function applyTargetsToOverview(targets, statsEl, tilesEl, checkedAtEl) {
		if (!Array.isArray(targets) || !targets.length) return;
		const byTarget = {};
		const latencies = [];
		let issueCount = 0;
		targets.forEach(function (t) {
			if (t && t.target) byTarget[t.target] = t;
			if (t && typeof t.latency_ms === 'number' && t.latency_ms > 0) {
				latencies.push(t.latency_ms);
			}
			if (t && (t.result === 'fallback' || t.result === 'down')) {
				issueCount += 1;
			}
		});
		if (statsEl && latencies.length) {
			const avg = Math.round(latencies.reduce(function (a, b) { return a + b; }, 0) / latencies.length);
			setStatbarCell(statsEl, 1, avg, 'ms');
		}
		const wporg = byTarget['api.wenpai.net'] || byTarget['downloads.wenpai.net'];
		const pub = byTarget['cdnjs.admincdn.com'] || byTarget['jsd.admincdn.com'];
		const ava = byTarget['cravatar.com'] || byTarget['cn.cravatar.com'] || targets.find(function (t) { return t && /cravatar/i.test(t.target); });
		if (tilesEl) {
			const isWl = typeof kit.isWhiteLabel === 'function' && kit.isWhiteLabel();
			const defs = [
				{ key: 'wporg', item: wporg, okSub: '国内镜像', chOk: isWl ? '国内加速镜像源已接管' : '文派开源国内源已接管' },
				{ key: 'cravatar', item: ava, okSub: '中国线路', chOk: isWl ? '公共头像中国节点已启用' : '初认头像中国节点已启用' },
				{ key: 'admincdn', item: pub, okSub: '前后台加速', chOk: isWl ? '静态资源前后台已加速' : '萌芽加速前后台已启用' }
			];
			defs.forEach(function (d) {
				if (!d.item) return;
				const ms = d.item.latency_ms != null ? d.item.latency_ms : null;
				const isWarn = d.item.result === 'fallback' || d.item.result === 'down';
				setMetricTile(tilesEl, d.key, ms, isWarn ? 'warn' : '', isWarn ? '已自动回退' : d.okSub);
				setChannelCell(d.key, isWarn, d.chOk);
			});
		}
		if (typeof window.wenpaiSyncStatHub === 'function') {
			window.wenpaiSyncStatHub('wpcy-channel-drawer', {
				hasIssue: issueCount > 0,
				alertText: issueCount + ' 项通道发生自动回退，系统正定期自动复检'
			});
		}
		const ledeEl = document.querySelector('[data-wpcy-overview-lede]');
		if (ledeEl && ledeEl.getAttribute('data-wpcy-recovery') !== '1') {
			const prof = ledeEl.getAttribute('data-wpcy-profile-label') || '国内站';
			const actCnt = parseInt(ledeEl.getAttribute('data-wpcy-active-count') || '4', 10) || 0;
			if (issueCount > 0) {
				ledeEl.textContent = '当前场景：' + prof + ' · ' + issueCount + ' 项通道自动回退';
			} else if (actCnt > 0) {
				ledeEl.textContent = '当前场景：' + prof + ' · ' + actCnt + ' 项核心通道正常';
			} else {
				ledeEl.textContent = '当前场景：' + prof + ' · 当前使用默认直连';
			}
		}
		if (checkedAtEl) {
			const stamp = formatShortTime((wporg && wporg.checked_at) || (targets[0] && targets[0].checked_at));
			if (stamp) {
				checkedAtEl.textContent = stamp + ' 更新 · 自动回退';
			}
		}
	}

	async function measureOverviewBrowser(tilesEl) {
		if (!tilesEl) return;
		const urls = [
			'https://cn.cravatar.com/avatar/00000000000000000000000000000000?d=mp&s=16',
			'https://cdnjs.admincdn.com/ajax/libs/jquery/3.7.1/jquery.min.js'
		];
		const samples = [];
		for (let i = 0; i < urls.length; i++) {
			const t0 = performance.now();
			try {
				await fetch(urls[i], { mode: 'no-cors', cache: 'no-store' });
				samples.push(Math.max(1, Math.round(performance.now() - t0)));
			} catch (e) {}
		}
		if (samples.length) {
			const avg = Math.round(samples.reduce(function (a, b) { return a + b; }, 0) / samples.length);
			setMetricTile(tilesEl, 'browser', avg, '', '访客侧可达');
		} else {
			setMetricTile(tilesEl, 'browser', null, 'warn', '连接波动');
		}
	}

	const eventMeta = {
		first_check: { tag: '巡检', tone: '', text: '完成首次连通性检测' },
		route_recovered: { tag: '恢复', tone: '', text: '上游加速节点恢复正常' },
		mirror_fallback: { tag: '回退', tone: 'warn', text: '镜像波动自动回退至官方源' },
		route_fallback: { tag: '回退', tone: 'warn', text: '上游线路自动切换备用源' },
		route_down: { tag: '回退', tone: 'warn', text: '上游节点不可达，已回退官方源' },
		update_check: { tag: '巡检', tone: '', text: '完成系统与插件更新检查' },
		migrated: { tag: '迁移', tone: 'accent', text: '已完成旧版配置平滑导入' },
		profile_set: { tag: '配置', tone: '', text: '更新站点场景设置' },
		settings_saved: { tag: '配置', tone: '', text: '保存加速设置' },
		diagnostics_run: { tag: '巡检', tone: '', text: '执行双端连通性检测' },
		recovery_entered: { tag: '恢复', tone: 'warn', text: '进入安全恢复模式' },
		recovery_exited: { tag: '恢复', tone: '', text: '恢复正常加速运行' },
		fallback: { tag: '回退', tone: 'warn', text: '镜像波动自动回退至官方源' },
		route_up: { tag: '恢复', tone: '', text: '上游加速节点恢复正常' },
		binding_started: { tag: '站点', tone: 'accent', text: '发起站点通行证绑定请求' },
		binding_revoked: { tag: '站点', tone: '', text: '解除当前站点绑定' }
	};

	function buildTagFeedRow(tag, tone, title, url, note, when, onDismiss) {
		const li = document.createElement('li');
		const badge = document.createElement('span');
		badge.className = 'wenpai-micro-tag' + (tone ? ' is-' + tone : '');
		badge.textContent = tag;

		const textWrap = document.createElement('span');
		textWrap.className = 'wenpai-tag-feed__text';
		if (url && /^https:\/\//i.test(url)) {
			const a = document.createElement('a');
			a.href = url;
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			a.textContent = title;
			textWrap.appendChild(a);
		} else {
			const sp = document.createElement('span');
			sp.textContent = title;
			textWrap.appendChild(sp);
		}
		if (note) {
			const sm = document.createElement('small');
			sm.textContent = note;
			textWrap.appendChild(sm);
		}

		const side = document.createElement('span');
		side.className = 'wenpai-tag-feed__side';
		if (when) {
			const tm = document.createElement('span');
			tm.textContent = when;
			side.appendChild(tm);
		}
		if (typeof onDismiss === 'function') {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'btn btn-ghost btn-sm';
			btn.textContent = '已读';
			btn.addEventListener('click', function () { onDismiss(li); });
			side.appendChild(btn);
		}

		li.appendChild(badge);
		li.appendChild(textWrap);
		li.appendChild(side);
		return li;
	}

	function wrapScrollableFeed(ul) {
		const wrap = document.createElement('div');
		wrap.className = 'wenpai-tag-feed-scroll';
		wrap.appendChild(ul);
		return wrap;
	}

	function syncMaintenanceTile(btn, enabled) {
		btn.setAttribute('data-wpcy-maint-state', enabled ? '1' : '0');
		const labelEl = btn.querySelector('.wenpai-icon-box__label');
		if (labelEl) {
			labelEl.textContent = enabled ? '维护中' : '维护模式';
		}
		btn.setAttribute(
			'title',
			enabled
				? '前台维护模式已开启，点击关闭并恢复正常访问'
				: '临时向前台访客展示维护提示，管理员后台不受影响'
		);
		const existingDot = btn.querySelector('.wenpai-icon-box__dot');
		if (enabled) {
			if (!existingDot) {
				const dot = document.createElement('span');
				dot.className = 'wenpai-icon-box__dot is-warn';
				dot.setAttribute('aria-hidden', 'true');
				btn.insertBefore(dot, btn.firstChild);
			}
			btn.removeAttribute('data-wenpai-confirm');
			btn.removeAttribute('data-wenpai-confirm-title');
			btn.removeAttribute('data-wenpai-confirm-ok');
			btn.removeAttribute('data-wenpai-confirm-primary');
		} else {
			if (existingDot) {
				existingDot.remove();
			}
			btn.setAttribute('data-wenpai-confirm', '开启后，未登录的前台访客将看到 HTTP 503 维护提示；管理员登录、后台、REST API 与计划任务不受影响。确定现在开启？');
			btn.setAttribute('data-wenpai-confirm-title', '开启前台维护模式');
			btn.setAttribute('data-wenpai-confirm-ok', '开启');
			btn.setAttribute('data-wenpai-confirm-primary', '1');
		}
	}

	window.__wpcyAdminOverviewHelpers = {
		renderTrendSvg: renderTrendSvg,
		setMetricTile: setMetricTile,
		setChannelCell: setChannelCell,
		applyTargetsToOverview: applyTargetsToOverview,
		measureOverviewBrowser: measureOverviewBrowser,
		eventMeta: eventMeta,
		buildTagFeedRow: buildTagFeedRow,
		wrapScrollableFeed: wrapScrollableFeed,
		syncMaintenanceTile: syncMaintenanceTile
	};
})();
