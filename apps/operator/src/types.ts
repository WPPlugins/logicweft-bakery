/** Response shapes of `lwbakery/v1/ops/*` (docs/rest.md). */
export interface Money {
  amount: string;
  formatted: string;
  currency: string;
}

export type Method = 'pickup' | 'delivery';

export type Status = 'new' | 'in_progress' | 'ready' | 'collected' | 'delivered' | 'cancelled';

/** A time window: the stored form and the form people read. */
export interface Window {
  value: string;
  label: string;
}

export interface OrderItem {
  name: string;
  qty: number;
  made_to_order: boolean;
}

export interface OrderCard {
  id: number;
  number: string;
  status: Status;
  next: Status | null;
  method: Method;
  due_date: string;
  window: Window | null;
  customer: { name: string; phone: string };
  units: number;
  items: OrderItem[];
  total: Money;
  paid: boolean;
  wc_status: string;
  note: boolean;
  printed_at: string | null;
  conflict: boolean;
  version: number;
}

/** One answered option group of a line. `values` is plain text: print it as text, never as HTML. */
export interface LineOption {
  group_id: number;
  label: string;
  kind: 'single' | 'multiple' | 'text';
  values: string[];
  price: Money;
}

export interface OrderLine {
  id: number;
  product_id: number;
  variation_id: number;
  name: string;
  sku: string;
  qty: number;
  made_to_order: boolean;
  options: LineOption[];
  meta: { key: string; value: string }[];
}

export interface HistoryRow {
  at: string;
  user: string;
  from: string;
  to: string;
  reason: string;
}

export interface OrderDetail extends OrderCard {
  lines: OrderLine[];
  customer_note: string;
  email: string;
  address: { lines: string[] } | null;
  allowed: Status[];
  can_move: boolean;
  windows: Window[];
  history: HistoryRow[];
  panels: { id: string; title: string; data: unknown }[];
  edit_url: string | null;
}

export interface AlertItem {
  id: string;
  rule: string;
  severity: 'info' | 'warn' | 'danger';
  count: number;
  link: string;
  data: Record<string, unknown>;
}

export interface OptionTotal {
  group_id: number;
  label: string;
  kind: 'single' | 'multiple';
  values: { value: string; units: number }[];
}

export interface ProductTotal {
  product_id: number;
  name: string;
  units: number;
  limit: number;
  variations: { variation_id: number; name: string; units: number }[];
  options: OptionTotal[];
  texts: number;
}

export interface BakeListResponse {
  date: string;
  today: string;
  timezone: string;
  closed: boolean;
  totals: ProductTotal[];
  load: { units: number; limit: number };
  counts: Record<Exclude<Status, 'cancelled'>, number>;
  orders: OrderCard[];
  alerts: AlertItem[];
  printed_at: string | null;
}

export interface ChangeResponse {
  order: OrderCard;
  changed: boolean;
}

export interface Closure {
  id: number;
  starts_on: string;
  ends_on: string;
  reason: string;
  version: number;
}

export interface CalendarDay {
  date: string;
  closed: boolean;
  weekday_closed: boolean;
  closure: Closure | null;
  units: number;
  held: number;
  orders: number;
  limit: number;
  products: { product_id: number; name: string; units: number; limit: number }[];
}

export interface CalendarResponse {
  from: string;
  today: string;
  timezone: string;
  limit: number;
  days: CalendarDay[];
  closures: Closure[];
}
