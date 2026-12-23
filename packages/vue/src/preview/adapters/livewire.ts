import type { MorphAdapter } from '../runtime/morph';

interface LivewireComponentHook {
    mergeNewSnapshot: (
        snapshot: string | null,
        effects: Record<string, unknown>,
    ) => void;
    processEffects: (effects: Record<string, unknown>) => void;
}

/**
 * Optional morph adapter for Laravel Livewire components rendered inside Liquid
 * preview iframes.
 */
export function livewireMorphAdapter(): MorphAdapter {
    let shouldIgnoreLivewireError = false;

    if (typeof window !== 'undefined') {
        window.addEventListener('error', (event) => {
            if (!shouldIgnoreLivewireError) {
                return;
            }

            if (
                event.message ===
                'Uncaught Could not find Livewire component in DOM tree'
            ) {
                event.preventDefault();
            }
        });
    }

    return {
        name: 'livewire',
        beforeUpdate(fromEl, toEl) {
            if (
                !(fromEl instanceof HTMLElement) ||
                !fromEl.hasAttribute('wire:id') ||
                !toEl.hasAttribute('wire:id')
            ) {
                return true;
            }

            const livewireComponent = (
                fromEl as HTMLElement & { __livewire?: LivewireComponentHook }
            ).__livewire;

            if (!livewireComponent) {
                return true;
            }

            const newSnapshot = toEl.getAttribute('wire:snapshot');
            const effectsRaw = toEl.getAttribute('wire:effects');

            if (effectsRaw) {
                const effects = JSON.parse(effectsRaw) as Record<
                    string,
                    unknown
                >;
                effects.html = toEl.outerHTML;
                livewireComponent.mergeNewSnapshot(newSnapshot, effects);

                shouldIgnoreLivewireError = true;
                livewireComponent.processEffects(effects);
                setTimeout(() => {
                    shouldIgnoreLivewireError = false;
                });
            }

            return false;
        },
    };
}
