<?php
/**
 * WC_Gateway_Dummy_CLI_Token class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the saved payment methods (payment tokens) of the Dummy gateways.
 *
 * A token stands for one test instrument and belongs to one customer. It decides what a payment with the shopper absent does (`payment charge`, a renewal). The first match wins:
 *
 * 1. the first of the token's `next_outcomes`, which is then removed from the list;
 * 2. the token's `off_session_outcome`, when it is not empty;
 * 3. the `off_session` outcome of the token's instrument.
 *
 * ## OFF-SESSION OUTCOMES
 *
 * For a card: `success`, `generic_decline`, `insufficient_funds`, `lost_card`, `stolen_card`, `expired_card`, `incorrect_cvc`, `processing_error`, `card_velocity_exceeded`, `authentication_required`.
 *
 * For a bank account: `processing`, `insufficient_funds`, `debit_not_authorized`, `account_closed`.
 *
 * ## EXAMPLES
 *
 *     # A saved card for customer 2 whose renewals fail. Prints the token id.
 *     $ wp dummy-gateway token create --user-id=2 --instrument=4242424242424242 --off-session-outcome=insufficient_funds --porcelain
 *     45
 *
 *     # Decline the next two renewals, then follow the rules above again.
 *     $ wp dummy-gateway token update 45 --next-outcomes=generic_decline,generic_decline
 *
 *     # Put the token on order 124, so that `payment charge 124` uses it.
 *     $ wp eval 'wc_get_order( 124 )->add_payment_token( WC_Payment_Tokens::get( 45 ) );'
 */
class WC_Gateway_Dummy_CLI_Token {

