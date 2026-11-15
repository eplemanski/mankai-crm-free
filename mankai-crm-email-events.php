<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/src/features/email-events/definitions-conversations-and-leads.php';
require_once __DIR__ . '/src/features/email-events/definitions-money.php';
require_once __DIR__ . '/src/features/email-events/definitions-sessions.php';
require_once __DIR__ . '/src/features/email-events/definitions-custom.php';
require_once __DIR__ . '/src/features/email-events/sender.php';
require_once __DIR__ . '/src/features/email-events/live-recipient.php';
require_once __DIR__ . '/src/features/email-events/reminder-optout-exempt.php';
require_once __DIR__ . '/src/features/email-events/optout.php';
require_once __DIR__ . '/src/features/email-events/always-sent.php';
require_once __DIR__ . '/src/features/email-events/merge-tags.php';
require_once __DIR__ . '/src/features/email-events/definitions-wordpress.php';
require_once __DIR__ . '/src/features/email-events/sanitize-posted-config.php';
require_once __DIR__ . '/src/features/email-events/send-event-steps.php';
require_once __DIR__ . '/src/features/email-events/live-merge-data.php';
require_once __DIR__ . '/src/features/email-events/build-html-parts.php';
require_once __DIR__ . '/src/features/email-events/preview-fields.php';
require_once __DIR__ . '/src/features/email-events/legacy-screen-accordion.php';
require_once __DIR__ . '/src/features/email-events/legacy-screen.php';

