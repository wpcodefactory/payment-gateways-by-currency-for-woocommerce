/**
 * Payment Gateway Currency for WooCommerce - Admin settings
 *
 * On a phone the tabs are one row to swipe: show the open tab.
 *
 * @version 4.2.0
 * @since   4.2.0
 *
 * @author WPFactory
 */

jQuery( function ( $ ) {
	$( '.alg-wc-pgbc-header__tabs' ).each( function () {
		var current = $( this ).find( '.current' )[ 0 ];
		if ( current && this.scrollWidth > this.clientWidth ) {
			var a = this.getBoundingClientRect(), b = current.getBoundingClientRect();
			this.scrollLeft += b.left + b.width / 2 - a.left - a.width / 2;
		}
	} );
} );
