import { Alert, Button } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ns } from '../api';
import { printUrl, t } from '../config';
import { useApp, useSend } from '../context';
import { errorText } from './bits';
import { useNotice } from './notice';

export interface PrintButtonProps {
  label: string;
  /** Print view parameters: kind, date, slot, ids. */
  params: Record<string, string>;
  /** The print-marks body once staff confirm it printed. */
  mark: Record<string, unknown>;
  onMarked?: () => void;
  variant?: 'primary' | 'secondary' | 'ghost';
}

/**
 * Opens the print view in a new tab, then asks whether it printed and marks it only on "yes" (D-012: a browser cannot
 * tell whether the printer printed).
 */
export function PrintButton({ label, params, mark, onMarked, variant = 'secondary' }: PrintButtonProps) {
  const { config } = useApp();
  const send = useSend();
  const notify = useNotice();
  const [asking, setAsking] = useState(false);
  const [busy, setBusy] = useState(false);

  const confirm = async () => {
    setBusy(true);
    try {
      await send(ns('ops/print-marks'), { method: 'POST', body: mark });
      notify(t(config, 'printed'));
      setAsking(false);
      onMarked?.();
    } catch (error) {
      notify(errorText(config, error), 'danger');
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Button
        variant={variant}
        size="staff"
        onClick={() => {
          window.open(printUrl(config, params), '_blank', 'noopener');
          setAsking(true);
        }}
      >
        {label}
      </Button>
      {asking && (
        <Alert
          tone="info"
          title={t(config, 'didItPrint')}
          description={t(config, 'didItPrintText')}
          actions={
            <>
              <Button size="staff" disabled={busy} onClick={() => void confirm()}>
                {t(config, 'markPrinted')}
              </Button>
              <Button variant="ghost" size="staff" onClick={() => setAsking(false)}>
                {t(config, 'cancel')}
              </Button>
            </>
          }
        />
      )}
    </>
  );
}
