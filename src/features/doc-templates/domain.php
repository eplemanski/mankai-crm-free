<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/modules.php';
require_once __DIR__ . '/signing-evidence.php';
require_once __DIR__ . '/session-documents.php';
require_once dirname( __DIR__, 2 ) . '/shared/document-instance.php';

/**
 * Whether the current user may manage document templates (site-wide library) and related AJAX.
 * Templates live in one option (`mankai_portal_document_templates`) so all permitted users share the same list.
 *
 * On upgrade, `mankai_manage_document_templates` is added to Administrator and to every role that
 * already has `manage_options`. You may assign only this cap for delegated editors; they can use
 * `admin.php?page=mankai-crm-menu-doc-templates` if the top-level CRM menu is hidden. The staff
 * portal (`/mkportal/`) still requires `manage_options` unless extended separately.
 *
 * @return bool
 */
function mankai_portal_user_can_manage_document_templates() {
	$cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';
	return current_user_can( $cap ) || current_user_can( 'manage_options' );
}

/**
 * Register the document-templates capability and mirror it onto roles that already have `manage_options`.
 */
function mankai_portal_register_document_template_capabilities() {
	$cap = defined( 'MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES' ) ? MANKAI_PORTAL_CAP_MANAGE_DOCUMENT_TEMPLATES : 'mankai_manage_document_templates';

	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( $cap ) ) {
		$admin->add_cap( $cap );
	}

	$v = (int) get_option( 'mankai_portal_doc_cap_migrate_v', 0 );
	if ( $v < 1 ) {
		foreach ( wp_roles()->roles as $role_name => $_r ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( 'manage_options' ) && ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
		update_option( 'mankai_portal_doc_cap_migrate_v', 1, true );
	}
}

add_action( 'init', 'mankai_portal_register_document_template_capabilities', 5 );

// ====== TEMPLATE STORAGE ======

/**
 * Returns the stored document templates.
 *
 * @return array Template rows, or an empty array when none are stored.
 */
function mankai_portal_doc_get_templates() {
	$raw = get_option( MANKAI_PORTAL_OPT_DOC_TEMPLATES, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Saves the document template list.
 *
 * @param array $templates Template rows.
 * @return void No value is returned.
 */
function mankai_portal_doc_save_templates( $templates ) {
	$templates = is_array( $templates ) ? array_values( $templates ) : array();
	update_option( MANKAI_PORTAL_OPT_DOC_TEMPLATES, $templates, false );
}

/**
 * Returns one stored document template by id.
 *
 * @param string $template_id Template id.
 * @return array|null Template row, or null when the id is empty or unknown.
 */
function mankai_portal_doc_get_template( $template_id ) {
	$template_id = strtolower( trim( (string) $template_id ) );
	if ( '' === $template_id ) {
		return null;
	}
	$templates = mankai_portal_doc_get_templates();
	foreach ( $templates as $t ) {
		if ( isset( $t['id'] ) && strtolower( $t['id'] ) === $template_id ) {
			return $t;
		}
	}
	return null;
}

/**
 * Sanitizes a raw document template into stored fields.
 *
 * @param array $raw Submitted template fields.
 * @return array Sanitized template fields.
 */
function mankai_portal_doc_sanitize_template( $raw ) {
	return array(
		'id'         => sanitize_key( (string) ( $raw['id'] ?? '' ) ),
		'title'      => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
		'body'       => wp_kses_post( (string) ( $raw['body'] ?? '' ) ),
		'category'   => sanitize_key( (string) ( $raw['category'] ?? 'general' ) ),
		'created_at' => sanitize_text_field( (string) ( $raw['created_at'] ?? '' ) ),
		'updated_at' => sanitize_text_field( (string) ( $raw['updated_at'] ?? '' ) ),
	);
}

/**
 * Builds a unique document template id.
 *
 * @return string Template id.
 */
function mankai_portal_doc_generate_id() {
	return 'tpl_' . substr( md5( wp_generate_password( 24, true, true ) . microtime() ), 0, 12 );
}

// ====== MACRO ENGINE ======

/**
 * Returns the built-in document macro keys.
 *
 * @param string $mode Macro mode passed through to the key list.
 * @return array Built-in macro keys.
 */
function mankai_portal_doc_get_builtin_macros( $mode = '' ) {
	return mankai_portal_doc_macro_keys( null, $mode );
}

/**
 * Resolve a client's phone number from the common user-meta fallback chain.
 *
 * @param int $user_id WP user ID.
 * @return string
 */
function mankai_portal_doc_get_client_phone( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}
	$val = mankai_portal_user_phone( $user_id );
	if ( '' === $val ) {
		$val = trim( (string) get_user_meta( $user_id, '_mankai_portal_phone', true ) );
	}
	return sanitize_text_field( $val );
}

/**
 * Resolve a client's mailing address (multi-line) from saved shipping address meta.
 *
 * @param int $user_id WP user ID.
 * @return string Newline-separated address, or empty.
 */
function mankai_portal_doc_get_client_address( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}
	$addr = get_user_meta( $user_id, '_mankai_portal_shipping_address', true );
	if ( ! is_array( $addr ) ) {
		return '';
	}

	$parts = array();
	$line1 = trim( (string) ( $addr['line1'] ?? '' ) );
	$line2 = trim( (string) ( $addr['line2'] ?? '' ) );
	if ( '' !== $line1 ) {
		$parts[] = $line1;
	}
	if ( '' !== $line2 ) {
		$parts[] = $line2;
	}

	$city      = trim( (string) ( $addr['city'] ?? '' ) );
	$state     = trim( (string) ( $addr['state'] ?? '' ) );
	$zip       = trim( (string) ( $addr['zip'] ?? '' ) );
	$city_line = trim( $city . ( ( '' !== $city && '' !== $state ) ? ', ' : ' ' ) . $state . ' ' . $zip );
	if ( '' !== $city_line ) {
		$parts[] = $city_line;
	}

	$country = trim( (string) ( $addr['country'] ?? '' ) );
	if ( '' !== $country ) {
		$parts[] = $country;
	}

	return implode( "\n", array_map( 'sanitize_text_field', $parts ) );
}

/**
 * Normalize stored document body HTML for front-end / admin output.
 *
 * Runs wpautop so that plain-text line breaks (legacy content, or content saved
 * while the visual editor was unavailable) are turned into real paragraphs/breaks.
 * wpautop is a no-op around content TinyMCE already wrapped in block-level tags, so
 * existing rich HTML is preserved unchanged.
 *
 * @param string $html Raw body HTML.
 * @return string
 */
function mankai_portal_doc_format_body_html( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}
	return wpautop( $html );
}

/**
 * Replaces merge tags in a document body with live values.
 *
 * @param string $body       Template body or title.
 * @param int    $project_id Session post ID, or 0.
 * @param array  $extra      Extra merge-tag values.
 * @param array  $opts       Replacement options.
 * @return string Body with known tags replaced.
 */
