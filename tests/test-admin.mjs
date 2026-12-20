import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const SEAdminDates = require(path.resolve(__dirname, '../starlight-events/assets/js/se-admin-dates.js'));

function make24MonthlyDates(startYear = 2027, startMonth = 1, day = 11) {
	const out = [];
	const mNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	for (let i = 0; i < 24; i++) {
		const y = startYear + Math.floor((startMonth - 1 + i) / 12);
		const m = ((startMonth - 1 + i) % 12) + 1;
		const ym = `${y}-${String(m).padStart(2, '0')}`;
		const dstart = `${ym}-${String(day).padStart(2, '0')}`;
		out.push({
			dstart,
			ym,
			year: String(y),
			month_short: mNames[m - 1],
			label: `Mon, ${mNames[m - 1]} ${day}, ${y}`,
			time: '6:30 PM'
		});
	}
	return out;
}

test('selectDateWindow default view shows 6 dates and increments via visibleCount', () => {
	const items = make24MonthlyDates();
	const w1 = SEAdminDates.selectDateWindow(items, {});
	assert.equal(w1.mode, 'default');
	assert.equal(w1.items.length, 6);
	assert.equal(w1.hasMore, true);
	assert.equal(w1.items[0].dstart, '2027-01-11');
	assert.equal(w1.items[5].dstart, '2027-06-11');

	const w2 = SEAdminDates.selectDateWindow(items, { visibleCount: 12 });
	assert.equal(w2.items.length, 12);
	assert.equal(w2.hasMore, true);
	assert.equal(w2.items[11].dstart, '2027-12-11');

	const wAll = SEAdminDates.selectDateWindow(items, { visibleCount: 24 });
	assert.equal(wAll.items.length, 24);
	assert.equal(wAll.hasMore, false);
});

test('selectDateWindow jumpDate snaps to nearest occurrence and centers 6 dates', () => {
	const items = make24MonthlyDates();
	const jumped = SEAdminDates.selectDateWindow(items, { jumpDate: '2027-10-15' });
	assert.equal(jumped.mode, 'jump');
	assert.equal(jumped.closestDate, '2027-10-11');
	assert.equal(jumped.items.length, 6);
	assert.equal(jumped.hasMore, false);
	// Oct 2027 is index 9 -> start index max(0, min(7, 18)) = 7 -> Aug 2027 .. Jan 2028
	assert.equal(jumped.items[0].dstart, '2027-08-11');
	assert.equal(jumped.items[5].dstart, '2028-01-11');
	assert.ok(jumped.items.some((u) => u.dstart === '2027-10-11'));
});

test('selectDateWindow jumpDate handles start, end, and tie-break boundaries cleanly', () => {
	const items = make24MonthlyDates();
	const nearStart = SEAdminDates.selectDateWindow(items, { jumpDate: '2027-01-01' });
	assert.equal(nearStart.closestDate, '2027-01-11');
	assert.equal(nearStart.items.length, 6);
	assert.equal(nearStart.items[0].dstart, '2027-01-11');

	const nearEnd = SEAdminDates.selectDateWindow(items, { jumpDate: '2028-12-28' });
	assert.equal(nearEnd.closestDate, '2028-12-11');
	assert.equal(nearEnd.items.length, 6);
	assert.equal(nearEnd.items[0].dstart, '2028-07-11');
	assert.equal(nearEnd.items[5].dstart, '2028-12-11');

	const shortList = items.slice(0, 3);
	const small = SEAdminDates.selectDateWindow(shortList, { jumpDate: '2027-02-15' });
	assert.equal(small.items.length, 3);
	assert.equal(small.closestDate, '2027-02-11');
});

test('selectDateWindow search matches date labels, override notes/titles, and statuses', () => {
	const items = make24MonthlyDates();
	const instMap = {
		'2027-02-11': { status: '', title: 'Regular Meeting Only', note: 'No mini tournament this month' },
		'2027-05-11': { status: 'cancelled_banner' },
		'2027-08-11': { status: 'hidden', cancelled: 1 }
	};

	const byNote = SEAdminDates.selectDateWindow(items, { search: 'mini tournament', instMap });
	assert.equal(byNote.mode, 'search');
	assert.equal(byNote.items.length, 1);
	assert.equal(byNote.items[0].dstart, '2027-02-11');

	const byStatus = SEAdminDates.selectDateWindow(items, { search: 'cancelled_banner', instMap });
	assert.equal(byStatus.items.length, 1);
	assert.equal(byStatus.items[0].dstart, '2027-05-11');

	const byMonth = SEAdminDates.selectDateWindow(items, { search: 'Nov', instMap });
	assert.equal(byMonth.items.length, 2);
});

test('buildMergedDates merges and deduplicates sorted override dates', () => {
	const base = make24MonthlyDates().slice(0, 2); // 2027-01-11, 2027-02-11
	const instMap = {
		'2027-02-11': { note: 'Existing' },
		'2029-01-08': { status: 'cancelled_banner' },
		'2026-12-14': { note: 'Earlier' }
	};
	const merged = SEAdminDates.buildMergedDates(base, instMap);
	assert.equal(merged.length, 4);
	assert.deepEqual(
		merged.map((x) => x.dstart),
		['2026-12-14', '2027-01-11', '2027-02-11', '2029-01-08']
	);
});

test('getInstanceState & countActiveOverrides classify override states accurately', () => {
	assert.deepEqual(SEAdminDates.getInstanceState(null), {
		status: '',
		isCancelled: false,
		isSkipped: false,
		isEdited: false
	});
	assert.equal(SEAdminDates.getInstanceState({ status: 'cancelled_banner' }).isCancelled, true);
	assert.equal(SEAdminDates.getInstanceState({ status: 'hidden' }).isSkipped, true);
	assert.equal(SEAdminDates.getInstanceState({ cancelled: 1 }).isSkipped, true);
	assert.equal(SEAdminDates.getInstanceState({ note: 'Moved upstairs' }).isEdited, true);
	assert.equal(SEAdminDates.countActiveOverrides({ '2027-02-11': { note: 'x' }, '2027-03-11': { status: 'hidden' } }), 2);
	assert.equal(SEAdminDates.countActiveOverrides([]), 0);
});
