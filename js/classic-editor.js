/**
 * gh-post-sync: Sync field in the classic editor's Publish box.
 */
( function ( $, wp ) {
	const { __, _n, sprintf } = wp.i18n;
	const feedback = window.ghpsFeedback;
	const data = window.ghpsData || {};

	function setContent( html ) {
		const ed = window.tinymce && window.tinymce.get( 'content' );
		if ( ed && ! ed.isHidden() ) {
			ed.setContent( html );
			ed.save();
		} else {
			$( '#content' ).val( html ).trigger( 'change' );
		}
	}

	function hasContent() {
		const ed = window.tinymce && window.tinymce.get( 'content' );
		const body = ed && ! ed.isHidden() ? ed.getContent() : $( '#content' ).val();
		return !! ( $.trim( body || '' ) || $.trim( $( '#title' ).val() || '' ) );
	}

	$( function () {
		const $btn = $( '#ghps-sync' );
		const $status = $( '#ghps-status' );
		let busy = false;

		// Enter in the URL field syncs instead of submitting the post form.
		$( '#ghps-url' ).on( 'keydown', function ( e ) {
			if ( 13 === e.which ) {
				e.preventDefault();
				$btn.trigger( 'click' );
			}
		} );

		$btn.on( 'click', function () {
			if ( busy ) {
				return;
			}
			const url = $.trim( $( '#ghps-url' ).val() );
			if ( ! url ) {
				feedback.showError( { code: 'ghps_bad_url' }, { settingsUrl: data.settingsUrl, returnFocus: $btn[0] } );
				return;
			}
			if ( hasContent() && ! window.confirm( __( "Replace this post's title and content with the GitHub file?", 'gh-post-sync' ) ) ) {
				return;
			}
			// aria-disabled, not disabled, so keyboard focus stays on the button.
			busy = true;
			$btn.attr( 'aria-disabled', 'true' ).addClass( 'disabled' ).text( __( 'Syncing…', 'gh-post-sync' ) );
			$status.text( '' );

			wp.apiFetch( {
				path: '/gh-post-sync/v1/sync',
				method: 'POST',
				data: { post_id: parseInt( $( '#post_ID' ).val(), 10 ), url },
			} )
				.then( function ( res ) {
					feedback.validateResponse( res );
					$( '#title' ).val( res.title ).trigger( 'input' );
					$( '#title-prompt-text' ).addClass( 'screen-reader-text' );
					setContent( res.html );
					const count = ( res.images || [] ).length;
					let msg = sprintf(
						/* translators: %d: number of image URLs updated */
						_n( 'Synced. %d image URL updated.', 'Synced. %d image URLs updated.', count, 'gh-post-sync' ),
						count
					);
					if ( res.warnings && res.warnings.length ) {
						/* translators: %d: number of skipped images */
						msg += ' ' + sprintf( _n( '%d image skipped:', '%d images skipped:', res.warnings.length, 'gh-post-sync' ), res.warnings.length ) + ' ' + res.warnings.join( '; ' );
					}
					$status.text( msg );
				} )
				.catch( function ( err ) {
					feedback.showError( err, { settingsUrl: data.settingsUrl, returnFocus: $btn[0] } );
				} )
				.finally( function () {
					busy = false;
					$btn.removeAttr( 'aria-disabled' ).removeClass( 'disabled' ).text( __( 'Sync from GitHub', 'gh-post-sync' ) );
				} );
		} );
	} );
} )( window.jQuery, window.wp );