function mankai_portal_doc_resolve_macros( $body, $project_id = 0, $extra = array(), $opts = array() ) {
	$project_id = absint( $project_id );

	$client_name    = '';
	$client_email   = '';
	$client_phone   = '';
	$client_address = '';

	$fee               = '';
	$deposit           = '';
	$retainer_amt      = '';
	$retainer_required = '';
	$deliverables      = '';

	// {{project_name}} is a live alias for the record's title (decision 8.1).
	$project_name = '';

	$session_name       = '';
	$session_date       = '';
	$session_time       = '';
	$session_time_range = '';
	$session_duration   = '';
	$session_location   = '';
	$session_type       = '';
	$session_status     = '';
	$session_total      = '';
	$session_remaining  = '';
	$session_code       = '';

	$generic_total     = '';
	$generic_remaining = '';
	$generic_status    = '';

	if ( $project_id ) {
		$entity_title = get_the_title( $project_id );
		$project_name = $entity_title;
		$client_id    = absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) );

		if ( $client_id ) {
			$user = get_userdata( $client_id );
			if ( $user ) {
				$client_name  = $user->display_name ? $user->display_name : $user->user_login;
				$client_email = apply_filters( 'mankai_portal_doc_client_email', $user->user_email, $client_id );
			}
			$client_phone   = mankai_portal_doc_get_client_phone( $client_id );
			$client_address = mankai_portal_doc_get_client_address( $client_id );
		}

		$total    = function_exists( 'mankai_portal_get_billable_total_amount' )
			? (float) mankai_portal_get_billable_total_amount( $project_id )
			: (float) get_post_meta( $project_id, 'mankai_total_amount', true );
		$currency = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_currency', true ) );
		if ( ! $currency ) {
			$currency = mankai_portal_get_default_currency();
		}

		$total_fmt = mankai_portal_format_money_plain( $total, $currency ); // $1,336.41, as the invoice and the booking page write it.
		$rem_val   = 0.0;
		if ( function_exists( 'mankai_portal_calc_remaining' ) ) {
			$rem_val = (float) mankai_portal_calc_remaining( $project_id );
		}
		$rem_fmt = mankai_portal_format_money_plain( $rem_val, $currency );

		$generic_total     = $total_fmt;
		$generic_remaining = $rem_fmt;
		$fee               = $total_fmt;

		$post_type         = get_post_type( $project_id );
		$is_session_entity = ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type );

		if ( $is_session_entity ) {
			$session_name = $entity_title;
			$raw_date     = (string) get_post_meta( $project_id, 'mankai_session_date', true );
			$raw_time     = (string) get_post_meta( $project_id, 'mankai_session_time', true );
			$dur_min      = absint( get_post_meta( $project_id, 'mankai_session_duration', true ) );

			$session_date = $raw_date ? mankai_portal_client_date_wall( 'long', strtotime( $raw_date ) ) : '';

			if ( $raw_time ) {
				$start_ts     = strtotime( $raw_time );
				$session_time = $start_ts ? mankai_portal_client_date_wall( 'time', $start_ts ) : $raw_time;

				if ( $dur_min > 0 && $start_ts ) {
					$end_ts             = $start_ts + ( $dur_min * 60 );
					$session_time_range = mankai_portal_client_date_wall( 'time', $start_ts ) . ' - ' . mankai_portal_client_date_wall( 'time', $end_ts );
				} else {
					$session_time_range = $session_time;
				}
			}

			$session_duration = mankai_portal_duration_words( $dur_min );
			$session_location = mankai_portal_doc_session_location( $project_id );

			$raw_type     = sanitize_key( (string) get_post_meta( $project_id, 'mankai_session_type', true ) );
			$session_type = mankai_get_session_type_label( $raw_type );
			if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
				$settings  = mankai_portal_get_portal_foundation_settings();
				$st_config = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
				foreach ( $st_config as $st ) {
					if ( sanitize_key( $st['key'] ?? '' ) === $raw_type && ! empty( $st['label'] ) ) {
						$session_type = sanitize_text_field( $st['label'] );
						break;
					}
				}
			}

			$raw_status     = sanitize_key( (string) get_post_meta( $project_id, 'mankai_session_status', true ) );
			$session_status = mankai_get_session_status_label( $raw_status );
			$generic_status = $session_status;

			$session_total     = $total_fmt;
			$session_remaining = $rem_fmt;
			$session_code      = sanitize_text_field( (string) get_post_meta( $project_id, 'mankai_session_code', true ) );

			// Deliverables, deposit, and retainer - from the session's copy of its type + session meta.
			$type_row = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $project_id ) : array();
			$type_row = empty( $type_row ) ? null : $type_row;
			if ( is_array( $type_row ) ) {
				$deliverables = trim( (string) ( $type_row['deliverables_included'] ?? '' ) );
			}

			$dep_val = (float) get_post_meta( $project_id, 'mankai_retainer_amount', true );
			if ( $dep_val <= 0 && is_array( $type_row ) && function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ) {
				$type_dep = mankai_portal_session_type_get_deposit_at_booking( $type_row );
				if ( $type_dep < 0 ) {
					$dep_val = $total; // Pay in full at booking.
				} elseif ( $type_dep > 0 ) {
					$dep_val = $type_dep;
				}
			}
			$deposit           = mankai_portal_format_money_plain( max( 0.0, $dep_val ), $currency ); // No deposit reads $0.00, never an empty gap.
			$retainer_amt      = $deposit;
			$retainer_required = $dep_val > 0 ? __( 'Yes', 'mankai-crm' ) : __( 'No', 'mankai-crm' );
		}
	}

	// Business info
	$business_name  = '';
	$business_email = '';
	$support_email  = '';
	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$cfg            = mankai_portal_email_events_get_config();
		$business_name  = sanitize_text_field( (string) ( $cfg['global']['email_business_name'] ?? '' ) );
		$business_email = sanitize_email( (string) ( $cfg['global']['admin_test_email'] ?? '' ) );
	}
	if ( ! $business_name ) {
		$business_name = get_bloginfo( 'name' );
	}
	$studio_name = $business_name;
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) && function_exists( 'mankai_portal_get_resolved_shell_brand_text' ) ) {
		$foundation = mankai_portal_get_portal_foundation_settings();
		$shell      = is_array( $foundation['shell'] ?? null ) ? $foundation['shell'] : array();
		$brand      = trim( (string) mankai_portal_get_resolved_shell_brand_text( $shell ) );
		if ( '' !== $brand ) {
			$studio_name = sanitize_text_field( $brand );
		}
	}
	if ( ! is_email( $business_email ) ) {
		$business_email = get_option( 'admin_email', '' );
	}
	$support_email = $business_email;

	$map = array(
		// Shared
		'client_name'        => $client_name,
		'client_email'       => $client_email,
		'client_phone'       => $client_phone,
		'client_address'     => $client_address,
		'total'              => $generic_total,
		'fee'                => $fee,
		'deposit'            => $deposit,
		'retainer'           => $retainer_amt,
		'retainer_amount'    => $retainer_amt,
		'retainer_required'  => $retainer_required,
		'deliverables'       => $deliverables,
		'remaining'          => $generic_remaining,
		'status'             => $generic_status,
		'today'              => mankai_portal_client_date_wall( 'long' ),
		'year'               => date_i18n( 'Y' ),
		'site_name'          => get_bloginfo( 'name' ),
		'studio_name'        => $studio_name,
		'business_name'      => $business_name,
		'business_email'     => $business_email,
		'support_email'      => $support_email,

		// Session (photography)
		'session_name'       => $session_name,
		'session_date'       => $session_date,
		'session_time'       => $session_time,
		'session_time_range' => $session_time_range,
		'session_duration'   => $session_duration,
		'session_location'   => $session_location,
		'session_type'       => $session_type,
		'session_status'     => $session_status,
		'session_total'      => $session_total,
		'session_remaining'  => $session_remaining,
		'session_code'       => $session_code,

		// {{project_name}} stays a live alias for the title. The other project tags belonged to retired
		// client projects and resolve to nothing, so saved templates never print a raw {{tag}} (decision 8.10).
		'project_name'       => $project_name,
		'project_summary'    => '',
		'project_scope'      => '',
		'project_total'      => '',
		'project_remaining'  => '',
		'project_min_due'    => '',
		'project_due_date'   => '',
		'project_status'     => '',
		'project_code'       => '',
	);

	$map = array_merge( $map, (array) $extra );
	$map = apply_filters( 'mankai_portal_doc_macro_values', $map, $project_id );

	if ( ! empty( $opts['preserve_empty'] ) && is_array( $opts['preserve_empty'] ) ) {
		foreach ( $opts['preserve_empty'] as $pk ) {
			$pk = sanitize_key( (string) $pk );
			if ( '' === $pk || ! isset( $map[ $pk ] ) ) {
				continue;
			}
			if ( '' === trim( (string) $map[ $pk ] ) ) {
				unset( $map[ $pk ] );
			}
		}
	}

	$lookup = array();
	foreach ( $map as $key => $value ) {
		$lookup[ strtolower( (string) $key ) ] = $value;
	}

	// Macros whose values may contain line breaks must render them as <br> so the
	// front-end output keeps its formatting instead of collapsing onto one line.
	$multiline_keys = array( 'deliverables', 'client_address' );

	$body = preg_replace_callback(
		'/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
		static function ( $m ) use ( $lookup, $multiline_keys ) {
			$k = strtolower( $m[1] );
			if ( ! isset( $lookup[ $k ] ) ) {
				return $m[0];
			}
			$value = (string) $lookup[ $k ];
			if ( in_array( $k, $multiline_keys, true ) ) {
				return nl2br( esc_html( $value ) );
			}
			return esc_html( $value );
		},
		mankai_portal_doc_drop_empty_place( (string) $body, $lookup )
	);

	return $body;
}

// ====== RENDERED INSTANCES (per session) ======

/**
 * Returns the document instances stored on a session.
 *
 * @param int $project_id Session post ID.
 * @return array Document instances, or an empty array.
 */
function mankai_portal_doc_get_project_instances( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array();
	}
	$raw = get_post_meta( $project_id, 'mankai_project_documents', true );
	return is_array( $raw ) ? $raw : array();
}

