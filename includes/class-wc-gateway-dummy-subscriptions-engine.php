<?php
/**
 * Subscriptions Engine integration for the Dummy gateways.
 *
 * Each Dummy gateway declares the `subscriptions_engine` feature in its `supports`
 * list. That is a promise to the engine: the gateway takes a payment when the
 * engine fires its scheduled-payment action, reads what it needs from the order,
 * and reports the outcome through the order's status.
 *
 * When the engine is not installed the actions never fire, so the gateways keep
 * working standalone.
 *
 * @package WooCommerce Dummy Payments Gateway
 * @since   2.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes the engine's scheduled payments for the Dummy gateways.
 */
class WC_Gateway_Dummy_Subscriptions_Engine {

	/**
	 * Wire the integration hooks. Called once from the plugin bootstrap.
	 */
	public static function init() {
		add_action( 'woocommerce_subscriptions_engine_scheduled_payment_dummy', array( __CLASS__, 'process_scheduled_payment' ) );
		add_action( 'woocommerce_subscriptions_engine_scheduled_payment_dummy_bank_debit', array( __CLASS__, 'process_scheduled_payment' ) );
	}

	/**
	 * Takes an engine-scheduled payment for an order, with the shopper absent.
	 *
	 * The simulated payment processor decides the outcome from the order's saved
	 * payment method and reports it through the order status: paid, `failed`, or
	 * `on-hold` while a bank debit is processing. An order that no longer needs
	 * payment is left alone, so a repeated request cannot pay it twice.
	 *
	 * @param WC_Order $renewal_order The order to pay.
	 */
	public static function process_scheduled_payment( $renewal_order ) {
		if ( ! $renewal_order instanceof WC_Order || ! $renewal_order->needs_payment() ) {
			return;
		}

		WC_Gateway_Dummy_Processor::process_scheduled_payment( $renewal_order );
	}
}
