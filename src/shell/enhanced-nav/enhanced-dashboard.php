<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/features/dashboard/modules.php';

/**
 * Convert a stored HH:MM (24h, already local) time string to AM/PM display.
 *
 * Stored appointment_time / session_time values are local (not UTC), so we must
 * NOT route them through strtotime()+date_i18n() which would apply a timezone shift.
 *
 * @param string $hhmm "HH:MM" or "H:MM" in 24-hour local format.
 * @return string Formatted time like "1:00 PM", or empty string on bad input.
 */
function mankai_dashboard_format_local_time( $hhmm ) {
	$hhmm = trim( (string) $hhmm );
	if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $hhmm, $m ) ) {
		return '';
	}
	$h    = (int) $m[1];
	$mi   = (int) $m[2];
	$ampm = $h >= 12 ? 'PM' : 'AM';
	$h12  = $h % 12;
	if ( 0 === $h12 ) {
		$h12 = 12;
	}
	return $h12 . ':' . str_pad( (string) $mi, 2, '0', STR_PAD_LEFT ) . ' ' . $ampm;
}

/**
 * Staff portal or wp-admin URL to the session view (hub) screen - not the edit form.
 *
 * @param int  $session_id Session post ID.
 * @param bool $use_portal When true, use mkportal routes via mankai_admin_portal_url().
 * @return string
 */
