<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/dashboard-bill-photo.php';
require_once __DIR__ . '/dashboard-home-session-card.php';
require_once __DIR__ . '/dashboard-home-hub-rows.php';
require_once __DIR__ . '/dashboard-home-gallery-slides.php';
require_once __DIR__ . '/dashboard-home-session-files.php';

/**
 * URL of a file bundled with the plugin. (Live client-portal Home dashboard, not a mock, not behind a flag.)
 *
 * @param string $relative Path relative to the plugin folder.
 * @return string
 */
function mankai_portal_home_asset_url( $relative ) {
	$relative = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
	if ( defined( 'MANKAI_PORTAL_URL' ) ) {
		return trailingslashit( MANKAI_PORTAL_URL ) . $relative;
	}
	if ( defined( 'MANKAI_PORTAL_FILE' ) ) {
		return plugins_url( $relative, MANKAI_PORTAL_FILE );
	}
	return $relative;
}

function mankai_portal_home_svg( $name ) {
	$s   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	$e   = '</svg>';
	$map = array(
		'gallery'    => $s . '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>' . $e,
		'calendar'   => $s . '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' . $e,
		'clock'      => $s . '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>' . $e,
		'camera'     => $s . '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>' . $e,
		'check'      => $s . '<polyline points="20 6 9 17 4 12"/>' . $e,
		'doc'        => $s . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>' . $e,
		'card'       => $s . '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>' . $e,
		'form'       => $s . '<path d="M9 11h6M9 15h4"/><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>' . $e,
		'folder'     => $s . '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>' . $e,
		'dollar'     => $s . '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>' . $e,
		'receipt'    => $s . '<path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5-2 1.5-2.5-1.5L5 21z"/><path d="M9 8h6M9 12h6M9 16h3"/>' . $e,
		'chev-left'  => $s . '<path d="M15 18l-6-6 6-6"/>' . $e,
		'chev-right' => $s . '<path d="M9 18l6-6-6-6"/>' . $e,
		'pin'        => $s . '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 1 1 18 0z"/><circle cx="12" cy="10" r="3"/>' . $e,
		'star'       => $s . '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>' . $e,
	);
	return isset( $map[ $name ] ) ? $map[ $name ] : $map['folder'];
}

function mankai_portal_home_plain_copy( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$from = array( '—', '–', '“', '”', '‘', '’' );
	$to   = array( ', ', ' to ', '"', '"', "'", "'" );
	return str_replace( $from, $to, $text );
}

function mankai_portal_home_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_format_money' ) ) {
		return wp_strip_all_tags( (string) mankai_portal_format_money( (float) $amount, (string) $currency ) );
	}
	return number_format( (float) $amount, 2 );
}

function mankai_portal_home_studio_name() {
	if ( function_exists( 'mankai_conv_portal_studio_name' ) ) {
		$name = sanitize_text_field( (string) mankai_conv_portal_studio_name() );
		if ( '' !== $name ) {
			return $name;
		}
	}
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$name     = '';
	if ( function_exists( 'mankai_portal_get_resolved_shell_brand_text' ) ) {
		$name = sanitize_text_field(
			(string) mankai_portal_get_resolved_shell_brand_text( is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array() )
		);
	}
	if ( '' === $name ) {
		$name = sanitize_text_field( (string) get_bloginfo( 'name' ) );
	}
	return '' !== $name ? $name : __( 'the studio', 'mankai-crm' );
}

/**
 * Short studio name for the phone header.
 *
 * @return string
 */
function mankai_portal_home_studio_short_name() {
	$name = mankai_portal_home_studio_name();
	$name = trim( (string) preg_replace( '/\s+Photography\.?$/i', '', $name ) );
	return '' !== $name ? $name : mankai_portal_home_studio_name();
}

/**
 * Header subtitle: list name on PWA records, otherwise the route greeting.
 *
 * @param string $route_key  Current portal route.
 * @param string $here_label Trail / record title.
 * @return string
 */
function mankai_portal_home_greeting_subtitle( $route_key, $here_label = '' ) {
	$route_key  = sanitize_key( (string) $route_key );
	$here_label = trim( wp_strip_all_tags( (string) $here_label ) );

	if ( function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface()
		&& function_exists( 'mankai_portal_pwa_is_record_route' ) && mankai_portal_pwa_is_record_route( $route_key ) ) {
		$ctx    = function_exists( 'mankai_portal_pwa_get_backbar_context' )
			? mankai_portal_pwa_get_backbar_context( $route_key )
			: array();
		$parent = sanitize_text_field( (string) ( $ctx['parent_label'] ?? '' ) );
		if ( '' !== $parent ) {
			return rtrim( $parent, '.' ) . '.';
		}
	}

	$generic = array(
		__( 'View Session', 'mankai-crm' ),
		__( 'View Gallery', 'mankai-crm' ),
		__( 'View Quote', 'mankai-crm' ),
		__( 'Invoices', 'mankai-crm' ),
	);
	$detail  = in_array( $route_key, array( 'session_view', 'gallery_view', 'quote_view', 'billing' ), true );
	if ( $detail && '' !== $here_label && ! in_array( $here_label, $generic, true ) ) {
		return rtrim( $here_label, '.' ) . '.';
	}

	switch ( $route_key ) {
		case 'messages':
		case 'support':
			return __( 'Your messages.', 'mankai-crm' );
		case 'sessions':
			return __( 'Your sessions.', 'mankai-crm' );
		case 'session_view':
			return __( 'Your session.', 'mankai-crm' );
		case 'billing':
			return __( 'Your invoices.', 'mankai-crm' );
		case 'transactions':
			return __( 'Your transactions.', 'mankai-crm' );
		case 'print_shop':
			return __( 'Your print orders.', 'mankai-crm' );
		case 'settings':
			return __( 'Your account.', 'mankai-crm' );
		case 'notifications':
			return __( 'Your activity.', 'mankai-crm' );
		case 'documents':
			return __( 'Your documents.', 'mankai-crm' );
		case 'gallery_view':
			return __( 'Your gallery.', 'mankai-crm' );
		case 'quotes':
			return __( 'Your quotes.', 'mankai-crm' );
		case 'quote_view':
			return __( 'Your quote.', 'mankai-crm' );
		case 'appointments':
			return __( 'Your appointments.', 'mankai-crm' );
		case 'assets':
			return __( 'Your files.', 'mankai-crm' );
		case 'questionnaire_fill':
			return __( 'Your questionnaire.', 'mankai-crm' );
		default:
			return sprintf(
				/* translators: %s: studio or business name */
				__( 'Welcome to %s.', 'mankai-crm' ),
				mankai_portal_home_studio_name()
			);
	}
}

function mankai_portal_home_greeting_parts( $user, $route_key = 'dashboard', $here_label = '' ) {
	$first = '';
	if ( $user instanceof WP_User ) {
		$first = sanitize_text_field( (string) $user->first_name );
		if ( '' === $first ) {
			$first = sanitize_text_field( (string) $user->display_name );
		}
	}

	$hour = (int) current_time( 'G' );
	$pwa  = function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
	if ( $pwa ) {
		if ( $hour < 12 ) {
			$hello = _x( 'Morning', 'client greeting on the phone app', 'mankai-crm' );
		} elseif ( $hour < 17 ) {
			$hello = _x( 'Afternoon', 'client greeting on the phone app', 'mankai-crm' );
		} else {
			$hello = _x( 'Evening', 'client greeting on the phone app', 'mankai-crm' );
		}
	} elseif ( $hour < 12 ) {
		$hello = _x( 'Good morning', 'greeting shown to a client', 'mankai-crm' );
	} elseif ( $hour < 17 ) {
		$hello = _x( 'Good afternoon', 'greeting shown to a client', 'mankai-crm' );
	} else {
		$hello = _x( 'Good evening', 'greeting shown to a client', 'mankai-crm' );
	}

	$subtitle = mankai_portal_home_greeting_subtitle( $route_key, $here_label );
	if ( $pwa && in_array( sanitize_key( (string) $route_key ), array( 'dashboard', 'sessions', '' ), true ) ) {
		$subtitle = mankai_portal_home_studio_short_name();
	}

	/* translators: 1: time-of-day greeting such as "Good morning", 2: the client's first name; the first form has only the greeting, for a client whose first name is not known */
	$title = '' === $first ? sprintf( _x( '%s.', 'client portal greeting without a name', 'mankai-crm' ), $hello ) : sprintf( _x( '%1$s, %2$s.', 'client portal greeting with the client first name', 'mankai-crm' ), $hello, $first );

	return array(
		'title'    => $title,
		'subtitle' => $subtitle,
	);
}

function mankai_portal_home_header_hello_html( $user, $route_key = 'dashboard', $here_label = '' ) {
	$greet = mankai_portal_home_greeting_parts( $user instanceof WP_User ? $user : null, $route_key, $here_label );
	$html  = '<div class="cp-app-header__hello">';
	$html .= '<p class="cp-app-header__hello-title">' . esc_html( (string) ( $greet['title'] ?? '' ) ) . '</p>';
	$html .= '<p class="cp-app-header__hello-sub">' . esc_html( (string) ( $greet['subtitle'] ?? '' ) ) . '</p>';
	$html .= '</div>';
	return $html;
}

function mankai_portal_home_session_type_row( $type_key ) {
	$type_key   = sanitize_key( (string) $type_key );
	$type_label = function_exists( 'mankai_get_session_type_label' ) ? mankai_get_session_type_label( $type_key ) : $type_key;
	$type_data  = array();
	$settings   = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$st_config  = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $st_config as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$k = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( $k === $type_key ) {
			$type_label = sanitize_text_field( (string) ( $st['label'] ?? $type_label ) );
			$type_data  = $st;
			break;
		}
	}
	$image_id  = absint( $type_data['featured_image'] ?? 0 );
	$image_url = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'large' ) : '';
	if ( $image_id && '' === $image_url ) {
		$image_url = (string) wp_get_attachment_image_url( $image_id, 'full' );
	}
	return array(
		'label' => $type_label ? $type_label : __( 'Session', 'mankai-crm' ),
		'data'  => $type_data,
		'image' => $image_url,
	);
}

