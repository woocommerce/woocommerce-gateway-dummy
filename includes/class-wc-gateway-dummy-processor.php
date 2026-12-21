<?php
/**
 * WC_Gateway_Dummy_Processor class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The simulated payment processor. Decides the outcome of a payment from the test
 * instrument and applies it to the order: status, notes, meta, the saved payment
 * method and a scheduled self-settlement. No other code changes an order's status
 * or notes for a Dummy payment.
 */
class WC_Gateway_Dummy_Processor {

	/**
	 * Payment status: the payment is complete.
	 *
	 * @var string
	 */
	const STATUS_SUCCEEDED = 'succeeded';

	/**
	 * Payment status: the payment waits for the shopper's authentication.
	 *
	 * @var string
	 */
	const STATUS_REQUIRES_ACTION = 'requires_action';

	/**
	 * Payment status: the payment waits to be confirmed or rejected.
	 *
	 * @var string
	 */
	const STATUS_PROCESSING = 'processing';

	/**
	 * Payment status: the payment failed.
	 *
	 * @var string
	 */
	const STATUS_FAILED = 'failed';

	/**
	 * Order meta key: the payment status.
	 *
	 * @var string
	 */
	const META_STATUS = '_dummy_payment_status';

	/**
	 * Order meta key: the id of the instrument the payment used.
	 *
	 * @var string
	 */
	const META_INSTRUMENT = '_dummy_payment_instrument';

	/**
	 * Order meta key: the error code of the last failure.
	 *
	 * @var string
	 */
	const META_ERROR_CODE = '_dummy_payment_error_code';

	/**
	 * Order meta key: the requested save of the payment method, kept until the token exists.
	 *
	 * @var string
	 */
	const META_SAVE_METHOD = '_dummy_payment_save_method';

	/**
	 * The simulated payment of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array With keys `status`, `instrument_id`, `error_code`, `transaction_id` and `token_id`.
	 */
	public static function get_payment( WC_Order $order ): array {
		$token = WC_Gateway_Dummy_Tokens::get_order_token( $order );

		return array(
			'status'         => (string) $order->get_meta( self::META_STATUS ),
			'instrument_id'  => (string) $order->get_meta( self::META_INSTRUMENT ),
			'error_code'     => (string) $order->get_meta( self::META_ERROR_CODE ),
			'transaction_id' => (string) $order->get_transaction_id(),
			'token_id'       => null === $token ? 0 : $token->get_id(),
		);
	}

	/**
	 * Takes a payment for an order with the shopper present.
	 *
	 * @param WC_Order $order Order whose payment method is a Dummy gateway.
	 * @param array    $args  {
	 *     Exactly one of `instrument_id` and `token`.
	 *
	 *     @type string           $instrument_id       Instrument to pay with.
	 *     @type WC_Payment_Token $token               Saved payment method to pay with. `save` and `off_session_outcome` are then ignored.
	 *     @type bool             $save                Whether to save the payment method for the order's customer. Default false.
	 *     @type string           $off_session_outcome Off-session outcome override of the saved payment method. Default ''.
	 * }
	 * @return string The payment status.
	 * @throws InvalidArgumentException When the arguments do not name one usable instrument or the override is not valid.
	 */
	public static function process_payment( WC_Order $order, array $args ): string {
		$gateway_id = $order->get_payment_method();
		$token      = $args['token'] ?? null;

		if ( isset( $args['instrument_id'] ) === isset( $args['token'] ) ) {
			throw new InvalidArgumentException( __( 'Pay with either a test instrument or a saved payment method.', 'woocommerce-gateway-dummy' ) );
		}

		if ( null !== $token && ! $token instanceof WC_Payment_Token ) {
			throw new InvalidArgumentException( __( 'The saved payment method is not a payment token.', 'woocommerce-gateway-dummy' ) );
		}

		if ( null !== $token ) {
			$instrument = WC_Gateway_Dummy_Instruments::get_for_gateway( WC_Gateway_Dummy_Tokens::get_instrument_id( $token ), $gateway_id );
			self::start_payment( $order, $instrument );
			self::add_token_to_order( $order, $token );
		} else {
			$instrument          = WC_Gateway_Dummy_Instruments::get_for_gateway( (string) $args['instrument_id'], $gateway_id );
			$off_session_outcome = (string) ( $args['off_session_outcome'] ?? '' );
			WC_Gateway_Dummy_Instruments::validate_off_session_outcome( $off_session_outcome, $instrument['type'], true );
			self::start_payment( $order, $instrument );

			// A guest has no account to save a payment method to.
			if ( ! empty( $args['save'] ) && $order->get_customer_id() > 0 ) {
				$order->update_meta_data( self::META_SAVE_METHOD, array( 'off_session_outcome' => $off_session_outcome ) );
			}
		}

		if ( self::is_failure_forced( $gateway_id ) ) {
			return self::apply_outcome( $order, $instrument, 'generic_decline', true );
		}

		// Nothing is due on a zero (or, after discounts, negative) total: the payment method is only set up.
		$outcome = (float) $order->get_total() <= 0 ? $instrument['setup'] : $instrument['on_session'];

		return self::apply_on_session_outcome( $order, $instrument, $outcome );
	}

