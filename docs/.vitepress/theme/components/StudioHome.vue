<script setup lang="ts">
import { withBase } from 'vitepress';

interface FrameworkCard {
  title: string;
  href: string;
  status: string;
  stable: boolean;
  description: string;
  pkg: string;
}

const cards: FrameworkCard[] = [
  {
    title: 'Laravel PHP',
    href: '/php/installation',
    status: 'Available',
    stable: true,
    description:
      'Full ServiceProvider integration, Artisan installer, sandboxed Liquid renderer, ThemeCompiler, and Route::studio() macro.',
    pkg: 'pagekitjs/studio-php',
  },
  {
    title: 'Laravel Go',
    href: '/go/installation',
    status: 'Preview',
    stable: false,
    description:
      'Native laravel.Package integration via Register(r *laravel.Registrar) sharing the exact same document and patch-ops spec.',
    pkg: 'packages/laravel-go',
  },
  {
    title: 'Laravel Rust',
    href: '/rust/installation',
    status: 'Preview',
    stable: false,
    description:
      'Zero-bloat Rust crate with opt-in inertia, minijinja, and database Cargo features and StudioServiceProvider hooks.',
    pkg: 'pagekit-studio-laravel',
  },
  {
    title: 'Vue 3 Studio',
    href: '/vue/overview',
    status: 'Available',
    stable: true,
    description:
      'Visual editor shell, property inspectors, persistent Media Library, HTTP bridge adapters, and preview-runtime.iife.js.',
    pkg: '@pagekitjs/visual-studio',
  },
];
</script>

<template>
  <div class="pk-home">
    <div class="pk-home-badge">
      <span class="pk-home-dot" />
      <span>Laravel PHP · Laravel Go · Laravel Rust · Vue 3</span>
    </div>

    <h1 class="pk-home-title">
      Block-based Visual Theme Editor for the Laravel Ecosystem
    </h1>

    <p class="pk-home-subtitle">
      A contract-first visual page and theme editor powered by a shared JSON Schema specification, a reusable Vue 3
      studio shell, and native backend packages for Laravel PHP, Laravel Go, and Laravel Rust.
    </p>

    <div class="pk-home-actions">
      <a class="pk-btn-primary" :href="withBase('/php/installation')">Get Started with PHP →</a>
      <a class="pk-btn-secondary" :href="withBase('/shared/architecture')">Explore Architecture</a>
    </div>

    <div class="pk-framework-grid">
      <a v-for="card in cards" :key="card.href" class="pk-framework-card" :href="withBase(card.href)">
        <div class="pk-card-header">
          <span class="pk-card-title">{{ card.title }}</span>
          <span class="pk-card-tag" :class="{ 'is-stable': card.stable }">
            {{ card.status }}
          </span>
        </div>
        <p class="pk-card-desc">{{ card.description }}</p>
        <span class="pk-card-pkg">{{ card.pkg }}</span>
      </a>
    </div>
  </div>
</template>
