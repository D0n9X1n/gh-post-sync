/** Setup disclosures and copy controls; never runs server commands. */
( function ( wp ) {
	const { __ } = wp.i18n;
	const toggle = document.getElementById( 'ghps-install-toggle' );
	if ( toggle ) {
		toggle.addEventListener( 'click', function () {
			const panel = document.getElementById( 'ghps-install-help' );
			panel.hidden = ! panel.hidden;
			toggle.setAttribute( 'aria-expanded', String( ! panel.hidden ) );
			if ( ! panel.hidden ) {
				panel.querySelector( 'h3' ).focus();
			}
		} );
	}
	document.querySelectorAll( '[data-ghps-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', async function () {
			const field = document.getElementById( button.dataset.ghpsCopy );
			const copied = await window.ghpsFeedback.copyText( field.value, field );
			document.getElementById( 'ghps-copy-status' ).textContent = copied
				? __( 'Commands copied.', 'gh-post-sync' )
				: __( 'The commands are selected. Copy them with your keyboard.', 'gh-post-sync' );
		} );
	} );
} )( window.wp );