function mankai_portal_home_status_pill_class( $status ) {
	$status = sanitize_key( (string) $status );
	if ( in_array( $status, array( 'confirmed', 'completed', 'delivered', 'paid', 'active' ), true ) ) {
		return 'cp-home-pill--ok';
	}
	if ( in_array( $status, array( 'in_review', 'in-review' ), true ) ) {
		return 'cp-home-pill--wait';
	}
	if ( in_array( $status, array( 'pending', 'waiting', 'paused', 'on_hold', 'awaiting' ), true ) || false !== strpos( $status, 'wait' ) ) {
		return 'cp-home-pill--wait';
	}
	return 'cp-home-pill--info';
}

function mankai_portal_home_format_when_line( $raw_date, $raw_time, $duration_min ) {
	$date_ts = 0;
	if ( function_exists( 'mankai_portal_session_date_local_timestamp' ) ) {
		$date_ts = (int) mankai_portal_session_date_local_timestamp( (string) $raw_date );
	} elseif ( $raw_date ) {
		$date_ts = (int) strtotime( (string) $raw_date );
	}
	$date_display = $date_ts ? mankai_portal_client_date( 'long', $date_ts ) : '';
	$time_display = '';
	if ( function_exists( 'mankai_portal_format_session_time_range' ) ) {
		$time_display = (string) mankai_portal_format_session_time_range( (string) $raw_time, absint( $duration_min ) );
	}
	$time_display = mankai_portal_home_plain_copy( $time_display );
	if ( $date_display && $time_display ) {
		return $date_display . ' · ' . $time_display;
	}
	return $date_display ? $date_display : $time_display;
}

/**
 * The session's gallery for its slide's gallery row: published or delivered, and one the viewer may open.
 *
 * @param int $session_id Session post ID.
 * @return array{id:int,count:int,url:string,stage:array<string,string>}|array{} Empty when there is none to show.
 */
function mankai_portal_home_attached_gallery( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_portal_get_gallery_for_session' ) ) {
		return array();
	}
	$g = mankai_portal_get_gallery_for_session( $session_id ); // Only one the gallery page opens for this viewer (unified-gallery-data.php).
	if ( ! is_array( $g ) || empty( $g['ID'] ) || ( function_exists( 'mankai_portal_gallery_user_can_act_as_client' ) && ! mankai_portal_gallery_user_can_act_as_client( $g ) ) ) {
		return array();
	}
	$status = sanitize_key( (string) ( $g['gallery_status'] ?? '' ) );
	if ( ! in_array( $status, array( 'published', 'delivered' ), true ) ) {
		return array();
	}
	$gallery_id = absint( $g['ID'] );
	$count      = function_exists( 'mankai_portal_get_gallery_images' ) ? count( function_exists( 'mankai_gallery_photo_rows' ) ? mankai_gallery_photo_rows( mankai_gallery_client_rows( $gallery_id, $g ) ) : (array) mankai_portal_get_gallery_images( $gallery_id ) ) : 0; // The photos the client sees (galleries/client-view.php); videos aren't photos, shown or hidden.
	$url        = function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '';
	return array(
		'id'    => $gallery_id,
		'count' => $count,
		'url'   => $url,
		'stage' => mankai_portal_gallery_client_stage( $g ),
	);
}

function mankai_portal_home_ics_url( $session_id, $raw_date, $raw_time, $duration_min ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! is_user_logged_in() ) {
		return '';
	}
	$cal_bounds = function_exists( 'mankai_portal_session_get_calendar_start_end_ts' )
		? mankai_portal_session_get_calendar_start_end_ts( (string) $raw_date, (string) $raw_time, absint( $duration_min ) )
		: array(
			'start' => 0,
			'end'   => 0,
		);
	if ( empty( $cal_bounds['start'] ) ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_user_can_access_session' ) && ! mankai_portal_user_can_access_session( get_current_user_id(), $session_id ) ) {
		return '';
	}
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'     => 'mankai_portal_session_ics_download',
				'session_id' => $session_id,
			),
			admin_url( 'admin-post.php' )
		),
		'mankai_session_ics_' . $session_id,
		'_wpnonce'
	);
}

/**
 * Logged-in questionnaire URL (session id only — no public token).
 *
 * @param int $session_id Session post id.
 * @return string
 */
function mankai_portal_home_questionnaire_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return '';
	}
	$fill = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'questionnaire_fill' ) : '';
	return $fill ? mankai_portal_home_with_surface( (string) add_query_arg( 'id', $session_id, $fill ) ) : '';
}

/**
 * Whether this session has a real questionnaire form on it.
 *
 * Session-type "required" alone is not enough - that still leaves an empty slot.
 *
 * @param int $session_id Session post id.
 * @return bool
 */
function mankai_portal_home_session_has_questionnaire( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return false;
	}

	$form_id = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( '' !== $form_id && '0' !== $form_id && function_exists( 'mankai_fb_get_form_by_questionnaire_id' ) ) {
		$form = mankai_fb_get_form_by_questionnaire_id( $form_id );
		if ( is_array( $form ) ) {
			return true;
		}
	} elseif ( '' !== $form_id && '0' !== $form_id ) {
		return true;
	}

	if ( function_exists( 'mankai_fb_get_form_for_post' ) ) {
		$form = mankai_fb_get_form_for_post( $session_id );
		if ( ! is_array( $form ) ) {
			return false;
		}
		if ( function_exists( 'mankai_fb_form_fillable_field_count' ) ) {
			return mankai_fb_form_fillable_field_count( $form ) > 0;
		}
		return true;
	}

	return false;
}

/**
 * Client-portal URL that opens the first unsigned document on a session.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_home_sign_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) || ! function_exists( 'mankai_portal_doc_get_view_url' ) ) {
		return '';
	}
	$inst = mankai_portal_doc_get_primary_unsigned_instance( $session_id );
	if ( ! is_array( $inst ) || empty( $inst['instance_id'] ) ) {
		return '';
	}

	return mankai_portal_home_with_surface( (string) mankai_portal_doc_get_view_url( $session_id, $inst['instance_id'] ) );
}

/**
 * Client-portal URL that opens the signed contract (or first signed document).
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_home_signed_doc_url( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_portal_doc_get_project_instances' ) || ! function_exists( 'mankai_portal_doc_get_view_url' ) ) {
		return '';
	}
	$fallback = '';
	foreach ( (array) mankai_portal_doc_get_project_instances( $session_id ) as $inst ) {
		if ( ! is_array( $inst ) || empty( $inst['instance_id'] ) ) {
			continue;
		}
		$signed = function_exists( 'mankai_portal_doc_is_signed' )
			? mankai_portal_doc_is_signed( $inst )
			: ( ! empty( $inst['signed_at'] ) || ! empty( $inst['signed'] ) );
		if ( ! $signed ) {
			continue;
		}
		$url = (string) mankai_portal_doc_get_view_url( $session_id, $inst['instance_id'] );
		if ( '' === $url ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_doc_instance_is_contract' ) && mankai_portal_doc_instance_is_contract( $inst ) ) {
			return mankai_portal_home_with_surface( $url );
		}
		if ( '' === $fallback ) {
			$fallback = $url;
		}
	}

	return $fallback ? mankai_portal_home_with_surface( $fallback ) : '';
}

/**
 * Whether a session should appear on the hub (not cancelled / no-show).
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_portal_home_session_is_hub_eligible( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_hub_return_is_session' ) && ! mankai_portal_hub_return_is_session( $session_id ) ) {
		return false;
	}
	$status = function_exists( 'get_post_meta' )
		? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) )
		: '';

	return ! in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true );
}

/**
 * Sessions linked from this client's quotes or invoices.
 *
 * Used so a past session with a bill still gets a session slide instead of
 * an invoice / quote card.
 *
 * @param int $user_id Client user ID.
 * @return array<int,int>
 */
