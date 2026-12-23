import type { FontOption } from '../../types';

export const DEFAULT_FONTS: FontOption[] = [
    { label: 'Lora', value: 'Lora' },
    { label: 'Inter', value: 'Inter' },
    { label: 'Playfair Display', value: 'Playfair Display' },
    { label: 'DM Sans', value: 'DM Sans' },
    { label: 'Plus Jakarta Sans', value: 'Plus Jakarta Sans' },
    { label: 'Merriweather', value: 'Merriweather' },
    { label: 'Space Grotesk', value: 'Space Grotesk' },
    { label: 'Instrument Sans', value: 'Instrument Sans' },
];

export const LABEL_CLASS = 'Editor-UI-field__label';
export const INPUT_CLASS = 'Editor-UI-input Editor-UI-scrollbar-thin';
export const SUBTLE_SELECT_CLASS = 'Editor-UI-input';

export function asString(value: unknown, fallback = ''): string {
    return typeof value === 'string' ? value : fallback;
}