if ( ! defined( 'MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS' ) ) {
	define( 'MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS', 'mankai_portal_wp_email_events_config' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ) {
	define( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS', 'mankai_portal_email_events_config' );
}
if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
	define( 'MANKAI_PORTAL_PAYMENT_CPT', 'mankai_crm_payment' );
}

if ( ! function_exists( 'mankai_portal_email_style_tokens' ) ) {
	$mankai_portal_email_palettes_file = __DIR__ . '/src/features/email-customizer/palettes.php';
	if ( is_readable( $mankai_portal_email_palettes_file ) ) {
		require_once $mankai_portal_email_palettes_file;
	}
}
if ( ! function_exists( 'mankai_portal_email_resolve_hero_image' ) ) {
	$mankai_portal_email_style_hero = __DIR__ . '/src/features/email-customizer/style-hero.php';
	if ( is_readable( $mankai_portal_email_style_hero ) ) {
		require_once $mankai_portal_email_style_hero;
	}
}
if ( ! function_exists( 'mankai_portal_email_sanitize_prose_html' ) ) {
	$mankai_portal_email_style_prose = __DIR__ . '/src/features/email-customizer/style-prose.php';
	if ( is_readable( $mankai_portal_email_style_prose ) ) {
		require_once $mankai_portal_email_style_prose;
	}
}

// ============================================================================
// Email Events: System-Native Email Templates + Sender + Triggers
// ============================================================================

function mankai_portal_email_events_get_admin_scope( $raw_scope = '' ) {
	$scope = sanitize_key( (string) $raw_scope );
	if ( ! in_array( $scope, array( 'ledger', 'wordpress' ), true ) ) {
		$scope = 'ledger';
	}
	return $scope;
}

/**
 * Every merge tag a studio email may use.
 *
 * The lists are in src/features/email-events/merge-tags.php. A filter has the last word.
 *
 * @return string[] Merge tag keys, without braces.
 */
function mankai_portal_email_events_get_all_merge_tags() {
	$tags = array_merge(
		mankai_portal_email_events_merge_tags_account_and_billing(),
		mankai_portal_email_events_merge_tags_booking_and_quote(),
		mankai_portal_email_events_merge_tags_appointment_and_print(),
		mankai_portal_email_events_merge_tags_questionnaire_and_conversation()
	);
	// Account links the client-import notice sends (clients-import.php): without them its test send went to http://set_password_url.
	return apply_filters( 'mankai_portal_email_events_all_merge_tags', array_merge( $tags, array( 'set_password_url', 'reset_url', 'login_url', 'user_login', 'user_email' ) ) );
}

/**
 * Settings description for a merge tag.
 *
 * EMV-02: {{session_name}} / {{session_url}} are the names the stock templates
 * use. {{project_name}} / {{project_url}} are retained aliases for templates a
 * studio customised before Projects was removed; they resolve identically.
 *
 * @param string $tag Tag key without braces.
 * @return string Empty when no extra description is needed.
 */
function mankai_portal_email_events_merge_tag_description( $tag ) {
	$tag   = sanitize_key( (string) $tag );
	$notes = array(
		'session_name'   => __( 'Title of the session, invoice or record this email is about', 'mankai-crm' ),
		'session_url'    => __( 'Link to that record in the client portal', 'mankai-crm' ),
		'invoice_number' => __( 'Invoice number, the same one printed on the invoice and its PDF', 'mankai-crm' ),
		'invoice_url'    => __( 'Link to that invoice in the client portal, where they can pay it', 'mankai-crm' ),
		'project_name'   => __( 'Older name for {{session_name}} - still works', 'mankai-crm' ),
		'project_url'    => __( 'Older name for {{session_url}} - still works', 'mankai-crm' ),
	);
	return isset( $notes[ $tag ] ) ? $notes[ $tag ] : '';
}

// ─── Helpers ──────────────────────────────────────────────────────────────

/**
 * Encode a structured data_rows array to JSON for storage.
 * Each row: [ 'label' => string, 'value' => string ]
 */
function mankai_portal_ee_rows( $rows ) {
	return wp_json_encode( $rows );
}

/**
 * The studio's lifecycle email events, keyed by event key.
 *
 * The built-in events come from the group functions in src/features/email-events/,
 * joined in the catalog's long-standing order (the order every screen lists them
 * in), so a kind of email can come up in more than one group. Events without a
 * recipient note of their own get the default one, the studio's custom events
 * follow the built-in ones, and the mankai_portal_email_events_definitions filter has
 * the last word.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_email_events_get_event_definitions() {
	$defs = array_merge(
		mankai_portal_email_events_conversation_definitions(),
		mankai_portal_email_events_invoice_payment_definitions(),
		mankai_portal_email_events_document_definitions(),
		mankai_portal_email_events_booking_confirmation_definitions(),
		mankai_portal_email_events_booking_change_definitions(),
		mankai_portal_email_events_gallery_delivery_definitions(),
		mankai_portal_email_events_print_order_definitions(),
		mankai_portal_email_events_gift_card_definitions(),
		mankai_portal_email_events_quote_definitions(),
		mankai_portal_email_events_lead_definitions(),
		mankai_portal_email_events_payment_receipt_definitions(),
		mankai_portal_email_events_session_definitions(),
		mankai_portal_email_events_quote_follow_up_definitions(),
		mankai_portal_email_events_document_reminder_definitions(),
		mankai_portal_email_events_gallery_follow_up_definitions(),
		mankai_portal_email_events_questionnaire_definitions(),
		mankai_portal_email_events_inquiry_reply_definitions()
	);

	foreach ( $defs as $event_key => $def ) {
		if ( ! isset( $def['to_note'] ) ) {
			$defs[ $event_key ]['to_note'] = 'Live sends go to the client email on the associated session. Test sends go to the configured Admin Test Email.';
		}
	}

	$defs = mankai_portal_email_events_add_custom_definitions( $defs );

	return apply_filters( 'mankai_portal_email_events_definitions', $defs );
}


function mankai_portal_wp_email_events_get_event_definitions() {
	$defs = array_merge( mankai_portal_wp_email_events_account_definitions(), mankai_portal_wp_email_events_account_notice_definitions() );

	foreach ( $defs as $event_key => $def ) {
		$defs[ $event_key ]['to_note'] = 'WordPress controls the live recipient for this email. Test sends always go to the Admin Test Email.';
	}

	return apply_filters( 'mankai_portal_wp_email_events_definitions', $defs );
}

function mankai_portal_wp_email_events_get_default_option() {
	$defs   = mankai_portal_wp_email_events_get_event_definitions();
	$events = array();

	foreach ( $defs as $event_key => $def ) {
		$events[ $event_key ] = array(
			'enabled'      => 0,
			'subject'      => (string) ( $def['subject_default'] ?? '' ),
			'content_type' => 'text/html',
			'greeting'     => (string) ( $def['greeting_default'] ?? '' ),
			'body_text'    => (string) ( $def['body_default'] ?? '' ),
			'data_rows'    => (string) ( $def['data_rows_default'] ?? '' ),
			'next_steps'   => (string) ( $def['next_steps_default'] ?? '' ),
			'cta_label'    => (string) ( $def['cta_label_default'] ?? '' ),
			'cta_url'      => (string) ( $def['cta_url_default'] ?? '' ),
			'closing_text' => (string) ( $def['closing_default'] ?? '' ),
		);
	}

	return array(
		'events' => $events,
	);
}

function mankai_portal_wp_email_events_get_config() {
	$defaults = mankai_portal_wp_email_events_get_default_option();
	$saved    = get_option( MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS, array() );
	$config   = $defaults;

	if ( is_array( $saved ) && isset( $saved['events'] ) && is_array( $saved['events'] ) ) {
		foreach ( $defaults['events'] as $event_key => $default_event ) {
			if ( ! isset( $saved['events'][ $event_key ] ) || ! is_array( $saved['events'][ $event_key ] ) ) {
				continue;
			}

			foreach ( array_keys( $default_event ) as $event_field ) {
				if ( array_key_exists( $event_field, $saved['events'][ $event_key ] ) ) {
					$config['events'][ $event_key ][ $event_field ] = $saved['events'][ $event_key ][ $event_field ];
				}
			}
		}
	}

	$defs = mankai_portal_wp_email_events_get_event_definitions();
	foreach ( $defs as $event_key => $def ) {
		$config['events'][ $event_key ]['enabled']      = ! empty( $config['events'][ $event_key ]['enabled'] ) ? 1 : 0;
		$config['events'][ $event_key ]['subject']      = sanitize_text_field( (string) $config['events'][ $event_key ]['subject'] );
		$config['events'][ $event_key ]['content_type'] = 'text/html';
		$config['events'][ $event_key ]['greeting']     = wp_kses_post( (string) ( $config['events'][ $event_key ]['greeting'] ?? '' ) );
		$config['events'][ $event_key ]['body_text']    = wp_kses_post( (string) ( $config['events'][ $event_key ]['body_text'] ?? '' ) );
		$config['events'][ $event_key ]['data_rows']    = (string) ( $config['events'][ $event_key ]['data_rows'] ?? '' );
		$config['events'][ $event_key ]['next_steps']   = sanitize_textarea_field( (string) ( $config['events'][ $event_key ]['next_steps'] ?? '' ) );
		$config['events'][ $event_key ]['cta_label']    = sanitize_text_field( (string) ( $config['events'][ $event_key ]['cta_label'] ?? '' ) );
		$config['events'][ $event_key ]['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $config['events'][ $event_key ]['cta_url'] ?? '' ) );
		$config['events'][ $event_key ]['closing_text'] = wp_kses_post( (string) ( $config['events'][ $event_key ]['closing_text'] ?? '' ) );
	}

	return $config;
}

function mankai_portal_wp_email_events_get_event_config( $event_key, $config = array() ) {
	$event_key = sanitize_key( (string) $event_key );
	$defs      = mankai_portal_wp_email_events_get_event_definitions();
	if ( ! isset( $defs[ $event_key ] ) ) {
		return array();
	}

	if ( ! is_array( $config ) || empty( $config ) ) {
		$config = mankai_portal_wp_email_events_get_config();
	}

	$defaults = mankai_portal_wp_email_events_get_default_option();
	$out      = $defaults['events'][ $event_key ];

	if ( isset( $config['events'][ $event_key ] ) && is_array( $config['events'][ $event_key ] ) ) {
		$out = array_merge( $out, $config['events'][ $event_key ] );
	}

	$out['enabled']      = ! empty( $out['enabled'] ) ? 1 : 0;
	$out['subject']      = sanitize_text_field( (string) $out['subject'] );
	$out['content_type'] = 'text/html';
	$out['greeting']     = wp_kses_post( (string) ( $out['greeting'] ?? '' ) );
	$out['body_text']    = wp_kses_post( (string) ( $out['body_text'] ?? '' ) );
	$out['data_rows']    = (string) ( $out['data_rows'] ?? '' );
	$out['next_steps']   = sanitize_textarea_field( (string) ( $out['next_steps'] ?? '' ) );
	$out['cta_label']    = sanitize_text_field( (string) ( $out['cta_label'] ?? '' ) );
	$out['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $out['cta_url'] ?? '' ) );
	$out['closing_text'] = wp_kses_post( (string) ( $out['closing_text'] ?? '' ) );

	return $out;
}

function mankai_portal_wp_email_events_sanitize_posted_config( $posted ) {
	$posted   = is_array( $posted ) ? $posted : array();
	$defaults = mankai_portal_wp_email_events_get_default_option();
	$defs     = mankai_portal_wp_email_events_get_event_definitions();
	$config   = $defaults;
	$events   = isset( $posted['events'] ) && is_array( $posted['events'] ) ? $posted['events'] : array();

	$existing      = get_option( MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS, array() );
	$existing_evts = ( is_array( $existing ) && isset( $existing['events'] ) && is_array( $existing['events'] ) ) ? $existing['events'] : array();

	foreach ( $defs as $event_key => $def ) {
		$row = isset( $events[ $event_key ] ) && is_array( $events[ $event_key ] ) ? $events[ $event_key ] : array();
		$d   = $defaults['events'][ $event_key ];
		$ex  = ( isset( $existing_evts[ $event_key ] ) && is_array( $existing_evts[ $event_key ] ) ) ? $existing_evts[ $event_key ] : $d;

		$config['events'][ $event_key ]['enabled']      = ! empty( $row['enabled'] ) ? 1 : 0;
		$config['events'][ $event_key ]['content_type'] = 'text/html';

		$src = mankai_portal_email_events_posted_event_source( $ex, $row, 'wordpress' );

		$config['events'][ $event_key ]['subject']      = sanitize_text_field( (string) ( $src['subject'] ?? $d['subject'] ) );
		$config['events'][ $event_key ]['greeting']     = mankai_portal_email_events_sanitize_template_html( (string) ( $src['greeting'] ?? $d['greeting'] ) );
		$config['events'][ $event_key ]['body_text']    = mankai_portal_email_events_sanitize_template_html( (string) ( $src['body_text'] ?? $d['body_text'] ) );
		$config['events'][ $event_key ]['data_rows']    = mankai_portal_ee_sanitize_data_rows( (string) ( $src['data_rows'] ?? $d['data_rows'] ) );
		$config['events'][ $event_key ]['next_steps']   = sanitize_textarea_field( (string) ( $src['next_steps'] ?? $d['next_steps'] ) );
		$config['events'][ $event_key ]['cta_label']    = sanitize_text_field( (string) ( $src['cta_label'] ?? $d['cta_label'] ) );
		$config['events'][ $event_key ]['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $src['cta_url'] ?? $d['cta_url'] ) );
		$config['events'][ $event_key ]['closing_text'] = mankai_portal_email_events_sanitize_template_html( (string) ( $src['closing_text'] ?? $d['closing_text'] ) );
	}

	return $config;
}

add_action( 'admin_init', 'mankai_portal_wp_email_events_ensure_defaults', 25 );
function mankai_portal_wp_email_events_ensure_defaults() {
	if ( false === get_option( MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS, false ) ) {
		add_option( MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS, mankai_portal_wp_email_events_get_default_option(), '', false );
	}
}

function mankai_portal_wp_email_events_get_all_merge_tags() {
	return array(
		'site_name',
		'site_url',
		'admin_email',
		'user_login',
		'user_email',
		'user_display_name',
		'user_registered',
		'login_url',
		'lost_password_url',
		'set_password_url',
		'reset_url',
		'previous_email',
		'new_email',
		'support_email',
	);
}

function mankai_portal_wp_email_events_get_support_email() {
	$ledger_cfg = mankai_portal_email_events_get_config();
	$email      = sanitize_email( (string) ( $ledger_cfg['global']['default_reply_to'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		$email = sanitize_email( (string) ( $ledger_cfg['global']['default_from_email'] ?? '' ) );
	}
	if ( ! is_email( $email ) ) {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	}
	return $email;
}

function mankai_portal_wp_email_events_get_test_merge_data() {
	$site_url = home_url( '/' );
	return array(
		'site_name'         => function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ),
		'site_url'          => esc_url_raw( (string) $site_url ),
		'admin_email'       => sanitize_email( (string) get_option( 'admin_email', '' ) ),
		'user_login'        => 'johndoe',
		'user_email'        => 'john.doe@example.com',
		'user_display_name' => 'John Doe',
		'user_registered'   => date_i18n( 'F j, Y', current_time( 'timestamp' ) ),
		'login_url'         => esc_url_raw( wp_login_url() ),
		'lost_password_url' => esc_url_raw( wp_lostpassword_url() ),
		'set_password_url'  => esc_url_raw( home_url( '/wp-login.php?action=rp&key=testkey&login=johndoe' ) ),
		'reset_url'         => esc_url_raw( home_url( '/wp-login.php?action=rp&key=testkey&login=johndoe' ) ),
		'previous_email'    => 'old.client@example.com',
		'new_email'         => 'new.client@example.com',
		'support_email'     => mankai_portal_wp_email_events_get_support_email(),
	);
}

function mankai_portal_wp_email_events_prepare_merge_data( $event_key, $context = array(), $is_test = false ) {
	$context         = is_array( $context ) ? $context : array();
	$all_tags        = mankai_portal_wp_email_events_get_all_merge_tags();
	$support_email   = mankai_portal_wp_email_events_get_support_email();
	$site_url        = home_url( '/' );
	$user_registered = '';

	if ( ! empty( $context['user_registered'] ) ) {
		$user_registered = mankai_portal_email_events_normalize_date_label( $context['user_registered'] );
	}

	$base = array(
		'site_name'         => function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ),
		'site_url'          => esc_url_raw( (string) $site_url ),
		'admin_email'       => sanitize_email( (string) get_option( 'admin_email', '' ) ),
		'user_login'        => sanitize_text_field( (string) ( $context['user_login'] ?? '' ) ),
		'user_email'        => sanitize_email( (string) ( $context['user_email'] ?? '' ) ),
		'user_display_name' => sanitize_text_field( (string) ( $context['user_display_name'] ?? '' ) ),
		'user_registered'   => sanitize_text_field( (string) $user_registered ),
		'login_url'         => esc_url_raw( (string) ( $context['login_url'] ?? wp_login_url() ) ),
		'lost_password_url' => esc_url_raw( (string) ( $context['lost_password_url'] ?? wp_lostpassword_url() ) ),
		'set_password_url'  => esc_url_raw( (string) ( $context['set_password_url'] ?? '' ) ),
		'reset_url'         => esc_url_raw( (string) ( $context['reset_url'] ?? '' ) ),
		'previous_email'    => sanitize_email( (string) ( $context['previous_email'] ?? '' ) ),
		'new_email'         => sanitize_email( (string) ( $context['new_email'] ?? '' ) ),
		'support_email'     => $support_email,
	);

	if ( '' === $base['set_password_url'] && '' !== $base['reset_url'] ) {
		$base['set_password_url'] = $base['reset_url'];
	}
	if ( '' === $base['reset_url'] && '' !== $base['set_password_url'] ) {
		$base['reset_url'] = $base['set_password_url'];
	}

	if ( $is_test ) {
		$base = array_merge( $base, mankai_portal_wp_email_events_get_test_merge_data() );
	}

	$out = array();
	foreach ( $all_tags as $tag ) {
		$out[ $tag ] = isset( $base[ $tag ] ) ? (string) $base[ $tag ] : '';
	}

	return apply_filters( 'mankai_portal_wp_email_events_merge_data', $out, $event_key, $context, $is_test );
}

function mankai_portal_wp_email_events_extract_first_url( $text ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return '';
	}
	if ( preg_match( '#https?://[^\s"\'\<\>]+#i', $text, $m ) ) {
		return esc_url_raw( (string) $m[0] );
	}
	return '';
}

function mankai_portal_wp_email_events_prepare_compiled_template( $event_key, $context = array(), $is_test = false ) {
	$event_key = sanitize_key( (string) $event_key );
	$defs      = mankai_portal_wp_email_events_get_event_definitions();
	if ( ! isset( $defs[ $event_key ] ) ) {
		return array(
			'ok'      => false,
			'message' => 'Unknown WordPress email event key.',
		);
	}

	$config    = mankai_portal_wp_email_events_get_config();
	$event_cfg = mankai_portal_wp_email_events_get_event_config( $event_key, $config );
	if ( ! $is_test && empty( $event_cfg['enabled'] ) ) {
		return array(
			'ok'      => false,
			'skipped' => true,
			'message' => 'Event is disabled.',
		);
	}

	$subject_template = trim( (string) ( $event_cfg['subject'] ?? '' ) );
	if ( '' === $subject_template ) {
		return array(
			'ok'      => false,
			'message' => 'Event subject/body is empty.',
		);
	}

	$merge_data = mankai_portal_wp_email_events_prepare_merge_data( $event_key, $context, $is_test );
	$subject    = mankai_portal_email_events_replace_merge_tags( $subject_template, $merge_data );

	// Build HTML body using assembler.
	//
	// [ELB-A] The event key is passed so the layout renderer can recognise
	// this as one of the five wp_* account and security templates and hold it
	// to the shipped default layout (SCHEMA.md "Never touch"). It is inert for
	// everything else in the assembler: no wp_* key is hero-eligible
	// (mankai_portal_email_hero_eligible_events()), and the slot attributes key off
	// `editor_preview`, not the event.
	$global_cfg = mankai_portal_email_events_get_config();
	$body       = mankai_portal_email_build_html( $event_cfg, (array) ( $global_cfg['global'] ?? array() ), $merge_data, array( 'event_key' => $event_key ) );

	if ( '' === trim( $body ) ) {
		return array(
			'ok'      => false,
			'message' => 'Event subject/body is empty.',
		);
	}

	return array(
		'ok'        => true,
		'event_key' => $event_key,
		'subject'   => $subject,
		'body'      => $body,
		'merge'     => $merge_data,
		'config'    => $event_cfg,
	);
}

function mankai_portal_wp_email_events_normalize_headers( $headers ) {
	if ( is_array( $headers ) ) {
		return array_values( array_filter( array_map( 'trim', $headers ) ) );
	}

	$headers = trim( (string) $headers );
	if ( '' === $headers ) {
		return array();
	}

	$split = preg_split( '/\r\n|\r|\n/', $headers );
	return array_values( array_filter( array_map( 'trim', (array) $split ) ) );
}

function mankai_portal_wp_email_events_merge_headers( $existing, $extra ) {
	$current = mankai_portal_wp_email_events_normalize_headers( $existing );
	$extra   = mankai_portal_wp_email_events_normalize_headers( $extra );

	$map = array();
	foreach ( $current as $line ) {
		$name = strtolower( trim( strtok( $line, ':' ) ) );
		if ( '' !== $name ) {
			$map[ $name ] = $line;
		}
	}

	foreach ( $extra as $line ) {
		$name = strtolower( trim( strtok( $line, ':' ) ) );
		if ( '' !== $name ) {
			$map[ $name ] = $line;
		} else {
			$current[] = $line;
		}
	}

	$merged = array_values( $map );
	if ( ! empty( $current ) ) {
		foreach ( $current as $line ) {
			$name = strtolower( trim( strtok( $line, ':' ) ) );
			if ( '' === $name ) {
				$merged[] = $line;
			}
		}
	}

	return array_values( array_unique( array_filter( array_map( 'trim', $merged ) ) ) );
}

function mankai_portal_wp_email_events_build_headers( $include_content_type = true ) {
	$ledger_cfg = mankai_portal_email_events_get_config();
	$sender     = mankai_portal_email_events_resolve_sender( array(), (array) ( $ledger_cfg['global'] ?? array() ) );
	$headers    = array();

	if ( $include_content_type ) {
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
	}

	if ( is_email( $sender['from_email'] ) ) {
		$clean_name  = trim( str_replace( array( "\r", "\n" ), '', (string) $sender['from_name'] ) );
		$clean_email = trim( str_replace( array( "\r", "\n" ), '', (string) $sender['from_email'] ) );
		$headers[]   = 'From: ' . $clean_name . ' <' . $clean_email . '>';
	}

	if ( is_email( $sender['reply_to'] ) ) {
		$headers[] = 'Reply-To: ' . trim( str_replace( array( "\r", "\n" ), '', (string) $sender['reply_to'] ) );
	}

	return $headers;
}

function mankai_portal_wp_email_events_send_test( $event_key ) {
	$event_key = sanitize_key( (string) $event_key );
	$compiled  = mankai_portal_wp_email_events_prepare_compiled_template( $event_key, array(), true );
	if ( empty( $compiled['ok'] ) ) {
		return array(
			'ok'        => false,
			'event_key' => $event_key,
			'message'   => (string) ( $compiled['message'] ?? 'Unable to prepare test email.' ),
		);
	}

	$ledger_cfg = mankai_portal_email_events_get_config();
	$recipient  = sanitize_email( (string) ( $ledger_cfg['global']['admin_test_email'] ?? '' ) );
	if ( ! is_email( $recipient ) ) {
		return array(
			'ok'        => false,
			'event_key' => $event_key,
			'message'   => 'Admin Test Email is missing or invalid.',
		);
	}

	$headers = mankai_portal_wp_email_events_build_headers( true );
	$sent    = wp_mail( $recipient, (string) $compiled['subject'], (string) $compiled['body'], $headers );

	return array(
		'ok'        => (bool) $sent,
		'event_key' => $event_key,
		'recipient' => $recipient,
		'message'   => $sent ? 'Email sent successfully.' : 'wp_mail returned false.',
	);
}

function mankai_portal_email_events_get_site_default_from_email() {
	$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	$site_from   = sanitize_email( (string) apply_filters( 'wp_mail_from', $admin_email ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter, applied here to read the From address the site would use.

	if ( is_email( $site_from ) ) {
		return $site_from;
	}

	if ( is_email( $admin_email ) ) {
		$parts = explode( '@', $admin_email );
		if ( isset( $parts[1] ) && $parts[1] ) {
			$no_reply = sanitize_email( 'no-reply@' . strtolower( $parts[1] ) );
			if ( is_email( $no_reply ) ) {
				return $no_reply;
			}
		}
		return $admin_email;
	}

	return 'no-reply@localhost';
}

/**
 * The From display name a fresh install sends as.
 *
 * A4-04: this used to be the plugin author's personal name, so every
 * transactional email from every install went out as him until a studio
 * edited global email settings. Everything else in the branding block is
 * site-derived; this now is too. Plain text: the stored title is HTML-escaped.
 *
 * @return string
 */
function mankai_portal_email_events_get_site_default_from_name() {
	$name = mankai_mail_header_name( (string) get_bloginfo( 'name' ) );
	if ( '' !== $name ) {
		return $name;
	}

	$admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	if ( is_email( $admin_email ) ) {
		$parts = explode( '@', $admin_email );
		if ( ! empty( $parts[1] ) ) {
			return sanitize_text_field( (string) $parts[1] );
		}
	}

	return '';
}

/**
 * The personal From name that shipped as the default before A4-04.
 *
 * Kept only so a value persisted from that default can be recognised and
 * replaced once. A studio that deliberately configured its own name never
 * matches this string, so nothing a customer chose is touched.
 */
if ( ! defined( 'MANKAI_PORTAL_EMAIL_LEGACY_DEFAULT_FROM_NAME' ) ) {
	define( 'MANKAI_PORTAL_EMAIL_LEGACY_DEFAULT_FROM_NAME', 'Elijah Lemanski' );
}

/**
 * One-time repair for installs that persisted the old personal From name.
 *
 * Saving anything on the Email Events screen wrote the whole global block
 * back, so installs that never touched the From field still have the author's
 * name stored, not just defaulted. This rewrites that one exact string to the
 * site-derived name and records that it ran. Any other stored value - blank
 * included - is left exactly as the studio left it.
 *
 * @return bool True when the stored option was rewritten.
 */
function mankai_portal_email_events_normalize_legacy_from_name() {
	$flag = 'mankai_portal_email_from_name_normalized';
	if ( get_option( $flag, '' ) ) {
		return false;
	}
	update_option( $flag, '1', false );

	$opt_key = defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
	$saved   = get_option( $opt_key, array() );
	if ( ! is_array( $saved ) || ! isset( $saved['global'] ) || ! is_array( $saved['global'] ) ) {
		return false;
	}
	if ( ! array_key_exists( 'default_from_name', $saved['global'] ) ) {
		return false;
	}
	if ( MANKAI_PORTAL_EMAIL_LEGACY_DEFAULT_FROM_NAME !== trim( (string) $saved['global']['default_from_name'] ) ) {
		return false;
	}

	$saved['global']['default_from_name'] = mankai_portal_email_events_get_site_default_from_name();
	update_option( $opt_key, $saved );
	return true;
}
add_action( 'admin_init', 'mankai_portal_email_events_normalize_legacy_from_name', 24 );

function mankai_portal_email_events_get_default_option() {
	$defs               = mankai_portal_email_events_get_event_definitions();
	$default_from_email = mankai_portal_email_events_get_site_default_from_email();
	$events             = array();

	foreach ( $defs as $event_key => $def ) {
		$events[ $event_key ] = array(
			'enabled'      => 1,
			'subject'      => (string) ( $def['subject_default'] ?? '' ),
			'from_name'    => '',
			'from_email'   => '',
			'reply_to'     => '',
			'content_type' => 'text/html',
			'greeting'     => (string) ( $def['greeting_default'] ?? '' ),
			'body_text'    => (string) ( $def['body_default'] ?? '' ),
			'data_rows'    => (string) ( $def['data_rows_default'] ?? '' ),
			'next_steps'   => (string) ( $def['next_steps_default'] ?? '' ),
			'cta_label'    => (string) ( $def['cta_label_default'] ?? '' ),
			'cta_url'      => (string) ( $def['cta_url_default'] ?? '' ),
			'closing_text' => (string) ( $def['closing_default'] ?? '' ),
		);
	}

	return array(
		'global'  => array(
			'admin_test_email'     => sanitize_email( (string) get_option( 'admin_email', '' ) ),
			'default_from_name'    => mankai_portal_email_events_get_site_default_from_name(),
			'default_from_email'   => $default_from_email,
			'default_reply_to'     => $default_from_email,
			'default_content_type' => 'text/html',
			'auto_formatting'      => 0,
			// Branding fields
			'email_logo_url'       => '',
			'email_accent_color'   => '#262626',
			'email_business_name'  => (string) get_bloginfo( 'name' ),
			'email_footer_text'    => 'Questions? Reply to this email.',
			'support_email'        => sanitize_email( (string) get_option( 'admin_email', '' ) ),
		),
		'events'  => $events,
		'palette' => 'classic',
	);
}

function mankai_portal_email_events_get_config() {
	$defaults = mankai_portal_email_events_get_default_option();
	if ( function_exists( 'mankai_portal_email_palette_maybe_migrate_style_pack' ) ) {
		// [EEV-01] one-shot, idempotent: style_pack => palette. PALETTE_CONTRACT.md Sect. 7.
		mankai_portal_email_palette_maybe_migrate_style_pack();
	}
	$saved = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );

	if ( ! is_array( $saved ) ) {
		return $defaults;
	}

	$config = $defaults;

	if ( isset( $saved['global'] ) && is_array( $saved['global'] ) ) {
		foreach ( array_keys( $defaults['global'] ) as $g_key ) {
			if ( ! array_key_exists( $g_key, $saved['global'] ) ) {
				continue;
			}
			$config['global'][ $g_key ] = $saved['global'][ $g_key ];
		}
	}

	$defs = mankai_portal_email_events_get_event_definitions();
	foreach ( $defs as $event_key => $def ) {
		if ( ! isset( $saved['events'][ $event_key ] ) || ! is_array( $saved['events'][ $event_key ] ) ) {
			continue;
		}
		foreach ( array_keys( $defaults['events'][ $event_key ] ) as $f_key ) {
			if ( ! array_key_exists( $f_key, $saved['events'][ $event_key ] ) ) {
				continue;
			}
			$config['events'][ $event_key ][ $f_key ] = $saved['events'][ $event_key ][ $f_key ];
		}
	}

	if ( isset( $saved['custom_events'] ) && is_array( $saved['custom_events'] ) ) {
		$config['custom_events'] = $saved['custom_events'];
	}

	if ( isset( $saved['palette'] ) ) {
		$config['palette'] = (string) $saved['palette'];
	} elseif ( isset( $saved['style_pack'] ) ) {
		// Defensive: the migration above normally already ran; this keeps a
		// pre-migration read (e.g. a unit test) resolving the same id.
		$config['palette'] = function_exists( 'mankai_portal_email_palette_migrate_map_id' )
			? mankai_portal_email_palette_migrate_map_id( (string) $saved['style_pack'] )
			: 'classic';
	}

	$config['global']['admin_test_email']     = sanitize_email( (string) $config['global']['admin_test_email'] );
	$config['global']['default_from_name']    = sanitize_text_field( (string) $config['global']['default_from_name'] );
	$config['global']['default_from_email']   = sanitize_email( (string) $config['global']['default_from_email'] );
	$config['global']['default_reply_to']     = sanitize_email( (string) $config['global']['default_reply_to'] );
	$config['global']['default_content_type'] = 'text/html';
	$config['global']['auto_formatting']      = 0;
	$config['global']['email_logo_url']       = esc_url_raw( (string) ( $config['global']['email_logo_url'] ?? '' ) );
	$config['global']['email_accent_color']   = sanitize_text_field( (string) ( $config['global']['email_accent_color'] ?? '#262626' ) );
	$config['global']['email_business_name']  = sanitize_text_field( (string) ( $config['global']['email_business_name'] ?? get_bloginfo( 'name' ) ) );
	$config['global']['email_footer_text']    = sanitize_text_field( (string) ( $config['global']['email_footer_text'] ?? '' ) );
	$config['global']['support_email']        = sanitize_email( (string) ( $config['global']['support_email'] ?? '' ) );

	foreach ( $defs as $event_key => $def ) {
		$config['events'][ $event_key ]['enabled']      = ! empty( $config['events'][ $event_key ]['enabled'] ) ? 1 : 0;
		$config['events'][ $event_key ]['subject']      = sanitize_text_field( (string) $config['events'][ $event_key ]['subject'] );
		$config['events'][ $event_key ]['from_name']    = sanitize_text_field( (string) $config['events'][ $event_key ]['from_name'] );
		$config['events'][ $event_key ]['from_email']   = sanitize_email( (string) $config['events'][ $event_key ]['from_email'] );
		$config['events'][ $event_key ]['reply_to']     = sanitize_email( (string) $config['events'][ $event_key ]['reply_to'] );
		$config['events'][ $event_key ]['content_type'] = 'text/html';
		$config['events'][ $event_key ]['greeting']     = wp_kses_post( (string) ( $config['events'][ $event_key ]['greeting'] ?? '' ) );
		$config['events'][ $event_key ]['body_text']    = wp_kses_post( (string) ( $config['events'][ $event_key ]['body_text'] ?? '' ) );
		$config['events'][ $event_key ]['data_rows']    = (string) ( $config['events'][ $event_key ]['data_rows'] ?? '' );
		$config['events'][ $event_key ]['next_steps']   = sanitize_textarea_field( (string) ( $config['events'][ $event_key ]['next_steps'] ?? '' ) );
		$config['events'][ $event_key ]['cta_label']    = sanitize_text_field( (string) ( $config['events'][ $event_key ]['cta_label'] ?? '' ) );
		$config['events'][ $event_key ]['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $config['events'][ $event_key ]['cta_url'] ?? '' ) );
		$config['events'][ $event_key ]['closing_text'] = wp_kses_post( (string) ( $config['events'][ $event_key ]['closing_text'] ?? '' ) );
	}

	return function_exists( 'mankai_portal_email_events_apply_studio_identity' ) ? mankai_portal_email_events_apply_studio_identity( $config ) : $config; // The studio's name and email where the site's are still stored (studio-sender.php).
}

function mankai_portal_email_events_get_event_config( $event_key, $config = array() ) {
	$event_key = sanitize_key( (string) $event_key );
	$defs      = mankai_portal_email_events_get_event_definitions();
	if ( ! isset( $defs[ $event_key ] ) ) {
		return array();
	}

	if ( ! is_array( $config ) || empty( $config ) ) {
		$config = mankai_portal_email_events_get_config();
	}

	$defaults = mankai_portal_email_events_get_default_option();
	$out      = isset( $defaults['events'][ $event_key ] ) ? $defaults['events'][ $event_key ] : array(
		'enabled'      => 1,
		'subject'      => '',
		'from_name'    => '',
		'from_email'   => '',
		'reply_to'     => '',
		'content_type' => 'text/html',
		'greeting'     => '',
		'body_text'    => '',
		'data_rows'    => '',
		'next_steps'   => '',
		'cta_label'    => '',
		'cta_url'      => '',
		'closing_text' => '',
	);

	if ( isset( $config['events'][ $event_key ] ) && is_array( $config['events'][ $event_key ] ) ) {
		$out = array_merge( $out, $config['events'][ $event_key ] );
	}

	if ( isset( $config['custom_events'][ $event_key ] ) && is_array( $config['custom_events'][ $event_key ] ) ) {
		$out = array_merge( $out, $config['custom_events'][ $event_key ] );
	}

	$out['enabled']      = ! empty( $out['enabled'] ) ? 1 : 0;
	$out['subject']      = sanitize_text_field( (string) $out['subject'] );
	$out['from_name']    = sanitize_text_field( (string) $out['from_name'] );
	$out['from_email']   = sanitize_email( (string) $out['from_email'] );
	$out['reply_to']     = sanitize_email( (string) $out['reply_to'] );
	$out['content_type'] = 'text/html';
	$out['greeting']     = wp_kses_post( (string) ( $out['greeting'] ?? '' ) );
	$out['body_text']    = wp_kses_post( (string) ( $out['body_text'] ?? '' ) );
	$out['data_rows']    = (string) ( $out['data_rows'] ?? '' );
	$out['next_steps']   = sanitize_textarea_field( (string) ( $out['next_steps'] ?? '' ) );
	$out['cta_label']    = sanitize_text_field( (string) ( $out['cta_label'] ?? '' ) );
	$out['cta_url']      = mankai_portal_ee_sanitize_cta_url( (string) ( $out['cta_url'] ?? '' ) );
	$out['closing_text'] = wp_kses_post( (string) ( $out['closing_text'] ?? '' ) );

	return $out;
}

function mankai_portal_email_events_get_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );
	$global  = array(
		'class' => true,
		'id'    => true,
		'style' => true,
		'align' => true,
	);

	foreach ( $allowed as $tag => $attrs ) {
		if ( ! is_array( $attrs ) ) {
			$attrs = array();
		}
		$allowed[ $tag ] = array_merge( $attrs, $global );
	}

	$allowed['table'] = array_merge(
		$allowed['table'] ?? array(),
		$global,
		array(
			'cellpadding' => true,
			'cellspacing' => true,
			'border'      => true,
			'width'       => true,
		)
	);
	$allowed['tbody'] = array_merge( $allowed['tbody'] ?? array(), $global );
	$allowed['thead'] = array_merge( $allowed['thead'] ?? array(), $global );
	$allowed['tfoot'] = array_merge( $allowed['tfoot'] ?? array(), $global );
	$allowed['tr']    = array_merge( $allowed['tr'] ?? array(), $global );
	$allowed['td']    = array_merge(
		$allowed['td'] ?? array(),
		$global,
		array(
			'colspan' => true,
			'rowspan' => true,
			'valign'  => true,
			'width'   => true,
		)
	);
	$allowed['th']    = array_merge(
		$allowed['th'] ?? array(),
		$global,
		array(
			'colspan' => true,
			'rowspan' => true,
			'scope'   => true,
			'valign'  => true,
			'width'   => true,
		)
	);
	$allowed['hr']    = array_merge( $allowed['hr'] ?? array(), $global );
	$allowed['style'] = array(
		'type'   => true,
		'media'  => true,
		'scoped' => true,
	);

	return $allowed;
}

