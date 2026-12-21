<?php
/**
 * WC_Gateway_Dummy_Admin_Order class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Dummy payment" box on the order screen: what the simulated payment of the
 * order is, and its two actions. A processing payment can be confirmed or
 * rejected, and the renewal behaviour of the order's saved payment method can
 * be changed. The box sits inside the order form, so each action submits a form
 * of its own that is printed in the footer.
 */
class WC_Gateway_Dummy_Admin_Order {

	/**
	 * Query argument that carries the result of an action back to the order screen.
	 *
	 * @var string
	 */
	const RESULT_ARG = 'wc_gateway_dummy_result';

	/**
	 * Id of the form that confirms a processing payment.
	 *
	 * @var string
	 */
	const FORM_CONFIRM = 'wc-gateway-dummy-confirm-form';

	/**
	 * Id of the form that rejects a processing payment with the selected reason.
	 *
	 * @var string
	 */
	const FORM_REJECT = 'wc-gateway-dummy-reject-form';

	/**
	 * Id of the form that changes the renewal behaviour of the saved payment method.
	 *
	 * @var string
	 */
	const FORM_UPDATE_TOKEN = 'wc-gateway-dummy-update-token-form';

	/**
	 * Id of the box.
	 *
	 * @var string
	 */
	const BOX_ID = 'wc-gateway-dummy-payment';

