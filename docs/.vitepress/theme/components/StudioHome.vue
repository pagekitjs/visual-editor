<script setup lang="ts">
import { withBase } from 'vitepress';
import editorUiImg from '../../../assets/editor-ui.png';
import editorUploadModalImg from '../../../assets/editor-upload-modal.png';
import exploreBlocksImg from '../../../assets/explore-blocks-editor.png';

interface FrameworkCard {
  title: string;
  href: string;
  status: string;
  stable: boolean;
  description: string;
  pkg: string;
}

interface FeatureShowcase {
  eyebrow: string;
  title: string;
  description: string;
  highlights: string[];
  image: string;
  imageAlt: string;
  ctaLabel: string;
  ctaHref: string;
  reversed?: boolean;
}

const features: FeatureShowcase[] = [
  {
    eyebrow: 'Blocks & Inspector',
    title: 'Explore sections, nested blocks, and schema-driven settings',
    description:
      'Compose pages from theme-defined sections and reusable blocks with a searchable block inserter, live morphdom preview updates, and instant property controls generated directly from schema.json.',
    highlights: [
      'Sections, public blocks, container blocks, and static blocks up to 8 levels deep',
      'Live typography, palette colors, responsive spacing, Shopify-style link picker, and dynamic list fields',
      'Zero engine-injected CSS — every theme owns its tokens, stylesheets, and assets',
    ],
    image: exploreBlocksImg,
    imageAlt: 'Pagekit Studio block inserter sidebar, live canvas, and Service Card property inspector',
    ctaLabel: 'Explore Blocks & Sections →',
    ctaHref: '/php/blocks-and-sections',
  },
  {
    eyebrow: 'Media Library',
    title: 'Storage-agnostic media browsing, uploads, and cropping',
    description:
      'Give editors a fast, session-persistent Media Library right inside the visual studio. Search, filter, upload with progress, crop, and manage images, video, audio, and files across any storage backend.',
    highlights: [
      'Completely decoupled from your storage driver via StudioBridge endpoints',
      'Built-in search, type filtering, sorting, alt-text editing, and aspect-ratio cropper',
      'Graceful opt-in degradation — Delete and Upload controls appear only when configured',
    ],
    image: editorUploadModalImg,
    imageAlt: 'Pagekit Studio built-in Media Library modal with search, filtering, uploads, and image details',
    ctaLabel: 'Configure HTTP Bridge & Media →',
    ctaHref: '/vue/bridge',
    reversed: true,
  },
];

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

    <!-- Hero Editor Preview -->
    <div class="pk-hero-showcase">
      <div class="pk-window-frame">
        <div class="pk-window-chrome" aria-hidden="true">
          <span class="pk-window-dots">
            <span class="pk-window-dot" />
            <span class="pk-window-dot" />
            <span class="pk-window-dot" />
          </span>
          <span class="pk-window-title">Pagekit Studio — Visual Theme Editor</span>
        </div>
        <img
          :src="editorUiImg"
          alt="Pagekit Studio visual editor showing page outline, live Liquid canvas, and property inspector"
          class="pk-window-img"
          loading="eager"
          decoding="async"
        />
      </div>
    </div>

    <!-- Two-Column Feature Exploration -->
    <section class="pk-features-section" aria-labelledby="pk-features-heading">
      <div class="pk-section-intro">
        <span class="pk-section-eyebrow">Inside the Studio</span>
        <h2 id="pk-features-heading" class="pk-section-title">
          Built for theme authors and visual editors alike
        </h2>
      </div>

      <div class="pk-features-stack">
        <article
          v-for="feature in features"
          :key="feature.title"
          class="pk-feature-row"
          :class="{ 'is-reversed': feature.reversed }"
        >
          <div class="pk-feature-copy">
            <span class="pk-feature-eyebrow">{{ feature.eyebrow }}</span>
            <h3 class="pk-feature-title">{{ feature.title }}</h3>
            <p class="pk-feature-desc">{{ feature.description }}</p>
            <ul class="pk-feature-list">
              <li v-for="point in feature.highlights" :key="point">
                {{ point }}
              </li>
            </ul>
            <a class="pk-feature-link" :href="withBase(feature.ctaHref)">
              {{ feature.ctaLabel }}
            </a>
          </div>

          <div class="pk-feature-media">
            <div class="pk-media-frame">
              <img
                :src="feature.image"
                :alt="feature.imageAlt"
                class="pk-media-img"
                loading="lazy"
                decoding="async"
              />
            </div>
          </div>
        </article>
      </div>
    </section>

    <!-- Framework Ecosystem Grid -->
    <section class="pk-ecosystem-section" aria-labelledby="pk-ecosystem-heading">
      <div class="pk-section-intro">
        <span class="pk-section-eyebrow">Ecosystem Packages</span>
        <h2 id="pk-ecosystem-heading" class="pk-section-title">
          One contract across every Laravel runtime
        </h2>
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
    </section>
  </div>
</template>
