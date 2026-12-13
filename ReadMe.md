GH Post Sync
---

[简体中文](./ReadMe-zh-CN.md)

Write a blog post as Markdown on GitHub. Pull it into WordPress with one click.

GH Post Sync fetches a Markdown file from GitHub, renders it with GitHub's own Markdown renderer, and fills the post editor with the title and body. It rewrites relative image paths (for example `./images/photo.jpg`) to direct `raw.githubusercontent.com` URLs. GitHub serves the image files; WordPress does not download them or create Media Library attachments.

> This plugin was called **WP Github Fetcher** before version 1.0.0.

![GitHub Sync panel in the block editor](./images/gh-post-sync.png)

## Features

- Imports public Markdown, or private Markdown with a token. Images must be publicly accessible.
- Uses GitHub's renderer: tables, lists, code, and headings are converted to WordPress content. Your theme controls the final appearance.
- Uses GitHub-hosted images directly. Repeated syncs create no local copies.
- Works in the block editor and the classic editor.
- Only logged-in users who can edit the current post can sync.
- Syncing fills the editor. Nothing is saved until you click Save or Publish.

## Requirements

- WordPress 6.6 or later.
- PHP 7.4 or later, with the DOM extension.

## Install

1. Download `gh-post-sync.zip` from the [latest release](https://github.com/D0n9X1n/gh-post-sync/releases/latest).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip, and activate **GH Post Sync**.
3. If you used **WP Github Fetcher** before, deactivate and delete it. Its old endpoint has no access control.

## Set up

Go to **Settings > GH Post Sync**. The page starts with a three-step guide and a **Site check** table. Each requirement says **Ready** or **Needs help**. These are checks of the PHP used by your website, not a server package inventory or a live connection test.

- **Allowed repositories**: one `owner/repo` per line, for example `owner/blog`. Sync refuses every other repository. The list starts empty, so you must add at least one.
- **GitHub token**: needed for private repositories, and it raises GitHub's rate limit from 60 to 5,000 requests per hour. Create a [fine-grained token](https://github.com/settings/personal-access-tokens/new) with read-only **Contents** access to the allowed repositories. The field is write-only. After you save, the page only shows the last 4 characters.

You can set both in `wp-config.php` instead. These constants win over the settings page, even when set to an empty string. An empty token disables the stored token; an empty repository list blocks all syncs:

```php
define( 'GH_POST_SYNC_TOKEN', 'github_pat_...' );
define( 'GH_POST_SYNC_REPOS', 'owner/blog' ); // Separate several with commas or new lines.
```

## Use

1. Open a post.
2. Paste the file's GitHub URL, for example `https://github.com/owner/repo/blob/master/docs/post.md`:
   - **Block editor**: in the **GitHub Sync** panel of the post sidebar.
   - **Classic editor**: in the **Publish** box.
3. Click **Sync from GitHub**. If the post already has content, confirm that you want to replace it.
4. Review the post, then save or publish.

The post remembers its URL, so the next sync is one click. Branch names containing slashes are supported through up to 10 additional path/ref attempts. Commit-SHA URLs avoid ambiguous branch paths.

This is a manual, one-way import. It does not publish automatically, watch GitHub pushes, or read YAML front matter. Authors who can sync can read every allowed repository through the configured token. Only allow repositories you intend them to access. A server-side token can fetch private Markdown, but it does not make private images accessible to readers. The plugin never inserts tokens or temporary signed URLs into posts. Use publicly accessible repositories for GitHub-hosted images.

### How the title is chosen

- A heading on the first line becomes the post title and is removed from the body. Both styles work: `# Title`, or `Title` with `===` or `---` on the next line.
- Otherwise the file name, without `.md`, is the title.

### Images

- Relative paths are resolved against the Markdown file's folder. A path that starts with `/` is resolved against the repository root.
- Paths outside the repository and empty image paths are removed with a warning.
- Images are not downloaded or checked by the plugin. Missing or private images will remain inaccessible to readers.
- The raw URL keeps the branch, tag, or commit from the source URL. Branch images can change after a GitHub update; commit-SHA URLs pin a version.
- Absolute image URLs (for example `https://...`) are left as they are.

For `https://github.com/owner/blog/blob/master/docs/post.md`, `./images/photo.jpg` becomes:

```text
https://raw.githubusercontent.com/owner/blog/master/docs/images/photo.jpg
```

## When something goes wrong

Sync errors open a **Could not sync** window in both editors. Your current post is left unchanged when the request fails. The window explains what to do next. Open **Technical details** or click **Copy details** to share the error code and HTTP status with your site administrator. Raw server pages, stack traces, and tokens are never included.

If **HTML reader** says **Needs help**, click **Install dependency** on the settings page. This only shows commands; it never runs them. The commands are examples for a server administrator using Debian or Ubuntu, matched to the website's PHP version. PHP-FPM and Apache use different reload commands. If the PHP service is unknown, the page asks you to check with your host.

For example, on Ubuntu with PHP 8.3 and PHP-FPM:

```sh
sudo apt-get update &&
sudo apt-get install --no-remove php8.3-xml &&
sudo systemctl reload php8.3-fpm
```

Run commands on the VM, not in WordPress. The terminal may use a different PHP version from the website. Ask your host if you are unsure, or if server policy disables DOM. Reload the settings page after the server change. **Copy commands** and **Copy details** offer selectable text if clipboard access is unavailable.

## Develop

There is no build step. Tests run inside [WordPress Playground](https://github.com/WordPress/wordpress-playground), so you need Node.js but not PHP:

```sh
tests/run.sh                 # all suites
tests/run.sh sync            # sync suite only
tests/run.sh settings        # configuration suite only
tests/run.sh dependencies    # real WordPress with DOMDocument disabled
WP_VERSION=6.6 PHP_VERSION=7.4 tests/run.sh  # minimum supported versions
node --test tests/*.test.mjs # release guard and error-dialog tests
```

To build the release zip:

```sh
./publish.sh   # writes ../gh-post-sync.zip
```

## Release

CI boots real WordPress, activates the plugin, and runs its REST and settings integration tests on WordPress **6.6 and latest**, each with PHP **7.4 and 8.3**. GitHub responses are fixtures; WordPress itself is not mocked. Every combination must pass before publishing.

To release a new stable version:

1. Update both `Version:` and `GHPS_VERSION` in `gh-post-sync.php` in a reviewed pull request.
2. Merge only after all checks pass. Check out the verified merge commit.
3. Push a matching stable tag (for example):

```sh
git tag -a v1.0.1 -m "GH Post Sync 1.0.1"
git push origin v1.0.1
```

The **Release** workflow runs automatically for pushed `v*` tags. It rejects tags that are not `vMAJOR.MINOR.PATCH`, or do not match both plugin versions. It calls the same four-way WordPress CI matrix and publishes only the tested artifact from that run.

The release includes `gh-post-sync.zip` and `SHA256SUMS`. Download both into one folder, then verify with `sha256sum -c SHA256SUMS` (or `shasum -a 256 -c SHA256SUMS` on macOS). Upload the plugin ZIP—not GitHub's generated source-code archive—to WordPress.

Branch and pull-request pushes never publish releases. Test jobs have read-only repository access; only the publish job has `contents: write`. Re-running a tag workflow refuses an existing release or draft instead of overwriting it. If publication fails partway, inspect any draft before retrying; the workflow never deletes or replaces an existing release automatically.

## License

MIT. See [LICENSE](./LICENSE).
