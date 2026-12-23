import { copyFileSync, existsSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';

const source = resolve('packages/vue/dist/preview-runtime.iife.js');

const targets = [
    resolve('packages/laravel-php/resources/dist/preview-runtime.iife.js'),
    resolve('packages/laravel-go/assets/preview-runtime.iife.js'),
    resolve('packages/laravel-rust/assets/preview-runtime.iife.js'),
];

if (!existsSync(source)) {
    console.error(`Missing built preview runtime at ${source}. Run "bun run build:vue" first.`);
    process.exit(1);
}

for (const target of targets) {
    mkdirSync(dirname(target), { recursive: true });
    copyFileSync(source, target);
    console.log(`Synced -> ${target}`);
}