/**
 * Saves the document instances stored on a session.
 *
 * @param int   $project_id Session post ID.
 * @param array $instances  Document instances.
 * @return void No value is returned.
 */
function mankai_portal_doc_save_project_instances( $project_id, $instances ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return;
	}
	$instances = is_array( $instances ) ? array_values( $instances ) : array();
	update_post_meta( $project_id, 'mankai_project_documents', wp_slash( $instances ) ); // It unslashes what it stores: unslashed data lost every backslash.
}

/**
 * Renders a template into a new document instance for a session.
 *
 * @param string $template_id Template id.
 * @param int    $project_id  Session post ID.
 * @return array|null Rendered instance, or null when the template is missing.
 */
function mankai_portal_doc_render_instance( $template_id, $project_id ) {
	$template = mankai_portal_doc_get_template( $template_id );
	if ( ! $template ) {
		return null;
	}

	$project_id = absint( $project_id );
	$rendered   = mankai_portal_doc_resolve_macros( $template['body'], $project_id );

	return array(
		'instance_id'  => 'doc_' . substr( md5( wp_generate_password( 24, true, true ) . microtime() ), 0, 12 ),
		'template_id'  => $template['id'],
		'template_rev' => $template['updated_at'] ?? $template['created_at'] ?? '',
		'title'        => mankai_portal_doc_resolve_macros( $template['title'], $project_id ),
		'category'     => $template['category'],
		'body_html'    => $rendered,
		'rendered_at'  => current_time( 'mysql' ),
		'signed_at'    => '',
		'signature'    => '',
	);
}

/**
 * Renders a template, stores it on the session, and fires the sent hook (not while the session's client email is held).
 *
 * @param string $template_id Template id.
 * @param int    $project_id  Session post ID.
 * @return array|false The stored instance, or false when the template is missing.
 */
function mankai_portal_doc_send_to_project( $template_id, $project_id ) {
	$instance = mankai_portal_doc_render_instance( $template_id, $project_id );
	if ( ! $instance ) {
		return false;
	}

	$held       = function_exists( 'mankai_portal_session_client_mail_held' ) && mankai_portal_session_client_mail_held();
	$existing   = mankai_portal_doc_get_project_instances( $project_id );
	$existing[] = $held ? array_merge( $instance, array( 'email_held' => 1 ) ) : $instance;
	mankai_portal_doc_save_project_instances( $project_id, $existing );

	if ( ! $held ) {
		do_action( 'mankai_portal_document_sent', $instance, $project_id );
	}
	return $instance;
}

/**
 * Removes one document instance from a session.
 *
 * @param int    $project_id  Session post ID.
 * @param string $instance_id Instance id.
 * @return bool True when the instance was removed.
 */
function mankai_portal_doc_delete_instance( $project_id, $instance_id ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	if ( ! $project_id || '' === $instance_id ) {
		return false;
	}

	$instances = mankai_portal_doc_get_project_instances( $project_id );
	$filtered  = array();
	$found     = false;

	foreach ( $instances as $inst ) {
		if ( isset( $inst['instance_id'] ) && $inst['instance_id'] === $instance_id ) {
			$found = true;
			continue;
		}
		$filtered[] = $inst;
	}

	if ( $found ) {
		mankai_portal_doc_save_project_instances( $project_id, $filtered );
	}

	return $found;
}

// ====== TEMPLATE CATEGORIES ======

/**
 * Returns the document template category labels.
 *
 * @return array Category key to label.
 */
function mankai_portal_doc_get_categories() {
	return apply_filters(
		'mankai_portal_doc_categories',
		array(
			'general'   => __( 'General', 'mankai-crm' ),
			'contract'  => __( 'Contract', 'mankai-crm' ),
			'proposal'  => __( 'Proposal', 'mankai-crm' ),
			'agreement' => __( 'Agreement', 'mankai-crm' ),
			'scope'     => __( 'Scope of Work', 'mankai-crm' ),
			'handoff'   => __( 'Handoff / Credentials', 'mankai-crm' ),
			'invoice'   => __( 'Invoice', 'mankai-crm' ),
		)
	);
}

/**
 * Searchable radio cards for picking a document template in a side panel.
 *
 * @param array<int,array<string,mixed>> $templates  Template rows.
 * @param array<string,string>           $categories Category key => label.
 * @param string                         $rid        HTML id prefix.
 */