function mankai_portal_home_session_ids_linked_from_bills( $user_id ) {
	$user_id = absint( $user_id );
	$ids     = array();
	if ( ! $user_id ) {
		return $ids;
	}

	if ( function_exists( 'mankai_quote_get_for_user' ) && function_exists( 'mankai_quote_get' ) ) {
		foreach ( (array) mankai_quote_get_for_user( $user_id, 40 ) as $post ) {
			$qid = absint( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
			if ( ! $qid ) {
				continue;
			}
			$sid = mankai_portal_home_quote_attached_session_id( mankai_quote_get( $qid ) );
			if ( $sid && mankai_portal_home_session_is_hub_eligible( $sid ) ) {
				$ids[ $sid ] = $sid;
			}
		}
	}

	if ( function_exists( 'mankai_portal_get_general_invoices_for_user' ) ) {
		foreach ( (array) mankai_portal_get_general_invoices_for_user( $user_id, array( 'posts_per_page' => 40 ) ) as $post ) {
			$iid = absint( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
			if ( ! $iid ) {
				continue;
			}
			$sid = mankai_portal_home_invoice_attached_session_id( $iid );
			if ( $sid && mankai_portal_home_session_is_hub_eligible( $sid ) ) {
				$ids[ $sid ] = $sid;
			}
		}
	}

	return array_values( $ids );
}

/**
 * Every hub session for this client: upcoming first, then past.
 *
 * Do not use the dashboard snapshot helper — that drops past sessions as
 * soon as anything upcoming exists, which turned those sessions into
 * leftover invoice slides.
 *
 * @param int $user_id Client user ID.
 * @return array<int,int>
 */
function mankai_portal_home_collect_session_ids( $user_id ) {
	$user_id = absint( $user_id );
	$seen    = array();
	$now     = time();
	$up      = array();
	$past    = array();

	$push = static function ( $sid ) use ( &$seen, &$up, &$past, $now ) {
		$sid = absint( $sid );
		if ( ! $sid || isset( $seen[ $sid ] ) || ! mankai_portal_home_session_is_hub_eligible( $sid ) ) {
			return;
		}
		$seen[ $sid ] = true;
		$raw          = function_exists( 'get_post_meta' )
			? sanitize_text_field( (string) get_post_meta( $sid, 'mankai_session_date', true ) )
			: '';
		$ts           = $raw ? (int) strtotime( $raw ) : 0;
		$row          = array(
			'id' => $sid,
			'ts' => $ts,
		);
		if ( $ts >= $now ) {
			$up[] = $row;
		} else {
			$past[] = $row;
		}
	};

	$result = function_exists( 'mankai_portal_get_sessions_for_user' )
		? mankai_portal_get_sessions_for_user( $user_id, 50 )
		: array( 'posts' => array() );
	foreach ( (array) ( $result['posts'] ?? array() ) as $post ) {
		$push( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
	}
	foreach ( mankai_portal_home_session_ids_linked_from_bills( $user_id ) as $sid ) {
		$push( $sid );
	}

	usort(
		$up,
		static function ( $a, $b ) {
			return ( (int) ( $a['ts'] ?? 0 ) ) <=> ( (int) ( $b['ts'] ?? 0 ) );
		}
	);
	usort(
		$past,
		static function ( $a, $b ) {
			return ( (int) ( $b['ts'] ?? 0 ) ) <=> ( (int) ( $a['ts'] ?? 0 ) );
		}
	);

	$ids = array();
	foreach ( array_merge( $up, $past ) as $row ) {
		$ids[] = absint( $row['id'] ?? 0 );
	}

	return array_values( array_filter( $ids ) );
}

/**
 * A slide photo URL, or the bundled fallback when there is none.
 *
 * @param string $image_url    Photo URL, may be empty.
 * @param string $fallback_rel Fallback image, relative to the plugin folder.
 * @return string
 */
function mankai_portal_home_cover_url( $image_url, $fallback_rel ) {
	$src = trim( (string) $image_url );
	if ( '' !== $src ) {
		return $src;
	}
	return mankai_portal_home_asset_url( $fallback_rel );
}

/**
 * Session cover URL: session/type photo, then the shared sample fallback.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $type       Session type row.
 * @return string
 */
function mankai_portal_home_session_cover_url( $session_id, $type ) {
	$session_id = absint( $session_id );
	$type       = is_array( $type ) ? $type : array();
	if ( $session_id && function_exists( 'mankai_portal_svp_cover_attachment_id' ) ) {
		$att = absint( mankai_portal_svp_cover_attachment_id( $session_id, is_array( $type['data'] ?? null ) ? $type['data'] : array() ) );
		if ( $att && function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = (string) wp_get_attachment_image_url( $att, 'full' );
			if ( '' === $url ) {
				$url = (string) wp_get_attachment_image_url( $att, 'large' );
			}
			if ( '' !== $url ) {
				return $url;
			}
		}
	}
	if ( $session_id && function_exists( 'get_the_post_thumbnail_url' ) ) {
		$thumb = (string) get_the_post_thumbnail_url( $session_id, 'full' );
		if ( '' !== $thumb ) {
			return $thumb;
		}
	}
	return mankai_portal_home_cover_url( (string) ( $type['image'] ?? '' ), 'assets/img/wm-sample-photo.jpg' );
}

/**
 * One This-session row. Facts have no CTA. Actionable rows keep existing URLs.
 *
 * @param string               $icon  Icon key.
 * @param string               $tone  mute|due|wait|info|ok.
 * @param string               $title Title.
 * @param string               $sub   Subtitle.
 * @param string               $cta   CTA label.
 * @param string               $url   Destination.
 * @param array<string, mixed> $extra Optional: 'button' (render a button), 'attrs' (data-/aria- attributes).
 * @return string
 */
function mankai_portal_home_render_hub_row( $icon, $tone, $title, $sub = '', $cta = '', $url = '', $extra = array() ) {
	$title = sanitize_text_field( (string) $title );
	if ( '' === $title ) {
		return '';
	}
	$tone    = sanitize_key( (string) $tone );
	$allowed = array( 'mute', 'due', 'wait', 'info', 'ok', 'danger', 'idle' );
	if ( ! in_array( $tone, $allowed, true ) ) {
		$tone = 'mute';
	}
	$extra  = is_array( $extra ) ? $extra : array();
	$is_btn = ! empty( $extra['button'] );
	$idle   = ( 'idle' === $tone );
	$sub    = sanitize_text_field( (string) $sub );
	$cta    = $idle ? '' : sanitize_text_field( (string) $cta );
	$url    = ( $idle || $is_btn ) ? '' : mankai_portal_home_with_surface( (string) $url );
	$go     = $is_btn ? ( '' !== $cta ) : ( '' !== $url && '' !== $cta );
	if ( $is_btn && ! $idle ) {
		$tag = 'button';
	} elseif ( $go ) {
		$tag = 'a';
	} else {
		$tag = 'div';
	}
	$icon_key = sanitize_key( (string) $icon );
	if ( '' === $icon_key ) {
		$icon_key = 'folder';
	}

	$class = 'cp-hub-row cp-hub-row--' . $icon_key;
	if ( $idle ) {
		$class .= ' cp-hub-row--idle';
	}

	$html = '<' . $tag . ' class="' . esc_attr( $class ) . '"';
	if ( $go && ! $is_btn ) {
		$html .= ' href="' . esc_url( $url ) . '"';
	}
	if ( $is_btn && ! $idle ) {
		$html .= ' type="button"';
	}
	if ( ! $idle ) {
		$attrs = isset( $extra['attrs'] ) && is_array( $extra['attrs'] ) ? $extra['attrs'] : array();
		foreach ( $attrs as $attr_key => $attr_val ) {
			$key = sanitize_key( (string) $attr_key );
			if ( '' === $key ) {
				continue;
			}
			$allowed_attr = ( 0 === strpos( $key, 'data-' ) || 0 === strpos( $key, 'aria-' ) || in_array( $key, array( 'target', 'rel' ), true ) );
			if ( ! $allowed_attr ) {
				continue;
			}
			$html .= ' ' . $key . '="' . esc_attr( (string) $attr_val ) . '"';
		}
	}
	if ( $idle ) {
		$html .= ' aria-disabled="true"';
	}
	$html .= '>';
	$html .= '<span class="cp-hub-mark cp-hub-mark--' . esc_attr( $tone ) . '" aria-hidden="true">' . mankai_portal_home_svg( $icon_key ) . '</span>';
	$html .= '<div><strong>' . esc_html( $title ) . '</strong>';
	if ( '' !== $sub ) {
		$html .= '<small>' . esc_html( $sub ) . '</small>';
	}
	$html .= '</div>';
	if ( $go ) {
		$html .= '<span class="cp-hub-go">' . esc_html( $cta ) . '</span>';
	}
	$html .= '</' . $tag . '>';
	return $html;
}

/**
 * One session slide for the Overview hub.
 *
 * @param int $session_id Session ID.
 * @param int $index      Slide index.
 * @return array<string, mixed>|string Slide, or '' when the session can't be shown.
 */
function mankai_portal_home_render_session_card( $session_id, $index ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_portal_get_session_snapshot' ) ) {
		return '';
	}
	$snap = mankai_portal_get_session_snapshot( $session_id );
	if ( empty( $snap ) ) {
		return '';
	}

	$state     = mankai_portal_home_session_card_state( $session_id, $snap );
	$when_bits = mankai_portal_home_session_card_when_bits( $state );
	$list      = mankai_portal_home_session_card_list( $session_id, $state );
	$heading   = $state['title'] ? $state['title'] : $state['type']['label'];

	$html = mankai_portal_home_session_card_open_html( $session_id, $index, $state, $when_bits, $list );
	if ( function_exists( 'mankai_portal_svp_render_testimonial_module' ) ) {
		$viewer = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
		$html  .= mankai_portal_svp_render_testimonial_module( $session_id, $viewer );
	}
	$html .= '</article>';

	return array(
		'html'       => $html,
		'cover'      => mankai_portal_home_session_cover_url( $session_id, $state['type'] ),
		'kind'       => 'session',
		'session_id' => $session_id,
		'title'      => $heading,
		'upcoming'   => $state['upcoming'],
	);
}

/**
 * Print orders placed from this session's gallery.
 *
 * The print-order list page is gone, so the orders hang off the session slide
 * they came from and open straight into the order record.
 *
 * @param int $session_id Session ID.
 * @return array<int, array<string, string>> Rows of title / sub / url.
 */
function mankai_portal_home_collect_session_print_orders( $session_id ) {
	$session_id = absint( $session_id );
	$user_id    = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	if ( ! $session_id || ! $user_id || ! function_exists( 'mankai_portal_prints_order_ids_for_user' ) ) {
		return array();
	}

	$base = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'print_shop' )
		: '';
	if ( '' === $base ) {
		return array();
	}

	$out = array();
	foreach ( mankai_portal_prints_order_ids_for_user( $user_id ) as $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			continue;
		}
		$owner = function_exists( 'mankai_portal_hub_return_print_order_session_id' )
			? absint( mankai_portal_hub_return_print_order_session_id( $order_id ) )
			: 0;
		if ( $owner !== $session_id ) {
			continue;
		}

		$status = (string) get_post_meta( $order_id, 'mankai_print_order_status', true );
		$label  = function_exists( 'mankai_portal_prints_status_label' )
			? (string) mankai_portal_prints_status_label( $status )
			: '';
		$sub    = sprintf(
			/* translators: %d: print order id */
			__( 'Order #%d', 'mankai-crm' ),
			$order_id
		);
		if ( '' !== $label ) {
			$sub = $label . ' · ' . $sub;
		}

		$out[] = array(
			'title' => __( 'Print order', 'mankai-crm' ),
			'sub'   => $sub,
			'url'   => mankai_portal_home_with_surface( (string) add_query_arg( 'cp_print_order', $order_id, $base ) ),
		);
	}

	return $out;
}

/**
 * Phase invoices under a milestone-billed session, for the This-session pay row.
 *
 * @param int    $session_id Session ID.
 * @param string $currency   Currency code for amounts.
 * @return array<int, array{invoice_id:int,title:string,sub:string,cta:string,url:string,tone:string,icon:string}>
 */
