<?php
/**
 * Sessions provider for the Workspace (navigator views, list rows, counts,
 * detail/edit render callables). Business logic stays in the existing session
 * feature files; this file only adapts it to the workspace contract.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider config for sessions.
 *
 * @return array
 */
function mankai_workspace_sessions_provider() {
	return array(
		'entity'                => 'session',
		'empty_illustration'    => 'no-upcoming-sessions',
		'route'                 => 'sessions',
		'cpt'                   => MANKAI_PORTAL_SESSION_CPT,
		'id_param'              => 'cp_session_id',
		'edit_param'            => 'cp_edit_session',
		'form_id'               => 'cp-ws-session-no-edit-form', // Sessions are edited in panels on their view: no form on the page has this id.
		'nonce_action'          => 'mankai_portal_session_meta_save',
		'nonce_field'           => 'cp_portal_session_meta_nonce',
		'date_meta'             => 'session_date',
		'status_meta'           => 'session_status',
		'terminal_statuses'     => function_exists( 'mankai_portal_session_status_slugs_not_upcoming' )
			? mankai_portal_session_status_slugs_not_upcoming()
			: array( 'cancelled', 'canceled', 'no_show', 'delivered', 'shoot_completed', 'completed', 'editing', 'culling', 'awaiting_gallery' ),
		'default_view'          => 'upcoming',
		'views'                 => array(
			'upcoming' => _x( 'Upcoming', 'sessions still ahead', 'mankai-crm' ),
			'nodate'   => __( 'No date', 'mankai-crm' ),
			'past'     => __( 'Past', 'mankai-crm' ),
			'all'      => __( 'All sessions', 'mankai-crm' ),
			'no_show'  => __( 'No-shows', 'mankai-crm' ),
		),
		'statuses'              => function_exists( 'mankai_get_session_status_options' ) ? mankai_get_session_status_options() : array(),
		'attention'             => array(
			'needs_contract'          => __( 'Needs contract', 'mankai-crm' ),
			'needs_payment'           => __( 'Awaiting payment', 'mankai-crm' ),
			'needs_questionnaire'     => __( 'Questionnaire pending', 'mankai-crm' ),
			'overdue'                 => __( 'Overdue', 'mankai-crm' ),
			'needs_gallery_delivery'  => __( 'Needs gallery delivery', 'mankai-crm' ),
			'pending_action_requests' => __( 'Waiting on client', 'mankai-crm' ),
		),
		'labels'                => array(
			'nav_aria'           => __( 'Session views', 'mankai-crm' ),
			'list_aria'          => __( 'Sessions list', 'mankai-crm' ),
			'main_aria'          => __( 'Selected session', 'mankai-crm' ),
			'new'                => __( '+ New session', 'mankai-crm' ),
			'search_placeholder' => __( 'Search sessions…', 'mankai-crm' ),
			/* translators: %s: session title. */
			'editing'            => __( 'Editing: %s', 'mankai-crm' ),
			'edit_this'          => __( 'Edit this session', 'mankai-crm' ),
			'back_to_list'       => __( 'Back to sessions list', 'mankai-crm' ),
			'empty_title'        => __( 'Select a session', 'mankai-crm' ),
			'empty_text'         => __( 'Pick a session from the list to see its schedule, payments, paperwork, and activity in one place.', 'mankai-crm' ),
			'empty_first_title'  => __( 'Schedule your first session', 'mankai-crm' ),
			'empty_first_text'   => __( 'Sessions keep shoots, clients, contracts, and payments in one place. Create your first session to get started.', 'mankai-crm' ),
			'empty_first_cta'    => __( '+ Create your first session', 'mankai-crm' ),
			/* translators: %d: number of sessions that need attention. */
			'attn_summary'       => __( '%d sessions need attention right now.', 'mankai-crm' ),
			'list_empty_title'   => __( 'Nothing here', 'mankai-crm' ),
			'list_empty_text'    => __( 'No sessions match this view. Try another view or clear the filters.', 'mankai-crm' ),
			'gone'               => __( 'This session is no longer available. It may have been deleted.', 'mankai-crm' ),
			'saved'              => __( 'Session saved.', 'mankai-crm' ),
		),
		'panel_titles'          => array(
			'update'          => __( 'Update session', 'mankai-crm' ),
			'payment'         => __( 'Record payment', 'mankai-crm' ),
			'documents'       => __( 'Documents', 'mankai-crm' ),
			'notes'           => __( 'Internal notes', 'mankai-crm' ),
			'deliver_gallery' => __( 'Deliver final gallery', 'mankai-crm' ),
			'expense'         => __( 'Add expense', 'mankai-crm' ),
			'questionnaire'   => __( 'Questionnaire', 'mankai-crm' ),
			'appointment'     => __( 'Schedule an appointment', 'mankai-crm' ),
			'basics'          => __( 'Session basics', 'mankai-crm' ),
			'reschedule'      => __( 'Reschedule session', 'mankai-crm' ),
			'value'           => __( 'Edit value', 'mankai-crm' ),
			'addons'          => __( 'Add-ons', 'mankai-crm' ),
			'document'        => __( 'Document', 'mankai-crm' ),
			'details'         => __( 'Session details', 'mankai-crm' ),
			'package'         => __( 'Edit session details', 'mankai-crm' ),
			'activity'        => __( 'Activity', 'mankai-crm' ),
		),
		'new_url'               => 'mankai_workspace_sessions_new_url',
		'attention_query'       => 'mankai_workspace_sessions_attention_query',
		'attention_post_filter' => 'mankai_workspace_sessions_attention_post_filter',
		'render_row'            => 'mankai_workspace_sessions_render_row',
		'counts'                => 'mankai_workspace_sessions_counts',
		'render_detail'         => 'mankai_portal_admin_render_session_view_screen',
		'header_meta'           => 'mankai_workspace_sessions_header_meta',
		'toolbar_actions'       => 'mankai_workspace_sessions_toolbar_actions',
		'action_sheet_args'     => 'mankai_workspace_sessions_action_sheet_args',
		'action_sheet_render'   => 'mankai_portal_admin_render_session_shell_mobile_action_sheet',
		'next_up'               => 'mankai_workspace_sessions_next_up',
		'default_record'        => 'mankai_workspace_sessions_default_record',
	);
}

