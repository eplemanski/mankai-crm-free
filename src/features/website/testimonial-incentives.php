<?php
/**
 * Website testimonial incentives: settings, portal submit, grant, disclosure.
 *
 * Clients submit stars + quote from a session. Any rating unlocks the same
 * reward (bound gift card or extra gallery photos). An optional Google review
 * link can sit next to the form; it is never required and never the reward.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE' ) ) {
	define( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE', 'mankai_portal_testimonial_incentive' );
}

const MANKAI_TESTIMONIAL_INCENTIVE_USER_LOCK   = '_mankai_testimonial_incentive_grant';
const MANKAI_TESTIMONIAL_INCENTIVE_PHOTOS_META = 'mankai_incentive_photos_granted';
const MANKAI_TESTIMONIAL_QUOTE_MIN_LEN         = 20;

// The review request email: its link, its send day and its cron.
require_once __DIR__ . '/review-request.php';

/**
 * Default incentive settings.
 *
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_defaults() {
	$currency = function_exists( 'mankai_portal_get_default_currency' )
		? (string) mankai_portal_get_default_currency()
		: 'USD';

	return array(
		'enabled'           => 0,
		'reward'            => 'gift_card',
		'amount'            => 25.0,
		'currency'          => $currency,
		'extra_photos'      => 5,
		'approval'          => 'auto',
		'once_per_client'   => 1,
		'blurb'             => __( 'We don’t usually ask. Plenty of people skip this, so we like to thank the ones who don’t.', 'mankai-crm' ),
		'google_review_url' => '',
		'review_email_days' => MANKAI_REVIEW_REQUEST_DEFAULT_DAYS,
	);
}

/**
 * Sanitize stored / posted incentive settings.
 *
 * @param mixed $raw Raw option or POST array.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_sanitize( $raw ) {
	$defaults = mankai_testimonial_incentive_defaults();
	$raw      = is_array( $raw ) ? $raw : array();

	$reward = isset( $raw['reward'] ) ? sanitize_key( (string) $raw['reward'] ) : $defaults['reward'];
	if ( 'studio_credit' === $reward ) {
		$reward = 'gift_card';
	}
	if ( ! in_array( $reward, array( 'gift_card', 'extra_photos' ), true ) ) {
		$reward = 'gift_card';
	}

	$approval = isset( $raw['approval'] ) ? sanitize_key( (string) $raw['approval'] ) : $defaults['approval'];
	if ( ! in_array( $approval, array( 'auto', 'staff_publish' ), true ) ) {
		$approval = 'auto';
	}

	$currency = isset( $raw['currency'] ) ? (string) $raw['currency'] : $defaults['currency'];
	if ( function_exists( 'mankai_portal_sanitize_currency_meta' ) ) {
		$currency = mankai_portal_sanitize_currency_meta( $currency );
	} else {
		$currency = strtoupper( sanitize_text_field( $currency ) );
	}
	if ( '' === $currency ) {
		$currency = $defaults['currency'];
	}

	$blurb = isset( $raw['blurb'] ) ? sanitize_textarea_field( (string) $raw['blurb'] ) : $defaults['blurb'];
	if ( '' === trim( $blurb ) ) {
		$blurb = $defaults['blurb'];
	}

	return array(
		'enabled'           => empty( $raw['enabled'] ) ? 0 : 1,
		'reward'            => $reward,
		'amount'            => max( 0, (float) ( $raw['amount'] ?? $defaults['amount'] ) ),
		'currency'          => $currency,
		'extra_photos'      => max( 0, absint( $raw['extra_photos'] ?? $defaults['extra_photos'] ) ),
		'approval'          => $approval,
		'once_per_client'   => array_key_exists( 'once_per_client', $raw )
			? ( empty( $raw['once_per_client'] ) ? 0 : 1 )
			: (int) $defaults['once_per_client'],
		'blurb'             => $blurb,
		'google_review_url' => mankai_testimonial_incentive_sanitize_google_review_url( $raw['google_review_url'] ?? '' ),
		'review_email_days' => mankai_review_request_sanitize_days( $raw['review_email_days'] ?? $defaults['review_email_days'] ),
	);
}

/**
 * Optional Google review URL. http(s) only; never a reward.
 *
 * @param mixed $raw Posted or stored value.
 * @return string
 */
function mankai_testimonial_incentive_sanitize_google_review_url( $raw ) {
	$url = trim( (string) $raw );
	if ( '' === $url ) {
		return '';
	}
	if ( function_exists( 'esc_url_raw' ) ) {
		$url = esc_url_raw( $url );
	}
	if ( '' === $url ) {
		return '';
	}
	$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return '';
	}
	return $url;
}

/**
 * Sanitized Google review URL from settings, or empty.
 *
 * @param array<string,mixed>|null $settings Optional settings.
 * @return string
 */
function mankai_testimonial_incentive_google_review_url( $settings = null ) {
	$s = is_array( $settings ) ? $settings : mankai_testimonial_incentive_settings();
	return isset( $s['google_review_url'] ) ? (string) $s['google_review_url'] : '';
}

/**
 * Optional “Leave a Google review” link. Empty when no URL is set.
 *
 * @param array<string,mixed>|null $settings Optional settings.
 * @return string
 */
function mankai_testimonial_incentive_google_review_link_html( $settings = null ) {
	$url = mankai_testimonial_incentive_google_review_url( $settings );
	if ( '' === $url ) {
		return '';
	}
	$html  = '<p class="cp-svp-testimonial__google">';
	$html .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a Google review', 'mankai-crm' ) . '</a>';
	$html .= '</p>';
	return $html;
}

/**
 * Current incentive settings (defaults merged).
 *
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_settings() {
	$opt = defined( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE' )
		? MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE
		: 'mankai_portal_testimonial_incentive';
	$raw = get_option( $opt, array() );
	return mankai_testimonial_incentive_sanitize( $raw );
}

/**
 * Whether incentives are enabled for new website testimonials.
 *
 * @return bool
 */
function mankai_testimonial_incentive_enabled() {
	$s = mankai_testimonial_incentive_settings();
	return ! empty( $s['enabled'] );
}

/**
 * Persist incentive settings.
 *
 * @param array<string,mixed> $settings Sanitized settings.
 * @return bool
 */
function mankai_testimonial_incentive_save_settings( array $settings ) {
	$opt      = defined( 'MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE' )
		? MANKAI_PORTAL_OPT_TESTIMONIAL_INCENTIVE
		: 'mankai_portal_testimonial_incentive';
	$existing = get_option( $opt, array() );
	if ( ! is_array( $existing ) ) {
		$existing = array();
	}
	return (bool) update_option( $opt, mankai_testimonial_incentive_sanitize( array_merge( $existing, $settings ) ), false );
}

/**
 * Included-image count after an extra-photo grant.
 *
 * The package's count (type included + granted, or granted alone when the type
 * includes none) or the gallery's own selection_limit, whichever is higher. The
 * gallery's number is the studio's override for giving one client more photos;
 * it never takes away photos the package includes, because an auto-created
 * gallery keeps a copy of the package count from when it was made. A grant
 * raises selection_limit too when one is set, so both sides carry it.
 *
 * @param int $type_included   Session-type included count.
 * @param int $granted         Session incentive_photos_granted.
 * @param int $selection_limit Gallery selection_limit.
 * @return int
 */
