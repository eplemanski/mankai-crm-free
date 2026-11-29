<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/runs-site.php';
require_once __DIR__ . '/portal-invite.php';
require_once __DIR__ . '/hub-people.php';

/**
 * Desktop Clients hub: Session Types-style table + stacked view/edit/add panes.
 */

/**
 * Whether this request should render the list + pane hub.
 */
function mankai_admin_portal_clients_hub_should_render() {
	if ( ! empty( $_GET['cp_ws_classic'] ) || ! empty( $_GET['cp_ws'] ) ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return false;
	}
	return true;
}

/**
 * Hub list URL that keeps search, type, and sort, and sets the page.
 *
 * @param array<string, mixed> $list_data List data.
 * @param int                  $page      1-based page.
 * @return string
 */
function mankai_admin_portal_clients_hub_list_url( array $list_data, $page = 1 ) {
	$url    = (string) ( $list_data['base_url'] ?? '' );
	$args   = mankai_admin_portal_clients_list_view_args( $list_data );
	$search = (string) ( $list_data['search_term'] ?? '' );
	if ( '' !== $search ) {
		$args['cp_search'] = $search;
	}
	if ( 'last_activity' === ( $list_data['users_sort'] ?? '' ) ) {
		$args['cp_users_sort']  = 'last_activity';
		$args['cp_users_order'] = (string) ( $list_data['users_order'] ?? 'desc' );
	}
	$page = max( 1, (int) $page );
	if ( $page > 1 ) {
		$args['cp_cl_page'] = $page;
	}
	return $args ? add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url ) : $url;
}

/**
 * Money + balance hint for a metrics row.
 *
 * @param array<string, mixed> $metrics Metrics.
 * @return array{main:string,balance:string,other:string,spent:string,due_tone:string,due_line:string}
 */
function mankai_admin_portal_clients_hub_money_copy( array $metrics ) {
	$rev = (float) ( $metrics['total_revenue'] ?? 0 );
	$due = (float) ( $metrics['outstanding'] ?? 0 );

	// One format everywhere - active (default) currency and any other: symbol,
	// number, ISO code. The code is always spelled out, not just the symbol:
	// several real currencies share a bare "$", so a lone "$250.00" next to a
	// default-currency figure like "AR$0.00" reads as the same money rather
	// than a different one.
	$fmt_coded = static function ( $amt, $code ) {
		$amt     = (float) $amt;
		$code    = strtoupper( (string) $code );
		$amt_fmt = function_exists( 'mankai_portal_format_money_plain' )
			? mankai_portal_format_money_plain( $amt, $code )
			: $code . ' ' . number_format( $amt, 2 );
		return $amt_fmt . ' ' . $code;
	};

	// 2026-09 multi-currency audit: total_revenue/outstanding are only this
	// client's activity in the site's default currency (see list-metrics.php) -
	// never a blend silently relabeled every time that setting changes. A
	// client whose entire balance sits in a *different* currency must still
	// read as owing money, not "Paid in full" just because the default-currency
	// figure alone is zero - so branch selection below also looks at whether
	// any other currency has a real outstanding amount.
	$due_by_currency = (array) ( $metrics['outstanding_by_currency'] ?? array() );
	$default_cur     = function_exists( 'mankai_portal_get_default_currency' ) ? strtoupper( (string) mankai_portal_get_default_currency() ) : 'USD';
	$due_other_total = 0.0;
	foreach ( $due_by_currency as $code => $amount ) {
		if ( strtoupper( (string) $code ) !== $default_cur ) {
			$due_other_total += (float) $amount;
		}
	}
	$has_due_anywhere = ( $due > 0.009 ) || ( $due_other_total > 0.009 );

	// A single figure for the default currency, said once - not the amount
	// repeated on one line and again at the start of the next.
	if ( ! empty( $metrics['has_overdue'] ) && $has_due_anywhere ) {
		$main = sprintf(
			/* translators: %s: "symbol amount CODE", e.g. "$1,200.00 USD". */
			__( '%s overdue', 'mankai-crm' ),
			$fmt_coded( $due, $default_cur )
		);
	} elseif ( $has_due_anywhere ) {
		$main = sprintf(
			/* translators: %s: "symbol amount CODE", e.g. "$1,200.00 USD". */
			__( '%s due', 'mankai-crm' ),
			$fmt_coded( $due, $default_cur )
		);
	} elseif ( $rev > 0.009 ) {
		$main = sprintf(
			/* translators: %s: "symbol amount CODE", e.g. "$1,200.00 USD". */
			__( '%s · Paid in full', 'mankai-crm' ),
			$fmt_coded( $rev, $default_cur )
		);
	} else {
		$main = sprintf(
			/* translators: %s: "symbol amount CODE", e.g. "$0.00 USD". */
			__( '%s · Nothing billed', 'mankai-crm' ),
			$fmt_coded( $rev, $default_cur )
		);
	}

	$spent_plain = function_exists( 'mankai_portal_format_money_plain' )
		? mankai_portal_format_money_plain( $rev, $default_cur )
		: ( '$' . number_format( $rev, 2 ) );
	$due_plain   = function_exists( 'mankai_portal_format_money_plain' )
		? mankai_portal_format_money_plain( $due, $default_cur )
		: ( '$' . number_format( $due, 2 ) );

	if ( ! empty( $metrics['has_overdue'] ) && $has_due_anywhere ) {
		$due_tone = 'overdue';
		$due_line = sprintf(
			/* translators: %s: outstanding amount */
			__( '%s overdue', 'mankai-crm' ),
			$due_plain
		);
	} elseif ( $has_due_anywhere ) {
		$due_tone = 'due';
		$due_line = sprintf(
			/* translators: %s: outstanding amount */
			__( '%s due', 'mankai-crm' ),
			$due_plain
		);
	} elseif ( $rev > 0.009 ) {
		$due_tone = 'clear';
		$due_line = __( 'Paid in full', 'mankai-crm' );
	} else {
		$due_tone = 'empty';
		$due_line = __( 'Nothing billed', 'mankai-crm' );
	}

	$out = array(
		'main'     => $main,
		'balance'  => $main,
		'spent'    => $spent_plain,
		'due_tone' => $due_tone,
		'due_line' => $due_line,
	);

	// Disclose balance owed in another currency (the figure that drives what's
	// collectable) rather than let the row imply this is the whole picture -
	// listed underneath, plainly, not bolded like the default-currency line
	// above. Revenue-side other-currency history isn't surfaced here, to avoid
	// stacking two unrelated notes in one compact cell.
	$out['other'] = '';
	if ( $due_other_total > 0.009 ) {
		$parts = array();
		arsort( $due_by_currency );
		foreach ( $due_by_currency as $code => $amount ) {
			$code = strtoupper( (string) $code );
			if ( $code === $default_cur || (float) $amount < 0.009 || ! preg_match( '/^[A-Z]{3}$/', $code ) ) {
				continue;
			}
			$parts[] = $fmt_coded( $amount, $code );
		}
		if ( $parts ) {
			$out['other']    = implode( ', ', $parts );
			$out['balance'] .= ' · ' . $out['other'];
		}
	}

	return $out;
}

