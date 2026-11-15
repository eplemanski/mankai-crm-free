<?php
/**
 * Client portal messages surface at /account/messages/.
 *
 * Authorization is login or a conversation cookie session — never a URL
 * parameter. Internal notes are excluded by mankai_conv_get_messages() audience.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/messages-markup.php';

/**
 * Whether the Messages page should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_msg_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Inject Messages into a stored portal menu so menu_visible routes appear.
 *
 * @param array<int, array<string, mixed>> $items Stored menu rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_portal_ensure_menu_item( $items ) {
	if ( ! is_array( $items ) ) {
		return $items;
	}
	foreach ( $items as $item ) {
		if ( is_array( $item ) && 'messages' === sanitize_key( (string) ( $item['key'] ?? '' ) ) ) {
			return $items;
		}
	}
	$row = array(
		'key'     => 'messages',
		'label'   => __( 'Messages', 'mankai-crm' ),
		'icon'    => 'dashicons-email-alt',
		'order'   => 15,
		'enabled' => 1,
	);
	if ( function_exists( 'mankai_portal_shell_menu_insert_after_key' ) ) {
		return mankai_portal_shell_menu_insert_after_key( $items, 'dashboard', $row );
	}
	$items[] = $row;
	return $items;
}
add_filter( 'mankai_portal_shell_menu_items', 'mankai_conv_portal_ensure_menu_item', 25 );

/**
 * Conversations this viewer may see (cookie and/or logged-in client identity).
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_portal_authorized_conversations() {
	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() || ! function_exists( 'mankai_conv_get_many' ) ) {
		return array();
	}

	$ids = function_exists( 'mankai_conv_client_visible_conversation_ids' )
		? mankai_conv_client_visible_conversation_ids()
		: array();

	$out = array_values( mankai_conv_get_many( array_map( 'absint', (array) $ids ) ) );

	usort(
		$out,
		static function ( $a, $b ) {
			$ta = (string) ( $a['last_message_at'] ?? '' );
			$tb = (string) ( $b['last_message_at'] ?? '' );
			if ( $ta === $tb ) {
				return absint( $b['id'] ?? 0 ) <=> absint( $a['id'] ?? 0 );
			}
			return strcmp( $tb, $ta );
		}
	);

	return mankai_conv_portal_fold_to_studio_thread( $out );
}

/**
 * Clients talk to the studio on one thread, not an inbox.
 *
 * Duplicate rows for the same contact are merged into the canonical
 * conversation. Cookie leftovers that do not belong to this viewer are
 * dropped. Guests keep the most recent cookie thread only.
 *
 * @param array<int, array<string, mixed>> $rows Authorized conversations.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_portal_fold_to_studio_thread( array $rows ) {
	if ( count( $rows ) <= 1 ) {
		return array_values( $rows );
	}

	$uid = function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'get_current_user_id' )
		? absint( get_current_user_id() )
		: 0;
	if ( ! $uid ) {
		return array( $rows[0] );
	}

	$contact_id = function_exists( 'mankai_conv_portal_contact_id_for_user' )
		? mankai_conv_portal_contact_id_for_user( $uid )
		: 0;

	$owned = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = absint( $row['id'] ?? 0 );
		if ( ! $id ) {
			continue;
		}
		$row_contact = absint( $row['contact_id'] ?? 0 );
		$is_self     = $contact_id && $row_contact === $contact_id;
		$is_part     = function_exists( 'mankai_conv_participant_id_for_wp_user' )
			&& mankai_conv_participant_id_for_wp_user( $id, $uid );
		// Authorized rows already passed visibility. Include the viewer's
		// contact thread and any widget thread they participate in so login
		// after a guest chat does not hide those messages.
		if ( $is_self || $is_part || ( ! $row_contact && $is_part ) ) {
			$owned[] = $row;
		}
	}
	if ( ! $owned ) {
		return array( $rows[0] );
	}

	$ensured    = function_exists( 'mankai_conv_portal_ensure_client_conversation' )
		? absint( mankai_conv_portal_ensure_client_conversation() )
		: 0;
	$primary    = mankai_conv_portal_pick_primary_thread( $owned, $ensured );
	$primary_id = absint( $primary['id'] ?? 0 );
	$leftover   = array();
	if ( $primary_id && count( $owned ) > 1 && function_exists( 'mankai_conv_merge_into' ) ) {
		if ( 'archived' === sanitize_key( (string) ( $primary['status'] ?? '' ) ) && function_exists( 'mankai_conv_ensure_writable_contact_thread' ) ) {
			mankai_conv_ensure_writable_contact_thread( $primary_id );
		}
		foreach ( $owned as $row ) {
			$source_id = absint( $row['id'] ?? 0 );
			if ( ! $source_id || $source_id === $primary_id ) {
				continue;
			}
			if ( function_exists( 'mankai_conv_merge_dry_run' ) ) {
				$dry = mankai_conv_merge_dry_run( $source_id, $primary_id );
				if ( is_array( $dry ) && ! empty( $dry['blocked'] ) ) {
					$leftover[] = $row;
					continue;
				}
			}
			$merged = mankai_conv_merge_into( $source_id, $primary_id );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $merged ) ) {
				$leftover[] = $row;
				continue;
			}
		}
		if ( function_exists( 'mankai_conv_get' ) ) {
			$fresh = mankai_conv_get( $primary_id );
			if ( is_array( $fresh ) ) {
				$primary = $fresh;
			}
		}
	}

	if ( $leftover ) {
		return array_merge( array( $primary ), $leftover );
	}

	return array( $primary );
}

/**
 * Canonical thread among owned rows: ensured, then open, then closed.
 *
 * @param array<int, array<string, mixed>> $owned   Owned conversations.
 * @param int                              $ensured Preferred conversation ID.
 * @return array<string, mixed>
 */
