<?php
/**
 * Mobile conversation thread — immersive chat view (no dock). A solid header holds the Close pill and the account
 * button; the person (their avatar and name, a link to their page when they have one) floats under it on a small
 * frosted chip, the messages scroll beneath the chip, and the reply box is its own zone under them.
 *
 * @package Mankai_CRM
 *
 * @var int    $mankai_conversation_id
 * @var string $mankai_contact_name
 * @var string $mankai_contact_email
 * @var int    $contact_id
 * @var int    $client_user_id
 * @var string $mankai_profile_url
 * @var string $mankai_conv_status
 * @var string $mankai_identity_state
 * @var string $mankai_avatar_url
 * @var array  $mankai_status_labels
 * @var string $mankai_thread_action_url
 * @var string $mankai_status_nonce
 * @var string $mankai_rest_root
 * @var string $mankai_rest_nonce
 * @var string $mankai_csrf_token
 * @var array  $mankai_messages
 * @var bool   $mankai_has_more_messages
 * @var string $mankai_list_back_url
 * @var string $mankai_ajax_url
 * @var string $mankai_reply_nonce
 * @var array  $mankai_quick_emails
 * @var array  $mankai_merge_context
 * @var string $mankai_reply_label  The reply side of the Reply / Note switch: Chat on a website chat, Email otherwise.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_conversation_id   = isset( $mankai_conversation_id ) ? (int) $mankai_conversation_id : 0;
$mankai_contact_name      = $mankai_contact_name ?? '';
$mankai_contact_email     = $mankai_contact_email ?? '';
$mankai_profile_url       = $mankai_profile_url ?? '';
$mankai_conv_status       = isset( $mankai_conv_status ) ? sanitize_key( (string) $mankai_conv_status ) : 'open';
$mankai_identity_state    = isset( $mankai_identity_state ) ? sanitize_key( (string) $mankai_identity_state ) : '';
$mankai_avatar_url        = $mankai_avatar_url ?? '';
$mankai_status_labels     = isset( $mankai_status_labels ) && is_array( $mankai_status_labels ) ? $mankai_status_labels : array();
$mankai_thread_action_url = $mankai_thread_action_url ?? '';
$mankai_status_nonce      = $mankai_status_nonce ?? '';
$mankai_messages          = isset( $mankai_messages ) && is_array( $mankai_messages ) ? $mankai_messages : array();
$mankai_has_more          = ! empty( $mankai_has_more_messages );
$mankai_list_back         = $mankai_list_back_url ?? '';
$mankai_ajax_url          = $mankai_ajax_url ?? admin_url( 'admin-ajax.php' );
$mankai_reply_nonce       = $mankai_reply_nonce ?? '';
$mankai_quick_emails      = isset( $mankai_quick_emails ) && is_array( $mankai_quick_emails ) ? $mankai_quick_emails : array();
$mankai_merge_context     = isset( $mankai_merge_context ) && is_array( $mankai_merge_context ) ? $mankai_merge_context : array();
$mankai_rest_root         = $mankai_rest_root ?? '';
$mankai_rest_nonce        = $mankai_rest_nonce ?? '';
$mankai_csrf_token        = $mankai_csrf_token ?? '';
$mankai_reply_label       = isset( $mankai_reply_label ) && '' !== (string) $mankai_reply_label ? (string) $mankai_reply_label : __( 'Email', 'mankai-crm' );
$mankai_attach_accept     = function_exists( 'mankai_conv_attachment_accept_attr' ) ? mankai_conv_attachment_accept_attr() : '.jpg,.jpeg,.png,.pdf';

if ( $mankai_list_back && false === strpos( $mankai_list_back, 'cp_surface=' ) ) {
	$mankai_list_back = add_query_arg( 'cp_surface', 'mobile', $mankai_list_back );
}

$mankai_oldest_msg_seq = 0;
if ( ! empty( $mankai_messages ) ) {
	$mankai_oldest_msg_seq = absint( $mankai_messages[0]['seq'] ?? 0 );
}

// Who this is, when that is not settled (an email nobody confirmed, a visitor): the one thing about the sender
// worth a line of its own. A confirmed contact needs none.
$mankai_sender_warning = ( '' !== $mankai_identity_state && function_exists( 'mankai_conv_identity_state_is_unproven' ) && function_exists( 'mankai_conv_identity_state_label' ) && mankai_conv_identity_state_is_unproven( $mankai_identity_state ) )
	? mankai_conv_identity_state_label( $mankai_identity_state )
	: '';

if ( ! function_exists( 'mankai_mobile_inbox_thread_who' ) ) {
	/**
	 * The person, as the chip that floats under the thread's header: their avatar over their name, and a chevron
	 * after the name when tapping them opens their page. Not a link when the sender has no page (a visitor).
	 *
	 * @param string $mankai_name        Display name ('' for a sender nobody knows).
	 * @param string $mankai_email       Their email, only to seed the avatar colour like the list rows do.
	 * @param string $mankai_avatar_url  Their photo, or ''.
	 * @param string $mankai_profile_url Their page on the phone app, or ''.
	 * @return string Markup, safe to print as is.
	 */
	function mankai_mobile_inbox_thread_who( $mankai_name, $mankai_email, $mankai_avatar_url, $mankai_profile_url ) {
		$mankai_shown  = '' !== trim( (string) $mankai_name ) ? (string) $mankai_name : __( 'Unknown sender', 'mankai-crm' );
		$mankai_avatar = function_exists( 'mankai_ui_person_avatar_html' )
			? mankai_ui_person_avatar_html( $mankai_shown, $mankai_name . ( $mankai_email ? '#' . $mankai_email : '' ), '', '', $mankai_avatar_url )
			: '';
		$mankai_chev   = '' === $mankai_profile_url ? '' : '<span class="cpm-thread-who__chev">' . mankai_mobile_icon( 'chevron-right', 14 ) . '</span>';
		$mankai_inner  = '<span class="cpm-thread-who__avatar">' . $mankai_avatar . '</span>'
			. '<span class="cpm-thread-who__name"><span class="cpm-thread-who__text">' . esc_html( $mankai_shown ) . '</span>' . $mankai_chev . '</span>';
		if ( '' === $mankai_profile_url ) {
			return '<h1 class="cpm-thread-who"><span class="cpm-thread-who__link">' . $mankai_inner . '</span></h1>';
		}
		/* translators: %s: the contact's name. */
		$mankai_label = sprintf( __( 'View %s profile', 'mankai-crm' ), $mankai_shown );
		return '<h1 class="cpm-thread-who"><a class="cpm-thread-who__link" href="' . esc_url( $mankai_profile_url ) . '" aria-label="' . esc_attr( $mankai_label ) . '">' . $mankai_inner . '</a></h1>';
	}
}

