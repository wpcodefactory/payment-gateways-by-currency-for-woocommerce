<?php
/**
 * Payment Gateway Currency for WooCommerce - Restrict
 *
 * @version 4.2.0
 * @since   2.0.0
 *
 * @author  Algoritmika Ltd.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PGBC_Restrict' ) ) :

class Alg_WC_PGBC_Restrict {

	/**
	 * Constructor.
	 *
	 * @version 2.0.0
	 * @since   2.0.0
	 */
	function __construct() {
		if ( 'yes' === get_option( 'alg_wc_payment_gateways_by_currency_plugin_enabled', 'no' ) ) {
			add_filter( 'woocommerce_available_payment_gateways', array( $this, 'restrict_payment_gateways' ), PHP_INT_MAX );
		}
	}

	/**
	 * restrict_payment_gateways.
	 *
	 * With "Convert Currency", a gateway is hidden only if both the shop currency and the converted currency are not allowed for it: selecting a gateway
	 * that is converted must not hide it, or the other gateways.
	 *
	 * @version 4.2.1
	 * @since   1.0.0
	 */
	function restrict_payment_gateways( $available_gateways ) {
		$order            = ( ( $core = alg_wc_pgbc()->core ) ? $core->convert->get_pay_page_order() : false ); // Payment link: currency of the order.
		$currencies       = array( $order ? $order->get_currency() : get_woocommerce_currency() );
		if ( ! $order && $core ) {
			$core->convert->pause();
			$currencies[] = get_woocommerce_currency();
			$core->convert->unpause();
			$currencies = array_unique( $currencies );
		}
		$incl_currencies  = get_option( 'alg_wc_payment_gateways_by_currency_incl', array() );
		$excl_currencies  = get_option( 'alg_wc_payment_gateways_by_currency_excl', array() );
		foreach ( $available_gateways as $key => $gateway ) {
			if ( ! apply_filters( 'alg_wc_pgbc_pre_check', ( in_array( $key, array( 'bacs', 'cheque', 'paypal', 'cod', 'ppcp-gateway' ) ) ) ) ) {
				continue;
			}
			$is_allowed = false;
			foreach ( $currencies as $currency ) {
				if (
					( empty( $incl_currencies[ $key ] ) ||   in_array( $currency, $incl_currencies[ $key ] ) ) &&
					( empty( $excl_currencies[ $key ] ) || ! in_array( $currency, $excl_currencies[ $key ] ) )
				) {
					$is_allowed = true;
					break;
				}
			}
			if ( ! $is_allowed ) {
				unset( $available_gateways[ $key ] );
			}
		}
		return $available_gateways;
	}

}

endif;

return new Alg_WC_PGBC_Restrict();