function mankai_portal_email_events_sanitize_template_html( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_email_sanitize_prose_html' ) ) {
		return mankai_portal_email_sanitize_prose_html( $html );
	}
	return wp_kses( $html, mankai_portal_email_events_get_allowed_html() );
}

/**
 * Protocols a call-to-action button may use.
 *
 * Deliberately tighter than wp_allowed_protocols(): a CTA in a transactional
 * email is a button someone clicks, so feed/irc/svn/telnet have no business
 * there even though WordPress tolerates them elsewhere.
 *
 * @return string[]
 */
function mankai_portal_ee_cta_protocols() {
	$protocols = array( 'http', 'https', 'mailto', 'tel' );
	if ( function_exists( 'apply_filters' ) ) {
		$protocols = (array) apply_filters( 'mankai_portal_ee_cta_protocols', $protocols );
	}
	return $protocols;
}

/**
 * Whether a URL skeleton carries an acceptable scheme.
 *
 * Checked here rather than delegated to esc_url_raw() because the scheme is the
 * security-relevant property and it should not depend on which protocol list a
 * given WordPress version happens to ship.
 *
 * @param string $url URL with any merge tags already substituted out.
 * @return bool
 */
function mankai_portal_ee_cta_scheme_is_allowed( $url ) {
	$url = (string) $url;

	// Protocol-relative (//host) inherits the scheme of whatever opened it,
	// which for an email client is not something we can reason about.
	if ( 0 === strpos( $url, '//' ) ) {
		return false;
	}

	// Site-relative and fragment/query-only links carry no scheme at all.
	if ( '' !== $url && ( '/' === $url[0] || '#' === $url[0] || '?' === $url[0] ) ) {
		return true;
	}

	if ( ! preg_match( '/^([A-Za-z][A-Za-z0-9+.-]*):/', $url, $matches ) ) {
		// No scheme and not root-relative: esc_url_raw() would invent http://.
		// Accept it so bare domains keep working, since no scheme was supplied
		// to abuse.
		return true;
	}

	return in_array( strtolower( $matches[1] ), array_map( 'strtolower', mankai_portal_ee_cta_protocols() ), true );
}

/**
 * Lift a CTA URL that audit A4-01 flattened back to the merge tag it was.
 *
 * Before mankai_portal_ee_sanitize_cta_url() learned to protect merge tags, a
 * stored `{{account_url}}` was run through esc_url_raw() bare. That drops the
 * braces, leaves no colon, and so a scheme is invented - the value becomes the
 * literal string `http://account_url`. The sanitizer was fixed, but the rows
 * already written stayed flattened, because `http://account_url` is a
 * syntactically valid URL that sanitises to itself. Every send since has put a
 * dead host in the button.
 *
 * The repair is deliberately narrow. A value only qualifies when it is:
 *
 *  - exactly `http://` plus a host, with no port, path, query, fragment or
 *    credentials - anything more means an operator typed a real URL;
 *  - a host of lowercase alphanumeric runs joined by underscores, carrying at
 *    least one underscore and no dot. An underscore is not legal in a public
 *    DNS hostname (RFC 1123) and there is no label separator, so this shape
 *    cannot be a real destination a studio meant to reach.
 *
 * A value failing either test is returned untouched, so `http://intranet`,
 * `http://my_host.example.test`, `http://account_url/x` and every real URL are
 * left exactly as they are. The match is on shape alone rather than on a
 * round trip through esc_url_raw(), so the repair does not quietly switch
 * itself off if that function's escaping ever changes.
 *
 * This only ever rewrites one dead shape into a merge tag. It cannot widen
 * what the sanitizer accepts: the result goes on to take the same merge-tag
 * path as any other `{{tag}}`, and the caller runs this before the scheme
 * check, so a split-scheme payload is still rejected.
 *
 * @param string $url Trimmed, control-character-free candidate.
 * @return string `{{tag}}` when the value is A4-01 residue, else $url unchanged.
 */
function mankai_portal_ee_restore_flattened_cta( $url ) {
	$url = (string) $url;
	if ( 0 !== strpos( $url, 'http://' ) ) {
		return $url;
	}

	// Anchored, and the host class excludes '.', ':', '/', '?', '#' and '@',
	// so a value carrying any of those cannot match at all.
	if ( ! preg_match( '/^http:\/\/([a-z0-9]+(?:_[a-z0-9]+)+)$/', $url, $matches ) ) {
		return $url;
	}

	return '{{' . $matches[1] . '}}';
}

/**
 * Sanitise a call-to-action URL that may contain {{merge_tags}}.
 *
 * Two things have to be true at once, and the naive implementation of each
 * breaks the other:
 *
 *  - esc_url_raw() alone destroys merge tags. Braces fall outside its allowed
 *    character class, so `{{reset_url}}` loses them, no colon is left, and a
 *    scheme is prepended - yielding `http://reset_url`. That silently broke the
 *    CTA of every template on save (audit A4-01), and for the password-reset
 *    template it broke WordPress password recovery site-wide (A4-02).
 *
 *  - Returning the string untouched whenever it merely *contains* a tag - the
 *    behaviour this function used to have - lets `javascript:void({{x}})`
 *    through unvalidated.
 *
 * So: lift the tags out, validate the remaining URL skeleton, and put the tags
 * back only if that skeleton passed. A URL that is nothing but a merge tag is
 * accepted, because its value is produced by plugin code at render time rather
 * than typed by an operator.
 *
 * A4-01 left residue. Rows saved while the naive implementation was live were
 * flattened in the database and stayed flattened: the fix above stops new
 * damage but `http://account_url` sanitises to itself, so those CTAs kept
 * pointing at a host that does not exist. mankai_portal_ee_restore_flattened_cta()
 * lifts that residue back to `{{account_url}}` on the way past - which repairs
 * live sends through get_event_config() without a migration, and persists the
 * repair the next time the operator saves the screen.
 *
 * @param string $url Raw submitted value.
 * @return string Value safe to store, or '' when the URL cannot be trusted.
 */
