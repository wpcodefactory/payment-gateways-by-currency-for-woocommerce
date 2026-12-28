<?php
/**
 * Payment Gateway Currency for WooCommerce - Convert - Rates Class
 *
 * @version 4.1.6
 * @since   2.0.0
 *
 * @author  Algoritmika Ltd.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PGBC_Convert_Rates' ) ) :

class Alg_WC_PGBC_Convert_Rates {

	/**
	 * action.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $action;

	/**
	 * gateway_rates.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $gateway_rates;

	/**
	 * cached_server_rates.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $cached_server_rates;

	/**
	 * cached_data_fixer.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $cached_data_fixer;

	/**
	 * cached_data_ecb.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 */
	public $cached_data_ecb;

	/**
	 * Constructor.
	 *
	 * @version 4.2.0
	 * @since   2.0.0
	 *
	 * @see     https://actionscheduler.org/
	 *
	 * @todo    (dev) `wp_clear_scheduled_hook`, `wp_unschedule_event`? (also run on plugin deactivation?)
	 */
	function __construct() {

		$this->action = 'alg_wc_pgbc_currency_exchange_rates_action';

		// Schedule/Unschedule action
		if ( 'yes' === get_option( 'alg_wc_pgbc_convert_currency_enabled', 'no' ) && $this->is_server_rates() ) {
			add_action( 'init', array( $this, 'schedule_action' ) );
			add_action( $this->action, array( $this, 'get_server_rates' ) );
		} else {
			add_action( 'admin_init', array( $this, 'unschedule_action' ) );
		}

		// Plugin deactivation
		register_deactivation_hook( ALG_WC_PGBC_FILE, array( $this, 'unschedule_action' ) );

		// Clearing WP cron (for backward compatibility)
		wp_clear_scheduled_hook( 'alg_wc_pgbc_currency_exchange_rates' );
		wp_clear_scheduled_hook( 'alg_wc_pgbc_currency_exchange_rates', array( 'hourly' ) );

		// "Update all rates now" checkbox
		add_action( 'alg_wc_pgbc_settings_saved', array( $this, 'get_server_rates_manual' ) );

		// Shop currency was changed
		add_action( 'update_option_woocommerce_currency', array( $this, 'shop_currency_updated' ) );

	}

	/**
	 * unschedule_action.
	 *
	 * @version 3.4.0
	 * @since   3.4.0
	 */
	function unschedule_action() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $this->action );
		}
	}

	/**
	 * schedule_action.
	 *
	 * @version 3.4.0
	 * @since   3.4.0
	 *
	 * @todo    (dev) move it somewhere else from the `init` action (`register_activation_hook` won't work because of `plugins_loaded` problem)
	 * @todo    (dev) `admin_notices`: `check_if_wp_crons_disabled`
	 * @todo    (dev) run on `alg_wc_pgbc_settings_saved` (same for `unschedule_action`)?
	 */
	function schedule_action() {
		if (
			function_exists( 'as_has_scheduled_action' ) &&
			( $interval_in_seconds = get_option( 'alg_wc_pgbc_convert_currency_auto_rates_interval', HOUR_IN_SECONDS ) ) &&
			false === as_has_scheduled_action( $this->action, array( $interval_in_seconds ) )
		) {
			as_unschedule_all_actions( $this->action );
			as_schedule_recurring_action( time(), $interval_in_seconds, $this->action, array( $interval_in_seconds ) );
		}
	}

	/**
	 * get_gateway_rates.
	 *
	 * @version 4.2.0
	 * @since   2.0.0
	 */
	function get_gateway_rates( $force = false, $update = false ) {
		if ( $force || ! isset( $this->gateway_rates ) ) {
			$this->gateway_rates = get_option( 'alg_wc_pgbc_convert_rate', array() );
			if ( 'woocommerce_wpml' === get_option( 'alg_wc_pgbc_convert_currency_auto_rates_plugin', '' ) ) {
				// WooCommerce Multilingual (WPML)
				if ( function_exists( 'wcml_is_multi_currency_on' ) && wcml_is_multi_currency_on() ) {
					global $woocommerce_wpml;
					$multi_currency = $woocommerce_wpml->get_multi_currency();
					foreach ( alg_wc_pgbc()->core->convert->get_gateway_currencies() as $gateway => $currency ) {
						if ( ! empty( $multi_currency->currencies[ $currency ]['rate'] ) ) {
							$this->gateway_rates[ $gateway ] = $multi_currency->currencies[ $currency ]['rate'];
						}
					}
					if ( $update ) {
						update_option( 'alg_wc_pgbc_convert_rate', $this->gateway_rates );
					}
				}
				if ( ! did_action( 'wp_loaded' ) ) {
					// WPML may not have its rates yet: ask again next time
					$gateway_rates = $this->gateway_rates;
					unset( $this->gateway_rates );
					return $gateway_rates;
				}
			} elseif ( 'yes' === get_option( 'alg_wc_pgbc_convert_currency_rate_type_text', 'no' ) ) {
				$this->gateway_rates = array_map( array( $this, 'ensure_is_numeric_value' ), $this->gateway_rates );
				if ( $update ) {
					update_option( 'alg_wc_pgbc_convert_rate', $this->gateway_rates );
				}
			}
		}
		return $this->gateway_rates;
	}

	/**
	 * ensure_is_numeric_value.
	 *
	 * @version 2.1.0
	 * @since   2.1.0
	 */
	function ensure_is_numeric_value( $value ) {
		$value = str_replace( ',', '.', $value );
		return ( is_numeric( $value ) ? $value : '' );
	}

	/**
	 * get_gateway_rate.
	 *
	 * @version 4.2.0
	 * @since   2.0.0
	 *
	 * Returns `false` if there is no rate, or it is not above zero: an order must never become free because of it.
	 *
	 * @todo    (dev) maybe return `false` on *one* as well (and if currencies are the same)?
	 */
	function get_gateway_rate( $gateway ) {
		$rates = $this->get_gateway_rates();
		$rate  = ( isset( $rates[ $gateway ] ) && '' !== $rates[ $gateway ] ? $rates[ $gateway ] : false );
		$rate  = apply_filters( 'alg_wc_pgbc_convert_currency_get_gateway_rate', $rate, $gateway, $this );
		return ( is_numeric( $rate ) && $rate > 0 ? $rate : false );
	}

	/**
	 * is_server_rates.
	 *
	 * @version 2.0.0
	 * @since   2.0.0
	 */
	function is_server_rates() {
		return ( '' != get_option( 'alg_wc_pgbc_convert_currency_auto_rates_cron', '' ) && '' === get_option( 'alg_wc_pgbc_convert_currency_auto_rates_plugin', '' ) );
	}

	/**
	 * get_servers.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  array
	 */
	function get_servers() {
		return apply_filters( 'alg_wc_pgbc_rate_servers', array(
			'ecb'   => __( 'European Central Bank (ECB)', 'payment-gateways-by-currency-for-woocommerce' ),
			'fixer' => __( 'Fixer.io', 'payment-gateways-by-currency-for-woocommerce' ),
		) );
	}

	/**
	 * get_server_rates_manual.
	 *
	 * @version 4.2.0
	 * @since   1.5.0
	 */
	function get_server_rates_manual() {
		if ( 'yes' === get_option( 'alg_wc_pgbc_convert_currency_auto_rates_now', 'no' ) ) {
			update_option( 'alg_wc_pgbc_convert_currency_auto_rates_now', 'no' );
			$this->show_update_result( $this->get_server_rates() );
		}
	}

	/**
	 * show_update_result.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   array|false $result Result of `get_server_rates()`.
	 */
	function show_update_result( $result ) {
		if ( false === $result ) {
			WC_Admin_Settings::add_error( sprintf(
				/* translators: %s: option name. */
				__( 'Rates were not updated: the "%s" option is used.', 'payment-gateways-by-currency-for-woocommerce' ),
				__( 'Get from plugin', 'payment-gateways-by-currency-for-woocommerce' )
			) );
			return;
		}
		if ( ! empty( $result['updated'] ) ) {
			WC_Admin_Settings::add_message( __( 'Currency exchange rates updated.', 'payment-gateways-by-currency-for-woocommerce' ) );
		}
		if ( ! empty( $result['failed'] ) ) {
			WC_Admin_Settings::add_error( $this->get_failed_text( $result['failed'] ) );
		}
		if ( empty( $result['updated'] ) && empty( $result['failed'] ) ) {
			WC_Admin_Settings::add_error( __( 'There are no rates to update: choose a currency for at least one payment gateway first.', 'payment-gateways-by-currency-for-woocommerce' ) );
		}
	}

	/**
	 * get_failed_text.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   array $currencies
	 * @return  string
	 */
	function get_failed_text( $currencies ) {
		$servers = $this->get_servers();
		$server  = get_option( 'alg_wc_pgbc_convert_currency_auto_rates_server', 'ecb' );
		return sprintf(
			/* translators: %1$s: server name. %2$s: currency code, e.g. USD. %3$s: list of currency codes, e.g. DOP, VND. */
			__( '%1$s gave no rate from %2$s to %3$s. The rate was not changed: please check it.', 'payment-gateways-by-currency-for-woocommerce' ),
			( isset( $servers[ $server ] ) ? $servers[ $server ] : $server ),
			get_option( 'woocommerce_currency' ),
			implode( ', ', $currencies )
		);
	}

	/**
	 * get_server_rates.
	 *
	 * @version 4.2.0
	 * @since   1.5.0
	 *
	 * @return  array|false Updated and failed currencies, `false` if rates are taken from a plugin.
	 */
	function get_server_rates() {
		if ( '' !== get_option( 'alg_wc_pgbc_convert_currency_auto_rates_plugin', '' ) ) {
			return false;
		}
		$rates       = get_option( 'alg_wc_pgbc_convert_rate', array() );
		$rates       = ( is_array( $rates ) ? $rates : array() );
		$from        = get_option( 'woocommerce_currency' );
		$server      = get_option( 'alg_wc_pgbc_convert_currency_auto_rates_server', 'ecb' );
		$func        = apply_filters( 'alg_wc_pgbc_server_rates_function', array( $this, 'get_server_rate_' . $server ) );
		$server_keys = get_option( 'alg_wc_pgbc_convert_currency_auto_rates_server_keys', array() );
		$constant    = 'ALG_WC_PGBC_API_KEY_' . strtoupper( $server );
		$server_key  = ( defined( $constant ) ? constant( $constant ) : ( isset( $server_keys[ $server ] ) ? $server_keys[ $server ] : false ) );
		$multiplier  = (float) get_option( 'alg_wc_pgbc_convert_currency_rate_multiplier', 0 );
		$currencies  = alg_wc_pgbc()->core->convert->get_gateway_currencies();
		$result      = array( 'updated' => array(), 'failed' => array() );

		foreach ( $currencies as $gateway => $currency ) {
			if ( ! $currency ) {
				continue;
			}
			$rate = false;
			if ( $from === $currency ) {
				$rate = 1;
			} elseif ( isset( $this->cached_server_rates[ $from ][ $currency ] ) ) {
				$rate = $this->cached_server_rates[ $from ][ $currency ];
			} elseif ( is_callable( $func ) ) {
				$rate = call_user_func( $func, $from, $currency, $server_key, $currencies );
			}
			if ( $rate ) {
				if ( 0 != $multiplier ) {
					$rate *= $multiplier;
				}
				$rates[ $gateway ]              = apply_filters( 'alg_wc_pgbc_convert_currency_rate', $rate, $from, $currency );
				$result['updated'][ $currency ] = $currency;
			} else {
				$result['failed'][ $currency ]  = $currency;
			}
		}

		// Save
		if ( ! empty( $result['updated'] ) ) {
			update_option( 'alg_wc_pgbc_convert_rate', $rates );
			unset( $this->gateway_rates );
		}
		$status = $this->get_status();
		update_option( 'alg_wc_pgbc_convert_currency_auto_rates_status', array(
			'time'   => ( ! empty( $result['updated'] ) || ! isset( $status['time'] ) ? time() : $status['time'] ),
			'failed' => array_values( $result['failed'] ),
		), false );

		return $result;
	}

	/**
	 * get_status.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  array `time` of the last successful update from the server, `failed` currencies of the last try
	 */
	function get_status() {
		$status = get_option( 'alg_wc_pgbc_convert_currency_auto_rates_status', array() );
		return ( is_array( $status ) ? $status : array() );
	}

	/**
	 * get_warnings.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @return  array
	 */
	function get_warnings() {
		if ( 'yes' !== get_option( 'alg_wc_pgbc_convert_currency_enabled', 'no' ) ) {
			return array();
		}
		$converter = alg_wc_pgbc()->core->convert;
		$shop      = get_option( 'woocommerce_currency' );
		$warnings  = array();
		$missing   = array();
		$no_change = array();

		// Rates that are not there
		$converter->get_gateway_currencies( true );
		$this->get_gateway_rates( true );
		foreach ( WC()->payment_gateways()->payment_gateways() as $key => $gateway ) {
			if ( 'yes' !== $gateway->enabled ) {
				continue;
			}
			$title = ( ! empty( $gateway->method_title ) ? $gateway->method_title : $key );
			if ( $converter->is_rate_missing( $key ) ) {
				/* translators: %1$s: payment gateway title. %2$s: currency code. */
				$missing[] = sprintf( __( '%1$s (%2$s)', 'payment-gateways-by-currency-for-woocommerce' ), $title, $converter->get_gateway_currency( $key ) );
			} elseif ( false === $converter->get_gateway_currency( $key ) && false !== ( $rate = $this->get_gateway_rate( $key ) ) && 1 != $rate ) {
				$no_change[] = $title;
			}
		}
		if ( $missing ) {
			/* translators: %1$s: list of payment gateways, e.g. PayPal (EUR). %2$s: currency code. */
			$warnings[] = sprintf( __( 'No conversion rate: %1$s. Customers are charged in %2$s until you enter a rate.', 'payment-gateways-by-currency-for-woocommerce' ), implode( ', ', $missing ), $shop );
		}
		if ( $no_change ) {
			/* translators: %1$s: list of payment gateways. %2$s: currency code. */
			$warnings[] = sprintf( __( 'Rate without a currency: %1$s. Prices are multiplied by the rate, but the currency is still %2$s. Choose a currency or remove the rate.', 'payment-gateways-by-currency-for-woocommerce' ), implode( ', ', $no_change ), $shop );
		}

		// Automatic rates
		if ( $this->is_server_rates() ) {
			$status = $this->get_status();
			$limit  = max( 2 * DAY_IN_SECONDS, 3 * (int) get_option( 'alg_wc_pgbc_convert_currency_auto_rates_interval', HOUR_IN_SECONDS ) );
			if ( ! empty( $status['failed'] ) ) {
				$warnings[] = $this->get_failed_text( $status['failed'] );
			}
			if ( ! empty( $status['time'] ) && $status['time'] < time() - $limit ) {
				/* translators: %s: time difference, e.g. 3 days. */
				$warnings[] = sprintf( __( 'Rates are old: the last automatic update was %s ago.', 'payment-gateways-by-currency-for-woocommerce' ), human_time_diff( $status['time'] ) );
			}
		}

		return $warnings;
	}

	/**
	 * clear_rates_of_changed_currencies.
	 *
	 * After the currency of a gateway was changed, its old rate belongs to another currency.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   array $old_currencies
	 * @param   array $old_rates
	 */
	function clear_rates_of_changed_currencies( $old_currencies, $old_rates ) {
		$currencies = (array) alg_wc_pgbc()->core->convert->get_gateway_currencies( true );
		$rates      = (array) get_option( 'alg_wc_pgbc_convert_rate', array() );
		$is_changed = false;
		$is_missing = false;
		foreach ( (array) $old_currencies as $gateway => $old_currency ) {
			$currency = ( isset( $currencies[ $gateway ] ) ? $currencies[ $gateway ] : '' );
			if (
				$old_currency && $old_currency !== $currency &&
				! empty( $rates[ $gateway ] ) && isset( $old_rates[ $gateway ] ) && $rates[ $gateway ] == $old_rates[ $gateway ]
			) {
				$rates[ $gateway ] = '';
				$is_changed        = true;
				$is_missing        = ( $is_missing || $currency );
			}
		}
		if ( ! $is_changed ) {
			return;
		}
		update_option( 'alg_wc_pgbc_convert_rate', $rates );
		unset( $this->gateway_rates );
		if ( $is_missing && $this->is_server_rates() ) {
			$this->show_update_result( $this->get_server_rates() );
		} else {
			WC_Admin_Settings::add_message( __( 'You changed the currency of a payment gateway, so its old conversion rate was removed.', 'payment-gateways-by-currency-for-woocommerce' ) );
		}
	}

	/**
	 * shop_currency_updated.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function shop_currency_updated() {
		if ( 'yes' === get_option( 'alg_wc_pgbc_convert_currency_enabled', 'no' ) && $this->is_server_rates() ) {
			$this->get_server_rates();
		}
	}

	/**
	 * get_server_data.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   string $url
	 * @param   string $server_title For the log.
	 * @return  string|false
	 */
	function get_server_data( $url, $server_title ) {
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			/* translators: %1$s: server name. %2$s: error message. */
			$this->log( sprintf( __( '%1$s server data failed: %2$s', 'payment-gateways-by-currency-for-woocommerce' ),
				$server_title,
				( is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ) ) ) );
			return false;
		}
		/* translators: %1$s: server name. %2$s: server response data. */
		$this->log( sprintf( __( '%1$s server data: %2$s', 'payment-gateways-by-currency-for-woocommerce' ), $server_title, wp_remote_retrieve_body( $response ) ) );
		return wp_remote_retrieve_body( $response );
	}

	/**
	 * log.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 */
	function log( $message ) {
		if ( alg_wc_pgbc()->core->convert->do_debug ) {
			alg_wc_pgbc()->core->add_to_log( $message );
		}
	}

	/**
	 * round_rate.
	 *
	 * At least six digits: 0.0000385 must not become 0.000039.
	 *
	 * @version 4.2.0
	 * @since   4.2.0
	 *
	 * @param   float $rate
	 * @return  float
	 */
	function round_rate( $rate ) {
		return ( $rate > 0 ? round( $rate, max( 6, 5 - (int) floor( log10( $rate ) ) ) ) : 0 );
	}

	/**
	 * get_server_rate_fixer.
	 *
	 * @version 4.2.0
	 * @since   2.0.0
	 *
	 * @todo    (fix) `base_currency_access_restricted`
	 */
	function get_server_rate_fixer( $currency_from, $currency_to, $key, $currencies ) {
		if ( ! isset( $this->cached_data_fixer ) ) {
			$title        = __( 'Fixer.io', 'payment-gateways-by-currency-for-woocommerce' );
			$symbols      = $currency_from . ',' . implode( ',', array_unique( array_filter( $currencies ) ) );
			$use_apilayer = ( 'apilayer' === get_option( 'alg_wc_pgbc_convert_currency_auto_rates_fixer_url', 'fixer' ) );
			$args         = array( ( $use_apilayer ? 'apikey' : 'access_key' ) => rawurlencode( (string) $key ), 'symbols' => $symbols );
			$url          = ( $use_apilayer ? 'https://api.apilayer.com/fixer/latest' : 'https://data.fixer.io/api/latest' );
			$data         = json_decode( (string) $this->get_server_data( add_query_arg( $args, $url ), $title ), true );
			if ( ! $use_apilayer && isset( $data['error']['code'] ) && 105 === (int) $data['error']['code'] ) {
				// Old free plans: no access over HTTPS.
				$data = json_decode( (string) $this->get_server_data( add_query_arg( $args, 'http://data.fixer.io/api/latest' ), $title ), true );
			}
			$this->cached_data_fixer = ( is_array( $data ) ? $data : array() );
		}
		$rates = ( isset( $this->cached_data_fixer['rates'] ) ? $this->cached_data_fixer['rates'] : array() );
		if ( empty( $rates[ $currency_from ] ) || empty( $rates[ $currency_to ] ) || ! is_numeric( $rates[ $currency_from ] ) || ! is_numeric( $rates[ $currency_to ] ) ) {
			return false;
		}
		return ( $this->cached_server_rates[ $currency_from ][ $currency_to ] = $this->round_rate( $rates[ $currency_to ] / $rates[ $currency_from ] ) );
	}

	/**
	 * get_server_rate_ecb.
	 *
	 * @version 4.2.0
	 * @since   1.5.0
	 */
	function get_server_rate_ecb( $currency_from, $currency_to, $key = false, $currencies = false ) {
		if ( ! isset( $this->cached_data_ecb ) ) {
			$this->cached_data_ecb = array();
			$xml = (string) $this->get_server_data( 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', __( 'European Central Bank (ECB)', 'payment-gateways-by-currency-for-woocommerce' ) );
			if ( preg_match_all( '/currency=[\'"]([A-Z]{3})[\'"]\s+rate=[\'"]([0-9.]+)[\'"]/', $xml, $matches ) ) {
				$this->cached_data_ecb        = array_map( 'floatval', array_combine( $matches[1], $matches[2] ) );
				$this->cached_data_ecb['EUR'] = 1;
			}
		}
		$rates = $this->cached_data_ecb;
		if ( empty( $rates[ $currency_from ] ) || empty( $rates[ $currency_to ] ) ) {
			return false;
		}
		return ( $this->cached_server_rates[ $currency_from ][ $currency_to ] = $this->round_rate( $rates[ $currency_to ] / $rates[ $currency_from ] ) );
	}

}

endif;

return new Alg_WC_PGBC_Convert_Rates();
