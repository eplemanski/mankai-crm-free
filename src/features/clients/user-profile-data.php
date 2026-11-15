<?php
/**
 * The client profile's data: what mankai_admin_portal_render_user_profile() (users-page.php) reads and works
 * out before it prints anything: the list it was opened from, the person, their records, money and links,
 * the command bar, the story slides, lead appointments and questionnaire answers.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list the profile was opened from: the link back to it, and the type filter and search it keeps.
 *
 * @return array<string, mixed> users_list_back_url, profile_type_filter and profile_search.
 */
function mankai_admin_portal_user_profile_list_args() {
	$users_url           = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users' ) : '';
	$users_list_back_url = $users_url;
	$profile_list_filter = isset( $_GET['filter'] ) ? sanitize_text_field( wp_unslash( $_GET['filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	$profile_type_filter = isset( $_GET['cp_type'] ) ? sanitize_key( wp_unslash( $_GET['cp_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	if ( $profile_type_filter && function_exists( 'mankai_admin_portal_url' ) ) {
		$users_list_back_url = mankai_admin_portal_url( 'users', array( 'cp_type' => $profile_type_filter ) );
	} elseif ( 'leads' === $profile_list_filter && function_exists( 'mankai_admin_portal_url' ) ) {
		$users_list_back_url = mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) );
	}
	$profile_search = isset( $_GET['cp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['cp_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filters and view parameters; nothing is saved here.
	if ( '' !== $profile_search && function_exists( 'mankai_admin_portal_url' ) ) {
		$users_list_back_url = add_query_arg( 'cp_search', $profile_search, $users_list_back_url );
	}

	return array(
		'users_list_back_url' => $users_list_back_url,
		'profile_type_filter' => $profile_type_filter,
		'profile_search'      => $profile_search,
	);
}

/**
 * The person's name as the profile shows it (first and last name, else the display name) and email.
 *
 * @param int     $user_id WordPress user ID.
 * @param WP_User $user    The user.
 * @return array<string, mixed> full_name and email.
 */
function mankai_admin_portal_user_profile_identity( $user_id, $user ) {
	$first_name = get_user_meta( $user_id, 'first_name', true );
	$last_name  = get_user_meta( $user_id, 'last_name', true );
	$full_name  = trim( $first_name . ' ' . $last_name );
	if ( '' === $full_name ) {
		$full_name = $user->display_name;
	}
	$email = $user->user_email;

	return array(
		'full_name' => $full_name,
		'email'     => $email,
	);
}

/**
 * The person's published sessions (IDs), payments, leads (by user ID or email) and quotes.
 *
 * @param int    $user_id WordPress user ID.
 * @param string $email   The account email.
 * @return array<string, mixed> sessions, payments, leads and quotes.
 */
function mankai_admin_portal_user_profile_records( $user_id, $email ) {
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$payment_cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	$lead_cpt    = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	$quote_cpt   = defined( 'MANKAI_QUOTE_CPT' ) ? MANKAI_QUOTE_CPT : 'mankai_crm_quote';

	$sessions = get_posts(
		array(
			'post_type'      => $session_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	$payments = get_posts(
		array(
			'post_type'      => $payment_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	$leads    = get_posts(
		array(
			'post_type'      => $lead_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
				array(
					'key'   => 'mankai_client_email',
					'value' => $email,
				),
			),
		)
	);
	$quotes   = get_posts(
		array(
			'post_type'      => $quote_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);

	return array(
		'sessions' => $sessions,
		'payments' => $payments,
		'leads'    => $leads,
		'quotes'   => $quotes,
	);
}

/**
 * The Client or Lead badge, the money totals and a phone number (the account's, else the first lead's).
 *
 * @param int   $user_id  WordPress user ID.
 * @param array $sessions Session IDs.
 * @param array $payments Payment posts.
 * @param array $leads    Lead posts.
 * @return array<string, mixed> type_badge_html, total_owed and phone.
 */
function mankai_admin_portal_user_profile_summary( $user_id, $sessions, $payments, $leads ) {
	$is_client       = ! empty( $sessions );
	$is_lead         = ! empty( $leads );
	$type            = $is_client ? 'Client' : 'Lead';
	$type_badge_html = function_exists( 'mankai_admin_portal_get_type_badge_html' ) ? mankai_admin_portal_get_type_badge_html( $type ) : '';

	$total_paid = 0;
	$total_owed = 0;
	foreach ( $payments as $pay ) {
		$total_paid += mankai_portal_payment_get_net_applied_amount( $pay->ID );
	}
	foreach ( $sessions as $sid ) {
		$total_owed += function_exists( 'mankai_portal_get_billable_total_amount' )
			? (float) mankai_portal_get_billable_total_amount( $sid )
			: (float) get_post_meta( $sid, 'mankai_total_amount', true );
	}

	$phone = mankai_portal_user_phone( $user_id );
	if ( ! $phone ) {
		foreach ( $leads as $lead ) {
			$lead_phone = get_post_meta( $lead->ID, 'mankai_lead_phone', true );
			if ( $lead_phone ) {
				$phone = $lead_phone;
				break; }
		}
	}

	$remaining = $total_owed - $total_paid;

	return array(
		'type_badge_html' => $type_badge_html,
		'total_owed'      => $total_owed,
		'phone'           => $phone,
	);
}

/**
 * The notice flags a redirect left, the Messages link, and the email, quote and new session links.
 *
 * @param int    $user_id   WordPress user ID.
 * @param string $email     The account email.
 * @param array  $work_args mankai_admin_portal_profile_work_action_args() for the user.
 * @return array<string, mixed> saved, created, comm_base, email_compose_panel_url, quote_url, create_entity_url and create_session_url.
 */
function mankai_admin_portal_user_profile_actions( $user_id, $email, $work_args ) {
	$saved   = ! empty( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.
	$created = ! empty( $_GET['created'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice flag after a redirect; nothing is saved here.

	$comm_base = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'communications' ) : '#';

	$email_compose_panel_url = '';
	if ( is_email( $email ) && function_exists( 'mankai_comm_get_compose_prefill_url' ) ) {
		$email_compose_panel_url = mankai_comm_get_compose_prefill_url(
			array(
				'to'      => $email,
				'embed'   => true,
				'lock_to' => true,
			)
		);
	}

	$quote_url          = function_exists( 'mankai_quote_portal_new_quote_url' )
		? mankai_quote_portal_new_quote_url( $user_id, 0 )
		: ( function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url(
				'quotes',
				array(
					'cp_new_quote' => 1,
					'cp_user_id'   => $user_id,
				)
			)
			: '' );
	$create_entity_url  = (string) ( $work_args['create_entity_url'] ?? '' );
	$create_session_url = (string) ( $work_args['create_session_url'] ?? '' );
	if ( '' === $create_entity_url && function_exists( 'mankai_admin_portal_url' ) ) {
		$create_entity_url = mankai_admin_portal_url(
			'sessions',
			array(
				'cp_add_session' => 1,
				'cp_user_id'     => $user_id,
			)
		);
	}

	return array(
		'saved'                   => $saved,
		'created'                 => $created,
		'comm_base'               => $comm_base,
		'email_compose_panel_url' => $email_compose_panel_url,
		'quote_url'               => $quote_url,
		'create_entity_url'       => $create_entity_url,
		'create_session_url'      => $create_session_url,
	);
}

/**
 * The just-converted flag and its dismiss link, the internal notes, and the notes form, archive and account links.
 *
 * @param int    $user_id             WordPress user ID.
 * @param string $profile_type_filter The list's type filter, kept on the links.
 * @param string $profile_search      The list's search, kept on the links.
 * @return array<string, mixed> from_convert, dismiss_convert_url, prefs, form_url, activity_archive_url, payments_archive_url, wp_edit_url, edit_account_url and pw_reset_nonce.
 */
function mankai_admin_portal_user_profile_links( $user_id, $profile_type_filter, $profile_search ) {
	$from_convert         = isset( $_GET['cp_from_convert'] ) && '1' === sanitize_key( wp_unslash( $_GET['cp_from_convert'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
	$dismiss_convert_args = array( 'cp_user_id' => $user_id );
	if ( $profile_type_filter ) {
		$dismiss_convert_args['cp_type'] = $profile_type_filter;
	}
	if ( '' !== $profile_search ) {
		$dismiss_convert_args['cp_search'] = $profile_search;
	}
	$dismiss_convert_url = ( $from_convert && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'users', $dismiss_convert_args )
		: '';
	$prefs               = get_user_meta( $user_id, 'mankai_user_preferences', true );
	$prefs               = is_string( $prefs ) ? $prefs : '';
	$form_args           = array( 'cp_user_id' => $user_id );
	if ( $profile_type_filter ) {
		$form_args['cp_type'] = $profile_type_filter;
	}
	if ( '' !== $profile_search ) {
		$form_args['cp_search'] = $profile_search;
	}
	$form_url             = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', $form_args ) : '';
	$activity_archive_url = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array_merge( $form_args, array( 'cp_user_archive' => 'activity' ) ) ) : '';
	$payments_archive_url = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array_merge( $form_args, array( 'cp_user_archive' => 'payments' ) ) ) : '';
	$wp_edit_url          = get_edit_user_link( $user_id );
	$edit_account_url     = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'users', array( 'cp_edit_user' => $user_id ) )
		: '';
	$pw_reset_nonce       = wp_create_nonce( 'mankai_portal_send_password_reset' );

	return array(
		'from_convert'         => $from_convert,
		'dismiss_convert_url'  => $dismiss_convert_url,
		'prefs'                => $prefs,
		'form_url'             => $form_url,
		'activity_archive_url' => $activity_archive_url,
		'payments_archive_url' => $payments_archive_url,
		'wp_edit_url'          => $wp_edit_url,
		'edit_account_url'     => $edit_account_url,
		'pw_reset_nonce'       => $pw_reset_nonce,
	);
}

/**
 * Queues the profile's shell command bar: back to the list, the name and type badge, and the Actions sheet.
 *
 * @param array<string, mixed> $view The profile data mankai_admin_portal_render_user_profile() gathered.
 */
function mankai_admin_portal_user_profile_register_command_bar( array $view ) {
	$user_id                 = $view['user_id'];
	$work_args               = $view['work_args'];
	$is_photo                = ! empty( $work_args['is_photo'] );
	$users_list_back_url     = $view['users_list_back_url'];
	$full_name               = $view['full_name'];
	$type_badge_html         = $view['type_badge_html'];
	$email_compose_panel_url = $view['email_compose_panel_url'];
	$comm_base               = $view['comm_base'];
	$wp_edit_url             = $view['wp_edit_url'];
	$edit_account_url        = $view['edit_account_url'];
	$pw_reset_nonce          = $view['pw_reset_nonce'];
	$quote_url               = $view['quote_url'];
	$create_entity_url       = $view['create_entity_url'];
	$activity_archive_url    = $view['activity_archive_url'];
	$payments_archive_url    = $view['payments_archive_url'];

	$mankai_up_cmd_back         = $users_list_back_url ? $users_list_back_url : ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users' ) : '' );
	$mankai_up_cmd_all_entities = (string) ( $work_args['all_entities_url'] ?? '' );
	if ( '' === $mankai_up_cmd_all_entities && function_exists( 'mankai_admin_portal_url' ) ) {
		$mankai_up_cmd_all_entities = mankai_admin_portal_url( 'sessions' );
	}
	// Bookkeeping page was removed - this "bookkeeping" quick-jump in the user profile
	// command bar now points at Payment Records, which is the closest replacement.
	$mankai_up_cmd_bookkeeping = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'payment-records' ) : '';
	mankai_portal_admin_register_user_profile_shell_command_bar(
		array_merge(
			array(
				'back_url'                => $mankai_up_cmd_back,
				'user_id'                 => $user_id,
				'profile_title'           => $full_name,
				'status_badge_html'       => $type_badge_html,
				'email_compose_panel_url' => $email_compose_panel_url,
				'comm_base'               => $comm_base,
				'wp_edit_url'             => $wp_edit_url,
				'edit_account_url'        => $edit_account_url,
				'pw_reset_nonce'          => $pw_reset_nonce,
				'quote_url'               => $quote_url,
				'create_entity_url'       => $create_entity_url,
				'is_photo'                => $is_photo,
				'all_entities_url'        => $mankai_up_cmd_all_entities,
				'bookkeeping_url'         => $mankai_up_cmd_bookkeeping,
				'activity_archive_url'    => $activity_archive_url,
				'payments_archive_url'    => $payments_archive_url,
			),
			$work_args
		)
	);
}

/**
 * The story slides and session cards, once the Sessions module has had its say on which sessions show.
 *
 * @param int   $user_id  WordPress user ID.
 * @param array $leads    Lead posts.
 * @param array $quotes   Quote posts.
 * @param array $sessions Session IDs.
 * @param array $payments Payment posts.
 * @return array<string, mixed> sessions (the ones the profile shows), tl_slides and sp_cards.
 */
function mankai_admin_portal_user_profile_story_data( $user_id, $leads, $quotes, $sessions, $payments ) {
	$mode = 'photographer'; // historical entity-card key

	// -- Build per-entity timeline slides --
	if ( function_exists( 'mankai_admin_portal_profile_filter_work_posts' ) ) {
		$filtered = mankai_admin_portal_profile_filter_work_posts( $sessions );
		$sessions = $filtered['sessions'];
	}
	$tl_slides = mankai_up_build_timelines( $user_id, $leads, $quotes, $sessions, $payments );

	// -- Build enriched session cards --
	$sp_cards = mankai_up_build_entity_cards( $sessions, $payments, $mode );

	return array(
		'sessions'  => $sessions,
		'tl_slides' => $tl_slides,
		'sp_cards'  => $sp_cards,
	);
}

/**
 * Appointments kept on the person's leads, newest first. Only when the Sessions module is off.
 *
 * @param array $work  mankai_admin_portal_profile_work_copy().
 * @param array $leads Lead posts.
 * @return array<int, array<string, mixed>> Lead ID, title, date, time, duration, sort time, status label and edit URL.
 */
function mankai_admin_portal_user_profile_lead_appointments( $work, $leads ) {
	// Developer / designer mode: appointments stored on lead posts (calendar + intake).
	$lead_appointments = array();
	if ( empty( $work['sessions'] ) && ! empty( $leads ) ) {
		foreach ( $leads as $lead_post ) {
			$lid       = (int) $lead_post->ID;
			$appt_date = (string) get_post_meta( $lid, 'mankai_appointment_date', true );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $appt_date ) ) {
				continue;
			}
			$appt_time = trim( (string) get_post_meta( $lid, 'mankai_appointment_time', true ) );
			if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $appt_time ) ) {
				$appt_time = '09:00';
			}
			$dur = absint( get_post_meta( $lid, 'mankai_appointment_duration', true ) );
			if ( $dur < 1 ) {
				$dur = 60;
			}
			$sort_ts             = strtotime( $appt_date . ' ' . $appt_time );
			$st                  = sanitize_key( (string) get_post_meta( $lid, 'mankai_lead_status', true ) );
			$st_lbl              = ( defined( 'MANKAI_LEAD_STATUSES' ) && isset( MANKAI_LEAD_STATUSES[ $st ] ) ) ? MANKAI_LEAD_STATUSES[ $st ] : ucfirst( $st ? $st : __( 'Lead', 'mankai-crm' ) );
			$lead_appointments[] = array(
				'lead_id'    => $lid,
				'title'      => get_the_title( $lead_post ),
				'date'       => $appt_date,
				'time'       => $appt_time,
				'duration'   => $dur,
				'sort_ts'    => $sort_ts ? $sort_ts : 0,
				'status_lbl' => $st_lbl,
				'edit_url'   => function_exists( 'mankai_cal_lead_appointment_edit_url' ) ? mankai_cal_lead_appointment_edit_url( $lid ) : '',
			);
		}
		usort(
			$lead_appointments,
			function ( $a, $b ) {
				return ( $b['sort_ts'] ? $b['sort_ts'] : 0 ) <=> ( $a['sort_ts'] ? $a['sort_ts'] : 0 );
			}
		);
	}

	return $lead_appointments;
}

/**
 * The questionnaire answers on the person's sessions and leads, each with its form's field labels, types and
 * definitions.
 *
 * @param array $sessions Session IDs the profile shows.
 * @param array $leads    Lead posts.
 * @return array<int, array<string, mixed>> label, answers, field_labels, field_types and field_defs.
 */
function mankai_admin_portal_user_profile_questionnaire_sources( $sessions, $leads ) {
	// Build field-label lookup from form definitions.
	$mankai_field_label_cache = array();

	$q_sources = array();
	foreach ( $sessions as $sid ) {
		$answers = maybe_unserialize( get_post_meta( $sid, '_mankai_questionnaire_answers', true ) );
		if ( is_array( $answers ) && ! empty( $answers ) ) {
			$field_labels = mankai_up_resolve_field_labels( $sid, 'cp_session', $mankai_field_label_cache );
			$q_sources[]  = array(
				'label'        => sprintf(
					/* translators: %s: session title */
					__( 'Session: %s', 'mankai-crm' ),
					get_the_title( $sid )
				),
				'answers'      => $answers,
				'field_labels' => $field_labels,
				'field_types'  => $mankai_field_label_cache['__types'][ $sid ] ?? array(),
				'field_defs'   => $mankai_field_label_cache['__defs'][ $sid ] ?? array(),
			);
		}
	}
	foreach ( $leads as $lead ) {
		$answers = function_exists( 'mankai_fb_get_questionnaire_answers' )
			? mankai_fb_get_questionnaire_answers( (int) $lead->ID )
			: (array) maybe_unserialize( get_post_meta( $lead->ID, 'mankai_form_answers', true ) );
		if ( is_array( $answers ) && ! empty( $answers ) ) {
			$field_labels = mankai_up_resolve_field_labels( $lead->ID, 'lead', $mankai_field_label_cache );
			$q_sources[]  = array(
				'label'        => sprintf(
					/* translators: %s: lead title */
					__( 'Lead: %s', 'mankai-crm' ),
					$lead->post_title
				),
				'answers'      => $answers,
				'field_labels' => $field_labels,
				'field_types'  => $mankai_field_label_cache['__types'][ $lead->ID ] ?? array(),
				'field_defs'   => $mankai_field_label_cache['__defs'][ $lead->ID ] ?? array(),
			);
		}
	}

	return $q_sources;
}

/**
 * Resolve a field ID to its human-readable label using the form builder schema.
 *
 * @param int|string $post_id   Session or lead post ID.
 * @param string     $post_type 'cp_session' or 'session' for a session: its session type's form comes first.
 * @param array      $cache     Labels by post ID, with field types and definitions under '__types' and '__defs'; filled in as posts are resolved.
 * @return array Field labels by field ID.
 */
function mankai_up_resolve_field_labels( $post_id, $post_type, &$cache ) {
	if ( isset( $cache[ $post_id ] ) ) {
		return $cache[ $post_id ];
	}
	$labels = array();
	$form   = null;
	if ( 'cp_session' === $post_type || 'session' === $post_type ) {
		$session_type = get_post_meta( $post_id, 'mankai_session_type', true );
		if ( $session_type && function_exists( 'mankai_fb_get_session_type_form' ) ) {
			$form = mankai_fb_get_session_type_form( $session_type );
		}
	}
	if ( ( ! $form || empty( $form['steps'] ) ) && function_exists( 'mankai_fb_get_form_for_post' ) ) {
		$form = mankai_fb_get_form_for_post( (int) $post_id );
	}
	if ( $form && ! empty( $form['steps'] ) ) {
		foreach ( $form['steps'] as $step ) {
			foreach ( ( $step['fields'] ?? array() ) as $f ) {
				if ( ! empty( $f['id'] ) ) {
					$labels[ $f['id'] ] = $f['label'] ?? $f['type'] ?? '';
					// Field types ride alongside so file answers can render as previews.
					$cache['__types'][ $post_id ][ $f['id'] ] = (string) ( $f['type'] ?? '' );
					$cache['__defs'][ $post_id ][ $f['id'] ]  = $f;
				}
			}
		}
	}
	$cache[ $post_id ] = $labels;
	return $labels;
}
