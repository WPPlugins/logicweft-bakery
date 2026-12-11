import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef, useState } from 'react';
import { ApiError, postHold } from './api';
import { config } from './config';
import { __ } from './i18n';
import { Picker } from './Picker';
import type { Selected } from './types';
import { useDates } from './useDates';
import { globals } from './wc';

interface Props {
  /** The hidden fields the checkout form posts (`lwbakery_date`, `lwbakery_window`). */
  dateField: HTMLInputElement | null;
  windowField: HTMLInputElement | null;
}

/**
 * The classic checkout's picker: dates from `GET public/dates`, again whenever WooCommerce refreshes the order
 * review (another address or shipping method); choices through `POST public/hold`; the chosen date and time in the
 * hidden fields.
 */
export function ClassicPicker({ dateField, windowField }: Props) {
  const cfg = config();
  const [version, setVersion] = useState(0);
  const dates = useDates(`review-${version}`);
  const [chosen, setChosen] = useState<Selected | null | undefined>(undefined);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [released, setReleased] = useState(false);
  const had = useRef(false);

  useEffect(() => {
    const refresh = () => setVersion((v) => v + 1);
    const body = globals().jQuery?.(document.body);
    body?.on('updated_checkout', refresh);
    return () => body?.off('updated_checkout', refresh);
  }, []);

  useEffect(() => {
    if (!dates.data) return;
    setChosen(undefined);
    setReleased(had.current && dates.data.selected === null);
    had.current = dates.data.selected !== null;
  }, [dates.data]);

  const selected = chosen !== undefined ? chosen : (dates.data?.selected ?? null);

  useEffect(() => {
    if (!dates.data) return; // Until the first answer the fields keep what the server printed.
    if (dateField) dateField.value = selected?.date ?? '';
    if (windowField) windowField.value = selected?.window ?? '';
  }, [dates.data, selected?.date, selected?.window, dateField, windowField]);

  if (dates.data && !dates.data.needs_date) return null;

  const onSelect = (date: string, window: string) => {
    setBusy(true);
    setError(null);
    setReleased(false);
    postHold({ date, window })
      .then((response) => {
        had.current = response.selected !== null;
        setChosen(response.selected);
      })
      .catch((e: unknown) => setError(e instanceof ApiError ? e.message : __('That did not work. Please try again.', 'logicweft-bakery')))
      .finally(() => {
        setBusy(false);
        dates.reload();
      });
  };

  return (
    <UiPrefix value="lwbakery">
      <Picker
        data={dates.data}
        error={error ?? dates.error}
        info={released ? __('Your cart changed and the date you chose no longer fits. Please choose a date again.', 'logicweft-bakery') : null}
        selected={selected}
        busy={busy}
        locale={cfg.locale}
        weekStart={cfg.weekStart}
        onSelect={onSelect}
      />
    </UiPrefix>
  );
}
