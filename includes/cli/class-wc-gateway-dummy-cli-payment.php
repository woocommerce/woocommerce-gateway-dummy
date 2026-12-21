<?php
/**
 * WC_Gateway_Dummy_CLI_Payment class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes, shows and settles the simulated payment of an order.
 *
 * Every subcommand takes the id of an order whose payment method is `dummy` or `dummy_bank_debit`, and prints the order's payment after it acted.
 *
 * ## PAYMENT STATUSES
 *
 * The `status` field is the status of the simulated payment, `order_status` the WooCommerce order status that follows from it.
 *
 * * (empty): no Dummy payment was taken for the order yet. The order is usually `pending`. Next: `pay` or `charge`.
 * * `requires_action`: the shopper must approve the payment on the simulated bank page. The order keeps its status: `pending` for a new order, `failed` for an order that is paid again. Next: `authenticate`.
 * * `processing`: a bank debit waits to be settled. The order is `on-hold`. Next: `confirm` or `reject`, unless the bank account settles by itself.
 * * `succeeded`: the order is paid (`processing` or `completed`) and has a `transaction_id`. Final.
 * * `failed`: the order is `failed` and `error_code` says why. Next: `pay` or `charge` again.
 *
 * ## WHICH COMMAND MOVES WHICH STATUS
 *
 * * `pay`: shopper present. From an order that is `pending` or `failed` to `succeeded`, `failed`, `requires_action` or `processing`.
 * * `charge`: shopper absent, as a renewal. From an order that is `pending` or `failed` with an amount due to `succeeded`, `failed` or `processing`.
 * * `authenticate`: from `requires_action` to `succeeded` or `failed`.
 * * `confirm`: from `processing` to `succeeded`.
 * * `reject`: from `processing` to `failed`.
 * * `get`: changes nothing.
 *
 * A command given a payment in another status refuses: it exits 1 and changes nothing. `authenticate`, `confirm` and `reject` also refuse when the order was moved out of the statuses WooCommerce completes a payment from (`pending`, `failed`, `on-hold`, `cancelled`), for example an order set to `processing` by hand.
 *
 * ## AVAILABLE FIELDS
 *
 * * order_id: the order.
 * * order_status: the WooCommerce order status, without the `wc-` prefix.
 * * status: the payment status, see above.
 * * instrument_id: the test instrument of the last payment.
 * * error_code: why the last payment failed, such as `insufficient_funds`. Empty unless `status` is `failed`.
 * * transaction_id: `dummy_` and a random id once the order is paid.
 * * token_id: the saved payment method on the order, or 0. `charge` pays with it.
 *
 * ## EXAMPLES
 *
 *     # A card payment that needs the shopper's approval, then the approval.
 *     $ wp dummy-gateway payment pay 123 --instrument=4000000000003220 --format=json
 *     {"order_id":123,"order_status":"pending","status":"requires_action","instrument_id":"4000000000003220","error_code":"","transaction_id":"","token_id":0}
 *     $ wp dummy-gateway payment authenticate 123 --result=approve --format=json
 *     {"order_id":123,"order_status":"processing","status":"succeeded","instrument_id":"4000000000003220","error_code":"","transaction_id":"dummy_x7k2m9q4w1e8r5t3","token_id":0}
 *
 *     # A renewal that declines, read with jq.
 *     $ wp dummy-gateway payment charge 124 --format=json | jq -r '.status + " " + .error_code'
 *     failed insufficient_funds
 */
class WC_Gateway_Dummy_CLI_Payment {

