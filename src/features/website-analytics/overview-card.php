<?php
/**
 * Website analytics: the Website card on the Overview. With Koko Analytics
 * running it shows the last 7 days (visitors, a day-by-day spark, the booking
 * page's visits to inquiries to bookings, where visitors came from); without it,
 * a short card that offers Koko and can be hidden.
 * Styles: assets/css/surfaces/dashboard-cards.css §3.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the Website card.
 *
 * @return void
 */
function mankai_portal_analytics_render_overview_card() {
	if ( ! function_exists( 'mankai_dashboard_overview_card_head' ) ) {
		return;
	}
	$card = mankai_portal_analytics_overview_card();
	if ( 'install' === $card['mode'] ) {
		mankai_portal_analytics_render_install_card( $card['install'] );
		return;
	}
	if ( 'stats' !== $card['mode'] ) {
		return;
	}
	$page = $card['page_url'];

	echo '<section class="cp-ov-card">';
	mankai_dashboard_overview_card_head(
		'globe',
		'blue',
		__( 'Website', 'mankai-crm' ),
		__( 'Last 7 days · Koko Analytics', 'mankai-crm' ),
		static function () use ( $page ) {
			echo '<a class="cp-ov-link" href="' . esc_url( $page ) . '">' . esc_html__( 'Full stats', 'mankai-crm' );
			mankai_dashboard_overview_echo_icon( 'chevr' );
			echo '</a>';
		}
	);
	echo '<div class="cp-ov-card__body">';
	if ( 'unread' === $card['body'] ) {
		echo '<p class="cp-ov-empty">' . esc_html__( "Mankai couldn't read Koko's numbers. Check that your account can open Koko's dashboard.", 'mankai-crm' ) . ' <a href="' . esc_url( $card['koko_url'] ) . '">' . esc_html__( 'Open Koko', 'mankai-crm' ) . '</a></p>';
	} elseif ( 'none' === $card['body'] ) {
		echo '<p class="cp-ov-empty">' . esc_html__( 'No visits recorded yet. Your numbers show up here after the first visitors arrive.', 'mankai-crm' ) . '</p>';
	} else {
		mankai_portal_analytics_render_overview_numbers( $card['numbers'] );
	}
	echo '</div></section>';
}

/**
 * What the Website card shows, as data. `mode`: `install` (Koko is not connected: the card that offers it, with
 * `install` from mankai_portal_analytics_install_card_parts()), `hidden` (that card was hidden) or `stats`, with the
 * full stats page's address, and `body`: `unread` (Koko's numbers could not be read; `koko_url` opens Koko), `none`
 * (no visits yet) or `numbers` (from mankai_portal_analytics_overview_numbers()).
 *
 * @return array{mode:string,page_url:string,body:string,koko_url:string,numbers:array<string,mixed>|null,install:array<string,mixed>|null}
 */
function mankai_portal_analytics_overview_card() {
	$card = array(
		'mode'     => 'hidden',
		'page_url' => '',
		'body'     => '',
		'koko_url' => '',
		'numbers'  => null,
		'install'  => null,
	);
	if ( ! mankai_portal_analytics_connected() ) {
		if ( ! mankai_portal_analytics_install_card_hidden() ) {
			$card['mode']    = 'install';
			$card['install'] = mankai_portal_analytics_install_card_parts();
		}
		return $card;
	}
	$summary          = mankai_portal_analytics_summary( 7 );
	$card['mode']     = 'stats';
	$card['page_url'] = (string) mankai_portal_analytics_page_url();
	if ( null === $summary ) {
		$card['body']     = 'unread';
		$card['koko_url'] = (string) mankai_portal_analytics_koko_dashboard_url();
	} elseif ( $summary['visitors'] < 1 ) {
		$card['body'] = 'none';
	} else {
		$card['body']    = 'numbers';
		$card['numbers'] = mankai_portal_analytics_overview_numbers( $summary );
	}
	return $card;
}

/**
 * The card body when there are numbers.
 *
 * @param array<string,mixed> $numbers From mankai_portal_analytics_overview_numbers().
 * @return void
 */
