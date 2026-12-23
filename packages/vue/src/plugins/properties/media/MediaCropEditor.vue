<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { CropAspectPreset } from './types';
import { DEFAULT_ASPECT_PRESETS } from './utils';

interface CropRect {
    x: number;
    y: number;
    w: number;
    h: number;
}

type HandlePos = 'nw' | 'n' | 'ne' | 'e' | 'se' | 's' | 'sw' | 'w';

const HANDLES: HandlePos[] = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
const MIN_FRAC = 0.08;

const props = withDefaults(
    defineProps<{
        src: string;
        alt?: string;
        mimeType?: string;
        aspectPresets?: CropAspectPreset[];
    }>(),
    {
        aspectPresets: () => DEFAULT_ASPECT_PRESETS,
    },
);

const emit = defineEmits<{
    change: [dirty: boolean];
}>();

const stageEl = ref<HTMLDivElement | null>(null);
const canvasEl = ref<HTMLCanvasElement | null>(null);

const loaded = ref(false);
const loadError = ref<string | null>(null);
const sourceImg = ref<HTMLImageElement | null>(null);
const naturalW = ref(0);
const naturalH = ref(0);

const rotation = ref(0);
const flipX = ref(false);
const flipY = ref(false);
const aspectRatio = ref<number | null>(null);

const crop = ref<CropRect>({ x: 0, y: 0, w: 1, h: 1 });
const dragging = ref<'move' | HandlePos | null>(null);

let dragStartX = 0;
let dragStartY = 0;
let dragStartRect: CropRect = { x: 0, y: 0, w: 1, h: 1 };

const transformedSize = computed(() => {
    const swapped = rotation.value % 180 !== 0;

    return {
        w: swapped ? naturalH.value : naturalW.value,
        h: swapped ? naturalW.value : naturalH.value,
    };
});

const outputPixels = computed(() => ({
    w: Math.max(1, Math.round(crop.value.w * transformedSize.value.w)),
    h: Math.max(1, Math.round(crop.value.h * transformedSize.value.h)),
}));

const isFullRect = computed(
    () =>
        Math.abs(crop.value.x) < 0.002 &&
        Math.abs(crop.value.y) < 0.002 &&
        Math.abs(crop.value.w - 1) < 0.002 &&
        Math.abs(crop.value.h - 1) < 0.002,
);

const hasTransform = computed(
    () =>
        rotation.value !== 0 || flipX.value || flipY.value || !isFullRect.value,
);

watch(hasTransform, (dirty) => emit('change', dirty), { immediate: true });

function loadImage(url: string): void {
    loaded.value = false;
    loadError.value = null;
    sourceImg.value = null;

    if (!url) {
        return;
    }

    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => {
        sourceImg.value = img;
        naturalW.value = img.naturalWidth;
        naturalH.value = img.naturalHeight;
        rotation.value = 0;
        flipX.value = false;
        flipY.value = false;
        aspectRatio.value = null;
        crop.value = { x: 0, y: 0, w: 1, h: 1 };
        loaded.value = true;
        drawPreview();
    };
    img.onerror = () => {
        loadError.value =
            'Unable to load this image for cropping (check cross-origin permissions).';
    };
    img.src = url;
}

watch(
    () => props.src,
    (url) => loadImage(url),
    { immediate: true },
);

function drawPreview(): void {
    const canvas = canvasEl.value;
    const img = sourceImg.value;

    if (!canvas || !img) {
        return;
    }

    const { w, h } = transformedSize.value;

    if (w <= 0 || h <= 0) {
        return;
    }

    const maxDim = 960;
    const scale = Math.min(1, maxDim / Math.max(w, h));
    canvas.width = Math.max(1, Math.round(w * scale));
    canvas.height = Math.max(1, Math.round(h * scale));

    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.save();
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((rotation.value * Math.PI) / 180);
    ctx.scale(flipX.value ? -1 : 1, flipY.value ? -1 : 1);
    const drawW = rotation.value % 180 !== 0 ? canvas.height : canvas.width;
    const drawH = rotation.value % 180 !== 0 ? canvas.width : canvas.height;
    ctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);
    ctx.restore();
}

watch([rotation, flipX, flipY, canvasEl], () => {
    if (loaded.value) {
        drawPreview();
    }
});

function clamp(v: number, min: number, max: number): number {
    return Math.min(Math.max(v, min), max);
}