function mankai_conv_portal_pick_primary_thread( array $owned, $ensured ) {
	$ensured = absint( $ensured );
	$open    = array();
	$closed  = array();
	foreach ( $owned as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$status = sanitize_key( (string) ( $row['status'] ?? 'open' ) );
		if ( 'open' === $status ) {
			$open[] = $row;
		} elseif ( 'closed' === $status ) {
			$closed[] = $row;
		}
	}
	$prefer = array_merge( $open, $closed, $owned );
	if ( $ensured ) {
		foreach ( $prefer as $row ) {
			if ( is_array( $row ) && absint( $row['id'] ?? 0 ) === $ensured && 'archived' !== sanitize_key( (string) ( $row['status'] ?? '' ) ) ) {
				return $row;
			}
		}
	}
	if ( $open ) {
		return $open[0];
	}
	if ( $closed ) {
		return $closed[0];
	}
	return $owned[0];
}

/**
 * CRM contact for a logged-in portal viewer, created from the WP user if needed.
 *
 * Staff Client view has no client contact until this runs, which is why Messages
 * used to render an empty page with nothing to write in.
 *
 * @param int $user_id WP user ID.
 * @return int Contact ID or 0.
 */
function mankai_conv_portal_contact_id_for_user( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return 0;
	}
	$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $user_id ) ) : 0;
	if ( $contact_id ) {
		return $contact_id;
	}
	if ( ! function_exists( 'mankai_contact_get_or_create' ) || ! function_exists( 'get_userdata' ) ) {
		return 0;
	}
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return 0;
	}
	return absint(
		mankai_contact_get_or_create(
			array(
				'wp_user_id'   => $user_id,
				'email'        => sanitize_email( (string) $user->user_email ),
				'display_name' => sanitize_text_field( (string) $user->display_name ),
			)
		)
	);
}

/**
 * Put the logged-in viewer on the conversation as a client.
 *
 * Staff Client view also creates a staff participant elsewhere; the portal
 * composer must speak as the client row.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @param int $contact_id      Contact ID or 0.
 * @return int Participant ID or 0.
 */
function mankai_conv_portal_attach_client_user( $conversation_id, $user_id, $contact_id = 0 ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	$contact_id      = absint( $contact_id );
	if ( ! $conversation_id || ! $user_id || ! function_exists( 'mankai_conv_add_participant' ) ) {
		return 0;
	}
	$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
	$pid  = absint(
		mankai_conv_add_participant(
			$conversation_id,
			array(
				'party_type'    => 'client',
				'user_id'       => $user_id,
				'contact_id'    => $contact_id,
				'contact_email' => ( $user && isset( $user->user_email ) ) ? (string) $user->user_email : '',
				'display_name'  => ( $user && isset( $user->display_name ) ) ? (string) $user->display_name : '',
			)
		)
	);
	if ( function_exists( 'mankai_conv_bind_wp_user_to_client_participant' ) ) {
		$bound = absint( mankai_conv_bind_wp_user_to_client_participant( $conversation_id, $user_id ) );
		if ( $bound ) {
			return $bound;
		}
	}
	return $pid;
}

/**
 * Ensure the logged-in viewer's canonical studio thread exists.
 *
 * Logged-in portal users (including staff in Client view) get a contact and
 * thread so the Messages page and drawer always have a composer. Anonymous
 * visitors and cookie sessions never trigger a write. Idempotent: one
 * conversation per contact, guarded by a lock inside
 * mankai_conv_get_or_create_for_contact().
 *
 * @return int Conversation ID or 0.
 */
