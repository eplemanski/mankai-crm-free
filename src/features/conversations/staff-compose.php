<?php
/**
 * Staff "New message": pick a contact, write the first line, land in the
 * thread.
 *
 * Reuses mankai_conv_get_or_create_for_contact() so starting a message to a
 * client with an existing conversation opens that conversation instead of
 * forking a second one.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

/**
 * Search contacts for the compose picker.
 *
 * Email is included only for staff who may already see participant emails
 * elsewhere in the workspace (list_users).
 *
 * @param string $search Raw query text.
 * @param int    $limit  Max rows.
 * @return array<int, array{id:int, name:string, email:string, conversation_id:int}>
 */
function mankai_conv_staff_contact_search( $search, $limit = 8 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_staff_can_query' ) || ! mankai_conv_staff_can_query() ) {
		return array();
	}
	if ( ! function_exists( 'mankai_contacts_table' ) || ! function_exists( 'mankai_contact_schema_ready' ) || ! mankai_contact_schema_ready() ) {
		return array();
	}
	$search = sanitize_text_field( (string) $search );
	if ( '' === trim( $search ) ) {
		return array();
	}
	$limit = max( 1, min( 20, absint( $limit ) ) );

	$contacts = mankai_contacts_table();
	$convs    = function_exists( 'mankai_conv_table' ) ? mankai_conv_table() : '';
	$like     = '%' . ( ( $wpdb && method_exists( $wpdb, 'esc_like' ) ) ? $wpdb->esc_like( $search ) : addcslashes( $search, '_%\\' ) ) . '%';

	$conv_select = $convs
		? "( SELECT c.id FROM {$convs} c
			WHERE c.contact_id = ct.id AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			ORDER BY CASE c.status WHEN 'open' THEN 0 WHEN 'closed' THEN 1 ELSE 2 END, c.id ASC
			LIMIT 1 ) AS conversation_id"
		: '0 AS conversation_id';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $conv_select is one of the two fixed fragments chosen above.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ct.id, ct.display_name, ct.primary_email, ct.wp_user_id, ct.lead_id, {$conv_select}
			 FROM %i ct
			 WHERE ( ct.display_name LIKE %s OR ct.primary_email LIKE %s )
			 ORDER BY ct.display_name ASC, ct.id ASC
			 LIMIT %d",
			array( $contacts, $like, $like, $limit )
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return mankai_conv_staff_contact_rows( (array) $rows );
}

/**
 * Contacts shaped for the compose picker and the Who do you want to message? dialog: who they are, where
 * things stand, and the thread they already have (its id and address), if any.
 *
 * @param array<int, mixed> $rows Contact rows: id, display_name, primary_email, wp_user_id, lead_id, conversation_id.
 * @return array<int, array{id:int, name:string, email:string, conversation_id:int, url:string, kind:string, kind_label:string, status:string, status_tone:string, avatar_url:string}>
 */
function mankai_conv_staff_contact_rows( array $rows ) {
	$show_email = function_exists( 'mankai_conv_staff_can_see_participant_email' ) && mankai_conv_staff_can_see_participant_email();
	$out        = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$who             = mankai_conv_staff_contact_identity( absint( $row['wp_user_id'] ?? 0 ), absint( $row['lead_id'] ?? 0 ) );
		$conversation_id = absint( $row['conversation_id'] ?? 0 );
		$out[]           = array(
			'id'              => absint( $row['id'] ?? 0 ),
			'name'            => sanitize_text_field( (string) ( $row['display_name'] ?? '' ) ),
			'email'           => $show_email ? sanitize_email( (string) ( $row['primary_email'] ?? '' ) ) : '',
			'conversation_id' => $conversation_id,
			'url'             => ( $conversation_id && function_exists( 'mankai_conv_staff_thread_url' ) ) ? (string) mankai_conv_staff_thread_url( $conversation_id ) : '',
			'kind'            => $who['kind'],
			'kind_label'      => $who['kind_label'],
			'status'          => $who['status'],
			'status_tone'     => $who['status_tone'],
			'avatar_url'      => $who['avatar_url'],
		);
	}
	return $out;
}

/**
 * Who to offer before anything is typed: the people with the most recent conversations first, then others
 * by name, so the list is never empty on a studio that has clients.
 *
 * @param int $limit Max rows.
 * @return array<int, array{id:int, name:string, email:string, conversation_id:int, url:string, kind:string, kind_label:string, status:string, status_tone:string, avatar_url:string}>
 */
