<?php
/**
 * Gift Card Purchase Page (standalone, outside the portal).
 * Rendered via [mankai_gift_card] shortcode on any WP page.
 * Styles: assets/css/portal.css (PT-21, .cp-gc-purchase).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current singular request likely renders [mankai_gift_card] (post content or Elementor data).
 */
function mankai_gc_purchase_request_has_shortcode() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) ) {
		return false;
	}
	$content = (string) $post->post_content;
	if ( mankai_portal_text_has_shortcode( $content, 'mankai_gift_card' ) ) { // The old tag too, on an older site.
		return true;
	}
	$elementor_data = get_post_meta( (int) $post->ID, '_elementor_data', true );
	if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
		foreach ( array_merge( mankai_portal_shortcode_tags( 'mankai_gift_card' ), array( 'mankai-gift-card' ) ) as $needle ) {
			if ( false !== stripos( $elementor_data, $needle ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Enqueue portal.css for the public gift card surface only (does not enable full portal shell / theme strip).
 */
function mankai_gc_purchase_enqueue_portal_css() {
	if ( is_admin() ) {
		return;
	}
	if ( wp_style_is( 'mankai-portal-frontend-style', 'enqueued' ) ) {
		return;
	}
	if ( ! mankai_gc_purchase_request_has_shortcode() ) {
		return;
	}
	$style_rel     = 'assets/css/portal.css';
	$style_path    = trailingslashit( MANKAI_PORTAL_DIR ) . $style_rel;
	$style_url     = trailingslashit( MANKAI_PORTAL_URL ) . $style_rel;
	$style_version = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $style_rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0' );

	if ( file_exists( $style_path ) ) {
		$deps = array();
		if ( function_exists( 'mankai_portal_enqueue_montserrat_google_font' ) ) {
			$deps[] = mankai_portal_enqueue_montserrat_google_font();
		}
		wp_enqueue_style( 'mankai-portal-frontend-style', $style_url, $deps, $style_version );
	}
}

add_action( 'wp_enqueue_scripts', 'mankai_gc_purchase_enqueue_portal_css', 12 );

/**
 * Prints the PayPal JS SDK tag for the gift card form.
 *
 * It prints in place, before the page script that reads window.mankaiGcPayPal, and loads under its own
 * namespace (data-namespace) so it cannot clash with the booking form's copy of the SDK.
 *
 * @param string $client_id PayPal client ID.
 * @param string $currency  Currency code the SDK is initialised with.
 * @return void
 */
function mankai_gc_print_paypal_sdk_tag( $client_id, $currency ) {
	wp_print_script_tag(
		array(
			'src'            => add_query_arg(
				array(
					'client-id' => $client_id,
					'currency'  => $currency,
				),
				'https://www.paypal.com/sdk/js'
			),
			'data-namespace' => 'mankaiGcPayPal',
		)
	);
}

/**
 * What the gift card purchase script reads (window.mankaiGcPurchase): its endpoint, nonce, gateways and translated messages.
 *
 * @param string $ajax_url      admin-ajax.php URL.
 * @param string $nonce         Purchase nonce.
 * @param bool   $stripe_ready  Whether Stripe checkout is set up.
 * @param bool   $paypal_ready  Whether PayPal is set up.
 * @return array<string, mixed>
 */
function mankai_gc_purchase_script_data( $ajax_url, $nonce, $stripe_ready, $paypal_ready ) {
	return array(
		'ajaxUrl' => $ajax_url,
		'nonce'   => $nonce,
		'stripe'  => $stripe_ready,
		'paypal'  => $paypal_ready,
		'i18n'    => mankai_gc_purchase_script_words(),
	);
}

/**
 * The messages the gift card purchase script shows, translated (window.mankaiGcPurchase.i18n).
 *
 * @return array<string, string>
 */
function mankai_gc_purchase_script_words() {
	return array(
		'amountRange'    => mankai_gc_amount_range_message(),
		'recipientEmail' => __( 'Please enter a valid recipient email.', 'mankai-crm' ),
		'checkoutFailed' => __( 'Could not start checkout.', 'mankai-crm' ),
		'network'        => __( 'Network error.', 'mankai-crm' ),
		'wrong'          => __( 'Something went wrong.', 'mankai-crm' ),
		'payFailed'      => __( 'Payment failed. Please try again.', 'mankai-crm' ),
		'payCancelled'   => __( 'Payment cancelled.', 'mankai-crm' ),
	);
}

/**
 * Renders the public gift card purchase page.
 *
 * @return string Purchase form markup, or the completed-purchase view.
 */
function mankai_gc_shortcode_purchase_page() {
	$pf      = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$gc_cfg  = $pf['gift_cards'] ?? array();
	$pp_id   = function_exists( 'mankai_portal_get_setting' ) ? mankai_portal_get_setting( 'mankai_portal_paypal_client_id', '' ) : '';
	$pp_mode = function_exists( 'mankai_portal_get_setting' ) ? mankai_portal_get_setting( 'mankai_portal_paypal_mode', 'sandbox' ) : 'sandbox';
	// Stripe is offered whenever it is configured; PayPal is optional alongside it.
	$stripe_ready = function_exists( 'mankai_portal_stripe_is_configured' ) && mankai_portal_stripe_is_configured();

	// Stripe hosted-checkout return: the card was minted in mankai_gc_stripe_return_handler;
	// read the stashed result so we can render the done state (or an error) inline.
	$gc_stripe_code  = '';
	$gc_stripe_error = '';
	if ( mankai_request_get_filled( 'cp_gc_stripe_success' ) && mankai_request_get_filled( 'cp_gc_token' ) ) {
		$gc_tok = mankai_request_get_text( 'cp_gc_token' );
		$gc_res = get_transient( 'mankai_gc_stripe_result_' . $gc_tok );
		if ( is_array( $gc_res ) ) {
			if ( ! empty( $gc_res['code'] ) ) {
				$gc_stripe_code = (string) $gc_res['code'];
			} elseif ( ! empty( $gc_res['error'] ) ) {
				$gc_stripe_error = (string) $gc_res['error'];
			}
		}
	} elseif ( mankai_request_get_filled( 'cp_gc_stripe_cancelled' ) ) {
		$gc_stripe_error = __( 'Payment cancelled. Your gift card was not purchased.', 'mankai-crm' );
	}

	$currency = mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$currency = mankai_portal_gateway_paypal_currency_code( $currency );
	}
	$nonce    = wp_create_nonce( 'mankai_gc_purchase' );
	$ajax_url = admin_url( 'admin-ajax.php' );
	$presets  = array( 25, 50, 100, 150, 250, 500 );
	$accent   = $gc_cfg['accent'] ?? '#0a0a0a';

	ob_start();
	?>
<div class="cp-gc-purchase" style="<?php echo esc_attr( '--cp-gc-accent:' . $accent . ';' ); ?>">
	<div class="cp-gc-header">
		<h2><?php echo esc_html__( 'Purchase a Gift Card', 'mankai-crm' ); ?></h2>
		<p><?php echo esc_html__( 'Give the gift of a photography experience', 'mankai-crm' ); ?></p>
	</div>

	<?php if ( '' !== $gc_stripe_error ) : ?>
	<div class="cp-gc-msg cp-gc-msg--err" role="alert" style="display:block;"><?php echo esc_html( $gc_stripe_error ); ?></div>
	<?php endif; ?>

	<div class="cp-gc-body" id="cp-gc-form-body"<?php echo '' !== $gc_stripe_code ? ' hidden' : ''; ?>>
		<fieldset class="mk-fieldgrid">
			<legend class="mk-eyebrow"><?php echo esc_html__( 'The gift', 'mankai-crm' ); ?></legend>
		<div class="cp-gc-field mk-field--full">
			<label for="cp-gc-amount"><?php echo esc_html__( 'Select Amount', 'mankai-crm' ); ?></label>
			<div class="cp-gc-presets" id="cp-gc-presets">
				<?php foreach ( $presets as $p ) : ?>
				<button type="button" class="cp-gc-preset" data-val="<?php echo esc_attr( $p ); ?>"><?php echo esc_html( function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol( $currency ) : '$' ); ?><?php echo esc_html( (string) $p ); ?></button>
				<?php endforeach; ?>
			</div>
			<span class="cp-gc-field__hint"><?php echo esc_html( mankai_gc_custom_amount_hint( $currency ) ); ?></span>
			<input type="number" id="cp-gc-amount" min="10" max="5000" step="1" placeholder="<?php echo esc_attr__( 'Custom amount', 'mankai-crm' ); ?>" />
		</div>
		</fieldset>

		<fieldset class="mk-fieldgrid">
			<legend class="mk-eyebrow"><?php echo esc_html_x( 'From and to', 'gift card: who it is from and to', 'mankai-crm' ); ?></legend>
		<div class="cp-gc-row">
			<div class="cp-gc-field">
				<label for="cp-gc-buyer"><?php echo esc_html__( 'Your Name', 'mankai-crm' ); ?></label>
				<input type="text" id="cp-gc-buyer" placeholder="<?php echo esc_attr__( 'Your name', 'mankai-crm' ); ?>" />
			</div>
			<div class="cp-gc-field">
				<label for="cp-gc-recipient"><?php echo esc_html__( 'Recipient Email', 'mankai-crm' ); ?></label>
				<input type="email" id="cp-gc-recipient" placeholder="<?php echo esc_attr__( 'their@email.com', 'mankai-crm' ); ?>" />
			</div>
		</div>
		<div class="cp-gc-field mk-field--full">
			<label for="cp-gc-message"><?php echo esc_html__( 'Gift Message (optional)', 'mankai-crm' ); ?></label>
			<textarea id="cp-gc-message" placeholder="<?php echo esc_attr__( 'Add a personal note…', 'mankai-crm' ); ?>"></textarea>
		</div>
		</fieldset>

		<?php if ( $stripe_ready ) : ?>
		<div class="cp-gc-stripe-wrap" id="cp-gc-stripe">
			<button type="button" id="cp-gc-stripe-btn" class="cp-gc-stripe-btn mk-btn"><?php echo esc_html__( 'Pay with card', 'mankai-crm' ); ?></button>
		</div>
		<?php endif; ?>
		<?php if ( $stripe_ready && $pp_id ) : ?>
		<div class="cp-gc-or" style="text-align:center;margin:12px 0;color:#888;font-size:13px;"><?php echo esc_html__( 'or', 'mankai-crm' ); ?></div>
		<?php endif; ?>
		<?php if ( $pp_id ) : ?>
		<div class="cp-gc-pp-wrap" id="cp-gc-paypal"></div>
		<?php endif; ?>
		<?php if ( ! $stripe_ready && ! $pp_id ) : ?>
		<div class="cp-gc-paypal-unavail" role="alert"><?php echo esc_html__( 'Gift card purchases are not available at this time. Please try again later.', 'mankai-crm' ); ?></div>
		<?php endif; ?>
		<div class="cp-gc-msg" id="cp-gc-msg" hidden></div>
	</div>

	<div class="cp-gc-done" id="cp-gc-done"<?php echo '' !== $gc_stripe_code ? '' : ' hidden'; ?>>
		<h3><?php echo esc_html__( 'Gift Card Sent!', 'mankai-crm' ); ?></h3>
		<p><?php echo esc_html__( 'A gift card has been emailed to the recipient.', 'mankai-crm' ); ?></p>
		<div class="cp-gc-code" id="cp-gc-code-display"><?php echo esc_html( $gc_stripe_code ); ?></div>
		<br>
		<button type="button" class="cp-gc-another" onclick="location.reload()"><?php echo esc_html__( 'Purchase Another', 'mankai-crm' ); ?></button>
	</div>
</div>

	<?php if ( $stripe_ready || $pp_id ) : ?>
		<?php if ( $pp_id ) : ?>
			<?php mankai_gc_print_paypal_sdk_tag( $pp_id, $currency ); ?>
		<?php endif; ?>
		<?php
		mankai_portal_print_script_file(
			'mankai-portal-gift-card-purchase',
			'assets/js/portal-gift-card-purchase.js',
			array(
				'mankaiGcPurchase' => mankai_gc_purchase_script_data( $ajax_url, $nonce, (bool) $stripe_ready, (bool) $pp_id ),
			)
		);
		?>
	<?php endif; ?>
	<?php
	return ob_get_clean();
}
