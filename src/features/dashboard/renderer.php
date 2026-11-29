<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/modules.php';

/**
 * Mankai CRM - Admin Dashboard
 *
 * The default landing page when clicking on the Mankai CRM menu.
 * Shows a mode-aware overview: stats, upcoming calendar events, quick links.
 */
function mankai_portal_admin_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}

	$mods          = function_exists( 'mankai_dashboard_work_modules' )
		? mankai_dashboard_work_modules()
		: array( 'sessions' => false );
	$show_sessions = ! empty( $mods['sessions'] );
	$portal_url    = function_exists( 'mankai_portal_get_dashboard_url' ) ? mankai_portal_get_dashboard_url() : home_url( '/account/' );

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$payment_cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';

	$session_total  = $show_sessions ? (int) wp_count_posts( $session_cpt )->publish : 0;
	$total_payments = (int) wp_count_posts( $payment_cpt )->publish;
	$total_primary  = $session_total;

	$primary_cpt   = $session_cpt;
	$primary_label = __( 'Sessions', 'mankai-crm' );

	// ── Onboarding banner (dismissible) ─────────────────────
	$onboard_key = 'mankai_portal_onboard_dismissed';
	if ( isset( $_GET['mankai_dismiss_onboard'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'mankai_dismiss_onboard' ) ) {
		update_option( $onboard_key, '1', false );
	}
	$wizard_done  = get_option( MANKAI_PORTAL_OPT_WIZARD_DONE, '' );
	$show_onboard = ( '1' === (string) $wizard_done && ! get_option( $onboard_key ) && $total_primary < 1 );
	if ( $show_onboard ) {
		$dismiss_url = wp_nonce_url( add_query_arg( 'mankai_dismiss_onboard', '1' ), 'mankai_dismiss_onboard' );
		$help_url    = admin_url( 'admin.php?page=mankai-crm-menu-help' );
		$found_url   = admin_url( 'admin.php?page=mankai-crm-menu-setup' );
		echo '<div style="background:linear-gradient(135deg,#0a0a0a 0%,#1a1a2e 100%);border-radius:14px;padding:28px 32px;margin-bottom:24px;color:#fff;position:relative;">';
		echo '<a href="' . esc_url( $dismiss_url ) . '" style="position:absolute;top:14px;right:18px;color:rgba(255,255,255,.5);font-size:18px;text-decoration:none;line-height:1;" title="' . esc_attr__( 'Dismiss', 'mankai-crm' ) . '">&times;</a>';
		echo '<h2 style="margin:0 0 8px;font-size:20px;font-weight:800;color:#fff;">' . esc_html__( 'Welcome to Mankai CRM', 'mankai-crm' ) . '</h2>';
		echo '<p style="margin:0 0 18px;font-size:14px;color:rgba(255,255,255,.7);max-width:600px;">' . esc_html__( 'Your setup is complete. Here are the next steps to get your first client onboarded:', 'mankai-crm' ) . '</p>';
		echo '<div style="display:flex;gap:10px;flex-wrap:wrap;">';
		echo '<a href="' . esc_url( mankai_admin_portal_url( 'sessions', array( 'cp_add_session' => '1' ) ) ) . '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 20px;background:#fff;color:#0a0a0a;border-radius:8px;font-size:13px;font-weight:700;text-decoration:none;">' . esc_html__( 'Create your first session', 'mankai-crm' ) . ' &rarr;</a>';
		echo '<a href="' . esc_url( $found_url ) . '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 20px;background:rgba(255,255,255,.12);color:#fff;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;">' . esc_html__( 'Review settings', 'mankai-crm' ) . '</a>';
		echo '<a href="' . esc_url( $help_url ) . '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 20px;background:rgba(255,255,255,.12);color:#fff;border-radius:8px;font-size:13px;font-weight:600;text-decoration:none;">' . esc_html__( 'Help Center', 'mankai-crm' ) . '</a>';
		echo '</div>';
		echo '</div>';
	}

	// Recent sessions.
	$recent_primary = get_posts(
		array(
			'post_type'      => $primary_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	// Upcoming calendar events (next 30 days).
	$calendar_events = array();
	// A5-10: date() reads PHP's server timezone, not the site's. On a server
	// left at UTC with a site in a US timezone, $today ran ahead of the local
	// calendar through the evening, so sessions scheduled for the local "today"
	// fell outside the BETWEEN window and vanished from this widget until the
	// server date caught up. mankai_portal_local_ymd_plus_days() is the documented
	// wp_timezone()-based helper for exactly this (src/shared/civil-date.php).
	$today     = function_exists( 'mankai_portal_local_ymd_plus_days' )
		? mankai_portal_local_ymd_plus_days( 0 )
		: wp_date( 'Y-m-d' );
	$next_week = function_exists( 'mankai_portal_local_ymd_plus_days' )
		? mankai_portal_local_ymd_plus_days( 30 )
		: wp_date( 'Y-m-d', time() + ( 30 * DAY_IN_SECONDS ) );
	$cal_query = new WP_Query(
		array(
			'post_type'      => $primary_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 8,
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => 'mankai_session_date',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_date',
					'value'   => array( $today, $next_week ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);
	foreach ( $cal_query->posts as $ev ) {
		$calendar_events[] = array(
			'id'     => $ev->ID,
			'title'  => $ev->post_title,
			'date'   => (string) get_post_meta( $ev->ID, 'mankai_session_date', true ),
			'status' => function_exists( 'mankai_portal_session_status_display_slug' )
				? mankai_portal_session_status_display_slug( (string) get_post_meta( $ev->ID, 'mankai_session_status', true ) )
				: (string) get_post_meta( $ev->ID, 'mankai_session_status', true ),
			'type'   => (string) get_post_meta( $ev->ID, 'mankai_session_type', true ),
		);
	}
	wp_reset_postdata();

	// ── Recent payments ─────────────────────────────────────
	$recent_payments = get_posts(
		array(
			'post_type'      => $payment_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$quick_links_primary = array(
		array(
			'label' => __( 'Sessions', 'mankai-crm' ),
			'icon'  => 'dashicons-camera',
			'url'   => mankai_admin_portal_url( 'sessions' ),
		),
		array(
			'label' => __( 'Add Session', 'mankai-crm' ),
			'icon'  => 'dashicons-plus-alt',
			'url'   => mankai_admin_portal_url( 'sessions', array( 'cp_add_session' => '1' ) ),
		),
		array(
			'label' => __( 'Galleries', 'mankai-crm' ),
			'icon'  => 'dashicons-format-gallery',
			'url'   => mankai_admin_portal_url( 'galleries' ),
		),
		array(
			'label' => __( 'Print Shop', 'mankai-crm' ),
			'icon'  => 'dashicons-cart',
			'url'   => mankai_admin_portal_url( 'print-orders' ),
		),
		array(
			'label' => __( 'Calendar', 'mankai-crm' ),
			'icon'  => 'dashicons-calendar-alt',
			'url'   => mankai_admin_portal_url( 'calendar' ),
		),
		array(
			'label' => __( 'Session Types', 'mankai-crm' ),
			'icon'  => 'dashicons-tag',
			'url'   => mankai_admin_portal_url( 'session-types' ),
		),
		array(
			'label' => __( 'Forms', 'mankai-crm' ),
			'icon'  => 'dashicons-feedback',
			'url'   => mankai_admin_portal_url( 'forms' ),
		),
	);

	$quick_links_shared = array(
		array(
			'label' => __( 'Invoices', 'mankai-crm' ),
			'icon'  => 'dashicons-money-alt',
			'url'   => mankai_admin_portal_url( 'invoices' ),
		),
		array(
			'label' => __( 'Payment Records', 'mankai-crm' ),
			'icon'  => 'dashicons-money-alt',
			'url'   => mankai_admin_portal_url( 'payment-records' ),
		),
		array(
			'label' => __( 'Expense Records', 'mankai-crm' ),
			'icon'  => 'dashicons-cart',
			'url'   => mankai_admin_portal_url( 'expenses' ),
		),
		array(
			'label' => __( 'Gift Cards', 'mankai-crm' ),
			'icon'  => 'dashicons-tickets-alt',
			'url'   => mankai_admin_portal_url( 'gift-cards' ),
		),
		array(
			'label' => __( 'Coupons', 'mankai-crm' ),
			'icon'  => 'dashicons-tag',
			'url'   => mankai_admin_portal_url( 'coupons' ),
		),
		array(
			'label' => __( 'Email Customizer', 'mankai-crm' ),
			'icon'  => 'dashicons-email-alt',
			'url'   => mankai_admin_portal_url( 'email-customizer' ),
		),
		array(
			'label' => __( 'Workflows', 'mankai-crm' ),
			'icon'  => 'dashicons-randomize',
			'url'   => mankai_admin_portal_url( 'workflows' ),
		),
		array(
			'label' => __( 'Login Page', 'mankai-crm' ),
			'icon'  => 'dashicons-admin-users',
			'url'   => admin_url( 'admin.php?page=mankai-crm-menu-login' ),
		),
		array(
			'label' => __( 'Setup Wizard', 'mankai-crm' ),
			'icon'  => 'dashicons-admin-settings',
			'url'   => admin_url( 'admin.php?page=mankai-crm-menu-setup' ),
		),
		array(
			'label' => __( 'Help Center', 'mankai-crm' ),
			'icon'  => 'dashicons-sos',
			'url'   => admin_url( 'admin.php?page=mankai-crm-menu-help' ),
		),
		array(
			'label'   => __( 'See client experience', 'mankai-crm' ),
			'icon'    => 'dashicons-external',
			'url'     => $portal_url,
			'new_tab' => true,
		),
	);

	?>
	<div class="wrap cp-admin-wrap cp-admin-dashboard">
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:20px;">
			<div>
				<h1 style="font-size:22px;font-weight:700;color:var(--cpa-text);margin:0 0 4px;">
					Mankai CRM
				</h1>
				<p style="margin:0;font-size:13px;color:var(--cpa-text-muted);"><?php echo esc_html__( 'Overview of your client portal account.', 'mankai-crm' ); ?></p>
			</div>
			<div style="display:flex;gap:8px;align-items:center;">
				<a href="<?php echo esc_url( $portal_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr__( 'Preview the client portal (opens in a new tab)', 'mankai-crm' ); ?>">
					<span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;margin-right:4px;"></span><?php echo esc_html__( 'See client experience', 'mankai-crm' ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'mankai-crm' ); ?></span>
				</a>
				<a href="<?php echo esc_url( mankai_admin_portal_url( 'sessions', array( 'cp_add_session' => '1' ) ) ); ?>" class="crm-btn crm-btn--primary crm-btn--sm">+ <?php echo esc_html__( 'Add Session', 'mankai-crm' ); ?></a>
			</div>
		</div>

		<?php // ── Top Stats ─────────────────────────────────────────── ?>
		<div class="cp-admin-kpi-grid" style="margin-bottom:16px;">
			<?php if ( $show_sessions ) : ?>
			<a href="<?php echo esc_url( mankai_admin_portal_url( 'sessions' ) ); ?>" class="cp-admin-dash-stat">
				<span class="cp-admin-dash-stat__label"><?php echo esc_html__( 'Sessions', 'mankai-crm' ); ?></span>
				<span class="cp-admin-dash-stat__value"><?php echo esc_html( (string) $session_total ); ?></span>
				<span class="cp-admin-dash-stat__sub"><?php echo esc_html__( 'Total active', 'mankai-crm' ); ?></span>
			</a>
			<?php endif; ?>
			<a href="<?php echo esc_url( mankai_admin_portal_url( 'payment-records' ) ); ?>" class="cp-admin-dash-stat">
				<span class="cp-admin-dash-stat__label"><?php echo esc_html__( 'Payments', 'mankai-crm' ); ?></span>
				<span class="cp-admin-dash-stat__value"><?php echo esc_html( (string) $total_payments ); ?></span>
				<span class="cp-admin-dash-stat__sub"><?php echo esc_html__( 'Recorded', 'mankai-crm' ); ?></span>
			</a>
			<a href="<?php echo esc_url( mankai_admin_portal_url( 'payment-records' ) ); ?>" class="cp-admin-dash-stat">
				<span class="cp-admin-dash-stat__label"><?php echo esc_html__( 'Past due', 'mankai-crm' ); ?></span>
				<span class="cp-admin-dash-stat__value"><?php
					$overdue = mankai_workspace_invoices_overdue_count();
					echo esc_html( (string) $overdue );
				?></span>
				<span class="cp-admin-dash-stat__sub" style="color:<?php echo $overdue > 0 ? 'var(--cpa-danger)' : 'var(--cpa-success)'; ?>;"><?php echo $overdue > 0 ? esc_html__( 'Overdue accounts', 'mankai-crm' ) : esc_html__( 'All current', 'mankai-crm' ); ?></span>
			</a>
			<a href="<?php echo esc_url( mankai_admin_portal_url( 'gift-cards' ) ); ?>" class="cp-admin-dash-stat">
				<span class="cp-admin-dash-stat__label"><?php echo esc_html__( 'Portal', 'mankai-crm' ); ?></span>
				<span class="cp-admin-dash-stat__value" style="font-size:16px;">
					<span class="dashicons dashicons-admin-links" style="font-size:22px;width:22px;height:22px;color:var(--cpa-text-muted);vertical-align:middle;"></span>
				</span>
				<span class="cp-admin-dash-stat__sub"><?php echo esc_html__( 'Gift Cards & Coupons', 'mankai-crm' ); ?></span>
			</a>
		</div>

		<div class="cp-admin-dashboard-grid">

			<?php // ── Recent sessions ──────── ?>
			<div class="cp-admin-card">
				<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
					<h2 class="cp-admin-card__title" style="margin:0;"><?php echo esc_html__( 'Recent Sessions', 'mankai-crm' ); ?></h2>
					<a href="<?php echo esc_url( mankai_admin_portal_url( 'sessions' ) ); ?>" class="crm-btn crm-btn--sm crm-btn--outline"><?php echo esc_html__( 'View All', 'mankai-crm' ); ?></a>
				</div>
				<?php if ( empty( $recent_primary ) ) : ?>
					<p style="font-size:13px;color:var(--cpa-text-muted);margin:0;"><?php echo esc_html__( 'No sessions yet.', 'mankai-crm' ); ?></p>
				<?php else : ?>
				<div class="cp-admin-table-responsive">
				<table class="cp-admin-table" style="margin:0;">
					<thead><tr>
						<th scope="col"><?php echo mankai_portal_admin_table_th_inner( 'session', $primary_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
						<th scope="col" class="cp-admin-col-status"><?php echo mankai_portal_admin_table_th_inner( 'status', __( 'Status', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
						<th scope="col"><?php echo mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $recent_primary as $item ) :
						$status_key = get_post_meta( $item->ID, 'mankai_session_status', true );
						$status_key = $status_key ?: 'booked';
						$status_lbl = mankai_get_session_status_label( $status_key );
						$edit_url   = mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => $item->ID ) );
						?>
					<tr>
						<td><a href="<?php echo esc_url( $edit_url ); ?>" class="cp-admin-project-name" style="font-weight:600;"><?php echo esc_html( $item->post_title ); ?></a></td>
						<td><span class="cp-admin-status cp-admin-status--<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( $status_lbl ); ?></span></td>
						<td style="white-space:nowrap;color:var(--cpa-text-muted);font-size:12px;"><?php echo esc_html( mankai_portal_client_date_wall( 'short_year', strtotime( $item->post_date ) ) ); ?></td>
					</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php endif; ?>
			</div>

			<?php // ── Calendar / Upcoming ─────────────────────────────── ?>
			<div class="cp-admin-card">
				<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
					<h2 class="cp-admin-card__title" style="margin:0;"><?php echo esc_html__( 'Upcoming Sessions', 'mankai-crm' ); ?></h2>
					<a href="<?php echo esc_url( mankai_admin_portal_url( 'calendar' ) ); ?>" class="crm-btn crm-btn--sm crm-btn--outline"><?php echo esc_html__( 'Calendar', 'mankai-crm' ); ?></a>
				</div>
				<?php if ( empty( $calendar_events ) ) : ?>
					<p style="font-size:13px;color:var(--cpa-text-muted);margin:0;"><?php echo esc_html__( 'No upcoming sessions in the next 30 days.', 'mankai-crm' ); ?></p>
				<?php else : ?>
				<div class="cp-admin-dash-cal-list">
				<?php
				foreach ( $calendar_events as $ev ) :
					// A5-10: read the stored civil date, anchor it at local noon
					// and render with wp_date(), so neither strtotime() nor date()
					// can move the tile onto a neighbouring day on a server whose
					// timezone differs from the site's.
					$ev_ymd  = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
						? mankai_portal_normalize_stored_civil_ymd( $ev['date'] )
						: '';
					$ev_dt   = ( '' !== $ev_ymd )
						? DateTimeImmutable::createFromFormat( 'Y-m-d', $ev_ymd, wp_timezone() )
						: false;
						$date_ts = $ev_dt ? $ev_dt->setTime( 12, 0 )->getTimestamp() : 0;
						$day_num = $date_ts ? mankai_portal_client_date( 'day_number', $date_ts ) : '-';
						$mon_str = $date_ts ? mankai_portal_client_date( 'month_abbr', $date_ts ) : '';
					$ev_link = mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => (int) $ev['id'] ) );
					?>
				<div class="cp-admin-dash-cal-item">
					<div class="cp-admin-dash-cal-date">
						<div class="cp-admin-dash-cal-date__day"><?php echo esc_html( $day_num ); ?></div>
						<div class="cp-admin-dash-cal-date__mon"><?php echo esc_html( $mon_str ); ?></div>
					</div>
					<div class="cp-admin-dash-cal-info">
						<div class="cp-admin-dash-cal-info__title"><a href="<?php echo esc_url( $ev_link ); ?>" style="color:var(--cpa-text);text-decoration:none;"><?php echo esc_html( $ev['title'] ); ?></a></div>
						<div class="cp-admin-dash-cal-info__meta"><?php if ( $ev['type'] ) echo esc_html( mankai_get_session_type_label( $ev['type'] ) ); ?></div>
					</div>
					<?php if ( $ev['status'] ) : ?>
					<span class="cp-admin-status cp-admin-status--<?php echo esc_attr( $ev['status'] ); ?>"><?php echo esc_html( mankai_get_session_status_label( $ev['status'] ) ); ?></span>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</div>

		</div>

		<?php // ── Recent Payments ──────────────────────────────────── ?>
		<div class="cp-admin-card" style="margin-bottom:16px;">
			<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
				<h2 class="cp-admin-card__title" style="margin:0;"><?php echo esc_html__( 'Recent Payments', 'mankai-crm' ); ?></h2>
				<a href="<?php echo esc_url( mankai_admin_portal_url( 'payment-records' ) ); ?>" class="crm-btn crm-btn--sm crm-btn--outline"><?php echo esc_html__( 'Payment Records', 'mankai-crm' ); ?></a>
			</div>
			<?php if ( ! empty( $recent_payments ) ) : ?>
			<div class="cp-admin-table-responsive">
			<table class="cp-admin-table" style="margin:0;">
				<thead><tr>
					<th scope="col"><?php echo mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th scope="col"><?php echo mankai_portal_admin_table_th_inner( 'amount', __( 'Amount', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th scope="col" class="cp-admin-col-status"><?php echo mankai_portal_admin_table_th_inner( 'status', __( 'Status', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
					<th scope="col"><?php echo mankai_portal_admin_table_th_inner( 'txn', __( 'TXN', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner(). ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $recent_payments as $pay ) :
					$p_amount = mankai_portal_payment_get_net_applied_amount( $pay->ID );
					$p_cur    = strtoupper( (string) get_post_meta( $pay->ID, 'mankai_currency', true ) ) ? strtoupper( (string) get_post_meta( $pay->ID, 'mankai_currency', true ) ) : mankai_portal_get_default_currency();
					$p_cur    = function_exists( 'mankai_portal_admin_effective_display_currency' ) ? mankai_portal_admin_effective_display_currency( $p_cur ) : $p_cur;
					$p_status = sanitize_key( (string) get_post_meta( $pay->ID, 'mankai_payment_status', true ) );
					$p_txn    = (string) get_post_meta( $pay->ID, 'mankai_gateway_transaction_id', true );
					$p_date   = mankai_portal_client_date_wall( 'short_year', strtotime( $pay->post_date ) );
					?>
				<tr>
					<td style="white-space:nowrap;"><?php echo esc_html( $p_date ); ?></td>
					<td style="white-space:nowrap;font-weight:600;"><?php echo esc_html( $p_cur . ' ' . number_format( (float) $p_amount, 2 ) ); ?></td>
					<td><span class="cp-admin-status cp-admin-status--<?php echo esc_attr( $p_status ?: 'pending' ); ?>"><?php echo esc_html( $p_status ? ucfirst( $p_status ) : '-' ); ?></span></td>
					<td><code style="font-size:11px;"><?php echo esc_html( $p_txn ?: '-' ); ?></code></td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<?php else : ?>
			<p style="color:var(--cpa-text-muted);font-size:13px;margin:0;"><?php esc_html_e( 'No payments recorded yet.', 'mankai-crm' ); ?></p>
			<?php endif; ?>
		</div>

		<?php // ── Quick Links Grid ─────────────────────────────────── ?>
		<div class="cp-admin-card">
			<h2 class="cp-admin-card__title"><?php echo esc_html__( 'Quick Access', 'mankai-crm' ); ?></h2>
			<p style="font-size:12px;color:var(--cpa-text-muted);margin:-4px 0 14px;"><?php echo esc_html__( 'Jump to any section of your portal from here.', 'mankai-crm' ); ?></p>
			<div style="margin-bottom:10px;">
				<p style="font-size:11px;font-weight:700;color:var(--cpa-text-muted);margin:0 0 8px;"><?php echo esc_html__( 'Sessions & Content', 'mankai-crm' ); ?></p>
				<div class="cp-admin-dash-quick-links">
					<?php foreach ( $quick_links_primary as $link ) : ?>
					<a href="<?php echo esc_url( $link['url'] ); ?>" class="cp-admin-dash-quick-link">
						<span class="dashicons <?php echo esc_attr( $link['icon'] ); ?>"></span>
						<?php echo esc_html( $link['label'] ); ?>
					</a>
					<?php endforeach; ?>
				</div>
			</div>
			<hr style="border:0;border-top:1px solid var(--cpa-border-light);margin:16px 0;" />
			<div>
				<p style="font-size:11px;font-weight:700;color:var(--cpa-text-muted);margin:0 0 8px;"><?php echo esc_html__( 'Settings & Finance', 'mankai-crm' ); ?></p>
				<div class="cp-admin-dash-quick-links">
					<?php foreach ( $quick_links_shared as $link ) : ?>
					<?php
					$ql_url    = isset( $link['url'] ) ? (string) $link['url'] : '';
					$ql_newtab = ! empty( $link['new_tab'] )
						|| ( false !== strpos( $ql_url, 'http' ) && false === strpos( $ql_url, admin_url() ) );
					?>
					<a href="<?php echo esc_url( $ql_url ); ?>" class="cp-admin-dash-quick-link"<?php echo $ql_newtab ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
						<span class="dashicons <?php echo esc_attr( $link['icon'] ); ?>"></span>
						<?php echo esc_html( $link['label'] ); ?>
					</a>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

	</div>
	<?php
}