function mankai_portal_analytics_render_overview_numbers( array $numbers ) {
	echo '<div class="cp-ov-web__top"><div>';
	echo '<div class="cp-ov-web__big">' . esc_html( $numbers['visitors'] );
	if ( null !== $numbers['change'] ) {
		echo ' <span class="cp-ov-pill cp-ov-pill--' . esc_attr( $numbers['change']['tone'] ) . '">' . esc_html( $numbers['change']['text'] ) . '</span>';
	}
	echo '</div>';
	echo '<div class="cp-ov-web__sub">' . esc_html( $numbers['sub'] ) . '</div>';
	echo '</div><div class="cp-ov-spark" aria-hidden="true">';
	foreach ( $numbers['spark'] as $bar ) {
		echo '<i class="cp-ov-spark__bar' . ( $bar['now'] ? ' is-now' : '' ) . '" style="height: ' . esc_attr( (string) $bar['pct'] ) . '%"></i>';
	}
	echo '</div></div>';

	echo '<div class="cp-ov-panel cp-ov-funnel"><span class="cp-ov-funnel__label">' . esc_html__( 'Your booking page', 'mankai-crm' ) . '</span><div class="cp-ov-funnel__row">';
	$last = count( $numbers['funnel'] ) - 1;
	foreach ( $numbers['funnel'] as $i => $step ) {
		echo '<b>' . esc_html( $step['count'] ) . '</b> ' . esc_html( $step['word'] );
		if ( $i < $last ) {
			mankai_dashboard_overview_echo_icon( 'chevr' );
		}
	}
	echo '</div></div>';

	if ( ! empty( $numbers['sources'] ) ) {
		echo '<span class="cp-ov-sublabel">' . esc_html__( 'Where visitors come from', 'mankai-crm' ) . '</span><ul class="cp-ov-sources">';
		foreach ( $numbers['sources'] as $source ) {
			echo '<li class="cp-ov-source"><span class="cp-ov-source__name">' . esc_html( $source['label'] ) . '</span><span class="cp-ov-track"><i class="cp-ov-track__fill" style="width: ' . esc_attr( (string) $source['width'] ) . '%"></i></span><span class="cp-ov-source__val">' . esc_html( $source['value'] ) . '</span></li>';
		}
		echo '</ul>';
	}
}

/**
 * The card's numbers as data, every one in words: the visitors and their change against the week before (its pill
 * colour and text; null without a week to compare), the line under them, the day-by-day spark (each bar's height in
 * percent of the busiest day, at least 4, and whether it is today), the booking page's visits, inquiries and
 * bookings, and where visitors came from (each with its bar's width, at least 2, and its share in words).
 *
 * @param array<string,mixed> $summary From mankai_portal_analytics_summary( 7 ).
 * @return array{visitors:string,change:array{tone:string,text:string}|null,sub:string,spark:array<int,array{pct:int,now:bool}>,funnel:array<int,array{count:string,word:string}>,sources:array<int,array{label:string,width:int,value:string}>}
 */
function mankai_portal_analytics_overview_numbers( array $summary ) {
	$series = array_values( (array) $summary['series'] );
	$max    = 1;
	foreach ( $series as $day ) {
		$max = max( $max, (int) $day['visitors'] );
	}
	$spark = array();
	$last  = count( $series ) - 1;
	foreach ( $series as $i => $day ) {
		$spark[] = array(
			'pct' => max( 4, (int) round( 100 * (int) $day['visitors'] / $max ) ),
			'now' => $i === $last,
		);
	}
	$sources = array();
	foreach ( (array) ( $summary['sources'] ?? array() ) as $source ) {
		$sources[] = array(
			'label' => (string) $source['label'],
			'width' => max( 2, (int) $source['share'] ),
			'value' => (int) $source['share'] . '%',
		);
	}
	$change = $summary['change'];
	$crm    = (array) $summary['crm'];
	return array(
		'visitors' => (string) number_format_i18n( (int) $summary['visitors'] ),
		'change'   => null === $change ? null : array(
			'tone' => $change >= 0 ? 'green' : 'amber',
			'text' => ( $change >= 0 ? '+' : '' ) . $change . '%',
		),
		/* translators: %s: page views in the last 7 days */
		'sub'      => sprintf( __( 'visitors · %s page views', 'mankai-crm' ), number_format_i18n( (int) $summary['pageviews'] ) ),
		'spark'    => $spark,
		'funnel'   => array(
			array(
				'count' => (string) number_format_i18n( (int) $summary['book'] ),
				'word'  => _n( 'visit', 'visits', (int) $summary['book'], 'mankai-crm' ),
			),
			array(
				'count' => (string) number_format_i18n( (int) $crm['inquiries'] ),
				'word'  => _n( 'inquiry', 'inquiries', (int) $crm['inquiries'], 'mankai-crm' ),
			),
			array(
				'count' => (string) number_format_i18n( (int) $crm['booked'] ),
				'word'  => __( 'booked', 'mankai-crm' ),
			),
		),
		'sources'  => $sources,
	);
}

/**
 * The card that offers Koko Analytics (or asks for it to be activated or updated).
 *
 * @param array<string,mixed>|null $parts From mankai_portal_analytics_install_card_parts(); null works it out.
 * @return void
 */
