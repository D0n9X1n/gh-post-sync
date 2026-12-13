# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

GH Post Sync (`gh-post-sync`) is a WordPress plugin. An editor pastes a github.com blob URL of a Markdown file. The plugin fetches the file and renders it with GitHub's `/markdown` API. It rewrites repo-relative image URLs to raw.githubusercontent.com and fills the editor with the title and HTML. No image bytes are fetched or stored by the plugin. Both editors work; a token permits fetching private Markdown, but raw images must be publicly accessible. It was called `wp-github-fetcher` before 1.0.0.

## Commands

There is no JavaScript build step. Tests run PHP inside WordPress Playground through `npx`; local PHP, Composer, and Docker are not required.

- Run the tests: `tests/run.sh`. It mounts the repo as `wp-content/plugins/gh-post-sync` and runs `tests/test-sync.php` plus `tests/test-settings.php` and `tests/test-dependencies.php` in `@wp-playground/cli@3.1.66`. That is WP latest and PHP 8.3. The script exits 0 only when every selected suite exits successfully and its output contains an exact `ALL TESTS PASSED` line; the marker need not be the final line. Select a suite with `tests/run.sh sync` or `tests/run.sh settings`. `tests/run.sh dependencies` disables DOMDocument in actual WordPress and verifies a safe early error with no HTTP/post mutations. Use `WP_VERSION=6.6 PHP_VERSION=7.4 tests/run.sh` for the minimum supported pair. Each suite boots WordPress and logs its actual version. Read the `FAIL` lines for individual checks.
- Run WordPress locally for manual or end-to-end checks:
  ```sh
  npx -y @wp-playground/cli@3.1.66 server --port 9411 --login \
    --mount "$PWD:/wordpress/wp-content/plugins/gh-post-sync" \
    --mount "<dir with an mu-plugin>:/wordpress/wp-content/mu-plugins"
  ```
  Put `GH_POST_SYNC_TOKEN` and `GH_POST_SYNC_REPOS` defines in that mu-plugin. Keep it in a temp dir outside the repo. Never pass the token on the command line. `--login` auto-logs in as admin, so requests without the Playground cookie get a 302 first.
- Build the release zip: `./publish.sh`. It writes `../gh-post-sync.zip` with a `gh-post-sync/` folder that holds only `gh-post-sync.php`, `includes/`, `js/`, `images/`, `LICENSE`, `ReadMe.md`, and `ReadMe-zh-CN.md`.

## Release pipeline

- `.github/workflows/tests.yml` is reusable via `workflow_call` and also runs on branch pushes/PRs. Its matrix is WP 6.6/latest × PHP 7.4/8.3. Only latest/8.3 uploads the canonical ZIP and checksum, avoiding artifact-name collisions.
- `.github/workflows/release.yml` runs only on pushed `v*` tags. Tag validation precedes reusable WordPress tests. Publishing waits for all matrix legs and uses their same-run artifact, checking its SHA-256 and packaged version again.
- `node --test tests/*.test.mjs` runs error-feedback and release-guard tests. `tests/release-version.test.mjs` tests `scripts/validate-release.mjs`. The CLI is `node scripts/validate-release.mjs <tag> <plugin-file>`. It rejects non-stable tags and disagreements with either the header or `GHPS_VERSION`.
- After approved merge and exact-head checks, push an annotated `vMAJOR.MINOR.PATCH` tag to trigger the release. Never publish manually as a shortcut past a failed workflow. Existing releases/drafts block reruns; no clobber or automated deletion.
- Only the publish job receives `contents: write`. It publishes `gh-post-sync.zip` plus `SHA256SUMS`.

## Architecture

- `gh-post-sync.php` is the plugin header (version lives here) and holds all WordPress wiring:
  - It registers the REST route `POST /wp-json/gh-post-sync/v1/sync {post_id, url}`. Its `permission_callback` requires `edit_post`. No upload capability is needed.
  - It enqueues the editor scripts and passes `window.ghpsData` (last-synced URL, settings URL).
  - It adds the classic Publish-box markup.
  - It adds the Settings > GH Post Sync page, which saves through `admin_post_ghps_save`.
- `includes/class-sync.php` (`GHPS_Sync`) holds all logic. `run()` goes through these steps:
  1. `parse_url`: strict `https://github.com/{o}/{r}/blob/{ref}/{path}.md`.
  2. Allowlist check, before any network call.
  3. Shared `GHPS_Status::check()` dependency guard, then contents API raw fetch, with up to 10 longer ref-prefix retries on 404 for slash-containing branch names.
  4. `split_title`, done on the raw Markdown.
  5. `POST /markdown`, `gfm` mode.
  6. `rewrite_images`: a DOMDocument pass. It removes image-only self-link `<a>` wrappers, preserving captioned links and updating their targets and the `<p>` that only holds an image. It also removes the `<markdown-accessiblity-table>` wrapper (GitHub's spelling).
  7. Rewrite image src and captioned self-link href to raw GitHub URLs, then `wp_kses_post`.

  It returns `{title, html, images, warnings}`. It does not save the post. It only writes `_ghps_source_url` post meta.
- `js/block-editor.js` uses `wp.*` globals and no JSX. It is a `PluginDocumentSettingPanel` that calls `wp.apiFetch`, which adds the nonce. It then runs `rawHandler` → `resetEditorBlocks` and `editPost({title})`. `js/classic-editor.js` uses bundled jQuery. It sets `#title` and writes to TinyMCE or the `#content` textarea.

- `includes/class-status.php` supplies both the early sync guard and Settings page runtime rows. Detect usable DOM methods, not just class existence: PHP `disable_classes` can leave a class name without its methods. The status UI shows VM instructions but must never execute commands.
- `js/feedback.js` owns the native WordPress error Modal for both editors and whitelists diagnostic codes. Never display raw server messages, response bodies, request URLs, or stacks. `js/settings.js` only handles disclosures/copy fallback. Classic screens need both the `wp-components` script and stylesheet.

## Rules that are easy to break

- **Token.** `GH_POST_SYNC_TOKEN` wins over the `ghps_token` option even when defined as an empty string. The option is saved with autoload off through `GHPS_Sync::save_token()`. The token goes only to `api.github.com`. It must never reach a response, a script, or the settings page, which shows only the last 4 characters. Tests assert this.
- **Allowlist.** `GH_POST_SYNC_REPOS` wins over the `ghps_repos` option. An empty list denies every repo. Authors can import from all allowed repos, but cannot use the site token against repositories outside that list.
- **Outbound HTTP.** Use only `wp_safe_remote_get`/`wp_safe_remote_post`. GitHub needs a `User-Agent`; authenticated requests disable redirects.
- **Images.** Return one `{path,url}` record per unique resolved image. No media sideloading, attachment metadata, image-download requests, or credential-bearing image URLs.
- **Image paths.**
  - Relative paths resolve against the Markdown file's folder. A leading `/` means the repo root.
  - A path that climbs above the root is skipped with a warning and never fetched.
  - Absolute URLs, `//`, `data:`, and `#` are left alone. GitHub rewrites external images to `camo.githubusercontent.com`.
- **Test stubs.** GitHub is stubbed with `pre_http_request`, matched on exact URLs. A new request URL needs a matching stub; unknown contents requests return 404, and other unknown requests return `WP_Error`. Fixtures are synthetic. `tests/fixtures/post.html` is real `/markdown` output for `post.md`. Do not commit content from the private sample repo.

## Contributing

From `.github/CONTRIBUTING.md`: open an issue (label `enhancement`) before you start a new feature or change. Then open a PR from a feature branch. Use the PR template: `Issue Fixed #`, then "Proposed Changes".
