import { Alert, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, dayCount, dayLabel, fieldError, LoadError, Loading, Panel, SaveError, TextInput } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { Closure, ClosuresPayload } from '../types';

interface Draft {
  id: number;
  version: number;
  /** Store-local `Y-m-d`. */
  from: string;
  to: string;
  reason: string;
}

/** What to send for a draft: whole days, both ends included; an empty last day means one day. */
export function closureBody(draft: Draft): Record<string, unknown> {
  return { starts_on: draft.from, ends_on: draft.to || draft.from, reason: draft.reason };
}

/** Closed days: holidays and other days the bakery takes no orders for. */
export function ClosedDays() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const [past, setPast] = useState(false);
  const load = useLoad(() => api.get<ClosuresPayload>('admin/closures', past ? { past: 1 } : undefined), past ? 'closures-past' : 'closures');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<{ text: string; tone: 'info' | 'danger' } | null>(null);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;

  const open = (row: Closure | null) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    setNotice(null);
    setDraft(row ? { id: row.id, version: row.version, from: row.starts_on, to: row.ends_on, reason: row.reason } : { id: 0, version: 0, from: data.today, to: data.today, reason: '' });
  };

  const save = async () => {
    if (!draft) return;
    setBusy(true);
    try {
      if (draft.id) {
        await api.send('PUT', `admin/closures/${draft.id}`, { ...closureBody(draft), version: draft.version });
      } else {
        await api.send('POST', 'admin/closures', closureBody(draft));
      }
      setDraft(null);
      setNotice({ text: t('closureSaved'), tone: 'info' });
      load.reload();
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setErrors(e instanceof ApiError ? e.fields : {});
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  const remove = async (row: Closure) => {
    if (!window.confirm(t('confirmRemoveClosure'))) return;
    try {
      await api.send('DELETE', `admin/closures/${row.id}`, { version: row.version });
      setNotice({ text: t('closureRemoved'), tone: 'info' });
    } catch (e) {
      setNotice({ text: errorText(e, t), tone: 'danger' });
    }
    load.reload();
  };

  const days = (row: Closure) => {
    const count = dayCount(row.starts_on, row.ends_on);
    return count === 1 ? t('oneDay') : t('manyDays', count);
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('closuresIntro', data.timezone)}</p>
      <div className={cx('admin__toolbar')}>
        <Button onClick={() => open(null)}>{t('addClosure')}</Button>
        <Check label={t('showPast')} checked={past} onChange={setPast} />
      </div>
      {notice && <Alert tone={notice.tone} title={notice.text} />}
      {data.closures.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noClosures')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('firstDay')}</th>
              <th scope="col">{t('lastDay')}</th>
              <th scope="col">{t('length')}</th>
              <th scope="col">{t('reason')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {data.closures.map((row) => (
              <tr key={row.id}>
                <td>{dayLabel(row.starts_on, config.locale)}</td>
                <td>{dayLabel(row.ends_on, config.locale)}</td>
                <td>{days(row)}</td>
                <td>{row.reason}</td>
                <td>
                  <span className={cx('admin__actions')}>
                    {row.ends_on >= data.today && (
                      <Button variant="secondary" size="sm" onClick={() => open(row)}>
                        {t('edit')}
                      </Button>
                    )}
                    <Button variant="ghost" size="sm" onClick={() => void remove(row)}>
                      {t('remove')}
                    </Button>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {draft && (
        <Panel title={draft.id ? t('editClosure') : t('addClosure')} onClose={() => setDraft(null)}>
          <form
            className={cx('admin__form')}
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <SaveError
              message={message}
              conflict={conflict}
              onReload={() => {
                setDraft(null);
                load.reload();
              }}
            />
            <TextInput
              label={t('firstDay')}
              type="date"
              value={draft.from}
              onChange={(v) => setDraft({ ...draft, from: v, to: draft.to < v ? v : draft.to })}
              error={fieldError(errors, 'starts_on', t)}
              required
            />
            <TextInput
              label={t('lastDay')}
              type="date"
              value={draft.to}
              onChange={(v) => setDraft({ ...draft, to: v })}
              hint={t('lastDayHint')}
              error={fieldError(errors, 'ends_on', t)}
            />
            <TextInput
              label={t('reason')}
              value={draft.reason}
              onChange={(v) => setDraft({ ...draft, reason: v })}
              hint={t('reasonHint')}
              error={fieldError(errors, 'reason', t)}
            />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveClosure')}
              </Button>
              <Button variant="ghost" onClick={() => setDraft(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
    </div>
  );
}
