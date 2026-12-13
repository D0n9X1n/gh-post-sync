<?php
/**
 * Fetches a Markdown post from GitHub, renders it, and links its images
 * directly to raw.githubusercontent.com.
 *
 * @package gh-post-sync
 */

defined( 'ABSPATH' ) || exit;

class GHPS_Sync {

	const API        = 'https://api.github.com';
	const USER_AGENT = 'gh-post-sync';

	/**
	 * Parse a github.com blob URL into its parts.
	 *
	 * @param string $url e.g. https://github.com/owner/repo/blob/master/docs/post.md
	 * @return array|WP_Error owner, repo, ref, path (decoded).
	 */
	public static function parse_url( $url ) {
		$bad   = new WP_Error( 'ghps_bad_url', __( 'Enter a github.com file URL.', 'gh-post-sync' ), array( 'status' => 400 ) );
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( empty( $parts['scheme'] ) || 'https' !== $parts['scheme'] || empty( $parts['host'] ) || 'github.com' !== strtolower( $parts['host'] ) || empty( $parts['path'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return $bad;
		}
		$segs = explode( '/', trim( $parts['path'], '/' ) );
		if ( count( $segs ) < 5 || 'blob' !== $segs[2] ) {
			return $bad;
		}
		$segs = array_map( 'rawurldecode', $segs );
		$path = implode( '/', array_slice( $segs, 4 ) );
		foreach ( array_slice( $segs, 0, 2 ) as $name ) {
			if ( ! preg_match( '/^[A-Za-z0-9_.-]+$/', $name ) || in_array( $name, array( '.', '..' ), true ) ) {
				return $bad;
			}
		}
		if ( '' === $segs[3] || in_array( $segs[3], array( '.', '..' ), true ) || preg_match( '/[\x00-\x1f\x7f\\\\]/', $path . $segs[3] ) || in_array( '..', explode( '/', $path ), true ) || ! preg_match( '/\.(md|markdown)$/i', $path ) ) {
			return $bad;
		}
		return array(
			'owner' => $segs[0],
			'repo'  => $segs[1],
			'ref'   => $segs[3],
			'path'  => $path,
		);
	}

	/**
	 * Take a leading setext or ATX heading as the title and drop it from the body.
	 *
	 * @param string $md       Raw Markdown.
	 * @param string $fallback Title to use when there is no leading heading.
	 * @return array title, body.
	 */
	public static function split_title( $md, $fallback ) {
		$md   = preg_replace( '/^\xEF\xBB\xBF/', '', str_replace( "\r\n", "\n", $md ) );
		$text = $md . "\n";
		// ATX: 1-6 #, a space, text; a closing # run only counts after a space.
		if ( preg_match( '/^\s*#{1,6}[ \t]+(.*?)(?:[ \t]+#+)?[ \t]*\n/', $text, $m ) && '' !== trim( $m[1] ) ) {
			return array( 'title' => self::plain( $m[1] ), 'body' => substr( $text, strlen( $m[0] ) ) );
		}
		if ( preg_match( '/^\s*([^\n]*\S[^\n]*)\n(=+|-+)[ \t]*\n/', $text, $m ) ) {
			return array( 'title' => self::plain( $m[1] ), 'body' => substr( $text, strlen( $m[0] ) ) );
		}
		return array( 'title' => self::plain( $fallback ), 'body' => $md );
	}

	/** Titles are plain text: drop any HTML from the Markdown heading. */
	private static function plain( $s ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
	}

	/** Repo paths use '/', independent of the host locale. */
	private static function filename( $path ) {
		$segments = explode( '/', $path );
		return end( $segments );
	}

	/** GitHub token: the wp-config constant wins over the saved option. */
	public static function token() {
		if ( defined( 'GH_POST_SYNC_TOKEN' ) ) {
			return (string) GH_POST_SYNC_TOKEN;
		}
		return (string) get_option( 'ghps_token', '' );
	}

	/** Store the token without autoloading it on every request. */
	public static function save_token( $token ) {
		if ( '' === $token ) {
			delete_option( 'ghps_token' );
			return;
		}
		update_option( 'ghps_token', $token, false );
	}

	/** Allowed repositories as lowercase "owner/repo" strings. */
	public static function allowed_repos() {
		$raw = defined( 'GH_POST_SYNC_REPOS' ) ? (string) GH_POST_SYNC_REPOS : (string) get_option( 'ghps_repos', '' );
		$out = array();
		foreach ( preg_split( '/[\s,]+/', $raw ) as $line ) {
			$line = strtolower( trim( $line, " \t/" ) );
			if ( preg_match( '#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', $line ) ) {
				$out[] = $line;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Whether the repo in a parsed URL is on the allowlist. */
	public static function repo_allowed( $src ) {
		return in_array( strtolower( $src['owner'] . '/' . $src['repo'] ), self::allowed_repos(), true );
	}

	/**
	 * Sync one post: returns title + HTML for the editor. Does not save the post.
	 *
	 * @param string $url     github.com blob URL.
	 * @param int    $post_id Post whose source URL is remembered.
	 * @return array|WP_Error title, html, images, warnings.
	 */
	public static function run( $url, $post_id ) {
		$src = self::parse_url( $url );
		if ( is_wp_error( $src ) ) {
			return $src;
		}
		if ( ! self::repo_allowed( $src ) ) {
			return new WP_Error(
				'ghps_repo_not_allowed',
				/* translators: %s: owner/repo */
				sprintf( __( 'Repository %s is not on the allowed list in Settings > GH Post Sync.', 'gh-post-sync' ), $src['owner'] . '/' . $src['repo'] ),
				array( 'status' => 403 )
			);
		}

		$requirements = GHPS_Status::check();
		if ( is_wp_error( $requirements ) ) {
			return $requirements;
		}

		$md = self::get_file( $src, $src['path'] );
		$original_error = $md;
		// GitHub browser URLs do not delimit refs containing slashes. On 404,
		// try longer ref prefixes, keeping every request in the allowed repo.
		$segments = explode( '/', $src['path'] );
		$attempts = 0;
		while ( is_wp_error( $md ) && 'ghps_github_404' === $md->get_error_code() && count( $segments ) > 1 && $attempts < 10 ) {
			$src['ref'] .= '/' . array_shift( $segments );
			$src['path'] = implode( '/', $segments );
			$md = self::get_file( $src, $src['path'] );
			$attempts++;
		}
		if ( is_wp_error( $md ) ) {
			return 'ghps_github_404' === $md->get_error_code() ? $original_error : $md;
		}
		$split = self::split_title( $md, preg_replace( '/\.(md|markdown)$/i', '', self::filename( $src['path'] ) ) );

		$html = self::render( $split['body'], $src );
		if ( is_wp_error( $html ) ) {
			return $html;
		}

		$images   = array();
		$warnings = array();
		$html     = self::rewrite_images( $html, $src, $images, $warnings );

		update_post_meta( $post_id, '_ghps_source_url', esc_url_raw( $url ) );

		return array(
			'title'    => $split['title'],
			'html'     => trim( wp_kses_post( $html ) ),
			'images'   => array_values( $images ),
			'warnings' => array_values( $warnings ),
		);
	}

	/** Shared request headers; the token is only ever sent to api.github.com. */
	private static function headers( $accept ) {
		$h     = array(
			'Accept'               => $accept,
			'User-Agent'           => self::USER_AGENT,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		$token = self::token();
		if ( '' !== $token ) {
			$h['Authorization'] = 'Bearer ' . $token;
		}
		return $h;
	}

	/** Contents API URL for a repo path, each segment encoded. */
	private static function contents_url( $src, $path ) {
		$enc = implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
		return self::API . '/repos/' . rawurlencode( $src['owner'] ) . '/' . rawurlencode( $src['repo'] ) . '/contents/' . $enc . '?ref=' . rawurlencode( $src['ref'] );
	}

	/** Raw bytes of a repo file, or WP_Error carrying GitHub's status. */
	private static function get_file( $src, $path ) {
		$args = array(
			'headers' => self::headers( 'application/vnd.github.raw' ),
			'timeout' => 20,
			'redirection' => 0,
		);
		$res = wp_safe_remote_get( self::contents_url( $src, $path ), $args );
		return self::body_or_error( $res, $path );
	}

	/** Render Markdown to HTML with GitHub's own GFM renderer. */
	private static function render( $md, $src ) {
		$res = wp_safe_remote_post(
			self::API . '/markdown',
			array(
				'headers' => self::headers( 'text/html' ) + array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'text'    => $md,
						'mode'    => 'gfm',
						'context' => $src['owner'] . '/' . $src['repo'],
					)
				),
				'timeout' => 20,
				'redirection' => 0,
			)
		);
		return self::body_or_error( $res, 'markdown' );
	}

	/** Turn an HTTP response into its body or a WP_Error with a useful message. */
	private static function body_or_error( $res, $what ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'ghps_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 === $code ) {
			return wp_remote_retrieve_body( $res );
		}
		$status = in_array( $code, array( 401, 403, 404, 429 ), true ) ? $code : 502;
		if ( 404 === $code ) {
			/* translators: %s: file path */
			$msg = sprintf( __( 'GitHub file not found: %s. Check the URL, branch, and token access.', 'gh-post-sync' ), $what );
		} elseif ( 401 === $code ) {
			$msg = __( 'GitHub rejected the token.', 'gh-post-sync' );
		} elseif ( ( 403 === $code || 429 === $code ) && '0' === wp_remote_retrieve_header( $res, 'x-ratelimit-remaining' ) ) {
			$reset = (int) wp_remote_retrieve_header( $res, 'x-ratelimit-reset' );
			/* translators: %s: time */
			$msg = sprintf( __( 'GitHub rate limit reached. Try again after %s.', 'gh-post-sync' ), $reset ? wp_date( get_option( 'time_format' ), $reset ) : '?' );
		} else {
			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			/* translators: 1: HTTP status, 2: message */
			$msg = sprintf( __( 'GitHub error %1$d: %2$s', 'gh-post-sync' ), $code, is_array( $body ) && isset( $body['message'] ) ? $body['message'] : '' );
		}
		return new WP_Error( 'ghps_github_' . $code, $msg, array( 'status' => $status ) );
	}

	/**
	 * Resolve an image src against the post's folder. Returns a repo path,
	 * null for images that are not repo files, or false if it leaves the repo.
	 */
	private static function resolve( $src_attr, $post_path ) {
		if ( '' === $src_attr ) {
			return false;
		}
		if ( preg_match( '#^([a-z][a-z0-9+.-]*:|//|\#)#i', $src_attr ) ) {
			return null;
		}
		$p    = rawurldecode( preg_replace( '/[?#].*$/', '', $src_attr ) );
		if ( '' === $p ) {
			return false;
		}
		$base = '/' === $p[0] ? array() : explode( '/', dirname( $post_path ) );
		$out  = array_filter( $base, 'strlen' );
		$out  = array_values( array_diff( $out, array( '.' ) ) );
		foreach ( explode( '/', $p ) as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				if ( ! $out ) {
					return false;
				}
				array_pop( $out );
				continue;
			}
			$out[] = $seg;
		}
		return $out ? implode( '/', $out ) : false;
	}

	/** Rewrite repo-relative image URLs; never download or store image bytes. */
	private static function rewrite_images( $html, $src, &$images, &$warnings ) {
		// GitHub wraps tables in a custom element that WordPress would strip.
		$html = preg_replace( '#</?markdown-accessiblity-table>#', '', $html );

		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_HTML_NODEFDTD | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		foreach ( iterator_to_array( $doc->getElementsByTagName( 'img' ) ) as $img ) {
			$attr = $img->getAttribute( 'src' );
			// GitHub links every image to itself; drop that link.
			$a = $img->parentNode;
			$self_link = $a && 'a' === $a->nodeName && $a->getAttribute( 'href' ) === $attr;
			if ( $self_link && '' === trim( $a->textContent ) && 1 === $a->getElementsByTagName( '*' )->length ) {
				$a->parentNode->replaceChild( $img, $a );
				$self_link = false;
			}
			// A paragraph holding only this image becomes the image itself,
			// so the block editor does not add an empty paragraph block.
			$p = $img->parentNode;
			if ( $p && 'p' === $p->nodeName && '' === trim( $p->textContent ) && 1 === $p->getElementsByTagName( '*' )->length ) {
				$p->parentNode->replaceChild( $img, $p );
			}
			$path = self::resolve( $attr, $src['path'] );
			if ( null === $path ) {
				continue;
			}
			if ( false === $path ) {
				$label = '' === $attr ? __( 'Empty image path', 'gh-post-sync' ) : $attr;
				/* translators: %s: image path */
				$warnings[ $attr ] = sprintf( __( '%s: no valid repository image path, skipped.', 'gh-post-sync' ), $label );
				$img->parentNode->removeChild( $img );
				continue;
			}
			$raw = 'https://raw.githubusercontent.com/' . rawurlencode( $src['owner'] ) . '/' . rawurlencode( $src['repo'] ) . '/'
				. implode( '/', array_map( 'rawurlencode', explode( '/', $src['ref'] ) ) ) . '/'
				. implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
			$images[ $path ] = array( 'path' => $path, 'url' => $raw );
			if ( $self_link ) {
				$a->setAttribute( 'href', $raw );
			}
			$img->setAttribute( 'src', $raw );
			$img->removeAttribute( 'style' );
		}

		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		$out  = '';
		foreach ( $body->childNodes as $node ) {
			$out .= $doc->saveHTML( $node );
		}
		return $out;
	}

}
