<?php
/**
 * The "Dummy payment" box on the order screen. It sits inside the order form, so
 * it has no form of its own: each button and select names, in its `form`
 * attribute, a form that is printed in the footer.
 *
 * @package WooCommerce Dummy Payments Gateway
 *
 * @var WC_Order              $order      Order paid with a Dummy gateway.
 * @var string                $status     Payment status, or an empty string when no payment was taken.
 * @var string                $error_code Error code of the last failure, or an empty string.
 * @var array|null            $instrument Instrument the payment used, if any.
 * @var WC_Payment_Token|null $token      The order's saved Dummy payment method, if any.
 * @var array|null            $message    Result of the last action, with keys `text` and `type`.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$transaction_id = (string) $order->get_transaction_id();
?>
<div class="wc-gateway-dummy-order">
	<?php if ( null !== $message ) : ?>
		<div class="notice inline <?php echo esc_attr( 'notice-' . $message['type'] ); ?>">
			<p><?php echo esc_html( $message['text'] ); ?></p>
		</div>
	<?php endif; ?>

	<p>
		<mark class="order-status <?php echo esc_attr( 'status-' . WC_Gateway_Dummy_Admin_Order::get_status_pill( $status ) ); ?>">
			<span><?php echo esc_html( WC_Gateway_Dummy_Admin_Order::get_status_label( $status ) ); ?></span>
		</mark>
	</p>

	<?php if ( null === $instrument ) : ?>
		<p class="description"><?php esc_html_e( 'No Dummy payment has been taken for this order yet.', 'woocommerce-gateway-dummy' ); ?></p>
	<?php else : ?>
		<p>
			<strong><?php echo esc_html( WC_Gateway_Dummy_Instruments::TYPE_CARD === $instrument['type'] ? __( 'Test card', 'woocommerce-gateway-dummy' ) : __( 'Test bank account', 'woocommerce-gateway-dummy' ) ); ?></strong><br>
			<?php echo esc_html( WC_Gateway_Dummy_Instruments::get_title( $instrument ) ); ?><br>
			<span class="description"><?php echo esc_html( $instrument['label'] ); ?></span><br>
			<code><?php echo esc_html( $instrument['id'] ); ?></code>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $error_code ) : ?>
		<p>
			<strong><?php esc_html_e( 'Last error', 'woocommerce-gateway-dummy' ); ?></strong><br>
			<?php echo esc_html( WC_Gateway_Dummy_Instruments::get_outcome_label( $error_code ) ); ?><br>
			<code><?php echo esc_html( $error_code ); ?></code>
		</p>
	<?php endif; ?>

	<?php if ( '' !== $transaction_id ) : ?>
		<p>
			<strong><?php esc_html_e( 'Transaction', 'woocommerce-gateway-dummy' ); ?></strong><br>
			<code><?php echo esc_html( $transaction_id ); ?></code>
		</p>
	<?php endif; ?>

	<?php if ( WC_Gateway_Dummy_Processor::can_settle( $order ) ) : ?>
		<?php $reason_id = 'wc-gateway-dummy-settle-outcome'; ?>
		<hr>
		<p>
			<strong><?php esc_html_e( 'Settle this payment', 'woocommerce-gateway-dummy' ); ?></strong><br>
			<span class="description"><?php esc_html_e( 'The order is on hold until the payment is confirmed or rejected.', 'woocommerce-gateway-dummy' ); ?></span>
		</p>
		<p>
			<button type="submit" class="button button-primary" form="<?php echo esc_attr( WC_Gateway_Dummy_Admin_Order::FORM_CONFIRM ); ?>"><?php esc_html_e( 'Confirm payment', 'woocommerce-gateway-dummy' ); ?></button>
		</p>
		<p>
			<label for="<?php echo esc_attr( $reason_id ); ?>"><?php esc_html_e( 'Or reject it with this reason:', 'woocommerce-gateway-dummy' ); ?></label>
			<select id="<?php echo esc_attr( $reason_id ); ?>" class="widefat" name="outcome" form="<?php echo esc_attr( WC_Gateway_Dummy_Admin_Order::FORM_REJECT ); ?>">
				<?php foreach ( WC_Gateway_Dummy_Instruments::get_settlement_error_codes() as $reason => $label ) : ?>
					<option value="<?php echo esc_attr( $reason ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<button type="submit" class="button" form="<?php echo esc_attr( WC_Gateway_Dummy_Admin_Order::FORM_REJECT ); ?>"><?php esc_html_e( 'Reject payment', 'woocommerce-gateway-dummy' ); ?></button>
		</p>
	<?php endif; ?>

	<?php if ( null !== $token ) : ?>
		<?php
		$token_instrument = WC_Gateway_Dummy_Instruments::get( WC_Gateway_Dummy_Tokens::get_instrument_id( $token ) );
		$token_type       = WC_Gateway_Dummy_Tokens::get_instrument_type( $token );
		$override         = WC_Gateway_Dummy_Tokens::get_off_session_outcome( $token );
		$next_outcomes    = WC_Gateway_Dummy_Tokens::get_next_outcomes( $token );
		$override_id      = 'wc-gateway-dummy-off-session-outcome';
		$is_card          = WC_Gateway_Dummy_Instruments::TYPE_CARD === $token_type;
		?>
		<hr>
		<p>
			<strong><?php esc_html_e( 'Saved payment method', 'woocommerce-gateway-dummy' ); ?></strong><br>
			<?php echo esc_html( $token->get_display_name() ); ?><br>
			<span class="description">
				<?php
				/* translators: %d: payment token id */
				echo esc_html( sprintf( __( 'Payment token #%d', 'woocommerce-gateway-dummy' ), $token->get_id() ) );
				?>
			</span>
		</p>
		<?php if ( array() !== $next_outcomes ) : ?>
			<p>
				<strong><?php esc_html_e( 'Queued for the next renewals', 'woocommerce-gateway-dummy' ); ?></strong><br>
				<?php echo esc_html( implode( ', ', array_map( array( 'WC_Gateway_Dummy_Instruments', 'get_outcome_label' ), $next_outcomes ) ) ); ?>
			</p>
		<?php endif; ?>
		<p>
			<label for="<?php echo esc_attr( $override_id ); ?>"><strong><?php esc_html_e( 'Renewal payments', 'woocommerce-gateway-dummy' ); ?></strong></label>
			<select id="<?php echo esc_attr( $override_id ); ?>" class="widefat" name="off_session_outcome" form="<?php echo esc_attr( WC_Gateway_Dummy_Admin_Order::FORM_UPDATE_TOKEN ); ?>">
				<option value=""><?php echo esc_html( $is_card ? __( 'Same as the card', 'woocommerce-gateway-dummy' ) : __( 'Same as the bank account', 'woocommerce-gateway-dummy' ) ); ?></option>
				<?php foreach ( WC_Gateway_Dummy_Instruments::get_off_session_outcomes( $token_type ) as $outcome => $label ) : ?>
					<option value="<?php echo esc_attr( $outcome ); ?>" <?php selected( $outcome, $override ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( null !== $token_instrument ) : ?>
				<span class="description">
					<?php
					$own_outcome = WC_Gateway_Dummy_Instruments::get_outcome_label( $token_instrument['off_session'] );

					if ( $is_card ) {
						/* translators: %s: what renewal payments do, for example "Succeeds" */
						echo esc_html( sprintf( __( 'This card on its own: %s', 'woocommerce-gateway-dummy' ), $own_outcome ) );
					} else {
						/* translators: %s: what renewal payments do, for example "Processing" */
						echo esc_html( sprintf( __( 'This bank account on its own: %s', 'woocommerce-gateway-dummy' ), $own_outcome ) );
					}
					?>
				</span>
			<?php endif; ?>
		</p>
		<p>
			<button type="submit" class="button" form="<?php echo esc_attr( WC_Gateway_Dummy_Admin_Order::FORM_UPDATE_TOKEN ); ?>"><?php esc_html_e( 'Update', 'woocommerce-gateway-dummy' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'What later payments with this saved payment method do when the customer is not present. It applies wherever the payment method is used.', 'woocommerce-gateway-dummy' ); ?></p>
	<?php endif; ?>
</div>