/**
 * New-session URL (photographer mode uses the quick-session hub).
 *
 * @return string
 */
function mankai_workspace_sessions_new_url() {
	$args = function_exists( 'mankai_portal_quick_create_module_deep_link_args' )
		? mankai_portal_quick_create_module_deep_link_args( 'session' )
		: array( 'cp_quick_session' => '1' );
	if ( empty( $args ) ) {
		$args = array( 'cp_add_session' => '1' );
	}
	return mankai_workspace_url( mankai_workspace_sessions_provider_min(), $args );
}

/**
 * Minimal provider slice for URL building (avoids recursion into the full config).
 *
 * @return array
 */
function mankai_workspace_sessions_provider_min() {
	return array(
		'entity' => 'session',
		'route'  => 'sessions',
	);
}

/**
 * Returns meta_query fragments for one attention key, matching the classic sessions list filters.
 *
 * The meaning of each key is the same as in mankai_sessions_get_list_data().
 *
 * @param string $key Attention key.
 * @return array<int,array> Meta query clauses for the key, or an empty array for an unknown key.
 */
function mankai_workspace_sessions_attention_query( $key ) {
	$not_terminal = array(
		'key'     => 'mankai_session_status',
		'value'   => function_exists( 'mankai_portal_session_status_slugs_not_upcoming' )
			? mankai_portal_session_status_slugs_not_upcoming()
			: array( 'cancelled', 'canceled', 'no_show', 'delivered', 'completed', 'shoot_completed' ),
		'compare' => 'NOT IN',
	);
	switch ( $key ) {
		case 'needs_contract':
			return array(
				$not_terminal,
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_contract_signed',
						'value'   => '0',
						'compare' => '=',
					),
					array(
						'key'     => 'mankai_contract_signed',
						'compare' => 'NOT EXISTS',
					),
				),
			);
		case 'needs_payment':
			return array(
				$not_terminal,
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_retainer_paid',
						'value'   => '0',
						'compare' => '=',
					),
					array(
						'key'     => 'mankai_retainer_paid',
						'compare' => 'NOT EXISTS',
					),
				),
				array(
					'key'     => 'mankai_retainer_amount',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		case 'needs_questionnaire':
			return array(
				$not_terminal,
				array(
					'key'     => '_mankai_questionnaire_form_id',
					'compare' => 'EXISTS',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_questionnaire_completed',
						'value'   => '0',
						'compare' => '=',
					),
					array(
						'key'     => 'mankai_questionnaire_completed',
						'compare' => 'NOT EXISTS',
					),
				),
			);
		case 'overdue':
			return array(
				array(
					'key'     => '_mankai_fin_due',
					'value'   => '0',
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		case 'needs_gallery_delivery':
			return array(
				array(
					'key'     => 'mankai_session_status',
					'value'   => function_exists( 'mankai_portal_session_status_query_values' )
						? mankai_portal_session_status_query_values( 'shoot_completed' )
						: array( 'shoot_completed', 'completed', 'editing', 'culling', 'awaiting_gallery' ),
					'compare' => 'IN',
				),
			);
		case 'pending_action_requests':
			return array( $not_terminal );
	}
	return array();
}