/**
 * Initials from a display name.
 *
 * @param string $name Name.
 * @return string
 */
function mankai_admin_portal_clients_hub_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	$out   = '';
	foreach ( (array) $parts as $part ) {
		if ( '' === $part ) {
			continue;
		}
		$out .= strtoupper( substr( $part, 0, 1 ) );
		if ( strlen( $out ) >= 2 ) {
			break;
		}
	}
	return $out;
}

/**
 * Session history lines for a WP user.
 *
 * @param int $user_id User ID.
 * @return array<int, array{title:string,detail:string,url:string}>
 */
function mankai_admin_portal_clients_hub_session_lines( $user_id ) {
	$user_id     = absint( $user_id );
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$ids         = $user_id
		? get_posts(
			array(
				'post_type'      => $session_cpt,
				'post_status'    => 'publish',
				'posts_per_page' => 8,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					array(
						'key'   => 'mankai_client_user_id',
						'value' => $user_id,
						'type'  => 'NUMERIC',
					),
				),
			)
		)
		: array();
	$out         = array();
	foreach ( $ids as $sid ) {
		$sid = (int) $sid;
		if ( $sid < 1 ) {
			continue;
		}
		$date_raw = (string) get_post_meta( $sid, 'mankai_session_date', true );
		$date_fmt = '';
		if ( $date_raw ) {
			$ts = strtotime( $date_raw );
			if ( $ts ) {
				$date_fmt = mankai_portal_client_date_wall( 'weekday_short', $ts );
			}
		}
		$dur = absint( get_post_meta( $sid, 'mankai_duration', true ) );
		if ( ! $dur ) {
			$dur = absint( get_post_meta( $sid, 'mankai_session_duration', true ) );
		}
		$status = sanitize_key( (string) get_post_meta( $sid, 'mankai_session_status', true ) );
		$label  = $status && function_exists( 'mankai_get_session_status_label' )
			? mankai_get_session_status_label( $status )
			: ( $status ? ucfirst( $status ) : '' );
		$bits   = array_filter(
			array(
				$date_fmt,
				mankai_portal_duration_words( $dur ),
				$label,
			)
		);
		// The pane's script escapes the title itself: plain text here ("Family session - Amy" comes out of get_the_title() with an en dash entity).
		$title = html_entity_decode( get_the_title( $sid ), ENT_QUOTES, 'UTF-8' );
		$out[] = array(
			'title'  => '' !== $title ? $title : __( 'Session', 'mankai-crm' ),
			'detail' => implode( ' · ', $bits ),
			'url'    => function_exists( 'mankai_admin_portal_url' )
				? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $sid ) )
				: '',
		);
	}
	return $out;
}

/**
 * Last-message snippet + Messages URL.
 *
 * @param string $email   Email.
 * @param int    $user_id User ID.
 * @return array{snippet:string,url:string}
 */
