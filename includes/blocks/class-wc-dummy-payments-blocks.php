<?php
/**
 * WC_Gateway_Dummy_Blocks_Support class
 *
 * @package WooCommerce Dummy Payments Gateway
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout block integration of one Dummy gateway. Both gateways share one
 * script, which registers a payment method for each gateway that prints data.
 *
 * @since 1.0.3
 */
final class WC_Gateway_Dummy_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * Handle of the script and of the style of the Checkout block integration.
	 *
	 * @var string
	 */
	const HANDLE = 'wc-dummy-payments-blocks';

	/**
	 * The gateway instance, or null when the gateway is not registered.
	 *
	 * @var WC_Gateway_Dummy|null
	 */
	private $gateway = null;

	/**
	 * Constructor.
	 *
	 * @param string $gateway_id Dummy gateway id, which is also the payment method name.
	 */
	public function __construct( string $gateway_id ) {
		$this->name = $gateway_id;
	}

	/**
	 * Initializes the payment method type.
	 */
	public function initialize() {
		$this->gateway = self::get_dummy_gateway( $this->name );
	}

	/**
	 * Returns if this payment method should be active: the gateway is available
	 * and not hidden from the current visitor. If false, the scripts will not be enqueued.
	 *
	 * @return boolean
	 */
	public function is_active() {
		return self::is_gateway_active( $this->name );
	}

	/**
	 * Returns an array of scripts/handles to be registered for this payment method.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {
		self::register_assets();

		return array( self::HANDLE );
	}

	/**
	 * Returns an array of key=>value pairs of data made available to the payment methods script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		if ( null === $this->gateway ) {
			return array();
		}

		return array_merge(
			array(
				'title'       => $this->gateway->get_title(),
				'description' => $this->gateway->get_description(),
				'supports'    => array_values( array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) ),
			),
			$this->gateway->get_payment_fields_data()
		);
	}

	/**
	 * Loads the style of the payment fields where the Checkout block renders, when
	 * a Dummy gateway is active there. Hooked once on
	 * `woocommerce_blocks_enqueue_checkout_block_scripts_after`.
	 */
	public static function enqueue_style() {
		if ( array() === array_filter( WC_Dummy_Payments::get_gateway_ids(), array( __CLASS__, 'is_gateway_active' ) ) ) {
			return;
		}

		self::register_assets();

		if ( wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::HANDLE );
		}
	}

	/**
	 * Loads the style of the payment fields in the editor, for the preview of
	 * the payment methods. Hooked on `enqueue_block_assets`, which also runs on
	 * the storefront, where the style is left to the Checkout block.
	 */
	public static function enqueue_editor_style() {
		if ( is_admin() ) {
			self::enqueue_style();
		}
	}

	/**
	 * The registered instance of a Dummy gateway, or null.
	 *
	 * @param string $gateway_id Dummy gateway id.
	 * @return WC_Gateway_Dummy|null
	 */
	private static function get_dummy_gateway( string $gateway_id ): ?WC_Gateway_Dummy {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway  = $gateways[ $gateway_id ] ?? null;

		return $gateway instanceof WC_Gateway_Dummy ? $gateway : null;
	}

	/**
	 * Whether a Dummy gateway is offered to the current visitor: it is available
	 * and not hidden from them.
	 *
	 * @param string $gateway_id Dummy gateway id.
	 * @return bool
	 */
	private static function is_gateway_active( string $gateway_id ): bool {
		$gateway = self::get_dummy_gateway( $gateway_id );

		return null !== $gateway && $gateway->is_available() && ! $gateway->is_hidden_for_current_user();
	}

	/**
	 * Registers the script, its translations and the style, once for both
	 * gateways. Without the build output the style is left out.
	 */
	private static function register_assets() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		$asset_path = WC_Dummy_Payments::plugin_abspath() . 'assets/js/frontend/blocks.asset.php';
		$asset      = file_exists( $asset_path )
			? require $asset_path
			: array(
				'dependencies' => array(),
				'version'      => '2.0.0',
			);

		wp_register_script(
			self::HANDLE,
			WC_Dummy_Payments::plugin_url() . '/assets/js/frontend/blocks.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( self::HANDLE, 'woocommerce-gateway-dummy', WC_Dummy_Payments::plugin_abspath() . 'languages/' );

		if ( file_exists( WC_Dummy_Payments::plugin_abspath() . 'assets/js/frontend/blocks.css' ) ) {
			wp_register_style(
				self::HANDLE,
				WC_Dummy_Payments::plugin_url() . '/assets/js/frontend/blocks.css',
				array(),
				$asset['version']
			);
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		}
	}
}
