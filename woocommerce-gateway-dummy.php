<?php
/**
 * Plugin Name: WooCommerce Dummy Payments Gateway
 * Plugin URI: https://somewherewarm.com/
 * Description: Adds the Dummy Payments gateway to your WooCommerce website.
 * Version: 2.0.0
 *
 * Author: WooCommerce
 * Author URI: https://somewherewarm.com/
 *
 * Text Domain: woocommerce-gateway-dummy
 * Domain Path: /i18n/languages/
 *
 * Requires at least: 4.2
 * Requires PHP: 7.4
 * Tested up to: 6.6
 *
 * Copyright: © 2009-2024 Automattic.
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC Dummy Payment gateway plugin class.
 *
 * @class WC_Dummy_Payments
 */
class WC_Dummy_Payments {

	/**
	 * The gateway classes of this plugin, by gateway id.
	 *
	 * @var string[]
	 */
	const GATEWAY_CLASSES = array(
		'dummy'            => 'WC_Gateway_Dummy',
		'dummy_bank_debit' => 'WC_Gateway_Dummy_Bank_Debit',
	);

	/**
	 * Plugin bootstrapping.
	 */
	public static function init() {

		// Dummy Payments gateway class.
		add_action( 'plugins_loaded', array( __CLASS__, 'includes' ), 0 );

		// Make the Dummy Payments gateway available to WC.
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'add_gateway' ) );

		// Hides a gateway and its saved payment methods from non-admin users when its setting says so.
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'get_visible_gateways' ) );
		add_filter( 'woocommerce_saved_payment_methods_list', array( __CLASS__, 'get_visible_saved_methods' ), 20 );

		// Registers WooCommerce Blocks integration.
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'woocommerce_gateway_dummy_woocommerce_block_support' ) );
	}

	/**
	 * The ids of the gateways this plugin provides.
	 *
	 * @return string[]
	 */
	public static function get_gateway_ids(): array {
		return array_keys( self::GATEWAY_CLASSES );
	}

	/**
	 * Registers the Dummy gateways with WooCommerce, in every request: a scheduled
	 * payment runs with no user and must still reach its gateway.
	 *
	 * @param array $gateways Gateway class names or instances.
	 * @return array
	 */
	public static function add_gateway( $gateways ) {
		return array_merge( $gateways, array_values( self::GATEWAY_CLASSES ) );
	}

	/**
	 * The gateways a shopper can pay or add a payment method with, without the
	 * Dummy gateways that are hidden from the current visitor.
	 *
	 * @param mixed $gateways Available gateways, by gateway id.
	 * @return mixed
	 */
	public static function get_visible_gateways( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			return $gateways;
		}

		foreach ( self::get_gateway_ids() as $gateway_id ) {
			if ( isset( $gateways[ $gateway_id ] ) && $gateways[ $gateway_id ] instanceof WC_Gateway_Dummy && $gateways[ $gateway_id ]->is_hidden_for_current_user() ) {
				unset( $gateways[ $gateway_id ] );
			}
		}

		return $gateways;
	}

	/**
	 * The saved payment methods a customer is shown in My account and on the
	 * Checkout block, without those of the Dummy gateways that are hidden from the
	 * current visitor. The payment tokens stay, so renewals keep using them.
	 *
	 * @param mixed $saved_methods Lists of saved payment methods, by token type.
	 * @return mixed
	 */
	public static function get_visible_saved_methods( $saved_methods ) {
		if ( ! is_array( $saved_methods ) ) {
			return $saved_methods;
		}

		$gateways = WC()->payment_gateways()->payment_gateways();

		foreach ( $saved_methods as $type => $methods ) {
			if ( ! is_array( $methods ) ) {
				continue;
			}

			$visible_methods = array_filter(
				$methods,
				function ( $method ) use ( $gateways ): bool {
					$gateway_id = is_array( $method ) ? ( $method['method']['gateway'] ?? '' ) : '';
					$gateway    = is_string( $gateway_id ) ? ( $gateways[ $gateway_id ] ?? null ) : null;

					return ! $gateway instanceof WC_Gateway_Dummy || ! $gateway->is_hidden_for_current_user();
				}
			);

			// A type left without methods is removed, so My account does not print an empty table.
			if ( array() === $visible_methods ) {
				unset( $saved_methods[ $type ] );
			} else {
				$saved_methods[ $type ] = array_values( $visible_methods );
			}
		}

		return $saved_methods;
	}

	/**
	 * Plugin includes. Nothing is loaded when WooCommerce is not active.
	 */
	public static function includes() {

		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-instruments.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-tokens.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-sentences.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-processor.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-authentication.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy.php';
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-bank-debit.php';

		// Settles a payment that settles by itself (Action Scheduler).
		add_action( 'wc_gateway_dummy_settle_payment', array( 'WC_Gateway_Dummy_Processor', 'handle_scheduled_settlement' ), 10, 2 );

		// Names saved bank accounts in the Checkout block's list of saved payment methods.
		add_filter( 'woocommerce_payment_methods_list_item', array( 'WC_Gateway_Dummy_Tokens', 'get_saved_method_list_item' ), 20, 2 );

		// Serves the simulated bank page.
		add_action( 'woocommerce_api_wc_gateway_dummy_authentication', array( 'WC_Gateway_Dummy_Authentication', 'handle_request' ) );

		// Takes the scheduled payments of the Subscriptions Engine. Inert when the engine is not installed.
		require_once self::plugin_abspath() . 'includes/class-wc-gateway-dummy-subscriptions-engine.php';
		WC_Gateway_Dummy_Subscriptions_Engine::init();

		// Adds the "Dummy payment" box to the order screen.
		if ( is_admin() ) {
			require_once self::plugin_abspath() . 'includes/admin/class-wc-gateway-dummy-admin-order.php';
			WC_Gateway_Dummy_Admin_Order::init();
		}

		// Registers the `wp dummy-gateway` commands.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once self::plugin_abspath() . 'includes/cli/class-wc-gateway-dummy-cli.php';
			require_once self::plugin_abspath() . 'includes/cli/class-wc-gateway-dummy-cli-instrument.php';
			require_once self::plugin_abspath() . 'includes/cli/class-wc-gateway-dummy-cli-token.php';
			require_once self::plugin_abspath() . 'includes/cli/class-wc-gateway-dummy-cli-payment.php';

			WP_CLI::add_command( 'dummy-gateway', 'WC_Gateway_Dummy_CLI' );
			WP_CLI::add_command( 'dummy-gateway instrument', 'WC_Gateway_Dummy_CLI_Instrument' );
			WP_CLI::add_command( 'dummy-gateway token', 'WC_Gateway_Dummy_CLI_Token' );
			WP_CLI::add_command( 'dummy-gateway payment', 'WC_Gateway_Dummy_CLI_Payment' );
		}
	}

	/**
	 * Plugin url.
	 *
	 * @return string
	 */
	public static function plugin_url() {
		return untrailingslashit( plugins_url( '/', __FILE__ ) );
	}

	/**
	 * Plugin path, with a trailing slash.
	 *
	 * @return string
	 */
	public static function plugin_abspath() {
		return trailingslashit( plugin_dir_path( __FILE__ ) );
	}

	/**
	 * Registers the Checkout block integration of each Dummy gateway.
	 */
	public static function woocommerce_gateway_dummy_woocommerce_block_support() {
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) || ! class_exists( 'WC_Gateway_Dummy' ) ) {
			return;
		}

		require_once self::plugin_abspath() . 'includes/blocks/class-wc-dummy-payments-blocks.php';

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				foreach ( self::get_gateway_ids() as $gateway_id ) {
					$payment_method_registry->register( new WC_Gateway_Dummy_Blocks_Support( $gateway_id ) );
				}
			}
		);

		// The style of the payment fields loads where the Checkout block renders, and in the editor.
		add_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after', array( 'WC_Gateway_Dummy_Blocks_Support', 'enqueue_style' ) );
		add_action( 'enqueue_block_assets', array( 'WC_Gateway_Dummy_Blocks_Support', 'enqueue_editor_style' ) );
	}
}

WC_Dummy_Payments::init();
