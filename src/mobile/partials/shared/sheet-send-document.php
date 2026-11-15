<?php
/**
 * Native mobile sheet: send a document from a template to a session.
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_entity_id Session post ID.
 * @var string $mankai_sheet_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_entity_id = isset( $mankai_entity_id ) ? absint( $mankai_entity_id ) : 0;
$mankai_sheet_id  = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-send-document';
$mankai_form_id   = 'cpm-send-doc-form';
$mankai_nonce     = wp_create_nonce( 'mankai_portal_doc_templates' );

if ( ! $mankai_entity_id ) {
	return;
}

// Template ids are option-stored slugs, not post IDs; `mankai_portal_doc_send_to_project()`
// expects that slug back.
$mankai_templates = array();
if ( function_exists( 'mankai_portal_doc_get_templates' ) ) {
	foreach ( mankai_portal_doc_get_templates() as $mankai_t ) {
		if ( ! is_array( $mankai_t ) ) {
			continue;
		}
		$mankai_tid = trim( (string) ( $mankai_t['id'] ?? '' ) );
		$mankai_ttl = trim( (string) ( $mankai_t['title'] ?? '' ) );
		if ( '' !== $mankai_tid && '' !== $mankai_ttl ) {
			$mankai_templates[ $mankai_tid ] = $mankai_ttl;
		}
	}
}

// Sending tells the client, so the sheet asks first and says what will really happen: the client gets an email
// when the "new document" email is on and they have an address; otherwise the document only appears for them.
$mankai_client_user = get_userdata( absint( get_post_meta( $mankai_entity_id, 'mankai_client_user_id', true ) ) );
$mankai_email_event = function_exists( 'mankai_portal_email_events_get_event_config' ) ? (array) mankai_portal_email_events_get_event_config( 'new_document_available' ) : array();
$mankai_will_email  = ! empty( $mankai_email_event['enabled'] ) && $mankai_client_user && is_email( (string) $mankai_client_user->user_email );
?>
<?php if ( empty( $mankai_templates ) ) : ?>
	<p class="cpm-form-intro"><?php esc_html_e( 'No document templates yet. Create one in Settings on a bigger screen first.', 'mankai-crm' ); ?></p>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'cancel'   => __( 'Close', 'mankai-crm' ),
		)
	);
	?>
<?php else : ?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" class="cpm-sheet-form" novalidate>
	<p id="cpm-doc-feedback" class="cpm-form-msg" role="status" hidden></p>
	<div class="cpm-field">
		<label class="cpm-label" for="cpm-sd-template"><?php esc_html_e( 'Document template', 'mankai-crm' ); ?></label>
		<select class="cpm-input" id="cpm-sd-template" name="template_id" required>
			<option value=""><?php esc_html_e( 'Select a template…', 'mankai-crm' ); ?></option>
			<?php foreach ( $mankai_templates as $mankai_tid => $mankai_ttl ) : ?>
				<option value="<?php echo esc_attr( (string) $mankai_tid ); ?>"><?php echo esc_html( $mankai_ttl ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<?php
	mankai_mobile_sheet_footer(
		array(
			'sheet_id' => $mankai_sheet_id,
			'label'    => __( 'Send document', 'mankai-crm' ),
			'icon'     => 'send',
			'save'     => false,
		)
	);
	?>
</form>
	<?php
	mankai_portal_print_script_file(
		'mankai-mobile-sheet-send-document',
		'assets/js/mobile/sheet-send-document.js',
		array(
			'mankaiMobileSendDocument' => array(
				'formId'    => $mankai_form_id,
				'nonce'     => $mankai_nonce,
				'projectId' => (string) $mankai_entity_id,
				'ajaxUrl'   => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'sheetId'   => $mankai_sheet_id,
				'client'    => $mankai_client_user ? (string) $mankai_client_user->display_name : '',
				'emails'    => $mankai_will_email,
				'i18n'      => array(
					'sending'      => __( 'Sending…', 'mankai-crm' ),
					'send'         => __( 'Send document', 'mankai-crm' ),
					'choose'       => __( 'Choose a template to send.', 'mankai-crm' ),
					'sent'         => __( 'Document sent.', 'mankai-crm' ),
					'failed'       => __( 'Could not send document.', 'mankai-crm' ),
					'network'      => __( 'Network error.', 'mankai-crm' ),
					'confirmTitle' => __( 'Send document?', 'mankai-crm' ),
					/* translators: 1: the document's name, 2: the client's name */
					'confirmEmail' => __( '“%1$s” is sent to %2$s. They get an email with a link to open it.', 'mankai-crm' ),
					/* translators: 1: the document's name, 2: the client's name, or "this session" */
					'confirmQuiet' => __( '“%1$s” is added to %2$s’s documents. No email goes with it, so they are not told.', 'mankai-crm' ),
					'thisSession'  => __( 'this session', 'mankai-crm' ),
				),
			),
		)
	);
endif;
