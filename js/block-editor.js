/**
 * gh-post-sync: "GitHub Sync" panel in the block editor.
 * Plain wp.* globals, no build step.
 */
( function ( wp ) {
	const { createElement: el, useState } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { TextControl, Button, Notice, __experimentalConfirmDialog: ConfirmDialog } = wp.components;
	const { useSelect, useDispatch } = wp.data;
	const Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	const data = window.ghpsData || {};

	function summary( images ) {
		return sprintf(
			/* translators: %d: number of image URLs updated */
			_n( 'Synced. %d image URL updated.', 'Synced. %d image URLs updated.', images.length, 'gh-post-sync' ),
			images.length
		);
	}

	function SyncPanel() {
		const [ url, setUrl ] = useState( data.url || '' );
		const [ busy, setBusy ] = useState( false );
		const [ confirm, setConfirm ] = useState( false );
		const [ warnings, setWarnings ] = useState( [] );
		const { postId, hasContent } = useSelect( ( select ) => {
			const ed = select( 'core/editor' );
			return {
				postId: ed.getCurrentPostId(),
				hasContent: ! ed.isEditedPostEmpty() || !! ed.getEditedPostAttribute( 'title' ),
			};
		}, [] );
		const { editPost, resetEditorBlocks } = useDispatch( 'core/editor' );
		const { createNotice } = useDispatch( 'core/notices' );

		function sync() {
			setConfirm( false );
			setBusy( true );
			setWarnings( [] );
			wp.apiFetch( {
				path: '/gh-post-sync/v1/sync',
				method: 'POST',
				data: { post_id: postId, url: url.trim() },
			} )
				.then( ( res ) => {
					editPost( { title: res.title } );
					resetEditorBlocks( wp.blocks.rawHandler( { HTML: res.html } ) );
					setWarnings( res.warnings || [] );
					createNotice( 'success', summary( res.images || [] ), { type: 'snackbar', id: 'ghps-sync' } );
				} )
				.catch( ( err ) => {
					// Token or allowlist problems are fixed on the settings page.
					const fixable = /^ghps_(github_(401|403|404)|repo_not_allowed)$/.test( ( err && err.code ) || '' );
					const actions = fixable && data.settingsUrl
						? [ { label: __( 'Open settings', 'gh-post-sync' ), url: data.settingsUrl } ]
						: [];
					createNotice( 'error', ( err && err.message ) || __( 'Sync failed.', 'gh-post-sync' ), { id: 'ghps-sync', actions } );
				} )
				.finally( () => setBusy( false ) );
		}

		function onClick() {
			if ( ! url.trim() ) {
				createNotice( 'error', __( 'Enter a github.com file URL.', 'gh-post-sync' ), { id: 'ghps-sync' } );
				return;
			}
			if ( hasContent ) {
				if ( ConfirmDialog ) {
					setConfirm( true );
				} else if ( window.confirm( __( "Replace this post's title and content with the GitHub file?", 'gh-post-sync' ) ) ) {
					sync();
				}
				return;
			}
			sync();
		}

		return el(
			Panel,
			{ name: 'gh-post-sync', title: __( 'GitHub Sync', 'gh-post-sync' ) },
			el( TextControl, {
				label: __( 'GitHub file URL', 'gh-post-sync' ),
				help: __( 'Link to a Markdown file on github.com.', 'gh-post-sync' ),
				type: 'url',
				dir: 'ltr',
				value: url,
				onChange: setUrl,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el(
				Button,
				{
					variant: 'secondary',
					onClick,
					isBusy: busy,
					disabled: busy,
					accessibleWhenDisabled: true,
					style: { marginTop: '12px' },
				},
				busy ? __( 'Syncing…', 'gh-post-sync' ) : __( 'Sync from GitHub', 'gh-post-sync' )
			),
			warnings.length > 0 &&
				el(
					'div',
					{ style: { marginTop: '12px' } },
					el(
					Notice,
					{ status: 'warning', onRemove: () => setWarnings( [] ), className: 'ghps-warnings' },
					/* translators: %d: number of skipped images */
					sprintf( _n( '%d image skipped:', '%d images skipped:', warnings.length, 'gh-post-sync' ), warnings.length ),
					el( 'ul', { style: { margin: '6px 0 0 18px', listStyle: 'disc' } }, warnings.map( ( w, i ) => el( 'li', { key: i }, w ) ) )
					)
				),
			confirm &&
				ConfirmDialog &&
				el(
					ConfirmDialog,
					{
						isOpen: true,
						onConfirm: sync,
						onCancel: () => setConfirm( false ),
						confirmButtonText: __( 'Replace', 'gh-post-sync' ),
					},
					__( "Replace this post's title and content with the GitHub file?", 'gh-post-sync' )
				)
		);
	}

	wp.plugins.registerPlugin( 'gh-post-sync', { render: SyncPanel } );
} )( window.wp );