	/**
	 * The fields of a payment, in output order.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'order_id', 'order_status', 'status', 'instrument_id', 'error_code', 'transaction_id', 'token_id' );

	/**
	 * Shows the simulated payment of an order.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of an order whose payment method is a Dummy gateway.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp dummy-gateway payment get 123 --format=json
	 *     {"order_id":123,"order_status":"failed","status":"failed","instrument_id":"4000000000009995","error_code":"insufficient_funds","transaction_id":"","token_id":45}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function get( $args, $assoc_args ) {
		self::display_payment( self::get_order( $args[0] ), $assoc_args );
	}

	/**
	 * Confirms a processing payment: the order becomes paid.
	 *
	 * Refuses unless the payment status is `processing`, so a payment is settled once. The scheduled settlement of a bank account that settles by itself is cancelled.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of an order whose Dummy payment is `processing`.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp dummy-gateway payment confirm 125 --format=json
	 *     {"order_id":125,"order_status":"processing","status":"succeeded","instrument_id":"DE89370400440532013000","error_code":"","transaction_id":"dummy_p3o9i8u7y6t5r4e2","token_id":0}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function confirm( $args, $assoc_args ) {
		$order  = self::get_order( $args[0] );
		$status = WC_Gateway_Dummy_Processor::settle( $order, 'success' );

		if ( null === $status ) {
			self::refuse_payment_status( $order, 'confirmed', WC_Gateway_Dummy_Processor::STATUS_PROCESSING );
		}

		self::display_updated_payment( $order, $assoc_args );
	}

	/**
	 * Rejects a processing payment: the order fails with an error code.
	 *
	 * Refuses unless the payment status is `processing`, so a payment is settled once. The scheduled settlement of a bank account that settles by itself is cancelled.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of an order whose Dummy payment is `processing`.
	 *
	 * [--error-code=<error_code>]
	 * : Why the bank rejects the payment: `insufficient_funds`, `debit_not_authorized` or `account_closed`.
	 * ---
	 * default: insufficient_funds
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp dummy-gateway payment reject 125 --error-code=account_closed --format=json
	 *     {"order_id":125,"order_status":"failed","status":"failed","instrument_id":"DE89370400440532013000","error_code":"account_closed","transaction_id":"","token_id":0}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function reject( $args, $assoc_args ) {
		$order       = self::get_order( $args[0] );
		$error_code  = (string) $assoc_args['error-code'];
		$error_codes = array_keys( WC_Gateway_Dummy_Instruments::get_settlement_error_codes() );

		// The processor also settles with `success`, which is not a rejection.
		if ( ! in_array( $error_code, $error_codes, true ) ) {
			WP_CLI::error( sprintf( '"%1$s" does not reject a payment. Choices for --error-code: %2$s.', $error_code, implode( ', ', $error_codes ) ) );
		}

		$status = WC_Gateway_Dummy_Processor::settle( $order, $error_code );

		if ( null === $status ) {
			self::refuse_payment_status( $order, 'rejected', WC_Gateway_Dummy_Processor::STATUS_PROCESSING );
		}

		self::display_updated_payment( $order, $assoc_args );
	}

	/**
	 * Approves or fails the authentication a payment waits for.
	 *
	 * It is what the shopper does on the simulated bank page. `approve` applies the `authenticated` outcome of the test instrument, which is a decline for some cards. `fail` fails the order with `authentication_failed`. Refuses unless the payment status is `requires_action`.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of an order whose Dummy payment is `requires_action`.
	 *
	 * --result=<result>
	 * : The shopper's decision: `approve` or `fail`.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp dummy-gateway payment authenticate 123 --result=fail --format=json
	 *     {"order_id":123,"order_status":"failed","status":"failed","instrument_id":"4000000000003220","error_code":"authentication_failed","transaction_id":"","token_id":0}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function authenticate( $args, $assoc_args ) {
		$order       = self::get_order( $args[0] );
		$is_approved = self::is_approval( (string) $assoc_args['result'], '--result' );
		$status      = WC_Gateway_Dummy_Processor::authenticate( $order, $is_approved );

		if ( null === $status ) {
			self::refuse_payment_status( $order, 'authenticated', WC_Gateway_Dummy_Processor::STATUS_REQUIRES_ACTION );
		}

		self::display_updated_payment( $order, $assoc_args );
	}

	/**
	 * Charges an order with the shopper absent, as a subscription renewal does.
	 *
	 * The payment method is the order's saved payment method (`token_id`); see `wp help dummy-gateway token` for how it decides the outcome. An order with no Dummy token is paid with the default test card and succeeds. No outcome asks for authentication here: a card that needs it fails with `authentication_required`, and the customer then pays the order (`pay`).
	 *
	 * The order goes through the Subscriptions Engine's payment request when the engine is active, so the same code runs as on a real renewal; otherwise it goes to the payment processor directly.
	 *
	 * Refuses an order that does not need payment: it must be `pending` or `failed` with a total above zero.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of an unpaid order whose payment method is a Dummy gateway.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # A renewal on a saved card whose override is insufficient_funds.
	 *     $ wp dummy-gateway payment charge 124 --format=json
	 *     {"order_id":124,"order_status":"failed","status":"failed","instrument_id":"4242424242424242","error_code":"insufficient_funds","transaction_id":"","token_id":45}
	 *
	 *     # Retry after the override was removed: the same order can be charged again.
	 *     $ wp dummy-gateway token update 45 --off-session-outcome=
	 *     $ wp dummy-gateway payment charge 124 --format=json | jq -r .status
	 *     succeeded
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function charge( $args, $assoc_args ) {
		$order = self::get_order( $args[0] );

		if ( ! $order->needs_payment() ) {
			WP_CLI::error(
				sprintf(
					'Order %1$d does not need payment: its order status is "%2$s" and its total is %3$s. "charge" takes an order that is "pending" or "failed" with a total above zero.',
					$order->get_id(),
					$order->get_status(),
					$order->get_total()
				)
			);
		}

		if ( class_exists( 'Automattic\WooCommerce\SubscriptionsEngine\Api\Payments' ) ) {
			$is_requested = Automattic\WooCommerce\SubscriptionsEngine\Api\Payments::process_scheduled_payment( $order );

			if ( ! $is_requested ) {
				WP_CLI::error(
					sprintf(
						'The Subscriptions Engine did not hand order %1$d to the "%2$s" gateway. The reason is in the WooCommerce log, source "woocommerce-subscriptions-engine".',
						$order->get_id(),
						$order->get_payment_method()
					)
				);
			}
		} else {
			WC_Gateway_Dummy_Processor::process_scheduled_payment( $order );
		}

		self::display_updated_payment( $order, $assoc_args );
	}

	/**
	 * Pays an order with a test instrument or a saved payment method, as if the shopper were present.
	 *
	 * It does what the checkout and the order payment page do. The outcome is the `on_session` outcome of the test instrument, or its `setup` outcome when the order total is zero.
	 *
	 * Refuses unless the order status is `pending` or `failed`, and unless exactly one of `--instrument` and `--token` is given.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Id of a `pending` or `failed` order whose payment method is a Dummy gateway.
	 *
	 * [--instrument=<id>]
	 * : Pay with this test instrument: an id from `wp dummy-gateway instrument list`. A card for a `dummy` order, a bank account for a `dummy_bank_debit` order.
	 *
	 * [--token=<id>]
	 * : Pay with this saved payment method instead. It must belong to the order's customer and to the order's gateway. `--save` and `--off-session-outcome` then do nothing.
	 *
	 * [--save]
	 * : Save the payment method for the order's customer when the payment succeeds or starts processing. Its token is the `token_id` of the output: a new one, or the one the customer already has for the same instrument and the same off-session outcome. A guest order saves nothing. The payment method is saved without this flag when the order needs a reusable payment method, as an order with a subscription does.
	 *
	 * [--off-session-outcome=<outcome>]
	 * : What payments with the shopper absent do with the saved payment method, instead of the instrument's `off_session` outcome. See `wp help dummy-gateway token` for the choices.
	 *
	 * [--authenticate=<result>]
	 * : `approve` or `fail`. When the payment ends in `requires_action`, decide the authentication at once, as `payment authenticate` does. Does nothing when the payment did not ask for authentication.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # A card that is declined.
	 *     $ wp dummy-gateway payment pay 123 --instrument=4000000000009995 --format=json
	 *     {"order_id":123,"order_status":"failed","status":"failed","instrument_id":"4000000000009995","error_code":"insufficient_funds","transaction_id":"","token_id":0}
	 *
	 *     # Succeeds now, is saved, and fails on renewals.
	 *     $ wp dummy-gateway payment pay 123 --instrument=4242424242424242 --save --off-session-outcome=insufficient_funds
	 *
	 *     # A card that needs the shopper's approval, approved in the same command.
	 *     $ wp dummy-gateway payment pay 123 --instrument=4000002760003184 --save --authenticate=approve
	 *
	 *     # A bank debit: the order is on hold until `payment confirm` or `payment reject`.
	 *     $ wp dummy-gateway payment pay 125 --instrument=DE89370400440532013000
	 *
	 *     # Pay a failed renewal order with the customer's saved card.
	 *     $ wp dummy-gateway payment pay 124 --token=45
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function pay( $args, $assoc_args ) {
		$order = self::get_order( $args[0] );

		if ( ! $order->has_status( array( 'pending', 'failed' ) ) ) {
			WP_CLI::error( sprintf( 'Order %1$d cannot be paid: its order status is "%2$s". "pay" takes an order that is "pending" or "failed".', $order->get_id(), $order->get_status() ) );
		}

		if ( isset( $assoc_args['instrument'] ) === isset( $assoc_args['token'] ) ) {
			WP_CLI::error( 'Pass exactly one of --instrument=<id> and --token=<id>.' );
		}

		$is_approved = isset( $assoc_args['authenticate'] ) ? self::is_approval( (string) $assoc_args['authenticate'], '--authenticate' ) : null;

		if ( isset( $assoc_args['token'] ) ) {
			$payment_args = array( 'token' => self::get_token_for_order( $assoc_args['token'], $order ) );
		} else {
			$payment_args = array(
				'instrument_id'       => (string) $assoc_args['instrument'],
				'save'                => WP_CLI\Utils\get_flag_value( $assoc_args, 'save', false ) || self::is_saving_payment_method_required( $order ),
				'off_session_outcome' => (string) ( $assoc_args['off-session-outcome'] ?? '' ),
			);
		}

		try {
			$status = WC_Gateway_Dummy_Processor::process_payment( $order, $payment_args );
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( sprintf( 'Order %1$d was not paid. %2$s', $order->get_id(), $e->getMessage() ) );
		}

		if ( null !== $is_approved && WC_Gateway_Dummy_Processor::STATUS_REQUIRES_ACTION === $status ) {
			WC_Gateway_Dummy_Processor::authenticate( $order, $is_approved );
		}

		self::display_updated_payment( $order, $assoc_args );
	}

	/**
	 * The order for a positional argument, when its payment method is a Dummy
	 * gateway. Refuses any other value.
	 *
	 * @param string $value Value of an `<order_id>` argument.
	 * @return WC_Order
	 */
	private static function get_order( $value ): WC_Order {
		$order = is_numeric( $value ) ? wc_get_order( absint( $value ) ) : false;

		if ( ! $order instanceof WC_Order ) {
			WP_CLI::error( sprintf( '"%s" is not the id of an order.', $value ) );
		}

		if ( ! in_array( $order->get_payment_method(), WC_Dummy_Payments::get_gateway_ids(), true ) ) {
			WP_CLI::error(
				sprintf(
					'Order %1$d is not a Dummy order: its payment method is "%2$s". These commands take orders whose payment method is one of: %3$s.',
					$order->get_id(),
					$order->get_payment_method(),
					implode( ', ', WC_Dummy_Payments::get_gateway_ids() )
				)
			);
		}

		return $order;
	}

