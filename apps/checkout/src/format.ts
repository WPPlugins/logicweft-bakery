import { _n, sprintf } from './i18n';
import { firstDay, type Month } from './calendar';

function at(day: string): Date {
  return new Date(`${day}T12:00:00Z`);
}

function format(day: string, locale: string, options: Intl.DateTimeFormatOptions, fallback: string): string {
  try {
    return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(at(day));
  } catch {
    return fallback;
  }
}

/** "Friday 18 December 2026" for a store-local `Y-m-d`, in the site's language. */
export function dayLabel(day: string, locale: string): string {
  return format(day, locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }, day);
}

/** "December 2026". */
export function monthLabel(month: Month, locale: string): string {
  const day = firstDay(month);
  return format(day, locale, { month: 'long', year: 'numeric' }, day.slice(0, 7));
}

/** The names of a weekday (0 = Sunday … 6 = Saturday): short for the column head, long for screen readers. */
export function weekdayNames(weekday: number, locale: string): { short: string; long: string } {
  const day = `2023-01-0${weekday + 1}`; // 1 January 2023 was a Sunday.
  return {
    short: format(day, locale, { weekday: 'short' }, String(weekday)),
    long: format(day, locale, { weekday: 'long' }, String(weekday)),
  };
}

/** A notice period in words: whole days when it is a number of days, hours otherwise. */
export function noticeLabel(minutes: number): string {
  if (minutes >= 1440 && minutes % 1440 === 0) {
    const days = minutes / 1440;
    // translators: %d: number of days of notice a product needs.
    return sprintf(_n('%d day', '%d days', days, 'logicweft-bakery'), days);
  }
  if (minutes >= 60) {
    const hours = Math.ceil(minutes / 60);
    // translators: %d: number of hours of notice a product needs.
    return sprintf(_n('%d hour', '%d hours', hours, 'logicweft-bakery'), hours);
  }
  // translators: %d: number of minutes of notice a product needs.
  return sprintf(_n('%d minute', '%d minutes', minutes, 'logicweft-bakery'), minutes);
}

/** "4:05" for a number of seconds. */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/** Seconds from now until an ISO time. */
export function secondsUntil(isoTime: string, now: number = Date.now()): number {
  return (new Date(isoTime).getTime() - now) / 1000;
}
