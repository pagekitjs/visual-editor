<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useData, useRoute, useRouter, withBase } from 'vitepress';

type FrameworkId = 'php' | 'go' | 'rust';

interface FrameworkOption {
  id: FrameworkId;
  label: string;
  defaultPath: string;
  /** Slugs available under this framework so switching preserves context when possible. */
  slugs: string[];
}

const FRAMEWORKS: FrameworkOption[] = [
  {
    id: 'php',
    label: 'PHP',
    defaultPath: '/php/installation',
    slugs: [
      'installation',
      'configuration',
      'host-contracts',
      'themes',
      'blocks-and-sections',
      'liquid-drops',
      'media-and-navigation',
      'schema-reference',
    ],
  },
  {
    id: 'go',
    label: 'Go',
    defaultPath: '/go/installation',
    slugs: [
      'installation',
      'configuration',
      'themes',
      'blocks-and-sections',
      'schema-reference',
    ],
  },
  {
    id: 'rust',
    label: 'Rust',
    defaultPath: '/rust/installation',
    slugs: [
      'installation',
      'configuration',
      'themes',
      'blocks-and-sections',
      'schema-reference',
    ],
  },
];

const route = useRoute();
const router = useRouter();
const { site, theme } = useData();

const fwOpen = ref(false);
const verOpen = ref(false);
const rootEl = ref<HTMLElement | null>(null);

const versionLabel = computed<string>(() => {
  return (theme.value as Record<string, any>)?.studioVersion ?? '0.x';
});

function normalizedPath(): string {
  const base = site.value.base.replace(/\/$/, '');
  return base && route.path.startsWith(base) ? route.path.slice(base.length) || '/' : route.path;
}

const activeFramework = computed<FrameworkOption>(() => {
  const p = normalizedPath();
  if (p.startsWith('/go/')) return FRAMEWORKS[1];
  if (p.startsWith('/rust/')) return FRAMEWORKS[2];
  return FRAMEWORKS[0];
});

function currentSlug(): string | null {
  const match = normalizedPath().match(/^\/(?:php|go|rust)\/([^/.]+)/);
  return match ? match[1] : null;
}

function selectFramework(fw: FrameworkOption) {
  fwOpen.value = false;
  const slug = currentSlug();
  const target = withBase(slug && fw.slugs.includes(slug) ? `/${fw.id}/${slug}` : fw.defaultPath);
  if (route.path !== target) {
    router.go(target);
  }
}

function toggleFrameworkMenu() {
  verOpen.value = false;
  fwOpen.value = !fwOpen.value;
}

function toggleVersionMenu() {
  fwOpen.value = false;
  verOpen.value = !verOpen.value;
}

function onClickOutside(event: MouseEvent) {
  if (!rootEl.value) return;
  if (!rootEl.value.contains(event.target as Node)) {
    fwOpen.value = false;
    verOpen.value = false;
  }
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    fwOpen.value = false;
    verOpen.value = false;
  }
}

