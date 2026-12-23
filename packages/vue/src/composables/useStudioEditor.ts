import type { PagekitEditor } from '@pagekitjs/editor';
import { inject, type InjectionKey } from 'vue';

export const PAGEKIT_STUDIO_EDITOR: InjectionKey<PagekitEditor> = Symbol(
    'PAGEKIT_STUDIO_EDITOR',
);

/**
 * Access the active `@pagekitjs/editor` instance inside any custom plugin Vue component.
 */
export function useStudioEditor(): PagekitEditor | undefined {
    return inject(PAGEKIT_STUDIO_EDITOR, undefined);
}