function mankai_conv_portal_ensure_client_conversation() {
	if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
		return 0;
	}
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $uid ) {
		return 0;
	}
	$contact_id = mankai_conv_portal_contact_id_for_user( $uid );
	$id         = 0;
	if ( $contact_id && function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		$id = absint(
			mankai_conv_get_or_create_for_contact(
				$contact_id,
				array(
					'origin'         => 'portal',
					'identity_state' => 'verified',
				)
			)
		);
	}
	if ( ! $id && $contact_id && function_exists( 'mankai_conv_get_for_contact' ) ) {
		$id = absint( mankai_conv_get_for_contact( $contact_id ) );
	}
	if ( ! $id && function_exists( 'mankai_conv_client_visible_conversation_ids' ) && function_exists( 'mankai_conv_participant_id_for_wp_user' ) ) {
		foreach ( (array) mankai_conv_client_visible_conversation_ids() as $cid ) {
			$cid = absint( $cid );
			if ( $cid && mankai_conv_participant_id_for_wp_user( $cid, $uid ) ) {
				$id = $cid;
				break;
			}
		}
	}
	if ( ! $id && function_exists( 'mankai_conv_create' ) ) {
		$id = absint(
			mankai_conv_create(
				array(
					'origin'         => 'portal',
					'identity_state' => 'verified',
					'contact_id'     => $contact_id,
				)
			)
		);
	}
	if ( $id && function_exists( 'mankai_conv_portal_attach_client_user' ) ) {
		mankai_conv_portal_attach_client_user( $id, $uid, $contact_id );
	} elseif ( $id && function_exists( 'mankai_conv_bind_wp_user_to_client_participant' ) ) {
		mankai_conv_bind_wp_user_to_client_participant( $id, $uid );
	}
	return $id;
}

/**
 * Conversation to render as a thread, or 0 to show the list / empty state.
 *
 * A query arg may select among conversations already authorized. It is never
 * the source of authorization.
 *
 * @param array<int, array<string, mixed>> $rows Authorized conversations.
 * @return int
 */
function mankai_conv_portal_selected_conversation_id( array $rows ) {
	$ids = array();
	foreach ( $rows as $row ) {
		$id = absint( $row['id'] ?? 0 );
		if ( $id ) {
			$ids[] = $id;
		}
	}
	$ids = array_values( array_unique( $ids ) );
	if ( 1 === count( $ids ) ) {
		return $ids[0];
	}
	if ( count( $ids ) < 2 ) {
		return 0;
	}
	$want = mankai_request_get_int( 'c' );
	return ( $want && in_array( $want, $ids, true ) ) ? $want : 0;
}

/**
 * Studio label for client-facing copy.
 *
 * @return string
 */
function mankai_conv_portal_studio_name() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$shell    = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$name     = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? sanitize_text_field( (string) mankai_portal_get_resolved_shell_brand_text( $shell ) )
		: sanitize_text_field( (string) ( $shell['brand_text'] ?? '' ) );
	if ( '' === $name ) {
		$name = sanitize_text_field( (string) get_bloginfo( 'name' ) );
	}
	if ( '' !== $name && function_exists( 'wp_specialchars_decode' ) ) {
		$name = wp_specialchars_decode( $name, ENT_QUOTES );
	}
	return '' !== $name ? $name : __( 'Studio', 'mankai-crm' );
}

/**
 * Timestamp in the site timezone.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_portal_format_site_time( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc ) {
		return '-';
	}
	$ts = strtotime( $utc . ' UTC' );
	if ( ! $ts ) {
		return '-';
	}
	$format = get_option( 'date_format', 'M j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' );
	if ( function_exists( 'wp_date' ) ) {
		return (string) wp_date( $format, $ts );
	}
	return gmdate( $format, $ts );
}

/**
 * Author label for a client-visible message. Never falls back to another person's email.
 *
 * @param array<string, mixed> $row            Message row.
 * @param int                  $viewer_pid     Viewer participant ID.
 * @param string               $studio         Studio display name.
 * @return string
 */
function mankai_conv_portal_message_author_label( array $row, $viewer_pid, $studio ) {
	$type = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$pid  = absint( $row['author_participant_id'] ?? 0 );
	if ( $viewer_pid && $pid && $pid === absint( $viewer_pid ) ) {
		return __( 'You', 'mankai-crm' );
	}
	$label = sanitize_text_field( (string) ( $row['author_label'] ?? '' ) );
	if ( '' !== $label && 'client' !== $type ) {
		return $label;
	}
	if ( 'staff' === $type || 'system' === $type || 'automation' === $type || 'assistant' === $type ) {
		return $studio;
	}
	if ( 'client' === $type ) {
		return __( 'You', 'mankai-crm' );
	}
	return $studio;
}

/**
 * Viewer participant id for a conversation the caller is already allowed to see.
 *
 * @param int $conversation_id Conversation ID.
 * @return int
 */
