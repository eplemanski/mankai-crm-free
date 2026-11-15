<?php
/**
 * Client portal session page: the parts mankai_portal_render_session_view() (session-view-page.php) prints, in
 * page order. The cover and page head, the PWA body, the tab rim, then one function per tab (Session info,
 * Your photos, Questionnaire, Documents, Payments) with the pieces each is made of. The parts return HTML for
 * the page string; the few that return a tab's data (labels, progress context, facts, the Payments lede) say so.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The full-width cover: the "Go back" link (not on the PWA surface) and the cover image.
 *
 * @param array<string, mixed> $view The page's values (mankai_portal_svp_view_data()).
 * @return string HTML.
 */
function mankai_portal_svp_render_cover( $view ) {
	$cover_img    = $view['cover_img'];
	$sessions_url = $view['sessions_url'];
	$is_pwa       = $view['is_pwa'];
	$html         = '';

	$html .= '<div class="cp-svp-cover' . ( '' === $cover_img ? ' cp-svp-cover--none' : '' ) . '">';
	if ( '' !== $sessions_url && ! $is_pwa ) {
		$html .= '<a class="cp-svp-back" href="' . esc_url( $sessions_url ) . '" aria-label="' . esc_attr__( 'Back to sessions', 'mankai-crm' ) . '">';
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';
		$html .= '<span class="cp-svp-back-title">' . esc_html__( 'Go back', 'mankai-crm' ) . '</span>';
		$html .= '</a>';
	}
	$html .= $cover_img;
	$html .= '</div>';
	return $html;
}

/**
 * The page head: the type kicker, the title, the when and where line, the "Add to calendar" link, whatever
 * the `mankai_portal_svp_intro_actions` filter adds under them (the client's "Change date" and "Cancel session",
 * Pro) and, off the PWA surface, the days-to-go stamp for a session today or later.
 *
 * @param array<string, mixed> $view The page's values, with mankai_portal_svp_view_intro()'s.
 * @return string HTML.
 */
function mankai_portal_svp_render_intro( $view ) {
	$type_label = $view['type_label'];
	$title      = $view['title'];
	$is_pwa     = $view['is_pwa'];
	$when_line  = $view['when_line'];
	$location   = $view['location'];
	$dur_lbl    = $view['dur_lbl'];
	$show_cal   = $view['show_cal'];
	$ics_url    = $view['ics_url'];
	$date_ts    = $view['date_ts'];
	$today      = $view['today'];
	$face       = $view['face'];
	$html       = '';

	$html .= '<header class="cp-svp-intro">';
	if ( '' !== $type_label ) {
		$html .= '<p class="cp-svp-kicker">' . esc_html( $type_label ) . '</p>';
	}
	$html .= '<div class="cp-svp-intro-row">';
	$html .= '<div class="cp-svp-intro-main">';
	$html .= '<h1 id="cp-svp-title" class="cp-svp-title">' . esc_html( $title ) . '</h1>';

	$meta_bits = $is_pwa
		? array_values( array_filter( array( $when_line, $location ) ) )
		: array_values( array_filter( array( $when_line, $location, $dur_lbl ) ) );
	if ( ! empty( $meta_bits ) ) {
		$html .= '<p class="cp-svp-sub">' . esc_html( implode( ' · ', $meta_bits ) ) . '</p>';
	}
	if ( $show_cal ) {
		$html .= '<p class="cp-svp-cal"><a href="' . esc_url( $ics_url ) . '">' . esc_html__( 'Add to calendar', 'mankai-crm' ) . '</a></p>';
	}
	/**
	 * HTML for actions under the session's date (escaped by the callback). The Overview's session slide
	 * (mankai_portal_home_render_session_card()) applies it too, under its date line, with a smaller view:
	 * session_id, paid, currency and slide => true. The slide has no "Good to know": a callback that adds
	 * to it through mankai_portal_svp_know_blocks shows that in the row on the slide instead.
	 *
	 * @param string               $actions '' by default.
	 * @param array<string, mixed> $view    The page's values (mankai_portal_svp_view_data() and mankai_portal_svp_view_intro()).
	 */
	$html .= (string) apply_filters( 'mankai_portal_svp_intro_actions', '', $view );
	$html .= '</div>';
	if ( ! $is_pwa && $date_ts && $date_ts >= $today ) {
		$day_len = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
		$diff    = (int) floor( ( $date_ts - $today ) / $day_len );
		$iso     = (string) ( $face['iso'] ?? '' );
		$html   .= '<time class="cp-svp-date' . ( 0 === $diff ? ' is-today' : '' ) . '"'
			. ( '' !== $iso ? ' datetime="' . esc_attr( $iso ) . '"' : '' ) . '>';
		if ( 0 === $diff ) {
			$html .= '<strong>' . esc_html__( 'Today', 'mankai-crm' ) . '</strong>';
		} else {
			$html .= '<em>' . esc_html__( 'in', 'mankai-crm' ) . '</em>';
			$html .= '<strong>' . esc_html( (string) $diff ) . '</strong>';
			$html .= '<span>' . esc_html( _n( 'day', 'days', $diff, 'mankai-crm' ) ) . '</span>';
		}
		$html .= '</time>';
	}
	$html .= '</div></header>';
	return $html;
}

