export { default as LinkIcon } from './LinkIcon.vue';
export { default as LinkPickerPopover } from './LinkPickerPopover.vue';
export {
    BUILTIN_LINK_ICONS,
    defaultIconForCategory,
    resolveLinkIconSvg,
    sanitizeSvgIcon,
} from './icons';
export type {
    LinkPickerView,
    NormalizedLinkCategory,
    ResolvedLinkDisplay,
} from './types';
export {
    buildLinkCategories,
    humanizeCategoryLabel,
    isExternalUrl,
    isLikelyCustomUrl,
    normalizeCustomUrl,
    resolveLinkDisplay,
} from './utils';
