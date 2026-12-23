export { default as PagekitStudio } from './PagekitStudio.vue';

export * from './types';
export * from './adapter';

export {
    createHttpBridge,
    type CreateHttpBridgeOptions,
    type HttpBridgeEndpoints,
} from './bridge/createHttpBridge';

export {
    loadBunnyFontStylesheet,
    useBunnyFonts,
    type BunnyFont,
} from './composables/useBunnyFonts';
export {
    PAGEKIT_STUDIO_EDITOR,
    useStudioEditor,
} from './composables/useStudioEditor';

export {
    createBlockFilter,
    type BlockFilterContext,
    type BlockFilterOptions,
} from './core/blockConstraints';
export { defaultBlockLabel } from './core/blockLabel';
export { createChromeSync, type ChromeSyncOptions } from './core/chromeSync';
export {
    DEFAULT_CHROME_REGION_IDS,
    FOOTER_REGION_ID,
    HEADER_REGION_ID,
    MAIN_REGION_ID,
    SECTION_TYPE_PREFIX,
} from './core/constants';
export { applyOpsOptimistically, filterRebaseableOps } from './core/patchOps';
export {
    sanitizeCssVarValue,
    serializeThemeTokenCss,
    serializeThemeTokenStyleTag,
} from './core/styleSerializer';
export {
    determineBlocksToProcess,
    findRepeatedAncestor,
    hasUpdatesChanges,
} from './core/updateResolution';
export {
    useStudioStore,
    type UseStudioStoreOptions,
} from './core/useStudioStore';
export {
    normalizeThemeSettingsSchema,
    useThemeSettings,
    type UseThemeSettingsOptions,
} from './core/useThemeSettings';
export { mapValidationIssuesToBlocks } from './core/validationBridge';

export {
    buildHandshakeHash,
    isAllowedMessageOrigin,
    parseHandshakeHash,
    type HandshakeParams,
} from './protocol/handshake';
export {
    sendPreviewMessage,
    toPlainData,
    type PreviewMessageMap,
    type PreviewMessageType,
} from './protocol/messages';

export {
    useStudioSession,
    type UseStudioSessionOptions,
} from './session/useStudioSession';

export {
    matchAnyPattern,
    matchesCondition,
    matchPattern,
    type PageFilterContext,
    type VisibilityCondition,
} from './utils/patternMatcher';
export { getUrlParam, removeUrlParam, updateUrlParam } from './utils/urlState';

export * from './plugins';
export * from './editor';