function mankai_conv_portal_viewer_participant_id( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $conversation_id );
		if ( ! empty( $session['ok'] ) ) {
			return absint( $session['participant_id'] ?? 0 );
		}
	}
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $uid ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_portal_attach_client_user' ) ) {
		$contact_id = function_exists( 'mankai_conv_portal_contact_id_for_user' )
			? mankai_conv_portal_contact_id_for_user( $uid )
			: 0;
		$pid        = mankai_conv_portal_attach_client_user( $conversation_id, $uid, $contact_id );
		if ( $pid ) {
			return $pid;
		}
	}
	if ( function_exists( 'mankai_conv_bind_wp_user_to_client_participant' ) ) {
		return mankai_conv_bind_wp_user_to_client_participant( $conversation_id, $uid );
	}
	if ( function_exists( 'mankai_conv_participant_id_for_wp_user' ) ) {
		return mankai_conv_participant_id_for_wp_user( $conversation_id, $uid );
	}
	return 0;
}

/**
 * Messages URL, optionally selecting one authorized conversation.
 *
 * @param int $conversation_id Conversation ID or 0 for the list.
 * @return string
 */
function mankai_conv_portal_messages_url( $conversation_id = 0 ) {
	$url             = function_exists( 'mankai_portal_get_portal_route_url' )
		? (string) mankai_portal_get_portal_route_url( 'messages' )
		: home_url( '/account/messages/' );
	$conversation_id = absint( $conversation_id );
	if ( $conversation_id ) {
		$url = add_query_arg( 'c', $conversation_id, $url );
	}
	return $url;
}

/**
 * Enqueue the poller when the client thread is the current view.
 *
 * @return void
 */
function mankai_conv_portal_maybe_enqueue_thread() {
	$route = '';
	if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
		$ctx   = mankai_portal_get_current_managed_route_context();
		$route = sanitize_key( (string) ( $ctx['route_key'] ?? '' ) );
	}
	if ( 'messages' !== $route && function_exists( 'mankai_portal_get_current_portal_route_key' ) ) {
		$route = sanitize_key( (string) mankai_portal_get_current_portal_route_key() );
	}
	if ( 'messages' !== $route ) {
		return;
	}
	$ensured = 0;
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		$ensured = mankai_conv_portal_ensure_client_conversation();
	}
	$rows = mankai_conv_portal_authorized_conversations();
	$id   = mankai_conv_portal_selected_conversation_id( $rows );
	if ( ! $id && $ensured ) {
		$id = $ensured;
	}
	if ( ! $id && $rows ) {
		$id = absint( $rows[0]['id'] ?? 0 );
	}
	if ( function_exists( 'mankai_conv_ui_enqueue_style' ) ) {
		mankai_conv_ui_enqueue_style( array( 'mankai-portal-messages' ) );
	}
	if ( $id && function_exists( 'mankai_conv_enqueue_poll_script' ) ) {
		mankai_conv_enqueue_poll_script( $id, 'portal' );
	}
}
// Audit B3-17: this MUST run after mankai_portal_enqueue_assets (priority 999),
// which is where cp-portal-messages is enqueued. At priority 20 it enqueued
// cp-conv-ui with cp-portal-messages as a dependency before that handle
// existed, and WP_Dependencies::all_deps() then hoisted the whole dependency
// subtree - cp-portal-frontend-style, cp-portal-home, cp-portal-messages - to
// print near the front of the queue. Every portal stylesheet enqueued at 999
// therefore printed AFTER the messages sheet and overrode it, which is why the
// client Messages page rendered essentially unstyled.
//
// 10000 matches mankai_conv_portal_drawer_enqueue(), which already sits after the
// portal assets for the same reason and does not hoist.
add_action( 'wp_enqueue_scripts', 'mankai_conv_portal_maybe_enqueue_thread', 10000 );

/* Message rows come from mankai_conv_portal_message_markup() in portal-components.php — shared with the drawer. */

/**
 * Render the conversation list when the client has more than one thread.
 *
 * @param array<int, array<string, mixed>> $rows Authorized conversations.
 * @param int                              $selected_id Conversation ID to mark selected.
 * @return string
 */
