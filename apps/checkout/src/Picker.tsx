import { Alert, Chip, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { addDays, addMonths, compareMonths, monthOf, weekdayOrder, weeks, weekday, type Month } from './calendar';
import { clock, dayLabel, monthLabel, noticeLabel, secondsUntil, weekdayNames } from './format';
import { __, sprintf } from './i18n';
import type { DateState, PublicDates, Selected } from './types';

export interface PickerProps {
  /** `GET public/dates`; null while the first answer loads. */
  data: PublicDates | null;
  error: string | null;
  /** Something the customer should know that is not an error, e.g. the cart changed and the date was given back. */
  info?: string | null;
  /** The cart's chosen date and its hold. */
  selected: Selected | null;
  busy: boolean;
  locale: string;
  /** 0 = Sunday … 6 = Saturday. */
  weekStart: number;
  onSelect: (date: string, window: string) => void;
  /** Clock for tests. */
  now?: () => number;
}

const COUNTDOWN_FROM = 5 * 60;

/** What a date's state means, said on the day itself and to screen readers. */
function stateLabel(state: DateState): string {
  switch (state) {
    case 'too_soon':
      return __('Too soon', 'logicweft-bakery');
    case 'closed':
      return __('Closed', 'logicweft-bakery');
    case 'full':
      return __('Full', 'logicweft-bakery');
    default:
      return __('Available', 'logicweft-bakery');
  }
}

/**
 * A month calendar from the earliest date. Every date the bakery offers is shown; one that is too soon, closed or
 * full is visibly unavailable and says why, never hidden. Arrow keys move day by day and week by week, Page Up and
 * Page Down month by month; Enter or Space chooses the day.
 */
export function Picker(props: PickerProps) {
  const { data, error, info, selected, busy, locale, weekStart, onSelect } = props;
  const now = props.now ?? Date.now;
  const cx = useClasses();
  const id = useId();
  const grid = useRef<HTMLTableElement | null>(null);
  const moveFocus = useRef(false);

  const states = useMemo(() => new Map((data?.dates ?? []).map((d) => [d.date, d.state] as const)), [data]);
  const first = data?.dates[0]?.date ?? null;
  const last = data?.dates[data.dates.length - 1]?.date ?? null;
  const start = selected?.date ?? data?.earliest ?? first;

  const [month, setMonth] = useState<Month | null>(start ? monthOf(start) : null);
  const [focused, setFocused] = useState<string | null>(start);
  useEffect(() => {
    // The first answer arrived, or the dates moved on (another day, another cart): start from the right month.
    if (start && (month === null || focused === null || !states.has(focused))) {
      setMonth(monthOf(start));
      setFocused(start);
    }
  }, [start, month, focused, states]);
  useEffect(() => {
    if (moveFocus.current && focused) {
      moveFocus.current = false;
      grid.current?.querySelector<HTMLButtonElement>(`[data-date="${focused}"]`)?.focus();
    }
  }, [focused, month]);

  // While a date is held the clock runs, so the countdown appears in the hold's last five minutes and then counts.
  const [, tick] = useState(0);
  const expires = selected?.expires_at ?? null;
  useEffect(() => {
    if (expires === null) return undefined;
    const timer = window.setInterval(() => tick((n) => n + 1), 1000);
    return () => window.clearInterval(timer);
  }, [expires]);
  const left = expires === null ? null : secondsUntil(expires, now());

  const delivery = data?.method === 'delivery';
  const title = delivery ? __('Delivery date', 'logicweft-bakery') : __('Pickup date', 'logicweft-bakery');
  const offered = (window: string) => (data?.windows.some((w) => w.value === window) ? window : '');

  const goTo = (day: string) => {
    if (!first || !last || day < first || day > last) return;
    moveFocus.current = true;
    setMonth(monthOf(day));
    setFocused(day);
  };

  const onKey = (event: KeyboardEvent<HTMLButtonElement>, day: string) => {
    const offset = (weekday(day) - weekStart + 7) % 7;
    const moves: Record<string, () => string> = {
      ArrowLeft: () => addDays(day, -1),
      ArrowRight: () => addDays(day, 1),
      ArrowUp: () => addDays(day, -7),
      ArrowDown: () => addDays(day, 7),
      Home: () => addDays(day, -offset),
      End: () => addDays(day, 6 - offset),
      PageUp: () => addDays(day, -28),
      PageDown: () => addDays(day, 28),
    };
    const move = moves[event.key];
    if (!move || !first || !last) return;
    event.preventDefault();
    const target = move();
    goTo(target < first ? first : target > last ? last : target);
  };

  const firstMonth = first ? monthOf(first) : null;
  const lastMonth = last ? monthOf(last) : null;
  const rows = month ? weeks(month, weekStart) : [];
  const tabStop = focused && month && compareMonths(monthOf(focused), month) === 0 ? focused : (rows.flat().find((d) => d !== null && states.has(d)) ?? null);

  return (
    <div className={`${cx('app')} lwbakery-picker`} role="group" aria-labelledby={`${id}-title`}>
      <h3 id={`${id}-title`} className={cx('heading')}>
        {title}
      </h3>

      {error && <Alert tone="danger" title={error} />}
      {info && !error && <Alert tone="info" title={info} />}

      {data === null && !error && <p className={cx('caption')}>{__('Loading dates…', 'logicweft-bakery')}</p>}

      {data !== null && data.earliest === null && (
        <Alert tone="warn" title={__('No date is available right now. Please try again later or contact us.', 'logicweft-bakery')} />
      )}

      {data !== null && data.earliest !== null && (
        <p className={`${cx('body')} lwbakery-picker__notice`}>
          {data.notice && data.notice.minutes > 0 && data.notice.product_name
            ? sprintf(
                // translators: 1: product name, 2: notice period such as "2 days", 3: date such as "Friday 18 December 2026".
                __('%1$s needs %2$s of notice. The earliest date is %3$s.', 'logicweft-bakery'),
                data.notice.product_name,
                noticeLabel(data.notice.minutes),
                dayLabel(data.earliest, locale),
              )
            : // translators: %s: date such as "Friday 18 December 2026".
              sprintf(__('The earliest date is %s.', 'logicweft-bakery'), dayLabel(data.earliest, locale))}
        </p>
      )}

      {data !== null && month && firstMonth && lastMonth && (
        <>
          <div className="lwbakery-picker__nav">
            <button
              type="button"
              className="lwbakery-picker__step"
              aria-label={__('Previous month', 'logicweft-bakery')}
              disabled={compareMonths(month, firstMonth) <= 0}
              onClick={() => setMonth(addMonths(month, -1))}
            >
              <span aria-hidden="true">‹</span>
            </button>
            <p id={`${id}-month`} className={`${cx('body-strong')} lwbakery-picker__month`} aria-live="polite">
              {monthLabel(month, locale)}
            </p>
            <button
              type="button"
              className="lwbakery-picker__step"
              aria-label={__('Next month', 'logicweft-bakery')}
              disabled={compareMonths(month, lastMonth) >= 0}
              onClick={() => setMonth(addMonths(month, 1))}
            >
              <span aria-hidden="true">›</span>
            </button>
          </div>

          <table ref={grid} className="lwbakery-picker__grid" role="grid" aria-labelledby={`${id}-month`}>
            <thead>
              <tr>
                {weekdayOrder(weekStart).map((w) => {
                  const names = weekdayNames(w, locale);
                  return (
                    <th key={w} scope="col" abbr={names.long}>
                      {names.short}
                    </th>
                  );
                })}
              </tr>
            </thead>
            <tbody>
              {rows.map((row, r) => (
                <tr key={r}>
                  {row.map((day, c) => {
                    const state = day ? states.get(day) : undefined;
                    if (!day || !state) {
                      // A day of another month, or one the bakery does not offer at all (before today, past the last date).
                      return (
                        <td key={day ?? `pad-${c}`} className="lwbakery-picker__cell is-outside" aria-hidden="true">
                          {day ? <span className="lwbakery-picker__num">{Number(day.slice(8))}</span> : null}
                        </td>
                      );
                    }
                    const open = state === 'open';
                    const isSelected = selected?.date === day;
                    return (
                      <td key={day} className={`lwbakery-picker__cell${open ? '' : ' has-why'}`} role="gridcell">
                        <button
                          type="button"
                          className={`lwbakery-picker__day is-${state}${isSelected ? ' is-selected' : ''}`}
                          data-date={day}
                          aria-pressed={isSelected}
                          aria-disabled={!open || busy ? true : undefined}
                          aria-label={`${dayLabel(day, locale)}, ${isSelected ? __('Chosen', 'logicweft-bakery') : stateLabel(state)}`}
                          tabIndex={day === tabStop ? 0 : -1}
                          onFocus={() => setFocused(day)}
                          onKeyDown={(event) => onKey(event, day)}
                          onClick={() => {
                            if (open && !busy) onSelect(day, offered(selected?.window ?? ''));
                          }}
                        >
                          <span className="lwbakery-picker__num">{Number(day.slice(8))}</span>
                        </button>
                        {/* The reason, printed on the day. The button's name already says it, so this copy is for the eye only. */}
                        {!open && (
                          <span className="lwbakery-picker__why" aria-hidden="true">
                            {stateLabel(state)}
                          </span>
                        )}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}

      {data !== null && selected && (
        <p className={`${cx('body')} lwbakery-picker__chosen`} role="status">
          {sprintf(
            // translators: %s: the chosen date such as "Friday 18 December 2026".
            delivery ? __('Delivery on %s.', 'logicweft-bakery') : __('Pickup on %s.', 'logicweft-bakery'),
            dayLabel(selected.date, locale),
          )}
        </p>
      )}

      {data !== null && data.require_window && (
        <fieldset className="lwbakery-picker__windows">
          <legend className={cx('label')}>{delivery ? __('Delivery time', 'logicweft-bakery') : __('Pickup time', 'logicweft-bakery')}</legend>
          {selected ? (
            <div className={cx('chip-row')}>
              {data.windows.map((w) => (
                <Chip
                  key={w.value}
                  selected={selected.window === w.value}
                  onClick={() => {
                    if (!busy) onSelect(selected.date, w.value);
                  }}
                >
                  {w.label}
                </Chip>
              ))}
            </div>
          ) : (
            <p className={cx('caption')}>{__('Choose a date first, then a time.', 'logicweft-bakery')}</p>
          )}
        </fieldset>
      )}

      {left !== null && left <= COUNTDOWN_FROM && (
        <p className={`${cx('caption')} lwbakery-picker__hold`} role="status">
          {left > 0
            ? // translators: %s: time left on the hold, e.g. 4:05.
              sprintf(__('We are holding this date for you for %s.', 'logicweft-bakery'), clock(left))
            : __('Your hold on this date has ended. Choose the date again to keep it.', 'logicweft-bakery')}
        </p>
      )}
    </div>
  );
}
