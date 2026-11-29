<?php
/**
 * CRM UX helpers: onboarding, plain-language errors, lead guidance, activity summaries.
 *
 * @package MankaiCRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/command-palette-items.php';
require_once dirname( __DIR__ ) . '/shell/command-modules.php';

/**
 * Turn a WP_Error into a short, actionable admin message.
 *
 * @param \WP_Error $error Error object.
 * @return string
 */
function mankai_crm_ux_format_wp_error( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return __( 'Something went wrong. Please try again.', 'mankai-crm' );
	}
	$code = $error->get_error_code();
	$msg  = $error->get_error_message();
	$map  = array(
		'rest_cannot_view' => __( 'You don’t have permission to view that. Ask an administrator if you need access.', 'mankai-crm' ),
		'rest_forbidden'   => __( 'That action isn’t allowed for your account.', 'mankai-crm' ),
		'invalid_email'    => __( 'That email address doesn’t look valid. Double-check and try again.', 'mankai-crm' ),
		'duplicate'        => __( 'This already exists. Try editing the existing one instead.', 'mankai-crm' ),
	);
	if ( isset( $map[ $code ] ) ) {
		return $map[ $code ];
	}
	if ( $msg ) {
		return $msg;
	}
	return __( 'We couldn’t complete that action. If it keeps happening, check your settings and try again.', 'mankai-crm' );
}

/**
 * Portal (or wp-admin) URL for a client’s user profile.
 *
 * @param int $user_id WP user ID.
 * @return string Empty when the user does not exist.
 */
