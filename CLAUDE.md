# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

GH Post Sync (`gh-post-sync`) is a WordPress plugin. An editor pastes a github.com blob URL of a Markdown file. The plugin fetches the file and renders it with GitHub's `/markdown` API. It rewrites repo-relative image URLs to raw.githubusercontent.com and fills the editor with the title and HTML. No image bytes are fetched or stored by the plugin. Both editors work; a token permits fetching private Markdown, but raw images must be publicly accessible. It was called `wp-github-fetcher` before 1.0.0.

## Commands

There is no JavaScript build step. Tests run PHP inside WordPress Playground through `npx`; local PHP, Composer, and Docker are not required.

- Run the tests: `tests/run.sh`. It mounts the repo as `wp-content/plugins/gh-post-sync` and runs `tests/test-sync.php` plus `tests/test-settings.php` in `@wp-playground/cli@3.1.66`. That is WP latest and PHP 8.3. The script exits 0 only when the output ends with `ALL TESTS PASSED`. Select a suite with `tests/run.sh sync` or `tests/run.sh settings`. Use `PHP_VERSION=7.4 tests/run.sh` for the minimum supported PHP. Read the `FAIL` lines for individual checks.
- Run WordPress locally for manual or end-to-end checks:
  ```sh
  npx -y @wp-playground/cli@3.1.66 server --port 9411 --login \
    --mount "$PWD:/wordpress/wp-content/plugins/gh-post-sync" \
    --mount "<dir with an mu-plugin>:/wordpress/wp-content/mu-plugins"
  ```
  Put `GH_POST_SYNC_TOKEN` and `GH_POST_SYNC_REPOS` defines in that mu-plugin. Keep it in a temp dir outside the repo. Never pass the token on the command line. `--login` auto-logs in as admin, so requests without the Playground cookie get a 302 first.
- Build the release zip: `./publish.sh`. It writes `../gh-post-sync.zip` with a `gh-post-sync/` folder that holds only `gh-post-sync.php`, `includes/`, `js/`, `images/`, `LICENSE`, `ReadMe.md`, and `ReadMe-zh-CN.md`.

## Architecture

- `gh-post-sync.php` is the plugin header (version lives here) and holds all WordPress wiring:
  - It registers the REST route `POST /wp-json/gh-post-sync/v1/sync {post_id, url}`. Its `permission_callback` requires `edit_post`. No upload capability is needed.
  - It enqueues the editor scripts and passes `window.ghpsData` (last-synced URL, settings URL).
  - It adds the classic Publish-box markup.
  - It adds the Settings > GH Post Sync page, which saves through `admin_post_ghps_save`.
- `includes/class-sync.php` (`GHPS_Sync`) holds all logic. `run()` goes through these steps:
  1. `parse_url`: strict `https://github.com/{o}/{r}/blob/{ref}/{path}.md`.
  2. Allowlist check, before any network call.
  3. Contents API raw fetch, with up to 10 longer ref-prefix retries on 404 for slash-containing branch names.
  4. `split_title`, done on the raw Markdown.
  5. `POST /markdown`, `gfm` mode.
  6. `rewrite_images`: a DOMDocument pass. It removes image-only self-link `<a>` wrappers, preserving captioned links and updating their targets and the `<p>` that only holds an image. It also removes the `<markdown-accessiblity-table>` wrapper (GitHub's spelling).
  7. Rewrite image src and captioned self-link href to raw GitHub URLs, then `wp_kses_post`.

  It returns `{title, html, images, warnings}`. It does not save the post. It only writes `_ghps_source_url` post meta.
- `js/block-editor.js` uses `wp.*` globals and no JSX. It is a `PluginDocumentSettingPanel` that calls `wp.apiFetch`, which adds the nonce. It then runs `rawHandler` → `resetEditorBlocks` and `editPost({title})`. `js/classic-editor.js` uses bundled jQuery. It sets `#title` and writes to TinyMCE or the `#content` textarea.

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