function mankai_portal_enhanced_session_view_url( $session_id, $use_portal ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return '';
	}
	if ( $use_portal && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $session_id ) );
	}
	return add_query_arg(
		array(
			'page'          => 'cp-ledger-portal-sessions',
			'cp_session_id' => $session_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Dispatches the admin home screen to the sessions page, the staff dashboard, or the WP admin hub.
 *
 * @return void
 */
function mankai_portal_enhanced_admin_dispatch() {
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: only chooses which screen to draw; this function saves nothing.
		$has_session_arg = ! empty( $_GET['cp_edit_session'] )
			|| ! empty( $_GET['cp_add_session'] )
			|| ! empty( $_GET['cp_quick_session'] )
			|| ! empty( $_GET['cp_session_payment'] )
			|| ! empty( $_GET['cp_session_post_update'] )
			|| ! empty( $_GET['cp_manage_session'] )
			|| ! empty( $_GET['cp_delete_session'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $has_session_arg ) {
			mankai_admin_portal_render_leftover_route( 'sessions' );
			return;
		}
	}
	// On the staff host (query var or page=mankai), show the full dashboard. In leftover WP Admin, show the hub.
	$is_mkportal = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE
		&& function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen() );

	if ( $is_mkportal ) {
		mankai_portal_enhanced_dashboard_page();
	} else {
		mankai_portal_wpadmin_hub_page();
	}
}

/**
 * Renders the WP admin hub with links into the CRM portal.
 *
 * @return void
 */
function mankai_portal_wpadmin_hub_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}

	$mod_sessions  = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$mod_galleries = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'galleries' );
	$mod_print     = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'print' );
	$portal_url    = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url( 'admin.php?page=mankai' );

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$payment_cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	$gallery_cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';

	?>
	<div class="wrap admin-page-layout cp-admin-wrap cp-hub">

		<div class="cp-hub-hero">
			<div class="cp-hub-hero__text">
				<h1 class="crm-page-head__title cp-hub-hero__title">Mankai CRM</h1>
				<p class="crm-page-head__subtitle cp-hub-hero__subtitle">Your CRM portal lives at <code class="cp-hub-hero__code">admin.php?page=mankai</code>. Use the links below to manage content and backend settings.</p>
			</div>
			<a href="<?php echo esc_url( $portal_url ); ?>" class="cp-hub-hero__btn" target="_blank">
				<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
				Open CRM Portal
			</a>
		</div>

		<?php // ── CRM Portal Pages ── ?>
		<div class="cp-hub-section">
			<h2 class="cp-hub-section__title">CRM Portal Pages</h2>
			<div class="cp-hub-grid">
				<?php
				$portal_pages   = array();
				$portal_pages[] = array(
					'label' => 'Dashboard',
					'icon'  => 'dashicons-dashboard',
					'color' => 'blue',
					'url'   => $portal_url,
				);
				if ( $mod_sessions ) {
					$portal_pages[] = array(
						'label' => 'Sessions',
						'icon'  => 'dashicons-camera',
						'color' => 'blue',
						'url'   => $portal_url . 'sessions/',
					);
				}
				if ( $mod_galleries ) {
					$portal_pages[] = array(
						'label' => 'Galleries',
						'icon'  => 'dashicons-format-gallery',
						'color' => 'purple',
						'url'   => $portal_url . 'galleries/',
					);
				}
				$portal_pages[] = array(
					'label' => 'Leads',
					'icon'  => 'dashicons-groups',
					'color' => 'purple',
					'url'   => $portal_url . 'leads/',
				);
				$portal_pages[] = array(
					'label' => 'Calendar',
					'icon'  => 'dashicons-calendar-alt',
					'color' => 'teal',
					'url'   => $portal_url . 'calendar/',
				);
				if ( $mod_print ) {
					$portal_pages[] = array(
						'label' => __( 'Print Shop', 'mankai-crm' ),
						'icon'  => 'dashicons-cart',
						'color' => 'amber',
						'url'   => $portal_url . 'print-orders/',
					);
				}
				$portal_pages[] = array(
					'label' => 'Clients',
					'icon'  => 'dashicons-admin-users',
					'color' => 'teal',
					'url'   => $portal_url . 'users/',
				);
				$portal_pages[] = array(
					'label' => 'Quotes',
					'icon'  => 'dashicons-media-text',
					'color' => 'green',
					'url'   => $portal_url . 'quotes/',
				);
				$portal_pages[] = array(
					'label' => 'Inbox',
					'icon'  => 'dashicons-email-alt',
					'color' => 'red',
					'url'   => $portal_url . 'communications/',
				);
				$portal_pages[] = array(
					'label' => __( 'Invoices', 'mankai-crm' ),
					'icon'  => 'dashicons-money-alt',
					'color' => 'green',
					'url'   => $portal_url . 'invoices/',
				);
				$portal_pages[] = array(
					'label' => __( 'Payment history', 'mankai-crm' ),
					'icon'  => 'dashicons-list-view',
					'color' => 'green',
					'url'   => $portal_url . 'payment-records/',
				);
				$portal_pages[] = array(
					'label' => 'Forms',
					'icon'  => 'dashicons-feedback',
					'color' => 'purple',
					'url'   => $portal_url . 'forms/',
				);
				$portal_pages[] = array(
					'label' => 'Workflows',
					'icon'  => 'dashicons-randomize',
					'color' => 'teal',
					'url'   => $portal_url . 'workflows/',
				);
				$portal_pages[] = array(
					'label' => 'Email Customizer',
					'icon'  => 'dashicons-email',
					'color' => 'blue',
					'url'   => $portal_url . 'email-customizer/',
				);
				$portal_pages[] = array(
					'label' => __( 'Settings', 'mankai-crm' ),
					'icon'  => 'dashicons-admin-generic',
					'color' => 'gray',
					'url'   => $portal_url . 'settings/',
				);

				foreach ( $portal_pages as $pp ) :
					?>
				<a href="<?php echo esc_url( $pp['url'] ); ?>" class="cp-hub-card cp-hub-card--external" target="_blank">
					<span class="cp-hub-card__icon cp-hub-card__icon--<?php echo esc_attr( $pp['color'] ); ?>">
						<span class="dashicons <?php echo esc_attr( $pp['icon'] ); ?>"></span>
					</span>
					<span class="cp-hub-card__text">
						<span class="cp-hub-card__label"><?php echo esc_html( $pp['label'] ); ?></span>
					</span>
				</a>
				<?php endforeach; ?>
			</div>
		</div>

		<?php // ── Raw Records (CPT Data) ── ?>
		<div class="cp-hub-section">
			<h2 class="cp-hub-section__title">Content (Database)</h2>
			<div class="cp-hub-grid">
				<?php
				$records = array();
				if ( $mod_sessions ) {
					$sc        = (int) wp_count_posts( $session_cpt )->publish;
					$records[] = array(
						'label' => 'Sessions',
						'cpt'   => $session_cpt,
						'count' => $sc,
						'color' => 'blue',
						'icon'  => 'dashicons-camera',
					);
				}
				if ( $mod_galleries ) {
					$gc        = (int) wp_count_posts( $gallery_cpt )->publish;
					$records[] = array(
						'label' => 'Galleries',
						'cpt'   => $gallery_cpt,
						'count' => $gc,
						'color' => 'purple',
						'icon'  => 'dashicons-format-gallery',
					);
				}
				$pay_c     = (int) wp_count_posts( $payment_cpt )->publish;
				$records[] = array(
					'label' => 'Payments',
					'cpt'   => $payment_cpt,
					'count' => $pay_c,
					'color' => 'green',
					'icon'  => 'dashicons-money-alt',
				);

				$lead_count = (int) wp_count_posts( 'mankai_crm_lead' )->publish;
				$records[]  = array(
					'label' => 'Leads',
					'cpt'   => 'mankai_crm_lead',
					'count' => $lead_count,
					'color' => 'amber',
					'icon'  => 'dashicons-groups',
				);

				$quote_count = (int) wp_count_posts( 'mankai_crm_quote' )->publish;
				$records[]   = array(
					'label' => 'Quotes',
					'cpt'   => 'mankai_crm_quote',
					'count' => $quote_count,
					'color' => 'teal',
					'icon'  => 'dashicons-media-text',
				);

				$form_count = (int) wp_count_posts( 'mankai_crm_form' )->publish;
				$records[]  = array(
					'label' => 'Forms',
					'cpt'   => 'mankai_crm_form',
					'count' => $form_count,
					'color' => 'purple',
					'icon'  => 'dashicons-feedback',
				);

				foreach ( $records as $rec ) :
					?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $rec['cpt'] ) ); ?>" class="cp-hub-card">
					<span class="cp-hub-card__icon cp-hub-card__icon--<?php echo esc_attr( $rec['color'] ); ?>">
						<span class="dashicons <?php echo esc_attr( $rec['icon'] ); ?>"></span>
					</span>
					<span class="cp-hub-card__text">
						<span class="cp-hub-card__label"><?php echo esc_html( $rec['label'] ); ?></span>
						<span class="cp-hub-card__count"><?php echo esc_html( $rec['count'] . ' ' . strtolower( $rec['label'] ) ); ?></span>
					</span>
				</a>
				<?php endforeach; ?>
			</div>
		</div>

		<?php // ── Backend Settings ── ?>
		<div class="cp-hub-section">
			<h2 class="cp-hub-section__title">Backend Settings</h2>
			<div class="cp-hub-grid">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cp-ledger-portal-setup' ) ); ?>" class="cp-hub-card">
					<span class="cp-hub-card__icon cp-hub-card__icon--gray">
						<span class="dashicons dashicons-admin-settings"></span>
					</span>
					<span class="cp-hub-card__text">
						<span class="cp-hub-card__label">Setup Wizard</span>
						<span class="cp-hub-card__count">Initial configuration</span>
					</span>
				</a>
				<a href="<?php echo esc_url( function_exists( 'mankai_portal_freemius_account_url' ) ? mankai_portal_freemius_account_url() : admin_url( 'admin.php?page=cp-ledger-portal-account' ) ); ?>" class="cp-hub-card">
					<span class="cp-hub-card__icon cp-hub-card__icon--green">
						<span class="dashicons dashicons-admin-network"></span>
					</span>
					<span class="cp-hub-card__text">
						<span class="cp-hub-card__label"><?php esc_html_e( 'Account', 'mankai-crm' ); ?></span>
						<span class="cp-hub-card__count"><?php esc_html_e( 'License & updates', 'mankai-crm' ); ?></span>
					</span>
				</a>
				<a href="<?php echo esc_url( function_exists( 'mankai_portal_get_docs_url' ) ? mankai_portal_get_docs_url() : ( defined( 'MANKAI_PORTAL_DOCS_URL' ) ? MANKAI_PORTAL_DOCS_URL : 'https://mankaicrm.com/docs/' ) ); ?>" class="cp-hub-card cp-hub-card--external" target="_blank">
					<span class="cp-hub-card__icon cp-hub-card__icon--blue">
						<span class="dashicons dashicons-book"></span>
					</span>
					<span class="cp-hub-card__text">
						<span class="cp-hub-card__label">Help & Docs</span>
						<span class="cp-hub-card__count">Documentation site</span>
					</span>
				</a>
			</div>
		</div>

	</div>
	<?php
}

