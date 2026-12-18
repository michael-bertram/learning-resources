/**
 * Workshop Registration: submit without a page reload, and record where the visitor came from.
 * Without JavaScript the form still posts to admin-post.php and returns to the workshop page.
 */
( function () {
	var forms = document.querySelectorAll( '.lr-register__form' );
	if ( ! forms.length ) {
		return;
	}
	var params = new URLSearchParams( window.location.search );

	forms.forEach( function ( form ) {
		var live = form.querySelector( '.lr-register__live' );
		var button = form.querySelector( '.lr-register__button' );
		form.elements.ref.value = document.referrer || '';
		form.elements.utm.value = params.get( 'utm_source' ) || '';

		var say = function ( text, kind ) {
			live.innerHTML = '';
			var p = document.createElement( 'p' );
			p.className = 'lr-register__message is-' + kind;
			p.setAttribute( 'role', kind === 'error' ? 'alert' : 'status' );
			p.textContent = text;
			live.appendChild( p );
		};

		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.fetch || ! form.dataset.endpoint ) {
				return; // Plain form post.
			}
			event.preventDefault();
			if ( ! form.reportValidity() ) {
				return;
			}
			var data = {
				name: form.elements.name.value,
				email: form.elements.email.value,
				consent: form.elements.consent.checked,
				website: form.elements.website.value,
				ref: form.elements.ref.value,
				utm: form.elements.utm.value
			};
			button.disabled = true;
			form.classList.add( 'is-busy' );
			window.fetch( form.dataset.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'omit',
				body: JSON.stringify( data )
			} ).then( function ( response ) {
				return response.json().catch( function () { return {}; } );
			} ).then( function ( result ) {
				if ( result && result.ok ) {
					form.classList.add( 'is-done' );
					form.querySelectorAll( '.lr-register__field, .lr-register__consent, .lr-register__actions, .lr-register__full' ).forEach( function ( el ) { el.hidden = true; } );
					say( result.message, 'ok' );
				} else {
					say( ( result && result.message ) || 'Sorry, something went wrong. Please try again.', 'error' );
					button.disabled = false;
				}
			} ).catch( function () {
				say( 'Sorry, we could not reach the server. Please try again.', 'error' );
				button.disabled = false;
			} ).then( function () {
				form.classList.remove( 'is-busy' );
			} );
		} );
	} );
} )();
