import { config } from './config';
import type { PublicDates, Selected } from './types';

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly status: number,
  ) {
    super(message);
  }
}

async function parse<T>(response: Response): Promise<T> {
  const body = (await response.json().catch(() => ({}))) as { code?: string; message?: string };
  if (!response.ok) {
    throw new ApiError(body.message ?? response.statusText, body.code ?? 'error', response.status);
  }
  return body as T;
}

function url(route: string): string {
  return `${config().rest}${route}`;
}

/**
 * WordPress's REST nonce. With the login cookie but without it, WordPress answers a REST request as a guest, so a
 * signed-in customer's public nonce would not verify.
 */
function restHeaders(): Record<string, string> {
  const { restNonce } = config();
  return restNonce ? { 'X-WP-Nonce': restNonce } : {};
}

/** `GET public/dates`: every date the cart can see, from today to the last day offered. */
export async function fetchDates(): Promise<PublicDates> {
  return parse<PublicDates>(await fetch(url('public/dates'), { credentials: 'same-origin', headers: restHeaders() }));
}

/** `POST public/hold`: `{ date, window }` takes or renews the cart's hold; an empty date clears it. */
export async function postHold(body: { date: string; window?: string }): Promise<{ selected: Selected | null }> {
  return parse<{ selected: Selected | null }>(
    await fetch(url('public/hold'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { ...restHeaders(), 'Content-Type': 'application/json', 'X-Lwbakery-Nonce': config().nonce },
      body: JSON.stringify(body),
    }),
  );
}
