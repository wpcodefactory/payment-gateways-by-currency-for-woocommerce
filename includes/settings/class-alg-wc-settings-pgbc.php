<?php
/**
 * Payment Gateway Currency for WooCommerce - Settings
 *
 * @version 4.2.0
 * @since   1.0.0
 *
 * @author  Algoritmika Ltd.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Settings_Payment_Gateways_by_Currency' ) ) :

class Alg_WC_Settings_Payment_Gateways_by_Currency extends WC_Settings_Page {

	/**
	 * Constructor.
	 *
	 * @version 4.2.0
	 * @since   1.0.0
	 */
	function __construct() {
		$this->id    = 'alg_wc_pgbc';
		$this->label = __( 'Payment Gateway Currency', 'payment-gateways-by-currency-for-woocommerce' );
		parent::__construct();
		// Sections
		require_once( 'class-alg-wc-pgbc-settings-section.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert-general.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert-info.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert-info-backend.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert-compatibility.php' );
		require_once( 'class-alg-wc-pgbc-settings-convert-advanced.php' );
		require_once( 'class-alg-wc-pgbc-settings-restrict.php' );
		// Styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		// Header
		add_action( 'all_admin_notices', array( $this, 'output_header' ), 0 );
		// Output
		add_action( 'woocommerce_admin_field_alg_wc_pgbc_card_start', array( $this, 'output_card_start' ) );
		add_action( 'woocommerce_admin_field_alg_wc_pgbc_card_end', array( $this, 'output_card_end' ) );
		add_action( 'woocommerce_admin_field_alg_wc_pgbc_pro_card', array( $this, 'output_pro_card' ) );
	}

	/**
	 * Is it the plugin's settings tab?
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return bool
	 */
	public function is_plugin_tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return (
			isset( $_GET['page'], $_GET['tab'] ) &&
			'wc-settings' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) &&
			$this->id === sanitize_text_field( wp_unslash( $_GET['tab'] ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Enqueue admin styles.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_styles( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook || ! $this->is_plugin_tab() ) {
			return;
		}

		// Styles.
		wp_enqueue_style(
			'alg-wc-pgbc-admin-settings',
			alg_wc_pgbc()->plugin_url() . '/assets/css/alg-wc-pgbc-admin.css',
			array(),
			alg_wc_pgbc()->version . '.' . filemtime( alg_wc_pgbc()->plugin_path() . '/assets/css/alg-wc-pgbc-admin.css' ) // Caches must not serve an older file.
		);

		// On a phone the tabs are one row to swipe: show the open tab.
		wp_enqueue_script(
			'alg-wc-pgbc-admin-settings',
			alg_wc_pgbc()->plugin_url() . '/assets/js/alg-wc-pgbc-admin.js',
			array( 'jquery' ),
			alg_wc_pgbc()->version . '.' . filemtime( alg_wc_pgbc()->plugin_path() . '/assets/js/alg-wc-pgbc-admin.js' ),
			true
		);
	}

	/**
	 * Output the bar at the top of the settings: logo, name, version, links and sections.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function output_header() {
		if ( ! $this->is_plugin_tab() ) {
			return;
		}
		global $current_section;

		$this->remove_library_title();
		?>
		<?php // The second class is for the scroll script of the WPFactory admin menu library. ?>
		<div class="alg-wc-pgbc-header has-tabs wpfam-woocommerce-layout__header">
			<div class="alg-wc-pgbc-header__top">
				<img src="<?php echo esc_url( alg_wc_pgbc()->plugin_url() . '/assets/images/icon.svg' ); ?>" alt="" width="40" height="40">
				<div class="alg-wc-pgbc-header__name">
					<h1><?php esc_html_e( 'Payment Gateway Currency for WooCommerce', 'payment-gateways-by-currency-for-woocommerce' ); ?></h1>
					<span>
						<?php
						/* Translators: %s: Version number. */
						echo esc_html( sprintf( __( 'Version %s', 'payment-gateways-by-currency-for-woocommerce' ), alg_wc_pgbc()->version ) );
						?>
					</span>
				</div>
				<div class="alg-wc-pgbc-header__links">
					<a href="https://wpfactory.com/docs/" target="_blank"><?php esc_html_e( 'Documentation', 'payment-gateways-by-currency-for-woocommerce' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank"><?php esc_html_e( 'Support', 'payment-gateways-by-currency-for-woocommerce' ); ?></a>
				</div>
			</div>
			<nav class="alg-wc-pgbc-header__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'payment-gateways-by-currency-for-woocommerce' ); ?>">
				<?php foreach ( $this->get_sections() as $id => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . $this->id . '&section=' . sanitize_title( $id ) ) ); ?>"<?php echo ( (string) $id === (string) $current_section ? ' class="current" aria-current="page"' : '' ); ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * Remove the logo and title that the WPFactory admin menu library prints. For the plugin's settings tab only.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function remove_library_title() {
		global $wp_filter;
		if ( empty( $wp_filter['all_admin_notices'] ) ) {
			return;
		}
		foreach ( $wp_filter['all_admin_notices']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if (
					is_array( $function ) &&
					is_a( $function[0], 'WPFactory\\WPFactory_Admin_Menu\\WC_Settings_Menu_Item_Swapper' ) &&
					'add_page_title' === $function[1]
				) {
					remove_action( 'all_admin_notices', $function, $priority );
				}
			}
		}
	}

	/**
	 * Output sections.
	 *
	 * The sections are tabs in the header.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function output_sections() {}

	/**
	 * Output.
	 *
	 * Each settings section is printed as a card. The settings themselves are not changed.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function output() {
		global $current_section;

		$fields = array();
		foreach ( $this->get_settings() as $field ) {
			if ( 'title' === $field['type'] ) {
				$fields[] = array( 'type' => 'alg_wc_pgbc_card_start' );
			}
			$fields[] = $field;
			if ( 'sectionend' === $field['type'] ) {
				$fields[] = array( 'type' => 'alg_wc_pgbc_card_end' );
			}
		}

		// Pro version.
		$pro_box = apply_filters( 'alg_wc_pgbc_settings', $this->get_pro_box_html() );
		if ( '' !== $pro_box && '' === (string) $current_section ) {
			$fields = $this->add_pro_fields( $fields );
		}

		echo '<div class="alg-wc-pgbc' . ( '' !== $pro_box ? ' has-pro-box' : '' ) . '">';
		echo wp_kses_post( $pro_box );
		echo '<div class="alg-wc-pgbc-main">';
		foreach ( alg_wc_pgbc()->core->convert->rates->get_warnings() as $warning ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
		}
		WC_Admin_Settings::output_fields( $fields );
		echo '</div></div>';
	}

	/**
	 * Output card start.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function output_card_start() {
		echo '<div class="alg-wc-pgbc-card">';
	}

	/**
	 * Output card end.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	public function output_card_end() {
		echo '</div>';
	}

	/**
	 * Get URL of the Pro version.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return string
	 */
	public function get_pro_url() {
		return 'https://wpfactory.com/item/payment-gateways-by-currency-for-woocommerce/';
	}

	/**
	 * Get "Do more with Pro" box HTML.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return string
	 */
	public function get_pro_box_html() {
		$features = array(
			__( 'All payment gateways, e.g. Stripe, cards and local methods', 'payment-gateways-by-currency-for-woocommerce' ),
			__( 'Automatic rates for over 200 currencies, also DOP, VND, EGP and AED', 'payment-gateways-by-currency-for-woocommerce' ),
			__( 'Margin for each payment gateway, to cover exchange fees', 'payment-gateways-by-currency-for-woocommerce' ),
			__( 'Price rounding, e.g. 12.99 or whole numbers', 'payment-gateways-by-currency-for-woocommerce' ),
		);
		return '<div class="alg-wc-pgbc-card alg-wc-pgbc-pro-box">' .
			'<h2>' . esc_html__( 'Do more with Pro', 'payment-gateways-by-currency-for-woocommerce' ) . '</h2>' .
			'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $features ) ) . '</li></ul>' .
			'<a class="button button-primary" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' . esc_html__( 'Get the Pro version', 'payment-gateways-by-currency-for-woocommerce' ) . '</a>' .
		'</div>';
	}

	/**
	 * Add a card that shows what is in the Pro version. Its fields are disabled and never saved.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param array $fields Fields.
	 *
	 * @return array
	 */
	public function add_pro_fields( $fields ) {
		$fields[] = array(
			'type'  => 'alg_wc_pgbc_pro_card',
			'title' => __( 'Rates and Prices', 'payment-gateways-by-currency-for-woocommerce' ),
			'desc'  => __( 'You will need the Pro version for these options.', 'payment-gateways-by-currency-for-woocommerce' ),
			'rows'  => array(
				__( 'Margin (%)', 'payment-gateways-by-currency-for-woocommerce' )      => __( 'For each payment gateway. With 3, a rate of 0.92 becomes 0.9476.', 'payment-gateways-by-currency-for-woocommerce' ),
				__( 'Round prices', 'payment-gateways-by-currency-for-woocommerce' )    => __( 'For each payment gateway, e.g. prices that end in .99, or whole numbers.', 'payment-gateways-by-currency-for-woocommerce' ),
				__( 'More currencies', 'payment-gateways-by-currency-for-woocommerce' ) => __( 'Automatic rates for over 200 currencies, also DOP, VND, EGP and AED.', 'payment-gateways-by-currency-for-woocommerce' ),
			),
		);
		return $fields;
	}

	/**
	 * Output a card that is only in the Pro version.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param array $field Field.
	 */
	public function output_pro_card( $field ) {
		?>
		<div class="alg-wc-pgbc-card is-pro">
			<div class="alg-wc-pgbc-pro-head">
				<div>
					<h2><?php echo esc_html( $field['title'] ); ?> <span class="alg-wc-pgbc-pro-badge"><?php esc_html_e( 'Pro', 'payment-gateways-by-currency-for-woocommerce' ); ?></span></h2>
					<?php if ( '' !== $field['desc'] ) : ?>
						<p><?php echo esc_html( $field['desc'] ); ?></p>
					<?php endif; ?>
				</div>
				<a class="button" target="_blank" href="<?php echo esc_url( $this->get_pro_url() ); ?>"><?php esc_html_e( 'Unlock with Pro', 'payment-gateways-by-currency-for-woocommerce' ); ?></a>
			</div>
			<?php if ( ! empty( $field['rows'] ) ) : ?>
				<table class="form-table">
					<?php foreach ( $field['rows'] as $title => $desc ) : ?>
						<tr>
							<th scope="row" class="titledesc"><?php echo esc_html( $title ); ?></th>
							<td class="forminp forminp-checkbox"><label><input type="checkbox" disabled> <?php echo esc_html( $desc ); ?></label></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * get_settings.
	 *
	 * @version 4.1.6
	 * @since   1.0.0
	 */
	function get_settings() {
		global $current_section;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core settings filter.
		return array_merge( apply_filters( 'woocommerce_get_settings_' . $this->id . '_' . $current_section, array() ), array(
			array(
				'title'     => __( 'Reset Settings', 'payment-gateways-by-currency-for-woocommerce' ),
				'type'      => 'title',
				'id'        => $this->id . '_' . $current_section . '_reset_options',
			),
			array(
				'title'     => __( 'Reset section settings', 'payment-gateways-by-currency-for-woocommerce' ),
				'desc'      => '<strong>' . __( 'Reset', 'payment-gateways-by-currency-for-woocommerce' ) . '</strong>',
				'desc_tip'  => __( 'Check the box and save changes to reset.', 'payment-gateways-by-currency-for-woocommerce' ),
				'id'        => $this->id . '_' . $current_section . '_reset',
				'default'   => 'no',
				'type'      => 'checkbox',
			),
			array(
				'type'      => 'sectionend',
				'id'        => $this->id . '_' . $current_section . '_reset_options',
			),
		) );
	}

	/**
	 * maybe_reset_settings.
	 *
	 * @version 4.2.0
	 * @since   1.0.0
	 */
	function maybe_reset_settings() {
		global $current_section;
		if ( 'yes' === get_option( $this->id . '_' . $current_section . '_reset', 'no' ) ) {
			$recommended = array();
			foreach ( alg_wc_pgbc()->get_recommended_options() as $option => $value ) {
				if ( $value === get_option( $option ) ) {
					$recommended[ $option ] = $value;
				}
			}
			foreach ( $this->get_settings() as $value ) {
				// The ID of a card can be the same as an option from another section, e.g., `alg_wc_pgbc_convert_currency_ppcp`.
				if ( isset( $value['id'] ) && ( ! isset( $value['type'] ) || ! in_array( $value['type'], array( 'title', 'sectionend' ), true ) ) ) {
					$id = explode( '[', $value['id'] );
					delete_option( $id[0] );
				}
			}
			foreach ( $recommended as $option => $value ) {
				add_option( $option, $value ); // A reset must not bring back the old way to calculate.
			}
			if ( method_exists( 'WC_Admin_Settings', 'add_message' ) ) {
				WC_Admin_Settings::add_message( __( 'Your settings have been reset.', 'payment-gateways-by-currency-for-woocommerce' ) );
			} else {
				add_action( 'admin_notices', array( $this, 'admin_notice_settings_reset' ) );
			}
		}
	}

	/**
	 * admin_notice_settings_reset.
	 *
	 * @version 4.1.6
	 * @since   1.1.0
	 */
	function admin_notice_settings_reset() {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' .
			esc_html__( 'Your settings have been reset.', 'payment-gateways-by-currency-for-woocommerce' ) . '</strong></p></div>';
	}

	/**
	 * Save settings.
	 *
	 * @version 4.2.0
	 * @since   1.0.0
	 */
	function save() {
		$currencies = get_option( 'alg_wc_pgbc_convert_currency', array() );
		$rates      = get_option( 'alg_wc_pgbc_convert_rate', array() );
		parent::save();
		alg_wc_pgbc()->core->convert->rates->clear_rates_of_changed_currencies( $currencies, $rates );
		$this->maybe_reset_settings();
		do_action( 'alg_wc_pgbc_settings_saved' );
	}

}

endif;

return new Alg_WC_Settings_Payment_Gateways_by_Currency();
