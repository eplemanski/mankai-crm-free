<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The client's attention items: the rows each session, its gallery and open quotes add.

/**
 * Returns the SVG icons attention rows can show.
 *
 * @return array<string, string> Icon markup keyed pay, contract, quest and gallery.
 */
function mankai_portal_attention_icons() {
	return array(
		'pay'      => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
		'contract' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
		'quest'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
		'gallery'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
	);
}

/**
 * Returns the attention rows for one session's open obligations (pay, sign, questionnaire, quote, gallery).
 *
 * @param int                  $sid     Session post ID.
 * @param string               $s_title Session title, the row's default entity.
 * @param string               $s_when  Session date label, the row's default when.
 * @param array<string,string> $icons   Icons from mankai_portal_attention_icons().
 * @param array<string, bool>  $seen_fp Fingerprints already listed.
 * @return array{items:array,seen_fp:array<string,bool>} The rows and the fingerprints now listed.
 */
function mankai_portal_attention_obligation_items( $sid, $s_title, $s_when, $icons, $seen_fp ) {
	$items = array();
	foreach ( mankai_portal_obligation_client_list( $sid ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$kind  = sanitize_key( (string) ( $row['display_kind'] ?? ( $row['kind'] ?? '' ) ) );
		$icon  = $icons['quest'];
		$color = '#525252';
		if ( 0 === strpos( $kind, 'pay' ) ) {
			$icon  = $icons['pay'];
			$color = '#dc2626';
		} elseif ( 'sign' === $kind ) {
			$icon  = $icons['contract'];
			$color = '#d97706';
		} elseif ( 'questionnaire' === $kind ) {
			$icon  = $icons['quest'];
			$color = '#7c3aed';
		} elseif ( 'quote' === $kind ) {
			$icon  = $icons['contract'];
			$color = '#2563eb';
		} elseif ( 'gallery' === $kind ) {
			$icon  = $icons['gallery'];
			$color = '#059669';
		}
		$fp = (string) ( $row['fingerprint'] ?? '' );
		if ( '' !== $fp ) {
			$seen_fp[ $fp ] = true;
		}
		$items[] = array(
			'icon'        => $icon,
			'label'       => (string) ( $row['title'] ?? '' ),
			'desc'        => (string) ( $row['sub'] ?? '' ),
			'url'         => (string) ( $row['url'] ?? '' ),
			'color'       => $color,
			'priority'    => (int) ( $row['priority'] ?? 50 ),
			'kind'        => $kind,
			'entity'      => (string) ( $row['entity'] ?? $s_title ),
			'when'        => (string) ( $row['when'] ?? $s_when ),
			'amount'      => (string) ( $row['amount'] ?? '' ),
			'session_id'  => $sid,
			'fingerprint' => $fp,
		);
	}
	return array(
		'items'   => $items,
		'seen_fp' => $seen_fp,
	);
}

/**
 * Adds one session to the attention scan: its obligation rows, and whether its gallery is ready to view.
 *
 * @param int                  $sid   Session post ID.
 * @param array<string,string> $icons Icons from mankai_portal_attention_icons().
 * @param array                $scan  Scan state: items, seen_fp, delivered_count and first_gallery_url.
 * @return array The scan state after this session.
 */
function mankai_portal_attention_scan_session( $sid, $icons, $scan ) {
	$status = (string) get_post_meta( $sid, 'mankai_session_status', true );
	if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
		return $scan;
	}
	$snap       = function_exists( 'mankai_portal_get_session_snapshot' ) ? mankai_portal_get_session_snapshot( $sid ) : array();
	$s_date_raw = sanitize_text_field( (string) ( $snap['session_date'] ?? get_post_meta( $sid, 'mankai_session_date', true ) ) );
	$s_title    = (string) get_the_title( $sid );
	$s_when     = $s_date_raw ? mankai_portal_client_date_wall( 'short', strtotime( $s_date_raw ) ) : '';

	if ( function_exists( 'mankai_portal_obligation_client_list' ) ) {
		$found           = mankai_portal_attention_obligation_items( $sid, $s_title, $s_when, $icons, $scan['seen_fp'] );
		$scan['items']   = array_merge( $scan['items'], $found['items'] );
		$scan['seen_fp'] = $found['seen_fp'];
	}

	$gal_id = (int) get_post_meta( $sid, 'mankai_gallery_id', true );
	if ( $gal_id && empty( $scan['seen_fp'][ 'gallery:' . $gal_id ] ) ) {
		// Ready to view or download. Proofing has its own "Select photos" row; while editing there's nothing to do.
		if ( in_array( mankai_portal_gallery_client_stage( mankai_portal_get_gallery( $gal_id ) )['key'], array( 'ready', 'viewing' ), true ) ) {
			++$scan['delivered_count'];
			if ( '' === $scan['first_gallery_url'] && function_exists( 'mankai_portal_get_view_gallery_url' ) ) {
				$scan['first_gallery_url'] = (string) mankai_portal_get_view_gallery_url( $gal_id );
			}
		}
	}
	return $scan;
}

