<?php
/**
 * Session detail - rich mobile command surface (matching project detail design).
 *
 * @package Mankai_CRM
 *
 * @var array  $mankai_detail  {@see mankai_sessions_get_detail_data()}.
 * @var array  $mankai_actions Action contract (R2).
 * @var bool   $mankai_is_photo
 * @var string $mankai_return_mobile_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_detail            = $mankai_detail ?? array();
$mankai_actions           = $mankai_actions ?? array();
$mankai_is_photo          = ! empty( $mankai_is_photo );
$mankai_return_mobile_url = $mankai_return_mobile_url ?? '';

$mankai_sid                  = (int) ( $mankai_detail['session_id'] ?? 0 );
$mankai_session_title        = (string) ( $mankai_detail['title'] ?? '' );
$mankai_client               = (string) ( $mankai_detail['client_name'] ?? '' );
$mankai_schedule             = (string) ( $mankai_detail['schedule_display'] ?? '' );
$mankai_st_label             = (string) ( $mankai_detail['status_label'] ?? '' );
$mankai_st_raw               = sanitize_html_class( (string) ( $mankai_detail['status_raw'] ?? 'booked' ) );
$mankai_type_label           = (string) ( $mankai_detail['session_type_label'] ?? '' );
$mankai_session_type_sheet   = isset( $mankai_detail['session_type_sheet'] ) && is_array( $mankai_detail['session_type_sheet'] ) ? $mankai_detail['session_type_sheet'] : null;
$mankai_session_addons_sheet = isset( $mankai_detail['session_addons_sheet'] ) && is_array( $mankai_detail['session_addons_sheet'] ) ? $mankai_detail['session_addons_sheet'] : null;
$mankai_has_session_addons   = ! empty( $mankai_session_addons_sheet['has_catalog'] );
$mankai_location             = (string) ( $mankai_detail['location'] ?? '' );
$mankai_notes                = (string) ( $mankai_detail['notes'] ?? '' );
$mankai_gal_status           = (string) ( $mankai_detail['gallery_status'] ?? '' );
// A gallery made with the booking sits in draft until photos go in: that is no news about the session.
$mankai_gal_status_shown     = ( '' !== $mankai_gal_status && 'draft' !== (string) ( $mankai_detail['gallery_status_raw'] ?? '' ) );
$mankai_appts                = isset( $mankai_detail['appointments'] ) && is_array( $mankai_detail['appointments'] ) ? $mankai_detail['appointments'] : array();
$mankai_activity             = isset( $mankai_detail['recent_activity'] ) && is_array( $mankai_detail['recent_activity'] ) ? $mankai_detail['recent_activity'] : array();
$mankai_client_url           = (string) ( $mankai_detail['client_profile_url'] ?? '' );
$mankai_client_email         = (string) ( $mankai_detail['client_email'] ?? '' );
$mankai_client_phone         = (string) ( $mankai_detail['client_phone'] ?? '' );
$mankai_phone_href           = function_exists( 'mankai_portal_sessions_detail_phone_href' )
	? mankai_portal_sessions_detail_phone_href( $mankai_client_phone )
	: '';
$mankai_payment              = function_exists( 'mankai_portal_sessions_detail_payment_state' )
	? mankai_portal_sessions_detail_payment_state( $mankai_detail )
	: array(
		'state' => 'none',
		'label' => '',
		'sub'   => '',
	);
$mankai_payment_label        = (string) ( $mankai_payment['label'] ?? '' );
$mankai_payment_sub          = (string) ( $mankai_payment['sub'] ?? '' );
$mankai_cover_url            = esc_url_raw( (string) ( $mankai_detail['cover_image_url'] ?? '' ) );
$mankai_cover_is_placeholder = ( '' === $mankai_cover_url );
if ( $mankai_cover_is_placeholder && function_exists( 'mankai_mobile_session_cover_placeholder_url' ) ) {
	$mankai_cover_url = esc_url_raw( mankai_mobile_session_cover_placeholder_url() );
}

$mankai_back_raw = (string) ( $mankai_detail['back_url'] ?? '' );
$mankai_back_url = $mankai_back_raw
	? add_query_arg( 'cp_surface', 'mobile', $mankai_back_raw )
	: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions', array( 'cp_surface' => 'mobile' ) ) : '' );

$mankai_overflow_actions = array_filter(
	$mankai_actions,
	function ( $mankai_a ) {
		return ! empty( $mankai_a['surface']['overflow'] );
	}
);
$mankai_primary_action   = mankai_mobile_header_first_bar_action( $mankai_actions );

$mankai_client_initials = '';
if ( $mankai_client ) {
	$mankai_c_parts = explode( ' ', trim( $mankai_client ) );
	if ( count( $mankai_c_parts ) >= 2 ) {
		$mankai_client_initials = mb_strtoupper( mb_substr( $mankai_c_parts[0], 0, 1 ) . mb_substr( end( $mankai_c_parts ), 0, 1 ) );
	} else {
		$mankai_client_initials = mb_strtoupper( mb_substr( $mankai_client, 0, 2 ) );
	}
}

// Golden hour: whether THIS session overlaps the window (not the day's times).
$mankai_gh_status       = '';
$mankai_gh_status_label = '';
if ( $mankai_is_photo && $mankai_sid && function_exists( 'mankai_cal_session_golden_hour_fit' ) ) {
	$mankai_gh_fit = mankai_cal_session_golden_hour_fit( $mankai_sid, (string) ( $mankai_detail['session_date_ymd'] ?? '' ) );
	if ( is_array( $mankai_gh_fit ) && ! empty( $mankai_gh_fit['available'] ) ) {
		$mankai_gh_status       = ! empty( $mankai_gh_fit['within'] ) ? 'in' : 'out';
		$mankai_gh_status_label = (string) ( $mankai_gh_fit['label'] ?? '' );
	}
}
$mankai_has_golden_hour = ( '' !== $mankai_gh_status_label );

$mankai_fb_hints   = array();
$mankai_fb_payload = array();
if ( $mankai_is_photo && $mankai_sid && function_exists( 'mankai_cal_forms_billing_hints_for_session' ) ) {
	$mankai_fb_hints = mankai_cal_forms_billing_hints_for_session( $mankai_sid );
	if ( function_exists( 'mankai_cal_mobile_session_paperwork_sheet_payload' ) ) {
		$mankai_fb_payload = mankai_cal_mobile_session_paperwork_sheet_payload( $mankai_sid );
	}
}
?>
<div class="cpm-session-detail" data-route="sessions" data-entity-id="<?php echo esc_attr( (string) $mankai_sid ); ?>">

	<?php mankai_mobile_record_header( $mankai_back_url, $mankai_primary_action ); ?>

	<div class="cpm-session-detail__body">

		<!-- Hero -->
		<section class="cpd-hero cpd-hero--centered<?php echo $mankai_cover_url ? ' cpd-hero--has-cover' : ''; ?>">
			<?php if ( $mankai_cover_url ) : ?>
			<div class="cpm-session-detail__cover<?php echo $mankai_cover_is_placeholder ? ' cpm-session-detail__cover--placeholder' : ''; ?>" aria-hidden="true">
				<img class="cpm-session-detail__cover-img" src="<?php echo esc_url( $mankai_cover_url ); ?>" alt="" />
			</div>
			<?php endif; ?>
			<div class="cpd-hero__copy">
			<div class="cpd-hero__top">
				<span class="cpm-status cpm-status--<?php echo esc_attr( $mankai_st_raw ); ?>"><?php echo esc_html( $mankai_st_label ); ?></span>
				<?php if ( $mankai_gal_status_shown ) : ?>
					<?php /* translators: %s: the gallery's status, such as Published or Delivered. */ ?>
					<span class="cpd-badge cpd-badge--subtle"><?php echo esc_html( sprintf( __( 'Gallery: %s', 'mankai-crm' ), $mankai_gal_status ) ); ?></span>
				<?php endif; ?>
			</div>
			<h2 class="cpd-hero__title"><?php echo esc_html( $mankai_session_title ); ?></h2>
			<div class="cpd-hero__meta">
				<?php if ( $mankai_client ) : ?>
					<div class="cpd-hero__client">
						<span class="cpd-mini-avatar"><?php echo function_exists( 'mankai_ui_person_avatar_html' ) ? wp_kses( mankai_ui_person_avatar_html( $mankai_client, $mankai_client, 'sm' ), mankai_mobile_allowed_html() ) : esc_html( $mankai_client_initials ); ?></span>
						<?php if ( $mankai_client_url ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'cp_surface', 'mobile', $mankai_client_url ) ); ?>" class="cpd-hero__client-link"><?php echo esc_html( $mankai_client ); ?></a>
						<?php else : ?>
							<span class="cpd-hero__client-name"><?php echo esc_html( $mankai_client ); ?></span>
						<?php endif; ?>
						<?php if ( $mankai_client_email ) : ?>
							<a href="<?php echo esc_url( 'mailto:' . $mankai_client_email ); ?>" class="cpd-hero__email-icon" aria-label="<?php esc_attr_e( 'Email client', 'mankai-crm' ); ?>">&#9993;</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $mankai_schedule ) : ?>
					<div class="cpd-hero__deadline">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
						<span><?php echo esc_html( $mankai_schedule ); ?></span>
					</div>
				<?php endif; ?>
				<?php if ( $mankai_has_golden_hour ) : ?>
					<?php
					mankai_mobile_partial(
						'shared/golden-hour-line',
						array(
							'gh_status'       => $mankai_gh_status,
							'gh_status_label' => $mankai_gh_status_label,
						)
					);
					?>
				<?php endif; ?>
			</div>
			</div>
		</section>

		<!-- Session details -->
		<?php
		$mankai_fb_has_rows = false;
		if ( ! empty( $mankai_fb_hints ) ) {
			foreach ( array( 'q', 'c', 'r', 'b' ) as $mankai_fb_probe_key ) {
				if ( ! empty( $mankai_fb_hints[ $mankai_fb_probe_key ] ) ) {
					$mankai_fb_has_rows = true;
					break;
				}
			}
		}
		$mankai_has_session_type     = is_array( $mankai_session_type_sheet ) && '' !== trim( (string) ( $mankai_session_type_sheet['label'] ?? '' ) );
		$mankai_show_session_details = true;
		if ( $mankai_show_session_details ) :
			$mankai_fb_icon_map   = array(
				'q' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
				'c' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M9 14l2 2 4-4"/></svg>',
				'r' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
				'b' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
			);
			$mankai_fb_sheet_ids  = array(
				'q' => 'cpm-sheet-pw-questionnaire',
				'c' => 'cpm-sheet-pw-contract',
				'r' => 'cpm-sheet-pw-retainer',
				'b' => 'cpm-sheet-pw-balance',
			);
			$mankai_location_icon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 1 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
			$mankai_type_icon     = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
			$mankai_payment_icon  = $mankai_fb_icon_map['b'];
			$mankai_phone_icon    = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>';
			?>
		<section class="cpd-section cpd-section--session-details">
			<h3 class="cpd-section__heading"><?php esc_html_e( 'Session details', 'mankai-crm' ); ?></h3>
			<div class="cpd-list">
				<div class="cpd-row cpd-session-detail-row">
					<div class="cpd-row__icon"><?php echo wp_kses( $mankai_payment_icon, mankai_mobile_allowed_html() ); ?></div>
					<div class="cpd-row__info">
						<span class="cpd-row__title"><?php echo esc_html( $mankai_payment_label ); ?></span>
						<?php if ( '' !== $mankai_payment_sub ) : ?>
							<span class="cpd-row__meta"><?php echo esc_html( $mankai_payment_sub ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( '' !== $mankai_phone_href ) : ?>
				<div class="cpd-row cpd-session-detail-row">
					<div class="cpd-row__icon"><?php echo wp_kses( $mankai_phone_icon, mankai_mobile_allowed_html() ); ?></div>
					<div class="cpd-row__info">
						<span class="cpd-row__title"><?php echo esc_html( $mankai_client_phone ); ?></span>
						<span class="cpd-row__title">
							<a class="cpd-hero__client-link" href="<?php echo esc_url( 'tel:' . $mankai_phone_href, array( 'tel', 'sms' ) ); ?>"><?php esc_html_e( 'Call', 'mankai-crm' ); ?></a>
							<?php echo esc_html( ' · ' ); ?>
							<a class="cpd-hero__client-link" href="<?php echo esc_url( 'sms:' . $mankai_phone_href, array( 'tel', 'sms' ) ); ?>"><?php esc_html_e( 'Text', 'mankai-crm' ); ?></a>
						</span>
					</div>
				</div>
				<?php endif; ?>
				<?php if ( $mankai_location ) : ?>
				<div class="cpd-row cpd-session-detail-row">
					<div class="cpd-row__icon cpd-row__icon--location"><?php echo wp_kses( $mankai_location_icon, mankai_mobile_allowed_html() ); ?></div>
					<div class="cpd-row__info">
						<span class="cpd-row__title"><?php echo esc_html( $mankai_location ); ?></span>
					</div>
				</div>
				<?php endif; ?>
				<?php if ( $mankai_has_session_type ) : ?>
				<button type="button" class="cpd-row cpd-row--link cpd-session-type-row" data-sheet-target="cpm-sheet-session-type">
					<div class="cpd-row__icon cpd-row__icon--session-type"><?php echo wp_kses( $mankai_type_icon, mankai_mobile_allowed_html() ); ?></div>
					<div class="cpd-row__info">
						<span class="cpd-row__title"><?php echo esc_html( (string) ( $mankai_session_type_sheet['label'] ?? $mankai_type_label ) ); ?></span>
					</div>
					<svg class="cpd-row__chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
				</button>
				<?php endif; ?>
				<?php if ( $mankai_fb_has_rows ) : ?>
					<?php
					foreach ( array( 'q', 'c', 'r', 'b' ) as $mankai_fb_key ) :
						if ( empty( $mankai_fb_hints[ $mankai_fb_key ] ) ) {
							continue; }
						$mankai_fb_item  = $mankai_fb_hints[ $mankai_fb_key ];
						$mankai_fb_open  = ! empty( $mankai_fb_item['open'] );
						$mankai_fb_label = (string) ( $mankai_fb_item['label'] ?? '' );
						$mankai_fb_icon  = $mankai_fb_icon_map[ $mankai_fb_key ] ?? '';
						$mankai_fb_sheet = $mankai_fb_sheet_ids[ $mankai_fb_key ] ?? '';
						if ( '' === $mankai_fb_sheet ) {
							continue; }
						$mankai_pw_cls = 'cpd-row cpd-row--link cpd-pw-row';
						if ( ! $mankai_fb_open ) {
							$mankai_pw_cls .= ' cpd-pw-row--muted';
						}
						?>
					<button type="button" class="<?php echo esc_attr( $mankai_pw_cls ); ?>" data-sheet-target="<?php echo esc_attr( $mankai_fb_sheet ); ?>">
						<div class="cpd-row__icon cpd-row__icon--pw cpd-row__icon--pw-<?php echo esc_attr( $mankai_fb_key ); ?><?php echo ! $mankai_fb_open ? ' cpd-row__icon--muted' : ''; ?>"><?php echo wp_kses( $mankai_fb_icon, mankai_mobile_allowed_html() ); ?></div>
						<div class="cpd-row__info">
							<span class="cpd-row__title"><?php echo esc_html( $mankai_fb_label ); ?></span>
						</div>
						<svg class="cpd-row__chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
					</button>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</section>
		<?php endif; ?>

		<?php do_action( 'mankai_portal_mobile_session_detail_after_details', $mankai_sid ); // A section a module adds above the notes (the add-on checklists' To do). ?>

		<!-- Notes -->
		<?php if ( $mankai_notes ) : ?>
		<section class="cpd-card">
			<h3 class="cpd-card__heading"><?php esc_html_e( 'Notes', 'mankai-crm' ); ?></h3>
			<div class="cpd-card__text"><?php echo esc_html( $mankai_notes ); ?></div>
		</section>
		<?php endif; ?>

		<!-- Recent Activity -->
		<?php if ( $mankai_activity ) : ?>
		<section class="cpd-section">
			<h3 class="cpd-section__heading"><?php esc_html_e( 'Recent activity', 'mankai-crm' ); ?></h3>
			<div class="cpd-timeline">
				<?php foreach ( array_slice( $mankai_activity, 0, 6 ) as $mankai_act ) : ?>
				<div class="cpd-timeline__item">
					<div class="cpd-timeline__rail"><span class="cpd-timeline__dot"></span></div>
					<div class="cpd-timeline__content">
						<span class="cpd-timeline__text"><?php echo esc_html( $mankai_act['description'] ?? '' ); ?></span>
						<?php if ( ! empty( $mankai_act['date'] ) ) : ?>
							<span class="cpd-timeline__date"><?php echo esc_html( $mankai_act['date'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

		<!-- Appointments -->
		<?php if ( $mankai_appts ) : ?>
		<section class="cpd-section">
			<h3 class="cpd-section__heading">
				<?php esc_html_e( 'Appointments', 'mankai-crm' ); ?>
				<span class="cpd-section__count"><?php echo esc_html( (string) count( $mankai_appts ) ); ?></span>
			</h3>
			<div class="cpd-list">
				<?php foreach ( array_slice( $mankai_appts, 0, 3 ) as $mankai_appt ) : ?>
				<div class="cpd-row">
					<div class="cpd-row__icon cpd-row__icon--calendar">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
					</div>
					<div class="cpd-row__info">
						<span class="cpd-row__title"><?php echo esc_html( $mankai_appt['title'] ?? '' ); ?></span>
						<?php if ( ! empty( $mankai_appt['display'] ) ) : ?>
							<span class="cpd-row__meta"><?php echo esc_html( $mankai_appt['display'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

	</div>

	<?php
	if ( $mankai_overflow_actions ) :
		mankai_mobile_sheet(
			'cpm-sheet-session-actions',
			__( 'Session actions', 'mankai-crm' ),
			function () use ( $mankai_overflow_actions ) {
				mankai_mobile_partial( 'shared/action-grid', array( 'grid_actions' => $mankai_overflow_actions ) );
			}
		);
	endif;
	?>

	<?php
	if ( $mankai_sid && $mankai_return_mobile_url ) {
		$mankai_date_v         = (string) ( $mankai_detail['session_date_ymd'] ?? '' );
		$mankai_st_now         = function_exists( 'mankai_portal_session_status_display_slug' )
			? mankai_portal_session_status_display_slug( (string) ( $mankai_detail['status_raw'] ?? 'booked' ) )
			: sanitize_key( (string) ( $mankai_detail['status_raw'] ?? 'booked' ) );
		$mankai_status_options = function_exists( 'mankai_get_session_status_options' )
			? mankai_get_session_status_options()
			: array(
				'payment_pending' => __( 'Payment pending', 'mankai-crm' ),
				'booked'          => __( 'Booked', 'mankai-crm' ),
				'shoot_completed' => __( 'Shoot completed', 'mankai-crm' ),
				'delivered'       => __( 'Delivered', 'mankai-crm' ),
				'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
				'no_show'         => __( 'No-show', 'mankai-crm' ),
			);
		mankai_mobile_sheet(
			'cpm-sheet-edit',
			__( 'Quick edit', 'mankai-crm' ),
			static function () use ( $mankai_sid, $mankai_date_v, $mankai_st_now, $mankai_status_options, $mankai_return_mobile_url ) {
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cpm-sheet-form">
					<?php wp_nonce_field( 'mankai_portal_mobile_quick_session', 'cp_portal_mobile_quick_session_nonce' ); ?>
					<input type="hidden" name="action" value="mankai_portal_mobile_quick_session" />
					<input type="hidden" name="session_id" value="<?php echo esc_attr( (string) $mankai_sid ); ?>" />
					<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_mobile_url ); ?>" />
					<?php // What the sheet opened with: a session moved or cancelled since keeps that (sessions/stale-forms.php). ?>
					<input type="hidden" name="session_date_loaded" value="<?php echo esc_attr( $mankai_date_v ); ?>" />
					<input type="hidden" name="session_status_loaded" value="<?php echo esc_attr( $mankai_st_now ); ?>" />
					<div class="cpm-field">
						<label class="cpm-label" for="cpm-qs-date"><?php esc_html_e( 'Session date', 'mankai-crm' ); ?></label>
						<input type="date" class="cpm-input" id="cpm-qs-date" name="session_date" value="<?php echo esc_attr( $mankai_date_v ); ?>" />
					</div>
					<div class="cpm-field">
						<label class="cpm-label" for="cpm-qs-status"><?php esc_html_e( 'Status', 'mankai-crm' ); ?></label>
						<select class="cpm-input" id="cpm-qs-status" name="session_status">
							<?php foreach ( $mankai_status_options as $mankai_k => $mankai_lbl ) : ?>
								<option value="<?php echo esc_attr( (string) $mankai_k ); ?>" <?php selected( $mankai_st_now, $mankai_k ); ?>><?php echo esc_html( (string) $mankai_lbl ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php
					mankai_mobile_sheet_footer(
						array(
							'sheet_id' => 'cpm-sheet-edit',
							'label'    => __( 'Save', 'mankai-crm' ),
						)
					);
					?>
				</form>
				<?php
			}
		);
		// Saving a status the client hears about asks first, in the app's dialog (assets/js/mobile/session-status-confirm.js).
		$mankai_status_asks = array();
		foreach ( array_keys( mankai_mobile_status_confirm_kinds() ) as $mankai_ask_slug ) {
			if ( isset( $mankai_status_options[ $mankai_ask_slug ] ) ) {
				$mankai_status_asks[ $mankai_ask_slug ] = mankai_mobile_status_confirm( 'session', $mankai_sid, $mankai_ask_slug );
			}
		}
		mankai_portal_print_script_file(
			'mankai-mobile-session-status-confirm',
			'assets/js/mobile/session-status-confirm.js',
			array(
				'mankaiMobileSessionStatusConfirm' => array(
					'sheetId' => 'cpm-sheet-edit',
					'loaded'  => $mankai_st_now,
					'asks'    => $mankai_status_asks,
				),
			)
		);
	}

	if ( $mankai_sid ) {
		$mankai_ses_return    = $mankai_return_mobile_url ? $mankai_return_mobile_url : $mankai_back_url;
		$mankai_ses_notes_val = (string) get_post_meta( $mankai_sid, 'mankai_session_notes', true );

		mankai_mobile_sheet(
			'cpm-sheet-record-payment',
			__( 'Record payment', 'mankai-crm' ),
			static function () use ( $mankai_sid, $mankai_ses_return ) {
				mankai_mobile_partial(
					'shared/sheet-record-payment',
					array(
						'entity_id'  => $mankai_sid,
						'return_url' => $mankai_ses_return,
						'sheet_id'   => 'cpm-sheet-record-payment',
					)
				);
			}
		);

		mankai_mobile_sheet(
			'cpm-sheet-log-expense',
			__( 'Log expense', 'mankai-crm' ),
			static function () use ( $mankai_sid, $mankai_ses_return ) {
				mankai_mobile_partial(
					'shared/sheet-log-expense',
					array(
						'entity_id'  => $mankai_sid,
						'return_url' => $mankai_ses_return,
						'sheet_id'   => 'cpm-sheet-log-expense',
					)
				);
			}
		);

		mankai_mobile_sheet(
			'cpm-sheet-add-note',
			__( 'Internal notes', 'mankai-crm' ),
			static function () use ( $mankai_sid, $mankai_ses_notes_val ) {
				mankai_mobile_partial(
					'shared/sheet-add-note',
					array(
						'entity_id'     => $mankai_sid,
						'entity_type'   => 'session',
						'current_notes' => $mankai_ses_notes_val,
						'sheet_id'      => 'cpm-sheet-add-note',
					)
				);
			}
		);

		// B2-15: the orphaned send-document sheet. Same capability gate as the
		// grid action in mankai_mobile_data_sessions() so the sheet cannot be
		// reached by someone whose submit would be refused by the handler.
		if ( function_exists( 'mankai_portal_user_can_manage_document_templates' )
			&& mankai_portal_user_can_manage_document_templates() ) {
			mankai_mobile_sheet(
				'cpm-sheet-send-document',
				__( 'Send document', 'mankai-crm' ),
				static function () use ( $mankai_sid ) {
					mankai_mobile_partial(
						'shared/sheet-send-document',
						array(
							'entity_id' => $mankai_sid,
							'sheet_id'  => 'cpm-sheet-send-document',
						)
					);
				}
			);
		}
	}

	if ( $mankai_has_session_type && $mankai_session_type_sheet ) {
		mankai_mobile_sheet(
			'cpm-sheet-session-type',
			__( 'Session type', 'mankai-crm' ),
			static function () use ( $mankai_session_type_sheet ) {
				mankai_mobile_partial( 'shared/sheet-session-type', array( 'sheet' => $mankai_session_type_sheet ) );
			}
		);
	}

	if ( $mankai_has_session_addons && $mankai_session_addons_sheet && $mankai_sid ) {
		$mankai_ses_addons_return = $mankai_return_mobile_url ? $mankai_return_mobile_url : $mankai_back_url;
		mankai_mobile_sheet(
			'cpm-sheet-session-addons',
			__( 'Add-ons', 'mankai-crm' ),
			static function () use ( $mankai_sid, $mankai_ses_addons_return, $mankai_session_addons_sheet ) {
				mankai_mobile_partial(
					'shared/sheet-session-addons',
					array(
						'entity_id'  => $mankai_sid,
						'return_url' => $mankai_ses_addons_return,
						'sheet_id'   => 'cpm-sheet-session-addons',
						'addons'     => $mankai_session_addons_sheet,
					)
				);
			}
		);
	}

	if ( ! empty( $mankai_fb_payload ) ) {
		$mankai_pw_sheet_map = array(
			'q' => array(
				'id'    => 'cpm-sheet-pw-questionnaire',
				'title' => __( 'Questionnaire', 'mankai-crm' ),
				'key'   => 'questionnaire_html',
			),
			'c' => array(
				'id'    => 'cpm-sheet-pw-contract',
				'title' => __( 'Contract', 'mankai-crm' ),
				'key'   => 'contract_html',
			),
			'r' => array(
				'id'    => 'cpm-sheet-pw-retainer',
				'title' => __( 'Retainer', 'mankai-crm' ),
				'key'   => 'retainer_html',
			),
			'b' => array(
				'id'    => 'cpm-sheet-pw-balance',
				'title' => __( 'Balance & payments', 'mankai-crm' ),
				'key'   => 'balance_html',
			),
		);
		foreach ( $mankai_pw_sheet_map as $mankai_pw_k => $mankai_pw_cfg ) {
			if ( empty( $mankai_fb_payload[ $mankai_pw_cfg['key'] ] ) ) {
				continue;
			}
			$mankai_pw_html = $mankai_fb_payload[ $mankai_pw_cfg['key'] ];
			mankai_mobile_sheet(
				$mankai_pw_cfg['id'],
				$mankai_pw_cfg['title'],
				static function () use ( $mankai_pw_html ) {
					echo '<div class="cpm-pw-layer cpm-pw-layer--flat">' . wp_kses( $mankai_pw_html, mankai_mobile_allowed_html() ) . '</div>';
				}
			);
		}
	}

	$mankai_resched_session_type = isset( $mankai_resched_session_type ) ? (string) $mankai_resched_session_type : '';
	$mankai_resched_duration     = isset( $mankai_resched_duration ) ? (int) $mankai_resched_duration : 60;
	if ( $mankai_sid ) {
		$mankai_type_label_resched = $mankai_type_label ? $mankai_type_label : (string) ( $mankai_detail['session_type_label'] ?? __( 'Session', 'mankai-crm' ) );
		mankai_mobile_sheet(
			'cpm-sheet-reschedule',
			__( 'Reschedule', 'mankai-crm' ),
			static function () use ( $mankai_type_label_resched, $mankai_resched_duration ) {
				mankai_mobile_partial(
					'shared/sheet-reschedule',
					array(
						'type_label' => $mankai_type_label_resched,
						'type_raw'   => 'session',
						'duration'   => $mankai_resched_duration,
					)
				);
			},
			array(),
			array(
				'data-cpm-ev-resched' => '1',
				'data-ev-id'          => (string) $mankai_sid,
				'data-ev-type'        => 'session',
				'data-slot-mode'      => 'session',
				'data-slot-type'      => $mankai_resched_session_type,
				'data-slot-duration'  => (string) $mankai_resched_duration,
				'data-slot-date'      => (string) ( $mankai_detail['session_date_ymd'] ?? '' ),
			)
		);
		mankai_portal_print_script_file(
			'mankai-mobile-session-reschedule',
			'assets/js/mobile/session-reschedule.js',
			array(
				'mankaiMobileSessionReschedule' => array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'calNonce' => wp_create_nonce( 'mankai_cal_nonce' ),
					'i18n'     => array_merge(
						mankai_mobile_short_date_names(),
						array(
							'saving'      => __( 'Saving…', 'mankai-crm' ),
							'confirm'     => __( 'Confirm reschedule', 'mankai-crm' ),
							'rescheduled' => __( 'Rescheduled!', 'mankai-crm' ),
							'saveFailed'  => __( 'Could not save. Try again.', 'mankai-crm' ),
							'loading'     => __( 'Loading…', 'mankai-crm' ),
							'noSlots'     => __( 'No available times for this day.', 'mankai-crm' ),
							'slotsFailed' => __( 'Could not load slots.', 'mankai-crm' ),
							'pickDay'     => __( 'Pick a day to see available times', 'mankai-crm' ),
						)
					),
				),
			)
		);
	}
	?>

	<?php
	// The outcome of the last save, from the flag its redirect left: a toast (and the Reschedule sheet when
	// a longer session no longer fits), then the flags leave the address bar. A rejected quick-edit status
	// change, or a date or status left out as stale, redirects with cp_session_quick_error instead of _saved.
	$mankai_session_flash  = array(
		'toasts' => array(),
		'strip'  => array(),
	);
	$mankai_addons_flash   = mankai_request_get_key( 'cp_session_addons_saved' );
	$mankai_addons_resched = mankai_request_get_key( 'cp_session_addons_reschedule' );
	$mankai_addons_error   = mankai_request_get_key( 'cp_session_addons_error' );
	if ( '1' === $mankai_addons_flash ) {
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'success',
			'title'   => __( 'Saved', 'mankai-crm' ),
			'message' => __( 'Add-ons saved.', 'mankai-crm' ),
		);
	} elseif ( '1' === $mankai_addons_resched ) {
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'warning',
			'title'   => __( 'Reschedule needed', 'mankai-crm' ),
			'message' => __( 'This longer session no longer fits the current time. Pick a new slot - add-ons save after that.', 'mankai-crm' ),
			'sheet'   => 'cpm-sheet-reschedule',
		);
	} elseif ( '1' === $mankai_addons_error ) {
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'error',
			'title'   => __( 'Error', 'mankai-crm' ),
			'message' => __( 'Could not save add-ons.', 'mankai-crm' ),
		);
	}
	if ( $mankai_session_flash['toasts'] ) {
		$mankai_session_flash['strip'] = array( 'cp_session_addons_saved', 'cp_session_addons_reschedule', 'cp_session_addons_error' );
	}
	$mankai_quick_saved = mankai_request_get_key( 'cp_session_quick_saved' );
	$mankai_quick_error = mankai_request_get_key( 'cp_session_quick_error' );
	if ( 'stale' === $mankai_quick_error ) {
		// The sheet's date or status still showed what it opened with, and the session had changed since
		// (sessions/stale-forms.php): that value was left out; anything else staff changed was saved.
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'error',
			'title'   => __( 'Date or status not saved', 'mankai-crm' ),
			'message' => function_exists( 'mankai_portal_session_stale_drop_message' ) ? mankai_portal_session_stale_drop_message() : '',
		);
	} elseif ( '' !== $mankai_quick_error ) {
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'error',
			'title'   => __( 'Not saved', 'mankai-crm' ),
			'message' => __( 'That status change is not allowed from the current status.', 'mankai-crm' ),
		);
	} elseif ( '1' === $mankai_quick_saved ) {
		$mankai_session_flash['toasts'][] = array(
			'variant' => 'success',
			'title'   => __( 'Saved', 'mankai-crm' ),
			'message' => __( 'Session updated.', 'mankai-crm' ),
		);
	}
	if ( '' !== $mankai_quick_error || '1' === $mankai_quick_saved ) {
		array_push( $mankai_session_flash['strip'], 'cp_session_quick_saved', 'cp_session_quick_error' );
	}
	if ( $mankai_session_flash['toasts'] ) {
		mankai_portal_print_script_file( 'mankai-mobile-session-flash', 'assets/js/mobile/session-flash.js', array( 'mankaiMobileSessionFlash' => $mankai_session_flash ) );
	}
	?>
</div>