function mankai_portal_home_session_phase_invoice_rows( $session_id, $currency = 'USD' ) {
	$session_id = absint( $session_id );
	$currency   = sanitize_text_field( (string) $currency );
	if ( '' === $currency ) {
		$currency = 'USD';
	}
	if ( ! $session_id || ! function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) || ! mankai_portal_project_entity_uses_milestone_billing( $session_id ) ) {
		return array();
	}
	if ( ! function_exists( 'mankai_portal_get_project_milestones' ) ) {
		return array();
	}

	$user_id = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $user_id > 0 && function_exists( 'mankai_portal_user_can_access_session' ) && ! mankai_portal_user_can_access_session( $user_id, $session_id ) ) {
		return array();
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$out = array();
	$idx = 0;

	foreach ( (array) mankai_portal_get_project_milestones( $session_id ) as $row ) {
		++$idx;
		if ( ! is_array( $row ) ) {
			continue;
		}
		$iid = isset( $row['invoice_id'] ) ? absint( $row['invoice_id'] ) : 0;
		if ( $iid < 1 ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_bill_pay_wallet_invoice_post_is_listable' ) && ! mankai_portal_bill_pay_wallet_invoice_post_is_listable( $iid ) ) {
			continue;
		}

		$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
		if ( '' === $title && function_exists( 'get_the_title' ) ) {
			$title = sanitize_text_field( wp_strip_all_tags( html_entity_decode( (string) get_the_title( $iid ), ENT_QUOTES, 'UTF-8' ) ) );
		}
		if ( '' === $title ) {
			$title = sprintf(
				/* translators: %d: phase ordinal */
				__( 'Phase #%d', 'mankai-crm' ),
				$idx
			);
		}

		$url = function_exists( 'mankai_portal_home_invoice_view_url' )
			? mankai_portal_home_invoice_view_url( $iid )
			: '';
		if ( '' === $url ) {
			continue;
		}

		$remaining = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $iid ) : 0.0;
		if ( $remaining > $tol ) {
			$out[] = array(
				'invoice_id' => $iid,
				'title'      => $title,
				'sub'        => mankai_portal_home_money( $remaining, $currency ),
				'cta'        => __( 'Pay', 'mankai-crm' ),
				'url'        => $url,
				'tone'       => 'due',
				'icon'       => 'dollar',
			);
		} else {
			$out[] = array(
				'invoice_id' => $iid,
				'title'      => $title,
				'sub'        => __( 'Paid', 'mankai-crm' ),
				'cta'        => __( 'View invoice', 'mankai-crm' ),
				'url'        => $url,
				'tone'       => 'ok',
				'icon'       => 'check',
			);
		}
	}

	return $out;
}

/**
 * This-session pay row for phase billing: the original row toggles invoices underneath.
 *
 * Never links the parent session pay URL (that page only refuses a parent invoice).
 *
 * @param array<string, mixed>                                                                                    $ctx        Snapshot flags.
 * @param array<int, array{invoice_id:int,title:string,sub:string,cta:string,url:string,tone:string,icon:string}> $phase_rows Child invoices.
 * @return string
 */
function mankai_portal_home_render_hub_phase_pay_block( $ctx, $phase_rows ) {
	$ctx        = is_array( $ctx ) ? $ctx : array();
	$phase_rows = is_array( $phase_rows ) ? $phase_rows : array();
	$tol        = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$title      = sanitize_text_field( (string) ( $ctx['title'] ?? '' ) );
	$currency   = (string) ( $ctx['currency'] ?? 'USD' );
	$remaining  = (float) ( $ctx['remaining'] ?? 0 );
	$paid       = (float) ( $ctx['paid'] ?? 0 );
	$total      = (float) ( $ctx['total'] ?? 0 );
	$fully_paid = ! empty( $ctx['fully_paid'] ) && ( $total > $tol || $paid > 0 );

	$phase_lbl = __( 'Phase billing', 'mankai-crm' );
	if ( $fully_paid ) {
		$icon   = 'check';
		$tone   = 'ok';
		$ptitle = __( 'Paid in full', 'mankai-crm' );
		$psub   = $phase_lbl;
	} elseif ( $remaining > $tol ) {
		$item   = array(
			'kind'   => 'pay_balance',
			'amount' => mankai_portal_home_money( $remaining, $currency ),
			'entity' => $title,
		);
		$copy   = mankai_portal_home_needs_copy_from_item( $item );
		$icon   = 'dollar';
		$tone   = 'due';
		$ptitle = $copy['title'];
		$psub   = $phase_lbl;
	} else {
		$icon   = 'dollar';
		$tone   = 'idle';
		$ptitle = $phase_lbl;
		$psub   = __( 'Not ready yet', 'mankai-crm' );
	}

	if ( empty( $phase_rows ) ) {
		return mankai_portal_home_render_hub_row( $icon, $tone, $ptitle, $psub );
	}

	$pcta  = __( 'Invoices', 'mankai-crm' );
	$html  = '<details class="cp-hub-phases">';
	$html .= '<summary class="cp-hub-row cp-hub-row--' . esc_attr( $icon ) . '">';
	$html .= '<span class="cp-hub-mark cp-hub-mark--' . esc_attr( $tone ) . '" aria-hidden="true">' . mankai_portal_home_svg( $icon ) . '</span>';
	$html .= '<div><strong>' . esc_html( $ptitle ) . '</strong>';
	if ( '' !== $psub ) {
		$html .= '<small>' . esc_html( $psub ) . '</small>';
	}
	$html .= '</div>';
	$html .= '<span class="cp-hub-go">' . esc_html( $pcta ) . '</span>';
	$html .= '</summary>';
	$html .= '<div class="cp-hub-phases__list">';
	foreach ( $phase_rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$html .= mankai_portal_home_render_hub_row(
			(string) ( $row['icon'] ?? 'dollar' ),
			(string) ( $row['tone'] ?? 'due' ),
			(string) ( $row['title'] ?? '' ),
			(string) ( $row['sub'] ?? '' ),
			(string) ( $row['cta'] ?? '' ),
			(string) ( $row['url'] ?? '' )
		);
	}
	$html .= '</div></details>';

	return $html;
}

/**
 * Actionable This-session rows (pay / sign / questions / gallery / prints) plus
 * leftover session-tied needs.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @return string
 */
function mankai_portal_home_render_session_hub_action_rows( $session_id, $ctx ) {
	$session_id = absint( $session_id );
	$ctx        = is_array( $ctx ) ? $ctx : array();
	$title      = sanitize_text_field( (string) ( $ctx['title'] ?? '' ) );
	$gallery    = is_array( $ctx['gallery'] ?? null ) ? $ctx['gallery'] : array();
	$seen       = array();

	$mark = static function ( $url ) use ( &$seen ) {
		$key = strtolower( (string) $url );
		if ( '' === $key || isset( $seen[ $key ] ) ) {
			return false;
		}
		$seen[ $key ] = true;
		return true;
	};

	$html  = mankai_portal_home_hub_pay_rows( $session_id, $ctx, $title, $mark );
	$sign  = mankai_portal_home_hub_sign_rows( $session_id, $ctx, $title, mankai_portal_home_hub_find_sign_url( $session_id, $ctx ), $mark );
	$html .= $sign['html'];
	$quest = mankai_portal_home_hub_questionnaire_rows( $session_id, $ctx, $title, $mark );
	$html .= $quest['html'];
	$html .= mankai_portal_home_hub_gallery_row( $gallery, $mark ) . mankai_portal_home_hub_file_rows( $session_id, $mark );
	$html .= mankai_portal_home_hub_print_order_rows( $session_id, $mark );
	$html .= mankai_portal_home_hub_leftover_rows( $session_id, $ctx, $title, $mark, $quest['shown'], $sign['shown'] );

	$html .= mankai_portal_home_render_testimonial_hub_row( $session_id );

	return $html;
}

/**
 * Review-session row for the This-session list. Opens the review module.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_home_render_testimonial_hub_row( $session_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! function_exists( 'mankai_testimonial_incentive_portal_surface' ) ) {
		return '';
	}
	$viewer  = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$surface = mankai_testimonial_incentive_portal_surface( $session_id, $viewer );
	if ( empty( $surface['mode'] ) ) {
		return '';
	}

	$mode   = sanitize_key( (string) $surface['mode'] );
	$mod_id = function_exists( 'mankai_portal_svp_testimonial_module_id' )
		? mankai_portal_svp_testimonial_module_id( $session_id )
		: ( 'cp-tm-module-' . $session_id );

	if ( 'google' === $mode ) {
		$url = function_exists( 'mankai_testimonial_incentive_google_review_url' )
			? mankai_testimonial_incentive_google_review_url( $surface['settings'] ?? null )
			: '';
		if ( '' === $url ) {
			return '';
		}
		return mankai_portal_home_render_hub_row(
			'star',
			'info',
			__( 'Leave a Google review', 'mankai-crm' ),
			'',
			__( 'Open', 'mankai-crm' ),
			$url,
			array(
				'attrs' => array(
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			)
		);
	}

	$open = array(
		'button' => true,
		'attrs'  => array(
			'data-cp-tm-open' => $mod_id,
			'aria-haspopup'   => 'dialog',
			'aria-controls'   => $mod_id,
			'aria-expanded'   => 'false',
		),
	);

	if ( 'once' === $mode ) {
		return mankai_portal_home_render_hub_row(
			'check',
			'ok',
			__( 'Already reviewed', 'mankai-crm' ),
			__( 'We only allow one review per client. Thank you anyway.', 'mankai-crm' ),
			__( 'View', 'mankai-crm' ),
			'',
			$open
		);
	}

	if ( 'thanks' === $mode ) {
		return mankai_portal_home_render_hub_row(
			'check',
			'ok',
			__( 'Session reviewed', 'mankai-crm' ),
			__( 'Thanks for sharing', 'mankai-crm' ),
			__( 'View', 'mankai-crm' ),
			'',
			$open
		);
	}

	return mankai_portal_home_render_hub_row(
		'star',
		'info',
		__( 'Review session', 'mankai-crm' ),
		__( 'Share how the session went', 'mankai-crm' ),
		__( 'Review', 'mankai-crm' ),
		'',
		$open
	);
}

/**
 * Unsigned document rows for the home Needs-you list.
 *
 * @param int  $user_id     User ID.
 * @param bool $sessions_on Whether sessions are enabled.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_collect_unsigned_docs( $user_id, $sessions_on ) {
	$out = array();
	if ( ! function_exists( 'mankai_portal_doc_get_project_instances' ) || ! function_exists( 'mankai_portal_doc_is_signed' ) ) {
		return $out;
	}
	$push = static function ( $entity_id, $title, $inst ) use ( &$out ) {
		if ( ! is_array( $inst ) || mankai_portal_doc_is_signed( $inst ) ) {
			return;
		}
		$url   = function_exists( 'mankai_portal_doc_get_view_url' )
			? mankai_portal_doc_get_view_url( $entity_id, $inst['instance_id'] ?? '' )
			: '';
		$out[] = array(
			'tone'       => 'wait',
			'icon'       => 'doc',
			'title'      => sanitize_text_field( (string) ( $inst['title'] ?? __( 'document', 'mankai-crm' ) ) ),
			'sub'        => $title,
			'url'        => $url,
			'cta'        => __( 'Sign', 'mankai-crm' ),
			'session_id' => absint( $entity_id ),
			'doc_type'   => sanitize_key( (string) ( $inst['type'] ?? '' ) ),
		);
	};

	if ( $sessions_on ) {
		$result = function_exists( 'mankai_portal_get_sessions_for_user' ) ? mankai_portal_get_sessions_for_user( $user_id, 50 ) : array( 'posts' => array() );
		foreach ( (array) ( $result['posts'] ?? array() ) as $post ) {
			if ( ! ( $post instanceof WP_Post ) ) {
				continue;
			}
			$sid = absint( $post->ID );
			foreach ( (array) mankai_portal_doc_get_project_instances( $sid ) as $inst ) {
				$push( $sid, '' !== $post->post_title ? $post->post_title : __( 'Session', 'mankai-crm' ), $inst );
			}
		}
	}
	return $out;
}

function mankai_portal_home_needs_tone_from_color( $color ) {
	$color = strtolower( (string) $color );
	if ( false !== strpos( $color, 'dc2626' ) || false !== strpos( $color, 'b42318' ) ) {
		return 'danger';
	}
	if ( false !== strpos( $color, '059669' ) || false !== strpos( $color, '047857' ) ) {
		return 'ok';
	}
	if ( false !== strpos( $color, '2563eb' ) || false !== strpos( $color, '1d4ed8' ) || false !== strpos( $color, '7c3aed' ) ) {
		return 'info';
	}
	return 'wait';
}

/**
 * Icon key for a Needs-you attention item.
 *
 * @param array<string, mixed> $item Attention row.
 * @return string
 */