function mankai_conv_staff_contact_recent( $limit = 8 ) {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_staff_can_query' ) || ! mankai_conv_staff_can_query() ) {
		return array();
	}
	if ( ! function_exists( 'mankai_contacts_table' ) || ! function_exists( 'mankai_contact_schema_ready' ) || ! mankai_contact_schema_ready() || ! function_exists( 'mankai_conv_table' ) ) {
		return array();
	}
	$limit    = max( 1, min( 20, absint( $limit ) ) );
	$contacts = mankai_contacts_table();
	$convs    = mankai_conv_table();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$recent = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ct.id, ct.display_name, ct.primary_email, ct.wp_user_id, ct.lead_id,
				( SELECT c2.id FROM %i c2
					WHERE c2.contact_id = ct.id AND c2.merged_into_conversation_id = 0 AND c2.deleted_at IS NULL
					ORDER BY CASE c2.status WHEN 'open' THEN 0 WHEN 'closed' THEN 1 ELSE 2 END, c2.id ASC
					LIMIT 1 ) AS conversation_id,
				MAX( c.last_message_at ) AS last_at
			 FROM %i ct
			 INNER JOIN %i c ON c.contact_id = ct.id AND c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL
			 GROUP BY ct.id
			 ORDER BY last_at DESC, ct.id DESC
			 LIMIT %d",
			array( $convs, $contacts, $convs, $limit )
		),
		ARRAY_A
	);
	$rows   = is_array( $recent ) ? $recent : array();
	if ( count( $rows ) < $limit ) {
		$have   = array_map( 'absint', array_column( $rows, 'id' ) );
		$others = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ct.id, ct.display_name, ct.primary_email, ct.wp_user_id, ct.lead_id, 0 AS conversation_id
				 FROM %i ct
				 WHERE ct.display_name <> %s
				 ORDER BY ct.display_name ASC, ct.id ASC
				 LIMIT %d',
				array( $contacts, '', $limit + count( $have ) )
			),
			ARRAY_A
		);
		foreach ( (array) $others as $other ) {
			if ( count( $rows ) >= $limit ) {
				break;
			}
			if ( is_array( $other ) && ! in_array( absint( $other['id'] ?? 0 ), $have, true ) ) {
				$rows[] = $other;
			}
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return mankai_conv_staff_contact_rows( $rows );
}

/**
 * Who a contact is and where things stand, for the New message picker.
 *
 * Status is the same one-line story the Clients list shows ("Payment overdue",
 * "Session Sep 20 coming up", "New lead · No account yet"), so the picker and
 * the client list never disagree.
 *
 * @param int $wp_user_id Linked WordPress user (a client), or 0.
 * @param int $lead_id    Linked lead post, or 0.
 * @return array{kind:string,kind_label:string,status:string,status_tone:string,avatar_url:string}
 */