/**
 * Upcoming session rows for the photographer dashboard (matches dashboard_core query).
 *
 * @param string $primary_cpt     Session CPT slug.
 * @param int    $posts_per_page  Max rows (e.g. 5 or 6 for embed).
 * @param int    $ahead_days      Days ahead of today to include.
 * @return array<int, array<string, mixed>>
 */
function mankai_dashboard_fetch_upcoming_session_rows( $primary_cpt, $posts_per_page, $ahead_days = 3 ) {
	$ahead_days = max( 1, min( 14, (int) $ahead_days ) );
	$today      = current_time( 'Y-m-d' );
	$end        = mankai_portal_local_ymd_plus_days( $ahead_days );

	$upcoming = new WP_Query(
		array(
			'post_type'      => $primary_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => $posts_per_page,
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => 'mankai_session_date',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'mankai_session_date',
					'value'   => array( $today, $end ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				),
			),
		)
	);

	$rows          = array();
	$up_use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );

	if ( $upcoming->have_posts() ) {
		while ( $upcoming->have_posts() ) {
			$upcoming->the_post();
			$pid = get_the_ID();

			$client_id   = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
			$client_name = __( 'No client', 'mankai-crm' );
			$user        = null;
			if ( $client_id ) {
				$user = get_userdata( $client_id );
				if ( $user ) {
					$client_name = $user->display_name;
				} else {
					$client_name = __( 'Unknown client', 'mankai-crm' );
				}
			}

			$stype_key  = (string) get_post_meta( $pid, 'mankai_session_type', true );
			$type_label = function_exists( 'mankai_cal_session_type_label' )
				? mankai_cal_session_type_label( $stype_key )
				: mankai_get_session_type_label( $stype_key ?: 'session' );

			$sdate     = get_post_meta( $pid, 'mankai_session_date', true );
			$date_disp = $sdate
				? date_i18n( get_option( 'date_format' ), strtotime( $sdate . ' 12:00:00' ) )
				: '-';

			$status_raw = sanitize_key( (string) get_post_meta( $pid, 'mankai_session_status', true ) );
			$status_raw = $status_raw ?: 'booked';
			if ( 'cancelled' === $status_raw ) {
				continue;
			}
			$status_label = mankai_get_session_status_label( $status_raw );

			$view_url = mankai_portal_enhanced_session_view_url( $pid, $up_use_portal );

			$session_title  = get_the_title();
			$type_redundant = $type_label && $session_title && false !== stripos( $session_title, $type_label );

			$rows[] = array(
				'pid'            => $pid,
				'client_id'      => $client_id,
				'user'           => $user,
				'client_name'    => $client_name,
				'type_label'     => $type_label,
				'date_disp'      => $date_disp,
				'session_date'   => $sdate,
				'status_raw'     => $status_raw,
				'status_label'   => $status_label,
				'view_url'       => $view_url,
				'session_title'  => $session_title,
				'type_redundant' => $type_redundant,
			);
		}
		wp_reset_postdata();
	}

	return $rows;
}

