<?php
/**
 * The questionnaire answers dialog: the card that assets/js/questionnaire-answers-modal.js fills with a session's or lead's
 * answers (it is printed once, hidden, by mankai_fb_questionnaire_modal_print() in questionnaire-view.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the dialog on the shell popup dialog frame (popups/shell-popup.css): the title and the line under it, a body that
 * scrolls, and a footer bar with Close.
 *
 * @return void
 */
function mankai_fb_questionnaire_modal_echo(): void {
	?>
<div id="cp-fb-qview-modal" class="cp-fb-qview-modal cp-shell-overlay cp-shell-overlay--page" hidden aria-hidden="true">
	<div class="cp-fb-qview-modal__panel cp-shell-popup cp-shell-popup--dialog cp-shell-popup--wide" role="dialog" aria-modal="true" aria-labelledby="cp-fb-qview-modal-title">
		<div class="cp-shell-popup__header">
			<h2 id="cp-fb-qview-modal-title" class="cp-shell-popup__title"><?php esc_html_e( 'Questionnaire responses', 'mankai-crm' ); ?></h2>
			<p class="cp-shell-popup__lede"><?php esc_html_e( 'What your client answered, as they sent it.', 'mankai-crm' ); ?></p>
			<button type="button" class="cp-shell-popup__close" data-cp-qview-close aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
		</div>
		<div class="cp-shell-popup__body" id="cp-fb-qview-modal-body"></div>
		<div class="cp-shell-popup__footer">
			<button type="button" class="crm-btn crm-btn--secondary" data-cp-qview-close><?php esc_html_e( 'Close', 'mankai-crm' ); ?></button>
		</div>
	</div>
</div>
	<?php
}
