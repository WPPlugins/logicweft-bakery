/** Product page entry: wires every block of option fields PHP printed (templates/product/options.php). */
import './styles.css';
import { init } from './options';

function start(): void {
  document.querySelectorAll<HTMLElement>('[data-lwbakery-options]').forEach((root) => {
    if (root.dataset.lwbakeryReady) return;
    root.dataset.lwbakeryReady = '1';
    init(root);
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