/**
 * Normalized "today / next" items for the active portal mode (photographer: upcoming list; developer: due today).
 *
 * @param int $ahead_days Inclusive days after today (3 = today through +3).
 * @return array<int, array{title:string,time:string,url:string}>
 */
function mankai_dashboard_get_today_data( $ahead_days = 3 ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array();
	}

	$ahead_days = max( 1, min( 14, (int) $ahead_days ) );
	$limit      = $ahead_days > 3 ? 40 : 8;

	$mods          = function_exists( 'mankai_dashboard_work_modules' )
		? mankai_dashboard_work_modules()
		: array( 'sessions' => false );
	$show_sessions = ! empty( $mods['sessions'] );

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	$out = array();
	if ( $show_sessions ) {
		$rows = mankai_dashboard_fetch_upcoming_session_rows( $session_cpt, $limit, $ahead_days );
		$out  = array();
		foreach ( $rows as $r ) {
			$sid          = (int) ( $r['pid'] ?? 0 );
			$sdate        = function_exists( 'mankai_portal_normalize_stored_civil_ymd' )
				? mankai_portal_normalize_stored_civil_ymd( $r['session_date'] ?? get_post_meta( $sid, 'mankai_session_date', true ) )
				: (string) get_post_meta( $sid, 'mankai_session_date', true );
			$stime_raw    = (string) get_post_meta( $sid, 'mankai_session_time', true );
			$ev_time      = $stime_raw ? mankai_dashboard_format_local_time( $stime_raw ) : '';
			$today_ymd_ph = current_time( 'Y-m-d' );
			$dt_ts        = $sdate ? strtotime( $sdate . ' 12:00:00' ) : false;
			if ( $sdate === $today_ymd_ph ) {
				$dl = __( 'Today', 'mankai-crm' );
			} else {
				$dl = $dt_ts ? wp_date( 'D, M j', $dt_ts ) : '';
			}
			$start_iso = ( $sdate && $stime_raw ) ? $sdate . 'T' . $stime_raw : '';
			$slot_type = sanitize_key( (string) get_post_meta( $sid, 'mankai_session_type', true ) );
			$slot_dur  = absint( get_post_meta( $sid, 'mankai_session_duration', true ) );
			if ( $slot_dur < 1 ) {
				$slot_dur = 60; }
			$meta_bits = array_filter(
				array(
					$ev_time,
					$slot_dur ? sprintf(
						/* translators: %d: duration in minutes */
						__( '%d min', 'mankai-crm' ),
						$slot_dur
					) : '',
					(string) ( $r['type_label'] ?? '' ),
				)
			);

			$out[] = array(
				'title'           => $r['session_title'] ?: $r['type_label'],
				'time'            => $ev_time ? ( $dl ? $dl . ' · ' . $ev_time : $ev_time ) : $dl,
				'date_label'      => $dl,
				'time_label'      => $ev_time,
				'date_ymd'        => $sdate,
				'dow'             => $dt_ts ? wp_date( 'D', $dt_ts ) : '',
				'day_num'         => $dt_ts ? wp_date( 'j', $dt_ts ) : '',
				'day_label'       => $dt_ts ? wp_date( 'l', $dt_ts ) : '',
				'meta'            => implode( ' · ', $meta_bits ),
				'client'          => $r['client_name'] ?? '',
				'url'             => $r['view_url'],
				'type'            => __( 'Session', 'mankai-crm' ),
				'type_raw'        => 'session',
				'event_id'        => $sid,
				'start_iso'       => $start_iso,
				'slot_mode'       => 'session',
				'slot_type'       => $slot_type,
				'slot_duration'   => $slot_dur,
				'ev_status'       => $r['status_raw'] ?? 'booked',
				'ev_status_label' => $r['status_label'] ?? __( 'Booked', 'mankai-crm' ),
				'_sort_key'       => $sdate . ' ' . ( '' !== $stime_raw ? $stime_raw : '00:00' ),
			);
		}
	}

	usort(
		$out,
		static function ( $a, $b ) {
			return strcmp( (string) ( $a['_sort_key'] ?? '' ), (string) ( $b['_sort_key'] ?? '' ) );
		}
	);
	$out = array_slice( $out, 0, $limit );
	foreach ( $out as &$_td_item ) {
		unset( $_td_item['_sort_key'] );
	}
	unset( $_td_item );

	return $out;
}