function mankai_portal_home_needs_icon_from_item( $item ) {
	$kind  = mankai_portal_home_needs_kind( $item );
	$label = strtolower( (string) ( $item['label'] ?? '' ) );
	if ( 0 === strpos( $kind, 'pay' ) || false !== strpos( $label, 'pay' ) || false !== strpos( $label, 'payment' ) || false !== strpos( $label, 'balance' ) ) {
		return 'card';
	}
	if ( 'gallery' === $kind || 'select_photos' === $kind || false !== strpos( $label, 'gallery' ) || false !== strpos( $label, 'photo' ) ) {
		return 'gallery';
	}
	if ( 'questionnaire' === $kind || false !== strpos( $label, 'questionnaire' ) ) {
		return 'form';
	}
	if ( 'quote' === $kind || false !== strpos( $label, 'quote' ) ) {
		return 'doc';
	}
	if ( 'custom' === $kind ) {
		return 'form';
	}
	return 'doc';
}

/**
 * Kind for a leftover hub row, including custom tasks named like a real action.
 *
 * @param array<string, mixed> $item Attention row.
 * @return string
 */
function mankai_portal_home_attn_effective_kind( $item ) {
	$kind = mankai_portal_home_needs_kind( $item );
	if ( $kind && 'custom' !== $kind ) {
		return $kind;
	}
	$blob = strtolower(
		(string) ( $item['label'] ?? '' ) . ' ' .
		(string) ( $item['title'] ?? '' ) . ' ' .
		(string) ( $item['desc'] ?? '' )
	);
	if ( false !== strpos( $blob, 'questionnaire' ) || false !== strpos( $blob, 'intake' ) ) {
		return 'questionnaire';
	}
	if ( false !== strpos( $blob, 'sign' ) || false !== strpos( $blob, 'contract' ) || false !== strpos( $blob, 'agreement' ) ) {
		return 'sign';
	}
	if ( false !== strpos( $blob, 'retainer' ) ) {
		return 'pay_retainer';
	}
	if ( false !== strpos( $blob, 'pay' ) || false !== strpos( $blob, 'balance' ) || false !== strpos( $blob, 'invoice' ) ) {
		return 'pay_balance';
	}
	if ( false !== strpos( $blob, 'gallery' ) ) {
		return 'gallery';
	}

	return $kind;
}

/**
 * Kind key for a Needs-you attention item.
 *
 * @param array<string, mixed> $item Attention row.
 * @return string
 */
function mankai_portal_home_needs_kind( $item ) {
	$kind = sanitize_key( (string) ( $item['kind'] ?? '' ) );
	if ( '' !== $kind ) {
		return $kind;
	}
	$blob = strtolower( (string) ( $item['label'] ?? '' ) . ' ' . (string) ( $item['desc'] ?? '' ) );
	if ( false !== strpos( $blob, 'retainer' ) ) {
		return 'pay_retainer';
	}
	if ( false !== strpos( $blob, 'pay' ) || false !== strpos( $blob, 'balance' ) || false !== strpos( $blob, 'payment' ) ) {
		return 'pay_balance';
	}
	if ( false !== strpos( $blob, 'gallery' ) ) {
		return 'gallery';
	}
	if ( false !== strpos( $blob, 'questionnaire' ) ) {
		return 'questionnaire';
	}
	if ( false !== strpos( $blob, 'quote' ) ) {
		return 'quote';
	}
	if ( false !== strpos( $blob, 'sign' ) || false !== strpos( $blob, 'contract' ) ) {
		return 'sign';
	}
	return '';
}

/**
 * Join non-empty Needs-you bits with a middle dot.
 *
 * @param array<int, string> $parts Parts.
 * @return string
 */
function mankai_portal_home_needs_join( $parts ) {
	$out = array();
	foreach ( (array) $parts as $part ) {
		$part = trim( (string) $part );
		if ( '' !== $part ) {
			$out[] = $part;
		}
	}
	return implode( ' · ', $out );
}

/**
 * Short title, sub, and CTA for a home Needs-you row.
 *
 * @param array<string, mixed> $item Attention row.
 * @return array{title:string,sub:string,cta:string}
 */
function mankai_portal_home_needs_copy_from_item( $item ) {
	$item   = is_array( $item ) ? $item : array();
	$kind   = mankai_portal_home_needs_kind( $item );
	$entity = sanitize_text_field( (string) ( $item['entity'] ?? '' ) );
	$amount = sanitize_text_field( (string) ( $item['amount'] ?? '' ) );
	$when   = sanitize_text_field( (string) ( $item['when'] ?? '' ) );
	$count  = absint( $item['count'] ?? 0 );
	$desc   = (string) ( $item['desc'] ?? '' );

	if ( '' === $entity && preg_match( '/[“"]([^”"]+)[”"]/u', $desc, $m ) ) {
		$entity = sanitize_text_field( (string) $m[1] );
	}
	if ( '' === $amount && preg_match( '/\$[\d,]+(?:\.\d{2})?/', $desc, $am ) ) {
		$amount = sanitize_text_field( (string) $am[0] );
	}

	$title = sanitize_text_field( (string) ( $item['label'] ?? '' ) );
	$sub   = '';
	$cta   = __( 'Open', 'mankai-crm' );

	if ( 'pay_retainer' === $kind ) {
		$title = __( 'Pay the deposit', 'mankai-crm' );
		$sub   = mankai_portal_home_needs_join( array( $entity, $when ) );
		$cta   = __( 'Pay', 'mankai-crm' );
	} elseif ( in_array( $kind, array( 'pay_balance', 'pay_invoice' ), true ) ) {
		if ( '' !== $amount ) {
			/* translators: %s: formatted money amount */
			$title = sprintf( __( 'Pay %s', 'mankai-crm' ), $amount );
		} else {
			$title = __( 'Pay the rest', 'mankai-crm' );
		}
		$sub = mankai_portal_home_needs_join( array( $entity, $when ) );
		$cta = __( 'Pay', 'mankai-crm' );
	} elseif ( 'questionnaire' === $kind ) {
		$title = __( 'Complete your questionnaire', 'mankai-crm' );
		$sub   = mankai_portal_home_needs_join( array( $entity, $when ) );
		$cta   = __( 'Open', 'mankai-crm' );
	} elseif ( 'sign' === $kind ) {
		$title = __( 'Sign your contract', 'mankai-crm' );
		$sub   = mankai_portal_home_needs_join( array( $entity, $when ) );
		$cta   = __( 'Sign', 'mankai-crm' );
	} elseif ( 'gallery' === $kind ) {
		if ( $count > 1 ) {
			$title = __( 'Your galleries are ready', 'mankai-crm' );
			$sub   = '';
		} elseif ( 1 === $count ) {
			$title = __( 'Gallery ready', 'mankai-crm' );
			$sub   = '';
		} else {
			$sub = mankai_portal_home_needs_join( array( $entity, $when ) );
		}
		$cta = __( 'Open', 'mankai-crm' );
	} elseif ( 'quote' === $kind ) {
		$title = __( 'Look over this quote', 'mankai-crm' );
		$sub   = $entity;
		$cta   = __( 'Review', 'mankai-crm' );
	} elseif ( 'custom' === $kind ) {
		$sub = mankai_portal_home_needs_join( array( $entity, $when ) );
		$cta = __( 'Open', 'mankai-crm' );
	}

	if ( '' === $title ) {
		$title = __( 'Open', 'mankai-crm' );
	}

	return array(
		'title' => $title,
		'sub'   => $sub,
		'cta'   => $cta,
	);
}

/**
 * Session ID a quote already belongs to, if any (converted_to / lead / session_id).
 *
 * @param array<string, mixed> $quote Quote row from mankai_quote_get().
 * @return int
 */
function mankai_portal_home_quote_attached_session_id( $quote ) {
	$quote   = is_array( $quote ) ? $quote : array();
	$cpt     = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$cands   = array(
		absint( $quote['converted_to'] ?? 0 ),
		absint( $quote['session_id'] ?? 0 ),
	);
	$lead_id = absint( $quote['lead_id'] ?? 0 );
	if ( $lead_id && function_exists( 'mankai_fb_get_lead' ) ) {
		$lead = mankai_fb_get_lead( $lead_id );
		if ( is_array( $lead ) ) {
			$cands[] = absint( $lead['converted_to'] ?? 0 );
			$cands[] = absint( $lead['session_id'] ?? 0 );
		}
	}
	foreach ( $cands as $sid ) {
		if ( $sid && function_exists( 'get_post_type' ) && get_post_type( $sid ) === $cpt ) {
			return $sid;
		}
	}
	return 0;
}

/**
 * Session ID a standalone invoice already belongs to, if any.
 *
 * @param int $invoice_id Invoice post ID.
 * @return int
 */
