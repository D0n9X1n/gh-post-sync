<?php
/** Runtime checks shared by sync and the administrator's setup page. */
defined( 'ABSPATH' ) || exit;

class GHPS_Status {
	public static function requirements() {
		return array(
			'wordpress' => array(
				'label' => __( 'WordPress', 'gh-post-sync' ),
				'detail' => get_bloginfo( 'version' ) . ' (6.6+)',
				'ready' => version_compare( get_bloginfo( 'version' ), '6.6', '>=' ),
			),
			'php' => array(
				'label' => __( 'PHP', 'gh-post-sync' ),
				'detail' => PHP_VERSION . ' (7.4+)',
				'ready' => version_compare( PHP_VERSION, '7.4', '>=' ),
			),
			'html' => array(
				'label' => __( 'HTML reader', 'gh-post-sync' ),
				'detail' => 'PHP DOM / libxml',
				'ready' => class_exists( 'DOMDocument', false ) && method_exists( 'DOMDocument', 'loadHTML' )
					&& method_exists( 'DOMDocument', 'saveHTML' ) && function_exists( 'libxml_use_internal_errors' )
					&& function_exists( 'libxml_clear_errors' ),
			),
			'json' => array(
				'label' => __( 'JSON reader', 'gh-post-sync' ),
				'detail' => 'PHP JSON',
				'ready' => function_exists( 'json_encode' ) && function_exists( 'json_decode' ),
			),
			'http' => array(
				'label' => __( 'WordPress HTTP API', 'gh-post-sync' ),
				'detail' => __( 'Connects to GitHub', 'gh-post-sync' ),
				'ready' => function_exists( 'wp_safe_remote_get' ) && function_exists( 'wp_safe_remote_post' ),
			),
		);
	}

	/** No parser construction, network calls, or writes when a requirement is absent. */
	public static function check() {
		$missing = array();
		foreach ( self::requirements() as $id => $row ) {
			if ( ! $row['ready'] ) { $missing[] = $id; }
		}
		if ( ! $missing ) { return true; }
		return new WP_Error(
			'ghps_missing_dependency',
			__( 'Your server needs help before it can sync. Open Settings > GH Post Sync to see what is missing.', 'gh-post-sync' ),
			array( 'status' => 503, 'missing' => $missing )
		);
	}

	/** Instructions only. These commands are never executed by the plugin. */
	public static function install_commands() {
		$version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$commands = 'sudo apt-get update &&' . "\n" . 'sudo apt-get install --no-remove php' . $version . '-xml';
		if ( 'fpm-fcgi' === PHP_SAPI ) {
			$commands .= ' &&' . "\n" . 'sudo systemctl reload php' . $version . '-fpm';
		} elseif ( 'apache2handler' === PHP_SAPI ) {
			$commands .= ' &&' . "\n" . 'sudo systemctl reload apache2';
		}
		return $commands;
	}

	public static function render() {
		$rows = self::requirements();
		$ready = true === self::check();
		?>
		<section aria-labelledby="ghps-howto">
			<h2 id="ghps-howto"><?php esc_html_e( 'How to use', 'gh-post-sync' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Open a post. Paste your GitHub file link in the GitHub Sync box.', 'gh-post-sync' ); ?></li>
				<li><?php esc_html_e( 'Click Sync from GitHub.', 'gh-post-sync' ); ?></li>
				<li><?php esc_html_e( 'Check your post. Click Save or Update when you are happy with it.', 'gh-post-sync' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'First time? Add your repository below, like owner/blog. Public repositories do not need a token.', 'gh-post-sync' ); ?></p>
			<p><?php esc_html_e( 'Images stay on GitHub. They must be public so your readers can see them.', 'gh-post-sync' ); ?></p>
		</section>
		<section aria-labelledby="ghps-site-check">
			<h2 id="ghps-site-check"><?php esc_html_e( 'Site check', 'gh-post-sync' ); ?>: <?php echo esc_html( $ready ? __( 'Ready', 'gh-post-sync' ) : __( 'Needs help', 'gh-post-sync' ) ); ?></h2>
			<p><?php esc_html_e( 'These checks show what PHP used by your website can do. They do not check installed server packages or test the internet connection.', 'gh-post-sync' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'What we need', 'gh-post-sync' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'gh-post-sync' ); ?></th><th scope="col"><?php esc_html_e( 'Details', 'gh-post-sync' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $id => $row ) : ?>
					<tr><th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
						<td><?php echo esc_html( $row['ready'] ? __( 'Ready', 'gh-post-sync' ) : __( 'Needs help', 'gh-post-sync' ) ); ?></td>
						<td><?php echo esc_html( $row['detail'] ); ?>
						<?php if ( ! $row['ready'] && 'html' === $id ) : ?>
							<button type="button" class="button" id="ghps-install-toggle" aria-expanded="false" aria-controls="ghps-install-help"><?php esc_html_e( 'Install dependency', 'gh-post-sync' ); ?></button>
						<?php elseif ( ! $row['ready'] ) : ?>
							<p><?php esc_html_e( 'Ask your hosting provider to enable or update this requirement.', 'gh-post-sync' ); ?></p>
						<?php endif; ?>
						</td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( ! $rows['html']['ready'] ) : ?>
				<div id="ghps-install-help" hidden>
					<h3 tabindex="-1"><?php esc_html_e( 'For your server administrator', 'gh-post-sync' ); ?></h3>
					<p><?php esc_html_e( 'These commands are examples for Debian or Ubuntu. Clicking Install dependency only shows them; it does not run them. Ask your hosting provider if you are unsure.', 'gh-post-sync' ); ?></p>
					<p><?php echo esc_html( 'PHP ' . PHP_VERSION . ' / ' . PHP_SAPI ); ?></p>
					<label for="ghps-install-commands"><?php esc_html_e( 'Run on the server, not in WordPress', 'gh-post-sync' ); ?></label>
					<textarea id="ghps-install-commands" class="large-text code" rows="4" readonly><?php echo esc_textarea( self::install_commands() ); ?></textarea>
					<p><button type="button" class="button" data-ghps-copy="ghps-install-commands"><?php esc_html_e( 'Copy commands', 'gh-post-sync' ); ?></button> <span id="ghps-copy-status" role="status"></span></p>
					<?php if ( ! in_array( PHP_SAPI, array( 'fpm-fcgi', 'apache2handler' ), true ) ) : ?>
						<p><?php esc_html_e( 'Ask your host which PHP service to reload. We could not identify it here.', 'gh-post-sync' ); ?></p>
					<?php endif; ?>
					<p><?php esc_html_e( 'Use the PHP version used by your website, which may differ from the terminal. If DOM is disabled by server policy, ask your host to enable it. Reload this page after the server change.', 'gh-post-sync' ); ?></p>
				</div>
			<?php endif; ?>
		</section>
		<h2><?php esc_html_e( 'Your GitHub settings', 'gh-post-sync' ); ?></h2>
		<?php
	}
}
