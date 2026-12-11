import { canOpen, fromServer, type ServerScreen } from '@logicweft/wc-ops-core-ui';
import { Alert, Badge, UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { lazy, Suspense, useCallback, useEffect, useMemo, useState, type ComponentType } from 'react';
import { AppContext, useOnline, usePendingCount, useRegistry, type AppContextValue } from './context';
import { can, CAP, routeOf, t, type Config } from './config';
import { startLive } from './live';
import type { OpsQueue } from './offline/queue';
import type { OpsRoute, Registry } from './registry';
import { BakeList } from './screens/BakeList';
import { Boundary } from './ui/Boundary';
import { NoticeProvider, useNotice } from './ui/notice';

// The bake list loads with the app; every other screen is its own chunk, so the first load stays small.
const Order = lazy(() => import('./screens/Order'));
const Calendar = lazy(() => import('./screens/Calendar'));
const More = lazy(() => import('./screens/More'));

export interface ScreenProps {
  /** The route after the screen's own segment, e.g. "41" for /order/41. */
  param: string;
}

const SCREENS: Record<string, ComponentType<ScreenProps>> = {
  'bake-list': BakeList,
  calendar: Calendar,
  more: More,
};

/** The screen and parameter of a route: `/order/41` → ['order', '41']. */
export function parseRoute(route: string): [string, string] {
  const [, first = '', ...rest] = route.split('/');
  return [first, rest.join('/').split('?')[0] ?? ''];
}

export interface AppProps {
  config: Config;
  queue: OpsQueue;
  registry: Registry;
  /** Off in tests. */
  live?: boolean;
}

/**
 * The shell: the server's screens (already filtered by capability) as tabs, plus More; the current route's screen;
 * "no permission" for a route the user cannot open, never a redirect (core ADR-001 §4). Shows the offline banner
 * and the pending-sync badge, and replays queued changes when the connection returns.
 */
export function App({ config, queue, registry, live = true }: AppProps) {
  return (
    <UiPrefix value="lwbakery">
      <div className="lwbakery-shell lwbakery-app">
        <NoticeProvider>
          <Shell config={config} queue={queue} registry={registry} live={live} />
        </NoticeProvider>
      </div>
    </UiPrefix>
  );
}

function Shell({ config, queue, registry, live: liveOn }: Required<AppProps>) {
  const [route, setRoute] = useState(() => routeOf(window.location.pathname, config.appPath));
  const [live, setLive] = useState(0);
  const online = useOnline();
  const pending = usePendingCount(queue);
  const notify = useNotice();
  const moduleRoutes = useRegistry<OpsRoute>(registry, (r) => r.routes());
  const { bar, more } = fromServer(config.screens);

  useEffect(() => {
    const onPop = () => setRoute(routeOf(window.location.pathname, config.appPath));
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, [config.appPath]);

  useEffect(() => {
    if (!liveOn) return;
    const poller = startLive({ config, onEvents: () => setLive((n) => n + 1) });
    const onVisible = () => document.visibilityState === 'visible' && poller.poke();
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      poller.stop();
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, [config, liveOn]);

  // Replay queued changes on start, when the connection returns, and every 30 s while some wait.
  const sync = useCallback(async () => {
    if (!navigator.onLine || queue.size() === 0) return;
    const result = await queue.sync();
    if (result.sent > 0) notify(t(config, 'synced', result.sent), 'success');
    if (result.dropped.length > 0) notify(t(config, 'syncDropped', result.dropped.length), 'warn');
    if (result.sent > 0 || result.dropped.length > 0) setLive((n) => n + 1);
  }, [config, notify, queue]);
  useEffect(() => {
    void queue.refresh().then(sync);
    window.addEventListener('online', sync);
    const timer = setInterval(() => void sync(), 30_000);
    return () => {
      window.removeEventListener('online', sync);
      clearInterval(timer);
    };
  }, [queue, sync]);

  const go = useCallback(
    (path: string) => {
      window.history.pushState(null, '', config.appPath + path.replace(/^\//, ''));
      setRoute(path.startsWith('/') ? path.split('?')[0] ?? path : `/${path}`);
      window.scrollTo(0, 0);
    },
    [config.appPath],
  );

  const context: AppContextValue = useMemo(() => ({ config, queue, registry, live, online, go }), [config, queue, registry, live, online, go]);

  const first = bar[0] ?? more[0];
  const [segment, param] = parseRoute(route === '/' && first ? first.path : route);
  const screen = config.screens.find((s) => s.path === `/${segment}`);
  const extra = segment === 'x' ? moduleRoutes.find((r) => r.path === `/${param}`) : undefined;
  const canOrder = can(config, CAP.viewOrders);

  let body;
  if (segment === 'order' && canOrder) {
    body = <Order param={param} />;
  } else if (extra && can(config, extra.capability)) {
    const Extra = extra.component;
    body = (
      <Boundary>
        <Extra go={go} />
      </Boundary>
    );
  } else if (screen && canOpen(screen, config.caps) && SCREENS[screen.id]) {
    const Screen = SCREENS[screen.id] as ComponentType<ScreenProps>;
    body = <Screen param={param} />;
  } else {
    body = <Alert tone="warn" title={t(config, 'noPermission')} description={t(config, 'noPermissionText')} />;
  }

  const moreScreen = more.find((s) => s.id === 'more');
  const tabs: ServerScreen[] = [...bar, ...(moreScreen ? [moreScreen] : [])];
  const activeTab = segment === 'order' ? 'bake-list' : screen && screen.slot === 'bar' ? screen.id : 'more';

  return (
    <AppContext.Provider value={context}>
      <div className="lwbakery-op">
        {(!online || pending > 0) && (
          <div className="lwbakery-op-status" role="status">
            {!online && <Badge tone="warn-filled">{t(config, 'offline')}</Badge>}
            {pending > 0 && <Badge tone="warn">{t(config, 'pendingSync', pending)}</Badge>}
            {!online && <span className="lwbakery-small">{t(config, 'offlineBanner')}</span>}
          </div>
        )}
        <main className="lwbakery-op-main">
          <Suspense fallback={<p className="lwbakery-op-loading lwbakery-muted">{t(config, 'loading')}</p>}>{body}</Suspense>
        </main>
        {tabs.length > 0 && (
          <nav className="lwbakery-op-tabs" aria-label={t(config, 'screens')}>
            {tabs.map((tab) => (
              <a
                key={tab.id}
                href={config.appPath + tab.path.slice(1)}
                className="lwbakery-op-tab"
                aria-current={tab.id === activeTab ? 'page' : undefined}
                onClick={(event) => {
                  event.preventDefault();
                  go(tab.path);
                }}
              >
                {tab.label}
              </a>
            ))}
          </nav>
        )}
      </div>
    </AppContext.Provider>
  );
}
