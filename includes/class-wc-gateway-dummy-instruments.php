<?php
/**
 * WC_Gateway_Dummy_Instruments class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The catalog of test payment instruments: which cards and bank accounts exist,
 * what each does with a payment, and the names of those outcomes. The numbers and
 * their behaviour follow Stripe's published test cards and SEPA test accounts.
 *
 * An outcome is `success`, `requires_action`, `processing` or an error code.
 */
class WC_Gateway_Dummy_Instruments {

	/**
	 * Instrument type of a test card.
	 *
	 * @var string
	 */
	const TYPE_CARD = 'card';

	/**
	 * Instrument type of a test bank account.
	 *
	 * @var string
	 */
	const TYPE_BANK_ACCOUNT = 'bank_account';

	/**
	 * All instruments, keyed by instrument id, cards first. The first instrument of
	 * each type is that type's default. PHP turns a card number used as an array key
	 * into an integer, so read the id from the `id` field, not from the key.
	 *
	 * Outcome keys: `on_session` (shopper present, amount due), `authenticated`
	 * (after an approved authentication), `off_session` (shopper absent), `setup`
	 * (shopper present, nothing due) and `settlement` (bank accounts: `manual`,
	 * `success` or an error code, applied when a processing payment settles by itself).
	 *
	 * @return array[]
	 */
	public static function get_all(): array {
		$instruments = array(
			// Cards that succeed.
			self::get_card( '4242424242424242', 'successful', 'visa', __( 'Visa', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '4000056655665556', 'successful', 'visa', __( 'Visa (debit)', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '5555555555554444', 'successful', 'mastercard', __( 'Mastercard', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '5200828282828210', 'successful', 'mastercard', __( 'Mastercard (debit)', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '378282246310005', 'successful', 'american express', __( 'American Express', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '6011111111111117', 'successful', 'discover', __( 'Discover', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '3056930009020004', 'successful', 'diners', __( 'Diners Club', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '3566002020360505', 'successful', 'jcb', __( 'JCB', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),
			self::get_card( '6200000000000005', 'successful', 'unionpay', __( 'UnionPay', 'woocommerce-gateway-dummy' ), 'success', '', 'success', 'success' ),

			// Cards that are declined.
			self::get_card( '4000000000000002', 'declined', 'visa', __( 'Generic decline', 'woocommerce-gateway-dummy' ), 'generic_decline', '', 'generic_decline', 'generic_decline' ),
			self::get_card( '4000000000009995', 'declined', 'visa', __( 'Insufficient funds', 'woocommerce-gateway-dummy' ), 'insufficient_funds', '', 'insufficient_funds', 'insufficient_funds' ),
			self::get_card( '4000000000009987', 'declined', 'visa', __( 'Lost card', 'woocommerce-gateway-dummy' ), 'lost_card', '', 'lost_card', 'lost_card' ),
			self::get_card( '4000000000009979', 'declined', 'visa', __( 'Stolen card', 'woocommerce-gateway-dummy' ), 'stolen_card', '', 'stolen_card', 'stolen_card' ),
			self::get_card( '4000000000000069', 'declined', 'visa', __( 'Expired card', 'woocommerce-gateway-dummy' ), 'expired_card', '', 'expired_card', 'expired_card' ),
			self::get_card( '4000000000000127', 'declined', 'visa', __( 'Incorrect CVC', 'woocommerce-gateway-dummy' ), 'incorrect_cvc', '', 'incorrect_cvc', 'incorrect_cvc' ),
			self::get_card( '4000000000000119', 'declined', 'visa', __( 'Processing error', 'woocommerce-gateway-dummy' ), 'processing_error', '', 'processing_error', 'processing_error' ),
			self::get_card( '4000000000006975', 'declined', 'visa', __( 'Velocity limit exceeded', 'woocommerce-gateway-dummy' ), 'card_velocity_exceeded', '', 'card_velocity_exceeded', 'card_velocity_exceeded' ),
			self::get_card( '4000000000000341', 'declined', 'visa', __( 'Decline after attaching', 'woocommerce-gateway-dummy' ), 'generic_decline', '', 'generic_decline', 'success' ),

			// Cards that need authentication.
			self::get_card( '4000002500003155', 'authentication', 'visa', __( 'Authenticate unless set up', 'woocommerce-gateway-dummy' ), 'requires_action', 'success', 'success', 'requires_action' ),
			self::get_card( '4000002760003184', 'authentication', 'visa', __( 'Always authenticate', 'woocommerce-gateway-dummy' ), 'requires_action', 'success', 'authentication_required', 'requires_action' ),
			self::get_card( '4000003800000446', 'authentication', 'visa', __( 'Already set up', 'woocommerce-gateway-dummy' ), 'requires_action', 'success', 'success', 'success' ),
			self::get_card( '4000000000003220', 'authentication', 'visa', __( '3D Secure required', 'woocommerce-gateway-dummy' ), 'requires_action', 'success', 'success', 'requires_action' ),
			self::get_card( '4000008400001629', 'authentication', 'visa', __( '3D Secure required, then declined', 'woocommerce-gateway-dummy' ), 'requires_action', 'generic_decline', 'generic_decline', 'requires_action' ),
			self::get_card( '4000008260003178', 'authentication', 'visa', __( 'Authenticate, then insufficient funds', 'woocommerce-gateway-dummy' ), 'requires_action', 'insufficient_funds', 'insufficient_funds', 'requires_action' ),

			// Bank accounts.
			self::get_bank_account( 'DE89370400440532013000', __( 'Confirmed by hand', 'woocommerce-gateway-dummy' ), 'processing', 'processing', 'success', 'manual' ),
			self::get_bank_account( 'DE08370400440532013003', __( 'Succeeds by itself', 'woocommerce-gateway-dummy' ), 'processing', 'processing', 'success', 'success' ),
			self::get_bank_account( 'DE78370400440532013004', __( 'Fails by itself', 'woocommerce-gateway-dummy' ), 'processing', 'processing', 'success', 'insufficient_funds' ),
			self::get_bank_account( 'DE84370400440000454545', __( 'Mandate revoked', 'woocommerce-gateway-dummy' ), 'processing', 'debit_not_authorized', 'success', 'manual' ),
			self::get_bank_account( 'DE18370400440000066666', __( 'Unusable account', 'woocommerce-gateway-dummy' ), 'bank_account_unusable', 'bank_account_unusable', 'bank_account_unusable', '' ),
		);

		return array_column( $instruments, null, 'id' );
	}

	/**
	 * One instrument, or null when the id is not in the catalog.
	 *
	 * @param string $instrument_id Instrument id (the card number or IBAN).
	 * @return array|null
	 */
	public static function get( string $instrument_id ): ?array {
		$instruments = self::get_all();

		return $instruments[ $instrument_id ] ?? null;
	}

	/**
	 * The instrument for an id, when the given Dummy gateway takes its type.
	 *
	 * @param string $instrument_id Instrument id.
	 * @param string $gateway_id    Dummy gateway id.
	 * @return array
	 * @throws InvalidArgumentException When the instrument is unknown or belongs to the other gateway.
	 */
	public static function get_for_gateway( string $instrument_id, string $gateway_id ): array {
		$instrument = self::get( $instrument_id );

		if ( null === $instrument ) {
			throw new InvalidArgumentException(
				/* translators: %s: instrument id */
				sprintf( __( '"%s" is not a test instrument.', 'woocommerce-gateway-dummy' ), $instrument_id )
			);
		}

		if ( self::get_gateway_id( $instrument['type'] ) !== $gateway_id ) {
			throw new InvalidArgumentException(
				/* translators: 1: instrument id 2: gateway id */
				sprintf( __( 'Test instrument "%1$s" cannot be used with the "%2$s" payment method.', 'woocommerce-gateway-dummy' ), $instrument_id, $gateway_id )
			);
		}

		return $instrument;
	}

	/**
	 * The instruments of one type, keyed by instrument id, in catalog order.
	 *
	 * @param string $type `TYPE_CARD` or `TYPE_BANK_ACCOUNT`.
	 * @return array[]
	 */
	public static function get_by_type( string $type ): array {
		return array_filter(
			self::get_all(),
			function ( array $instrument ) use ( $type ): bool {
				return $instrument['type'] === $type;
			}
		);
	}

	/**
	 * The default instrument of a type (its first one), or null for an unknown type.
	 *
	 * @param string $type `TYPE_CARD` or `TYPE_BANK_ACCOUNT`.
	 * @return array|null
	 */
	public static function get_default( string $type ): ?array {
		$instruments = self::get_by_type( $type );

		return array() === $instruments ? null : reset( $instruments );
	}

	/**
	 * The short name an instrument is shown by: its card brand (or "IBAN" for a bank
	 * account) and its masked number, as in "Visa •••• 4242".
	 *
	 * @param array $instrument Instrument.
	 * @return string
	 */
	public static function get_title( array $instrument ): string {
		$brand = self::TYPE_CARD === $instrument['type'] ? wc_get_credit_card_type_label( $instrument['brand'] ) : __( 'IBAN', 'woocommerce-gateway-dummy' );

		/* translators: 1: card brand or "IBAN" 2: last four characters of the number */
		return sprintf( __( '%1$s •••• %2$s', 'woocommerce-gateway-dummy' ), $brand, $instrument['last4'] );
	}

	/**
	 * Instrument groups, as group id => translated label.
	 *
	 * @return string[]
	 */
	public static function get_groups(): array {
		return array(
			'successful'     => __( 'Succeeds', 'woocommerce-gateway-dummy' ),
			'declined'       => __( 'Declined', 'woocommerce-gateway-dummy' ),
			'authentication' => __( 'Needs authentication', 'woocommerce-gateway-dummy' ),
			'bank_account'   => __( 'Bank accounts', 'woocommerce-gateway-dummy' ),
		);
	}

	/**
	 * The Dummy gateway that takes instruments of a type, or an empty string for an
	 * unknown type.
	 *
	 * @param string $type `TYPE_CARD` or `TYPE_BANK_ACCOUNT`.
	 * @return string
	 */
	public static function get_gateway_id( string $type ): string {
		$gateway_ids = array(
			self::TYPE_CARD         => 'dummy',
			self::TYPE_BANK_ACCOUNT => 'dummy_bank_debit',
		);

		return $gateway_ids[ $type ] ?? '';
	}

	/**
	 * The translated name of an outcome. An unknown outcome is returned unchanged.
	 *
	 * @param string $outcome `success`, `requires_action`, `processing` or an error code.
	 * @return string
	 */
	public static function get_outcome_label( string $outcome ): string {
		$labels = array(
			'success'                 => __( 'Succeeds', 'woocommerce-gateway-dummy' ),
			'requires_action'         => __( 'Requires authentication', 'woocommerce-gateway-dummy' ),
			'processing'              => __( 'Processing', 'woocommerce-gateway-dummy' ),
			'generic_decline'         => __( 'Generic decline', 'woocommerce-gateway-dummy' ),
			'insufficient_funds'      => __( 'Insufficient funds', 'woocommerce-gateway-dummy' ),
			'lost_card'               => __( 'Lost card', 'woocommerce-gateway-dummy' ),
			'stolen_card'             => __( 'Stolen card', 'woocommerce-gateway-dummy' ),
			'expired_card'            => __( 'Expired card', 'woocommerce-gateway-dummy' ),
			'incorrect_cvc'           => __( 'Incorrect CVC', 'woocommerce-gateway-dummy' ),
			'processing_error'        => __( 'Processing error', 'woocommerce-gateway-dummy' ),
			'card_velocity_exceeded'  => __( 'Velocity limit exceeded', 'woocommerce-gateway-dummy' ),
			'authentication_required' => __( 'Authentication required', 'woocommerce-gateway-dummy' ),
			'authentication_failed'   => __( 'Authentication failed', 'woocommerce-gateway-dummy' ),
			'debit_not_authorized'    => __( 'Debit not authorized', 'woocommerce-gateway-dummy' ),
			'account_closed'          => __( 'Account closed', 'woocommerce-gateway-dummy' ),
			'bank_account_unusable'   => __( 'Bank account unusable', 'woocommerce-gateway-dummy' ),
		);

		return $labels[ $outcome ] ?? $outcome;
	}

	/**
	 * The outcomes an off-session payment can be set to for an instrument type, as
	 * outcome => translated label. The empty "same as the instrument" choice is not
	 * part of the list.
	 *
	 * @param string $type `TYPE_CARD` or `TYPE_BANK_ACCOUNT`.
	 * @return string[]
	 */
	public static function get_off_session_outcomes( string $type ): array {
		$outcomes = array(
			self::TYPE_CARD         => array(
				'success',
				'generic_decline',
				'insufficient_funds',
				'lost_card',
				'stolen_card',
				'expired_card',
				'incorrect_cvc',
				'processing_error',
				'card_velocity_exceeded',
				'authentication_required',
			),
			self::TYPE_BANK_ACCOUNT => array(
				'processing',
				'insufficient_funds',
				'debit_not_authorized',
				'account_closed',
			),
		);

		return self::get_outcome_labels( $outcomes[ $type ] ?? array() );
	}

	/**
	 * Checks an off-session outcome against the choices of an instrument type.
	 *
	 * @param string $outcome        Outcome to check.
	 * @param string $type           `TYPE_CARD` or `TYPE_BANK_ACCOUNT`.
	 * @param bool   $is_empty_valid Whether an empty string ("same as the instrument") is accepted.
	 * @throws InvalidArgumentException When the outcome is not one of the choices.
	 */
	public static function validate_off_session_outcome( string $outcome, string $type, bool $is_empty_valid ): void {
		if ( '' === $outcome && $is_empty_valid ) {
			return;
		}

		$outcomes = self::get_off_session_outcomes( $type );

		if ( ! isset( $outcomes[ $outcome ] ) ) {
			throw new InvalidArgumentException(
				/* translators: 1: outcome 2: comma-separated list of outcomes */
				sprintf( __( '"%1$s" is not an off-session outcome. Choices: %2$s.', 'woocommerce-gateway-dummy' ), $outcome, implode( ', ', array_keys( $outcomes ) ) )
			);
		}
	}

	/**
	 * The error codes a processing payment can be rejected with, as error code =>
	 * translated label.
	 *
	 * @return string[]
	 */
	public static function get_settlement_error_codes(): array {
		return self::get_outcome_labels( array( 'insufficient_funds', 'debit_not_authorized', 'account_closed' ) );
	}

	/**
	 * Turns a list of outcomes into outcome => translated label.
	 *
	 * @param string[] $outcomes Outcomes.
	 * @return string[]
	 */
	private static function get_outcome_labels( array $outcomes ): array {
		return array_combine( $outcomes, array_map( array( __CLASS__, 'get_outcome_label' ), $outcomes ) );
	}

	/**
	 * Builds a card instrument.
	 *
	 * @param string $id            Card number.
	 * @param string $group         Group id.
	 * @param string $brand         WooCommerce card type slug.
	 * @param string $label         Translated label.
	 * @param string $on_session    Outcome with the shopper present.
	 * @param string $authenticated Outcome after an approved authentication.
	 * @param string $off_session   Outcome with the shopper absent.
	 * @param string $setup         Outcome with the shopper present and nothing due.
	 * @return array
	 */
	private static function get_card( string $id, string $group, string $brand, string $label, string $on_session, string $authenticated, string $off_session, string $setup ): array {
		return array(
			'id'            => $id,
			'type'          => self::TYPE_CARD,
			'group'         => $group,
			'brand'         => $brand,
			'last4'         => substr( $id, -4 ),
			'label'         => $label,
			'on_session'    => $on_session,
			'authenticated' => $authenticated,
			'off_session'   => $off_session,
			'setup'         => $setup,
			'settlement'    => '',
		);
	}

	/**
	 * Builds a bank account instrument.
	 *
	 * @param string $id          IBAN.
	 * @param string $label       Translated label.
	 * @param string $on_session  Outcome with the shopper present.
	 * @param string $off_session Outcome with the shopper absent.
	 * @param string $setup       Outcome with the shopper present and nothing due.
	 * @param string $settlement  `manual`, `success`, an error code, or an empty string.
	 * @return array
	 */
	private static function get_bank_account( string $id, string $label, string $on_session, string $off_session, string $setup, string $settlement ): array {
		return array(
			'id'            => $id,
			'type'          => self::TYPE_BANK_ACCOUNT,
			'group'         => 'bank_account',
			'brand'         => '',
			'last4'         => substr( $id, -4 ),
			'label'         => $label,
			'on_session'    => $on_session,
			'authenticated' => '',
			'off_session'   => $off_session,
			'setup'         => $setup,
			'settlement'    => $settlement,
		);
	}
}
