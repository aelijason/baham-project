import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { readFileSync } from 'node:fs';

export default defineConfig({
    build: { rollupOptions: { preserveEntrySignatures: 'strict' } },
    plugins: [
        {
            name: 'local-mediapipe-wasm',
            generateBundle() {
                for (const name of ['vision_wasm_internal.js', 'vision_wasm_internal.wasm', 'vision_wasm_module_internal.js', 'vision_wasm_module_internal.wasm']) {
                    this.emitFile({ type: 'asset', fileName: `mediapipe/${name}`, source: readFileSync(`node_modules/@mediapipe/tasks-vision/wasm/${name}`) });
                }
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/verification/identity-capture.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        origin: process.env.BAHAM_VITE_ORIGIN || undefined,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
