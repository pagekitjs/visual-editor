<script setup lang="ts">
import { onMounted, ref } from 'vue';

const shortcutLabel = ref('Ctrl K');

onMounted(() => {
  if (typeof navigator !== 'undefined' && /Mac|iPhone|iPad/i.test(navigator.platform)) {
    shortcutLabel.value = '⌘K';
  }
});

function openSearch() {
  const nativeBtn = document.querySelector<HTMLButtonElement>(
    '.VPNavBarSearch button, .DocSearch-Button',
  );
  if (nativeBtn) {
    nativeBtn.click();
    return;
  }

  window.dispatchEvent(
    new KeyboardEvent('keydown', {
      key: 'k',
      code: 'KeyK',
      ctrlKey: true,
      metaKey: true,
      bubbles: true,
    }),
  );
}
</script>

<template>
  <div class="pk-sidebar-search">
    <button type="button" class="pk-search-trigger" aria-label="Search documentation" @click="openSearch">
      <span class="pk-search-left">
        <svg class="pk-search-icon" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
          <circle cx="7" cy="7" r="4.75" stroke="currentColor" stroke-width="1.4" />
          <path d="M10.75 10.75L14 14" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
        </svg>
        <span class="pk-search-placeholder">Search</span>
      </span>
      <kbd class="pk-search-kbd">{{ shortcutLabel }}</kbd>
    </button>
  </div>
</template>

<style scoped>
.pk-sidebar-search {
  padding: 16px 0 18px;
  margin-bottom: 12px;
  border-bottom: 1px solid var(--vp-c-divider);
}

.pk-search-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  height: 36px;
  padding: 0 11px;
  font-size: 13px;
  color: var(--vp-c-text-2);
  background: var(--pk-search-bg);
  border: 1px solid var(--vp-c-divider);
  border-radius: 3px;
  cursor: pointer;
  transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
}

.pk-search-trigger:hover {
  border-color: var(--vp-c-text-3);
  color: var(--vp-c-text-1);
}

.pk-search-left {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.pk-search-icon {
  color: var(--vp-c-text-3);
}

.pk-search-kbd {
  font-family: var(--vp-font-family-mono);
  font-size: 11px;
  color: var(--vp-c-text-3);
  background: transparent;
  border: none;
  padding: 0;
}
</style>
