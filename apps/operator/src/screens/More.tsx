import { forgetOfflineData, workerNames } from '@logicweft/wc-ops-core-ui';
import { Alert, Button, SegmentedControl } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { setSound, soundOn } from '../bakelist';
import { can, t } from '../config';
import { useApp, usePendingCount, useRegistry } from '../context';
import type { OpsRoute } from '../registry';

/**
 * More: registered routes, shortcuts into wp-admin for those who may use them, this device's new-order sound, and
 * sign out (which deletes anything still queued on this device).
 */
export default function More(_props: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const pending = usePendingCount(queue);
  const routes = useRegistry<OpsRoute>(registry, (r) => r.routes()).filter((r) => can(config, r.capability));
  const screens = config.screens.filter((s) => s.slot === 'more' && s.id !== 'more');
  const [sound, setSoundState] = useState(() => soundOn(config));

  const signOut = async () => {
    await forgetOfflineData({ names: workerNames('lwbakery'), container: navigator.serviceWorker, caches: globalThis.caches, stores: [queue] });
    window.location.href = config.logoutUrl;
  };

  return (
    <section className="lwbakery-op-screen" aria-labelledby="lwbakery-more-title">
      <header className="lwbakery-op-head">
        <h1 id="lwbakery-more-title" className="lwbakery-title">{t(config, 'moreTitle')}</h1>
        <p className="lwbakery-muted">{t(config, 'signedInAs', `${config.user.name} · ${config.user.role}`)}</p>
      </header>
      {(screens.length > 0 || routes.length > 0) && (
        <ul className="lwbakery-op-list" aria-label={t(config, 'extras')}>
          {screens.map((s) => (
            <li key={s.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(s.path)}>{s.label}</Button>
            </li>
          ))}
          {routes.map((r) => (
            <li key={r.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(`/x${r.path}`)}>{r.title}</Button>
            </li>
          ))}
        </ul>
      )}
      {(config.adminUrl || config.ordersUrl) && (
        <ul className="lwbakery-op-list">
          {config.adminUrl && (
            <li>
              <a className="lwbakery-btn lwbakery-btn--secondary lwbakery-btn--staff lwbakery-btn--block" href={config.adminUrl}>
                <span>{t(config, 'bakeryAdmin')}</span>
              </a>
            </li>
          )}
          {config.ordersUrl && (
            <li>
              <a className="lwbakery-btn lwbakery-btn--secondary lwbakery-btn--staff lwbakery-btn--block" href={config.ordersUrl}>
                <span>{t(config, 'ordersAdmin')}</span>
              </a>
            </li>
          )}
        </ul>
      )}
      {config.sound && (
        <div className="lwbakery-op-stack">
          <span className="lwbakery-label">{t(config, 'newOrderSound')}</span>
          <SegmentedControl
            label={t(config, 'newOrderSound')}
            items={[
              { id: 'on', label: t(config, 'soundOn') },
              { id: 'off', label: t(config, 'soundOff') },
            ]}
            value={sound ? 'on' : 'off'}
            onChange={(id) => {
              setSoundState(id === 'on');
              setSound(id === 'on');
            }}
          />
        </div>
      )}
      {pending > 0 && <Alert tone="warn" title={t(config, 'signOutPending', pending)} />}
      <Button variant="danger" size="staff" block onClick={() => void signOut()}>{t(config, 'signOut')}</Button>
      <p className="lwbakery-small lwbakery-muted">{t(config, 'version', config.version)}</p>
    </section>
  );
}