function mankai_portal_ee_sanitize_cta_url( $url ) {
	$url = (string) $url;
	if ( function_exists( 'wp_strip_all_tags' ) ) {
		$url = wp_strip_all_tags( $url );
	}
	// Control characters are stripped before any scheme test, so that
	// "java\nscript:" cannot reassemble into a live scheme afterwards.
	$url = preg_replace( '/[\x00-\x1F\x7F]/', '', $url );
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}

	// Undo the A4-01 flattening before anything else looks at the string, so
	// the restored tag takes the merge-tag path below like any other.
	$url = mankai_portal_ee_restore_flattened_cta( $url );

	// Swap every {{tag}} / {tag} for an inert alphanumeric placeholder that
	// survives esc_url_raw() untouched.
	$tags        = array();
	$placeholder = 'cpmergetag';
	$probe       = preg_replace_callback(
		'/\{{1,2}[A-Za-z0-9_.-]+\}{1,2}/',
		function ( $matches ) use ( &$tags, $placeholder ) {
			$key          = $placeholder . count( $tags );
			$tags[ $key ] = $matches[0];
			return $key;
		},
		$url
	);

	// The whole URL is one merge tag: there is no operator-supplied scheme to
	// validate, and the value is generated by plugin code at render time.
	if ( 1 === count( $tags ) && $probe === $placeholder . '0' ) {
		return $url;
	}

	if ( ! mankai_portal_ee_cta_scheme_is_allowed( $probe ) ) {
		return '';
	}

	$safe = function_exists( 'esc_url_raw' ) ? esc_url_raw( $probe ) : $probe;
	if ( '' === $safe ) {
		return '';
	}

	if ( ! $tags ) {
		return $safe;
	}

	// Every placeholder must have survived validation intact, otherwise the
	// restored string would no longer be the thing that was checked.
	foreach ( array_keys( $tags ) as $key ) {
		if ( false === strpos( $safe, $key ) ) {
			return '';
		}
	}

	return strtr( $safe, $tags );
}

/**
 * Sanitize a JSON string representing data_rows.
 * Ensures each row only has clean 'label' and 'value' strings.
 */
function mankai_portal_ee_sanitize_data_rows( $json ) {
	$json = (string) $json;
	if ( '' === trim( $json ) ) {
		return '';
	}
	$rows = json_decode( $json, true );
	if ( ! is_array( $rows ) ) {
		return '';
	}
	$clean = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$clean[] = array(
			'label' => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			'value' => sanitize_text_field( (string) ( $row['value'] ?? '' ) ),
		);
	}
	return wp_json_encode( $clean );
}

// ============================================================================
// HTML Template Assembler
// ============================================================================

/**
 * Preview-only slot marker. Empty on the send path so card parity is unchanged.
 *
 * @param string               $slot    Slot name (greeting, body_text, …).
 * @param array<string, mixed> $context Assembler context.
 * @return string Attribute string or empty.
 */
function mankai_portal_email_slot_attr( $slot, array $context ) {
	if ( empty( $context['editor_preview'] ) ) {
		return '';
	}
	$slot = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $slot ) );
	if ( ! is_string( $slot ) || '' === $slot ) {
		return '';
	}
	return ' data-ec-slot="' . $slot . '"';
}

/**
 * [ELB-D] Make sure the layout model is in memory.
 *
 * It is loaded eagerly in src/bootstrap.php, next to the email-customizer
 * style files and for the same reason: the assembler calls into it on the send
 * path. This is the safety net for a partial deploy or a load-order change —
 * the assembler must never fatal because a require moved.
 *
 * @return void
 */
function mankai_portal_email_events_ensure_layout_model() {
	if ( function_exists( 'mankai_portal_email_layout_render_body' ) ) {
		return;
	}
	foreach ( array( 'schema', 'themes', 'default-layout', 'renderer', 'required' ) as $file ) {
		$path = __DIR__ . '/src/features/email-layout/' . $file . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}

/**
 * [ELB-D] Whether this send reads the studio's layout at all.
 *
 * The five wp_* account and security templates keep today's fixed rendering
 * (SCHEMA.md "Never touch"), which means they read neither the blocks nor the
 * theme. Nobody repaints a password reset.
 *
 * @param array<string, mixed> $context Send context.
 * @return bool
 */
function mankai_portal_email_events_uses_studio_layout( array $context ) {
	if ( ! empty( $context['layout_fixed'] ) ) {
		return false;
	}
	$event_key = isset( $context['event_key'] ) ? (string) $context['event_key'] : '';
	if ( function_exists( 'mankai_portal_email_layout_event_bypasses' ) && mankai_portal_email_layout_event_bypasses( $event_key ) ) {
		return false;
	}
	return true;
}

/**
 * Builds a fully inline-CSS branded HTML email from structured event config + global branding.
 *
 * @param  array $event_cfg   Structured event config (greeting, body_text, data_rows, next_steps, cta_label, cta_url, closing_text, subject).
 * @param  array $global      Global email branding config.
 * @param  array $merge_data  Already-resolved merge tag values.
 * @param  array $context     Optional send context (event_key + session). Hero omits when empty.
 * @return string             Full HTML email ready for wp_mail.
 */
function mankai_portal_email_build_html( array $event_cfg, array $global, array $merge_data = array(), array $context = array() ) {
	// Resolve branding + style tokens (classic is byte-identical to the ESS `card` baseline).
	$resolved   = mankai_portal_email_html_style_tokens( $global );
	$palette_id = $resolved['palette_id'];
	// [ELB-D] The theme seam: the studio's layout theme, laid over the palette tokens (see the helper).
	$tokens = mankai_portal_email_html_themed_tokens( $resolved['tokens'], $context );

	$tk            = static function ( $key ) use ( $tokens ) {
		return isset( $tokens[ $key ] ) ? (string) $tokens[ $key ] : '';
	};
	$header_mode   = $tk( 'header.mode' );
	$logo_mode     = $tk( 'logo.mode' );
	$logo_align    = ( 'left' === $tk( 'logo.align' ) ) ? 'left' : 'center';
	$rows_style    = $tk( 'rows.style' );
	$divider_style = $tk( 'divider.style' );
	$footer_style  = $tk( 'footer.style' );

	$accent            = $tk( 'accent' );
	$logo_from_opt     = esc_url( (string) ( $global['email_logo_url'] ?? '' ) );
	$logo_url          = $logo_from_opt ? $logo_from_opt : $tk( 'logo.url' );
	$use_logo_img      = ( 'wordmark' !== $logo_mode && '' !== $logo_url );
	$footer_cell_style = mankai_portal_email_html_footer_cell_style( $tk, $divider_style, $footer_style );
	$business_name     = sanitize_text_field( (string) ( $global['email_business_name'] ?? get_bloginfo( 'name' ) ) );
	$footer_text       = sanitize_text_field( mankai_portal_email_events_replace_merge_tags( (string) ( $global['email_footer_text'] ?? '' ), $merge_data ) );
	$support_email     = sanitize_email( (string) ( $global['support_email'] ?? '' ) );

	// Resolve the subject with merge tag replacement.
	//
	// [ELB-A] The body region's own fields - greeting, message, detail rows,
	// next steps, CTA and sign-off - are resolved inside the layout renderer,
	// by mankai_portal_email_layout_resolve_content(), which carries the EMAIL-003
	// escaping rules verbatim: merge VALUES are substituted after the template
	// was sanitized, so fields echoed raw into the HTML body use HTML-escaped
	// merge values, and fields escaped at their output sink keep raw values.
	// The subject is escaped at its sink, so it uses the raw merge data here.
	$mt = function ( $str ) use ( $merge_data ) {
		return mankai_portal_email_events_replace_merge_tags( (string) $str, $merge_data );
	};

	$subject = sanitize_text_field( $mt( (string) ( $event_cfg['subject'] ?? '' ) ) );

	// A4-11: the footer opt-out link. Populated by send_event() for the
	// notification-class events only; empty (and therefore absent) on every
	// transactional template.
	$unsubscribe_url        = esc_url_raw( (string) ( $merge_data['unsubscribe_url'] ?? '' ) );
	$conversation_mute_html = mankai_portal_email_html_mute_link( $tk, $merge_data );

	// [ELB-A] `_fragment_html` (the A4-12 block-level body slot), the data rows
	// and the token-driven hero pair are all body-region concerns and now live
	// in the layout renderer.

	$mankai_ee_responsive_css = mankai_portal_email_html_responsive_css( $tk, $rows_style );

	// Build HTML
	$card  = mankai_portal_email_html_open( $subject, $mankai_ee_responsive_css, $tk );
	$card .= mankai_portal_email_html_header_rows( $tk, $header_mode, $accent, $logo_align, $use_logo_img, $logo_url, $business_name );
	$card .= mankai_portal_email_html_body_region( $palette_id, $event_cfg, $merge_data, $tokens, $context, $card );
	$card .= mankai_portal_email_html_footer_rows( $tk, $footer_cell_style, $footer_text, $support_email, $unsubscribe_url, $conversation_mute_html, $business_name );
	return $card;
}

/**
 * Put an already-built HTML fragment inside the one branded email shell.
 *
 * A4-12: the product had two visual systems for outbound HTML - this
 * table-based, inline-styled, branding-driven wrapper, and the bare
 * `<p>`-plus-hardcoded-`#111`-button fragments that the conversation sends
 * hand straight to mankai_mail(). A caller that has its own body (because it
 * deliberately controls the copy, or because the copy is not template-driven)
 * can wrap it here instead of inventing a third one.
 *
 * The fragment is echoed as-is into the body slot, so callers must hand over
 * markup they already escaped - exactly what the conversation renderers do.
 *
 * @param string              $fragment_html Escaped HTML body fragment.
 * @param array<string,mixed> $args          subject, cta_label, cta_url, closing_text, unsubscribe_url.
 * @return string Full branded HTML document.
 */
function mankai_portal_email_wrap_fragment( $fragment_html, array $args = array() ) {
	$config = mankai_portal_email_events_get_config();

	$event_cfg = array(
		'subject'        => sanitize_text_field( (string) ( $args['subject'] ?? '' ) ),
		'greeting'       => '',
		'body_text'      => '',
		'_fragment_html' => (string) $fragment_html,
		'data_rows'      => '',
		'next_steps'     => '',
		'cta_label'      => sanitize_text_field( (string) ( $args['cta_label'] ?? '' ) ),
		'cta_url'        => mankai_portal_ee_sanitize_cta_url( (string) ( $args['cta_url'] ?? '' ) ),
		'closing_text'   => (string) ( $args['closing_text'] ?? '' ),
	);

	// Only the wrapper-owned values are passed; the fragment is never run
	// through merge substitution, so a literal {{...}} inside caller markup
	// survives untouched.
	$unsub      = esc_url_raw( (string) ( $args['unsubscribe_url'] ?? '' ) );
	$mute       = esc_url_raw( (string) ( $args['conversation_mute_url'] ?? $args['mute_url'] ?? '' ) );
	$merge_data = array(
		'unsubscribe_url'       => $unsub,
		'conversation_mute_url' => $mute,
	);
	if ( '' !== $mute && $mute === $unsub ) {
		$merge_data['unsubscribe_url'] = '';
	}

	$global = (array) ( $config['global'] ?? array() );
	if ( isset( $args['palette'] ) && '' !== (string) $args['palette'] ) {
		$global['palette'] = (string) $args['palette'];
	}
	// Same resolver, same array as the slot path. No second token table.
	if ( function_exists( 'mankai_portal_email_resolve_style' ) ) {
		$resolved = mankai_portal_email_resolve_style( $global );
		if ( ! empty( $resolved['palette_id'] ) ) {
			$global['palette'] = (string) $resolved['palette_id'];
		}
	}

	$context = array();
	if ( ! empty( $args['_editor_preview'] ) ) {
		$context['editor_preview'] = true;
	}
	// [ELB-M] The seam a fragment caller needs to get a per-template layout.
	// This wrapper is handed a fragment and nothing that identifies the event,
	// so the three conversation emails reach mankai_portal_email_build_html()
	// without an `event_key` and resolve the STARTER layout, not their own.
	// Accepted here rather than assumed, and inert until a caller passes it:
	// mankai_conv_mail_branded_html() in src/features/conversations/notify.php is
	// the one live-send caller, and it does not know the key either. See
	// NOTES-M.md — a per-template layout for conversation_* is the one case
	// this pack does not reach.
	if ( isset( $args['event_key'] ) && '' !== (string) $args['event_key'] ) {
		$context['event_key'] = sanitize_key( (string) $args['event_key'] );
	}

	return mankai_portal_email_build_html( $event_cfg, $global, $merge_data, $context );
}

/**
 * Conversation events that live-send through wrap_fragment, not the slot template.
 *
 * @return string[]
 */
function mankai_portal_email_conversation_event_keys() {
	return array(
		'conversation_identify_verify',
		'conversation_action_card',
		'conversation_missed_messages',
	);
}

/**
 * Visible footer copy for conversation mute. Mechanism stays in mute.php.
 *
 * @return string
 */
function mankai_portal_email_conversation_opt_out_label() {
	$days = 30;
	if ( defined( 'MANKAI_CONV_MUTE_DURATION' ) && defined( 'DAY_IN_SECONDS' ) && (int) DAY_IN_SECONDS > 0 ) {
		$days = (int) max( 1, (int) MANKAI_CONV_MUTE_DURATION / (int) DAY_IN_SECONDS );
	}
	return sprintf(
		/* translators: %d: mute duration in days */
		__( 'Stop emails about this conversation. This pause lasts %d days.', 'mankai-crm' ),
		$days
	);
}

/**
 * Sample fragment for a conversation event (Customizer preview / matrix).
 *
 * @param string               $event_key Event key.
 * @param array<string, mixed> $merge     Sample merge data.
 * @param string               $palette   Optional palette id.
 * @return string
 */
function mankai_portal_email_conversation_sample_fragment( $event_key, array $merge = array(), $palette = '' ) {
	$event_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : (string) $event_key;
	$palette   = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $palette ) : (string) $palette;

	if ( 'conversation_action_card' === $event_key && function_exists( 'mankai_conv_card_notify_render_html' ) ) {
		return mankai_conv_card_notify_render_html(
			array(
				'title'       => (string) ( $merge['card_title'] ?? __( 'Approve the quote', 'mankai-crm' ) ),
				'kind'        => 'card',
				'preview'     => (string) ( $merge['message'] ?? __( 'Please review the quote when you have a moment.', 'mankai-crm' ) ),
				'include_cta' => false,
				'palette'     => $palette,
			)
		);
	}

	if ( 'conversation_identify_verify' === $event_key && function_exists( 'mankai_conv_identify_render_html' ) ) {
		return mankai_conv_identify_render_html(
			array(
				'include_cta' => false,
				'palette'     => $palette,
			)
		);
	}

	if ( function_exists( 'mankai_conv_notify_render_html' ) ) {
		return mankai_conv_notify_render_html(
			array(
				'sender'      => (string) ( $merge['sender_name'] ?? 'Avery Chen' ),
				'count'       => 1,
				'preview'     => (string) ( $merge['message'] ?? __( 'Can we move Saturday\'s session to 10:00 AM?', 'mankai-crm' ) ),
				'timestamp'   => (string) ( $merge['message_time'] ?? 'March 14, 2026' ),
				'attachments' => array( 'session-guide.pdf · 240 KB' ),
				'include_cta' => false,
				'palette'     => $palette,
			)
		);
	}

	return '';
}

