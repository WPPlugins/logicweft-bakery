/// <reference lib="webworker" />
/**
 * Bakery's service worker: the core's Operator App worker (wc-ops-core ADR-001 §6) with Bakery's cache prefix.
 * Precaches the staff app, keeps one signed-in shell copy for the app's scope and serves it when the network
 * fails, so a Wi-Fi drop never blanks the screen. No REST snapshots: data stays live (a move to another date must
 * be checked against the day's limits), and queued status changes live in IndexedDB. WordPress's React scripts (the app does not bundle its
 * own) are kept cache-first by their versioned URL, so a cold start without Wi-Fi still runs. `self.__WB_MANIFEST` is written out here because
 * Workbox's injectManifest replaces only this literal text.
 */
import { createOperatorWorker } from '@logicweft/wc-ops-core-ui/sw';
import type { PrecacheEntry } from 'workbox-precaching';
import { registerRoute } from 'workbox-routing';
import { CacheFirst } from 'workbox-strategies';

/** WordPress's react, react-dom and react-jsx-runtime scripts. */
const WP_REACT = /\/wp-includes\/js\/dist\/vendor\/react(-dom|-jsx-runtime)?(\.min)?\.js$/;

declare const self: ServiceWorkerGlobalScope & { __WB_MANIFEST: Array<PrecacheEntry | string> };

createOperatorWorker(self, self.__WB_MANIFEST, {
  prefix: 'lwbakery',
  isSnapshot: () => false,
});

registerRoute(
  ({ url }) => WP_REACT.test(url.pathname),
  new CacheFirst({ cacheName: 'lwbakery-wp-react' }),
);
