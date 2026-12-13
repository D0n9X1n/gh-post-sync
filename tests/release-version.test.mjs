import test from 'node:test';
import assert from 'node:assert/strict';
import { validateRelease } from '../scripts/validate-release.mjs';

const source = (header = '1.0.0', constant = header) => `<?php
/**
 * Plugin Name: GH Post Sync
 * Version: ${header}
 */
define( 'GHPS_VERSION', '${constant}' );
`;

test('accepts a stable tag matching both plugin versions', () => {
  assert.equal(validateRelease('v1.0.0', source()), '1.0.0');
});
test('accepts a future stable release', () => {
  assert.equal(validateRelease('v12.34.56', source('12.34.56')), '12.34.56');
});
for (const tag of ['1.0.0', 'v1.0', 'v01.0.0', 'v1.0.0-rc.1', 'v1.0.0+build', 'refs/tags/v1.0.0', 'v1.0.0\n', 'v1.0.0 extra']) {
  test(`rejects invalid stable tag ${JSON.stringify(tag)}`, () => {
    assert.throws(() => validateRelease(tag, source()), /tag/i);
  });
}
test('rejects tag/header mismatch', () => {
  assert.throws(() => validateRelease('v1.0.1', source()), /match/i);
});
test('rejects runtime/header mismatch', () => {
  assert.throws(() => validateRelease('v1.0.0', source('1.0.0', '0.0.5')), /match/i);
});
test('requires a plugin header', () => {
  assert.throws(() => validateRelease('v1.0.0', "<?php define('GHPS_VERSION', '1.0.0');"), /version/i);
});
test('requires the runtime version', () => {
  assert.throws(() => validateRelease('v1.0.0', '/**\n * Version: 1.0.0\n */'), /version/i);
});
