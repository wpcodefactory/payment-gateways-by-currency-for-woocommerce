<?php
/**
 * Payment Gateway Currency for WooCommerce - Convert - Original Amounts Class
 *
 * What the cart is worth in the shop currency. Dividing a converted total by the rate is off by cents,
 * because the converted total is rounded.
 *
 * @version 4.2.0
 * @since   4.2.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PGBC_Convert_Original' ) ) :

class Alg_WC_PGBC_Convert_Original {

	/**
	 * Taxes by rate ID, when they are rounded for the whole cart.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	private $taxes;

	/**
	 * Tax total, when taxes are rounded for each line.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	private $tax;

	/**
	 * get_num_decimals.
	 *
	 * Shop decimals, not those of the payment gateway.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function get_num_decimals() {
		return absint( get_option( 'woocommerce_price_num_decimals', 2 ) );
	}

	/**
	 * add_taxes.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   array $taxes  Converted taxes by rate ID.
	 * @param   float $factor
	 */
	private function add_taxes( $taxes, $factor ) {
		$do_round_total = ( 'yes' === get_option( 'woocommerce_tax_round_at_subtotal' ) );
		foreach ( (array) $taxes as $rate_id => $tax ) {
			$tax = (float) $tax * $factor;
			if ( $do_round_total ) {
				$this->taxes[ $rate_id ] = ( isset( $this->taxes[ $rate_id ] ) ? $this->taxes[ $rate_id ] : 0 ) + $tax;
			} else {
				$this->tax += wc_round_tax_total( $tax, $this->get_num_decimals() );
			}
		}
	}

	/**
	 * get_cart_amounts.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   WC_Cart $cart
	 * @param   float   $rate
	 * @return  array   Amounts in the shop currency
	 */
	function get_cart_amounts( $cart, $rate ) {

		$converter   = alg_wc_pgbc()->core->convert;
		$decimals    = $this->get_num_decimals();
		$this->taxes = array();
		$this->tax   = 0;
		$subtotal    = 0;
		$items_total = 0;
		$fees        = 0;
		$lines       = array();

		// Amounts that are not converted (see the "Advanced" section) are the same in both currencies
		$shipping_factor = ( $converter->get_option( 'shipping' ) ? 1 / $rate : 1 );
		$fee_factor      = ( $converter->get_option( 'cart_fee' ) ? 1 / $rate : 1 );
		$coupon_factor   = ( $converter->get_option( 'coupon' ) ? 1 / $rate : 1 );

		// Coupons: fixed amounts were converted by the rate, percentages follow the price
		$discounts = array( 'fixed' => 0, 'percent' => 0 );
		$totals    = $cart->get_coupon_discount_totals();
		foreach ( $cart->get_coupons() as $code => $coupon ) {
			$discounts[ $coupon->is_type( array( 'fixed_cart', 'fixed_product' ) ) ? 'fixed' : 'percent' ] += ( isset( $totals[ $code ] ) ? (float) $totals[ $code ] : 0 );
		}
		$fixed_part = ( array_sum( $discounts ) > 0 ? $discounts['fixed'] / array_sum( $discounts ) : 0 );

		// Products
		foreach ( $cart->get_cart() as $item ) {
			$converted = (float) $item['data']->get_price();
			$converter->pause();
			$price     = (float) $converter->prices->prepare_price( $item['data']->get_price() );
			$converter->unpause();

			$factor        = ( $converted > 0 ? $price / $converted : 1 / $rate );
			$discount      = (float) $item['line_subtotal'] - (float) $item['line_total'];
			$line_subtotal = (float) $item['line_subtotal'] * $factor;
			$line_total    = max( 0, $line_subtotal - $discount * ( $fixed_part * $coupon_factor + ( 1 - $fixed_part ) * $factor ) );

			$this->add_taxes(
				( isset( $item['line_tax_data']['total'] ) ? $item['line_tax_data']['total'] : array() ),
				( (float) $item['line_total'] > 0 ? $line_total / (float) $item['line_total'] : $factor )
			);
			$subtotal    += $line_subtotal;
			$items_total += $line_total;
			$lines[]      = array(
				'product_id'   => $item['product_id'],
				'variation_id' => $item['variation_id'],
				'quantity'     => $item['quantity'],
				'subtotal'     => round( $line_subtotal, $decimals ),
				'total'        => round( $line_total, $decimals ),
			);
		}

		// Shipping
		$shipping = (float) $cart->get_shipping_total() * $shipping_factor;
		$this->add_taxes( $cart->get_shipping_taxes(), $shipping_factor );

		// Fees
		foreach ( $cart->get_fees() as $fee ) {
			$fees += (float) $fee->total * $fee_factor;
			$this->add_taxes( ( isset( $fee->tax_data ) ? $fee->tax_data : array() ), $fee_factor );
		}

		// Taxes
		foreach ( $this->taxes as $tax ) {
			$this->tax += wc_round_tax_total( $tax, $decimals );
		}

		return array(
			'total'         => round( max( 0, round( $items_total + $shipping + $fees, $decimals ) + $this->tax ), $decimals ),
			'subtotal'      => round( $subtotal, $decimals ),
			'discount'      => round( $subtotal - $items_total, $decimals ),
			'shipping'      => round( $shipping, $decimals ),
			'fees'          => round( $fees, $decimals ),
			'tax'           => round( $this->tax, $decimals ),
			'lines'         => $lines,
			'charged_total' => (float) $cart->get_total( 'edit' ),
		);

	}

	/**
	 * get_order_total.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   WC_Order $order
	 * @param   array    $data  Conversion data of the order.
	 * @return  float|false
	 */
	function get_order_total( $order, $data ) {
		if ( empty( $data['convert_price_rate'] ) || (float) $data['convert_price_rate'] <= 0 ) {
			return false;
		}
		$total = (float) $order->get_total();
		return (
			isset( $data['original']['total'], $data['original']['charged_total'] ) &&
			abs( $total - (float) $data['original']['charged_total'] ) < 0.000001 ?
			(float) $data['original']['total'] : // The order was not changed since.
			$total / (float) $data['convert_price_rate']
		);
	}

}

endif;

return new Alg_WC_PGBC_Convert_Original();