if ( ! function_exists( 'mankai_mobile_inbox_thread_index' ) ) {
	/**
	 * Staff message rows for this thread, keyed by id, plus the newest sequence.
	 *
	 * Same fetch the phone data builder uses. The builder only keeps a text bubble,
	 * so the partial reads kind from the row itself.
	 *
	 * @param int $mankai_conversation_id Conversation ID.
	 * @return array{by_id:array<int,array<string,mixed>>,since:int}
	 */
	function mankai_mobile_inbox_thread_index( $mankai_conversation_id ) {
		$mankai_by_id           = array();
		$mankai_since           = 0;
		$mankai_conversation_id = absint( $mankai_conversation_id );
		if ( ! $mankai_conversation_id || ! function_exists( 'mankai_conv_get_messages_window' ) ) {
			return array(
				'by_id' => $mankai_by_id,
				'since' => $mankai_since,
			);
		}
		$mankai_window  = mankai_conv_get_messages_window(
			$mankai_conversation_id,
			array(
				'audience' => 'staff',
				'limit'    => MANKAI_MOBILE_THREAD_PAGE,
			)
		);
		$mankai_fetched = $mankai_window['rows'];
		foreach ( $mankai_fetched as $mankai_raw ) {
			if ( ! is_array( $mankai_raw ) ) {
				continue;
			}
			$mankai_by_id[ (int) ( $mankai_raw['id'] ?? 0 ) ] = $mankai_raw;
			$mankai_seq                                       = absint( $mankai_raw['seq'] ?? 0 );
			if ( $mankai_seq > $mankai_since ) {
				$mankai_since = $mankai_seq;
			}
		}
		return array(
			'by_id' => $mankai_by_id,
			'since' => $mankai_since,
		);
	}
}


