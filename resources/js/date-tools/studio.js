import { addToDate, ageOn, daysBetween, formatIndian, latestDobForAge, nextQualifyingDate, weekday } from './calc.js';

function todayISO() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

document.addEventListener('alpine:init', () => {
    Alpine.data('dateCalculator', () => ({
        today: todayISO(),
        dob: '',
        asOn: todayISO(),
        from: todayISO(),
        to: '',
        base: todayISO(),
        years: 0,
        months: 0,
        days: 0,
        minAge: 18,
        minAgeOn: '',
        init() { this.minAgeOn = nextQualifyingDate(this.today) || this.today; },
        fmt: formatIndian,
        weekday,
        get age() { return ageOn(this.dob, this.asOn); },
        get ageMessage() {
            if (!this.dob) return '';
            if (!this.age) return 'The date of birth must be on or before the reference date.';
            return `${this.age.years} years, ${this.age.months} months, ${this.age.days} days (${this.age.totalDays.toLocaleString('en-IN')} days)`;
        },
        get between() { return daysBetween(this.from, this.to); },
        get betweenMessage() {
            if (this.between === null) return '';
            const weeks = Math.floor(Math.abs(this.between) / 7);
            const rem = Math.abs(this.between) % 7;
            return `${Math.abs(this.between).toLocaleString('en-IN')} days (${weeks} weeks ${rem} days)${this.between < 0 ? ' — the second date is earlier' : ''}`;
        },
        get added() { return addToDate(this.base, { years: this.years, months: this.months, days: this.days }); },
        get latestDob() { return latestDobForAge(this.minAge, this.minAgeOn); },
        get nextQualifying() { return nextQualifyingDate(this.today); },
    }));
});