	/**
	 * Takes a payment for an order with the shopper absent. The payment method is the
	 * order's Dummy token; an order with none is paid with the default test card.
	 *
	 * @param WC_Order $order Order whose payment method is a Dummy gateway.
	 * @return string The payment status.
	 */
	public static function process_scheduled_payment( WC_Order $order ): string {
		$token      = WC_Gateway_Dummy_Tokens::get_order_token( $order );
		$instrument = null === $token ? null : WC_Gateway_Dummy_Instruments::get( WC_Gateway_Dummy_Tokens::get_instrument_id( $token ) );

		if ( null === $instrument ) {
			$token      = null;
			$instrument = WC_Gateway_Dummy_Instruments::get_default( WC_Gateway_Dummy_Instruments::TYPE_CARD );
		}

		self::start_payment( $order, $instrument );

		if ( self::is_failure_forced( $order->get_payment_method() ) ) {
			return self::apply_outcome( $order, $instrument, 'generic_decline', true );
		}

		return self::apply_outcome( $order, $instrument, self::take_off_session_outcome( $instrument, $token ) );
	}

	/**
	 * Applies the shopper's decision on the simulated bank page to a payment that
	 * waits for authentication.
	 *
	 * @param WC_Order $order       Order.
	 * @param bool     $is_approved Whether the shopper approved the payment.
	 * @return string|null The new payment status, or null when the payment does not wait for authentication or the order can no longer be paid.
	 */
	public static function authenticate( WC_Order $order, bool $is_approved ): ?string {
		$instrument = self::get_instrument_of_payment( $order, self::STATUS_REQUIRES_ACTION );

		if ( null === $instrument ) {
			return null;
		}

		return self::apply_on_session_outcome( $order, $instrument, $is_approved ? $instrument['authenticated'] : 'authentication_failed' );
	}

