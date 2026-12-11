import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef, useState } from 'react';
import { ApiError, postHold } from './api';
import { config } from './config';
import { __ } from './i18n';
import { Picker } from './Picker';
import type { CartExtension, Selected } from './types';
import { useDates } from './useDates';
import { globals, type CartData, type ValidationError } from './wc';

const VALIDATION_ID = 'lwbakery-date';

interface Props {
  checkoutExtensionData?: { setExtensionData: (namespace: string, key: string, value: unknown) => void };
}

/**
 * The block checkout's picker. Whether the cart needs a date, and its method, come with the cart from the Store
 * API; the dates come from `GET public/dates`, again whenever the cart or its shipping method changes. The choice
 * goes to `POST public/hold` (the same cart session): a `cart/extensions` update would answer with the saved
 * address and overwrite what the customer is still typing. The date and time also travel with the checkout
 * request, so the order is placed with what the customer sees.
 */
export function BlockPicker({ checkoutExtensionData }: Props) {
  const g = globals();
  const data = g.wp?.data;
  const keys = g.wc?.wcBlocksData;
  const cfg = config();
  const cart = data && keys ? data.useSelect((select) => select(keys.CART_STORE_KEY).getCartData?.() as CartData, []) : undefined;
  const invalid = data && keys ? data.useSelect((select) => select(keys.VALIDATION_STORE_KEY).getValidationError?.(VALIDATION_ID) as ValidationError | undefined, []) : undefined;
  const ext = cart?.extensions?.[cfg.namespace] as CartExtension | undefined;
  const active = !!ext?.needs_date;
  // What the dates depend on: the method (its time windows) and what is in the cart (its demand and notice).
  const signature = active ? `${ext.method}|${(cart?.items ?? []).map((item) => `${item.key}:${item.quantity}`).join(',')}` : null;
  const dates = useDates(signature);
  const [chosen, setChosen] = useState<Selected | null | undefined>(undefined);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [released, setReleased] = useState(false);
  // WooCommerce passes a new object on every render: keep the latest without making it an effect dependency.
  const extension = useRef(checkoutExtensionData);
  extension.current = checkoutExtensionData;
  const had = useRef(false);

  // The server's answer is the truth once it arrives: a cart change may have re-taken the hold or given it back.
  useEffect(() => {
    if (!dates.data) return;
    setChosen(undefined);
    setReleased(had.current && dates.data.selected === null);
    had.current = dates.data.selected !== null;
  }, [dates.data]);

  const selected = active ? (chosen !== undefined ? chosen : (dates.data?.selected ?? null)) : null;
  const needsWindow = !!dates.data?.require_window && !!selected && selected.window === '';
  const delivery = (dates.data?.method ?? ext?.method) === 'delivery';

  useEffect(() => {
    if (!data || !keys) return;
    const validation = data.dispatch(keys.VALIDATION_STORE_KEY);
    if (active && (!selected || needsWindow)) {
      let message = delivery ? __('Choose a delivery date.', 'logicweft-bakery') : __('Choose a pickup date.', 'logicweft-bakery');
      if (selected) message = __('Choose a time.', 'logicweft-bakery');
      validation.setValidationErrors?.({ [VALIDATION_ID]: { message, hidden: true } });
    } else {
      validation.clearValidationError?.(VALIDATION_ID);
    }
  }, [active, selected, needsWindow, delivery, data, keys]);

  useEffect(() => {
    extension.current?.setExtensionData(cfg.namespace, 'date', selected?.date ?? '');
    extension.current?.setExtensionData(cfg.namespace, 'window', selected?.window ?? '');
  }, [selected?.date, selected?.window, cfg.namespace]);

  if (!active) return null;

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
      <div className="wc-block-components-checkout-step lwbakery-block-picker">
        <Picker
          data={dates.data}
          error={error ?? dates.error ?? (invalid && !invalid.hidden ? invalid.message : null)}
          info={released ? __('Your cart changed and the date you chose no longer fits. Please choose a date again.', 'logicweft-bakery') : null}
          selected={selected}
          busy={busy}
          locale={cfg.locale}
          weekStart={cfg.weekStart}
          onSelect={onSelect}
        />
      </div>
    </UiPrefix>
  );
}
