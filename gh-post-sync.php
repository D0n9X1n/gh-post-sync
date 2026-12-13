<?php
/**
 * Plugin Name:       GH Post Sync
 * Plugin URI:        https://github.com/D0n9X1n/gh-post-sync
 * Description:       Sync a Markdown post from GitHub, including private repositories, into the post editor. Images are served directly from GitHub.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            D0n9X1n
 * Author URI:        https://D0n9X1n.dev
 * License:           MIT
 * Text Domain:       gh-post-sync
 *
 * @package gh-post-sync
 */

defined( 'ABSPATH' ) || exit;

define( 'GHPS_VERSION', '1.0.1' );

require_once __DIR__ . '/includes/class-status.php';
require_once __DIR__ . '/includes/class-sync.php';

add_action( 'rest_api_init', 'ghps_register_route' );

/** POST /wp-json/gh-post-sync/v1/sync { post_id, url } */
function ghps_register_route() {
	register_rest_route(
		'gh-post-sync/v1',
		'/sync',
		array(
			'methods'             => 'POST',
			'callback'            => 'ghps_rest_sync',
			'permission_callback' => function ( WP_REST_Request $req ) {
				return current_user_can( 'edit_post', (int) $req['post_id'] );
			},
			'args'                => array(
				'post_id' => array(
					'type'     => 'integer',
					'required' => true,
				),
				'url'     => array(
					'type'     => 'string',
					'required' => true,
				),
			),
		)
	);
}

/** REST callback: run the sync and return title, HTML, images, warnings. */
function ghps_rest_sync( WP_REST_Request $req ) {
	$result = GHPS_Sync::run( $req['url'], (int) $req['post_id'] );
	return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
}

/** Data the editor scripts need: the URL this post was last synced from. */
function ghps_script_data( $handle ) {
	$post = get_post();
	wp_add_inline_script(
		$handle,
		'window.ghpsData = ' . wp_json_encode(
			array(
				'url'         => $post ? (string) get_post_meta( $post->ID, '_ghps_source_url', true ) : '',
				'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=gh-post-sync' ) : '',
			)
		) . ';',
		'before'
	);
	wp_set_script_translations( $handle, 'gh-post-sync' );
}

/** Shared native error dialog assets, including classic-screen styles. */
function ghps_feedback_assets() {
	wp_enqueue_style( 'wp-components' );
	wp_enqueue_script( 'ghps-feedback', plugins_url( 'js/feedback.js', __FILE__ ), array( 'wp-element', 'wp-components', 'wp-i18n' ), GHPS_VERSION, true );
	wp_set_script_translations( 'ghps-feedback', 'gh-post-sync' );
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'settings_page_gh-post-sync' !== $hook ) { return; }
	ghps_feedback_assets();
	wp_enqueue_script( 'ghps-settings', plugins_url( 'js/settings.js', __FILE__ ), array( 'ghps-feedback', 'wp-i18n' ), GHPS_VERSION, true );
	wp_set_script_translations( 'ghps-settings', 'gh-post-sync' );
} );

add_action( 'enqueue_block_editor_assets', 'ghps_block_editor_assets' );

/** Block editor: the "GitHub Sync" document panel. */
function ghps_block_editor_assets() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'post' !== $screen->base ) {
		return;
	}
	ghps_feedback_assets();
	wp_enqueue_script(
		'ghps-block-editor',
		plugins_url( 'js/block-editor.js', __FILE__ ),
		array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-blocks', 'wp-api-fetch', 'wp-i18n', 'wp-notices', 'ghps-feedback' ),
		GHPS_VERSION,
		true
	);
	ghps_script_data( 'ghps-block-editor' );
}

add_action( 'post_submitbox_misc_actions', 'ghps_classic_box' );

/** Classic editor: field and button in the Publish box. */
function ghps_classic_box( $post ) {
	if ( use_block_editor_for_post( $post ) ) {
		return;
	}
	ghps_feedback_assets();
	wp_enqueue_script( 'ghps-classic-editor', plugins_url( 'js/classic-editor.js', __FILE__ ), array( 'jquery', 'wp-api-fetch', 'wp-i18n', 'ghps-feedback' ), GHPS_VERSION, true );
	ghps_script_data( 'ghps-classic-editor' );
	?>
	<div class="misc-pub-section ghps-classic">
		<label for="ghps-url"><?php esc_html_e( 'GitHub file URL', 'gh-post-sync' ); ?></label>
		<input type="text" inputmode="url" id="ghps-url" class="widefat" dir="ltr" aria-describedby="ghps-help" value="<?php echo esc_attr( get_post_meta( $post->ID, '_ghps_source_url', true ) ); ?>" />
		<p id="ghps-help" class="description"><?php esc_html_e( 'Link to a Markdown file on github.com.', 'gh-post-sync' ); ?></p>
		<p><button type="button" id="ghps-sync" class="button"><?php esc_html_e( 'Sync from GitHub', 'gh-post-sync' ); ?></button></p>
		<p id="ghps-status" role="status"></p>
	</div>
	<?php
}

