/**
 * Calendar arithmetic on store-local days written `Y-m-d`. A day is a position on the calendar, never a moment:
 * everything is worked out in UTC so the visitor's own time zone and daylight saving cannot move a date.
 */

export interface Month {
  year: number;
  /** 1 = January … 12 = December. */
  month: number;
}

function utc(day: string): Date {
  return new Date(`${day}T00:00:00Z`);
}

function iso(date: Date): string {
  return date.toISOString().slice(0, 10);
}

/** The day some days later (or earlier). */
export function addDays(day: string, days: number): string {
  const date = utc(day);
  date.setUTCDate(date.getUTCDate() + days);
  return iso(date);
}

/** The month a day is in. */
export function monthOf(day: string): Month {
  return { year: Number(day.slice(0, 4)), month: Number(day.slice(5, 7)) };
}

/** The month some months later (or earlier). */
export function addMonths(month: Month, months: number): Month {
  const index = month.year * 12 + (month.month - 1) + months;
  return { year: Math.floor(index / 12), month: (index % 12) + 1 };
}

/** Negative, zero or positive as `a` is before, the same as or after `b`. */
export function compareMonths(a: Month, b: Month): number {
  return a.year * 12 + a.month - (b.year * 12 + b.month);
}

/** The first day of a month. */
export function firstDay(month: Month): string {
  return `${String(month.year).padStart(4, '0')}-${String(month.month).padStart(2, '0')}-01`;
}

/** The weekday of a day: 0 = Sunday … 6 = Saturday. */
export function weekday(day: string): number {
  return utc(day).getUTCDay();
}

/**
 * The weeks of a month as rows of seven: each cell is a day of that month, or null where the row belongs to the
 * month before or after.
 */
export function weeks(month: Month, weekStart: number): Array<Array<string | null>> {
  const first = firstDay(month);
  const next = firstDay(addMonths(month, 1));
  const rows: Array<Array<string | null>> = [];
  let row: Array<string | null> = new Array<string | null>((weekday(first) - weekStart + 7) % 7).fill(null);
  for (let day = first; day < next; day = addDays(day, 1)) {
    row.push(day);
    if (row.length === 7) {
      rows.push(row);
      row = [];
    }
  }
  if (row.length > 0) {
    while (row.length < 7) row.push(null);
    rows.push(row);
  }
  return rows;
}

/** Weekday numbers in display order for a week that starts on `weekStart`. */
export function weekdayOrder(weekStart: number): number[] {
  return [0, 1, 2, 3, 4, 5, 6].map((i) => (i + weekStart) % 7);
}
