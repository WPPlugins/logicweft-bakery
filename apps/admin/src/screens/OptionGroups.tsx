import { Alert, Badge, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, Select, TextInput } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { Currency, GroupKind, OptionGroup, OptionGroupsPayload } from '../types';

export interface OptionDraft {
  /** 0 for an option that is not saved yet. */
  id: number;
  /** Stable key for the row while it is edited. */
  key: string;
  name: string;
  price: string;
  is_default: boolean;
  active: boolean;
}

export interface GroupDraft {
  id: number;
  version: number;
  name: string;
  label: string;
  kind: GroupKind;
  required: boolean;
  min_select: string;
  max_select: string;
  max_length: string;
  price: string;
  active: boolean;
  options: OptionDraft[];
}

let rowSeq = 0;
const rowKey = () => `row-${++rowSeq}`;

export function newOption(): OptionDraft {
  return { id: 0, key: rowKey(), name: '', price: '', is_default: false, active: true };
}

export function newGroup(): GroupDraft {
  return {
    id: 0,
    version: 0,
    name: '',
    label: '',
    kind: 'single',
    required: true,
    min_select: '0',
    max_select: '0',
    max_length: '40',
    price: '',
    active: true,
    options: [newOption()],
  };
}

export function draftOf(group: OptionGroup): GroupDraft {
  return {
    id: group.id,
    version: group.version,
    name: group.name,
    label: group.label,
    kind: group.kind,
    required: group.required,
    min_select: String(group.min_select),
    max_select: String(group.max_select),
    max_length: String(group.max_length || 40),
    price: group.price === '0' ? '' : group.price,
    active: group.active,
    options: group.options.map((o) => ({
      id: o.id,
      key: rowKey(),
      name: o.name,
      price: o.price === '0' ? '' : o.price,
      is_default: o.is_default,
      active: o.active,
    })),
  };
}

/** A whole number from a form field; what was typed when it is not one, so the server answers with the field's error. */
function whole(text: string): number | string {
  const trimmed = text.trim();
  return /^\d+$/.test(trimmed) ? Number(trimmed) : trimmed;
}

/**
 * What to send for a draft (docs/rest.md `OptionGroup`): only the fields its kind has, the options in the order shown.
 * A typed-text group sends an empty list, which removes the options a group had before it became one.
 */
export function groupBody(draft: GroupDraft): Record<string, unknown> {
  const body: Record<string, unknown> = {
    name: draft.name,
    label: draft.label,
    kind: draft.kind,
    active: draft.active,
  };
  if (draft.kind === 'text') {
    return { ...body, required: draft.required, max_length: whole(draft.max_length), price: draft.price.trim() || '0', options: [] };
  }
  const options = draft.options.map((o, position) => ({
    ...(o.id ? { id: o.id } : {}),
    name: o.name,
    price: o.price.trim() || '0',
    is_default: o.is_default,
    sort_order: position,
    active: o.active,
  }));
  if (draft.kind === 'multiple') {
    return { ...body, min_select: whole(draft.min_select), max_select: whole(draft.max_select), options };
  }
  return { ...body, required: draft.required, options };
}

/** A list with one item moved one place up or down; the same list when it cannot move. */
export function moved<I>(list: I[], index: number, by: -1 | 1): I[] {
  const to = index + by;
  if (index < 0 || index >= list.length || to < 0 || to >= list.length) return list;
  const next = [...list];
  const [item] = next.splice(index, 1);
  if (item === undefined) return list;
  next.splice(to, 0, item);
  return next;
}

/** The position changes that put groups in a new order: one `{ id, version, sort_order }` per group whose position differs. */
export function reorder(groups: OptionGroup[]): { id: number; version: number; sort_order: number }[] {
  return groups.flatMap((g, position) => (g.sort_order === position ? [] : [{ id: g.id, version: g.version, sort_order: position }]));
}

/** A price as the shop writes money; for display only. */
export function money(price: string, currency: Currency, locale: string): string {
  const amount = Number(price);
  if (!Number.isFinite(amount)) return price;
  try {
    return new Intl.NumberFormat(locale, { style: 'currency', currency: currency.code, minimumFractionDigits: currency.decimals }).format(amount);
  } catch {
    return `${currency.symbol}${amount.toFixed(currency.decimals)}`;
  }
}

