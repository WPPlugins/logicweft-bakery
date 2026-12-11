import { Alert, Button, Field, useClasses } from '@logicweft/wc-ops-core-ui/components';
import type { ReactNode } from 'react';
import { useAdmin } from './context';

export function Loading() {
  const { t } = useAdmin();
  const cx = useClasses();
  return <p className={cx('admin__muted')}>{t('loading')}</p>;
}

export function LoadError({ message, onRetry }: { message: string; onRetry: () => void }) {
  const { t } = useAdmin();
  return (
    <Alert
      tone="danger"
      title={t('loadFailed')}
      description={message}
      actions={
        <Button variant="secondary" size="sm" onClick={onRetry}>
          {t('retry')}
        </Button>
      }
    />
  );
}

export function SaveError({ message, conflict, onReload }: { message: string; conflict: boolean; onReload: () => void }) {
  const { t } = useAdmin();
  if (!message) return null;
  return (
    <Alert
      tone={conflict ? 'warn' : 'danger'}
      title={conflict ? t('conflictTitle') : t('saveFailed')}
      description={message}
      actions={
        conflict ? (
          <Button variant="secondary" size="sm" onClick={onReload}>
            {t('reloadLatest')}
          </Button>
        ) : undefined
      }
    />
  );
}

export function Panel({ title, children, onClose }: { title: string; children: ReactNode; onClose: () => void }) {
  const { t } = useAdmin();
  const cx = useClasses();
  return (
    <section className={cx('admin__panel')} role="dialog" aria-label={title}>
      <header className={cx('admin__panel-head')}>
        <h2 className={cx('admin__h2')}>{title}</h2>
        <Button variant="ghost" size="sm" onClick={onClose}>
          {t('close')}
        </Button>
      </header>
      {children}
    </section>
  );
}

export function TextInput({
  label,
  value,
  onChange,
  type = 'text',
  hint,
  required = false,
  min,
  max,
  step,
  error,
  inputMode,
}: {
  label: string;
  value: string | number;
  onChange: (v: string) => void;
  type?: string;
  hint?: string;
  required?: boolean;
  min?: number;
  max?: number;
  step?: number;
  error?: string;
  inputMode?: 'decimal' | 'numeric' | 'text';
}) {
  const cx = useClasses();
  return (
    <Field label={label} hint={hint} error={error || undefined} required={required}>
      <input
        className={cx('input')}
        inputMode={inputMode}
        type={type}
        value={value}
        min={min}
        max={max}
        step={step}
        onChange={(e) => onChange(e.target.value)}
      />
    </Field>
  );
}

export function Select({
  label,
  value,
  onChange,
  options,
  hint,
  required = false,
}: {
  label: string;
  value: string | number;
  onChange: (v: string) => void;
  options: { value: string | number; label: string }[];
  hint?: string;
  required?: boolean;
}) {
  const cx = useClasses();
  return (
    <Field label={label} hint={hint} required={required}>
      <select className={cx('input')} value={value} onChange={(e) => onChange(e.target.value)}>
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </Field>
  );
}

export function Check({ label, checked, onChange, hint }: { label: string; checked: boolean; onChange: (v: boolean) => void; hint?: string }) {
  const cx = useClasses();
  return (
    <label className={cx('admin__check')}>
      <input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} />
      <span>
        {label}
        {hint && <span className={cx('field__hint')}>{hint}</span>}
      </span>
    </label>
  );
}

/** The words for a field error code from the server (`data.errors`), or ''. */
export function fieldError(errors: Record<string, string>, key: string, t: (key: string) => string): string {
  const code = errors[key];
  return code ? t(`error_${code}`) : '';
}

/**
 * Weekday names in the site's locale, numbered as the settings store them (0 = Sunday … 6 = Saturday), starting on
 * the site's first day of the week.
 */
export function weekdays(locale: string, weekStart: number): { id: number; label: string }[] {
  const fmt = new Intl.DateTimeFormat(locale, { weekday: 'long', timeZone: 'UTC' });
  // 2026-01-04 is a Sunday.
  const days = [0, 1, 2, 3, 4, 5, 6].map((id) => ({ id, label: fmt.format(new Date(Date.UTC(2026, 0, 4 + id))) }));
  const start = ((weekStart % 7) + 7) % 7;
  return [...days.slice(start), ...days.slice(0, start)];
}

/** A store-local `Y-m-d` day in words ("Fri 25 Dec 2026"); the day itself when it is not a date. */
export function dayLabel(day: string, locale: string): string {
  const at = new Date(`${day}T00:00:00Z`);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || Number.isNaN(at.getTime())) return day;
  return new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(at);
}

/** Days from one `Y-m-d` day to another, both included (calendar arithmetic in UTC, so no time zone can shift it). */
export function dayCount(from: string, to: string): number {
  const a = Date.parse(`${from}T00:00:00Z`);
  const b = Date.parse(`${to}T00:00:00Z`);
  return Number.isNaN(a) || Number.isNaN(b) ? 0 : Math.round((b - a) / 86400000) + 1;
}
