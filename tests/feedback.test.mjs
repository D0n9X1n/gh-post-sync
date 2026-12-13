import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

function feedback() {
  const context = { window: {}, wp: { i18n: { __: (s) => s } } };
  context.window.wp = context.wp;
  vm.runInNewContext(readFileSync(new URL('../js/feedback.js', import.meta.url), 'utf8'), context);
  return context.window.ghpsFeedback;
}

test('missing dependency gives a simple reason and setup action', () => {
  const d = feedback().describe({ code: 'ghps_missing_dependency', data: { status: 503, missing: ['html'] } });
  assert.match(d.reason, /HTML reader/);
  assert.equal(d.setup, true);
  assert.match(d.details, /ghps_missing_dependency/);
  assert.match(d.details, /503/);
});
for (const code of ['ghps_bad_url', 'ghps_repo_not_allowed', 'ghps_github_401', 'ghps_github_404', 'ghps_github_403', 'ghps_github_429', 'rest_forbidden']) {
  test(`${code} has a useful plain-language explanation`, () => {
    const d = feedback().describe({ code, message: '<p>private raw server content</p>' });
    assert.ok(d.reason.length > 10 && d.next.length > 10);
    assert.ok(!JSON.stringify(d).includes('private raw server'));
  });
}
for (const code of ['ghps_missing_dependency', 'ghps_repo_not_allowed', 'ghps_github_401']) {
  test(`${code} sends non-admin editors to their administrator`, () => {
    const d = feedback().describe({ code }, false);
    assert.doesNotMatch(d.next, /Open setup/);
    assert.match(d.next, /site administrator/);
    assert.match(feedback().describe({ code }, true).next, /Open setup/);
  });
}
test('unknown HTML responses and secret-bearing codes are not displayed or copied', () => {
  const secret = 'github_pat_private_value';
  const d = feedback().describe({ code: secret, message: '<html>trace token=' + secret + '</html>', data: { status: 'token=' + secret, missing: [secret] } });
  assert.equal(d.code, 'ghps_unexpected_response');
  assert.ok(!JSON.stringify(d).includes(secret));
  assert.ok(!JSON.stringify(d).includes('<html>'));
});
test('malformed success is rejected before editor changes', () => {
  for (const res of [null, {}, {title: 'Title'}, {title: 7, html: 'Body'}, {title: 'T', html: 2}]) {
    assert.throws(() => feedback().validateResponse(res));
  }
  assert.doesNotThrow(() => feedback().validateResponse({title: 'Title', html: '<p>Body</p>'}));
});
