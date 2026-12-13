<?php
/**
 * gh-post-sync test suite. Runs inside WordPress Playground via tests/run.sh.
 * GitHub is stubbed with pre_http_request; no network calls are made.
 */
require '/wordpress/wp-load.php';
echo 'WordPress ' . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION . " loaded\n";
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$activated = activate_plugin( 'gh-post-sync/gh-post-sync.php' );
if ( is_wp_error( $activated ) ) { echo 'FAIL activate: ' . $activated->get_error_message() . "\n"; exit( 1 ); }
do_action( 'rest_api_init' );

$fails = 0; $count = 0;
function check( $cond, $name ) {
	global $fails, $count; $count++;
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) { $fails++; }
}

$dir = __DIR__ . '/fixtures';
$md  = file_get_contents( "$dir/post.md" );
$html = file_get_contents( "$dir/post.html" );
$GLOBALS['ghps_calls'] = array();
$GLOBALS['ghps_render_override'] = null;
$GLOBALS['ghps_response_status'] = 200;
$GLOBALS['ghps_retry_error'] = false;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $md, $html ) {
	$GLOBALS['ghps_calls'][] = array( 'url' => $url, 'args' => $args );
	$ok = function ( $body, $type = 'text/plain' ) {
		return array( 'headers' => array( 'content-type' => $type ), 'body' => $body, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	};
	$base = 'https://api.github.com/repos/me/blog/contents/';
	if ( $GLOBALS['ghps_retry_error'] && false !== strpos( $url, 'ref=master%2Fdocs' ) ) { return array( 'headers' => array(), 'body' => '{}', 'response' => array( 'code' => 429 ), 'cookies' => array() ); }
	if ( $GLOBALS['ghps_response_status'] !== 200 ) {
		return array( 'headers' => array( 'x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => '1800000000' ), 'body' => '{}', 'response' => array( 'code' => $GLOBALS['ghps_response_status'] ), 'cookies' => array() );
	}
	if ( $url === $base . 'docs/Blogs/post.md?ref=master' || $url === $base . 'docs/Blogs/post.md?ref=feature%2Farticle' ) { return $ok( $md ); }
	if ( $url === $base . 'docs/Blogs/%E6%A0%87%E9%A2%98.md?ref=master' ) { return $ok( 'Headingless body.' ); }
	if ( $url === 'https://api.github.com/markdown' ) { return $ok( $GLOBALS['ghps_render_override'] ?? $html, 'text/html' ); }
	if ( $url === $base . 'docs/Blogs/html-title.md?ref=master' ) { return $ok( "# <img src=x onerror=alert(1)> Hi &amp; <b>bold</b>\n\nBody" ); }
	if ( 0 === strpos( $url, $base ) ) {
		return array( 'headers' => array(), 'body' => '{"message":"Not Found"}', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null );
	}
	return new WP_Error( 'unexpected', "unexpected request $url" );
}, 10, 3 );

// --- URL parsing ---
$p = GHPS_Sync::parse_url( 'https://github.com/me/blog/blob/master/docs/Blogs/post.md' );
check( ! is_wp_error( $p ) && 'me' === $p['owner'] && 'blog' === $p['repo'] && 'master' === $p['ref'] && 'docs/Blogs/post.md' === $p['path'], 'parse_url: blob URL' );
$p = GHPS_Sync::parse_url( 'https://github.com/owner/blog/blob/master/docs/Blogs/%E5%A6%82%E4%BD%95.md' );
check( ! is_wp_error( $p ) && 'docs/Blogs/如何.md' === $p['path'], 'parse_url: decodes percent-encoded CJK path' );
foreach ( array( 'http://github.com/a/b/blob/m/x.md', 'https://evil.com/github.com/a/b/blob/m/x.md', 'https://github.com.evil.com/a/b/blob/m/x.md', 'https://github.com/a/b/tree/m/x.md', 'https://github.com/a/b/blob/m/x.txt', 'https://127.0.0.1/?github.com/a/b/', 'https://github.com/a/b/blob/m/../x.md' ) as $bad ) {
	check( is_wp_error( GHPS_Sync::parse_url( $bad ) ), "parse_url rejects $bad" );
}

// --- title extraction ---
$t = GHPS_Sync::split_title( "Watching the aurora\n---\n\nIntro", 'x' );
check( 'Watching the aurora' === $t['title'] && 0 === strpos( $t['body'], "\nIntro" ), 'split_title: setext ---' );
check( 'Hello' === GHPS_Sync::split_title( "# Hello\n\nBody", 'x' )['title'], 'split_title: ATX #' );
check( 'Hi' === GHPS_Sync::split_title( "Hi\n===\nBody", 'x' )['title'], 'split_title: setext ===' );
$t = GHPS_Sync::split_title( "Body only\n\nmore", 'my-post' );
check( 'my-post' === $t['title'] && "Body only\n\nmore" === $t['body'], 'split_title: falls back to file name, body intact' );
check( 'T' === GHPS_Sync::split_title( "\xEF\xBB\xBF# T\nB", 'x' )['title'], 'split_title: ignores UTF-8 BOM' );
check( 'Learn C#' === GHPS_Sync::split_title( "# Learn C#\nB", 'x' )['title'], 'split_title: keeps # that is part of the title' );
check( 'Closed' === GHPS_Sync::split_title( "# Closed ##\nB", 'x' )['title'], 'split_title: strips ATX closing sequence' );
check( 'Two' === GHPS_Sync::split_title( "## Two\nB", 'x' )['title'], 'split_title: level-2 ATX heading' );
check( 'Only' === GHPS_Sync::split_title( "# Only", 'x' )['title'], 'split_title: title-only file' );
check( '#hashtag' === GHPS_Sync::split_title( "#hashtag\n\nB", '#hashtag' )['title'] && 0 === strpos( GHPS_Sync::split_title( "#hashtag\n\nB", 'f' )['body'], '#hashtag' ), 'split_title: #word is not a heading' );

check( 'Friendly' === GHPS_Sync::split_title( 'No heading.', '<b>Friendly</b>' )['title'], 'Fallback title is plain text' );
check( is_wp_error( GHPS_Sync::parse_url( 'https://github.com/me/blog/blob//post.md' ) ), 'Empty ref rejected' );

// --- full sync via REST ---
$admin = wp_insert_user( array( 'user_login' => 'adm', 'user_pass' => 'x', 'role' => 'administrator' ) );
$sub   = wp_insert_user( array( 'user_login' => 'sub', 'user_pass' => 'x', 'role' => 'subscriber' ) );
$contrib = wp_insert_user( array( 'user_login' => 'con', 'user_pass' => 'x', 'role' => 'contributor' ) );
wp_set_current_user( $admin );
$post_id = wp_insert_post( array( 'post_title' => 'draft', 'post_status' => 'draft' ) );
define( 'GH_POST_SYNC_TOKEN', 'secret-token-123' );

// --- repo allowlist (empty denies everything) ---
function sync_req0( $post_id, $url ) { $r = new WP_REST_Request( 'POST', '/gh-post-sync/v1/sync' ); $r->set_param( 'post_id', $post_id ); $r->set_param( 'url', $url ); return rest_do_request( $r ); }
check( 403 === sync_req0( $post_id, 'https://github.com/me/blog/blob/master/docs/Blogs/post.md' )->get_status(), 'Allowlist: empty list denies' );
update_option( 'ghps_repos', "other/repo\nMe/Blog" );
check( 403 === sync_req0( $post_id, 'https://github.com/me/secret/blob/master/docs/Blogs/post.md' )->get_status(), 'Allowlist: repo not on list denied' );
check( 0 === count( array_filter( $GLOBALS['ghps_calls'], function ( $c ) { return false !== strpos( $c['url'], 'me/secret' ); } ) ), 'Allowlist: denied repo never fetched' );

function sync_req( $post_id, $url ) {
	$r = new WP_REST_Request( 'POST', '/gh-post-sync/v1/sync' );
	$r->set_param( 'post_id', $post_id ); $r->set_param( 'url', $url );
	return rest_do_request( $r );
}
$url = 'https://github.com/me/blog/blob/master/docs/Blogs/post.md';
$res = sync_req( $post_id, $url );
$d = $res->get_data();
check( 200 === $res->get_status(), 'REST sync: 200 for admin (got ' . $res->get_status() . ')' );
check( 'Watching the aurora' === ( $d['title'] ?? null ), 'REST sync: title from setext heading' );
$h = $d['html'] ?? '';
check( false === strpos( $h, 'Watching the aurora' ), 'REST sync: title removed from body' );
$atts = get_posts( array( 'post_type' => 'attachment', 'post_parent' => $post_id, 'numberposts' => -1, 'post_status' => 'any' ) );
check( 0 === count( $atts ), 'No WordPress attachments created' );
check( 2 === count( $GLOBALS['ghps_calls'] ), 'Only Markdown fetch and render; no image requests' );
check( array( 'https://raw.githubusercontent.com/me/blog/master/docs/Blogs/images/a.jpg', 'https://raw.githubusercontent.com/me/blog/master/docs/Blogs/images/b.png' ) === array_column( $d['images'], 'url' ), 'Images use raw GitHub URLs' );
check( false === strpos( $h, '/wp-content/uploads/' ) && false === strpos( $h, 'wp-image-' ), 'No local media URLs or attachment classes' );
check( false === strpos( $h, './images/' ) && false === strpos( $h, '"images/b.png' ), 'REST sync: no relative image paths left' );
check( false === strpos( $h, 'target="_blank"' ), 'REST sync: GitHub <a> wrappers around images removed' );
check( 0 === preg_match( '#<p[^>]*>\s*<img[^>]*>\s*</p>#', $h ), 'REST sync: images not wrapped in their own <p> (avoids empty paragraph blocks)' );
check( false !== strpos( $h, '<table' ) && false !== strpos( $h, '<td>|Bz|</td>' ), 'REST sync: table kept, escaped pipe is one cell' );
check( false === strpos( $h, 'markdown-accessiblity-table' ), 'REST sync: GitHub table wrapper removed' );
check( false !== strpos( $h, '<h1' ) && false !== strpos( $h, '<code' ), 'REST sync: headings and code kept' );
check( 1 === count( array_filter( $d['warnings'] ?? array(), function ( $w ) { return false !== strpos( $w, 'passwd' ); } ) ), 'REST sync: warning for path escaping the repo' );
check( false === strpos( $h, 'passwd' ), 'REST sync: skipped image removed from HTML (no broken <img>)' );
check( 2 === count( $d['images'] ), 'Two image URLs updated' );
check( false === strpos( wp_json_encode( $d ), 'secret-token-123' ), 'REST sync: token not in response' );
$auth = array_filter( $GLOBALS['ghps_calls'], function ( $c ) { return 0 === strpos( $c['url'], 'https://api.github.com/repos/' ); } );
check( count( $auth ) > 0 && count( $auth ) === count( array_filter( $auth, function ( $c ) { return 'Bearer secret-token-123' === ( $c['args']['headers']['Authorization'] ?? '' ); } ) ), 'REST sync: token sent to GitHub contents API' );
check( 0 === count( array_filter( $GLOBALS['ghps_calls'], function ( $c ) { return false !== strpos( $c['url'], 'passwd' ); } ) ), 'REST sync: escaping path never fetched' );
check( $url === get_post_meta( $post_id, '_ghps_source_url', true ), 'REST sync: source URL saved to post meta' );
check( 'draft' === get_post( $post_id )->post_title, 'REST sync: post itself not modified (no auto-save)' );

// --- title is plain text ---
$res_t = sync_req( $post_id, 'https://github.com/me/blog/blob/master/docs/Blogs/html-title.md' );
$tt = $res_t->get_data()['title'] ?? '';
check( 200 === $res_t->get_status() && false === strpos( $tt, '<' ) && false !== strpos( $tt, 'Hi' ), 'Title: HTML stripped to plain text (got ' . $tt . ')' );

// --- re-sync remains a link-only operation ---
$res2 = sync_req( $post_id, $url );
$atts2 = get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1, 'post_status' => 'any' ) );
check( 200 === $res2->get_status() && 0 === count( $atts2 ), 'Re-sync creates no attachments' );
check( $d['images'] === $res2->get_data()['images'], 'Re-sync produces the same raw URLs' );