function mankai_admin_portal_clients_hub_message_copy( $email, $user_id ) {
	$url = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'conversations' ) : '';
	$row = function_exists( 'mankai_crm_ux_get_contact_row_data' )
		? mankai_crm_ux_get_contact_row_data( $email, $user_id )
		: null;
	if ( is_array( $row ) ) {
		if ( ! empty( $row['url'] ) ) {
			$url = (string) $row['url'];
		} elseif ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$found = mankai_crm_ux_get_inbox_conversation_url( $email, $user_id );
			if ( $found ) {
				$url = $found;
			}
		}
		$snippet = trim( (string) ( $row['snippet'] ?? '' ) );
		return array(
			'snippet' => $snippet,
			'url'     => $url,
		);
	}
	return array(
		'snippet' => '',
		'url'     => $url,
	);
}

/**
 * Lead phone from stored meta.
 *
 * @param int $lead_id Lead ID.
 * @return string
 */
function mankai_admin_portal_clients_hub_lead_phone( $lead_id ) {
	$lead_id = absint( $lead_id );
	foreach ( array( 'phone', 'client_phone', 'lead_phone' ) as $key ) {
		$val = trim( (string) get_post_meta( $lead_id, mankai_portal_meta_key( $key ), true ) );
		if ( '' !== $val ) {
			return $val;
		}
	}
	return '';
}

/**
 * Pane payload for a directory row.
 *
 * @param string               $kind  user|lead.
 * @param int                  $id    User or lead ID.
 * @param array<string, mixed> $entry Optional classified row.
 * @return array<string, mixed>|WP_Error
 */
function mankai_admin_portal_clients_hub_pane_data( $kind, $id, array $entry = array() ) {
	$kind = 'lead' === $kind ? 'lead' : 'user';
	$id   = absint( $id );
	if ( $id < 1 ) {
		return new WP_Error( 'missing', __( 'That person could not be found.', 'mankai-crm' ) );
	}

	if ( 'lead' === $kind ) {
		$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $id ) : null;
		if ( ! $lead ) {
			return new WP_Error( 'missing', __( 'That lead could not be found.', 'mankai-crm' ) );
		}
		$name  = trim( (string) ( $lead['client_name'] ?? $lead['post_title'] ?? '' ) );
		$email = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
		$phone = mankai_admin_portal_clients_hub_lead_phone( $id );
		$notes = (string) ( $lead['notes'] ?? '' );
		$parts = preg_split( '/\s+/', $name, 2 );
		$msg   = mankai_admin_portal_clients_hub_message_copy( $email, 0 );
		$money = mankai_admin_portal_clients_hub_money_copy( array() );
		return array(
			'kind'           => 'lead',
			'id'             => $id,
			'name'           => $name,
			'first'          => (string) ( $parts[0] ?? '' ),
			'last'           => (string) ( $parts[1] ?? '' ),
			'email'          => $email,
			'phone'          => $phone,
			'notes'          => $notes,
			'type'           => 'lead',
			'login'          => false,
			'initials'       => mankai_admin_portal_clients_hub_initials( $name ),
			'avatar'         => '',
			'avatar_html'    => function_exists( 'mankai_ui_person_avatar_html' )
				? mankai_ui_person_avatar_html( $name, $name . '#lead' . $id, 'lg' )
				: '',
			'revenue'        => $money['spent'],
			'spent'          => $money['spent'],
			'balance'        => __( 'No account yet', 'mankai-crm' ),
			'balance_tone'   => 'empty',
			'balance_other'  => '',
			'sessions'       => array(),
			'message'        => $msg['snippet'],
			'messages_url'   => $msg['url'],
			'wp_profile_url' => '',
		);
	}

	$user = get_userdata( $id );
	if ( ! $user ) {
		return new WP_Error( 'missing', __( 'That person could not be found.', 'mankai-crm' ) );
	}
	$first = (string) get_user_meta( $id, 'first_name', true );
	$last  = (string) get_user_meta( $id, 'last_name', true );
	$name  = mankai_i18n_full_name( $first, $last );
	if ( '' === $name ) {
		$name = (string) $user->display_name;
	}
	$phone   = mankai_portal_user_phone( $id );
	$notes   = (string) get_user_meta( $id, 'mankai_user_preferences', true );
	$metrics = function_exists( 'mankai_admin_portal_client_list_metrics_for_uids' )
		? ( mankai_admin_portal_client_list_metrics_for_uids( array( $id ) )[ $id ] ?? array() )
		: array();
	$money   = mankai_admin_portal_clients_hub_money_copy( $metrics );
	// The card loads on its own AJAX call, where the list's classifier (users-page.php) is not loaded.
	$type = ! empty( $entry['type'] ) ? (string) $entry['type'] : mankai_admin_portal_client_type_for_user( $id );
	$msg  = mankai_admin_portal_clients_hub_message_copy( (string) $user->user_email, $id );
	return array(
		'kind'           => 'user',
		'id'             => $id,
		'name'           => $name,
		'first'          => $first,
		'last'           => $last,
		'email'          => (string) $user->user_email,
		'phone'          => $phone,
		'notes'          => $notes,
		'type'           => 'Client' === $type ? 'client' : 'lead',
		'login'          => true,
		'initials'       => mankai_admin_portal_clients_hub_initials( $name ),
		'avatar'         => function_exists( 'mankai_ui_person_photo_url' ) ? mankai_ui_person_photo_url( $id ) : '',
		'avatar_html'    => function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( $id, $name, 'lg' ) : '',
		'revenue'        => $money['spent'],
		'spent'          => $money['spent'],
		'balance'        => $money['due_line'],
		'balance_tone'   => $money['due_tone'],
		'balance_other'  => (string) ( $money['other'] ?? '' ),
		'sessions'       => mankai_admin_portal_clients_hub_session_lines( $id ),
		'message'        => $msg['snippet'],
		'messages_url'   => $msg['url'],
		'wp_profile_url' => (string) get_edit_user_link( $id ),
	);
}

