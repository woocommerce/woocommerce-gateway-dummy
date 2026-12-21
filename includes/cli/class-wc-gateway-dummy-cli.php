<?php
/**
 * WC_Gateway_Dummy_CLI class
 *
 * The paragraphs of the command docblocks are single long lines on purpose: WP-CLI
 * prints them as the help text and wraps each line to the terminal by itself.
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drives the simulated payments of the Dummy gateways.
 *
 * The Dummy gateways take no real payment: `dummy` takes test cards, `dummy_bank_debit` test bank accounts. A test instrument (a card number or an IBAN from a fixed catalog) decides what a payment does. These commands reproduce what happens after checkout without a browser.
 *
 * ## OUTPUT AND EXIT CODES
 *
 * Every command takes `--format=json` and then prints exactly one JSON document on stdout: an array for `list`, an object otherwise.
 *
 * A declined or failed payment is a successful command: it prints the payment with `status` `failed` and exits 0. A command exits 1 with an `Error:` line on stderr only when it refuses to act, and then it changed nothing.
 *
 * ## EXAMPLES
 *
 *     # 1. See the test instruments and what each does.
 *     $ wp dummy-gateway instrument list --type=card
 *
 *     # 2. Pay pending order 123 with a card that succeeds, and save the card.
 *     $ wp dummy-gateway payment pay 123 --instrument=4242424242424242 --save
 *
 *     # 3. Make renewals with the saved card (token 45) fail.
 *     $ wp dummy-gateway token update 45 --off-session-outcome=insufficient_funds
 *
 *     # 4. Charge renewal order 124 with the shopper absent, as a renewal does.
 *     $ wp dummy-gateway payment charge 124 --format=json
 *     {"order_id":124,"order_status":"failed","status":"failed","instrument_id":"4242424242424242","error_code":"insufficient_funds","transaction_id":"","token_id":45}
 *
 *     # 5. Confirm the bank debit of order 125, which is still processing.
 *     $ wp dummy-gateway payment confirm 125
 */
class WC_Gateway_Dummy_CLI extends WP_CLI\Dispatcher\CommandNamespace {
}