function mankai_testimonial_incentive_included_images( $type_included, $granted, $selection_limit ) {
	$type_included   = max( 0, (int) $type_included );
	$granted         = max( 0, (int) $granted );
	$selection_limit = max( 0, (int) $selection_limit );
	return max( $type_included + $granted, $selection_limit );
}

/**
 * Photos already granted on a session.
 *
 * @param int $session_id Session post ID.
 * @return int
 */
function mankai_testimonial_incentive_photos_granted( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return 0;
	}
	return max( 0, (int) get_post_meta( $session_id, MANKAI_TESTIMONIAL_INCENTIVE_PHOTOS_META, true ) );
}

/**
 * Source labels including website.
 *
 * @return array<string,string>
 */
function mankai_website_testimonial_source_labels() {
	return array(
		'google'   => __( 'Google', 'mankai-crm' ),
		'facebook' => __( 'Facebook', 'mankai-crm' ),
		'yelp'     => __( 'Yelp', 'mankai-crm' ),
		'website'  => __( 'Website', 'mankai-crm' ),
		'manual'   => __( 'Manual', 'mankai-crm' ),
	);
}

/**
 * Localized source label.
 *
 * @param string $source Source key.
 * @return string
 */
function mankai_website_testimonial_source_label( $source ) {
	$source = strtolower( trim( (string) $source ) );
	$labels = mankai_website_testimonial_source_labels();
	if ( isset( $labels[ $source ] ) ) {
		return $labels[ $source ];
	}
	return $source ? ucfirst( $source ) : '';
}

/**
 * Public disclosure when a published quote was incentivized.
 *
 * @param int $post_id Testimonial ID.
 * @return string Empty when not incentivized.
 */
function mankai_website_testimonial_disclosure_text( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return '';
	}
	$flag = get_post_meta( $post_id, '_mankai_incentivized', true );
	if ( ! $flag || '0' === (string) $flag ) {
		return '';
	}
	$grant = mankai_testimonial_incentive_grant_record( $post_id );
	if ( isset( $grant['type'] ) && 'extra_photos' === $grant['type'] ) {
		return __( 'Received extra photos', 'mankai-crm' );
	}
	if ( isset( $grant['kind'] ) && 'gift_card' === (string) $grant['kind'] ) {
		return __( 'Received a gift card', 'mankai-crm' );
	}
	return __( 'Received a studio credit', 'mankai-crm' );
}

/**
 * Decode the grant JSON on a testimonial.
 *
 * @param int $post_id Testimonial ID.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_grant_record( $post_id ) {
	$raw = get_post_meta( absint( $post_id ), '_mankai_incentive_grant', true );
	if ( is_array( $raw ) ) {
		return $raw;
	}
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return array();
	}
	$decoded = json_decode( $raw, true );
	return is_array( $decoded ) ? $decoded : array();
}

/**
 * Whether a grant record already finished (issued, extras, or mint locked).
 *
 * @param array<string,mixed> $grant Grant record.
 * @return bool
 */
function mankai_testimonial_incentive_grant_is_complete( array $grant ) {
	$status = isset( $grant['status'] ) ? (string) $grant['status'] : '';
	return in_array( $status, array( 'granted', 'locked' ), true );
}

/**
 * Whether the reward mints a bound gift card (gift card or studio credit).
 *
 * @param string $reward Reward key.
 * @return bool
 */
function mankai_testimonial_incentive_reward_is_credit( $reward ) {
	return in_array( sanitize_key( (string) $reward ), array( 'gift_card', 'studio_credit' ), true );
}

/**
 * Short reward line for the review module.
 *
 * @param array<string,mixed>|null $settings Optional settings.
 * @return string
 */
function mankai_testimonial_incentive_reward_teaser( $settings = null ) {
	$s = is_array( $settings ) ? $settings : mankai_testimonial_incentive_settings();
	if ( 'extra_photos' === $s['reward'] ) {
		$n = (int) $s['extra_photos'];
		return sprintf(
			/* translators: %d: extra photo count */
			_n(
				'%d extra photo on this gallery, as a thank you.',
				'%d extra photos on this gallery, as a thank you.',
				$n,
				'mankai-crm'
			),
			$n
		);
	}
	$amount = (float) $s['amount'];
	$money  = function_exists( 'mankai_portal_format_money_plain' )
		? mankai_portal_format_money_plain( $amount, (string) $s['currency'] )
		: ( (string) $s['currency'] . ' ' . number_format( $amount, 2 ) );
	return sprintf(
		/* translators: %s: formatted gift-card amount */
		__( 'A %s gift card on your account, as a thank you.', 'mankai-crm' ),
		$money
	);
}

/**
 * Format a reward amount for client-facing copy.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_testimonial_incentive_money_plain( $amount, $currency ) {
	$amount   = (float) $amount;
	$currency = (string) $currency;
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return mankai_portal_format_money_plain( $amount, $currency );
	}
	return $currency . ' ' . number_format( $amount, 2 );
}

/**
 * Thank-you title, lede, and reward line after a client submits.
 *
 * @param string                   $status  Testimonial post status.
 * @param array<string,mixed>      $grant   Grant record.
 * @param array<string,mixed>|null $settings Optional settings (pending copy).
 * @return array{title:string,lede:string,reward:string,message:string}
 */
function mankai_testimonial_incentive_thanks_copy( $status, array $grant, $settings = null ) {
	$title  = __( 'Thank you', 'mankai-crm' );
	$lede   = __( 'That meant a lot. We don’t take it for granted when someone takes the time.', 'mankai-crm' );
	$reward = '';

	$status       = sanitize_key( (string) $status );
	$grant_type   = sanitize_key( (string) ( $grant['type'] ?? '' ) );
	$grant_status = sanitize_key( (string) ( $grant['status'] ?? '' ) );
	$s            = is_array( $settings ) ? $settings : ( function_exists( 'mankai_testimonial_incentive_settings' ) ? mankai_testimonial_incentive_settings() : array() );

	if ( 'pending' === $status ) {
		$lede = __( 'We have your note. We’ll read it, then add the thank-you to your account.', 'mankai-crm' );
		if ( 'extra_photos' === sanitize_key( (string) ( $s['reward'] ?? '' ) ) ) {
			$n      = max( 0, (int) ( $s['extra_photos'] ?? 0 ) );
			$reward = $n > 0
				? sprintf(
					/* translators: %d: extra photo count */
					_n(
						'%d extra photo will be added to this gallery.',
						'%d extra photos will be added to this gallery.',
						$n,
						'mankai-crm'
					),
					$n
				)
				: '';
		} else {
			$money  = mankai_testimonial_incentive_money_plain( (float) ( $s['amount'] ?? 0 ), (string) ( $s['currency'] ?? 'USD' ) );
			$reward = sprintf(
				/* translators: %s: formatted gift-card amount */
				__( 'A %s gift card will be added to your account.', 'mankai-crm' ),
				$money
			);
		}
	} elseif ( 'extra_photos' === $grant_type && 'granted' === $grant_status ) {
		$n      = max( 0, (int) ( $grant['count'] ?? 0 ) );
		$reward = $n > 0
			? sprintf(
				/* translators: %d: extra photo count */
				_n(
					'%d extra photo is now on this gallery.',
					'%d extra photos are now on this gallery.',
					$n,
					'mankai-crm'
				),
				$n
			)
			: '';
	} elseif ( 'gift_card' === $grant_type && 'granted' === $grant_status ) {
		$amount   = isset( $grant['amount'] ) ? (float) $grant['amount'] : (float) ( $s['amount'] ?? 0 );
		$currency = (string) ( $grant['currency'] ?? ( $s['currency'] ?? 'USD' ) );
		$reward   = sprintf(
			/* translators: %s: formatted gift-card amount */
			__( 'A %s gift card is now on your account.', 'mankai-crm' ),
			mankai_testimonial_incentive_money_plain( $amount, $currency )
		);
	} elseif ( 'locked' === $grant_status ) {
		$lede   = __( 'We have your note. That meant a lot.', 'mankai-crm' );
		$reward = __( 'We’ll finish adding this to your account shortly.', 'mankai-crm' );
	}

	return array(
		'title'   => $title,
		'lede'    => $lede,
		'reward'  => $reward,
		'message' => trim( $lede . ( '' !== $reward ? ' ' . $reward : '' ) ),
	);
}