/**
 * PHP-side refinement for attention keys the SQL layer over-matches.
 *
 * @param string $key Attention key.
 * @param int    $pid Session ID.
 * @return bool Keep row?
 */
function mankai_workspace_sessions_attention_post_filter( $key, $pid ) {
	if ( 'needs_gallery_delivery' === $key ) {
		$gid = (int) get_post_meta( $pid, 'mankai_gallery_id', true );
		if ( ! $gid ) {
			return false;
		}
		if ( 'delivered' === (string) get_post_meta( $gid, 'mankai_gallery_status', true ) ) {
			return false;
		}
		return ! ( function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
			&& mankai_portal_gallery_requires_selection_submit_before_deliver( $gid ) );
	}
	if ( 'pending_action_requests' === $key && function_exists( 'mankai_portal_post_has_open_custom_card' ) ) {
		return mankai_portal_post_has_open_custom_card( $pid );
	}
	if ( 'needs_contract' === $key && function_exists( 'mankai_portal_session_is_contract_required' ) ) {
		return mankai_portal_session_is_contract_required( $pid );
	}
	if ( 'overdue' === $key ) {
		return function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $pid );
	}
	return true;
}

/**
 * What one session list row shows: its words, its type's colour and its address (the PHP row and the browser-drawn
 * list both read this).
 *
 * @param int   $sid   Session ID.
 * @param array $state Workspace state (for selection + list-context links).
 * @return array{id:int,url:string,title:string,client:string,time:string,dot:string,date:string,selected:bool}
 */
function mankai_workspace_sessions_row_parts( $sid, array $state ) {
	$sid   = absint( $sid );
	$title = get_the_title( $sid );
	$title = '' !== $title ? $title : __( '(untitled session)', 'mankai-crm' );

	$client_id = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
	$client    = $client_id ? get_user_by( 'id', $client_id ) : null;
	$client_nm = $client ? (string) $client->display_name : __( 'Unassigned', 'mankai-crm' );

	$time_raw = (string) get_post_meta( $sid, 'mankai_session_time', true );
	$dur      = absint( get_post_meta( $sid, 'mankai_session_duration', true ) );
	$time_lbl = function_exists( 'mankai_portal_format_session_time_range' ) ? (string) mankai_portal_format_session_time_range( $time_raw, $dur ) : '';

	// Session type color dot. The type stores a palette key ("amber"), not a CSS colour: use its hex.
	$type_key = sanitize_key( (string) get_post_meta( $sid, 'mankai_session_type', true ) );
	$type_hex = ( $type_key && function_exists( 'mankai_portal_session_type_picked_color_hex' ) ) ? (string) mankai_portal_session_type_picked_color_hex( $type_key ) : '';

	$args                  = mankai_workspace_state_query_args( mankai_workspace_sessions_provider_min_state(), $state );
	$args['cp_session_id'] = $sid;

	return array(
		'id'       => $sid,
		'url'      => (string) mankai_workspace_url( mankai_workspace_sessions_provider_min(), $args ),
		'title'    => (string) $title,
		'client'   => $client_nm,
		'time'     => $time_lbl,
		'dot'      => $type_hex,
		'date'     => (string) get_post_meta( $sid, 'mankai_session_date', true ),
		'selected' => ( (int) $state['id'] === $sid ),
	);
}