function mankai_portal_client_profile_url( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! get_userdata( $user_id ) || mankai_portal_user_is_unconfirmed_placeholder( $user_id ) ) {
		return '';
	}
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'users', array( 'cp_user_id' => $user_id ) );
	}
	return add_query_arg(
		array(
			'page'       => 'mankai-crm-menu-users',
			'cp_user_id' => $user_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Days since last activity (uses post modified date).
 *
 * @param array $lead Lead row from mankai_fb_get_lead.
 * @return int
 */
function mankai_crm_ux_lead_idle_days( array $lead ) {
	$pid = absint( $lead['_post_id'] ?? 0 );
	if ( ! $pid ) {
		return 0;
	}
	$p = get_post( $pid );
	if ( ! $p ) {
		return 0;
	}
	$ts = strtotime( $p->post_modified_gmt . ' GMT' );
	if ( ! $ts ) {
		return 0;
	}
	return max( 0, (int) floor( ( time() - $ts ) / DAY_IN_SECONDS ) );
}

/**
 * Render a minimal activity timeline for a lead detail screen.
 *
 * @param int   $lead_id Lead post ID.
 * @param array $lead    Lead row.
 */
/**
 * Render lead progress as a guided story (sessions & progress parity).
 *
 * @param int   $lead_id Lead post ID.
 * @param array $lead    Lead row.
 */
function mankai_crm_ux_render_lead_timeline( $lead_id, array $lead ) {
	$lead_id = absint( $lead_id );
	$p       = get_post( $lead_id );
	if ( ! $p ) {
		return;
	}

	$status = sanitize_key( (string) ( $lead['lead_status'] ?? 'new' ) );
	if ( '' === $status ) {
		$status = 'new';
	}

	$created_raw = (string) ( $lead['created_at'] ?? '' );
	if ( '' === $created_raw ) {
		$created_raw = (string) $p->post_date;
	}
	$created_fmt = function_exists( 'mankai_up_story_fmt_date' )
		? mankai_up_story_fmt_date( $created_raw )
		: ( $created_raw ? mankai_portal_client_date_wall( 'short_year', strtotime( $created_raw ) ) : '' );

	$mod_ts  = strtotime( $p->post_modified_gmt . ' GMT' );
	$mod_fmt = $mod_ts ? mankai_portal_client_date_wall( 'short_year', $mod_ts ) : '';

	$from_intake = ( '' !== trim( (string) ( $lead['created_at'] ?? '' ) ) )
		|| absint( $lead['intake_form_id'] ?? 0 ) > 0
		|| ! empty( $lead['form_answers'] );

	$has_quote     = false;
	$quote_sent    = false;
	$quote_sent_at = '';
	$conv_id       = absint( $lead['converted_to'] ?? 0 );
	if ( defined( 'MANKAI_QUOTE_CPT' ) ) {
		$q_posts = get_posts(
			array(
				'post_type'      => MANKAI_QUOTE_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => 'mankai_lead_id',
						'value' => $lead_id,
					),
				),
			)
		);
		foreach ( $q_posts as $qid ) {
			$has_quote = true;
			$qs        = sanitize_key( (string) get_post_meta( $qid, 'mankai_quote_status', true ) );
			if ( in_array( $qs, array( 'sent', 'approved', 'changes_requested', 'declined' ), true ) || 'quoted' === $status || 'converted' === $status ) {
				$quote_sent    = true;
				$quote_sent_at = (string) get_post_meta( $qid, 'mankai_sent_at', true );
				break;
			}
		}
	}
	if ( in_array( $status, array( 'quoted', 'converted' ), true ) ) {
		$quote_sent = true;
	}

	$rank     = array(
		'new'       => 0,
		'contacted' => 1,
		'qualified' => 2,
		'quoted'    => 3,
		'converted' => 4,
		'archived'  => -1,
	);
	$cur_rank = isset( $rank[ $status ] ) ? (int) $rank[ $status ] : 0;

	$path_key   = 'lead_pipeline';
	$path_label = __( 'Lead pipeline', 'mankai-crm' );
	$path_lede  = __( 'Move this inquiry from intake through contact, quote, and conversion.', 'mankai-crm' );
	if ( 'archived' === $status ) {
		$path_key   = 'empty';
		$path_label = __( 'Archived', 'mankai-crm' );
		$path_lede  = __( 'This lead was archived. Reopen it from Actions if you want to continue.', 'mankai-crm' );
	} elseif ( 'converted' === $status ) {
		$path_key   = 'lead_convert';
		$path_label = __( 'Converted', 'mankai-crm' );
		$path_lede  = __( 'This lead made it through the pipeline and is linked to a booking.', 'mankai-crm' );
	} elseif ( $from_intake ) {
		$path_key   = 'lead_quote_book';
		$path_label = __( 'From intake', 'mankai-crm' );
		$path_lede  = __( 'Captured from your intake form. Work the steps below to convert.', 'mankai-crm' );
	} else {
		$path_key   = 'staff_manual';
		$path_label = __( 'Added by you', 'mankai-crm' );
		$path_lede  = __( 'Added manually to the CRM. Work the steps below to convert.', 'mankai-crm' );
	}

	$beats = array();
	$push  = function_exists( 'mankai_up_story_push_beat' );
	$mark  = function_exists( 'mankai_up_story_mark_active' );

	$add_beat = static function ( array &$beats, $key, $label, $detail, $done, $date = '' ) use ( $push ) {
		if ( $push ) {
			mankai_up_story_push_beat( $beats, $key, $label, $detail, $done, $date );
			return;
		}
		$beats[] = array(
			'key'    => (string) $key,
			'label'  => (string) $label,
			'detail' => (string) $detail,
			'done'   => (bool) $done,
			'active' => false,
			'date'   => (string) $date,
		);
	};

	$add_beat(
		$beats,
		'captured',
		$from_intake ? __( 'Submission received', 'mankai-crm' ) : __( 'Lead added', 'mankai-crm' ),
		$from_intake ? __( 'Captured from your intake form.', 'mankai-crm' ) : __( 'Added manually to the CRM.', 'mankai-crm' ),
		true,
		$created_fmt
	);

	if ( 'archived' === $status ) {
		$add_beat(
			$beats,
			'archived',
			__( 'Archived', 'mankai-crm' ),
			__( 'Removed from the active pipeline.', 'mankai-crm' ),
			true,
			$mod_fmt
		);
	} else {
		$add_beat(
			$beats,
			'contacted',
			__( 'Contacted', 'mankai-crm' ),
			__( 'First reply or outreach logged.', 'mankai-crm' ),
			$cur_rank >= 1,
			$cur_rank >= 1 ? $mod_fmt : ''
		);
		$add_beat(
			$beats,
			'qualified',
			__( 'Qualified', 'mankai-crm' ),
			__( 'Fit confirmed. Ready to price the work.', 'mankai-crm' ),
			$cur_rank >= 2,
			$cur_rank >= 2 ? $mod_fmt : ''
		);
		$add_beat(
			$beats,
			'quoted',
			__( 'Quote sent', 'mankai-crm' ),
			$has_quote
				? __( 'Pricing shared with this lead.', 'mankai-crm' )
				: __( 'Send a quote when they are ready.', 'mankai-crm' ),
			$cur_rank >= 3 || $quote_sent,
			$quote_sent_at
				? ( function_exists( 'mankai_up_story_fmt_date' ) ? mankai_up_story_fmt_date( $quote_sent_at ) : '' )
				: ( $cur_rank >= 3 ? $mod_fmt : '' )
		);
		$add_beat(
			$beats,
			'converted',
			__( 'Converted', 'mankai-crm' ),
			$conv_id
				? __( 'A session was created from this lead.', 'mankai-crm' )
				: __( 'Turn this lead into a booking when they are ready.', 'mankai-crm' ),
			$cur_rank >= 4,
			$cur_rank >= 4 ? $mod_fmt : ''
		);
	}

	if ( $mark ) {
		$beats = mankai_up_story_mark_active( $beats );
	} else {
		$found = false;
		foreach ( $beats as $i => $beat ) {
			if ( ! $found && empty( $beat['done'] ) ) {
				$beats[ $i ]['active'] = true;
				$found                 = true;
			} else {
				$beats[ $i ]['active'] = false;
			}
		}
	}

	$now_label = '';
	foreach ( $beats as $b ) {
		if ( ! empty( $b['active'] ) ) {
			$now_label = (string) $b['label'];
			break;
		}
	}

	$view_entity_url = '';
	$view_entity_lbl = '';
	if ( $conv_id > 0 && function_exists( 'mankai_admin_portal_url' ) ) {
		$view_entity_url = mankai_admin_portal_url( 'sessions', array( 'cp_view_session' => $conv_id ) );
		$view_entity_lbl = __( 'View session', 'mankai-crm' );
	}

	echo '<div class="crm-card cp-up-tl-card cp-lead-timeline-card">';
	echo '<div class="crm-card__header cp-up-tl-card__header">';
	echo '<h2 class="crm-card__title cp-up-tl-card-h">' . esc_html__( 'Lead progress', 'mankai-crm' ) . '</h2>';
	echo '</div>';
	echo '<div class="crm-card__body">';
	echo '<div class="cp-up-story">';

	if ( $view_entity_url && $view_entity_lbl ) {
		echo '<div class="cp-up-story__session">';
		echo '<div class="cp-up-story__session-head">';
		echo '<div class="cp-up-story__session-identity"></div>';
		echo '<a href="' . esc_url( $view_entity_url ) . '" class="crm-btn crm-btn--primary crm-btn--sm cp-up-story__view">' . esc_html( $view_entity_lbl ) . '</a>';
		echo '</div>';
		echo '</div>';
	}

	echo '<div class="cp-up-story__path">';
	echo '<span class="cp-up-story__path-chip cp-up-story__path-chip--' . esc_attr( $path_key ) . '">' . esc_html( $path_label ) . '</span>';
	if ( $now_label ) {
		echo '<span class="cp-up-story__now">' . esc_html( sprintf( /* translators: %s: current story beat label */ __( 'Now: %s', 'mankai-crm' ), $now_label ) ) . '</span>';
	}
	echo '<p class="cp-up-story__path-lede">' . esc_html( $path_lede ) . '</p>';
	echo '</div>';

	echo '<ol class="cp-up-story__beats">';
	foreach ( $beats as $ms ) {
		$is_done  = ! empty( $ms['done'] );
		$is_now   = ! empty( $ms['active'] );
		$beat_cls = $is_done ? 'is-done' : ( $is_now ? 'is-now' : 'is-upcoming' );
		echo '<li class="cp-up-story__beat ' . esc_attr( $beat_cls ) . '">';
		echo '<div class="cp-up-story__rail" aria-hidden="true">';
		echo '<span class="cp-up-story__dot">';
		if ( $is_done ) {
			echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
		} elseif ( $is_now ) {
			echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="5"/></svg>';
		} else {
			echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8"/></svg>';
		}
		echo '</span></div>';
		echo '<div class="cp-up-story__beat-body">';
		echo '<div class="cp-up-story__beat-top">';
		echo '<span class="cp-up-story__beat-label">' . esc_html( (string) ( $ms['label'] ?? '' ) ) . '</span>';
		if ( ! empty( $ms['date'] ) ) {
			echo '<span class="cp-up-story__beat-date">' . esc_html( (string) $ms['date'] ) . '</span>';
		} elseif ( $is_now ) {
			echo '<span class="cp-up-story__beat-date cp-up-story__beat-date--now">' . esc_html__( 'Up next', 'mankai-crm' ) . '</span>';
		}
		echo '</div>';
		if ( ! empty( $ms['detail'] ) ) {
			echo '<p class="cp-up-story__beat-detail">' . esc_html( (string) $ms['detail'] ) . '</p>';
		}
		echo '</div></li>';
	}
	echo '</ol>';

	echo '</div>';
	echo '</div></div>';
}

