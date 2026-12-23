import {
    bootPreviewRuntime,
    type PreviewRuntimeOptions,
} from './runtime/index';

function readScriptConfig(): PreviewRuntimeOptions {
    if (typeof document === 'undefined') {
        return {};
    }

    const script =
        (document.currentScript as HTMLScriptElement | null) ??
        document.querySelector<HTMLScriptElement>(
            'script[data-event-prefix], script[data-hash-prefix]',
        );

    return {
        eventPrefix: script?.dataset.eventPrefix || undefined,
        hashPrefix: script?.dataset.hashPrefix || undefined,
    };
}

function boot(): void {
    bootPreviewRuntime(readScriptConfig());
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
}
