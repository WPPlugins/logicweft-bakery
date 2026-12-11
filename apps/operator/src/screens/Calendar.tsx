import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { dayLoad } from '../bakelist';
import { can, CAP, t, type Config } from '../config';
import { useApp, useResource, useSend } from '../context';
import { addDays, dayText, isYmd, weekStart } from '../format';
import type { CalendarDay, CalendarResponse, Closure } from '../types';
import { DateField, ErrorAlert, errorText, LoadState } from '../ui/bits';
import { useNotice } from '../ui/notice';

/** Days shown at once: four whole weeks. */
export const CALENDAR_DAYS = 28;

function closedWord(config: Config, day: CalendarDay): string | null {
  if (day.closure) return day.closure.reason ? t(config, 'closedReason', day.closure.reason) : t(config, 'closedNoReason');
  return day.weekday_closed ? t(config, 'closedWeekday') : null;
}

/** One day: its date, the units booked against the bakery's limit and each product's own, and whether it is closed. */
function Day({ config, day, today, go }: { config: Config; day: CalendarDay; today: string; go: (path: string) => void }) {
  const load = dayLoad(day);
  const closed = closedWord(config, day);
  return (
    <li>
      <button
        type="button"
        className="lwbakery-op-day"
        data-today={day.date === today}
        data-past={day.date < today}
        data-closed={day.closed}
        aria-label={`${dayText(day.date, config.locale)} · ${t(config, 'openBakeList')}`}
        onClick={() => go(`/bake-list?date=${day.date}`)}
      >
        <span className="lwbakery-body-strong">{dayText(day.date, config.locale, 'short')}</span>
        <span className="lwbakery-small lwbakery-tnum">
          {day.limit > 0 ? t(config, 'dayUnitsOfLimit', day.units, day.limit) : t(config, 'dayUnits', day.units)}
        </span>
        {day.orders > 0 && <span className="lwbakery-small lwbakery-muted lwbakery-tnum">{t(config, 'dayOrders', day.orders)}</span>}
        {day.held > 0 && <span className="lwbakery-small lwbakery-muted lwbakery-tnum">{t(config, 'dayHeld', day.held)}</span>}
        {day.products.map((product) => (
          <span key={product.product_id} className="lwbakery-small lwbakery-tnum">
            {product.name}: {t(config, 'unitsOfLimit', product.units, product.limit)}
          </span>
        ))}
        <span className="lwbakery-op-row__badges">
          {day.date === today && <Badge tone="info-soft">{t(config, 'today')}</Badge>}
          {closed && <Badge tone="warn">{closed}</Badge>}
          {load === 'full' && <Badge tone="danger-soft">{t(config, 'dayFull')}</Badge>}
          {load === 'over' && <Badge tone="danger">{t(config, 'dayOver')}</Badge>}
        </span>
      </button>
    </li>
  );
}

function closureText(config: Config, closure: Closure): string {
  const from = dayText(closure.starts_on, config.locale, 'short');
  return closure.starts_on === closure.ends_on ? from : t(config, 'closureRange', from, dayText(closure.ends_on, config.locale, 'short'));
}

/**
 * Calendar (docs/spec.md "Operator App"): the next four weeks, each day with the units booked against the limits
 * and whether it is closed; a tap opens that day's bake list. Managers add and remove closed days here. Live only:
 * closed days change what customers can choose.
 */