/**
 * Build command palette entries for the staff shell.
 *
 * @return array<int, array{title:string,url:string,keywords:string}>
 */
function mankai_crm_ux_command_palette_items() {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return array();
	}
	$mods     = function_exists( 'mankai_shell_command_work_modules' ) ? mankai_shell_command_work_modules() : array();
	$is_photo = ! empty( $mods['sessions'] )
		|| ( empty( $mods ) && function_exists( 'mankai_portal_is_mode' ) && mankai_portal_is_mode( 'photographer' ) );

	// Idle suggestions stay nav-only. Type-2 create intents (New client, etc.)
	// are search-only rows: the header New menu is gone, and URL_CONTRACT §3
	// still requires palette hrefs for those queries.
	$items = array(
		array(
			'title'    => __( 'Dashboard', 'mankai-crm' ),
			'url'      => mankai_admin_portal_url( '' ),
			'keywords' => _x( 'home overview', 'search keywords for a menu item', 'mankai-crm' ),
			'group'    => 'nav',
		),
	);
	// With the flattened sidebar (navigation redesign Phase 1), the palette is
	// the guaranteed path to destinations that no longer have sidebar links.
	$routes       = function_exists( 'mankai_admin_portal_get_route_map' ) ? mankai_admin_portal_get_route_map() : array();
	$route_exists = static function ( $slug ) use ( $routes ) {
		return empty( $routes ) || isset( $routes[ $slug ] );
	};

	$items = array_merge(
		$items,
		mankai_crm_ux_command_palette_workspace_items(),
		mankai_crm_ux_command_palette_money_and_system_items()
	);
	$items = mankai_crm_ux_command_palette_site_items( $items, $route_exists );
	$items = mankai_crm_ux_command_palette_module_items( $items, $mods, $route_exists );
	$items = mankai_crm_ux_command_palette_registry_items( $items, $routes, $mods );
	$items = mankai_crm_ux_command_palette_settings_items( $items );
	$items = mankai_crm_ux_command_palette_create_items( $items, $is_photo );

	return apply_filters( 'mankai_crm_ux_command_palette_items', $items, $is_photo );
}

/**
 * Render a consistent back/cancel navigation link.
 *
 * Outputs an `<a>` with `crm-link-action cp-nav-back`. The link navigates to
 * `$url`: that is the destination the caller chose, so Close leaves in one
 * click however many history entries repeated saves stacked up. Pass
 * `$args['history'] = true` only for a control that must return to wherever the
 * user came from and has no deterministic destination.
 *
 * @param string $label Human-readable link text (will be escaped).
 * @param string $url   Destination href.
 * @param array  $args  {
 *     Optional arguments.
 *
 *     @type bool   $wrap   Wrap in `<div class="cp-page-back-row">`. Default true.
 *     @type bool   $return Return HTML string instead of echoing. Default false.
 *     @type bool   $mobile Add `cp-ap-back-mobile` class (hidden on desktop, shown on mobile). Default false.
 *     @type string $class  Extra CSS classes to append.
 *     @type bool   $history Opt into `history.back()` instead of following `$url`. Default false.
 * }
 * @return string|void HTML string when `$args['return']` is true, void otherwise.
 */
