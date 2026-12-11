import { countCharacters, formatMoney, limitCharacters, toMinor, type MoneyFormat } from './price';

type Choice = HTMLInputElement | HTMLOptionElement;

interface VariationForm {
  on(events: string, handler: (event: unknown, variation?: { display_price?: number }) => void): void;
}

/** What the chosen options add to one unit, in the currency's smallest unit. */
export function extras(root: HTMLElement, decimals: number): number {
  let sum = 0;
  root.querySelectorAll<HTMLInputElement>('input[type=radio]:checked, input[type=checkbox]:checked').forEach((input: Choice) => {
    sum += toMinor(input.dataset.amount ?? '0', decimals);
  });
  root.querySelectorAll<HTMLSelectElement>('select').forEach((select) => {
    sum += toMinor(select.selectedOptions[0]?.dataset.amount ?? '0', decimals);
  });
  root.querySelectorAll<HTMLInputElement>('input[type=text][data-amount]').forEach((input) => {
    if (input.value.trim() !== '') sum += toMinor(input.dataset.amount ?? '0', decimals);
  });
  return sum;
}

function moneyOf(root: HTMLElement): MoneyFormat {
  return {
    decimals: Number(root.dataset.decimals ?? '2') || 0,
    decimal: root.dataset.decimal ?? '.',
    thousand: root.dataset.thousand ?? ',',
    format: root.dataset.format ?? '%1$s%2$s',
    symbol: root.dataset.symbol ?? '',
  };
}

/**
 * Wires one block of option fields (`[data-lwbakery-options]`): the price with the chosen options, the limit of a
 * multiple-choice group, the character count of typed text and a fresh nonce for the form. The fields work without
 * any of it; the server checks every choice again.
 */
export function init(root: HTMLElement, fetcher: typeof fetch = fetch): void {
  const money = moneyOf(root);
  const total = root.querySelector<HTMLElement>('[data-lwbakery-total]');
  const totalValue = root.querySelector<HTMLElement>('[data-lwbakery-total-value]');
  const form = root.closest('form');
  // A simple product's price is known; a variable product's comes with the chosen variation.
  let base: number | null = root.dataset.base ? toMinor(root.dataset.base, money.decimals) : null;

  const showTotal = () => {
    if (!total || !totalValue) return;
    if (base === null) {
      total.hidden = true;
      return;
    }
    totalValue.textContent = formatMoney(base + extras(root, money.decimals), money);
    total.hidden = false;
  };

  // No more boxes than the group allows: the others wait until one is unticked.
  const limitBoxes = (group: HTMLElement) => {
    const max = Number(group.dataset.max ?? '0');
    if (!max) return;
    const boxes = [...group.querySelectorAll<HTMLInputElement>('input[type=checkbox]')];
    const full = boxes.filter((box) => box.checked).length >= max;
    boxes.forEach((box) => {
      box.disabled = full && !box.checked;
    });
  };

  // Typed text: count characters as the server does and stop at the limit.
  const countText = (input: HTMLInputElement) => {
    const max = Number(input.dataset.max ?? '0');
    if (max > 0 && countCharacters(input.value) > max) input.value = limitCharacters(input.value, max);
    const counter = input.closest('.lwbakery-options__group')?.querySelector<HTMLElement>('[data-lwbakery-count]');
    if (counter) counter.textContent = String(countCharacters(input.value));
  };

  root.querySelectorAll<HTMLElement>('fieldset[data-max]').forEach(limitBoxes);
  root.querySelectorAll<HTMLInputElement>('input[type=text][data-max]').forEach((input) => {
    // The browser's own limit counts an emoji as two; with the script the limit is in characters.
    const max = Number(input.dataset.max ?? '0');
    if (max > 0) input.maxLength = max * 2;
    countText(input);
  });

  const changed = (event: Event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.type === 'checkbox') {
      const group = target.closest<HTMLElement>('fieldset[data-max]');
      if (group) limitBoxes(group);
    }
    if (target instanceof HTMLInputElement && target.type === 'text') countText(target);
    showTotal();
  };
  root.addEventListener('change', changed);
  root.addEventListener('input', changed);

  // A page served from a cache carries the nonce of whoever it was built for. The first time the customer touches
  // the options, a fresh one replaces it.
  const nonceUrl = root.dataset.nonceUrl;
  const nonceField = root.querySelector<HTMLInputElement>('[data-lwbakery-nonce]');
  let asked = false;
  const refreshNonce = () => {
    if (asked || !nonceUrl || !nonceField) return;
    asked = true;
    fetcher(nonceUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : null))
      .then((data: unknown) => {
        const nonce = data && typeof data === 'object' ? (data as { nonce?: unknown }).nonce : null;
        if (typeof nonce === 'string' && nonce !== '') nonceField.value = nonce;
      })
      .catch(() => {
        // The nonce the page came with stays.
      });
  };
  (form ?? root).addEventListener('focusin', refreshNonce);
  (form ?? root).addEventListener('pointerdown', refreshNonce);
  (form ?? root).addEventListener('change', refreshNonce);

  // WooCommerce's variation form announces the chosen variation through jQuery events.
  const jq = (window as unknown as { jQuery?: (element: Element) => VariationForm }).jQuery;
  if (form && typeof jq === 'function' && form.classList.contains('variations_form')) {
    jq(form).on('found_variation', (_event, variation) => {
      base = typeof variation?.display_price === 'number' ? toMinor(variation.display_price, money.decimals) : null;
      showTotal();
    });
    jq(form).on('reset_data hide_variation', () => {
      base = null;
      showTotal();
    });
  }

  showTotal();
}