/**
 * One session list row (date + title + client/time — detail pane carries status/money).
 *
 * @param int   $sid   Session ID.
 * @param array $state Workspace state (for selection + list-context links).
 * @return string
 */
function mankai_workspace_sessions_render_row( $sid, array $state ) {
	$row      = mankai_workspace_sessions_row_parts( $sid, $state );
	$dot      = '' !== $row['dot'] ? '<span class="cp-ws-row__dot" style="background:' . esc_attr( $row['dot'] ) . '" aria-hidden="true"></span>' : '';
	$selected = $row['selected'];
	$time_lbl = $row['time'];

	$html  = '<a class="cp-ws-row' . ( $selected ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $row['url'] ) . '" data-ws-row="' . esc_attr( (string) $row['id'] ) . '"' . ( $selected ? ' aria-current="true"' : '' ) . '>';
	$html .= mankai_workspace_render_row_date_col( $row['date'] );
	$html .= '<span class="cp-ws-row__body">';
	$html .= '<span class="cp-ws-row__title">' . esc_html( $row['title'] ) . '</span>';
	$html .= '<span class="cp-ws-row__sub">' . $dot . '<span class="cp-ws-row__client">' . esc_html( $row['client'] ) . '</span>' . ( $time_lbl ? '<span class="cp-ws-row__time">' . esc_html( $time_lbl ) . '</span>' : '' ) . '</span>';
	$html .= '</span>';
	$html .= '</a>';

	return $html;
}

/**
 * Provider slice used by row rendering for state→URL args.
 *
 * @return array
 */
function mankai_workspace_sessions_provider_min_state() {
	return array( 'default_view' => 'upcoming' );
}

/**
 * Navigator counts: batched ids walk, meta primed per batch.
 *
 * @return array{views:array,statuses:array,attention:array}
 */