/**
 * Copy when this session is closed because the client already reviewed another.
 *
 * @return array{title:string,lede:string,reward:string,message:string}
 */
function mankai_testimonial_incentive_once_copy() {
	$title  = __( 'Thank you', 'mankai-crm' );
	$lede   = __( 'We only allow one review per client, so this session doesn’t need another.', 'mankai-crm' );
	$reward = __( 'Thank you anyway for the review you already sent.', 'mankai-crm' );
	return array(
		'title'   => $title,
		'lede'    => $lede,
		'reward'  => $reward,
		'message' => trim( $lede . ' ' . $reward ),
	);
}

/**
 * Which review module to show for a session.
 *
 * @param int  $this_review_id Review tied to this session.
 * @param int  $any_review_id  Any review for this client.
 * @param bool $incentive_on   Incentives enabled.
 * @param bool $once_per_client Studio-wide one-review cap.
 * @return string form|thanks|once|''
 */
function mankai_testimonial_incentive_portal_mode( $this_review_id, $any_review_id, $incentive_on, $once_per_client ) {
	if ( ! $incentive_on ) {
		return '';
	}
	if ( absint( $this_review_id ) > 0 ) {
		return 'thanks';
	}
	if ( $once_per_client && absint( $any_review_id ) > 0 ) {
		return 'once';
	}
	return 'form';
}

/**
 * Designed confirmation markup after submit (or when reopening).
 *
 * @param array<string,mixed> $copy        From mankai_testimonial_incentive_thanks_copy().
 * @param string              $google_html Optional Google review link.
 * @return string
 */
function mankai_portal_svp_render_testimonial_thanks( array $copy, $google_html = '' ) {
	$title       = (string) ( $copy['title'] ?? __( 'Thank you', 'mankai-crm' ) );
	$lede        = (string) ( $copy['lede'] ?? '' );
	$reward      = (string) ( $copy['reward'] ?? '' );
	$google_html = (string) $google_html;
	if ( '' === $google_html && function_exists( 'mankai_testimonial_incentive_google_review_link_html' ) ) {
		$google_html = mankai_testimonial_incentive_google_review_link_html();
	}

	$html  = '<div class="cp-tm-thanks">';
	$html .= '<div class="cp-tm-thanks__mark" aria-hidden="true">';
	$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
	$html .= '</div>';
	$html .= '<p class="cp-tm-thanks__title">' . esc_html( $title ) . '</p>';
	if ( '' !== $lede ) {
		$html .= '<p class="cp-tm-thanks__lede">' . esc_html( $lede ) . '</p>';
	}
	if ( '' !== $reward ) {
		$html .= '<p class="cp-tm-thanks__reward">' . esc_html( $reward ) . '</p>';
	}
	$html .= $google_html;
	$html .= '<button type="button" class="cp-svp-btn" data-cp-tm-close="1">' . esc_html__( 'Done', 'mankai-crm' ) . '</button>';
	$html .= '</div>';
	return $html;
}

/**
 * Invite line for the review module. Stock settings copy is shortened.
 *
 * @param array<string,mixed> $settings Incentive settings.
 * @return string
 */
function mankai_testimonial_incentive_module_lede( array $settings ) {
	$blurb = trim( (string) ( $settings['blurb'] ?? '' ) );
	$stock = array(
		'Share how the session went. After you submit, we will add a thank-you reward to your account.',
		'Share how the session went.',
		'A few words about how the session felt.',
		'We don’t usually ask. Plenty of people skip this, so we like to thank the ones who don’t.',
		"We don't usually ask. Plenty of people skip this, so we like to thank the ones who don't.",
	);
	if ( '' === $blurb || in_array( $blurb, $stock, true ) ) {
		return __( 'We don’t usually ask. Plenty of people skip this, so we like to thank the ones who don’t.', 'mankai-crm' );
	}
	return $blurb;
}

/**
 * Whether the session is far enough along for the portal testimonial card.
 *
 * Clients see the form after the shoot is marked complete (or delivered).
 * Booked / payment-pending sessions stay quiet.
 *
 * @param int $session_id Session post ID.
 * @return bool
 */
function mankai_testimonial_incentive_session_is_ready( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return false;
	}
	$raw = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	if ( function_exists( 'mankai_portal_session_status_display_slug' ) ) {
		$slug = mankai_portal_session_status_display_slug( $raw );
	} else {
		$aliases = array(
			'canceled'         => 'cancelled',
			'confirmed'        => 'booked',
			'completed'        => 'shoot_completed',
			'editing'          => 'shoot_completed',
			'culling'          => 'shoot_completed',
			'awaiting_gallery' => 'shoot_completed',
		);
		$slug    = isset( $aliases[ $raw ] ) ? $aliases[ $raw ] : $raw;
	}
	return in_array( $slug, array( 'shoot_completed', 'delivered' ), true );
}

/**
 * Whether the viewer is the booked session client (not staff impersonating).
 *
 * @param int $session_id Session post ID.
 * @param int $user_id    Viewing user.
 * @return bool
 */
function mankai_testimonial_incentive_user_is_session_client( $session_id, $user_id ) {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	if ( $session_id < 1 || $user_id < 1 ) {
		return false;
	}
	$owner = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	return $owner === $user_id;
}

/**
 * Client user the session card should render for.
 *
 * The booked client always wins. Staff Client view uses that same client so
 * the page matches what they see; submit still requires the real client.
 *
 * @param int $session_id Session post ID.
 * @param int $viewer_id  Viewing user.
 * @return int Client user ID or 0.
 */
