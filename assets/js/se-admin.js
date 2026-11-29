(function () {
	'use strict';

	// 1. Optimistic 1-click Star toggle
	document.addEventListener('click', function (e) {
		var bulkStar = e.target.closest('#se-bulk-star-btn');
		if (bulkStar && typeof ajaxurl !== 'undefined') {
			e.preventDefault();
			var rowBtns = Array.prototype.slice.call(document.querySelectorAll('tbody .se-star-btn')).filter(function (b) {
				var tr = b.closest('tr');
				return !tr || tr.style.display !== 'none';
			});
			if (!rowBtns.length) return;
			var allStarred = rowBtns.every(function (b) { return b.classList.contains('is-starred'); });
			var nextStar = !allStarred;
			if (!nextStar && !window.confirm('Unstar all ' + rowBtns.length + ' visible event(s)?')) {
				return;
			}
			var body = new URLSearchParams();
			body.append('action', 'se_bulk_star');
			body.append('nonce', bulkStar.getAttribute('data-nonce') || '');
			body.append('starred', nextStar ? '1' : '0');
			rowBtns.forEach(function (b) {
				var u = b.getAttribute('data-uid');
				if (u) body.append('uids[]', u);
				b.classList.toggle('is-starred', nextStar);
				b.setAttribute('aria-pressed', nextStar ? 'true' : 'false');
				b.innerHTML = nextStar ? '&#9733;' : '&#9734;';
			});
			bulkStar.classList.toggle('is-starred', nextStar);
			bulkStar.innerHTML = nextStar ? '&#9733;' : '&#9734;';
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			});
			return;
		}

		var btn = e.target.closest('.se-star-btn');
		if (!btn || btn.id === 'se-bulk-star-btn' || btn.getAttribute('data-pending') === '1' || typeof ajaxurl === 'undefined') {
			return;
		}

		var uid = btn.getAttribute('data-uid');
		var nonce = btn.getAttribute('data-nonce');
		var wasStarred = btn.classList.contains('is-starred');

		function applyStar(starred) {
			btn.classList.toggle('is-starred', starred);
			btn.setAttribute('aria-pressed', starred ? 'true' : 'false');
			btn.innerHTML = starred ? '&#9733;' : '&#9734;';
		}

		btn.setAttribute('data-pending', '1');
		applyStar(!wasStarred);

		var body = new URLSearchParams();
		body.append('action', 'se_toggle_star');
		body.append('uid', uid);
		body.append('nonce', nonce);

		fetch(ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success) {
					applyStar(Boolean(res.data && res.data.starred));
				} else {
					applyStar(wasStarred);
				}
			})
			.catch(function () { applyStar(wasStarred); })
			.finally(function () { btn.removeAttribute('data-pending'); });
	});

	// 1b. Per-event Add to Calendar buttons toggle
	document.addEventListener('click', function (e) {
		var calBtn = e.target.closest('.se-cal-toggle-btn');
		if (!calBtn || calBtn.getAttribute('data-pending') === '1') { return; }
		var uid = calBtn.getAttribute('data-uid') || '';
		var title = calBtn.getAttribute('data-title') || '';
		var nonce = calBtn.getAttribute('data-nonce') || '';
		var wasOn = calBtn.classList.contains('is-active');

		function applyCal(on) {
			calBtn.classList.toggle('is-active', on);
			calBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
			calBtn.style.color = on ? '#2271b1' : '#cbd5e1';
		}

		calBtn.setAttribute('data-pending', '1');
		applyCal(!wasOn);

		var body = new URLSearchParams();
		body.append('action', 'se_toggle_calendar_links');
		body.append('uid', uid);
		body.append('title', title);
		body.append('nonce', nonce);

		fetch(ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data) {
					var on = Boolean(res.data.show);
					applyCal(on);
					calBtn.title = on
						? 'Show Add to Calendar buttons: On — click to hide'
						: 'Add to Calendar buttons: Off (manual) — click to enable';
				} else {
					applyCal(wasOn);
				}
			})
			.catch(function () { applyCal(wasOn); })
			.finally(function () { calBtn.removeAttribute('data-pending'); });
	});

	// 1c. Per-event Mute / Unmute toggle & Save Exclude Rules
	document.addEventListener('click', function (e) {
		var muteBtn = e.target.closest('.se-mute-btn');
		if (muteBtn && muteBtn.getAttribute('data-pending') !== '1') {
			var uid = muteBtn.getAttribute('data-uid') || '';
			var title = muteBtn.getAttribute('data-title') || '';
			var loc = muteBtn.getAttribute('data-location') || '';
			var badge = muteBtn.getAttribute('data-badge') || '';
			var nonce = muteBtn.getAttribute('data-nonce') || '';
			var wasMuted = muteBtn.classList.contains('is-muted');
			var row = muteBtn.closest('tr');
			var icon = muteBtn.querySelector('.dashicons');

			function applyMute(muted) {
				muteBtn.classList.toggle('is-muted', muted);
				muteBtn.setAttribute('aria-pressed', muted ? 'true' : 'false');
				muteBtn.style.color = muted ? '#dc2626' : '#64748b';
				if (icon) {
					icon.classList.toggle('dashicons-hidden', muted);
					icon.classList.toggle('dashicons-visibility', !muted);
				}
				if (row) { row.style.opacity = muted ? '0.55' : ''; }
			}

			muteBtn.setAttribute('data-pending', '1');
			applyMute(!wasMuted);

			var body = new URLSearchParams();
			body.append('action', 'se_toggle_event_mute');
			body.append('uid', uid);
			body.append('title', title);
			body.append('location', loc);
			body.append('badge', badge);
			body.append('nonce', nonce);

			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data) {
						var muted = Boolean(res.data.hidden);
						applyMute(muted);
						muteBtn.title = muted
							? 'Muted — click to unmute'
							: 'Visible on site — click to mute';
					} else {
						applyMute(wasMuted);
					}
				})
				.catch(function () { applyMute(wasMuted); })
				.finally(function () { muteBtn.removeAttribute('data-pending'); });
			return;
		}

		var saveRulesBtn = e.target.closest('#se-save-rules-btn');
		if (saveRulesBtn && !saveRulesBtn.disabled) {
			var rulesInput = document.getElementById('se-exclude-rules');
			var statusEl = document.getElementById('se-rules-status');
			var rNonce = saveRulesBtn.getAttribute('data-nonce') || '';
			saveRulesBtn.disabled = true;
			if (statusEl) statusEl.textContent = 'Saving…';

			var rBody = new URLSearchParams();
			rBody.append('action', 'se_save_exclude_rules');
			rBody.append('nonce', rNonce);
			rBody.append('rules', rulesInput ? rulesInput.value : '');

			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: rBody.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						window.location.reload();
					} else {
						if (statusEl) statusEl.textContent = 'Save failed.';
						saveRulesBtn.disabled = false;
					}
				})
				.catch(function () {
					if (statusEl) statusEl.textContent = 'Save failed.';
					saveRulesBtn.disabled = false;
				});
		}
	});

	// 2. Media Library Image Picker per Google Event UID
	document.addEventListener('click', function (e) {
		var pickBtn = e.target.closest('.se-pick-img');
		var clearBtn = e.target.closest('.se-clear-img');
		var cell = e.target.closest('.se-img-cell');
		if (!cell || typeof ajaxurl === 'undefined') {
			return;
		}

		var uid = cell.getAttribute('data-uid');
		var nonce = cell.getAttribute('data-nonce');

		function saveImage(imageId) {
			var body = new URLSearchParams();
			body.append('action', 'se_set_image');
			body.append('uid', uid);
			body.append('image_id', String(imageId));
			body.append('nonce', nonce);

		fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						var url = res.data && res.data.image_url ? res.data.image_url : '';
						var html = '';
						if (url) {
							html += '<img src="' + url + '" alt="" class="se-admin-thumb" />';
						} else {
							var pTitle = cell.getAttribute('data-placeholder-title') || '';
							var pAccent = cell.getAttribute('data-accent') || '#8c2318';
							var pBg = cell.getAttribute('data-ph-bg') || ('linear-gradient(145deg,' + pAccent + ' 0%,#1e293b 100%)');
							var pColor = cell.getAttribute('data-ph-color') || '#ffffff';
							var pDiv = document.createElement('div');
							pDiv.className = 'se-admin-thumb-placeholder';
							pDiv.style.background = pBg;
							pDiv.style.color = pColor;
							var pSpan = document.createElement('span');
							pSpan.textContent = pTitle;
							pDiv.appendChild(pSpan);
							html += pDiv.outerHTML;
						}
						html += '<button type="button" class="button button-small se-icon-btn se-pick-img" title="' + (url ? 'Change Image' : 'Set Image') + '" aria-label="' + (url ? 'Change Image' : 'Set Image') + '"><span class="dashicons ' + (url ? 'dashicons-edit' : 'dashicons-format-image') + '"></span></button>';
						if (url) {
							html += '<button type="button" class="button button-small se-icon-btn se-clear-img" style="color:#b91c1c;" title="Remove Image" aria-label="Remove Image"><span class="dashicons dashicons-no-alt"></span></button>';
						} else {
							html += '<button type="button" class="button button-small se-icon-btn se-hide-placeholder-btn" style="color:#64748b;" title="Hide Placeholder" aria-label="Hide Placeholder"><span class="dashicons dashicons-hidden"></span></button>';
						}
						cell.innerHTML = html;
					}
				});
		}

		if (clearBtn) {
			e.preventDefault();
			saveImage(0);
			return;
		}

		// Bulk local event checkboxes & delete
		var hidePhBtn = e.target.closest('.se-hide-placeholder-btn');
		if (hidePhBtn && typeof ajaxurl !== 'undefined') {
			e.preventDefault();
			var hCell = hidePhBtn.closest('.se-img-cell');
			if (!hCell) return;
			var hBody = new URLSearchParams();
			hBody.append('action', 'se_toggle_hide_placeholder');
			hBody.append('uid', hCell.getAttribute('data-uid') || '');
			hBody.append('nonce', hCell.getAttribute('data-nonce') || '');
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: hBody.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						window.location.reload();
					}
				});
			return;
		}

		var bulkApplyBtn = e.target.closest('#se-bulk-apply');
		if (bulkApplyBtn && typeof ajaxurl !== 'undefined') {
			e.preventDefault();
			var actionSel = document.getElementById('se-bulk-action');
			var bulkDo = actionSel ? actionSel.value : '';
			if (!bulkDo) return;
			var chks = Array.prototype.slice.call(document.querySelectorAll('.se-row-chk:checked'));
			if (!chks.length) return;
			if (bulkDo === 'delete_local' && !window.confirm('Delete selected Local WP event(s)? (Google/ICS events will be skipped)')) return;
			bulkApplyBtn.disabled = true;
			var bBody = new URLSearchParams();
			bBody.append('action', 'se_bulk_action');
			bBody.append('bulk_do', bulkDo);
			bBody.append('nonce', bulkApplyBtn.getAttribute('data-nonce') || '');
			chks.forEach(function (c) { bBody.append('uids[]', c.value); });
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: bBody.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) { if (res && res.success) window.location.reload(); });
			return;
		}

		if (pickBtn && typeof wp !== 'undefined' && wp.media) {
			e.preventDefault();
			var frame = wp.media({
				title: 'Select Event Image',
				button: { text: 'Use This Image' },
				multiple: false
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				if (att && att.id) {
					saveImage(att.id);
				}
			});
			frame.open();
		}
	});

	// 3. Sync Now Button
	document.addEventListener('click', function (e) {
		var syncBtn = e.target.closest('#se-sync-now');
		if (!syncBtn || typeof ajaxurl === 'undefined') {
			return;
		}
		var statusEl = document.getElementById('se-sync-status');
		syncBtn.disabled = true;
		if (statusEl) {
			statusEl.textContent = 'Syncing from Google Calendar…';
		}

		var body = new URLSearchParams();
		body.append('action', 'se_sync_now');
		body.append('nonce', syncBtn.getAttribute('data-nonce') || '');

		fetch(ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					if (statusEl) {
						statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Sync failed.';
					}
					syncBtn.disabled = false;
				}
			})
			.catch(function () {
				if (statusEl) {
					statusEl.textContent = 'Network error during sync.';
				}
				syncBtn.disabled = false;
			});
	});

	// 4. WP Details Modal (Description Override + More URL) & Local Event Modal
	var activeDetailsUid = '';
	var activeDetailsNonce = '';

	document.addEventListener('click', function (e) {
		if (e.target.closest('.se-modal-close') || e.target.classList.contains('se-modal')) {
			document.querySelectorAll('.se-modal').forEach(function (m) { m.hidden = true; });
			return;
		}

		var taxPill = e.target.closest('.se-tax-cat-pill, .se-tax-tag-pill');
		if (taxPill) {
			var pRow = taxPill.closest('tr');
			var pBtn = pRow ? pRow.querySelector('.se-edit-details-btn') : null;
			if (pBtn) {
				var pNext = pRow.nextElementSibling;
				if (!pNext || !pNext.classList.contains('se-inline-rollout')) {
					pBtn.click();
				}
				var focusId = taxPill.classList.contains('se-tax-cat-pill') ? 'se-rollout-cat-input' : 'se-rollout-tag-input';
				setTimeout(function () {
					var inp = document.getElementById(focusId);
					if (inp) { inp.focus(); }
				}, 50);
			}
			return;
		}

		var detBtn = e.target.closest('.se-edit-details-btn');
		if (detBtn) {
			var row = detBtn.closest('tr');
			var nextRow = row ? row.nextElementSibling : null;
			if (nextRow && nextRow.classList.contains('se-inline-rollout')) {
				nextRow.remove();
				return;
			}
			document.querySelectorAll('.se-inline-rollout').forEach(function (r) { r.remove(); });

			activeDetailsUid = detBtn.getAttribute('data-uid') || '';
			activeDetailsNonce = detBtn.getAttribute('data-nonce') || '';
			var isLocal = detBtn.getAttribute('data-is-local') === '1';
			var localEventAttr = detBtn.getAttribute('data-local-event') || '';
			var hint = isLocal
				? 'Add an optional custom "More / Learn More" URL for this local event.'
				: 'Leave blank to use the synced calendar description. Use {feed_description} to inject the live calendar text.';

			var rollout = document.createElement('tr');
			rollout.className = 'se-inline-rollout';
			var td = document.createElement('td');
			td.colSpan = 9;
			td.style.background = '#f8fafc';
			td.style.padding = '12px 16px';
			td.style.borderBottom = '2px solid #cbd5e1';

			var wrap = document.createElement('div');
			wrap.innerHTML =
				'<div style="margin-bottom:8px;">' +
					'<strong class="se-rollout-title"></strong>' +
				'</div>' +
				'<div style="margin-bottom:10px;">' +
					'<div style="display:flex;align-items:center;gap:10px;margin-bottom:4px;flex-wrap:wrap;">' +
						'<label for="se-details-desc" style="font-weight:600;">Description Override</label>' +
						'<button type="button" id="se-insert-feed-token" class="button-link" style="font-size:12px;text-decoration:none;padding:0;">+ Insert {feed_description}</button>' +
					'</div>' +
					'<textarea id="se-details-desc" rows="3" class="large-text"></textarea>' +
				'</div>' +
				'<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;align-items:start;margin-bottom:10px;">' +
					'<div>' +
						'<label style="display:block;font-weight:600;margin-bottom:4px;">Categories</label>' +
						'<div id="se-rollout-cat-pills" style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:6px;"></div>' +
						'<div style="display:flex;gap:4px;"><input type="text" id="se-rollout-cat-input" list="se-cat-datalist" placeholder="Category + Enter…" style="flex:1;min-width:0;" /><button type="button" class="button button-small se-pill-add-btn" data-kind="cat">+</button></div>' +
					'</div>' +
					'<div>' +
						'<label style="display:block;font-weight:600;margin-bottom:4px;">Tags</label>' +
						'<div id="se-rollout-tag-pills" style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:6px;"></div>' +
						'<div style="display:flex;gap:4px;"><input type="text" id="se-rollout-tag-input" list="se-tag-datalist" placeholder="Tag + Enter…" style="flex:1;min-width:0;" /><button type="button" class="button button-small se-pill-add-btn" data-kind="tag">+</button></div>' +
					'</div>' +
				'</div>' +
				'<div style="margin-bottom:12px;">' +
					'<label style="display:block;font-weight:600;margin-bottom:4px;">Learn More URL</label>' +
					'<input type="url" id="se-details-url" class="large-text" placeholder="https://..." />' +
				'</div>' +
				'<div style="display:flex;gap:8px;align-items:center;justify-content:flex-start;flex-wrap:wrap;" class="se-rollout-actions">' +
					'<button type="button" id="se-details-save" class="button button-primary">Save Details</button>' +
					'<button type="button" class="button se-rollout-cancel">Cancel</button>' +
				'</div>';

			wrap.querySelector('.se-rollout-title').textContent = detBtn.getAttribute('data-title') || 'Event Details';
			var descTa = wrap.querySelector('#se-details-desc');
			descTa.placeholder = hint;
			descTa.value = detBtn.getAttribute('data-desc-override') || '';
			wrap.querySelector('#se-details-url').value = detBtn.getAttribute('data-more-url') || '';
			wrap.querySelector('#se-insert-feed-token').style.display = isLocal ? 'none' : 'inline-block';

			var evCats = [];
			var evTags = [];
			try { evCats = JSON.parse(detBtn.getAttribute('data-categories') || '[]') || []; } catch (err) { evCats = []; }
			try { evTags = JSON.parse(detBtn.getAttribute('data-tags') || '[]') || []; } catch (err) { evTags = []; }
			rollout._seCats = evCats;
			rollout._seTags = evTags;

			function renderSePills(kind) {
				var list = (kind === 'cat') ? rollout._seCats : rollout._seTags;
				var box = wrap.querySelector(kind === 'cat' ? '#se-rollout-cat-pills' : '#se-rollout-tag-pills');
				box.innerHTML = '';
				list.forEach(function (val, idx) {
					var chip = document.createElement('span');
					chip.style.cssText = 'display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;' +
						(kind === 'cat' ? 'background:#e0f2fe;color:#0369a1;' : 'background:#f1f5f9;color:#334155;');
					var txt = document.createElement('span');
					txt.textContent = val;
					var rm = document.createElement('button');
					rm.type = 'button';
					rm.textContent = '×';
					rm.style.cssText = 'background:none;border:none;cursor:pointer;font-weight:700;padding:0;line-height:1;color:inherit;';
					rm.addEventListener('click', function () {
						list.splice(idx, 1);
						renderSePills(kind);
					});
					chip.appendChild(txt);
					chip.appendChild(rm);
					box.appendChild(chip);
				});
			}

			function addSePill(kind, raw) {
				var list = (kind === 'cat') ? rollout._seCats : rollout._seTags;
				String(raw || '').split(',').forEach(function (part) {
					var v = part.trim();
					if (v && list.indexOf(v) === -1) { list.push(v); }
				});
				renderSePills(kind);
			}

			renderSePills('cat');
			renderSePills('tag');

			['cat', 'tag'].forEach(function (kind) {
				var inp = wrap.querySelector(kind === 'cat' ? '#se-rollout-cat-input' : '#se-rollout-tag-input');
				var btnAdd = wrap.querySelector('.se-pill-add-btn[data-kind="' + kind + '"]');
				inp.addEventListener('keydown', function (ev) {
					if (ev.key === 'Enter' || ev.key === ',') {
						ev.preventDefault();
						addSePill(kind, inp.value);
						inp.value = '';
					}
				});
				btnAdd.addEventListener('click', function () {
					addSePill(kind, inp.value);
					inp.value = '';
					inp.focus();
				});
			});

			if (isLocal) {
				var actions = wrap.querySelector('.se-rollout-actions');
				var editLocalBtn = document.createElement('button');
				editLocalBtn.type = 'button';
				editLocalBtn.className = 'button se-edit-local-btn';
				editLocalBtn.textContent = 'Edit Schedule';
				editLocalBtn.setAttribute('data-uid', activeDetailsUid);
				editLocalBtn.setAttribute('data-event', localEventAttr);
				editLocalBtn.setAttribute('data-nonce', activeDetailsNonce);
				actions.insertBefore(editLocalBtn, actions.firstChild);

				var delLocalBtn = document.createElement('button');
				delLocalBtn.type = 'button';
				delLocalBtn.className = 'button-link se-delete-local-btn';
				delLocalBtn.style.color = '#b91c1c';
				delLocalBtn.textContent = 'Delete';
				delLocalBtn.setAttribute('data-uid', activeDetailsUid);
				delLocalBtn.setAttribute('data-nonce', activeDetailsNonce);
				actions.insertBefore(delLocalBtn, actions.firstChild);
			}

			td.appendChild(wrap);
			rollout.appendChild(td);
			row.parentNode.insertBefore(rollout, row.nextSibling);
			return;
		}

		if (e.target.closest('.se-rollout-cancel')) {
			var r = e.target.closest('.se-inline-rollout');
			if (r) { r.remove(); }
			return;
		}

		if (e.target.closest('#se-insert-feed-token')) {
			var ta = document.getElementById('se-details-desc');
			ta.value = (ta.value ? ta.value + '\n\n' : '') + '{feed_description}';
			ta.focus();
			return;
		}

		if (e.target.closest('#se-details-save')) {
			var btn = document.getElementById('se-details-save');
			var activeRollout = btn.closest('.se-inline-rollout');
			var catInp = activeRollout ? activeRollout.querySelector('#se-rollout-cat-input') : null;
			var tagInp = activeRollout ? activeRollout.querySelector('#se-rollout-tag-input') : null;
			var catsOut = (activeRollout && activeRollout._seCats) ? activeRollout._seCats.slice() : [];
			var tagsOut = (activeRollout && activeRollout._seTags) ? activeRollout._seTags.slice() : [];
			if (catInp && catInp.value.trim()) { catsOut.push(catInp.value.trim()); }
			if (tagInp && tagInp.value.trim()) { tagsOut.push(tagInp.value.trim()); }

			btn.disabled = true;
			var body = new URLSearchParams();
			body.append('action', 'se_save_details');
			body.append('uid', activeDetailsUid);
			body.append('nonce', activeDetailsNonce);
			body.append('desc_override', document.getElementById('se-details-desc').value);
			body.append('more_url', document.getElementById('se-details-url').value);
			body.append('categories', JSON.stringify(catsOut));
			body.append('tags', JSON.stringify(tagsOut));

		fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						var parentRow = activeRollout ? activeRollout.previousElementSibling : null;
						var detTrigger = parentRow ? parentRow.querySelector('.se-edit-details-btn') : null;
						if (detTrigger && parentRow) {
							detTrigger.setAttribute('data-desc-override', document.getElementById('se-details-desc').value);
							detTrigger.setAttribute('data-more-url', document.getElementById('se-details-url').value);
							detTrigger.setAttribute('data-categories', JSON.stringify(catsOut));
							detTrigger.setAttribute('data-tags', JSON.stringify(tagsOut));
							var baseSearch = (detTrigger.getAttribute('data-title') || '') + ' ' + catsOut.join(' ') + ' ' + tagsOut.join(' ');
							parentRow.setAttribute('data-se-admin-search', baseSearch.toLowerCase());
							var taxCell = parentRow.querySelector('td:nth-child(6)');
							if (taxCell) {
								taxCell.innerHTML = '';
								if (!catsOut.length && !tagsOut.length) {
									taxCell.innerHTML = '&mdash;';
								} else {
									if (catsOut.length) {
										var cDiv = document.createElement('div');
										cDiv.className = 'se-tax-row';
										catsOut.forEach(function (c) {
											var b = document.createElement('button');
											b.type = 'button';
											b.className = 'se-tax-cat-pill';
											b.textContent = c;
											cDiv.appendChild(b);
										});
										taxCell.appendChild(cDiv);
									}
									if (tagsOut.length) {
										var tDiv = document.createElement('div');
										tDiv.className = 'se-tax-row';
										tDiv.style.marginTop = '3px';
										tagsOut.forEach(function (t) {
											var b = document.createElement('button');
											b.type = 'button';
											b.className = 'se-tax-tag-pill';
											b.textContent = '#' + t;
											tDiv.appendChild(b);
										});
										taxCell.appendChild(tDiv);
									}
								}
							}
						}
						if (activeRollout) { activeRollout.remove(); }
					} else {
						btn.disabled = false;
					}
				});
			return;
		}

		var addBtn = e.target.closest('#se-add-local-btn');
		if (addBtn) {
			document.getElementById('se-local-modal-title').textContent = 'Add Local Event';
			document.getElementById('se-local-uid').value = '';
			document.getElementById('se-local-title').value = '';
			document.getElementById('se-local-start-date').value = '';
			document.getElementById('se-local-end-date').value = '';
			document.getElementById('se-local-start-time').value = '09:00';
			document.getElementById('se-local-end-time').value = '17:00';
			document.getElementById('se-local-allday').checked = false;
			document.getElementById('se-local-repeat').value = 'none';
			document.getElementById('se-local-location').value = '';
			document.getElementById('se-local-desc').value = '';
			document.getElementById('se-local-modal').hidden = false;
			return;
		}

		var editLocalBtn = e.target.closest('.se-edit-local-btn');
		if (editLocalBtn) {
			var ev = JSON.parse(editLocalBtn.getAttribute('data-event') || '{}');
			document.getElementById('se-local-modal-title').textContent = 'Edit Local Event';
			document.getElementById('se-local-uid').value = editLocalBtn.getAttribute('data-uid') || '';
			document.getElementById('se-local-title').value = ev.title || '';
			document.getElementById('se-local-start-date').value = ev.start_date || '';
			document.getElementById('se-local-end-date').value = ev.end_date || '';
			document.getElementById('se-local-start-time').value = ev.start_time || '09:00';
			document.getElementById('se-local-end-time').value = ev.end_time || '17:00';
			document.getElementById('se-local-allday').checked = Boolean(ev.allday);
			document.getElementById('se-local-repeat').value = ev.repeat || 'none';
			document.getElementById('se-local-location').value = ev.location || '';
			document.getElementById('se-local-desc').value = ev.description || '';
			document.getElementById('se-local-modal').hidden = false;
			return;
		}

		if (e.target.closest('#se-local-save')) {
			var saveBtn = document.getElementById('se-local-save');
			var syncBtn = document.getElementById('se-add-local-btn');
			saveBtn.disabled = true;
			var body2 = new URLSearchParams();
			body2.append('action', 'se_save_local_event');
			body2.append('nonce', syncBtn ? syncBtn.getAttribute('data-nonce') : '');
			body2.append('uid', document.getElementById('se-local-uid').value);
			body2.append('title', document.getElementById('se-local-title').value);
			body2.append('start_date', document.getElementById('se-local-start-date').value);
			body2.append('end_date', document.getElementById('se-local-end-date').value);
			body2.append('start_time', document.getElementById('se-local-start-time').value);
			body2.append('end_time', document.getElementById('se-local-end-time').value);
			if (document.getElementById('se-local-allday').checked) {
				body2.append('allday', '1');
			}
			body2.append('repeat', document.getElementById('se-local-repeat').value);
			body2.append('location', document.getElementById('se-local-location').value);
			body2.append('description', document.getElementById('se-local-desc').value);

		fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body2.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						window.location.reload();
					} else {
						alert((res && res.data && res.data.message) ? res.data.message : 'Error saving event.');
						saveBtn.disabled = false;
					}
				});
			return;
		}

		var delBtn = e.target.closest('.se-delete-local-btn');
		if (delBtn && confirm('Delete this local event?')) {
			var body3 = new URLSearchParams();
			body3.append('action', 'se_delete_local_event');
			body3.append('uid', delBtn.getAttribute('data-uid') || '');
			body3.append('nonce', delBtn.getAttribute('data-nonce') || '');
		fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body3.toString()
			}).then(function () { window.location.reload(); });
		}
	});

	// 5. 2-Tab Live Preview & Click-to-Copy Shortcode Builder
	var previewTimer = null;
	var previewController = null;
	var pvMode = 'starred';

	function schedulePreview(delay) {
		if (previewTimer) {
			clearTimeout(previewTimer);
		}
		previewTimer = setTimeout(refreshPreview, typeof delay === 'number' ? delay : 200);
	}

	function val(id) {
		var el = document.getElementById(id);
		return el ? el.value : '';
	}

	function checked(id) {
		var el = document.getElementById(id);
		return Boolean(el && el.checked);
	}

	function updateGeneratedShortcode() {
		var scEl = document.getElementById('se-live-shortcode');
		if (!scEl) {
			return;
		}
		var layoutNumMap = { list: '1', pills: '2', cards: '3', showcase: '4', grid: '5', scroll: '6', custom: '7' };
		var layoutVal = val('se_pv_layout') || 'pills';
		var layoutNum = layoutNumMap[layoutVal] || layoutVal;
		var isStarred = (pvMode === 'starred');
		var parts = ['starlight_events'];
		if (isStarred) parts.push('starred="true"');
		parts.push('layout="' + layoutNum + '"');

		parts.push('show_image="' + (checked('se_pv_image') ? 'true' : 'false') + '"');
		if (!checked('se_pv_date')) parts.push('show_date="false"');
		if (!checked('se_pv_time')) parts.push('show_time="false"');
		if (checked('se_pv_location')) parts.push('show_location="true"');
		if (checked('se_pv_excerpt')) parts.push('show_excerpt="true"');

		if (isStarred) {
			var w = val('se_pv_window');
			if (w && w !== 'rolling') parts.push('window="' + w + '"');
			if (w === 'rolling' && val('se_pv_days') !== '30') parts.push('days="' + val('se_pv_days') + '"');
			if (val('se_pv_min') && val('se_pv_min') !== '0') parts.push('min_events="' + val('se_pv_min') + '"');
			if (val('se_pv_limit') && val('se_pv_limit') !== '0') parts.push('limit="' + val('se_pv_limit') + '"');
		} else {
			if (val('se_pv_limit') && val('se_pv_limit') !== '0') parts.push('limit="' + val('se_pv_limit') + '"');
		}
		if (val('se_pv_pagination') && val('se_pv_pagination') !== 'none') parts.push('pagination="' + val('se_pv_pagination') + '"');

		if (val('se_pv_recurring') !== 'smart') parts.push('recurring="' + val('se_pv_recurring') + '"');
		if (!checked('se_pv_merge')) parts.push('merge_same_title="false"');
		if (val('se_pv_click') !== 'expand') parts.push('click_mode="' + val('se_pv_click') + '"');
		if (val('se_pv_cal_links') && val('se_pv_cal_links') !== 'both') parts.push('calendar_links="' + val('se_pv_cal_links') + '"');
		if (val('se_pv_width') && val('se_pv_width') !== '100%') parts.push('width="' + val('se_pv_width') + '"');
		if (checked('se_pv_scroll')) {
			parts.push('scroll="true"');
			if (val('se_pv_height')) parts.push('height="' + val('se_pv_height') + '"');
		}
		if (val('se_pv_calendar')) parts.push('calendar="' + val('se_pv_calendar') + '"');
		if (val('se_pv_header')) parts.push('header="' + val('se_pv_header').replace(/"/g, '') + '"');
		if (val('se_pv_subheader')) parts.push('subheader="' + val('se_pv_subheader').replace(/"/g, '') + '"');
		if (checked('se_pv_month_headers')) {
			parts.push('month_headers="true"');
			if (val('se_pv_month_tpl') && val('se_pv_month_tpl') !== '{month} {year}') {
				parts.push('month_header_tpl="' + val('se_pv_month_tpl').replace(/"/g, '') + '"');
			}
		}
		if (val('se_pv_accent')) parts.push('accent="' + val('se_pv_accent') + '"');
		if (val('se_container_bg') === 'preset' && val('se_bg_preset')) {
			parts.push('preset="' + val('se_bg_preset') + '"');
		}
		if (checked('se_pv_search')) parts.push('show_search="true"');
		if (checked('se_pv_cal_filter')) parts.push('show_calendar_filter="true"');
		if (checked('se_pv_tax_filters')) parts.push('show_tax_filters="true"');

		scEl.textContent = '[' + parts.join(' ') + ']';
	}

	function refreshPreview() {
		var stage = document.getElementById('se-preview-stage');
		var btn = document.getElementById('se-preview-refresh');
		var form = document.querySelector('.se-settings-wrap form');
		if (!stage || !btn || !form || typeof ajaxurl === 'undefined') {
			return;
		}

		updateGeneratedShortcode();

		if (previewController) {
			previewController.abort();
		}
		previewController = typeof AbortController !== 'undefined' ? new AbortController() : null;

		var statusEl = document.getElementById('se-preview-status');
		var styleEl = document.getElementById('se-preview-dynamic-css');

		btn.disabled = true;
		if (statusEl) {
			statusEl.textContent = 'Updating preview…';
		}

		var params = new URLSearchParams();
		params.append('action', 'se_preview');
		params.append('nonce', btn.getAttribute('data-nonce') || '');

		form.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (!el.name || el.name.indexOf('se_settings[') !== 0) {
				return;
			}
			if (el.type === 'checkbox' || el.type === 'radio') {
				if (el.checked) params.append(el.name, el.value || '1');
			} else {
				params.append(el.name, el.value);
			}
		});

		var isStarred = (pvMode === 'starred');
		if (isStarred) params.append('se_pv[starred_only]', '1');
		params.append('se_pv[layout]', val('se_pv_layout'));
		params.append('se_pv[window]', isStarred ? val('se_pv_window') : 'upcoming');
		params.append('se_pv[rolling_days]', val('se_pv_days') || '30');
		params.append('se_pv[min_events]', isStarred ? (val('se_pv_min') || '0') : '0');
		params.append('se_pv[limit]', val('se_pv_limit') || '0');
		params.append('se_pv[pagination]', val('se_pv_pagination') || 'none');
		params.append('se_pv[recurring]', val('se_pv_recurring') || 'group');
		if (checked('se_pv_merge')) params.append('se_pv[merge_same_title]', '1');
		if (checked('se_pv_date')) params.append('se_pv[show_date]', '1');
		if (checked('se_pv_time')) params.append('se_pv[show_time]', '1');
		if (checked('se_pv_image')) params.append('se_pv[show_image]', '1');
		params.append('se_pv[placeholder_image]', '1');
		if (checked('se_pv_location')) params.append('se_pv[show_location]', '1');
		if (checked('se_pv_excerpt')) params.append('se_pv[show_excerpt]', '1');
		params.append('se_pv[click_mode]', val('se_pv_click') || 'expand');
		params.append('se_pv[calendar_links]', val('se_pv_cal_links') || 'both');
		params.append('se_pv[container_bg]', val('se_container_bg') || 'none');
		params.append('se_pv[view_all_url]', val('se_pv_view_all_url') || '');
		params.append('se_pv[view_all_text]', val('se_pv_view_all_text') || '');
		params.append('se_pv[width]', val('se_pv_width') || '');
		params.append('se_pv[height]', val('se_pv_height') || '420px');
		if (checked('se_pv_scroll')) params.append('se_pv[scroll]', '1');
		params.append('se_pv[calendar]', val('se_pv_calendar') || '');
		params.append('se_pv[header]', val('se_pv_header') || '');
		params.append('se_pv[subheader]', val('se_pv_subheader') || '');
		if (checked('se_pv_month_headers')) params.append('se_pv[month_headers]', '1');
		params.append('se_pv[month_header_tpl]', val('se_pv_month_tpl') || '{month} {year}');
		params.append('se_pv[accent]', val('se_pv_accent') || '');
		params.append('se_pv[preset]', '');
		if (checked('se_pv_search')) params.append('se_pv[show_search]', '1');
		if (checked('se_pv_cal_filter')) params.append('se_pv[show_calendar_filter]', '1');
		if (checked('se_pv_tax_filters')) params.append('se_pv[show_tax_filters]', '1');

		fetch(ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: params.toString(),
			signal: previewController ? previewController.signal : undefined
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data) {
					if (styleEl) styleEl.textContent = res.data.css || '';
					stage.innerHTML = res.data.html || '';
					if (window.seInitPagination) window.seInitPagination();
					if (statusEl) {
						statusEl.textContent = (isStarred ? 'Starred Highlights' : 'Full Events Page') + ': showing ' + res.data.count + ' event(s).';
					}
				}
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') return;
				if (statusEl) statusEl.textContent = 'Could not load preview.';
			})
			.finally(function () {
				btn.disabled = false;
			});
	}

	document.addEventListener('DOMContentLoaded', function () {
		var stage = document.getElementById('se-preview-stage');
		var btn = document.getElementById('se-preview-refresh');
		var bgSelect = document.getElementById('se-preview-bg');
		var form = document.querySelector('.se-settings-wrap form');
		var builder = document.querySelector('.se-pv-builder');

		if (!stage) return;

		var pvState = window.seSavedPreview || { starred: {}, full: {} };

		function setVal(id, v) { var el = document.getElementById(id); if (el && v !== undefined && v !== null) el.value = v; }
		function setChk(id, v) { var el = document.getElementById(id); if (el) el.checked = Boolean(v); }
		function setSave(k, v) { var el = document.getElementById('se_save_' + k); if (el) el.value = v; }

		function loadPvTab(mode) {
			var st = pvState[mode] || {};
			setVal('se_pv_layout', st.layout || (mode === 'starred' ? 'pills' : 'showcase'));
			setVal('se_pv_limit', st.limit !== undefined ? st.limit : (mode === 'starred' ? '0' : '25'));
			setVal('se_pv_pagination', st.pagination || 'none');
			if (mode === 'starred') {
				setVal('se_pv_window', st.window || 'rolling');
				setVal('se_pv_days', st.rolling_days || '30');
				setVal('se_pv_min', st.min_events !== undefined ? st.min_events : '4');
			}
			setVal('se_pv_recurring', st.recurring || 'smart');
			setChk('se_pv_merge', st.merge_same_title !== undefined ? st.merge_same_title : true);
			setChk('se_pv_date', st.show_date !== undefined ? st.show_date : true);
			setChk('se_pv_time', st.show_time !== undefined ? st.show_time : true);
			setChk('se_pv_image', st.show_image !== undefined ? st.show_image : (mode === 'full'));
			setChk('se_pv_location', Boolean(st.show_location));
			setChk('se_pv_excerpt', Boolean(st.show_excerpt));
			setVal('se_pv_click', st.click_mode || 'expand');
			setVal('se_pv_cal_links', st.calendar_links || (mode === 'full' ? 'both' : 'none'));
			syncCalDropdown();
			setVal('se_container_bg', st.container_bg || 'none');
			if (typeof syncBgModeGroups === 'function') syncBgModeGroups();
			setVal('se_pv_width', st.width || '100%');
			setChk('se_pv_scroll', Boolean(st.scroll));
			setVal('se_pv_height', st.height || '420px');
			setChk('se_pv_search', Boolean(st.show_search));
			setChk('se_pv_cal_filter', Boolean(st.show_calendar_filter));
			setChk('se_pv_tax_filters', Boolean(st.show_tax_filters));
			setVal('se_pv_calendar', st.calendar || '');
			setVal('se_pv_header', st.header || '');
			setVal('se_pv_subheader', st.subheader || '');
			setChk('se_pv_month_headers', Boolean(st.month_headers));
			setVal('se_pv_month_tpl', st.month_header_tpl || '{month} {year}');
			setVal('se_pv_accent', st.accent_override || '');
			setVal('se_pv_view_all_url', st.view_all_url || '');
			setVal('se_pv_view_all_text', st.view_all_text || '');
		}

		function capturePvTab(mode) {
			var p = (mode === 'full') ? 'full_' : '';
			var cur = {
				layout: val('se_pv_layout'),
				limit: val('se_pv_limit') || '0',
				pagination: val('se_pv_pagination') || 'none',
				recurring: val('se_pv_recurring') || 'smart',
				merge_same_title: checked('se_pv_merge'),
				show_date: checked('se_pv_date'),
				show_time: checked('se_pv_time'),
				show_image: checked('se_pv_image'),
				placeholder_image: true,
				show_location: checked('se_pv_location'),
				show_excerpt: checked('se_pv_excerpt'),
				click_mode: val('se_pv_click') || 'expand',
				calendar_links: val('se_pv_cal_links') || 'none',
				container_bg: val('se_container_bg') || 'none',
				width: val('se_pv_width') || '100%',
				scroll: checked('se_pv_scroll'),
				height: val('se_pv_height') || '420px',
				show_search: checked('se_pv_search'),
				show_calendar_filter: checked('se_pv_cal_filter'),
				show_tax_filters: checked('se_pv_tax_filters'),
				calendar: val('se_pv_calendar') || '',
				header: val('se_pv_header') || '',
				subheader: val('se_pv_subheader') || '',
				month_headers: checked('se_pv_month_headers'),
				month_header_tpl: val('se_pv_month_tpl') || '{month} {year}',
				accent_override: val('se_pv_accent') || '',
				view_all_url: val('se_pv_view_all_url') || '',
				view_all_text: val('se_pv_view_all_text') || ''
			};
			if (mode === 'starred') {
				cur.window = val('se_pv_window') || 'rolling';
				cur.rolling_days = val('se_pv_days') || '30';
				cur.min_events = val('se_pv_min') || '0';
				setSave('window', cur.window);
				setSave('rolling_days', cur.rolling_days);
				setSave('min_events', cur.min_events);
			}
			pvState[mode] = cur;
			setSave(p + 'layout', cur.layout);
			setSave(p + 'limit', cur.limit);
			setSave(p + 'pagination', cur.pagination);
			setSave(p + 'recurring', cur.recurring);
			setSave(p + 'merge_same_title', cur.merge_same_title ? '1' : '0');
			setSave(p + 'show_date', cur.show_date ? '1' : '0');
			setSave(p + 'show_time', cur.show_time ? '1' : '0');
			setSave(p + 'show_image', cur.show_image ? '1' : '0');
			setSave(p + 'placeholder_image', cur.placeholder_image ? '1' : '0');
			setSave(p + 'show_location', cur.show_location ? '1' : '0');
			setSave(p + 'show_excerpt', cur.show_excerpt ? '1' : '0');
			setSave(p + 'click_mode', cur.click_mode);
			setSave(p + 'calendar_links', cur.calendar_links);
			setSave(p + 'container_bg', cur.container_bg);
			setSave(p + 'width', cur.width);
			setSave(p + 'scroll', cur.scroll ? '1' : '0');
			setSave(p + 'height', cur.height);
			setSave(p + 'show_search', cur.show_search ? '1' : '0');
			setSave(p + 'show_calendar_filter', cur.show_calendar_filter ? '1' : '0');
			setSave(p + 'show_tax_filters', cur.show_tax_filters ? '1' : '0');
			setSave(p + 'calendar', cur.calendar);
			setSave(p + 'header', cur.header);
			setSave(p + 'subheader', cur.subheader);
			setSave(p + 'month_headers', cur.month_headers ? '1' : '0');
			setSave(p + 'month_header_tpl', cur.month_header_tpl);
			setSave(p + 'accent_override', cur.accent_override);
			setSave(p + 'view_all_url', cur.view_all_url);
			setSave(p + 'view_all_text', cur.view_all_text);
		}

		loadPvTab(pvMode);

		document.querySelectorAll('.se-pv-tab').forEach(function (tab) {
			tab.addEventListener('click', function () {
				capturePvTab(pvMode);
				document.querySelectorAll('.se-pv-tab').forEach(function (t) { t.classList.remove('is-active'); });
				tab.classList.add('is-active');
				pvMode = tab.getAttribute('data-mode') || 'starred';

				var starredRow = document.querySelector('.se-pv-starred-only');
				if (starredRow) starredRow.style.display = (pvMode === 'starred') ? 'flex' : 'none';

				loadPvTab(pvMode);
				schedulePreview(0);
			});
		});

		var expandBtn = document.getElementById('se-pv-expand');
		var grid = document.querySelector('.se-settings-grid');
		if (expandBtn && grid) {
			expandBtn.addEventListener('click', function () {
				var wide = grid.classList.toggle('is-wide-preview');
				expandBtn.innerHTML = wide ? '&#x2921; Side-by-Side' : '&#x2922; Wide View';
			});
		}

		function syncCalDropdown() {
			var cb = document.getElementById('se_pv_cal_dropdown');
			if (cb) cb.checked = (val('se_pv_click') === 'expand' && (val('se_pv_cal_links') || 'none') !== 'none');
		}

		function syncBgModeGroups() {
			var cbg = document.getElementById('se_container_bg');
			var mode = cbg ? cbg.value : 'none';
			document.querySelectorAll('.se-bg-group').forEach(function (grp) {
				var target = grp.getAttribute('data-se-bg-group');
				grp.hidden = (target !== mode);
			});
			var calLinks = val('se_pv_cal_links') || 'both';
			var gRow = document.getElementById('se-row-google-label');
			var iRow = document.getElementById('se-row-ical-label');
			var l7Row = document.getElementById('se-row-layout7-html');
			if (gRow) gRow.style.display = (calLinks === 'both' || calLinks === 'google') ? '' : 'none';
			if (iRow) iRow.style.display = (calLinks === 'both' || calLinks === 'ical') ? '' : 'none';
			if (l7Row) l7Row.style.display = (val('se_pv_layout') === 'custom') ? '' : 'none';
		}
		syncBgModeGroups();
		syncCalDropdown();

		if (btn) btn.addEventListener('click', function () { schedulePreview(0); });

		var pickBgBtn = document.getElementById('se-pick-bg-img');
		var clearBgBtn = document.getElementById('se-clear-bg-img');
		var bgUrlInput = document.getElementById('se_container_bg_image');
		var bgThumb = document.getElementById('se_bg_thumb_preview');
		if (pickBgBtn && typeof wp !== 'undefined' && wp.media) {
			pickBgBtn.addEventListener('click', function (e) {
				e.preventDefault();
				var bgFrame = wp.media({
					title: 'Select Background Image',
					button: { text: 'Use Background Image' },
					multiple: false,
					library: { type: 'image' }
				});
				bgFrame.on('select', function () {
					var att = bgFrame.state().get('selection').first().toJSON();
					if (bgUrlInput) bgUrlInput.value = att.url || '';
					if (bgThumb) {
						bgThumb.src = att.url || '';
						bgThumb.hidden = !att.url;
					}
					if (clearBgBtn) clearBgBtn.hidden = !att.url;
					pickBgBtn.textContent = att.url ? 'Change Background Image' : 'Select Background Image';
					var cbg = document.getElementById('se_container_bg');
					if (cbg && cbg.value !== 'image') {
						cbg.value = 'image';
						syncBgModeGroups();
					}
					schedulePreview(0);
				});
				bgFrame.open();
			});
		}
		if (clearBgBtn) {
			clearBgBtn.addEventListener('click', function () {
				if (bgUrlInput) bgUrlInput.value = '';
				if (bgThumb) { bgThumb.src = ''; bgThumb.hidden = true; }
				clearBgBtn.hidden = true;
				if (pickBgBtn) pickBgBtn.textContent = 'Select Background Image';
				schedulePreview(0);
			});
		}

		if (form) {
			form.addEventListener('submit', function () {
				capturePvTab(pvMode);
			});
			form.addEventListener('change', function (e) {
			if (e.target && e.target.id === 'se_pv_cal_dropdown') {
				var cl = document.getElementById('se_pv_cal_links');
				var ck = document.getElementById('se_pv_click');
				if (e.target.checked) {
					if (ck) ck.value = 'expand';
					if (cl && cl.value === 'none') cl.value = 'both';
				} else {
					if (ck) ck.value = 'link';
					if (cl) cl.value = 'none';
				}
				syncBgModeGroups();
			} else if (e.target && (e.target.id === 'se_pv_cal_links' || e.target.id === 'se_pv_click')) {
				syncCalDropdown();
			}
				if (e.target && (e.target.id === 'se_container_bg' || e.target.id === 'se_pv_cal_links' || e.target.id === 'se_pv_layout')) {
					syncBgModeGroups();
				}
				if (e.target && e.target.name === 'se_settings[bg_preset]') {
					var cbg = document.getElementById('se_container_bg');
					if (cbg && cbg.value === 'none') {
						cbg.value = 'preset';
						syncBgModeGroups();
					}
					applyInstantPreset(e.target.value);
					updateGeneratedShortcode();
					return;
				}
				capturePvTab(pvMode);
				schedulePreview(150);
			});
		}
		document.querySelectorAll('.se-range-slider').forEach(function (slider) {
			slider.addEventListener('input', function () {
				var out = document.getElementById(slider.getAttribute('data-readout'));
				if (out) out.textContent = slider.value + '%';
				schedulePreview(80);
			});
		});

		function applyInstantPreset(preset) {
			var outer = document.querySelector('#se-preview-stage .se-outer');
			if (!outer) return;
			if (!preset) {
				schedulePreview(0);
				return;
			}
			var key = preset;
			if (key === 'auto') {
				var m = new Date().getMonth() + 1;
				if (m === 11 || m === 12) key = 'holiday';
				else if (m === 1 || m === 2) key = 'winter';
				else if (m >= 3 && m <= 5) key = 'spring';
				else if (m >= 6 && m <= 8) key = 'summer';
				else key = 'autumn';
			}
			var dotsL = 'radial-gradient(rgba(255,255,255,0.12) 1.5px,transparent 1.5px) 0 0/14px 14px';
			var dotsD = 'radial-gradient(rgba(15,23,42,0.07) 1.5px,transparent 1.5px) 0 0/14px 14px';
			var map = {
				holiday: { bg: dotsL + ',linear-gradient(155deg,#a93518 0%,#531622 52%,#162b24 100%)', dark: true },
				winter:  { bg: dotsL + ',linear-gradient(155deg,#1e3a5f 0%,#1e293b 55%,#0f172a 100%)', dark: true },
				spring:  { bg: dotsL + ',linear-gradient(155deg,#115e59 0%,#0f766e 48%,#1e3a3a 100%)', dark: true },
				summer:  { bg: dotsL + ',linear-gradient(155deg,#1d4ed8 0%,#312e81 55%,#92400e 100%)', dark: true },
				autumn:  { bg: dotsL + ',linear-gradient(155deg,#9a3412 0%,#451a03 60%,#1c1917 100%)', dark: true },
				dark:    { bg: dotsL + ',linear-gradient(155deg,#334155 0%,#1e293b 55%,#0f172a 100%)', dark: true },
				light:   { bg: dotsD + ',linear-gradient(155deg,#fefce8 0%,#f8fafc 55%,#e2e8f0 100%)', dark: false }
			};
			var p = map[key];
			if (!p) return;
			outer.classList.add('se-has-preset');
			outer.style.setProperty('--se-preset-bg', p.bg);
			outer.style.setProperty('--se-header-color', p.dark ? '#ffffff' : 'var(--se-text)');
		}

		var copyBox = document.getElementById('se-copy-shortcode');
		if (copyBox) {
			copyBox.addEventListener('click', function () {
				var scEl = document.getElementById('se-live-shortcode');
				var badge = document.getElementById('se-copy-badge');
				if (scEl && navigator.clipboard) {
					navigator.clipboard.writeText(scEl.textContent).then(function () {
						if (badge) badge.textContent = 'Copied!';
						setTimeout(function () { if (badge) badge.textContent = 'Copy'; }, 1500);
					});
				}
			});
		}
		schedulePreview(0);
	});

	function filterAdminEventRows() {
		var searchEl = document.getElementById('se-events-search');
		var srcEl = document.getElementById('se-events-source-filter');
		var q = searchEl ? (searchEl.value || '').trim().toLowerCase() : '';
		var src = srcEl ? (srcEl.value || '').trim().toLowerCase() : '';
		document.querySelectorAll('tr[data-se-admin-search]').forEach(function (tr) {
			var hay = tr.getAttribute('data-se-admin-search') || '';
			var rowSrc = tr.getAttribute('data-se-admin-src') || '';
			var matchQ = (!q || hay.indexOf(q) !== -1);
			var matchS = (!src || rowSrc === src);
			tr.style.display = (matchQ && matchS) ? '' : 'none';
		});
	}

	document.addEventListener('change', function (e) {
		if (e.target && e.target.id === 'se-select-all') {
			var checkedAll = Boolean(e.target.checked);
			document.querySelectorAll('tr[data-se-admin-search]').forEach(function (tr) {
				if (tr.style.display === 'none') return;
				var chk = tr.querySelector('.se-row-chk');
				if (chk) chk.checked = checkedAll;
			});
		}
		if (e.target && e.target.id === 'se-events-source-filter') {
			filterAdminEventRows();
		}
		if (e.target && e.target.id === 'se-events-placeholder-theme' && typeof ajaxurl !== 'undefined') {
			var phSel = e.target;
			var phBody = new URLSearchParams();
			phBody.append('action', 'se_set_placeholder_theme');
			phBody.append('theme', phSel.value || 'match');
			phBody.append('nonce', phSel.getAttribute('data-nonce') || '');
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: phBody.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data) {
						if (res.data.theme === 'none') {
							window.location.reload();
							return;
						}
						document.querySelectorAll('.se-img-cell').forEach(function (c) {
							c.setAttribute('data-ph-bg', res.data.bg);
							c.setAttribute('data-ph-color', res.data.color);
						});
						document.querySelectorAll('.se-admin-thumb-placeholder').forEach(function (el) {
							el.style.background = res.data.bg;
							el.style.color = res.data.color;
						});
					}
				});
		}
	});

	document.addEventListener('input', function (e) {
		if (e.target && e.target.id === 'se-events-search') {
			filterAdminEventRows();
		}
	});

	// Settings page: Categories & Tags Manager.
	var taxMgr = document.getElementById('se-tax-manager-rollup');
	if (taxMgr) {
		var renderMgrList = function (kind, map) {
			var box = document.getElementById(kind === 'tag' ? 'se-mgr-tag-list' : 'se-mgr-cat-list');
			if (!box) { return; }
			box.innerHTML = '';
			Object.keys(map || {}).forEach(function (name) {
				var count = map[name];
				var span = document.createElement('span');
				span.className = 'se-mgr-pill ' + (kind === 'tag' ? 'se-tax-tag-pill' : 'se-tax-cat-pill');
				span.setAttribute('data-kind', kind);
				span.setAttribute('data-val', name);
				span.setAttribute('data-count', String(count));
				span.style.cssText = 'display:inline-flex;align-items:center;gap:5px;padding:3px 9px;cursor:default;';

				var lbl = document.createElement('span');
				lbl.textContent = (kind === 'tag' ? '#' : '') + name + ' ';
				var sm = document.createElement('small');
				sm.style.opacity = '.7';
				sm.textContent = '(' + count + ')';
				lbl.appendChild(sm);

				var ren = document.createElement('button');
				ren.type = 'button';
				ren.className = 'se-mgr-rename';
				ren.title = 'Rename';
				ren.style.cssText = 'background:none;border:none;cursor:pointer;padding:0;color:inherit;font-size:12px;';
				ren.innerHTML = '&#9998;';

				var del = document.createElement('button');
				del.type = 'button';
				del.className = 'se-mgr-del';
				del.title = 'Delete';
				del.style.cssText = 'background:none;border:none;cursor:pointer;padding:0;color:inherit;font-weight:700;font-size:13px;';
				del.innerHTML = '&times;';

				span.appendChild(lbl);
				span.appendChild(ren);
				span.appendChild(del);
				box.appendChild(span);
			});
		};

		var runMgrOp = function (op, kind, val, newVal) {
			var body = new URLSearchParams();
			body.append('action', 'se_manage_taxonomy');
			body.append('nonce', taxMgr.getAttribute('data-nonce') || '');
			body.append('op', op);
			body.append('kind', kind);
			body.append('value', val || '');
			if (newVal) { body.append('new_value', newVal); }
			fetch(ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success && res.data) {
						renderMgrList('cat', res.data.categories);
						renderMgrList('tag', res.data.tags);
					}
				});
		};

		taxMgr.addEventListener('keydown', function (e) {
			if ((e.target.id === 'se-mgr-cat-input' || e.target.id === 'se-mgr-tag-input') && e.key === 'Enter') {
				e.preventDefault();
				var kind = e.target.id === 'se-mgr-tag-input' ? 'tag' : 'cat';
				var val = e.target.value.trim();
				if (val) {
					e.target.value = '';
					runMgrOp('add', kind, val);
				}
			}
		});

		taxMgr.addEventListener('click', function (e) {
			var addBtn = e.target.closest('.se-mgr-add-btn');
			if (addBtn) {
				var kind = addBtn.getAttribute('data-kind') || 'cat';
				var inp = document.getElementById(kind === 'tag' ? 'se-mgr-tag-input' : 'se-mgr-cat-input');
				if (inp && inp.value.trim()) {
					var val = inp.value.trim();
					inp.value = '';
					runMgrOp('add', kind, val);
				}
				return;
			}
			var renBtn = e.target.closest('.se-mgr-rename');
			if (renBtn) {
				var pill = renBtn.closest('.se-mgr-pill');
				if (!pill) { return; }
				var cur = pill.getAttribute('data-val') || '';
				var kindR = pill.getAttribute('data-kind') || 'cat';
				var next = window.prompt('Rename "' + cur + '" to:', cur);
				if (next && next.trim() && next.trim() !== cur) {
					runMgrOp('rename', kindR, cur, next.trim());
				}
				return;
			}
			var delBtn = e.target.closest('.se-mgr-del');
			if (delBtn) {
				var dPill = delBtn.closest('.se-mgr-pill');
				if (!dPill) { return; }
				var dVal = dPill.getAttribute('data-val') || '';
				var dKind = dPill.getAttribute('data-kind') || 'cat';
				var cnt = parseInt(dPill.getAttribute('data-count') || '0', 10);
				if (cnt > 0 && !window.confirm('Delete "' + dVal + '"? This will also remove it from ' + cnt + ' event(s).')) {
					return;
				}
				runMgrOp('delete', dKind, dVal);
			}
		});
	}
})();
