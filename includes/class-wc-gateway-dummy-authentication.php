<?php
/**
 * WC_Gateway_Dummy_Authentication class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The simulated bank page where a shopper approves or fails the authentication
 * (3D Secure) of a payment: its URL, showing it, taking the decision and sending
 * the shopper on.
 */
class WC_Gateway_Dummy_Authentication {

	/**
	 * The URL of the bank page for an order. The order key in it is what lets the
	 * visitor see the page and decide.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function get_url( WC_Order $order ): string {
		return add_query_arg(
			array(
				'order_id' => $order->get_id(),
				'key'      => $order->get_order_key(),
			),
			WC()->api_request_url( 'wc_gateway_dummy_authentication' )
		);
	}

	/**
	 * Serves the bank page: a GET shows it, a POST with `result` (`approve` or
	 * `fail`) decides. Every branch ends in output or a redirect followed by `exit`,
	 * because core discards the output and prints `-1` when the callback returns.
	 */
	public static function handle_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The order key authorizes the request; the decision below also checks a nonce.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$order = wc_get_order( $order_id );

		if (
			! $order instanceof WC_Order
			|| ! in_array( $order->get_payment_method(), WC_Dummy_Payments::get_gateway_ids(), true )
			|| ! hash_equals( $order->get_order_key(), $key )
		) {
			wp_die( esc_html__( 'This payment cannot be authenticated.', 'woocommerce-gateway-dummy' ), '', array( 'response' => 403 ) );
		}

		$instrument = WC_Gateway_Dummy_Instruments::get( (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_INSTRUMENT ) );

		if ( null === $instrument || ! WC_Gateway_Dummy_Processor::can_authenticate( $order ) ) {
			self::redirect( $order );
		}

		if ( ! isset( $_POST['result'] ) ) {
			include WC_Dummy_Payments::plugin_abspath() . 'includes/views/html-authentication.php';
			exit;
		}

		$result = wc_clean( wp_unslash( $_POST['result'] ) );
		$nonce  = isset( $_POST['_wpnonce'] ) ? wc_clean( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'wc_gateway_dummy_authentication_' . $order->get_id() ) || ! in_array( $result, array( 'approve', 'fail' ), true ) ) {
			wp_die( esc_html__( 'This decision could not be verified. Go back and try again.', 'woocommerce-gateway-dummy' ), '', array( 'response' => 403 ) );
		}

		$status = WC_Gateway_Dummy_Processor::authenticate( $order, 'approve' === $result );

		if ( WC_Gateway_Dummy_Processor::STATUS_FAILED === $status ) {
			self::add_failure_notice( $order );
		} elseif ( null !== $status && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		self::redirect( $order );
	}

	/**
	 * Sends the shopper on from the bank page: to the order-received page when the
	 * order is paid or its payment is processing, else to the order's payment page.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function redirect( WC_Order $order ): void {
		$url = $order->is_paid() || $order->has_status( 'on-hold' ) ? $order->get_checkout_order_received_url() : $order->get_checkout_payment_url();

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Queues the error the shopper sees on the order's payment page after a failed
	 * payment.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function add_failure_notice( WC_Order $order ): void {
		// A notice lives in the session, and a guest who has not added to the cart in this browser has none yet.
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		wc_add_notice(
			/* translators: %s: reason of the failure */
			sprintf( __( 'Payment failed: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_ERROR_CODE ) ) ),
			'error'
		);
	}
}