function mankai_testimonial_incentive_card_client_user_id( $session_id, $viewer_id ) {
	$session_id = absint( $session_id );
	$viewer_id  = absint( $viewer_id );
	$owner      = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	if ( $session_id < 1 || $owner < 1 || $viewer_id < 1 ) {
		return 0;
	}
	if ( $owner === $viewer_id ) {
		return $owner;
	}
	if ( function_exists( 'mankai_portal_user_can_access_session' ) && mankai_portal_user_can_access_session( $viewer_id, $session_id ) ) {
		return $owner;
	}
	if ( function_exists( 'user_can' ) && user_can( $viewer_id, 'manage_options' ) ) {
		return $owner;
	}
	return 0;
}

/**
 * Existing website testimonial for this client (and session when once-per-client is off).
 *
 * @param int    $user_id    Client user ID.
 * @param int    $session_id Session ID (used when once-per-client is off).
 * @param string $scope      '' follows settings, 'session' always this session, 'client' any session.
 * @return int Testimonial post ID or 0.
 */
function mankai_testimonial_incentive_find_for_client( $user_id, $session_id = 0, $scope = '' ) {
	$user_id    = absint( $user_id );
	$session_id = absint( $session_id );
	$scope      = sanitize_key( (string) $scope );
	if ( $user_id < 1 ) {
		return 0;
	}

	$settings = mankai_testimonial_incentive_settings();
	if ( 'session' === $scope && $session_id < 1 ) {
		return 0;
	}

	$query = array(
		'post_type'              => 'mankai_testimonial',
		'post_status'            => array( 'publish', 'pending', 'draft', 'private' ),
		'posts_per_page'         => 20,
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'update_post_term_cache' => false,
		'meta_query'             => array(
			array(
				'key'   => '_mankai_client_user_id',
				'value' => $user_id,
				'type'  => 'NUMERIC',
			),
			array(
				'key'   => '_mankai_source',
				'value' => 'website',
			),
		),
	);

	$filter_session = false;
	if ( 'session' === $scope ) {
		$filter_session = $session_id > 0;
	} elseif ( 'client' !== $scope ) {
		$filter_session = empty( $settings['once_per_client'] ) && $session_id > 0;
	}
	if ( $filter_session ) {
		$query['meta_query'][] = array(
			'key'   => '_mankai_session_id',
			'value' => $session_id,
			'type'  => 'NUMERIC',
		);
	}

	$q   = new WP_Query( $query );
	$ids = is_array( $q->posts ) ? $q->posts : array();
	return ! empty( $ids ) ? absint( $ids[0] ) : 0;
}

/**
 * Whether the client already used their once-per-client lock.
 *
 * @param int $user_id Client user ID.
 * @return bool
 */
function mankai_testimonial_incentive_client_locked( $user_id ) {
	$user_id = absint( $user_id );
	if ( $user_id < 1 ) {
		return false;
	}
	$lock = get_user_meta( $user_id, MANKAI_TESTIMONIAL_INCENTIVE_USER_LOCK, true );
	return '' !== (string) $lock && '0' !== (string) $lock;
}

/**
 * Stamp the once-per-client user-meta lock.
 *
 * @param int $user_id        Client user ID.
 * @param int $testimonial_id Testimonial ID.
 * @return void
 */
function mankai_testimonial_incentive_lock_client( $user_id, $testimonial_id ) {
	$user_id        = absint( $user_id );
	$testimonial_id = absint( $testimonial_id );
	if ( $user_id < 1 || $testimonial_id < 1 ) {
		return;
	}
	update_user_meta( $user_id, MANKAI_TESTIMONIAL_INCENTIVE_USER_LOCK, $testimonial_id );
}

/**
 * Persist a grant record on the testimonial.
 *
 * @param int                 $testimonial_id Testimonial ID.
 * @param array<string,mixed> $grant          Grant payload.
 * @return void
 */
function mankai_testimonial_incentive_store_grant( $testimonial_id, array $grant ) {
	$testimonial_id = absint( $testimonial_id );
	if ( $testimonial_id < 1 ) {
		return;
	}
	$grant['at'] = isset( $grant['at'] ) ? (string) $grant['at'] : current_time( 'mysql' );
	$json        = wp_json_encode( $grant );
	update_post_meta( $testimonial_id, '_mankai_incentive_grant', is_string( $json ) ? $json : '' );
}

/**
 * Grant the configured reward. Idempotent.
 *
 * No-ops when already granted, incentives are off, or once-per-client is used
 * on a different testimonial. When the gift card cannot be issued the submit
 * stays valid and staff see the skip.
 *
 * @param int $testimonial_id Testimonial post ID.
 * @return array<string,mixed> Grant record (possibly empty).
 */
function mankai_testimonial_incentive_grant( $testimonial_id ) {
	$testimonial_id = absint( $testimonial_id );
	if ( $testimonial_id < 1 ) {
		return array();
	}

	$post = get_post( $testimonial_id );
	if ( ! $post || 'mankai_testimonial' !== $post->post_type ) {
		return array();
	}

	$existing = mankai_testimonial_incentive_grant_record( $testimonial_id );
	if ( mankai_testimonial_incentive_grant_is_complete( $existing ) ) {
		return $existing;
	}

	if ( ! (int) get_post_meta( $testimonial_id, '_mankai_incentivized', true ) ) {
		return array();
	}

	$settings = mankai_testimonial_incentive_settings();
	if ( empty( $settings['enabled'] ) ) {
		return array();
	}

	$user_id = absint( get_post_meta( $testimonial_id, '_mankai_client_user_id', true ) );
	if ( $user_id > 0 && ! empty( $settings['once_per_client'] ) && mankai_testimonial_incentive_client_locked( $user_id ) ) {
		$lock = absint( get_user_meta( $user_id, MANKAI_TESTIMONIAL_INCENTIVE_USER_LOCK, true ) );
		if ( $lock > 0 && $lock !== $testimonial_id ) {
			return array();
		}
	}

	if ( 'extra_photos' === $settings['reward'] ) {
		$grant = mankai_testimonial_incentive_grant_extra_photos( $testimonial_id, $settings );
	} else {
		$grant = mankai_testimonial_incentive_grant_gift_card( $testimonial_id, $settings, $user_id );
		if ( ! empty( $grant ) ) {
			$grant['kind'] = 'gift_card';
		}
	}

	if ( empty( $grant ) ) {
		return array();
	}

	mankai_testimonial_incentive_store_grant( $testimonial_id, $grant );
	if ( $user_id > 0 && ! empty( $settings['once_per_client'] ) ) {
		mankai_testimonial_incentive_lock_client( $user_id, $testimonial_id );
	}

	return $grant;
}

