<script setup lang="ts">
import { ref } from 'vue';
import { useData } from 'vitepress';

const { page } = useData();
const copied = ref(false);
let resetTimer: ReturnType<typeof setTimeout> | null = null;

function extractMarkdownFromDoc(): string {
  const docEl = document.querySelector('.vp-doc');
  if (!docEl) return `# ${page.value.title}\n`;

  const lines: string[] = [];
  const walk = (node: Element) => {
    const tag = node.tagName.toLowerCase();

    if (tag === 'h1' || tag === 'h2' || tag === 'h3' || tag === 'h4') {
      const level = Number(tag[1]);
      const text = (node.textContent ?? '').replace(/#\s*$/, '').trim();
      if (text) lines.push(`${'#'.repeat(level)} ${text}`, '');
      return;
    }

    if (tag === 'p') {
      const text = (node.textContent ?? '').trim();
      if (text) lines.push(text, '');
      return;
    }

    if (tag === 'pre') {
      const codeEl = node.querySelector('code');
      const langMatch = node.parentElement?.className.match(/language-([a-z0-9_-]+)/i);
      const lang = langMatch ? langMatch[1] : '';
      const code = (codeEl?.textContent ?? node.textContent ?? '').trimEnd();
      lines.push(`\`\`\`${lang}`, code, '```', '');
      return;
    }

    if (tag === 'ul' || tag === 'ol') {
      Array.from(node.children).forEach((li, idx) => {
        const prefix = tag === 'ol' ? `${idx + 1}. ` : '- ';
        const text = (li.textContent ?? '').trim();
        if (text) lines.push(`${prefix}${text}`);
      });
      lines.push('');
      return;
    }

    if (tag === 'table') {
      const rows = Array.from(node.querySelectorAll('tr'));
      rows.forEach((tr, rowIdx) => {
        const cells = Array.from(tr.querySelectorAll('th, td')).map((c) =>
          (c.textContent ?? '').trim().replace(/\|/g, '\\|'),
        );
        lines.push(`| ${cells.join(' | ')} |`);
        if (rowIdx === 0) {
          lines.push(`| ${cells.map(() => '---').join(' | ')} |`);
        }
      });
      lines.push('');
      return;
    }

    Array.from(node.children).forEach(walk);
  };

  walk(docEl);
  return lines.join('\n').trim() + '\n';
}

async function copyMarkdown() {
  try {
    const md = extractMarkdownFromDoc();
    await navigator.clipboard.writeText(md);
    copied.value = true;
    if (resetTimer) clearTimeout(resetTimer);
    resetTimer = setTimeout(() => {
      copied.value = false;
    }, 2000);
  } catch {
    copied.value = false;
  }
}
</script>

<template>
  <div class="pk-copy-md">
    <button type="button" class="pk-copy-btn" @click="copyMarkdown">
      <svg
        v-if="!copied"
        width="14"
        height="14"
        viewBox="0 0 16 16"
        fill="none"
        aria-hidden="true"
      >
        <rect x="5.5" y="5.5" width="8" height="8" rx="1.2" stroke="currentColor" stroke-width="1.3" />
        <path
          d="M10.5 5.5V3.7C10.5 3.04 9.96 2.5 9.3 2.5H3.7C3.04 2.5 2.5 3.04 2.5 3.7V9.3C2.5 9.96 3.04 10.5 3.7 10.5H5.5"
          stroke="currentColor"
          stroke-width="1.3"
        />
      </svg>
      <svg
        v-else
        width="14"
        height="14"
        viewBox="0 0 16 16"
        fill="none"
        aria-hidden="true"
      >
        <path
          d="M3 8.5L6.5 12L13 4.5"
          stroke="currentColor"
          stroke-width="1.5"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
      <span>{{ copied ? 'Copied!' : 'Copy as markdown' }}</span>
    </button>
  </div>
</template>

<style scoped>
.pk-copy-md {
  margin-bottom: 20px;
}

.pk-copy-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 4px 0;
  font-size: 12.5px;
  font-weight: 500;
  color: var(--vp-c-text-2);
  background: transparent;
  border: none;
  cursor: pointer;
  transition: color 0.15s ease;
}

.pk-copy-btn:hover {
  color: var(--vp-c-text-1);
}
</style>
