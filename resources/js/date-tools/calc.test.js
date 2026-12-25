import assert from 'node:assert/strict';
import test from 'node:test';
import { addToDate, ageOn, daysBetween, formatIndian, latestDobForAge, nextQualifyingDate, parseISO, weekday } from './calc.js';

test('parses only real ISO dates', () => {
    assert.equal(parseISO('2024-02-30'), null);
    assert.equal(parseISO('24-01-01'), null);
    assert.equal(parseISO('2024-02-29')?.getUTCDate(), 29);
});

test('age as on a date counts completed years, months and days', () => {
    assert.deepEqual(ageOn('2006-01-01', '2024-01-01'), { years: 18, months: 0, days: 0, totalDays: 6574 });
    assert.deepEqual(ageOn('2006-01-02', '2024-01-01'), { years: 17, months: 11, days: 30, totalDays: 6573 });
    assert.deepEqual(ageOn('2000-03-31', '2024-03-01'), { years: 23, months: 11, days: 1, totalDays: 8736 });
    assert.equal(ageOn('2025-01-01', '2024-01-01'), null);
});

test('days between dates is signed', () => {
    assert.equal(daysBetween('2024-01-01', '2024-12-31'), 365);
    assert.equal(daysBetween('2024-12-31', '2024-01-01'), -365);
    assert.equal(daysBetween('x', '2024-01-01'), null);
});

test('adding months clamps to the month end and supports negatives', () => {
    assert.equal(addToDate('2024-01-31', { months: 1 }), '2024-02-29');
    assert.equal(addToDate('2024-03-15', { months: -3, days: 1 }), '2023-12-16');
    assert.equal(addToDate('2020-02-29', { years: 1 }), '2021-02-28');
    assert.equal(addToDate('2024-12-25', { days: 10 }), '2025-01-04');
});

test('latest date of birth for a minimum age', () => {
    assert.equal(latestDobForAge(18, '2026-01-01'), '2008-01-01');
    assert.equal(latestDobForAge(-1, '2026-01-01'), null);
});

test('next voter qualifying date', () => {
    assert.equal(nextQualifyingDate('2026-12-25'), '2027-01-01');
    assert.equal(nextQualifyingDate('2026-01-01'), '2026-01-01');
    assert.equal(nextQualifyingDate('2026-05-10'), '2026-07-01');
});

test('formats for display', () => {
    assert.equal(formatIndian('2026-12-25'), '25 Dec 2026');
    assert.equal(weekday('2026-12-25'), 'Friday');
});