	/**
	 * Whether the order's payment is processing and can still be confirmed or rejected.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_settle( WC_Order $order ): bool {
		return null !== self::get_instrument_of_payment( $order, self::STATUS_PROCESSING );
	}

	/**
	 * Whether the order's payment waits for the shopper's approval and the order
	 * can still be paid.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_authenticate( WC_Order $order ): bool {
		return null !== self::get_instrument_of_payment( $order, self::STATUS_REQUIRES_ACTION );
	}

	/**
	 * Whether the order is a pre-order that Pre-Orders charges upon release.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_pre_order_charged_upon_release( WC_Order $order ): bool {
		return class_exists( 'WC_Pre_Orders_Order' )
			&& WC_Pre_Orders_Order::order_contains_pre_order( $order )
			&& WC_Pre_Orders_Order::order_will_be_charged_upon_release( $order );
	}

	/**
	 * Settles a processing payment.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $outcome `success` or a settlement error code.
	 * @return string|null The new payment status, or null when the payment is not processing or the order can no longer be paid.
	 * @throws InvalidArgumentException When the outcome is neither `success` nor a settlement error code.
	 */
	public static function settle( WC_Order $order, string $outcome ): ?string {
		$error_codes = WC_Gateway_Dummy_Instruments::get_settlement_error_codes();

		if ( 'success' !== $outcome && ! isset( $error_codes[ $outcome ] ) ) {
			throw new InvalidArgumentException(
				/* translators: 1: outcome 2: comma-separated list of outcomes */
				sprintf( __( '"%1$s" does not settle a payment. Choices: %2$s.', 'woocommerce-gateway-dummy' ), $outcome, implode( ', ', array_merge( array( 'success' ), array_keys( $error_codes ) ) ) )
			);
		}

		$instrument = self::get_instrument_of_payment( $order, self::STATUS_PROCESSING );

		if ( null === $instrument ) {
			return null;
		}

		self::unschedule_settlement( $order );

		return self::apply_outcome( $order, $instrument, $outcome );
	}

	/**
	 * Settles a payment that settles by itself. Callback of the scheduled
	 * `wc_gateway_dummy_settle_payment` action.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $outcome  `success` or a settlement error code.
	 */
	public static function handle_scheduled_settlement( $order_id, $outcome ): void {
		if ( ! is_numeric( $order_id ) || ! is_string( $outcome ) ) {
			return;
		}

		$order = wc_get_order( absint( $order_id ) );

		// An order paid with another payment method since is not this plugin's to settle.
		if ( ! $order instanceof WC_Order || ! in_array( $order->get_payment_method(), WC_Dummy_Payments::get_gateway_ids(), true ) ) {
			return;
		}

		$instrument = WC_Gateway_Dummy_Instruments::get( (string) $order->get_meta( self::META_INSTRUMENT ) );

		// A payment that is confirmed by hand, or settles with another outcome, is not this action's to settle.
		if ( null === $instrument || $instrument['settlement'] !== $outcome ) {
			return;
		}

		self::settle( $order, $outcome );
	}

	/**
	 * Starts a payment: cancels the scheduled settlement of an earlier payment,
	 * forgets what that payment (or the order this one was copied from) left in the
	 * order meta and records the instrument.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 */
	private static function start_payment( WC_Order $order, array $instrument ): void {
		self::unschedule_settlement( $order );

		$order->delete_meta_data( self::META_STATUS );
		$order->delete_meta_data( self::META_ERROR_CODE );
		$order->delete_meta_data( self::META_SAVE_METHOD );
		$order->update_meta_data( self::META_INSTRUMENT, $instrument['id'] );
	}

	/**
	 * The outcome of the next off-session payment: the first queued outcome of the
	 * token (taken off the queue), else the token's override, else the instrument's.
	 *
	 * @param array                 $instrument Instrument.
	 * @param WC_Payment_Token|null $token      The order's token, if any.
	 * @return string
	 */
	private static function take_off_session_outcome( array $instrument, ?WC_Payment_Token $token ): string {
		if ( null === $token ) {
			return $instrument['off_session'];
		}

		$next_outcomes = WC_Gateway_Dummy_Tokens::get_next_outcomes( $token );

		if ( array() !== $next_outcomes ) {
			$outcome = array_shift( $next_outcomes );
			WC_Gateway_Dummy_Tokens::set_next_outcomes( $token, $next_outcomes );

			return $outcome;
		}

		$override = WC_Gateway_Dummy_Tokens::get_off_session_outcome( $token );

		return '' === $override ? $instrument['off_session'] : $override;
	}

