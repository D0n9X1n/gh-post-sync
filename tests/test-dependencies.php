<?php
/** Real WordPress, with DOMDocument disabled by the test runner. */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
$activated = activate_plugin( 'gh-post-sync/gh-post-sync.php' );
if ( is_wp_error( $activated ) ) { echo "FAIL activation\n"; exit( 1 ); }
echo 'WordPress ' . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION . " loaded\n";
$checks = array();
$checks['DOMDocument is genuinely unavailable or disabled'] = ! class_exists( 'DOMDocument', false ) || ! method_exists( 'DOMDocument', 'loadHTML' );
wp_set_current_user( 1 );
update_option( 'ghps_repos', 'owner/blog' );
$post = wp_insert_post( array( 'post_title' => 'Keep title', 'post_content' => 'Keep body', 'post_status' => 'draft' ) );
update_post_meta( $post, '_ghps_source_url', 'keep-source' );
$calls = 0;
add_filter( 'pre_http_request', function () use ( &$calls ) { $calls++; return new WP_Error( 'test_http', 'Network must not run' ); } );
$req = new WP_REST_Request( 'POST', '/gh-post-sync/v1/sync' );
$req->set_param( 'post_id', $post );
$req->set_param( 'url', 'https://github.com/owner/blog/blob/main/post.md' );
try {
    $response = rest_do_request( $req );
    $data = $response->get_data();
    $checks['Missing DOM returns an actionable 503, not a fatal'] = 503 === $response->get_status() && 'ghps_missing_dependency' === ( $data['code'] ?? '' );
    $checks['No network calls on missing dependency'] = 0 === $calls;
    $checks['Post title and body unchanged'] = 'Keep title' === get_post( $post )->post_title && 'Keep body' === get_post( $post )->post_content;
    $checks['Source metadata unchanged'] = 'keep-source' === get_post_meta( $post, '_ghps_source_url', true );
    $checks['Status and sync use the same missing parser check'] = class_exists( 'GHPS_Status' ) && ! GHPS_Status::requirements()['html']['ready'];
    ob_start(); ghps_settings_page(); $page = ob_get_clean();
    $checks['Settings status reports needs help'] = false !== strpos( $page, 'Needs help' );
    $checks['Install instructions available without running commands'] = false !== strpos( $page, 'Install dependency' ) && false !== strpos( $page, '--no-remove' );
    $checks['Beginner guide and runtime caveat shown'] = false !== strpos( $page, 'How to use' ) && false !== strpos( $page, 'PHP used by your website' );
} catch ( Throwable $e ) {
    $checks['No uncaught runtime error'] = false;
    echo 'Caught ' . get_class( $e ) . ': ' . $e->getMessage() . "\n";
}
foreach ( $checks as $name => $ok ) { echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; }
$failed = in_array( false, $checks, true );
echo $failed ? "TESTS FAILED\n" : "ALL TESTS PASSED\n";
exit( $failed ? 1 : 0 );
