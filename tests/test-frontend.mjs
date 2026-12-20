import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const frontendJs = fs.readFileSync(
	path.resolve(__dirname, '../starlight-events/assets/js/se-frontend.js'),
	'utf8'
);

function makeClassList(initial = []) {
	const set = new Set(initial);
	return {
		add: (...c) => c.forEach((x) => set.add(x)),
		remove: (...c) => c.forEach((x) => set.delete(x)),
		toggle: (c, force) => {
			if (force === undefined) {
				if (set.has(c)) { set.delete(c); return false; }
				set.add(c); return true;
			}
			if (force) set.add(c); else set.delete(c);
			return Boolean(force);
		},
		contains: (c) => set.has(c)
	};
}

function makeEl(tag, attrs = {}, classes = []) {
	const el = {
		tagName: tag.toUpperCase(),
		attrs: { ...attrs },
		classList: makeClassList(classes),
		children: [],
		parent: null,
		hidden: false,
		focused: false,
		style: {},
		getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; },
		setAttribute(k, v) { this.attrs[k] = String(v); },
		focus() { this.focused = true; },
		append(...kids) {
			for (const k of kids) {
				k.parent = this;
				this.children.push(k);
			}
		},
		matches(sel) {
			if (sel.startsWith('.')) {
				const parts = sel.split('.').filter(Boolean);
				const base = parts[0];
				const attrMatch = sel.match(/\[([^\]=]+)\]/);
				const clsOk = parts.every((p) => this.classList.contains(p.replace(/\[.*\]/, '')));
				if (attrMatch) return clsOk && this.getAttribute(attrMatch[1]) !== null;
				return this.classList.contains(base) && clsOk;
			}
			if (sel.startsWith('a.')) {
				return this.tagName === 'A' && this.matches(sel.slice(1));
			}
			return false;
		},
		closest(sel) {
			let cur = this;
			while (cur) {
				if (cur.matches(sel)) return cur;
				cur = cur.parent;
			}
			return null;
		},
		querySelector(sel) {
			for (const c of this.children) {
				if (c.matches(sel)) return c;
				const deep = c.querySelector(sel);
				if (deep) return deep;
			}
			return null;
		},
		querySelectorAll(sel) {
			const out = [];
			for (const c of this.children) {
				if (c.matches(sel)) out.push(c);
				out.push(...c.querySelectorAll(sel));
			}
			return out;
		}
	};
	return el;
}

function loadFrontend() {
	const listeners = {};
	const document = {
		addEventListener(type, fn) {
			listeners[type] = listeners[type] || [];
			listeners[type].push(fn);
		},
		querySelectorAll() { return []; }
	};
	const context = { document, window: {}, setTimeout, clearTimeout };
	vm.runInNewContext(frontendJs, context);
	return {
		dispatch(type, event) {
			for (const fn of listeners[type] || []) fn(event);
		}
	};
}

test('drawer opens on trigger click and closes on Escape', () => {
	const dom = loadFrontend();
	const item = makeEl('div', {}, ['se-is-expandable']);
	const trigger = makeEl('button', { 'aria-expanded': 'false' }, ['se-expand-trigger']);
	const drawer = makeEl('div', {}, ['se-drawer']);
	drawer.hidden = true;
	const innerBtn = makeEl('button', { 'data-se-scope': 'series' }, ['se-cal-scope-btn']);
	drawer.append(innerBtn);
	item.append(trigger, drawer);

	let prevented = false;
	dom.dispatch('click', { target: trigger, preventDefault() { prevented = true; } });
	assert.equal(prevented, true);
	assert.equal(trigger.getAttribute('aria-expanded'), 'true');
	assert.equal(item.classList.contains('is-open'), true);
	assert.equal(drawer.hidden, false);

	dom.dispatch('keydown', { key: 'Escape', target: innerBtn, preventDefault() {} });
	assert.equal(trigger.getAttribute('aria-expanded'), 'false');
	assert.equal(item.classList.contains('is-open'), false);
	assert.equal(drawer.hidden, true);
	assert.equal(trigger.focused, true);
});

test('Next Date / Full Series toggle updates Google and iCal hrefs', () => {
	const dom = loadFrontend();
	const actions = makeEl('div', {}, ['se-drawer-actions']);
	const btnSingle = makeEl('button', { 'data-se-scope': 'single', 'aria-pressed': 'true' }, ['se-cal-scope-btn', 'is-active']);
	const btnSeries = makeEl('button', { 'data-se-scope': 'series', 'aria-pressed': 'false' }, ['se-cal-scope-btn']);
	const gLink = makeEl('a', {
		href: 'https://calendar.google.com/single',
		'data-se-single': 'https://calendar.google.com/single',
		'data-se-series': 'https://calendar.google.com/series'
	}, ['se-more-link']);
	const iLink = makeEl('a', {
		href: 'http://localhost/ics',
		'data-se-single': 'http://localhost/ics',
		'data-se-series': 'http://localhost/ics&series=1'
	}, ['se-more-link']);
	actions.append(btnSingle, btnSeries, gLink, iLink);

	dom.dispatch('click', { target: btnSeries, preventDefault() {} });
	assert.equal(btnSeries.classList.contains('is-active'), true);
	assert.equal(btnSingle.classList.contains('is-active'), false);
	assert.equal(gLink.getAttribute('href'), 'https://calendar.google.com/series');
	assert.equal(iLink.getAttribute('href'), 'http://localhost/ics&series=1');

	dom.dispatch('click', { target: btnSingle, preventDefault() {} });
	assert.equal(gLink.getAttribute('href'), 'https://calendar.google.com/single');
	assert.equal(iLink.getAttribute('href'), 'http://localhost/ics');
});
