// Calendar arithmetic for forms (age as on a date, deadlines, eligibility). All maths in UTC to avoid DST drift.

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** Parses YYYY-MM-DD strictly; returns null for anything else or an impossible date. */
export function parseISO(value) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || '').trim());
    if (!m) return null;
    const [y, mo, d] = [Number(m[1]), Number(m[2]), Number(m[3])];
    if (y < 1800 || y > 2200 || mo < 1 || mo > 12 || d < 1 || d > daysInMonth(y, mo)) return null;
    return new Date(Date.UTC(y, mo - 1, d));
}

export function toISO(date) {
    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
}

export function daysInMonth(year, month1) {
    return new Date(Date.UTC(year, month1, 0)).getUTCDate();
}

export function formatIndian(iso) {
    const d = parseISO(iso);
    return d ? `${String(d.getUTCDate()).padStart(2, '0')} ${MONTHS[d.getUTCMonth()]} ${d.getUTCFullYear()}` : '';
}

export function weekday(iso) {
    const d = parseISO(iso);
    return d ? DAYS[d.getUTCDay()] : '';
}

/** Signed whole days from `fromIso` to `toIso`. */
export function daysBetween(fromIso, toIso) {
    const a = parseISO(fromIso);
    const b = parseISO(toIso);
    if (!a || !b) return null;
    return Math.round((b - a) / 86400000);
}

/**
 * Completed years, months and days between a birth date and a reference date (the usual "age as on" rule:
 * the birthday counts as completed on the day itself).
 */
export function ageOn(dobIso, onIso) {
    const dob = parseISO(dobIso);
    const on = parseISO(onIso);
    if (!dob || !on || dob > on) return null;
    // Walk anniversaries forward (month ends clamp, e.g. 31 Mar → 29 Feb) so 31st-born ages never go negative.
    let years = on.getUTCFullYear() - dob.getUTCFullYear();
    while (years > 0 && parseISO(addToDate(dobIso, { years })) > on) years -= 1;
    const afterYears = addToDate(dobIso, { years });
    let months = 0;
    while (months < 11 && parseISO(addToDate(afterYears, { months: months + 1 })) <= on) months += 1;
    const afterMonths = addToDate(afterYears, { months });
    return { years, months, days: daysBetween(afterMonths, onIso), totalDays: daysBetween(dobIso, onIso) };
}

/** Adds (or subtracts, with negative numbers) years, months and days; month overflow clamps to the month end. */
export function addToDate(iso, { years = 0, months = 0, days = 0 } = {}) {
    const d = parseISO(iso);
    if (!d) return null;
    let y = d.getUTCFullYear() + Number(years || 0);
    let m = d.getUTCMonth() + Number(months || 0);
    y += Math.floor(m / 12);
    m = ((m % 12) + 12) % 12;
    const day = Math.min(d.getUTCDate(), daysInMonth(y, m + 1));
    const out = new Date(Date.UTC(y, m, day));
    out.setUTCDate(out.getUTCDate() + Number(days || 0));
    return toISO(out);
}

/** Latest date of birth that makes someone at least `age` years old on `onIso` (born on or before it). */
export function latestDobForAge(age, onIso) {
    const n = Number(age);
    if (!Number.isInteger(n) || n < 0 || n > 150) return null;
    return addToDate(onIso, { years: -n });
}

/** ECI qualifying dates: a person who turns 18 on or before the next 1 Jan / 1 Apr / 1 Jul / 1 Oct may enrol in advance. */
export function nextQualifyingDate(fromIso) {
    const d = parseISO(fromIso);
    if (!d) return null;
    const y = d.getUTCFullYear();
    const candidates = [[y, 0], [y, 3], [y, 6], [y, 9], [y + 1, 0]].map(([yy, mm]) => new Date(Date.UTC(yy, mm, 1)));
    return toISO(candidates.find((c) => c >= d));
}
