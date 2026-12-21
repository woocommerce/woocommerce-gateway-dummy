<?php
/**
 * WC_Gateway_Dummy_Sentences class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain sentences that say what a test instrument does with a payment: now, with
 * nothing due, when it is added from My account, on renewals and on the simulated
 * bank page. The payment fields, the bank page and the order screen show them.
 *
 * The sentences hold no spaced hyphen: on some pages WordPress turns one into a
 * dash, and the same text printed by a script would then differ.
 */
class WC_Gateway_Dummy_Sentences {

	/**
	 * The sentences of one instrument, by situation.
	 *
	 * @param array $instrument        Instrument.
	 * @param int   $settlement_delay  Seconds before a payment that settles by itself settles.
	 * @param bool  $is_failure_forced Whether the "Payment result" setting fails every payment.
	 * @return string[] With keys `on_session`, `setup`, `add` and `off_session`.
	 */
	public static function get_instrument_sentences( array $instrument, int $settlement_delay, bool $is_failure_forced ): array {
		if ( $is_failure_forced ) {
			$forced = __( 'Declined, because the Payment result setting of this payment method is set to Failure.', 'woocommerce-gateway-dummy' );

			return array(
				'on_session'  => $forced,
				'setup'       => $forced,
				'add'         => $forced,
				'off_session' => self::get_renewal_sentence( $instrument['off_session'], $instrument['settlement'], $settlement_delay, true ),
			);
		}

		return array(
			'on_session'  => self::get_on_session_sentence( $instrument, $settlement_delay ),
			'setup'       => self::get_setup_sentence( $instrument ),
			'add'         => self::get_add_sentence( $instrument ),
			'off_session' => self::get_renewal_sentence( $instrument['off_session'], $instrument['settlement'], $settlement_delay, false ),
		);
	}

