import { useCallback, useEffect, useRef, useState } from 'react';
import { ApiError, fetchDates } from './api';
import { __ } from './i18n';
import type { PublicDates } from './types';

export interface DatesState {
  /** null until the first answer; kept while a newer one loads, so the calendar does not blink. */
  data: PublicDates | null;
  error: string | null;
  reload: () => void;
}

/**
 * Loads `GET public/dates` for the visitor's cart: when `key` changes (the cart or its shipping method changed) and
 * when reload() is called. A null key loads nothing.
 */
export function useDates(key: string | null, fetcher: typeof fetchDates = fetchDates): DatesState {
  const [data, setData] = useState<PublicDates | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState(0);
  const latest = useRef(0);

  useEffect(() => {
    if (key === null) return;
    const call = ++latest.current;
    fetcher()
      .then((response) => {
        if (call !== latest.current) return;
        setData(response);
        setError(null);
      })
      .catch((e: unknown) => {
        if (call !== latest.current) return;
        setError(e instanceof ApiError ? e.message : __('Dates could not be loaded. Check your connection and try again.', 'logicweft-bakery'));
      });
  }, [key, version, fetcher]);

  const reload = useCallback(() => setVersion((v) => v + 1), []);
  return { data, error, reload };
}
