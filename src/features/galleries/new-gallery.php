<?php
/**
 * New Gallery on the galleries list: the shared choice dialog (src/shell/choice-dialog.php), the one
 * Documents' New template and a session's Balance due ask with, with two cards.
 *
 *   For a session  A session's gallery is made on the session itself (Create gallery on its Client
 *                  gallery card, mankai_portal_admin_post_session_create_gallery()), so this pane says how
 *                  and links to Sessions.
 *   Standalone     "Who is this gallery for?": the gallery's title and client, the client picked with the
 *                  shared client picker (src/shell/client-picker.php), posted to the galleries page's
 *                  create handler (mankai_portal_maybe_handle_gallery_create_redirect() in renderer.php: nonce,
 *                  then manage_options, then the client checked against the Clients list), which opens the
 *                  new gallery's editor.
 *
 * The dialog keeps the old popup's id (cp-gal-add-modal, the quick-create registry's modal_id) and
 * opens by itself for ?cp_add_gallery=1 links (the dashboard's Quick actions, the New menu).
 * Script: assets/js/gallery-new.js. Styles: popups/gallery-add-modal.css.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the New gallery dialog, hidden until New Gallery opens it, with its scripts.
 *
 * @return void
 */
function mankai_portal_gallery_new_render_dialog() {
	if ( ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	mankai_portal_gallery_new_enqueue_script();

	$spec          = mankai_portal_gallery_new_dialog_spec();
	$spec['attrs'] = mankai_portal_gallery_new_opens_by_itself() ? array( 'data-cp-choice-dialog-autoopen' => '' ) : array();
	mankai_admin_portal_render_choice_dialog( $spec );
}

/**
 * The New gallery dialog as the shared choice dialog draws it (mankai_admin_portal_render_choice_dialog()):
 * the choice of kind, then a pane for each.
 *
 * @return array<string,mixed>
 */
function mankai_portal_gallery_new_dialog_spec() {
	return array(
		'id'    => 'cp-gal-add-modal',
		'label' => __( 'New gallery', 'mankai-crm' ),
		'panes' => array(
			'pick'       => array(
				'title' => __( 'What kind of gallery?', 'mankai-crm' ),
				'lede'  => __( 'Pick one and the next step opens.', 'mankai-crm' ),
				'cards' => array(
					array(
						'title'  => __( 'For a session', 'mankai-crm' ),
						'text'   => __( 'Photos from a session you booked. You make it from the session itself.', 'mankai-crm' ),
						'illust' => 'no-upcoming-sessions',
						'tone'   => 'sand',
						'go'     => 'session',
					),
					array(
						'title'  => __( 'Standalone', 'mankai-crm' ),
						'text'   => __( 'A gallery on its own. Give it a name and choose the client.', 'mankai-crm' ),
						'illust' => 'uploading-photos',
						'tone'   => 'sage',
						'go'     => 'standalone',
					),
				),
			),
			'session'    => array(
				'title'  => __( 'Make it from the session', 'mankai-crm' ),
				'lede'   => __( 'A session’s gallery is made on the session itself, in two steps.', 'mankai-crm' ),
				'body'   => 'mankai_portal_gallery_new_render_session_pane',
				'footer' => 'mankai_portal_gallery_new_render_session_footer',
			),
			'standalone' => array(
				'title'  => __( 'Who is this gallery for?', 'mankai-crm' ),
				'lede'   => __( 'Name the gallery, then choose the client who will see it. You can leave the client blank.', 'mankai-crm' ),
				'pinned' => true,
				'body'   => 'mankai_portal_gallery_new_render_standalone_pane',
				'footer' => 'mankai_portal_gallery_new_render_standalone_footer',
			),
		),
	);
}

/**
 * The words of the two panes' bodies and footers, and where they lead.
 *
 * @return array<string,mixed>
 */
function mankai_portal_gallery_new_words() {
	return array(
		'steps'              => array(
			array( __( 'Open the session', 'mankai-crm' ), __( 'Find it on your Sessions page.', 'mankai-crm' ) ),
			array( __( 'Click Create gallery', 'mankai-crm' ), __( 'It’s on the session’s Client gallery card.', 'mankai-crm' ) ),
		),
		'note'               => __( 'The gallery then links to the session and its client automatically.', 'mankai-crm' ),
		'back'               => __( 'Back', 'mankai-crm' ),
		'sessions'           => __( 'Go to sessions', 'mankai-crm' ),
		'sessions_url'       => mankai_admin_portal_url( 'sessions' ),
		'action'             => mankai_portal_admin_get_gallery_add_form_action_url(),
		'title_label'        => __( 'Gallery title', 'mankai-crm' ),
		'title_placeholder'  => __( 'e.g. Smith family portraits', 'mankai-crm' ),
		'client_label'       => __( 'Client', 'mankai-crm' ),
		'client_placeholder' => __( 'Search clients by name or email…', 'mankai-crm' ),
		'client_search'      => __( 'Search clients by name or email', 'mankai-crm' ),
		'client_list'        => __( 'Clients', 'mankai-crm' ),
		'client_hint'        => __( 'Optional. They see the gallery in their portal once it’s published.', 'mankai-crm' ),
		'unpicked'           => __( 'Pick a client from the list, or clear the field.', 'mankai-crm' ),
		'create'             => __( 'Create gallery', 'mankai-crm' ),
		'creating'           => __( 'Creating…', 'mankai-crm' ),
	);
}

/**
 * For a session: the two steps (open the session, click Create gallery) and what the gallery is linked to.
 *
 * @return void
 */
function mankai_portal_gallery_new_render_session_pane() {
	$words = mankai_portal_gallery_new_words();
	echo '<ol class="cp-gal-new-steps">';
	foreach ( $words['steps'] as $i => $step ) {
		echo '<li class="cp-gal-new-steps__item"><span class="cp-gal-new-steps__num">' . esc_html( (string) ( $i + 1 ) ) . '</span>';
		echo '<span class="cp-gal-new-steps__text"><span class="cp-gal-new-steps__title">' . esc_html( $step[0] ) . '</span>';
		echo '<span class="cp-gal-new-steps__hint">' . esc_html( $step[1] ) . '</span></span></li>';
	}
	echo '</ol>';
	echo '<p class="cp-choice-dialog__note">' . esc_html( $words['note'] ) . '</p>';
}

/**
 * For a session: the footer bar, Back to the choice and on to the Sessions page.
 *
 * @return void
 */
function mankai_portal_gallery_new_render_session_footer() {
	$words = mankai_portal_gallery_new_words();
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the icons are fixed SVG strings.
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-go="pick">' . mankai_admin_portal_choice_dialog_icon( 'chevron-left' ) . '<span>' . esc_html( $words['back'] ) . '</span></button>';
	echo '<a class="crm-btn crm-btn--primary" href="' . esc_url( $words['sessions_url'] ) . '"><span>' . esc_html( $words['sessions'] ) . '</span>' . mankai_admin_portal_choice_dialog_icon( 'chevron-right' ) . '</a>';
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Standalone: the gallery's title and the client, posted to the galleries page's create handler. The form
 * holds the fields; its submit button is in the footer bar (form="cp-gal-new-form").
 *
 * @return void
 */
function mankai_portal_gallery_new_render_standalone_pane() {
	$words = mankai_portal_gallery_new_words();
	echo '<form method="post" action="' . esc_url( $words['action'] ) . '" id="cp-gal-new-form" class="cp-gal-new-form" data-cp-gal-new-form>';
	wp_nonce_field( 'mankai_portal_gallery_create', 'cp_gallery_create_nonce' );
	// The create flag rides in the form, not on the button, so the button can be disabled while it sends.
	echo '<input type="hidden" name="cp_gallery_create" value="1" />';

	echo '<div class="crm-field cp-gal-new-form__title">';
	echo '<label class="crm-field__label" for="cp-gal-new-title">' . esc_html( $words['title_label'] ) . '</label>';
	echo '<input type="text" id="cp-gal-new-title" class="crm-field__input" name="gallery_title" value="" required autocomplete="off" placeholder="' . esc_attr( $words['title_placeholder'] ) . '" />';
	echo '</div>';

	echo '<div class="crm-field cp-gal-new-form__client">';
	echo '<label class="crm-field__label" for="cp-gal-new-client-search">' . esc_html( $words['client_label'] ) . '</label>';
	if ( function_exists( 'mankai_admin_portal_client_picker_html' ) ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_client_picker_html() returns escaped markup.
		echo mankai_admin_portal_client_picker_html(
			array(
				'id'          => 'cp-gal-new-client-search',
				'name'        => 'client_user_id',
				'people'      => mankai_admin_portal_client_picker_clients(),
				'placeholder' => $words['client_placeholder'],
				'label'       => $words['client_search'],
				'list_label'  => $words['client_list'],
			)
		);
	}
	echo '<span class="crm-field__hint">' . esc_html( $words['client_hint'] ) . '</span>';
	// Shown by gallery-new.js when Create gallery is clicked with a name typed but not picked.
	echo '<p class="cp-gal-new-form__error" data-cp-gal-new-unpicked role="alert" hidden>' . esc_html( $words['unpicked'] ) . '</p>';
	echo '</div>';
	echo '</form>';
}

/**
 * Standalone: the footer bar, Back to the choice and Create gallery (the form's submit button).
 *
 * @return void
 */
function mankai_portal_gallery_new_render_standalone_footer() {
	$words = mankai_portal_gallery_new_words();
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the icons are fixed SVG strings.
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-go="pick">' . mankai_admin_portal_choice_dialog_icon( 'chevron-left' ) . '<span>' . esc_html( $words['back'] ) . '</span></button>';
	echo '<button type="submit" form="cp-gal-new-form" class="crm-btn crm-btn--success" data-cp-gal-new-create data-cp-gal-new-busy="' . esc_attr( $words['creating'] ) . '">' . mankai_admin_portal_choice_dialog_icon( 'check' ) . '<span>' . esc_html( $words['create'] ) . '</span></button>';
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Whether the dialog opens by itself: a link asks for it (?cp_add_gallery=1, from the dashboard's
 * Quick actions or the New menu). Not after a failed create: the Standalone form posts to that same
 * link, and the page's error notice has to be seen first.
 *
 * @return bool
 */
function mankai_portal_gallery_new_opens_by_itself() {
	$asked  = ! empty( $_GET['cp_add_gallery'] ) && empty( $_GET['cp_edit_gallery'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only: decides whether the dialog opens, nothing is saved.
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	return $asked && 'POST' !== $method;
}

/**
 * Whether a user can be a standalone gallery's client: a real account on the Clients list, the
 * people the picker offers (mankai_admin_portal_person_picker_clients()). Staff, administrators and
 * unknown IDs never are.
 *
 * @param int $user_id WordPress user ID.
 * @return bool
 */
function mankai_portal_gallery_new_is_client( $user_id ) {
	$user = get_userdata( absint( $user_id ) );
	if ( ! $user instanceof WP_User ) {
		return false;
	}
	if ( ! function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}
	return function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && ! mankai_admin_portal_user_excluded_from_clients_list( $user );
}

/**
 * Queue the dialog's own script (once per page): the Standalone form sends once.
 *
 * @return void
 */
function mankai_portal_gallery_new_enqueue_script() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/gallery-new.js';
	wp_enqueue_script( 'mankai-gallery-new', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