// --- errors and permissions ---
$res = sync_req( $post_id, 'https://github.com/me/blog/blob/master/missing.md' );
check( 404 === $res->get_status(), 'Missing file: 404 passed through (got ' . $res->get_status() . ')' );
$res = sync_req( $post_id, 'https://127.0.0.1/?github.com/a/b/' );
check( 400 === $res->get_status(), 'Bad URL: 400' );
wp_set_current_user( $sub );
check( 403 === sync_req( $post_id, $url )->get_status(), 'Subscriber: 403' );
$own_draft = wp_insert_post( array( 'post_title' => 'Contributor draft', 'post_status' => 'draft', 'post_author' => $contrib ) );
wp_set_current_user( $contrib );
check( current_user_can( 'edit_post', $own_draft ) && ! current_user_can( 'upload_files' ), 'Contributor can edit own draft but cannot upload' );
check( 200 === sync_req( $own_draft, $url )->get_status(), 'Contributor own draft does not require upload_files' );
check( 403 === sync_req( $post_id, $url )->get_status(), 'Contributor cannot sync another author draft' );
wp_set_current_user( 0 );
check( 401 === sync_req( $post_id, $url )->get_status(), 'Logged out: 401' );

// --- regressions from review ---
wp_set_current_user( $admin );
$res = sync_req( $post_id, 'https://github.com/me/blog/blob/feature/article/docs/Blogs/post.md' );
check( 200 === $res->get_status(), 'Slash-containing branch resolves' );
check( 'https://raw.githubusercontent.com/me/blog/feature/article/docs/Blogs/images/a.jpg' === ( $res->get_data()['images'][0]['url'] ?? '' ), 'Raw URL preserves slash-containing ref' );
$res = sync_req( $post_id, 'https://github.com/me/blog/blob/master/docs/Blogs/%E6%A0%87%E9%A2%98.md' );
check( '标题' === ( $res->get_data()['title'] ?? null ), 'CJK filename fallback survives the locale' );
$render_calls = array_values( array_filter( $GLOBALS['ghps_calls'], function ( $c ) { return 'https://api.github.com/markdown' === $c['url']; } ) );
$render_body = json_decode( $render_calls[0]['args']['body'], true );
check( false === strpos( $render_body['text'], 'Watching the aurora' ) && false !== strpos( $render_body['text'], 'Intro paragraph' ), 'Renderer receives body without title, not a static title fixture' );
check( 'gfm' === $render_body['mode'] && 'me/blog' === $render_body['context'], 'Renderer receives GFM mode and repo context' );
check( 'application/vnd.github.raw' === $GLOBALS['ghps_calls'][0]['args']['headers']['Accept'], 'Contents requests raw bytes' );

