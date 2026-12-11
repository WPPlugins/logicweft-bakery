import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ApiError, ns } from '../api';
import { choicesOf, messagesOf, previousOf, telUrl } from '../bakelist';
import { can, CAP, t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource, useSend } from '../context';
import { dayText, isYmd, timeOf } from '../format';
import type { OrderAction, OrderPanel } from '../registry';
import type { ChangeResponse, OrderDetail, OrderLine, Status } from '../types';
import { Boundary } from '../ui/Boundary';
import { ConflictAlert, DateField, dueText, ErrorAlert, errorText, LoadState, methodWord, StatusBadge, statusWord } from '../ui/bits';
import { runChange } from '../ui/change';
import { useNotice } from '../ui/notice';
import { PrintButton } from '../ui/PrintButton';

/**
 * Moving to another date: live only (room is checked when the move is made), never queued. A full day answers
 * `lwbakery_date_full`; the manager may then choose "Add even though the day is full", which the server records.
 */
function MoveDate({ config, order, onMoved, onConflict }: { config: Config; order: OrderDetail; onMoved: () => void; onConflict: () => void }) {
  const { online } = useApp();
  const send = useSend();
  const notify = useNotice();
  const [date, setDate] = useState(order.due_date);
  const [windowValue, setWindowValue] = useState(order.window?.value ?? '');
  const [full, setFull] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const same = date === order.due_date && windowValue === (order.window?.value ?? '') && !order.conflict;

  const move = async (force: boolean) => {
    setError(null);
    setBusy(true);
    try {
      const out = await send<ChangeResponse>(ns(`ops/orders/${order.id}/move`), {
        method: 'POST',
        body: { date, window: windowValue, force, version: order.version },
      });
      setFull(false);
      notify(out.changed ? t(config, 'moved') : t(config, 'moveSame'), out.changed ? 'success' : 'info');
      onMoved();
    } catch (e) {
      if (e instanceof ApiError && e.isDateFull) {
        setFull(true);
      } else if (e instanceof ApiError && e.isConflict) {
        setFull(false);
        onConflict();
      } else {
        setFull(false);
        setError(errorText(config, e));
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="lwbakery-card lwbakery-op-group" aria-labelledby="lwbakery-move-title">
      <h2 id="lwbakery-move-title" className="lwbakery-heading">{t(config, 'moveTitle')}</h2>
      {error && <ErrorAlert text={error} />}
      <div className="lwbakery-op-toolbar">
        <DateField
          label={t(config, 'moveDate')}
          value={date}
          min={config.today}
          onChange={(next) => {
            setDate(next);
            setFull(false);
          }}
        />
        {order.windows.length > 0 && (
          <Field label={t(config, 'moveWindow')}>
            <select
              className="lwbakery-input lwbakery-op-select"
              value={windowValue}
              onChange={(e) => {
                setWindowValue(e.target.value);
                setFull(false);
              }}
            >
              <option value="">{t(config, 'moveKeepNone')}</option>
              {order.windows.map((w) => (
                <option key={w.value} value={w.value}>
                  {w.label}
                </option>
              ))}
            </select>
          </Field>
        )}
        <Button variant="secondary" size="staff" disabled={busy || !online || !isYmd(date) || same} onClick={() => void move(false)}>
          {t(config, 'moveButton')}
        </Button>
      </div>
      {!online && <Alert tone="warn" title={t(config, 'needsConnection')} />}
      {full && (
        <Alert
          tone="warn"
          title={t(config, 'dateFull')}
          description={t(config, 'dateFullText')}
          actions={
            <>
              <Button variant="danger" size="staff" disabled={busy || !online} onClick={() => void move(true)}>
                {t(config, 'moveForce')}
              </Button>
              <Button variant="ghost" size="staff" onClick={() => setFull(false)}>
                {t(config, 'cancel')}
              </Button>
            </>
          }
        />
      )}
    </section>
  );
}

/** One line to make: quantity, product, the chosen options and, set apart and large, the message exactly as typed. */
function Line({ config, line }: { config: Config; line: OrderLine }) {
  const choices = [...choicesOf(line), ...line.meta.map((m) => ({ label: m.key, value: m.value }))];
  return (
    <li className="lwbakery-op-line-item">
      <p className="lwbakery-op-line-item__name">
        <span className="lwbakery-body-strong lwbakery-tnum">{t(config, 'quantity', line.qty)}</span> <span className="lwbakery-body-strong">{line.name}</span>
        {line.sku && <span className="lwbakery-small lwbakery-muted"> · {line.sku}</span>}
      </p>
      {choices.length > 0 && (
        <dl className="lwbakery-op-facts">
          {choices.map((choice, i) => (
            <div key={i} className="lwbakery-op-fact">
              <dt className="lwbakery-muted">{choice.label}</dt>
              <dd>{choice.value}</dd>
            </div>
          ))}
        </dl>
      )}
      {messagesOf(line).map((message, i) => (
        <figure key={i} className="lwbakery-op-message">
          <figcaption className="lwbakery-label">
            {message.label} <span className="lwbakery-muted">· {t(config, 'messageExact')}</span>
          </figcaption>
          <blockquote className="lwbakery-op-message__text">{message.text}</blockquote>
        </figure>
      ))}
    </li>
  );
}

/**
 * One order (docs/spec.md "Operator App", Order): what to make with its options and the message on the cake, the
 * customer, method, due date and time window, the customer's note, the statuses this role may set (queued when
 * offline), moving to another date (managers, live only), printing the order sheet, history, and any registered
 * panels and actions.
 */
export default function Order({ param }: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const id = Number.parseInt(param, 10);
  const order = useResource<OrderDetail>(Number.isFinite(id) ? ns(`ops/orders/${id}`) : null);
  const panels = useRegistry<OrderPanel>(registry, (r) => r.orderPanels());
  const actions = useRegistry<OrderAction>(registry, (r) => r.orderActions());
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);

  if (!order.data) return <LoadState config={config} error={order.error} onRetry={order.reload} />;
  const data = order.data;
  const tel = telUrl(data.customer.phone);
  const made = data.lines.filter((line) => line.made_to_order);
  const others = data.lines.filter((line) => !line.made_to_order);
  const back = previousOf(data.status);

  const change = async (to: Status) => {
    setBusy(true);
    const result = await runChange(config, () => queue.status(data.id, to, data.version));
    setBusy(false);
    if (result.kind === 'done') {
      notify(t(config, 'statusSaved', statusWord(config, result.order.status)));
      order.reload();
    } else if (result.kind === 'queued') {
      order.set({ ...data, status: to, next: null, allowed: [] });
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      setConflict(true);
      order.reload();
    } else {
      notify(result.message, 'danger');
    }
  };

  return (
    <section className="lwbakery-op-screen" aria-labelledby="lwbakery-order-title">
      <header className="lwbakery-op-head lwbakery-op-head--row">
        <div>
          <Button variant="ghost" size="staff" onClick={() => (window.history.length > 1 ? window.history.back() : go('/bake-list'))}>
            <span className="lwbakery-op-arrow" aria-hidden="true">←</span> {t(config, 'back')}
          </Button>
          <h1 id="lwbakery-order-title" className="lwbakery-title">{t(config, 'orderTitle', data.number)}</h1>
          <p className="lwbakery-op-row__badges">
            <StatusBadge config={config} status={data.status} />
            <Badge tone="neutral">{methodWord(config, data.method)}</Badge>
            <Badge tone="info-soft">{data.window ? `${dayText(data.due_date, config.locale)} · ${data.window.label}` : dayText(data.due_date, config.locale)}</Badge>
            {pending.has(data.id) && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
            {data.conflict && <Badge tone="danger">{t(config, 'conflictBadge')}</Badge>}
            {!data.paid && <Badge tone="unpaid">{dueText(config, data)}</Badge>}
          </p>
        </div>
        {can(config, CAP.bake) && (
          <div className="lwbakery-op-actions">
            {data.printed_at && <Badge tone="success-soft">{t(config, 'printedAt', timeOf(data.printed_at, config))}</Badge>}
            <PrintButton
              label={data.printed_at ? t(config, 'printAgain') : t(config, 'printOrderSheet')}
              params={{ kind: 'order_sheets', ids: String(data.id) }}
              mark={{ kind: 'order_sheet', ids: [data.id] }}
              onMarked={order.reload}
            />
          </div>
        )}
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}

      {data.allowed.length > 0 && (
        <section className="lwbakery-op-actions" aria-label={t(config, 'moveTo')}>
          {data.allowed.map((to) => (
            <Button key={to} variant={to === back ? 'secondary' : 'primary'} size="staff" disabled={busy} onClick={() => void change(to)}>
              {to === back ? t(config, 'stepBack', statusWord(config, to)) : t(config, 'nextStatus', statusWord(config, to))}
            </Button>
          ))}
        </section>
      )}

      <div className="lwbakery-op-columns">
        <section className="lwbakery-card lwbakery-op-group" aria-labelledby="lwbakery-lines-title">
          <h2 id="lwbakery-lines-title" className="lwbakery-heading">{t(config, 'lines')}</h2>
          <ul className="lwbakery-op-list">
            {(made.length > 0 ? made : data.lines).map((line) => (
              <Line key={line.id} config={config} line={line} />
            ))}
          </ul>
          {made.length > 0 && others.length > 0 && (
            <>
              <h3 className="lwbakery-label">{t(config, 'otherLines')}</h3>
              <ul className="lwbakery-op-list">
                {others.map((line) => (
                  <Line key={line.id} config={config} line={line} />
                ))}
              </ul>
            </>
          )}
        </section>
        <section className="lwbakery-card lwbakery-op-group" aria-label={t(config, 'customer')}>
          <h2 className="lwbakery-heading">{data.customer.name}</h2>
          {data.address ? (
            <p>
              {data.address.lines.map((line) => (
                <span key={line} className="lwbakery-op-line">{line}</span>
              ))}
            </p>
          ) : (
            <p className="lwbakery-muted">{t(config, 'pickupAtBakery')}</p>
          )}
          {tel && (
            <div className="lwbakery-op-actions">
              <a className="lwbakery-btn lwbakery-btn--secondary lwbakery-btn--staff" href={tel}>
                <span>
                  {t(config, 'call')} {data.customer.phone}
                </span>
              </a>
            </div>
          )}
          {data.customer_note && <Alert tone="info" title={t(config, 'customerNote')} description={<span className="lwbakery-op-typed">{data.customer_note}</span>} />}
          <p className="lwbakery-small">
            {data.paid ? `${t(config, 'total')} ${data.total.formatted} · ${t(config, 'paid')}` : dueText(config, data)}
          </p>
          {data.edit_url && (
            <div className="lwbakery-op-actions">
              <a className="lwbakery-btn lwbakery-btn--ghost lwbakery-btn--staff" href={data.edit_url}>
                <span>{t(config, 'editInAdmin')}</span>
              </a>
            </div>
          )}
        </section>
      </div>

      {data.can_move && can(config, CAP.moveOrders) && (
        <MoveDate
          key={`${data.due_date}|${data.window?.value ?? ''}|${data.version}`}
          config={config}
          order={data}
          onMoved={order.reload}
          onConflict={() => {
            setConflict(true);
            order.reload();
          }}
        />
      )}

      {actions
        .filter((a) => (!a.capability || can(config, a.capability)) && (!a.visible || a.visible(data)))
        .map((action) => (
          <Button
            key={action.id}
            variant="secondary"
            size="staff"
            onClick={() =>
              void Promise.resolve(action.run(data, { reload: order.reload })).then((out) => {
                if (out && typeof out === 'object' && out.message) notify(out.message);
              })
            }
          >
            {action.label}
          </Button>
        ))}

      {data.panels.map((panel) => {
        const Panel = panels.find((p) => p.id === panel.id)?.component;
        return Panel ? (
          <Boundary key={panel.id}>
            <section className="lwbakery-card lwbakery-op-group" aria-label={panel.title}>
              <h2 className="lwbakery-heading">{panel.title}</h2>
              <Panel order={data} panel={panel} />
            </section>
          </Boundary>
        ) : null;
      })}

      <section className="lwbakery-card lwbakery-op-group" aria-labelledby="lwbakery-history-title">
        <h2 id="lwbakery-history-title" className="lwbakery-heading">{t(config, 'history')}</h2>
        {data.history.length === 0 ? (
          <p className="lwbakery-muted">{t(config, 'noHistory')}</p>
        ) : (
          <ul className="lwbakery-op-list">
            {data.history.map((h, i) => (
              <li key={i} className="lwbakery-small">
                <span className="lwbakery-tnum">{`${dayText(h.at.slice(0, 10), config.locale, 'short')} ${timeOf(h.at, config)}`}</span> ·{' '}
                {h.from ? t(config, 'historyRow', statusWord(config, h.from as Status), statusWord(config, h.to as Status)) : statusWord(config, h.to as Status)}
                {h.user ? ` · ${h.user}` : ''}
              </li>
            ))}
          </ul>
        )}
      </section>
    </section>
  );
}