	/**
	 * The saved payment method for a `--token` value, when the order can be paid
	 * with it. Refuses any other value.
	 *
	 * @param string   $value Value of the `--token` option.
	 * @param WC_Order $order Order to pay.
	 * @return WC_Payment_Token
	 */
	private static function get_token_for_order( $value, WC_Order $order ): WC_Payment_Token {
		$token = is_numeric( $value ) ? WC_Gateway_Dummy_Tokens::get( absint( $value ) ) : null;

		if ( null === $token ) {
			WP_CLI::error( sprintf( '"%s" is not the id of a payment token of a Dummy gateway. List them with "wp dummy-gateway token list".', $value ) );
		}

		if ( $token->get_user_id() <= 0 || $token->get_user_id() !== $order->get_customer_id() ) {
			WP_CLI::error(
				sprintf(
					'Token %1$d belongs to user %2$d, but the customer of order %3$d is user %4$d. A shopper pays only with their own saved payment methods.',
					$token->get_id(),
					$token->get_user_id(),
					$order->get_id(),
					$order->get_customer_id()
				)
			);
		}

		if ( $token->get_gateway_id() !== $order->get_payment_method() ) {
			WP_CLI::error(
				sprintf(
					'Token %1$d belongs to the "%2$s" gateway, but the payment method of order %3$d is "%4$s".',
					$token->get_id(),
					$token->get_gateway_id(),
					$order->get_id(),
					$order->get_payment_method()
				)
			);
		}

		return $token;
	}

