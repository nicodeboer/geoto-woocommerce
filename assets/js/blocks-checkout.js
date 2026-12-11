/* global wp, geotoPostcodeCheck */
/**
 * Geoto Postcode Check: Cart & Checkout blocks.
 *
 * Watches the checkout's address in the wc/store/cart data store and, once a Dutch
 * postcode and house number are known, fills in street, city and postcode.
 */
( function ( data, apiFetch, settings ) {
	'use strict';

	if ( ! data || ! apiFetch || ! settings ) {
		return;
	}

	var STORE = 'wc/store/cart';
	var NUMBER_KEY = 'geoto/house-number';
	var SUFFIX_KEY = 'geoto/house-number-suffix';
	var POSTCODE = /^[1-9][0-9]{3}\s?[a-zA-Z]{2}$/;
	var NUMBER = /^[1-9][0-9]{0,4}$/;
	var SETTERS = { billing: 'setBillingAddress', shipping: 'setShippingAddress' };

	var last = {};
	var timers = {};
	var locked = {};
	var statuses = {};
	var controllers = {};

	function inputId( type, key ) {
		// "geoto/house-number" is rendered as id "billing-geoto-house-number".
		return type + '-' + key.replace( /\//g, '-' );
	}

	function fieldInput( type, key ) {
		return document.getElementById( inputId( type, key ) );
	}

	function statusEl( type ) {
		var number = fieldInput( type, NUMBER_KEY );

		if ( ! number ) {
			return null;
		}

		var form = number.closest( '.wc-block-components-address-form' );

		if ( ! form ) {
			return null;
		}

		var el = form.querySelector( '.geoto-pc-status' );

		if ( ! el ) {
			el = document.createElement( 'p' );
			el.className = 'geoto-pc-status';
			el.setAttribute( 'role', 'status' );
			el.setAttribute( 'aria-live', 'polite' );
			form.appendChild( el );
		}

		return el;
	}

	function render( type ) {
		var el = statusEl( type );
		var state = statuses[ type ] || { kind: '', text: '' };

		if ( el ) {
			el.setAttribute( 'data-kind', state.kind );
			el.textContent = state.text;
			el.hidden = ! state.text;

			if ( locked[ type ] && settings.lockFields ) {
				var link = document.createElement( 'a' );
				link.href = '#';
				link.className = 'geoto-pc-edit';
				link.textContent = settings.i18n.edit;
				link.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					locked[ type ] = false;
					render( type );
					var street = fieldInput( type, 'address_1' );
					if ( street ) {
						street.focus();
					}
				} );
				el.appendChild( document.createTextNode( ' ' ) );
				el.appendChild( link );
			}
		}

		[ 'address_1', 'city' ].forEach( function ( key ) {
			var input = fieldInput( type, key );
			if ( input ) {
				var lock = !! ( settings.lockFields && locked[ type ] );
				input.readOnly = lock;
				input.classList.toggle( 'geoto-pc-locked', lock );
			}
		} );
	}

	function setStatus( type, kind, text, isLocked ) {
		statuses[ type ] = { kind: kind, text: text };
		locked[ type ] = !! isLocked;
		render( type );
	}

	function addressOf( type ) {
		var customer = data.select( STORE ).getCustomerData();
		return 'billing' === type ? customer.billingAddress : customer.shippingAddress;
	}

	function lookup( type ) {
		var address = addressOf( type ) || {};
		var postcode = String( address.postcode || '' ).trim();
		var number = String( address[ NUMBER_KEY ] || '' ).trim();
		var suffix = String( address[ SUFFIX_KEY ] || '' ).trim();

		if ( 'NL' !== address.country || ! POSTCODE.test( postcode ) || ! NUMBER.test( number ) ) {
			if ( last[ type ] ) {
				setStatus( type, '', '', false );
			}
			last[ type ] = null;
			return;
		}

		var key = [ postcode.replace( /\s/g, '' ).toUpperCase(), number, suffix.toLowerCase() ].join( '|' );

		if ( key === last[ type ] ) {
			return;
		}

		last[ type ] = key;

		if ( controllers[ type ] && controllers[ type ].abort ) {
			controllers[ type ].abort();
		}

		var controller = 'undefined' !== typeof AbortController ? new AbortController() : null;
		controllers[ type ] = controller;

		setStatus( type, 'busy', settings.i18n.searching, false );

		var url = settings.endpoint +
			( settings.endpoint.indexOf( '?' ) === -1 ? '?' : '&' ) +
			'postcode=' + encodeURIComponent( postcode ) +
			'&huisnummer=' + encodeURIComponent( number ) +
			'&toevoeging=' + encodeURIComponent( suffix );

		apiFetch( { url: url, signal: controller ? controller.signal : undefined } )
			.then( function ( res ) {
				if ( last[ type ] !== key ) {
					return;
				}

				if ( res && 'found' === res.status ) {
					var update = {
						address_1: res.address.address_1,
						city: res.address.city,
						postcode: res.address.postcode,
					};
					var current = addressOf( type ) || {};
					var dispatch = data.dispatch( STORE );
					var merged = Object.assign( {}, current, update );

					dispatch[ SETTERS[ type ] ]( merged );

					// "Use same address for billing": keep billing in step with shipping.
					if ( 'shipping' === type && data.select( 'wc/store/checkout' ) && data.select( 'wc/store/checkout' ).getUseShippingAsBilling() ) {
						dispatch.setBillingAddress( Object.assign( {}, addressOf( 'billing' ) || {}, merged ) );
					}

					setStatus( type, 'found', res.address.address_1 + ', ' + res.address.postcode + ' ' + res.address.city, true );
				} else if ( res && 'not_found' === res.status ) {
					setStatus( type, 'error', settings.i18n.notFound, false );
				} else {
					setStatus( type, 'warning', settings.i18n.unavailable, false );
				}
			} )
			.catch( function ( err ) {
				if ( err && 'AbortError' === err.name ) {
					return;
				}
				if ( last[ type ] !== key ) {
					return;
				}
				if ( err && err.data && 'invalid' === err.data.status ) {
					setStatus( type, '', '', false );
				} else if ( err && 'invalid' === err.status ) {
					setStatus( type, '', '', false );
				} else {
					setStatus( type, 'warning', settings.i18n.unavailable, false );
				}
			} );
	}

	function signature( address ) {
		address = address || {};
		return [ address.country, address.postcode, address[ NUMBER_KEY ], address[ SUFFIX_KEY ] ].join( '|' );
	}

	var seen = {};

	function onChange() {
		[ 'shipping', 'billing' ].forEach( function ( type ) {
			var sig = signature( addressOf( type ) );

			if ( sig !== seen[ type ] ) {
				seen[ type ] = sig;
				clearTimeout( timers[ type ] );
				timers[ type ] = setTimeout( function () {
					lookup( type );
				}, 500 );
			}

			// React may re-render the form; put the status line and lock back.
			if ( statuses[ type ] && statuses[ type ].text ) {
				var el = statusEl( type );
				if ( el && el.textContent.indexOf( statuses[ type ].text ) !== 0 ) {
					render( type );
				} else {
					var street = fieldInput( type, 'address_1' );
					if ( street && street.readOnly !== !! ( settings.lockFields && locked[ type ] ) ) {
						render( type );
					}
				}
			}
		} );
	}

	data.subscribe( onChange, STORE );

	// The form mounts after the store is ready; re-attach the status line when it does.
	if ( 'undefined' !== typeof MutationObserver ) {
		var pending = false;
		new MutationObserver( function () {
			if ( pending ) {
				return;
			}
			pending = true;
			window.requestAnimationFrame( function () {
				pending = false;
				onChange();
			} );
		} ).observe( document.body, { childList: true, subtree: true } );
	}
} )( window.wp && window.wp.data, window.wp && window.wp.apiFetch, window.geotoPostcodeCheck );
