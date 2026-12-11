/** What PHP puts on the page (`window.LwbakeryAdmin`, Options\Admin\Screens::config). */
export type ScreenId = 'option-groups' | 'closed-days' | 'settings';

export interface AdminConfig {
  screen: ScreenId;
  restRoot: string;
  /** REST nonce (`wp_rest`), sent as X-WP-Nonce. */
  nonce: string;
  /** BCP 47 locale for dates (`determine_locale()`). */
  locale: string;
  /** 0 = Sunday … 6 = Saturday (WordPress `start_of_week`). */
  weekStart: number;
  /** Today in the store's time zone, `Y-m-d`. */
  today: string;
  timezone: string;
  /** Links to the other Bakery screens. */
  links: Record<ScreenId, string>;
  /** LogicWeft Dispatch runs on the same site, so both ask for a date at checkout. */
  dispatchActive: boolean;
  /** Every word the screens show, translated by PHP (AdminStrings). */
  labels: Record<string, string>;
}

declare global {
  interface Window {
    LwbakeryAdmin?: AdminConfig;
  }
}

export function readConfig(): AdminConfig | null {
  const config = window.LwbakeryAdmin;
  return config && typeof config.restRoot === 'string' ? config : null;
}

/** A translated word; the key itself when PHP sent none (a test keeps the two lists equal). */
export function makeT(labels: Record<string, string>) {
  return (key: string, ...args: (string | number)[]): string => {
    let i = 0;
    return (labels[key] ?? key).replace(/%(\d+\$)?[sd]/g, (match, pos?: string) => {
      const index = pos ? Number(pos.slice(0, -1)) - 1 : i++;
      const value = args[index];
      return value === undefined ? match : String(value);
    });
  };
}

export type T = ReturnType<typeof makeT>;