function fitRectToRatio(rect: CropRect, targetRatio: number): CropRect {
    const { w: tw, h: th } = transformedSize.value;

    if (tw <= 0 || th <= 0) {
        return rect;
    }

    const cx = rect.x + rect.w / 2;
    const cy = rect.y + rect.h / 2;
    const imgRatio = tw / th;
    const normRatio = targetRatio / imgRatio;

    let w = rect.w;
    let h = w / normRatio;

    if (h > 1) {
        h = 1;
        w = h * normRatio;
    }

    if (w > 1) {
        w = 1;
        h = w / normRatio;
    }

    return {
        x: clamp(cx - w / 2, 0, 1 - w),
        y: clamp(cy - h / 2, 0, 1 - h),
        w,
        h,
    };
}

function selectAspect(ratio: number | null): void {
    aspectRatio.value = ratio;

    if (ratio !== null) {
        crop.value = fitRectToRatio(crop.value, ratio);
    }
}

function rotateBy(deg: number): void {
    rotation.value = (rotation.value + deg + 360) % 360;

    if (aspectRatio.value !== null) {
        crop.value = fitRectToRatio(crop.value, aspectRatio.value);
    }
}

function resetAll(): void {
    rotation.value = 0;
    flipX.value = false;
    flipY.value = false;
    aspectRatio.value = null;
    crop.value = { x: 0, y: 0, w: 1, h: 1 };
}

function startDrag(event: PointerEvent, kind: 'move' | HandlePos): void {
    if (!loaded.value) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    dragging.value = kind;
    dragStartX = event.clientX;
    dragStartY = event.clientY;
    dragStartRect = { ...crop.value };

    window.addEventListener('pointermove', onPointerMove);
    window.addEventListener('pointerup', onPointerUp);
    window.addEventListener('pointercancel', onPointerUp);
}

function onPointerMove(event: PointerEvent): void {
    const el = stageEl.value;

    if (!dragging.value || !el) {
        return;
    }

    const bounds = el.getBoundingClientRect();

    if (bounds.width <= 0 || bounds.height <= 0) {
        return;
    }

    const dx = (event.clientX - dragStartX) / bounds.width;
    const dy = (event.clientY - dragStartY) / bounds.height;
    const r = dragStartRect;

    if (dragging.value === 'move') {
        crop.value = {
            ...r,
            x: clamp(r.x + dx, 0, 1 - r.w),
            y: clamp(r.y + dy, 0, 1 - r.h),
        };

        return;
    }

    const pos = dragging.value;
    let left = r.x;
    let top = r.y;
    let right = r.x + r.w;
    let bottom = r.y + r.h;

    if (pos.includes('w')) {
        left = clamp(r.x + dx, 0, right - MIN_FRAC);
    }

    if (pos.includes('e')) {
        right = clamp(r.x + r.w + dx, left + MIN_FRAC, 1);
    }

    if (pos.includes('n')) {
        top = clamp(r.y + dy, 0, bottom - MIN_FRAC);
    }

    if (pos.includes('s')) {
        bottom = clamp(r.y + r.h + dy, top + MIN_FRAC, 1);
    }

    let w = right - left;
    let h = bottom - top;

    if (aspectRatio.value !== null && transformedSize.value.h > 0) {
        const imgRatio = transformedSize.value.w / transformedSize.value.h;
        const normRatio = aspectRatio.value / imgRatio;

        if (pos === 'n' || pos === 's') {
            w = h * normRatio;

            if (left + w > 1) {
                w = 1 - left;
                h = w / normRatio;
            }
        } else {
            h = w / normRatio;

            if (top + h > 1) {
                h = 1 - top;
                w = h * normRatio;
            }
        }

        if (pos.includes('w')) {
            left = clamp(right - w, 0, 1 - w);
        }

        if (pos.includes('n')) {
            top = clamp(bottom - h, 0, 1 - h);
        }
    }

    crop.value = {
        x: clamp(left, 0, 1 - Math.max(MIN_FRAC, w)),
        y: clamp(top, 0, 1 - Math.max(MIN_FRAC, h)),
        w: clamp(w, MIN_FRAC, 1),
        h: clamp(h, MIN_FRAC, 1),
    };
}

function onPointerUp(): void {
    dragging.value = null;
    window.removeEventListener('pointermove', onPointerMove);
    window.removeEventListener('pointerup', onPointerUp);
    window.removeEventListener('pointercancel', onPointerUp);
}