function mankai_portal_analytics_render_install_card( $parts = null ) {
	$parts    = is_array( $parts ) ? $parts : mankai_portal_analytics_install_card_parts();
	$hide_url = $parts['hide_url'];

	echo '<section class="cp-ov-card">';
	mankai_dashboard_overview_card_head(
		'globe',
		'slate',
		__( 'Website', 'mankai-crm' ),
		__( 'See who visits your site', 'mankai-crm' ),
		static function () use ( $hide_url ) {
			echo '<a class="cp-ov-link" href="' . esc_url( $hide_url ) . '">' . esc_html__( 'Hide', 'mankai-crm' ) . '</a>';
		}
	);
	echo '<div class="cp-ov-card__body"><div class="cp-ov-install">';
	echo '<p class="cp-ov-install__lead">' . esc_html( $parts['lead'] ) . '</p>';
	if ( $parts['benefits'] ) {
		echo '<ul class="cp-ov-panel cp-ov-install__list">';
		foreach ( $parts['benefits'] as $benefit ) {
			echo '<li><span class="cp-ov-icon cp-ov-icon--xs cp-ov-icon--green">';
			mankai_dashboard_overview_echo_icon( 'check', 3 );
			echo '</span>' . esc_html( $benefit ) . '</li>';
		}
		echo '</ul>';
	}
	echo '<div class="cp-ov-install__actions"><a class="crm-btn crm-btn--primary" href="' . esc_url( $parts['cta']['url'] ) . '">' . esc_html( $parts['cta']['label'] ) . '</a>';
	if ( '' !== $parts['free'] ) {
		echo '<span class="cp-ov-install__note">' . esc_html( $parts['free'] ) . '</span>';
	}
	echo '</div>';
	echo '<p class="cp-ov-install__note">' . esc_html( $parts['note'] ) . '</p></div></div></section>';
}

/**
 * The install card as data: the address that hides it, its first line for Koko's state, what Koko adds (listed only
 * while Koko is missing), its button, the "Free" note beside the button (only while missing), and the note under it
 * (cookieless, and the other analytics plugin in use when there is one).
 *
 * @return array{hide_url:string,lead:string,benefits:string[],cta:array{label:string,url:string},free:string,note:string}
 */
function mankai_portal_analytics_install_card_parts() {
	$state   = mankai_portal_analytics_koko_state();
	$other   = mankai_portal_analytics_other_active();
	$missing = 'missing' === $state;
	$note    = __( "Pick Cookieless in Koko's settings and you won't need a cookie banner.", 'mankai-crm' );
	if ( '' !== $other ) {
		/* translators: %s: another analytics plugin, e.g. WP Statistics */
		$note .= ' ' . sprintf( __( "You're using %s: Mankai can't read it yet, and Koko runs fine beside it.", 'mankai-crm' ), $other );
	}
	$cta = mankai_portal_analytics_install_cta( $state );
	return array(
		'hide_url' => (string) mankai_portal_analytics_hide_url(),
		'lead'     => (string) mankai_portal_analytics_install_lead( $state ),
		'benefits' => $missing ? array_values( mankai_portal_analytics_install_benefits() ) : array(),
		'cta'      => array(
			'label' => (string) $cta['label'],
			'url'   => (string) $cta['url'],
		),
		'free'     => $missing ? __( 'Free · about a minute', 'mankai-crm' ) : '',
		'note'     => $note,
	);
}

/**
 * The first line of the install card for each Koko state.
 *
 * @param string $state From mankai_portal_analytics_koko_state().
 * @return string
 */
function mankai_portal_analytics_install_lead( $state ) {
	if ( 'inactive' === $state ) {
		return __( 'Koko Analytics is installed but switched off. Turn it on and your visitor numbers show up right here.', 'mankai-crm' );
	}
	if ( 'outdated' === $state ) {
		/* translators: %s: minimum Koko Analytics version */
		return sprintf( __( 'Koko Analytics needs an update before Mankai can read it (version %s or newer).', 'mankai-crm' ), MANKAI_PORTAL_ANALYTICS_KOKO_MIN_VERSION );
	}
	return __( 'Add the free Koko Analytics plugin and your visitor numbers show up right here. The stats stay on your own site.', 'mankai-crm' );
}

/**
 * What Koko adds, listed on the install card and the Website analytics page.
 *
 * @return array<int,string>
 */
function mankai_portal_analytics_install_benefits() {
	return array(
		__( 'Visitors and page views, day by day', 'mankai-crm' ),
		__( 'Where they come from: Instagram, Google, Pinterest', 'mankai-crm' ),
		__( 'How many booking page visits turn into bookings', 'mankai-crm' ),
	);
}

/**
 * The install card's button for each Koko state.
 *
 * @param string $state From mankai_portal_analytics_koko_state().
 * @return array{label:string,url:string}
 */
function mankai_portal_analytics_install_cta( $state ) {
	if ( 'inactive' === $state ) {
		return array(
			'label' => __( 'Activate Koko Analytics', 'mankai-crm' ),
			'url'   => mankai_portal_analytics_koko_activate_url(),
		);
	}
	if ( 'outdated' === $state ) {
		return array(
			'label' => __( 'Update plugins', 'mankai-crm' ),
			'url'   => admin_url( 'plugins.php?plugin_status=upgrade' ),
		);
	}
	return array(
		'label' => __( 'Install Koko Analytics', 'mankai-crm' ),
		'url'   => mankai_portal_analytics_koko_install_url(),
	);
}
