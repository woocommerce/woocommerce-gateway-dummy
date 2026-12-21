<?php
/**
 * The simulated bank page: a complete document with its own styles, so it reads
 * as the bank's page and depends on no theme, script or external file.
 *
 * @package WooCommerce Dummy Payments Gateway
 *
 * @var WC_Order $order      Order whose payment waits for authentication.
 * @var array    $instrument Instrument the payment uses.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_nothing_due = (float) $order->get_total() <= 0;
$sentences      = WC_Gateway_Dummy_Sentences::get_authentication_sentences( $instrument, $is_nothing_due );
$heading        = $is_nothing_due ? __( 'Approve this card?', 'woocommerce-gateway-dummy' ) : __( 'Approve this payment?', 'woocommerce-gateway-dummy' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="color-scheme" content="light dark">
	<title>
		<?php
		/* translators: 1: page heading, for example "Approve this payment?" 2: site name */
		echo esc_html( sprintf( __( '%1$s | %2$s', 'woocommerce-gateway-dummy' ), $heading, get_bloginfo( 'name' ) ) );
		?>
	</title>
	<style>
		:root {
			--page: #eef0f4;
			--surface: #fff;
			--text: #161a23;
			--muted: #566074;
			--line: #d9dde5;
			--primary: #17233b;
			--primary-text: #fff;
			--danger: #b3261e;
			--notice: #fff3cd;
			--notice-text: #4d3800;
			--focus: #1d4ed8;
		}

		@media (prefers-color-scheme: dark) {
			:root {
				--page: #0e1116;
				--surface: #191d25;
				--text: #f0f2f6;
				--muted: #a6afc0;
				--line: #343b49;
				--primary: #f0f2f6;
				--primary-text: #11151c;
				--danger: #ffb4ab;
				--notice: #3d2f00;
				--notice-text: #ffe08a;
				--focus: #9ab8ff;
			}
		}

		/* A theme that animates page changes needs both pages to opt in. */
		@view-transition {
			navigation: auto;
		}

		*,
		*::before,
		*::after {
			box-sizing: border-box;
		}

		html {
			-webkit-text-size-adjust: 100%;
		}

		body {
			min-height: 100vh;
			margin: 0;
			display: flex;
			flex-direction: column;
			background: var(--page);
			color: var(--text);
			font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
		}

		.notice {
			margin: 0;
			padding: 0.625rem 1rem;
			background: var(--notice);
			color: var(--notice-text);
			font-size: 0.875rem;
			text-align: center;
		}

		.notice strong {
			margin-inline-end: 0.375rem;
			letter-spacing: 0.04em;
			text-transform: uppercase;
		}

		main {
			flex: 1;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 1.5rem 1rem 2.5rem;
		}

		.card {
			width: 100%;
			max-width: 26rem;
			border: 1px solid var(--line);
			border-radius: 14px;
			background: var(--surface);
			box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
		}

		.bank {
			display: flex;
			align-items: center;
			gap: 0.625rem;
			padding: 1rem 1.5rem;
			border-bottom: 1px solid var(--line);
			font-size: 0.875rem;
			font-weight: 600;
		}

		.bank svg {
			flex: none;
		}

		.bank span {
			margin-inline-start: auto;
			color: var(--muted);
			font-weight: 400;
		}

		.body {
			padding: 1.5rem;
		}

		h1 {
			margin: 0 0 0.25rem;
			font-size: 1.375rem;
			line-height: 1.3;
		}

		.lead {
			margin: 0 0 1.25rem;
			color: var(--muted);
			font-size: 0.9375rem;
		}

		.amount {
			margin: 0 0 1.25rem;
			font-size: 2rem;
			font-weight: 700;
			line-height: 1.2;
			overflow-wrap: anywhere;
		}

		.amount small {
			display: block;
			color: var(--muted);
			font-size: 0.875rem;
			font-weight: 400;
		}

		dl {
			margin: 0 0 1.5rem;
			border-top: 1px solid var(--line);
		}

		dl div {
			display: flex;
			flex-wrap: wrap;
			justify-content: space-between;
			gap: 0.125rem 1rem;
			padding: 0.625rem 0;
			border-bottom: 1px solid var(--line);
		}

		dt {
			color: var(--muted);
		}

		dd {
			margin: 0;
			font-weight: 600;
			text-align: end;
			overflow-wrap: anywhere;
		}

		.choice {
			margin: 0 0 1rem;
		}

		.choice p {
			margin: 0.375rem 0 0;
			color: var(--muted);
			font-size: 0.875rem;
		}

		button {
			display: block;
			width: 100%;
			min-height: 3rem;
			padding: 0.625rem 1rem;
			border: 2px solid var(--primary);
			border-radius: 10px;
			background: var(--primary);
			color: var(--primary-text);
			font: inherit;
			font-weight: 600;
			cursor: pointer;
		}

		button.fail {
			border-color: var(--danger);
			background: transparent;
			color: var(--danger);
		}

		button:hover {
			opacity: 0.88;
		}

		button:focus-visible,
		a:focus-visible {
			outline: 3px solid var(--focus);
			outline-offset: 3px;
		}

		.later {
			margin: 1.5rem 0 0;
			font-size: 0.875rem;
			text-align: center;
		}

		.later a {
			display: inline-block;
			padding: 0.75rem 0.5rem;
			color: inherit;
		}

		.later span {
			display: block;
			color: var(--muted);
		}

		@media (max-width: 22rem) {
			.body,
			.bank {
				padding-inline: 1rem;
			}

			.amount {
				font-size: 1.75rem;
			}
		}
	</style>