/**
 * The Overview (route `_dashboard`), drawn by src/features/dashboard/overview-page.php.
 *
 * @return void
 */
function mankai_portal_enhanced_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ) );
	}
	if ( function_exists( 'mankai_dashboard_overview_render' ) ) {
		mankai_dashboard_overview_render();
	}
}

/**
 * Site-timezone time-of-day greeting label.
 *
 * Morning: 5–11, Afternoon: 12–16, Evening: 17–21, Night: 22–4.
 *
 * @return string
 */
function mankai_portal_enhanced_time_greeting() {
	$hour = (int) current_time( 'G' );
	if ( $hour >= 5 && $hour < 12 ) {
		return __( 'Good morning', 'mankai-crm' );
	}
	if ( $hour >= 12 && $hour < 17 ) {
		return __( 'Good afternoon', 'mankai-crm' );
	}
	if ( $hour >= 17 && $hour < 22 ) {
		return __( 'Good evening', 'mankai-crm' );
	}
	return __( 'Hello', 'mankai-crm' );
}

// ── KPI Helpers ──

/**
 * One money record's own currency, by the plugin's canonical rule.
 *
 * MC-01: delegates to mankai_portal_get_currency() (src/shared/ledger.php), which
 * pins a record with no `currency` meta to the literal 'USD' — legacy money is
 * USD, and re-reading it as "whatever the site default happens to be now" would
 * re-price history on every settings change. The dashboard must bucket a row
 * exactly the way the ledger, the portal and the PDFs read it, so it delegates
 * instead of restating the rule.
 *
 * @param int $post_id Session / payment / expense post ID.
 * @return string Uppercase ISO code.
 */
