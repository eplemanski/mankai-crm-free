<?php
/**
 * Full-page compose (when opened with cp_compose=1 on mobile surface).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_title
 * @var string $mankai_ajax_url
 * @var string $mankai_compose_nonce
 * @var string $mankai_prefill_to
 * @var string $mankai_prefill_subject
 * @var string $mankai_list_back_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_compose_title   = isset( $mankai_title ) ? (string) $mankai_title : __( 'Compose', 'mankai-crm' );
$mankai_ajax_url        = $mankai_ajax_url ?? admin_url( 'admin-ajax.php' );
$mankai_compose_nonce   = $mankai_compose_nonce ?? '';
$mankai_prefill_to      = $mankai_prefill_to ?? '';
$mankai_prefill_subject = $mankai_prefill_subject ?? '';
$mankai_cancel_url      = $mankai_list_back_url ?? '';

if ( $mankai_cancel_url && false === strpos( $mankai_cancel_url, 'cp_surface=' ) ) {
	$mankai_cancel_url = add_query_arg( 'cp_surface', 'mobile', $mankai_cancel_url );
}

$mankai_form_id = 'cpm-inbox-compose-full';
?>
<div class="cpm-detail cpm-detail--inbox-compose" data-route="communications">
	<?php
	mankai_mobile_header(
		array(
			'title'          => $mankai_compose_title,
			'show_back'      => (bool) $mankai_cancel_url,
			'back_url'       => $mankai_cancel_url,
			'primary_action' => array(
				'id'              => 'compose_send',
				'label'           => __( 'Send', 'mankai-crm' ),
				'url'             => '#',
				'primary'         => true,
				'mobile_behavior' => 'submit',
				'form_id'         => $mankai_form_id,
				'surface'         => array( 'bar' => true ),
			),
		)
	);
	?>
	<div class="cpm-detail__body">
		<form id="<?php echo esc_attr( $mankai_form_id ); ?>" novalidate>
			<p id="cpm-inbox-compose-full-error" class="cpm-form-msg" role="alert" hidden></p>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-icf-to"><?php echo esc_html_x( 'To', 'email recipient', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
				<input class="cpm-input" type="email" id="cpm-icf-to" name="to" required inputmode="email"
					value="<?php echo esc_attr( $mankai_prefill_to ); ?>" autocomplete="email"
					placeholder="<?php echo esc_attr__( 'jane@example.com', 'mankai-crm' ); ?>" />
			</div>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-icf-subj"><?php esc_html_e( 'Subject', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
				<input class="cpm-input" type="text" id="cpm-icf-subj" name="subject" required
					value="<?php echo esc_attr( $mankai_prefill_subject ); ?>"
					placeholder="<?php echo esc_attr__( 'e.g. Your session on Saturday', 'mankai-crm' ); ?>" />
			</div>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-icf-body"><?php esc_html_e( 'Message', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
				<textarea class="cpm-input" id="cpm-icf-body" name="body" required rows="7"
					placeholder="<?php echo esc_attr__( 'Write your message…', 'mankai-crm' ); ?>"></textarea>
			</div>
		</form>
		<?php
		mankai_portal_print_script_file(
			'mankai-mobile-inbox-compose',
			'assets/js/mobile/inbox-compose.js',
			array(
				'mankaiMobileInboxCompose' => array(
					'formId'  => $mankai_form_id,
					'errorId' => 'cpm-inbox-compose-full-error',
					'ajaxUrl' => esc_url_raw( $mankai_ajax_url ),
					'nonce'   => $mankai_compose_nonce,
					'doneUrl' => esc_url_raw( $mankai_cancel_url ),
					'i18n'    => array(
						'failed'      => __( 'Could not send.', 'mankai-crm' ),
						'network'     => __( 'Network error. Try again.', 'mankai-crm' ),
						'needTo'      => __( 'Enter the email address to send to.', 'mankai-crm' ),
						'needSubject' => __( 'Enter a subject.', 'mankai-crm' ),
						'needBody'    => __( 'Write a message first.', 'mankai-crm' ),
					),
				),
			)
		);
		?>
	</div>
</div>