function mankai_portal_email_events_sanitize_posted_config( $posted ) {
	$posted   = is_array( $posted ) ? $posted : array();
	$defaults = mankai_portal_email_events_get_default_option();
	$defs     = mankai_portal_email_events_get_event_definitions();
	$config   = function_exists( 'mankai_portal_email_events_keep_unregistered' ) ? mankai_portal_email_events_keep_unregistered( $defaults, $defs ) : $defaults;

	$existing = get_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, array() );
	$existing = is_array( $existing ) ? $existing : array();

	foreach ( mankai_portal_email_events_sanitize_posted_global( $posted, $existing, $defaults ) as $field => $value ) {
		$config['global'][ $field ] = $value;
	}

	$config = mankai_portal_email_events_sanitize_posted_events( $config, $posted, $existing, $defaults, $defs );

	if ( isset( $existing['custom_events'] ) && is_array( $existing['custom_events'] ) ) {
		$config['custom_events'] = $existing['custom_events'];
	}

	// [EEV-02]: custom_palettes lives in this same option row (see
	// mankai_portal_email_palette_custom_store()) but this sanitizer rebuilds the
	// whole option from $defaults + whatever it explicitly copies forward.
	// Without this, every "Save settings" submit from the plain choose-a-palette
	// radiogroup (which only posts `cp_email_events[palette]`, same as any other
	// global field here) silently deleted every custom palette the studio had
	// created — the exact form the operator uses right after creating one.
	if ( isset( $existing['custom_palettes'] ) && is_array( $existing['custom_palettes'] ) ) {
		$config['custom_palettes'] = $existing['custom_palettes'];
	}

	// Branding: every save takes the palette.
	$config['palette'] = mankai_portal_email_events_sanitize_posted_palette( $posted, $existing );

	return $config;
}

/**
 * Whether a module that edits emails is here (the email customizer in src/pro/email-customizer/ answers
 * this filter). It only decides whether that module's buttons, Actions column and editor are drawn;
 * without it the Emails list shows every email with its switch, and a save keeps every saved email as it is.
 *
 * @return bool
 */
function mankai_portal_email_can_customize_templates() {
	return (bool) apply_filters( 'mankai_portal_email_can_customize_templates', false );
}

