import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [vue()],
    build: {
        emptyOutDir: false,
        lib: {
            entry: {
                index: fileURLToPath(
                    new URL('./src/index.ts', import.meta.url),
                ),
                plugins: fileURLToPath(
                    new URL('./src/plugins/index.ts', import.meta.url),
                ),
                editor: fileURLToPath(
                    new URL('./src/editor.ts', import.meta.url),
                ),
                'preview-runtime': fileURLToPath(
                    new URL('./src/preview-runtime.ts', import.meta.url),
                ),
            },
            formats: ['es'],
        },
        rollupOptions: {
            external: ['vue'],
        },
    },
});
