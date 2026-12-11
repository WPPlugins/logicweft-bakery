import { Alert, Button, Field, SegmentedControl, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { ApiError } from '../api';
import { Check, LoadError, Loading, SaveError, weekdays } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { SettingField, SettingsPayload } from '../types';

/** The setting kept in minutes and typed as hours or days (the same form as the product editor's notice). */
const NOTICE_KEY = 'default_notice_minutes';

/**
 * A time window as the server stores it (`HH:MM-HH:MM`), or null when a line is not one. The same rule as
 * Domain\TimeWindow::normalise(): a dot or a colon, a hyphen or a dash, and an end after the start.
 */
export function normaliseWindow(line: string): string | null {
  const m = /^\s*(\d{1,2})[:.](\d{2})\s*(?:-|–|—)\s*(\d{1,2})[:.](\d{2})\s*$/.exec(line);
  if (!m) return null;
  const [h1, m1, h2, m2] = [Number(m[1]), Number(m[2]), Number(m[3]), Number(m[4])];
  if (h1 > 23 || h2 > 23 || m1 > 59 || m2 > 59 || h1 * 60 + m1 >= h2 * 60 + m2) return null;
  const two = (n: number) => String(n).padStart(2, '0');
  return `${two(h1)}:${two(m1)}-${two(h2)}:${two(m2)}`;
}

/** The lines of a windows field that are not time windows (empty lines are ignored). */
export function badWindows(lines: unknown): string[] {
  return Array.isArray(lines) ? lines.filter((l): l is string => typeof l === 'string' && l.trim() !== '' && normaliseWindow(l) === null) : [];
}

/** Minutes as a number and a unit: whole days when they are, else hours. */
export function noticeParts(minutes: number): { value: number; unit: 'hours' | 'days' } {
  if (minutes > 0 && minutes % 1440 === 0) return { value: minutes / 1440, unit: 'days' };
  return { value: Math.ceil(minutes / 60), unit: 'hours' };
}

/** What a field sends: a windows field without its empty lines, everything else as it is. */
export function settingValue(field: SettingField | undefined, value: unknown): unknown {
  if (field?.type === 'windows' && Array.isArray(value)) {
    return value.filter((l): l is string => typeof l === 'string' && l.trim() !== '').map((l) => normaliseWindow(l) ?? l.trim());
  }
  return value;
}

/** Settings: every tab and field comes from the schema (Settings::fields(), fields other plugins add included). */
export function Settings() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<SettingsPayload>('admin/settings'), 'settings');
  const [tab, setTab] = useState('');
  const [values, setValues] = useState<Record<string, unknown>>({});
  const [saved, setSaved] = useState<Record<string, unknown>>({});
  const [version, setVersion] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);

  useEffect(() => {
    if (load.data) {
      setValues(load.data.values);
      setSaved(load.data.values);
      setVersion(load.data.version);
      setTab((current) => current || load.data?.tabs[0]?.id || '');
    }
  }, [load.data]);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;

  const all = load.data.fields;
  const fields = all.filter((f) => f.tab === tab);
  const byKey = new Map(all.map((f) => [f.key, f]));
  const changed = Object.keys(values).filter((k) => JSON.stringify(settingValue(byKey.get(k), values[k])) !== JSON.stringify(settingValue(byKey.get(k), saved[k])));
  const invalid = all.filter((f) => f.type === 'windows' && badWindows(values[f.key]).length > 0);

  const save = async () => {
    setBusy(true);
    setDone(false);
    setMessage('');
    try {
      const payload: Record<string, unknown> = {};
      changed.forEach((k) => {
        payload[k] = settingValue(byKey.get(k), values[k]);
      });
      const res = await api.send<SettingsPayload>('PUT', 'admin/settings', { values: payload, version });
      setValues(res.values);
      setSaved(res.values);
      setVersion(res.version);
      setDone(true);
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className={cx('admin__stack')}>
      {config.dispatchActive && <Alert tone="warn" title={t('dispatchActiveTitle')} description={t('dispatchActive')} />}
      <SegmentedControl label={t('settingsTabs')} items={load.data.tabs} value={tab} onChange={setTab} />
      {done && <Alert tone="info" title={t('settingsSaved')} />}
      <SaveError
        message={message}
        conflict={conflict}
        onReload={() => {
          setMessage('');
          load.reload();
        }}
      />
      <form
        className={cx('admin__form', 'admin__form--wide')}
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          if (invalid.length === 0) void save();
        }}
      >
        {fields.length === 0 && <p className={cx('admin__muted')}>{t('noSettings')}</p>}
        {fields.map((f) => (
          <SettingInput key={f.key} field={f} value={values[f.key]} onChange={(v) => setValues((current) => ({ ...current, [f.key]: v }))} />
        ))}
        <div className={cx('admin__actions')}>
          <Button type="submit" disabled={busy || changed.length === 0 || invalid.length > 0}>
            {t('saveSettings')}
          </Button>
          {changed.length > 0 && <span className={cx('admin__muted')}>{t('unsaved', changed.length)}</span>}
        </div>
      </form>
    </div>
  );
}

