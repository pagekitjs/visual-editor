import type { CSSProperties } from 'vue';

export interface PopoverPositionOptions {
    /** Fixed popover width in pixels (used when `matchAnchorWidth` is false). */
    width?: number;
    /** Match the anchor element's width (ideal for comboboxes like LinkField). */
    matchAnchorWidth?: boolean;
    /** Horizontal alignment relative to the anchor element. */
    align?: 'left' | 'right';
    /** Estimated popover height used to decide whether to flip upward. */
    estimatedHeight?: number;
    /** Vertical gap between anchor and popover in pixels. */
    offset?: number;
    /** Minimum margin from viewport edges in pixels. */
    margin?: number;
}

export interface ComputedPopoverPosition {
    placement: 'bottom' | 'top';
    style: CSSProperties;
}

/**
 * Resolve the safest `<Teleport>` mount container so fixed popovers escape
 * accordion `overflow: hidden` / stacking contexts while still inheriting
 * `@pagekitjs/editor`'s `--editor-ui-*` CSS variables (including dark mode).
 */
export function resolvePopoverTeleportTarget(
    anchorEl: HTMLElement | null,
): HTMLElement | string {
    const editorRoot = anchorEl?.closest<HTMLElement>('.__pagekit');

    if (editorRoot) {
        return editorRoot;
    }

    return typeof document !== 'undefined' ? document.body : 'body';
}

/**
 * Compute viewport-clamped `position: fixed` coordinates for a floating popover,
 * flipping upward automatically when space below the anchor is tight.
 */
export function computeFixedPopoverPosition(
    anchorRect: Pick<DOMRect, 'top' | 'bottom' | 'left' | 'right' | 'width'>,
    viewport: { width: number; height: number },
    options: PopoverPositionOptions = {},
): ComputedPopoverPosition {
    const offset = options.offset ?? 4;
    const margin = options.margin ?? 8;
    const estimatedHeight = options.estimatedHeight ?? 280;
    const align = options.align ?? 'left';

    const maxViewportWidth = Math.max(160, viewport.width - margin * 2);
    const desiredWidth = options.matchAnchorWidth
        ? Math.max(anchorRect.width, 200)
        : (options.width ?? 248);
    const width = Math.min(desiredWidth, maxViewportWidth);

    const rawLeft =
        align === 'right' ? anchorRect.right - width : anchorRect.left;
    const left = Math.min(
        Math.max(rawLeft, margin),
        Math.max(margin, viewport.width - width - margin),
    );

    const spaceBelow = viewport.height - anchorRect.bottom - offset - margin;
    const spaceAbove = anchorRect.top - offset - margin;
    const placement: 'bottom' | 'top' =
        spaceBelow < estimatedHeight && spaceAbove > spaceBelow
            ? 'top'
            : 'bottom';

    const availableHeight = placement === 'top' ? spaceAbove : spaceBelow;
    const maxHeight = Math.max(140, Math.min(340, Math.floor(availableHeight)));

    const style: CSSProperties = {
        position: 'fixed',
        left: `${Math.round(left)}px`,
        width: `${Math.round(width)}px`,
        maxHeight: `${maxHeight}px`,
        zIndex: 9999,
        ...(placement === 'top'
            ? {
                  bottom: `${Math.round(viewport.height - anchorRect.top + offset)}px`,
              }
            : {
                  top: `${Math.round(anchorRect.bottom + offset)}px`,
              }),
    };

    return { placement, style };
}
