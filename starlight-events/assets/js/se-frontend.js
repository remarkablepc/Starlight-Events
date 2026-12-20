(function () {
	'use strict';

	function toggleDrawer(trigger) {
		var item = trigger.closest('.se-is-expandable');
		if (!item) {
			return;
		}
		var drawer = item.querySelector('.se-drawer');
		if (!drawer) {
			return;
		}
		var expanded = trigger.getAttribute('aria-expanded') === 'true';
		trigger.setAttribute('aria-expanded', expanded ? 'false' : 'true');
		item.classList.toggle('is-open', !expanded);
		drawer.hidden = expanded;
	}

	document.addEventListener('click', function (e) {
		var scopeBtn = e.target.closest('.se-cal-scope-btn');
		if (scopeBtn) {
			var actions = scopeBtn.closest('.se-drawer-actions');
			if (actions) {
				var scope = scopeBtn.getAttribute('data-se-scope') || 'single';
				actions.querySelectorAll('.se-cal-scope-btn').forEach(function (btn) {
					var active = (btn === scopeBtn);
					btn.classList.toggle('is-active', active);
					btn.setAttribute('aria-pressed', active ? 'true' : 'false');
				});
				actions.querySelectorAll('a.se-more-link[data-se-single]').forEach(function (link) {
					var targetUrl = link.getAttribute('data-se-' + scope);
					if (targetUrl) {
						link.setAttribute('href', targetUrl);
					}
				});
			}
			return;
		}
		var trigger = e.target.closest('.se-expand-trigger');
		if (!trigger) {
			return;
		}
		e.preventDefault();
		toggleDrawer(trigger);
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			var openItem = e.target.closest ? e.target.closest('.se-is-expandable.is-open') : null;
			if (openItem) {
				var openTrigger = openItem.querySelector('.se-expand-trigger');
				if (openTrigger) {
					e.preventDefault();
					toggleDrawer(openTrigger);
					openTrigger.focus();
				}
			}
			return;
		}
		if (e.key !== 'Enter' && e.key !== ' ') {
			return;
		}
		var trigger = e.target.closest('.se-expand-trigger');
		if (!trigger) {
			return;
		}
		e.preventDefault();
		toggleDrawer(trigger);
	});

	// Live Search, Calendar Dropdown Filter & Client-Side Pagination
	function getItems(outer) {
		var items = outer.querySelectorAll('[data-se-item]');
		if (!items.length) {
			items = outer.querySelectorAll('.se-card, .se-list-item, .se-pill-wrap, .se-pill-row, .se-rcard, .se-scard, .se-custom-row, .se-tl-item, .se-min-row');
		}
		return Array.prototype.slice.call(items);
	}

	function renderPagination(outer, resetPage) {
		if (!outer) return;
		var searchEl = outer.querySelector('.se-search-input');
		var calEl = outer.querySelector('.se-cal-filter');
		var q = searchEl ? searchEl.value.trim().toLowerCase() : '';
		var cal = calEl ? calEl.value.trim().toLowerCase() : '';
		var mode = outer.getAttribute('data-se-pagination') || 'none';
		var perPage = parseInt(outer.getAttribute('data-se-per-page') || '0', 10);
		var pgWrap = outer.querySelector('.se-pagination');

		var allItems = getItems(outer);
		var activePill = outer.querySelector('.se-tax-filter-pill.is-active');
		var taxKind = activePill ? (activePill.getAttribute('data-se-tax-kind') || 'all') : 'all';
		var taxVal = activePill ? (activePill.getAttribute('data-se-tax-val') || '') : '';
		var taxMap = null;
		if (taxKind !== 'all' && taxVal) {
			try {
				taxMap = JSON.parse(outer.getAttribute('data-se-tax-map') || 'null');
			} catch (err) {
				taxMap = null;
			}
		}
		var matched = [];
		allItems.forEach(function (el, idx) {
			var hay = (el.getAttribute('data-se-search') || el.textContent || '').toLowerCase();
			var itemCal = (el.getAttribute('data-se-cal') || '').toLowerCase();
			var taxOk = true;
			if (taxKind !== 'all' && taxVal) {
				var list = [];
				var attrName = (taxKind === 't') ? 'data-se-tags' : 'data-se-cats';
				if (el.hasAttribute(attrName)) {
					try { list = JSON.parse(el.getAttribute(attrName) || '[]'); } catch (e2) { list = []; }
				} else if (taxMap && taxMap[idx]) {
					list = taxMap[idx][taxKind] || [];
				}
				taxOk = list.indexOf(taxVal) !== -1;
			}
			var ok = (!q || hay.indexOf(q) !== -1) && (!cal || itemCal === cal) && taxOk;
			if (ok) {
				matched.push(el);
			} else {
				el.style.display = 'none';
			}
		});

		if (mode === 'none' || !perPage || perPage <= 0) {
			matched.forEach(function (el) { el.style.display = ''; });
			if (pgWrap) pgWrap.innerHTML = '';
			syncMonthDividers(outer);
			return;
		}

		var total = matched.length;
		var totalPages = Math.max(1, Math.ceil(total / perPage));
		var curPage = resetPage ? 1 : parseInt(outer.getAttribute('data-se-cur-page') || '1', 10);
		if (curPage > totalPages) curPage = totalPages;
		if (curPage < 1) curPage = 1;
		outer.setAttribute('data-se-cur-page', String(curPage));

		if (mode === 'more') {
			var shown = curPage * perPage;
			matched.forEach(function (el, idx) {
				el.style.display = (idx < shown) ? '' : 'none';
			});
			if (pgWrap) {
				if (shown < total) {
					pgWrap.innerHTML = '<button type="button" class="se-page-btn se-page-more">Load More (' + (total - shown) + ' remaining)</button>';
				} else {
					pgWrap.innerHTML = '';
				}
			}
		} else {
			var start = (curPage - 1) * perPage;
			var end = start + perPage;
			matched.forEach(function (el, idx) {
				el.style.display = (idx >= start && idx < end) ? '' : 'none';
			});
			if (pgWrap) {
				if (totalPages <= 1) {
					pgWrap.innerHTML = '';
				} else {
					var html = '<button type="button" class="se-page-btn se-page-prev"' + (curPage <= 1 ? ' disabled' : '') + '>&lsaquo; Prev</button>';
					html += '<span class="se-page-info">Page ' + curPage + ' of ' + totalPages + '</span>';
					html += '<button type="button" class="se-page-btn se-page-next"' + (curPage >= totalPages ? ' disabled' : '') + '>Next &rsaquo;</button>';
					pgWrap.innerHTML = html;
				}
			}
		}
		syncMonthDividers(outer);
	}

	function syncMonthDividers(outer) {
		var dividers = outer.querySelectorAll('.se-month-divider');
		if (!dividers.length) return;
		dividers.forEach(function (div) {
			var hasVisible = false;
			var sib = div.nextElementSibling;
			while (sib && !sib.classList.contains('se-month-divider')) {
				if (sib.style.display !== 'none') {
					hasVisible = true;
					break;
				}
				sib = sib.nextElementSibling;
			}
			div.style.display = hasVisible ? '' : 'none';
		});
	}

	document.addEventListener('click', function (e) {
		var pgBtn = e.target.closest('.se-page-btn');
		if (!pgBtn) return;
		var outer = pgBtn.closest('.se-outer');
		if (!outer) return;
		var cur = parseInt(outer.getAttribute('data-se-cur-page') || '1', 10);
		if (pgBtn.classList.contains('se-page-prev')) {
			outer.setAttribute('data-se-cur-page', String(Math.max(1, cur - 1)));
		} else if (pgBtn.classList.contains('se-page-next') || pgBtn.classList.contains('se-page-more')) {
			outer.setAttribute('data-se-cur-page', String(cur + 1));
		}
		renderPagination(outer, false);
	});

	document.addEventListener('input', function (e) {
		if (e.target.classList && e.target.classList.contains('se-search-input')) {
			renderPagination(e.target.closest('.se-outer'), true);
		}
	});

	document.addEventListener('change', function (e) {
		if (e.target.classList && e.target.classList.contains('se-cal-filter')) {
			renderPagination(e.target.closest('.se-outer'), true);
		}
	});

	document.addEventListener('click', function (e) {
		var pill = e.target.closest('.se-tax-filter-pill');
		if (!pill) return;
		var outer = pill.closest('.se-outer');
		if (!outer) return;
		outer.querySelectorAll('.se-tax-filter-pill').forEach(function (p) {
			p.classList.remove('is-active');
			p.setAttribute('aria-pressed', 'false');
		});
		pill.classList.add('is-active');
		pill.setAttribute('aria-pressed', 'true');
		renderPagination(outer, true);
	});

	function initAllPagination() {
		document.querySelectorAll('.se-outer[data-se-pagination]').forEach(function (outer) {
			renderPagination(outer, true);
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAllPagination);
	} else {
		initAllPagination();
	}
	window.seInitPagination = initAllPagination;
})();
