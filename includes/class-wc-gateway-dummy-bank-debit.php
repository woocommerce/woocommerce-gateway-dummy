<?php
/**
 * WC_Gateway_Dummy_Bank_Debit class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dummy Bank Debit Gateway. Takes payments with test bank accounts, which are
 * confirmed or rejected after checkout. Everything else is the card gateway's.
 *
 * @class WC_Gateway_Dummy_Bank_Debit
 */
class WC_Gateway_Dummy_Bank_Debit extends WC_Gateway_Dummy {

	/**
	 * Unique id for the gateway.
	 *
	 * @var string
	 */
	public $id = 'dummy_bank_debit';

	/**
	 * The type of test instruments the gateway takes.
	 *
	 * @var string
	 */
	protected $instrument_type = WC_Gateway_Dummy_Instruments::TYPE_BANK_ACCOUNT;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {
		parent::__construct();

		$this->method_title       = _x( 'Dummy Bank Debit', 'Dummy payment method', 'woocommerce-gateway-dummy' );
		$this->method_description = __( 'Allows dummy bank debit payments, which are confirmed or rejected after checkout.', 'woocommerce-gateway-dummy' );

		// Pre-Orders is not supported: a bank debit has no payment to take upon release.
		$this->supports = array_values( array_diff( $this->supports, array( 'pre-orders' ) ) );
		remove_action( 'wc_pre_orders_process_pre_order_completion_payment_' . $this->id, array( $this, 'process_pre_order_release_payment' ), 10 );

		// One setting hides both Dummy gateways: the one on the Dummy Payment gateway.
		$card_gateway_settings          = get_option( 'woocommerce_dummy_settings' );
		$this->hide_for_non_admin_users = is_array( $card_gateway_settings ) && isset( $card_gateway_settings['hide_for_non_admin_users'] ) ? $card_gateway_settings['hide_for_non_admin_users'] : 'no';
	}

	/**
	 * Initialise Gateway Settings Form Fields.
	 */
	public function init_form_fields() {
		parent::init_form_fields();

		// Settings of the Dummy Payment gateway only: its hide setting covers this gateway too.
		unset( $this->form_fields['hide_for_non_admin_users'], $this->form_fields['bank_debit_enabled'] );

		// Disabled by default, so an update does not add a payment method to a store's checkout.
		$this->form_fields['enabled']['default']     = 'no';
		$this->form_fields['enabled']['title']       = __( 'Enable/Disable', 'woocommerce-gateway-dummy' );
		$this->form_fields['enabled']['label']       = __( 'Enable Dummy Bank Debit', 'woocommerce-gateway-dummy' );
		$this->form_fields['title']['default']       = _x( 'Dummy Bank Debit', 'Dummy payment method', 'woocommerce-gateway-dummy' );
		$this->form_fields['description']['default'] = __( 'Pay by bank debit. The order is put on hold until the payment is confirmed.', 'woocommerce-gateway-dummy' );
		$this->form_fields['settlement_delay']       = array(
			'title'             => __( 'Settlement delay', 'woocommerce-gateway-dummy' ),
			'type'              => 'number',
			'description'       => __( 'Seconds before a payment that settles by itself is confirmed.', 'woocommerce-gateway-dummy' ),
			'default'           => '180',
			'desc_tip'          => true,
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
		);
	}
}
