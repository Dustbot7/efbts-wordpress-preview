/* EFBTS gala ranking ballot: tap in order, fix with Up / Down / Remove, save once per browser. */
( function () {
	'use strict';

	function esc( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function getCookie( name ) {
		var m = document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
		return m ? decodeURIComponent( m[ 1 ] ) : '';
	}
	function makeToken() {
		if ( window.crypto && crypto.randomUUID ) return crypto.randomUUID();
		var a = new Uint8Array( 16 );
		( window.crypto || window.msCrypto ).getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
	}
	function voterToken() {
		var t = '';
		try { t = localStorage.getItem( 'efbts_ballot_token' ) || ''; } catch ( e ) {}
		t = t || getCookie( 'efbts_ballot_token' ) || makeToken();
		try { localStorage.setItem( 'efbts_ballot_token', t ); } catch ( e ) {}
		document.cookie = 'efbts_ballot_token=' + encodeURIComponent( t ) + '; path=/; max-age=31536000; SameSite=Lax';
		return t;
	}

	function standingsHTML( rows, votes ) {
		var max = 0;
		rows.forEach( function ( r ) { max = Math.max( max, r.points ); } );
		var h = '<ol class="efbts-standings__list">';
		rows.forEach( function ( r, i ) {
			var pct = max ? Math.round( 100 * r.points / max ) : 0;
			h += '<li class="efbts-standings__row' + ( r.removed ? ' is-removed' : '' ) + '">' +
				'<span class="efbts-standings__place">' + ( i + 1 ) + '</span>' +
				'<span class="efbts-standings__name">' + esc( r.name ) + ( r.removed ? ' <em>(no longer on ballot)</em>' : '' ) + '</span>' +
				'<span class="efbts-standings__bar" aria-hidden="true"><span style="width:' + pct + '%"></span></span>' +
				'<span class="efbts-standings__pts">' + r.points + ' pts</span></li>';
		} );
		h += '</ol><p class="efbts-standings__count">' + votes + ( votes === 1 ? ' ranking received' : ' rankings received' ) + '</p>';
		return h;
	}

	function init( root ) {
		var cfg = JSON.parse( root.getAttribute( 'data-config' ) || '{}' );
		var app = root.querySelector( '.efbts-ballot__app' );
		var modal = root.querySelector( '.efbts-modal' );
		if ( ! app ) return;

		var people = {};
		cfg.participants.forEach( function ( p ) { people[ p.id ] = p; } );
		var total = cfg.participants.length;
		var ranked = [];
		var votedKey = 'efbts_ballot_voted_' + cfg.round;

		var rankList = app.querySelector( '.efbts-ballot__ranklist' );
		var emptyHint = app.querySelector( '.efbts-ballot__hint--empty' );
		var progress = app.querySelector( '.efbts-ballot__progress' );
		var submit = app.querySelector( '.efbts-ballot__submit' );
		var reset = app.querySelector( '.efbts-ballot__reset' );
		var errorEl = app.querySelector( '.efbts-ballot__error' );
		var done = root.querySelector( '.efbts-ballot__done' );
		var poolBtns = app.querySelectorAll( '.efbts-chip' );

		function showError( msg ) {
			errorEl.textContent = msg || '';
			errorEl.hidden = ! msg;
		}

		function render() {
			var h = '';
			ranked.forEach( function ( id, i ) {
				var p = people[ id ];
				var pic = p.photo ? '<img src="' + esc( p.photo ) + '" alt="">' : '<span class="efbts-chip__initial" aria-hidden="true">' + esc( p.name.charAt( 0 ) ) + '</span>';
				h += '<li class="efbts-rank" data-id="' + id + '">' +
					'<span class="efbts-rank__num" aria-hidden="true">' + ( i + 1 ) + '</span>' + pic +
					'<span class="efbts-rank__name"><span class="screen-reader-text">' + ( i + 1 ) + ': </span>' + esc( p.name ) + '</span>' +
					'<span class="efbts-rank__tools">' +
					'<button type="button" class="efbts-rank__btn" data-act="up" ' + ( i === 0 ? 'disabled' : '' ) + ' aria-label="Move ' + esc( p.name ) + ' up">Up</button>' +
					'<button type="button" class="efbts-rank__btn" data-act="down" ' + ( i === ranked.length - 1 ? 'disabled' : '' ) + ' aria-label="Move ' + esc( p.name ) + ' down">Down</button>' +
					'<button type="button" class="efbts-rank__btn efbts-rank__btn--remove" data-act="remove" aria-label="Remove ' + esc( p.name ) + ' from your ranking">Remove</button>' +
					'</span></li>';
			} );
			rankList.innerHTML = h;
			emptyHint.hidden = ranked.length > 0;
			Array.prototype.forEach.call( poolBtns, function ( b ) {
				b.parentNode.hidden = ranked.indexOf( +b.getAttribute( 'data-id' ) ) !== -1;
			} );
			progress.textContent = ranked.length + ' of ' + total + ' ranked';
			var complete = ranked.length === total;
			submit.disabled = ! complete;
			submit.textContent = complete ? 'Save my ranking' : 'Rank everyone to save (' + ( total - ranked.length ) + ' left)';
			app.classList.toggle( 'is-complete', complete );
			showError( '' );
		}

		Array.prototype.forEach.call( poolBtns, function ( b ) {
			b.addEventListener( 'click', function () {
				var id = +b.getAttribute( 'data-id' );
				if ( ranked.indexOf( id ) === -1 ) ranked.push( id );
				var next = b.parentNode.nextElementSibling;
				render();
				while ( next && next.hidden ) next = next.nextElementSibling;
				if ( next ) next.querySelector( 'button' ).focus();
				else if ( ! submit.disabled ) submit.focus();
			} );
		} );

		rankList.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( 'button[data-act]' );
			if ( ! btn ) return;
			var id = +btn.closest( 'li' ).getAttribute( 'data-id' );
			var i = ranked.indexOf( id );
			var act = btn.getAttribute( 'data-act' );
			if ( act === 'up' && i > 0 ) { ranked.splice( i, 1 ); ranked.splice( i - 1, 0, id ); }
			if ( act === 'down' && i < ranked.length - 1 ) { ranked.splice( i, 1 ); ranked.splice( i + 1, 0, id ); }
			if ( act === 'remove' ) ranked.splice( i, 1 );
			render();
			var li = rankList.querySelector( 'li[data-id="' + id + '"] button[data-act="' + act + '"]' );
			if ( li && ! li.disabled ) li.focus();
		} );

		reset.addEventListener( 'click', function () { ranked = []; render(); } );

		function updateStandings( rows, votes ) {
			var body = root.querySelector( '.efbts-standings__body' );
			var html = standingsHTML( rows || [], votes || 0 );
			if ( body ) body.innerHTML = html;
			if ( modal ) modal.querySelector( '.efbts-modal__standings' ).innerHTML = cfg.showResults ? html : '';
		}

		function markDone( list ) {
			app.hidden = true;
			done.hidden = false;
			if ( list && list.length ) {
				var h = '<p>Your ranking:</p><ol class="efbts-ballot__mine">';
				list.forEach( function ( id ) { if ( people[ id ] ) h += '<li>' + esc( people[ id ].name ) + '</li>'; } );
				done.insertAdjacentHTML( 'beforeend', h + '</ol>' );
			}
		}

		function openModal() {
			if ( ! modal ) return;
			if ( typeof modal.showModal === 'function' ) modal.showModal(); else modal.setAttribute( 'open', '' );
			modal.querySelector( '.efbts-modal__close' ).focus();
		}
		if ( modal ) {
			modal.querySelector( '.efbts-modal__close' ).addEventListener( 'click', function () {
				if ( typeof modal.close === 'function' ) modal.close(); else modal.removeAttribute( 'open' );
			} );
			modal.addEventListener( 'click', function ( e ) { if ( e.target === modal && modal.close ) modal.close(); } );
		}

		submit.addEventListener( 'click', function () {
			if ( ranked.length !== total ) return;
			submit.disabled = true;
			submit.textContent = 'Saving…';
			fetch( cfg.endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce },
				body: JSON.stringify( { ranking: ranked, token: voterToken(), nonce: cfg.nonce } )
			} ).then( function ( r ) {
				return r.json().then( function ( j ) { return { status: r.status, body: j }; } );
			} ).then( function ( res ) {
				if ( res.status === 201 ) {
					try { localStorage.setItem( votedKey, JSON.stringify( ranked ) ); } catch ( e ) {}
					updateStandings( res.body.standings, res.body.votes );
					markDone( ranked );
					openModal();
				} else if ( res.status === 409 ) {
					try { localStorage.setItem( votedKey, '[]' ); } catch ( e ) {}
					updateStandings( res.body.standings, res.body.votes );
					markDone( [] );
					done.querySelector( '.efbts-ballot__thanks' ).innerHTML = '<strong>This browser has already sent a ranking.</strong> Only one ranking per browser is counted.';
				} else {
					render();
					showError( ( res.body && res.body.message ) || 'Something went wrong. Please try again.' );
				}
			} ).catch( function () {
				render();
				showError( 'No connection. Please try again.' );
			} );
		} );

		var prior = null;
		try { prior = localStorage.getItem( votedKey ); } catch ( e ) {}
		if ( prior !== null ) {
			var list = [];
			try { list = JSON.parse( prior ) || []; } catch ( e ) {}
			markDone( list );
		} else {
			render();
		}
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.efbts-ballot[data-config]' ), init );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', boot ); else boot();
} )();