	/**
	 * Applies the outcome of a payment the shopper is present for, at once or after
	 * an approved authentication. A success on a pre-order that is charged upon
	 * release takes no payment now.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 * @param string   $outcome    `success`, `requires_action`, `processing` or an error code.
	 * @return string The payment status.
	 */
	private static function apply_on_session_outcome( WC_Order $order, array $instrument, string $outcome ): string {
		if ( 'success' === $outcome && self::is_pre_order_charged_upon_release( $order ) ) {
			return self::accept_pre_order( $order, $instrument );
		}

		return self::apply_outcome( $order, $instrument, $outcome );
	}

	/**
	 * Applies an outcome to the order. Meta changes are written on the order object
	 * and saved by the one status-changing call that follows them.
	 *
	 * @param WC_Order $order             Order.
	 * @param array    $instrument        Instrument the payment uses.
	 * @param string   $outcome           `success`, `requires_action`, `processing` or an error code.
	 * @param bool     $is_failure_forced Whether the "Payment result" setting forced the failure.
	 * @return string The payment status.
	 */
	private static function apply_outcome( WC_Order $order, array $instrument, string $outcome, bool $is_failure_forced = false ): string {
		if ( 'success' === $outcome ) {
			return self::complete_payment( $order, $instrument );
		}

		if ( 'requires_action' === $outcome ) {
			return self::require_action( $order, $instrument );
		}

		if ( 'processing' === $outcome ) {
			return self::start_processing( $order, $instrument );
		}

		return self::fail_payment( $order, $instrument, $outcome, $is_failure_forced );
	}

	/**
	 * Marks the order paid.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 * @return string
	 */
	private static function complete_payment( WC_Order $order, array $instrument ): string {
		self::save_payment_method( $order, $instrument );
		$order->update_meta_data( self::META_STATUS, self::STATUS_SUCCEEDED );
		$order->delete_meta_data( self::META_ERROR_CODE );
		$order->payment_complete( 'dummy_' . strtolower( wp_generate_password( 16, false ) ) );

		return self::STATUS_SUCCEEDED;
	}

	/**
	 * Accepts a pre-order that is charged upon release: nothing is charged now and
	 * Pre-Orders asks for the payment when the product is released.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 * @return string
	 */
	private static function accept_pre_order( WC_Order $order, array $instrument ): string {
		self::save_payment_method( $order, $instrument );
		$order->update_meta_data( self::META_STATUS, self::STATUS_SUCCEEDED );
		$order->update_meta_data( '_wc_pre_orders_has_payment_token', '1' );
		$order->save_meta_data();
		WC_Pre_Orders_Order::mark_order_as_pre_ordered( $order );

		return self::STATUS_SUCCEEDED;
	}

	/**
	 * Leaves the order waiting for the shopper's authentication. The order status is
	 * not touched.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 * @return string
	 */
	private static function require_action( WC_Order $order, array $instrument ): string {
		$order->update_meta_data( self::META_STATUS, self::STATUS_REQUIRES_ACTION );
		$order->save();
		$order->add_order_note(
			/* translators: %s: instrument id */
			sprintf( __( 'Dummy payment requires authentication. Test instrument: %s.', 'woocommerce-gateway-dummy' ), $instrument['id'] )
		);

		return self::STATUS_REQUIRES_ACTION;
	}