function mankai_portal_render_back_link( $label, $url, $args = array() ) {
	$wrap   = $args['wrap'] ?? true;
	$return = ! empty( $args['return'] );
	$mobile = ! empty( $args['mobile'] );
	$extra  = $args['class'] ?? '';

	$classes = 'crm-link-action cp-nav-back';
	if ( $mobile ) {
		$classes .= ' cp-ap-back-mobile';
	}
	if ( $extra ) {
		$classes .= ' ' . sanitize_html_class( $extra );
	}

	if ( $return ) {
		ob_start();
	}
	if ( $wrap ) {
		echo '<div class="cp-page-back-row">';
	}
	echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $classes ) . '"';
	if ( ! empty( $args['history'] ) ) {
		echo ' data-cp-nav-back="history"';
	}
	echo '>' . esc_html( $label ) . '</a>';
	if ( $wrap ) {
		echo '</div>';
	}

	if ( $return ) {
		$html = ob_get_clean();
		return (string) $html;
	}
}

/*
============================================================
 * Centralized status / label helpers
 * ============================================================
 */

/**
 * Returns session status slugs mapped to translated labels.
 *
 * @return array Status slug to label pairs.
 */
function mankai_get_session_status_options() {
	return array(
		'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
		'booked'          => __( 'Booked', 'mankai-crm' ),
		'shoot_completed' => __( 'Shoot completed', 'mankai-crm' ),
		'delivered'       => __( 'Delivered', 'mankai-crm' ),
		'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
		'no_show'         => __( 'No-show', 'mankai-crm' ),
	);
}

/**
 * Legacy stored slugs → picker slugs. Rows are left in place; writes normalize.
 *
 * @return array<string, string>
 */
function mankai_portal_session_status_alias_map() {
	return array(
		'canceled'         => 'cancelled',
		'confirmed'        => 'booked',
		'completed'        => 'shoot_completed',
		'editing'          => 'shoot_completed',
		'culling'          => 'shoot_completed',
		'awaiting_gallery' => 'shoot_completed',
	);
}

/**
 * Display / compare slug (aliases collapse; empty becomes booked).
 *
 * @param string $slug Raw or stored status.
 * @return string
 */
function mankai_portal_session_status_display_slug( $slug ) {
	$s = sanitize_key( (string) $slug );
	if ( function_exists( 'mankai_portal_normalize_session_status_slug' ) ) {
		$s = mankai_portal_normalize_session_status_slug( $s );
	} else {
		$aliases = mankai_portal_session_status_alias_map();
		if ( isset( $aliases[ $s ] ) ) {
			$s = $aliases[ $s ];
		}
	}
	return '' === $s ? 'booked' : $s;
}

/**
 * Stored values that match a picker / filter slug (so old rows stay findable).
 *
 * @param string $slug Filter or picker slug.
 * @return string[]
 */
function mankai_portal_session_status_query_values( $slug ) {
	$canon = mankai_portal_session_status_display_slug( $slug );
	if ( 'booked' === $canon ) {
		return array( 'booked', 'confirmed' );
	}
	if ( 'shoot_completed' === $canon ) {
		return array( 'shoot_completed', 'completed', 'editing', 'culling', 'awaiting_gallery' );
	}
	if ( 'cancelled' === $canon ) {
		return array( 'cancelled', 'canceled' );
	}
	return array( $canon );
}

/**
 * Statuses that should not appear in Upcoming (closed or past the shoot).
 *
 * @return string[]
 */
function mankai_portal_session_status_slugs_not_upcoming() {
	return array(
		'cancelled',
		'canceled',
		'no_show',
		'delivered',
		'shoot_completed',
		'completed',
		'editing',
		'culling',
		'awaiting_gallery',
	);
}

/**
 * Checks whether a session status is excluded from Upcoming.
 *
 * @param string $slug Raw or stored status.
 * @return bool
 */
function mankai_portal_session_status_is_not_upcoming( $slug ) {
	$raw  = sanitize_key( (string) $slug );
	$list = mankai_portal_session_status_slugs_not_upcoming();
	if ( in_array( $raw, $list, true ) ) {
		return true;
	}
	return in_array( mankai_portal_session_status_display_slug( $raw ), $list, true );
}

/**
 * Returns the translated label for a session status slug.
 *
 * @param string $slug Raw or stored status.
 * @return string Translated label, or a title-cased slug when unknown.
 */
function mankai_get_session_status_label( $slug ) {
	$slug = mankai_portal_session_status_display_slug( $slug );
	$map  = mankai_get_session_status_options();
	return $map[ $slug ] ?? ucwords( str_replace( '_', ' ', $slug ) );
}

/**
 * Returns appointment status slugs mapped to translated labels.
 *
 * @return array Status slug to label pairs.
 */
function mankai_get_appointment_status_options() {
	return array(
		'scheduled'   => __( 'Scheduled', 'mankai-crm' ),
		'confirmed'   => __( 'Confirmed', 'mankai-crm' ),
		'completed'   => __( 'Completed', 'mankai-crm' ),
		'no_show'     => __( 'No-show', 'mankai-crm' ),
		'rescheduled' => __( 'Rescheduled', 'mankai-crm' ),
		'cancelled'   => __( 'Cancelled', 'mankai-crm' ),
	);
}

