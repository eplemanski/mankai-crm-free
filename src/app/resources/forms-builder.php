<?php
/**
 * Resource `forms-builder`: the form builder (route `forms`, `cp_edit_form`; src/features/forms/form-builder-page.php)
 * for the browser-drawn page.
 *
 * `page` answers what the PHP page prints for the builder, from the same functions: the form and the data the builder's
 * script reads (mankai_fb_builder_script_data(), the object the page prints as window.MANKAI_FB_CONFIG), the command bar's
 * words and the piece an add-on puts under the Steps list (server-made, refused like any
 * server-made pane that would hold code). `save` stores a form through mankai_fb_save_builder_form(), the function the
 * builder's admin-ajax handler calls, after the version check: a tab left open over another tab's save is refused with
 * `conflict`. `strings` is the frame's words.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/forms/form-builder-page.php' );

/**
 * Permission for every operation here: whoever may open the page and save from it (the page's and the save handler's
 * own check, manage_options).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_forms_builder_may_use( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The page: the form, the builder's data, the command bar's words and the paid steps piece.
 *
 * @param array<string,mixed> $args `cp_edit_form`: a session type's key, or an intake or contact form's post ID.
 * @return array<string,mixed> mankai_app_ok( … ), `not_found`, or `server` when the add-on piece cannot be hosted.
 */
function mankai_app_forms_builder_op_page( array $args ) {
	$key = (string) ( $args['cp_edit_form'] ?? '' );
	if ( '' === $key ) {
		return mankai_app_fail( 'not_found' );
	}
	$target = mankai_fb_builder_target( $key );
	if ( isset( $target['error'] ) ) {
		return mankai_app_fail( 'not_found', $target['error'] );
	}
	$form    = $target['form'];
	$context = $target['context'];
	// The steps list's piece an add-on prints (the Add Step button); server-made, with no script of its own.
	$steps = mankai_app_pane_html(
		static function () {
			do_action( 'mankai_fb_builder_steps_panel' );
		}
	);
	// The builder inserts this markup as it is: a piece that names a script of its own is not hosted here.
	if ( null === $steps || ! empty( $steps['scripts'] ) ) {
		return mankai_app_fail( 'server' );
	}
	return mankai_app_ok(
		array(
			'key'       => $key,
			'title'     => (string) $context['page_title'],
			'bar'       => mankai_fb_builder_bar_facts( (string) $context['back_url'], isset( $form['title'] ) ? (string) $form['title'] : '' ),
			'config'    => mankai_fb_builder_script_data( $form, $context ),
			'steps_ext' => (string) $steps['html'],
		),
		array( 'version' => mankai_fb_builder_form_version( (int) $context['form_post_id'], (string) $context['session_type_key'] ) )
	);
}

/**
 * Save the form the builder holds.
 *
 * @param array<string,mixed> $args `form_data` (the form as JSON), `form_post_id`, `session_type_key`, `version` (the
 *                                  stored form's version the tab was opened from; not needed to create a developer-mode
 *                                  form, which has no stored form yet).
 * @return array<string,mixed> mankai_app_ok( { message, post_id, version } ), `invalid`, `not_found`, `conflict`.
 */
function mankai_app_forms_builder_op_save( array $args ) {
	$form = mankai_fb_sanitize_form_data( json_decode( (string) ( $args['form_data'] ?? '' ), true ) ); // Every string cleaned as it is decoded (the same cleaning the save applies).
	if ( ! is_array( $form ) || empty( $form['form_id'] ) ) {
		return mankai_app_fail( 'invalid', __( 'Invalid form data.', 'mankai-crm' ), array( 'form_data' => __( 'Invalid form data.', 'mankai-crm' ) ) );
	}
	$post_id = absint( $args['form_post_id'] ?? 0 );
	$key     = sanitize_key( (string) ( $args['session_type_key'] ?? '' ) );
	$creates = ! $post_id && 'developer' === sanitize_key( $form['mode'] ?? 'photographer' );
	if ( ! $creates && '' === (string) ( $args['version'] ?? '' ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$lock = 'fb_save_' . ( $post_id ? 'p' . $post_id : 't' . $key );
	if ( ! $creates && ! mankai_portal_lock_acquire( $lock, 30 ) ) {
		return mankai_app_fail( 'in_progress' );
	}
	try {
		$current = mankai_fb_builder_form_version( $post_id, $key );
		if ( ! $creates && $current !== (string) $args['version'] ) {
			return mankai_app_fail( 'conflict', __( 'This form was saved from another tab or window. Reload to see its latest version, then make your changes again.', 'mankai-crm' ), array(), array( 'current' => array( 'version' => $current ) ) );
		}
		$result = mankai_fb_save_builder_form( $form, $post_id, $key );
		if ( is_wp_error( $result ) ) {
			return mankai_app_forms_builder_refusal( $result );
		}
		$version = mankai_fb_builder_form_version( (int) ( $result['post_id'] ?? $post_id ), $key );
		return mankai_app_ok( $result + array( 'version' => $version ), array( 'version' => $version ) );
	} finally {
		if ( ! $creates ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * A save the form's own rules refused, in the app's words: the message the old handler sends, as the answer's message.
 *
 * @param \WP_Error $error What mankai_fb_save_builder_form() returned.
 * @return array<string,mixed>
 */
function mankai_app_forms_builder_refusal( $error ) {
	$message = $error->get_error_message();
	if ( 'not_found' === $error->get_error_code() ) {
		return mankai_app_fail( 'not_found', $message );
	}
	return mankai_app_fail( 'invalid', $message, array( 'form_data' => $message ) );
}

/**
 * The frame's words.
 *
 * @param array<string,mixed> $args Unused.
 * @return array<string,mixed> mankai_app_ok( words ).
 */
function mankai_app_forms_builder_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'close'              => __( 'Close', 'mankai-crm' ),
			// The shell's default bar on the page for a form that is not there (mankai_admin_portal_render_default_unified_chrome()).
			'bar_title'          => function_exists( 'mankai_admin_portal_get_route_title' ) ? (string) mankai_admin_portal_get_route_title( 'forms' ) : __( 'Forms', 'mankai-crm' ),
			'save'               => __( 'Save form', 'mankai-crm' ),
			'builder_toolbar'    => __( 'Form builder toolbar', 'mankai-crm' ),
			'palette_toggle'     => __( 'Field palette', 'mankai-crm' ),
			'tab_fields'         => __( 'Fields', 'mankai-crm' ),
			'tab_steps'          => __( 'Steps', 'mankai-crm' ),
			'tab_settings'       => __( 'Settings', 'mankai-crm' ),
			'search_label'       => __( 'Search fields', 'mankai-crm' ),
			'search_placeholder' => __( 'Search fields…', 'mankai-crm' ),
			'canvas_empty'       => __( 'Drag fields from the left panel or click to add them here.', 'mankai-crm' ),
			'inspector_title'    => __( 'Field Settings', 'mankai-crm' ),
			'inspector_close'    => __( 'Close inspector', 'mankai-crm' ),
			'load_failed'        => __( 'The form builder could not be loaded.', 'mankai-crm' ),
			'conflict_title'     => __( 'Not saved', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'forms-builder' ) )
	);
}
