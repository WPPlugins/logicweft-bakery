export type Method = 'pickup' | 'delivery';
export type DateState = 'open' | 'too_soon' | 'closed' | 'full';

/** docs/rest.md `DateCard`. */
export interface DateCard {
  date: string;
  state: DateState;
}

/** docs/rest.md `Window`. */
export interface TimeWindow {
  value: string;
  label: string;
}

/** docs/rest.md `Selected`: the cart's chosen date and its hold. */
export interface Selected {
  date: string;
  window: string;
  expires_at: string;
}

export interface Notice {
  minutes: number;
  product_id: number;
  product_name: string;
}

/** `GET public/dates` (docs/rest.md `PublicDates`). */
export interface PublicDates {
  timezone: string;
  today: string;
  needs_date: boolean;
  method: Method;
  notice: Notice | null;
  earliest: string | null;
  from: string;
  days: number;
  dates: DateCard[];
  windows: TimeWindow[];
  require_window: boolean;
  selected: Selected | null;
}

/** `window.LwbakeryCheckout` (Checkout\PickerAssets::config()). */
export interface CheckoutConfig {
  rest: string;
  nonce: string;
  /** `wp_rest` nonce, so a signed-in customer's request runs as them. */
  restNonce: string;
  namespace: string;
  timezone: string;
  locale: string;
  /** 0 = Sunday … 6 = Saturday (WordPress's "Week starts on"). */
  weekStart: number;
}

/** Store API cart extension data (Checkout\StoreApi::cart_data()). */
export interface CartExtension {
  needs_date: boolean;
  method: Method;
  selected: Selected | null;
  windows: TimeWindow[];
  require_window: boolean;
}