function mankai_conv_portal_render_rail( array $rows, $selected_id = 0 ) {
	$studio      = mankai_conv_portal_studio_name();
	$selected_id = absint( $selected_id );
	$list_ids    = array();
	foreach ( $rows as $row ) {
		$cid = absint( $row['id'] ?? 0 );
		if ( $cid ) {
			$list_ids[] = $cid;
		}
	}
	$previews = function_exists( 'mankai_conv_last_previews' )
		? mankai_conv_last_previews( $list_ids, 'client', 140 )
		: array();
	ob_start();
	?>
	<aside class="cp-msg-rail">
		<p class="cp-msg-rail__label"><?php echo esc_html__( 'Conversations', 'mankai-crm' ); ?></p>
		<ul class="cp-msg-list">
			<?php foreach ( $rows as $row ) : ?>
				<?php
				$cid     = absint( $row['id'] ?? 0 );
				$preview = isset( $previews[ $cid ] ) ? $previews[ $cid ] : '';
				$when    = mankai_conv_portal_format_site_time( (string) ( $row['last_message_at'] ?? '' ) );
				$url     = mankai_conv_portal_messages_url( $cid );
				$cls     = 'cp-msg-list__link';
				if ( $cid && $cid === $selected_id ) {
					$cls .= ' is-selected';
				}
				?>
				<li class="cp-msg-list__item conversation-list-row">
					<a class="<?php echo esc_attr( $cls ); ?>" href="<?php echo esc_url( $url ); ?>">
						<span class="cp-msg-list__avatar">
							<?php
							if ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
								mankai_portal_print_ui_markup( mankai_conv_ui_avatar_html( $studio, 'studio:' . $studio ), mankai_conv_allowed_html() );
							}
							?>
						</span>
						<span class="cp-msg-list__main">
							<span class="cp-msg-list__title"><?php echo esc_html( $studio ); ?></span>
							<span class="cp-msg-list__preview"><?php echo esc_html( '' !== $preview ? $preview : __( 'No messages yet.', 'mankai-crm' ) ); ?></span>
						</span>
						<time class="cp-msg-list__time"><?php echo esc_html( $when ); ?></time>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</aside>
	<?php
	return (string) ob_get_clean();
}

/**
 * Client Messages is a personal chat with the studio — never an inbox.
 *
 * @param array<int, array<string, mixed>> $rows         Authorized conversations.
 * @param array<string, mixed>             $conversation Open conversation.
 * @return string
 */
function mankai_conv_portal_render_messages_view( array $rows, array $conversation ) {
	if ( count( $rows ) > 1 ) {
		$folded = mankai_conv_portal_fold_to_studio_thread( $rows );
		if ( $folded ) {
			$conversation = $folded[0];
		}
		if ( count( $folded ) > 1 && function_exists( 'mankai_conv_portal_render_workspace' ) ) {
			return mankai_conv_portal_render_workspace( $folded, $conversation );
		}
	}
	return mankai_conv_portal_render_thread( $conversation, false );
}

/**
 * List + thread side by side, like the staff Messages workspace.
 *
 * @param array<int, array<string, mixed>> $rows         Authorized conversations.
 * @param array<string, mixed>             $conversation Open conversation.
 * @return string
 */
function mankai_conv_portal_render_workspace( array $rows, array $conversation ) {
	$selected = absint( $conversation['id'] ?? 0 );
	return '<div class="cp-msg-workspace">'
		. mankai_conv_portal_render_rail( $rows, $selected )
		. '<div class="cp-msg-detail">'
		. mankai_conv_portal_render_thread( $conversation, false )
		. '</div></div>';
}

/**
 * Render the conversation list when the client has more than one thread.
 *
 * @param array<int, array<string, mixed>> $rows Authorized conversations.
 * @return string
 */
function mankai_conv_portal_render_list( array $rows ) {
	$is_pwa = mankai_portal_msg_is_pwa_surface();
	ob_start();
	?>
	<div class="cp-msg-page<?php echo $is_pwa ? ' cp-msg-page--pwa' : ''; ?>">
		<div class="cp-msg-intro">
			<h2 class="cp-msg-title"><?php echo esc_html__( 'Messages', 'mankai-crm' ); ?></h2>
			<p class="cp-msg-lead"><?php echo esc_html__( 'Choose a conversation to continue.', 'mankai-crm' ); ?></p>
		</div>
		<?php mankai_portal_print_ui_markup( mankai_conv_portal_render_rail( $rows, 0 ), mankai_conv_allowed_html() ); ?>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Handle a client POST that runs an in-thread action card.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_portal_handle_card_act( $conversation_id ) {
	if ( empty( $_POST['mankai_conv_card_act'] ) || ! function_exists( 'mankai_conv_card_act' ) ) {
		return;
	}
	if ( function_exists( 'wp_verify_nonce' ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) ( $_POST['cp_conv_card_act_nonce'] ?? '' ) ) ), 'mankai_conv_card_act' ) ) {
		return;
	}
	$card_id = absint( $_POST['card_id'] ?? 0 );
	$card    = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( $card_id ) : null;
	if ( ! is_array( $card ) || absint( $card['conversation_id'] ?? 0 ) !== absint( $conversation_id ) ) {
		return;
	}
	$user_id = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( 'custom' === sanitize_key( (string) ( $card['action_type'] ?? '' ) )
		&& function_exists( 'mankai_conv_card_client_may_act' )
		&& ! mankai_conv_card_client_may_act( $card, $user_id ) ) {
		return;
	}
	$result = mankai_conv_card_act( $card_id, $user_id );
	if ( ! empty( $result['redirect'] ) && function_exists( 'wp_safe_redirect' ) ) {
		wp_safe_redirect( $result['redirect'] );
		exit;
	}
}

