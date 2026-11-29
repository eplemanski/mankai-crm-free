<?php
/**
 * The client profile's sections: what mankai_admin_portal_render_user_profile() (users-page.php) prints, in order.
 * Each section starts and ends at a PHP tag of the page, so the markup and the whitespace between the tags are
 * exactly the page's: keep a section's first and last lines as they are.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the profile page: its wrap, notices, user card, story, appointments, questionnaire answers and side panel.
 *
 * @param WP_User              $user The user.
 * @param array<string, mixed> $view The profile data mankai_admin_portal_render_user_profile() gathered.
 */
function mankai_admin_portal_user_profile_render_page( $user, array $view ) {
	$user_id  = $view['user_id'];
	$sessions = $view['sessions'];
	?>


	<?php
	$user_registered_fmt = $user->user_registered ? mankai_portal_client_date_wall( 'long', strtotime( $user->user_registered ) ) : '-';
	$entity_count        = count( $sessions );
	$currency_sym        = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol() : '$';
	?>

	<div class="wrap admin-page-layout cp-sv-wrap cp-sv-view cp-sv-view--flat cp-up-profile" data-cp-entity-panel-nonce="<?php echo esc_attr( wp_create_nonce( 'mankai_portal_entity_panel' ) ); ?>" data-cp-entity-type="user" data-cp-entity-id="<?php echo esc_attr( (string) $user_id ); ?>">

	<?php
	mankai_admin_portal_user_profile_render_notices( $view );
	mankai_admin_portal_user_profile_render_user_card( $view, $user_registered_fmt, $entity_count, $currency_sym );
	mankai_admin_portal_user_profile_render_story_card( $view );
	mankai_admin_portal_user_profile_render_appointments( $view['lead_appointments'] );
	mankai_admin_portal_user_profile_render_questionnaires( $sessions, $view['leads'] );
	mankai_admin_portal_user_profile_render_panels( $user_id, $view['prefs'], $view['form_url'] );
	?>
	</div><!-- /.cp-up-profile wrap -->

	<?php
}

/**
 * Prints the next-steps banner after a lead conversion and the notes-saved and client-added notices.
 *
 * @param array<string, mixed> $view The profile data.
 */
function mankai_admin_portal_user_profile_render_notices( array $view ) {
	$from_convert        = $view['from_convert'];
	$quote_url           = $view['quote_url'];
	$create_session_url  = $view['create_session_url'];
	$create_entity_url   = $view['create_entity_url'];
	$dismiss_convert_url = $view['dismiss_convert_url'];
	$saved               = $view['saved'];
	$created             = $view['created'];
	if ( $from_convert ) :
		?>
		<div class="cp-up-convert-banner" role="region" aria-label="<?php echo esc_attr__( 'Next steps after lead conversion', 'mankai-crm' ); ?>">
			<span class="cp-up-convert-banner__label"><?php esc_html_e( 'Lead converted - you are on the client profile. Next:', 'mankai-crm' ); ?></span>
			<span class="cp-up-convert-banner__actions">
				<?php if ( $quote_url ) : ?>
					<a href="<?php echo esc_url( $quote_url ); ?>" class="crm-btn crm-btn--primary crm-btn--sm"><?php esc_html_e( 'Create quote', 'mankai-crm' ); ?></a>
				<?php endif; ?>
				<?php if ( $create_session_url ) : ?>
					<a href="<?php echo esc_url( $create_session_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php esc_html_e( 'Add session', 'mankai-crm' ); ?></a>
				<?php endif; ?>
				<?php if ( ! $create_session_url && $create_entity_url ) : ?>
					<a href="<?php echo esc_url( $create_entity_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php esc_html_e( 'Add session', 'mankai-crm' ); ?></a>
				<?php endif; ?>
				<?php if ( $dismiss_convert_url ) : ?>
					<a href="<?php echo esc_url( $dismiss_convert_url ); ?>" class="crm-link-action cp-up-convert-banner__dismiss"><?php esc_html_e( 'Dismiss', 'mankai-crm' ); ?></a>
				<?php endif; ?>
			</span>
		</div>
	<?php endif; ?>

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--success" role="status"><p><?php esc_html_e( 'Preferences saved.', 'mankai-crm' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $created ) : ?>
		<div class="notice notice-success is-dismissible cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--success" role="status"><p><?php esc_html_e( 'Client added.', 'mankai-crm' ); ?></p></div>
	<?php // phpcs:ignore Generic.WhiteSpace.ScopeIndent.Incorrect -- the tab before this tag is printed: it is the page's own indent.
	endif;
}

