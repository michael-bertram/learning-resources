/**
 * Learning Resources: one anonymous page-view ping. No cookies, no storage, no IDs.
 * Skipped when the browser sends Do Not Track or Global Privacy Control.
 */
( function () {
	var config = window.learningResourcesTrack;
	if ( ! config || ! config.endpoint || ! config.post ) {
		return;
	}
	if ( navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true ) {
		return;
	}

	var ref = '';
	try {
		if ( document.referrer ) {
			var from = new URL( document.referrer );
			if ( from.origin === window.location.origin ) {
				ref = from.pathname;
			}
		}
	} catch ( e ) {}

	var body = JSON.stringify( { post: config.post, ref: ref } );
	var sent = false;
	var send = function () {
		if ( sent ) {
			return;
		}
		sent = true;
		if ( navigator.sendBeacon && navigator.sendBeacon( config.endpoint, new Blob( [ body ], { type: 'application/json' } ) ) ) {
			return;
		}
		if ( window.fetch ) {
			window.fetch( config.endpoint, { method: 'POST', body: body, headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'omit' } );
		}
	};

	// Count the view once the page has been visible for a moment (skips prerendered pages).
	var whenVisible = function () {
		if ( document.visibilityState === 'visible' ) {
			document.removeEventListener( 'visibilitychange', whenVisible );
			window.setTimeout( send, 1500 );
		}
	};
	document.addEventListener( 'visibilitychange', whenVisible );
	whenVisible();
} )();
