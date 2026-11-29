<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The This-session rows on the client's Overview slide: pay, sign, questionnaire, gallery, prints and the rest.

/**
 * The client's attention items ('attention') or documents waiting for a signature ('unsigned'), read once while the
 * session cards are written.
 *
 * Each session card looked through all of the client's sessions again: nine full scans, each working out every
 * session's balance and invoice lines, for five sessions on one Account page. A list is read again when any post or
 * its details changed since.
 *
 * @param string $what    'attention' or 'unsigned'.
 * @param int    $user_id Client user ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_home_hub_client_list( $what, $user_id ) {
	static $lists = array();
	$user_id = absint( $user_id );
	$key     = $what . '|' . $user_id . '|' . ( function_exists( 'wp_cache_get_last_changed' ) ? wp_cache_get_last_changed( 'posts' ) : '' );
	if ( ! array_key_exists( $key, $lists ) ) {
		if ( count( $lists ) > 20 ) {
			$lists = array();
		}
		if ( 'unsigned' === $what ) {
			$lists[ $key ] = mankai_portal_home_collect_unsigned_docs( $user_id, true );
		} else {
			$lists[ $key ] = function_exists( 'mankai_portal_build_attention_items' ) ? mankai_portal_build_attention_items( $user_id ) : array();
		}
	}
	return $lists[ $key ];
}

/**
 * Renders the pay row of the This-session list: phase billing, paid in full, balance due, or deposit received.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @param string               $title      Session title.
 * @param callable             $mark       Marks a URL as listed, returns false when it already was.
 * @return string
 */
function mankai_portal_home_hub_pay_rows( $session_id, $ctx, $title, $mark ) {
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$currency  = (string) ( $ctx['currency'] ?? 'USD' );
	$remaining = (float) ( $ctx['remaining'] ?? 0 );
	$retainer  = (float) ( $ctx['retainer'] ?? 0 );
	$paid      = (float) ( $ctx['paid'] ?? 0 );
	$total     = (float) ( $ctx['total'] ?? 0 );
	$pay_url   = (string) ( $ctx['pay_url'] ?? '' );
	$pay_kind  = sanitize_key( (string) ( $ctx['pay_kind'] ?? '' ) );
	$html      = '';

	$invoice_url = $pay_url;
	if ( '' === $invoice_url ) {
		$invoice_url = function_exists( 'mankai_portal_home_invoice_view_url' )
			? mankai_portal_home_invoice_view_url( $session_id )
			: '';
	}
	$view_inv = $invoice_url ? __( 'View invoice', 'mankai-crm' ) : '';

	$uses_phases = function_exists( 'mankai_portal_project_entity_uses_milestone_billing' )
		&& mankai_portal_project_entity_uses_milestone_billing( $session_id );
	if ( $uses_phases ) {
		$phase_rows = mankai_portal_home_session_phase_invoice_rows( $session_id, $currency );
		$html      .= mankai_portal_home_render_hub_phase_pay_block( $ctx, $phase_rows );
		foreach ( $phase_rows as $phase_row ) {
			$mark( (string) ( $phase_row['url'] ?? '' ) );
		}
	} elseif ( ! empty( $ctx['fully_paid'] ) && ( $total > $tol || $paid > 0 ) ) {
		$html .= mankai_portal_home_render_hub_row(
			'check',
			'ok',
			__( 'Paid in full', 'mankai-crm' ),
			$title,
			$view_inv,
			$invoice_url
		);
		$mark( $invoice_url );
	} elseif ( $remaining > $tol && '' !== $pay_url ) {
		$pay_urgency = function_exists( 'mankai_portal_session_balance_urgency' )
			? mankai_portal_session_balance_urgency( $session_id )
			: 'due_now';
		if ( in_array( $pay_urgency, array( 'due_now', 'due_soon', 'overdue' ), true ) ) {
			$due   = $remaining > $tol ? $remaining : ( $total > $tol ? $total : $retainer );
			$item  = array(
				'kind'   => ( 'retainer' === $pay_kind ) ? 'pay_retainer' : 'pay_balance',
				'amount' => mankai_portal_home_money( $due, $currency ),
				'entity' => $title,
			);
			$copy  = mankai_portal_home_needs_copy_from_item( $item );
			$tone  = ( 'overdue' === $pay_urgency ) ? 'overdue' : 'due';
			$html .= mankai_portal_home_render_hub_row( 'dollar', $tone, $copy['title'], $copy['sub'], $copy['cta'], $pay_url );
			$mark( $pay_url );
		}
	} elseif ( $retainer > $tol && $paid >= ( $retainer - $tol ) ) {
		$html .= mankai_portal_home_render_hub_row(
			'check',
			'ok',
			__( 'Deposit received', 'mankai-crm' ),
			mankai_portal_home_money( $retainer, $currency ),
			$view_inv,
			$invoice_url
		);
		$mark( $invoice_url );
	}

	return $html;
}

/**
 * Finds the URL a client signs the session's contract at, or '' when none is waiting.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @return string
 */