function onKeyDown(event: KeyboardEvent): void {
    const step = event.shiftKey ? 0.05 : 0.01;
    const r = crop.value;

    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        crop.value = { ...r, x: clamp(r.x - step, 0, 1 - r.w) };
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        crop.value = { ...r, x: clamp(r.x + step, 0, 1 - r.w) };
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        crop.value = { ...r, y: clamp(r.y - step, 0, 1 - r.h) };
    } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        crop.value = { ...r, y: clamp(r.y + step, 0, 1 - r.h) };
    }
}

onBeforeUnmount(() => {
    onPointerUp();
});

function handleStyle(pos: HandlePos): Record<string, string> {
    const cursors: Record<HandlePos, string> = {
        nw: 'nwse-resize',
        se: 'nwse-resize',
        ne: 'nesw-resize',
        sw: 'nesw-resize',
        n: 'ns-resize',
        s: 'ns-resize',
        e: 'ew-resize',
        w: 'ew-resize',
    };

    return {
        position: 'absolute',
        width: '12px',
        height: '12px',
        borderRadius: '9999px',
        background: '#fff',
        border: '2px solid var(--editor-ui-color-selected, #2563eb)',
        transform: 'translate(-50%, -50%)',
        boxShadow: '0 1px 3px rgba(0,0,0,0.35)',
        touchAction: 'none',
        cursor: cursors[pos],
        left: pos.includes('w') ? '0%' : pos.includes('e') ? '100%' : '50%',
        top: pos.includes('n') ? '0%' : pos.includes('s') ? '100%' : '50%',
    };
}

const cropBoxStyle = computed<Record<string, string>>(() => ({
    position: 'absolute',
    left: `${crop.value.x * 100}%`,
    top: `${crop.value.y * 100}%`,
    width: `${crop.value.w * 100}%`,
    height: `${crop.value.h * 100}%`,
    boxShadow: '0 0 0 9999px rgba(0, 0, 0, 0.52)',
    border: '2px solid #fff',
    cursor: 'move',
    touchAction: 'none',
}));

function exportCroppedFile(baseName: string): Promise<File | null> {
    const img = sourceImg.value;

    if (!img || !loaded.value) {
        return Promise.resolve(null);
    }

    const { w: tw, h: th } = transformedSize.value;
    const full = document.createElement('canvas');
    full.width = tw;
    full.height = th;
    const fctx = full.getContext('2d');

    if (!fctx) {
        return Promise.resolve(null);
    }

    fctx.save();
    fctx.translate(tw / 2, th / 2);
    fctx.rotate((rotation.value * Math.PI) / 180);
    fctx.scale(flipX.value ? -1 : 1, flipY.value ? -1 : 1);
    const drawW = rotation.value % 180 !== 0 ? th : tw;
    const drawH = rotation.value % 180 !== 0 ? tw : th;
    fctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);
    fctx.restore();

    const sx = Math.max(0, Math.round(crop.value.x * tw));
    const sy = Math.max(0, Math.round(crop.value.y * th));
    const sw = Math.max(1, Math.min(tw - sx, Math.round(crop.value.w * tw)));
    const sh = Math.max(1, Math.min(th - sy, Math.round(crop.value.h * th)));

    const out = document.createElement('canvas');
    out.width = sw;
    out.height = sh;
    const octx = out.getContext('2d');

    if (!octx) {
        return Promise.resolve(null);
    }

    octx.drawImage(full, sx, sy, sw, sh, 0, 0, sw, sh);

    const mime =
        props.mimeType === 'image/jpeg' ||
        props.mimeType === 'image/webp' ||
        props.mimeType === 'image/png'
            ? props.mimeType
            : 'image/png';
    const ext =
        mime === 'image/jpeg' ? 'jpg' : mime === 'image/webp' ? 'webp' : 'png';
    const cleanBase = baseName.replace(/\.[^/.]+$/, '').trim() || 'image';

    return new Promise((resolve) => {
        try {
            out.toBlob(
                (blob) => {
                    if (!blob) {
                        resolve(null);

                        return;
                    }

                    resolve(
                        new File([blob], `${cleanBase}-cropped.${ext}`, {
                            type: mime,
                        }),
                    );
                },
                mime,
                0.92,
            );
        } catch {
            resolve(null);
        }
    });
}

defineExpose({
    hasTransform,
    resetAll,
    exportCroppedFile,
});
</script>