function mankai_workspace_sessions_counts() {
	$views              = array(
		'upcoming' => 0,
		'nodate'   => 0,
		'past'     => 0,
		'all'      => 0,
		'no_show'  => 0,
	);
	$statuses           = array();
	$attention          = array(
		'needs_contract'          => 0,
		'needs_payment'           => 0,
		'needs_questionnaire'     => 0,
		'overdue'                 => 0,
		'needs_gallery_delivery'  => 0,
		'pending_action_requests' => 0,
	);
	$attention_distinct = 0;
	$open_card_posts    = function_exists( 'mankai_portal_post_ids_with_open_custom_cards' )
		? array_fill_keys( mankai_portal_post_ids_with_open_custom_cards(), true )
		: array();

	$today = current_time( 'Y-m-d' );

	// B5-15: this was one get_posts() capped at 2000 ids. Past that the
	// navigator's status and attention tallies simply stopped accumulating and
	// rendered a bare integer that looked exact — the views group next to them
	// at least abbreviates to "200+". Page instead of capping so every group is
	// the real figure. mankai_workspace_get_counts() caches the result for 60s, so
	// the full walk runs at most once a minute. Same shape as
	// mankai_admin_portal_client_list_metrics_walk_posts(): ID ASC, no_found_rows,
	// stopping on both an empty page and a short page.
	$batch  = 400;
	$offset = 0;

	while ( true ) {
		$ids = get_posts(
			array(
				'post_type'      => MANKAI_PORTAL_SESSION_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => $batch,
				'offset'         => $offset,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		if ( empty( $ids ) ) {
			break;
		}

		update_meta_cache( 'post', $ids );

		foreach ( $ids as $sid ) {
			++$views['all'];

			$status = function_exists( 'mankai_portal_session_status_display_slug' )
				? mankai_portal_session_status_display_slug( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked' ) )
				: sanitize_key( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked' ) );
			if ( 'no_show' === $status ) {
				++$views['no_show'];
			}
			if ( ! isset( $statuses[ $status ] ) ) {
				$statuses[ $status ] = 0;
			}
			++$statuses[ $status ];

			$date = (string) get_post_meta( $sid, 'mankai_session_date', true );
			if ( '' === $date ) {
				++$views['nodate'];
			} else {
				$d = gmdate( 'Y-m-d', (int) strtotime( $date ) );
				if ( $d < $today ) {
					++$views['past'];
				} elseif ( function_exists( 'mankai_portal_session_status_is_not_upcoming' )
					? ! mankai_portal_session_status_is_not_upcoming( $status )
					: ! in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
					++$views['upcoming'];
				}
			}

			// Attention (classic count-loop semantics: active sessions with a client).
			$sid_flagged = false;
			$client_id   = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
			$terminal    = function_exists( 'mankai_portal_session_status_is_not_upcoming' )
				? mankai_portal_session_status_is_not_upcoming( $status )
				: in_array( $status, array( 'cancelled', 'canceled', 'no_show', 'delivered', 'completed', 'shoot_completed' ), true );
			if ( $client_id > 0 && function_exists( 'mankai_portal_is_overdue' ) && mankai_portal_is_overdue( $sid ) ) {
				++$attention['overdue'];
				$sid_flagged = true;
			}
			if ( $client_id > 0 && ! $terminal ) {
				$signed = get_post_meta( $sid, 'mankai_contract_signed', true );
				if ( ( empty( $signed ) || '0' === (string) $signed )
					&& ( ! function_exists( 'mankai_portal_session_is_contract_required' ) || mankai_portal_session_is_contract_required( $sid ) ) ) {
					++$attention['needs_contract'];
					$sid_flagged = true;
				}
				$ret_amt = (float) get_post_meta( $sid, 'mankai_retainer_amount', true );
				if ( $ret_amt > 0 ) {
					$ret_paid = get_post_meta( $sid, 'mankai_retainer_paid', true );
					if ( empty( $ret_paid ) || '0' === (string) $ret_paid ) {
						++$attention['needs_payment'];
						$sid_flagged = true;
					}
				}
				$q_form = get_post_meta( $sid, '_mankai_questionnaire_form_id', true );
				if ( $q_form ) {
					$q_done = get_post_meta( $sid, 'mankai_questionnaire_completed', true );
					if ( empty( $q_done ) || '0' === (string) $q_done ) {
						++$attention['needs_questionnaire'];
						$sid_flagged = true;
					}
				}
				if ( isset( $open_card_posts[ (int) $sid ] ) ) {
					++$attention['pending_action_requests'];
					$sid_flagged = true;
				}
			}
			if ( 'shoot_completed' === $status && $client_id > 0 ) {
				$gid = (int) get_post_meta( $sid, 'mankai_gallery_id', true );
				if ( $gid && 'delivered' !== (string) get_post_meta( $gid, 'mankai_gallery_status', true )
					&& ! ( function_exists( 'mankai_portal_gallery_requires_selection_submit_before_deliver' )
						&& mankai_portal_gallery_requires_selection_submit_before_deliver( $gid ) ) ) {
					++$attention['needs_gallery_delivery'];
					$sid_flagged = true;
				}
			}
			if ( $sid_flagged ) {
				++$attention_distinct;
			}
		}

		if ( count( $ids ) < $batch ) {
			break;
		}
		$offset += $batch;
	}

	return compact( 'views', 'statuses', 'attention', 'attention_distinct' );
}

/**
 * Pane-header meta for a session.
 *
 * @param int $sid Session ID.
 * @return array{title:string,status:string,status_label:string}
 */
function mankai_workspace_sessions_header_meta( $sid ) {
	$status = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked' ) )
		: sanitize_key( (string) ( get_post_meta( $sid, 'mankai_session_status', true ) ? get_post_meta( $sid, 'mankai_session_status', true ) : 'booked' ) );
	return array(
		'title'        => get_the_title( $sid ),
		'status'       => $status,
		'status_label' => function_exists( 'mankai_get_session_status_label' ) ? mankai_get_session_status_label( $status ) : $status,
	);
}

/**
 * Actions-menu entries for the session pane toolbar (command-bar parity).
 *
 * @param int $sid Session ID.
 * @return array<int,array>
 */
function mankai_workspace_sessions_toolbar_actions( $sid ) {
	$sid  = absint( $sid );
	$prov = mankai_workspace_sessions_provider_min();
	$out  = array();

	$out[] = array(
		'panel' => 'payment',
		'label' => __( 'Record payment', 'mankai-crm' ),
	);
	$out[] = array(
		'panel' => 'documents',
		'label' => __( 'Documents', 'mankai-crm' ),
	);
	$out[] = array(
		'panel' => 'notes',
		'label' => __( 'Internal notes', 'mankai-crm' ),
	);

	$q_ref = get_post_meta( $sid, '_mankai_questionnaire_form_id', true );
	$out[] = array(
		'panel'       => 'questionnaire',
		'label'       => ( '' !== (string) $q_ref && '0' !== (string) $q_ref ) ? __( 'Questionnaire', 'mankai-crm' ) : __( 'Attach questionnaire', 'mankai-crm' ),
		'panel_title' => ( '' !== (string) $q_ref && '0' !== (string) $q_ref ) ? __( 'Questionnaire', 'mankai-crm' ) : __( 'Attach questionnaire', 'mankai-crm' ),
	);

	$client_id = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
	$client    = $client_id ? get_user_by( 'id', $client_id ) : null;
	if ( $client_id > 0 || ( $client && is_email( $client->user_email ) ) ) {
		$client_email = ( $client && is_email( $client->user_email ) ) ? (string) $client->user_email : '';
		$inbox_url    = '';
		if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$inbox_url = mankai_crm_ux_get_inbox_conversation_url( $client_email, $client_id );
		} elseif ( $client_email ) {
			$comm_base = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
				? mankai_admin_portal_url( 'communications' )
				: admin_url( 'admin.php?page=mankai-crm-menu-communications' );
			$inbox_url = add_query_arg( 'csearch', $client_email, $comm_base );
		}
		if ( $inbox_url ) {
			$out[] = array(
				'url'   => $inbox_url,
				'label' => __( 'Email client', 'mankai-crm' ),
			);
		}
	}

	if ( function_exists( 'mankai_portal_wf_get_custom' ) && count( mankai_portal_wf_get_custom() ) > 0 ) {
		$out[] = array(
			'wf'    => true,
			'label' => __( 'Run custom workflow', 'mankai-crm' ),
		);
	}

	$gallery_id = (int) get_post_meta( $sid, 'mankai_gallery_id', true );
	if ( $gallery_id ) {
		$out[] = array(
			'url'   => mankai_workspace_url(
				array(
					'entity' => 'gallery',
					'route'  => 'galleries',
				),
				array( 'cp_edit_gallery' => $gallery_id )
			),
			'label' => __( 'Open gallery', 'mankai-crm' ),
		);
	}
	if ( $client_id > 0 && function_exists( 'mankai_portal_client_profile_url' ) ) {
		$out[] = array(
			'url'   => mankai_portal_client_profile_url( $client_id ),
			'label' => __( 'Open client', 'mankai-crm' ),
		);
	}

	// Audit B2-18: "View invoice" rendered for every session because callers only
	// tested for a non-empty URL; a session with no invoice account landed on
	// "Invoice account not found". Gate on the invoices route's own validator.
	$invoice_account_ok = function_exists( 'mankai_workspace_invoices_validate_record' )
		? (bool) mankai_workspace_invoices_validate_record( $sid )
		: ( 'publish' === get_post_status( $sid ) );
	if ( $invoice_account_ok && function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ) {
		$invoice_url = (string) mankai_portal_get_admin_invoice_account_detail_url( $sid );
		if ( '' !== $invoice_url ) {
			$out[] = array(
				'url'   => $invoice_url,
				'label' => __( 'View invoice', 'mankai-crm' ),
			);
		}
	}

	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ) {
		$out[] = array(
			'url'   => mankai_portal_get_admin_expenses_page_url(
				array(
					'cp_ex_edit'    => '0',
					'cp_ex_account' => (string) $sid,
				)
			),
			'label' => __( 'Add expense', 'mankai-crm' ),
		);
	}

	$out[] = array(
		'url'    => mankai_portal_session_delete_link( mankai_workspace_url( $prov, array( 'cp_delete_session' => $sid ) ), $sid ),
		'label'  => __( 'Delete session', 'mankai-crm' ),
		'danger' => true,
	);

	return $out;
}

/**
 * Action-sheet context for the workspace detail pane (mirrors session view shell).
 *
 * @param int $sid Session ID.
 * @return array<string, mixed>
 */
function mankai_workspace_sessions_action_sheet_args( $sid ) {
	$sid  = absint( $sid );
	$prov = mankai_workspace_sessions_provider_min();

	$client_id = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
	$client    = $client_id ? get_user_by( 'id', $client_id ) : null;

	$email_client_panel_url = '';
	$email_client_action    = '';
	if ( $client_id > 0 || ( $client && is_email( $client->user_email ) ) ) {
		$client_email = ( $client && is_email( $client->user_email ) ) ? (string) $client->user_email : '';
		// Actions pane: open the client's Inbox conversation (not mailto).
		if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$email_client_action = mankai_crm_ux_get_inbox_conversation_url( $client_email, $client_id );
		} elseif ( $client_email ) {
			$comm_base           = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
				? mankai_admin_portal_url( 'communications' )
				: admin_url( 'admin.php?page=mankai-crm-menu-communications' );
			$email_client_action = add_query_arg( 'csearch', $client_email, $comm_base );
		}
	}

	$gallery_id     = absint( get_post_meta( $sid, 'mankai_gallery_id', true ) );
	$gallery_status = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ) : '';
	$gallery_mode   = $gallery_id ? ( (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true ) ? (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true ) : 'standard' ) : '';
	$gallery_url    = '';
	if ( $gallery_id ) {
		$gallery_url = mankai_workspace_url(
			array(
				'entity' => 'gallery',
				'route'  => 'galleries',
			),
			array( 'cp_edit_gallery' => $gallery_id )
		);
	}

	$current_status = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) get_post_meta( $sid, 'mankai_session_status', true ) )
		: sanitize_key( (string) get_post_meta( $sid, 'mankai_session_status', true ) );
	if ( '' === $current_status ) {
		$current_status = 'booked';
	}

	$sv_q_form_ref   = get_post_meta( $sid, '_mankai_questionnaire_form_id', true );
	$sv_show_q_panel = true;

	$open_client_url = '';
	if ( $client_id > 0 && function_exists( 'mankai_portal_client_profile_url' ) ) {
		$open_client_url = mankai_portal_client_profile_url( $client_id );
	}

	$expense_add_url = '';
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ) {
		$expense_add_url = mankai_portal_get_admin_expenses_page_url(
			array(
				'cp_ex_edit'    => '0',
				'cp_ex_account' => (string) $sid,
			)
		);
	}

	$invoice_url = '';
	// Audit B2-18: only offer the invoice account when one actually exists.
	$invoice_account_ok = function_exists( 'mankai_workspace_invoices_validate_record' )
		? (bool) mankai_workspace_invoices_validate_record( $sid )
		: ( 'publish' === get_post_status( $sid ) );
	if ( $invoice_account_ok && function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ) {
		$invoice_url = (string) mankai_portal_get_admin_invoice_account_detail_url( $sid );
	}

	$source_quote_view_url = '';
	$source_quote_id       = absint( get_post_meta( $sid, '_mankai_source_quote_id', true ) );
	if ( $source_quote_id && function_exists( 'mankai_quote_portal_view_url' ) ) {
		$source_quote_view_url = mankai_quote_portal_view_url( $source_quote_id );
	}

	return array(
		'session_id'                   => $sid,
		'post_update_url'              => esc_url( mankai_workspace_url( $prov, array( 'cp_session_post_update' => $sid ) ) ),
		'payment_url'                  => mankai_portal_session_payment_panel_url( $sid ),
		'doc_manage_url'               => mankai_workspace_url( $prov, array( 'cp_doc_manage' => $sid ) ),
		'expense_add_url'              => $expense_add_url,
		'show_quick_upload_files'      => function_exists( 'mankai_portal_session_show_quick_upload_files' ) && mankai_portal_session_show_quick_upload_files(),
		'email_client_panel_url'       => $email_client_panel_url,
		'email_client_action'          => $email_client_action,
		'wf_list'                      => function_exists( 'mankai_portal_wf_get_custom' ) ? mankai_portal_wf_get_custom() : array(),
		'edit_url'                     => mankai_workspace_url( $prov, array( 'cp_edit_session' => $sid ) ),
		'gallery_url'                  => $gallery_url,
		'gallery_id'                   => $gallery_id,
		'gallery_status'               => $gallery_status,
		'gallery_mode'                 => $gallery_mode,
		'delete_url'                   => mankai_portal_session_delete_link( mankai_workspace_url( $prov, array( 'cp_delete_session' => $sid ) ), $sid ),
		'is_session_terminal'          => in_array( $current_status, array( 'delivered', 'cancelled', 'canceled', 'no_show' ), true ),
		'invoice_url'                  => $invoice_url,
		'open_client_url'              => $open_client_url,
		'sv_show_q_panel'              => $sv_show_q_panel,
		'sv_questionnaire_panel_title' => ( '' !== (string) $sv_q_form_ref && '0' !== (string) $sv_q_form_ref )
			? __( 'Questionnaire', 'mankai-crm' )
			: __( 'Attach questionnaire', 'mankai-crm' ),
		'source_quote_view_url'        => $source_quote_view_url,
	);
}

