<?php
/**
 * WC_Gateway_Dummy_CLI_Instrument class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the test instruments of the Dummy gateways.
 *
 * A test instrument is a card number or an IBAN from a fixed catalog; its id is the number itself. Cards belong to the `dummy` gateway, bank accounts to `dummy_bank_debit`.
 *
 * ## EXAMPLES
 *
 *     # The ids and names of the test bank accounts.
 *     $ wp dummy-gateway instrument list --type=bank_account --format=csv
 */
class WC_Gateway_Dummy_CLI_Instrument {

	/**
	 * The fields of an instrument, in output order.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'id', 'type', 'group', 'brand', 'last4', 'label', 'on_session', 'authenticated', 'off_session', 'setup', 'settlement' );

	/**
	 * Lists the test instruments and what each does with a payment.
	 *
	 * An outcome is `success`, `requires_action` (the shopper must approve the payment), `processing` (a bank debit waits to be confirmed or rejected) or an error code that fails the payment, such as `insufficient_funds`.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : List only the instruments of one type: `card` or `bank_account`.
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
	 * * id: the card number or IBAN. Pass it as `--instrument`.
	 * * type: `card` or `bank_account`.
	 * * group: `successful`, `declined`, `authentication` or `bank_account`.
	 * * brand: the card brand. Empty for a bank account.
	 * * last4: the last four characters of the id.
	 * * label: the name of the instrument.
	 * * on_session: the outcome with the shopper present and an amount due (`payment pay`, the checkout).
	 * * authenticated: the outcome after the shopper approved a `requires_action` payment (`payment authenticate --result=approve`).
	 * * off_session: the outcome with the shopper absent (`payment charge`, a renewal), unless the saved payment method overrides it.
	 * * setup: the outcome with the shopper present and nothing due (an order total of zero), when the payment method is only saved.
	 * * settlement: bank accounts only. `manual`: a processing payment waits for `payment confirm` or `payment reject`. `success` or an error code: it settles by itself with that outcome after the gateway's settlement delay.
	 *
	 * ## EXAMPLES
	 *
	 *     # Every test instrument, as a table.
	 *     $ wp dummy-gateway instrument list
	 *
	 *     # The test bank accounts, as JSON.
	 *     $ wp dummy-gateway instrument list --type=bank_account --format=json
	 *     [{"id":"DE89370400440532013000","type":"bank_account","group":"bank_account","brand":"","last4":"3000","label":"Confirmed by hand","on_session":"processing","authenticated":"","off_session":"processing","setup":"success","settlement":"manual"},...]
	 *
	 *     # What the "Always authenticate" card does on a renewal.
	 *     $ wp dummy-gateway instrument list --format=json | jq -r '.[] | select(.id == "4000002760003184") | .off_session'
	 *     authentication_required
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$instruments = WC_Gateway_Dummy_Instruments::get_all();

		if ( isset( $assoc_args['type'] ) ) {
			$types = array( WC_Gateway_Dummy_Instruments::TYPE_CARD, WC_Gateway_Dummy_Instruments::TYPE_BANK_ACCOUNT );

			if ( ! in_array( $assoc_args['type'], $types, true ) ) {
				WP_CLI::error( sprintf( '"%1$s" is not an instrument type. Choices: %2$s.', $assoc_args['type'], implode( ', ', $types ) ) );
			}

			$instruments = WC_Gateway_Dummy_Instruments::get_by_type( $assoc_args['type'] );
		}

		$formatter = new WP_CLI\Formatter( $assoc_args, self::FIELDS );
		$formatter->display_items( array_values( $instruments ) );
	}
}