/**
 * Returns the translated label for an appointment status slug.
 *
 * @param string $slug Raw or stored status.
 * @return string Translated label, Scheduled for an empty slug, or a title-cased slug when unknown.
 */
function mankai_get_appointment_status_label( $slug ) {
	$slug = sanitize_key( (string) $slug );
	if ( '' === $slug ) {
		return __( 'Scheduled', 'mankai-crm' );
	}
	$map             = mankai_get_appointment_status_options();
	$map['canceled'] = __( 'Cancelled', 'mankai-crm' );
	return $map[ $slug ] ?? ucwords( str_replace( '_', ' ', $slug ) );
}

/**
 * Returns project status slugs mapped to translated labels.
 *
 * @return array Status slug to label pairs.
 */
function mankai_get_project_status_options() {
	return array(
		'active'         => __( 'Active', 'mankai-crm' ),
		'in_development' => __( 'In Development', 'mankai-crm' ),
		'in_review'      => __( 'In Review', 'mankai-crm' ),
		'paused'         => __( 'Paused', 'mankai-crm' ),
		'paid'           => __( 'Paid', 'mankai-crm' ),
		'completed'      => __( 'Completed', 'mankai-crm' ),
		'canceled'       => __( 'Canceled', 'mankai-crm' ),
	);
}

/**
 * Returns the translated label for a project status slug.
 *
 * @param string $slug Raw or stored status.
 * @return string Translated label, Active for an empty slug, or a title-cased slug when unknown.
 */
function mankai_get_project_status_label( $slug ) {
	$slug = strtolower( sanitize_text_field( (string) $slug ) );
	if ( '' === $slug ) {
		return __( 'Active', 'mankai-crm' );
	}
	$map                = mankai_get_project_status_options();
	$map['cancelled']   = __( 'Cancelled', 'mankai-crm' );
	$map['in_progress'] = __( 'In Progress', 'mankai-crm' );
	$map['in-progress'] = __( 'In Progress', 'mankai-crm' );
	return $map[ $slug ] ?? ucwords( str_replace( array( '_', '-' ), ' ', $slug ) );
}

/**
 * Returns the translated label for a conversation status slug.
 *
 * @param string $slug Status slug.
 * @return string Translated label, or a title-cased slug when unknown.
 */
function mankai_get_comm_status_label( $slug ) {
	static $map = null;
	if ( null === $map ) {
		$map = array(
			'open'           => __( 'Open', 'mankai-crm' ),
			'snoozed'        => __( 'Snoozed', 'mankai-crm' ),
			'closed'         => _x( 'Closed', 'conversation status: closed', 'mankai-crm' ),
			'archived'       => __( 'Archived', 'mankai-crm' ),
			'spam'           => __( 'Spam', 'mankai-crm' ),
			'new_inquiry'    => __( 'New Inquiry', 'mankai-crm' ),
			'needs_reply'    => __( 'Needs Reply', 'mankai-crm' ),
			'waiting_client' => __( 'Waiting on Client', 'mankai-crm' ),
			'follow_up'      => __( 'Follow Up', 'mankai-crm' ),
		);
	}
	return $map[ $slug ] ?? ucwords( str_replace( '_', ' ', (string) $slug ) );
}

/**
 * Compact urgency label for an inbox thread/conversation status.
 *
 * @param string $status Status slug.
 * @return array{key:string,label:string} key: hot|wait|soft|muted
 */
function mankai_crm_ux_contact_row_urgency( $status ) {
	$status = sanitize_key( (string) $status );
	if ( 'open' === $status ) {
		return array(
			'key'   => 'hot',
			'label' => __( 'Open', 'mankai-crm' ),
		);
	}
	if ( 'snoozed' === $status ) {
		return array(
			'key'   => 'soft',
			'label' => __( 'Snoozed', 'mankai-crm' ),
		);
	}
	if ( in_array( $status, array( 'waiting_on_you', 'needs_reply', 'new_inquiry' ), true ) ) {
		$labels = array(
			'waiting_on_you' => __( 'Needs you', 'mankai-crm' ),
			'needs_reply'    => __( 'Needs you', 'mankai-crm' ),
			'new_inquiry'    => __( 'New', 'mankai-crm' ),
		);
		return array(
			'key'   => 'hot',
			'label' => $labels[ $status ] ?? __( 'Needs you', 'mankai-crm' ),
		);
	}
	if ( in_array( $status, array( 'follow_up' ), true ) ) {
		return array(
			'key'   => 'soft',
			'label' => __( 'Follow up', 'mankai-crm' ),
		);
	}
	if ( in_array( $status, array( 'waiting_on_client', 'waiting_client' ), true ) ) {
		return array(
			'key'   => 'wait',
			'label' => __( 'Waiting', 'mankai-crm' ),
		);
	}
	return array(
		'key'   => 'muted',
		'label' => function_exists( 'mankai_get_comm_status_label' ) ? mankai_get_comm_status_label( $status ) : $status,
	);
}

/**
 * Compact when-label for a contact row timestamp.
 *
 * @param int $ts Unix timestamp.
 * @return string
 */
