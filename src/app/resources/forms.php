<?php
/**
 * Resource `forms`: the Forms hub (route `forms`, src/features/forms/forms-hub.php) as data.
 *
 * `list` sends one card per session type questionnaire (active ones first, then the contact form, then the inactive
 * types the page folds away), each from the same facts the PHP card is printed from (mankai_fb_hub_session_card_facts()
 * and mankai_fb_hub_form_card_facts()); every word on a card comes from here. The hub has no write: its cards link to
 * the builder (an ordinary page load) and copy a link or shortcode in the browser. Its search filters the cards in the
 * browser by the `search` text each card carries, as the page's own script does.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_portal_lazy_require( 'features/forms/forms-hub.php' );

/**
 * Permission for every operation here: whoever may open the page.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_forms_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * What a card says of its fields and steps ("10 fields", "1 step").
 *
 * @param int $fields Fields.
 * @param int $steps  Steps, or -1 for a card that does not count them.
 * @return string[]
 */
function mankai_app_forms_stats( $fields, $steps ) {
	/* translators: %d: number of fields in a form */
	$out = array( sprintf( _n( '%d field', '%d fields', $fields, 'mankai-crm' ), $fields ) );
	if ( $steps >= 0 ) {
		/* translators: %d: number of steps in a form */
		$out[] = sprintf( _n( '%d step', '%d steps', $steps, 'mankai-crm' ), $steps );
	}
	return $out;
}

/**
 * One session type's card.
 *
 * @param array<string,mixed> $st A session type from the portal foundation settings.
 * @return array<string,mixed>
 */