export function SettingInput({ field, value, onChange }: { field: SettingField; value: unknown; onChange: (v: unknown) => void }) {
  const { t, config } = useAdmin();
  const cx = useClasses();
  const hint = field.help || undefined;
  const min = field.min ?? undefined;
  const max = field.max ?? undefined;

  if (field.key === NOTICE_KEY) {
    const parts = noticeParts(typeof value === 'number' ? value : Number(value) || 0);
    const limit = max ?? 86400;
    const minutes = (amount: number, unit: 'hours' | 'days') => Math.min(limit, Math.max(0, Math.round(amount)) * (unit === 'days' ? 1440 : 60));
    return (
      <fieldset className={cx('admin__fieldset')}>
        <legend className={cx('admin__legend')}>{field.label}</legend>
        {hint && <p className={cx('admin__muted')}>{hint}</p>}
        <div className={cx('admin__row')}>
          <Field label={t('noticeAmount')}>
            <input
              className={cx('input')}
              type="number"
              min={0}
              max={parts.unit === 'days' ? limit / 1440 : limit / 60}
              value={parts.value}
              onChange={(e) => onChange(minutes(Number(e.target.value) || 0, parts.unit))}
            />
          </Field>
          <Field label={t('noticeUnit')}>
            <select className={cx('input')} value={parts.unit} onChange={(e) => onChange(minutes(parts.value, e.target.value === 'days' ? 'days' : 'hours'))}>
              <option value="hours">{t('hours')}</option>
              <option value="days">{t('days')}</option>
            </select>
          </Field>
        </div>
      </fieldset>
    );
  }

  switch (field.type) {
    case 'bool':
      return <Check label={field.label} checked={value === true} onChange={onChange} hint={hint} />;
    case 'int':
      return (
        <Field label={field.label} hint={hint}>
          <input
            className={cx('input')}
            type="number"
            min={min}
            max={max}
            value={typeof value === 'number' ? value : String(value ?? '')}
            onChange={(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))}
          />
        </Field>
      );
    case 'time':
      return (
        <Field label={field.label} hint={hint}>
          <input className={cx('input')} type="time" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
    case 'choice':
      return (
        <Field label={field.label} hint={hint}>
          <select className={cx('input')} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)}>
            {(field.choices ?? []).map((c) => (
              <option key={c.value} value={c.value}>
                {c.label}
              </option>
            ))}
          </select>
        </Field>
      );
    case 'multi': {
      const picked = Array.isArray(value) ? (value as string[]) : [];
      return (
        <fieldset className={cx('admin__fieldset')}>
          <legend className={cx('admin__legend')}>{field.label}</legend>
          {hint && <p className={cx('admin__muted')}>{hint}</p>}
          {(field.choices ?? []).map((c) => (
            <Check
              key={c.value}
              label={c.label}
              checked={picked.includes(c.value)}
              onChange={(on) => onChange(on ? [...picked, c.value] : picked.filter((p) => p !== c.value))}
            />
          ))}
        </fieldset>
      );
    }
    case 'weekdays': {
      const picked = Array.isArray(value) ? (value as number[]) : [];
      return (
        <fieldset className={cx('admin__fieldset')}>
          <legend className={cx('admin__legend')}>{field.label}</legend>
          {hint && <p className={cx('admin__muted')}>{hint}</p>}
          <div className={cx('admin__days')}>
            {weekdays(config.locale, config.weekStart).map((day) => (
              <Check
                key={day.id}
                label={day.label}
                checked={picked.includes(day.id)}
                onChange={(on) => onChange((on ? [...picked, day.id] : picked.filter((p) => p !== day.id)).sort((a, b) => a - b))}
              />
            ))}
          </div>
          {picked.length === 0 && <p className={cx('admin__muted')}>{t('noWeekdays')}</p>}
        </fieldset>
      );
    }
    case 'windows': {
      const bad = badWindows(value);
      return (
        <Field label={field.label} hint={hint} error={bad.length > 0 ? t('badWindows', bad.join(', ')) : undefined}>
          <textarea
            className={cx('input')}
            rows={4}
            placeholder="10:00-12:00"
            value={Array.isArray(value) ? value.join('\n') : ''}
            onChange={(e) => onChange(e.target.value.split('\n'))}
          />
        </Field>
      );
    }
    case 'lines':
      return (
        <Field label={field.label} hint={hint}>
          <textarea
            className={cx('input')}
            rows={4}
            value={Array.isArray(value) ? value.join('\n') : ''}
            onChange={(e) => onChange(e.target.value.split('\n'))}
          />
        </Field>
      );
    case 'textarea':
      return (
        <Field label={field.label} hint={hint}>
          <textarea className={cx('input')} rows={4} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
    default:
      return (
        <Field label={field.label} hint={hint}>
          <input className={cx('input')} type="text" value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} />
        </Field>
      );
  }
}
