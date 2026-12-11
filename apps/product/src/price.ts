/** How the shop writes money (data attributes printed by templates/product/options.php). */
export interface MoneyFormat {
  decimals: number;
  decimal: string;
  thousand: string;
  /** WooCommerce's price format: `%1$s` is the symbol, `%2$s` the amount. */
  format: string;
  symbol: string;
}

/**
 * A decimal string ("2.50") as a whole number of the currency's smallest unit (250), so prices add up without float
 * error. Anything that is not a number counts as 0.
 */
export function toMinor(amount: string | number, decimals: number): number {
  const text = typeof amount === 'number' ? amount.toFixed(Math.max(0, decimals)) : amount.trim();
  const m = /^(-)?(\d+)(?:\.(\d+))?$/.exec(text);
  if (!m) return 0;
  const places = Math.max(0, decimals);
  const fraction = (m[3] ?? '').padEnd(places + 1, '0');
  const whole = Number(m[2]) * 10 ** places + Number(fraction.slice(0, places) || '0');
  const rounded = whole + (Number(fraction.charAt(places)) >= 5 ? 1 : 0);
  return m[1] ? -rounded : rounded;
}

/** A whole number of the smallest unit as the shop writes money: separators, decimals and the symbol in its place. */
export function formatMoney(minor: number, money: MoneyFormat): string {
  const places = Math.max(0, money.decimals);
  const digits = String(Math.abs(Math.round(minor))).padStart(places + 1, '0');
  const whole = digits.slice(0, digits.length - places).replace(/\B(?=(\d{3})+(?!\d))/g, money.thousand);
  const amount = places > 0 ? `${whole}${money.decimal}${digits.slice(digits.length - places)}` : whole;
  const text = (money.format || '%1$s%2$s').replace('%1$s', money.symbol).replace('%2$s', amount);
  return minor < 0 ? `-${text}` : text;
}

/** Characters as the server counts them (code points, so an emoji is one). */
export function countCharacters(text: string): number {
  return Array.from(text).length;
}

/** Text cut to at most `max` characters, never through the middle of one. */
export function limitCharacters(text: string, max: number): string {
  const characters = Array.from(text);
  return characters.length > max ? characters.slice(0, max).join('') : text;
}
