/**
 * WPCY 4.1 Operating Modes (Standard / Minimal / Agent), temporary human unlock,
 * pending plan approve/reject, snapshot rollback, and audit log export interactions.
 */
(function () {
	'use strict';

	const kit = window.wpcyAdminKit;
	if (!kit) return;

	const api = kit.api;
	const notify = kit.notify;
	const showToast = kit.showToast;

	function triggerDownload(filename, content, mime) {
		const blob = new Blob([content], { type: mime });
		const url = URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = url;
		a.download = filename;
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
	}

	function initAgentAndModes() {
		document.querySelectorAll('[data-wpcy-ui-mode="1"] input[type="radio"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (!radio.checked || radio.disabled) return;
				const mode = radio.value;
				const labels = {
					standard: '标准模式',
					minimal: '极简模式',
					agent: 'Agent 模式'
				};
				api('/settings', { method: 'PUT', body: { admin: { ui_mode: mode } } })
					.then(function () {
						showToast('已切换为「' + (labels[mode] || mode) + '」，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						notify('bad', (err && err.message) || '切换运行模式失败，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-switch-mode]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (btn.disabled) return;
				const mode = btn.getAttribute('data-wpcy-switch-mode') || 'standard';
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/settings', { method: 'PUT', body: { admin: { ui_mode: mode } } })
					.then(function () {
						showToast('运行模式已更新，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '切换运行模式失败，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-agent-unlock], [data-wpcy-agent-relock]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (btn.disabled) return;
				const isRelock = btn.hasAttribute('data-wpcy-agent-relock');
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/agent/unlock', { method: 'POST', body: { action: isRelock ? 'relock' : 'unlock' } })
					.then(function () {
						showToast(isRelock ? '已恢复 Agent 软锁定，正在刷新…' : '已开启 30 分钟临时人工解锁，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '操作未完成，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-approve-plan]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const planId = btn.getAttribute('data-wpcy-approve-plan') || '';
				if (!planId || btn.disabled) return;
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/agent/plans/' + encodeURIComponent(planId) + '/approve', { method: 'POST' })
					.then(function () {
						showToast('计划已批准并执行，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 450);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '批准执行失败，请检查计划是否已过期。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-reject-plan]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const planId = btn.getAttribute('data-wpcy-reject-plan') || '';
				if (!planId || btn.disabled) return;
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/agent/plans/' + encodeURIComponent(planId) + '/reject', { method: 'POST' })
					.then(function () {
						showToast('已拒绝该变更计划', 'ok');
						setTimeout(function () { window.location.reload(); }, 350);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '操作未完成，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-rollback-snapshot]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const snapId = btn.getAttribute('data-wpcy-rollback-snapshot') || '';
				if (!snapId || btn.disabled) return;
				if (btn.hasAttribute('data-wenpai-confirm') && !btn.hasAttribute('data-wenpai-confirm-bypass')) {
					return;
				}
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/agent/rollback/' + encodeURIComponent(snapId), { method: 'POST' })
					.then(function () {
						showToast('已恢复所选配置快照，正在刷新…', 'ok');
						setTimeout(function () { window.location.reload(); }, 450);
					})
					.catch(function (err) {
						btn.disabled = false;
						btn.classList.remove('is-busy');
						notify('bad', (err && err.message) || '恢复配置快照失败，请稍后重试。');
					});
			});
		});

		document.querySelectorAll('[data-wpcy-export-audit]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (btn.disabled) return;
				const format = btn.getAttribute('data-wpcy-export-audit') === 'json' ? 'json' : 'markdown';
				btn.disabled = true;
				btn.classList.add('is-busy');
				api('/agent/audit/export?format=' + encodeURIComponent(format))
					.then(function (res) {
						const content = res && typeof res.content === 'string' ? res.content : '';
						const filename = (res && res.filename) ? String(res.filename) : ('wpcy-agent-audit.' + (format === 'json' ? 'json' : 'md'));
						if (!content) {
							throw new Error('审计日志导出内容为空');
						}
						triggerDownload(filename, content, format === 'json' ? 'application/json;charset=utf-8' : 'text/markdown;charset=utf-8');
						showToast('已导出审计日志（' + filename + '）', 'ok');
					})
					.catch(function (err) {
						notify('bad', (err && err.message) || '导出审计日志失败，请稍后重试。');
					})
					.finally(function () {
						btn.disabled = false;
						btn.classList.remove('is-busy');
					});
			});
		});
	}

	kit.registerInit(initAgentAndModes);
})();
