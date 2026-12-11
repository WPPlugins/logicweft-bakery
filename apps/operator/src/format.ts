/** Times and dates in the store's time zone and the user's locale (stored times are UTC; docs/rest.md sends offsets). */
export interface Zone {
  locale: string;
  timezone: string;
}

const safeZone = (zone: Zone): string | undefined => {
  try {
    new Intl.DateTimeFormat('en', { timeZone: zone.timezone });
    return zone.timezone;
  } catch {
    return undefined;
  }
};

export function timeOf(iso: string, zone: Zone): string {
  const tz = safeZone(zone);
  return new Intl.DateTimeFormat(zone.locale, { hour: 'numeric', minute: '2-digit', ...(tz ? { timeZone: tz } : {}) }).format(new Date(iso));
}

export function dayOf(iso: string, zone: Zone, style: 'long' | 'short' = 'long'): string {
  const tz = safeZone(zone);
  const options: Intl.DateTimeFormatOptions =
    style === 'long' ? { weekday: 'long', day: 'numeric', month: 'long' } : { weekday: 'short', day: 'numeric' };
  return new Intl.DateTimeFormat(zone.locale, { ...options, ...(tz ? { timeZone: tz } : {}) }).format(new Date(iso));
}

/** Y-m-d of an instant in the store's time zone. */
export function ymdOf(date: Date, zone: Zone): string {
  const tz = safeZone(zone);
  const parts = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', ...(tz ? { timeZone: tz } : {}) }).formatToParts(date);
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';
  return `${get('year')}-${get('month')}-${get('day')}`;
}

/** Adds days to a Y-m-d (calendar arithmetic, no time zone). */
export function addDays(ymd: string, days: number): string {
  const [y, m, d] = ymd.split('-').map(Number) as [number, number, number];
  const date = new Date(Date.UTC(y, m - 1, d + days));
  return date.toISOString().slice(0, 10);
}

/** Whether a string is a real calendar day written Y-m-d. */
export function isYmd(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [y, m, d] = value.split('-').map(Number) as [number, number, number];
  const date = new Date(Date.UTC(y, m - 1, d));
  return date.getUTCFullYear() === y && date.getUTCMonth() === m - 1 && date.getUTCDate() === d;
}

/** The first day of the week a Y-m-d is in, for a week that starts on `startsOn` (0 = Sunday … 6 = Saturday). */
export function weekStart(ymd: string, startsOn = 1): string {
  const [y, m, d] = ymd.split('-').map(Number) as [number, number, number];
  const weekday = new Date(Date.UTC(y, m - 1, d)).getUTCDay();
  return addDays(ymd, -((weekday - startsOn + 7) % 7));
}

/** A Y-m-d at noon UTC, for formatting a calendar day without crossing midnight in any zone. */
export const noonOf = (ymd: string): string => `${ymd}T12:00:00Z`;

/** A calendar day in words: "Friday 18 December", or "Fri 18 Dec" when short. Formatted in UTC from noon, so the day never shifts. */
export function dayText(ymd: string, locale: string, style: 'long' | 'short' = 'long'): string {
  const options: Intl.DateTimeFormatOptions =
    style === 'long' ? { weekday: 'long', day: 'numeric', month: 'long' } : { weekday: 'short', day: 'numeric', month: 'short' };
  return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(noonOf(ymd)));
}
