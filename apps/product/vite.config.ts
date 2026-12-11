import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// Built into assets/product as one small module and its stylesheet; PHP finds both in .vite/manifest.json
// (Options\ProductPage through the core's Assets layer).
export default defineConfig({
  base: './',
  build: {
    outDir: fileURLToPath(new URL('../../assets/product', import.meta.url)),
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    rollupOptions: { input: fileURLToPath(new URL('./src/main.ts', import.meta.url)) },
  },
  test: { environment: 'jsdom' },
});
