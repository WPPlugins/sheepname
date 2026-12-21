/**
 * Sheepname CDN toolbar action.
 *
 * @license GPL-2.0-or-later
 */
( function () {
	const button = document.querySelector( '#wp-admin-bar-sheepname-purge-cache button' );
	if ( ! button ) {
		return;
	}

	const { __ } = wp.i18n;
	const status = document.createElement( 'div' );
	status.id = 'sheepname-purge-status';
	status.setAttribute( 'role', 'status' );
	document.body.appendChild( status );

	// Only the admin bar needs this visual hint. It never authorizes a request.
	async function checkProxy() {
		try {
			const response = await fetch( '/.sheepname/check', {
				method: 'GET',
				mode: 'same-origin',
				credentials: 'omit',
				cache: 'no-store',
				redirect: 'error',
				signal: AbortSignal.timeout( 5000 ),
			} );
			if ( response.status === 204 && response.headers.get( 'X-Sheepname-Proxy' ) === '1' ) {
				return;
			}
		} catch {
			// A timeout or redirect also leaves the route unconfirmed.
		}
		const label = __( 'Sheepname proxy not detected. Purge Sheepname CDN cache', 'sheepname' );
		button.closest( 'li' ).classList.add( 'sheepname-proxy-missing' );
		button.setAttribute( 'title', label );
		button.setAttribute( 'aria-label', label );
	}

	checkProxy();

	let timer;
	function announce( state, message ) {
		clearTimeout( timer );
		status.dataset.state = state;
		status.textContent = message;
		if ( state !== 'busy' ) {
			timer = setTimeout( () => {
				status.textContent = '';
			}, state === 'error' ? 10000 : 4000 );
		}
	}

	button.addEventListener( 'click', async () => {
		if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
			return;
		}
		button.setAttribute( 'aria-disabled', 'true' );
		announce( 'busy', __( 'Verifying website…', 'sheepname' ) );

		try {
			const response = await fetch( button.dataset.url, {
				method: 'POST',
				credentials: 'same-origin',
				redirect: 'error',
				body: new URLSearchParams( {
					action: 'sheepname_purge_cache',
					nonce: button.dataset.nonce,
				} ),
			} );
			const result = await response.json();
			if ( response.ok && result.success === true ) {
				announce( 'success', __( 'Cache purge requested.', 'sheepname' ) );
			} else if ( result.success === false && typeof result.data === 'string' ) {
				announce( 'error', result.data );
			} else {
				announce( 'error', __( 'Refresh the page and check your access.', 'sheepname' ) );
			}
		} catch {
			announce( 'error', __( 'Could not reach WordPress. Check your connection and try again.', 'sheepname' ) );
		} finally {
			button.removeAttribute( 'aria-disabled' );
		}
	} );
} )();
