<?php
/**
 * Native mobile sheet: Create a new session (form POST to existing handler).
 * Four steps: session type (radio list) → client (radio list or add new) → schedule → review.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_return_url Mobile URL.
 * @var string $mankai_sheet_id
 * @var int    $mankai_preselect_client_id Optional WP user ID (client detail).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_return_url          = isset( $mankai_return_url ) ? (string) $mankai_return_url : '';
$mankai_sheet_id            = isset( $mankai_sheet_id ) ? (string) $mankai_sheet_id : 'cpm-sheet-new-session';
$mankai_preselect_client_id = isset( $mankai_preselect_client_id ) ? absint( $mankai_preselect_client_id ) : 0;
$mankai_form_id             = 'cpm-new-session-form';

$mankai_clients = array();
$mankai_users   = get_users(
	array(
		'role__in' => array( 'subscriber', 'customer', 'client' ),
		'number'   => 200,
		'orderby'  => 'display_name',
		'order'    => 'ASC',
	)
);
if ( empty( $mankai_users ) ) {
	$mankai_users = get_users(
		array(
			'number'  => 200,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		)
	);
}
foreach ( $mankai_users as $mankai_u ) {
	$mankai_name = mankai_i18n_full_name( $mankai_u->first_name, $mankai_u->last_name );
	if ( '' === $mankai_name ) {
		$mankai_name = $mankai_u->display_name;
	}
	$mankai_clients[ (int) $mankai_u->ID ] = array(
		'name'  => $mankai_name,
		'email' => (string) $mankai_u->user_email,
	);
}
if ( $mankai_preselect_client_id && ! isset( $mankai_clients[ $mankai_preselect_client_id ] ) ) {
	$mankai_pre_user = get_userdata( $mankai_preselect_client_id );
	if ( $mankai_pre_user ) {
		$mankai_pre_name = mankai_i18n_full_name( $mankai_pre_user->first_name, $mankai_pre_user->last_name );
		if ( '' === $mankai_pre_name ) {
			$mankai_pre_name = $mankai_pre_user->display_name;
		}
		$mankai_clients[ $mankai_preselect_client_id ] = array(
			'name'  => $mankai_pre_name,
			'email' => (string) $mankai_pre_user->user_email,
		);
	}
}

$mankai_session_types = array();
if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
	$mankai_foundation        = mankai_portal_get_portal_foundation_settings();
	$mankai_session_types_raw = is_array( $mankai_foundation['session_types'] ?? null ) ? $mankai_foundation['session_types'] : array();
	foreach ( $mankai_session_types_raw as $mankai_st ) {
		if ( ! is_array( $mankai_st ) ) {
			continue;
		}
		if ( array_key_exists( 'active', $mankai_st ) && ! (int) $mankai_st['active'] ) {
			continue;
		}
		// Archived types cannot start a new session (features/session-types/archive.php).
		if ( ! empty( $mankai_st['archived'] ) ) {
			continue;
		}
		$mankai_stkey = sanitize_key( (string) ( $mankai_st['key'] ?? '' ) );
		$mankai_stlbl = sanitize_text_field( (string) ( $mankai_st['label'] ?? $mankai_stkey ) );
		$mankai_stdur = absint( $mankai_st['default_duration'] ?? 60 );
		if ( ! $mankai_stkey || ! $mankai_stlbl ) {
			continue;
		}
		$mankai_blurb = sanitize_text_field( (string) ( $mankai_st['tagline'] ?? '' ) );
		if ( '' === $mankai_blurb ) {
			$mankai_blurb = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $mankai_st['description'] ?? '' ) ) ) );
			$mankai_blurb = wp_trim_words( $mankai_blurb, 22, '…' );
		}
		$mankai_price_raw = isset( $mankai_st['base_price'] ) ? (float) $mankai_st['base_price'] : 0.0;
		$mankai_price_lbl = '';
		if ( $mankai_price_raw > 0 && function_exists( 'mankai_portal_format_money_plain' ) ) {
			$mankai_price_lbl = mankai_portal_format_money_plain( $mankai_price_raw );
		}
		$mankai_dur       = max( 15, $mankai_stdur );
		$mankai_hint_bits = array( mankai_portal_duration_words( $mankai_dur ) );
		if ( $mankai_price_lbl ) {
			$mankai_hint_bits[] = $mankai_price_lbl;
		}
		$mankai_feat_id  = absint( $mankai_st['featured_image'] ?? 0 );
		$mankai_feat_url = '';
		if ( $mankai_feat_id ) {
			$mankai_feat_url = (string) wp_get_attachment_image_url( $mankai_feat_id, 'large' );
			if ( ! $mankai_feat_url ) {
				$mankai_feat_url = (string) wp_get_attachment_image_url( $mankai_feat_id, 'full' );
			}
		}
		if ( '' === $mankai_feat_url && function_exists( 'mankai_mobile_session_cover_placeholder_url' ) ) {
			$mankai_feat_url = mankai_mobile_session_cover_placeholder_url();
		}
		$mankai_color_hex = '';
		$mankai_color_key = function_exists( 'mankai_portal_sanitize_session_type_color' )
			? mankai_portal_sanitize_session_type_color( $mankai_st['color'] ?? '' )
			: '';
		if ( $mankai_color_key && function_exists( 'mankai_portal_session_type_color_options' ) ) {
			$mankai_color_opts = mankai_portal_session_type_color_options();
			$mankai_color_hex  = (string) ( $mankai_color_opts[ $mankai_color_key ]['hex'] ?? '' );
		}
		$mankai_session_types[] = array(
			'key'      => $mankai_stkey,
			'label'    => $mankai_stlbl,
			'duration' => $mankai_dur,
			'hint'     => implode( ' · ', $mankai_hint_bits ),
			'price'    => $mankai_price_lbl,
			'blurb'    => $mankai_blurb,
			'image'    => $mankai_feat_url,
			'color'    => $mankai_color_hex,
		);
	}
}
$mankai_has_types = ! empty( $mankai_session_types );
$mankai_add_nonce = wp_create_nonce( 'mankai_add_client' );
?>
<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
	class="cpm-sheet-form cpm-ns-wizard" data-ns-wizard novalidate>
	<?php wp_nonce_field( 'mankai_portal_add_session', 'cp_portal_add_session_nonce' ); ?>
	<input type="hidden" name="action" value="mankai_portal_add_session" />
	<?php if ( $mankai_return_url ) : ?>
		<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
	<?php endif; ?>

	<ol class="cpm-ns-wizard__steps" data-ns-steps>
		<li><button type="button" class="cpm-ns-wizard__step is-current" data-ns-goto="1"><span class="cpm-ns-wizard__num">1</span><?php esc_html_e( 'Type', 'mankai-crm' ); ?></button></li>
		<li><button type="button" class="cpm-ns-wizard__step" data-ns-goto="2"><span class="cpm-ns-wizard__num">2</span><?php esc_html_e( 'Client', 'mankai-crm' ); ?></button></li>
		<li><button type="button" class="cpm-ns-wizard__step" data-ns-goto="3"><span class="cpm-ns-wizard__num">3</span><?php esc_html_e( 'Schedule', 'mankai-crm' ); ?></button></li>
		<li><button type="button" class="cpm-ns-wizard__step" data-ns-goto="4"><span class="cpm-ns-wizard__num">4</span><?php esc_html_e( 'Review', 'mankai-crm' ); ?></button></li>
	</ol>

	<p class="cpm-form-msg cpm-ns-wizard__error" data-ns-error role="alert" hidden></p>

	<div class="cpm-ns-wizard__panes">
		<section class="cpm-ns-wizard__pane" data-ns-pane="1">
			<?php if ( $mankai_has_types ) : ?>
				<div class="cpm-check-list" role="radiogroup" aria-label="<?php esc_attr_e( 'Session type', 'mankai-crm' ); ?>" data-ns-type-list>
					<?php foreach ( $mankai_session_types as $mankai_st ) : ?>
						<label class="cpm-check" data-search="<?php echo esc_attr( strtolower( $mankai_st['label'] . ' ' . $mankai_st['key'] ) ); ?>">
							<input class="cpm-check__input" type="radio" name="cpm_ns_type_pick"
								value="<?php echo esc_attr( $mankai_st['key'] ); ?>"
								data-label="<?php echo esc_attr( $mankai_st['label'] ); ?>"
								data-duration="<?php echo esc_attr( (string) $mankai_st['duration'] ); ?>"
								data-price="<?php echo esc_attr( $mankai_st['price'] ); ?>"
								data-blurb="<?php echo esc_attr( $mankai_st['blurb'] ); ?>"
								data-image="<?php echo esc_url( $mankai_st['image'] ); ?>"
								data-color="<?php echo esc_attr( $mankai_st['color'] ); ?>" />
							<span class="cpm-check__mark" aria-hidden="true"></span>
							<span class="cpm-check__body">
								<span class="cpm-check__title"><?php echo esc_html( $mankai_st['label'] ); ?></span>
								<span class="cpm-check__hint"><?php echo esc_html( $mankai_st['hint'] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ns-title-input"><?php esc_html_e( 'Session title', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<input class="cpm-input" type="text" id="cpm-ns-title-input"
						placeholder="<?php echo esc_attr__( 'e.g. Wedding shoot', 'mankai-crm' ); ?>" />
				</div>
			<?php endif; ?>
		</section>

		<section class="cpm-ns-wizard__pane" data-ns-pane="2" hidden>
			<div class="cpm-ns-wizard__search" role="search">
				<?php // The field of the search pop-out (shared/search-popout.php), always open here: the list under it is what it filters. ?>
				<div class="cpm-searchpop__field">
					<span class="cpm-searchpop__icon"><?php mankai_mobile_print_icon( 'search', 18 ); ?></span>
					<input type="search" class="cpm-searchpop__input" data-ns-client-filter
						placeholder="<?php echo esc_attr__( 'Search by name or email…', 'mankai-crm' ); ?>"
						aria-label="<?php echo esc_attr__( 'Search by name or email…', 'mankai-crm' ); ?>"
						autocomplete="off" autocapitalize="off" spellcheck="false"
						inputmode="search" enterkeyhint="search" />
					<button type="button" class="cpm-searchpop__clear" data-ns-client-clear aria-label="<?php esc_attr_e( 'Clear search', 'mankai-crm' ); ?>">
						<?php mankai_mobile_print_icon( 'x', 12 ); ?>
					</button>
				</div>
			</div>
			<div class="cpm-check-list" role="radiogroup" aria-label="<?php esc_attr_e( 'Client', 'mankai-crm' ); ?>" data-ns-client-list>
				<?php foreach ( $mankai_clients as $mankai_uid => $mankai_row ) : ?>
					<label class="cpm-check" data-search="<?php echo esc_attr( strtolower( $mankai_row['name'] . ' ' . $mankai_row['email'] ) ); ?>">
						<input class="cpm-check__input" type="radio" name="cpm_ns_client_pick"
							value="<?php echo esc_attr( (string) $mankai_uid ); ?>"
							data-name="<?php echo esc_attr( $mankai_row['name'] ); ?>"
							data-email="<?php echo esc_attr( $mankai_row['email'] ); ?>"
							<?php checked( $mankai_preselect_client_id, (int) $mankai_uid ); ?> />
						<span class="cpm-check__mark" aria-hidden="true"></span>
						<span class="cpm-check__body">
							<span class="cpm-check__title"><?php echo esc_html( $mankai_row['name'] ); ?></span>
							<?php if ( $mankai_row['email'] ) : ?>
								<span class="cpm-check__hint"><?php echo esc_html( $mankai_row['email'] ); ?></span>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
				<label class="cpm-check" data-ns-new-option data-search="add new client">
					<input class="cpm-check__input" type="radio" name="cpm_ns_client_pick" value="__new__"
						<?php echo empty( $mankai_clients ) ? 'checked' : ''; ?> />
					<span class="cpm-check__mark" aria-hidden="true"></span>
					<span class="cpm-check__body">
						<span class="cpm-check__title"><?php esc_html_e( 'Add a new client', 'mankai-crm' ); ?></span>
						<span class="cpm-check__hint"><?php esc_html_e( 'Create an account now', 'mankai-crm' ); ?></span>
					</span>
				</label>
			</div>
			<div class="cpm-ns-new-client" data-ns-new-client <?php echo empty( $mankai_clients ) ? '' : 'hidden'; ?>>
				<div class="cpm-field-row">
					<div class="cpm-field">
						<label class="cpm-label" for="cpm-ns-new-first"><?php esc_html_e( 'First name', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
						<input class="cpm-input" type="text" id="cpm-ns-new-first"
							autocomplete="given-name" placeholder="<?php esc_attr_e( 'Jane', 'mankai-crm' ); ?>" />
					</div>
					<div class="cpm-field">
						<label class="cpm-label" for="cpm-ns-new-last"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
						<input class="cpm-input" type="text" id="cpm-ns-new-last"
							autocomplete="family-name" placeholder="<?php esc_attr_e( 'Smith', 'mankai-crm' ); ?>" />
					</div>
				</div>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ns-new-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?> <span class="cpm-label__req" aria-hidden="true">*</span></label>
					<input class="cpm-input" type="email" id="cpm-ns-new-email" inputmode="email"
						autocomplete="email" placeholder="<?php esc_attr_e( 'jane@example.com', 'mankai-crm' ); ?>" />
				</div>
				<div class="cpm-field">
					<label class="cpm-label" for="cpm-ns-new-phone"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
					<input class="cpm-input" type="tel" id="cpm-ns-new-phone"
						autocomplete="tel" placeholder="<?php esc_attr_e( '(555) 123-4567', 'mankai-crm' ); ?>" />
				</div>
			</div>
		</section>

		<section class="cpm-ns-wizard__pane" data-ns-pane="3" hidden>
			<div class="cpm-resched__cal" data-ns-cal>
				<div class="cpm-resched__cal-nav">
					<button type="button" class="cpm-resched__cal-prev" data-ns-week-prev aria-label="<?php esc_attr_e( 'Previous week', 'mankai-crm' ); ?>"><?php mankai_mobile_print_icon( 'chevron-left', 18 ); ?></button>
					<span class="cpm-resched__cal-month" data-ns-month></span>
					<button type="button" class="cpm-resched__cal-next" data-ns-week-next aria-label="<?php esc_attr_e( 'Next week', 'mankai-crm' ); ?>"><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></button>
				</div>
				<div class="cpm-resched__days" data-ns-days></div>
			</div>
			<div class="cpm-resched__slots" data-ns-slots>
				<p class="cpm-resched__slots-empty"><?php esc_html_e( 'Pick a day to see available times', 'mankai-crm' ); ?></p>
			</div>
		</section>

		<section class="cpm-ns-wizard__pane" data-ns-pane="4" hidden>
			<article class="cpm-ns-card" data-ns-review-card>
				<div class="cpm-ns-card__hero" data-ns-rev-hero hidden>
					<img data-ns-rev-img alt="" />
					<span class="cpm-ns-card__chip" data-ns-rev-chip hidden></span>
				</div>
				<div class="cpm-ns-card__body">
					<h3 class="cpm-ns-card__title" data-ns-rev-type></h3>
					<p class="cpm-ns-card__meta" data-ns-rev-type-meta></p>
					<p class="cpm-ns-card__blurb" data-ns-rev-blurb hidden></p>
					<div class="cpm-ns-card__facts">
						<div class="cpm-ns-card__person">
							<span class="cpm-ns-card__kicker"><?php esc_html_e( 'With', 'mankai-crm' ); ?></span>
							<strong data-ns-rev-client></strong>
							<span data-ns-rev-client-meta hidden></span>
						</div>
						<div class="cpm-ns-card__schedule">
							<span class="cpm-ns-card__kicker"><?php esc_html_e( 'When', 'mankai-crm' ); ?></span>
							<strong data-ns-rev-date></strong>
							<span data-ns-rev-time></span>
						</div>
					</div>
				</div>
			</article>
		</section>
	</div>

	<input type="hidden" id="cpm-ns-type-key" name="cp_portal_session_meta[session_type]" value="" />
	<input type="hidden" id="cpm-ns-title" name="post_title" value="" />
	<input type="hidden" id="cpm-ns-client" name="cp_portal_session_meta[client_user_id]" value="<?php echo $mankai_preselect_client_id ? esc_attr( (string) $mankai_preselect_client_id ) : ''; ?>" />
	<input type="hidden" id="cpm-ns-date" name="cp_portal_session_meta[session_date]" value="" />
	<input type="hidden" id="cpm-ns-time" name="cp_portal_session_meta[session_time]" value="" />

	<?php // Step 1 offers Cancel, the later steps Back; the last step swaps Next for the green Create session. ?>
	<div class="cpm-sheet-form__actions cpm-ns-wizard__actions">
		<button type="button" class="cpm-action-secondary" data-ns-cancel data-sheet-close="<?php echo esc_attr( $mankai_sheet_id ); ?>"><?php mankai_mobile_print_button_inner( __( 'Cancel', 'mankai-crm' ) ); ?></button>
		<button type="button" class="cpm-action-secondary" data-ns-back hidden><?php mankai_mobile_print_button_inner( __( 'Back', 'mankai-crm' ), 'chevron-left' ); ?></button>
		<button type="button" class="cpm-action-primary" data-ns-next><span class="cpm-action__label"><?php esc_html_e( 'Next', 'mankai-crm' ); ?></span><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></button>
		<button type="submit" class="cpm-action-primary cpm-action-primary--save" id="cpm-ns-submit" data-ns-create hidden><?php mankai_mobile_print_button_inner( __( 'Create session', 'mankai-crm' ), 'check' ); ?></button>
	</div>
</form>
<?php
mankai_portal_print_script_file(
	'mankai-mobile-sheet-new-session',
	'assets/js/mobile/sheet-new-session.js',
	array(
		'mankaiMobileNewSession' => array(
			'formId'   => $mankai_form_id,
			'ajaxUrl'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'calNonce' => wp_create_nonce( 'mankai_cal_nonce' ),
			'addNonce' => $mankai_add_nonce,
			'hasTypes' => $mankai_has_types,
			'i18n'     => array(
				'dayNames'      => mankai_mobile_short_date_names()['dayNames'],
				'monthNames'    => mankai_mobile_short_date_names()['monthNames'],
				'next'          => __( 'Next', 'mankai-crm' ),
				'creating'      => __( 'Creating…', 'mankai-crm' ),
				'pickType'      => __( 'Pick a session type.', 'mankai-crm' ),
				'nameSession'   => __( 'Give this session a title.', 'mankai-crm' ),
				'pickClient'    => __( 'Pick a client, or add a new one.', 'mankai-crm' ),
				'needFirst'     => __( 'Enter a first name.', 'mankai-crm' ),
				'needEmail'     => __( 'Enter a valid email.', 'mankai-crm' ),
				'createFail'    => __( 'Could not create client.', 'mankai-crm' ),
				'netErr'        => __( 'Network error. Try again.', 'mankai-crm' ),
				'pickWhen'      => __( 'Pick a date and time.', 'mankai-crm' ),
				'pickTypeFirst' => __( 'Select a session type first.', 'mankai-crm' ),
				'pickDay'       => __( 'Pick a day to see available times', 'mankai-crm' ),
				'noSlots'       => __( 'No available times for this day.', 'mankai-crm' ),
				'slotFail'      => __( 'Could not load slots.', 'mankai-crm' ),
				'loading'       => __( 'Loading…', 'mankai-crm' ),
			),
		),
	),
	array( mankai_portal_duration_words_script() )
);
// Asks, before the session is created, whether its time is still free (src/mobile/session-overlap.php).
mankai_mobile_slot_conflict_script();
