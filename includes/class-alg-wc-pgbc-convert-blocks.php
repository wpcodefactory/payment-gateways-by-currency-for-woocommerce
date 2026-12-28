<?php
/**
 * Payment Gateway Currency for WooCommerce - Convert - Cart and Checkout Blocks Class
 *
 * The blocks work through the Store API: there is no checkout page and no AJAX action to look at.
 *
 * @version 4.2.0
 * @since   4.2.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PGBC_Convert_Blocks' ) ) :

class Alg_WC_PGBC_Convert_Blocks {

	/**
	 * Current Store API route: `false`, `cart` or `checkout`.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public $route = false;

	/**
	 * Is it the request that places the order?
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public $is_place_order = false;

	/**
	 * Payment method sent with the current Store API request.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public $gateway = '';

	/**
	 * Is the script on the page already?
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public $is_script_added = false;

	/**
	 * Constructor.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function __construct() {

		if ( 'yes' !== get_option( 'alg_wc_pgbc_convert_currency_enabled', 'no' ) ) {
			return;
		}

		// Route
		add_filter( 'rest_request_before_callbacks', array( $this, 'set_route' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'unset_route' ), PHP_INT_MAX, 3 );

		// Order data
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'save_order_data' ), PHP_INT_MAX );

		// Regular and sale prices (the blocks compare them with the price)
		foreach ( array( 'product', 'product_variation' ) as $type ) {
			foreach ( array( 'regular_price', 'sale_price' ) as $price ) {
				add_filter( "woocommerce_{$type}_get_{$price}", array( $this, 'convert_compared_price' ), PHP_INT_MAX, 2 );
			}
		}

		// Payment method selected in the block
		add_action( 'woocommerce_init', array( $this, 'register' ) );
		add_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after', array( $this, 'enqueue_script' ) );
		add_action( 'woocommerce_blocks_enqueue_cart_block_scripts_after', array( $this, 'enqueue_script' ) );

	}

	/**
	 * get_converter.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function get_converter() {
		return alg_wc_pgbc()->core->convert;
	}

	/**
	 * get_route.
	 *
	 * Orders that exist already (e.g., `checkout/123`) keep their currency: only the cart is converted.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   WP_REST_Request $request
	 * @return  string|false
	 */
	function get_route( $request ) {
		return (
			is_a( $request, 'WP_REST_Request' ) &&
			preg_match( '#^/wc/store(?:/v\d+)?/(cart(?=/|$)|checkout$)#', untrailingslashit( $request->get_route() ), $matches ) ?
			$matches[1] : false
		);
	}

	/**
	 * set_route.
	 *
	 * Runs before the cart is loaded, also for each request in a batch.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function set_route( $response, $handler, $request ) {

		$this->route          = $this->get_route( $request );
		$this->gateway        = '';
		$this->is_place_order = ( 'checkout' === $this->route && 'POST' === $request->get_method() );

		if ( 'checkout' === $this->route && is_string( $request['payment_method'] ) ) {
			$this->gateway = sanitize_text_field( $request['payment_method'] );
		}

		// "After checkout" only: the total is expected to change when the order is placed
		if ( 'no' === get_option( 'alg_wc_pgbc_convert_currency_on_checkout', 'yes' ) && $this->is_place_order ) {
			$this->get_converter()->prices->add_hooks();
			if ( $this->get_converter()->is_gateway_converted( $this->get_converter()->get_current_gateway() ) ) {
				$request->set_param( 'expected_total', '' );
			}
		}

		return $response;
	}

	/**
	 * unset_route.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function unset_route( $response, $handler, $request ) {
		$this->route          = false;
		$this->gateway        = '';
		$this->is_place_order = false;
		return $response;
	}

	/**
	 * get_page.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  string `cart`, `checkout` or an empty string
	 */
	function get_page() {
		$page = ( isset( $_SERVER['HTTP_X_ALG_WC_PGBC_PAGE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_X_ALG_WC_PGBC_PAGE'] ) ) : '' );
		return ( in_array( $page, array( 'cart', 'checkout' ), true ) ? $page : '' );
	}

	/**
	 * do_convert.
	 *
	 * Same rules as on the classic pages: see "Convert on" and "Convert on AJAX".
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  bool
	 */
	function do_convert() {

		if ( $this->is_place_order ) {
			return true;
		}

		switch ( get_option( 'alg_wc_pgbc_convert_currency_on_checkout', 'yes' ) ) {
			case 'no':
				return false;
			case 'checkout_only':
				return ( 'checkout' === $this->route || 'checkout' === $this->get_page() );
			default:
				return (
					'checkout' === $this->route ||
					'' !== $this->get_page() ||
					'yes' === get_option( 'alg_wc_pgbc_convert_currency_on_ajax', 'yes' )
				);
		}

	}

	/**
	 * is_block_page.
	 *
	 * The first cart data of the blocks is printed with the page.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  bool
	 */
	function is_block_page() {
		static $res = array();
		if ( ! did_action( 'wp' ) || ! ( is_cart() || is_checkout() ) ) {
			return false;
		}
		$page_id = get_queried_object_id();
		if ( ! isset( $res[ $page_id ] ) ) {
			$res[ $page_id ] = ( has_block( 'woocommerce/checkout', $page_id ) || has_block( 'woocommerce/cart', $page_id ) );
		}
		return $res[ $page_id ];
	}

	/**
	 * convert_compared_price.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function convert_compared_price( $price, $product ) {
		return ( $price && ( $this->route || $this->is_block_page() ) && 'no' !== get_option( 'alg_wc_pgbc_convert_currency_on_checkout', 'yes' ) ?
			$this->get_converter()->prices->convert_product_amount( $price ) :
			$price );
	}

	/**
	 * save_order_data.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function save_order_data( $order ) {
		if ( 'checkout' === $this->route ) {
			$this->get_converter()->save_order_pgbc_data( $order->get_id(), $order );
		}
	}

	/**
	 * register.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function register() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback( array(
				'namespace' => 'alg-wc-pgbc',
				'callback'  => array( $this, 'set_payment_method' ),
			) );
		}
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data( array(
				'endpoint'        => 'cart',
				'namespace'       => 'alg-wc-pgbc',
				'data_callback'   => array( $this, 'get_cart_data' ),
				'schema_callback' => array( $this, 'get_cart_schema' ),
				'schema_type'     => ARRAY_A,
			) );
		}
	}

	/**
	 * set_payment_method.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function set_payment_method( $data ) {
		$gateway = ( isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ? sanitize_text_field( $data['payment_method'] ) : '' );
		if ( '' !== $gateway && WC()->session && array_key_exists( $gateway, WC()->payment_gateways()->payment_gateways() ) ) {
			WC()->session->set( 'chosen_payment_method', $gateway );
		}
	}

	/**
	 * get_cart_data.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function get_cart_data() {
		$gateway = $this->get_converter()->get_current_gateway();
		return array(
			'payment_method' => ( $gateway ? (string) $gateway : '' ),
			'charge_line'    => $this->get_converter()->info_frontend->get_charge_line_text(),
		);
	}

	/**
	 * get_cart_schema.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function get_cart_schema() {
		return array(
			'payment_method' => array(
				'description' => __( 'Payment gateway the prices are shown for.', 'payment-gateways-by-currency-for-woocommerce' ),
				'type'        => 'string',
				'readonly'    => true,
			),
			'charge_line'    => array(
				'description' => __( 'Original total and converted total.', 'payment-gateways-by-currency-for-woocommerce' ),
				'type'        => 'string',
				'readonly'    => true,
			),
		);
	}

	/**
	 * enqueue_script.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function enqueue_script() {
		if ( $this->is_script_added || is_admin() || 'no' === get_option( 'alg_wc_pgbc_convert_currency_on_checkout', 'yes' ) ) {
			return;
		}
		$this->is_script_added = true;
		$file = '/assets/js/alg-wc-pgbc-blocks.js';
		wp_enqueue_script(
			'alg-wc-pgbc-blocks',
			alg_wc_pgbc()->plugin_url() . $file,
			array( 'wp-api-fetch', 'wp-data', 'wp-element', 'wp-plugins', 'wc-blocks-checkout', 'wc-blocks-data-store' ),
			alg_wc_pgbc()->version . '.' . filemtime( alg_wc_pgbc()->plugin_path() . $file ), // Caches must not serve an older file.
			true
		);
		wp_localize_script( 'alg-wc-pgbc-blocks', 'alg_wc_pgbc_blocks', array(
			'page' => ( is_checkout() ? 'checkout' : 'cart' ),
		) );
	}

}

endif;

return new Alg_WC_PGBC_Convert_Blocks();