/**
 * Render one conversation thread and reply box.
 *
 * @param array<string, mixed> $conversation Conversation row.
 * @param bool                 $show_back    Whether to link back to the list.
 * @return string
 */
function mankai_conv_portal_render_thread( array $conversation, $show_back = false ) {
	$conversation_id = absint( $conversation['id'] ?? 0 );
	mankai_conv_portal_handle_card_act( $conversation_id );
	$studio     = mankai_conv_portal_studio_name();
	$viewer_pid = mankai_conv_portal_viewer_participant_id( $conversation_id );
	$list_url   = mankai_conv_portal_messages_url();

	$messages = function_exists( 'mankai_conv_get_messages' )
		? mankai_conv_get_messages(
			$conversation_id,
			array(
				'audience' => 'client',
				'limit'    => 100,
			)
		)
		: array();

	$last_seq  = 0;
	$last_read = 0;
	$muted     = '';
	foreach ( $messages as $msg ) {
		$seq = absint( $msg['seq'] ?? 0 );
		if ( $seq > $last_seq ) {
			$last_seq = $seq;
		}
	}
	if ( $viewer_pid && function_exists( 'mankai_conv_get_participant' ) ) {
		$part = mankai_conv_get_participant( $viewer_pid );
		if ( is_array( $part ) ) {
			$last_read = absint( $part['last_read_seq'] ?? 0 );
			$muted     = (string) ( $part['muted_until'] ?? '' );
		}
	}
	$status       = sanitize_key( (string) ( $conversation['status'] ?? '' ) );
	$closed       = ( 'closed' === $status );
	$archived     = ( 'archived' === $status );
	$muted_active = ( '' !== $muted && strtotime( $muted . ' UTC' ) > time() );

	if ( function_exists( 'mankai_conv_enqueue_poll_script' ) ) {
		mankai_conv_enqueue_poll_script( $conversation_id, 'portal' );
	}

	$is_pwa   = mankai_portal_msg_is_pwa_surface();
	$is_guest = ! ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
	// A leading space: the attributes are printed after the tag name.
	$root_attrs = ' ' . mankai_conv_portal_thread_root_attrs(
		array(
			'conversation_id' => $conversation_id,
			'last_seq'        => $last_seq,
			'last_read_seq'   => $last_read,
			'poll'            => 'auto',
		)
	);
	ob_start();
	?>
	<div class="cp-msg-page cp-msg-page--thread<?php echo $is_pwa ? ' cp-msg-page--pwa' : ''; ?><?php echo $is_guest ? ' cp-msg-page--guest' : ''; ?>">
		<?php
		if ( $is_guest ) {
			mankai_portal_print_ui_markup( mankai_conv_portal_thread_header_markup( $studio ), mankai_conv_allowed_html() );
		}
		?>
		<?php if ( $show_back ) : ?>
			<p class="cp-msg-back-wrap cp-msg-page-back"><a class="cp-msg-back" href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html__( '← Messages', 'mankai-crm' ); ?></a></p>
		<?php endif; ?>

		<div<?php mankai_portal_print_attrs( $root_attrs ); ?>>
			<?php
			mankai_portal_print_ui_markup(
				mankai_conv_portal_thread_log_markup(
					array(
						'messages'        => $messages,
						'conversation_id' => $conversation_id,
						'viewer_pid'      => $viewer_pid,
						'studio'          => $studio,
						'last_read_seq'   => $last_read,
					)
				),
				mankai_conv_allowed_html()
			);
			if ( $closed && function_exists( 'mankai_conv_portal_state_markup' ) ) {
				mankai_portal_print_ui_markup( mankai_conv_portal_state_markup( 'closed-conversation' ), mankai_conv_allowed_html() );
			}
			if ( $muted_active && function_exists( 'mankai_conv_portal_state_markup' ) ) {
				mankai_portal_print_ui_markup( mankai_conv_portal_state_markup( 'muted-state' ), mankai_conv_allowed_html() );
			}
			mankai_conv_portal_echo_composer(
				array(
					'conversation_id' => $conversation_id,
					'action'          => mankai_conv_portal_messages_url( $show_back ? $conversation_id : 0 ),
					'disabled'        => $archived,
					'hint'            => $is_pwa ? '' : __( 'Every message is read personally.', 'mankai-crm' ),
				)
			);
			?>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Create the studio thread from a no-JS start form and post the first message.
 *
 * @return void
 */
function mankai_conv_portal_maybe_handle_start_post() {
	if ( empty( $_POST['mankai_conv_portal_start'] ) ) {
		return;
	}
	if ( function_exists( 'wp_verify_nonce' ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) ( $_POST['cp_conv_portal_start_nonce'] ?? '' ) ) ), 'mankai_conv_portal_start' ) ) {
		return;
	}
	$id = mankai_conv_portal_ensure_client_conversation();
	if ( ! $id ) {
		return;
	}
	$body = isset( $_POST['body_text'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['body_text'] ) ) : '';
	if ( '' !== $body && function_exists( 'mankai_conv_post_message' ) ) {
		$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
		$pid = mankai_conv_portal_viewer_participant_id( $id );
		mankai_conv_post_message(
			$id,
			array(
				'kind'                  => 'message',
				'author_type'           => 'client',
				'author_user_id'        => $uid,
				'author_participant_id' => $pid,
				// A6-27: identity-trust stamp. This writer only runs behind the
				// portal's logged-in client gate with a verified nonce, so the
				// author is a real WordPress session - the same value
				// mankai_conv_rest_message_ctx_auth() returns for a non-staff,
				// non-token viewer with a user ID. Leaving it unset wrote a
				// schema-legal row that reads as "trust unknown" in the audit
				// trail, indistinguishable from an unauthenticated write.
				'ctx_auth'              => 'session',
				'body_text'             => $body,
			)
		);
	}
	if ( function_exists( 'wp_safe_redirect' ) ) {
		wp_safe_redirect( mankai_conv_portal_messages_url() );
		exit;
	}
}