function mankai_portal_render_doc_send_template_picker( $templates, $categories, $rid = 'cp-doc-send' ) {
	$templates  = is_array( $templates ) ? $templates : array();
	$categories = is_array( $categories ) ? $categories : array();
	$rid        = sanitize_html_class( (string) $rid );
	if ( '' === $rid ) {
		$rid = 'cp-doc-send';
	}

	echo '<div class="cp-sv-q-attach-picker" data-cp-doc-picker="' . esc_attr( $rid ) . '">';
	echo '<input id="' . esc_attr( $rid ) . '-search" class="cp-sv-q-attach-search" type="search" placeholder="' . esc_attr__( 'Search templates…', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Search templates', 'mankai-crm' ) . '" />';
	echo '<div class="cp-sv-q-attach-list" role="radiogroup" aria-label="' . esc_attr__( 'Templates', 'mankai-crm' ) . '">';
	foreach ( $templates as $i => $tpl ) {
		if ( ! is_array( $tpl ) ) {
			continue;
		}
		$tid = sanitize_key( (string) ( $tpl['id'] ?? '' ) );
		if ( '' === $tid ) {
			continue;
		}
		$title = trim( (string) ( $tpl['title'] ?? '' ) );
		if ( '' === $title ) {
			$title = __( '(Untitled)', 'mankai-crm' );
		}
		$cat_key = sanitize_key( (string) ( $tpl['category'] ?? '' ) );
		$hint    = ( $cat_key && isset( $categories[ $cat_key ] ) ) ? (string) $categories[ $cat_key ] : '';
		$hay     = strtolower( trim( $title . ' ' . $hint . ' ' . $tid . ' ' . $cat_key ) );
		$oid     = $rid . '-opt-' . (string) $i;
		echo '<label class="cp-sv-q-attach-opt" for="' . esc_attr( $oid ) . '" data-search="' . esc_attr( $hay ) . '">';
		echo '<input id="' . esc_attr( $oid ) . '" class="cp-sv-q-attach-opt__input" type="radio" name="template_id" value="' . esc_attr( $tid ) . '" />';
		echo '<span class="cp-sv-q-attach-opt__mark" aria-hidden="true"></span>';
		echo '<span class="cp-sv-q-attach-opt__body">';
		echo '<span class="cp-sv-q-attach-opt__title">' . esc_html( $title ) . '</span>';
		if ( $hint && strcasecmp( $hint, $title ) !== 0 ) {
			echo '<span class="cp-sv-q-attach-opt__hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</span></label>';
	}
	echo '</div>';
	echo '<p class="cp-sv-q-attach-none" hidden>' . esc_html__( 'No templates match.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}


// ====== AJAX: SEND TO PROJECT ======

add_action( 'wp_ajax_mankai_portal_doc_send_to_project', 'mankai_portal_ajax_doc_send_to_project' );
/**
 * Handles the AJAX request that sends a template to a session.
 *
 * @return void No value is returned.
 */
function mankai_portal_ajax_doc_send_to_project() {
	// Same gate as every other handler in this file. Hardcoding manage_options
	// here blocked the delegated editor the docblock at the top of this file
	// promises: they could open Doc Templates and list a client's sessions, but
	// "Send to session" — the one action that attaches the document — failed
	// (audit A6-16). mankai_manage_document_templates is granted to Administrator
	// and to roles that already had manage_options, so nobody gains access here
	// who was not already meant to have it.
	if ( ! mankai_portal_user_can_manage_document_templates() ) {
		wp_send_json_error( __( 'Permission denied.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ?? '' ) ), 'mankai_portal_doc_templates' ) ) {
		wp_send_json_error( __( 'Security check failed. Please reload the page and try again.', 'mankai-crm' ) );
	}

	$template_id = sanitize_key( (string) wp_unslash( $_POST['template_id'] ?? '' ) );
	$project_id  = absint( wp_unslash( $_POST['project_id'] ?? 0 ) );

	if ( '' === $template_id || ! $project_id || ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), $project_id ) ) { // This session, not just any.
		wp_send_json_error( __( 'That session or template could not be found.', 'mankai-crm' ) );
	}

	$template = mankai_portal_doc_get_template( $template_id );
	if ( ! $template ) {
		wp_send_json_error( __( 'That template could not be found. Try saving it again.', 'mankai-crm' ) );
	}

	$instance = mankai_portal_doc_send_to_project( $template_id, $project_id );
	if ( ! $instance ) {
		wp_send_json_error( __( 'The document could not be sent. Please try again.', 'mankai-crm' ) );
	}

	$kind    = function_exists( 'mankai_portal_doc_entity_kind_from_post_type' )
		? mankai_portal_doc_entity_kind_from_post_type( (string) get_post_type( $project_id ) )
		: '';
	$message = function_exists( 'mankai_portal_doc_attached_message' )
		? mankai_portal_doc_attached_message( $kind )
		: __( 'Sent. The client can read and sign it in their portal.', 'mankai-crm' );

	wp_send_json_success(
		array(
			'instance_id' => $instance['instance_id'],
			'title'       => $instance['title'],
			'message'     => $message,
		)
	);
}

/*
 * Removed (audit B4-07): cp_portal_ajax_doc_entities_for_client() and its
 * wp_ajax_cp_portal_doc_entities_for_client registration - a read-only WP_Query
 * endpoint listing a client's entity posts for a picker that no longer exists.
 * Checks run before deleting: the action name appeared only in its own add_action;
 * no .js/.mjs/.html posts it; no test, template, WP-CLI command or
 * src/core/lazy-staff-map.php entry names either symbol. It performed no write, so
 * no stored customer data is affected - the entity CPTs and their client_user_id
 * meta are untouched. The sibling endpoints on the same 'mankai_portal_doc_templates'
 * nonce (doc_delete_instance, doc_sign, ...) are live and unchanged.
 */

add_action( 'wp_ajax_mankai_portal_doc_delete_instance', 'mankai_portal_ajax_doc_delete_instance' );
/**
 * Handles the AJAX request that deletes an unsigned document instance.
 *
 * @return void No value is returned.
 */
function mankai_portal_ajax_doc_delete_instance() {
	if ( ! mankai_portal_user_can_manage_document_templates() ) {
		wp_send_json_error( __( 'Permission denied.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ?? '' ) ), 'mankai_portal_doc_templates' ) ) {
		wp_send_json_error( __( 'Security check failed. Please reload the page and try again.', 'mankai-crm' ) );
	}

	$project_id  = absint( wp_unslash( $_POST['project_id'] ?? 0 ) );
	$instance_id = sanitize_key( (string) wp_unslash( $_POST['instance_id'] ?? '' ) );

	if ( ! $project_id || '' === $instance_id ) {
		wp_send_json_error( __( 'Missing session or instance.', 'mankai-crm' ) );
	}

	// Unsigned only. Once a client has signed, the instance *is* the signed
	// record - the body they agreed to, their typed name and the timestamp - and
	// there is nothing else on the site that holds it. Both callers already hide
	// the control on a signed document; this is the server saying the same thing,
	// so a stale page or a hand-made POST cannot destroy the evidence. Deleting
	// the whole session still takes its documents with it, which is why the guard
	// is here and not in mankai_portal_doc_delete_instance().
	$instance = mankai_portal_doc_get_instance( $project_id, $instance_id );
	if ( ! $instance ) {
		wp_send_json_error( __( 'Instance not found.', 'mankai-crm' ) );
	}
	if ( mankai_portal_doc_is_signed( $instance ) ) {
		wp_send_json_error( __( 'This document has been signed, so it cannot be deleted. It is the only copy of what the client agreed to.', 'mankai-crm' ) );
	}

	$deleted = mankai_portal_doc_delete_instance( $project_id, $instance_id );
	if ( ! $deleted ) {
		wp_send_json_error( __( 'Instance not found.', 'mankai-crm' ) );
	}

	wp_send_json_success( array( 'message' => __( 'Document removed.', 'mankai-crm' ) ) );
}


// ====== CLIENT SIGNING ======

add_action( 'wp_ajax_mankai_portal_doc_sign', 'mankai_portal_ajax_doc_sign' );
/**
 * Handles the AJAX request that records a client's signature.
 *
 * @return void No value is returned.
 */
function mankai_portal_ajax_doc_sign() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nonce'] ?? '' ) ), 'mankai_portal_doc_sign' ) ) {
		wp_send_json_error( __( 'Security check failed. Please reload the page.', 'mankai-crm' ) );
	}

	$project_id  = absint( wp_unslash( $_POST['project_id'] ?? 0 ) );
	$instance_id = sanitize_key( (string) wp_unslash( $_POST['instance_id'] ?? '' ) );
	$signer_name = sanitize_text_field( (string) wp_unslash( $_POST['signer_name'] ?? '' ) );

	if ( ! $project_id || '' === $instance_id ) {
		wp_send_json_error( __( 'Missing document reference.', 'mankai-crm' ) );
	}
	if ( '' === trim( $signer_name ) ) {
		wp_send_json_error( __( 'Please type your full name to sign.', 'mankai-crm' ) );
	}

	$user    = wp_get_current_user();
	$user_id = (int) $user->ID;

	$entity_post = get_post( $project_id );
	if ( ! $entity_post ) {
		wp_send_json_error( __( 'Invalid document reference.', 'mankai-crm' ) );
	}

	$entity_pt = (string) $entity_post->post_type;
	$can_sign  = false;

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $entity_pt && function_exists( 'mankai_portal_user_can_access_session' ) ) {
		$can_sign = mankai_portal_user_can_access_session( $user_id, $project_id );
	}

	// Only sessions carry signable documents. Access is the session's own rule: owner match, or
	// manage_options (see mankai_portal_user_can_access_session()). There is no "sign on behalf" role.

	if ( ! $can_sign ) {
		wp_send_json_error(
			array( 'message' => __( 'You do not have access to this document.', 'mankai-crm' ) ),
			403
		);
	}

	// Idempotent replay: same valid request after sign must not re-mutate or double-fire hooks.
	if ( function_exists( 'mankai_portal_doc_get_instance' ) ) {
		$already = mankai_portal_doc_get_instance( $project_id, $instance_id );
		if ( $already && ! empty( $already['signed_at'] ) ) {
			wp_send_json_success(
				array(
					'message'   => __( 'Document signed.', 'mankai-crm' ),
					'duplicate' => true,
				)
			);
		}
	}

	$instances = mankai_portal_doc_get_project_instances( $project_id );
	$found     = false;

	foreach ( $instances as &$inst ) {
		if ( ( $inst['instance_id'] ?? '' ) !== $instance_id ) {
			continue;
		}
		if ( ! empty( $inst['signed_at'] ) ) {
			wp_send_json_success(
				array(
					'message'   => __( 'Document signed.', 'mankai-crm' ),
					'duplicate' => true,
				)
			);
		}

		$signed = mankai_portal_doc_sign_instance( $project_id, $inst, $signer_name, $user, sanitize_text_field( wp_unslash( $_POST['content_sha256'] ?? '' ) ) );
		if ( is_wp_error( $signed ) ) {
			wp_send_json_error( $signed->get_error_message() );
		}
		$inst  = $signed;
		$found = true;
		break;
	}
	unset( $inst );

	if ( ! $found ) {
		wp_send_json_error( __( 'Document not found.', 'mankai-crm' ) );
	}

	mankai_portal_doc_save_project_instances( $project_id, $instances );

	do_action( 'mankai_portal_document_signed', $instance_id, $project_id, $user_id );

	wp_send_json_success( array( 'message' => __( 'Document signed.', 'mankai-crm' ) ) );
}


// ====== HELPERS ======

/**
 * Returns one document instance stored on a session.
 *
 * @param int    $project_id  Session post ID.
 * @param string $instance_id Instance id.
 * @return array|null The instance, or null when it is missing.
 */
function mankai_portal_doc_get_instance( $project_id, $instance_id ) {
	$project_id  = absint( $project_id );
	$instance_id = strtolower( trim( (string) $instance_id ) );
	if ( ! $project_id || '' === $instance_id ) {
		return null;
	}
	$instances = mankai_portal_doc_get_project_instances( $project_id );
	foreach ( $instances as $inst ) {
		if ( strtolower( $inst['instance_id'] ?? '' ) === $instance_id ) {
			return $inst;
		}
	}
	return null;
}

/**
 * First document instance on the session that is not signed (for contract follow-up / reminders).
 *
 * @param int $project_id Session post ID.
 * @return array<string, mixed>|null
 */
function mankai_portal_doc_get_primary_unsigned_instance( $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return null;
	}
	$instances = mankai_portal_doc_get_project_instances( $project_id );
	foreach ( $instances as $inst ) {
		if ( ! is_array( $inst ) ) {
			continue;
		}
		if ( ! empty( $inst['signed_at'] ) || ! empty( $inst['signed'] ) ) {
			continue;
		}
		return $inst;
	}
	return null;
}

/**
 * Reserved id for the copy of the contract a client signed inside the booking app.
 *
 * Bookings made before the contract became a document store that copy in `_mankai_signed_contract`,
 * not in `project_documents`, so it has no instance id of its own. Real ones are `doc_` plus hex,
 * so this cannot collide with one.
 *
 * @return string
 */
function mankai_portal_doc_booking_contract_id() {
	return 'booking_contract';
}

/**
 * The copy of the contract signed during booking, shaped like a document instance.
 *
 * Read-only view of `_mankai_signed_contract` (written by bookings made before the contract became a document),
 * evidence included. Returns null when the session has no stored copy.
 *
 * @param int $entity_id Session post ID.
 * @return array<string, mixed>|null
 */
function mankai_portal_doc_booking_contract_instance( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}
	$copy = get_post_meta( $entity_id, '_mankai_signed_contract', true );
	if ( ! is_array( $copy ) || ( empty( $copy['body_html'] ) && empty( $copy['body'] ) && empty( $copy['signed_by'] ) ) ) {
		return null;
	}

	$signed_at = is_scalar( $copy['signed_at'] ?? null ) ? (string) $copy['signed_at'] : '';
	if ( '' === $signed_at ) {
		$signed_at = (string) get_post_meta( $entity_id, '_mankai_contract_signed_at', true );
	}
	$signer = is_scalar( $copy['signed_by'] ?? null ) ? (string) $copy['signed_by'] : '';
	if ( '' === $signer ) {
		$signer = (string) get_post_meta( $entity_id, '_mankai_contract_signature', true );
	}
	$title = sanitize_text_field( is_scalar( $copy['title'] ?? null ) ? (string) $copy['title'] : '' );
	$body  = ! empty( $copy['body_html'] ) ? $copy['body_html'] : ( $copy['body'] ?? '' );

	return mankai_portal_doc_booking_copy_evidence( $entity_id, $copy ) + array(
		'instance_id' => mankai_portal_doc_booking_contract_id(),
		'template_id' => is_scalar( $copy['template_id'] ?? null ) ? (string) $copy['template_id'] : '',
		'title'       => '' !== $title ? $title : __( 'Contract', 'mankai-crm' ),
		'category'    => 'contract',
		'body_html'   => is_string( $body ) ? $body : '',
		'rendered_at' => '',
		'signed_at'   => $signed_at,
		'signed'      => 1,
		'signature'   => $signer,
		'source'      => 'booking',
	);
}

/**
 * Every document on a session for staff: the contract signed during booking
 * (when a copy is stored) followed by the sent instances, in send order. A copy that
 * is also one of them (the same signing, see session-documents.php) is listed once, as the instance.
 *
 * @param int $entity_id Session post ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_doc_get_session_documents( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return array();
	}
	$out     = array_values( array_filter( mankai_portal_doc_get_project_instances( $entity_id ), 'is_array' ) );
	$booking = mankai_portal_doc_booking_contract_instance( $entity_id );
	if ( $booking && ! mankai_portal_doc_booking_copy_is_listed( $booking, $out ) ) {
		array_unshift( $out, $booking );
	}
	return $out;
}

/**
 * One session document for staff, by id: a sent instance (legacy rows keyed by
 * `id` included) or the contract signed during booking.
 *
 * Staff surfaces only. The client portal keeps mankai_portal_doc_get_instance().
 *
 * @param int    $entity_id   Session post ID.
 * @param string $instance_id Instance id, or mankai_portal_doc_booking_contract_id().
 * @return array<string, mixed>|null
 */
function mankai_portal_doc_get_session_document( $entity_id, $instance_id ) {
	$entity_id   = absint( $entity_id );
	$instance_id = sanitize_key( (string) $instance_id );
	if ( ! $entity_id || '' === $instance_id ) {
		return null;
	}
	if ( mankai_portal_doc_booking_contract_id() === $instance_id ) {
		return mankai_portal_doc_booking_contract_instance( $entity_id );
	}
	$found = mankai_portal_doc_get_instance( $entity_id, $instance_id );
	if ( $found ) {
		return $found;
	}
	foreach ( mankai_portal_doc_get_project_instances( $entity_id ) as $inst ) {
		if ( is_array( $inst ) && empty( $inst['instance_id'] ) && is_scalar( $inst['id'] ?? null ) && sanitize_key( (string) $inst['id'] ) === $instance_id ) {
			return $inst;
		}
	}
	return null;
}

/**
 * Display fields for one document on staff surfaces (Booking details rows, the
 * document side panel, the full document page). Reads legacy rows too. A document signed while
 * booking shows what its booking copy recorded of the signing (mankai_portal_doc_with_booking_evidence())
 * and is the contract whatever category its template has.
 *
 * @param int                  $entity_id Session post ID.
 * @param array<string, mixed> $instance  Document instance.
 * @return array<string, mixed>
 */
function mankai_portal_doc_staff_view_fields( $entity_id, array $instance ) {
	$instance   = mankai_portal_doc_with_booking_evidence( $entity_id, $instance );
	$categories = mankai_portal_doc_get_categories();
	$cat_key    = sanitize_key( (string) ( is_scalar( $instance['category'] ?? null ) ? $instance['category'] : ( is_scalar( $instance['type'] ?? null ) ? $instance['type'] : '' ) ) );
	$cat_label  = '' !== $cat_key ? (string) ( $categories[ $cat_key ] ?? ucwords( str_replace( '_', ' ', $cat_key ) ) ) : '';
	$sent_raw   = mankai_portal_doc_sent_at_raw( $instance );
	$sent_ts    = '' !== $sent_raw ? strtotime( $sent_raw ) : false;
	$signed_raw = is_scalar( $instance['signed_at'] ?? null ) ? (string) $instance['signed_at'] : '';
	$signed_ts  = '' !== $signed_raw ? strtotime( $signed_raw ) : false;
	$signer     = sanitize_text_field( is_scalar( $instance['signature'] ?? null ) ? (string) $instance['signature'] : '' );
	$email      = sanitize_email( is_scalar( $instance['signer_email'] ?? null ) ? (string) $instance['signer_email'] : '' );
	$id_raw     = ! empty( $instance['instance_id'] ) ? $instance['instance_id'] : ( $instance['id'] ?? '' );

	return array(
		'id'           => sanitize_key( is_scalar( $id_raw ) ? (string) $id_raw : '' ),
		'entity_id'    => absint( $entity_id ),
		'title'        => sanitize_text_field( mankai_portal_doc_instance_label( $instance, __( 'Document', 'mankai-crm' ) ) ),
		'category'     => sanitize_text_field( $cat_label ),
		'is_contract'  => mankai_portal_doc_instance_is_contract( $instance ) || 'booking' === ( $instance['signed_via'] ?? '' ),
		'from_booking' => 'booking' === ( $instance['source'] ?? '' ) || 'booking' === ( $instance['signed_via'] ?? '' ),
		'signed'       => mankai_portal_doc_is_signed( $instance ),
		'sent_ts'      => $sent_ts ? (int) $sent_ts : 0,
		'sent_date'    => $sent_ts ? mankai_portal_client_date_wall( 'short_year', $sent_ts ) : '',
		'signed_ts'    => $signed_ts ? (int) $signed_ts : 0,
		'signed_date'  => $signed_ts ? mankai_portal_client_date_wall( 'short_year', $signed_ts ) : '',
		'signed_when'  => $signed_ts ? mankai_portal_client_date_wall( 'short_year_at', $signed_ts ) : '',
		'signer_name'  => $signer,
		'signer_email' => $email,
		'signed_as'    => '' !== $signer ? $signer : $email,
		'body_html'    => is_string( $instance['body_html'] ?? null ) ? $instance['body_html'] : '',
	);
}

/**
 * Returns the client portal URL for a document instance.
 *
 * @param int    $project_id  Session post ID.
 * @param string $instance_id Instance id.
 * @return string Client portal URL for the document.
 */
function mankai_portal_doc_get_view_url( $project_id, $instance_id ) {
	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'documents' )
		: home_url( '/account/documents/' );
	return add_query_arg(
		array(
			'cp_doc_project'  => absint( $project_id ),
			'cp_doc_instance' => sanitize_key( (string) $instance_id ),
		),
		$base
	);
}