function mankai_portal_enhanced_entity_currency( $post_id ) {
	$post_id = absint( $post_id );

	if ( function_exists( 'mankai_portal_get_currency' ) ) {
		$code = strtoupper( trim( (string) mankai_portal_get_currency( $post_id ) ) );
		if ( '' !== $code ) {
			return $code;
		}
	}

	$code = strtoupper( trim( (string) get_post_meta( $post_id, 'mankai_currency', true ) ) );
	if ( '' !== $code ) {
		return $code;
	}

	return function_exists( 'mankai_portal_rollup_row_fallback_currency' )
		? mankai_portal_rollup_row_fallback_currency()
		: 'USD';
}

/**
 * KPI-tile money: currency-correct symbol, cents dropped at four figures.
 *
 * MC-01: this hardcoded a literal '$' and took no currency at all, so every
 * dashboard figure was printed in dollars regardless of what the entity, the
 * payment, or the site's own Currency setting said. A GBP-only studio read
 * "$4,000" here while the same balance rendered as "£4,000.00" on every portal
 * page and PDF.
 *
 * The rounding rule is deliberate and unchanged: >= 1000 shows whole units so
 * the tile stays legible, below that shows the currency's own decimals (and a
 * zero-decimal currency like JPY keeps zero decimals either way). Symbol and
 * spacing come from the shared currency table, not from a literal.
 *
 * @param float|int|string $amount   Amount in currency units.
 * @param string           $currency ISO code; site default when omitted.
 * @return string
 */
function mankai_portal_enhanced_format_money( $amount, $currency = '' ) {
	$amount   = (float) $amount;
	$currency = strtoupper( trim( (string) $currency ) );
	if ( '' === $currency ) {
		$currency = function_exists( 'mankai_portal_get_default_currency' )
			? (string) mankai_portal_get_default_currency()
			: 'USD';
	}

	if ( $amount < 1000 ) {
		return function_exists( 'mankai_portal_format_money_plain' )
			? mankai_portal_format_money_plain( $amount, $currency )
			: '$' . number_format( $amount, 2 );
	}

	$symbol = function_exists( 'mankai_portal_get_currency_symbol' )
		? mankai_portal_get_currency_symbol( $currency )
		: '$';
	$sep    = ( function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) )
		? ' '
		: '';

	return $symbol . $sep . number_format( $amount, 0, '.', ',' );
}

/**
 * Secondary "+ €450 in other currencies" line for a money KPI.
 *
 * MC-01: the rollups sum per currency now, and a KPI tile shows exactly one
 * number. Rather than blend the buckets back together (the bug) or redesign the
 * tile, the default currency stays the headline figure and anything else is
 * named beside it. Returns '' when only the default currency has activity —
 * which is every single-currency install, so those tiles render exactly as
 * before.
 *
 * @param array<string, float|int|string>|mixed $amounts  code => amount map.
 * @param string                                $currency Default currency to exclude.
 * @return string
 */
