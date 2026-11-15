<?php
/**
 * Native mobile sheet body: Record a manual payment (uses existing admin-post handler).
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_entity_id  Project or session post ID (invoice account).
 * @var string $mankai_return_url Mobile detail URL to redirect back to.
 * @var string $mankai_sheet_id   Sheet DOM id (for close buttons).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_entity_id  = isset( $mankai_entity_id ) ? absint( $mankai_entity_id ) : 0;
$mankai_return_url = isset( $mankai_return_url ) ? (string) $mankai_return_url : '';
$mankai_sheet_id   = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-record-payment';
$mankai_form_id    = 'cpm-record-payment-form';

if ( ! $mankai_entity_id ) {
	return;
}

$mankai_payment_methods = array(
	'manual'        => __( 'Manual', 'mankai-crm' ),
	'paypal'        => __( 'PayPal', 'mankai-crm' ),
	'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
	'cash'          => __( 'Cash', 'mankai-crm' ),
	'check'         => __( 'Check', 'mankai-crm' ),
	'other'         => __( 'Other', 'mankai-crm' ),
);
$mankai_idem            = wp_generate_password( 32, false );
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpm-sheet-form" novalidate>
	<?php wp_nonce_field( 'mankai_portal_admin_manual_payment_native', 'cp_portal_admin_manual_payment_native_nonce' ); ?>
	<input type="hidden" name="action" value="mankai_portal_admin_manual_payment_native" />
	<input type="hidden" name="project_id" value="<?php echo esc_attr( (string) $mankai_entity_id ); ?>" />
	<input type="hidden" name="cp_idempotency_token" value="<?php echo esc_attr( $mankai_idem ); ?>" />
	<?php if ( $mankai_return_url ) : ?>
		<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
	<?php endif; ?>

	<div class="cpm-field">
		<label class="cpm-label" for="cpm-pay-amount"><?php esc_html_e( 'Amount', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
		<input class="cpm-input" type="number"
			id="cpm-pay-amount" name="amount" min="0.01" step="0.01" required
			placeholder="<?php echo esc_attr__( '0.00', 'mankai-crm' ); ?>" inputmode="decimal" aria-describedby="cpm-pay-amount-error" />
		<p class="cpm-error" id="cpm-pay-amount-error" role="alert" hidden></p>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-pay-date"><?php esc_html_e( 'Payment date', 'mankai-crm' ); ?></label>
		<?php // Now, on the site's clock. (wp_date() over current_time( 'timestamp' ) took the UTC offset off twice.) ?>
		<input class="cpm-input" type="datetime-local"
			id="cpm-pay-date" name="paid_at"
			value="<?php echo esc_attr( current_time( 'Y-m-d\TH:i' ) ); ?>" />
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-pay-method"><?php esc_html_e( 'Method', 'mankai-crm' ); ?></label>
		<select class="cpm-input" id="cpm-pay-method" name="payment_method">
			<?php foreach ( $mankai_payment_methods as $mankai_val => $mankai_lbl ) : ?>
				<option value="<?php echo esc_attr( $mankai_val ); ?>"><?php echo esc_html( $mankai_lbl ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-pay-note"><?php esc_html_e( 'Note', 'mankai-crm' ); ?></label>
		<textarea class="cpm-input" id="cpm-pay-note"
			name="payment_note" rows="2" placeholder="<?php echo esc_attr__( 'Optional, e.g. check number', 'mankai-crm' ); ?>"></textarea>
	</div>
	<?php
	// "Email <client> a receipt", on until turned off, only when a receipt would go (email-events/payment-receipt.php).
	$mankai_receipt_to = function_exists( 'mankai_portal_payment_receipt_recipient_name' ) ? mankai_portal_payment_receipt_recipient_name( $mankai_entity_id ) : '';
	if ( '' !== $mankai_receipt_to ) :
		?>
	<div class="cpm-check-list">
		<input type="hidden" name="send_receipt" value="0" />
		<label class="cpm-check" for="cpm-pay-receipt">
			<input class="cpm-check__input" type="checkbox" id="cpm-pay-receipt" name="send_receipt" value="1" checked />
			<span class="cpm-check__mark" aria-hidden="true"></span>
			<span class="cpm-check__body">
				<?php /* translators: %s: the client's name */ ?>
				<span class="cpm-check__title"><?php echo esc_html( sprintf( __( 'Email %s a receipt', 'mankai-crm' ), $mankai_receipt_to ) ); ?></span>
			</span>
		</label>
	</div>
		<?php
	endif;
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Record payment', 'mankai-crm' ),
		)
	);
	?>
</form>
<?php
// A payment is asked about first and the words say what will really happen: the client gets a receipt email when
// that email is on, they have an address and the sheet's "Email <client> a receipt" box is still ticked (its script checks).
$mankai_client_user = get_userdata( absint( get_post_meta( $mankai_entity_id, 'mankai_client_user_id', true ) ) );
$mankai_will_email  = '' !== $mankai_receipt_to;
mankai_portal_print_script_file(
	'mankai-mobile-sheet-record-payment',
	'assets/js/mobile/sheet-record-payment.js',
	array(
		'mankaiMobileRecordPayment' => array(
			'formId'   => $mankai_form_id,
			'currency' => function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $mankai_entity_id ) : 'USD',
			'session'  => html_entity_decode( (string) get_the_title( $mankai_entity_id ), ENT_QUOTES, 'UTF-8' ), // Plain text: the dialog writes it as text, so "&#8211;" showed as typed.
			'client'   => $mankai_client_user ? (string) $mankai_client_user->display_name : '',
			'emails'   => $mankai_will_email,
			'i18n'     => array(
				'needAmount'   => __( 'Enter an amount greater than zero.', 'mankai-crm' ),
				'saving'       => __( 'Saving…', 'mankai-crm' ),
				'record'       => __( 'Record payment', 'mankai-crm' ),
				'confirmTitle' => __( 'Record this payment?', 'mankai-crm' ),
				/* translators: 1: the amount, 2: the session's name, 3: the client's name */
				'confirmEmail' => __( '%1$s is added to “%2$s”. %3$s is emailed a receipt.', 'mankai-crm' ),
				/* translators: 1: the amount, 2: the session's name */
				'confirmQuiet' => __( '%1$s is added to “%2$s”. No receipt is emailed.', 'mankai-crm' ),
			),
		),
	)
);