$GLOBALS['ghps_render_override'] = '<p><img src="images/a.jpg"><img src="images/a.jpg"></p><a href="images/a.jpg"><img src="images/a.jpg">Caption text</a>';
$r = sync_req( $post_id, $url )->get_data();
check( 1 === count( $r['images'] ), 'Repeated image counted once' );
check( false !== strpos( $r['html'], 'Caption text' ), 'Linked image retains caption text' );
check( 4 === substr_count( $r['html'], 'https://raw.githubusercontent.com/me/blog/master/docs/Blogs/images/a.jpg' ), 'Repeated images and captioned href all use raw URL' );
$GLOBALS['ghps_render_override'] = '<img src="?onlyquery=1">';
$start = count( $GLOBALS['ghps_calls'] );
$notices = array();
set_error_handler( function ( $severity, $message ) use ( &$notices ) { $notices[] = $message; return true; } );
$r = sync_req( $post_id, $url );
restore_error_handler();
check( ! $notices && 200 === $r->get_status(), 'Query-only image produces no PHP notice' );
check( 2 === count( $GLOBALS['ghps_calls'] ) - $start, 'Query-only image does not fetch a directory' );

$GLOBALS['ghps_render_override'] = '<img src="" alt="empty">';
$r = sync_req( $post_id, $url )->get_data();
check( false === strpos( $r['html'], '<img' ) && 1 === count( $r['warnings'] ), 'Empty image source removed with warning' );
check( isset( $r['warnings'][0] ) && 0 === strpos( $r['warnings'][0], 'Empty image path:' ), 'Empty image warning has a readable label' );