/**
 * The PWA surface's body: "Needs you" (pay, questionnaire), the documents and the consult note. The pay row
 * pays the retainer first while one is unpaid.
 *
 * @param array<string, mixed> $view The page's values (mankai_portal_svp_view_data()).
 * @return string HTML.
 */
function mankai_portal_svp_render_pwa_view( $view ) {
	$pay_url          = $view['pay_url'];
	$retainer_due     = $view['retainer_due'];
	$tol              = $view['tol'];
	$retainer_pay_url = $view['retainer_pay_url'];
	$docs             = $view['docs'];
	$session_id       = $view['session_id'];
	$can_pay          = $view['can_pay'];
	$money            = $view['money'];
	$remaining        = $view['remaining'];
	$quest_url        = $view['quest_url'];
	$quest_open       = $view['quest_open'];
	$when_line        = $view['when_line'];
	$total            = $view['total'];
	$html             = '';

	$pwa_pay = $pay_url;
	if ( $retainer_due > $tol && '' !== $retainer_pay_url ) {
		$pwa_pay = $retainer_pay_url;
	}
	$html .= mankai_portal_svp_render_pwa_body(
		$docs,
		array(
			'session_id'    => $session_id,
			'pay_url'       => $can_pay ? $pwa_pay : '',
			'remaining_lbl' => $can_pay ? $money( $remaining ) : '',
			'quest_url'     => $quest_url,
			'quest_open'    => $quest_open,
			'when_line'     => $when_line,
			'consult'       => mankai_portal_svp_is_consult_like( $total, $remaining ),
		)
	);
	return $html;
}

/**
 * The tabs and their labels, in order. The questionnaire tab is there only when the client has answered.
 *
 * @param array<int, array<string, mixed>> $answers Questionnaire answer rows (mankai_portal_svp_answers()).
 * @return array<string, string> Tab key => label.
 */
function mankai_portal_svp_tab_labels( $answers ) {
	$tabs = array(
		'info'   => __( 'Session info', 'mankai-crm' ),
		'photos' => __( 'Your photos', 'mankai-crm' ),
	);
	if ( ! empty( $answers ) ) {
		$tabs['questionnaire'] = __( 'Questionnaire', 'mankai-crm' );
	}
	$tabs['documents'] = __( 'Documents', 'mankai-crm' );
	$tabs['payments']  = __( 'Payments', 'mankai-crm' );
	return $tabs;
}

/**
 * The tab rim: one button per tab, the open one on. "Your photos" gets a tick once a gallery is up and
 * "Payments" the amount due.
 *
 * @param array<string, string> $tabs       Tab key => label (mankai_portal_svp_tab_labels()).
 * @param string                $active_tab The open tab.
 * @param array<string, mixed>  $view       The page's values (mankai_portal_svp_view_data()).
 * @return string HTML.
 */