add_action( 'admin_menu', 'ghps_admin_menu' );

/** Settings > GH Post Sync. */
function ghps_admin_menu() {
	add_options_page( __( 'GH Post Sync', 'gh-post-sync' ), __( 'GH Post Sync', 'gh-post-sync' ), 'manage_options', 'gh-post-sync', 'ghps_settings_page' );
}

add_action( 'admin_post_ghps_save', 'ghps_save_settings' );

/** Save token (write-only) and the repository allowlist. */
function ghps_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gh-post-sync' ), 403 );
	}
	check_admin_referer( 'ghps_save' );
	if ( ! defined( 'GH_POST_SYNC_TOKEN' ) ) {
		if ( ! empty( $_POST['ghps_remove_token'] ) ) {
			GHPS_Sync::save_token( '' );
		} else {
			$token = isset( $_POST['ghps_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ghps_token'] ) ) ) : '';
			if ( '' !== $token ) {
				GHPS_Sync::save_token( $token );
			}
		}
	}
	if ( ! defined( 'GH_POST_SYNC_REPOS' ) && isset( $_POST['ghps_repos'] ) ) {
		update_option( 'ghps_repos', sanitize_textarea_field( wp_unslash( $_POST['ghps_repos'] ) ), false );
	}
	wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=gh-post-sync' ) ) );
	exit;
}

/** Render the settings page. */
function ghps_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$token        = (string) get_option( 'ghps_token', '' );
	$token_const  = defined( 'GH_POST_SYNC_TOKEN' );
	$repos_const  = defined( 'GH_POST_SYNC_REPOS' );
	$repos        = $repos_const ? (string) GH_POST_SYNC_REPOS : (string) get_option( 'ghps_repos', '' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'GH Post Sync', 'gh-post-sync' ); ?></h1>
		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'gh-post-sync' ); ?></p></div>
		<?php endif; ?>
		<?php GHPS_Status::render(); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ghps_save" />
			<?php wp_nonce_field( 'ghps_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ghps_token"><?php esc_html_e( 'GitHub token', 'gh-post-sync' ); ?></label></th>
					<td>
						<input type="password" id="ghps_token" name="ghps_token" class="regular-text" value="" autocomplete="new-password" aria-describedby="ghps_token_help" <?php disabled( $token_const ); ?> />
						<p class="description" id="ghps_token_help">
							<?php
							if ( $token_const ) {
								esc_html_e( 'Set by the GH_POST_SYNC_TOKEN constant.', 'gh-post-sync' );
							} elseif ( '' !== $token ) {
								/* translators: %s: last 4 characters of the token */
								echo esc_html( sprintf( __( 'Token set (ends …%s). Leave blank to keep it.', 'gh-post-sync' ), substr( $token, -4 ) ) );
							} else {
								esc_html_e( 'Needed for private repositories. Use a fine-grained token with read-only Contents access.', 'gh-post-sync' );
							}
							?>
						</p>
						<?php if ( ! $token_const && '' !== $token ) : ?>
							<label><input type="checkbox" name="ghps_remove_token" value="1" /> <?php esc_html_e( 'Remove token', 'gh-post-sync' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ghps_repos"><?php esc_html_e( 'Allowed repositories', 'gh-post-sync' ); ?></label></th>
					<td>
						<textarea id="ghps_repos" name="ghps_repos" rows="4" class="large-text code" dir="ltr" aria-describedby="ghps_repos_help" <?php disabled( $repos_const ); ?>><?php echo esc_textarea( $repos ); ?></textarea>
						<p class="description" id="ghps_repos_help">
							<?php
							echo esc_html(
								$repos_const
									? __( 'Set by the GH_POST_SYNC_REPOS constant.', 'gh-post-sync' )
									: __( 'One owner/repo per line, for example owner/blog. Sync only works for these repositories.', 'gh-post-sync' )
							);
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php
			if ( $token_const && $repos_const ) {
				echo '<p>' . esc_html__( 'Both settings are set in wp-config.php.', 'gh-post-sync' ) . '</p>';
			} else {
				submit_button();
			}
			?>
		</form>
	</div>
	<?php
}
