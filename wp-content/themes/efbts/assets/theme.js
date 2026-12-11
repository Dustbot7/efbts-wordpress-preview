/* EFBTS v2 front-end behaviour: phone menu, tap-to-copy, full-screen photos, countdowns. No libraries. */
( function () {
	'use strict';
	var EMAIL = /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i;

	/* ---------- Phone menu ---------- */
	var toggle = document.querySelector( '.efbts-menu-toggle' );
	var mnav = document.getElementById( 'mobile-nav' );
	if ( toggle && mnav ) {
		toggle.addEventListener( 'click', function () {
			var open = toggle.getAttribute( 'aria-expanded' ) === 'true';
			toggle.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
			toggle.querySelector( '.sr-only' ).textContent = open ? 'Open menu' : 'Close menu';
			if ( open ) { mnav.setAttribute( 'hidden', '' ); } else { mnav.removeAttribute( 'hidden' ); }
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && toggle.getAttribute( 'aria-expanded' ) === 'true' ) { toggle.click(); toggle.focus(); }
		} );
	}

	/* ---------- Tap to copy ---------- */
	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text ).catch( function () { return legacyCopy( text ); } );
		}
		return legacyCopy( text );
	}
	function legacyCopy( text ) {
		return new Promise( function ( resolve, reject ) {
			var ta = document.createElement( 'textarea' );
			ta.value = text; ta.setAttribute( 'readonly', '' );
			ta.style.position = 'fixed'; ta.style.top = '-1000px'; ta.style.opacity = '0';
			document.body.appendChild( ta ); ta.select();
			var ok = false;
			try { ok = document.execCommand( 'copy' ); } catch ( e ) {}
			document.body.removeChild( ta );
			ok ? resolve() : reject();
		} );
	}
	function setupCopy( el ) {
		if ( el.dataset.efbtsCopyReady ) return;
		var addr = el.getAttribute( 'data-copy' );
		if ( ! addr ) { var m = ( el.textContent || '' ).match( EMAIL ); addr = m ? m[ 0 ] : ''; }
		if ( ! addr ) return;
		el.dataset.efbtsCopyReady = '1';
		el.setAttribute( 'role', 'button' );
		el.setAttribute( 'tabindex', '0' );
		el.setAttribute( 'aria-label', 'Copy ' + addr );
		el.setAttribute( 'data-copy', addr );
		// Mark the line that holds the address so long addresses wrap instead of clipping.
		Array.prototype.forEach.call( el.querySelectorAll( 'p,span' ), function ( p ) {
			if ( ! p.children.length && EMAIL.test( p.textContent ) ) p.classList.add( 'efbts-copy-email' );
		} );
		var status = el.querySelector( '.efbts-copy-status' );
		if ( ! status ) {
			status = document.createElement( 'span' );
			status.className = 'efbts-copy-status';
			status.setAttribute( 'aria-live', 'polite' );
			el.appendChild( status );
		}
		var timer;
		function go( e ) {
			if ( e ) e.preventDefault();
			copyText( addr ).then( function () {
				status.textContent = 'Copied';
				el.classList.add( 'is-copied' );
			}, function () {
				status.textContent = addr;
			} );
			clearTimeout( timer );
			timer = setTimeout( function () { status.textContent = ''; el.classList.remove( 'is-copied' ); }, 2200 );
		}
		el.addEventListener( 'click', function ( e ) {
			var a = e.target.closest( 'a' );
			if ( a && ! /^mailto:/i.test( a.getAttribute( 'href' ) || '' ) ) return; // a real link inside: let it work
			go( e );
		} );
		el.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) go( e ); } );
	}
	Array.prototype.forEach.call( document.querySelectorAll( '.is-style-copy-card, .is-style-copy-inline, .efbts-copy' ), setupCopy );

	/* Email cards: two across when every address fits on one line; otherwise one column. Never clip. */
	function fits( g ) {
		return ! Array.prototype.some.call( g.querySelectorAll( '.efbts-copy-email' ), function ( p ) {
			var r = document.createRange(); r.selectNodeContents( p );
			var rects = r.getClientRects(), top = null, lines = 0;
			for ( var k = 0; k < rects.length; k++ ) { if ( top === null || Math.abs( rects[ k ].top - top ) > 2 ) { lines++; top = rects[ k ].top; } }
			return lines > 1 || p.scrollWidth > p.clientWidth + 1;
		} );
	}
	function fitGrids() {
		Array.prototype.forEach.call( document.querySelectorAll( '.efbts-copy-grid' ), function ( g ) {
			g.classList.remove( 'is-one-col' );
			g.classList.add( 'is-two-col' );
			if ( ! fits( g ) ) { g.classList.remove( 'is-two-col' ); g.classList.add( 'is-one-col' ); }
		} );
	}
	fitGrids();
	window.addEventListener( 'resize', fitGrids );
	if ( document.fonts && document.fonts.ready ) document.fonts.ready.then( fitGrids );

	/* ---------- Full-screen photo strip (prev / next / arrow keys / Escape) ---------- */
	function openLightbox( imgs, start, opener ) {
		var i = start;
		var d = document.createElement( 'div' );
		d.className = 'efbts-lightbox-dialog';
		d.setAttribute( 'role', 'dialog' ); d.setAttribute( 'aria-modal', 'true' ); d.setAttribute( 'aria-label', 'Photos' );
		d.innerHTML = '<div class="flex items-center justify-between px-4 py-3"><p class="text-sm font-semibold text-mist efbts-lb-count"></p>' +
			'<button type="button" class="min-h-11 px-3 text-sm font-bold efbts-lb-exit">Exit</button></div>' +
			'<div class="relative flex min-h-0 flex-1 items-center justify-center px-12 pb-6">' +
			'<button type="button" class="absolute left-2 grid size-11 place-items-center rounded-full border border-mist text-xl efbts-lb-prev" aria-label="Previous photo">‹</button>' +
			'<img class="max-h-full max-w-full object-contain efbts-lb-img" alt="">' +
			'<button type="button" class="absolute right-2 grid size-11 place-items-center rounded-full border border-mist text-xl efbts-lb-next" aria-label="Next photo">›</button></div>';
		var img = d.querySelector( '.efbts-lb-img' ), count = d.querySelector( '.efbts-lb-count' );
		function show() {
			var s = imgs[ i ];
			img.src = s.currentSrc || s.src; img.alt = s.alt || '';
			count.textContent = ( i + 1 ) + ' / ' + imgs.length;
		}
		function close() {
			document.removeEventListener( 'keydown', onKey );
			document.body.style.overflow = '';
			d.remove();
			if ( opener && opener.focus ) opener.focus();
		}
		function onKey( e ) {
			if ( e.key === 'Escape' ) close();
			else if ( e.key === 'ArrowRight' ) { i = ( i + 1 ) % imgs.length; show(); }
			else if ( e.key === 'ArrowLeft' ) { i = ( i + imgs.length - 1 ) % imgs.length; show(); }
		}
		d.querySelector( '.efbts-lb-exit' ).addEventListener( 'click', close );
		d.querySelector( '.efbts-lb-prev' ).addEventListener( 'click', function () { i = ( i + imgs.length - 1 ) % imgs.length; show(); } );
		d.querySelector( '.efbts-lb-next' ).addEventListener( 'click', function () { i = ( i + 1 ) % imgs.length; show(); } );
		var sx = null;
		d.addEventListener( 'touchstart', function ( e ) { sx = e.touches[ 0 ].clientX; }, { passive: true } );
		d.addEventListener( 'touchend', function ( e ) {
			if ( sx === null ) return;
			var dx = e.changedTouches[ 0 ].clientX - sx; sx = null;
			if ( Math.abs( dx ) > 50 ) { i = dx < 0 ? ( i + 1 ) % imgs.length : ( i + imgs.length - 1 ) % imgs.length; show(); }
		} );
		document.addEventListener( 'keydown', onKey );
		document.body.style.overflow = 'hidden';
		document.body.appendChild( d );
		show();
		d.querySelector( '.efbts-lb-exit' ).focus();
	}
	Array.prototype.forEach.call( document.querySelectorAll( '.is-style-lightbox' ), function ( box ) {
		var imgs = Array.prototype.slice.call( box.querySelectorAll( 'img' ) );
		imgs.forEach( function ( im, idx ) {
			im.setAttribute( 'tabindex', '0' );
			im.setAttribute( 'role', 'button' );
			im.setAttribute( 'aria-label', 'Open photo ' + ( idx + 1 ) + ' of ' + imgs.length + ' full screen' );
			var link = im.closest( 'a' );
			( link || im ).addEventListener( 'click', function ( e ) { e.preventDefault(); openLightbox( imgs, idx, im ); } );
			im.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); openLightbox( imgs, idx, im ); } } );
		} );
	} );

	/* ---------- Live "days to go" (recomputed in the visitor's own time zone) ---------- */
	Array.prototype.forEach.call( document.querySelectorAll( '[data-countdown]' ), function ( el ) {
		var p = ( el.getAttribute( 'data-countdown' ) || '' ).split( '-' );
		if ( p.length !== 3 ) return;
		var target = new Date( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] );
		var now = new Date(); now.setHours( 0, 0, 0, 0 );
		var days = Math.round( ( target - now ) / 86400000 );
		var num = el.querySelector( '[data-countdown-days]' );
		if ( days < 0 ) { el.setAttribute( 'hidden', '' ); return; }
		if ( num ) num.textContent = String( days );
		var unit = el.querySelector( '[data-countdown-unit]' );
		if ( unit ) unit.textContent = days === 1 ? unit.getAttribute( 'data-one' ) : unit.getAttribute( 'data-many' );
	} );
} )();
