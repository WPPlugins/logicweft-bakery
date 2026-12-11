/** Shapes of the admin routes (docs/rest.md "Admin" and "Shared shapes"). */
export type GroupKind = 'single' | 'multiple' | 'text';

export interface Option {
  id: number;
  name: string;
  /** A decimal string without trailing zeros (`"2.5"`). */
  price: string;
  is_default: boolean;
  sort_order: number;
  active: boolean;
}

export interface OptionGroup {
  id: number;
  /** For staff. */
  name: string;
  /** For customers. */
  label: string;
  kind: GroupKind;
  required: boolean;
  min_select: number;
  /** 0 = no maximum. */
  max_select: number;
  max_length: number;
  price: string;
  sort_order: number;
  active: boolean;
  version: number;
  options: Option[];
}

export interface Currency {
  code: string;
  symbol: string;
  decimals: number;
}

export interface OptionGroupsPayload {
  groups: OptionGroup[];
  currency: Currency;
}

export interface Closure {
  id: number;
  /** Store-local `Y-m-d`, both ends included. */
  starts_on: string;
  ends_on: string;
  reason: string;
  version: number;
}

export interface ClosuresPayload {
  closures: Closure[];
  timezone: string;
  today: string;
}

export interface SettingChoice {
  value: string;
  label: string;
}

export interface SettingField {
  key: string;
  type: string;
  tab: string;
  default?: unknown;
  label: string;
  help?: string;
  min?: number | null;
  max?: number | null;
  choices?: SettingChoice[];
}

export interface SettingsPayload {
  tabs: { id: string; label: string }[];
  fields: SettingField[];
  values: Record<string, unknown>;
  version: string;
}