function mankai_portal_svp_render_rim( $tabs, $active_tab, $view ) {
	$gallery   = $view['gallery'];
	$can_pay   = $view['can_pay'];
	$money     = $view['money'];
	$remaining = $view['remaining'];
	$html      = '';

	$html .= '<div class="cp-svp-rim" role="tablist" aria-label="' . esc_attr__( 'Session sections', 'mankai-crm' ) . '">';
	foreach ( $tabs as $key => $label ) {
		$on    = ( $key === $active_tab );
		$html .= '<button type="button" class="cp-svp-tab' . ( $on ? ' is-on' : '' ) . '" data-cp-svp-tab="' . esc_attr( $key ) . '"';
		$html .= ' id="cp-svp-tab-' . esc_attr( $key ) . '" role="tab" aria-controls="cp-svp-body-' . esc_attr( $key ) . '"';
		$html .= ' aria-selected="' . ( $on ? 'true' : 'false' ) . '">';
		$html .= esc_html( $label );
		if ( 'photos' === $key && ! empty( $gallery['id'] ) ) {
			$html .= ' <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
		}
		if ( 'payments' === $key && $can_pay ) {
			$html .= ' <b>' . esc_html(
				sprintf(
					/* translators: %s: remaining balance */
					__( '%s due', 'mankai-crm' ),
					$money( $remaining )
				)
			) . '</b>';
		}
		$html .= '</button>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * The "Session info" tab: the progress details, the client's to-dos, the "Good to know" notes and the review card.
 *
 * @param array<string, mixed> $view      The page's values (mankai_portal_svp_view_data()).
 * @param callable             $body_open Opens a tab's body: fn( string $key ): string.
 * @return string HTML.
 */
function mankai_portal_svp_render_info_tab( $view, $body_open ) {
	$snap       = $view['snap'];
	$type_data  = $view['type_data'];
	$session_id = $view['session_id'];
	$user_id    = $view['user_id'];
	$html       = '';

	$html .= $body_open( 'info' );

	$progress_ctx = mankai_portal_svp_progress_context( $view );
	$steps        = mankai_portal_svp_steps( $snap, $type_data );

	$html .= mankai_portal_svp_render_details( $steps, $progress_ctx );

	$html .= mankai_portal_svp_render_session_todos( $session_id );

	$html .= mankai_portal_svp_render_know( $type_data, $session_id );

	if ( function_exists( 'mankai_portal_svp_render_testimonial_card' ) ) {
		$html .= mankai_portal_svp_render_testimonial_card( $session_id, $user_id );
	}

	$html .= '</div>';
	return $html;
}

/**
 * What the progress details say beside each step: the when line and relative day, the amounts left and due,
 * the due date and whether it is late or soon, and the pay, gallery, contract and questionnaire links.
 *
 * @param array<string, mixed> $view The page's values (mankai_portal_svp_view_data()).
 * @return array<string, mixed>
 */
function mankai_portal_svp_progress_context( $view ) {
	$docs             = $view['docs'];
	$when_line        = $view['when_line'];
	$rel_lbl          = $view['rel_lbl'];
	$can_pay          = $view['can_pay'];
	$money            = $view['money'];
	$remaining        = $view['remaining'];
	$retainer_due     = $view['retainer_due'];
	$tol              = $view['tol'];
	$retainer         = $view['retainer'];
	$due_lbl          = $view['due_lbl'];
	$due_late         = $view['due_late'];
	$due_soon         = $view['due_soon'];
	$pay_url          = $view['pay_url'];
	$retainer_pay_url = $view['retainer_pay_url'];
	$gallery          = $view['gallery'];
	$quest_url        = $view['quest_url'];

	$contract_url = '';
	foreach ( $docs as $doc ) {
		if ( ! empty( $doc['strong'] ) && ! empty( $doc['url'] ) ) {
			$contract_url = (string) $doc['url'];
			break;
		}
	}
	$progress_ctx = array(
		'when_line'        => $when_line,
		'relative'         => $rel_lbl,
		'remaining_lbl'    => $can_pay ? $money( $remaining ) : '',
		'retainer_lbl'     => $retainer_due > $tol ? $money( $retainer_due ) : ( $retainer > $tol ? $money( $retainer ) : '' ),
		'due_date_lbl'     => $due_lbl,
		'due_overdue'      => $due_late,
		'due_soon'         => $due_soon,
		'pay_url'          => $pay_url,
		'retainer_pay_url' => $retainer_pay_url,
		'gallery_url'      => (string) ( $gallery['url'] ?? '' ),
		'contract_url'     => $contract_url,
		'quest_url'        => $quest_url,
	);
	return $progress_ctx;
}

/**
 * "Good to know": the type's what to expect, how to prepare and cancellation policy, each a fold (the first
 * one open); nothing when all three are empty. The `mankai_portal_svp_know_blocks` filter can add to them (the
 * client's online change deadline, Pro).
 *
 * @param array<string, mixed> $type_data  The session's type row.
 * @param int                  $session_id Session post ID.
 * @return string HTML.
 */
function mankai_portal_svp_render_know( $type_data, $session_id = 0 ) {
	$html = '';

	$prose = array(
		'expect'  => array( __( 'What to expect', 'mankai-crm' ), (string) ( $type_data['what_to_expect'] ?? '' ) ),
		'prepare' => array( __( 'How to prepare', 'mankai-crm' ), (string) ( $type_data['preparation_notes'] ?? '' ) ),
		'cancel'  => array( __( 'Cancellation policy', 'mankai-crm' ), (string) ( $type_data['cancellation_policy'] ?? '' ) ),
	);
	/**
	 * The "Good to know" folds, in order: key => array( title, plain text ).
	 *
	 * @param array<string, array{0:string,1:string}> $prose      expect, prepare and cancel.
	 * @param int                                     $session_id Session post ID.
	 * @param array<string, mixed>                    $type_data  The session's type row.
	 */
	$prose = (array) apply_filters( 'mankai_portal_svp_know_blocks', $prose, absint( $session_id ), $type_data );
	$know  = '';
	$first = true;
	foreach ( $prose as $block ) {
		if ( ! is_array( $block ) || ! isset( $block[0], $block[1] ) ) {
			continue;
		}
		$copy = sanitize_textarea_field( (string) $block[1] );
		if ( '' === trim( $copy ) ) {
			continue;
		}
		$know .= '<details class="cp-svp-fold"' . ( $first ? ' open' : '' ) . '>';
		$know .= '<summary>' . mankai_portal_svp_prop_icon( 'chev' ) . esc_html( (string) $block[0] ) . '</summary>';
		$know .= '<div class="cp-svp-prose">' . nl2br( esc_html( $copy ) ) . '</div>';
		$know .= '</details>';
		$first = false;
	}
	if ( '' !== $know ) {
		$html .= '<section class="cp-svp-know">';
		$html .= '<p class="cp-svp-label">' . esc_html__( 'Good to know', 'mankai-crm' ) . '</p>';
		$html .= $know;
		$html .= '</section>';
	}
	return $html;
}

/**
 * The "Your photos" tab: the gallery (heading, photo strip, facts) or a not-ready note, then what the session
 * delivers and the add-ons on offer.
 *
 * @param array<string, mixed> $view      The page's values (mankai_portal_svp_view_data()).
 * @param callable             $body_open Opens a tab's body: fn( string $key ): string.
 * @return string HTML.
 */
function mankai_portal_svp_render_photos_tab( $view, $body_open ) {
	$gallery   = $view['gallery'];
	$type_data = $view['type_data'];
	$money     = $view['money'];
	$html      = '';

	$html         .= $body_open( 'photos' );
	$gallery_facts = array();
	if ( ! empty( $gallery['id'] ) ) {
		$delivered = ( 'delivered' === ( $gallery['status'] ?? '' ) );
		$gal_url   = (string) ( $gallery['url'] ?? '' );
		$html     .= mankai_portal_svp_render_gallery_head( $gallery, $gal_url );
		$html     .= mankai_portal_svp_render_gallery_slider( $gallery, $gal_url );

		$gallery_facts = mankai_portal_svp_gallery_facts( $gallery, $delivered );
	} else {
		$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Your photos are not ready yet', 'mankai-crm' ) . '</h2>';
		$html .= '<p class="cp-svp-lede">' . esc_html__( 'Your gallery will appear here once we have uploaded it. We will email you when it is ready.', 'mankai-crm' ) . '</p>';
	}

	$html .= mankai_portal_svp_render_what_you_get( $type_data, $gallery_facts );
	$html .= mankai_portal_svp_render_addon_offer( $type_data, $money );
	$html .= '</div>';
	return $html;
}

/**
 * The gallery's heading and lede for its stage (the same stages as the home screen and the gallery page),
 * and the "Open gallery" button.
 *
 * @param array<string, mixed> $gallery Gallery facts (mankai_portal_svp_gallery()).
 * @param string               $gal_url The gallery's client link.
 * @return string HTML.
 */
function mankai_portal_svp_render_gallery_head( $gallery, $gal_url ) {
	$html = '';

	$html .= '<div class="cp-svp-photos-head">';
	$html .= '<div>';
	// The same stage as the home screen and the gallery page (galleries/client-stage.php).
	$headings                   = array(
		'ready'   => array( __( 'Your gallery', 'mankai-crm' ), __( 'Your finished photos are ready to browse and download.', 'mankai-crm' ) ),
		'viewing' => array( __( 'Your gallery', 'mankai-crm' ), __( 'Your photos are ready to browse.', 'mankai-crm' ) ),
		'editing' => array( __( 'We’re editing your photos', 'mankai-crm' ), __( 'Your selections are in. We’ll email you when your finished gallery is ready.', 'mankai-crm' ) ),
		'closed'  => array( __( 'Your gallery', 'mankai-crm' ), __( 'This gallery has closed. Your photos are safe, and your photographer can open it again.', 'mankai-crm' ) ),
	);
	list( $gal_heading, $lede ) = $headings[ (string) ( $gallery['stage'] ?? '' ) ] ?? array( __( 'Your proofing gallery', 'mankai-crm' ), __( 'Browse your proofs, favourite the ones you love, and send us your selections.', 'mankai-crm' ) );
	$html                      .= '<h2 class="cp-svp-h">' . esc_html( $gal_heading ) . '</h2>';
	$html                      .= '<p class="cp-svp-lede">' . esc_html( $lede ) . '</p>';
	$html                      .= '</div>';
	if ( '' !== $gal_url ) {
		$html .= '<a class="cp-svp-btn cp-svp-btn--primary cp-svp-btn--sm" href="' . esc_url( $gal_url ) . '">';
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>';
		$html .= esc_html__( 'Open gallery', 'mankai-crm' );
		$html .= '</a>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * The photo strip: the gallery's previews, each linking to the gallery, with its photo protection; previous
 * and next buttons when there are more than three.
 *
 * @param array<string, mixed> $gallery Gallery facts (mankai_portal_svp_gallery()).
 * @param string               $gal_url The gallery's client link.
 * @return string HTML; empty without previews.
 */
function mankai_portal_svp_render_gallery_slider( $gallery, $gal_url ) {
	$html = '';

	$previews = array_values( array_filter( (array) ( $gallery['previews'] ?? array() ) ) );
	if ( ! empty( $previews ) ) {
		$count = count( $previews );
		$many  = $count > 3;
		$mod   = $many ? '' : ( 1 === $count ? ' is-one' : ' is-short' );
		$html .= '<div class="cp-svp-slider' . $mod . '" data-cp-svp-slider>';
		$html .= '<div class="cp-svp-slider-track" tabindex="0"' . ( empty( $gallery['protect'] ) ? '' : ' data-cp-protect="' . esc_attr( (string) $gallery['protect'] ) . '"' ) . '>';
		foreach ( $previews as $preview ) {
			if ( '' !== $gal_url ) {
				$html .= '<a href="' . esc_url( $gal_url ) . '">';
			}
			$html .= '<img src="' . esc_url( (string) $preview ) . '" alt="" loading="lazy" decoding="async"' . ( 'on' === ( $gallery['protect'] ?? '' ) ? ' draggable="false"' : '' ) . ' />';
			if ( '' !== $gal_url ) {
				$html .= '</a>';
			}
		}
		$html .= '</div>';
		if ( $many ) {
			$html .= '<div class="cp-svp-slider-navs">';
			$html .= '<button type="button" class="cp-svp-slider-nav" data-cp-svp-slide="prev" aria-label="' . esc_attr__( 'Previous photos', 'mankai-crm' ) . '">';
			$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';
			$html .= '</button>';
			$html .= '<button type="button" class="cp-svp-slider-nav" data-cp-svp-slide="next" aria-label="' . esc_attr__( 'Next photos', 'mankai-crm' ) . '">';
			$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>';
			$html .= '</button>';
			$html .= '</div>';
		}
		$html .= '</div>';
	}
	return $html;
}

/**
 * The gallery's facts for "What you get": photos to browse, selections chosen, whether the selections were
 * sent, and until when the gallery is open (keyed `access`).
 *
 * @param array<string, mixed> $gallery   Gallery facts (mankai_portal_svp_gallery()).
 * @param bool                 $delivered Whether the gallery is delivered.
 * @return array<int|string, array<int, string>> Label and value rows.
 */
function mankai_portal_svp_gallery_facts( $gallery, $delivered ) {
	$gallery_facts = array();
	if ( ! empty( $gallery['count'] ) ) {
		$gallery_facts[] = array( __( 'Photos to browse', 'mankai-crm' ), number_format_i18n( (int) $gallery['count'] ) );
	}
	if ( ! empty( $gallery['included'] ) ) {
		$gallery_facts[] = array(
			__( 'Selections chosen', 'mankai-crm' ),
			sprintf(
				/* translators: 1: images chosen, 2: images included */
				__( '%1$s of %2$s', 'mankai-crm' ),
				number_format_i18n( (int) $gallery['selected'] ),
				number_format_i18n( (int) $gallery['included'] )
			),
		);
	}
	if ( ! empty( $gallery['submitted'] ) ) {
		$gallery_facts[] = array(
			__( 'Selections', 'mankai-crm' ),
			$delivered ? __( 'Submitted, thank you', 'mankai-crm' ) : __( 'Submitted - being edited', 'mankai-crm' ),
		);
	}
	if ( ! empty( $gallery['expiry'] ) ) {
		// Keyed: the gallery's own date replaces the type's promise (mankai_portal_svp_render_what_you_get()).
		$gallery_facts['access'] = array( __( 'Gallery access', 'mankai-crm' ), (string) $gallery['expiry'] );
	}
	return $gallery_facts;
}

/**
 * "What you get": the type's deliverables note, then the gallery's and the delivery facts; nothing when there
 * are none.
 *
 * @param array<string, mixed>                  $type_data     The session's type row.
 * @param array<int|string, array<int, string>> $gallery_facts The gallery's facts (mankai_portal_svp_gallery_facts()).
 * @return string HTML.
 */
function mankai_portal_svp_render_what_you_get( $type_data, $gallery_facts ) {
	$html = '';

	$included       = sanitize_textarea_field( (string) ( $type_data['deliverables_included'] ?? '' ) );
	$delivery_facts = mankai_portal_svp_delivery_facts( $type_data, isset( $gallery_facts['access'] ) );

	$delivery_facts = array_merge( $gallery_facts, $delivery_facts );

	if ( '' !== trim( $included ) || ! empty( $delivery_facts ) ) {
		$html .= '<div class="cp-svp-band">';
		$html .= '<h2 class="cp-svp-h">' . esc_html__( 'What you get', 'mankai-crm' ) . '</h2>';
		if ( '' !== trim( $included ) ) {
			$html .= '<p class="cp-svp-prose">' . nl2br( esc_html( $included ) ) . '</p>';
		}
		$html .= mankai_portal_svp_render_facts( $delivery_facts );
		$html .= '</div>';
	}
	return $html;
}

/**
 * The type's delivery promises: how many edited images (or unlimited), the delivery timeframe and how long
 * the gallery stays open.
 *
 * @param array<string, mixed> $type_data      The session's type row.
 * @param bool                 $gallery_closes Whether the session's gallery has its own closing date, which
 *                                             the page shows instead of "N days from the delivery date".
 * @return array<int, array<int, string>> Label and value rows.
 */
function mankai_portal_svp_delivery_facts( $type_data, $gallery_closes = false ) {
	$max_images  = (int) ( $type_data['max_gallery_images'] ?? 0 );
	$turnaround  = (int) ( $type_data['turnaround_days'] ?? 0 );
	$access_days = (int) ( $type_data['gallery_access_days'] ?? 0 );

	$delivery_facts = array();
	if ( $max_images > 0 ) {
		$delivery_facts[] = array(
			__( 'Edited images', 'mankai-crm' ),
			sprintf(
				/* translators: %d: number of images */
				_n( '%d high-resolution digital image', '%d high-resolution digital images', $max_images, 'mankai-crm' ),
				$max_images
			),
		);
	} elseif ( isset( $type_data['max_gallery_images'] ) ) {
		$delivery_facts[] = array( __( 'Edited images', 'mankai-crm' ), __( 'Unlimited high-resolution digital images', 'mankai-crm' ) );
	}
	if ( $turnaround > 0 ) {
		$delivery_facts[] = array(
			__( 'Delivery timeframe', 'mankai-crm' ),
			sprintf(
				/* translators: %d: number of business days */
				_n( '%d business day after your session', '%d business days after your session', $turnaround, 'mankai-crm' ),
				$turnaround
			),
		);
	}
	if ( $access_days > 0 && ! $gallery_closes ) {
		$delivery_facts[] = array(
			__( 'Gallery access', 'mankai-crm' ),
			sprintf(
				/* translators: %d: number of days */
				_n( '%d day from the delivery date', '%d days from the delivery date', $access_days, 'mankai-crm' ),
				$access_days
			),
		);
	}
	return $delivery_facts;
}

/**
 * "Available if you want them": the type's priced add-ons (the Pro module's rows, none while add-ons are not
 * offered), or its plain add-ons note.
 *
 * @param array<string, mixed> $type_data The session's type row.
 * @param callable             $money     Formats an amount in the session's currency.
 * @return string HTML.
 */
function mankai_portal_svp_render_addon_offer( $type_data, $money ) {
	$html = '';

	// Do not advertise a priced catalog to clients that they cannot buy while
	// add-ons are not offered. Add-ons already on the booking still show below.
	$addons_offerable = ! ( function_exists( 'mankai_session_addons_offered' ) && ! mankai_session_addons_offered() );
	$offered          = $addons_offerable ? apply_filters( 'mankai_portal_svp_addon_offer_rows', array(), $type_data, $money ) : array();
	if ( ! empty( $offered ) ) {
		$html .= '<div class="cp-svp-band">';
		$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Available if you want them', 'mankai-crm' ) . '</h2>';
		$html .= mankai_portal_svp_render_facts( $offered );
		$html .= '</div>';
	} else {
		$addons_text = sanitize_textarea_field( (string) ( $type_data['add_ons'] ?? '' ) );
		if ( '' !== trim( $addons_text ) ) {
			$html .= '<div class="cp-svp-band">';
			$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Available if you want them', 'mankai-crm' ) . '</h2>';
			$html .= '<p class="cp-svp-prose">' . nl2br( esc_html( $addons_text ) ) . '</p>';
			$html .= '</div>';
		}
	}
	return $html;
}

/**
 * The "Questionnaire" tab: the answers the client sent.
 *
 * @param array<int, array<string, mixed>> $answers   Answer rows (mankai_portal_svp_answers()).
 * @param callable                         $body_open Opens a tab's body: fn( string $key ): string.
 * @return string HTML.
 */
function mankai_portal_svp_render_questionnaire_tab( $answers, $body_open ) {
	$html = '';

	$html .= $body_open( 'questionnaire' );
	$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Questionnaire', 'mankai-crm' ) . '</h2>';
	$html .= '<p class="cp-svp-lede">' . esc_html__( 'The answers you sent us.', 'mankai-crm' ) . '</p>';
	$html .= '<dl class="cp-svp-qa">';
	foreach ( $answers as $answer ) {
		$html .= '<dt>' . esc_html( (string) $answer['label'] ) . '</dt>';
		if ( ! empty( $answer['html'] ) ) {
			$html .= '<dd>' . $answer['html'] . '</dd>';
		} else {
			$html .= '<dd>' . esc_html( (string) $answer['value'] ) . '</dd>';
		}
	}
	$html .= '</dl></div>';
	return $html;
}

/**
 * The "Documents" tab: every document to read or sign, or an empty note.
 *
 * @param array<int, array<string, mixed>> $docs      Document rows (mankai_portal_svp_documents()).
 * @param callable                         $body_open Opens a tab's body: fn( string $key ): string.
 * @return string HTML.
 */
function mankai_portal_svp_render_documents_tab( $docs, $body_open ) {
	$html = '';

	$html .= $body_open( 'documents' );
	$html .= '<h2 class="cp-svp-h">' . esc_html__( 'Documents', 'mankai-crm' ) . '</h2>';
	if ( empty( $docs ) ) {
		$html .= '<p class="cp-svp-lede">' . esc_html__( 'Nothing to read or sign yet.', 'mankai-crm' ) . '</p>';
		$html .= '<div class="cp-svp-blank">';
		$html .= '<p>' . esc_html__( 'No documents yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Contracts and agreements we send you will show up here.', 'mankai-crm' ) . '</p>';
		$html .= '</div>';
	} else {
		$html .= '<p class="cp-svp-lede">' . esc_html__( 'Anything we have sent you to read or sign.', 'mankai-crm' ) . '</p>';
		$html .= '<ul class="cp-svp-docs">';
		foreach ( $docs as $doc ) {
			$state = sanitize_key( (string) ( $doc['state'] ?? '' ) );
			$html .= '<li>';
			$html .= '<span class="cp-svp-mark' . ( '' !== $state ? ' cp-svp-mark--' . esc_attr( $state ) : '' ) . '" aria-hidden="true">' . mankai_portal_svp_doc_icon( $state ) . '</span>';
			$html .= '<span><strong>' . esc_html( (string) $doc['title'] ) . '</strong>';
			if ( ! empty( $doc['meta'] ) ) {
				$html .= '<em>' . esc_html( (string) $doc['meta'] ) . '</em>';
			}
			$html .= '</span>';
			if ( ! empty( $doc['url'] ) ) {
				$html .= '<a class="cp-svp-btn cp-svp-btn--sm' . ( ! empty( $doc['strong'] ) ? ' cp-svp-btn--primary' : '' ) . '" href="' . esc_url( (string) $doc['url'] ) . '"';
				$html .= empty( $doc['blank'] ) ? '' : ' target="_blank" rel="noopener noreferrer"';
				$html .= '>' . esc_html( (string) $doc['cta'] ) . '</a>';
			}
			$html .= '</li>';
		}
		$html .= '</ul>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * The "Payments" tab: what is left and when it is due, the bill, the add-ons on the booking, the due note and
 * the pay button.
 *
 * @param array<string, mixed> $view      The page's values (mankai_portal_svp_view_data()).
 * @param callable             $body_open Opens a tab's body: fn( string $key ): string.
 * @return string HTML.
 */
function mankai_portal_svp_render_payments_tab( $view, $body_open ) {
	$can_pay    = $view['can_pay'];
	$due_lbl    = $view['due_lbl'];
	$due_late   = $view['due_late'];
	$due_soon   = $view['due_soon'];
	$money      = $view['money'];
	$remaining  = $view['remaining'];
	$session_id = $view['session_id'];
	$total      = $view['total'];
	$retainer   = $view['retainer'];
	$paid       = $view['paid'];
	$type_data  = $view['type_data'];
	$html       = '';

	$html    .= $body_open( 'payments' );
	$html    .= '<h2 class="cp-svp-h">' . esc_html__( 'Payments', 'mankai-crm' ) . '</h2>';
	$pay_lede = mankai_portal_svp_payments_lede( $can_pay, $due_lbl, $due_late, $due_soon, $money, $remaining );
	$html    .= '<p class="cp-svp-lede">' . esc_html( $pay_lede ) . '</p>';

	$html .= mankai_portal_svp_bill_html( $session_id, $total, $retainer, $paid, $remaining, $money, $can_pay );
	if ( function_exists( 'mankai_portal_session_booking_addon_portal_facts' ) ) {
		$booked_addons = mankai_portal_session_booking_addon_portal_facts( $session_id, $type_data, $money );
		if ( ! empty( $booked_addons ) ) {
			$html .= '<div class="cp-svp-band cp-svp-band--addons">';
			$html .= '<h3 class="cp-svp-h cp-svp-h--sub">' . esc_html__( 'Add-ons on this booking', 'mankai-crm' ) . '</h3>';
			$html .= mankai_portal_svp_render_facts( $booked_addons );
			$html .= '</div>';
		}
	}
	$html .= mankai_portal_svp_render_due_note( $can_pay, $due_lbl, $due_late, $due_soon );

	$html .= mankai_portal_svp_render_pay_button( $view );
	$html .= '</div>';
	return $html;
}

/**
 * The Payments tab's lede: paid in full, or what is left and when it was or is due.
 *
 * @param bool     $can_pay   Whether anything is payable.
 * @param string   $due_lbl   Due date label, or empty.
 * @param bool     $due_late  Whether the due date has passed.
 * @param bool     $due_soon  Whether payment is due soon.
 * @param callable $money     Formats an amount in the session's currency.
 * @param float    $remaining Remaining balance.
 * @return string Plain text.
 */
function mankai_portal_svp_payments_lede( $can_pay, $due_lbl, $due_late, $due_soon, $money, $remaining ) {
	$pay_lede = __( 'This session is paid in full. Nothing else is owed.', 'mankai-crm' );
	if ( $can_pay ) {
		$pay_lede = __( 'What this session costs and what is still left.', 'mankai-crm' );
		if ( '' !== $due_lbl ) {
			if ( $due_late ) {
				$pay_lede = sprintf(
					/* translators: 1: remaining balance, 2: due date */
					__( 'There is still %1$s left. It was due %2$s.', 'mankai-crm' ),
					$money( $remaining ),
					$due_lbl
				);
			} elseif ( $due_soon ) {
				$pay_lede = sprintf(
					/* translators: 1: remaining balance, 2: due date */
					__( 'Payment is required soon. There is still %1$s left. It is due %2$s.', 'mankai-crm' ),
					$money( $remaining ),
					$due_lbl
				);
			} else {
				$pay_lede = sprintf(
					/* translators: 1: remaining balance, 2: due date */
					__( 'There is still %1$s left. It is due %2$s.', 'mankai-crm' ),
					$money( $remaining ),
					$due_lbl
				);
			}
		}
	}
	return $pay_lede;
}

/**
 * The note under the bill with the due date ("Was due", "Payment required soon" or "Due"); nothing when
 * nothing is payable or there is no date.
 *
 * @param bool   $can_pay  Whether anything is payable.
 * @param string $due_lbl  Due date label, or empty.
 * @param bool   $due_late Whether the due date has passed.
 * @param bool   $due_soon Whether payment is due soon.
 * @return string HTML.
 */
function mankai_portal_svp_render_due_note( $can_pay, $due_lbl, $due_late, $due_soon ) {
	$html = '';

	if ( $can_pay && '' !== $due_lbl ) {
		$html .= '<p class="cp-svp-bill-note">' . esc_html(
			$due_late
				? sprintf(
					/* translators: %s: due date */
					__( 'Was due %s.', 'mankai-crm' ),
					$due_lbl
				)
				: ( $due_soon
					? sprintf(
						/* translators: %s: due date */
						__( 'Payment required soon. Due %s.', 'mankai-crm' ),
						$due_lbl
					)
					: sprintf(
						/* translators: %s: due date */
						__( 'Due %s.', 'mankai-crm' ),
						$due_lbl
					) )
		) . '</p>';
	}
	return $html;
}

/**
 * The pay button: the unpaid retainer first (on its own pay link when there is one), otherwise the remaining
 * balance; nothing when nothing is payable.
 *
 * @param array<string, mixed> $view The page's values (mankai_portal_svp_view_data()).
 * @return string HTML.
 */
function mankai_portal_svp_render_pay_button( $view ) {
	$can_pay          = $view['can_pay'];
	$pay_url          = $view['pay_url'];
	$retainer_due     = $view['retainer_due'];
	$tol              = $view['tol'];
	$retainer_pay_url = $view['retainer_pay_url'];
	$remaining        = $view['remaining'];
	$money            = $view['money'];
	$html             = '';

	if ( $can_pay && '' !== $pay_url ) {
		$pay_href = ( $retainer_due > $tol && '' !== $retainer_pay_url ) ? $retainer_pay_url : $pay_url;
		$pay_amt  = $retainer_due > $tol ? $retainer_due : $remaining;
		$html    .= '<a class="cp-svp-btn cp-svp-btn--primary" href="' . esc_url( $pay_href ) . '">';
		$html    .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>';
		$html    .= esc_html(
			sprintf(
				/* translators: %s: amount to pay */
				__( 'Pay %s', 'mankai-crm' ),
				$money( $pay_amt )
			)
		);
		$html .= '</a>';
	}
	return $html;
}