/**
 * Returns the attention row that points a client at their delivered galleries.
 *
 * @param int    $delivered_count   Number of galleries ready to view.
 * @param string $first_gallery_url View URL of the first ready gallery.
 * @param string $galleries_url     URL of the Overview, where the galleries are.
 * @param string $gallery_icon      Gallery icon markup.
 * @return array The attention row.
 */
function mankai_portal_attention_gallery_item( $delivered_count, $first_gallery_url, $galleries_url, $gallery_icon ) {
	$gallery_item_url = ( 1 === $delivered_count && '' !== $first_gallery_url ) ? $first_gallery_url : $galleries_url;
	return array(
		'icon'     => $gallery_icon,
		'label'    => ( 1 === $delivered_count ) ? __( 'View your gallery', 'mankai-crm' ) : __( 'Your galleries are ready', 'mankai-crm' ),
		'desc'     => sprintf(
			/* translators: %d: number of galleries */
			_n(
				'You have %d delivered gallery ready to view.',
				'You have %d delivered galleries ready to view.',
				$delivered_count,
				'mankai-crm'
			),
			$delivered_count
		),
		'url'      => $gallery_item_url,
		'color'    => '#059669',
		'priority' => 55,
		'kind'     => 'gallery',
		'count'    => $delivered_count,
	);
}

/**
 * Returns the attention rows for a client's open quotes, leaving out the ones already listed.
 *
 * @param int                 $user_id       Client user ID.
 * @param string              $contract_icon Contract icon markup.
 * @param array<string, bool> $seen_fp       Fingerprints already listed.
 * @return array The attention rows.
 */
function mankai_portal_attention_quote_items( $user_id, $contract_icon, $seen_fp ) {
	$items = array();
	foreach ( mankai_portal_obligation_open_quotes_for_user( $user_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$fp = (string) ( $row['fingerprint'] ?? '' );
		if ( '' !== $fp && isset( $seen_fp[ $fp ] ) ) {
			continue;
		}
		if ( '' !== $fp ) {
			$seen_fp[ $fp ] = true;
		}
		$items[] = array(
			'icon'        => $contract_icon,
			'label'       => (string) ( $row['title'] ?? __( 'Review quote', 'mankai-crm' ) ),
			'desc'        => (string) ( $row['sub'] ?? __( 'A quote is waiting for your review.', 'mankai-crm' ) ),
			'url'         => (string) ( $row['url'] ?? '' ),
			'color'       => '#2563eb',
			'priority'    => (int) ( $row['priority'] ?? 25 ),
			'kind'        => 'quote',
			'entity'      => (string) ( $row['entity'] ?? '' ),
			'fingerprint' => $fp,
		);
	}
	return $items;
}
