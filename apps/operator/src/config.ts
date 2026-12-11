import type { ServerScreen } from '@logicweft/wc-ops-core-ui';
import { WORDS, type WordKey } from './words';

/** `LWBAKERY_OPERATOR`, printed by the shell (core keys plus LogicWeft\Bakery\Operator\App::config()). */
export interface Config {
  siteUrl: string;
  restRoot: string;
  nonce: string;
  appPath: string;
  appUrl: string;
  swUrl: string | null;
  version: string;
  screens: ServerScreen[];
  user: { id: number; name: string; role: string };
  caps: string[];
  logoutUrl: string;
  /** The plugin's pages in wp-admin, for users who manage something there. */
  adminUrl: string | null;
  /** WooCommerce's orders list, for users who can edit orders. */
  ordersUrl: string | null;
  printUrl: string;
  printAction: string;
  printNonce: string;
  locale: string;
  timezone: string;
  today: string;
  /** First day of the week as the site sets it: 0 = Sunday … 6 = Saturday. */
  weekStartsOn: number;
  currency: string;
  sound: boolean;
  pollMs: number;
  registryGlobal: string;
  /** Words, translated on the server in the user's locale. */
  strings: Partial<Record<WordKey, string>>;
}

export const CAP = {
  manageSettings: 'lwbakery_manage_settings',
  manageOptions: 'lwbakery_manage_options',
  manageCalendar: 'lwbakery_manage_calendar',
  viewOrders: 'lwbakery_view_orders',
  bake: 'lwbakery_bake',
  handover: 'lwbakery_handover',
  moveOrders: 'lwbakery_move_orders',
} as const;

export function readConfig(host: object = window): Config {
  const config = (host as { LWBAKERY_OPERATOR?: Config }).LWBAKERY_OPERATOR;
  if (!config) throw new Error('LWBAKERY_OPERATOR is missing.');
  return config;
}

export function can(config: Pick<Config, 'caps'>, cap: string): boolean {
  return config.caps.includes(cap);
}

/** A translated word (the English default when the server sent none), with %s / %d / %1$s replaced in order. */
export function t(config: Pick<Config, 'strings'>, key: WordKey, ...args: (string | number)[]): string {
  return format(config.strings[key] ?? WORDS[key], args);
}

export function format(template: string, args: readonly (string | number)[]): string {
  let next = 0;
  return template.replace(/%(?:(\d+)\$)?([sd])/g, (_match, position: string | undefined) => {
    const index = position ? Number(position) - 1 : next++;
    return String(args[index] ?? '');
  });
}

/** The app route of a URL path: `/bakery-app/order/41` → `/order/41`; the app root → `/`. */
export function routeOf(pathname: string, appPath: string): string {
  if (!pathname.startsWith(appPath)) return '/';
  const rest = pathname.slice(appPath.length).replace(/\/+$/, '');
  return `/${rest}`;
}

/** The print view's URL (Printing\PrintPage on admin-post.php). */
export function printUrl(config: Pick<Config, 'printUrl' | 'printAction' | 'printNonce'>, params: Record<string, string>): string {
  const url = new URL(config.printUrl, window.location.href);
  url.searchParams.set('action', config.printAction);
  url.searchParams.set('_wpnonce', config.printNonce);
  for (const [key, value] of Object.entries(params)) if (value !== '') url.searchParams.set(key, value);
  return url.toString();
}
