// Recurring tasks: labels and date helpers shared by Create Task ("Repeat this task") and the Recurring Tasks page.
// The date maths mirrors App\Models\RecurringTask so the form's "next copy" preview matches the server.
import { addDays, fromKey, toKey } from '@/components/task/calendar/utils';

export const FREQUENCIES = [
    { value: 'daily', label: 'Daily', unit: 'Day' },
    { value: 'weekly', label: 'Weekly', unit: 'Week' },
    { value: 'monthly', label: 'Monthly', unit: 'Month' },
    { value: 'yearly', label: 'Yearly', unit: 'Year' },
];
export const frequencyLabel = (v) => FREQUENCIES.find((f) => f.value === v)?.label ?? v;

/** 0 = Sunday … 6 = Saturday, like Date#getDay() and Carbon's dayOfWeek */
export const WEEK_DAYS = [
    { value: 0, short: 'Sun', long: 'Sunday' },
    { value: 1, short: 'Mon', long: 'Monday' },
    { value: 2, short: 'Tue', long: 'Tuesday' },
    { value: 3, short: 'Wed', long: 'Wednesday' },
    { value: 4, short: 'Thu', long: 'Thursday' },
    { value: 5, short: 'Fri', long: 'Friday' },
    { value: 6, short: 'Sat', long: 'Saturday' },
];

export const STATUSES = ['All', 'Active', 'Paused', 'Completed'];
export const STATUS_LABELS = { active: 'Active', paused: 'Paused', completed: 'Completed' };

export const FREQUENCY_STYLES = {
    daily: 'bg-blue-50 text-blue-600',
    weekly: 'bg-violet-50 text-violet-600',
    monthly: 'bg-emerald-50 text-emerald-600',
    yearly: 'bg-amber-50 text-amber-600',
};

export const STATUS_STYLES = {
    Active: { pill: 'bg-emerald-50 text-emerald-600', dot: 'bg-emerald-500' },
    Paused: { pill: 'bg-amber-50 text-amber-600', dot: 'bg-amber-500' },
    Completed: { pill: 'bg-slate-100 text-slate-600', dot: 'bg-slate-400' },
};

/** Department tones (set on the Departments page) for the row's icon */
export const TONE_STYLES = {
    violet: 'bg-violet-100 text-violet-600',
    blue: 'bg-blue-100 text-blue-600',
    green: 'bg-emerald-100 text-emerald-600',
    orange: 'bg-orange-100 text-orange-500',
    pink: 'bg-pink-100 text-pink-600',
    teal: 'bg-teal-100 text-teal-600',
};

const sortDays = (days = []) => [...new Set(days.map(Number))].sort((a, b) => a - b);

const listJoin = (items) =>
    items.length <= 1 ? items.join('') : `${items.slice(0, -1).join(', ')} and ${items[items.length - 1]}`;

const monthDay = (key) => fromKey(key).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

/** Short detail under the frequency pill: "Mon, Wed" / "Day 15" / "Nov 12"; empty for daily */
export function repeatDetail({ frequency, weekdays, starts_on }) {
    if (frequency === 'weekly') return sortDays(weekdays).map((d) => WEEK_DAYS[d].short).join(', ');
    if (!starts_on) return '';
    if (frequency === 'monthly') return `Day ${fromKey(starts_on).getDate()}`;
    if (frequency === 'yearly') return monthDay(starts_on);
    return '';
}

/** "Every Monday and Wednesday" / "Every day" / "Monthly on day 15" / "Every year on Nov 12" */
export function repeatSummary({ frequency, weekdays, starts_on }) {
    if (frequency === 'daily') return 'Every day';
    if (frequency === 'weekly') {
        const days = sortDays(weekdays);
        if (days.length === 7) return 'Every day';
        if (days.length === 0) return 'Every week';
        return `Every ${listJoin(days.map((d) => (days.length > 2 ? WEEK_DAYS[d].short : WEEK_DAYS[d].long)))}`;
    }
    if (!starts_on) return frequencyLabel(frequency);
    const day = fromKey(starts_on).getDate();
    if (frequency === 'monthly') return `Monthly on day ${day}${day > 28 ? ' (or the month’s last day)' : ''}`;
    if (frequency === 'yearly') return `Every year on ${monthDay(starts_on)}`;
    return frequencyLabel(frequency);
}

/** "YYYY-MM-DD" n months after `key`, clamped to the target month's last day (Carbon's addMonthsNoOverflow) */
function addMonthsClamped(key, n) {
    const d = fromKey(key);
    const target = new Date(d.getFullYear(), d.getMonth() + n, 1);
    const last = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();
    target.setDate(Math.min(d.getDate(), last));
    return toKey(target);
}

/** The first repeat date after `fromDate`, or null past `ends_on` (RecurringTask::occurrenceAfter) */
function occurrenceAfter({ frequency, weekdays, starts_on, ends_on }, fromDate) {
    let next = null;
    if (frequency === 'daily') next = addDays(fromDate, 1);
    if (frequency === 'weekly') {
        const days = sortDays(weekdays).length ? sortDays(weekdays) : [fromKey(starts_on).getDay()];
        for (let i = 1; i <= 7 && !next; i++) {
            const d = addDays(fromDate, i);
            if (days.includes(fromKey(d).getDay())) next = d;
        }
    }
    if (frequency === 'monthly' || frequency === 'yearly') {
        const step = frequency === 'monthly' ? 1 : 12;
        let n = 1;
        while ((next = addMonthsClamped(starts_on, n * step)) <= fromDate) n++;
    }
    return next && ends_on && next > ends_on ? null : next;
}

/** Start date of the copy after the first one: the first repeat date after it, or from today for a back-dated start */
export function firstRepeatDate(rule, today) {
    if (!rule.starts_on || !rule.frequency) return null;
    const yesterday = addDays(today, -1);
    return occurrenceAfter(rule, rule.starts_on > yesterday ? rule.starts_on : yesterday);
}

/** Lower-cases the first letter: "Every day" → "every day" (for "Repeats every day") */
export const lowerFirst = (s = '') => s.charAt(0).toLowerCase() + s.slice(1);
