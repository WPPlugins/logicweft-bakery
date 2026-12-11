/**
 * Pure helpers for the bake list, the order screen and the calendar: status words and tones, which changes a role
 * may make, replacing one order after a change, grouping orders by time window, spotting new orders for the sound,
 * and the load of a calendar day.
 */
import type { Tone } from '@logicweft/wc-ops-core-ui/components';
import { CAP, type Config } from './config';
import type { BakeListResponse, CalendarDay, OrderCard, OrderLine, Status } from './types';
import type { WordKey } from './words';

export const STATUS: Record<Status, [WordKey, Tone]> = {
  new: ['stNew', 'info'],
  in_progress: ['stInProgress', 'warn'],
  ready: ['stReady', 'success'],
  collected: ['stCollected', 'success-soft'],
  delivered: ['stDelivered', 'success-soft'],
  cancelled: ['stCancelled', 'outline'],
};

export const isFinal = (status: Status): boolean => status === 'collected' || status === 'delivered' || status === 'cancelled';

/** The capability a change to `to` needs, as the server's Bakelist\Transitions decides it. */
export function capabilityFor(to: Status): string {
  return to === 'collected' || to === 'delivered' ? CAP.handover : CAP.bake;
}

export function mayMove(config: Pick<Config, 'caps'>, to: Status): boolean {
  return config.caps.includes(capabilityFor(to));
}

/** The step back staff may take from a status (Domain\BakeStatus::previous()). */
export function previousOf(status: Status): Status | null {
  if (status === 'in_progress') return 'new';
  return status === 'ready' ? 'in_progress' : null;
}

/** A `tel:` link with only the characters a dialler reads. */
export function telUrl(phone: string): string | null {
  const digits = phone.replace(/[^0-9+*#]/g, '');
  return digits.length >= 3 ? `tel:${digits}` : null;
}

/** The bake list with one order replaced by its new card (after a change answered with it), counts kept in step. */
export function withCard(list: BakeListResponse, card: OrderCard): BakeListResponse {
  const orders = list.orders.map((order) => (order.id === card.id ? card : order));
  const counts = { new: 0, in_progress: 0, ready: 0, collected: 0, delivered: 0 };
  for (const order of orders) if (order.status !== 'cancelled') counts[order.status]++;
  return { ...list, orders, counts };
}

export interface WindowGroup {
  /** The stored window, or "" for orders without one. */
  value: string;
  label: string;
  orders: OrderCard[];
}

/** Orders under their time window, in the order the server sent them (no window first). */
export function groupByWindow(orders: OrderCard[]): WindowGroup[] {
  const groups: WindowGroup[] = [];
  for (const order of orders) {
    const value = order.window?.value ?? '';
    let group = groups.find((g) => g.value === value);
    if (!group) {
      group = { value, label: order.window?.label ?? '', orders: [] };
      groups.push(group);
    }
    group.orders.push(order);
  }
  return groups;
}

/** Ids of every order on the list. */
export function orderIds(list: BakeListResponse): Set<number> {
  return new Set(list.orders.map((order) => order.id));
}

/** Orders on the new list that the previous one did not have (none on the first load). */
export function newOrders(previous: Set<number> | null, next: BakeListResponse): number[] {
  if (previous === null) return [];
  return [...orderIds(next)].filter((id) => !previous.has(id));
}

/** Orders whose sheets are not marked printed. */
export function unprinted(list: BakeListResponse): OrderCard[] {
  return list.orders.filter((order) => order.printed_at === null && order.status !== 'cancelled');
}

/** The text a customer typed for a line (the message on the cake), in order. Plain text. */
export function messagesOf(line: Pick<OrderLine, 'options'>): { label: string; text: string }[] {
  return line.options.filter((o) => o.kind === 'text' && o.values[0]).map((o) => ({ label: o.label, text: o.values[0] as string }));
}

/** The chosen options of a line that are not typed text. */
export function choicesOf(line: Pick<OrderLine, 'options'>): { label: string; value: string }[] {
  return line.options.filter((o) => o.kind !== 'text' && o.values.length > 0).map((o) => ({ label: o.label, value: o.values.join(', ') }));
}

export type DayLoad = 'none' | 'open' | 'full' | 'over';

/** How full a calendar day is: against the bakery's limit and each product's own. Units in carts count as taken. */
export function dayLoad(day: CalendarDay): DayLoad {
  const levels: DayLoad[] = [];
  if (day.limit > 0) levels.push(day.units > day.limit ? 'over' : day.units + day.held >= day.limit ? 'full' : 'open');
  for (const product of day.products) levels.push(product.units > product.limit ? 'over' : product.units >= product.limit ? 'full' : 'open');
  if (levels.includes('over')) return 'over';
  if (levels.includes('full')) return 'full';
  return levels.length > 0 ? 'open' : 'none';
}

/** A short chime for new orders, made with Web Audio (no sound file, nothing fetched). */
export function chime(context?: AudioContext): void {
  try {
    const Ctx = (window as unknown as { AudioContext?: typeof AudioContext }).AudioContext ??
      (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    const ctx = context ?? (Ctx ? new Ctx() : null);
    if (!ctx) return;
    const now = ctx.currentTime;
    [880, 1320].forEach((freq, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, now + i * 0.18);
      gain.gain.exponentialRampToValueAtTime(0.25, now + i * 0.18 + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.18 + 0.3);
      osc.connect(gain).connect(ctx.destination);
      osc.start(now + i * 0.18);
      osc.stop(now + i * 0.18 + 0.32);
    });
  } catch {
    // Audio blocked until the user interacts; the list still shows the order.
  }
}

const SOUND_KEY = 'lwbakery-sound';

/** Whether this device plays the new-order sound (the bakery's setting, then this device's choice under More). */
export function soundOn(config: Pick<Config, 'sound'>, storage: Pick<Storage, 'getItem'> | null = safeStorage()): boolean {
  if (!config.sound) return false;
  try {
    return storage?.getItem(SOUND_KEY) !== 'off';
  } catch {
    return true;
  }
}

export function setSound(on: boolean, storage: Pick<Storage, 'setItem'> | null = safeStorage()): void {
  try {
    storage?.setItem(SOUND_KEY, on ? 'on' : 'off');
  } catch {
    // Private mode: the choice lasts for this visit.
  }
}

function safeStorage(): Storage | null {
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}