<template>
    <div class="flex h-full min-h-0 flex-col gap-3">
        <!-- Toolbar -->
        <div
            class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2"
            style="
                border-color: var(--editor-ui-color-border);
                background: var(--editor-ui-color-surface-muted);
            "
        >
            <div class="flex flex-wrap items-center gap-1">
                <Button
                    v-for="preset in aspectPresets"
                    :key="preset.label"
                    :variant="aspectRatio === preset.value ? 'secondary' : 'plain'"
                    size="sm"
                    :disabled="!loaded"
                    @click="selectAspect(preset.value)"
                >
                    {{ preset.label }}
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <Button
                    variant="plain"
                    size="sm"
                    :disabled="!loaded"
                    title="Rotate left 90°"
                    @click="rotateBy(-90)"
                >
                    ↺ 90°
                </Button>
                <Button
                    variant="plain"
                    size="sm"
                    :disabled="!loaded"
                    title="Rotate right 90°"
                    @click="rotateBy(90)"
                >
                    ↻ 90°
                </Button>
                <Button
                    :variant="flipX ? 'secondary' : 'plain'"
                    size="sm"
                    :disabled="!loaded"
                    title="Flip horizontal"
                    @click="flipX = !flipX"
                >
                    Flip H
                </Button>
                <Button
                    :variant="flipY ? 'secondary' : 'plain'"
                    size="sm"
                    :disabled="!loaded"
                    title="Flip vertical"
                    @click="flipY = !flipY"
                >
                    Flip V
                </Button>
                <Button
                    variant="plain"
                    size="sm"
                    :disabled="!loaded || !hasTransform"
                    @click="resetAll"
                >
                    Reset
                </Button>
            </div>
        </div>

        <!-- Stage -->
        <div
            class="relative flex min-h-0 flex-1 items-center justify-center overflow-hidden rounded-xl border p-4"
            style="
                border-color: var(--editor-ui-color-border);
                background: repeating-conic-gradient(
                        rgba(128, 128, 128, 0.08) 0% 25%,
                        transparent 0% 50%
                    )
                    50% / 16px 16px;
            "
        >
            <div
                v-if="loadError"
                class="max-w-sm rounded-lg border px-4 py-3 text-center text-xs"
                style="
                    border-color: var(--editor-ui-color-border);
                    background: var(--editor-ui-color-surface);
                    color: var(--editor-ui-color-critical);
                "
            >
                {{ loadError }}
            </div>

            <div
                v-else-if="!loaded"
                class="text-xs"
                style="color: var(--editor-ui-color-text-secondary)"
            >
                Loading image…
            </div>

            <div
                v-show="loaded && !loadError"
                ref="stageEl"
                class="relative inline-block max-h-full max-w-full overflow-hidden select-none"
            >
                <canvas
                    ref="canvasEl"
                    class="block max-h-[380px] max-w-full"
                    :aria-label="alt || 'Image crop preview'"
                />

                <div
                    role="slider"
                    tabindex="0"
                    aria-label="Crop selection"
                    :aria-valuetext="`${outputPixels.w} by ${outputPixels.h} pixels`"
                    :style="cropBoxStyle"
                    @pointerdown="startDrag($event, 'move')"
                    @keydown="onKeyDown"
                >
                    <div
                        class="pointer-events-none absolute inset-0"
                        style="opacity: 0.45"
                    >
                        <div
                            style="
                                position: absolute;
                                left: 33.33%;
                                top: 0;
                                bottom: 0;
                                width: 1px;
                                background: #fff;
                            "
                        />
                        <div
                            style="
                                position: absolute;
                                left: 66.66%;
                                top: 0;
                                bottom: 0;
                                width: 1px;
                                background: #fff;
                            "
                        />
                        <div
                            style="
                                position: absolute;
                                top: 33.33%;
                                left: 0;
                                right: 0;
                                height: 1px;
                                background: #fff;
                            "
                        />
                        <div
                            style="
                                position: absolute;
                                top: 66.66%;
                                left: 0;
                                right: 0;
                                height: 1px;
                                background: #fff;
                            "
                        />
                    </div>

                    <div
                        v-for="pos in HANDLES"
                        :key="pos"
                        :style="handleStyle(pos)"
                        @pointerdown="startDrag($event, pos)"
                    />
                </div>
            </div>
        </div>

        <!-- Readout -->
        <div
            class="flex shrink-0 items-center justify-between text-xs"
            style="color: var(--editor-ui-color-text-secondary)"
        >
            <span>Drag the box or handles. Arrow keys nudge.</span>
            <span v-if="loaded">
                Output:
                <strong style="color: var(--editor-ui-color-text)">
                    {{ outputPixels.w }} × {{ outputPixels.h }} px
                </strong>
            </span>
        </div>
    </div>
</template>