/**
 * No-JS reply on an existing thread (composer posts here when the poller is absent).
 *
 * @return void
 */
function mankai_conv_portal_maybe_handle_reply_post() {
	if ( ! empty( $_POST['mankai_conv_portal_start'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	if ( empty( $_POST['body_text'] ) || empty( $_POST['conversation_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	$id   = absint( wp_unslash( $_POST['conversation_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$csrf = isset( $_POST['csrf'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['csrf'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( ! $id ) {
		return;
	}

	$allowed = false;
	$ids     = function_exists( 'mankai_conv_client_visible_conversation_ids' )
		? array_map( 'absint', (array) mankai_conv_client_visible_conversation_ids() )
		: array();
	if ( in_array( $id, $ids, true ) ) {
		$allowed = true;
	}
	if ( ! $allowed && function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $id );
		$allowed = ! empty( $session['ok'] );
	}
	if ( ! $allowed ) {
		return;
	}
	if ( function_exists( 'mankai_conv_verify_csrf' ) && ! mankai_conv_verify_csrf( $id, $csrf ) ) {
		return;
	}

	$body = isset( $_POST['body_text'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['body_text'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( '' === $body || ! function_exists( 'mankai_conv_post_message' ) ) {
		return;
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$pid = function_exists( 'mankai_conv_portal_viewer_participant_id' ) ? mankai_conv_portal_viewer_participant_id( $id ) : 0;
	if ( ! $pid && $uid && function_exists( 'mankai_conv_portal_attach_client_user' ) ) {
		$contact_id = function_exists( 'mankai_conv_portal_contact_id_for_user' ) ? mankai_conv_portal_contact_id_for_user( $uid ) : 0;
		$pid        = mankai_conv_portal_attach_client_user( $id, $uid, $contact_id );
	}

	mankai_conv_post_message(
		$id,
		array(
			'kind'                  => 'message',
			'author_type'           => 'client',
			'author_user_id'        => $uid,
			'author_participant_id' => $pid,
			'ctx_auth'              => $uid ? 'session' : 'token',
			'body_text'             => $body,
		)
	);

	if ( function_exists( 'wp_safe_redirect' ) ) {
		wp_safe_redirect( mankai_conv_portal_messages_url() );
		exit;
	}
}

/**
 * Logged-in Messages page with a composer even when no thread row loaded.
 *
 * @return string
 */
function mankai_conv_portal_render_start_thread() {
	$ensured = mankai_conv_portal_ensure_client_conversation();
	if ( $ensured && function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $ensured );
		if ( is_array( $conversation ) ) {
			return mankai_conv_portal_render_thread( $conversation, false );
		}
	}

	$studio = function_exists( 'mankai_conv_portal_studio_name' ) ? mankai_conv_portal_studio_name() : '';
	$action = mankai_conv_portal_messages_url();
	$nonce  = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'mankai_conv_portal_start' ) : '';

	$is_pwa = mankai_portal_msg_is_pwa_surface();
	ob_start();
	?>
	<div class="cp-msg-page cp-msg-page--thread<?php echo $is_pwa ? ' cp-msg-page--pwa' : ''; ?>">
		<div class="cp-conv-thread cp-conv-surface">
			<?php
			if ( function_exists( 'mankai_conv_portal_thread_log_markup' ) ) {
				mankai_portal_print_ui_markup(
					mankai_conv_portal_thread_log_markup(
						array(
							'messages'        => array(),
							'conversation_id' => 0,
							'viewer_pid'      => 0,
							'studio'          => $studio,
							'last_read_seq'   => 0,
							'empty'           => __( 'No messages yet. Write below to start the conversation.', 'mankai-crm' ),
						)
					),
					mankai_conv_allowed_html()
				);
			}
			if ( function_exists( 'mankai_conv_portal_echo_composer' ) ) {
				mankai_conv_portal_echo_composer(
					array(
						'conversation_id' => 0,
						'action'          => $action,
						'disabled'        => false,
						'hint'            => $is_pwa ? '' : __( 'Every message is read personally.', 'mankai-crm' ),
					)
				);
			}
			?>
			<input type="hidden" name="mankai_conv_portal_start" value="1" form="cp-conv-reply" />
			<input type="hidden" name="cp_conv_portal_start_nonce" value="<?php echo esc_attr( $nonce ); ?>" form="cp-conv-reply" />
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Shortcode body for [mankai_messages].
 *
 * @return string
 */
function mankai_conv_portal_messages_shortcode() {
	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( 'messages' );
	}

	$is_pwa = mankai_portal_msg_is_pwa_surface();

	$logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	$cookies   = function_exists( 'mankai_conv_rest_cookie_conversation_ids' )
		? mankai_conv_rest_cookie_conversation_ids()
		: array();

	if ( ! $logged_in && ! $cookies ) {
		return '';
	}

	if ( function_exists( 'mankai_conv_portal_maybe_handle_reply_post' ) ) {
		mankai_conv_portal_maybe_handle_reply_post();
	}
	if ( $logged_in && function_exists( 'mankai_conv_portal_maybe_handle_start_post' ) ) {
		mankai_conv_portal_maybe_handle_start_post();
	}

	$ensured = 0;
	if ( $logged_in ) {
		$ensured = mankai_conv_portal_ensure_client_conversation();
	}

	$rows = mankai_conv_portal_authorized_conversations();
	if ( ! $rows && $ensured && function_exists( 'mankai_conv_get' ) ) {
		$conversation = mankai_conv_get( $ensured );
		if ( is_array( $conversation ) ) {
			if ( $is_pwa ) {
				$html = mankai_conv_portal_render_thread( $conversation, false );
			} else {
				$html = function_exists( 'mankai_conv_portal_render_messages_view' )
					? mankai_conv_portal_render_messages_view( array( $conversation ), $conversation )
					: mankai_conv_portal_render_thread( $conversation, false );
			}
			return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
		}
	}
	if ( ! $rows && $logged_in ) {
		$html = mankai_conv_portal_render_start_thread();
		return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
	}
	if ( ! $rows ) {
		$html = '<div class="cp-msg-page' . ( $is_pwa ? ' cp-msg-page--pwa' : '' ) . '"><div class="cp-msg-intro"><h2 class="cp-msg-title">'
			. esc_html__( 'Messages', 'mankai-crm' )
			. '</h2>';
		if ( function_exists( 'mankai_illust_markup' ) ) {
			$html .= mankai_illust_markup( 'no-messages', array( 'placement' => 'empty' ) );
		}
		$html .= '<p class="cp-msg-lead">'
			. esc_html__( 'You do not have any messages yet.', 'mankai-crm' )
			. '</p></div></div>';
		return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
	}

	$selected = mankai_conv_portal_selected_conversation_id( $rows );
	$want     = mankai_request_get_int( 'c' );
	if ( $want && ! $selected && function_exists( 'mankai_conv_portal_state_markup' ) ) {
		$html = mankai_conv_portal_state_markup( 'permission-denied' );
		return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
	}
	if ( ! $selected && $rows ) {
		$selected = absint( $rows[0]['id'] ?? 0 );
	}
	if ( $selected ) {
		$conversation = null;
		foreach ( $rows as $row ) {
			if ( absint( $row['id'] ?? 0 ) === $selected ) {
				$conversation = $row;
				break;
			}
		}
		if ( is_array( $conversation ) ) {
			if ( $is_pwa ) {
				$html = mankai_conv_portal_render_thread( $conversation, false );
				return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, $selected, 'messages' ) : $html;
			}
			$html = function_exists( 'mankai_conv_portal_render_messages_view' )
				? mankai_conv_portal_render_messages_view( $rows, $conversation )
				: mankai_conv_portal_render_thread( $conversation, count( $rows ) > 1 );
			return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
		}
	}

	$html = mankai_conv_portal_render_list( $rows );
	return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $html, 0, 'messages' ) : $html;
}