function mankai_portal_home_invoice_attached_session_id( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id || ! function_exists( 'get_post_meta' ) ) {
		return 0;
	}
	if ( function_exists( 'mankai_portal_hub_return_is_session' ) && mankai_portal_hub_return_is_session( $invoice_id ) ) {
		return $invoice_id;
	}
	$cpt   = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$cands = array(
		absint( get_post_meta( $invoice_id, 'mankai_invoice_source_project_id', true ) ),
		absint( get_post_meta( $invoice_id, 'mankai_session_id', true ) ),
		absint( get_post_meta( $invoice_id, 'mankai_project_id', true ) ),
	);
	foreach ( $cands as $sid ) {
		if ( $sid && function_exists( 'get_post_type' ) && get_post_type( $sid ) === $cpt ) {
			return $sid;
		}
	}
	return 0;
}

/**
 * Existing quote_view URL. Do not invent a new record page.
 *
 * @param int $quote_id Quote ID.
 * @return string
 */
function mankai_portal_home_quote_view_url( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id || ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return '';
	}
	$base = (string) mankai_portal_get_portal_route_url( 'quote_view' );
	return $base ? mankai_portal_home_with_surface( (string) add_query_arg( 'quote_id', $quote_id, $base ) ) : '';
}

/**
 * Existing billing record URL (Open invoice).
 *
 * @param int $invoice_id Invoice or session ID.
 * @return string
 */
function mankai_portal_home_invoice_view_url( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( ! $invoice_id || ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return '';
	}
	$base = (string) mankai_portal_get_portal_route_url( 'billing' );
	return $base ? mankai_portal_home_with_surface( (string) add_query_arg( 'cp_bill_project', $invoice_id, $base ) ) : '';
}

/**
 * Current portal surface from the page, the Ajax post, or the cookie.
 *
 * @return string pwa, desktop, or empty.
 */
function mankai_portal_home_current_surface() {
	$surface = mankai_request_get_key( 'mankai_portal_surface' );
	if ( 'pwa' === $surface || 'desktop' === $surface ) {
		return $surface;
	}
	if ( function_exists( 'mankai_portal_pwa_read_requested_surface' ) ) {
		$surface = sanitize_key( (string) mankai_portal_pwa_read_requested_surface() );
		if ( 'pwa' === $surface || 'desktop' === $surface ) {
			return $surface;
		}
	}

	return '';
}

/**
 * Keep a hub or record URL on the same PWA/desktop surface.
 *
 * @param string $url Absolute or relative URL.
 * @return string
 */
function mankai_portal_home_with_surface( $url ) {
	$url = (string) $url;
	if ( '' === $url || ! function_exists( 'add_query_arg' ) ) {
		return $url;
	}
	$surface = mankai_portal_home_current_surface();
	if ( '' === $surface ) {
		return $url;
	}

	return (string) add_query_arg( 'mankai_portal_surface', $surface, $url );
}

/**
 * Leftover quote / invoice / gallery slide: the landscape photo (dashboard-bill-photo.php), a white card, Open CTA.
 *
 * @param string               $kind  quote|invoice|gallery (dashboard-home-gallery-slides.php names its kicker, CTA and icon).
 * @param array<string, mixed> $data  Title, amount, facts, url, cover, ids; kicker, cta and icon override the quote / invoice ones.
 * @param int                  $index Slide index.
 * @return array<string, mixed>
 */
function mankai_portal_home_render_bill_slide( $kind, $data, $index ) {
	$kind = sanitize_key( (string) $kind );
	if ( ! in_array( $kind, array( 'quote', 'invoice', 'gallery' ), true ) ) {
		return array();
	}
	$data   = is_array( $data ) ? $data : array();
	$title  = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
	$amount = sanitize_text_field( (string) ( $data['amount'] ?? '' ) );
	$fact_a = sanitize_text_field( (string) ( $data['fact_a'] ?? '' ) );
	$fact_b = sanitize_text_field( (string) ( $data['fact_b'] ?? '' ) );
	$url    = (string) ( $data['url'] ?? '' );
	$cover  = (string) ( $data['cover'] ?? '' );
	if ( '' === $cover ) {
		$cover = mankai_portal_home_bill_fallback_cover_url();
	}
	if ( '' === $title ) {
		$title = ( 'quote' === $kind ) ? _x( 'Quote', 'price quote document', 'mankai-crm' ) : __( 'Invoice', 'mankai-crm' );
	}
	$kicker = (string) ( $data['kicker'] ?? ( ( 'quote' === $kind ) ? _x( 'Quote', 'price quote document', 'mankai-crm' ) : __( 'Invoice', 'mankai-crm' ) ) );
	$cta    = (string) ( $data['cta'] ?? ( ( 'quote' === $kind ) ? __( 'Open quote', 'mankai-crm' ) : __( 'Open invoice', 'mankai-crm' ) ) );
	$icon   = (string) ( $data['icon'] ?? ( ( 'quote' === $kind ) ? 'doc' : 'receipt' ) );
	$facts  = array_filter( array( $fact_a, $fact_b ) );
	$qid    = absint( $data['quote_id'] ?? 0 );
	$iid    = absint( $data['invoice_id'] ?? 0 );
	$gid    = absint( $data['gallery_id'] ?? 0 );

	$html = '<article class="cp-hub-bill" data-hub-kind="' . esc_attr( $kind ) . '" data-index="' . esc_attr( (string) $index ) . '"';
	if ( $qid ) {
		$html .= ' data-quote-id="' . esc_attr( (string) $qid ) . '"';
	}
	if ( $iid ) {
		$html .= ' data-invoice-id="' . esc_attr( (string) $iid ) . '" data-cp-bill-project="' . esc_attr( (string) $iid ) . '"';
	}
	$html .= ( $gid ? ' data-gallery-id="' . esc_attr( (string) $gid ) . '"' : '' ) . '>';
	$html .= '<div class="cp-hub-bill__bg"><img src="' . esc_url( $cover ) . '" alt="" /></div>';
	$html .= '<div class="cp-hub-bill__copy"><div class="cp-hub-bill__plate">';
	$html .= '<p class="cp-hub-bill__kind"><span class="cp-hub-bill__icon">' . mankai_portal_home_svg( $icon ) . '</span>' . esc_html( $kicker ) . '</p>';
	$html .= '<h2 class="cp-hub-bill__title">' . esc_html( $title ) . '</h2>';
	if ( '' !== $amount ) {
		$html .= '<p class="cp-hub-bill__amount">' . esc_html( $amount ) . '</p>';
	}
	if ( $facts ) {
		$html .= '<ul class="cp-hub-bill__facts"><li>' . implode( '</li><li>', array_map( 'esc_html', $facts ) ) . '</li></ul>';
	}
	if ( $url ) {
		$html .= '<a class="cp-hub-bill__cta" href="' . esc_url( $url ) . '">' . esc_html( $cta ) . mankai_portal_home_svg( 'chev-right' ) . '</a>';
	}
	$html .= '</div></div></article>';

	return array(
		'html'       => $html,
		'cover'      => $cover,
		'kind'       => $kind,
		'quote_id'   => $qid,
		'invoice_id' => $iid,
		'gallery_id' => $gid,
		'session_id' => absint( $data['session_id'] ?? 0 ),
		'title'      => $title,
	);
}

/**
 * Quotes still waiting to become a session (not already attached to one).
 *
 * @param int            $user_id    Client user ID.
 * @param array<int,int> $slide_sids Unused; session-linked quotes never leftover.
 * @param int            $index      Starting slide index.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_collect_leftover_quote_slides( $user_id, $slide_sids, $index ) {
	unset( $slide_sids );
	$user_id = absint( $user_id );
	$index   = absint( $index );
	$out     = array();
	if ( ! $user_id || ! function_exists( 'mankai_quote_get_for_user' ) || ! function_exists( 'mankai_quote_get' ) ) {
		return $out;
	}

	$visible = array( 'sent', 'changes_requested', 'approved' );
	foreach ( (array) mankai_quote_get_for_user( $user_id, 40 ) as $post ) {
		$qid = absint( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
		if ( ! $qid ) {
			continue;
		}
		$quote  = mankai_quote_get( $qid );
		$status = is_array( $quote ) ? sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ) : '';
		if ( ! $quote || ! in_array( $status, $visible, true ) ) {
			continue;
		}
		$sid = mankai_portal_home_quote_attached_session_id( $quote );
		if ( $sid ) {
			continue;
		}
		$url = mankai_portal_home_quote_view_url( $qid );
		if ( '' === $url ) {
			continue;
		}

		$currency = (string) ( $quote['currency'] ?? 'USD' );
		$amount   = mankai_portal_home_money( (float) ( $quote['total_price'] ?? 0 ), $currency );
		$dur      = absint( $quote['session_duration'] ?? 0 );
		$place    = sanitize_text_field( (string) ( $quote['session_location'] ?? '' ) );
		$bits     = array();
		if ( $dur > 0 ) {
			$bits[] = mankai_portal_duration_words( $dur );
		}
		if ( '' !== $place ) {
			$bits[] = $place;
		}
		$fact_a = implode( ' · ', $bits );
		$sent   = (string) ( $quote['sent_at'] ?? '' );
		if ( '' === $sent ) {
			$sent = (string) ( $quote['date'] ?? '' );
		}
		$fact_b  = '';
		$sent_ts = $sent ? strtotime( $sent ) : 0;
		if ( $sent_ts ) {
			$fact_b = sprintf(
				/* translators: %s: sent date */
				__( 'Sent %s', 'mankai-crm' ),
				mankai_portal_client_date_wall( 'long', $sent_ts )
			);
		}

		$slide = mankai_portal_home_render_bill_slide(
			'quote',
			array(
				'title'      => (string) ( $quote['title'] ?? '' ),
				'amount'     => $amount,
				'fact_a'     => $fact_a,
				'fact_b'     => $fact_b,
				'url'        => $url,
				'cover'      => mankai_portal_home_bill_cover_url( $sid, (string) ( $quote['session_type'] ?? '' ) ),
				'quote_id'   => $qid,
				'session_id' => $sid,
			),
			$index
		);
		if ( empty( $slide['html'] ) ) {
			continue;
		}
		$out[] = $slide;
		++$index;
	}

	return $out;
}

