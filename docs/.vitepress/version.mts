import { execSync } from 'child_process';

export function getVersion(): string {
  try {
    const tag = execSync('git describe --tags --abbrev=0', { stdio: ['ignore', 'pipe', 'ignore'] })
      .toString()
      .trim();
    return tag.replace(/^v/, '');
  } catch {
    return '0.x';
  }
}