	/**
	 * Wires the hooks. Called once from the plugin bootstrap, in the admin.
	 */
	public static function init() {
		// After WooCommerce's own boxes, which the classic order screen adds at priority 30.
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 40, 2 );
		add_action( 'admin_post_wc_gateway_dummy_settle', array( __CLASS__, 'handle_settle' ) );
		add_action( 'admin_post_wc_gateway_dummy_update_token', array( __CLASS__, 'handle_update_token' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'add_removable_query_arg' ) );
	}

	/**
	 * Adds the box to the screen of an order whose payment method is a Dummy
	 * gateway, on the classic and on the HPOS order screen, right under the order
	 * actions, and has the forms of its actions printed in the footer.
	 *
	 * @param mixed $screen_id     Screen id (HPOS) or post type (classic).
	 * @param mixed $post_or_order The order, or its post.
	 */
	public static function add_meta_box( $screen_id, $post_or_order ) {
		if ( ! in_array( $screen_id, array( 'shop_order', wc_get_page_screen_id( 'shop-order' ) ), true ) ) {
			return;
		}

		$order = self::get_dummy_order( $post_or_order );

		if ( null === $order ) {
			return;
		}

		add_meta_box( self::BOX_ID, __( 'Dummy payment', 'woocommerce-gateway-dummy' ), array( __CLASS__, 'render_meta_box' ), $screen_id, 'side', 'high' );
		self::move_meta_box_under_order_actions( $screen_id );

		add_action(
			'admin_footer',
			function () use ( $order ) {
				self::render_forms( $order );
			}
		);
	}

	/**
	 * Moves the box from the end of the high-priority boxes of the side column to
	 * right under the order actions. WordPress orders boxes of one priority by
	 * when they were added, and has no priority above `high`.
	 *
	 * @param string $screen_id Screen id (HPOS) or post type (classic).
	 */
	private static function move_meta_box_under_order_actions( string $screen_id ): void {
		global $wp_meta_boxes;

		$boxes = $wp_meta_boxes[ $screen_id ]['side']['high'] ?? array();

		if ( ! isset( $boxes[ self::BOX_ID ], $boxes['woocommerce-order-actions'] ) ) {
			return;
		}

		$box = $boxes[ self::BOX_ID ];
		unset( $boxes[ self::BOX_ID ] );
		$position = 1 + (int) array_search( 'woocommerce-order-actions', array_keys( $boxes ), true );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reorders the boxes; WordPress has no API for the order within a priority.
		$wp_meta_boxes[ $screen_id ]['side']['high'] = array_slice( $boxes, 0, $position, true ) + array( self::BOX_ID => $box ) + array_slice( $boxes, $position, null, true );
	}

	/**
	 * Prints the box.
	 *
	 * @param mixed $post_or_order The order, or its post.
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = self::get_dummy_order( $post_or_order );

		if ( null === $order ) {
			return;
		}

		$status     = (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_STATUS );
		$error_code = (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_ERROR_CODE );
		$instrument = WC_Gateway_Dummy_Instruments::get( (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_INSTRUMENT ) );
		$token      = WC_Gateway_Dummy_Tokens::get_order_token( $order );
		$message    = self::get_result_message();

		include WC_Dummy_Payments::plugin_abspath() . 'includes/admin/views/html-order-payment.php';
	}

	/**
	 * Prints the forms the buttons of the box submit: one per action, each with
	 * the nonce of its action and order. A button or select of the box names its
	 * form in its `form` attribute, which needs no script.
	 *
	 * @param WC_Order $order Order of the screen.
	 */
	private static function render_forms( WC_Order $order ): void {
		$forms = array(
			self::FORM_CONFIRM      => array(
				'action'  => 'wc_gateway_dummy_settle',
				'outcome' => 'success',
			),
			self::FORM_REJECT       => array( 'action' => 'wc_gateway_dummy_settle' ),
			self::FORM_UPDATE_TOKEN => array( 'action' => 'wc_gateway_dummy_update_token' ),
		);

		foreach ( $forms as $form_id => $fields ) {
			printf( '<form id="%1$s" method="post" action="%2$s">', esc_attr( $form_id ), esc_url( admin_url( 'admin-post.php' ) ) );

			foreach ( array_merge( $fields, array( 'order_id' => $order->get_id() ) ) as $name => $value ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( $value ) );
			}

			// Printed without an id: the order form has its own `#_wpnonce`.
			printf( '<input type="hidden" name="_wpnonce" value="%s">', esc_attr( wp_create_nonce( $fields['action'] . '_' . $order->get_id() ) ) );
			echo '</form>';
		}
	}

	/**
	 * Confirms or rejects the processing payment of an order, then returns to the
	 * order screen with the result.
	 */
	public static function handle_settle() {
		$order   = self::get_requested_order( 'wc_gateway_dummy_settle' );
		$outcome = self::get_requested_value( 'outcome' );

		try {
			$status = WC_Gateway_Dummy_Processor::settle( $order, $outcome );
		} catch ( InvalidArgumentException $e ) {
			self::redirect( $order, 'invalid' );
		}

		if ( null === $status ) {
			self::redirect( $order, 'refused' );
		}

		self::redirect( $order, 'success' === $outcome ? 'confirmed' : 'rejected' );
	}

	/**
	 * Changes the off-session outcome override of the order's saved payment
	 * method, then returns to the order screen with the result.
	 */
	public static function handle_update_token() {
		$order = self::get_requested_order( 'wc_gateway_dummy_update_token' );
		$token = WC_Gateway_Dummy_Tokens::get_order_token( $order );

		if ( null === $token ) {
			self::redirect( $order, 'invalid' );
		}

		try {
			WC_Gateway_Dummy_Tokens::set_off_session_outcome( $token, self::get_requested_value( 'off_session_outcome' ) );
		} catch ( InvalidArgumentException $e ) {
			self::redirect( $order, 'invalid' );
		}

		self::redirect( $order, 'updated' );
	}

	/**
	 * Prints the result of an action at the top of the order screen.
	 */
	public static function render_notice() {
		$message = self::get_result_message();

		if ( null === $message ) {
			return;
		}

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( 'notice-' . $message['type'] ),
			esc_html( $message['text'] )
		);
	}

	/**
	 * Lets WordPress take the result out of the address once it is shown, so a
	 * reload of the order screen does not show it again.
	 *
	 * @param mixed $args Query arguments WordPress removes from the address.
	 * @return mixed
	 */
	public static function add_removable_query_arg( $args ) {
		if ( is_array( $args ) ) {
			$args[] = self::RESULT_ARG;
		}

		return $args;
	}

	/**
	 * The translated name of a payment status.
	 *
	 * @param string $status Payment status, or an empty string when no payment was taken.
	 * @return string
	 */
	public static function get_status_label( string $status ): string {
		$labels = array(
			WC_Gateway_Dummy_Processor::STATUS_SUCCEEDED       => __( 'Succeeded', 'woocommerce-gateway-dummy' ),
			WC_Gateway_Dummy_Processor::STATUS_REQUIRES_ACTION => __( 'Requires authentication', 'woocommerce-gateway-dummy' ),
			WC_Gateway_Dummy_Processor::STATUS_PROCESSING      => __( 'Processing', 'woocommerce-gateway-dummy' ),
			WC_Gateway_Dummy_Processor::STATUS_FAILED          => __( 'Failed', 'woocommerce-gateway-dummy' ),
		);

		return $labels[ $status ] ?? __( 'No payment yet', 'woocommerce-gateway-dummy' );
	}

	/**
	 * The WooCommerce order status whose pill colour a payment status takes.
	 *
	 * @param string $status Payment status.
	 * @return string
	 */
	public static function get_status_pill( string $status ): string {
		$pills = array(
			WC_Gateway_Dummy_Processor::STATUS_SUCCEEDED       => 'processing',
			WC_Gateway_Dummy_Processor::STATUS_REQUIRES_ACTION => 'on-hold',
			WC_Gateway_Dummy_Processor::STATUS_PROCESSING      => 'on-hold',
			WC_Gateway_Dummy_Processor::STATUS_FAILED          => 'failed',
		);

		return $pills[ $status ] ?? 'pending';
	}

	/**
	 * The order of the screen, when its payment method is a Dummy gateway.
	 *
	 * @param mixed $post_or_order The order, or its post.
	 * @return WC_Order|null
	 */
	private static function get_dummy_order( $post_or_order ): ?WC_Order {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;

		if ( ! $order instanceof WC_Order || ! in_array( $order->get_payment_method(), WC_Dummy_Payments::get_gateway_ids(), true ) ) {
			return null;
		}

		return $order;
	}

	/**
	 * The order an action was requested for. Ends the request when the user may
	 * not edit orders, the nonce is not valid or the order is not a Dummy order.
	 *
	 * @param string $action Action name, which with the order id is also the nonce action.
	 * @return WC_Order
	 */
	private static function get_requested_order( string $action ): WC_Order {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability for editing orders.
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the payment of this order.', 'woocommerce-gateway-dummy' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce action holds the order id, so the id is read first.
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;

		check_admin_referer( $action . '_' . $order_id );

		$order = self::get_dummy_order( wc_get_order( $order_id ) );

		if ( null === $order ) {
			wp_die( esc_html__( 'This order was not paid with a Dummy payment method.', 'woocommerce-gateway-dummy' ), '', array( 'response' => 400 ) );
		}

		return $order;
	}

	/**
	 * The value an action was requested with, or an empty string.
	 *
	 * @param string $name Form field.
	 * @return string
	 */
	private static function get_requested_value( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- get_requested_order() checks the nonce before any value is read.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wc_clean( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	/**
	 * Returns to the order screen with the result of an action.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $result `confirmed`, `rejected`, `refused`, `updated` or `invalid`.
	 */
	private static function redirect( WC_Order $order, string $result ): void {
		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $result, $order->get_edit_order_url() ) );
		exit;
	}

	/**
	 * The message for the result in the address, or null when there is none.
	 *
	 * @return array|null With keys `text` and `type` (`success`, `warning` or `error`, as in the class of a wp-admin notice).
	 */
	private static function get_result_message(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks one of the fixed messages below.
		$result   = isset( $_GET[ self::RESULT_ARG ] ) && is_string( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : '';
		$messages = array(
			'confirmed' => array(
				'text' => __( 'Dummy payment confirmed. The order is paid.', 'woocommerce-gateway-dummy' ),
				'type' => 'success',
			),
			'rejected'  => array(
				'text' => __( 'Dummy payment rejected. The order has failed.', 'woocommerce-gateway-dummy' ),
				'type' => 'warning',
			),
			'updated'   => array(
				'text' => __( 'Renewal behaviour of the saved payment method updated.', 'woocommerce-gateway-dummy' ),
				'type' => 'success',
			),
			'refused'   => array(
				'text' => __( 'Nothing was changed: the Dummy payment can no longer be confirmed or rejected.', 'woocommerce-gateway-dummy' ),
				'type' => 'error',
			),
			'invalid'   => array(
				'text' => __( 'Nothing was changed: the Dummy payment action was not valid.', 'woocommerce-gateway-dummy' ),
				'type' => 'error',
			),
		);

		return $messages[ $result ] ?? null;
	}
}