/**
 * Issue a bound gift card, or stamp locked when it could not be issued.
 *
 * @param int                 $testimonial_id Testimonial ID.
 * @param array<string,mixed> $settings       Incentive settings.
 * @param int                 $user_id        Client user ID.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_grant_gift_card( $testimonial_id, array $settings, $user_id ) {
	$user  = $user_id > 0 ? get_userdata( $user_id ) : false;
	$email = ( $user && ! empty( $user->user_email ) ) ? (string) $user->user_email : '';

	if ( ! function_exists( 'mankai_gc_create' ) ) {
		return array(
			'type'     => 'gift_card',
			'status'   => 'locked',
			'amount'   => (float) $settings['amount'],
			'currency' => (string) $settings['currency'],
			'card_id'  => '',
		);
	}

	$card_id = mankai_gc_create(
		array(
			'value'         => (float) $settings['amount'],
			'currency'      => (string) $settings['currency'],
			'purchased_for' => $email,
			'bound_user'    => $user_id,
		)
	);
	if ( ! $card_id ) {
		return array(
			'type'     => 'gift_card',
			'status'   => 'locked',
			'amount'   => (float) $settings['amount'],
			'currency' => (string) $settings['currency'],
			'card_id'  => '',
		);
	}

	if ( $user_id > 0 && function_exists( 'mankai_gc_bind_to_user' ) ) {
		mankai_gc_bind_to_user( (string) $card_id, $user_id );
	}

	$card = function_exists( 'mankai_gc_get' ) ? mankai_gc_get( (string) $card_id ) : null;
	if ( is_array( $card ) && function_exists( 'mankai_gc_update' ) ) {
		$history   = is_array( $card['history'] ?? null ) ? $card['history'] : array();
		$history[] = array(
			'date'        => current_time( 'mysql' ),
			'amount'      => -1 * (float) $settings['amount'],
			'balance'     => (float) ( $card['balance'] ?? $settings['amount'] ),
			'description' => 'incentive:testimonial:' . $testimonial_id,
			'user_id'     => $user_id,
		);
		$update    = array( 'history' => $history );
		if ( empty( $card['activated_at'] ) ) {
			$update['activated_at'] = current_time( 'mysql' );
		}
		mankai_gc_update( (string) $card_id, $update );
	}

	$send_email = true;
	if ( function_exists( 'apply_filters' ) ) {
		$send_email = (bool) apply_filters( 'mankai_testimonial_incentive_send_gift_email', true, $card_id, $testimonial_id );
	}
	if ( $send_email && function_exists( 'mankai_gc_send_gift_email' ) ) {
		$buyer = function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '' );
		mankai_gc_send_gift_email( (string) $card_id, $buyer );
	}

	$code = is_array( $card ) ? (string) ( $card['code'] ?? '' ) : '';

	return array(
		'type'     => 'gift_card',
		'status'   => 'granted',
		'amount'   => (float) $settings['amount'],
		'currency' => (string) $settings['currency'],
		'card_id'  => (string) $card_id,
		'code'     => $code,
	);
}

/**
 * Bump included images on the linked session gallery.
 *
 * @param int                 $testimonial_id Testimonial ID.
 * @param array<string,mixed> $settings       Incentive settings.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_grant_extra_photos( $testimonial_id, array $settings ) {
	$session_id = absint( get_post_meta( $testimonial_id, '_mankai_session_id', true ) );
	$count      = max( 0, (int) $settings['extra_photos'] );
	if ( $session_id < 1 || $count < 1 ) {
		return array(
			'type'    => 'extra_photos',
			'status'  => 'granted',
			'count'   => 0,
			'session' => $session_id,
		);
	}

	$current = mankai_testimonial_incentive_photos_granted( $session_id );
	update_post_meta( $session_id, MANKAI_TESTIMONIAL_INCENTIVE_PHOTOS_META, $current + $count );

	$gallery_id = 0;
	if ( function_exists( 'mankai_portal_get_gallery_for_session' ) ) {
		$gallery = mankai_portal_get_gallery_for_session( $session_id );
		if ( is_array( $gallery ) ) {
			$gallery_id = absint( $gallery['ID'] ?? ( $gallery['id'] ?? 0 ) );
			$sel_limit  = (int) ( $gallery['selection_limit'] ?? 0 );
			if ( $gallery_id > 0 && $sel_limit > 0 ) {
				update_post_meta( $gallery_id, 'mankai_selection_limit', $sel_limit + $count );
			}
		}
	}

	return array(
		'type'       => 'extra_photos',
		'status'     => 'granted',
		'count'      => $count,
		'session'    => $session_id,
		'gallery_id' => $gallery_id,
	);
}

/**
 * Grant after a testimonial reaches publish (auto insert or staff publish).
 *
 * @param string   $new_status New status.
 * @param string   $old_status Old status.
 * @param \WP_Post $post       Post.
 * @return void
 */
function mankai_testimonial_incentive_on_status_change( $new_status, $old_status, $post ) {
	if ( ! is_object( $post ) || 'mankai_testimonial' !== ( $post->post_type ?? '' ) ) {
		return;
	}
	if ( 'publish' !== $new_status || 'publish' === $old_status ) {
		return;
	}
	if ( ! (int) get_post_meta( $post->ID, '_mankai_incentivized', true ) ) {
		return;
	}
	mankai_testimonial_incentive_grant( (int) $post->ID );
}

/**
 * Count testimonials waiting on staff review.
 *
 * @return int
 */
function mankai_testimonial_incentive_pending_count() {
	$q = new WP_Query(
		array(
			'post_type'      => 'mankai_testimonial',
			'post_status'    => 'pending',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
		)
	);
	return (int) $q->found_posts;
}

/**
 * Client-visible state for a submitted testimonial.
 *
 * @param int $testimonial_id Testimonial ID.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_client_state( $testimonial_id ) {
	$testimonial_id = absint( $testimonial_id );
	$empty          = array(
		'id'      => 0,
		'status'  => '',
		'grant'   => array(),
		'message' => '',
	);
	if ( $testimonial_id < 1 ) {
		return $empty;
	}
	$post = get_post( $testimonial_id );
	if ( ! $post || 'mankai_testimonial' !== $post->post_type ) {
		return $empty;
	}

	$grant  = mankai_testimonial_incentive_grant_record( $testimonial_id );
	$status = (string) $post->post_status;
	$copy   = mankai_testimonial_incentive_thanks_copy( $status, $grant );

	return array(
		'id'      => $testimonial_id,
		'status'  => $status,
		'grant'   => $grant,
		'title'   => (string) ( $copy['title'] ?? '' ),
		'lede'    => (string) ( $copy['lede'] ?? '' ),
		'reward'  => (string) ( $copy['reward'] ?? '' ),
		'message' => (string) ( $copy['message'] ?? '' ),
		'html'    => mankai_portal_svp_render_testimonial_thanks( $copy ),
	);
}

/**
 * Module element id for a session review dialog.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_svp_testimonial_module_id( $session_id ) {
	return 'cp-tm-module-' . absint( $session_id );
}

/**
 * Whether the portal should offer review / Google for this viewer.
 *
 * @param int $session_id Session post ID.
 * @param int $user_id    Viewing user.
 * @return array<string,mixed>
 */
