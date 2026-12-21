<?php
/**
 * WC_Gateway_Dummy_Tokens class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and reads the payment tokens of the Dummy gateways and their behaviour
 * meta: the test instrument a token stands for, its off-session outcome override
 * and its queued next outcomes.
 */
class WC_Gateway_Dummy_Tokens {

	/**
	 * Token meta key: the id of the instrument the token stands for.
	 *
	 * @var string
	 */
	const META_INSTRUMENT = 'instrument';

	/**
	 * Token meta key: the off-session outcome override. Empty means "same as the instrument".
	 *
	 * @var string
	 */
	const META_OFF_SESSION_OUTCOME = 'off_session_outcome';

	/**
	 * Token meta key: the outcomes of the next off-session payments, in order.
	 *
	 * @var string
	 */
	const META_NEXT_OUTCOMES = 'next_outcomes';

	/**
	 * How many tokens a lookup reads at a time.
	 *
	 * @var int
	 */
	const TOKENS_PER_PAGE = 100;

	/**
	 * Creates and saves a token for a customer. A card becomes a credit card token
	 * that expires in December three years ahead, a bank account an eCheck token.
	 *
	 * @param int    $user_id             Customer the token belongs to.
	 * @param string $gateway_id          Dummy gateway id.
	 * @param string $instrument_id       Instrument the token stands for.
	 * @param string $off_session_outcome Off-session outcome override, or an empty string.
	 * @return WC_Payment_Token
	 * @throws InvalidArgumentException When the customer, the instrument, its gateway or the override is not valid.
	 */
	public static function create( int $user_id, string $gateway_id, string $instrument_id, string $off_session_outcome = '' ): WC_Payment_Token {
		if ( $user_id <= 0 ) {
			throw new InvalidArgumentException( __( 'A payment token needs a customer.', 'woocommerce-gateway-dummy' ) );
		}

		$instrument = WC_Gateway_Dummy_Instruments::get_for_gateway( $instrument_id, $gateway_id );
		WC_Gateway_Dummy_Instruments::validate_off_session_outcome( $off_session_outcome, $instrument['type'], true );

		if ( WC_Gateway_Dummy_Instruments::TYPE_CARD === $instrument['type'] ) {
			$token = new WC_Payment_Token_CC();
			$token->set_card_type( $instrument['brand'] );
			$token->set_expiry_month( '12' );
			$token->set_expiry_year( (string) ( (int) gmdate( 'Y' ) + 3 ) );
		} else {
			$token = new WC_Payment_Token_ECheck();
		}

		$token->set_last4( $instrument['last4'] );
		$token->set_token( 'dummy_' . strtolower( wp_generate_password( 16, false ) ) );
		$token->set_gateway_id( $gateway_id );
		$token->set_user_id( $user_id );
		$token->update_meta_data( self::META_INSTRUMENT, $instrument['id'] );
		$token->update_meta_data( self::META_OFF_SESSION_OUTCOME, $off_session_outcome );
		$token->save();

		return $token;
	}

	/**
	 * The customer's token of a gateway that stands for the given instrument with
	 * the given off-session outcome override, or null. The oldest one when there
	 * are several.
	 *
	 * @param int    $user_id             Customer the token belongs to.
	 * @param string $gateway_id          Dummy gateway id.
	 * @param string $instrument_id       Instrument the token stands for.
	 * @param string $off_session_outcome Off-session outcome override, or an empty string.
	 * @return WC_Payment_Token|null
	 */
	public static function get_matching( int $user_id, string $gateway_id, string $instrument_id, string $off_session_outcome ): ?WC_Payment_Token {
		if ( $user_id <= 0 ) {
			return null;
		}

		// Core reads tokens a page at a time, and a customer can have more than one page of them.
		$page = 1;

		do {
			$tokens = WC_Payment_Tokens::get_tokens(
				array(
					'user_id'    => $user_id,
					'gateway_id' => $gateway_id,
					'limit'      => self::TOKENS_PER_PAGE,
					'page'       => $page,
				)
			);

			foreach ( $tokens as $token ) {
				if (
					$token->get_gateway_id() === $gateway_id
					&& self::get_instrument_id( $token ) === $instrument_id
					&& self::get_off_session_outcome( $token ) === $off_session_outcome
				) {
					return $token;
				}
			}

			++$page;
		} while ( count( $tokens ) === self::TOKENS_PER_PAGE );

		return null;
	}

	/**
	 * The payment token for an id, or null when there is none or it does not belong
	 * to a Dummy gateway.
	 *
	 * @param int $token_id Payment token id.
	 * @return WC_Payment_Token|null
	 */
	public static function get( int $token_id ): ?WC_Payment_Token {
		$token = WC_Payment_Tokens::get( $token_id );

		if ( ! $token instanceof WC_Payment_Token || ! in_array( $token->get_gateway_id(), WC_Dummy_Payments::get_gateway_ids(), true ) ) {
			return null;
		}

		return $token;
	}

	/**
	 * The last token on the order that belongs to a Dummy gateway. Under WooCommerce
	 * Subscriptions, when the order has none, the last such token on a subscription
	 * the order renews.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Payment_Token|null
	 */
	public static function get_order_token( WC_Order $order ): ?WC_Payment_Token {
		$token = self::get_last_dummy_token( $order->get_payment_tokens() );

		if ( null !== $token || ! function_exists( 'wcs_get_subscriptions_for_renewal_order' ) ) {
			return $token;
		}

		foreach ( wcs_get_subscriptions_for_renewal_order( $order ) as $subscription ) {
			$token = self::get_last_dummy_token( $subscription->get_payment_tokens() );

			if ( null !== $token ) {
				return $token;
			}
		}

		return null;
	}