/**
 * Enqueue hub script + config.
 *
 * @param array<string, mixed> $cfg Config.
 */
function mankai_admin_portal_clients_hub_enqueue( array $cfg ) {
	$rel  = 'assets/js/cp-clients-hub.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	$ver  = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0';
	$ver .= '.' . (string) filemtime( $path );
	wp_enqueue_script(
		'mankai-clients-hub',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		array(),
		$ver,
		true
	);
	wp_localize_script( 'mankai-clients-hub', 'mankaiClientsHub', $cfg );
	// The pane's Actions menu and Personal data section (src/features/privacy/client-actions.php).
	if ( function_exists( 'mankai_privacy_client_enqueue' ) ) {
		mankai_privacy_client_enqueue();
	}
}

/**
 * Command-bar search form.
 *
 * @param array<string, mixed> $list_data List data.
 */
function mankai_admin_portal_clients_hub_echo_search( array $list_data ) {
	$action = (string) ( $list_data['search_action'] ?? $list_data['base_url'] ?? '' );
	$search = (string) ( $list_data['search_term'] ?? '' );
	$sort   = (string) ( $list_data['users_sort'] ?? '' );
	$order  = (string) ( $list_data['users_order'] ?? '' );
	mankai_portal_echo_get_form_open( $action, 'cp-admin-filter-search cp-ap-list-search-form cp-cl-hub-search', array( 'cp_type', 'cp_tag', 'cp_users_sort', 'cp_users_order', 'cp_search' ), 'search' );
	foreach ( mankai_admin_portal_clients_list_view_args( $list_data ) as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}
	if ( 'last_activity' === $sort ) {
		echo '<input type="hidden" name="cp_users_sort" value="last_activity" />';
		echo '<input type="hidden" name="cp_users_order" value="' . esc_attr( $order ) . '" />';
	}
	echo '<button type="submit" class="cp-cl-search-icon" aria-label="' . esc_attr__( 'Search', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-search" aria-hidden="true"></span>';
	echo '<span class="screen-reader-text">' . esc_html__( 'Search', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '<input type="search" name="cp_search" value="' . esc_attr( $search ) . '" aria-label="' . esc_attr__( 'Search clients', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Search clients…', 'mankai-crm' ) . '" class="cp-admin-filter-search__input cp-cl-search-input" />';
	echo '</form>';
}

/**
 * What one table row shows: the person, their line under the name, their avatar's parts, the Type and Status keys,
 * the Revenue lines and their metrics. The PHP row and the browser-drawn hub (src/app/resources/clients.php) both
 * read it.
 *
 * @param array<string, mixed> $entry          Classified row.
 * @param array<string, mixed> $metrics_by_uid Metrics.
 * @return array<string, mixed>|null kind, id, name, email, tagline, avatar (mankai_ui_person_avatar_parts()), type,
 *                                   status, money (mankai_admin_portal_clients_hub_money_copy()), metrics; null for
 *                                   a row without a person.
 */
function mankai_admin_portal_clients_hub_row_data( array $entry, array $metrics_by_uid ) {
	if ( ! empty( $entry['is_email_only_lead'] ) ) {
		$id      = absint( $entry['lead_id'] ?? 0 );
		$name    = (string) ( $entry['lead_name'] ?? '' );
		$email   = (string) ( $entry['lead_email'] ?? '' );
		$metrics = array();
		$user    = null;
		$kind    = 'lead';
		$avatar  = mankai_ui_person_avatar_parts( $name, $name . '#lead' . $id );
		$tagline = $email . ' · ' . __( 'No portal login', 'mankai-crm' );
	} else {
		$user = $entry['user'] ?? null;
		if ( ! $user instanceof WP_User ) {
			return null;
		}
		$id   = (int) $user->ID;
		$kind = 'user';
		$name = mankai_i18n_full_name( $user->first_name, $user->last_name );
		if ( '' === $name ) {
			$name = (string) $user->display_name;
		}
		$email   = (string) $user->user_email;
		$metrics = isset( $metrics_by_uid[ $id ] ) && is_array( $metrics_by_uid[ $id ] ) ? $metrics_by_uid[ $id ] : array();
		$avatar  = mankai_ui_person_avatar_user_parts( $id, $name );
		$tagline = $email;
	}
	return array(
		'kind'    => $kind,
		'id'      => $id,
		'name'    => $name,
		'email'   => $email,
		'tagline' => $tagline,
		'avatar'  => $avatar,
		'type'    => function_exists( 'mankai_admin_portal_client_list_type_key' ) ? mankai_admin_portal_client_list_type_key( $entry, $metrics, $user ) : ( 'lead' === $kind ? 'lead_no_account' : 'lead' ),
		'status'  => function_exists( 'mankai_admin_portal_client_list_status_key' ) ? mankai_admin_portal_client_list_status_key( $entry, $metrics ) : 'none',
		'money'   => mankai_admin_portal_clients_hub_money_copy( $metrics ),
		'metrics' => $metrics,
	);
}

/**
 * One table row.
 *
 * @param array<string, mixed> $entry         Classified row.
 * @param array<string, mixed> $metrics_by_uid Metrics.
 */
function mankai_admin_portal_clients_hub_echo_row( array $entry, array $metrics_by_uid ) {
	$row = mankai_admin_portal_clients_hub_row_data( $entry, $metrics_by_uid );
	if ( null === $row ) {
		return;
	}
	$avatar = 'lead' === $row['kind']
		? mankai_ui_person_avatar_html( $row['name'], $row['name'] . '#lead' . $row['id'] )
		: mankai_ui_person_avatar( $row['id'], $row['name'] );
	$money  = $row['money'];

	echo '<tr class="cp-cl-row" data-kind="' . esc_attr( $row['kind'] ) . '" data-id="' . esc_attr( (string) $row['id'] ) . '">';
	echo '<td class="cp-admin-col-client" data-label="' . esc_attr__( 'Client', 'mankai-crm' ) . '">';
	echo '<span class="cp-cl-cell">';
	echo '<span class="cp-cl-cell__photo">';
	echo $avatar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- person avatar helper escapes.
	echo '</span>';
	echo '<span class="cp-cl-cell__text">';
	echo '<span class="cp-cl-cell__name">' . esc_html( $row['name'] ) . '</span>';
	echo '<span class="cp-cl-cell__meta">' . esc_html( $row['tagline'] ) . '</span>';
	echo '</span></span></td>';
	echo '<td class="cp-admin-col-type" data-label="' . esc_attr__( 'Type', 'mankai-crm' ) . '">';
	echo function_exists( 'mankai_admin_portal_get_client_segment_badge_html' )
		? mankai_admin_portal_get_client_segment_badge_html( $row['type'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_get_client_segment_badge_html() (list-badges.php) escapes its class and label.
		: esc_html( $row['type'] );
	echo '</td>';
	echo '<td class="cp-admin-col-total" data-label="' . esc_attr__( 'Revenue', 'mankai-crm' ) . '">';
	echo '<span class="cp-cl-money"><span class="cp-cl-money__main">' . esc_html( $money['main'] ) . '</span>';
	if ( ! empty( $money['other'] ) ) {
		echo '<span class="cp-cl-money__sub">' . esc_html( $money['other'] ) . '</span>';
	}
	echo '</span></td>';
	echo '<td class="cp-admin-col-last-activity" data-label="' . esc_attr__( 'Last activity', 'mankai-crm' ) . '">';
	echo function_exists( 'mankai_admin_portal_format_client_list_last_activity_cell_html' )
		? mankai_admin_portal_format_client_list_last_activity_cell_html( $row['metrics'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_format_client_list_last_activity_cell_html() (list-badges.php) returns esc_html() text or a fixed span.
		: '-';
	echo '</td>';
	echo '<td class="cp-admin-col-status" data-label="' . esc_attr__( 'Status', 'mankai-crm' ) . '">';
	echo function_exists( 'mankai_admin_portal_get_client_relationship_status_badge_html' )
		? mankai_admin_portal_get_client_relationship_status_badge_html( $row['status'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_get_client_relationship_status_badge_html() (list-badges.php) escapes its class and label.
		: '';
	echo '</td>';
	echo '<td class="cp-admin-col-actions" data-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
	echo '<div class="cp-ap-row-actions">';
	echo '<button type="button" class="cp-cl-view" data-cp-cl-open>' . esc_html__( 'View', 'mankai-crm' ) . '</button>';
	echo '</div></td>';
	echo '</tr>';
}

/**
 * The page of the list a page number asks for: 20 people a page, the number kept between the first and the last.
 *
 * @param array<int, mixed> $classified Every person the list holds, in order.
 * @param int               $page       The page asked for (1-based).
 * @return array{rows:array<int, mixed>,paged:int,max_pages:int,per_page:int,total:int}
 */
function mankai_admin_portal_clients_hub_page_slice( array $classified, $page ) {
	$per_page  = 20;
	$total     = count( $classified );
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	$paged     = min( max( 1, (int) $page ), $max_pages );
	return array(
		'rows'      => array_slice( $classified, ( $paged - 1 ) * $per_page, $per_page ),
		'paged'     => $paged,
		'max_pages' => $max_pages,
		'per_page'  => $per_page,
		'total'     => $total,
	);
}

/**
 * Pane shells (view / add / edit).
 */
function mankai_admin_portal_clients_hub_echo_panes() {
	echo '<div id="cp-cl-drawer-root" aria-hidden="true">';
	echo '<div id="cp-cl-scrim"></div>';
	echo '<aside id="cp-cl-drawer" class="cp-cl-pane" role="dialog" aria-labelledby="cp-cl-drawer-title">';
	echo '<div class="cp-cl-pane__head">';
	echo '<div class="cp-cl-pane__head-row">';
	echo '<p class="cp-cl-pane__kicker">' . esc_html__( 'Client details', 'mankai-crm' ) . '</p>';
	echo '<button type="button" class="cp-cl-close" id="cp-cl-drawer-close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</div>';
	echo '<div class="cp-cl-id">';
	echo '<span class="cp-cl-cell__photo cp-cl-id__photo" id="cp-cl-drawer-photo" data-ini=""></span>';
	echo '<div class="cp-cl-id__text">';
	echo '<div class="cp-cl-id__name-row"><h2 id="cp-cl-drawer-title">' . esc_html__( 'Client', 'mankai-crm' ) . '</h2><div class="cp-cl-pane__pills" id="cp-cl-drawer-pills"></div></div>';
	echo '<p class="cp-cl-id__line" id="cp-cl-drawer-email"></p>';
	echo '<p class="cp-cl-id__line" id="cp-cl-drawer-phone" hidden></p>';
	echo '</div></div></div>';
	echo '<div class="cp-cl-pane__body" id="cp-cl-drawer-body"></div>';
	echo '<div class="cp-cl-pane__foot" id="cp-cl-foot"></div>';
	echo '</aside></div>';

	echo '<div id="cp-cl-add-root" aria-hidden="true"' . mankai_portal_unsaved_guard_panel_attrs( '#cp-cl-add-cancel', '#cp-cl-add-scrim' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	echo '<div id="cp-cl-add-scrim"></div>';
	echo '<aside id="cp-cl-add" class="cp-cl-pane" role="dialog" aria-labelledby="cp-cl-add-title">';
	echo '<div class="cp-cl-pane__head"><div class="cp-cl-pane__head-row"><div>';
	echo '<h2 id="cp-cl-add-title">' . esc_html__( 'New client', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-cl-pane__meta">' . esc_html__( 'Name, contact, and notes. Nobody is emailed.', 'mankai-crm' ) . '</p>';
	echo '</div></div></div>';
	echo '<div class="cp-cl-pane__body" id="cp-cl-add-body"></div>';
	echo '<div class="cp-cl-pane__foot is-on">';
	echo '<button type="button" class="cp-cl-cancel" id="cp-cl-add-cancel">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--success" id="cp-cl-add-save">' . esc_html__( 'Create client', 'mankai-crm' ) . '</button>';
	echo '</div></aside></div>';

	echo '<div id="cp-cl-edit-root" aria-hidden="true"' . mankai_portal_unsaved_guard_panel_attrs( '#cp-cl-edit-cancel', '#cp-cl-edit-scrim' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	echo '<div id="cp-cl-edit-scrim"></div>';
	echo '<aside id="cp-cl-edit" class="cp-cl-pane" role="dialog" aria-labelledby="cp-cl-edit-title">';
	echo '<div class="cp-cl-pane__head"><div class="cp-cl-pane__head-row"><div>';
	echo '<h2 id="cp-cl-edit-title">' . esc_html__( 'Edit', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-cl-pane__meta" id="cp-cl-edit-meta">' . esc_html__( 'Name, contact, notes, and password.', 'mankai-crm' ) . '</p>';
	echo '</div></div></div>';
	echo '<div class="cp-cl-pane__body" id="cp-cl-edit-body"></div>';
	echo '<div class="cp-cl-pane__foot is-on">';
	echo '<button type="button" class="cp-cl-cancel" id="cp-cl-edit-cancel">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--success" id="cp-cl-edit-save">' . esc_html__( 'Save', 'mankai-crm' ) . '</button>';
	echo '</div></aside></div>';
}

/**
 * Render the Clients list + pane hub.
 */
function mankai_admin_portal_render_clients_hub() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to view this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$list_data      = function_exists( 'mankai_clients_get_list_data' ) ? mankai_clients_get_list_data( mankai_request_get_source() ) : array();
	$classified     = isset( $list_data['classified'] ) && is_array( $list_data['classified'] ) ? $list_data['classified'] : array();
	$metrics_by_uid = isset( $list_data['metrics_by_uid'] ) && is_array( $list_data['metrics_by_uid'] ) ? $list_data['metrics_by_uid'] : array();
	$hub_label      = (string) ( $list_data['hub_label'] ?? __( 'Clients', 'mankai-crm' ) );

	$slice      = mankai_admin_portal_clients_hub_page_slice( $classified, isset( $_GET['cp_cl_page'] ) ? absint( wp_unslash( $_GET['cp_cl_page'] ) ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the page number of a list that is only read.
	$per_page   = $slice['per_page'];
	$total_rows = $slice['total'];
	$paged      = $slice['paged'];
	$page_rows  = $slice['rows'];

	$open_kind = '';
	$open_id   = 0;
	$open_edit = false;
	if ( ! empty( $_GET['cp_view_lead'] ) ) {
		$open_kind = 'lead';
		$open_id   = absint( $_GET['cp_view_lead'] );
	} elseif ( ! empty( $_GET['cp_edit_user'] ) ) {
		$open_kind = 'user';
		$open_id   = absint( $_GET['cp_edit_user'] );
		$open_edit = true;
	} elseif ( ! empty( $_GET['cp_user_id'] ) ) {
		$open_kind = 'user';
		$open_id   = absint( $_GET['cp_user_id'] );
	}

	mankai_admin_portal_clients_hub_enqueue(
		array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( 'mankai_portal_client_hub' ),
			'resetNonce'       => wp_create_nonce( 'mankai_portal_send_password_reset' ),
			'openAdd'          => ! empty( $list_data['open_add_client'] ),
			'openKind'         => $open_kind,
			'openId'           => $open_id,
			'openEdit'         => $open_edit,
			'conversationsUrl' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'conversations' ) : '',
			'i18n'             => array(
				'noneNotes'        => __( 'None yet.', 'mankai-crm' ),
				'noSessions'       => __( 'No sessions yet.', 'mankai-crm' ),
				'noSessionDetail'  => __( 'No date yet.', 'mankai-crm' ),
				'noMessages'       => __( 'No messages yet.', 'mankai-crm' ),
				'noEmail'          => __( 'No email', 'mankai-crm' ),
				'noPhone'          => __( 'No phone', 'mankai-crm' ),
				'openMessages'     => __( 'Open messages', 'mankai-crm' ),
				'sendingReset'     => __( 'Sending reset…', 'mankai-crm' ),
				/* translators: %s: the client's email address */
				'resetConfirm'     => __( 'Send a password reset to %s?', 'mankai-crm' ),
				'resetConfirmNone' => __( 'Send a password reset email?', 'mankai-crm' ),
				'sendReset'        => __( 'Send', 'mankai-crm' ),
				'cancelReset'      => __( 'Cancel', 'mankai-crm' ),
				'client'           => __( 'Client', 'mankai-crm' ),
				'lead'             => __( 'Lead', 'mankai-crm' ),
				'totalSpent'       => __( 'Total spent', 'mankai-crm' ),
				'clientValue'      => __( 'Client value', 'mankai-crm' ),
				'total'            => __( 'Total', 'mankai-crm' ),
				'spent'            => __( 'Spent', 'mankai-crm' ),
				'balance'          => __( 'Balance', 'mankai-crm' ),
				'notes'            => __( 'Notes', 'mankai-crm' ),
				'sessions'         => __( 'Session history', 'mankai-crm' ),
				'messages'         => __( 'Messages', 'mankai-crm' ),
				'wpProfile'        => __( 'WP profile', 'mankai-crm' ),
				'resetPassword'    => __( 'Reset password', 'mankai-crm' ),
				'login'            => __( 'Give portal access', 'mankai-crm' ),
				'edit'             => __( 'Edit', 'mankai-crm' ),
				'person'           => __( 'Person', 'mankai-crm' ),
				'first'            => __( 'First name', 'mankai-crm' ),
				'last'             => __( 'Last name', 'mankai-crm' ),
				'email'            => __( 'Email', 'mankai-crm' ),
				'phone'            => __( 'Phone', 'mankai-crm' ),
				'optional'         => __( 'Optional', 'mankai-crm' ),
				'phFirst'          => __( 'e.g. Jane', 'mankai-crm' ),
				'phLast'           => __( 'e.g. Smith', 'mankai-crm' ),
				'phEmail'          => __( 'jane@example.com', 'mankai-crm' ),
				'phPhone'          => __( '(555) 123-4567', 'mankai-crm' ),
				'phNotes'          => __( 'Optional notes', 'mankai-crm' ),
				'internalNotes'    => __( 'Internal notes', 'mankai-crm' ),
				'password'         => __( 'Password', 'mankai-crm' ),
				'newPassword'      => __( 'New password', 'mankai-crm' ),
				'passwordHint'     => __( 'Studio only. Prefer sending a reset from View.', 'mankai-crm' ),
				'noLoginHint'      => __( 'Give them portal access first, then you can set a password here.', 'mankai-crm' ),
				'type'             => __( 'Type', 'mankai-crm' ),
				'thisPerson'       => __( 'This person is', 'mankai-crm' ),
				'saved'            => __( 'Saved.', 'mankai-crm' ),
				'created'          => __( 'Created.', 'mankai-crm' ),
				'resetSent'        => __( 'Password reset email sent.', 'mankai-crm' ),
				'failed'           => __( 'That did not work. Try again.', 'mankai-crm' ),
				'needNameEmail'    => __( 'Add a name and a valid email.', 'mankai-crm' ),
			),
		)
	);

	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--hub-list cp-ap-context-command-bar--clients-hub cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="clients-list">';
	echo '<div class="cp-ap-context-command-bar__inner cp-ap-context-command-bar__inner--hub-stacked">';
	echo '<div class="cp-hub-shell-row cp-hub-shell-row--title">';
	echo '<div class="cp-projects-shell-title-rail">';
	echo '<div class="cp-projects-shell-title-rail__lead cp-cl-hub-search-lead">';
	mankai_admin_portal_clients_hub_echo_search( $list_data );
	echo '</div>';
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the title's text is escaped; the region attribute returns escaped.
	echo '<span class="cp-session-types-shell-heading-row"><span class="cp-ap-context-command-bar__edit-heading-text"' . mankai_admin_portal_live_region_attrs( 'clients-title' ) . '>' . esc_html( $hub_label ) . '</span></span>';
	echo '</div>';
	echo '<div class="cp-projects-shell-title-rail__end cp-projects-shell-title-rail__end--actions">';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-context-command-bar__item--primary cp-cl-new-btn" id="cp-cl-new">';
	echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( '+ New client', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</div></div></div></div></div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	mankai_admin_portal_set_context_command_bar( ob_get_clean() );

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-ap-list-page cp-clients-list-page cp-clients-list-page--fullbleed cp-clients-list-page--portal-shell">';
	echo '<div class="crm-page-head cp-ap-list-page-head cp-clients-list-head--portal-shell">';
	echo '<div class="cp-ap-list-title-line"><div class="cp-ap-list-title-stack">';
	echo '<h1 class="crm-page-head__title screen-reader-text">' . esc_html( $hub_label ) . '</h1>';
	echo '<p class="crm-page-head__subtitle screen-reader-text">' . esc_html__( 'Search by name or email, filter by type, and open a person.', 'mankai-crm' ) . '</p>';
	echo '</div></div></div>';
	// The list, or "no people match": what the search, type, order and pages redraw in place (list-filters.php).
	echo '<div class="cp-cl-records-surface"' . mankai_admin_portal_live_region_attrs( 'clients-list' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an escaped attribute.

	if ( empty( $classified ) ) {
		mankai_admin_portal_clients_hub_echo_empty( $list_data );
	} else {
		echo '<table class="crm-table crm-table--hover crm-table--responsive cp-cl-card-table" id="cp-clients-hub-table">';
		echo '<thead><tr>';
		mankai_admin_portal_clients_hub_echo_table_head( $list_data );
		echo '</tr></thead><tbody>';
		foreach ( $page_rows as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			mankai_admin_portal_clients_hub_echo_row( $entry, $metrics_by_uid );
		}
		echo '</tbody></table>';
		mankai_admin_portal_clients_hub_echo_pages( $list_data, $paged, $per_page, $total_rows );
	}

	echo '</div></div>';

	mankai_admin_portal_clients_hub_echo_panes();
}

/**
 * Shared AJAX gate.
 *
 * @return void
 */
function mankai_admin_portal_clients_hub_ajax_guard() {
	check_ajax_referer( 'mankai_portal_client_hub', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'mankai-crm' ) ) );
	}
}

/**
 * AJAX: pane payload. Only a client or a lead (mankai_admin_portal_clients_hub_refusal(), runs-site.php).
 */
function mankai_portal_ajax_client_hub_get() {
	mankai_admin_portal_clients_hub_ajax_guard();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_admin_portal_clients_hub_ajax_guard() earlier in this function.
	$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'user';
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$data = mankai_admin_portal_clients_hub_read( $kind, $id );
	if ( is_wp_error( $data ) ) {
		wp_send_json_error( array( 'message' => $data->get_error_message() ) );
	}
	wp_send_json_success( $data );
}

/**
 * AJAX: save view/edit fields (mankai_admin_portal_clients_hub_save(), hub-people.php).
 */
function mankai_portal_ajax_client_hub_save() {
	mankai_admin_portal_clients_hub_ajax_guard();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_admin_portal_clients_hub_ajax_guard() earlier in this function.
	$kind   = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'user';
	$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$fields = array(
		'first' => isset( $_POST['first'] ) ? sanitize_text_field( wp_unslash( $_POST['first'] ) ) : '',
		'last'  => isset( $_POST['last'] ) ? sanitize_text_field( wp_unslash( $_POST['last'] ) ) : '',
		'email' => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
		'phone' => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
		// The phone's Edit details sends no notes: theirs stay as they are.
		'notes' => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : null,
	);
	if ( isset( $_POST['password'] ) ) {
		$fields['password'] = (string) $_POST['password']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed on still slashed, like the edit form's password field: mankai_portal_save_user_edit_core() keeps it that way because WordPress hashes and checks passwords slashed, and a password is never sanitized (that would change it).
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$data = mankai_admin_portal_clients_hub_save( $kind, $id, $fields );
	if ( is_wp_error( $data ) ) {
		wp_send_json_error( array( 'message' => $data->get_error_message() ) );
	}
	wp_send_json_success( $data );
}

/**
 * AJAX: create client or lead (mankai_admin_portal_clients_hub_create(), hub-people.php).
 */
function mankai_portal_ajax_client_hub_create() {
	mankai_admin_portal_clients_hub_ajax_guard();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_admin_portal_clients_hub_ajax_guard() earlier in this function.
	$made = mankai_admin_portal_clients_hub_create(
		array(
			'type'  => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'client',
			'first' => isset( $_POST['first'] ) ? sanitize_text_field( wp_unslash( $_POST['first'] ) ) : '',
			'last'  => isset( $_POST['last'] ) ? sanitize_text_field( wp_unslash( $_POST['last'] ) ) : '',
			'email' => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			'phone' => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'notes' => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		)
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( is_wp_error( $made ) ) {
		wp_send_json_error( array( 'message' => $made->get_error_message() ) );
	}
	wp_send_json_success( $made );
}