function mankai_crm_ux_contact_row_when( $ts ) {
	$ts = absint( $ts );
	if ( $ts < 1 ) {
		return '';
	}
	// $ts is a real (UTC) timestamp, so the age is against time() and wp_date() puts it in the studio's timezone.
	$age = max( 0, time() - $ts );
	if ( $age < DAY_IN_SECONDS ) {
		return mankai_portal_client_date( 'time', $ts );
	}
	if ( $age < 6 * DAY_IN_SECONDS ) {
		return mankai_portal_client_date( 'weekday_time', $ts );
	}
	return mankai_portal_client_date( 'short', $ts );
}

/**
 * Resolve the best active inbox thread for a contact.
 *
 * @param string $email   Contact email.
 * @param int    $user_id Linked WP user ID (0 if none).
 * @return array{
 *   url:string,
 *   status:string,
 *   urgency_key:string,
 *   urgency_label:string,
 *   who:string,
 *   snippet:string,
 *   when:string,
 *   ts:int
 * }|null
 */
function mankai_crm_ux_get_contact_row_data( $email, $user_id = 0 ) {
	$email   = sanitize_email( (string) $email );
	$user_id = absint( $user_id );
	if ( ( ! $email || ! is_email( $email ) ) && $user_id < 1 ) {
		return null;
	}
	if ( ! function_exists( 'mankai_conv_recent_for_context' ) ) {
		return null;
	}

	$rows = array();
	if ( $user_id > 0 ) {
		$rows = mankai_conv_recent_for_context( 'user', $user_id, 5 );
	}
	if ( ! $rows && $email && function_exists( 'mankai_contact_ids_by_email' ) ) {
		foreach ( mankai_contact_ids_by_email( $email ) as $cid ) {
			$rows = array_merge( $rows, mankai_conv_recent_for_context( 'contact', (int) $cid, 5 ) );
		}
	}
	if ( ! $rows ) {
		return null;
	}

	$closed  = array( 'closed', 'archived' );
	$best    = null;
	$best_ts = 0;
	foreach ( $rows as $row ) {
		$st = sanitize_key( (string) ( $row['status'] ?? '' ) );
		if ( in_array( $st, $closed, true ) ) {
			continue;
		}
		$ts   = 0;
		$last = (string) ( $row['last_ts'] ?? '' );
		if ( $last ) {
			$parsed = strtotime( $last . ' UTC' );
			$ts     = $parsed ? (int) $parsed : 0;
		}
		if ( $ts >= $best_ts ) {
			$best_ts = $ts;
			$best    = $row;
		}
	}
	if ( ! is_array( $best ) ) {
		return null;
	}

	$status      = sanitize_key( (string) ( $best['status'] ?? 'open' ) );
	$url         = (string) ( $best['url'] ?? '' );
	$snippet     = (string) ( $best['preview'] ?? '' );
	$who         = __( 'Them', 'mankai-crm' );
	$last_client = (string) ( $best['last_client_at'] ?? '' );
	$last_line   = (string) ( $best['last_message_at'] ?? ( $best['last_staff_at'] ?? '' ) ); // Theirs only when it is their last message; automatic lines are the studio's.
	if ( $last_line && ( ! $last_client || $last_line > $last_client ) ) {
		$who = __( 'You', 'mankai-crm' );
	}

	$urg = mankai_crm_ux_contact_row_urgency( $status );

	return array(
		'url'           => $url,
		'status'        => $status,
		'urgency_key'   => $urg['key'],
		'urgency_label' => $urg['label'],
		'who'           => $who,
		'snippet'       => wp_trim_words( $snippet, 14, '…' ),
		'when'          => mankai_crm_ux_contact_row_when( $best_ts ),
		'ts'            => $best_ts,
	);
}

/**
 * Best inbox URL for a contact: active conversation when found, otherwise inbox search.
 *
 * @param string $email   Contact email.
 * @param int    $user_id Linked WP user ID.
 * @return string
 */
function mankai_crm_ux_get_inbox_conversation_url( $email, $user_id = 0 ) {
	$email   = sanitize_email( (string) $email );
	$user_id = absint( $user_id );
	$data    = mankai_crm_ux_get_contact_row_data( $email, $user_id );
	if ( is_array( $data ) && ! empty( $data['url'] ) ) {
		return (string) $data['url'];
	}

	if ( $email && is_email( $email ) && function_exists( 'mankai_conv_staff_list_url' ) ) {
		return mankai_conv_staff_list_url( array( 'cp_conv_search' => $email ) );
	}
	if ( function_exists( 'mankai_conv_staff_list_url' ) ) {
		return mankai_conv_staff_list_url();
	}
	return function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'conversations' ) : '';
}

/**
 * Render a thin inbox contact row under notes (client + lead profiles).
 *
 * @param string $email        Contact email.
 * @param int    $user_id      Linked user ID.
 * @param string $contact_name Optional display name (unused in thin row; reserved).
 * @return void
 */