/**
 * Returns the staff URL for a document instance.
 *
 * @param int    $project_id  Session post ID.
 * @param string $instance_id Instance id.
 * @return string Staff URL for the document, or an empty string when the post is not a session.
 */
function mankai_portal_doc_get_admin_view_url( $project_id, $instance_id ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	$post_type   = (string) get_post_type( $project_id );
	$is_session  = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type;

	// Only sessions carry documents; anything else has no staff page to open.
	if ( ! $is_session ) {
		return '';
	}

	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url(
			'sessions',
			array(
				'cp_doc_view'     => $project_id,
				'cp_doc_instance' => $instance_id,
			)
		);
	}
	return add_query_arg(
		array(
			'page'            => 'mankai-crm-menu-sessions',
			'cp_doc_view'     => $project_id,
			'cp_doc_instance' => $instance_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Checks whether a session has a contract document instance.
 *
 * @param int $entity_id Session post ID.
 * @return bool True when a contract instance is stored.
 */
function mankai_portal_doc_entity_has_contract_instance( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return false;
	}
	foreach ( mankai_portal_doc_get_project_instances( $entity_id ) as $inst ) {
		if ( function_exists( 'mankai_portal_doc_instance_is_contract' ) && mankai_portal_doc_instance_is_contract( $inst ) ) {
			return true;
		}
	}
	foreach ( (array) get_post_meta( $entity_id, '_mankai_doc_instances', true ) as $inst ) {
		if ( is_array( $inst ) && 'contract' === ( $inst['type'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Checks whether a session has a signed contract.
 *
 * @param int $entity_id Session post ID.
 * @return bool True when the session has a signed contract.
 */
function mankai_portal_doc_entity_has_signed_contract( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return false;
	}
	$meta = get_post_meta( $entity_id, 'mankai_contract_signed', true );
	if ( $meta && '0' !== (string) $meta ) {
		return true;
	}
	foreach ( mankai_portal_doc_get_project_instances( $entity_id ) as $inst ) {
		if ( function_exists( 'mankai_portal_doc_instance_is_contract' ) && mankai_portal_doc_instance_is_contract( $inst ) && mankai_portal_doc_is_signed( $inst ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Label for the primary documents CTA on session views (Send a document / View when all signed).
 *
 * @param array $instances Document instances from mankai_portal_doc_get_project_instances().
 * @return string
 */
function mankai_portal_doc_hub_button_label( $instances ) {
	$instances = is_array( $instances ) ? $instances : array();
	if ( empty( $instances ) ) {
		return __( 'Send a document', 'mankai-crm' );
	}
	foreach ( $instances as $inst ) {
		if ( ! mankai_portal_doc_is_signed( $inst ) ) {
			return __( 'Send a document', 'mankai-crm' );
		}
	}
	return __( 'View', 'mankai-crm' );
}

/**
 * After a client signs, flag the admin entity view so staff see a one-time next-step banner.
 *
 * @param int $entity_id Session post ID.
 */
function mankai_portal_doc_flash_staff_signed_banner( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	set_transient( 'mankai_portal_doc_staff_signed_' . $entity_id, (string) time(), 15 * MINUTE_IN_SECONDS );
}

/**
 * If a sign flash exists for this entity, return banner copy + one CTA; the page forgets the flash as it shows it.
 *
 * @param int $entity_id Session post ID.
 * @return array{text:string,cta_url:string,cta_label:string}|null
 */
function mankai_portal_doc_consume_post_sign_banner_payload( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}
	$tkey = 'mankai_portal_doc_staff_signed_' . $entity_id;
	if ( ! get_transient( $tkey ) ) {
		return null;
	}
	mankai_portal_doc_post_sign_banner_shown( $entity_id ); // Forgotten here, unless the app is reading the view.

	$post = get_post( $entity_id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return null;
	}

	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post->post_type;
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining  = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $entity_id ) : 0.0;

	$use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	// Only a session has a staff page to send the CTA to. With no CTA,
	// mankai_portal_doc_post_sign_banner_data() skips the banner.
	if ( $remaining > $tol ) {
		$url = '';
		if ( $is_session ) {
			$ctx = function_exists( 'mankai_portal_sessions_list_context_query' ) ? mankai_portal_sessions_list_context_query() : array();
			$url = mankai_portal_session_payment_panel_url( $entity_id, $ctx );
		}
		return array(
			'text'      => __( 'Document signed. Collect any outstanding balance next.', 'mankai-crm' ),
			'cta_url'   => $url,
			'cta_label' => __( 'Record payment', 'mankai-crm' ),
		);
	}

	if ( $is_session ) {
		$q_done = get_post_meta( $entity_id, 'mankai_questionnaire_completed', true );
		$q_form = get_post_meta( $entity_id, '_mankai_questionnaire_form_id', true );
		if ( $q_form && ( empty( $q_done ) || '0' === (string) $q_done ) && function_exists( 'mankai_fb_get_session_questionnaire_fill_url' ) ) {
			$qurl = mankai_fb_get_session_questionnaire_fill_url( $entity_id );
			if ( $qurl ) {
				return array(
					'text'      => __( 'Document signed. Send the questionnaire if you have not already.', 'mankai-crm' ),
					'cta_url'   => $qurl,
					'cta_label' => __( 'Open client form', 'mankai-crm' ),
				);
			}
		}

		$raw_status = get_post_meta( $entity_id, 'mankai_session_status', true );
		$raw_status = sanitize_key( (string) ( $raw_status ? $raw_status : 'booked' ) );
		$gal_id     = absint( get_post_meta( $entity_id, 'mankai_gallery_id', true ) );
		if ( 'completed' === $raw_status && $gal_id ) {
			$gal_status = (string) get_post_meta( $gal_id, 'mankai_gallery_status', true );
			if ( 'delivered' !== $gal_status ) {
				$gal_url = $use_portal
					? mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $gal_id ) )
					: add_query_arg(
						array(
							'page'            => 'mankai-crm-menu-galleries',
							'cp_edit_gallery' => $gal_id,
						),
						admin_url( 'admin.php' )
					);
				return array(
					'text'      => __( 'Document signed. Finish gallery delivery when you are ready.', 'mankai-crm' ),
					'cta_url'   => $gal_url,
					'cta_label' => __( 'Open gallery', 'mankai-crm' ),
				);
			}
		}
	}

	// The session's documents are listed in Booking details on the same page, so the step left is
	// sending another one: the Documents panel.
	$doc_url = '';
	if ( $is_session ) {
		$doc_args = array_merge(
			function_exists( 'mankai_portal_sessions_list_context_query' ) ? mankai_portal_sessions_list_context_query() : array(),
			array(
				'cp_session_id' => $entity_id,
				'cp_open_panel' => 'documents',
			)
		);
		$doc_url  = $use_portal
			? mankai_admin_portal_url( 'sessions', $doc_args )
			: add_query_arg( array_merge( array( 'page' => 'mankai-crm-menu-sessions' ), $doc_args ), admin_url( 'admin.php' ) );
	}

	return array(
		'text'      => __( 'Document signed. Review paperwork or send another document.', 'mankai-crm' ),
		'cta_url'   => $doc_url,
		'cta_label' => __( 'Send another document', 'mankai-crm' ),
	);
}

// ====== DOCUMENT SENT: PROJECT UPDATE + EMAIL ======

add_action( 'mankai_portal_document_sent', 'mankai_portal_on_document_sent', 10, 2 );
/**
 * Records a project update and email when a document is sent.
 *
 * @param array $instance   Document instance that was sent.
 * @param int   $project_id Session post ID.
 * @return void No value is returned.
 */
function mankai_portal_on_document_sent( $instance, $project_id ) {
	$project_id = absint( $project_id );
	if ( ! $project_id || ! is_array( $instance ) ) {
		return;
	}

	$doc_title  = sanitize_text_field( $instance['title'] ?? __( 'Document', 'mankai-crm' ) );
	$category   = $instance['category'] ?? '';
	$categories = mankai_i18n_with( 'client', 'mankai_portal_doc_get_categories' );
	$cat_label  = isset( $categories[ $category ] ) ? $categories[ $category ] : '';
	$view_url   = mankai_portal_doc_get_view_url( $project_id, $instance['instance_id'] ?? '' );

	if ( function_exists( 'mankai_portal_append_project_update_row' ) ) {
		$update = mankai_portal_doc_sent_update( $doc_title, $cat_label, $view_url );

		mankai_portal_append_project_update_row(
			$project_id,
			array(
				'date'    => current_time( 'Y-m-d' ),
				'title'   => $update['title'],
				'message' => $update['message'],
			),
			array( 'source' => 'document_sent' )
		);
	}

	if ( function_exists( 'mankai_portal_email_events_trigger' ) ) {
		mankai_portal_email_events_trigger(
			'new_document_available',
			array(
				'project_id'      => $project_id,
				'document_name'   => $doc_title,
				'document_type'   => $cat_label ? $cat_label : mankai_portal_doc_mail_word( 'document' ),
				'document_status' => mankai_portal_doc_mail_word( 'needs_signature' ),
				'document_url'    => $view_url,
			)
		);
	}

	update_post_meta( $project_id, '_mankai_doc_sent_at', current_time( 'mysql' ) );
}


// ====== DOCUMENT SIGNED: PROJECT UPDATE + EMAIL ======

add_action( 'mankai_portal_document_signed', 'mankai_portal_on_document_signed', 10, 3 );
/**
 * Records a project update and email when a document is signed.
 *
 * @param string $instance_id Instance id.
 * @param int    $project_id  Session post ID.
 * @param int    $user_id     User ID of the signer.
 * @return void No value is returned.
 */
function mankai_portal_on_document_signed( $instance_id, $project_id, $user_id ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( (string) $instance_id );
	$user_id     = absint( $user_id );
	if ( ! $project_id || '' === $instance_id ) {
		return;
	}

	mankai_portal_doc_flash_staff_signed_banner( $project_id );

	$instance = mankai_portal_doc_get_instance( $project_id, $instance_id );
	if ( ! $instance ) {
		return;
	}

	$doc_title   = sanitize_text_field( $instance['title'] ?? __( 'Document', 'mankai-crm' ) );
	$category    = $instance['category'] ?? '';
	$categories  = mankai_i18n_with( 'client', 'mankai_portal_doc_get_categories' );
	$cat_label   = isset( $categories[ $category ] ) ? $categories[ $category ] : '';
	$view_url    = mankai_portal_doc_get_view_url( $project_id, $instance_id );
	$signer_name = sanitize_text_field( $instance['signature'] ?? '' );
	$signed_at   = $instance['signed_at'] ?? '';
	$signed_date = $signed_at ? mankai_portal_client_date_wall( 'datetime', strtotime( $signed_at ) ) : '';

	if ( function_exists( 'mankai_portal_append_project_update_row' ) ) {
		$update = mankai_portal_doc_signed_update( $doc_title, $signer_name, $cat_label, $view_url );

		mankai_portal_append_project_update_row(
			$project_id,
			array(
				'date'    => current_time( 'Y-m-d' ),
				'title'   => $update['title'],
				'message' => $update['message'],
			),
			array( 'source' => 'document_signed' )
		);
	}

	if ( function_exists( 'mankai_portal_email_events_trigger' ) ) {
		mankai_portal_email_events_trigger(
			'document_signed',
			array(
				'project_id'      => $project_id,
				'document_name'   => $doc_title,
				'document_type'   => $cat_label ? $cat_label : mankai_portal_doc_mail_word( 'document' ),
				'document_status' => mankai_portal_doc_mail_word( 'signed' ),
				'document_url'    => $view_url,
				'signer_name'     => $signer_name,
				'signed_date'     => $signed_date,
			)
		);
	}

	if ( 'contract' === $category ) {
		update_post_meta( $project_id, 'mankai_contract_signed', 1 );
		if ( $signed_at ) {
			update_post_meta( $project_id, '_mankai_contract_signed_at', $signed_at );
		}
	}
}


// ====== ADMIN DOCUMENT VIEW ======

/**
 * Renders the staff document view for one session document.
 *
 * @param int    $entity_id   Session post ID.
 * @param string $instance_id Instance id.
 * @return void No value is returned.
 */
function mankai_portal_admin_render_document_view( $entity_id, $instance_id ) {
	$entity_id    = absint( $entity_id );
	$instance_id  = sanitize_key( (string) $instance_id );
	$post_type    = (string) get_post_type( $entity_id );
	$is_session   = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post_type;
	$entity_label = __( 'Session', 'mankai-crm' );
	$entity_title = (string) get_the_title( $entity_id );
	$entity_kind  = 'session';

	// Only sessions carry documents, and the one caller (sessions-page.php) passes a
	// session. Anything else gets no Close link rather than one to a page that is not there.
	$back_url = '';
	if ( $is_session ) {
		$back_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'sessions', array( 'cp_doc_manage' => $entity_id ) )
			: add_query_arg(
				array(
					'page'          => 'mankai-crm-menu-sessions',
					'cp_doc_manage' => $entity_id,
				),
				admin_url( 'admin.php' )
			);
	}

	// Staff resolver: sent instances (legacy rows too) plus the contract signed
	// during booking, so every row under Booking details › Documents opens here.
	$instance = mankai_portal_doc_get_session_document( $entity_id, $instance_id );

	if ( ! $instance ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-doc-view cp-admin-doc-view--not-found" data-cp-doc-entity="' . esc_attr( $entity_kind ) . '">';
		if ( $back_url ) {
			$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
				&& mankai_admin_portal_register_close_command_bar( $back_url, __( 'Document not found', 'mankai-crm' ), 'document-view' );
			if ( ! $portal_close ) {
				mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $back_url );
			}
		}
		echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<h1 class="crm-page-head__title">' . esc_html__( 'Document not found', 'mankai-crm' ) . '</h1>';
		echo '</div></div>';
		echo '<div class="crm-card"><div class="crm-card__body">';
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This document could not be located.', 'mankai-crm' ) . '</p></div>';
		echo '</div></div>';
		echo '</div>';
		return;
	}

	$fields    = mankai_portal_doc_staff_view_fields( $entity_id, $instance );
	$body_html = $fields['body_html'];
	$is_signed = $fields['signed'];
	$cat_label = $fields['category'];
	$pdf_url   = function_exists( 'mankai_portal_doc_pdf_url' )
		? (string) mankai_portal_doc_pdf_url( $entity_id, $fields['id'], array( 'staff' => true ) )
		: '';

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-doc-view" data-cp-doc-entity="' . esc_attr( $entity_kind ) . '">';
	if ( $back_url ) {
		$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
			&& mankai_admin_portal_register_close_command_bar(
				$back_url,
				$fields['title'],
				'document-view'
			);
		if ( ! $portal_close ) {
			mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $back_url );
		}
	}
	echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head">';
	echo '<div class="cp-ap-list-title-stack">';
	echo '<h1 class="crm-page-head__title">' . esc_html( $fields['title'] ) . '</h1>';
	echo '</div>';
	if ( '' !== $pdf_url ) {
		echo '<a class="crm-btn crm-btn--secondary crm-btn--sm cp-admin-doc-view__pdf" href="' . esc_url( $pdf_url ) . '">' . esc_html__( 'Download PDF', 'mankai-crm' ) . '</a>';
	}
	echo '</div>';

	echo '<div class="cp-admin-doc-view__stack">';
	echo '<div class="crm-card cp-doc-view-meta-card">';
	echo '<div class="cp-doc-view-meta-strip" role="group" aria-label="' . esc_attr__( 'Document details', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-view-meta-item"><span class="cp-doc-view-meta-item__label">' . esc_html( $entity_label ) . '</span>';
	echo '<span class="cp-doc-view-meta-item__value"><strong>' . esc_html( $entity_title ) . '</strong></span></div>';
	if ( $cat_label ) {
		echo '<div class="cp-doc-view-meta-item"><span class="cp-doc-view-meta-item__label">' . esc_html__( 'Category', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-doc-view-meta-item__value"><strong>' . esc_html( $cat_label ) . '</strong></span></div>';
	}
	if ( $fields['from_booking'] ) {
		echo '<div class="cp-doc-view-meta-item"><span class="cp-doc-view-meta-item__label">' . esc_html__( 'Sent', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-doc-view-meta-item__value"><strong>' . esc_html__( 'Signed during booking', 'mankai-crm' ) . '</strong></span></div>';
	} elseif ( '' !== $fields['sent_date'] ) {
		echo '<div class="cp-doc-view-meta-item"><span class="cp-doc-view-meta-item__label">' . esc_html__( 'Sent', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-doc-view-meta-item__value"><strong>' . esc_html( $fields['sent_date'] ) . '</strong></span></div>';
	}
	$status_class = $is_signed ? 'cp-admin-status--success' : 'cp-admin-status--warning';
	$status_label = $is_signed ? __( 'Signed', 'mankai-crm' ) : __( 'Awaiting signature', 'mankai-crm' );
	echo '<div class="cp-doc-view-meta-item"><span class="cp-doc-view-meta-item__label">' . esc_html__( 'Status', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-view-meta-item__value"><span class="cp-admin-status ' . esc_attr( $status_class ) . '">' . esc_html( $status_label ) . '</span></span></div>';
	echo '</div></div>';

	if ( $is_signed ) {
		echo '<div class="crm-card cp-doc-view-signed-card">';
		echo '<div class="cp-doc-view-signed">';
		echo '<span class="dashicons dashicons-yes-alt cp-doc-view-signed__icon" aria-hidden="true"></span>';
		echo '<div class="cp-doc-view-signed__body">';
		if ( '' !== $fields['signer_name'] ) {
			echo '<p class="cp-doc-view-signed__title">' . esc_html(
				sprintf(
					/* translators: %s: signer display name */
					__( 'Signed by %s', 'mankai-crm' ),
					$fields['signer_name']
				)
			) . '</p>';
		} else {
			echo '<p class="cp-doc-view-signed__title">' . esc_html__( 'Signed', 'mankai-crm' ) . '</p>';
		}
		if ( '' !== $fields['signer_email'] ) {
			echo '<p class="cp-doc-view-signed__email">' . esc_html( $fields['signer_email'] ) . '</p>';
		}
		if ( '' !== $fields['signed_when'] ) {
			echo '<p class="cp-doc-view-signed__date">' . esc_html( $fields['signed_when'] ) . '</p>';
		}
		echo '</div></div></div>';
	}

	echo '<div class="crm-card cp-doc-view-content-card">';
	echo '<div class="crm-card__header"><h2 class="crm-card__title">' . esc_html__( 'Document content', 'mankai-crm' ) . '</h2></div>';
	echo '<div class="crm-card__body cp-doc-view-content-body">';
	echo wp_kses_post( mankai_portal_doc_format_body_html( $body_html ) );
	echo '</div></div>';

	echo '</div>'; // .cp-admin-doc-view__stack
	echo '</div>';
}

/**
 * Side-panel preview of one session document (Booking details › Documents).
 *
 * Same pieces as mankai_portal_admin_render_document_view(): the status, the signed
 * receipt, and the stored content (flowing in the pane, not boxed). The footer
 * offers one action: the PDF (the staff copy, signed or not). The row that
 * opens this panel links to the full page for a modified click. Loaded through
 * mankai_portal_ajax_entity_panel_html(), which is manage_options + nonce gated.
 *
 * @param int    $session_id  Session post ID.
 * @param string $instance_id Instance id, or mankai_portal_doc_booking_contract_id().
 * @return void
 */
function mankai_portal_admin_render_session_document_panel( $session_id, $instance_id ) {
	$session_id  = absint( $session_id );
	$instance_id = sanitize_key( (string) $instance_id );
	$instance    = mankai_portal_doc_get_session_document( $session_id, $instance_id );

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--document">';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed cp-sv-bd-docview">';

	if ( ! $instance ) {
		echo '<p class="cp-sv-bd-docview__missing" role="status">' . esc_html__( 'This document is no longer on the session. It may have been removed.', 'mankai-crm' ) . '</p>';
		echo '</div></div>';
		return;
	}

	$fields = mankai_portal_doc_staff_view_fields( $session_id, $instance );

	// Status only; the title is in the panel header and the receipt below
	// says who signed and when.
	echo '<div class="cp-sv-bd-docview__status">';
	if ( $fields['signed'] ) {
		echo '<span class="cp-admin-status cp-admin-status--success">' . esc_html__( 'Signed', 'mankai-crm' ) . '</span>';
	} else {
		echo '<span class="cp-admin-status cp-admin-status--warning">' . esc_html__( 'Not signed', 'mankai-crm' ) . '</span>';
	}
	echo '</div>';

	if ( $fields['signed'] ) {
		echo '<div class="cp-sv-bd-docview__receipt">';
		echo '<span class="cp-sv-bd-docview__receipt-mark" aria-hidden="true"><span class="dashicons dashicons-yes"></span></span>';
		echo '<div class="cp-sv-bd-docview__receipt-body">';
		if ( '' !== $fields['signer_name'] ) {
			echo '<p class="cp-sv-bd-docview__receipt-title">' . esc_html(
				sprintf(
					/* translators: %s: name the client typed when signing. */
					__( 'Signed by %s', 'mankai-crm' ),
					$fields['signer_name']
				)
			) . '</p>';
		} else {
			echo '<p class="cp-sv-bd-docview__receipt-title">' . esc_html__( 'Signed', 'mankai-crm' ) . '</p>';
		}
		$receipt_bits = array_filter( array( $fields['signer_email'], $fields['signed_when'] ) );
		if ( ! empty( $receipt_bits ) ) {
			echo '<p class="cp-sv-bd-docview__receipt-meta">' . esc_html( implode( ' · ', $receipt_bits ) ) . '</p>';
		}
		echo '</div></div>';
	} else {
		echo '<p class="cp-sv-bd-docview__note">' . esc_html__( 'Waiting for the client to sign it in their portal.', 'mankai-crm' ) . '</p>';
	}

	// The content flows in the pane itself - no box around it.
	echo '<div class="cp-sv-bd-docview__paper" aria-label="' . esc_attr__( 'Document content', 'mankai-crm' ) . '">';
	$body = mankai_portal_doc_format_body_html( $fields['body_html'] );
	if ( '' !== trim( $body ) ) {
		echo wp_kses_post( $body );
	} else {
		echo '<p class="cp-sv-bd-docview__empty">' . esc_html__( 'No content is stored for this document.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';

	$pdf_url = function_exists( 'mankai_portal_doc_pdf_url' )
		? (string) mankai_portal_doc_pdf_url( $session_id, $fields['id'], array( 'staff' => true ) )
		: '';

	// Unsigned documents can be taken back. A contract sent to the wrong session,
	// or superseded before the client got to it, was previously only removable
	// from the older Manage documents screen - the panel you land in from
	// Booking details offered no way out at all. A signed one has no delete: the
	// instance is the signed record (see mankai_portal_ajax_doc_delete_instance).
	$can_delete = ! $fields['signed'] && mankai_portal_user_can_manage_document_templates();

	echo '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	if ( '' !== $pdf_url ) {
		echo '<a class="crm-btn crm-btn--primary" href="' . esc_url( $pdf_url ) . '">' . esc_html__( 'Download PDF', 'mankai-crm' ) . '</a>';
	} else {
		echo '<p class="cp-sv-bd-docview__note">' . esc_html__( 'PDF export is not available on this site.', 'mankai-crm' ) . '</p>';
	}
	if ( $can_delete ) {
		echo '<button type="button" class="crm-btn crm-btn--danger cp-sv-bd-docview__delete"'
			. ' data-cp-doc-delete="' . esc_attr( $fields['id'] ) . '"'
			. ' data-cp-doc-entity="' . esc_attr( (string) $fields['entity_id'] ) . '"'
			. ' data-cp-doc-nonce="' . esc_attr( wp_create_nonce( 'mankai_portal_doc_templates' ) ) . '">'
			. esc_html__( 'Delete document', 'mankai-crm' ) . '</button>';
	}
	echo '</div>';

	if ( $can_delete ) {
		$doc_del_strings = array(
			'title'   => __( 'Delete document', 'mankai-crm' ),
			'message' => $fields['is_contract']
				/* translators: %s: document title. */
				? sprintf( __( 'Delete “%s”? The client will no longer see it or be able to sign it. This cannot be undone.', 'mankai-crm' ), $fields['title'] )
				/* translators: %s: document title. */
				: sprintf( __( 'Delete “%s”? The client will no longer see it. This cannot be undone.', 'mankai-crm' ), $fields['title'] ),
			'confirm' => __( 'Delete', 'mankai-crm' ),
			'cancel'  => __( 'Cancel', 'mankai-crm' ),
			'deleted' => __( 'Document deleted.', 'mankai-crm' ),
			'failed'  => __( 'Could not delete the document.', 'mankai-crm' ),
			'network' => __( 'Network error. Please try again.', 'mankai-crm' ),
			'working' => __( 'Deleting…', 'mankai-crm' ),
		);
		// This panel is re-injected (and its scripts re-run) on every open, so the
		// binding is guarded the same way the Manage documents list guards its own.
		// Strings are passed in rather than read from mankaiSeI18n: the panel also
		// renders on surfaces that never print that global.
		mankai_portal_print_script_file(
			'mankai-doc-instance-delete',
			'assets/js/doc-instance-delete.js',
			array(
				'mankaiDocInstanceDelete' => array(
					'strings' => $doc_del_strings,
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				),
			)
		);
	}

	echo '</div></div>';
}