function mankai_app_shape_forms_session_card( array $st ) {
	$facts = mankai_fb_hub_session_card_facts( $st );
	$copy  = null;
	if ( '' !== $facts['booking_url'] ) {
		$copy = array(
			'kind'  => 'link',
			'value' => $facts['booking_url'],
			'text'  => __( 'Copy link', 'mankai-crm' ),
			'title' => __( 'Click to copy booking link', 'mankai-crm' ),
			'aria'  => '',
		);
	}
	return array(
		'id'         => 'type-' . $facts['key'],
		'kind'       => 'session',
		'title'      => $facts['label'],
		'type_label' => __( 'Booking questionnaire', 'mankai-crm' ),
		// The attribute's value as the browser reads it from the page: esc_attr() leaves the entity esc_html() made
		// in the facts, so the page's data-fb-search holds the decoded words, and the screen sets those.
		'search'     => html_entity_decode( (string) $facts['search'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'active'     => $facts['active'],
		'photo'      => mankai_app_url( $facts['photo'] ),
		'badge'      => $facts['has_form']
			? array(
				'tone' => 'ready',
				'text' => __( 'Ready', 'mankai-crm' ),
			)
			: array(
				'tone' => 'draft',
				'text' => __( 'No form', 'mankai-crm' ),
			),
		'stats'      => $facts['has_form'] ? mankai_app_forms_stats( $facts['fields'], $facts['steps'] ) : array(),
		'hint'       => $facts['has_form'] ? '' : __( 'No questions configured yet. Click below to create the form.', 'mankai-crm' ),
		'edit'       => array(
			'text' => $facts['has_form'] ? __( 'Edit form', 'mankai-crm' ) : __( 'Build form', 'mankai-crm' ),
			'url'  => mankai_app_url( $facts['edit_url'] ),
		),
		'copy'       => $copy,
	);
}

/**
 * The contact form's card (the only form card the hub prints besides the session types').
 *
 * @param array<string,mixed> $form The contact form.
 * @return array<string,mixed>
 */
function mankai_app_shape_forms_contact_card( array $form ) {
	$facts = mankai_fb_hub_form_card_facts( $form );
	return array(
		'id'         => 'contact',
		'kind'       => 'contact',
		'title'      => __( 'Contact Form', 'mankai-crm' ),
		'type_label' => __( 'Contact form', 'mankai-crm' ),
		'search'     => $facts['search'],
		'active'     => true,
		'photo'      => '',
		'badge'      => array(
			'tone' => 'system',
			'text' => __( 'System', 'mankai-crm' ),
		),
		'stats'      => mankai_app_forms_stats( $facts['fields'], -1 ),
		'hint'       => __( 'Embedded on your site. Submissions create a lead and start a conversation.', 'mankai-crm' ),
		'edit'       => array(
			'text' => __( 'Customize fields', 'mankai-crm' ),
			'url'  => mankai_app_url( $facts['edit_url'] ),
		),
		'copy'       => array(
			'kind'  => 'shortcode',
			'value' => '[mankai_crm_contact_form]',
			'text'  => '[mankai_crm_contact_form]',
			'title' => __( 'Click to copy shortcode', 'mankai-crm' ),
			/* translators: %s: the shortcode */
			'aria'  => sprintf( __( 'Copy shortcode %s', 'mankai-crm' ), '[mankai_crm_contact_form]' ),
		),
	);
}

/**
 * `list`: the cards in the order the page prints them, and what it prints around them.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_forms_op_list( array $args ) {
	unset( $args );
	$types = mankai_fb_hub_session_types();
	$cards = array();
	$meta  = array(
		'may'      => array(),
		'empty'    => null,
		'inactive' => 0,
	);
	if ( empty( $types ) ) {
		$meta['empty'] = array( 'url' => mankai_app_url( mankai_admin_portal_url( 'session-types' ) ) );
	} else {
		$split = mankai_fb_hub_split_types( $types );
		foreach ( $split['active'] as $st ) {
			$cards[] = mankai_app_shape_forms_session_card( $st );
		}
		$contact = function_exists( 'mankai_fb_get_contact_form' ) ? mankai_fb_get_contact_form( 'photographer' ) : null;
		if ( $contact ) {
			$cards[] = mankai_app_shape_forms_contact_card( $contact );
		}
		foreach ( $split['inactive'] as $st ) {
			$card             = mankai_app_shape_forms_session_card( $st );
			$card['group']    = 'inactive';
			$cards[]          = $card;
			$meta['inactive'] = (int) $meta['inactive'] + 1;
		}
	}
	$meta['inactive'] = array(
		'raw'  => (int) $meta['inactive'],
		'text' => (string) number_format_i18n( (int) $meta['inactive'] ),
	);
	$meta['version']  = mankai_app_version_of( array( $cards, $meta ) );
	return mankai_app_ok( $cards, $meta );
}

/**
 * `strings`: the words the page prints that are not on a card.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_forms_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'              => __( 'Forms', 'mankai-crm' ),
			'description'        => __( 'Each session type gets its own booking questionnaire. Open one below to build or edit its form.', 'mankai-crm' ),
			'search'             => __( 'Search', 'mankai-crm' ),
			'search_label'       => __( 'Search forms', 'mankai-crm' ),
			'search_placeholder' => __( 'Search forms…', 'mankai-crm' ),
			'copied'             => __( 'Copied!', 'mankai-crm' ),
			'inactive'           => __( 'Inactive', 'mankai-crm' ),
			'inactive_group'     => __( 'Inactive session types', 'mankai-crm' ),
			'no_match_title'     => __( 'No forms match your search', 'mankai-crm' ),
			'no_match_text'      => __( 'Try a different search, or clear it to see every form.', 'mankai-crm' ),
			'clear_search'       => __( 'Clear search', 'mankai-crm' ),
			'empty_title'        => __( 'No session types yet', 'mankai-crm' ),
			'empty_text'         => __( 'Create session types first, then come back here to build their booking forms.', 'mankai-crm' ),
			'empty_cta'          => __( 'Go to Session Types', 'mankai-crm' ),
			'load_failed'        => __( 'The forms could not be loaded.', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'forms' ) )
	);
}
