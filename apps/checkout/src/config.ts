import type { CheckoutConfig } from './types';

const fallback: CheckoutConfig = {
  rest: '/wp-json/lwbakery/v1/',
  nonce: '',
  restNonce: '',
  namespace: 'lwbakery',
  timezone: 'UTC',
  locale: 'en',
  weekStart: 1,
};

export function config(): CheckoutConfig {
  const fromPage = (window as unknown as { LwbakeryCheckout?: Partial<CheckoutConfig> }).LwbakeryCheckout;
  return { ...fallback, ...(fromPage ?? {}) };
}
