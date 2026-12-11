import { Badge, Button } from '@logicweft/wc-ops-core-ui/components';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { chime, groupByWindow, mayMove, newOrders, orderIds, soundOn, unprinted, withCard } from '../bakelist';
import { can, CAP, t, type Config } from '../config';
import { useApp, usePending, useResource } from '../context';
import { addDays, dayText, isYmd, timeOf } from '../format';
import type { AlertItem, BakeListResponse, OrderCard, ProductTotal, Status } from '../types';
import type { WordKey } from '../words';
import { ConflictAlert, DateField, dueText, LoadState, StatusBadge, statusWord } from '../ui/bits';
import { runChange } from '../ui/change';
import { useNotice } from '../ui/notice';
import { PrintButton } from '../ui/PrintButton';

const ALERT_WORD: Record<string, WordKey> = {
  date_conflict: 'alertDateConflict',
  over_limit: 'alertOverLimit',
};

const COUNTED: Exclude<Status, 'cancelled'>[] = ['new', 'in_progress', 'ready', 'collected', 'delivered'];

function Alerts({ config, alerts, go }: { config: Config; alerts: AlertItem[]; go: (path: string) => void }) {
  if (alerts.length === 0) return null;
  return (
    <section className="lwbakery-op-stack" aria-label={t(config, 'alerts')}>
      {alerts.map((alert) => (
        <button key={alert.id} type="button" className="lwbakery-op-alertrow" data-tone={alert.severity} onClick={() => go(alert.link)}>
          <span className="lwbakery-body-strong">{ALERT_WORD[alert.rule] ? t(config, ALERT_WORD[alert.rule] as WordKey, alert.count) : alert.rule}</span>
        </button>
      ))}
    </section>
  );
}

/** One product of the day: its units, the same units by variation, and how many chose each option. */
function ProductRow({ config, product }: { config: Config; product: ProductTotal }) {
  return (
    <li className="lwbakery-op-total">
      <span className="lwbakery-op-total__units lwbakery-tnum">{product.units}</span>
      <div className="lwbakery-op-total__body">
        <p>
          <span className="lwbakery-body-strong">{product.name}</span>
          {product.limit > 0 && <span className="lwbakery-small lwbakery-muted"> {t(config, 'unitsOfLimit', product.units, product.limit)}</span>}{' '}
          {product.limit > 0 && product.units > product.limit && <Badge tone="danger-soft">{t(config, 'dayOver')}</Badge>}
        </p>
        {product.variations.length > 0 && (
          <p className="lwbakery-small">{product.variations.map((v) => t(config, 'valueUnits', v.name, v.units)).join(', ')}</p>
        )}
        {product.options.map((group) => (
          <p key={group.group_id} className="lwbakery-small">
            <span className="lwbakery-muted">{group.label}: </span>
            {group.values.map((v) => t(config, 'valueUnits', v.value, v.units)).join(', ')}
          </p>
        ))}
        {product.texts > 0 && <p className="lwbakery-small lwbakery-muted">{t(config, 'withMessage', product.texts)}</p>}
      </div>
    </li>
  );
}

