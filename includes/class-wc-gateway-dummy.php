<?php
/**
 * WC_Gateway_Dummy class
 *
 * @package  WooCommerce Dummy Payments Gateway
 * @since    1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dummy Gateway. Takes payments with test cards: turns a checkout request into a
 * call of the simulated payment processor and its result into a WooCommerce
 * payment result.
 *
 * @class    WC_Gateway_Dummy
 * @version  1.10.0
 */
class WC_Gateway_Dummy extends WC_Payment_Gateway {

	/**
	 * Payment gateway instructions.
	 *
	 * @var string
	 */
	protected $instructions;

	/**
	 * The "Hide at checkout for non-admin users" setting: `yes` or `no`. Both
	 * Dummy gateways read the one on the Dummy Payment gateway.
	 *
	 * @var string
	 */
	protected $hide_for_non_admin_users;

	/**
	 * Unique id for the gateway.
	 *
	 * @var string
	 */
	public $id = 'dummy';

	/**
	 * The type of test instruments the gateway takes.
	 *
	 * @var string
	 */
	protected $instrument_type = WC_Gateway_Dummy_Instruments::TYPE_CARD;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {

		/**
		 * Filters the icon of the Dummy payment methods.
		 *
		 * @since 1.0.0
		 *
		 * @param string $icon Icon URL.
		 */
		$this->icon       = apply_filters( 'woocommerce_dummy_gateway_icon', '' );
		$this->has_fields = true;
		$this->supports   = array(
			'pre-orders',
			'products',
			'tokenization',
			'add_payment_method',
			'subscriptions_engine',
			'subscriptions',
			'subscription_cancellation',
			'subscription_suspension',
			'subscription_reactivation',
			'subscription_amount_changes',
			'subscription_date_changes',
			'multiple_subscriptions',
			'subscription_payment_method_change_admin',
			'subscription_payment_method_change_customer',
		);

		$this->method_title       = _x( 'Dummy Payment', 'Dummy payment method', 'woocommerce-gateway-dummy' );
		$this->method_description = __( 'Allows dummy payments.', 'woocommerce-gateway-dummy' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title                    = $this->get_option( 'title' );
		$this->description              = $this->get_option( 'description' );
		$this->instructions             = $this->get_option( 'instructions', $this->description );
		$this->hide_for_non_admin_users = $this->get_option( 'hide_for_non_admin_users' );

		// Actions.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_filter( 'woocommerce_settings_api_sanitized_fields_' . $this->id, array( $this, 'get_settings_to_store' ) );
		add_action( 'woocommerce_scheduled_subscription_payment_' . $this->id, array( $this, 'process_subscription_payment' ), 10, 2 );
		add_action( 'wc_pre_orders_process_pre_order_completion_payment_' . $this->id, array( $this, 'process_pre_order_release_payment' ), 10 );
	}

	/**
	 * Initialise Gateway Settings Form Fields.
	 */
	public function init_form_fields() {

		$this->form_fields = array(
			'enabled'                  => array(
				'title'   => __( 'Payment methods', 'woocommerce-gateway-dummy' ),
				'type'    => 'checkbox',
				'label'   => __( 'Cards (Dummy Payment)', 'woocommerce-gateway-dummy' ),
				'default' => 'yes',
			),
			'bank_debit_enabled'       => array(
				'type'        => 'checkbox',
				'label'       => __( 'Bank debit (Dummy Bank Debit)', 'woocommerce-gateway-dummy' ),
				'description' => sprintf(
					/* translators: %s: URL of the Dummy Bank Debit settings screen. */
					__( 'Bank debits are a second payment method at checkout, with <a href="%s">settings of its own</a>.', 'woocommerce-gateway-dummy' ),
					esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=dummy_bank_debit' ) )
				),
				'default'     => 'no',
			),
			'hide_for_non_admin_users' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Hide at checkout for non-admin users', 'woocommerce-gateway-dummy' ),
				'description' => __( 'Hides Dummy Payment and Dummy Bank Debit, and the payment methods saved with them.', 'woocommerce-gateway-dummy' ),
				'default'     => 'no',
			),
			'title'                    => array(
				'title'       => __( 'Title', 'woocommerce-gateway-dummy' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'woocommerce-gateway-dummy' ),
				'default'     => _x( 'Dummy Payment', 'Dummy payment method', 'woocommerce-gateway-dummy' ),
				'desc_tip'    => true,
			),
			'description'              => array(
				'title'       => __( 'Description', 'woocommerce-gateway-dummy' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'woocommerce-gateway-dummy' ),
				'default'     => __( 'The goods are yours. No money needed.', 'woocommerce-gateway-dummy' ),
				'desc_tip'    => true,
			),
			'result'                   => array(
				'title'       => __( 'Payment result', 'woocommerce-gateway-dummy' ),
				'type'        => 'select',
				'description' => __( 'Success: each payment follows the test instrument selected for it. Failure: every payment fails, whatever the instrument.', 'woocommerce-gateway-dummy' ),
				'options'     => array(
					'success' => __( 'Success', 'woocommerce-gateway-dummy' ),
					'failure' => __( 'Failure', 'woocommerce-gateway-dummy' ),
				),
				'default'     => 'success',
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Loads the settings. The "Bank debit" checkbox of the Dummy Payment gateway
	 * shows the Dummy Bank Debit gateway's own "enabled" setting, so that
	 * WooCommerce's list of payment methods and this screen always agree.
	 */
	public function init_settings() {
		parent::init_settings();

		if ( isset( $this->form_fields['bank_debit_enabled'] ) ) {
			$bank_debit_settings                  = get_option( 'woocommerce_dummy_bank_debit_settings' );
			$this->settings['bank_debit_enabled'] = is_array( $bank_debit_settings ) && isset( $bank_debit_settings['enabled'] ) ? $bank_debit_settings['enabled'] : 'no';
		}
	}

	/**
	 * Saves the settings screen. The "Bank debit" checkbox is saved as the Dummy
	 * Bank Debit gateway's "enabled" setting.
	 *
	 * @return bool Whether the gateway's own settings changed.
	 */
	public function process_admin_options() {
		$is_saved = parent::process_admin_options();

		if ( ! isset( $this->form_fields['bank_debit_enabled'] ) ) {
			return $is_saved;
		}

		$gateways           = WC()->payment_gateways()->payment_gateways();
		$bank_debit_gateway = $gateways['dummy_bank_debit'] ?? null;

		if ( $bank_debit_gateway instanceof WC_Gateway_Dummy_Bank_Debit && $bank_debit_gateway->get_option( 'enabled' ) !== $this->settings['bank_debit_enabled'] ) {
			$bank_debit_gateway->update_option( 'enabled', $this->settings['bank_debit_enabled'] );
		}

		return $is_saved;
	}

	/**
	 * The settings to store, without the "Bank debit" checkbox: its value lives in
	 * the Dummy Bank Debit gateway's settings. Callback of
	 * `woocommerce_settings_api_sanitized_fields_{gateway_id}`.
	 *
	 * @param mixed $settings Settings about to be stored.
	 * @return mixed
	 */
	public function get_settings_to_store( $settings ) {
		if ( is_array( $settings ) ) {
			unset( $settings['bank_debit_enabled'] );
		}

		return $settings;
	}

	/**
	 * Whether the gateway is hidden from the current visitor: the Dummy Payment
	 * gateway's "Hide at checkout for non-admin users" setting is on and the
	 * visitor is not an administrator.
	 *
	 * @return bool
	 */
	public function is_hidden_for_current_user(): bool {
		return 'yes' === $this->hide_for_non_admin_users && ! current_user_can( 'manage_options' );
	}

	/**
	 * Whether the payment method must be saved: something will charge it later
	 * with the shopper absent (a subscription, or a pre-order charged upon release).
	 *
	 * @param WC_Order|null $order The order being paid, or null for the current cart.
	 * @return bool
	 */
	public function is_saving_payment_method_required( ?WC_Order $order = null ): bool {
		if (
			class_exists( 'Automattic\WooCommerce\SubscriptionsEngine\Api\Payments' )
			&& Automattic\WooCommerce\SubscriptionsEngine\Api\Payments::requires_reusable_payment_method( $order )
		) {
			return true;
		}

		if ( null !== $order ) {
			if ( WC_Gateway_Dummy_Processor::is_pre_order_charged_upon_release( $order ) ) {
				return true;
			}

			return function_exists( 'wcs_order_contains_subscription' )
				&& wcs_order_contains_subscription( $order, array( 'parent', 'renewal', 'resubscribe', 'switch' ) );
		}

		if (
			class_exists( 'WC_Pre_Orders_Cart' )
			&& class_exists( 'WC_Pre_Orders_Product' )
			&& WC_Pre_Orders_Cart::cart_contains_pre_order()
			&& WC_Pre_Orders_Product::product_is_charged_upon_release( WC_Pre_Orders_Cart::get_pre_order_product() )
		) {
			return true;
		}

		return class_exists( 'WC_Subscriptions_Cart' ) && WC_Subscriptions_Cart::cart_contains_subscription();
	}

	/**
	 * Payment fields: the saved payment methods, the test instrument, the outcome
	 * of renewal payments, what the selection does and the save checkbox.
	 */
	public function payment_fields() {
		parent::payment_fields();

		$data             = $this->get_payment_fields_data();
		$is_logged_in     = is_user_logged_in();
		$is_checkout_page = is_checkout();

		$this->enqueue_classic_assets();
		?>
		<div class="wc-gateway-dummy-box" data-gateway="<?php echo esc_attr( $this->id ); ?>" data-fields="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<p class="wc-gateway-dummy-test-mode">
				<span class="wc-gateway-dummy-test-mode__pill"><?php echo esc_html( $data['i18n']['testMode'] ); ?></span>
				<?php echo esc_html( $data['i18n']['testModeNote'] ); ?>
			</p>
			<?php
			// True on the checkout and on the order payment page, where a saved payment method can pay.
			if ( $is_logged_in && $is_checkout_page ) {
				$this->tokenization_script();
				$this->saved_payment_methods();
			}

			// Core's tokenization form sets itself up on `updated_checkout`, which the order payment page never fires.
			if ( $is_logged_in && is_checkout_pay_page() ) {
				wp_add_inline_script(
					'woocommerce-tokenization-form',
					sprintf( 'jQuery( function( $ ) { $( ".payment_box.payment_method_%s ul.woocommerce-SavedPaymentMethods" ).wc_tokenization_form(); } );', esc_js( $this->id ) )
				);
			}

			$this->render_instrument_fields( $data );
			$this->render_outcome( $data );

			if ( $is_logged_in && ! $data['isAddingPaymentMethod'] && ! $data['isSavingRequired'] ) {
				$this->save_payment_method_checkbox();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Everything the payment fields show, for the classic fields and the Checkout
	 * block alike: the instruments with what each does, the choices for renewal
	 * payments, the shopper's saved payment methods and the strings.
	 *
	 * @return array
	 */
	public function get_payment_fields_data(): array {
		$is_card           = WC_Gateway_Dummy_Instruments::TYPE_CARD === $this->instrument_type;
		$is_failure_forced = 'failure' === $this->get_option( 'result' );
		$settlement_delay  = absint( $this->get_option( 'settlement_delay', '180' ) );
		$order             = $this->get_order_being_paid();
		$default           = WC_Gateway_Dummy_Instruments::get_default( $this->instrument_type );
		$group_labels      = WC_Gateway_Dummy_Instruments::get_groups();
		$instruments       = array();
		$groups            = array();

		foreach ( WC_Gateway_Dummy_Instruments::get_by_type( $this->instrument_type ) as $instrument ) {
			$instruments[]                  = $this->get_instrument_data( $instrument, $settlement_delay, $is_failure_forced );
			$groups[ $instrument['group'] ] = array(
				'id'    => $instrument['group'],
				'label' => $group_labels[ $instrument['group'] ],
			);
		}

		$off_session_outcomes = array(
			array(
				'value'    => '',
				'label'    => $is_card ? __( 'Same as the card', 'woocommerce-gateway-dummy' ) : __( 'Same as the bank account', 'woocommerce-gateway-dummy' ),
				'sentence' => '',
			),
		);

		foreach ( WC_Gateway_Dummy_Instruments::get_off_session_outcomes( $this->instrument_type ) as $outcome => $label ) {
			$off_session_outcomes[] = array(
				'value'    => $outcome,
				'label'    => $label,
				// An instrument whose own renewal outcome this is has the exact sentence; the scripts use that one.
				'sentence' => WC_Gateway_Dummy_Sentences::get_renewal_sentence( $outcome, 'manual', $settlement_delay, $is_failure_forced ),
			);
		}

		if ( null !== $order ) {
			$is_nothing_due = (float) $order->get_total() <= 0;
		} else {
			$is_nothing_due = WC()->cart && ! WC()->cart->is_empty() && (float) WC()->cart->get_total( 'edit' ) <= 0;
		}

		return array(
			'instruments'           => $instruments,
			'groups'                => array_values( $groups ),
			'offSessionOutcomes'    => $off_session_outcomes,
			'savedMethods'          => $this->get_saved_methods_data( $settlement_delay, $is_failure_forced ),
			'defaultInstrument'     => $default['id'],
			'isSavingRequired'      => $this->is_saving_payment_method_required( $order ),
			'isNothingDue'          => $is_nothing_due,
			'isAddingPaymentMethod' => is_add_payment_method_page(),
			'isLoggedIn'            => is_user_logged_in(),
			'isRegistrationRequired' => WC()->checkout()->is_registration_required(),
			'i18n'                  => array(
				'testMode'           => __( 'Test mode', 'woocommerce-gateway-dummy' ),
				'testModeNote'       => __( 'No real payment is taken.', 'woocommerce-gateway-dummy' ),
				'instrumentLabel'    => $is_card ? __( 'Test card', 'woocommerce-gateway-dummy' ) : __( 'Test bank account', 'woocommerce-gateway-dummy' ),
				'offSessionLabel'    => __( 'Renewal payments', 'woocommerce-gateway-dummy' ),
				'searchPlaceholder'  => $is_card ? __( 'Search test cards', 'woocommerce-gateway-dummy' ) : __( 'Search test bank accounts', 'woocommerce-gateway-dummy' ),
				'noMatches'          => $is_card ? __( 'No matching test card', 'woocommerce-gateway-dummy' ) : __( 'No matching test bank account', 'woocommerce-gateway-dummy' ),
				/* translators: %d: number of test cards */
				'resultsCount'       => $is_card ? __( 'Test cards found: %d', 'woocommerce-gateway-dummy' ) : __( 'Test bank accounts found: %d', 'woocommerce-gateway-dummy' ),
				/* translators: 1: card brand and masked number 2: what the test instrument does */
				'optionText'         => __( '%1$s: %2$s', 'woocommerce-gateway-dummy' ),
				'now'                => __( 'Now', 'woocommerce-gateway-dummy' ),
				'renewals'           => __( 'On renewals', 'woocommerce-gateway-dummy' ),
				'notSavedDeclined'   => $is_card
					? __( 'Nothing to renew with: a declined card is not saved.', 'woocommerce-gateway-dummy' )
					: __( 'Nothing to renew with: a declined bank account is not saved.', 'woocommerce-gateway-dummy' ),
				'notSavedNoAccount'  => $is_card
					? __( 'Nothing to renew with: the card is not saved, because this order has no customer account.', 'woocommerce-gateway-dummy' )
					: __( 'Nothing to renew with: the bank account is not saved, because this order has no customer account.', 'woocommerce-gateway-dummy' ),
				'notSavedNotAsked'   => $is_card
					? __( 'Nothing to renew with: the card is not saved. Save it to test renewal payments.', 'woocommerce-gateway-dummy' )
					: __( 'Nothing to renew with: the bank account is not saved. Save it to test renewal payments.', 'woocommerce-gateway-dummy' ),
				'notSavedLoggedOut'  => $is_card
					? __( 'Nothing to renew with: the card is not saved. Log in before you check out to save it.', 'woocommerce-gateway-dummy' )
					: __( 'Nothing to renew with: the bank account is not saved. Log in before you check out to save it.', 'woocommerce-gateway-dummy' ),
				'badges'             => array(
					'succeeds'       => __( 'Succeeds', 'woocommerce-gateway-dummy' ),
					'declined'       => __( 'Declined', 'woocommerce-gateway-dummy' ),
					'needs_approval' => __( 'Needs approval', 'woocommerce-gateway-dummy' ),
					'pending'        => __( 'Pending', 'woocommerce-gateway-dummy' ),
				),
			),
		);
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param  int $order_id Order id.
	 * @return array
	 * @throws Exception When the payment fails or the saved payment method cannot be used.
	 */
	public function process_payment( $order_id ) {
		$order    = wc_get_order( $order_id );
		$token_id = $this->get_posted_field( 'payment-token' );

		if ( '' !== $token_id && 'new' !== $token_id ) {
			$args = array( 'token' => $this->get_posted_token( absint( $token_id ) ) );
		} else {
			$args         = $this->get_posted_instrument();
			$args['save'] = wc_string_to_bool( $this->get_posted_field( 'new-payment-method' ) ) || $this->is_saving_payment_method_required( $order );
		}

		$status = WC_Gateway_Dummy_Processor::process_payment( $order, $args );

		if ( WC_Gateway_Dummy_Processor::STATUS_FAILED === $status ) {
			if ( 'failure' === $this->get_option( 'result' ) ) {
				throw new Exception( __( 'Payment failed: the "Payment result" setting of this payment method is set to Failure.', 'woocommerce-gateway-dummy' ) );
			}

			throw new Exception(
				/* translators: %s: reason of the failure */
				sprintf( __( 'Payment failed: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( (string) $order->get_meta( WC_Gateway_Dummy_Processor::META_ERROR_CODE ) ) )
			);
		}

		// The cart is kept while the payment waits for authentication on the simulated bank page.
		if ( WC_Gateway_Dummy_Processor::STATUS_REQUIRES_ACTION === $status ) {
			return array(
				'result'   => 'success',
				'redirect' => WC_Gateway_Dummy_Authentication::get_url( $order ),
			);
		}

		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Adds a payment method from My account, with no order: the instrument's setup
	 * outcome decides. There is no order to carry a simulated bank page, so an
	 * instrument that asks for authentication is saved without it. A payment method
	 * the customer already has is not added twice.
	 *
	 * @return array
	 */
	public function add_payment_method() {
		$posted = $this->get_posted_instrument();

		if ( 'failure' === $this->get_option( 'result' ) ) {
			return $this->fail_add_payment_method( __( 'Payment method not added: the "Payment result" setting of this payment method is set to Failure.', 'woocommerce-gateway-dummy' ) );
		}

		try {
			$instrument = WC_Gateway_Dummy_Instruments::get_for_gateway( $posted['instrument_id'], $this->id );

			if ( ! in_array( $instrument['setup'], array( 'success', 'requires_action' ), true ) ) {
				/* translators: %s: reason of the failure */
				return $this->fail_add_payment_method( sprintf( __( 'Payment method not added: %s.', 'woocommerce-gateway-dummy' ), WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['setup'] ) ) );
			}

			$token = WC_Gateway_Dummy_Tokens::get_matching( get_current_user_id(), $this->id, $instrument['id'], $posted['off_session_outcome'] );

			if ( null !== $token ) {
				wc_add_notice(
					WC_Gateway_Dummy_Instruments::TYPE_CARD === $this->instrument_type
						? __( 'This card is already saved with the same renewal payments. Nothing was added.', 'woocommerce-gateway-dummy' )
						: __( 'This bank account is already saved with the same renewal payments. Nothing was added.', 'woocommerce-gateway-dummy' ),
					'notice'
				);

				// Neither `success` nor `failure`, so WooCommerce adds no "successfully added" notice of its own.
				return array(
					'result'   => 'unchanged',
					'redirect' => wc_get_endpoint_url( 'payment-methods' ),
				);
			}

			WC_Gateway_Dummy_Tokens::create( get_current_user_id(), $this->id, $instrument['id'], $posted['off_session_outcome'] );
		} catch ( InvalidArgumentException $e ) {
			return $this->fail_add_payment_method( $e->getMessage() );
		}

		return array(
			'result'   => 'success',
			'redirect' => wc_get_endpoint_url( 'payment-methods' ),
		);
	}

	/**
	 * Process a WooCommerce Subscriptions renewal payment.
	 *
	 * @param  float    $amount Amount to charge (the order total is what is charged).
	 * @param  WC_Order $order  Renewal order.
	 * @return void
	 */
	public function process_subscription_payment( $amount, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		WC_Gateway_Dummy_Processor::process_scheduled_payment( $order );
	}

	/**
	 * Process the payment of a pre-order charged upon release.
	 *
	 * @param WC_Order $order The order object.
	 */
	public function process_pre_order_release_payment( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		WC_Gateway_Dummy_Processor::process_scheduled_payment( $order );
	}

	/**
	 * What the payment fields show for one instrument.
	 *
	 * @param array $instrument        Instrument.
	 * @param int   $settlement_delay  Seconds before a payment that settles by itself settles.
	 * @param bool  $is_failure_forced Whether the "Payment result" setting fails every payment.
	 * @return array
	 */
	private function get_instrument_data( array $instrument, int $settlement_delay, bool $is_failure_forced ): array {
		$is_successful = 'successful' === $instrument['group'];
		$badges        = array(
			'success'         => 'succeeds',
			'requires_action' => 'needs_approval',
			'processing'      => 'pending',
		);

		// A card that simply succeeds is named by its brand; the others by what they do.
		if ( $is_successful ) {
			/* translators: 1: card brand 2: last four digits of the card number */
			$title = sprintf( __( '%1$s •••• %2$s', 'woocommerce-gateway-dummy' ), $instrument['label'], $instrument['last4'] );
		} else {
			$title = WC_Gateway_Dummy_Instruments::get_title( $instrument );
		}

		$keywords = array(
			$instrument['id'],
			$instrument['label'],
			WC_Gateway_Dummy_Instruments::get_title( $instrument ),
			WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['on_session'] ),
			WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['off_session'] ),
			WC_Gateway_Dummy_Instruments::get_outcome_label( $instrument['setup'] ),
		);

		// A name a tester types that no label spells out. It is the same in every language.
		if ( 'authentication' === $instrument['group'] ) {
			$keywords[] = '3ds 3d secure';
		}

		return array(
			'id'        => $instrument['id'],
			'group'     => $instrument['group'],
			'title'     => $title,
			'summary'   => $is_successful ? '' : $instrument['label'],
			'badge'     => $badges[ $instrument['on_session'] ] ?? 'declined',
			'keywords'  => strtolower( implode( ' ', array_unique( $keywords ) ) ),
			'offSession' => $instrument['off_session'],
			'sentences' => WC_Gateway_Dummy_Sentences::get_instrument_sentences( $instrument, $settlement_delay, $is_failure_forced ),
			// Whether a new payment method is saved once the payment has run its course.
			'isSaved'   => array(
				'on_session' => ! $is_failure_forced && $this->is_saved_after_outcome( $instrument, $instrument['on_session'] ),
				'setup'      => ! $is_failure_forced && $this->is_saved_after_outcome( $instrument, $instrument['setup'] ),
				'add'        => ! $is_failure_forced && in_array( $instrument['setup'], array( 'success', 'requires_action' ), true ),
			),
		);
	}

	/**
	 * Whether a payment that starts with an outcome ends with the payment method
	 * saved: it succeeded or is processing, after an approved authentication if
	 * one was asked for.
	 *
	 * @param array  $instrument Instrument.
	 * @param string $outcome    The outcome the payment starts with.
	 * @return bool
	 */
	private function is_saved_after_outcome( array $instrument, string $outcome ): bool {
		$final_outcome = 'requires_action' === $outcome ? $instrument['authenticated'] : $outcome;

		return in_array( $final_outcome, array( 'success', 'processing' ), true );
	}

	/**
	 * The shopper's saved payment methods of this gateway, with what renewals do
	 * for each. Empty where saved payment methods cannot pay.
	 *
	 * @param int  $settlement_delay  Seconds before a payment that settles by itself settles.
	 * @param bool $is_failure_forced Whether the "Payment result" setting fails every payment.
	 * @return array[]
	 */
	private function get_saved_methods_data( int $settlement_delay, bool $is_failure_forced ): array {
		$saved_methods = array();

		if ( ! is_user_logged_in() || is_add_payment_method_page() ) {
			return $saved_methods;
		}

		foreach ( $this->get_tokens() as $token ) {
			$instrument = WC_Gateway_Dummy_Instruments::get( WC_Gateway_Dummy_Tokens::get_instrument_id( $token ) );

			if ( null !== $instrument ) {
				$saved_methods[] = array(
					'id'         => (string) $token->get_id(),
					'instrument' => $instrument['id'],
					'isDefault'  => $token->is_default(),
					'renewals'   => WC_Gateway_Dummy_Sentences::get_token_renewal_sentence( $token, $instrument, $settlement_delay, $is_failure_forced ),
				);
			}
		}

		return $saved_methods;
	}

	/**
	 * Prints the fields of a new payment method: the test instrument and the
	 * outcome of its renewal payments.
	 *
	 * @param array $data Payment fields data.
	 */
	private function render_instrument_fields( array $data ) {
		$instrument_id = 'wc-' . $this->id . '-instrument';
		$outcome_id    = 'wc-' . $this->id . '-off-session-outcome';
		?>
		<fieldset id="<?php echo esc_attr( 'wc-' . $this->id . '-form' ); ?>" class="wc-payment-form wc-gateway-dummy-fields">
			<div class="wc-gateway-dummy-field">
				<label for="<?php echo esc_attr( $instrument_id ); ?>"><?php echo esc_html( $data['i18n']['instrumentLabel'] ); ?></label>
				<select id="<?php echo esc_attr( $instrument_id ); ?>" name="<?php echo esc_attr( $instrument_id ); ?>" class="wc-gateway-dummy-instrument">
					<?php foreach ( $data['groups'] as $group ) : ?>
						<optgroup label="<?php echo esc_attr( $group['label'] ); ?>">
							<?php foreach ( wp_list_filter( $data['instruments'], array( 'group' => $group['id'] ) ) as $instrument ) : ?>
								<?php $option_text = '' === $instrument['summary'] ? $instrument['title'] : sprintf( $data['i18n']['optionText'], $instrument['title'], $instrument['summary'] ); ?>
								<option value="<?php echo esc_attr( $instrument['id'] ); ?>" <?php selected( $instrument['id'], $data['defaultInstrument'] ); ?>><?php echo esc_html( $option_text ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="wc-gateway-dummy-field wc-gateway-dummy-field--secondary">
				<label for="<?php echo esc_attr( $outcome_id ); ?>"><?php echo esc_html( $data['i18n']['offSessionLabel'] ); ?></label>
				<span class="wc-gateway-dummy-select">
					<select id="<?php echo esc_attr( $outcome_id ); ?>" name="<?php echo esc_attr( $outcome_id ); ?>" class="wc-gateway-dummy-off-session-outcome">
						<?php foreach ( $data['offSessionOutcomes'] as $outcome ) : ?>
							<option value="<?php echo esc_attr( $outcome['value'] ); ?>"><?php echo esc_html( $outcome['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Prints what the selection does now and on renewals. The scripts keep it in
	 * step with the fields; without them it describes the selection the page
	 * loads with.
	 *
	 * @param array $data Payment fields data.
	 */
	private function render_outcome( array $data ) {
		$sentences = $this->get_initial_sentences( $data );
		?>
		<div class="wc-gateway-dummy-outcome" aria-live="polite">
			<p class="wc-gateway-dummy-outcome__row">
				<span class="wc-gateway-dummy-outcome__label"><?php echo esc_html( $data['i18n']['now'] ); ?></span>
				<span class="wc-gateway-dummy-outcome__text" data-outcome="now"><?php echo esc_html( $sentences['now'] ); ?></span>
			</p>
			<p class="wc-gateway-dummy-outcome__row">
				<span class="wc-gateway-dummy-outcome__label"><?php echo esc_html( $data['i18n']['renewals'] ); ?></span>
				<span class="wc-gateway-dummy-outcome__text" data-outcome="renewals"><?php echo esc_html( $sentences['renewals'] ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * The two sentences for the selection the fields load with: the default saved
	 * payment method when there is one, else the default instrument with the save
	 * checkbox not ticked. Follows the same rules as the scripts.
	 *
	 * @param array $data Payment fields data.
	 * @return string[] With keys `now` and `renewals`.
	 */
	private function get_initial_sentences( array $data ): array {
		if ( $data['isAddingPaymentMethod'] ) {
			$situation = 'add';
		} else {
			$situation = $data['isNothingDue'] ? 'setup' : 'on_session';
		}

		$instruments  = array_column( $data['instruments'], null, 'id' );
		$saved_method = current( wp_list_filter( $data['savedMethods'], array( 'isDefault' => true ) ) );

		if ( false !== $saved_method ) {
			return array(
				'now'      => $instruments[ $saved_method['instrument'] ]['sentences'][ $situation ],
				'renewals' => $saved_method['renewals'],
			);
		}

		$instrument = $instruments[ $data['defaultInstrument'] ];

		if ( ! $instrument['isSaved'][ $situation ] ) {
			$renewals = $data['i18n']['notSavedDeclined'];
		} elseif ( ! $data['isLoggedIn'] && ! $data['isRegistrationRequired'] ) {
			$renewals = $data['i18n']['notSavedNoAccount'];
		} elseif ( ! $data['isSavingRequired'] && ! $data['isAddingPaymentMethod'] ) {
			// The save checkbox is printed for a logged-in shopper only.
			$renewals = $data['isLoggedIn'] ? $data['i18n']['notSavedNotAsked'] : $data['i18n']['notSavedLoggedOut'];
		} else {
			$renewals = $instrument['sentences']['off_session'];
		}

		return array(
			'now'      => $instrument['sentences'][ $situation ],
			'renewals' => $renewals,
		);
	}

	/**
	 * Loads the script and the styles of the classic payment fields. Called while
	 * the fields are printed, so neither loads on a page without them. Without the
	 * build output the fields stay native selects.
	 */
	private function enqueue_classic_assets() {
		$asset_path = WC_Dummy_Payments::plugin_abspath() . 'assets/js/frontend/classic.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_script(
			'wc-gateway-dummy-classic',
			WC_Dummy_Payments::plugin_url() . '/assets/js/frontend/classic.js',
			array_merge( $asset['dependencies'], array( 'jquery' ) ),
			$asset['version'],
			true
		);

		wp_enqueue_style(
			'wc-gateway-dummy-classic',
			WC_Dummy_Payments::plugin_url() . '/assets/js/frontend/classic.css',
			array(),
			$asset['version']
		);
		wp_style_add_data( 'wc-gateway-dummy-classic', 'rtl', 'replace' );
	}

	/**
	 * The order of the order payment page, or null on any other page.
	 *
	 * @return WC_Order|null
	 */
	private function get_order_being_paid(): ?WC_Order {
		global $wp;

		if ( empty( $wp->query_vars['order-pay'] ) ) {
			return null;
		}

		$order = wc_get_order( absint( $wp->query_vars['order-pay'] ) );

		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * A payment field of this gateway from the request, or an empty string.
	 *
	 * @param string $name Field name without the `wc-{gateway_id}-` prefix.
	 * @return string
	 */
	private function get_posted_field( string $name ): string {
		$key = 'wc-' . $this->id . '-' . $name;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the nonce before it calls the gateway.
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wc_clean( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	/**
	 * The test instrument and the off-session outcome override from the request.
	 * A request without the instrument field uses the default instrument.
	 *
	 * @return array With keys `instrument_id` and `off_session_outcome`.
	 */
	private function get_posted_instrument(): array {
		$instrument_id = $this->get_posted_field( 'instrument' );
		$default       = WC_Gateway_Dummy_Instruments::get_default( $this->instrument_type );

		return array(
			'instrument_id'       => '' === $instrument_id ? $default['id'] : $instrument_id,
			'off_session_outcome' => $this->get_posted_field( 'off-session-outcome' ),
		);
	}

	/**
	 * The saved payment method chosen in the request.
	 *
	 * @param int $token_id Payment token id.
	 * @return WC_Payment_Token
	 * @throws Exception When the token is not a payment method of this gateway that belongs to the current user.
	 */
	private function get_posted_token( int $token_id ): WC_Payment_Token {
		$token   = WC_Payment_Tokens::get( $token_id );
		$user_id = get_current_user_id();

		if ( ! $token instanceof WC_Payment_Token || $token->get_gateway_id() !== $this->id || $user_id <= 0 || $token->get_user_id() !== $user_id ) {
			throw new Exception( __( 'This saved payment method cannot be used. Choose another one.', 'woocommerce-gateway-dummy' ) );
		}

		return $token;
	}

	/**
	 * Queues the error of a payment method that was not added and builds the
	 * result that sends the shopper back to the form.
	 *
	 * @param string $message Error shown to the shopper.
	 * @return array
	 */
	private function fail_add_payment_method( string $message ): array {
		wc_add_notice( $message, 'error' );

		return array(
			'result'   => 'failure',
			'redirect' => wc_get_endpoint_url( 'add-payment-method' ),
		);
	}
}
