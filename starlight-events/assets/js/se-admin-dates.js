(function (root, factory) {
	'use strict';
	if (typeof module === 'object' && module.exports) {
		module.exports = factory();
	} else {
		root.SEAdminDates = factory();
	}
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	function parseDayMs(ymd) {
		if (!ymd || typeof ymd !== 'string') { return NaN; }
		var parts = ymd.split('-');
		if (parts.length !== 3) { return NaN; }
		var y = parseInt(parts[0], 10);
		var m = parseInt(parts[1], 10);
		var d = parseInt(parts[2], 10);
		if (isNaN(y) || isNaN(m) || isNaN(d)) { return NaN; }
		return Date.UTC(y, m - 1, d);
	}

	function buildMergedDates(upcoming, instMap) {
		var list = Array.isArray(upcoming) ? upcoming : [];
		var map = (instMap && typeof instMap === 'object' && !Array.isArray(instMap)) ? instMap : {};
		var items = [];
		var seen = {};

		list.forEach(function (u) {
			if (!u || !u.dstart || seen[u.dstart]) { return; }
			seen[u.dstart] = true;
			items.push(u);
		});

		Object.keys(map).sort().forEach(function (dKey) {
			if (!dKey || seen[dKey]) { return; }
			seen[dKey] = true;
			items.push({
				dstart: dKey,
				ym: dKey.slice(0, 7),
				year: dKey.slice(0, 4),
				month_short: dKey.slice(5, 7),
				label: dKey,
				time: ''
			});
		});

		items.sort(function (a, b) {
			if (a.dstart < b.dstart) { return -1; }
			if (a.dstart > b.dstart) { return 1; }
			return 0;
		});

		return items;
	}

	function getInstanceState(ov) {
		if (!ov || typeof ov !== 'object') {
			return { status: '', isCancelled: false, isSkipped: false, isEdited: false };
		}
		var st = ov.status ? String(ov.status) : (ov.cancelled ? 'hidden' : '');
		var isCancelled = (st === 'cancelled_banner');
		var isSkipped = (st === 'hidden');
		var isEdited = Boolean(!isCancelled && !isSkipped && (ov.title || ov.note || ov.description || ov.location || ov.start_time || ov.end_time));
		return {
			status: st,
			isCancelled: isCancelled,
			isSkipped: isSkipped,
			isEdited: isEdited
		};
	}

	function countActiveOverrides(instMap) {
		if (!instMap || typeof instMap !== 'object' || Array.isArray(instMap)) {
			return 0;
		}
		return Object.keys(instMap).length;
	}

	function selectDateWindow(items, options) {
		var list = Array.isArray(items) ? items : [];
		var opts = options && typeof options === 'object' ? options : {};
		var q = opts.search ? String(opts.search).trim().toLowerCase() : '';
		var jumpDate = opts.jumpDate ? String(opts.jumpDate).trim() : '';
		var visibleCount = (typeof opts.visibleCount === 'number' && opts.visibleCount > 0) ? opts.visibleCount : 6;
		var instMap = (opts.instMap && typeof opts.instMap === 'object' && !Array.isArray(opts.instMap)) ? opts.instMap : {};

		if (q) {
			var matched = list.filter(function (u) {
				var ov = instMap[u.dstart] || {};
				var hay = [
					u.dstart || '',
					u.label || '',
					u.time || '',
					ov.title || '',
					ov.note || '',
					ov.description || '',
					ov.location || '',
					ov.status || ''
				].join(' ').toLowerCase();
				return hay.indexOf(q) !== -1;
			});
			return {
				items: matched,
				closestDate: '',
				hasMore: false,
				totalMatching: matched.length,
				mode: 'search'
			};
		}

		if (jumpDate && list.length > 0) {
			var targetMs = parseDayMs(jumpDate);
			var nearestIdx = 0;
			if (!isNaN(targetMs)) {
				var bestDiff = Infinity;
				var bestMs = -Infinity;
				for (var i = 0; i < list.length; i++) {
					var itemMs = parseDayMs(list[i].dstart);
					if (isNaN(itemMs)) { continue; }
					var diff = Math.abs(itemMs - targetMs);
					if (diff < bestDiff || (diff === bestDiff && itemMs >= targetMs && bestMs < targetMs)) {
						bestDiff = diff;
						bestMs = itemMs;
						nearestIdx = i;
					}
				}
			}
			var windowSize = 6;
			var start = Math.max(0, Math.min(nearestIdx - 2, list.length - windowSize));
			var end = Math.min(list.length, start + windowSize);
			return {
				items: list.slice(start, end),
				closestDate: list[nearestIdx] ? list[nearestIdx].dstart : '',
				hasMore: false,
				totalMatching: list.length,
				mode: 'jump'
			};
		}

		return {
			items: list.slice(0, visibleCount),
			closestDate: '',
			hasMore: list.length > visibleCount,
			totalMatching: list.length,
			mode: 'default'
		};
	}

	function closeAllRollouts(root) {
		var scope = root || (typeof document !== 'undefined' ? document : null);
		if (!scope) { return; }
		scope.querySelectorAll('.se-inline-rollout, .se-dates-rollout').forEach(function (r) { r.remove(); });
		scope.querySelectorAll('.se-repeat-stack-btn.is-open').forEach(function (b) {
			b.classList.remove('is-open');
			b.setAttribute('aria-expanded', 'false');
		});
	}

	function syncRowInstances(parentRow, stackBtn, savedInst) {
		var safeInst = (savedInst && typeof savedInst === 'object' && !Array.isArray(savedInst)) ? savedInst : {};
		if (stackBtn) {
			stackBtn.setAttribute('data-instances', JSON.stringify(safeInst));
		}
		if (!parentRow) { return; }
		var instCnt = countActiveOverrides(safeInst);
		var instBadge = parentRow.querySelector('.se-inst-count-badge');
		if (instBadge) {
			if (instCnt > 0) {
				instBadge.style.display = '';
				var sp = instBadge.querySelector('span');
				if (sp) { sp.textContent = instCnt === 1 ? '1 date edited' : (instCnt + ' dates edited'); }
			} else {
				instBadge.style.display = 'none';
			}
		}
		var cancelBtnRow = parentRow.querySelector('.se-cancel-btn');
		if (cancelBtnRow) {
			var cDs = cancelBtnRow.getAttribute('data-dstart') || '';
			var isRec = cancelBtnRow.getAttribute('data-is-recurring') === '1';
			var cActive = Boolean(cDs && safeInst[cDs] && safeInst[cDs].status === 'cancelled_banner');
			cancelBtnRow.classList.toggle('is-cancelled', cActive);
			cancelBtnRow.setAttribute('aria-pressed', cActive ? 'true' : 'false');
			cancelBtnRow.style.color = cActive ? '#dc2626' : '#cbd5e1';
			cancelBtnRow.title = cActive
				? ('Marked CANCELLED (' + cDs + ') — click to restore')
				: ((isRec ? 'Mark next date (' : 'Mark this date (') + cDs + ') as Cancelled — shows red CANCELLED badge & hides Add to Calendar');
		}
	}

	function postInstanceAjax(uid, nonce, dKey, payload, onDone) {
		var pBody = new URLSearchParams();
		pBody.append('action', 'se_save_instance_override');
		pBody.append('uid', uid);
		pBody.append('dstart', dKey);
		pBody.append('nonce', nonce);
		if (payload.reset) {
			pBody.append('reset', '1');
		} else {
			pBody.append('status', payload.status || '');
			pBody.append('title', payload.title || '');
			pBody.append('note', payload.note || '');
			pBody.append('description', payload.description || '');
			pBody.append('location', payload.location || '');
			pBody.append('start_time', payload.start_time || '');
			pBody.append('end_time', payload.end_time || '');
		}
		fetch(ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: pBody.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data) {
					var inst = (res.data.instances && typeof res.data.instances === 'object' && !Array.isArray(res.data.instances)) ? res.data.instances : {};
					if (typeof onDone === 'function') { onDone(true, inst); }
				} else if (typeof onDone === 'function') {
					onDone(false, null);
				}
			})
			.catch(function () { if (typeof onDone === 'function') { onDone(false, null); } });
	}

	function buildDateCard(opts) {
		var dKey = opts.dKey;
		var ov = opts.ov || null;
		var state = getInstanceState(ov);
		var isOpen = Boolean(opts.isOpen);

		var card = document.createElement('div');
		card.className = 'se-date-card' +
			(state.isCancelled ? ' is-cancelled' : (state.isSkipped ? ' is-skipped' : (state.isEdited ? ' is-edited' : ''))) +
			(opts.isJumpTarget ? ' is-jump-target' : '') +
			(isOpen ? ' is-open' : '');

		var head = document.createElement('div');
		head.className = 'se-date-card-head';

		var info = document.createElement('div');
		info.className = 'se-date-card-info';
		var lblSpan = document.createElement('span');
		lblSpan.className = 'se-date-card-label';
		lblSpan.textContent = opts.label || dKey;
		info.appendChild(lblSpan);

		if (opts.time) {
			var tmSpan = document.createElement('span');
			tmSpan.className = 'se-date-card-time';
			tmSpan.textContent = (ov && (ov.start_time || ov.end_time)) ? ((ov.start_time || '') + (ov.end_time ? '–' + ov.end_time : '')) : opts.time;
			info.appendChild(tmSpan);
		}

		if (state.isCancelled) {
			var pC = document.createElement('span');
			pC.className = 'se-date-pill is-cancelled';
			pC.textContent = 'Cancelled';
			info.appendChild(pC);
		} else if (state.isSkipped) {
			var pS = document.createElement('span');
			pS.className = 'se-date-pill is-skipped';
			pS.textContent = 'Skipped';
			info.appendChild(pS);
		} else if (state.isEdited) {
			var pE = document.createElement('span');
			pE.className = 'se-date-pill is-edited';
			pE.textContent = 'Edited';
			info.appendChild(pE);
		}

		var summaryParts = [];
		if (opts.memberTitle) { summaryParts.push(opts.memberTitle); }
		if (ov && (ov.title || ov.note)) {
			if (ov.title) { summaryParts.push(ov.title); }
			if (ov.note) { summaryParts.push(ov.note); }
		}
		if (summaryParts.length) {
			var sumSpan = document.createElement('span');
			sumSpan.className = 'se-date-card-summary';
			sumSpan.textContent = summaryParts.join(' • ');
			info.appendChild(sumSpan);
		}

		var acts = document.createElement('div');
		acts.className = 'se-date-card-actions';

		var btnCanc = document.createElement('button');
		btnCanc.type = 'button';
		btnCanc.className = 'button button-small';
		btnCanc.title = state.isCancelled ? 'Restore active status' : 'Mark this date as Cancelled (red badge)';
		btnCanc.style.color = state.isCancelled ? '#dc2626' : '#64748b';
		btnCanc.innerHTML = '<span class="dashicons dashicons-dismiss" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;"></span>';
		btnCanc.addEventListener('click', function (ev) {
			ev.stopPropagation();
			btnCanc.disabled = true;
			var next = ov ? Object.assign({}, ov) : {};
			next.status = state.isCancelled ? '' : 'cancelled_banner';
			next.cancelled = 0;
			opts.saveFn(next);
		});

		var btnSkip = document.createElement('button');
		btnSkip.type = 'button';
		btnSkip.className = 'button button-small';
		btnSkip.title = state.isSkipped ? 'Unhide this date' : 'Skip / hide this date completely';
		btnSkip.style.color = state.isSkipped ? '#dc2626' : '#64748b';
		btnSkip.innerHTML = '<span class="dashicons ' + (state.isSkipped ? 'dashicons-hidden' : 'dashicons-visibility') + '" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;"></span>';
		btnSkip.addEventListener('click', function (ev) {
			ev.stopPropagation();
			btnSkip.disabled = true;
			var next = ov ? Object.assign({}, ov) : {};
			next.status = state.isSkipped ? '' : 'hidden';
			next.cancelled = state.isSkipped ? 0 : 1;
			opts.saveFn(next);
		});

		var btnEdit = document.createElement('button');
		btnEdit.type = 'button';
		btnEdit.className = 'button button-small';
		btnEdit.textContent = isOpen ? 'Close' : 'Edit';
		btnEdit.addEventListener('click', function (ev) {
			ev.stopPropagation();
			opts.onToggleOpen();
		});

		acts.appendChild(btnCanc);
		acts.appendChild(btnSkip);
		if (opts.extraActionBtn) {
			acts.appendChild(opts.extraActionBtn);
		}
		acts.appendChild(btnEdit);
		head.appendChild(info);
		head.appendChild(acts);
		head.addEventListener('click', function () {
			opts.onToggleOpen();
		});
		card.appendChild(head);

		if (isOpen) {
			var ed = document.createElement('div');
			ed.className = 'se-date-card-editor';
			ed.innerHTML =
				'<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px;padding-bottom:8px;border-bottom:1px solid #e2e8f0;">' +
					'<label style="display:inline-flex;align-items:center;gap:8px;margin:0;font-weight:600;">' +
						'<span>Date Status:</span>' +
						'<select class="se-dc-status">' +
							'<option value="">Normal (Active)</option>' +
							'<option value="cancelled_banner">Cancelled (Show Red CANCELLED Badge &amp; Hide Calendar Links)</option>' +
							'<option value="hidden">Skip / Hide This Date Completely</option>' +
						'</select>' +
					'</label>' +
					'<button type="button" class="button button-small se-dc-reset">Reset to Series Default</button>' +
				'</div>' +
				'<div class="se-dc-custom">' +
					'<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:8px;">' +
						'<div>' +
							'<label style="display:block;font-weight:600;margin-bottom:3px;">Notice Badge <span style="font-weight:400;color:#64748b;">(optional pill)</span></label>' +
							'<input type="text" class="large-text se-dc-note" placeholder="e.g. No mini tournament this month" />' +
						'</div>' +
						'<div>' +
							'<label style="display:block;font-weight:600;margin-bottom:3px;">Title Override <span style="font-weight:400;color:#64748b;">(blank = series default)</span></label>' +
							'<input type="text" class="large-text se-dc-title" placeholder="Optional custom title for this date" />' +
						'</div>' +
					'</div>' +
					'<div style="margin-bottom:8px;">' +
						'<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:3px;">' +
							'<label style="font-weight:600;">Description Override <span style="font-weight:400;color:#64748b;">(supports {series_description})</span></label>' +
							'<button type="button" class="button-link se-dc-insert-tok" style="font-size:12px;text-decoration:none;padding:0;">+ Insert {series_description}</button>' +
						'</div>' +
						'<textarea rows="2" class="large-text se-dc-desc" placeholder="Leave blank to use the series description for this date."></textarea>' +
					'</div>' +
					'<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:10px;align-items:end;margin-bottom:10px;">' +
						'<div>' +
							'<label style="display:block;font-weight:600;margin-bottom:3px;">Location Override</label>' +
							'<input type="text" class="large-text se-dc-loc" placeholder="Leave blank for default location" />' +
						'</div>' +
						'<div>' +
							'<label style="display:block;font-weight:600;margin-bottom:3px;">Start Time</label>' +
							'<input type="time" class="se-dc-st" style="width:100%;" />' +
						'</div>' +
						'<div>' +
							'<label style="display:block;font-weight:600;margin-bottom:3px;">End Time</label>' +
							'<input type="time" class="se-dc-et" style="width:100%;" />' +
						'</div>' +
					'</div>' +
				'</div>' +
				'<div style="display:flex;gap:8px;align-items:center;">' +
					'<button type="button" class="button button-primary se-dc-save">Save Date</button>' +
					'<button type="button" class="button se-dc-cancel">Cancel</button>' +
				'</div>';

			var stSel = ed.querySelector('.se-dc-status');
			var custBox = ed.querySelector('.se-dc-custom');
			var noteIn = ed.querySelector('.se-dc-note');
			var titleIn = ed.querySelector('.se-dc-title');
			var descIn = ed.querySelector('.se-dc-desc');
			var locIn = ed.querySelector('.se-dc-loc');
			var stIn = ed.querySelector('.se-dc-st');
			var etIn = ed.querySelector('.se-dc-et');

			stSel.value = state.status;
			custBox.hidden = (state.status === 'hidden');
			noteIn.value = (ov && ov.note) ? ov.note : '';
			titleIn.value = (ov && ov.title) ? ov.title : '';
			descIn.value = (ov && ov.description) ? ov.description : '';
			locIn.value = (ov && ov.location) ? ov.location : '';
			stIn.value = (ov && ov.start_time) ? ov.start_time : '';
			etIn.value = (ov && ov.end_time) ? ov.end_time : '';

			stSel.addEventListener('change', function () {
				custBox.hidden = (stSel.value === 'hidden');
			});
			ed.querySelector('.se-dc-insert-tok').addEventListener('click', function () {
				descIn.value = (descIn.value ? descIn.value + '\n\n' : '') + '{series_description}';
				descIn.focus();
			});
			ed.querySelector('.se-dc-cancel').addEventListener('click', function () {
				opts.onCancel();
			});
			ed.querySelector('.se-dc-reset').addEventListener('click', function () {
				var rBtn = ed.querySelector('.se-dc-reset');
				rBtn.disabled = true;
				opts.saveFn({ reset: true }, true);
			});
			ed.querySelector('.se-dc-save').addEventListener('click', function () {
				var sBtn = ed.querySelector('.se-dc-save');
				sBtn.disabled = true;
				opts.saveFn({
					status: stSel.value || '',
					note: noteIn.value.trim(),
					title: titleIn.value.trim(),
					description: descIn.value.trim(),
					location: locIn.value.trim(),
					start_time: stIn.value.trim(),
					end_time: etIn.value.trim()
				}, true);
			});
			card.appendChild(ed);
		}

		return card;
	}

	function openGroupTray(repeatStackBtn, sRow) {
		var rTitle = repeatStackBtn.getAttribute('data-title') || 'Grouped Events';
		var rNonce = repeatStackBtn.getAttribute('data-nonce') || '';
		var groupMode = repeatStackBtn.getAttribute('data-group-mode') || 'manual';
		var leadUid = repeatStackBtn.getAttribute('data-uid') || '';
		var members = [];
		try { members = JSON.parse(repeatStackBtn.getAttribute('data-group-members') || '[]') || []; } catch (err) { members = []; }

		var dRollout = document.createElement('tr');
		dRollout.className = 'se-dates-rollout';
		var dTd = document.createElement('td');
		dTd.colSpan = 11;
		dTd.style.padding = '10px 16px 14px';
		dTd.style.background = '#f8fafc';
		dTd.style.borderBottom = '2px solid #cbd5e1';

		var tray = document.createElement('div');
		tray.className = 'se-dates-tray';
		tray.innerHTML =
			'<div class="se-dates-tray-head">' +
				'<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">' +
					'<strong style="font-size:13px;color:#0f172a;">Grouped Events: <span class="se-tray-series-title"></span></strong>' +
					'<span class="se-date-pill ' + (groupMode === 'auto' ? 'is-edited' : 'is-skipped') + '" style="text-transform:none;">' +
						(groupMode === 'auto' ? 'Auto-Grouped' : 'Manual Group') +
					'</span>' +
				'</div>' +
				'<button type="button" class="button button-small se-dates-close-btn">Close</button>' +
			'</div>' +
			'<div class="se-dates-scroll"></div>';

		tray.querySelector('.se-tray-series-title').textContent = rTitle;
		var scrollEl = tray.querySelector('.se-dates-scroll');
		var openMemberKey = '';

		function renderGroupCards() {
			scrollEl.innerHTML = '';
			members.forEach(function (m, idx) {
				var mInstMap = (m.instances && typeof m.instances === 'object' && !Array.isArray(m.instances)) ? m.instances : {};
				var mKey = m.uid + '|' + m.dstart;
				var ov = mInstMap[m.dstart] || null;
				var btnUngrp = document.createElement('button');
				btnUngrp.type = 'button';
				btnUngrp.className = 'button button-small';
				btnUngrp.title = (groupMode === 'auto')
					? 'Ungroup this event (keep separate from auto-grouping)'
					: 'Remove this event from the group';
				btnUngrp.style.color = '#64748b';
				btnUngrp.innerHTML = '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" style="vertical-align:text-bottom;" aria-hidden="true"><rect x="1.5" y="1.5" width="5.5" height="5.5" rx="1" fill="#ffffff" stroke="currentColor" stroke-width="1.5"/><rect x="9" y="9" width="5.5" height="5.5" rx="1" fill="#ffffff" stroke="currentColor" stroke-width="1.5"/></svg>';
				btnUngrp.addEventListener('click', function (ev) {
					ev.stopPropagation();
					btnUngrp.disabled = true;
					var ugBody = new URLSearchParams();
					ugBody.append('action', 'se_group_events');
					ugBody.append('op', groupMode === 'auto' ? 'keep_separate' : 'ungroup');
					ugBody.append('uid', m.uid);
					ugBody.append('nonce', rNonce);
					fetch(ajaxurl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
						body: ugBody.toString()
					})
						.then(function (r) { return r.json(); })
						.then(function (res) { if (res && res.success) { window.location.reload(); } else { btnUngrp.disabled = false; } })
						.catch(function () { btnUngrp.disabled = false; });
				});

				var diffTitle = (m.feed_title && m.feed_title !== rTitle) ? m.feed_title : '';
				var card = buildDateCard({
					dKey: m.dstart,
					label: m.label || m.dstart,
					time: m.time || '',
					memberTitle: diffTitle,
					ov: ov,
					isOpen: (openMemberKey === mKey),
					isJumpTarget: false,
					extraActionBtn: btnUngrp,
					saveFn: function (payload, closeOnOk) {
						postInstanceAjax(m.uid, rNonce, m.dstart, payload, function (ok, savedInst) {
							if (ok && savedInst) {
								members[idx].instances = savedInst;
								repeatStackBtn.setAttribute('data-group-members', JSON.stringify(members));
								if (m.uid === leadUid) {
									syncRowInstances(sRow, repeatStackBtn, savedInst);
								}
								if (closeOnOk) { openMemberKey = ''; }
							}
							renderGroupCards();
						});
					},
					onToggleOpen: function () {
						openMemberKey = (openMemberKey === mKey) ? '' : mKey;
						renderGroupCards();
					},
					onCancel: function () {
						openMemberKey = '';
						renderGroupCards();
					}
				});
				scrollEl.appendChild(card);
			});
		}

		tray.querySelector('.se-dates-close-btn').addEventListener('click', function () {
			closeAllRollouts();
		});
		renderGroupCards();

		dTd.appendChild(tray);
		dRollout.appendChild(dTd);
		sRow.parentNode.insertBefore(dRollout, sRow.nextSibling);
	}

	function toggleRollout(repeatStackBtn) {
		if (!repeatStackBtn || typeof document === 'undefined') { return; }
		var sRow = repeatStackBtn.closest('tr');
		var sNext = sRow ? sRow.nextElementSibling : null;
		if (sNext && sNext.classList.contains('se-dates-rollout')) {
			sNext.remove();
			repeatStackBtn.classList.remove('is-open');
			repeatStackBtn.setAttribute('aria-expanded', 'false');
			return;
		}
		closeAllRollouts();
		repeatStackBtn.classList.add('is-open');
		repeatStackBtn.setAttribute('aria-expanded', 'true');

		if (repeatStackBtn.hasAttribute('data-group-members')) {
			openGroupTray(repeatStackBtn, sRow);
			return;
		}

		var rUid = repeatStackBtn.getAttribute('data-uid') || '';
		var rTitle = repeatStackBtn.getAttribute('data-title') || 'Recurring Dates';
		var rNonce = repeatStackBtn.getAttribute('data-nonce') || '';
		var rUpcoming = [];
		var rInstMap = {};
		try { rUpcoming = JSON.parse(repeatStackBtn.getAttribute('data-upcoming-dates') || '[]') || []; } catch (err) { rUpcoming = []; }
		try { rInstMap = JSON.parse(repeatStackBtn.getAttribute('data-instances') || '{}') || {}; } catch (err) { rInstMap = {}; }
		if (Array.isArray(rInstMap) || typeof rInstMap !== 'object') { rInstMap = {}; }

		var dRollout = document.createElement('tr');
		dRollout.className = 'se-dates-rollout';
		var dTd = document.createElement('td');
		dTd.colSpan = 11;
		dTd.style.padding = '10px 16px 14px';
		dTd.style.background = '#f8fafc';
		dTd.style.borderBottom = '2px solid #cbd5e1';

		var tray = document.createElement('div');
		tray.className = 'se-dates-tray';
		tray.innerHTML =
			'<div class="se-dates-tray-head">' +
				'<div>' +
					'<strong style="font-size:13px;color:#0f172a;">Upcoming Dates: <span class="se-tray-series-title"></span></strong>' +
				'</div>' +
				'<button type="button" class="button button-small se-dates-close-btn">Close</button>' +
			'</div>' +
			'<div class="se-dates-toolbar">' +
				'<div class="se-dates-filters-row">' +
					'<input type="search" class="regular-text se-dates-search" placeholder="Search date, override, or note…" style="width:240px;" />' +
					'<label class="se-dates-jump-label">' +
						'<span>Jump to:</span>' +
						'<input type="date" class="se-dates-picker" title="Jump to nearest occurrences around this date" />' +
					'</label>' +
					'<button type="button" class="button button-small se-dates-clear-btn" hidden>Reset</button>' +
				'</div>' +
			'</div>' +
			'<div class="se-dates-scroll"></div>';

		tray.querySelector('.se-tray-series-title').textContent = rTitle;

		var filterState = {
			search: '',
			jumpDate: '',
			visibleCount: 6,
			openDate: ''
		};

		var searchEl = tray.querySelector('.se-dates-search');
		var pickerEl = tray.querySelector('.se-dates-picker');
		var clearEl = tray.querySelector('.se-dates-clear-btn');
		var scrollEl = tray.querySelector('.se-dates-scroll');

		function saveInstanceAjax(dKey, payload, onDone) {
			postInstanceAjax(rUid, rNonce, dKey, payload, function (ok, savedInst) {
				if (ok && savedInst) {
					rInstMap = savedInst;
					syncRowInstances(sRow, repeatStackBtn, rInstMap);
				}
				if (typeof onDone === 'function') { onDone(ok); }
			});
		}

		function renderCards() {
			var allItems = buildMergedDates(rUpcoming, rInstMap);
			var hasFilter = Boolean(filterState.search.trim() || filterState.jumpDate);
			clearEl.hidden = !hasFilter;

			var win = selectDateWindow(allItems, {
				search: filterState.search,
				jumpDate: filterState.jumpDate,
				visibleCount: filterState.visibleCount,
				instMap: rInstMap
			});
			var matched = win.items;
			scrollEl.innerHTML = '';

			if (!matched.length) {
				var empty = document.createElement('div');
				empty.style.cssText = 'padding:14px;text-align:center;color:#64748b;background:#fff;border:1px dashed #cbd5e1;border-radius:6px;';
				empty.textContent = 'No dates match your search.';
				scrollEl.appendChild(empty);
				return;
			}

			matched.forEach(function (u) {
				var dKey = u.dstart;
				var card = buildDateCard({
					dKey: dKey,
					label: u.label,
					time: u.time,
					ov: rInstMap[dKey] || null,
					isOpen: (filterState.openDate === dKey),
					isJumpTarget: (win.mode === 'jump' && win.closestDate === dKey),
					saveFn: function (payload, closeOnOk) {
						saveInstanceAjax(dKey, payload, function (ok) {
							if (ok && closeOnOk) { filterState.openDate = ''; }
							renderCards();
						});
					},
					onToggleOpen: function () {
						filterState.openDate = (filterState.openDate === dKey) ? '' : dKey;
						renderCards();
					},
					onCancel: function () {
						filterState.openDate = '';
						renderCards();
					}
				});
				scrollEl.appendChild(card);
			});

			if (win.hasMore) {
				var rem = Math.min(6, win.totalMatching - matched.length);
				var moreWrap = document.createElement('div');
				moreWrap.className = 'se-dates-show-more-wrap';
				var moreBtn = document.createElement('button');
				moreBtn.type = 'button';
				moreBtn.className = 'button button-small se-dates-show-more-btn';
				moreBtn.textContent = 'Show ' + rem + ' more ' + (rem === 1 ? 'date' : 'dates');
				moreBtn.addEventListener('click', function () {
					filterState.visibleCount += 6;
					renderCards();
				});
				moreWrap.appendChild(moreBtn);
				scrollEl.appendChild(moreWrap);
			}
		}

		repeatStackBtn._seRefreshFromOutside = function (newInstMap) {
			rInstMap = newInstMap || {};
			renderCards();
		};

		searchEl.addEventListener('input', function () {
			filterState.search = searchEl.value;
			renderCards();
		});
		pickerEl.addEventListener('change', function () {
			filterState.jumpDate = pickerEl.value;
			renderCards();
		});
		clearEl.addEventListener('click', function () {
			filterState.search = '';
			filterState.jumpDate = '';
			filterState.visibleCount = 6;
			searchEl.value = '';
			pickerEl.value = '';
			renderCards();
		});
		tray.querySelector('.se-dates-close-btn').addEventListener('click', function () {
			closeAllRollouts();
		});

		renderCards();

		dTd.appendChild(tray);
		dRollout.appendChild(dTd);
		sRow.parentNode.insertBefore(dRollout, sRow.nextSibling);
	}

	return {
		buildMergedDates: buildMergedDates,
		getInstanceState: getInstanceState,
		countActiveOverrides: countActiveOverrides,
		selectDateWindow: selectDateWindow,
		closeAllRollouts: closeAllRollouts,
		syncRowInstances: syncRowInstances,
		toggleRollout: toggleRollout
	};
}));