	/**
	 * Names a saved bank account "IBAN" in the Checkout block's list of saved
	 * payment methods, which shows a list item's `display_brand` when it has one.
	 * Callback of `woocommerce_payment_methods_list_item`.
	 *
	 * @param mixed $item  List item.
	 * @param mixed $token Payment token of the item.
	 * @return mixed
	 */
	public static function get_saved_method_list_item( $item, $token ) {
		if (
			! is_array( $item )
			|| ! $token instanceof WC_Payment_Token_ECheck
			|| ! in_array( $token->get_gateway_id(), WC_Dummy_Payments::get_gateway_ids(), true )
		) {
			return $item;
		}

		$item['method']['display_brand'] = __( 'IBAN', 'woocommerce-gateway-dummy' );

		return $item;
	}

	/**
	 * The instrument type a token's gateway takes, or an empty string.
	 *
	 * @param WC_Payment_Token $token Token.
	 * @return string
	 */
	public static function get_instrument_type( WC_Payment_Token $token ): string {
		$types = array( WC_Gateway_Dummy_Instruments::TYPE_CARD, WC_Gateway_Dummy_Instruments::TYPE_BANK_ACCOUNT );

		foreach ( $types as $type ) {
			if ( WC_Gateway_Dummy_Instruments::get_gateway_id( $type ) === $token->get_gateway_id() ) {
				return $type;
			}
		}

		return '';
	}

	/**
	 * The id of the instrument a token stands for, or an empty string.
	 *
	 * @param WC_Payment_Token $token Token.
	 * @return string
	 */
	public static function get_instrument_id( WC_Payment_Token $token ): string {
		return (string) $token->get_meta( self::META_INSTRUMENT );
	}

	/**
	 * Makes a token stand for another instrument of its gateway, and updates the
	 * brand and last 4 digits it shows.
	 *
	 * @param WC_Payment_Token $token         Token.
	 * @param string           $instrument_id Instrument id.
	 * @throws InvalidArgumentException When the instrument is unknown or belongs to the other gateway.
	 */
	public static function set_instrument_id( WC_Payment_Token $token, string $instrument_id ): void {
		$instrument = WC_Gateway_Dummy_Instruments::get_for_gateway( $instrument_id, $token->get_gateway_id() );

		if ( $token instanceof WC_Payment_Token_CC ) {
			$token->set_card_type( $instrument['brand'] );
			$token->set_last4( $instrument['last4'] );
		} elseif ( $token instanceof WC_Payment_Token_ECheck ) {
			$token->set_last4( $instrument['last4'] );
		}

		$token->update_meta_data( self::META_INSTRUMENT, $instrument['id'] );
		$token->save();
	}

	/**
	 * The off-session outcome override of a token. Empty means "same as the instrument".
	 *
	 * @param WC_Payment_Token $token Token.
	 * @return string
	 */
	public static function get_off_session_outcome( WC_Payment_Token $token ): string {
		return (string) $token->get_meta( self::META_OFF_SESSION_OUTCOME );
	}

	/**
	 * Sets the off-session outcome override of a token.
	 *
	 * @param WC_Payment_Token $token   Token.
	 * @param string           $outcome An off-session outcome of the token's instrument type, or an empty string.
	 * @throws InvalidArgumentException When the outcome is not one of the choices.
	 */
	public static function set_off_session_outcome( WC_Payment_Token $token, string $outcome ): void {
		WC_Gateway_Dummy_Instruments::validate_off_session_outcome( $outcome, self::get_instrument_type( $token ), true );

		$token->update_meta_data( self::META_OFF_SESSION_OUTCOME, $outcome );
		$token->save();
	}

	/**
	 * The outcomes queued for the next off-session payments of a token, in order.
	 *
	 * @param WC_Payment_Token $token Token.
	 * @return string[]
	 */
	public static function get_next_outcomes( WC_Payment_Token $token ): array {
		$outcomes = $token->get_meta( self::META_NEXT_OUTCOMES );

		return is_array( $outcomes ) ? array_values( array_filter( $outcomes, 'is_string' ) ) : array();
	}

	/**
	 * Replaces the outcomes queued for the next off-session payments of a token.
	 *
	 * @param WC_Payment_Token $token    Token.
	 * @param string[]         $outcomes Off-session outcomes of the token's instrument type, in order.
	 * @throws InvalidArgumentException When an outcome is not one of the choices.
	 */
	public static function set_next_outcomes( WC_Payment_Token $token, array $outcomes ): void {
		$type = self::get_instrument_type( $token );

		foreach ( $outcomes as $outcome ) {
			WC_Gateway_Dummy_Instruments::validate_off_session_outcome( is_string( $outcome ) ? $outcome : '', $type, false );
		}

		$token->update_meta_data( self::META_NEXT_OUTCOMES, array_values( $outcomes ) );
		$token->save();
	}

	/**
	 * The last token in a list of token ids that belongs to a Dummy gateway.
	 *
	 * @param array $token_ids Payment token ids, oldest first.
	 * @return WC_Payment_Token|null
	 */
	private static function get_last_dummy_token( array $token_ids ): ?WC_Payment_Token {
		foreach ( array_reverse( $token_ids ) as $token_id ) {
			$token = self::get( (int) $token_id );

			if ( null !== $token ) {
				return $token;
			}
		}

		return null;
	}
}