$mankai_mobile_thread_index = mankai_mobile_inbox_thread_index( $mankai_conversation_id );
$mankai_mobile_thread_by_id = $mankai_mobile_thread_index['by_id'];
$mankai_mobile_thread_since = (int) $mankai_mobile_thread_index['since'];
?>
<div class="cpm-thread-page cpm-thread-page--immersive" data-route="communications" data-entity-id="<?php echo esc_attr( (string) $mankai_conversation_id ); ?>" data-cp-conv-workspace data-selected="<?php echo esc_attr( (string) $mankai_conversation_id ); ?>" data-rest="<?php echo esc_attr( $mankai_rest_root ); ?>" data-nonce="<?php echo esc_attr( $mankai_rest_nonce ); ?>">

	<div class="cpm-thread-sticky-head">
		<?php mankai_mobile_record_header( $mankai_list_back ); ?>
		<?php if ( '' !== $mankai_sender_warning ) : ?>
			<p class="cpm-thread-warn cpm-thread-warn--<?php echo esc_attr( $mankai_identity_state ); ?>" role="status"><?php echo esc_html( $mankai_sender_warning ); ?></p>
		<?php endif; ?>
	</div>

	<?php
	echo '<div class="cpm-thread-page__messages" id="cpm-thread-messages" data-cp-conv-thread data-conversation-id="' . esc_attr( (string) $mankai_conversation_id ) . '" data-since-seq="' . esc_attr( (string) $mankai_mobile_thread_since ) . '"' . ( $mankai_csrf_token ? ' data-csrf="' . esc_attr( $mankai_csrf_token ) . '"' : '' ) . '>';
	?>
		<?php // The person sticks to the top of the scroll, so a swipe that starts on them still scrolls the messages. ?>
		<div class="cpm-thread-who-anchor">
			<?php echo wp_kses( mankai_mobile_inbox_thread_who( $mankai_contact_name, $mankai_contact_email, $mankai_avatar_url, $mankai_profile_url ), mankai_mobile_allowed_html() ); ?>
		</div>
		<?php if ( $mankai_has_more ) : ?>
			<button type="button" class="cpm-load-more-btn" id="cpm-load-more"
				data-conversation-id="<?php echo esc_attr( (string) $mankai_conversation_id ); ?>"
				data-before-seq="<?php echo esc_attr( (string) $mankai_oldest_msg_seq ); ?>">
				<?php esc_html_e( 'Load older messages', 'mankai-crm' ); ?>
			</button>
		<?php endif; ?>

		<?php if ( empty( $mankai_messages ) ) : ?>
			<div class="cpm-thread-page__empty">
				<p><?php esc_html_e( 'No messages in this conversation.', 'mankai-crm' ); ?></p>
			</div>
		<?php endif; ?>

		<?php echo wp_kses( mankai_mobile_inbox_thread_rows_html( $mankai_messages, $mankai_mobile_thread_by_id ), mankai_mobile_allowed_html() ); ?>
	</div>

	<footer class="cpm-thread-composer" id="cpm-thread-composer">
		<div id="cpm-reply-error" class="cpm-thread-composer__error" role="alert" hidden></div>
		<div id="cpm-reply-attachments" class="cpm-thread-composer__attachments" aria-live="polite" aria-relevant="additions removals"></div>
		<div class="cpm-thread-composer__chrome">
			<button type="button" class="cpm-thread-composer__plus" id="cpm-composer-plus" data-sheet-target="cpm-composer-sheet" aria-haspopup="dialog" aria-expanded="false" aria-controls="cpm-composer-sheet" aria-label="<?php esc_attr_e( 'More options', 'mankai-crm' ); ?>">
				<?php mankai_mobile_print_icon( 'plus', 20 ); ?>
			</button>
			<div class="cpm-thread-composer__mode-switcher" id="cpm-mode-switcher" role="group" aria-label="<?php esc_attr_e( 'Reply mode', 'mankai-crm' ); ?>">
				<button type="button" class="cpm-thread-composer__mode-btn is-active" data-mode="email"><?php echo esc_html( $mankai_reply_label ); ?></button>
				<button type="button" class="cpm-thread-composer__mode-btn" data-mode="note"><?php esc_html_e( 'Note', 'mankai-crm' ); ?></button>
			</div>
		</div>
		<div class="cpm-thread-composer__input-row">
			<textarea id="cpm-reply-body" class="cpm-thread-composer__textarea" name="body" required rows="1"
				placeholder="<?php esc_attr_e( 'Write your reply…', 'mankai-crm' ); ?>"></textarea>
			<button type="button" class="cpm-thread-composer__send" id="cpm-reply-send" aria-label="<?php esc_attr_e( 'Send', 'mankai-crm' ); ?>">
				<?php mankai_mobile_print_icon( 'send', 17 ); ?>
			</button>
		</div>
	</footer>

	<input type="file" id="cpm-reply-files" class="cpm-thread-composer__file-input screen-reader-text" multiple accept="<?php echo esc_attr( $mankai_attach_accept ); ?>" tabindex="-1" aria-hidden="true" />

	<button type="button" class="cpm-thread-composer__hidden-trigger" id="cpm-add-action-trigger" data-cp-conv-add-action="1" tabindex="-1" aria-hidden="true" hidden></button>

	<?php
	// The + menu beside the reply box: mark the conversation, quick responses, attach a file, add an action.
	mankai_mobile_sheet(
		'cpm-composer-sheet',
		__( 'Message options', 'mankai-crm' ),
		static function () use ( $mankai_thread_action_url, $mankai_status_nonce, $mankai_conv_status, $mankai_status_labels, $mankai_quick_emails ) {
			$mankai_menu = array(
				'cpm-sheet-attach'     => array( 'paperclip', __( 'Attach a file', 'mankai-crm' ) ),
				'cpm-sheet-add-action' => array( 'plus-circle', __( 'Add action', 'mankai-crm' ) ),
			);
			if ( $mankai_quick_emails ) {
				$mankai_menu = array( 'cpm-sheet-quick-responses' => array( 'file-text', __( 'Quick responses', 'mankai-crm' ) ) ) + $mankai_menu;
			}
			?>
			<?php if ( $mankai_thread_action_url && $mankai_status_nonce ) : ?>
			<div class="cpm-composer-sheet__section">
				<p class="cpm-label"><?php esc_html_e( 'Mark conversation', 'mankai-crm' ); ?></p>
				<div class="cpm-composer-sheet__status cp-conv-thread-status cp-conv-thread-status--<?php echo esc_attr( $mankai_conv_status ); ?>" id="cpm-composer-status" role="group" aria-label="<?php esc_attr_e( 'Conversation status', 'mankai-crm' ); ?>">
					<?php foreach ( array( 'open', 'closed' ) as $mankai_opt ) : ?>
						<button type="button" class="cpm-composer-sheet__status-btn cpm-composer-sheet__status-btn--<?php echo esc_attr( $mankai_opt ); ?><?php echo $mankai_conv_status === $mankai_opt ? ' is-active' : ''; ?>" data-status="<?php echo esc_attr( $mankai_opt ); ?>" aria-pressed="<?php echo $mankai_conv_status === $mankai_opt ? 'true' : 'false'; ?>">
							<?php echo esc_html( isset( $mankai_status_labels[ $mankai_opt ] ) ? $mankai_status_labels[ $mankai_opt ] : ucfirst( $mankai_opt ) ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
			<?php endif; ?>
			<div class="cpm-composer-sheet__actions">
				<?php foreach ( $mankai_menu as $mankai_menu_id => $mankai_menu_item ) : ?>
				<button type="button" class="cpm-composer-sheet__action" id="<?php echo esc_attr( $mankai_menu_id ); ?>">
					<span class="cpm-composer-sheet__action-icon" aria-hidden="true"><?php mankai_mobile_print_icon( $mankai_menu_item[0], 20 ); ?></span>
					<span class="cpm-composer-sheet__action-text"><?php echo esc_html( $mankai_menu_item[1] ); ?></span>
				</button>
				<?php endforeach; ?>
			</div>
			<?php
		}
	);

	if ( function_exists( 'mankai_conv_staff_workspace_echo_card_composer' ) ) {
		mankai_conv_staff_workspace_echo_card_composer( $mankai_conversation_id, 0 );
	}

	if ( $mankai_quick_emails ) {
		// Saved replies: tapping one drops it into the reply box.
		mankai_mobile_sheet(
			'cpm-qr-sheet',
			__( 'Quick responses', 'mankai-crm' ),
			static function () use ( $mankai_quick_emails ) {
				?>
				<div class="cpm-qr-sheet__list">
					<?php foreach ( $mankai_quick_emails as $mankai_qe ) : ?>
						<button type="button" class="cpm-qr-sheet__item" data-qe-body="<?php echo esc_attr( $mankai_qe['body'] ); ?>">
							<span class="cpm-qr-sheet__item-title"><?php echo esc_html( $mankai_qe['title'] ); ?></span>
							<span class="cpm-qr-sheet__item-preview"><?php echo esc_html( wp_html_excerpt( $mankai_qe['body'], 80, '…' ) ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
				<?php
			}
		);
	}
	?>

	<input type="hidden" id="cpm-reply-note-value" value="0" />

	<?php
	mankai_portal_print_script_file(
		'mankai-mobile-inbox-thread',
		'assets/js/mobile/inbox-thread.js',
		array(
			'mankaiMobileThread' => array(
				'conversationId'  => (string) $mankai_conversation_id,
				'ajaxUrl'         => esc_url_raw( $mankai_ajax_url ),
				'replyNonce'      => $mankai_reply_nonce,
				'mergeContext'    => $mankai_merge_context,
				'restRoot'        => $mankai_rest_root,
				'restNonce'       => $mankai_rest_nonce,
				'csrfToken'       => $mankai_csrf_token,
				'threadActionUrl' => esc_url_raw( $mankai_thread_action_url ),
				'statusNonce'     => $mankai_status_nonce,
				'i18n'            => array(
					'statusFailed'           => __( 'Could not update conversation status.', 'mankai-crm' ),
					'uploading'              => __( 'Uploading…', 'mankai-crm' ),
					'finishing'              => __( 'Finishing…', 'mankai-crm' ),
					'attachFailed'           => __( 'That file could not be attached.', 'mankai-crm' ),
					'notePlaceholder'        => __( 'Write an internal note…', 'mankai-crm' ),
					'replyPlaceholder'       => __( 'Write your reply…', 'mankai-crm' ),
					'uploadingLabel'         => __( 'Uploading', 'mankai-crm' ),
					'removeFailedAttachment' => __( 'Remove failed attachment', 'mankai-crm' ),
					'removeAttachment'       => __( 'Remove attachment', 'mankai-crm' ),
					'waitForUploads'         => __( 'Wait for files to finish uploading.', 'mankai-crm' ),
					'sendFailed'             => __( 'Could not send reply.', 'mankai-crm' ),
					'networkError'           => __( 'Network error. Try again.', 'mankai-crm' ),
					'sendOffline'            => __( 'You\'re offline. Your message wasn\'t sent. It\'s still here, so you can send it when you have signal.', 'mankai-crm' ),
					'loading'                => __( 'Loading…', 'mankai-crm' ),
					'loadOlder'              => __( 'Load older messages', 'mankai-crm' ),
				),
			),
		)
	);
	?>
</div>
