import '@lwbakery/ui/tokens.css';
import '@lwbakery/ui/components.css';
import './styles.css';
import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import { BlockPicker } from './BlockPicker';
import { ClassicPicker } from './ClassicPicker';
import { __ } from './i18n';
import { BLOCK_NAME, globals } from './wc';

const g = globals();

// Block checkout (frontend): an inner block of the Checkout block's fields.
g.wc?.blocksCheckout?.registerCheckoutBlock({
  metadata: { name: BLOCK_NAME, parent: ['woocommerce/checkout-fields-block'] },
  component: BlockPicker,
});

// Block editor: a placeholder the owner can move inside the checkout fields.
if (g.wp?.blocks && g.wp.blockEditor && !g.wp.blocks.getBlockType(BLOCK_NAME)) {
  const editor = g.wp.blockEditor;
  g.wp.blocks.registerBlockType(BLOCK_NAME, {
    apiVersion: 3,
    title: __('Pickup or delivery date', 'logicweft-bakery'),
    description: __('Lets customers choose the date their made-to-order products are due.', 'logicweft-bakery'),
    category: 'woocommerce',
    icon: 'calendar-alt',
    parent: ['woocommerce/checkout-fields-block'],
    supports: { html: false, multiple: false, reusable: false },
    attributes: { lock: { type: 'object', default: { remove: true, move: false } } },
    edit: () =>
      createElement(
        'div',
        editor.useBlockProps({ className: 'lwbakery-block-placeholder' }),
        __('Customers choose a pickup or delivery date here when their cart has a made-to-order product.', 'logicweft-bakery'),
      ),
    save: () => createElement('div', { ...editor.useBlockProps.save(), 'data-block-name': BLOCK_NAME }),
  });
}

// Classic checkout.
function mountClassic(): void {
  document.querySelectorAll<HTMLElement>('[data-lwbakery-mount="classic"]').forEach((mount) => {
    if (mount.dataset.mounted) return;
    mount.dataset.mounted = '1';
    const form = mount.closest('form') ?? document;
    createRoot(mount).render(
      createElement(ClassicPicker, {
        dateField: form.querySelector<HTMLInputElement>('input[name="lwbakery_date"]'),
        windowField: form.querySelector<HTMLInputElement>('input[name="lwbakery_window"]'),
      }),
    );
  });
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mountClassic);
} else {
  mountClassic();
}
