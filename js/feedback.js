/** Shared, text-only error dialog for both WordPress editors. */
( function ( wp ) {
	const { __ } = wp.i18n;

	function describe( error, canOpenSetup = true ) {
		const messages = {
			ghps_bad_url: [ __( 'That is not a GitHub file link.', 'gh-post-sync' ), __( 'Copy the link to your Markdown file on github.com, then try again.', 'gh-post-sync' ), false ],
			ghps_missing_dependency: [ __( 'Your server is missing a tool this plugin needs.', 'gh-post-sync' ), __( 'Open setup to see what needs help. Your hosting provider can install it.', 'gh-post-sync' ), true ],
			ghps_repo_not_allowed: [ __( 'This repository has not been added yet.', 'gh-post-sync' ), __( 'Open setup and add it to Allowed repositories.', 'gh-post-sync' ), true ],
			ghps_github_401: [ __( 'GitHub did not accept the saved token.', 'gh-post-sync' ), __( 'Open setup and check the GitHub token.', 'gh-post-sync' ), true ],
			ghps_github_403: [ __( 'GitHub could not allow this request.', 'gh-post-sync' ), __( 'Check the token access, or wait a while and try again if you have synced often.', 'gh-post-sync' ), true ],
			ghps_github_404: [ __( 'GitHub could not find this file.', 'gh-post-sync' ), __( 'Check the link and branch. Private files also need a token with access.', 'gh-post-sync' ), true ],
			ghps_github_429: [ __( 'GitHub needs a short break.', 'gh-post-sync' ), __( 'Wait a while, then try again.', 'gh-post-sync' ), false ],
			ghps_http: [ __( 'Your website could not reach GitHub.', 'gh-post-sync' ), __( 'Try again. If it keeps happening, ask your hosting provider to check the connection.', 'gh-post-sync' ), false ],
			rest_forbidden: [ __( 'You cannot edit this post with this account.', 'gh-post-sync' ), __( 'Sign in with an account that can edit this post.', 'gh-post-sync' ), false ],
			rest_cookie_invalid_nonce: [ __( 'Your sign-in check has expired.', 'gh-post-sync' ), __( 'Save your work, reload this page, and try again.', 'gh-post-sync' ), false ],
			ghps_unexpected_response: [ __( 'Your website could not finish the sync.', 'gh-post-sync' ), __( 'Try again. If it keeps happening, copy the details and ask your site administrator to check the PHP error log.', 'gh-post-sync' ), false ],
		};
		const candidate = error && error.code;
		const code = typeof candidate === 'string' && Object.prototype.hasOwnProperty.call( messages, candidate ) ? candidate : 'ghps_unexpected_response';
		const entry = messages[ code ];
		let reason = entry[ 0 ];
		const missing = error && error.data && Array.isArray( error.data.missing ) ? error.data.missing : [];
		if ( code === 'ghps_missing_dependency' && missing.includes( 'html' ) ) {
			reason = __( 'Your server is missing the HTML reader.', 'gh-post-sync' );
		}
		const rawStatus = error && error.data && error.data.status;
		const status = Number.isInteger( rawStatus ) && rawStatus >= 100 && rawStatus <= 599 ? rawStatus : null;
		// Never copy the server's raw message, response body, request URL or stack.
		const details = __( 'Code:', 'gh-post-sync' ) + ' ' + code + '\n' +
			__( 'HTTP status:', 'gh-post-sync' ) + ' ' + ( status || __( 'Not available', 'gh-post-sync' ) ) + '\n' + reason;
		const next = entry[ 2 ] && ! canOpenSetup
			? __( 'Copy these details and ask your site administrator to check the setup.', 'gh-post-sync' )
			: entry[ 1 ];
		return { code, status, reason, next, setup: entry[ 2 ], details };
	}

	function validateResponse( response ) {
		if ( ! response || typeof response.title !== 'string' || typeof response.html !== 'string' ) {
			throw { code: 'ghps_unexpected_response' };
		}
		return response;
	}

	async function copyText( text, fallback ) {
		try {
			if ( navigator.clipboard && window.isSecureContext ) {
				await navigator.clipboard.writeText( text );
				return true;
			}
		} catch ( error ) { /* Selectable text below is the safe fallback. */ }
		if ( fallback ) {
			fallback.focus();
			fallback.select();
		}
		return false;
	}

	let root;
	let host;
	function showError( error, options = {} ) {
		const { createElement: el, useState, useRef } = wp.element;
		const { Modal, Button } = wp.components;
		const info = describe( error, !! options.settingsUrl );
		const returnTo = options.returnFocus || document.activeElement;
		if ( ! host ) {
			host = document.createElement( 'div' );
			host.id = 'ghps-error-dialog-root';
			document.body.appendChild( host );
			root = wp.element.createRoot( host );
		}
		function close() {
			root.render( null );
			window.setTimeout( () => {
				if ( returnTo && returnTo.isConnected && typeof returnTo.focus === 'function' ) { returnTo.focus(); }
			}, 0 );
		}
		function ErrorDialog() {
			const [ copied, setCopied ] = useState( '' );
			const [ detailsOpen, setDetailsOpen ] = useState( false );
			const detailRef = useRef( null );
			async function copy() {
				setDetailsOpen( true );
				const ok = await copyText( info.details, null );
				setCopied( ok ? __( 'Details copied.', 'gh-post-sync' ) : __( 'Select the details below and copy them.', 'gh-post-sync' ) );
				if ( ! ok ) {
					window.setTimeout( () => { if ( detailRef.current ) { detailRef.current.focus(); detailRef.current.select(); } }, 0 );
				}
			}
			return el( Modal, { title: __( 'Could not sync', 'gh-post-sync' ), onRequestClose: close, shouldCloseOnClickOutside: false },
				el( 'p', null, __( 'Your post has not changed.', 'gh-post-sync' ) ),
				el( 'p', null, info.reason ),
				el( 'p', null, info.next ),
				! options.settingsUrl && ! info.setup && el( 'p', null, __( 'Need help? Copy these details and ask your site administrator.', 'gh-post-sync' ) ),
				el( 'details', { open: detailsOpen, onToggle: ( event ) => setDetailsOpen( event.currentTarget.open ) },
					el( 'summary', null, __( 'Technical details', 'gh-post-sync' ) ),
					el( 'textarea', { ref: detailRef, readOnly: true, rows: 5, value: info.details, 'aria-label': __( 'Error details', 'gh-post-sync' ), style: { width: '100%', boxSizing: 'border-box' } } )
				),
				el( 'p', { role: 'status' }, copied ),
				el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: '8px' } },
					info.setup && options.settingsUrl && el( Button, { variant: 'secondary', href: options.settingsUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open setup', 'gh-post-sync' ) ),
					el( Button, { variant: 'secondary', onClick: copy }, __( 'Copy details', 'gh-post-sync' ) ),
					el( Button, { variant: 'primary', onClick: close }, __( 'Close', 'gh-post-sync' ) )
				)
			);
		}
		root.render( el( ErrorDialog ) );
	}

	window.ghpsFeedback = { describe, validateResponse, showError, copyText };
} )( window.wp );