function OrderRow({ config, order, pending, onNext, go }: { config: Config; order: OrderCard; pending: boolean; onNext: (order: OrderCard) => void; go: (path: string) => void }) {
  const next = order.next && mayMove(config, order.next) ? order.next : null;
  return (
    <li className="lwbakery-op-order" data-status={order.status}>
      <button type="button" className="lwbakery-op-order__main" onClick={() => go(`/order/${order.id}`)}>
        <span className="lwbakery-body-strong">{`#${order.number} · ${order.customer.name}`}</span>
        <span className="lwbakery-small lwbakery-muted">{order.items.map((item) => `${item.qty} × ${item.name}`).join(', ')}</span>
        <span className="lwbakery-op-row__badges">
          <StatusBadge config={config} status={order.status} />
          <Badge tone="neutral">{t(config, order.method === 'delivery' ? 'delivery' : 'pickup')}</Badge>
          {pending && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
          {order.conflict && <Badge tone="danger">{t(config, 'conflictBadge')}</Badge>}
          {!order.paid && <Badge tone="unpaid">{dueText(config, order)}</Badge>}
          {order.note && <Badge tone="info-soft">{t(config, 'hasNote')}</Badge>}
          {order.printed_at === null && <Badge tone="outline">{t(config, 'notPrinted')}</Badge>}
        </span>
      </button>
      {next && (
        <Button size="staff" className="lwbakery-op-order__next" onClick={() => onNext(order)}>
          {t(config, 'nextStatus', statusWord(config, next))}
        </Button>
      )}
    </li>
  );
}

/** The date in the address bar (`?date=`), so coming back from an order shows the same day. */
function dateFromUrl(fallback: string): string {
  const date = new URLSearchParams(window.location.search).get('date') ?? '';
  return isYmd(date) ? date : fallback;
}

/**
 * Bake list (docs/spec.md "Operator App"): one due date, today by default, with the day before and after one tap
 * away; totals by product with the option breakdown; the orders under their time window with status chips and the
 * one-tap next status (queued when offline); alerts; order sheets not yet printed; printing the list; and a chime
 * when a new order arrives.
 */
export function BakeList(_props: ScreenProps) {
  const { config, queue, go } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const [date, setDateState] = useState(() => dateFromUrl(config.today));
  const list = useResource<BakeListResponse>(`${ns('ops/bake-list')}?date=${date}`);
  const [conflict, setConflict] = useState(false);
  const seen = useRef<Set<number> | null>(null);
  const seenDate = useRef(date);

  const setDate = useCallback(
    (next: string) => {
      if (!isYmd(next)) return;
      setDateState(next);
      window.history.replaceState(null, '', `${config.appPath}bake-list${next === config.today ? '' : `?date=${next}`}`);
    },
    [config.appPath, config.today],
  );

  useEffect(() => {
    if (!list.data || list.data.date !== date) return;
    if (seenDate.current !== date) {
      seenDate.current = date;
      seen.current = null;
    }
    const fresh = newOrders(seen.current, list.data);
    if (fresh.length > 0) {
      notify(t(config, 'newOrders', fresh.length), 'info');
      if (soundOn(config)) chime();
    }
    seen.current = orderIds(list.data);
  }, [list.data, date, config, notify]);

  const data = list.data && list.data.date === date ? list.data : null;

  const onNext = async (order: OrderCard) => {
    if (!order.next || !data) return;
    const result = await runChange(config, () => queue.status(order.id, order.next as string, order.version));
    if (result.kind === 'done') {
      list.set(withCard(data, result.order));
      notify(t(config, 'statusSaved', statusWord(config, result.order.status)));
    } else if (result.kind === 'queued') {
      list.set(withCard(data, { ...order, status: order.next, next: null }));
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      list.set(withCard(data, result.order));
      setConflict(true);
    } else {
      notify(result.message, 'danger');
    }
  };

  const sheets = data ? unprinted(data) : [];

  return (
    <section className="lwbakery-op-screen" aria-labelledby="lwbakery-bakelist-title">
      <header className="lwbakery-op-head lwbakery-op-head--row">
        <div>
          <h1 id="lwbakery-bakelist-title" className="lwbakery-title">{t(config, 'bakeListTitle')}</h1>
          <p className="lwbakery-op-row__badges">
            <span className="lwbakery-body-strong">{dayText(date, config.locale)}</span>
            {date === config.today && <Badge tone="info-soft">{t(config, 'today')}</Badge>}
            {data?.closed && <Badge tone="warn">{t(config, 'dayClosed')}</Badge>}
          </p>
        </div>
        <div className="lwbakery-op-toolbar">
          <Button variant="secondary" size="staff" aria-label={t(config, 'previousDay')} onClick={() => setDate(addDays(date, -1))}>
            <span className="lwbakery-op-arrow" aria-hidden="true">←</span>
          </Button>
          <DateField label={t(config, 'dateLabel')} value={date} onChange={setDate} />
          <Button variant="secondary" size="staff" aria-label={t(config, 'nextDay')} onClick={() => setDate(addDays(date, 1))}>
            <span className="lwbakery-op-arrow" aria-hidden="true">→</span>
          </Button>
          {date !== config.today && (
            <Button variant="ghost" size="staff" onClick={() => setDate(config.today)}>
              {t(config, 'today')}
            </Button>
          )}
        </div>
      </header>
      {!data ? (
        <LoadState config={config} error={list.error} onRetry={list.reload} />
      ) : (
        <>
          <div className="lwbakery-op-summary">
            <span className="lwbakery-body-strong">
              {data.load.limit > 0 ? t(config, 'loadOfLimit', data.load.units, data.load.limit) : t(config, 'loadUnits', data.load.units)}
            </span>
            <span>{t(config, 'orderCount', data.orders.length)}</span>
            <span className="lwbakery-op-row__badges">
              {COUNTED.filter((status) => (data.counts[status] ?? 0) > 0).map((status) => (
                <Badge key={status} tone="neutral">{`${statusWord(config, status)}: ${data.counts[status]}`}</Badge>
              ))}
              {data.printed_at && <Badge tone="success-soft">{t(config, 'printedAt', timeOf(data.printed_at, config))}</Badge>}
            </span>
          </div>
          {can(config, CAP.bake) && data.orders.length > 0 && (
            <div className="lwbakery-op-actions">
              <PrintButton
                label={data.printed_at ? t(config, 'printAgain') : t(config, 'printBakeList')}
                params={{ kind: 'bake_list', date }}
                mark={{ kind: 'bake_list', date }}
                onMarked={list.reload}
              />
            </div>
          )}
          {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}
          <Alerts config={config} alerts={data.alerts} go={go} />
          {can(config, CAP.bake) && sheets.length > 0 && (
            <div className="lwbakery-op-actions lwbakery-op-printbar">
              <span className="lwbakery-body-strong">{t(config, 'sheetsToPrint', sheets.length)}</span>
              <PrintButton
                label={t(config, 'printOrderSheets')}
                params={{ kind: 'order_sheets', ids: sheets.map((o) => o.id).join(',') }}
                mark={{ kind: 'order_sheet', ids: sheets.map((o) => o.id) }}
                onMarked={list.reload}
              />
            </div>
          )}
          {data.orders.length === 0 ? (
            <div className="lwbakery-card lwbakery-op-empty">
              <h2 className="lwbakery-heading">{t(config, 'emptyDay')}</h2>
              <p className="lwbakery-muted">{t(config, 'emptyDayText')}</p>
            </div>
          ) : (
            <>
              {data.totals.length > 0 && (
                <section className="lwbakery-card lwbakery-op-group" aria-labelledby="lwbakery-totals-title">
                  <h2 id="lwbakery-totals-title" className="lwbakery-heading">{t(config, 'totals')}</h2>
                  <ul className="lwbakery-op-list">
                    {data.totals.map((product) => (
                      <ProductRow key={product.product_id} config={config} product={product} />
                    ))}
                  </ul>
                </section>
              )}
              {groupByWindow(data.orders).map((group) => (
                <section key={group.value || 'none'} className="lwbakery-card lwbakery-op-group" aria-label={group.label || t(config, 'noWindow')}>
                  <h2 className="lwbakery-heading">
                    {group.label || t(config, 'noWindow')} <span className="lwbakery-small lwbakery-muted">{t(config, 'orderCount', group.orders.length)}</span>
                  </h2>
                  <ul className="lwbakery-op-list">
                    {group.orders.map((order) => (
                      <OrderRow key={order.id} config={config} order={order} pending={pending.has(order.id)} onNext={(o) => void onNext(o)} go={go} />
                    ))}
                  </ul>
                </section>
              ))}
            </>
          )}
        </>
      )}
    </section>
  );
}