function mankai_testimonial_incentive_portal_surface( $session_id, $user_id ) {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	$client_id  = mankai_testimonial_incentive_card_client_user_id( $session_id, $user_id );
	if ( $client_id < 1 ) {
		return array();
	}

	$settings     = mankai_testimonial_incentive_settings();
	$incentive_on = ! empty( $settings['enabled'] );
	$google_html  = mankai_testimonial_incentive_google_review_link_html( $settings );
	if ( ! $incentive_on && '' === $google_html ) {
		return array();
	}

	$this_id = 0;
	$any_id  = 0;
	if ( $incentive_on ) {
		$this_id = mankai_testimonial_incentive_find_for_client( $client_id, $session_id, 'session' );
		$any_id  = mankai_testimonial_incentive_find_for_client( $client_id, $session_id );
		if ( ! $any_id && ! empty( $settings['once_per_client'] ) && mankai_testimonial_incentive_client_locked( $client_id ) ) {
			$any_id = absint( get_user_meta( $client_id, MANKAI_TESTIMONIAL_INCENTIVE_USER_LOCK, true ) );
		}
		if ( $this_id < 1 && $any_id > 0 && absint( get_post_meta( $any_id, '_mankai_session_id', true ) ) === $session_id ) {
			$this_id = $any_id;
		}
	}
	$existing = $this_id > 0 ? $this_id : $any_id;
	$mode     = mankai_testimonial_incentive_portal_mode(
		$this_id,
		$any_id,
		$incentive_on,
		! empty( $settings['once_per_client'] )
	);
	$ready    = mankai_testimonial_incentive_session_is_ready( $session_id );
	if ( in_array( $mode, array( 'form', 'once' ), true ) && ! $ready ) {
		$mode = '';
	}
	if ( '' === $mode ) {
		$mode = '' !== $google_html ? 'google' : '';
	}
	if ( '' === $mode ) {
		return array();
	}

	return array(
		'session_id'   => $session_id,
		'user_id'      => $user_id,
		'client_id'    => $client_id,
		'settings'     => $settings,
		'incentive_on' => $incentive_on,
		'google_html'  => $google_html,
		'existing'     => $existing,
		'mode'         => $mode,
	);
}

/**
 * Inner review form / thank-you markup (no dialog chrome).
 *
 * @param array<string,mixed> $surface Surface from mankai_testimonial_incentive_portal_surface().
 * @return string
 */
function mankai_portal_svp_render_testimonial_module_body( array $surface ) {
	$mode        = sanitize_key( (string) ( $surface['mode'] ?? '' ) );
	$google_html = (string) ( $surface['google_html'] ?? '' );
	$settings    = is_array( $surface['settings'] ?? null ) ? $surface['settings'] : array();
	$session_id  = absint( $surface['session_id'] ?? 0 );
	$client_id   = absint( $surface['client_id'] ?? 0 );

	if ( 'once' === $mode ) {
		return mankai_portal_svp_render_testimonial_thanks( mankai_testimonial_incentive_once_copy(), $google_html );
	}

	if ( 'thanks' === $mode ) {
		$state = mankai_testimonial_incentive_client_state( absint( $surface['existing'] ?? 0 ) );
		if ( ! empty( $state['html'] ) ) {
			return (string) $state['html'];
		}
		$copy = array(
			'title'  => (string) ( $state['title'] ?? __( 'Thank you', 'mankai-crm' ) ),
			'lede'   => (string) ( $state['lede'] ?? $state['message'] ?? '' ),
			'reward' => (string) ( $state['reward'] ?? '' ),
		);
		return mankai_portal_svp_render_testimonial_thanks( $copy, $google_html );
	}

	if ( 'form' !== $mode ) {
		return $google_html;
	}

	$user   = get_userdata( $client_id );
	$name   = ( $user && ! empty( $user->display_name ) ) ? (string) $user->display_name : '';
	$lede   = mankai_testimonial_incentive_module_lede( $settings );
	$reward = mankai_testimonial_incentive_reward_teaser( $settings );
	$nonce  = wp_create_nonce( 'mankai_portal_testimonial_submit' );
	$ajax   = admin_url( 'admin-ajax.php' );

	$html  = '<p class="cp-tm-module__lede">' . esc_html( $lede ) . '</p>';
	$html .= '<form class="cp-svp-testimonial__form" data-cp-tm-submit="1" data-cp-tm-ajax="' . esc_url( $ajax ) . '"' . mankai_portal_unsaved_guard_ajax_form_attrs() . '>';
	$html .= '<input type="hidden" name="action" value="mankai_portal_submit_testimonial" />';
	$html .= '<input type="hidden" name="nonce" value="' . esc_attr( $nonce ) . '" />';
	$html .= '<input type="hidden" name="session_id" value="' . esc_attr( (string) $session_id ) . '" />';

	$avatar = '';
	if ( function_exists( 'mankai_ui_person_avatar' ) ) {
		$avatar = mankai_ui_person_avatar( $client_id, $name, '', 'cp-tm-module__av' );
	}

	$html .= '<div class="cp-tm-module__who">';
	$html .= '<label class="cp-svp-testimonial__field">';
	$html .= '<span>' . esc_html__( 'Your name', 'mankai-crm' ) . '</span>';
	$html .= '<span class="cp-tm-module__who-row">';
	if ( '' !== $avatar ) {
		$html .= $avatar;
	}
	$html .= '<input type="text" name="display_name" value="' . esc_attr( $name ) . '" maxlength="120" autocomplete="name" />';
	$html .= '</span></label></div>';

	$star_svg = '<svg class="cp-svp-testimonial__star-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.2l2.35 5.1 5.55.72-4.1 3.86.97 5.5L12 15.9 7.23 18.38l.97-5.5-4.1-3.86 5.55-.72L12 3.2z"/></svg>';

	$html .= '<fieldset class="cp-svp-testimonial__stars">';
	$html .= '<legend>' . esc_html__( 'How was it?', 'mankai-crm' ) . '</legend>';
	for ( $i = 1; $i <= 5; $i++ ) {
		$html .= '<label class="cp-svp-testimonial__star">';
		$html .= '<input type="radio" name="rating" value="' . esc_attr( (string) $i ) . '" required />';
		$html .= $star_svg;
		$html .= '<span class="screen-reader-text">' . esc_html(
			sprintf(
				/* translators: %d: star rating 1-5 */
				_n( '%d star', '%d stars', $i, 'mankai-crm' ),
				$i
			)
		) . '</span>';
		$html .= '</label>';
	}
	$html .= '</fieldset>';

	$html .= '<label class="cp-svp-testimonial__field">';
	$html .= '<span>' . esc_html__( 'Your note', 'mankai-crm' ) . '</span>';
	$html .= '<textarea name="quote" rows="4" minlength="' . esc_attr( (string) MANKAI_TESTIMONIAL_QUOTE_MIN_LEN ) . '" required placeholder="' . esc_attr__( 'What felt special?', 'mankai-crm' ) . '"></textarea>';
	$html .= '</label>';

	$html .= '<p class="cp-svp-testimonial__err" hidden></p>';
	$html .= '<button type="submit" class="cp-svp-btn cp-svp-btn--primary">' . esc_html__( 'Send review', 'mankai-crm' ) . '</button>';
	$html .= '</form>';
	if ( '' !== $reward ) {
		$html .= '<p class="cp-svp-testimonial__reward">' . esc_html( $reward ) . '</p>';
	}
	$html .= $google_html;

	return $html;
}