function mankai_portal_enhanced_other_currency_note( $amounts, $currency = '' ) {
	if ( ! is_array( $amounts ) || empty( $amounts ) ) {
		return '';
	}

	$currency = strtoupper( trim( (string) $currency ) );
	if ( '' === $currency ) {
		$currency = function_exists( 'mankai_portal_get_default_currency' )
			? strtoupper( (string) mankai_portal_get_default_currency() )
			: 'USD';
	}

	$others = array();
	foreach ( $amounts as $code => $amount ) {
		$code   = strtoupper( trim( (string) $code ) );
		$amount = (float) $amount;
		// A three-letter ISO code or nothing: this map can arrive from a
		// transient written by an older build, and a junk key must not be
		// printed to the studio owner as if it were a currency.
		if ( ! preg_match( '/^[A-Z]{3}$/', $code ) || $code === $currency ) {
			continue;
		}
		// Below a cent there is nothing to report: an empty bucket must not
		// make a single-currency tile grow a second line.
		if ( abs( $amount ) < 0.01 ) {
			continue;
		}
		$others[ $code ] = $amount;
	}

	if ( empty( $others ) ) {
		return '';
	}

	arsort( $others );

	$parts = array();
	foreach ( $others as $code => $amount ) {
		$parts[] = mankai_portal_enhanced_format_money( $amount, $code );
	}

	return sprintf(
		/* translators: %s: one or more formatted amounts in non-default currencies */
		__( '+ %s in other currencies', 'mankai-crm' ),
		implode( ' · ', $parts )
	);
}

// Removed: cp_portal_enhanced_walk_posts() and cp_portal_enhanced_financial_series_by_month(). The
// Overview's Money card reads the Money review ledger instead (mankai_portal_money_review_months_back() in
// src/features/money-review/summary.php), so the card and the Money review page always agree.

// ── Needs Attention Panel ──

// ── Communications Dashboard Widget ──

// Removed: cp_portal_enhanced_render_comm_widget() was dead code (never called).
// Contained the last reference to .cp-comm-kpi-grid and the dashboard's inline <style> block.
// Deleted by docs/DESKTOP-V2-PACK/01-DASHBOARD.md.

/*
 * Removed (audit B4-08): the shadow widget-renderer layer. The live dashboard
 * (mankai_portal_enhanced_dashboard_page) renders a different, smaller widget set, and
 * ten of the audit's eleven renderers had no caller of any kind - no literal call,
 * string callback, concatenated name, JS reference or lazy-staff-map entry:
 *   cp_portal_enhanced_render_todays_schedule, cp_portal_enhanced_render_week_timeline,
 *   cp_portal_enhanced_revenue_by_month, cp_portal_enhanced_render_revenue_chart,
 *   cp_portal_enhanced_render_next_up_banner, cp_portal_enhanced_render_todays_light_spotlight,
 *   cp_portal_enhanced_render_needs_attention, cp_portal_enhanced_render_recent_table,
 *   cp_portal_enhanced_render_upcoming, cp_portal_enhanced_render_recent_payments
 * Removed with them, because only they called these: cp_portal_enhanced_revenue_axis_tick,
 * cp_portal_enhanced_get_next_up_appointment, cp_portal_enhanced_render_needs_attention_row,
 * cp_dashboard_fetch_todays_schedule_rows, cp_dashboard_fetch_recent_primary_list and
 * cp_portal_enhanced_calendar_new_appointment_url. Shared live helpers stay.
 *
 * Also removed (audit B5-23 follow-up): cp_portal_enhanced_render_priority_strip().
 * It rendered the "quotes expiring soon" / "leads idle 3+ days" reminder strip, but
 * had zero callers anywhere in the plugin - no literal call, string callback,
 * function_exists() gate, concatenated name or JS reference. DashboardCountAccuracyTest
 * ::test_priority_strip_counts_stale_leads only pinned that dead body (it asserted the
 * function called cp_crm_ux_count_stale_leads() instead of a hardcoded 0) and exercised
 * no live code path, so it was deleted with the function. cp_crm_ux_count_stale_leads()
 * itself (src/shared/crm-ux.php), left without a caller, went in sweep 4.
 */

