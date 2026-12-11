import { useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useAdmin } from './context';
import { ClosedDays } from './screens/ClosedDays';
import { OptionGroups } from './screens/OptionGroups';
import { Settings } from './screens/Settings';

export function App() {
  const { config } = useAdmin();
  const cx = useClasses();
  const screen = (() => {
    switch (config.screen) {
      case 'option-groups':
        return <OptionGroups />;
      case 'closed-days':
        return <ClosedDays />;
      case 'settings':
        return <Settings />;
      default:
        return null;
    }
  })();
  return <div className={cx('admin__screen')}>{screen}</div>;
}