function mankai_portal_home_hub_find_sign_url( $session_id, $ctx ) {
	$sign_url = '';
	if ( empty( $ctx['contract_signed'] ) ) {
		foreach ( mankai_portal_home_hub_client_list( 'unsigned', get_current_user_id() ) as $doc ) {
			if ( absint( $doc['session_id'] ?? 0 ) !== $session_id ) {
				continue;
			}
			$sign_url = (string) ( $doc['url'] ?? '' );
			if ( '' !== $sign_url ) {
				break;
			}
		}
		if ( '' === $sign_url ) {
			$user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
			foreach ( (array) mankai_portal_home_hub_client_list( 'attention', $user_id ) as $item ) {
				if ( ! is_array( $item ) || absint( $item['session_id'] ?? 0 ) !== $session_id ) {
					continue;
				}
				if ( 'sign' !== mankai_portal_home_needs_kind( $item ) ) {
					continue;
				}
				$sign_url = (string) ( $item['url'] ?? '' );
				if ( '' !== $sign_url ) {
					break;
				}
			}
		}
	}
	if ( function_exists( 'mankai_portal_obligation_url_is_stale_record' ) && $sign_url && mankai_portal_obligation_url_is_stale_record( $sign_url ) ) {
		$sign_url = '';
	}
	if ( '' === $sign_url && empty( $ctx['contract_signed'] ) ) {
		$sign_url = mankai_portal_home_sign_url( $session_id );
	}
	return $sign_url;
}

/**
 * Renders the contract row of the This-session list: signed, waiting for a signature, or not attached.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @param string               $title      Session title.
 * @param string               $sign_url   URL to sign the contract at, or ''.
 * @param callable             $mark       Marks a URL as listed, returns false when it already was.
 * @return array{html:string,shown:bool} The row and whether the contract row is shown.
 */
function mankai_portal_home_hub_sign_rows( $session_id, $ctx, $title, $sign_url, $mark ) {
	$html       = '';
	$sign_shown = false;
	if ( ! empty( $ctx['contract_signed'] ) ) {
		$view_doc_url = function_exists( 'mankai_portal_home_signed_doc_url' )
			? mankai_portal_home_signed_doc_url( $session_id )
			: '';
		$html        .= mankai_portal_home_render_hub_row(
			'check',
			'ok',
			__( 'Contract signed', 'mankai-crm' ),
			$title,
			$view_doc_url ? __( 'View contract', 'mankai-crm' ) : '',
			$view_doc_url
		);
		$mark( $view_doc_url );
		$sign_shown = true;
	} elseif ( '' !== $sign_url ) {
		$copy  = mankai_portal_home_needs_copy_from_item(
			array(
				'kind'   => 'sign',
				'entity' => $title,
			)
		);
		$html .= mankai_portal_home_render_hub_row( 'doc', 'wait', $copy['title'], $copy['sub'], $copy['cta'], $sign_url );
		$mark( $sign_url );
		$sign_shown = true;
	} else {
		$html      .= mankai_portal_home_render_hub_row(
			'doc',
			'idle',
			__( 'Contract', 'mankai-crm' ),
			__( 'Not attached yet', 'mankai-crm' )
		);
		$sign_shown = true;
	}
	return array(
		'html'  => $html,
		'shown' => $sign_shown,
	);
}

/**
 * Renders the questionnaire row of the This-session list: complete, waiting for answers, or not attached.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @param string               $title      Session title.
 * @param callable             $mark       Marks a URL as listed, returns false when it already was.
 * @return array{html:string,shown:bool} The row and whether the questionnaire row is shown.
 */
function mankai_portal_home_hub_questionnaire_rows( $session_id, $ctx, $title, $mark ) {
	$html    = '';
	$q_shown = false;
	$q_url   = mankai_portal_home_questionnaire_url( $session_id );
	$q_on    = ! empty( $ctx['q_on'] );
	if ( ! empty( $ctx['q_done'] ) ) {
		$html .= mankai_portal_home_render_hub_row(
			'form',
			'ok',
			__( 'Questionnaire complete', 'mankai-crm' ),
			$title,
			$q_url ? __( 'View questionnaire', 'mankai-crm' ) : '',
			$q_url
		);
		$mark( $q_url );
		$q_shown = true;
	} elseif ( $q_on && '' !== $q_url ) {
		$copy  = mankai_portal_home_needs_copy_from_item(
			array(
				'kind'   => 'questionnaire',
				'entity' => $title,
			)
		);
		$html .= mankai_portal_home_render_hub_row( 'form', 'info', $copy['title'], $copy['sub'], $copy['cta'], $q_url );
		$mark( $q_url );
		$q_shown = true;
	} else {
		$html   .= mankai_portal_home_render_hub_row(
			'form',
			'idle',
			__( 'Questionnaire', 'mankai-crm' ),
			__( 'Not attached yet', 'mankai-crm' )
		);
		$q_shown = true;
	}
	return array(
		'html'  => $html,
		'shown' => $q_shown,
	);
}

