<?php
/** Separate process because PHP constants cannot be unset. */
require '/wordpress/wp-load.php';
echo 'WordPress ' . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION . " loaded\n";
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$activated = activate_plugin( 'gh-post-sync/gh-post-sync.php' );
if ( is_wp_error( $activated ) ) { echo 'FAIL activation: ' . $activated->get_error_message(); exit( 1 ); }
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