	/**
	 * The fields of a token, in output order.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'id', 'user_id', 'gateway_id', 'type', 'instrument_id', 'last4', 'off_session_outcome', 'next_outcomes', 'is_default', 'display_name' );

	/**
	 * Creates a saved payment method for a customer.
	 *
	 * The token is created as a payment that saves its payment method would create it, without an order. A customer's first token becomes their default. The command always creates a token, also when the customer has one for the same instrument and off-session outcome; a payment that saves its payment method uses the existing one instead.
	 *
	 * ## OPTIONS
	 *
	 * --user-id=<id>
	 * : Id of the customer the token belongs to.
	 *
	 * --instrument=<id>
	 * : Test instrument the token stands for: an id from `wp dummy-gateway instrument list`.
	 *
	 * [--gateway=<gateway>]
	 * : `dummy` or `dummy_bank_debit`. Defaults to the gateway that takes the instrument.
	 *
	 * [--off-session-outcome=<outcome>]
	 * : What payments with the shopper absent do, instead of the instrument's `off_session` outcome. See `wp help dummy-gateway token` for the choices.
	 *
	 * [--default]
	 * : Make the token the customer's default payment method.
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
	 * [--porcelain]
	 * : Print only the id of the new token.
	 *
	 * ## EXAMPLES
	 *
	 *     # A card whose renewals need authentication, for customer 2.
	 *     $ wp dummy-gateway token create --user-id=2 --instrument=4000002760003184 --format=json
	 *     {"id":45,"user_id":2,"gateway_id":"dummy","type":"card","instrument_id":"4000002760003184","last4":"3184","off_session_outcome":"","next_outcomes":[],"is_default":true,...}
	 *
	 *     # A bank account, keeping only the token id.
	 *     $ TOKEN=$(wp dummy-gateway token create --user-id=2 --instrument=DE89370400440532013000 --porcelain)
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function create( $args, $assoc_args ) {
		$user_id       = self::get_user_id( $assoc_args['user-id'] );
		$instrument_id = (string) $assoc_args['instrument'];
		$instrument    = WC_Gateway_Dummy_Instruments::get( $instrument_id );

		// An unknown instrument has no gateway to default to; create() refuses it by name.
		$default_gateway_id = null === $instrument ? '' : WC_Gateway_Dummy_Instruments::get_gateway_id( $instrument['type'] );

		try {
			$token = WC_Gateway_Dummy_Tokens::create(
				$user_id,
				(string) ( $assoc_args['gateway'] ?? $default_gateway_id ),
				$instrument_id,
				(string) ( $assoc_args['off-session-outcome'] ?? '' )
			);
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'default', false ) ) {
			WC_Payment_Tokens::set_users_default( $user_id, $token->get_id() );

			// The token object does not know that it became the default.
			$token = WC_Gateway_Dummy_Tokens::get( $token->get_id() );
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'porcelain', false ) ) {
			WP_CLI::line( (string) $token->get_id() );

			return;
		}

		self::display_token( $token, $assoc_args );
	}

	/**
	 * Lists the saved payment methods of the Dummy gateways.
	 *
	 * Lists at most 100 tokens per gateway.
	 *
	 * ## OPTIONS
	 *
	 * [--user-id=<id>]
	 * : List only the tokens of this customer.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * * id: the token id. Pass it as `--token` to `payment pay`.
	 * * user_id: the customer the token belongs to.
	 * * gateway_id: `dummy` or `dummy_bank_debit`.
	 * * type: `card` or `bank_account`.
	 * * instrument_id: the test instrument the token stands for.
	 * * last4: the last four characters shown to the customer.
	 * * off_session_outcome: the override of the instrument's `off_session` outcome. Empty: same as the instrument.
	 * * next_outcomes: the outcomes queued for the next payments with the shopper absent, in order.
	 * * is_default: whether it is the customer's default payment method.
	 * * display_name: the name shown to the customer.
	 *
	 * ## EXAMPLES
	 *
	 *     # The token ids of customer 2.
	 *     $ wp dummy-gateway token list --user-id=2 --format=json | jq -c 'map(.id)'
	 *     [45,46]
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$query = array( 'limit' => 100 );
		$items = array();

		if ( isset( $assoc_args['user-id'] ) ) {
			$query['user_id'] = self::get_user_id( $assoc_args['user-id'] );
		}

		foreach ( WC_Dummy_Payments::get_gateway_ids() as $gateway_id ) {
			$tokens = WC_Payment_Tokens::get_tokens( array_merge( $query, array( 'gateway_id' => $gateway_id ) ) );

			foreach ( $tokens as $token ) {
				$items[ $token->get_id() ] = self::get_item( $token );
			}
		}

		ksort( $items );

		$formatter = new WP_CLI\Formatter( $assoc_args, self::FIELDS );
		$formatter->display_items( array_values( $items ) );
	}

	/**
	 * Shows one saved payment method.
	 *
	 * ## OPTIONS
	 *
	 * <token_id>
	 * : Id of a token of a Dummy gateway.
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
	 *     # What the next payments with the shopper absent will do.
	 *     $ wp dummy-gateway token get 45 --format=json | jq -c '{instrument_id, off_session_outcome, next_outcomes}'
	 *     {"instrument_id":"4242424242424242","off_session_outcome":"insufficient_funds","next_outcomes":["generic_decline"]}
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function get( $args, $assoc_args ) {
		self::display_token( self::get_token( $args[0] ), $assoc_args );
	}

	/**
	 * Changes what a saved payment method does.
	 *
	 * Pass at least one of the three options. An option that is not passed leaves its value alone. A refused update changes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <token_id>
	 * : Id of a token of a Dummy gateway.
	 *
	 * [--instrument=<id>]
	 * : Make the token stand for another test instrument of the same gateway. The brand and last four digits shown to the customer follow.
	 *
	 * [--off-session-outcome=<outcome>]
	 * : What payments with the shopper absent do, instead of the instrument's `off_session` outcome. An empty value (`--off-session-outcome=`) removes the override. See `wp help dummy-gateway token` for the choices.
	 *
	 * [--next-outcomes=<outcomes>]
	 * : Comma-separated outcomes of the next payments with the shopper absent, in order. Each payment takes one. Replaces the list; an empty value (`--next-outcomes=`) empties it. Same choices as `--off-session-outcome`.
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
	 *     # Decline twice, then succeed: the standard retry test.
	 *     $ wp dummy-gateway token update 45 --off-session-outcome= --next-outcomes=generic_decline,insufficient_funds
	 *
	 *     # Renewals fail because the bank wants the customer's approval.
	 *     $ wp dummy-gateway token update 45 --off-session-outcome=authentication_required
	 *
	 *     # Swap the card for one that was reported lost.
	 *     $ wp dummy-gateway token update 45 --instrument=4000000000009987
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function update( $args, $assoc_args ) {
		$token         = self::get_token( $args[0] );
		$type          = WC_Gateway_Dummy_Tokens::get_instrument_type( $token );
		$instrument_id = isset( $assoc_args['instrument'] ) ? (string) $assoc_args['instrument'] : null;
		$outcome       = isset( $assoc_args['off-session-outcome'] ) ? (string) $assoc_args['off-session-outcome'] : null;
		$next_outcomes = isset( $assoc_args['next-outcomes'] ) ? self::parse_outcomes( (string) $assoc_args['next-outcomes'] ) : null;

		if ( null === $instrument_id && null === $outcome && null === $next_outcomes ) {
			WP_CLI::error( sprintf( 'Nothing to update on token %d. Pass at least one of --instrument, --off-session-outcome and --next-outcomes.', $token->get_id() ) );
		}

		try {
			// Everything is checked before the first write, so a refused update changes nothing.
			if ( null !== $instrument_id ) {
				WC_Gateway_Dummy_Instruments::get_for_gateway( $instrument_id, $token->get_gateway_id() );
			}

			if ( null !== $outcome ) {
				WC_Gateway_Dummy_Instruments::validate_off_session_outcome( $outcome, $type, true );
			}

			foreach ( (array) $next_outcomes as $next_outcome ) {
				WC_Gateway_Dummy_Instruments::validate_off_session_outcome( $next_outcome, $type, false );
			}

			if ( null !== $instrument_id ) {
				WC_Gateway_Dummy_Tokens::set_instrument_id( $token, $instrument_id );
			}

			if ( null !== $outcome ) {
				WC_Gateway_Dummy_Tokens::set_off_session_outcome( $token, $outcome );
			}

			if ( null !== $next_outcomes ) {
				WC_Gateway_Dummy_Tokens::set_next_outcomes( $token, $next_outcomes );
			}
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( sprintf( 'Token %1$d was not updated. %2$s', $token->get_id(), $e->getMessage() ) );
		}

		self::display_token( $token, $assoc_args );
	}

	/**
	 * The id of an existing user from an option value. Refuses any other value.
	 *
	 * @param string $value Value of a `--user-id` option.
	 * @return int
	 */
	private static function get_user_id( $value ): int {
		$user = is_numeric( $value ) ? get_userdata( absint( $value ) ) : false;

		if ( ! $user instanceof WP_User ) {
			WP_CLI::error( sprintf( 'User "%s" does not exist. --user-id takes the id of an existing user.', $value ) );
		}

		return $user->ID;
	}

