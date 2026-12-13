import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

/** Validate both WordPress's header and the runtime version without executing PHP. */
export function validateRelease(tag, source) {
  const match = /^v((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*))$/.exec(tag);
  if (!match || match[0] !== tag) {
    throw new Error('Release tag must be vMAJOR.MINOR.PATCH with no leading zeros or suffixes.');
  }
  const version = match[1];
  const header = /^\s*\*\s*Version:\s*([^\s]+)\s*$/m.exec(source)?.[1];
  const runtime = /\bdefine\(\s*['"]GHPS_VERSION['"]\s*,\s*['"]([^'"]+)['"]\s*\)/.exec(source)?.[1];
  if (!header || !runtime) {
    throw new Error('Plugin header version and GHPS_VERSION are both required.');
  }
  if (header !== version || runtime !== version) {
    throw new Error(`Tag ${tag} must match header ${header} and runtime ${runtime}.`);
  }
  return version;
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  try {
    const [tag, pluginPath] = process.argv.slice(2);
    if (!tag || !pluginPath || process.argv.length !== 4) {
      throw new Error('Usage: node scripts/validate-release.mjs <tag> <plugin-file>');
    }
    console.log(`Release version verified: ${validateRelease(tag, readFileSync(pluginPath, 'utf8'))}`);
  } catch (error) {
    console.error(error.message);
    process.exitCode = 1;
  }
}