</head>
<body>
	<p class="notice">
		<strong><?php esc_html_e( 'Test mode', 'woocommerce-gateway-dummy' ); ?></strong>
		<?php esc_html_e( 'This is a simulated bank page. No real payment is taken.', 'woocommerce-gateway-dummy' ); ?>
	</p>
	<main>
		<div class="card">
			<div class="bank">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 9.5 12 4l9 5.5M4.5 10v8m5-8v8m5-8v8m5-8v8M3 20h18"/></svg>
				<?php esc_html_e( 'Simulated Bank', 'woocommerce-gateway-dummy' ); ?>
				<span><?php esc_html_e( '3D Secure', 'woocommerce-gateway-dummy' ); ?></span>
			</div>
			<div class="body">
				<h1><?php echo esc_html( $heading ); ?></h1>
				<p class="lead">
					<?php
					/* translators: %s: store name */
					echo esc_html( sprintf( __( '%s asks your bank to confirm it is you.', 'woocommerce-gateway-dummy' ), get_bloginfo( 'name' ) ) );
					?>
				</p>
				<p class="amount">
					<?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?>
					<?php if ( $is_nothing_due ) : ?>
						<small><?php esc_html_e( 'Nothing is charged now. The card is only checked.', 'woocommerce-gateway-dummy' ); ?></small>
					<?php endif; ?>
				</p>
				<dl>
					<div>
						<dt><?php esc_html_e( 'Store', 'woocommerce-gateway-dummy' ); ?></dt>
						<dd><?php echo esc_html( get_bloginfo( 'name' ) ); ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Order', 'woocommerce-gateway-dummy' ); ?></dt>
						<dd>
							<?php
							/* translators: %s: order number */
							echo esc_html( sprintf( __( '#%s', 'woocommerce-gateway-dummy' ), $order->get_order_number() ) );
							?>
						</dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Card', 'woocommerce-gateway-dummy' ); ?></dt>
						<dd><?php echo esc_html( WC_Gateway_Dummy_Instruments::get_title( $instrument ) ); ?></dd>
					</div>
				</dl>
				<form method="post" action="<?php echo esc_url( WC_Gateway_Dummy_Authentication::get_url( $order ) ); ?>">
					<?php wp_nonce_field( 'wc_gateway_dummy_authentication_' . $order->get_id(), '_wpnonce', false ); ?>
					<div class="choice">
						<button type="submit" name="result" value="approve" aria-describedby="approve-description"><?php echo esc_html( $is_nothing_due ? __( 'Approve card', 'woocommerce-gateway-dummy' ) : __( 'Approve payment', 'woocommerce-gateway-dummy' ) ); ?></button>
						<p id="approve-description"><?php echo esc_html( $sentences['approve'] ); ?></p>
					</div>
					<div class="choice">
						<button type="submit" name="result" value="fail" class="fail" aria-describedby="fail-description"><?php esc_html_e( 'Fail authentication', 'woocommerce-gateway-dummy' ); ?></button>
						<p id="fail-description"><?php echo esc_html( $sentences['fail'] ); ?></p>
					</div>
				</form>
				<p class="later">
					<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'Return to the store without deciding', 'woocommerce-gateway-dummy' ); ?></a>
					<span><?php echo esc_html( $is_nothing_due ? __( 'The order stays open and you can finish it later.', 'woocommerce-gateway-dummy' ) : __( 'The order stays unpaid and you can pay it later.', 'woocommerce-gateway-dummy' ) ); ?></span>
				</p>
			</div>
		</div>
	</main>
</body>
</html>