function mankai_conv_staff_contact_identity( $wp_user_id, $lead_id ) {
	$wp_user_id = absint( $wp_user_id );
	$lead_id    = absint( $lead_id );

	$out = array(
		'kind'        => 'contact',
		'kind_label'  => __( 'Contact', 'mankai-crm' ),
		'status'      => '',
		'status_tone' => 'muted',
		'avatar_url'  => ( $wp_user_id && function_exists( 'mankai_ui_person_photo_url' ) ) ? (string) mankai_ui_person_photo_url( $wp_user_id ) : '',
	);
	if ( $wp_user_id ) {
		$out['kind']       = 'client';
		$out['kind_label'] = __( 'Client', 'mankai-crm' );
	} elseif ( $lead_id ) {
		$out['kind']       = 'lead';
		$out['kind_label'] = __( 'Lead', 'mankai-crm' );
	}

	// The Clients workspace story is the richest status there is; load it when
	// this request (REST) did not already.
	if ( ! function_exists( 'mankai_workspace_clients_row_story' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/workspace-data.php' );
	}
	$row_id = $wp_user_id ? $wp_user_id : ( $lead_id ? -$lead_id : 0 );
	if ( $row_id && function_exists( 'mankai_workspace_clients_snapshot_record' ) && function_exists( 'mankai_workspace_clients_row_story' ) ) {
		$rec = mankai_workspace_clients_snapshot_record( $row_id );
		if ( is_array( $rec ) ) {
			$story              = mankai_workspace_clients_row_story( $rec );
			$out['status']      = sanitize_text_field( (string) ( $story['text'] ?? '' ) );
			$out['status_tone'] = sanitize_key( (string) ( $story['tone'] ?? 'muted' ) );
		}
	}

	// Fallback for a lead the snapshot does not cover: its pipeline stage.
	if ( '' === $out['status'] && 'lead' === $out['kind'] && function_exists( 'get_post_meta' ) ) {
		$stage              = sanitize_key( (string) get_post_meta( $lead_id, 'mankai_lead_status', true ) );
		$stage              = '' !== $stage ? $stage : 'new';
		$label              = ( defined( 'MANKAI_LEAD_STATUSES' ) && isset( MANKAI_LEAD_STATUSES[ $stage ] ) ) ? MANKAI_LEAD_STATUSES[ $stage ] : ucwords( str_replace( '_', ' ', $stage ) );
		$out['status']      = sprintf( /* translators: %s: lead pipeline stage */ __( '%s lead', 'mankai-crm' ), $label );
		$out['status_tone'] = 'new' === $stage ? 'info' : 'muted';
	}
	if ( '' === $out['status'] && 'client' === $out['kind'] ) {
		$out['status']      = __( 'Nothing pending', 'mankai-crm' );
		$out['status_tone'] = 'ok';
	}

	return $out;
}

/**
 * Create (or reopen) the conversation for a contact and post the first staff
 * message.
 *
 * @param int    $contact_id Contact ID.
 * @param string $body       First message. May be '' to just open the thread.
 * @param int    $user_id    Acting staff user.
 * @return array{ok:bool, conversation_id:int, error?:string}
 */
function mankai_conv_staff_compose( $contact_id, $body, $user_id = 0 ) {
	$contact_id = absint( $contact_id );
	$user_id    = absint( $user_id );
	if ( ! $user_id && function_exists( 'get_current_user_id' ) ) {
		$user_id = absint( get_current_user_id() );
	}
	if ( ! $contact_id || ! function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return array(
			'ok'              => false,
			'conversation_id' => 0,
			'error'           => 'invalid',
		);
	}
	if ( function_exists( 'mankai_contact_get' ) && ! mankai_contact_get( $contact_id ) ) {
		return array(
			'ok'              => false,
			'conversation_id' => 0,
			'error'           => 'contact_not_found',
		);
	}

	$conversation_id = absint(
		mankai_conv_get_or_create_for_contact(
			$contact_id,
			array( 'origin' => 'manual' )
		)
	);
	if ( ! $conversation_id ) {
		return array(
			'ok'              => false,
			'conversation_id' => 0,
			'error'           => 'create_failed',
		);
	}

	$self_pid = function_exists( 'mankai_conv_staff_ensure_self_participant' )
		? absint( mankai_conv_staff_ensure_self_participant( $conversation_id ) )
		: 0;

	$body = trim( (string) $body );
	if ( '' !== $body && function_exists( 'mankai_conv_post_message' ) ) {
		$args = array(
			'kind'        => 'message',
			'author_type' => 'staff',
			'body_text'   => $body,
			'ctx_auth'    => 'staff',
			'ctx_surface' => 'staff_workspace',
		);
		if ( $user_id ) {
			$args['author_user_id'] = $user_id;
		}
		if ( $self_pid ) {
			$args['author_participant_id'] = $self_pid;
		}
		$mid = absint( mankai_conv_post_message( $conversation_id, $args ) );
		if ( ! $mid ) {
			return array(
				'ok'              => false,
				'conversation_id' => $conversation_id,
				'error'           => 'post_failed',
			);
		}
	}

	return array(
		'ok'              => true,
		'conversation_id' => $conversation_id,
	);
}

/**
 * The New message dialog: the shared choice dialog (src/shell/choice-dialog.php) with one pinned pane that asks
 * who the message is for (the shared client picker over the contact search route, the recent conversations
 * first) and takes the first line. Choosing a person moves the cursor to the message; Send posts to the
 * compose route and lands in the thread. Opened by the Messages page's New message button; script:
 * cp-conv-staff-workspace.js (composeDialog).
 *
 * @return void
 */
function mankai_conv_compose_dialog_render() {
	if ( ! function_exists( 'mankai_admin_portal_render_choice_dialog' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_choice_dialog_enqueue' ) ) {
		mankai_admin_portal_choice_dialog_enqueue();
	}
	mankai_admin_portal_render_choice_dialog(
		array(
			'id'    => 'cp-conv-compose',
			'label' => __( 'New message', 'mankai-crm' ),
			'attrs' => array( 'data-cp-conv-compose-i18n' => (string) wp_json_encode( mankai_conv_compose_i18n() ) ),
			'panes' => array(
				'compose' => array(
					'title'  => __( 'Who is this message for?', 'mankai-crm' ),
					'lede'   => __( 'Choose a client, then write the first message. They get an email if they are away.', 'mankai-crm' ),
					'pinned' => true,
					'body'   => 'mankai_conv_compose_render_fields',
					'footer' => 'mankai_conv_compose_render_footer',
				),
			),
		)
	);
}

/**
 * The dialog's fields: who (the client picker, which takes the room that is left) and the message.
 *
 * @return void
 */
function mankai_conv_compose_render_fields() {
	echo '<div class="cp-conv-compose-fields">';
	echo '<div class="crm-field cp-conv-compose-to">';
	echo '<label class="crm-field__label" for="cp-conv-compose-q">' . esc_html__( 'To', 'mankai-crm' ) . '</label>';
	echo wp_kses(
		mankai_admin_portal_client_picker_html(
			array(
				'id'          => 'cp-conv-compose-q',
				'mode'        => 'choose',
				'remote'      => true,
				'placeholder' => __( 'Search clients by name or email…', 'mankai-crm' ),
				'label'       => __( 'Search clients by name or email', 'mankai-crm' ),
				'list_label'  => __( 'People', 'mankai-crm' ),
			)
		),
		mankai_conv_allowed_html()
	);
	echo '</div>';
	echo '<div class="crm-field cp-conv-compose-message">';
	echo '<label class="crm-field__label" for="cp-conv-compose-body">' . esc_html__( 'Message', 'mankai-crm' ) . '</label>';
	echo '<textarea id="cp-conv-compose-body" class="crm-field__textarea" data-cp-conv-compose-body rows="2" placeholder="' . esc_attr__( 'Write the first message…', 'mankai-crm' ) . '"></textarea>';
	echo '</div>';
	echo '<p class="cp-conv-compose-error" data-cp-conv-compose-error role="alert" hidden></p>';
	echo '</div>';
}

/**
 * The footer bar: Cancel, and Send message, which waits for someone to be chosen.
 *
 * @return void
 */
function mankai_conv_compose_render_footer() {
	echo '<button type="button" class="crm-btn crm-btn--secondary" data-cp-choice-dialog-close>' . esc_html__( 'Cancel', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="crm-btn crm-btn--primary" data-cp-conv-compose-send disabled>' . esc_html__( 'Send message', 'mankai-crm' ) . '</button>';
}

/**
 * The words the dialog's script shows. A %s is replaced by what was typed (as text, never as markup).
 *
 * @return array<string,string>
 */
function mankai_conv_compose_i18n() {
	return array(
		'recent'    => __( 'Recent conversations', 'mankai-crm' ),
		'matches'   => __( 'Matches', 'mankai-crm' ),
		'none'      => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
		/* translators: %s: what was typed in the search box */
		'noMatch'   => __( 'No one matches “%s”. Check the spelling, or try their email.', 'mankai-crm' ),
		'searching' => __( 'Searching…', 'mankai-crm' ),
		'failed'    => __( 'That did not load. Check your connection and try again.', 'mankai-crm' ),
		'tryAgain'  => __( 'Try again', 'mankai-crm' ),
		'couldNot'  => __( 'Could not start that conversation.', 'mankai-crm' ),
	);
}

/**
 * Register compose + contact-search routes.
 *
 * @return void
 */
function mankai_conv_staff_compose_rest_register() {
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/contact-search',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_staff_compose_rest_search',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
	register_rest_route(
		'mankai-crm/v1',
		'/conversations/compose',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_staff_compose_rest_create',
			'permission_callback' => 'mankai_conv_rest_staff_permission',
		)
	);
}

/**
 * GET /conversations/contact-search?q= (nothing typed: who to offer first, the recent conversations).
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_staff_compose_rest_search( $request ) {
	$q = is_object( $request ) && method_exists( $request, 'get_param' )
		? sanitize_text_field( (string) $request->get_param( 'q' ) )
		: '';
	return new WP_REST_Response(
		array(
			'ok'      => true,
			'results' => '' === trim( $q ) ? mankai_conv_staff_contact_recent() : mankai_conv_staff_contact_search( $q ),
		),
		200
	);
}

/**
 * POST /conversations/compose — body { contact_id, body }.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_staff_compose_rest_create( $request ) {
	$contact_id = 0;
	$body       = '';
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		$contact_id = absint( $request->get_param( 'contact_id' ) );
		$body       = sanitize_textarea_field( (string) $request->get_param( 'body' ) );
	}
	$result = mankai_conv_staff_compose( $contact_id, $body );
	if ( ! empty( $result['ok'] ) && ! empty( $result['conversation_id'] ) && function_exists( 'mankai_conv_staff_thread_url' ) ) {
		$result['url'] = mankai_conv_staff_thread_url( absint( $result['conversation_id'] ) );
	}
	return new WP_REST_Response( $result, ! empty( $result['ok'] ) ? 200 : 400 );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'rest_api_init', 'mankai_conv_staff_compose_rest_register' );
}