/**
 * Renders the gallery row of the This-session list, with the stage the gallery page shows.
 *
 * @param array<string, mixed> $gallery Attached gallery from mankai_portal_home_attached_gallery(), or an empty array.
 * @param callable             $mark    Marks a URL as listed, returns false when it already was.
 * @return string
 */
function mankai_portal_home_hub_gallery_row( $gallery, $mark ) {
	$html    = '';
	$gal_url = (string) ( $gallery['url'] ?? '' );
	if ( '' !== $gal_url ) {
		// Proofing, editing or ready: the same stage the gallery page shows (galleries/client-stage.php).
		$stage = $gallery['stage'];
		$html .= mankai_portal_home_render_hub_row( 'camera', $stage['tone'], $stage['title'], $stage['sub'], $stage['cta'], $gal_url );
		$mark( $gal_url );
	} else {
		$html .= mankai_portal_home_render_hub_row(
			'camera',
			'idle',
			__( 'Gallery', 'mankai-crm' ),
			__( 'Not ready yet', 'mankai-crm' )
		);
	}
	return $html;
}

/**
 * Renders a row for each print order placed from the session's gallery that is not already listed.
 *
 * @param int      $session_id Session ID.
 * @param callable $mark       Marks a URL as listed, returns false when it already was.
 * @return string
 */
function mankai_portal_home_hub_print_order_rows( $session_id, $mark ) {
	$html = '';
	foreach ( mankai_portal_home_collect_session_print_orders( $session_id ) as $order ) {
		$order_url = (string) ( $order['url'] ?? '' );
		if ( ! $mark( $order_url ) ) {
			continue;
		}
		$html .= mankai_portal_home_render_hub_row(
			'gallery',
			'info',
			(string) ( $order['title'] ?? '' ),
			(string) ( $order['sub'] ?? '' ),
			__( 'Track', 'mankai-crm' ),
			$order_url
		);
	}
	return $html;
}

/**
 * Renders the session's other attention rows: needs that are not pay, gallery, or an already shown form or contract.
 *
 * @param int                  $session_id Session ID.
 * @param array<string, mixed> $ctx        Snapshot flags.
 * @param string               $title      Session title.
 * @param callable             $mark       Marks a URL as listed, returns false when it already was.
 * @param bool                 $q_shown    Whether the questionnaire row is already shown.
 * @param bool                 $sign_shown Whether the contract row is already shown.
 * @return string
 */
function mankai_portal_home_hub_leftover_rows( $session_id, $ctx, $title, $mark, $q_shown, $sign_shown ) {
	$html    = '';
	$user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	foreach ( (array) mankai_portal_home_hub_client_list( 'attention', $user_id ) as $item ) {
		if ( ! is_array( $item ) || absint( $item['session_id'] ?? 0 ) !== $session_id ) {
			continue;
		}
		$kind = mankai_portal_home_attn_effective_kind( $item );
		if ( in_array( $kind, array( 'pay_retainer', 'pay_balance', 'pay_invoice', 'gallery' ), true ) ) {
			continue;
		}
		if ( 'questionnaire' === $kind ) {
			if ( ! empty( $ctx['q_done'] ) || $q_shown ) {
				continue;
			}
			$url  = mankai_portal_home_questionnaire_url( $session_id );
			$copy = mankai_portal_home_needs_copy_from_item(
				array(
					'kind'   => 'questionnaire',
					'entity' => $title,
				)
			);
			if ( '' === $url || ! $mark( $url ) ) {
				continue;
			}
			$html   .= mankai_portal_home_render_hub_row( 'form', 'info', $copy['title'], $copy['sub'], $copy['cta'], $url );
			$q_shown = true;
			continue;
		}
		if ( 'sign' === $kind ) {
			if ( ! empty( $ctx['contract_signed'] ) || $sign_shown ) {
				continue;
			}
			$url  = mankai_portal_home_sign_url( $session_id );
			$copy = mankai_portal_home_needs_copy_from_item(
				array(
					'kind'   => 'sign',
					'entity' => $title,
				)
			);
			if ( '' === $url || ! $mark( $url ) ) {
				continue;
			}
			$html      .= mankai_portal_home_render_hub_row( 'doc', 'wait', $copy['title'], $copy['sub'], $copy['cta'], $url );
			$sign_shown = true;
			continue;
		}
		$url = (string) ( $item['url'] ?? '' );
		if ( function_exists( 'mankai_portal_obligation_url_is_stale_record' ) && $url && mankai_portal_obligation_url_is_stale_record( $url ) ) {
			continue;
		}
		if ( ! $mark( $url ) && '' !== $url ) {
			continue;
		}
		$copy  = mankai_portal_home_needs_copy_from_item( $item );
		$html .= mankai_portal_home_render_hub_row(
			mankai_portal_home_needs_icon_from_item( $item ),
			mankai_portal_home_needs_tone_from_color( (string) ( $item['color'] ?? '' ) ),
			$copy['title'],
			$copy['sub'],
			$copy['cta'],
			$url
		);
	}
	return $html;
}