$GLOBALS['ghps_render_override'] = '<p onclick="return false">Text</p><script type="text/plain">not executable fixture</script>';
$r = sync_req( $post_id, $url )->get_data();
check( false === strpos( $r['html'], '<script' ) && false === strpos( $r['html'], 'onclick' ) && false !== strpos( $r['html'], 'Text' ), 'HTML sanitizer removes disallowed elements and attributes' );
$GLOBALS['ghps_render_override'] = '<img src="images/图.png"><img src="/images/root.png">';
$r = sync_req( $post_id, $url )->get_data();
check( array( 'https://raw.githubusercontent.com/me/blog/master/docs/Blogs/images/%E5%9B%BE.png', 'https://raw.githubusercontent.com/me/blog/master/images/root.png' ) === array_column( $r['images'], 'url' ), 'CJK and repository-root image paths resolve' );
$GLOBALS['ghps_render_override'] = null;
foreach ( array( 401, 403, 429 ) as $status ) {
	$GLOBALS['ghps_response_status'] = $status;
	$r = sync_req( $post_id, $url );
	check( $status === $r->get_status(), 'GitHub error status ' . $status . ' propagated' );
	if ( 401 !== $status ) { check( false !== strpos( $r->get_data()['message'], 'rate limit' ), 'Rate-limit error is actionable' ); }
}
$GLOBALS['ghps_response_status'] = 200;
update_option( 'ghps_repos', 'me/blocked' );
define( 'GH_POST_SYNC_REPOS', 'Me/Blog' );
check( array( 'me/blog' ) === GHPS_Sync::allowed_repos(), 'Repo constant overrides option' );

$r = sync_req( $post_id, 'https://github.com/me/blog/blob/master/docs/Blogs/missing.md' );
check( 404 === $r->get_status() && false !== strpos( $r->get_data()['message'], 'docs/Blogs/missing.md' ), '404 retains original requested path' );

$GLOBALS['ghps_retry_error'] = true;
$r = sync_req( $post_id, 'https://github.com/me/blog/blob/master/docs/Blogs/missing.md' );
check( 429 === $r->get_status(), 'Non-404 retry error is not masked by initial 404' );
$GLOBALS['ghps_retry_error'] = false;

// --- token storage ---
wp_set_current_user( $admin );
GHPS_Sync::save_token( 'opt-token' );
check( 'secret-token-123' === GHPS_Sync::token(), 'Token: constant overrides option' );
$al = wp_load_alloptions();
check( ! isset( $al['ghps_token'] ), 'Token option not autoloaded' );
check( ! file_exists( WP_PLUGIN_DIR . '/gh-post-sync/api/api.php' ), 'Old unauthenticated api/api.php removed' );

echo "\n$count checks, $fails failed\n";
echo 0 === $fails ? "ALL TESTS PASSED\n" : "TESTS FAILED\n";
exit( $fails ? 1 : 0 );