	/**
	 * Puts the order on hold while the payment waits to be confirmed or rejected,
	 * and schedules the settlement of an instrument that settles by itself.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 * @return string
	 */
	private static function start_processing( WC_Order $order, array $instrument ): string {
		$is_self_settling = self::is_self_settling( $instrument );
		$delay            = absint( self::get_setting( $order->get_payment_method(), 'settlement_delay', '180' ) );

		if ( $is_self_settling ) {
			$note = sprintf(
				/* translators: 1: instrument id 2: number of seconds */
				__( 'Dummy payment is processing. Test instrument: %1$s. It settles by itself in about %2$d seconds.', 'woocommerce-gateway-dummy' ),
				$instrument['id'],
				$delay
			);
		} else {
			/* translators: %s: instrument id */
			$note = sprintf( __( 'Dummy payment is processing. Test instrument: %s. Confirm or reject it to settle it.', 'woocommerce-gateway-dummy' ), $instrument['id'] );
		}

		self::save_payment_method( $order, $instrument );
		$order->update_meta_data( self::META_STATUS, self::STATUS_PROCESSING );
		$order->delete_meta_data( self::META_ERROR_CODE );
		self::set_order_status( $order, 'on-hold', $note );

		if ( $is_self_settling ) {
			as_schedule_single_action( time() + $delay, 'wc_gateway_dummy_settle_payment', array( $order->get_id(), $instrument['settlement'] ), 'wc-gateway-dummy' );
		}

		return self::STATUS_PROCESSING;
	}

	/**
	 * Fails the order with an error code.
	 *
	 * @param WC_Order $order             Order.
	 * @param array    $instrument        Instrument the payment uses.
	 * @param string   $error_code        Error code.
	 * @param bool     $is_failure_forced Whether the "Payment result" setting forced the failure.
	 * @return string
	 */
	private static function fail_payment( WC_Order $order, array $instrument, string $error_code, bool $is_failure_forced ): string {
		$note = sprintf(
			/* translators: 1: error name 2: error code 3: instrument id */
			__( 'Dummy payment failed: %1$s (%2$s). Test instrument: %3$s.', 'woocommerce-gateway-dummy' ),
			WC_Gateway_Dummy_Instruments::get_outcome_label( $error_code ),
			$error_code,
			$instrument['id']
		);

		if ( $is_failure_forced ) {
			$note .= ' ' . __( 'The "Payment result" setting of the payment method is set to Failure.', 'woocommerce-gateway-dummy' );
		}

		$order->update_meta_data( self::META_STATUS, self::STATUS_FAILED );
		$order->update_meta_data( self::META_ERROR_CODE, $error_code );
		$order->delete_meta_data( self::META_SAVE_METHOD );
		self::set_order_status( $order, 'failed', $note );

		return self::STATUS_FAILED;
	}

	/**
	 * Moves the order to a status with a note, and saves it.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $status Order status.
	 * @param string   $note   Order note.
	 */
	private static function set_order_status( WC_Order $order, string $status, string $note ): void {
		// An order already in the status makes no transition, so update_status() would drop the note.
		if ( $order->has_status( $status ) ) {
			$order->save();
			$order->add_order_note( $note );

			return;
		}

		$order->update_status( $status, $note );
	}

	/**
	 * Saves a payment method whose save was requested and puts its token on the
	 * order, so it is there before the order changes status. A payment method the
	 * customer already has is not saved twice: its token is used.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $instrument Instrument the payment uses.
	 */
	private static function save_payment_method( WC_Order $order, array $instrument ): void {
		$save_method = $order->get_meta( self::META_SAVE_METHOD );

		if ( ! is_array( $save_method ) ) {
			return;
		}

		$order->delete_meta_data( self::META_SAVE_METHOD );

		// The save was requested for a customer; an order that lost its customer since has no account to save to.
		if ( $order->get_customer_id() <= 0 ) {
			return;
		}

		$off_session_outcome = (string) ( $save_method['off_session_outcome'] ?? '' );
		$token               = WC_Gateway_Dummy_Tokens::get_matching( $order->get_customer_id(), $order->get_payment_method(), $instrument['id'], $off_session_outcome );

		if ( null === $token ) {
			$token = WC_Gateway_Dummy_Tokens::create( $order->get_customer_id(), $order->get_payment_method(), $instrument['id'], $off_session_outcome );
		}

		self::add_token_to_order( $order, $token );
	}