/**
 * Opens the page grid and its main column, then prints the user card: avatar, name, email, phone and
 * registration date, the sessions and total value summary, internal notes, the contact row and the latest chat
 * rating.
 *
 * @param array<string, mixed> $view                The profile data.
 * @param string               $user_registered_fmt Registration date, formatted.
 * @param int                  $entity_count        How many sessions the profile shows.
 * @param string               $currency_sym        Currency symbol for the total value.
 */
function mankai_admin_portal_user_profile_render_user_card( array $view, $user_registered_fmt, $entity_count, $currency_sym ) {
	$user_id    = $view['user_id'];
	$full_name  = $view['full_name'];
	$email      = $view['email'];
	$phone      = $view['phone'];
	$work       = $view['work'];
	$total_owed = $view['total_owed'];
	$prefs      = $view['prefs'];
	?>

	<div class="cp-sv-grid">
	<div class="cp-sv-main">

	<!-- User card: avatar + identity + snap on one row; notes full-width below -->
	<div class="crm-card cp-up-user-card">
		<div class="crm-card__body">
			<div class="cp-up-user-card__top">
				<div class="cp-up-user-avatar-wrap"><?php echo function_exists( 'mankai_ui_person_avatar' ) ? mankai_ui_person_avatar( $user_id, $full_name, 'xl' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_ui_person_avatar_html(). ?></div>
				<div class="cp-up-user-card__main">
					<div class="cp-up-profile__name-row">
						<h1 class="crm-page-head__title"><?php echo esc_html( $full_name ); ?></h1>
					</div>
					<p class="cp-up-user-meta-line">
						<a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a>
						<span class="cp-up-user-meta-sep" aria-hidden="true">|</span>
						<?php if ( $phone ) : ?>
							<span>(<?php echo esc_html( $phone ); ?>)</span>
							<span class="cp-up-user-meta-sep" aria-hidden="true">|</span>
						<?php endif; ?>
						<span><?php esc_html_e( 'Registered:', 'mankai-crm' ); ?> <?php echo esc_html( $user_registered_fmt ); ?></span>
					</p>
				</div>
				<div class="cp-up-user-snap" aria-label="<?php echo esc_attr__( 'Client summary', 'mankai-crm' ); ?>">
					<div class="cp-up-user-snap__row">
						<span class="cp-up-user-snap__label"><?php echo esc_html( ! empty( $work['snap_label'] ) ? $work['snap_label'] : __( 'Sessions', 'mankai-crm' ) ); ?></span>
						<span class="cp-up-user-snap__val"><?php echo esc_html( (string) $entity_count ); ?></span>
					</div>
					<div class="cp-up-user-snap__row">
						<span class="cp-up-user-snap__label"><?php esc_html_e( 'Total value', 'mankai-crm' ); ?></span>
						<span class="cp-up-user-snap__val"><?php echo esc_html( $currency_sym . number_format( (float) $total_owed, 2 ) ); ?></span>
					</div>
				</div>
			</div>
			<?php $prefs_trim = trim( (string) $prefs ); ?>
			<div class="cp-up-user-notes-row<?php echo '' === $prefs_trim ? ' cp-up-user-notes-row--empty' : ''; ?>">
				<span class="cp-up-user-notes-label"><?php esc_html_e( 'Internal notes', 'mankai-crm' ); ?></span>
				<div class="cp-up-user-notes-text">
					<?php
					if ( '' !== $prefs_trim ) {
						echo nl2br( esc_html( $prefs ) );
					} else {
						echo '<span class="cp-up-user-notes-empty">' . esc_html__( 'None yet.', 'mankai-crm' ) . '</span>';
					}
					?>
				</div>
			</div>
			<?php
			if ( function_exists( 'mankai_crm_ux_render_contact_row' ) ) {
				mankai_crm_ux_render_contact_row( $email, $user_id, $full_name );
			}
			// Latest chat rating; the full history opens in the side panel.
			if ( function_exists( 'mankai_conv_csat_echo_profile_row' ) ) {
				mankai_conv_csat_echo_profile_row( $user_id );
			}
			?>
		</div>
	</div>

	<!-- Relationship story + session detail (same slide index) -->
	<?php
}

/**
 * Prints the relationship story card: one slide per session or open quote (or one to get started), with a pager
 * and its script when there are several.
 *
 * @param array<string, mixed> $view The profile data.
 */
function mankai_admin_portal_user_profile_render_story_card( array $view ) {
	$tl_slides = $view['tl_slides'];
	$work      = $view['work'];
	?>
	<?php if ( ! empty( $tl_slides ) ) : ?>
	<div class="crm-card cp-up-tl-card" id="cp-up-tl-card">
		<div class="crm-card__header cp-up-tl-card__header">
			<h2 class="crm-card__title cp-up-tl-card-h"><?php echo esc_html( ! empty( $work['section_title'] ) ? $work['section_title'] : __( 'Sessions & progress', 'mankai-crm' ) ); ?></h2>
			<?php if ( count( $tl_slides ) > 1 ) : ?>
			<div class="cp-up-tl-pager" role="group" aria-label="<?php echo esc_attr( ! empty( $work['browse_aria'] ) ? $work['browse_aria'] : __( 'Browse sessions', 'mankai-crm' ) ); ?>">
				<button type="button" class="cp-up-tl-arrow" id="cp-up-tl-prev" aria-label="<?php echo esc_attr__( 'Previous', 'mankai-crm' ); ?>">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
				</button>
				<span class="cp-up-tl-counter" id="cp-up-tl-counter" aria-live="polite"></span>
				<button type="button" class="cp-up-tl-arrow" id="cp-up-tl-next" aria-label="<?php echo esc_attr__( 'Next', 'mankai-crm' ); ?>">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
				</button>
			</div>
			<?php endif; ?>
		</div>
		<div class="crm-card__body">

			<?php
			foreach ( $tl_slides as $slide_idx => $slide ) :
				mankai_admin_portal_user_profile_render_story_slide( $slide_idx, $slide, $view );
			endforeach;
			?>
		</div>
	</div>
		<?php
		if ( count( $tl_slides ) > 1 ) {
			mankai_portal_print_script_file(
				'mankai-user-profile-timeline',
				'assets/js/user-profile-timeline.js',
				array(
					'mankaiUserTimeline' => array(
						/* translators: 1: current slide number, 2: total slides */
						'counter' => __( '%1$d of %2$d', 'mankai-crm' ),
					),
				)
			);
		}
		?>
	<?php endif; ?>

	<?php
}

/**
 * Prints one story slide: the session's title, status, link and date, the path it took, its beats, and what an
 * open quote (open it) or an empty profile (start a quote or a session) can do next.
 *
 * @param int                  $slide_idx Slide index; the first slide starts active.
 * @param array                $slide     The slide, from mankai_up_build_timelines().
 * @param array<string, mixed> $view      The profile data.
 */
function mankai_admin_portal_user_profile_render_story_slide( $slide_idx, $slide, array $view ) {
	$work               = $view['work'];
	$quote_url          = $view['quote_url'];
	$create_session_url = $view['create_session_url'];
	$create_entity_url  = $view['create_entity_url'];

	$milestones  = isset( $slide['milestones'] ) && is_array( $slide['milestones'] ) ? $slide['milestones'] : array();
	$path_key    = isset( $slide['path'] ) ? sanitize_key( (string) $slide['path'] ) : '';
	$path_label  = isset( $slide['path_label'] ) ? (string) $slide['path_label'] : '';
	$path_lede   = isset( $slide['path_lede'] ) ? (string) $slide['path_lede'] : '';
	$now_label   = isset( $slide['now_label'] ) ? (string) $slide['now_label'] : '';
	$slide_etype = isset( $slide['type'] ) ? (string) $slide['type'] : '';
	$card_row    = mankai_admin_portal_user_profile_story_card_row( $slide_idx, $slide, $slide_etype, $view['sp_cards'] );
	?>
			<div class="cp-up-tl-slide<?php echo 0 === $slide_idx ? ' is-active' : ''; ?>" data-tl-slide="<?php echo (int) $slide_idx; ?>" data-tl-title="<?php echo esc_attr( $slide['title'] ); ?>">
				<div class="cp-up-story">
					<div class="cp-up-story__session">
						<div class="cp-up-story__session-head">
							<div class="cp-up-story__session-identity">
								<h3 class="cp-up-story__session-title"><?php echo esc_html( $slide['title'] ); ?></h3>
								<?php if ( $card_row ) : ?>
								<span class="cp-up-story__status" style="background:<?php echo esc_attr( $card_row['status_color'] ); ?>;"><?php echo esc_html( $card_row['status_label'] ); ?></span>
								<?php endif; ?>
							</div>
							<?php
							if ( $card_row && ! empty( $card_row['view_url'] ) ) :
								?>
							<a href="<?php echo esc_url( $card_row['view_url'] ); ?>" class="crm-btn crm-btn--primary crm-btn--sm cp-up-story__view"><?php esc_html_e( 'View session', 'mankai-crm' ); ?></a>
							<?php endif; ?>
						</div>
						<?php if ( $card_row && ! empty( $card_row['date'] ) ) : ?>
						<p class="cp-up-story__session-meta"><?php echo esc_html( $card_row['date'] ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( $path_label || $path_lede ) : ?>
					<div class="cp-up-story__path">
						<?php if ( $path_label ) : ?>
						<span class="cp-up-story__path-chip cp-up-story__path-chip--<?php echo esc_attr( $path_key ? $path_key : 'default' ); ?>"><?php echo esc_html( $path_label ); ?></span>
						<?php endif; ?>
						<?php if ( $now_label ) : ?>
						<span class="cp-up-story__now"><?php echo esc_html( sprintf( /* translators: %s: current story beat label */ __( 'Now: %s', 'mankai-crm' ), $now_label ) ); ?></span>
						<?php endif; ?>
						<?php if ( $path_lede ) : ?>
						<p class="cp-up-story__path-lede"><?php echo esc_html( $path_lede ); ?></p>
						<?php endif; ?>
					</div>
					<?php endif; ?>

					<?php
					mankai_admin_portal_user_profile_render_story_beats( $milestones );
					if ( 'quote' === $slide_etype ) :
						?>
					<div class="cp-up-story__empty">
						<p class="cp-up-tl-empty-entity__lede"><?php esc_html_e( 'This quote has not turned into a session yet.', 'mankai-crm' ); ?></p>
						<span class="cp-up-tl-empty-entity__actions">
							<?php
							$qid    = isset( $slide['quote_id'] ) ? absint( $slide['quote_id'] ) : 0;
							$q_view = ( $qid && function_exists( 'mankai_quote_portal_view_url' ) ) ? mankai_quote_portal_view_url( $qid ) : '';
							if ( ! $q_view && $qid && function_exists( 'mankai_admin_portal_url' ) ) {
								$q_view = mankai_admin_portal_url( 'quotes', array( 'cp_quote_id' => $qid ) );
							}
							?>
							<?php if ( $q_view ) : ?>
								<a href="<?php echo esc_url( $q_view ); ?>" class="crm-btn crm-btn--primary crm-btn--sm"><?php esc_html_e( 'Open quote', 'mankai-crm' ); ?></a>
							<?php endif; ?>
						</span>
					</div>
					<?php elseif ( 'none' === $slide_etype ) : ?>
					<div class="cp-up-story__empty">
						<p class="cp-up-tl-empty-entity__lede"><?php echo esc_html( ! empty( $work['empty_cta_lede'] ) ? $work['empty_cta_lede'] : __( 'No sessions yet. Create one to track progress here.', 'mankai-crm' ) ); ?></p>
						<span class="cp-up-tl-empty-entity__actions">
							<?php if ( $quote_url ) : ?>
								<a href="<?php echo esc_url( $quote_url ); ?>" class="crm-btn crm-btn--secondary crm-btn--sm"><?php esc_html_e( 'New quote', 'mankai-crm' ); ?></a>
							<?php endif; ?>
							<?php if ( $create_session_url ) : ?>
								<a href="<?php echo esc_url( $create_session_url ); ?>" class="crm-btn crm-btn--primary crm-btn--sm"><?php esc_html_e( 'Add session', 'mankai-crm' ); ?></a>
							<?php endif; ?>
							<?php if ( ! $create_session_url && $create_entity_url ) : ?>
								<a href="<?php echo esc_url( $create_entity_url ); ?>" class="crm-btn crm-btn--primary crm-btn--sm"><?php esc_html_e( 'Add session', 'mankai-crm' ); ?></a>
							<?php endif; ?>
						</span>
					</div>
					<?php endif; ?>
				</div>
			</div>
			<?php
}

/**
 * The session card a story slide shows: the card with the slide's session ID, else one with the same title and
 * type, else the card at the slide's index. Only session slides have one.
 *
 * @param int    $slide_idx   Slide index.
 * @param array  $slide       The slide.
 * @param string $slide_etype The slide's type: session, quote or none.
 * @param array  $sp_cards    Session cards, from mankai_up_build_entity_cards().
 * @return array|null The card, or null.
 */
function mankai_admin_portal_user_profile_story_card_row( $slide_idx, $slide, $slide_etype, $sp_cards ) {
	$card_row  = null;
	$slide_eid = isset( $slide['id'] ) ? absint( $slide['id'] ) : 0;
	if ( 'session' === $slide_etype ) {
		foreach ( $sp_cards as $cand ) {
			if ( $slide_eid && isset( $cand['id'] ) && (int) $cand['id'] === $slide_eid ) {
				$card_row = $cand;
				break;
			}
			if ( ! $card_row && isset( $cand['title'], $cand['type'] ) && $cand['type'] === $slide_etype && $cand['title'] === $slide['title'] ) {
				$card_row = $cand;
			}
		}
		if ( ! $card_row && isset( $sp_cards[ $slide_idx ] ) ) {
			$card_row = $sp_cards[ $slide_idx ];
		}
	}

	return $card_row;
}

/**
 * Prints a story slide's beats: each done, now or upcoming, with its date (or "Up next") and detail.
 *
 * @param array $milestones The slide's beats.
 */
function mankai_admin_portal_user_profile_render_story_beats( $milestones ) {
	$svg_story_check = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
	$svg_story_now   = '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="5"/></svg>';
	$svg_story_todo  = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8"/></svg>';
	if ( ! empty( $milestones ) ) :
		?>
					<ol class="cp-up-story__beats">
						<?php
						foreach ( $milestones as $ms ) :
							$is_done  = ! empty( $ms['done'] );
							$is_now   = ! empty( $ms['active'] );
							$beat_cls = $is_done ? 'is-done' : ( $is_now ? 'is-now' : 'is-upcoming' );
							?>
						<li class="cp-up-story__beat <?php echo esc_attr( $beat_cls ); ?>">
							<div class="cp-up-story__rail" aria-hidden="true">
								<span class="cp-up-story__dot"><?php // phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentBeforeOpen, Squiz.PHP.EmbeddedPhp.ContentAfterOpen -- the tag opens mid-line on purpose: a line break before it would print into the element.
								if ( $is_done ) {
									echo $svg_story_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
								} elseif ( $is_now ) {
									echo $svg_story_now; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
								} else {
									echo $svg_story_todo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
								}
								// phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentAfterEnd -- the tag closes mid-line on purpose: a line break after it would print into the element.
								?></span>
							</div>
							<div class="cp-up-story__beat-body">
								<div class="cp-up-story__beat-top">
									<span class="cp-up-story__beat-label"><?php echo esc_html( (string) ( $ms['label'] ?? '' ) ); ?></span>
									<?php if ( ! empty( $ms['date'] ) ) : ?>
									<span class="cp-up-story__beat-date"><?php echo esc_html( (string) $ms['date'] ); ?></span>
									<?php elseif ( $is_now ) : ?>
									<span class="cp-up-story__beat-date cp-up-story__beat-date--now"><?php esc_html_e( 'Up next', 'mankai-crm' ); ?></span>
									<?php endif; ?>
								</div>
								<?php if ( ! empty( $ms['detail'] ) ) : ?>
								<p class="cp-up-story__beat-detail"><?php echo esc_html( (string) $ms['detail'] ); ?></p>
								<?php endif; ?>
							</div>
						</li>
						<?php endforeach; ?>
					</ol>
					<?php endif; ?>

					<?php
}

/**
 * Prints the appointments card: each lead appointment's date, time and length, its questionnaire and its edit link.
 *
 * @param array $lead_appointments From mankai_admin_portal_user_profile_lead_appointments().
 */
function mankai_admin_portal_user_profile_render_appointments( $lead_appointments ) {
	if ( ! empty( $lead_appointments ) ) :
		?>
	<div class="crm-card cp-up-appt-card">
		<div class="crm-card__header">
			<h2 class="crm-card__title"><?php esc_html_e( 'Appointments', 'mankai-crm' ); ?></h2>
			<?php if ( function_exists( 'mankai_admin_portal_url' ) ) : ?>
			<a href="<?php echo esc_url( mankai_admin_portal_url( 'calendar' ) ); ?>" class="crm-btn crm-btn--sm crm-btn--secondary"><?php esc_html_e( 'Calendar', 'mankai-crm' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="crm-card__body">
			<?php
			foreach ( $lead_appointments as $ap ) :
				$ap_ts    = $ap['sort_ts'] ? (int) $ap['sort_ts'] : strtotime( $ap['date'] . ' ' . $ap['time'] );
				$date_txt = $ap_ts ? mankai_portal_client_date_wall( 'long', $ap_ts ) : $ap['date'];
				$time_txt = $ap_ts ? mankai_portal_client_date_wall( 'time', $ap_ts ) : $ap['time'];
				$is_past  = $ap_ts && $ap_ts < current_time( 'timestamp' );
				?>
			<div class="cp-up-thread<?php echo $is_past ? ' cp-up-thread--past' : ''; ?>">
				<span class="cp-up-thread__dot" aria-hidden="true"></span>
				<div class="cp-up-thread__body">
					<div class="cp-up-thread__subj"><?php echo esc_html( $ap['title'] ); ?></div>
					<div class="cp-up-thread__sub">
						<?php
						echo esc_html( $date_txt . ' · ' . $time_txt );
						if ( ! empty( $ap['duration'] ) ) {
							echo esc_html( ' · ' . mankai_portal_duration_words( (int) $ap['duration'] ) );
						}
						?>
					</div>
					<?php
					$ap_lid      = isset( $ap['lead_id'] ) ? absint( $ap['lead_id'] ) : 0;
					$ap_q_ans    = ( $ap_lid && function_exists( 'mankai_fb_get_questionnaire_answers' ) ) ? mankai_fb_get_questionnaire_answers( $ap_lid ) : array();
					$ap_q_form   = ( $ap_lid && function_exists( 'mankai_fb_get_form_for_post' ) ) ? mankai_fb_get_form_for_post( $ap_lid ) : null;
					$ap_q_title  = ( is_array( $ap_q_form ) && ! empty( $ap_q_form['title'] ) ) ? (string) $ap_q_form['title'] : __( 'Intake questionnaire', 'mankai-crm' );
					$ap_q_linked = $ap_lid && ( ! empty( $ap_q_ans ) || absint( get_post_meta( $ap_lid, 'mankai_intake_form_id', true ) ) > 0 || (string) get_post_meta( $ap_lid, '_mankai_questionnaire_form_id', true ) !== '' );
					if ( $ap_q_linked ) :
						?>
					<div class="cp-up-appt-qblock">
						<strong><?php esc_html_e( 'Questionnaire', 'mankai-crm' ); ?>:</strong>
						<?php echo esc_html( $ap_q_title ); ?>
						<?php if ( ! empty( $ap_q_ans ) && $ap_lid ) : ?>
							· <button type="button" class="crm-link-action cp-up-appt-qbtn" data-cp-qview-post="<?php echo esc_attr( (string) $ap_lid ); ?>"><?php esc_html_e( 'View responses', 'mankai-crm' ); ?></button>
						<?php else : ?>
							<span class="cp-up-appt-qmuted"> - <?php esc_html_e( 'No responses yet', 'mankai-crm' ); ?></span>
						<?php endif; ?>
					</div>
					<?php endif; ?>
				</div>
				<span class="cp-up-thread__meta">
					<span class="cp-admin-tag cp-up-thread__meta-tag"><?php echo esc_html( $ap['status_lbl'] ); ?></span>
					<?php if ( ! empty( $ap['edit_url'] ) ) : ?>
						<?php echo mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), '', array( 'href' => $ap['edit_url'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?>
					<?php endif; ?>
				</span>
			</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>

	<?php /* Active Threads section removed - replaced by Recent Message card in top stats */ ?>

	<?php
}

/**
 * Prints the questionnaire responses card: one collapsible block per session or lead with answers.
 *
 * @param array $sessions Session IDs the profile shows.
 * @param array $leads    Lead posts.
 */
function mankai_admin_portal_user_profile_render_questionnaires( $sessions, $leads ) {
	// -- Collapsible sections --
	$q_sources = mankai_admin_portal_user_profile_questionnaire_sources( $sessions, $leads );
	if ( ! empty( $q_sources ) ) :
		?>
	<details class="crm-card cp-up-qr-details">
		<summary class="crm-card__header cp-up-qr-details__summary">
			<svg class="cp-up-qr-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
			<h2 class="crm-card__title cp-up-qr-details__title"><?php esc_html_e( 'Questionnaire Responses', 'mankai-crm' ); ?></h2>
		</summary>
		<div class="crm-card__body">
			<?php
			foreach ( $q_sources as $qs ) :
				mankai_admin_portal_user_profile_render_questionnaire_source( $qs );
			endforeach;
			?>
		</div>
	</details>
	<?php endif; ?>

	<?php
}

/**
 * Prints one session's or lead's answers as a collapsible table. Empty answers are left out, uploads show as
 * previews, and an answer to a known field is formatted by its type.
 *
 * @param array $qs The source: label, answers, field_labels, field_types and field_defs.
 */
function mankai_admin_portal_user_profile_render_questionnaire_source( $qs ) {
	?>
			<details class="cp-up-qr-details cp-up-qr-nested">
				<summary>
					<svg class="cp-up-qr-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
					<span><?php echo esc_html( $qs['label'] ); ?></span>
				</summary>
				<div class="cp-up-qr-nested__body">
					<table class="crm-table cp-up-qr-table"><tbody>
					<?php
					$fl = $qs['field_labels'] ?? array();
					$ft = $qs['field_types'] ?? array();
					$fd = $qs['field_defs'] ?? array();
					foreach ( $qs['answers'] as $field_key => $answer ) :
						$is_file_answer = isset( $ft[ $field_key ] ) && 'file_upload' === $ft[ $field_key ] && function_exists( 'mankai_fu_render_file_tiles' );
						if ( isset( $fl[ $field_key ] ) && '' !== $fl[ $field_key ] ) {
							$display_label = $fl[ $field_key ];
						} elseif ( preg_match( '/^f_[a-z0-9]{6,}$/i', $field_key ) ) {
							$display_label = __( 'Response', 'mankai-crm' );
						} else {
							$display_label = ucwords( str_replace( array( '_', '-' ), ' ', $field_key ) );
						}
						$field    = ( isset( $fd[ $field_key ] ) && is_array( $fd[ $field_key ] ) )
							? $fd[ $field_key ]
							: ( isset( $ft[ $field_key ] )
								? array(
									'type'  => $ft[ $field_key ],
									'id'    => $field_key,
									'label' => $display_label,
								)
								: null );
						$fmt_html = '';
						$fmt_text = '';
						$use_fmt  = ! $is_file_answer && isset( $ft[ $field_key ] ) && is_array( $field ) && function_exists( 'mankai_fb_format_answer_value' );
						if ( $use_fmt ) {
							$fmt_html = (string) mankai_fb_format_answer_value( $answer, $field, 'html' );
							$fmt_text = trim( (string) mankai_fb_format_answer_value( $answer, $field, 'text' ) );
							if ( '' === $fmt_text ) {
								$fmt_text = trim( wp_strip_all_tags( $fmt_html ) );
							}
							if ( '' === $fmt_text && '' === trim( $fmt_html ) ) {
								continue;
							}
						} else {
							$display_answer = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;
							if ( '' === trim( $display_answer ) ) {
								continue;
							}
						}
						?>
						<tr><td><?php echo esc_html( $display_label ); ?></td><td><?php // phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentBeforeOpen, Squiz.PHP.EmbeddedPhp.ContentAfterOpen -- the tag opens mid-line on purpose: a line break before it would print into the element.
						if ( $is_file_answer ) {
							echo mankai_fu_render_file_tiles( $answer, 'html' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer.
						} elseif ( $use_fmt && '' !== $fmt_html && false !== strpos( $fmt_html, '<' ) ) {
							echo $fmt_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- formatters return escaped HTML.
						} elseif ( $use_fmt ) {
							echo nl2br( esc_html( $fmt_text ) );
						} else {
							echo nl2br( esc_html( $display_answer ) );
						}
						// phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentAfterEnd -- the tag closes mid-line on purpose: a line break after it would print into the element.
						?></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				</div>
			</details>
			<?php
}

/**
 * Closes the main column, adds the side panel (email and notes open in it) and closes the grid, then prints the
 * notes form template and the profile script. The Clients workspace pane has its own panel root and handlers, so
 * an embedded profile prints neither.
 *
 * @param int    $user_id  WordPress user ID.
 * @param string $prefs    Internal notes.
 * @param string $form_url Where the notes form posts.
 */
function mankai_admin_portal_user_profile_render_panels( $user_id, $prefs, $form_url ) {
	/* Closed Threads section removed */
	?>

	</div><!-- /.cp-sv-main -->

	<?php $mankai_up_is_embed = function_exists( 'mankai_workspace_is_embed' ) && mankai_workspace_is_embed(); ?>
	<?php if ( ! $mankai_up_is_embed ) : ?>
	<div class="cp-up-profile__panel-root">
		<div class="cp-sv-side-panel-backdrop" id="cp-sv-side-panel-backdrop" aria-hidden="true"></div>
		<aside class="cp-sv-side-panel" id="cp-sv-side-panel" aria-hidden="true" aria-labelledby="cp-sv-side-panel-title"<?php echo mankai_portal_unsaved_guard_panel_attrs( '.cp-sv-side-panel__close', '#cp-sv-side-panel-backdrop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>
			<div class="cp-sv-side-panel__header">
				<h2 class="cp-sv-side-panel__title" id="cp-sv-side-panel-title"></h2>
				<button type="button" class="cp-sv-side-panel__close" id="cp-sv-side-panel-close" aria-label="<?php esc_attr_e( 'Close', 'mankai-crm' ); ?>">&times;</button>
			</div>
			<div class="cp-sv-side-panel__body" id="cp-sv-side-panel-body"></div>
		</aside>
	</div>
	<?php endif; ?>

	</div><!-- /.cp-sv-grid -->

	<?php if ( ! $mankai_up_is_embed ) : ?>
	<template id="cp-up-notes-form-template">
		<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="cp-up-notes-panel-form">
			<?php wp_nonce_field( 'mankai_user_prefs', 'cp_user_prefs_nonce' ); ?>
			<input type="hidden" name="cp_user_id" value="<?php echo absint( $user_id ); ?>" />
			<input type="hidden" name="cp_save_user_preferences" value="1" />
			<div class="crm-field">
				<label class="crm-field__label" for="cp-up-notes-ta"><?php esc_html_e( 'Internal notes', 'mankai-crm' ); ?></label>
				<textarea id="cp-up-notes-ta" name="mankai_user_preferences" rows="8" placeholder="<?php echo esc_attr__( 'Private notes about this person…', 'mankai-crm' ); ?>"><?php echo esc_textarea( $prefs ); ?></textarea>
			</div>
			<p class="cp-up-notes-form-actions">
				<button type="submit" class="crm-btn crm-btn--success"><?php esc_html_e( 'Save notes', 'mankai-crm' ); ?></button>
			</p>
		</form>
	</template>

		<?php
		mankai_portal_print_script_file(
			'mankai-user-profile',
			'assets/js/user-profile.js',
			array(
				'mankaiUserProfile' => array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'i18n'    => array(
						'composeEmail'      => __( 'Compose email', 'mankai-crm' ),
						'emailPerson'       => __( 'Email this person', 'mankai-crm' ),
						'internalNotes'     => __( 'Internal notes', 'mankai-crm' ),
						'chatRatings'       => __( 'Chat ratings', 'mankai-crm' ),
						'loading'           => __( 'Loading…', 'mankai-crm' ),
						'ratingsFailed'     => __( 'Could not load ratings.', 'mankai-crm' ),
						'resetConfirmTitle' => __( 'Password reset', 'mankai-crm' ),
						'resetConfirm'      => __( 'Send a password reset email to this person?', 'mankai-crm' ),
						'resetConfirmOk'    => __( 'Send email', 'mankai-crm' ),
						'resetSent'         => __( 'Password reset email sent.', 'mankai-crm' ),
						'resetFailed'       => __( 'Could not send reset email.', 'mankai-crm' ),
						'done'              => __( 'Done', 'mankai-crm' ),
						'error'             => __( 'Error', 'mankai-crm' ),
						'requestFailed'     => __( 'Request failed. Please try again.', 'mankai-crm' ),
					),
				),
			)
		);
	endif; // ! $mankai_up_is_embed - workspace owns the panel root + delegated handlers.
}