/**
 * Standalone invoices only. A session-related invoice is never a leftover slide.
 *
 * @param int            $user_id    Client user ID.
 * @param array<int,int> $slide_sids Unused; session-linked invoices never leftover.
 * @param int            $index      Starting slide index.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_collect_leftover_invoice_slides( $user_id, $slide_sids, $index ) {
	unset( $slide_sids );
	$user_id = absint( $user_id );
	$index   = absint( $index );
	$out     = array();
	if ( ! $user_id || ! function_exists( 'mankai_portal_get_general_invoices_for_user' ) ) {
		return $out;
	}

	$print_type = defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) ? MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER : 'print_order';
	foreach ( (array) mankai_portal_get_general_invoices_for_user( $user_id, array( 'posts_per_page' => 40 ) ) as $post ) {
		$iid = absint( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
		if ( ! $iid ) {
			continue;
		}
		if ( function_exists( 'mankai_portal_bill_pay_wallet_invoice_post_is_listable' ) && ! mankai_portal_bill_pay_wallet_invoice_post_is_listable( $iid ) ) {
			continue;
		}
		$itype = function_exists( 'get_post_meta' ) ? sanitize_key( (string) get_post_meta( $iid, 'mankai_invoice_type', true ) ) : '';
		if ( $print_type === $itype ) {
			continue;
		}
		$status = function_exists( 'mankai_portal_get_project_status' ) ? sanitize_key( (string) mankai_portal_get_project_status( $iid ) ) : '';
		if ( in_array( $status, array( 'canceled', 'cancelled' ), true ) ) {
			continue;
		}
		$sid = mankai_portal_home_invoice_attached_session_id( $iid );
		if ( $sid ) {
			continue;
		}
		$url = mankai_portal_home_invoice_view_url( $iid );
		if ( '' === $url ) {
			continue;
		}

		$currency  = function_exists( 'mankai_portal_get_currency' ) ? (string) mankai_portal_get_currency( $iid ) : 'USD';
		$remaining = function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $iid ) : 0.0;
		$total     = function_exists( 'mankai_portal_get_billable_total_amount' ) ? (float) mankai_portal_get_billable_total_amount( $iid ) : 0.0;
		$amount    = mankai_portal_home_money( $remaining > 0.01 ? $remaining : $total, $currency );
		$inv_no    = (string) $iid;
		$due_ymd   = function_exists( 'mankai_portal_inv_list_due_ymd' ) ? (string) mankai_portal_inv_list_due_ymd( $iid ) : '';
		$due_lbl   = '';
		if ( $due_ymd ) {
			$due_ts = strtotime( $due_ymd . ' 12:00:00' );
			if ( $due_ts ) {
				$due_lbl = mankai_portal_client_date_wall( 'long', $due_ts );
			}
		}
		$fact_a = $due_lbl
			? sprintf(
				/* translators: 1: invoice number, 2: due date */
				__( 'Invoice #%1$s · Due %2$s', 'mankai-crm' ),
				$inv_no,
				$due_lbl
			)
			: sprintf(
				/* translators: %s: invoice number */
				__( 'Invoice #%s', 'mankai-crm' ),
				$inv_no
			);
		$fact_b = $sid ? sanitize_text_field( (string) get_the_title( $sid ) ) : __( 'Not tied to a session', 'mankai-crm' );

		$slide = mankai_portal_home_render_bill_slide(
			'invoice',
			array(
				'title'      => (string) get_the_title( $iid ),
				'amount'     => $amount,
				'fact_a'     => $fact_a,
				'fact_b'     => $fact_b,
				'url'        => $url,
				'cover'      => mankai_portal_home_bill_cover_url( $sid ),
				'invoice_id' => $iid,
				'session_id' => $sid,
			),
			$index
		);
		if ( empty( $slide['html'] ) ) {
			continue;
		}
		$out[] = $slide;
		++$index;
	}

	return $out;
}

/**
 * Every Overview hub slide in order: sessions, the galleries no session slide holds, then leftover quotes, then leftover invoices.
 *
 * @param int  $user_id     Client user ID.
 * @param bool $sessions_on Whether session slides are shown.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_collect_work_slides( $user_id, $sessions_on ) {
	$user_id = absint( $user_id );
	$slides  = array();
	$count   = 0;
	$sids    = array();

	if ( $sessions_on ) {
		foreach ( mankai_portal_home_collect_session_ids( $user_id ) as $sid ) {
			$slide = mankai_portal_home_render_session_card( $sid, $count );
			if ( ! is_array( $slide ) || empty( $slide['html'] ) ) {
				continue;
			}
			$slides[] = $slide;
			$sids[]   = absint( $slide['session_id'] ?? $sid );
			++$count;
		}
	}

	foreach ( mankai_portal_home_collect_gallery_slides( $user_id, $sids, $count ) as $slide ) {
		$slides[] = $slide;
		++$count;
	}
	foreach ( mankai_portal_home_collect_leftover_quote_slides( $user_id, $sids, $count ) as $slide ) {
		$slides[] = $slide;
		++$count;
	}
	foreach ( mankai_portal_home_collect_leftover_invoice_slides( $user_id, $sids, $count ) as $slide ) {
		$slides[] = $slide;
		++$count;
	}

	/**
	 * Hub slides. Galleries, leftover quotes then leftover invoices already appended.
	 *
	 * @param array<int, array<string, mixed>> $slides  Ordered slides.
	 * @param int                              $user_id Client user ID.
	 */
	return apply_filters( 'mankai_portal_hub_slides', $slides, $user_id );
}

/**
 * Selected hub slide. Honors ?session_id=, ?quote_id=, ?cp_bill_project=, ?gallery_id=, in that order:
 * the slide whose own address (mankai_portal_home_slide_select_args()) is that one.
 *
 * @param array<int, array<string, mixed>> $slides Slides.
 * @return array<string, mixed>|null
 */
function mankai_portal_home_select_hub_slide( $slides ) {
	$slides = array_values( array_filter( (array) $slides, 'is_array' ) );
	if ( empty( $slides ) ) {
		return null;
	}

	foreach ( array( 'session_id', 'quote_id', 'cp_bill_project', 'gallery_id' ) as $param ) {
		$want = mankai_request_get_int( $param );
		foreach ( $want ? $slides : array() as $slide ) {
			if ( array( $param => $want ) === mankai_portal_home_slide_select_args( $slide ) ) {
				return $slide;
			}
		}
	}

	return $slides[0];
}

/**
 * The Overview hub's slide area: the first of $slides, or the empty state.
 *
 * @param array<int, array<string, mixed>> $slides Slides to show (the selected one first).
 * @return string
 */
function mankai_portal_home_render_hero( $slides ) {
	$slides = array_values( (array) $slides );
	$count  = count( $slides );

	$html  = '<section class="cp-home-hero' . ( 0 === $count ? ' cp-home-hero--empty' : '' ) . '" aria-labelledby="cp-home-work-title">';
	$html .= '<h1 id="cp-home-work-title" class="cp-home-sr">' . esc_html__( 'Overview', 'mankai-crm' ) . '</h1>';

	if ( 0 === $count ) {
		$msg   = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'messages' ) : '';
		$html .= '<div class="cp-home-empty cp-hub-empty" role="status">';
		$html .= '<p><strong>' . esc_html__( 'Nothing waiting right now', 'mankai-crm' ) . '</strong></p>';
		$html .= '<p>' . esc_html__( 'When a session is on the books, it will show up here.', 'mankai-crm' ) . '</p>';
		if ( $msg ) {
			$html .= '<p><a class="cp-hub-empty-link" href="' . esc_url( $msg ) . '">' . esc_html__( 'Messages', 'mankai-crm' ) . '</a></p>';
		}
		$html .= '</div></section>';
		return $html;
	}

	$slide = is_array( $slides[0] ) ? $slides[0] : array();
	$kind  = sanitize_key( (string) ( $slide['kind'] ?? 'session' ) );
	if ( in_array( $kind, array( 'quote', 'invoice', 'gallery' ), true ) ) {
		$html .= (string) ( $slide['html'] ?? '' );
		$html .= '</section>';
		return $html;
	}

	$cover = (string) ( $slide['cover'] ?? '' );
	if ( '' === $cover ) {
		$cover = mankai_portal_home_asset_url( 'assets/img/wm-sample-photo.jpg' );
	}

	$html .= '<div class="cp-home-hero__photo">';
	$html .= '<div class="cp-home-hero__bgs">';
	$html .= '<div class="cp-home-hero__bg is-on" data-cp-home-bg="0">';
	$html .= '<img src="' . esc_url( $cover ) . '" alt="" />';
	$html .= '</div></div></div>';

	$html .= '<div class="cp-home-next">';
	$html .= '<div class="cp-home-hero__inner">';
	$html .= (string) ( $slide['html'] ?? '' );
	$html .= '</div></div></section>';
	return $html;
}

/**
 * Keep the address bar pointing at the slide being shown.
 *
 * @return string
 */
function mankai_portal_home_selection_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-home-selection', 'assets/js/portal-home-selection.js' );
	return (string) ob_get_clean();
}

/**
 * Clamp a pager step to the slide range.
 *
 * @param int $index Current index.
 * @param int $delta Step (usually -1 or 1).
 * @param int $count Slide count.
 * @return int
 */
function mankai_portal_home_pager_step( $index, $delta, $count ) {
	$count = absint( $count );
	if ( $count < 1 ) {
		return 0;
	}
	$next = (int) $index + (int) $delta;
	if ( $next < 0 ) {
		return 0;
	}
	if ( $next > $count - 1 ) {
		return $count - 1;
	}
	return $next;
}

/**
 * Stable identity for a hub slide.
 *
 * @param array<string, mixed> $slide Slide.
 * @return string
 */
function mankai_portal_home_slide_key( $slide ) {
	$slide = is_array( $slide ) ? $slide : array();
	$kind  = sanitize_key( (string) ( $slide['kind'] ?? '' ) );
	if ( 'quote' === $kind ) {
		return 'quote:' . absint( $slide['quote_id'] ?? 0 );
	}
	if ( 'invoice' === $kind ) {
		return 'invoice:' . absint( $slide['invoice_id'] ?? 0 );
	}
	return 'gallery' === $kind ? 'gallery:' . absint( $slide['gallery_id'] ?? 0 ) : 'session:' . absint( $slide['session_id'] ?? 0 );
}

/**
 * Index of the selected slide in the collector list.
 *
 * @param array<int, array<string, mixed>> $slides   Slides.
 * @param array<string, mixed>|null        $selected Selected slide.
 * @return int
 */
