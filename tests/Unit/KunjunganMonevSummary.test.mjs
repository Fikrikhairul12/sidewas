import { test } from 'node:test';
import assert from 'node:assert/strict';
import { summarizeMonev, summarizeMonevMember } from '../../resources/js/kunjungan/monev-summary.js';

const july = { date: '2026-07-03', dateLabel: '3 Jul 2026', scheduledDate: '2026-06-27', semester: 2 };
const archive = {
    offices: [
        { id: 'regional', name: 'Kantor Wilayah', type: 'kw' },
        { id: 'branch', name: 'Kantor Cabang', type: 'kc' },
        { id: 'other', name: 'Kantor Lain', type: 'kc' },
    ],
    trips: [
        { ...july, memberIds: ['a'], officeIds: ['regional', 'branch'], reportComplete: true },
        { ...july, memberIds: ['a'], officeIds: ['branch'], reportComplete: false },
        { ...july, memberIds: ['b'], officeIds: ['regional'], reportComplete: true },
        { ...july, memberIds: ['b'], officeIds: ['other'], reportComplete: false },
        { date: '2026-04-16', dateLabel: '16 Apr 2026', semester: 1, memberIds: ['a', 'b'], officeIds: ['regional'], reportComplete: true },
    ],
};

test('uses scheduled rows, visited office types, report status and effective dates for Monev totals', () => {
    const summary = summarizeMonev(archive);
    assert.equal(summary.trips.length, 5);
    assert.deepEqual(summary.offices, { regional: 1, branch: 2 });
    assert.deepEqual([summary.complete, summary.inProgress, summary.percentage], [3, 2, 60]);
    assert.deepEqual(summary.months.map(trips => trips.length), [0, 0, 0, 1, 0, 0, 4, 0, 0, 0, 0, 0]);
    const firstSemester = summarizeMonev(archive, 1);
    assert.equal(firstSemester.trips.length, 1);
    assert.equal(firstSemester.months[6].length, 4);
});

test('counts companions at the same office and date and groups each office date once per member', () => {
    const summary = summarizeMonevMember(archive, 'a');
    assert.deepEqual(summary.periodCounts, [3, 1, 2]);
    assert.deepEqual([summary.together, summary.regional, summary.branch], [2, 1, 1]);
    assert.deepEqual(summary.offices.find(office => office.id === 'branch').dates, [['2026-07-03', '3 Jul 2026']]);
    assert.deepEqual(summary.offices.find(office => office.id === 'regional').dates.map(([date]) => date), ['2026-04-16', '2026-07-03']);
    const secondSemester = summarizeMonevMember(archive, 'a', 2);
    assert.equal(secondSemester.trips.length, 2);
    assert.equal(secondSemester.together, 1);
});