	/**
	 * Whether an `approve` or `fail` option value approves. Refuses any other value.
	 *
	 * @param string $value  Option value.
	 * @param string $option Option name, for the error message.
	 * @return bool
	 */
	private static function is_approval( string $value, string $option ): bool {
		if ( ! in_array( $value, array( 'approve', 'fail' ), true ) ) {
			WP_CLI::error( sprintf( '"%1$s" is not a result of an authentication. Choices for %2$s: approve, fail.', $value, $option ) );
		}

		return 'approve' === $value;
	}

	/**
	 * Whether the order's gateway saves the payment method without being asked, as
	 * it does at checkout.
	 *
	 * @param WC_Order $order Order to pay.
	 * @return bool
	 */
	private static function is_saving_payment_method_required( WC_Order $order ): bool {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = $gateways[ $order->get_payment_method() ] ?? null;

		return $gateway instanceof WC_Gateway_Dummy && $gateway->is_saving_payment_method_required( $order );
	}

	/**
	 * Ends the command because the processor refused to act: the order's payment is
	 * not in the status the command acts on, or the order can no longer be paid.
	 *
	 * @param WC_Order $order           Order.
	 * @param string   $action          What the command would have done, as a past participle.
	 * @param string   $required_status Payment status the command acts on.
	 */
	private static function refuse_payment_status( WC_Order $order, string $action, string $required_status ): void {
		$status = (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_STATUS );

		if ( $required_status === $status ) {
			WP_CLI::error(
				sprintf(
					'The payment of order %1$d cannot be %2$s: its payment status is "%3$s", but its order status is "%4$s". WooCommerce completes a payment only for an order that is "pending", "failed", "on-hold" or "cancelled".',
					$order->get_id(),
					$action,
					$status,
					$order->get_status()
				)
			);
		}

		WP_CLI::error(
			sprintf(
				'The payment of order %1$d cannot be %2$s: its payment status is "%3$s" (order status "%4$s"). Only a payment in status "%5$s" can be %2$s.',
				$order->get_id(),
				$action,
				'' === $status ? '(none)' : $status,
				$order->get_status(),
				$required_status
			)
		);
	}

	/**
	 * Prints the payment of an order the command changed. The order is read again,
	 * because code that runs on its status change saves its own copy of the order.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $assoc_args Associative arguments.
	 */
	private static function display_updated_payment( WC_Order $order, array $assoc_args ): void {
		$updated_order = wc_get_order( $order->get_id() );

		self::display_payment( $updated_order instanceof WC_Order ? $updated_order : $order, $assoc_args );
	}

	/**
	 * Prints the payment of an order in the requested format.
	 *
	 * @param WC_Order $order      Order.
	 * @param array    $assoc_args Associative arguments.
	 */
	private static function display_payment( WC_Order $order, array $assoc_args ): void {
		$item = array_merge(
			array(
				'order_id'     => $order->get_id(),
				'order_status' => $order->get_status(),
			),
			WC_Gateway_Dummy_Processor::get_payment( $order )
		);

		$formatter = new WP_CLI\Formatter( $assoc_args, self::FIELDS );
		$formatter->display_item( $item );
	}
}