	/**
	 * The Dummy token for a positional argument. Refuses any other value.
	 *
	 * @param string $value Value of a `<token_id>` argument.
	 * @return WC_Payment_Token
	 */
	private static function get_token( $value ): WC_Payment_Token {
		$token = is_numeric( $value ) ? WC_Gateway_Dummy_Tokens::get( absint( $value ) ) : null;

		if ( null === $token ) {
			WP_CLI::error( sprintf( '"%s" is not the id of a payment token of a Dummy gateway. List them with "wp dummy-gateway token list".', $value ) );
		}

		return $token;
	}

	/**
	 * Turns a comma-separated option value into a list of outcomes.
	 *
	 * @param string $value Value of the `--next-outcomes` option.
	 * @return string[]
	 */
	private static function parse_outcomes( string $value ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
	}

	/**
	 * The fields of a token.
	 *
	 * @param WC_Payment_Token $token Token of a Dummy gateway.
	 * @return array
	 */
	private static function get_item( WC_Payment_Token $token ): array {
		return array(
			'id'                  => $token->get_id(),
			'user_id'             => $token->get_user_id(),
			'gateway_id'          => $token->get_gateway_id(),
			'type'                => WC_Gateway_Dummy_Tokens::get_instrument_type( $token ),
			'instrument_id'       => WC_Gateway_Dummy_Tokens::get_instrument_id( $token ),
			'last4'               => is_callable( array( $token, 'get_last4' ) ) ? (string) $token->get_last4() : '',
			'off_session_outcome' => WC_Gateway_Dummy_Tokens::get_off_session_outcome( $token ),
			'next_outcomes'       => WC_Gateway_Dummy_Tokens::get_next_outcomes( $token ),
			'is_default'          => $token->is_default(),
			'display_name'        => $token->get_display_name(),
		);
	}

	/**
	 * Prints one token in the requested format.
	 *
	 * @param WC_Payment_Token $token      Token of a Dummy gateway.
	 * @param array            $assoc_args Associative arguments.
	 */
	private static function display_token( WC_Payment_Token $token, array $assoc_args ): void {
		$formatter = new WP_CLI\Formatter( $assoc_args, self::FIELDS );
		$formatter->display_item( self::get_item( $token ) );
	}
}