	/**
	 * What renewal payments do for an off-session outcome.
	 *
	 * @param string $outcome           Off-session outcome.
	 * @param string $settlement        Settlement of the instrument (`manual`, `success`, an error code or an empty string).
	 * @param int    $settlement_delay  Seconds before a payment that settles by itself settles.
	 * @param bool   $is_failure_forced Whether the "Payment result" setting fails every payment.
	 * @return string
	 */
	public static function get_renewal_sentence( string $outcome, string $settlement, int $settlement_delay, bool $is_failure_forced ): string {
		if ( $is_failure_forced ) {
			return __( 'Renewals are declined while the Payment result setting of this payment method is set to Failure.', 'woocommerce-gateway-dummy' );
		}

		if ( 'success' === $outcome ) {
			return __( 'Renewals succeed.', 'woocommerce-gateway-dummy' );
		}

		if ( 'authentication_required' === $outcome ) {
			return __( 'Renewals fail because the bank asks for approval. The customer then pays the renewal order.', 'woocommerce-gateway-dummy' );
		}

		if ( 'processing' !== $outcome ) {
			/* translators: %s: reason of the failure */
			return sprintf( __( 'Renewals are declined: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome ) );
		}

		if ( 'success' === $settlement ) {
			/* translators: %s: a length of time, for example "3 mins" */
			return sprintf( __( 'Renewal orders are put on hold, then the payment confirms by itself after about %s.', 'woocommerce-gateway-dummy' ), self::get_delay_text( $settlement_delay ) );
		}

		if ( ! in_array( $settlement, array( '', 'manual' ), true ) ) {
			return sprintf(
				/* translators: 1: a length of time, for example "3 mins" 2: reason of the failure */
				__( 'Renewal orders are put on hold, then the payment fails by itself after about %1$s: %2$s.', 'woocommerce-gateway-dummy' ),
				self::get_delay_text( $settlement_delay ),
				WC_Gateway_Dummy_Instruments::get_outcome_label( $settlement )
			);
		}

		return __( 'Renewal orders wait on hold until the payment is confirmed or rejected on the admin order screen.', 'woocommerce-gateway-dummy' );
	}

	/**
	 * What renewal payments do for a saved payment method: its queued next
	 * outcomes first, then its override or its instrument's outcome.
	 *
	 * @param WC_Payment_Token $token             Dummy payment token.
	 * @param array            $instrument        Instrument the token stands for.
	 * @param int              $settlement_delay  Seconds before a payment that settles by itself settles.
	 * @param bool             $is_failure_forced Whether the "Payment result" setting fails every payment.
	 * @return string
	 */
	public static function get_token_renewal_sentence( WC_Payment_Token $token, array $instrument, int $settlement_delay, bool $is_failure_forced ): string {
		$override = WC_Gateway_Dummy_Tokens::get_off_session_outcome( $token );
		$sentence = self::get_renewal_sentence( '' === $override ? $instrument['off_session'] : $override, $instrument['settlement'], $settlement_delay, $is_failure_forced );
		$queued   = WC_Gateway_Dummy_Tokens::get_next_outcomes( $token );

		if ( $is_failure_forced || array() === $queued ) {
			return $sentence;
		}

		return sprintf(
			/* translators: 1: comma-separated list of outcomes 2: a sentence that says what later renewals do */
			__( 'The next renewals follow the queued outcomes (%1$s). After those: %2$s', 'woocommerce-gateway-dummy' ),
			implode( ', ', array_map( array( 'WC_Gateway_Dummy_Instruments', 'get_outcome_label' ), $queued ) ),
			$sentence
		);
	}

	/**
	 * What the two decisions on the simulated bank page do for an instrument.
	 *
	 * @param array $instrument     Instrument.
	 * @param bool  $is_nothing_due Whether the order total is zero, so the card is only checked.
	 * @return string[] With keys `approve` and `fail`.
	 */
	public static function get_authentication_sentences( array $instrument, bool $is_nothing_due ): array {
		$outcome = $instrument['authenticated'];

		if ( $is_nothing_due ) {
			if ( 'success' === $outcome ) {
				$approve = __( 'The card is accepted and you return to the store.', 'woocommerce-gateway-dummy' );
			} else {
				/* translators: %s: reason of the failure */
				$approve = sprintf( __( 'The bank accepts your approval, then this test card is declined: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome ) );
			}

			return array(
				'approve' => $approve,
				'fail'    => __( 'The card is refused and you return to the store to try again.', 'woocommerce-gateway-dummy' ),
			);
		}

		if ( 'success' === $outcome ) {
			$approve = __( 'The payment goes through and you return to the store.', 'woocommerce-gateway-dummy' );
		} else {
			/* translators: %s: reason of the failure */
			$approve = sprintf( __( 'The bank accepts your approval, then this test card declines the payment: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome ) );
		}

		return array(
			'approve' => $approve,
			'fail'    => __( 'The payment fails and you return to the store to pay again.', 'woocommerce-gateway-dummy' ),
		);
	}

	/**
	 * What a payment does with the shopper present and an amount due.
	 *
	 * @param array $instrument       Instrument.
	 * @param int   $settlement_delay Seconds before a payment that settles by itself settles.
	 * @return string
	 */
	private static function get_on_session_sentence( array $instrument, int $settlement_delay ): string {
		$outcome = $instrument['on_session'];

		if ( 'success' === $outcome ) {
			return __( 'The payment succeeds.', 'woocommerce-gateway-dummy' );
		}

		if ( 'requires_action' === $outcome ) {
			if ( 'success' === $instrument['authenticated'] ) {
				return __( 'You approve the payment on a simulated bank page, then it succeeds.', 'woocommerce-gateway-dummy' );
			}

			/* translators: %s: reason of the failure */
			return sprintf( __( 'You approve the payment on a simulated bank page, then it is declined: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['authenticated'] ) );
		}

		if ( 'processing' !== $outcome ) {
			/* translators: %s: reason of the failure */
			return sprintf( __( 'The payment is declined: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome ) );
		}

		if ( 'success' === $instrument['settlement'] ) {
			/* translators: %s: a length of time, for example "3 mins" */
			return sprintf( __( 'The order is put on hold, then the payment confirms by itself after about %s.', 'woocommerce-gateway-dummy' ), self::get_delay_text( $settlement_delay ) );
		}

		if ( 'manual' !== $instrument['settlement'] ) {
			return sprintf(
				/* translators: 1: a length of time, for example "3 mins" 2: reason of the failure */
				__( 'The order is put on hold, then the payment fails by itself after about %1$s: %2$s.', 'woocommerce-gateway-dummy' ),
				self::get_delay_text( $settlement_delay ),
				WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['settlement'] )
			);
		}

		return __( 'The order waits on hold until the payment is confirmed or rejected on the admin order screen.', 'woocommerce-gateway-dummy' );
	}

	/**
	 * What a payment does with the shopper present and nothing due.
	 *
	 * @param array $instrument Instrument.
	 * @return string
	 */
	private static function get_setup_sentence( array $instrument ): string {
		$is_card = WC_Gateway_Dummy_Instruments::TYPE_CARD === $instrument['type'];
		$outcome = $instrument['setup'];

		if ( 'success' === $outcome ) {
			return $is_card
				? __( 'Nothing is charged now. The card is accepted.', 'woocommerce-gateway-dummy' )
				: __( 'Nothing is charged now. The bank account is accepted.', 'woocommerce-gateway-dummy' );
		}

		if ( 'requires_action' === $outcome ) {
			if ( 'success' === $instrument['authenticated'] ) {
				return __( 'Nothing is charged now. You approve the card on a simulated bank page, then it is accepted.', 'woocommerce-gateway-dummy' );
			}

			/* translators: %s: reason of the failure */
			return sprintf( __( 'Nothing is charged now. You approve the card on a simulated bank page, then it is declined: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['authenticated'] ) );
		}

		$reason = WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome );

		return $is_card
			/* translators: %s: reason of the failure */
			? sprintf( __( 'Nothing is charged now, but the card is declined: %s.', 'woocommerce-gateway-dummy' ), $reason )
			/* translators: %s: reason of the failure */
			: sprintf( __( 'Nothing is charged now, but the bank account is declined: %s.', 'woocommerce-gateway-dummy' ), $reason );
	}

	/**
	 * What adding the instrument from My account does. There is no order to carry
	 * a bank page, so an instrument that asks for authentication is saved without it.
	 *
	 * @param array $instrument Instrument.
	 * @return string
	 */
	private static function get_add_sentence( array $instrument ): string {
		$is_card = WC_Gateway_Dummy_Instruments::TYPE_CARD === $instrument['type'];
		$outcome = $instrument['setup'];

		if ( 'success' === $outcome ) {
			return $is_card
				? __( 'The card is saved to your account.', 'woocommerce-gateway-dummy' )
				: __( 'The bank account is saved to your account.', 'woocommerce-gateway-dummy' );
		}

		if ( 'requires_action' === $outcome ) {
			return __( 'The card is saved to your account. No approval is asked for here.', 'woocommerce-gateway-dummy' );
		}

		$reason = WC_Gateway_Dummy_Instruments::get_outcome_label( $outcome );

		return $is_card
			/* translators: %s: reason of the failure */
			? sprintf( __( 'The card is declined: %s. Nothing is saved.', 'woocommerce-gateway-dummy' ), $reason )
			/* translators: %s: reason of the failure */
			: sprintf( __( 'The bank account is declined: %s. Nothing is saved.', 'woocommerce-gateway-dummy' ), $reason );
	}

	/**
	 * A length of time in words, as in "45 seconds" or "3 mins".
	 *
	 * @param int $seconds Number of seconds.
	 * @return string
	 */
	private static function get_delay_text( int $seconds ): string {
		// human_time_diff() rounds anything under a minute up to "1 min".
		if ( $seconds < MINUTE_IN_SECONDS ) {
			/* translators: %d: number of seconds */
			return sprintf( _n( '%d second', '%d seconds', $seconds, 'woocommerce-gateway-dummy' ), $seconds );
		}

		return human_time_diff( 0, $seconds );
	}
}
