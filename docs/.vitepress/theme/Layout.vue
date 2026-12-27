<script setup lang="ts">
import DefaultTheme from 'vitepress/theme';
import FrameworkSwitcher from './components/FrameworkSwitcher.vue';
import SidebarSearch from './components/SidebarSearch.vue';
import CopyMarkdown from './components/CopyMarkdown.vue';
</script>

<template>
  <DefaultTheme.Layout>
    <template #nav-bar-content-before>
      <FrameworkSwitcher />
    </template>
    <template #sidebar-nav-before>
      <SidebarSearch />
    </template>
    <template #aside-outline-before>
      <CopyMarkdown />
    </template>
  </DefaultTheme.Layout>
</template>