add_action( 'wp_ajax_mankai_dash_event_outcome', 'mankai_dash_ajax_event_outcome' );
/**
 * Saves a lead appointment outcome or a session status from the dashboard.
 *
 * Quick event-outcome update from the mobile dashboard. One endpoint with a
 * unified nonce handles both lead appointments (appointment_outcome meta) and
 * session status changes.
 *
 * @return void
 */
function mankai_dash_ajax_event_outcome() {
	if ( ! check_ajax_referer( 'mankai_dash_event_outcome', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}

	$event_id = absint( wp_unslash( $_POST['event_id'] ?? 0 ) );
	$ev_type  = sanitize_key( (string) wp_unslash( $_POST['event_type'] ?? '' ) );
	$outcome  = sanitize_key( (string) wp_unslash( $_POST['outcome'] ?? '' ) );

	if ( ! $event_id || ! $outcome ) {
		wp_send_json_error( array( 'message' => __( 'Missing data.', 'mankai-crm' ) ) );
	}

	if ( 'lead' === $ev_type ) {
		if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || get_post_type( $event_id ) !== MANKAI_PORTAL_LEAD_CPT ) {
			wp_send_json_error( array( 'message' => __( 'Invalid appointment.', 'mankai-crm' ) ) );
		}
		$outcome_key = defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY' )
			? MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY
			: 'mankai_appointment_outcome';
		update_post_meta( $event_id, $outcome_key, $outcome );

		$status_map = array(
			'completed'   => 'completed',
			'no_show'     => 'no_show',
			'rescheduled' => 'rescheduled',
			'cancelled'   => 'cancelled',
		);
		$new_status = isset( $status_map[ $outcome ] ) ? $status_map[ $outcome ] : '';
		if ( $new_status ) {
			update_post_meta( $event_id, 'mankai_appointment_status', $new_status );
			do_action( 'mankai_appointment_status_changed', $event_id, $new_status );
		}

		$label = function_exists( 'mankai_get_appointment_status_label' )
			? mankai_get_appointment_status_label( $new_status )
			: ucwords( str_replace( '_', ' ', $new_status ) );
		wp_send_json_success(
			array(
				/* translators: %s: appointment status label. */
				'message' => sprintf( __( 'Appointment marked as %s.', 'mankai-crm' ), $label ),
				'status'  => $new_status,
				'label'   => $label,
			)
		);
	}

	if ( 'session' === $ev_type ) {
		if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $event_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
			wp_send_json_error( array( 'message' => __( 'Invalid session.', 'mankai-crm' ) ) );
		}
		$status_map = array(
			'completed'   => 'completed',
			'no_show'     => 'no_show',
			'rescheduled' => 'booked',
		);
		$new_status = isset( $status_map[ $outcome ] ) ? $status_map[ $outcome ] : '';
		if ( $new_status ) {
			// A cancelled session is booked again only while its time is still free (sessions/schedule-guard-saves.php).
			$set = mankai_portal_session_set_status_guarded( $event_id, $new_status );
			if ( is_wp_error( $set ) ) {
				wp_send_json_error( mankai_portal_session_slot_error_payload( $set ) );
			}
			do_action( 'mankai_portal_session_status_changed', $event_id, $new_status );
		}
		$label = function_exists( 'mankai_get_session_status_label' )
			? mankai_get_session_status_label( $new_status )
			: ucwords( str_replace( '_', ' ', $new_status ) );
		wp_send_json_success(
			array(
				'message' => $new_status
					/* translators: %s: session status label. */
					? sprintf( __( 'Session marked as %s.', 'mankai-crm' ), $label )
					: __( 'Session updated.', 'mankai-crm' ),
				'status'  => $new_status,
				'label'   => $label,
			)
		);
	}

	wp_send_json_error( array( 'message' => __( 'Unknown event type.', 'mankai-crm' ) ) );
}