onMounted(() => {
  document.addEventListener('click', onClickOutside);
  document.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', onClickOutside);
  document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
  <div ref="rootEl" class="pk-switcher" @click.stop>
    <!-- Framework Selector -->
    <div class="pk-dropdown">
      <button
        type="button"
        class="pk-trigger"
        :class="{ 'is-open': fwOpen }"
        :aria-expanded="fwOpen"
        aria-haspopup="listbox"
        aria-label="Select framework documentation"
        @click="toggleFrameworkMenu"
      >
        <span class="pk-trigger-label">{{ activeFramework.label }}</span>
        <svg
          class="pk-chevron"
          :class="{ 'is-rotated': fwOpen }"
          width="12"
          height="12"
          viewBox="0 0 12 12"
          fill="none"
          aria-hidden="true"
        >
          <path
            d="M3 4.5L6 7.5L9 4.5"
            stroke="currentColor"
            stroke-width="1.4"
            stroke-linecap="round"
            stroke-linejoin="round"
          />
        </svg>
      </button>

      <div v-if="fwOpen" class="pk-menu" role="listbox" aria-label="Frameworks">
        <button
          v-for="fw in FRAMEWORKS"
          :key="fw.id"
          type="button"
          class="pk-menu-item"
          :class="{ 'is-active': fw.id === activeFramework.id }"
          role="option"
          :aria-selected="fw.id === activeFramework.id"
          @click="selectFramework(fw)"
        >
          <span>{{ fw.label }}</span>
          <svg
            v-if="fw.id === activeFramework.id"
            class="pk-check"
            width="14"
            height="14"
            viewBox="0 0 14 14"
            fill="none"
            aria-hidden="true"
          >
            <path
              d="M2.5 7.5L5.5 10.5L11.5 3.5"
              stroke="currentColor"
              stroke-width="1.5"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
          </svg>
        </button>
      </div>
    </div>

    <span class="pk-sep" aria-hidden="true" />

    <!-- Version Selector -->
    <div class="pk-dropdown">
      <button
        type="button"
        class="pk-trigger pk-trigger-mono"
        :class="{ 'is-open': verOpen }"
        :aria-expanded="verOpen"
        aria-haspopup="menu"
        aria-label="Select documentation version"
        @click="toggleVersionMenu"
      >
        <span class="pk-trigger-label">{{ versionLabel }}</span>
        <svg
          class="pk-chevron"
          :class="{ 'is-rotated': verOpen }"
          width="12"
          height="12"
          viewBox="0 0 12 12"
          fill="none"
          aria-hidden="true"
        >
          <path
            d="M3 4.5L6 7.5L9 4.5"
            stroke="currentColor"
            stroke-width="1.4"
            stroke-linecap="round"
            stroke-linejoin="round"
          />
        </svg>
      </button>

      <div v-if="verOpen" class="pk-menu pk-menu-version" role="menu">
        <div class="pk-menu-item is-active" role="menuitem">
          <span class="pk-mono">{{ versionLabel }}</span>
          <svg class="pk-check" width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
            <path
              d="M2.5 7.5L5.5 10.5L11.5 3.5"
              stroke="currentColor"
              stroke-width="1.5"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
          </svg>
        </div>
        <div class="pk-menu-divider" />
        <a
          class="pk-menu-item"
          :href="withBase('/shared/spec-contracts')"
          role="menuitem"
          @click="verOpen = false"
        >
          <span>Spec Contracts</span>
        </a>
        <a
          class="pk-menu-item"
          :href="withBase('/shared/architecture')"
          role="menuitem"
          @click="verOpen = false"
        >
          <span>Architecture</span>
        </a>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pk-switcher {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-right: auto;
  padding-left: 8px;
}

.pk-dropdown {
  position: relative;
}

.pk-trigger {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 9px;
  font-size: 13px;
  font-weight: 500;
  line-height: 1;
  color: var(--vp-c-text-1);
  background: transparent;
  border: 1px solid transparent;
  border-radius: 3px;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.pk-trigger:hover,
.pk-trigger.is-open {
  background: var(--pk-surface-hover);
  border-color: var(--vp-c-divider);
}

.pk-trigger-mono,
.pk-mono {
  font-family: var(--vp-font-family-mono);
  font-size: 12.5px;
  letter-spacing: -0.01em;
}

.pk-chevron {
  color: var(--vp-c-text-2);
  transition: transform 0.15s ease;
}

.pk-chevron.is-rotated {
  transform: rotate(180deg);
}

.pk-sep {
  display: inline-block;
  width: 1px;
  height: 14px;
  background: var(--vp-c-divider);
}

.pk-menu {
  position: absolute;
  top: calc(100% + 6px);
  left: 0;
  min-width: 128px;
  padding: 4px;
  background: var(--pk-popover-bg);
  border: 1px solid var(--vp-c-divider);
  border-radius: 3px;
  box-shadow: 0 12px 32px rgba(0, 0, 0, 0.38);
  z-index: 60;
}

.pk-menu-version {
  min-width: 148px;
}

.pk-menu-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  padding: 7px 10px;
  font-size: 13.5px;
  font-weight: 500;
  color: var(--vp-c-text-2);
  text-decoration: none;
  background: transparent;
  border: none;
  border-radius: 2px;
  cursor: pointer;
  text-align: left;
  transition: background-color 0.12s ease, color 0.12s ease;
}

.pk-menu-item:hover {
  background: var(--pk-surface-hover);
  color: var(--vp-c-text-1);
}

.pk-menu-item.is-active {
  color: var(--vp-c-text-1);
  font-weight: 600;
}

.pk-check {
  color: var(--vp-c-text-1);
  flex-shrink: 0;
}

.pk-menu-divider {
  height: 1px;
  margin: 4px 0;
  background: var(--vp-c-divider);
}
</style>
