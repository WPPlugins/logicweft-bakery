import { Alert, Badge, Button } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef } from 'react';
import { ApiError } from '../api';
import { STATUS } from '../bakelist';
import { t, type Config } from '../config';
import type { Method, Status } from '../types';

/** A loading or error state for a screen's data. */
export function LoadState({ config, error, onRetry }: { config: Config; error: Error | null; onRetry: () => void }) {
  if (!error) return <p className="lwbakery-op-loading lwbakery-muted">{t(config, 'loading')}</p>;
  return (
    <Alert
      tone="danger"
      title={t(config, 'loadError')}
      description={error.message}
      actions={
        <Button variant="secondary" size="staff" onClick={onRetry}>
          {t(config, 'retry')}
        </Button>
      }
    />
  );
}

/** "Someone else changed this", shown after a 409 with the current state already on screen. */
export function ConflictAlert({ config, onDismiss }: { config: Config; onDismiss: () => void }) {
  return (
    <Alert
      tone="warn"
      title={t(config, 'conflict')}
      description={t(config, 'conflictText')}
      actions={
        <Button variant="ghost" size="staff" onClick={onDismiss}>
          {t(config, 'close')}
        </Button>
      }
    />
  );
}

export function statusWord(config: Config, status: Status): string {
  const entry = STATUS[status];
  return entry ? t(config, entry[0]) : status;
}

export function StatusBadge({ config, status }: { config: Config; status: Status }) {
  const entry = STATUS[status];
  return <Badge tone={entry ? entry[1] : 'neutral'}>{statusWord(config, status)}</Badge>;
}

/** What an order that has no payment yet still owes, and when: "£37.00 due on collection". */
export function dueText(config: Config, order: { method: Method; total: { formatted: string } }): string {
  return t(config, order.method === 'delivery' ? 'dueOnDelivery' : 'dueOnCollection', order.total.formatted);
}

export function methodWord(config: Config, method: Method): string {
  return t(config, method === 'pickup' ? 'pickup' : 'delivery');
}

/** The message of a failed write: the server's words, or "needs a connection" for a network failure. */
export function errorText(config: Config, error: unknown): string {
  if (error instanceof ApiError) return error.message || t(config, 'actionFailed');
  return t(config, 'needsConnection');
}

/** The current object from a 409 lwbakery_conflict, if the server sent it. */
export function conflictCurrent<T>(error: unknown): T | null {
  return error instanceof ApiError && error.isConflict && error.data.current ? (error.data.current as T) : null;
}

/** An error alert that scrolls itself into view. */
export function ErrorAlert({ text }: { text: string }) {
  const ref = useRef<HTMLDivElement | null>(null);
  useEffect(() => {
    ref.current?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
  }, [text]);
  return (
    <div ref={ref} role="alert">
      <Alert tone="danger" title={text} />
    </div>
  );
}

/** A date picker on the store's calendar. */
export function DateField({ label, value, onChange, min, max }: { label: string; value: string; onChange: (date: string) => void; min?: string; max?: string }) {
  return (
    <label className="lwbakery-op-date">
      <span className="lwbakery-label">{label}</span>
      <input className="lwbakery-input" type="date" value={value} min={min} max={max} onChange={(e) => onChange(e.target.value)} />
    </label>
  );
}