/**
 * Default session to open on workspace landing (next upcoming, else most recent).
 *
 * @return int Session ID or 0.
 */
function mankai_workspace_sessions_default_record() {
	$next = mankai_workspace_sessions_next_up();
	if ( $next && ! empty( $next['id'] ) ) {
		return (int) $next['id'];
	}

	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_session_date',
			'orderby'        => 'meta_value',
			'order'          => 'DESC',
		)
	);
	if ( ! empty( $ids ) ) {
		return (int) $ids[0];
	}

	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	return ! empty( $ids ) ? (int) $ids[0] : 0;
}

/**
 * Next upcoming session for the empty-state shortcut.
 *
 * @return array{id:int,label:string,when:string}|null
 */
function mankai_workspace_sessions_next_up() {
	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'mankai_session_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_date',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_session_status',
						'value'   => array( 'cancelled', 'canceled', 'no_show' ),
						'compare' => 'NOT IN',
					),
					array(
						'key'     => 'mankai_session_status',
						'compare' => 'NOT EXISTS',
					),
				),
			),
		)
	);
	if ( empty( $ids ) ) {
		return null;
	}
	$sid  = (int) $ids[0];
	$date = (string) get_post_meta( $sid, 'mankai_session_date', true );
	$time = (string) get_post_meta( $sid, 'mankai_session_time', true );
	$when = $date ? mankai_portal_client_date_wall( 'weekday_name_short', (int) strtotime( $date ) ) : '';
	if ( $time ) {
		$when .= ' · ' . mankai_portal_client_date_wall( 'time', (int) strtotime( $date . ' ' . $time ) );
	}
	return array(
		'id'    => $sid,
		'label' => get_the_title( $sid ),
		'when'  => $when,
	);
}