	/**
	 * Puts a token on the order and, under WooCommerce Subscriptions, on every
	 * subscription the order starts, renews, resubscribes or switches, unless it is
	 * already the last token there.
	 *
	 * @param WC_Order         $order Order.
	 * @param WC_Payment_Token $token Token.
	 */
	private static function add_token_to_order( WC_Order $order, WC_Payment_Token $token ): void {
		$orders = array( $order );

		if ( function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			$orders = array_merge( $orders, array_values( wcs_get_subscriptions_for_order( $order, array( 'order_type' => 'any' ) ) ) );
		}

		foreach ( $orders as $order_or_subscription ) {
			$token_ids = $order_or_subscription->get_payment_tokens();

			if ( (int) end( $token_ids ) !== $token->get_id() ) {
				$order_or_subscription->add_payment_token( $token );
			}
		}
	}

	/**
	 * The instrument of the order's payment when that payment is in the given
	 * status and the order can still be paid, or null.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $status Payment status the payment must be in.
	 * @return array|null
	 */
	private static function get_instrument_of_payment( WC_Order $order, string $status ): ?array {
		if ( $order->get_meta( self::META_STATUS ) !== $status || ! self::can_complete_payment( $order ) ) {
			return null;
		}

		return WC_Gateway_Dummy_Instruments::get( (string) $order->get_meta( self::META_INSTRUMENT ) );
	}

	/**
	 * Whether the order is in a status WooCommerce completes a payment from. An
	 * order that was paid, completed, refunded or trashed since its payment started
	 * is not: `payment_complete()` would do nothing to it.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function can_complete_payment( WC_Order $order ): bool {
		/**
		 * Filters the order statuses a payment can be completed from. A WooCommerce
		 * filter, applied here with the default `WC_Order::payment_complete()` gives it.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $statuses Order statuses, without the `wc-` prefix.
		 * @param WC_Order $order    Order.
		 */
		$statuses = apply_filters( 'woocommerce_valid_order_statuses_for_payment_complete', array( 'on-hold', 'pending', 'failed', 'cancelled' ), $order );

		return $order->has_status( $statuses );
	}

	/**
	 * Whether a processing payment with the instrument settles by itself.
	 *
	 * @param array $instrument Instrument.
	 * @return bool
	 */
	private static function is_self_settling( array $instrument ): bool {
		return ! in_array( $instrument['settlement'], array( '', 'manual' ), true );
	}

	/**
	 * Cancels the scheduled settlement of the order's payment, when that payment is
	 * processing with an instrument that settles by itself. The action that is
	 * running is no longer pending, so a settlement does not cancel itself.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function unschedule_settlement( WC_Order $order ): void {
		if ( self::STATUS_PROCESSING !== $order->get_meta( self::META_STATUS ) ) {
			return;
		}

		$instrument = WC_Gateway_Dummy_Instruments::get( (string) $order->get_meta( self::META_INSTRUMENT ) );

		if ( null !== $instrument && self::is_self_settling( $instrument ) ) {
			as_unschedule_all_actions( 'wc_gateway_dummy_settle_payment', array( $order->get_id(), $instrument['settlement'] ), 'wc-gateway-dummy' );
		}
	}

	/**
	 * Whether the gateway's "Payment result" setting fails every payment.
	 *
	 * @param string $gateway_id Dummy gateway id.
	 * @return bool
	 */
	private static function is_failure_forced( string $gateway_id ): bool {
		return 'failure' === self::get_setting( $gateway_id, 'result', 'success' );
	}

	/**
	 * A setting of a Dummy gateway, read from its stored settings.
	 *
	 * @param string $gateway_id    Dummy gateway id.
	 * @param string $key           Setting key.
	 * @param string $default_value Value when the setting is not stored.
	 * @return string
	 */
	private static function get_setting( string $gateway_id, string $key, string $default_value ): string {
		$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );

		return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : $default_value;
	}
}
