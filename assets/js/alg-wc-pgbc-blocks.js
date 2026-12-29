/**
 * Payment Gateway Currency for WooCommerce - Cart and Checkout blocks
 *
 * Tells the server which payment method is selected, and shows the original total.
 *
 * @version 4.2.1
 * @since   4.2.0
 *
 * @author WPFactory
 */

( function ( wp, wc, settings ) {
	'use strict';

	var namespace = 'alg-wc-pgbc';
	var lastSent  = '';

	if ( ! wp || ! wc || ! wp.data || ! wc.blocksCheckout ) {
		return;
	}

	// The server must know if the cart is shown on the cart page or on the checkout page.
	wp.apiFetch.use( function ( options, next ) {
		if ( -1 !== String( options.path || options.url || '' ).indexOf( 'wc/store' ) ) {
			options = Object.assign( {}, options, {
				headers: Object.assign( {}, options.headers, { 'X-Alg-WC-PGBC-Page': settings.page } )
			} );
		}
		return next( options );
	} );

	/**
	 * "Place order" waits until the totals are updated.
	 *
	 * @param {boolean} isBusy
	 */
	function setBusy( isBusy ) {
		var checkout = wp.data.dispatch( 'wc/store/checkout' ) || {};
		var action   = ( isBusy ?
			checkout.__internalStartCalculation || checkout.__internalIncrementCalculating :
			checkout.__internalFinishCalculation || checkout.__internalDecrementCalculating );
		if ( action ) {
			action();
		}
	}

	/**
	 * Send the selected payment method, if the totals are for another one.
	 */
	function sendPaymentMethod() {
		var payment = wp.data.select( 'wc/store/payment' );
		var cart    = wp.data.select( 'wc/store/cart' );
		var method  = ( payment && payment.getActivePaymentMethod ? payment.getActivePaymentMethod() : '' );
		var data, done;

		if ( ! method || method === lastSent || ! cart ) {
			return;
		}
		data = ( cart.getCartData().extensions || {} )[ namespace ];
		if ( ! data ) {
			return; // The cart is not loaded yet: try again on the next change.
		}
		lastSent = method;
		if ( data.payment_method === method ) {
			return;
		}

		done = function () {
			setBusy( false );
		};
		setBusy( true );
		wc.blocksCheckout.extensionCartUpdate( {
			namespace: namespace,
			data: { payment_method: method }
		} ).then( done, done );
	}

	if ( 'checkout' === settings.page ) {
		wp.data.subscribe( sendPaymentMethod );
	}

	/**
	 * "Your total of 100 USD is charged as 92 EUR".
	 *
	 * @param {Object} props
	 * @return {Object|null}
	 */
	function ChargeLine( props ) {
		var data = ( props.extensions || {} )[ namespace ];
		return ( data && data.charge_line ?
			wp.element.createElement( 'div', { className: 'wc-block-components-totals-wrapper' },
				wp.element.createElement( 'div', { className: 'wc-block-components-totals-item alg-wc-pgbc-charge-line' },
					wp.element.createElement( 'small', null, data.charge_line )
				)
			) :
			null );
	}

	if ( wp.plugins && wc.blocksCheckout.ExperimentalOrderMeta ) {
		wp.plugins.registerPlugin( namespace, {
			scope: 'woocommerce-checkout',
			render: function () {
				return wp.element.createElement( wc.blocksCheckout.ExperimentalOrderMeta, null, wp.element.createElement( ChargeLine ) );
			}
		} );
	}

}( window.wp, window.wc, window.alg_wc_pgbc_blocks ) );
