/* WP-Connect dashboard */
( function () {
	'use strict';

	var $$ = function ( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	};

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( '_ajax_nonce', WPC.nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( WPC.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	// Confirm before risky form submits.
	$$( 'form[data-confirm]' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( f.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Confirm before a single risky button (e.g. Remove key) in a shared form.
	$$( '[data-confirm-click]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( b.getAttribute( 'data-confirm-click' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Load the models a provider key can use into its model picker.
	$$( '[data-load-models]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var id = b.getAttribute( 'data-load-models' );
			var card = b.closest( '.wpc-provider' );
			var list = document.getElementById( 'wpc-models-' + id );
			var msg = card.querySelector( '[data-models-msg]' );
			b.disabled = true;
			msg.textContent = 'Loading…';
			post( 'wpc_models', { provider: id } ).then( function ( r ) {
				b.disabled = false;
				if ( ! r.success ) {
					msg.textContent = ( r.data && r.data.message ) || 'Could not load models.';
					return;
				}
				var have = {};
				$$( 'option', list ).forEach( function ( o ) {
					have[ o.value ] = true;
				} );
				r.data.models.forEach( function ( m ) {
					if ( ! have[ m ] ) {
						var o = document.createElement( 'option' );
						o.value = m;
						list.appendChild( o );
					}
				} );
				msg.textContent = r.data.models.length + ' models found. Click the model box to pick one.';
			} ).catch( function () {
				b.disabled = false;
				msg.textContent = 'Could not load models.';
			} );
		} );
	} );

	// Copy buttons.
	$$( '[data-copy]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var text = b.getAttribute( 'data-copy' );
			var done = function () {
				var old = b.textContent;
				b.textContent = 'Copied';
				setTimeout( function () {
					b.textContent = old;
				}, 1500 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
			} else {
				var t = document.createElement( 'textarea' );
				t.value = text;
				document.body.appendChild( t );
				t.select();
				document.execCommand( 'copy' );
				t.remove();
				done();
			}
		} );
	} );

	// Ability on/off switches.
	$$( '[data-toggle]' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			var card = input.closest( '.wpc-ability' );
			post( 'wpc_toggle', { name: input.getAttribute( 'data-toggle' ), on: input.checked ? '1' : '' } ).then( function ( r ) {
				if ( ! r.success ) {
					input.checked = ! input.checked;
					return;
				}
				if ( card ) {
					card.classList.toggle( 'is-dim', ! input.checked );
				}
			} );
		} );
	} );

	// Ability search + category filter.
	var activeCat = 'all';
	var search = document.querySelector( '[data-filter-input]' );
	function applyFilter() {
		var q = search ? search.value.trim().toLowerCase() : '';
		$$( '.wpc-ability' ).forEach( function ( card ) {
			var okCat = 'all' === activeCat || card.getAttribute( 'data-cat' ) === activeCat;
			var okQ = ! q || card.getAttribute( 'data-search' ).indexOf( q ) !== -1;
			card.hidden = ! ( okCat && okQ );
		} );
	}
	$$( '[data-filter]' ).forEach( function ( chip ) {
		chip.addEventListener( 'click', function () {
			$$( '[data-filter]' ).forEach( function ( c ) {
				c.classList.remove( 'is-active' );
			} );
			chip.classList.add( 'is-active' );
			activeCat = chip.getAttribute( 'data-filter' );
			applyFilter();
		} );
	} );
	if ( search ) {
		search.addEventListener( 'input', applyFilter );
	}

	// Thumbs up / down on activity.
	$$( '.wpc-thumb' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var run = btn.getAttribute( 'data-run' );
			var wasOn = btn.classList.contains( 'is-on' );
			var value = wasOn ? 0 : btn.getAttribute( 'data-value' );
			post( 'wpc_feedback', { run: run, value: value } ).then( function ( r ) {
				if ( ! r.success ) {
					return;
				}
				$$( '.wpc-thumb[data-run="' + run + '"]' ).forEach( function ( b ) {
					b.classList.remove( 'is-on' );
				} );
				if ( ! wasOn ) {
					btn.classList.add( 'is-on' );
				}
			} );
		} );
	} );

	// Agent example chips fill the job box.
	$$( '[data-fill]' ).forEach( function ( chip ) {
		chip.addEventListener( 'click', function () {
			var box = chip.closest( 'form' ).querySelector( 'textarea' );
			if ( box && ! box.disabled ) {
				box.value = chip.getAttribute( 'data-fill' );
				box.focus();
			}
		} );
	} );

	// Live job view: poll while the agent works.
	var job = document.querySelector( '.wpc-job[data-live="1"]' );
	if ( job ) {
		var id = job.getAttribute( 'data-task' );
		var busy = false;
		var tick = function () {
			if ( busy ) {
				return;
			}
			busy = true;
			post( 'wpc_poll', { task: id } ).then( function ( r ) {
				busy = false;
				if ( ! r.success ) {
					return;
				}
				var d = r.data;
				var st = job.querySelector( '[data-status]' );
				st.textContent = d.label;
				st.className = 'wpc-status is-' + d.status;
				job.querySelector( '[data-steps]' ).textContent = d.steps;
				job.querySelector( '[data-log]' ).innerHTML = d.log;
				job.querySelector( '[data-result]' ).innerHTML = d.result;
				if ( [ 'queued', 'running' ].indexOf( d.status ) === -1 ) {
					clearInterval( timer );
					window.location.reload();
				}
			} ).catch( function () {
				busy = false;
			} );
		};
		var timer = setInterval( tick, 3000 );
		tick();
	}
} )();