export default function Calendar(_props: ScreenProps) {
  const { config, online, go } = useApp();
  const send = useSend();
  const notify = useNotice();
  const [from, setFrom] = useState(() => weekStart(config.today, config.weekStartsOn));
  const calendar = useResource<CalendarResponse>(`${ns('ops/calendar')}?from=${from}&days=${CALENDAR_DAYS}`);
  const [startsOn, setStartsOn] = useState('');
  const [endsOn, setEndsOn] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const manage = can(config, CAP.manageCalendar);
  const data = calendar.data && calendar.data.from === from ? calendar.data : null;

  const write = async (path: string, init: { method: string; body?: unknown }, done: string) => {
    setError(null);
    setBusy(true);
    try {
      await send(ns(path), init);
      notify(done);
      calendar.reload();
      return true;
    } catch (e) {
      setError(errorText(config, e));
      return false;
    } finally {
      setBusy(false);
    }
  };

  const add = async () => {
    const saved = await write('ops/closures', { method: 'POST', body: { starts_on: startsOn, ...(endsOn ? { ends_on: endsOn } : {}), reason } }, t(config, 'closureSaved'));
    if (saved) {
      setStartsOn('');
      setEndsOn('');
      setReason('');
    }
  };

  return (
    <section className="lwbakery-op-screen" aria-labelledby="lwbakery-calendar-title">
      <header className="lwbakery-op-head lwbakery-op-head--row">
        <div>
          <h1 id="lwbakery-calendar-title" className="lwbakery-title">{t(config, 'calendarTitle')}</h1>
          <p className="lwbakery-muted">{t(config, 'closureRange', dayText(from, config.locale, 'short'), dayText(addDays(from, CALENDAR_DAYS - 1), config.locale, 'short'))}</p>
        </div>
        <div className="lwbakery-op-toolbar">
          <Button variant="secondary" size="staff" onClick={() => setFrom(addDays(from, -CALENDAR_DAYS))}>
            <span className="lwbakery-op-arrow" aria-hidden="true">←</span> {t(config, 'previousWeeks')}
          </Button>
          <Button variant="secondary" size="staff" onClick={() => setFrom(addDays(from, CALENDAR_DAYS))}>
            {t(config, 'nextWeeks')} <span className="lwbakery-op-arrow" aria-hidden="true">→</span>
          </Button>
        </div>
      </header>
      {error && <ErrorAlert text={error} />}
      {!data ? (
        <LoadState config={config} error={calendar.error} onRetry={calendar.reload} />
      ) : (
        <>
          <ul className="lwbakery-op-days">
            {data.days.map((day) => (
              <Day key={day.date} config={config} day={day} today={data.today} go={go} />
            ))}
          </ul>

          <section className="lwbakery-card lwbakery-op-group" aria-labelledby="lwbakery-closures-title">
            <h2 id="lwbakery-closures-title" className="lwbakery-heading">{t(config, 'closures')}</h2>
            {data.closures.length === 0 ? (
              <p className="lwbakery-muted">{t(config, 'noClosures')}</p>
            ) : (
              <ul className="lwbakery-op-list">
                {data.closures.map((closure) => (
                  <li key={closure.id} className="lwbakery-op-member">
                    <span className="lwbakery-op-row__main">
                      <span className="lwbakery-body-strong">{closureText(config, closure)}</span>
                      {closure.reason && <span className="lwbakery-small lwbakery-muted">{closure.reason}</span>}
                    </span>
                    {manage && (
                      <Button
                        variant="secondary"
                        size="staff"
                        disabled={busy || !online}
                        onClick={() => void write(`ops/closures/${closure.id}`, { method: 'DELETE', body: { version: closure.version } }, t(config, 'closureRemoved'))}
                      >
                        {t(config, 'removeClosure')}
                      </Button>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {manage && (
              <>
                <h3 className="lwbakery-label">{t(config, 'addClosure')}</h3>
                <div className="lwbakery-op-toolbar">
                  <DateField label={t(config, 'closureFrom')} value={startsOn} min={data.today} onChange={setStartsOn} />
                  <DateField label={t(config, 'closureTo')} value={endsOn} min={startsOn || data.today} onChange={setEndsOn} />
                </div>
                <p className="lwbakery-small lwbakery-muted">{t(config, 'closureToHint')}</p>
                <Field label={t(config, 'reason')}>
                  <input className="lwbakery-input" maxLength={190} value={reason} onChange={(e) => setReason(e.target.value)} />
                </Field>
                <p className="lwbakery-small lwbakery-muted">{t(config, 'closureKeepsOrders')}</p>
                {!online && <Alert tone="warn" title={t(config, 'needsConnection')} />}
                <div className="lwbakery-op-actions">
                  <Button size="staff" disabled={busy || !online || !isYmd(startsOn) || (endsOn !== '' && !isYmd(endsOn))} onClick={() => void add()}>
                    {t(config, 'addClosure')}
                  </Button>
                </div>
              </>
            )}
          </section>
        </>
      )}
    </section>
  );
}
