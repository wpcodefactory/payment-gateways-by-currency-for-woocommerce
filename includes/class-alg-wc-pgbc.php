<?php
/**
 * Payment Gateway Currency for WooCommerce - Main Class
 *
 * @version 4.2.0
 * @since   1.0.0
 *
 * @author  Algoritmika Ltd.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PGBC' ) ) :

final class Alg_WC_PGBC {

	/**
	 * Plugin version.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	public $version = ALG_WC_PGBC_VERSION;

	/**
	 * core.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $core;

	/**
	 * @var   Alg_WC_PGBC The single instance of the class
	 * @since 1.0.0
	 */
	protected static $_instance = null;

	/**
	 * Main Alg_WC_PGBC Instance
	 *
	 * Ensures only one instance of Alg_WC_PGBC is loaded or can be loaded.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @static
	 * @return  Alg_WC_PGBC - Main instance
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Alg_WC_PGBC Constructor.
	 *
	 * @version 4.1.0
	 * @since   1.0.0
	 *
	 * @access  public
	 */
	function __construct() {

		// Check for active WooCommerce plugin
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		// Load libs
		if ( is_admin() ) {
			require_once plugin_dir_path( ALG_WC_PGBC_FILE ) . 'vendor/autoload.php';
		}

		// Set up localisation
		add_action( 'init', array( $this, 'localize' ) );

		// Declare compatibility with custom order tables for WooCommerce
		add_action( 'before_woocommerce_init', array( $this, 'wc_declare_compatibility' ) );

		// Pro
		if ( 'payment-gateways-by-currency-for-woocommerce-pro.php' === basename( ALG_WC_PGBC_FILE ) ) {
			require_once plugin_dir_path( __FILE__ ) . 'pro/class-alg-wc-pgbc-pro.php';
		}

		// Include required files
		$this->includes();

		// Admin
		if ( is_admin() ) {
			$this->admin();
		}
	}

	/**
	 * localize.
	 *
	 * @version 2.1.0
	 * @since   1.4.0
	 */
	function localize() {
		load_plugin_textdomain(
			'payment-gateways-by-currency-for-woocommerce',
			false,
			dirname( plugin_basename( ALG_WC_PGBC_FILE ) ) . '/langs/'
		);
	}

	/**
	 * wc_declare_compatibility.
	 *
	 * @version 4.2.0
	 * @since   3.6.0
	 *
	 * @see     https://github.com/woocommerce/woocommerce/wiki/High-Performance-Order-Storage-Upgrade-Recipe-Book#declaring-extension-incompatibility
	 */
	function wc_declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			$files = ( defined( 'ALG_WC_PGBC_FILE_FREE' ) ?
				array( ALG_WC_PGBC_FILE, ALG_WC_PGBC_FILE_FREE ) :
				array( ALG_WC_PGBC_FILE )
			);
			foreach ( $files as $file ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $file, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $file, true );
			}
		}
	}

	/**
	 * Include required core files used in admin and on the frontend.
	 *
	 * @version 4.1.0
	 * @since   1.0.0
	 */
	function includes() {
		$this->core = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-pgbc-core.php';
	}

	/**
	 * admin.
	 *
	 * @version 4.2.0
	 * @since   1.1.0
	 */
	function admin() {

		// Action links
		add_filter( 'plugin_action_links_' . plugin_basename( ALG_WC_PGBC_FILE ), array( $this, 'action_links' ) );

		// "Recommendations" page
		add_action( 'init', array( $this, 'add_cross_selling_library' ) );

		// WC Settings tab as WPFactory submenu item
		add_action( 'init', array( $this, 'move_wc_settings_tab_to_wpfactory_menu' ) );

		// Settings
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_woocommerce_settings_tab' ) );

		// Missing or old rates
		add_action( 'admin_notices', array( $this, 'rate_warnings' ) );

		// Version update
		if ( get_option( 'alg_wc_payment_gateways_by_currency_version', '' ) !== $this->version ) {
			add_action( 'admin_init', array( $this, 'version_updated' ) );
		}

	}

	/**
	 * Show action links on the plugin screen.
	 *
	 * @version 4.1.0
	 * @since   1.0.0
	 *
	 * @param   mixed $links
	 * @return  array
	 */
	function action_links( $links ) {
		$custom_links = array();
		$custom_links[] = '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=alg_wc_pgbc' ) . '">' .
			__( 'Settings', 'payment-gateways-by-currency-for-woocommerce' ) .
		'</a>';
		if ( 'payment-gateways-by-currency-for-woocommerce.php' === basename( ALG_WC_PGBC_FILE ) ) {
			$custom_links[] = '<a target="_blank" style="font-weight: bold; color: green;" href="https://wpfactory.com/item/payment-gateways-by-currency-for-woocommerce/">' .
				__( 'Go Pro', 'payment-gateways-by-currency-for-woocommerce' ) .
			'</a>';
		}
		return array_merge( $custom_links, $links );
	}

	/**
	 * add_cross_selling_library.
	 *
	 * @version 4.1.0
	 * @since   4.1.0
	 */
	function add_cross_selling_library() {

		if ( ! class_exists( '\WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling' ) ) {
			return;
		}

		$cross_selling = new \WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling();
		$cross_selling->setup( array( 'plugin_file_path' => ALG_WC_PGBC_FILE ) );
		$cross_selling->init();

	}

	/**
	 * move_wc_settings_tab_to_wpfactory_menu.
	 *
	 * @version 4.1.3
	 * @since   4.1.0
	 */
	function move_wc_settings_tab_to_wpfactory_menu() {

		if ( ! class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
			return;
		}

		$wpfactory_admin_menu = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();

		if ( ! method_exists( $wpfactory_admin_menu, 'move_wc_settings_tab_to_wpfactory_menu' ) ) {
			return;
		}

		$wpfactory_admin_menu->move_wc_settings_tab_to_wpfactory_menu( array(
			'wc_settings_tab_id' => 'alg_wc_pgbc',
			'menu_title'         => __( 'Payment Gateway Currency', 'payment-gateways-by-currency-for-woocommerce' ),
			'page_title'         => __( 'Payment Gateway Currency', 'payment-gateways-by-currency-for-woocommerce' ),
			'plugin_icon'        => array(
				'get_url_method'    => 'wporg_plugins_api',
				'wporg_plugin_slug' => 'payment-gateways-by-currency-for-woocommerce',
			),
		) );

	}

	/**
	 * Add Payment Gateway Currency settings tab to WooCommerce settings.
	 *
	 * @version 4.1.0
	 * @since   1.0.0
	 */
	function add_woocommerce_settings_tab( $settings ) {
		$settings[] = require_once plugin_dir_path( __FILE__ ) . 'settings/class-alg-wc-settings-pgbc.php';
		return $settings;
	}

	/**
	 * rate_warnings.
	 *
	 * On the "Orders" page. On the settings page they are above the settings.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function rate_warnings() {
		$screen = get_current_screen();
		if (
			! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ||
			isset( $_GET['action'] ) || ! current_user_can( 'manage_woocommerce' ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return;
		}
		foreach ( $this->core->convert->rates->get_warnings() as $warning ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Payment Gateway Currency', 'payment-gateways-by-currency-for-woocommerce' ) . ':</strong> ' .
				esc_html( $warning ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=alg_wc_pgbc' ) ) . '">' .
				esc_html__( 'Settings', 'payment-gateways-by-currency-for-woocommerce' ) . '</a></p></div>';
		}
	}

	/**
	 * get_recommended_options.
	 *
	 * On for new stores. Current stores choose, as these options change amounts or what customers see.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  array
	 */
	function get_recommended_options() {
		return array(
			'alg_wc_pgbc_convert_currency_cache_product_id'      => 'product_id_and_price',
			'alg_wc_pgbc_convert_currency_shipping_percent_once' => 'yes',
			'alg_wc_pgbc_convert_currency_charge_line'           => 'yes',
		);
	}

	/**
	 * set_recommended_options.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function set_recommended_options() {
		foreach ( $this->get_recommended_options() as $option => $value ) {
			add_option( $option, $value );
		}
	}

	/**
	 * is_new_store.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  bool
	 */
	function is_new_store() {
		foreach ( array(
			'alg_wc_payment_gateways_by_currency_version',
			'alg_wc_payment_gateways_by_currency_plugin_enabled',
			'alg_wc_pgbc_convert_currency_enabled',
			'alg_wc_pgbc_convert_currency',
		) as $option ) {
			if ( false !== get_option( $option ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * version_updated.
	 *
	 * @version 4.2.0
	 * @since   1.1.0
	 */
	function version_updated() {
		if ( $this->is_new_store() ) {
			$this->set_recommended_options();
		}
		do_action( 'alg_wc_pgbc_version_updated' );
		update_option( 'alg_wc_payment_gateways_by_currency_version', $this->version );
	}

	/**
	 * Get the plugin url.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 *
	 * @return  string
	 */
	function plugin_url() {
		return untrailingslashit( plugin_dir_url( ALG_WC_PGBC_FILE ) );
	}

	/**
	 * Get the plugin path.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 *
	 * @return  string
	 */
	function plugin_path() {
		return untrailingslashit( plugin_dir_path( ALG_WC_PGBC_FILE ) );
	}

}

endif;