/** Option groups: the reusable sets of choices a product page asks for. */
export function OptionGroups() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<OptionGroupsPayload>('admin/option-groups'), 'option-groups');
  const [draft, setDraft] = useState<GroupDraft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<{ text: string; tone: 'info' | 'danger' } | null>(null);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const { groups, currency } = load.data;

  const kindLabel = (kind: GroupKind) => (kind === 'single' ? t('kindSingle') : kind === 'multiple' ? t('kindMultiple') : t('kindText'));

  const summary = (group: OptionGroup): string => {
    if (group.kind === 'text') {
      const words = t('upToCharacters', group.max_length);
      return group.price === '0' ? words : `${words} · ${t('adds', money(group.price, currency, config.locale))}`;
    }
    const names = group.options.filter((o) => o.active).map((o) => o.name);
    const shown = names.slice(0, 4).join(', ');
    return names.length > 4 ? t('andMore', shown, names.length - 4) : shown || t('noOptionsOnOffer');
  };

  const open = (group: OptionGroup | null) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    setNotice(null);
    setDraft(group ? draftOf(group) : newGroup());
  };

  const save = async () => {
    if (!draft) return;
    setBusy(true);
    try {
      if (draft.id) {
        await api.send('PUT', `admin/option-groups/${draft.id}`, { ...groupBody(draft), version: draft.version });
      } else {
        await api.send('POST', 'admin/option-groups', groupBody(draft));
      }
      setDraft(null);
      setNotice({ text: t('groupSaved'), tone: 'info' });
      load.reload();
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      setErrors(e instanceof ApiError ? e.fields : {});
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  /** A change to a listed group that is not made in the form: its position, on or off, or its removal. */
  const act = async (work: () => Promise<unknown>, done: string) => {
    setBusy(true);
    try {
      await work();
      setNotice({ text: done, tone: 'info' });
    } catch (e) {
      setNotice({ text: errorText(e, t), tone: 'danger' });
    } finally {
      setBusy(false);
      load.reload();
    }
  };

  const move = (index: number, by: -1 | 1) =>
    act(async () => {
      for (const change of reorder(moved(groups, index, by))) {
        await api.send('PUT', `admin/option-groups/${change.id}`, { sort_order: change.sort_order, version: change.version });
      }
    }, t('orderSaved'));

  const toggle = (group: OptionGroup) =>
    act(
      () => api.send('PUT', `admin/option-groups/${group.id}`, { active: !group.active, version: group.version }),
      group.active ? t('groupDeactivated') : t('groupActivated'),
    );

  const remove = (group: OptionGroup) => {
    if (!window.confirm(t('confirmDeleteGroup', group.name))) return;
    void act(() => api.send('DELETE', `admin/option-groups/${group.id}`, { version: group.version }), t('groupDeleted'));
  };

  const set = (patch: Partial<GroupDraft>) => setDraft((d) => (d ? { ...d, ...patch } : d));
  const setOption = (key: string, patch: Partial<OptionDraft>) =>
    setDraft((d) => (d ? { ...d, options: d.options.map((o) => (o.key === key ? { ...o, ...patch } : o)) } : d));

  const optionsError = errors.options === 'required' ? t('optionsRequired') : errors.options === 'conflict' ? t('optionsConflict') : fieldError(errors, 'options', t);

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('groupsIntro')}</p>
      <div className={cx('admin__toolbar')}>
        <Button onClick={() => open(null)}>{t('addGroup')}</Button>
      </div>
      {notice && <Alert tone={notice.tone} title={notice.text} />}
      {groups.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noGroups')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('name')}</th>
              <th scope="col">{t('kind')}</th>
              <th scope="col">{t('asks')}</th>
              <th scope="col">{t('status')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {groups.map((group, index) => (
              <tr key={group.id}>
                <th scope="row">
                  {group.name}
                  {group.label !== group.name && <span className={cx('admin__sub')}>{t('shownAs', group.label)}</span>}
                </th>
                <td>
                  {kindLabel(group.kind)}
                  {group.required && <span className={cx('admin__sub')}>{t('required')}</span>}
                </td>
                <td>{summary(group)}</td>
                <td>{group.active ? <Badge tone="success-soft">{t('active')}</Badge> : <Badge>{t('inactive')}</Badge>}</td>
                <td>
                  <span className={cx('admin__actions')}>
                    <Button variant="secondary" size="sm" onClick={() => open(group)} aria-label={t('editNamed', group.name)}>
                      {t('edit')}
                    </Button>
                    <Button variant="ghost" size="sm" disabled={busy || index === 0} onClick={() => void move(index, -1)} aria-label={t('moveUpNamed', group.name)}>
                      {t('moveUp')}
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      disabled={busy || index === groups.length - 1}
                      onClick={() => void move(index, 1)}
                      aria-label={t('moveDownNamed', group.name)}
                    >
                      {t('moveDown')}
                    </Button>
                    <Button variant="ghost" size="sm" disabled={busy} onClick={() => void toggle(group)}>
                      {group.active ? t('deactivate') : t('activate')}
                    </Button>
                    <Button variant="danger" size="sm" disabled={busy} onClick={() => remove(group)} aria-label={t('deleteNamed', group.name)}>
                      {t('delete')}
                    </Button>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {draft && (
        <Panel title={draft.id ? t('editGroup') : t('addGroup')} onClose={() => setDraft(null)}>
          <form
            className={cx('admin__form', 'admin__form--wide')}
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <SaveError
              message={message}
              conflict={conflict}
              onReload={() => {
                setDraft(null);
                load.reload();
              }}
            />
            <TextInput label={t('name')} value={draft.name} onChange={(v) => set({ name: v })} hint={t('nameHint')} error={fieldError(errors, 'name', t)} required />
            <TextInput label={t('label')} value={draft.label} onChange={(v) => set({ label: v })} hint={t('labelHint')} error={fieldError(errors, 'label', t)} />
            <Select
              label={t('kind')}
              value={draft.kind}
              onChange={(v) => set({ kind: v as GroupKind })}
              hint={fieldError(errors, 'kind', t) || undefined}
              options={[
                { value: 'single', label: t('kindSingle') },
                { value: 'multiple', label: t('kindMultiple') },
                { value: 'text', label: t('kindText') },
              ]}
            />
            {draft.kind !== 'multiple' && <Check label={t('requiredAnswer')} checked={draft.required} onChange={(v) => set({ required: v })} />}
            {draft.kind === 'multiple' && (
              <div className={cx('admin__row')}>
                <TextInput
                  label={t('minSelect')}
                  type="number"
                  min={0}
                  max={100}
                  value={draft.min_select}
                  onChange={(v) => set({ min_select: v })}
                  hint={t('minSelectHint')}
                  error={fieldError(errors, 'min_select', t)}
                />
                <TextInput
                  label={t('maxSelect')}
                  type="number"
                  min={0}
                  max={100}
                  value={draft.max_select}
                  onChange={(v) => set({ max_select: v })}
                  hint={t('maxSelectHint')}
                  error={errors.max_select === 'conflict' ? t('maxBelowMin') : fieldError(errors, 'max_select', t)}
                />
              </div>
            )}
            {draft.kind === 'text' && (
              <div className={cx('admin__row')}>
                <TextInput
                  label={t('maxLength')}
                  type="number"
                  min={1}
                  max={500}
                  value={draft.max_length}
                  onChange={(v) => set({ max_length: v })}
                  hint={t('maxLengthHint')}
                  error={fieldError(errors, 'max_length', t)}
                />
                <TextInput
                  label={t('priceIn', currency.symbol)}
                  inputMode="decimal"
                  value={draft.price}
                  onChange={(v) => set({ price: v })}
                  hint={t('textPriceHint')}
                  error={fieldError(errors, 'price', t)}
                />
              </div>
            )}
            {draft.kind !== 'text' && (
              <fieldset className={cx('admin__fieldset', 'admin__options')}>
                <legend className={cx('admin__legend')}>{t('options')}</legend>
                {optionsError && (
                  <p className={cx('field__error')} role="alert">
                    {optionsError}
                  </p>
                )}
                {draft.options.map((option, position) => (
                  <div key={option.key} className={cx('admin__option')} role="group" aria-label={t('optionNumber', position + 1)}>
                    <TextInput
                      label={t('optionName')}
                      value={option.name}
                      onChange={(v) => setOption(option.key, { name: v })}
                      error={fieldError(errors, `options.${position}.name`, t)}
                      required
                    />
                    <TextInput
                      label={t('priceIn', currency.symbol)}
                      inputMode="decimal"
                      value={option.price}
                      onChange={(v) => setOption(option.key, { price: v })}
                      error={fieldError(errors, `options.${position}.price`, t)}
                    />
                    <Check label={t('chosenAtFirst')} checked={option.is_default} onChange={(v) => setOption(option.key, { is_default: v })} />
                    <Check label={t('onOffer')} checked={option.active} onChange={(v) => setOption(option.key, { active: v })} />
                    <span className={cx('admin__actions')}>
                      <Button variant="ghost" size="sm" disabled={position === 0} onClick={() => set({ options: moved(draft.options, position, -1) })}>
                        {t('moveUp')}
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        disabled={position === draft.options.length - 1}
                        onClick={() => set({ options: moved(draft.options, position, 1) })}
                      >
                        {t('moveDown')}
                      </Button>
                      <Button variant="ghost" size="sm" onClick={() => set({ options: draft.options.filter((o) => o.key !== option.key) })}>
                        {t('removeOption')}
                      </Button>
                    </span>
                  </div>
                ))}
                <div>
                  <Button variant="secondary" size="sm" disabled={draft.options.length >= 100} onClick={() => set({ options: [...draft.options, newOption()] })}>
                    {t('addOption')}
                  </Button>
                </div>
              </fieldset>
            )}
            <Check label={t('groupOn')} checked={draft.active} onChange={(v) => set({ active: v })} hint={t('groupOnHint')} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveGroup')}
              </Button>
              <Button variant="ghost" onClick={() => setDraft(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
    </div>
  );
}
