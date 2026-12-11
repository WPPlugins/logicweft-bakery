/** The WordPress and WooCommerce Blocks globals the block checkout provides (typed loosely: only what is used). */
export interface CartData {
  extensions?: Record<string, unknown>;
  items?: Array<{ key: string; quantity: number }>;
}

export interface ValidationError {
  message: string;
  hidden: boolean;
}

export interface WpGlobals {
  wp?: {
    data?: {
      useSelect: <T>(selector: (select: (store: string) => Record<string, (...args: unknown[]) => unknown>) => T, deps?: unknown[]) => T;
      dispatch: (store: string) => Record<string, (...args: unknown[]) => unknown>;
    };
    blocks?: {
      registerBlockType: (name: string, settings: Record<string, unknown>) => unknown;
      getBlockType: (name: string) => unknown;
    };
    blockEditor?: {
      useBlockProps: ((props?: Record<string, unknown>) => Record<string, unknown>) & { save: (props?: Record<string, unknown>) => Record<string, unknown> };
    };
  };
  wc?: {
    blocksCheckout?: {
      registerCheckoutBlock: (options: { metadata: Record<string, unknown>; component: unknown }) => void;
    };
    wcBlocksData?: { CART_STORE_KEY: string; VALIDATION_STORE_KEY: string };
  };
  jQuery?: (target: unknown) => { on: (event: string, handler: () => void) => void; off: (event: string, handler: () => void) => void };
}

export const globals = (): WpGlobals => window as unknown as WpGlobals;

export const BLOCK_NAME = 'lwbakery/date-picker';
