/* global jQuery, geotoPostcodeCheck */
/**
 * Geoto Postcode Check: classic checkout and My Account address form.
 */
( function ( $, settings ) {
	'use strict';

	if ( ! settings ) {
		return;
	}

	var POSTCODE = /^[1-9][0-9]{3}\s?[a-zA-Z]{2}$/;
	var NUMBER = /^[1-9][0-9]{0,4}$/;

	function field( type, name ) {
		return $( '#' + type + '_' + name );
	}

	function status( type ) {
		var row = $( '#' + type + '_geoto_house_number_field' );
		var el = row.siblings( '.geoto-pc-status[data-type="' + type + '"]' );

		if ( ! el.length ) {
			el = $( '<p class="geoto-pc-status form-row form-row-wide" role="status" aria-live="polite"></p>' ).attr( 'data-type', type );
			$( '#' + type + '_geoto_house_number_suffix_field' ).after( el );
		}

		return el;
	}

	function setStatus( type, kind, text ) {
		status( type )
			.attr( 'data-kind', kind || '' )
			.text( text || '' )
			.toggle( !! text );
	}

	function lock( type, locked ) {
		if ( ! settings.lockFields ) {
			return;
		}

		[ 'address_1', 'city' ].forEach( function ( name ) {
			field( type, name ).prop( 'readonly', locked ).toggleClass( 'geoto-pc-locked', locked );
		} );

		var el = status( type );
		el.find( '.geoto-pc-edit' ).remove();

		if ( locked ) {
			$( '<a href="#" class="geoto-pc-edit"></a>' )
				.text( settings.i18n.edit )
				.on( 'click', function ( e ) {
					e.preventDefault();
					lock( type, false );
					field( type, 'address_1' ).trigger( 'focus' );
				} )
				.appendTo( el.append( ' ' ) );
		}
	}

	var timers = {};
	var requests = {};
	var last = {};

	function lookup( type ) {
		var country = field( type, 'country' ).val();
		var postcode = ( field( type, 'postcode' ).val() || '' ).trim();
		var number = ( field( type, 'geoto_house_number' ).val() || '' ).trim();
		var suffix = ( field( type, 'geoto_house_number_suffix' ).val() || '' ).trim();

		if ( 'NL' !== country || ! POSTCODE.test( postcode ) || ! NUMBER.test( number ) ) {
			setStatus( type, '', '' );
			lock( type, false );
			last[ type ] = null;
			return;
		}

		var key = [ postcode.replace( /\s/g, '' ).toUpperCase(), number, suffix.toLowerCase() ].join( '|' );

		if ( key === last[ type ] ) {
			return;
		}

		last[ type ] = key;

		if ( requests[ type ] ) {
			requests[ type ].abort();
		}

		setStatus( type, 'busy', settings.i18n.searching );

		requests[ type ] = $.ajax( {
			url: settings.endpoint,
			data: { postcode: postcode, huisnummer: number, toevoeging: suffix },
			dataType: 'json',
		} )
			.done( function ( res ) {
				if ( res && 'found' === res.status ) {
					field( type, 'address_1' ).val( res.address.address_1 ).trigger( 'change' );
					field( type, 'city' ).val( res.address.city ).trigger( 'change' );
					field( type, 'postcode' ).val( res.address.postcode );
					setStatus( type, 'found', res.address.address_1 + ', ' + res.address.postcode + ' ' + res.address.city );
					lock( type, true );
					$( document.body ).trigger( 'update_checkout' );
				} else if ( res && 'not_found' === res.status ) {
					setStatus( type, 'error', settings.i18n.notFound );
					lock( type, false );
				} else {
					setStatus( type, 'warning', settings.i18n.unavailable );
					lock( type, false );
				}
			} )
			.fail( function ( xhr, textStatus ) {
				if ( 'abort' === textStatus ) {
					return;
				}
				var res = xhr.responseJSON;
				if ( res && 'invalid' === res.status ) {
					setStatus( type, '', '' );
				} else {
					setStatus( type, 'warning', settings.i18n.unavailable );
				}
				lock( type, false );
			} );
	}

	function schedule( type, delay ) {
		clearTimeout( timers[ type ] );
		timers[ type ] = setTimeout( function () {
			lookup( type );
		}, delay );
	}

	[ 'billing', 'shipping' ].forEach( function ( type ) {
		var selector = [ 'postcode', 'geoto_house_number', 'geoto_house_number_suffix' ]
			.map( function ( name ) {
				return '#' + type + '_' + name;
			} )
			.join( ',' );

		$( document.body )
			.on( 'input', selector, function () {
				schedule( type, 500 );
			} )
			.on( 'change blur', selector, function () {
				schedule( type, 0 );
			} )
			.on( 'change', '#' + type + '_country', function () {
				last[ type ] = null;
				schedule( type, 0 );
			} );

		// Returning customer with a known address: check it straight away.
		$( function () {
			schedule( type, 0 );
		} );
	} );
} )( jQuery, window.geotoPostcodeCheck );