function mankai_crm_ux_render_contact_row( $email, $user_id = 0, $contact_name = '' ) {
	unset( $contact_name );
	$email     = sanitize_email( (string) $email );
	$user_id   = absint( $user_id );
	$comm_base = function_exists( 'mankai_conv_staff_list_url' )
		? mankai_conv_staff_list_url()
		: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'conversations' ) : '' );
	$data      = mankai_crm_ux_get_contact_row_data( $email, $user_id );

	if ( ! $data || empty( $data['url'] ) ) {
		$empty_url = $comm_base;
		if ( $email && is_email( $email ) && function_exists( 'mankai_conv_staff_list_url' ) ) {
			$empty_url = mankai_conv_staff_list_url( array( 'cp_conv_search' => $email ) );
		}
		echo '<a class="cp-up-contact-row cp-up-contact-row--empty" href="' . esc_url( $empty_url ) . '">';
		echo '<span class="cp-up-contact-row__who">' . esc_html__( 'Inbox', 'mankai-crm' ) . '</span>';
		echo '<span class="cp-up-contact-row__snip">' . esc_html__( 'No active conversation', 'mankai-crm' ) . '</span>';
		echo '</a>';
		return;
	}

	$cls = 'cp-up-contact-row cp-up-contact-row--' . sanitize_html_class( (string) $data['urgency_key'] );
	echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $data['url'] ) . '">';
	echo '<span class="cp-up-contact-row__urg">' . esc_html( (string) $data['urgency_label'] ) . '</span>';
	echo '<span class="cp-up-contact-row__who">' . esc_html( (string) $data['who'] ) . '</span>';
	if ( ! empty( $data['snippet'] ) ) {
		echo '<span class="cp-up-contact-row__snip">' . esc_html( (string) $data['snippet'] ) . '</span>';
	}
	if ( ! empty( $data['when'] ) ) {
		echo '<span class="cp-up-contact-row__when">' . esc_html( (string) $data['when'] ) . '</span>';
	}
	echo '</a>';
}


/**
 * A quote status's label. The one list lives with the quotes
 * (mankai_quote_status_labels(), features/quotes/status.php).
 *
 * @param string $slug Status key.
 * @return string
 */
function mankai_get_quote_status_label( $slug ) {
	if ( function_exists( 'mankai_quote_status_label' ) ) {
		return mankai_quote_status_label( (string) $slug );
	}
	return ucwords( str_replace( '_', ' ', (string) $slug ) );
}

/**
 * Returns the translated label for a payment status slug.
 *
 * @param string $slug Status slug.
 * @return string Translated label, a title-cased slug, or a dash when empty.
 */
function mankai_get_payment_status_label( $slug ) {
	static $map = null;
	if ( null === $map ) {
		$map = array(
			'paid'               => __( 'Paid', 'mankai-crm' ),
			'pending'            => __( 'Pending', 'mankai-crm' ),
			'failed'             => __( 'Failed', 'mankai-crm' ),
			'refunded'           => __( 'Refunded', 'mankai-crm' ),
			'partially_refunded' => __( 'Partially Refunded', 'mankai-crm' ),
			'canceled'           => __( 'Canceled', 'mankai-crm' ),
			'cancelled'          => __( 'Cancelled', 'mankai-crm' ),
			'processing'         => __( 'Processing', 'mankai-crm' ),
			'completed'          => __( 'Completed', 'mankai-crm' ),
		);
	}
	$slug = sanitize_key( (string) $slug );
	return $map[ $slug ] ?? ( $slug ? ucwords( str_replace( '_', ' ', $slug ) ) : '-' );
}

/**
 * Returns the translated label for a payment type slug.
 *
 * @param string $slug Payment type slug.
 * @return string Translated label, a title-cased slug, or a dash when empty.
 */
function mankai_get_payment_type_label( $slug ) {
	static $map = null;
	if ( null === $map ) {
		$map = array(
			'retainer'       => __( 'Retainer', 'mankai-crm' ),
			'balance'        => __( 'Balance', 'mankai-crm' ),
			'installment'    => __( 'Installment', 'mankai-crm' ),
			'full_payment'   => __( 'Full Payment', 'mankai-crm' ),
			'deposit'        => __( 'Deposit', 'mankai-crm' ),
			'milestone'      => __( 'Milestone', 'mankai-crm' ),
			'partial'        => __( 'Partial', 'mankai-crm' ),
			'finance_charge' => __( 'Payment Plan Fee', 'mankai-crm' ),
			'adjustment'     => __( 'Adjustment', 'mankai-crm' ),
			'refund'         => __( 'Refund', 'mankai-crm' ),
			'gift_card'      => __( 'Gift Card', 'mankai-crm' ),
			'coupon'         => __( 'Coupon', 'mankai-crm' ),
		);
	}
	$slug = sanitize_key( (string) $slug );
	return $map[ $slug ] ?? ( $slug ? ucwords( str_replace( '_', ' ', $slug ) ) : '-' );
}

/**
 * Returns the translated label for a gallery status slug.
 *
 * @param string $slug Status slug.
 * @return string Translated label, or a title-cased slug when unknown. An empty slug gives Draft.
 */
function mankai_get_gallery_status_label( $slug ) {
	$map  = array(
		'draft'     => __( 'Draft', 'mankai-crm' ),
		'published' => __( 'Published', 'mankai-crm' ),
		'delivered' => __( 'Delivered', 'mankai-crm' ),
		'locked'    => __( 'Locked', 'mankai-crm' ),
		'archived'  => __( 'Archived', 'mankai-crm' ),
		'pending'   => __( 'Pending', 'mankai-crm' ),
	);
	$slug = sanitize_key( (string) $slug );
	return $map[ $slug ] ?? ucwords( str_replace( '_', ' ', $slug ?: 'draft' ) );
}

/**
 * Returns the display label for a session type key.
 *
 * @param string $key Session type key.
 * @return string Configured label, a title-cased key, or an empty string when the key is empty.
 */
function mankai_get_session_type_label( $key ) {
	if ( ! $key ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings  = mankai_portal_get_portal_foundation_settings();
		$st_config = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
		foreach ( $st_config as $st ) {
			if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $key ) {
				$lab = sanitize_text_field( (string) ( $st['label'] ?? '' ) );
				if ( '' !== $lab ) {
					return $lab;
				}
			}
		}
	}
	return ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) );
}

