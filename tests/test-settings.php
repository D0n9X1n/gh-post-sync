<?php
/** Separate process because PHP constants cannot be unset. */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require WP_PLUGIN_DIR . '/gh-post-sync/gh-post-sync.php';
GHPS_Sync::save_token( 'placeholder-token-never-valid' );
define( 'GH_POST_SYNC_TOKEN', '' );
define( 'GH_POST_SYNC_REPOS', '' );
update_option( 'ghps_repos', 'owner/repo' );
wp_set_current_user( 1 );
ob_start();
ghps_settings_page();
$page = ob_get_clean();
$checks = array(
	'Empty token constant overrides stored token' => '' === GHPS_Sync::token(),
	'Empty repos constant denies all repos' => array() === GHPS_Sync::allowed_repos(),
	'Token constant disables settings field' => 1 === preg_match( '/id="ghps_token"[^>]+disabled/', $page ),
	'Stored token never printed in settings' => false === strpos( $page, 'placeholder-token-never-valid' ),
	'Constant-managed settings cannot be submitted' => false === strpos( $page, 'type="submit"' ),
);
foreach ( $checks as $name => $ok ) { echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; }
echo in_array( false, $checks, true ) ? "TESTS FAILED\n" : "ALL TESTS PASSED\n";
exit( in_array( false, $checks, true ) ? 1 : 0 );
