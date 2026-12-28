import fs from 'node:fs';
import path from 'node:path';
import { execSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const vuePkgPath = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '../../packages/vue/package.json',
);

/**
 * Resolve the current `@pagekitjs/visual-studio` release version for the docs
 * navbar badge. Prefers `packages/vue/package.json` (kept up to date by
 * Changesets on every release) and falls back to the latest git tag.
 */
export function getVersion(): string {
  try {
    const raw = JSON.parse(fs.readFileSync(vuePkgPath, 'utf8')) as { version?: string };
    const version = raw.version?.trim();
    if (version) {
      return `v${version.replace(/^v/, '')}`;
    }
  } catch {
    // Fall through to git tag lookup
  }

  try {
    const tag = execSync('git describe --tags --abbrev=0', { stdio: ['ignore', 'pipe', 'ignore'] })
      .toString()
      .trim();
    const cleaned = tag.replace(/^@[^@]+@/, '').replace(/^v/, '');
    return cleaned ? `v${cleaned}` : 'v0.x';
  } catch {
    return 'v0.x';
  }
}