/**
 * Whether a session expects a signed contract (drives "needs attention" nags).
 *
 * Formerly mirrored a project-level check that was removed with the projects
 * feature (audit A6-48). A session inherits its requirement from its session type's
 * `contract_required` flag. Per-session `contract_required` meta is ignored
 * so the session type is the only switch. Sessions whose type does not
 * require a contract must never surface as "contract still needs a signature".
 *
 * @param int $session_id Session post ID.
 * @return bool True when a contract should be tracked for this session.
 */
function mankai_portal_session_is_contract_required( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return false;
	}

	$type_key = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	if ( '' === $type_key || ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return false;
	}

	$settings = mankai_portal_get_portal_foundation_settings();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $st ) {
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) === $type_key ) {
			return ! empty( $st['contract_required'] );
		}
	}

	return false;
}

// Removed (audit A6-48): cp_get_comm_source_label() - no references.

/**
 * Human-readable label for lead `source` meta (not raw slugs or bare URLs).
 *
 * @param string $raw Value from lead row / post meta.
 * @return string Translated or formatted label for display.
 */
function mankai_get_lead_source_label( $raw ) {
	$raw = is_string( $raw ) ? trim( $raw ) : '';
	if ( '' === $raw ) {
		return __( 'Intake form', 'mankai-crm' );
	}

	if ( preg_match( '#\Ahttps?://#i', $raw ) ) {
		$url = esc_url_raw( $raw );
		if ( $url && filter_var( $url, FILTER_VALIDATE_URL ) ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			if ( '' !== $host ) {
				return sprintf(
					/* translators: %s: hostname the visitor came from */
					__( 'Website (%s)', 'mankai-crm' ),
					$host
				);
			}
			return __( 'Website', 'mankai-crm' );
		}
	}

	$key = sanitize_key( $raw );
	$map = array(
		'contact_form'              => __( 'Contact form', 'mankai-crm' ),
		'intake_form'               => __( 'Intake form', 'mankai-crm' ),
		'booking_form'              => __( 'Booking form', 'mankai-crm' ),
		'support_form'              => __( 'Support form', 'mankai-crm' ),
		'admin-native-session-form' => __( 'Admin (session form)', 'mankai-crm' ),
		'admin_upload'              => __( 'Admin upload', 'mankai-crm' ),
		'communications_thread'     => __( 'Inbox thread', 'mankai-crm' ),
		'clients_add_page'          => __( 'Clients - add client', 'mankai-crm' ),
		'users_page'                => __( 'Clients hub', 'mankai-crm' ),
		'communications_email'      => __( 'Inbox', 'mankai-crm' ),
		'email'                     => __( 'Email', 'mankai-crm' ),
		'email_event'               => __( 'Automated email', 'mankai-crm' ),
		'imap_sync'                 => __( 'Email sync', 'mankai-crm' ),
		'manual'                    => __( 'Manual', 'mankai-crm' ),
		'booking_addon'             => __( 'Booking', 'mankai-crm' ),
		'document_sent'             => __( 'Document sent', 'mankai-crm' ),
		'document_signed'           => __( 'Document signed', 'mankai-crm' ),
	);

	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}

	if ( preg_match( '/^[a-z0-9_-]+$/i', $raw ) ) {
		return ucwords( str_replace( array( '_', '-' ), ' ', strtolower( $raw ) ) );
	}

	return sanitize_text_field( $raw );
}

/**
 * Returns the translated label for a print order status slug.
 *
 * @param string $slug Status slug.
 * @return string Translated label, or a title-cased slug when unknown.
 */
function mankai_get_print_order_status_label( $slug ) {
	$map = array(
		'pending'       => __( 'Pending', 'mankai-crm' ),
		'paid'          => __( 'Paid', 'mankai-crm' ),
		'processing'    => __( 'Processing', 'mankai-crm' ),
		'printing'      => __( 'Printing', 'mankai-crm' ),
		'ready_to_ship' => __( 'Ready to ship', 'mankai-crm' ),
		'pickup'        => __( 'Ready for pickup', 'mankai-crm' ),
		'shipped'       => __( 'Shipped', 'mankai-crm' ),
		'delivered'     => __( 'Delivered', 'mankai-crm' ),
		'cancelled'     => __( 'Cancelled', 'mankai-crm' ),
	);
	return $map[ $slug ] ?? ucwords( str_replace( '_', ' ', (string) $slug ) );
}

/**
 * Client-facing print order status: lab-level stages collapse into the
 * simple stepper vocabulary clients already know.
 *
 * @param string $slug Stored status slug.
 * @return string Client-facing slug (paid|processing|shipped|delivered|pending|cancelled).
 */
function mankai_get_print_order_client_status( $slug ) {
	$map = array(
		'printing'      => 'processing',
		'ready_to_ship' => 'processing',
		'pickup'        => 'shipped',
	);
	return $map[ $slug ] ?? (string) $slug;
}

/**
 * Returns print order status slugs mapped to translated labels.
 *
 * @return array Status slug to label pairs.
 */
function mankai_get_print_order_statuses_translated() {
	$out = array();
	if ( defined( 'MANKAI_PRINT_ORDER_STATUSES' ) ) {
		foreach ( array_keys( MANKAI_PRINT_ORDER_STATUSES ) as $k ) {
			$out[ $k ] = mankai_get_print_order_status_label( $k );
		}
	}
	return $out;
}
