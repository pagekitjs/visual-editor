import { defineConfig, type DefaultTheme } from 'vitepress';
import tabsPlugin from '@red-asuka/vitepress-plugin-tabs';
import llmstxt from 'vitepress-plugin-llms';
import { getVersion } from './version.mts';

const version = getVersion();

const sharedSidebarGroups: DefaultTheme.SidebarItem[] = [
  {
    text: 'Frontend Studio (Vue)',
    collapsed: true,
    items: [
      { text: 'Overview', link: '/vue/overview' },
      { text: 'HTTP Bridge & Media', link: '/vue/bridge' },
      { text: 'Preview Runtime', link: '/vue/preview-runtime' },
    ],
  },
  {
    text: 'Architecture & Spec',
    collapsed: true,
    items: [
      { text: 'Monorepo Architecture', link: '/shared/architecture' },
      { text: 'Spec Contracts', link: '/shared/spec-contracts' },
      { text: 'Security Invariants', link: '/shared/security' },
    ],
  },
];

const phpSidebar: DefaultTheme.SidebarItem[] = [
  {
    text: 'Getting Started',
    collapsed: false,
    items: [
      { text: 'Installation', link: '/php/installation' },
      { text: 'Configuration', link: '/php/configuration' },
      { text: 'Host Contracts', link: '/php/host-contracts' },
    ],
  },
  {
    text: 'Themes & Blocks',
    collapsed: false,
    items: [
      { text: 'Theme Creation', link: '/php/themes' },
      { text: 'Theme Manifest & Assets', link: '/php/theme-manifest' },
      { text: 'Blocks & Sections', link: '/php/blocks-and-sections' },
      { text: 'Schema Reference', link: '/php/schema-reference' },
    ],
  },
  {
    text: 'Digging Deeper',
    collapsed: false,
    items: [
      { text: 'Extending Studio', link: '/php/extending' },
      { text: 'Custom Liquid Drops', link: '/php/liquid-drops' },
      { text: 'Media, Navigation & Security', link: '/php/media-and-navigation' },
    ],
  },
  ...sharedSidebarGroups,
];

const goSidebar: DefaultTheme.SidebarItem[] = [
  {
    text: 'Getting Started',
    collapsed: false,
    items: [
      { text: 'Installation', link: '/go/installation' },
      { text: 'Configuration', link: '/go/configuration' },
    ],
  },
  {
    text: 'Themes & Blocks',
    collapsed: false,
    items: [
      { text: 'Theme Creation', link: '/go/themes' },
      { text: 'Blocks & Sections', link: '/go/blocks-and-sections' },
      { text: 'Schema Reference', link: '/go/schema-reference' },
    ],
  },
  ...sharedSidebarGroups,
];

const rustSidebar: DefaultTheme.SidebarItem[] = [
  {
    text: 'Getting Started',
    collapsed: false,
    items: [
      { text: 'Installation', link: '/rust/installation' },
      { text: 'Configuration', link: '/rust/configuration' },
    ],
  },
  {
    text: 'Themes & Blocks',
    collapsed: false,
    items: [
      { text: 'Theme Creation', link: '/rust/themes' },
      { text: 'Blocks & Sections', link: '/rust/blocks-and-sections' },
      { text: 'Schema Reference', link: '/rust/schema-reference' },
    ],
  },
  ...sharedSidebarGroups,
];

const sharedStandaloneSidebar: DefaultTheme.SidebarItem[] = [
  {
    text: 'Frontend Studio (Vue)',
    collapsed: false,
    items: [
      { text: 'Overview', link: '/vue/overview' },
      { text: 'HTTP Bridge & Media', link: '/vue/bridge' },
      { text: 'Preview Runtime', link: '/vue/preview-runtime' },
    ],
  },
  {
    text: 'Architecture & Spec',
    collapsed: false,
    items: [
      { text: 'Monorepo Architecture', link: '/shared/architecture' },
      { text: 'Spec Contracts', link: '/shared/spec-contracts' },
      { text: 'Security Invariants', link: '/shared/security' },
    ],
  },
  {
    text: 'Framework Guides',
    collapsed: false,
    items: [
      { text: 'Laravel PHP', link: '/php/installation' },
      { text: 'Laravel Go', link: '/go/installation' },
      { text: 'Laravel Rust', link: '/rust/installation' },
    ],
  },
];

// https://vitepress.dev/reference/site-config
export default defineConfig({
  base: process.env.DOCS_BASE ?? '/',
  title: 'Pagekit Studio',
  description: 'Visual theme & document studio for Laravel PHP, Laravel Go, Laravel Rust, and Vue 3.',
  appearance: 'dark',
  lastUpdated: true,

  head: [
    ['link', { rel: 'preconnect', href: 'https://fonts.googleapis.com' }],
    ['link', { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' }],
    [
      'link',
      {
        rel: 'stylesheet',
        href: 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap',
      },
    ],
  ],

  themeConfig: {
    // Custom property consumed by FrameworkSwitcher.vue
    studioVersion: version,

    outline: {
      level: [2, 3],
      label: 'ON THIS PAGE',
    },

    search: {
      provider: 'local',
    },

    nav: [
      { text: 'Docs', link: '/php/installation', activeMatch: '^/(php|go|rust)/' },
      { text: 'Vue Studio', link: '/vue/overview', activeMatch: '^/vue/' },
      { text: 'Architecture', link: '/shared/architecture', activeMatch: '^/shared/' },
    ],

    sidebar: {
      '/php/': phpSidebar,
      '/go/': goSidebar,
      '/rust/': rustSidebar,
      '/vue/': sharedStandaloneSidebar,
      '/shared/': sharedStandaloneSidebar,
    },

    socialLinks: [{ icon: 'github', link: 'https://github.com/pagekitjs/visual-editor' }],

    footer: {
      message: 'Released under the MIT License.',
      copyright: 'Copyright © 2026 Pagekit Studio',
    },
  } as DefaultTheme.Config & { studioVersion: string },

  markdown: {
    config: (md) => {
      tabsPlugin(md);
    },
  },

  vite: {
    plugins: [llmstxt()],
  },

  sitemap: {
    hostname: 'https://docs.pagekit.studio',
  },
});