function mankai_portal_handle_admin_email_events_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to edit these settings.', 'mankai-crm' ) );
	}

	check_admin_referer( 'mankai_portal_save_email_events', 'cp_portal_email_events_nonce' );

	$scope = mankai_portal_email_events_get_admin_scope( isset( $_POST['cp_email_library'] ) ? sanitize_key( wp_unslash( $_POST['cp_email_library'] ) ) : 'ledger' );

	$posted_ledger = isset( $_POST['cp_email_events'] ) ? wp_unslash( $_POST['cp_email_events'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in mankai_portal_email_events_sanitize_posted_config().
	if ( is_array( $posted_ledger ) && ! empty( $posted_ledger ) ) {
		$ledger_config = mankai_portal_email_events_sanitize_posted_config( $posted_ledger );
		update_option( MANKAI_PORTAL_OPT_EMAIL_EVENTS, $ledger_config, false );
	}

	$posted_wp = isset( $_POST['cp_wp_email_events'] ) ? wp_unslash( $_POST['cp_wp_email_events'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in mankai_portal_wp_email_events_sanitize_posted_config().
	if ( is_array( $posted_wp ) && isset( $posted_wp['events'] ) && is_array( $posted_wp['events'] ) ) {
		$wp_config = mankai_portal_wp_email_events_sanitize_posted_config( $posted_wp );
		update_option( MANKAI_PORTAL_OPT_WP_EMAIL_EVENTS, $wp_config, false );
	}

	$return = isset( $_POST['cp_email_events_return'] ) ? esc_url_raw( (string) wp_unslash( $_POST['cp_email_events_return'] ) ) : '';
	if ( '' !== $return && function_exists( 'wp_validate_redirect' ) ) {
		$return = (string) wp_validate_redirect( $return, '' );
	}
	if ( '' !== $return ) {
		wp_safe_redirect( add_query_arg( 'cp_email_saved', '1', $return ) );
		exit;
	}

	$redirect_args = array(
		'page'             => 'cp-ledger-portal-email-events',
		'cp_email_saved'   => '1',
		'cp_email_library' => $scope,
	);

	$test_event = isset( $_POST['cp_portal_test_event'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_portal_test_event'] ) ) : '';
	if ( $test_event ) {
		$result                               = mankai_portal_email_events_send_test( $test_event );
		$redirect_args['cp_email_test']       = ! empty( $result['ok'] ) ? '1' : '0';
		$redirect_args['cp_email_test_scope'] = 'ledger';
		$redirect_args['cp_email_event']      = $test_event;
		if ( ! empty( $result['message'] ) ) {
			$redirect_args['cp_email_msg'] = sanitize_text_field( (string) $result['message'] );
		}
	}

	$test_wp_event = isset( $_POST['cp_portal_test_wp_event'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_portal_test_wp_event'] ) ) : '';
	if ( $test_wp_event ) {
		$result                               = mankai_portal_wp_email_events_send_test( $test_wp_event );
		$redirect_args['cp_email_test']       = ! empty( $result['ok'] ) ? '1' : '0';
		$redirect_args['cp_email_test_scope'] = 'wordpress';
		$redirect_args['cp_email_event']      = $test_wp_event;
		if ( ! empty( $result['message'] ) ) {
			$redirect_args['cp_email_msg'] = sanitize_text_field( (string) $result['message'] );
		}
	}

	wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * EMAIL-004: register the Email Events screen as a hidden admin page so the
 * post-save redirect and the Help Center's contextual links
 * (admin.php?page=cp-ledger-portal-email-events) resolve again. Hidden = no
 * menu entry (parent null); the MkPortal Email Customizer remains the primary
 * surface for day-to-day editing.
 */
function mankai_portal_email_events_register_hidden_admin_page() {
	add_submenu_page(
		'', // No parent: reachable by slug only.
		__( 'Email Events', 'mankai-crm' ),
		__( 'Email Events', 'mankai-crm' ),
		'manage_options',
		'cp-ledger-portal-email-events',
		'mankai_portal_admin_email_events_page'
	);
}
add_action( 'admin_menu', 'mankai_portal_email_events_register_hidden_admin_page', 99 );

function mankai_portal_admin_email_events_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$scope   = mankai_portal_email_events_get_admin_scope( isset( $_GET['cp_email_library'] ) ? sanitize_key( wp_unslash( $_GET['cp_email_library'] ) ) : 'ledger' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: picks which email library tab to show; nothing is saved here, and manage_options is checked at the top of this function.
	$defs    = mankai_portal_email_events_get_event_definitions();
	$wp_defs = mankai_portal_wp_email_events_get_event_definitions();
	$config  = mankai_portal_email_events_get_config();
	$wp_cfg  = mankai_portal_wp_email_events_get_config();
	$global  = (array) ( $config['global'] ?? array() );

	mankai_portal_email_events_render_screen_notices( $defs, $wp_defs );

	$preview_nonce = wp_create_nonce( 'mankai_portal_email_preview_nonce' );

	mankai_portal_email_events_render_screen_head( $scope );
	mankai_portal_email_events_render_global_section( $global );
	mankai_portal_email_events_render_panels( $scope, $defs, $wp_defs, $config, $wp_cfg );

	echo '<div class="cp-ee-save"><button class="button button-primary crm-btn crm-btn--primary" type="submit">' . esc_html__( 'Save email settings', 'mankai-crm' ) . '</button></div>';
	echo '</form>';
	echo '</div>';

	mankai_portal_print_script_file(
		'mankai-email-events',
		'assets/js/email-events.js',
		array(
			'cpEmailEvents' => array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'previewNonce' => $preview_nonce,
			),
		)
	);
}
/**
 * Invoice number for a billable record, in the form the client already sees.
 *
 * mankai_portal_invoice_document_get_model() (src/features/invoices/document.php)
 * numbers the on-screen invoice and its PDF '#<post id>'. The money emails have
 * to print the same string or the client cannot match the email to the document.
 *
 * @param int $entity_id Session or stand-alone invoice post ID.
 * @return string Invoice number, or '' when there is no record.
 */
function mankai_portal_email_events_invoice_number( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return '';
	}
	return '#' . $entity_id;
}

/**
 * Client-facing URL for the invoice on a billable record.
 *
 * The billing route reads cp_bill_project and renders the invoice for a session
 * or a stand-alone invoice (src/portal/bill-pay.php). That is where a payment
 * reminder's button has to land: {{session_url}} sends a session to its hub
 * slide, which is the schedule, not the bill.
 *
 * @param int    $entity_id Billable record post ID.
 * @param string $fallback  URL to use when there is no billing route.
 * @return string
 */
function mankai_portal_email_events_invoice_url( $entity_id, $fallback = '' ) {
	$entity_id = absint( $entity_id );
	$billing   = function_exists( 'mankai_portal_get_bill_pay_page_url' )
		? (string) mankai_portal_get_bill_pay_page_url()
		: '';
	if ( '' === $billing ) {
		return (string) $fallback;
	}
	return $entity_id
		? (string) add_query_arg( array( 'cp_bill_project' => $entity_id ), $billing )
		: $billing;
}

function mankai_portal_email_events_format_money_plain( $amount, $currency = 'USD' ) {
	$currency = sanitize_text_field( (string) $currency );
	$currency = $currency ? strtoupper( $currency ) : mankai_portal_get_default_currency();
	// As the CRM and the invoice print it ("$268.04", "CA$1,450.00"), in the site's number style; it was "USD 268.04".
	return trim( html_entity_decode( wp_strip_all_tags( mankai_portal_format_money( $amount, $currency ) ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * A date as email text ("October 10, 2026"): the calendar day the value names.
 *
 * The date_i18n() call prints a timestamp's UTC wall clock, so a site-local
 * midnight read as the day before ahead of UTC ("October 9" for 10 October in
 * Berlin) and text dates shifted for part of each day. A date object gives its
 * own day, text its day as written, a Unix timestamp its day in the site's
 * zone; noon UTC on that day prints as that day everywhere.
 *
 * @param mixed  $value    DateTimeInterface, date text or a Unix timestamp.
 * @param string $fallback Returned for an empty value.
 * @return string
 */
function mankai_portal_email_events_normalize_date_label( $value, $fallback = '' ) {
	if ( $value instanceof DateTimeInterface ) {
		$day = $value->format( 'Y-m-d' );
	} else {
		$raw = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $raw ) {
			return $fallback;
		}
		$day = '';
		if ( preg_match( '/^\d{10,}$/', $raw ) ) {
			$dt  = mankai_portal_parse_datetime_flexible( $raw, false );
			$day = $dt instanceof DateTimeInterface ? $dt->format( 'Y-m-d' ) : '';
		} else {
			$p = date_parse( $raw );
			if ( empty( $p['error_count'] ) && $p['year'] && $p['month'] && $p['day'] && checkdate( (int) $p['month'], (int) $p['day'], (int) $p['year'] ) ) {
				$day = sprintf( '%04d-%02d-%02d', $p['year'], $p['month'], $p['day'] );
			}
		}
		if ( '' === $day ) {
			return $raw;
		}
	}
	return date_i18n( 'F j, Y', (int) strtotime( $day . ' 12:00:00 UTC' ) );
}

/**
 * Sample values for test sends and previews.
 *
 * @param string $event_key Template being sent, for the few samples that differ by email.
 * @return array<string,string>
 */
function mankai_portal_email_events_get_test_merge_data( $event_key = '' ) {
	$quote_url = function_exists( 'mankai_quote_client_url' ) ? (string) mankai_quote_client_url( 123 ) : '';
	$data      = array(
		'site_name'                         => function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ),
		'client_name'                       => 'John Doe',
		'client_email'                      => 'john.doe@example.com',
		'project_name'                      => 'Spring Family Session',
		'project_status'                    => 'active',
		'status_label'                      => 'In progress',
		'amount_due'                        => '$250.00',
		'remaining_balance'                 => '$0.00',
		'paid_amount'                       => '$250.00',
		'due_date'                          => 'March 20, 2026',
		'payment_date'                      => date_i18n( 'F j, Y', current_time( 'timestamp' ) ),
		// EMV2-01: the money templates print the invoice number and link to the
		// bill, so a test send must never leave either blank.
		'invoice_number'                    => mankai_portal_email_events_invoice_number( 123 ),
		'invoice_url'                       => mankai_portal_email_events_invoice_url( 123, mankai_portal_get_dashboard_url() ),
		'update_title'                      => 'Update',
		'update_summary'                    => 'Your update has been posted.',
		'document_name'                     => 'Work Contract',
		'document_type'                     => 'Contract',
		'document_status'                   => 'Needs Signature',
		'document_url'                      => mankai_portal_get_view_project_url( 123 ),
		'user_name'                         => 'Alex Morgan',
		'signer_name'                       => 'John Doe',
		'signed_date'                       => date_i18n( 'F j, Y g:i A', current_time( 'timestamp' ) ),
		'action_item_title'                 => 'Upload branding assets',
		'action_item_description'           => '<p>Please upload your logo files and brand guidelines.</p>',
		'action_item_due'                   => '<p><strong>Due:</strong> March 25, 2026</p>',
		'action_item_reopen_reason'         => 'We need one more approval on the revised mockups before we can close this out.',
		'portal_url'                        => mankai_portal_get_dashboard_url(),
		'project_url'                       => mankai_portal_get_view_project_url( 123 ),
		'support_url'                       => mankai_portal_get_support_page_url(),
		// Booking / gallery / gift card test data
		// EMV-02: session_name doubles as the record name the money and
		// document templates print, so a test send must never leave it blank.
		'session_url'                       => mankai_portal_get_view_project_url( 123 ),
		'session_name'                      => 'Spring Family Session',
		'session_type'                      => 'Senior Portraits',
		'session_date'                      => date_i18n( 'F j, Y', strtotime( '+7 days', current_time( 'timestamp' ) ) ),
		'session_time'                      => '2:00 PM',
		'previous_session_date'             => date_i18n( 'F j, Y', strtotime( '+3 days', current_time( 'timestamp' ) ) ),
		'previous_session_time'             => '10:00 AM',
		'account_url'                       => mankai_portal_get_dashboard_url(),
		'review_url'                        => function_exists( 'mankai_review_request_sample_url' ) ? mankai_review_request_sample_url() : home_url( '/' ),
		'gallery_title'                     => 'Sample Gallery',
		'galleries_url'                     => mankai_portal_get_dashboard_url(),
		'print_shop_url'                    => mankai_portal_get_dashboard_url(),
		'gc_code'                           => 'ABCD-EFGH-JKLM-NPQR',
		'gc_value'                          => '$100.00',
		'gc_balance'                        => '$75.00',
		'buyer_name'                        => 'John Doe',
		// Quotes: the four quote templates printed a blank title without these.
		'quote_title'                       => 'Full-Day Wedding Coverage',
		'quote_total'                       => '$3,200.00',
		'quote_url'                         => '' !== $quote_url ? $quote_url : mankai_portal_get_dashboard_url(),
		'admin_url'                         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url(),
		'decline_message'                   => 'Thank you for this. We have decided to go with a smaller package.',
		// Lead appointment
		'appointment_date'                  => date_i18n( 'F j, Y', strtotime( '+3 days', current_time( 'timestamp' ) ) ),
		'appointment_time'                  => '10:00 AM',
		'appointment_duration'              => '1 hour',
		'appointment_notes'                 => 'Please arrive 10 minutes early.',
		// Print orders
		'print_order_number'                => '#12345',
		'print_order_status_label'          => 'Shipped',
		'print_order_previous_status_label' => 'Processing',
		'print_tracking_url'                => 'https://example.com/track/demo',
		'print_tracking_note'               => 'Carrier reference: 1Z999',
		// A4-06 / A4-09 / A4-05: previously absent from the tag list, so a test
		// send rendered http://site_url and a literal {{message}}.
		'site_url'                          => home_url( '/' ),
		'support_email'                     => mankai_portal_email_events_get_support_email_value(),
		'questionnaire_url'                 => mankai_portal_get_dashboard_url(),
		'message'                           => "Hi - we are getting married next June and would love a quote for full-day coverage.\n\nThanks!",
		'contact_name'                      => 'John Doe',
		'contact_email'                     => 'john.doe@example.com',
		'conversation_url'                  => mankai_portal_get_support_page_url(),
		'conversation_code'                 => '123 456',
		'card_title'                        => 'Approve the quote',
		'sender_name'                       => 'Alex Morgan',
		// Account links (client-import notice): a real page, not http://set_password_url.
		'set_password_url'                  => wp_lostpassword_url(),
		'reset_url'                         => wp_lostpassword_url(),
		'login_url'                         => wp_login_url(),
		'user_login'                        => 'johndoe',
		'user_email'                        => 'john.doe@example.com',
	);
	// The gift card email prints {{message}} as the buyer's note to the recipient.
	if ( 'gift_card_purchased' === $event_key ) {
		$data['message'] = 'Happy birthday, Sam! Enjoy a family session on us. Love, Mom and Dad';
	}

	return apply_filters( 'mankai_portal_email_events_test_data', $data );
}

/**
 * Fill session / gallery merge values a caller did not supply.
 *
 * A4-07: the workflow engine dispatches send_email with nothing but
 * entity_id, entity_type and the client user, so a workflow-fired
 * booking_confirmed rendered "Your  booking is confirmed" and a
 * workflow-fired gallery_delivered had an empty gallery link, which
 * suppresses the CTA button entirely. The direct call sites pass full
 * context, so the same event was correct or broken depending on which path
 * fired it. Deriving the values here fixes every path at once and never
 * overrides a value the caller did supply.
 *
 * @param array<string,mixed> $context Event context (by value).
 * @return array<string,string> Derived values, keyed by merge tag.
 */
function mankai_portal_email_events_derive_entity_context( array $context ) {
	$out = array();

	$entity_id = absint( $context['session_id'] ?? 0 );
	if ( ! $entity_id ) {
		$entity_id = absint( $context['project_id'] ?? 0 );
	}
	if ( ! $entity_id ) {
		$entity_id = absint( $context['entity_id'] ?? 0 );
	}

	$is_session = $entity_id
		&& defined( 'MANKAI_PORTAL_SESSION_CPT' )
		&& function_exists( 'get_post_type' )
		&& MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id );

	if ( $is_session ) {
		// What every session email prints (session-mail-values.php): the plain
		// title, never a texturized "&#8211;", the type's name, and the date and
		// start time in the site's own formats and time zone. This path (the
		// reminders and workflow-sent emails) used fixed formats before.
		$values = function_exists( 'mankai_portal_session_mail_values' ) ? mankai_portal_session_mail_values( $entity_id ) : array();
		foreach ( array( 'session_name', 'session_type', 'session_date', 'session_time' ) as $key ) {
			if ( '' !== (string) ( $values[ $key ] ?? '' ) ) {
				$out[ $key ] = (string) $values[ $key ];
			}
		}

		if ( function_exists( 'mankai_portal_home_questionnaire_url' ) ) {
			$q_url = (string) mankai_portal_home_questionnaire_url( $entity_id );
			if ( '' !== $q_url ) {
				$out['questionnaire_url'] = esc_url_raw( $q_url );
			}
		}
	}

	// The gallery is named either directly in the dispatch context
	// (mankai_portal_gallery_delivered passes gallery_id) or through the session.
	$gallery_id = absint( $context['gallery_id'] ?? 0 );
	if ( ! $gallery_id && $is_session ) {
		$gallery_id = absint( get_post_meta( $entity_id, 'mankai_gallery_id', true ) );
	}
	if ( $gallery_id ) {
		$gtitle = mankai_mail_plain_text( (string) get_post_field( 'post_title', $gallery_id, 'raw' ) );
		if ( '' !== $gtitle ) {
			$out['gallery_title'] = $gtitle;
		}
	}

	// The gallery's own page when one is named (the client's gallery, which they may have with no session; prints
	// are ordered there too), else their Galleries page and the print orders page.
	if ( function_exists( 'mankai_portal_get_galleries_list_url' ) ) {
		$d_url = $gallery_id && function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $gallery_id ) : (string) mankai_portal_get_galleries_list_url();
		if ( '' !== $d_url ) {
			$out['galleries_url'] = esc_url_raw( $d_url );
		}
	}
	if ( function_exists( 'mankai_portal_get_print_shop_url' ) ) {
		$p_url = $gallery_id && function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $gallery_id ) : (string) mankai_portal_get_print_shop_url();
		if ( '' !== $p_url ) {
			$out['print_shop_url'] = esc_url_raw( $p_url );
		}
	}

	return $out;
}

function mankai_portal_email_events_get_live_merge_data( $context = array() ) {
	$context    = is_array( $context ) ? $context : array();
	$project_id = absint( $context['project_id'] ?? 0 );
	$user_id    = mankai_portal_email_events_live_user_id( $context, $project_id );

	$v = mankai_portal_email_events_live_client_values( $context, $project_id, $user_id );

	// A4-07: back-fill session / gallery values for callers that only pass an
	// entity id (the workflow engine). A value the caller supplied always wins.
	$context = mankai_portal_email_events_live_backfill_context( $context );

	$v     = array_merge( $v, mankai_portal_email_events_live_billing_values( $context, $project_id ), mankai_portal_email_events_live_text_values( $context ) );
	$links = mankai_portal_email_events_live_default_links( $project_id );
	$v     = array_merge( $v, mankai_portal_email_events_live_sign_values( $context, $links['project_url'] ) );
	$v     = array_merge( $v, mankai_portal_email_events_live_link_values( $context, $links['portal_url'], $links['project_url'] ) );
	$v     = array_merge( $v, mankai_portal_email_events_live_invoice_values( $context, $project_id, $v['portal_url'] ) );

	return array_merge(
		mankai_portal_email_events_live_core_tags( $context, $v ),
		mankai_portal_email_events_live_extra_tags( $context, $v, $project_id, $user_id )
	);
}

/**
 * Support address shown to clients, resolved from email settings.
 *
 * @return string Email address or ''.
 */
function mankai_portal_email_events_get_support_email_value() {
	$cfg   = mankai_portal_email_events_get_config();
	$email = sanitize_email( (string) ( $cfg['global']['support_email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		$email = sanitize_email( (string) ( $cfg['global']['default_reply_to'] ?? '' ) );
	}
	if ( ! is_email( $email ) ) {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	}
	return is_email( $email ) ? $email : '';
}

function mankai_portal_email_events_prepare_merge_data( $event_key, $context = array(), $is_test = false ) {
	$base = (array) apply_filters( 'mankai_portal_email_events_live_merge_data', mankai_portal_email_events_get_live_merge_data( $context ), (array) $context, (string) $event_key );
	if ( $is_test ) {
		$base = array_merge( $base, mankai_portal_email_events_get_test_merge_data( $event_key ) );
	}

	$all_tags = mankai_portal_email_events_get_all_merge_tags();
	$out      = array();
	foreach ( $all_tags as $tag ) {
		$out[ $tag ] = isset( $base[ $tag ] ) ? (string) $base[ $tag ] : '';
	}

	return $out;
}

/**
 * Fill an email's merge tags.
 *
 * "{{session_type}} session" read "Senior Portrait Session session" once {{session_type}} became the
 * type's own name, which usually ends in "Session": that word after the tag is dropped then, in
 * whatever wording a studio saved. "sessions" and other type names are left alone.
 *
 * @param string $template   Text with {{tags}}.
 * @param array  $merge_data Tag => value.
 * @return string
 */
function mankai_portal_email_events_replace_merge_tags( $template, $merge_data ) {
	$template = (string) $template;
	if ( '' === $template || ! is_array( $merge_data ) || empty( $merge_data ) ) {
		return $template;
	}

	$type = isset( $merge_data['session_type'] ) ? trim( html_entity_decode( (string) $merge_data['session_type'], ENT_QUOTES, 'UTF-8' ) ) : '';
	if ( '' !== $type && preg_match( '/\bsession$/i', $type ) ) {
		$template = (string) preg_replace( '/(\{\{session_type\}\}(?:\s*<\/(?:strong|b|em|i|span)>)*)\s+session\b/i', '$1', $template );
	}

	$replace = array();
	foreach ( $merge_data as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key ) {
			continue;
		}
		$replace[ '{{' . $key . '}}' ] = (string) $value;
	}

	return strtr( $template, $replace );
}

/**
 * EMAIL-003: escape merge values for insertion into HTML body context.
 *
 * Plain-text values are entity-escaped so markup inside project titles,
 * client names, notes, etc. can never become live HTML in outbound mail.
 * The few fields that intentionally carry limited HTML (sanitized with
 * wp_kses_post at build time) are re-filtered instead of escaped.
 *
 * @param array $merge_data Raw merge map.
 * @return array Escaped merge map.
 */
function mankai_portal_email_events_escape_merge_values_for_html( $merge_data ) {
	if ( ! is_array( $merge_data ) ) {
		return array();
	}

	/**
	 * Merge keys allowed to contain (kses-filtered) HTML in the email body.
	 *
	 * @param string[] $keys Trusted-HTML merge keys.
	 */
	$html_allowed = (array) apply_filters(
		'mankai_portal_email_events_html_merge_keys',
		array(
			'action_item_description',
			'action_item_due',
			'appointment_notes',
			// A4-08: this value is already built as nl2br( esc_html( $plain ) )
			// in mankai_portal_email_events_get_live_merge_data(). Escaping it a
			// second time turned the <br /> that nl2br just produced into
			// &lt;br /&gt;, and the body echoes that raw, so a multi-line
			// reopen reason reached the client with the tag visible as text.
			// The value is entity-safe before it gets here; wp_kses_post keeps
			// the line breaks and cannot re-admit markup from the raw input.
			'action_item_reopen_reason',
		)
	);

	$escaped = array();
	foreach ( $merge_data as $key => $value ) {
		if ( in_array( (string) $key, $html_allowed, true ) ) {
			$escaped[ $key ] = wp_kses_post( (string) $value );
		} else {
			$escaped[ $key ] = esc_html( (string) $value );
		}
	}
	return $escaped;
}

/**
 * From name, From address and Reply-To for one email: the template's own, then
 * the global email settings, then the site. The name is plain text for the
 * header (a stored "&amp;" became the visible name before).
 *
 * @param array<string,mixed> $event_cfg  Template config.
 * @param array<string,mixed> $global_cfg Global email settings.
 * @return array{from_name:string,from_email:string,reply_to:string}
 */
function mankai_portal_email_events_resolve_sender( $event_cfg, $global_cfg ) {
	$event_cfg  = is_array( $event_cfg ) ? $event_cfg : array();
	$global_cfg = is_array( $global_cfg ) ? $global_cfg : array();
	$from_name  = mankai_mail_header_name( (string) ( $event_cfg['from_name'] ?? '' ) );
	$from_email = sanitize_email( (string) ( $event_cfg['from_email'] ?? '' ) );
	$reply_to   = sanitize_email( (string) ( $event_cfg['reply_to'] ?? '' ) );
	if ( '' === $from_name ) {
		$from_name = mankai_mail_header_name( (string) ( $global_cfg['default_from_name'] ?? '' ) );
	}
	if ( ! is_email( $from_email ) ) {
		$from_email = sanitize_email( (string) ( $global_cfg['default_from_email'] ?? '' ) );
	}
	if ( ! is_email( $reply_to ) ) {
		$reply_to = sanitize_email( (string) ( $global_cfg['default_reply_to'] ?? '' ) );
	}
	if ( '' === $from_name ) {
		$from_name = mankai_portal_email_events_get_site_default_from_name();
	}

	return array(
		'from_name'  => $from_name,
		'from_email' => $from_email,
		'reply_to'   => $reply_to,
	);
}

// ─── A4-11: opt-out for notification-class events ─────────────────────────
//
// Transactional mail must NOT carry an unsubscribe link. A receipt, an
// invoice, a document waiting for signature, a password reset or an account
// notice is sent because the recipient did something that obliges us to tell
// them, and letting them "unsubscribe" from those breaks the studio's own
// record-keeping obligations in the other direction. Only recurring nudges
// and funnel mail - things that keep arriving after the interaction is over -
// get the header and the footer link.
//
// Classification (Mankai events; all five wp_* templates are account/security
// mail and stay transactional):
// opt-out  : lead_auto_reply, quote_follow_up, gallery_selection_reminder,
// review_request, questionnaire_reminder
// internal : contact_form_received, quote_changes_requested, quote_declined
// (staff notifications, never the client)
// everything else: transactional.
//
/**
 * Event keys that carry an unsubscribe link and a List-Unsubscribe header.
 *
 * @return string[]
 */
function mankai_portal_email_events_unsubscribable_events() {
	$keys = array(
		'lead_auto_reply',
		'quote_follow_up',
		'gallery_selection_reminder',
		'review_request',
		'questionnaire_reminder',
	);

	/**
	 * Filter which email events are opt-out eligible.
	 *
	 * Adding a transactional key here (a receipt, an invoice, a document to
	 * sign, anything under wp_*) is a compliance mistake, not a feature.
	 *
	 * @param string[] $keys Event keys.
	 */
	return (array) apply_filters( 'mankai_portal_email_events_unsubscribable', $keys );
}

/**
 * @param string $event_key Email event key.
 * @return bool
 */
function mankai_portal_email_events_is_unsubscribable( $event_key ) {
	return in_array( sanitize_key( (string) $event_key ), mankai_portal_email_events_unsubscribable_events(), true );
}

/**
 * Resolve a post ID for request-scope deduplication (event_key + entity).
 *
 * @param array $context Email event context; may include entity_id, session_id, project_id, etc.
 * @return int Post ID or 0 when no single entity applies.
 */
function mankai_portal_email_events_resolve_dedup_entity_id( array $context ) {
	if ( ! empty( $context['entity_id'] ) ) {
		return absint( $context['entity_id'] );
	}
	foreach ( array( 'session_id', 'project_id', 'gallery_id', 'invoice_id', 'lead_id', 'payment_id', 'post_id' ) as $k ) {
		if ( isset( $context[ $k ] ) && '' !== $context[ $k ] && null !== $context[ $k ] ) {
			$id = absint( $context[ $k ] );
			if ( $id ) {
				return $id;
			}
		}
	}
	return 0;
}

function mankai_portal_email_events_send_event( $event_key, $context = array(), $args = array() ) {
	$event_key = sanitize_key( (string) $event_key );
	$defs      = mankai_portal_email_events_get_event_definitions();
	if ( ! isset( $defs[ $event_key ] ) ) {
		return array(
			'ok'      => false,
			'message' => 'Unknown email event key.',
		);
	}

	$config    = mankai_portal_email_events_get_config();
	$event_cfg = mankai_portal_email_events_get_event_config( $event_key, $config );
	$is_test   = ! empty( $args['is_test'] );

	if ( ! $is_test && empty( $event_cfg['enabled'] ) && empty( $args['force'] ) ) {
		return array(
			'ok'      => false,
			'skipped' => true,
			'message' => 'Event is disabled.',
		);
	}

	$recipient = mankai_portal_email_events_send_recipient( $event_key, $context, $config, $is_test );
	if ( is_array( $recipient ) ) {
		return $recipient;
	}

	$subject_template = mankai_portal_email_events_send_subject_template( $event_cfg, $defs[ $event_key ] );
	if ( '' === $subject_template ) {
		return array(
			'ok'      => false,
			'message' => 'Email subject is empty.',
		);
	}

	$unsub = mankai_portal_email_events_send_unsubscribe( $event_key, $recipient, $is_test, $context );
	if ( null !== $unsub['skip'] ) {
		return $unsub['skip'];
	}
	$unsub_url = $unsub['url'];
	$context   = $unsub['context'];

	$merge_data = mankai_portal_email_events_prepare_merge_data( $event_key, $context, $is_test );

	// A4-14: the subject is merged AFTER its last sanitization, so a merge
	// value carrying CR/LF (decline_message is client-typed) would reach the
	// header; mankai_mail_plain_text() turns those into spaces and decodes what a
	// stored title carries ("&amp;", "&#8211;"): a subject is never HTML. An
	// emptied subject sends the stock one (above), the one the Customizer shows.
	$subject                   = mankai_mail_plain_text( mankai_portal_email_events_replace_merge_tags( $subject_template, $merge_data ) );
	$hero_context              = is_array( $context ) ? $context : array();
	$hero_context['event_key'] = $event_key;
	$body                      = mankai_portal_email_build_html( $event_cfg, (array) ( $config['global'] ?? array() ), $merge_data, $hero_context );

	if ( '' === trim( $body ) ) {
		return array(
			'ok'      => false,
			'message' => 'Email body is empty.',
		);
	}

	$duplicate = mankai_portal_email_events_send_duplicate_result( $event_key, $context, $is_test );
	if ( null !== $duplicate ) {
		return $duplicate;
	}

	// The studio sender (plain-text name), a Reply-To the context asks for, and
	// A4-11's one-click pair for the opt-out events only (sender.php).
	$headers = mankai_portal_email_events_send_headers( $event_cfg, (array) ( $config['global'] ?? array() ), (array) $context, $unsub_url );

	$attachments = mankai_portal_email_events_send_attachments( $context );

	// Routed through mankai_mail() so every transactional event is SMTP-aware and lands in mankai_mail_log.
	// No retry here (the workflow engine owns it). The call stays in this function: the log names its caller.
	if ( function_exists( 'mankai_mail' ) ) {
		$sent = mankai_mail( $recipient, $subject, $body, mankai_portal_email_events_send_mail_args( $event_key, $headers, $attachments, $context ) );
	} else {
		$sent = wp_mail( $recipient, $subject, $body, $headers, $attachments );
	}

	return mankai_portal_email_events_send_finish( $event_key, $recipient, $sent, $is_test, $context );
}

function mankai_portal_email_events_trigger( $event_key, $context = array(), $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( ! array_key_exists( 'is_test', $args ) ) {
		$args['is_test'] = false;
	}
	return mankai_portal_email_events_send_event( $event_key, $context, $args );
}

function mankai_portal_email_events_send_test( $event_key ) {
	return mankai_portal_email_events_send_event( $event_key, array(), array( 'is_test' => true ) );
}


function mankai_portal_wp_email_events_data_get( $data, $key ) {
	$key = (string) $key;
	if ( '' === $key ) {
		return '';
	}

	if ( is_array( $data ) && array_key_exists( $key, $data ) ) {
		return $data[ $key ];
	}

	if ( is_object( $data ) && isset( $data->{$key} ) ) {
		return $data->{$key};
	}

	return '';
}

function mankai_portal_wp_email_events_build_user_context( $user, $extra = array() ) {
	$user_login = (string) mankai_portal_wp_email_events_data_get( $user, 'user_login' );
	$user_email = (string) mankai_portal_wp_email_events_data_get( $user, 'user_email' );
	$user_name  = (string) mankai_portal_wp_email_events_data_get( $user, 'display_name' );
	$registered = (string) mankai_portal_wp_email_events_data_get( $user, 'user_registered' );

	if ( '' === $user_name ) {
		$user_name = $user_login;
	}

	$context = array(
		'user_login'        => sanitize_text_field( $user_login ),
		'user_email'        => sanitize_email( $user_email ),
		'user_display_name' => sanitize_text_field( $user_name ),
		'user_registered'   => sanitize_text_field( $registered ),
		'login_url'         => wp_login_url(),
		'lost_password_url' => wp_lostpassword_url(),
	);

	if ( is_array( $extra ) && ! empty( $extra ) ) {
		$context = array_merge( $context, $extra );
	}

	return $context;
}

function mankai_portal_wp_email_events_get_password_reset_url( $key, $user_login ) {
	$key        = (string) $key;
	$user_login = (string) $user_login;
	return network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user_login ), 'login' );
}

function mankai_portal_wp_email_events_apply_to_email_array( $event_key, $email, $context = array() ) {
	if ( ! is_array( $email ) ) {
		return $email;
	}

	$compiled = mankai_portal_wp_email_events_prepare_compiled_template( $event_key, $context, false );
	if ( empty( $compiled['ok'] ) ) {
		return $email;
	}

	// The four emails this builds are HTML, and core sends each subject through
	// sprintf(): plain text with "%" doubled (sender.php).
	$email['subject'] = mankai_portal_wp_email_events_core_subject( (string) $compiled['subject'] );
	$email['message'] = (string) $compiled['body'];
	$email['headers'] = mankai_portal_wp_email_events_merge_headers( $email['headers'] ?? array(), array_merge( mankai_portal_wp_email_events_build_headers( true ), array( mankai_portal_wp_email_events_log_header( $event_key ) ) ) );
	return $email;
}

function mankai_portal_wp_email_events_filter_new_user_admin_email( $email, $user, $blogname ) {
	$context = mankai_portal_wp_email_events_build_user_context( $user );
	return mankai_portal_wp_email_events_apply_to_email_array( 'wp_new_user_notification_email_admin', $email, $context );
}

function mankai_portal_wp_email_events_filter_new_user_email( $email, $user, $blogname ) {
	$set_password_url = mankai_portal_wp_email_events_extract_first_url( (string) ( $email['message'] ?? '' ) );
	if ( '' === $set_password_url ) {
		$set_password_url = wp_lostpassword_url();
	}
	$context = mankai_portal_wp_email_events_build_user_context(
		$user,
		array(
			'set_password_url' => $set_password_url,
			'reset_url'        => $set_password_url,
		)
	);

	return mankai_portal_wp_email_events_apply_to_email_array( 'wp_new_user_notification_email', $email, $context );
}

function mankai_portal_wp_email_events_filter_retrieve_password_title( $title, $user_login, $user_data ) {
	$event_cfg = mankai_portal_wp_email_events_get_event_config( 'wp_retrieve_password' );
	if ( empty( $event_cfg['enabled'] ) ) {
		return $title;
	}

	$context  = mankai_portal_wp_email_events_build_user_context(
		$user_data,
		array( 'user_login' => sanitize_text_field( (string) $user_login ) )
	);
	$compiled = mankai_portal_wp_email_events_prepare_compiled_template( 'wp_retrieve_password', $context, false );
	if ( empty( $compiled['ok'] ) ) {
		return $title;
	}

	// Plain text: core decodes only &amp; &lt; &gt; after this filter.
	$GLOBALS['mankai_portal_wp_email_events_pending_reset'] = array(
		'user_login' => sanitize_text_field( (string) $user_login ),
		'user_email' => sanitize_email( (string) ( $context['user_email'] ?? '' ) ),
		'subject'    => mankai_mail_plain_text( (string) $compiled['subject'] ),
		'expires'    => time() + 120,
	);
	return $GLOBALS['mankai_portal_wp_email_events_pending_reset']['subject'];
}

function mankai_portal_wp_email_events_filter_retrieve_password_message( $message, $key, $user_login, $user_data ) {
	$event_cfg = mankai_portal_wp_email_events_get_event_config( 'wp_retrieve_password' );
	if ( empty( $event_cfg['enabled'] ) ) {
		return $message;
	}

	$reset_url = mankai_portal_wp_email_events_get_password_reset_url( $key, $user_login );
	$context   = mankai_portal_wp_email_events_build_user_context(
		$user_data,
		array(
			'user_login' => sanitize_text_field( (string) $user_login ),
			'reset_url'  => $reset_url,
		)
	);
	$compiled  = mankai_portal_wp_email_events_prepare_compiled_template( 'wp_retrieve_password', $context, false );
	if ( empty( $compiled['ok'] ) ) {
		return $message;
	}

	$pending = isset( $GLOBALS['mankai_portal_wp_email_events_pending_reset'] ) && is_array( $GLOBALS['mankai_portal_wp_email_events_pending_reset'] )
		? $GLOBALS['mankai_portal_wp_email_events_pending_reset']
		: array();

	$user_email = sanitize_email( (string) ( $context['user_email'] ?? '' ) );
	if ( ! $user_email && ! empty( $pending['user_email'] ) ) {
		$user_email = sanitize_email( (string) $pending['user_email'] );
	}

	// The HTML body needs these headers: the reset filter (or, failing that,
	// the wp_mail filter) recognises this email by its key (sender.php).
	$GLOBALS['mankai_portal_wp_email_events_pending_wp_mail'] = array(
		'to'      => $user_email,
		'subject' => mankai_mail_plain_text( (string) $compiled['subject'] ),
		'key'     => (string) $key,
		'headers' => array_merge( mankai_portal_wp_email_events_build_headers( true ), array( mankai_portal_wp_email_events_log_header( 'wp_retrieve_password' ) ) ),
		'expires' => time() + 120,
	);
	unset( $GLOBALS['mankai_portal_wp_email_events_pending_reset'] );
	return (string) $compiled['body'];
}

function mankai_portal_wp_email_events_filter_password_change_email( $email, $user, $userdata ) {
	$context = mankai_portal_wp_email_events_build_user_context( $user );
	return mankai_portal_wp_email_events_apply_to_email_array( 'wp_password_change_email', $email, $context );
}

function mankai_portal_wp_email_events_filter_email_change_email( $email, $user, $userdata ) {
	$context = mankai_portal_wp_email_events_build_user_context(
		$user,
		array(
			'previous_email' => (string) mankai_portal_wp_email_events_data_get( $userdata, 'user_email' ),
			'new_email'      => (string) mankai_portal_wp_email_events_data_get( $user, 'user_email' ),
		)
	);
	return mankai_portal_wp_email_events_apply_to_email_array( 'wp_email_change_email', $email, $context );
}

function mankai_portal_wp_email_events_normalize_recipients( $to ) {
	if ( is_array( $to ) ) {
		$list = array();
		foreach ( $to as $item ) {
			$email = sanitize_email( (string) $item );
			if ( is_email( $email ) ) {
				$list[] = $email;
			}
		}
		return $list;
	}

	$raw   = (string) $to;
	$parts = array_map( 'trim', explode( ',', $raw ) );
	$list  = array();
	foreach ( $parts as $item ) {
		$email = sanitize_email( (string) $item );
		if ( is_email( $email ) ) {
			$list[] = $email;
		}
	}
	return $list;
}

/**
 * Last stop before PHPMailer: the studio sender on a compiled password reset
 * that reached wp_mail() without the reset filter (matched by plain-text
 * subject or by its reset key, sender.php), and never an HTML document sent
 * as text/plain, whoever built it.
 *
 * @param array<string,mixed> $args wp_mail() arguments.
 * @return array<string,mixed>
 */
function mankai_portal_wp_email_events_filter_wp_mail( $args ) {
	if ( ! is_array( $args ) ) {
		return $args;
	}
	$pending = mankai_portal_wp_email_events_take_pending_reset( $args );
	if ( $pending ) {
		$args['headers'] = mankai_portal_wp_email_events_merge_headers( $args['headers'] ?? array(), $pending['headers'] ?? array() );
	}
	return mankai_portal_wp_email_events_html_content_type( $args );
}

// ============================================================================
// AJAX: Live Email Preview
// ============================================================================

add_action( 'wp_ajax_mankai_portal_email_preview', 'mankai_portal_ajax_email_preview' );
function mankai_portal_ajax_email_preview() {
	check_ajax_referer( 'mankai_portal_email_preview_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
	}

	/*
	 * [ELB-B] The event key. Without it the assembler cannot tell a studio
	 * template from one of the five wp_* account and security templates, and
	 * previewed every one of them through the studio layout. Live sends were
	 * always correct - they pass the key - so this was preview-only, but a
	 * password reset that looks draggable on screen is a promise the product
	 * does not keep.
	 */
	$event_key = isset( $_POST['event_key'] ) ? sanitize_key( (string) wp_unslash( $_POST['event_key'] ) ) : '';

	$posted    = isset( $_POST['event_cfg'] ) && is_array( $_POST['event_cfg'] ) ? wp_unslash( $_POST['event_cfg'] ) : mankai_portal_email_events_preview_saved_fields( $event_key ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised below, one by one.
	$event_cfg = mankai_portal_email_events_preview_clean_fields( $posted );

	$global_cfg = mankai_portal_email_events_get_config();
	$global     = (array) ( $global_cfg['global'] ?? array() );
	$merge_data = array_merge(
		mankai_portal_email_events_get_test_merge_data(),
		mankai_portal_wp_email_events_get_test_merge_data()
	);

	$html = mankai_portal_email_build_html( $event_cfg, $global, $merge_data, array( 'event_key' => $event_key ) );
	wp_send_json_success( array( 'html' => $html ) );
}

// The payment receipt and its retry worker (it loads money-mail-context.php,
// the amounts and dates of every money email), send_event()'s once-per-request
// guard, and stock text changed after a studio saved its settings.
require_once __DIR__ . '/src/features/email-events/payment-receipt.php';
require_once __DIR__ . '/src/features/email-events/request-dedup.php';
require_once __DIR__ . '/src/features/email-events/saved-stock-text-upgrade.php';

/**
 * Normalize a session status slug for cancel detection.
 *
 * @param mixed $status Raw status.
 * @return string
 */
function mankai_portal_email_events_normalize_session_status( $status ) {
	$slug = sanitize_key( (string) $status );
	if ( function_exists( 'mankai_portal_normalize_session_status_slug' ) ) {
		$slug = mankai_portal_normalize_session_status_slug( $slug );
	}
	return $slug;
}

// What the session emails print and the studio's own address.
require_once __DIR__ . '/src/features/email-events/session-mail-values.php';
require_once __DIR__ . '/src/features/email-events/studio-address.php';

/**
 * Shared client + session context for booking lifecycle mail, with what mankai_portal_session_mail_values() prints.
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_email_events_session_mail_context( $session_id ) {
	$session_id = absint( $session_id );
	$owner_id   = $session_id ? (int) get_post_meta( $session_id, 'mankai_client_user_id', true ) : 0;
	$user       = $owner_id ? get_userdata( $owner_id ) : null;
	$session    = $session_id ? get_post( $session_id ) : null;
	if ( ! $user || ! $user->user_email || ! $session ) {
		return null;
	}
	$context = array(
		'project_id'          => $session_id,
		'session_id'          => $session_id,
		'_override_recipient' => $user->user_email,
		'client_name'         => '' !== (string) $user->first_name ? $user->first_name : $user->display_name,
		'client_email'        => $user->user_email,
		'session_name'        => $session->post_title,
		'account_url'         => function_exists( 'mankai_portal_get_dashboard_url' ) ? (string) mankai_portal_get_dashboard_url() : '',
	);
	return function_exists( 'mankai_portal_session_mail_values' ) ? array_merge( $context, mankai_portal_session_mail_values( $session_id ) ) : $context;
}

/**
 * Tell the client their session's status changed, except a cancel (its own email, below) and "Payment pending"
 * with the payment_pending flag set: a paid checkout whose payment couldn't be saved, which the studio is told about.
 *
 * @param int    $session_id Session post ID.
 * @param string $new_status New status.
 */
function mankai_portal_email_events_maybe_send_session_status_change( $session_id, $new_status ) {
	$slug = mankai_portal_email_events_normalize_session_status( $new_status );
	if ( in_array( $slug, array( 'cancelled', 'canceled' ), true ) || ( 'payment_pending' === $slug && get_post_meta( absint( $session_id ), 'mankai_payment_pending', true ) ) ) {
		return;
	}
	$context = mankai_portal_email_events_session_mail_context( $session_id );
	if ( ! $context ) {
		return;
	}
	$context['status_label'] = function_exists( 'mankai_get_session_status_label' )
		? mankai_get_session_status_label( $new_status )
		: ucfirst( (string) $new_status );

	mankai_portal_email_events_trigger( 'session_status_change', $context );
}

function mankai_portal_email_events_maybe_send_booking_canceled( $session_id, $new_status ) {
	$slug = mankai_portal_email_events_normalize_session_status( $new_status );
	if ( ! in_array( $slug, array( 'cancelled', 'canceled' ), true ) ) {
		return;
	}

	$context = mankai_portal_email_events_session_mail_context( $session_id );
	if ( ! $context ) {
		return;
	}

	mankai_portal_email_events_trigger( 'booking_canceled', $context );
}

/**
 * The session moved: the client's email gives the new and the old date and start time, as the site writes them.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string,string> $before     Previous date/time.
 * @param array<string,string> $after      New date/time.
 */
function mankai_portal_email_events_maybe_send_booking_rescheduled( $session_id, $before = array(), $after = array() ) {
	$context = mankai_portal_email_events_session_mail_context( $session_id );
	if ( ! $context ) {
		return;
	}
	foreach ( array( array( '', $after ), array( 'previous_', $before ) ) as list( $prefix, $snap ) ) {
		$date = is_array( $snap ) ? (string) ( $snap['session_date'] ?? '' ) : '';
		$time = is_array( $snap ) ? (string) ( $snap['session_time'] ?? '' ) : '';
		// Where only these functions are loaded (isolated tests): the date label, the time as stored.
		$when = function_exists( 'mankai_portal_session_mail_when' ) ? mankai_portal_session_mail_when( $date, $time ) : array(
			'date' => mankai_portal_email_events_normalize_date_label( $date ),
			'time' => sanitize_text_field( $time ),
		);

		$context[ $prefix . 'session_date' ] = $when['date'];
		$context[ $prefix . 'session_time' ] = $when['time'];
	}
	mankai_portal_email_events_trigger( 'booking_rescheduled', $context );
}

/**
 * Tell the client about a refund, once per refund.
 *
 * @param int    $payment_id    Payment post ID.
 * @param int    $entity_id     Session or project ID.
 * @param float  $refund_amount This refund amount.
 * @param string $gateway       stripe|paypal.
 */
function mankai_portal_email_events_maybe_send_refund_issued( $payment_id, $entity_id, $refund_amount, $gateway = '' ) {
	unset( $gateway );
	$payment_id = absint( $payment_id );
	$entity_id  = absint( $entity_id );
	if ( ! $payment_id ) {
		return;
	}

	$dedup = '_mankai_refund_issued_sent_' . $payment_id . '_' . md5( (string) $refund_amount . '|' . (string) get_post_meta( $payment_id, 'mankai_stripe_refund_total', true ) . '|' . (string) get_post_meta( $payment_id, 'mankai_paypal_refund_total', true ) );
	if ( get_transient( $dedup ) ) {
		return;
	}
	set_transient( $dedup, 1, 5 * MINUTE_IN_SECONDS );

	$user_id = (int) get_post_meta( $payment_id, 'mankai_client_user_id', true );
	if ( ! $user_id && $entity_id ) {
		$user_id = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
	}
	$user = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user || ! $user->user_email ) {
		return;
	}

	// The refund and today's date go in raw (money-mail-context.php), the invoice
	// facts only when the refunded payment was on that invoice; once per refund.
	$context               = mankai_portal_email_events_payment_mail_context( $payment_id, $entity_id, (float) $refund_amount, mankai_portal_email_events_mail_day( current_time( 'mysql' ) ), $user );
	$context['_dedup_key'] = $dedup;
	mankai_portal_email_events_trigger( 'refund_issued', $context );
}

/**
 * The inquiry auto-reply, sent only to a person who wrote in themselves, once a day at most per lead: from the
 * contact form's hook (below), and for a booking-app inquiry without an appointment (mankai_bf_send_confirmation_email();
 * one with an appointment gets its booking confirmation). Lead creation is hooked here too and sends nothing: leads
 * staff add, calendar quick-adds and chat visitors never wrote in. Automated mail (a no-reply address, or 'email_headers' that say so) is never answered.
 *
 * @param int                 $lead_id Lead post ID.
 * @param array<string,mixed> $data    'contact_form' => true when they wrote in themselves, and their 'email' and 'name'.
 */
function mankai_portal_email_events_maybe_send_lead_auto_reply( $lead_id, $data ) {
	$lead_id = absint( $lead_id );
	$email   = is_array( $data ) && ! empty( $data['contact_form'] ) ? sanitize_email( (string) ( $data['email'] ?? '' ) ) : '';
	$sent_at = $lead_id ? absint( get_post_meta( $lead_id, '_mankai_lead_auto_reply_sent_at', true ) ) : 0;
	if ( ! $lead_id || ! is_email( $email ) || time() - $sent_at < DAY_IN_SECONDS || ( function_exists( 'mankai_conv_automated_mail_reason' ) && '' !== mankai_conv_automated_mail_reason( $email, $data['email_headers'] ?? array() ) ) ) {
		return;
	}
	$name   = mankai_mail_plain_text( (string) ( $data['name'] ?? '' ) );
	$result = mankai_portal_email_events_trigger(
		'lead_auto_reply',
		array(
			'lead_id'             => $lead_id,
			'_override_recipient' => $email,
			'client_name'         => '' !== $name ? $name : __( 'there', 'mankai-crm' ),
			'client_email'        => $email,
		)
	);
	if ( ! empty( $result['ok'] ) ) {
		update_post_meta( $lead_id, '_mankai_lead_auto_reply_sent_at', time() );
	}
}

/**
 * Someone sent the contact form: the inquiry auto-reply goes to them.
 *
 * @param int    $lead_id   Lead post ID.
 * @param string $email     The sender's email.
 * @param array  $fields    The form's answers (cf_name is the sender's name).
 * @param string $form_mode Form mode.
 */
function mankai_portal_email_events_maybe_send_lead_auto_reply_contact( $lead_id, $email, $fields, $form_mode ) {
	unset( $form_mode );
	$name = is_array( $fields ) ? trim( (string) ( $fields['cf_name'] ?? '' ) ) : '';
	mankai_portal_email_events_maybe_send_lead_auto_reply(
		$lead_id,
		array(
			'contact_form' => true,
			'email'        => $email,
			'name'         => '' !== $name ? $name : get_post_field( 'post_title', absint( $lead_id ), 'raw' ),
		)
	);
}

add_action( 'init', 'mankai_portal_email_events_register_runtime_hooks', 30 );
function mankai_portal_email_events_register_runtime_hooks() {
	add_action( 'mankai_portal_payment_recorded', 'mankai_portal_email_events_on_payment_recorded', 20, 3 );
	add_action( 'save_post_' . MANKAI_PORTAL_PAYMENT_CPT, 'mankai_portal_email_events_on_payment_post_save', 20, 3 );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_email_events_run_session_reminders', 31 );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_email_events_run_quote_follow_ups', 32 );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_email_events_run_document_sign_reminders', 33 );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_email_events_run_gallery_selection_reminders', 34 );
	add_action( 'mankai_portal_webhook_cron', 'mankai_portal_email_events_run_questionnaire_reminders', 36 );

	add_filter( 'wp_new_user_notification_email_admin', 'mankai_portal_wp_email_events_filter_new_user_admin_email', 20, 3 );
	add_filter( 'wp_new_user_notification_email', 'mankai_portal_wp_email_events_filter_new_user_email', 20, 3 );
	add_filter( 'retrieve_password_title', 'mankai_portal_wp_email_events_filter_retrieve_password_title', 20, 3 );
	add_filter( 'retrieve_password_message', 'mankai_portal_wp_email_events_filter_retrieve_password_message', 20, 4 );
	add_filter( 'password_change_email', 'mankai_portal_wp_email_events_filter_password_change_email', 20, 3 );
	add_filter( 'email_change_email', 'mankai_portal_wp_email_events_filter_email_change_email', 20, 3 );
	add_filter( 'wp_mail', 'mankai_portal_wp_email_events_filter_wp_mail', 999, 1 );

	add_action( 'admin_notices', 'mankai_portal_email_failure_admin_notice' );

	add_action( 'mankai_portal_payment_recorded', 'mankai_portal_email_events_maybe_send_payment_receipt', 25, 3 );
	add_action( 'mankai_portal_refund_recorded', 'mankai_portal_email_events_maybe_send_refund_issued', 25, 4 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_portal_email_events_maybe_send_session_status_change', 20, 2 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_portal_email_events_maybe_send_booking_canceled', 21, 2 );
	add_action( 'mankai_portal_session_rescheduled', 'mankai_portal_email_events_maybe_send_booking_rescheduled', 20, 3 );
	add_action( 'mankai_portal_lead_created', 'mankai_portal_email_events_maybe_send_lead_auto_reply', 20, 2 );
	add_action( 'mankai_portal_contact_form_submitted', 'mankai_portal_email_events_maybe_send_lead_auto_reply_contact', 20, 4 );
}

function mankai_portal_email_failure_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || false === strpos( (string) $screen->id, 'cp-ledger-portal' ) ) {
		return;
	}
	$fail_count = (int) get_transient( 'mankai_portal_email_fail_count' );
	if ( $fail_count < 3 ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Mankai CRM - Email Delivery Issue', 'mankai-crm' ) . '</strong><br>';
	/* translators: %s: how many emails failed to send in the last 24 hours. */
	echo esc_html( sprintf( _n( '%s email has failed to send in the last 24 hours.', '%s emails have failed to send in the last 24 hours.', $fail_count, 'mankai-crm' ), number_format_i18n( $fail_count ) ) ) . ' ';
	echo esc_html__( 'Your server may not be configured for email delivery. Consider installing an SMTP plugin (e.g., WP Mail SMTP) to ensure reliable delivery.', 'mankai-crm' );
	echo '</p></div>';
}

function mankai_portal_email_events_on_payment_recorded( $payment_post_id, $project_id, $user_id ) {
	$payment_post_id = absint( $payment_post_id );
	$project_id      = absint( $project_id );

	if ( ! $payment_post_id || ! $project_id ) {
		return;
	}

	mankai_portal_email_events_maybe_send_installment_paid_in_full( $project_id, $payment_post_id );
}

function mankai_portal_email_events_on_payment_post_save( $post_id, $post, $update ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	if ( ! ( $post instanceof WP_Post ) || MANKAI_PORTAL_PAYMENT_CPT !== $post->post_type ) {
		return;
	}

	$status = sanitize_text_field( (string) get_post_meta( $post_id, 'mankai_payment_status', true ) );
	if ( 'completed' !== strtolower( $status ) ) {
		return;
	}

	$project_id = absint( get_post_meta( $post_id, 'mankai_project_id', true ) );
	if ( ! $project_id ) {
		return;
	}

	$fingerprint = implode(
		'|',
		array(
			$project_id,
			mankai_portal_round_money( mankai_portal_payment_get_net_applied_amount( $post_id ) ),
			sanitize_text_field( (string) get_post_meta( $post_id, 'mankai_paid_at', true ) ),
		)
	);

	$last_fingerprint = sanitize_text_field( (string) get_post_meta( $post_id, 'mankai_email_events_payment_fingerprint', true ) );
	if ( $fingerprint && $fingerprint === $last_fingerprint ) {
		return;
	}

	update_post_meta( $post_id, 'mankai_email_events_payment_fingerprint', $fingerprint );
	mankai_portal_email_events_maybe_send_installment_paid_in_full( $project_id, $post_id );
}

/**
 * Tell the client a payment-plan invoice is paid in full, once per payment that paid it off.
 *
 * @param int $project_id      Session or invoice post ID.
 * @param int $payment_post_id The payment just recorded or saved (0 = none named).
 * @return void
 */
function mankai_portal_email_events_maybe_send_installment_paid_in_full( $project_id, $payment_post_id = 0 ) {
	$project_id = absint( $project_id );
	// Only a payment on this invoice's balance can pay it off: prints or gallery extras filed under a paid session can't.
	if ( ! $project_id || ( $payment_post_id && ! mankai_portal_email_events_payment_is_on_invoice( $payment_post_id, $project_id ) ) ) {
		return;
	}

	if ( function_exists( 'mankai_portal_project_get_billing_mode' ) && 'milestones' === mankai_portal_project_get_billing_mode( $project_id ) ) {
		return;
	}

	$mode = mankai_portal_get_payment_mode( $project_id );
	if ( 'deposit_and_plan' !== $mode ) {
		return;
	}

	$remaining = mankai_portal_calc_remaining( mankai_portal_email_events_reread_ledger( $project_id ) );
	if ( $remaining > MANKAI_PORTAL_TOLERANCE ) {
		delete_post_meta( $project_id, 'mankai_email_events_installment_paid_full_key' );
		return;
	}

	$dedupe_key = $payment_post_id ? 'payment-' . absint( $payment_post_id ) : 'paid-full';
	$last_key   = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_email_events_installment_paid_full_key', true ) );
	if ( $dedupe_key === $last_key ) {
		return;
	}

	$paid_amount  = $payment_post_id ? mankai_portal_payment_get_net_applied_amount( $payment_post_id ) : 0.0;
	$payment_date = mankai_portal_email_events_mail_day( $payment_post_id ? get_post_meta( $payment_post_id, 'mankai_paid_at', true ) : '' );

	$result = mankai_portal_email_events_trigger(
		'installment_paid_in_full',
		array(
			'project_id'        => $project_id,
			'paid_amount'       => $paid_amount,
			'payment_date'      => $payment_date,
			'amount_due'        => 0,
			'remaining_balance' => 0,
		)
	);

	if ( ! empty( $result['ok'] ) || ! empty( $result['skipped'] ) ) {
		update_post_meta( $project_id, 'mankai_email_events_installment_paid_full_key', $dedupe_key );
	}
}

// EMV-01: cp_portal_email_events_on_project_update_added(),
// cp_portal_email_events_maybe_send_manual_update_email() and
// cp_portal_email_events_maybe_send_status_change_email() were removed here,
// together with the 'mankai_portal_project_update_added' subscription that drove
// the first one. They sent only 'manual_project_update_published',
// 'project_status_change' and 'project_completed', all three of which are gone.

// ── Cron: scheduled reminder emails ──────────────────────────────
// The session reminder, the quote follow-up, the contract and gallery selection reminders are in
// src/features/email-events/scheduled-reminders.php, the questionnaire reminders in
// src/shared/questionnaire-emails.php and the review request in src/features/website/review-request.php.
// mankai_portal_email_events_register_runtime_hooks() hooks them.
require_once __DIR__ . '/src/features/email-events/scheduled-reminders.php';