/**
 * Hidden review dialog: desktop popup, mobile fullscreen.
 *
 * @param int                      $session_id Session post ID.
 * @param int                      $user_id    Viewing user.
 * @param array<string,mixed>|null $surface    Optional precomputed surface.
 * @return string
 */
function mankai_portal_svp_render_testimonial_module( $session_id, $user_id, $surface = null ) {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	if ( ! is_array( $surface ) ) {
		$surface = mankai_testimonial_incentive_portal_surface( $session_id, $user_id );
	}
	$mode = sanitize_key( (string) ( $surface['mode'] ?? '' ) );
	if ( ! in_array( $mode, array( 'form', 'thanks', 'once' ), true ) ) {
		return '';
	}

	$mod_id    = mankai_portal_svp_testimonial_module_id( $session_id );
	$title     = ( 'form' === $mode )
		? __( 'Review session', 'mankai-crm' )
		: __( 'Thank you', 'mankai-crm' );
	$mod_cls   = 'cp-tm-module' . ( in_array( $mode, array( 'thanks', 'once' ), true ) ? ' is-thanks' : '' );
	$exit_lbl  = __( 'Exit review', 'mankai-crm' );
	$client_id = absint( $surface['client_id'] ?? 0 );
	$user      = $client_id ? get_userdata( $client_id ) : false;
	$name      = ( $user && ! empty( $user->display_name ) ) ? (string) $user->display_name : '';
	$face      = '';
	if ( function_exists( 'mankai_ui_person_avatar' ) && $client_id ) {
		$face = mankai_ui_person_avatar( $client_id, $name, '', 'cp-tm-module__av cp-tm-module__av--face' );
	}
	$x_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

	$html  = '<div class="' . esc_attr( $mod_cls ) . '" id="' . esc_attr( $mod_id ) . '" hidden role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $mod_id ) . '-title"' . mankai_review_request_autoopen_attr( $session_id ) . '>';
	$html .= '<div class="cp-tm-module__scrim" data-cp-tm-close="1"></div>';
	$html .= '<div class="cp-tm-module__panel" tabindex="-1">';
	$html .= '<div class="cp-tm-module__bar">';
	$html .= '<button class="cp-tm-module__exit" type="button" data-cp-tm-close="1">';
	$html .= $x_svg;
	$html .= '<span>' . esc_html( $exit_lbl ) . '</span>';
	$html .= '</button>';
	if ( '' !== $face ) {
		$html .= '<span class="cp-tm-module__face" aria-hidden="true">' . $face . '</span>';
	}
	$html .= '</div>';
	$html .= '<div class="cp-tm-module__head">';
	$html .= '<h2 id="' . esc_attr( $mod_id ) . '-title">' . esc_html( $title ) . '</h2>';
	$html .= '<button class="cp-tm-module__x" type="button" data-cp-tm-close="1" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">';
	$html .= $x_svg;
	$html .= '</button></div>';
	$html .= '<div class="cp-tm-module__body">';
	$html .= mankai_portal_svp_render_testimonial_module_body( $surface );
	$html .= '</div></div></div>';

	return $html;
}

/**
 * Session-view trigger + module (Overview uses a hub row instead).
 *
 * @param int $session_id Session post ID.
 * @param int $user_id    Viewing user.
 * @return string
 */
function mankai_portal_svp_render_testimonial_card( $session_id, $user_id ) {
	$session_id = absint( $session_id );
	$user_id    = absint( $user_id );
	$surface    = mankai_testimonial_incentive_portal_surface( $session_id, $user_id );
	if ( empty( $surface['mode'] ) ) {
		return '';
	}

	if ( 'google' === $surface['mode'] ) {
		$html  = '<div class="cp-svp-band cp-svp-testimonial">';
		$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Leave a Google review', 'mankai-crm' ) . '</h2>';
		$html .= (string) ( $surface['google_html'] ?? '' );
		$html .= '</div>';
		return $html;
	}

	$mod_id = mankai_portal_svp_testimonial_module_id( $session_id );
	if ( 'once' === $surface['mode'] ) {
		$label = __( 'Already reviewed', 'mankai-crm' );
		$cta   = __( 'View', 'mankai-crm' );
	} elseif ( 'thanks' === $surface['mode'] ) {
		$label = __( 'Session reviewed', 'mankai-crm' );
		$cta   = __( 'View', 'mankai-crm' );
	} else {
		$label = __( 'Review session', 'mankai-crm' );
		$cta   = __( 'Review', 'mankai-crm' );
	}

	$html  = '<div class="cp-svp-band cp-svp-testimonial">';
	$html .= '<button type="button" class="cp-svp-tm-open" data-cp-tm-open="' . esc_attr( $mod_id ) . '" aria-haspopup="dialog" aria-controls="' . esc_attr( $mod_id ) . '" aria-expanded="false">';
	$html .= '<span>' . esc_html( $label ) . '</span>';
	$html .= '<span>' . esc_html( $cta ) . '</span>';
	$html .= '</button></div>';
	$html .= mankai_portal_svp_render_testimonial_module( $session_id, $user_id, $surface );
	$html .= mankai_portal_svp_testimonial_submit_script();

	return $html;
}

/**
 * Inline submit script (once per page).
 *
 * @return string
 */
function mankai_portal_svp_testimonial_submit_script() {
	ob_start();
	mankai_portal_print_script_file(
		'mankai-portal-testimonial-review',
		'assets/js/portal-testimonial-review.js',
		array(
			'mankaiTmReview' => array(
				'i18n' => array(
					'reviewed'         => __( 'Session reviewed', 'mankai-crm' ),
					'thanksForSharing' => __( 'Thanks for sharing', 'mankai-crm' ),
					'view'             => __( 'View', 'mankai-crm' ),
					'thankYou'         => __( 'Thank you', 'mankai-crm' ),
					'sending'          => __( 'Sending…', 'mankai-crm' ),
					'failed'           => __( 'Could not submit.', 'mankai-crm' ),
					'submit'           => __( 'Submit', 'mankai-crm' ),
				),
			),
		)
	);
	return (string) ob_get_clean();
}

/**
 * Logged-in AJAX: create a website testimonial from the session client.
 *
 * @return void
 */