function mankai_portal_home_slide_index( $slides, $selected ) {
	$slides = array_values( array_filter( (array) $slides, 'is_array' ) );
	if ( empty( $slides ) ) {
		return 0;
	}
	$want = $selected ? mankai_portal_home_slide_key( $selected ) : '';
	if ( '' === $want ) {
		return 0;
	}
	foreach ( $slides as $i => $slide ) {
		if ( mankai_portal_home_slide_key( $slide ) === $want ) {
			return (int) $i;
		}
	}
	return 0;
}

/**
 * Query args that select this slide on /account/.
 *
 * @param array<string, mixed> $slide Slide.
 * @return array<string, int>
 */
function mankai_portal_home_slide_select_args( $slide ) {
	$slide = is_array( $slide ) ? $slide : array();
	$kind  = sanitize_key( (string) ( $slide['kind'] ?? '' ) );
	if ( 'quote' === $kind ) {
		$id = absint( $slide['quote_id'] ?? 0 );
		return $id ? array( 'quote_id' => $id ) : array();
	}
	if ( 'invoice' === $kind ) {
		$id = absint( $slide['invoice_id'] ?? 0 );
		return $id ? array( 'cp_bill_project' => $id ) : array();
	}
	if ( 'gallery' === $kind ) {
		$id = absint( $slide['gallery_id'] ?? 0 );
		return $id ? array( 'gallery_id' => $id ) : array();
	}
	$id = absint( $slide['session_id'] ?? 0 );
	return $id ? array( 'session_id' => $id ) : array();
}

/**
 * Hub URL for a slide. Keeps the current surface query.
 *
 * @param array<string, mixed> $slide Slide.
 * @return string
 */
function mankai_portal_home_slide_select_url( $slide ) {
	if ( ! function_exists( 'mankai_portal_get_portal_route_url' ) || ! function_exists( 'add_query_arg' ) ) {
		return '';
	}
	$base = (string) mankai_portal_get_portal_route_url( 'dashboard' );
	if ( '' === $base ) {
		return '';
	}
	$args    = mankai_portal_home_slide_select_args( $slide );
	$surface = mankai_portal_home_current_surface();
	if ( '' !== $surface ) {
		$args['mankai_portal_surface'] = $surface;
	}
	return $args ? (string) add_query_arg( $args, $base ) : $base;
}

/**
 * Mini-dock pager. Hidden when there is only one slide (or none).
 *
 * @param array<int, array<string, mixed>> $slides Slides.
 * @param int                              $index  Selected index.
 * @return string
 */
function mankai_portal_home_render_pager( $slides, $index ) {
	$slides = array_values( array_filter( (array) $slides, 'is_array' ) );
	$count  = count( $slides );
	if ( $count < 2 ) {
		return '';
	}
	$index = mankai_portal_home_pager_step( (int) $index, 0, $count );
	$prev  = ( 0 === $index ) ? '' : mankai_portal_home_slide_select_url( $slides[ $index - 1 ] );
	$next  = ( $index >= $count - 1 ) ? '' : mankai_portal_home_slide_select_url( $slides[ $index + 1 ] );

	$html = '<nav class="cp-hub-pager" aria-label="' . esc_attr__( 'Overview', 'mankai-crm' ) . '">';
	if ( $prev ) {
		$html .= '<a class="cp-hub-pager__arrow" href="' . esc_url( $prev ) . '" data-step="-1" data-index="' . esc_attr( (string) ( $index - 1 ) ) . '" aria-label="' . esc_attr__( 'Previous', 'mankai-crm' ) . '">' . mankai_portal_home_svg( 'chev-left' ) . '</a>';
	} else {
		$html .= '<button class="cp-hub-pager__arrow" type="button" data-step="-1" aria-label="' . esc_attr__( 'Previous', 'mankai-crm' ) . '" disabled>' . mankai_portal_home_svg( 'chev-left' ) . '</button>';
	}
	$html .= '<div class="cp-hub-pager__dots">';
	foreach ( $slides as $i => $slide ) {
		$url   = mankai_portal_home_slide_select_url( $slide );
		$on    = ( (int) $i === $index );
		$label = sanitize_text_field( (string) ( $slide['title'] ?? '' ) );
		if ( '' === $label ) {
			$label = sprintf(
				/* translators: %d: slide number */
				__( 'Slide %d', 'mankai-crm' ),
				(int) $i + 1
			);
		}
		$cls = 'cp-hub-pager__dot' . ( $on ? ' is-on' : '' );
		if ( $url ) {
			$html .= '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" data-index="' . esc_attr( (string) $i ) . '" aria-label="' . esc_attr( $label ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '></a>';
		} else {
			$html .= '<button class="' . esc_attr( $cls ) . '" type="button" data-index="' . esc_attr( (string) $i ) . '" aria-label="' . esc_attr( $label ) . '"' . ( $on ? ' aria-current="true"' : '' ) . ' disabled></button>';
		}
	}
	$html .= '</div>';
	if ( $next ) {
		$html .= '<a class="cp-hub-pager__arrow" href="' . esc_url( $next ) . '" data-step="1" data-index="' . esc_attr( (string) ( $index + 1 ) ) . '" aria-label="' . esc_attr__( 'Next', 'mankai-crm' ) . '">' . mankai_portal_home_svg( 'chev-right' ) . '</a>';
	} else {
		$html .= '<button class="cp-hub-pager__arrow" type="button" data-step="1" aria-label="' . esc_attr__( 'Next', 'mankai-crm' ) . '" disabled>' . mankai_portal_home_svg( 'chev-right' ) . '</button>';
	}
	$html .= '</nav>';

	return $html;
}

/**
 * Hub pager: swap the current slide over admin-ajax by clicked index.
 *
 * @return string
 */
function mankai_portal_home_pager_script() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-home-pager', 'assets/js/portal-home-pager.js' );
	return (string) ob_get_clean();
}

/**
 * Swap one hub slide over admin-ajax. The pager clicks this so a session
 * change actually paints the matching card instead of a stale replace.
 *
 * @return void
 */
function mankai_portal_ajax_hub_slide() {
	check_ajax_referer( 'mankai_portal_hub_slide' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Please sign in to continue.', 'mankai-crm' ), 401 );
	}

	// The pager posts the surface it is shown on; the page-building code below reads it back from the query.
	$posted_surface = isset( $_POST['mankai_portal_surface'] ) ? sanitize_key( wp_unslash( $_POST['mankai_portal_surface'] ) ) : '';
	if ( 'pwa' === $posted_surface || 'desktop' === $posted_surface ) {
		$_GET['mankai_portal_surface'] = $posted_surface;
	}
	$surface = mankai_portal_home_current_surface();
	if ( '' !== $surface ) {
		$_GET['mankai_portal_surface'] = $surface;
	}

	$user_id = get_current_user_id();
	$slides  = mankai_portal_home_collect_work_slides( $user_id, true );
	$index   = isset( $_POST['index'] ) ? intval( wp_unslash( $_POST['index'] ) ) : -1;
	if ( $index < 0 ) {
		$selected = mankai_portal_home_select_hub_slide( $slides );
		$index    = mankai_portal_home_slide_index( $slides, $selected );
	}
	$index = mankai_portal_home_pager_step( $index, 0, count( $slides ) );
	$slide = isset( $slides[ $index ] ) && is_array( $slides[ $index ] ) ? $slides[ $index ] : null;
	$shown = $slide ? array( $slide ) : array();
	$hero  = mankai_portal_home_render_hero( $shown );
	$pager = mankai_portal_home_render_pager( $slides, $index );
	$url   = $slide ? mankai_portal_home_slide_select_url( $slide ) : '';

	wp_send_json_success(
		array(
			'hero'  => $hero,
			'pager' => $pager,
			'url'   => $url,
			'index' => $index,
		)
	);
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_ajax_mankai_portal_hub_slide', 'mankai_portal_ajax_hub_slide' );
}

/**
 * Document title for the hub: "Overview - <the studio's name>", the name its emails sign with
 * (document-title.php). Registered while the hub renders so it wins over the marketing theme SEO
 * `pre_get_document_title` callback (priority 20).
 *
 * @param string $title Incoming title.
 * @return string
 */
function mankai_portal_home_sessions_document_title( $title ) {
	unset( $title );
	$name = function_exists( 'mankai_mail_studio_name' ) ? (string) mankai_mail_studio_name() : (string) get_bloginfo( 'name', 'display' );
	$hub  = __( 'Overview', 'mankai-crm' );

	return esc_html( ( '' === $name ) ? $hub : $hub . ' - ' . $name );
}

/**
 * Sessions / leftover-bill hub landing.
 *
 * @param int $user_id Client user ID.
 * @return string
 */
function mankai_portal_render_dashboard_home( $user_id ) {
	if ( function_exists( 'add_filter' ) ) {
		add_filter( 'pre_get_document_title', 'mankai_portal_home_sessions_document_title', 9999 );
	}
	$user_id = absint( $user_id );
	$slides  = mankai_portal_home_collect_work_slides( $user_id, true );
	$slide   = mankai_portal_home_select_hub_slide( $slides );
	$shown   = $slide ? array( $slide ) : array();
	$index   = mankai_portal_home_slide_index( $slides, $slide );

	$ajax  = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-ajax.php' ) : '';
	$nonce = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( 'mankai_portal_hub_slide' ) : '';

	$kind       = $slide ? sanitize_key( (string) ( $slide['kind'] ?? '' ) ) : '';
	$canvas_cls = 'cp-home-canvas';
	if ( ! $slide ) {
		$canvas_cls .= ' cp-home-canvas--empty';
	} elseif ( in_array( $kind, array( 'quote', 'invoice', 'gallery' ), true ) ) {
		$canvas_cls .= ' cp-home-canvas--bill';
	}

	$html  = '<div class="cp-home" data-cp-hub-ajax="' . esc_url( $ajax ) . '" data-cp-hub-nonce="' . esc_attr( $nonce ) . '">';
	$html .= '<div class="' . esc_attr( $canvas_cls ) . '">';
	$html .= mankai_portal_home_render_hero( $shown );
	$html .= '</div>';
	$html .= mankai_portal_home_render_pager( $slides, $index );
	$html .= '</div>';
	$html .= mankai_portal_home_selection_script();
	$html .= mankai_portal_home_pager_script();
	if ( function_exists( 'mankai_portal_svp_testimonial_submit_script' ) ) {
		$html .= mankai_portal_svp_testimonial_submit_script();
	}
	if ( function_exists( 'mankai_portal_obligation_dead_anchor_script' ) ) {
		$html .= mankai_portal_obligation_dead_anchor_script();
	}

	return $html;
}