function mankai_portal_ajax_submit_testimonial() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'You must be signed in.', 'mankai-crm' ) ), 403 );
	}
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mankai_portal_testimonial_submit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ), 403 );
	}

	if ( function_exists( 'mankai_pi_rate_limit' ) ) {
		$rl = mankai_pi_rate_limit( 'testimonial_submit', array( (string) get_current_user_id() ), 8, 600 );
		if ( is_wp_error( $rl ) ) {
			wp_send_json_error( array( 'message' => $rl->get_error_message() ), 429 );
		}
	}

	if ( ! mankai_testimonial_incentive_enabled() ) {
		wp_send_json_error( array( 'message' => __( 'Testimonials are not open right now.', 'mankai-crm' ) ), 400 );
	}

	$session_id = isset( $_POST['session_id'] ) ? absint( wp_unslash( $_POST['session_id'] ) ) : 0;
	$user_id    = get_current_user_id();
	if ( ! mankai_testimonial_incentive_user_is_session_client( $session_id, $user_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot submit a testimonial for this session.', 'mankai-crm' ) ), 403 );
	}
	if ( ! mankai_testimonial_incentive_session_is_ready( $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You can share feedback after this session is marked complete.', 'mankai-crm' ) ), 400 );
	}

	$existing = mankai_testimonial_incentive_find_for_client( $user_id, $session_id );
	if ( $existing > 0 ) {
		$state    = mankai_testimonial_incentive_client_state( $existing );
		$for_sid  = absint( get_post_meta( $existing, '_mankai_session_id', true ) );
		$settings = mankai_testimonial_incentive_settings();
		if ( ! empty( $settings['once_per_client'] ) && $for_sid > 0 && $for_sid !== $session_id ) {
			$copy             = mankai_testimonial_incentive_once_copy();
			$state['title']   = $copy['title'];
			$state['lede']    = $copy['lede'];
			$state['reward']  = $copy['reward'];
			$state['message'] = $copy['message'];
			$state['html']    = mankai_portal_svp_render_testimonial_thanks( $copy );
		}
		wp_send_json_success( $state );
	}

	$rating = isset( $_POST['rating'] ) ? absint( wp_unslash( $_POST['rating'] ) ) : 0;
	if ( $rating < 1 || $rating > 5 ) {
		wp_send_json_error( array( 'message' => __( 'Choose a rating from 1 to 5 stars.', 'mankai-crm' ) ), 400 );
	}

	$quote = isset( $_POST['quote'] ) ? sanitize_textarea_field( wp_unslash( $_POST['quote'] ) ) : '';
	if ( function_exists( 'mb_strlen' ) ? mb_strlen( $quote ) < MANKAI_TESTIMONIAL_QUOTE_MIN_LEN : strlen( $quote ) < MANKAI_TESTIMONIAL_QUOTE_MIN_LEN ) {
		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %d: minimum character count */
					__( 'Please write at least %d characters.', 'mankai-crm' ),
					MANKAI_TESTIMONIAL_QUOTE_MIN_LEN
				),
			),
			400
		);
	}

	$user = get_userdata( $user_id );
	$name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
	if ( '' === $name && $user && ! empty( $user->display_name ) ) {
		$name = (string) $user->display_name;
	}
	if ( '' === $name ) {
		$name = __( 'Client', 'mankai-crm' );
	}

	$session_title = get_the_title( $session_id );
	$title         = trim( $name . ( $session_title ? ' · ' . $session_title : '' ) );

	$settings = mankai_testimonial_incentive_settings();
	$status   = ( 'staff_publish' === $settings['approval'] ) ? 'pending' : 'publish';

	$created = wp_insert_post(
		array(
			'post_type'    => 'mankai_testimonial',
			'post_status'  => $status,
			'post_title'   => $title,
			'post_content' => $quote,
		),
		true
	);
	if ( is_wp_error( $created ) || ! $created ) {
		wp_send_json_error( array( 'message' => __( 'Could not save your note.', 'mankai-crm' ) ), 500 );
	}

	$post_id = (int) $created;
	update_post_meta( $post_id, '_mankai_client_name', $name );
	update_post_meta( $post_id, '_mankai_quote_text', wp_kses_post( $quote ) );
	update_post_meta( $post_id, '_mankai_rating', $rating );
	update_post_meta( $post_id, '_mankai_source', 'website' );
	update_post_meta( $post_id, '_mankai_client_user_id', $user_id );
	update_post_meta( $post_id, '_mankai_session_id', $session_id );
	update_post_meta( $post_id, '_mankai_incentivized', 1 );
	update_post_meta( $post_id, '_mankai_featured', 0 );

	// Insert fires transition_post_status before this meta exists. Grant here
	// when auto-publish so the reward is not skipped; the helper is idempotent.
	if ( 'publish' === $status ) {
		mankai_testimonial_incentive_grant( $post_id );
	}

	wp_send_json_success( mankai_testimonial_incentive_client_state( $post_id ) );
}

/**
 * Posted incentive fields from the settings form.
 *
 * Accepts the Settings tab payload (`cps[tm_inc]`) or the legacy admin-post
 * top-level keys.
 *
 * @param array<string,mixed>|null $raw Posted row. Null reads $_POST.
 * @return array<string,mixed>
 */
function mankai_website_testimonial_incentive_posted_settings( $raw = null ) {
	if ( ! is_array( $raw ) ) {
		$raw = mankai_request_post_all( array( 'url' => array( 'google_review_url' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers verify the nonce first.
	}
	// Only the keys this page posted, so saving one page keeps the other's. Switches become booleans.
	$switches = array( 'enabled', 'once_per_client' );
	$out      = array();
	foreach ( array( 'enabled', 'reward', 'amount', 'currency', 'extra_photos', 'approval', 'once_per_client', 'blurb', 'google_review_url', 'review_email_days' ) as $key ) {
		if ( array_key_exists( $key, $raw ) ) {
			$out[ $key ] = in_array( $key, $switches, true ) ? ! empty( $raw[ $key ] ) : $raw[ $key ];
		}
	}
	return $out;
}

/*
 * The Settings pages (Thank-you reward, Google review) are in
 * testimonial-incentive-settings.php, loaded with the Settings page.
 */

/**
 * Bookmark-safe redirect to Settings → Testimonials → Incentives.
 *
 * @return void
 */
function mankai_website_render_testimonial_incentives_page() {
	$url = function_exists( 'mankai_website_testimonial_incentives_url' )
		? mankai_website_testimonial_incentives_url()
		: admin_url( 'admin.php?page=mankai&route=settings&cps_tab=testimonials-incentives' );
	if ( function_exists( 'wp_safe_redirect' ) ) {
		wp_safe_redirect( $url );
		exit;
	}
	echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Testimonial incentives', 'mankai-crm' ) . '</a></p>';
}

/**
 * Staff-facing grant / client block for the edit pane.
 *
 * @param int $post_id Testimonial ID.
 * @return void
 */
function mankai_website_echo_testimonial_incentive_staff_meta( $post_id ) {
	$block = mankai_website_testimonial_incentive_staff_rows( $post_id );
	if ( null === $block ) {
		return;
	}

	echo '<div class="mk-tm-incentive-staff">';
	echo '<p class="mk-tm-panel-form__label">' . esc_html( $block['heading'] ) . '</p>';
	foreach ( $block['rows'] as $row ) {
		echo '<p class="mk-tm-incentive-staff__row' . ( $row['warn'] ? ' mk-tm-incentive-staff__row--warn' : '' ) . '">' . esc_html( $row['text'] ) . '</p>';
	}
	echo '</div>';
}

add_action( 'transition_post_status', 'mankai_testimonial_incentive_on_status_change', 20, 3 );
add_action( 'wp_ajax_mankai_portal_submit_testimonial', 'mankai_portal_ajax_submit_testimonial' );
