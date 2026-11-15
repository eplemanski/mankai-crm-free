<?php
/**
 * Focused session view markup + scripts (included from mankai_portal_admin_render_session_view_screen).
 * Expects parent scope variables from sessions-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/view-parts.php';
require_once dirname( __DIR__ ) . '/workspace/view-frame.php';

require_once __DIR__ . '/booking-row.php';
require_once __DIR__ . '/booking-lede.php';
require_once __DIR__ . '/booking-questionnaire.php';
require_once __DIR__ . '/booking-documents.php';
require_once __DIR__ . '/booking-balance.php';
require_once __DIR__ . '/status-picker.php';
require_once __DIR__ . '/print-orders-section.php';

/*
 * A DOMContentLoaded script stood here, stripping the wp-admin notice classes
 * (notice / updated / error / update nag) out of .cp-sv-wrap - wp-admin's
 * common.js relocates notices into the first .wrap, which is this one - while
 * sparing the portal's own cp-sv-notice. Foreign notices are now removed
 * server-side before they are ever printed - see
 * mankai_portal_admin_suppress_foreign_notices() in src/shell/notices.php - so
 * there is nothing left for common.js to move, and a site that opts out via
 * mankai_portal_suppress_admin_notices gets its notices back everywhere instead of
 * everywhere but this one view.
 */

// The frame (src/features/workspace/view-frame.php): the wrap, the container, the two columns and the attributes the
// page's scripts read from the wrap. Each slot's markup is buffered where it is made and printed with the frame at the
// end of this file; a banner's data is read before the columns' (the sign banner clears the flash it reads).
$mankai_sv_slots = array(
	'notice' => '',
	'banner' => '',
	'main'   => '',
	'side'   => '',
);

if ( isset( $_GET['cp_native_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: which notice our own redirect asked for.
	$mankai_sv_notice = mankai_portal_admin_native_notice_data( sanitize_key( wp_unslash( $_GET['cp_native_notice'] ) ), 'cp-sv-notice' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, see above.
	if ( $mankai_sv_notice ) {
		$mankai_sv_slots['notice'] = mankai_portal_session_view_part( 'session-notice', $mankai_sv_notice, 'mankai_portal_admin_native_notice_markup' );
	}
}

$mankai_sv_banner = function_exists( 'mankai_portal_doc_post_sign_banner_data' ) ? mankai_portal_doc_post_sign_banner_data( $session_id ) : null;
if ( $mankai_sv_banner ) {
	$mankai_sv_slots['banner'] = mankai_portal_session_view_part( 'session-banner', $mankai_sv_banner, 'mankai_portal_doc_post_sign_banner_markup' );
}

// Two columns: the record (client + value, booking details, requests, print
// orders) on the left; a side column (gallery, notes, activity) on the right.
// Side cards are buffered where their data is built and printed in the aside
// at the end of this file.
$mankai_sv_side_cards = array(
	'gallery'  => '',
	'notes'    => '',
	'activity' => '',
);
ob_start(); // The main column's markup, the frame's `main` slot.

$mankai_sv_bd_action_ctx   = array(
	'tol'                    => $tol,
	'remaining'              => $remaining,
	'current_status'         => $current_status,
	'contract_required'      => $contract_req_sv,
	'contract_signed'        => $sv_is_signed,
	'contract_doc_state'     => $sv_has_contract_list,
	'questionnaire_done'     => $questionnaire_done,
	'questionnaire_form_ref' => (string) $sv_q_form_ref,
	'questionnaire_fill_url' => (string) $sv_q_fill,
	'needs_retainer'         => $needs_retainer_row,
	'documents'              => is_array( $documents ) ? $documents : array(),
);
$mankai_sv_bd_actions      = function_exists( 'mankai_portal_session_booking_row_actions' )
	? mankai_portal_session_booking_row_actions( $session_id, $mankai_sv_bd_action_ctx )
	: array();
$mankai_sv_bd_apply_action = static function ( $key, array $spec ) use ( $mankai_sv_bd_actions ) {
	return mankai_portal_session_booking_row_with_action( $mankai_sv_bd_actions, $key, $spec );
};

if ( function_exists( 'mankai_portal_session_render_workspace_time_log' ) ) {
	echo mankai_portal_session_view_part( 'session-value', mankai_portal_session_value_card_data( $session_id ), 'mankai_portal_session_render_value_card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}


// ── Booking details (start) ──

/*
 * Booking-detail rows. They show what is already done; the Actions menu holds
 * what you can do (attach a contract or questionnaire, edit the value). Rows
 * keep only follow-ups on things already sent (reminders, the client's form).
 *
 *   Questionnaire
 *   Documents (n)        one row per document; each opens a preview panel
 *   Balance due          Retainer + Remainder, or one row per phase
 *   Golden hour
 *   Session details      what the session type includes; opens a panel
 *
 * Pills use the V2 solid variants (success / warning / danger / neutral).
 */
echo '<div class="cp-sv-pd-comm-grid cp-sv-pd-comm-grid--single" role="group" aria-label="' . esc_attr__( 'Session information', 'mankai-crm' ) . '">';

$mankai_sv_booking_lede = mankai_portal_session_booking_lede_data(
	isset( $session_date_fmt ) ? (string) $session_date_fmt : '',
	isset( $duration_min ) ? (int) $duration_min : 0,
	isset( $location_fmt ) ? (string) $location_fmt : ''
);

echo '<section class="cp-sv-section cp-sv-section--booking-details" role="region" aria-labelledby="cp-sv-sess-booking-heading">';
echo '<div class="cp-sv-section__head">';
echo '<div class="cp-sv-section__head-copy">';
echo '<h2 id="cp-sv-sess-booking-heading" class="cp-sv-section__title">' . esc_html__( 'Booking details', 'mankai-crm' ) . '</h2>';
echo mankai_portal_session_view_part( 'booking-lede', $mankai_sv_booking_lede, 'mankai_portal_session_render_booking_lede' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
echo '</div>';
$mankai_sv_status_picker = function_exists( 'mankai_portal_session_status_picker_data' ) ? mankai_portal_session_status_picker_data( $session_id ) : null;
if ( null !== $mankai_sv_status_picker ) {
	echo mankai_portal_session_view_part( 'status-picker', $mankai_sv_status_picker, 'mankai_portal_session_render_status_picker' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
echo '</div>';
echo '<div class="cp-sv-section__body cp-sv-section__body--rows">';
if ( function_exists( 'mankai_portal_session_render_booking_addons_block' ) ) {
	mankai_portal_session_render_booking_addons_block( $session_id, $current_type_data ?? array(), $currency ?? '' );
}

echo '<div class="cp-sv-bd-rows">';

if ( $sv_show_q_card ) {
	$mankai_sv_q_row = mankai_portal_session_booking_row_data(
		$mankai_sv_bd_apply_action(
			'questionnaire',
			mankai_portal_session_questionnaire_row_spec(
				array(
					'done'     => $questionnaire_done,
					'form_ref' => $sv_q_form_ref,
					'required' => $sv_q_req_type,
					'answers'  => $sv_q_answers,
					'form'     => $sv_q_form_struct,
				)
			)
		)
	);
	echo mankai_portal_session_view_part( 'questionnaire', $mankai_sv_q_row, 'mankai_portal_session_render_booking_row' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

// ── Documents group ──
// The header is informational (no chevron, not a trigger); it carries the
// group status and the unsigned-documents reminder.
$mankai_sv_bd_docs = mankai_portal_session_documents_data(
	$session_id,
	array(
		'documents'            => $documents,
		'contract_required'    => ! empty( $contract_req_sv ),
		'contract_signed'      => ! empty( $sv_is_signed ),
		'contract_signed_meta' => isset( $sv_contract_signed_meta ) ? $sv_contract_signed_meta : null,
		'actions'              => $mankai_sv_bd_actions,
	)
);
echo mankai_portal_session_view_part( 'documents', $mankai_sv_bd_docs, 'mankai_portal_session_render_documents_group' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

// ── Balance group ──
// The header asks what to do: send a payment reminder or record a payment
// (balance-choice.php). A reminder can't be taken back, so the row carries no
// reminder button. Sub-rows are informational: retainer + remainder, or one
// row per phase. What is owed is always the shared ledger
// ($remaining = mankai_portal_calc_remaining()); booking-balance.php shapes it.
$mankai_sv_bd_balance = mankai_portal_session_balance_data(
	$session_id,
	array(
		'tol'              => $tol,
		'total'            => (float) $total,
		'paid'             => (float) $paid,
		'remaining'        => (float) $remaining,
		'currency'         => $currency,
		'retainer_display' => (float) $retainer_display,
		'needs_retainer'   => ! empty( $needs_retainer_row ),
		'actions'          => $mankai_sv_bd_actions,
	)
);
if ( null !== $mankai_sv_bd_balance ) {
	echo mankai_portal_session_view_part( 'balance', $mankai_sv_bd_balance, 'mankai_portal_session_render_balance_group' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( function_exists( 'mankai_portal_session_balance_choice_data' ) ) {
		echo mankai_portal_session_view_part( 'balance-choice', mankai_portal_session_balance_choice_data( $session_id, $mankai_sv_bd_balance['dialog']['reminder'], $mankai_sv_bd_balance['dialog']['last_reminded'] ), 'mankai_portal_session_render_balance_choice_part' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}


// Golden hour, then what the session includes (features/sessions/golden-hour.php, details-panel.php).
$mankai_sv_bd_tail_rows = array(
	'golden-hour'     => function_exists( 'mankai_portal_session_golden_hour_row' ) ? mankai_portal_session_golden_hour_row( $session_id, $session_date_raw, $session_time_raw, $duration_min ) : null,
	'session-details' => function_exists( 'mankai_portal_session_details_row' ) ? mankai_portal_session_details_row( $session_id, $current_type_data ?? array() ) : null,
);
foreach ( array_filter( $mankai_sv_bd_tail_rows ) as $mankai_sv_bd_tail_kind => $mankai_sv_bd_tail_row ) {
	echo mankai_portal_session_view_part( $mankai_sv_bd_tail_kind, mankai_portal_session_booking_row_data( $mankai_sv_bd_tail_row ), 'mankai_portal_session_render_booking_row' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}


echo '</div>'; // cp-sv-bd-rows
$mankai_sv_bd_has_reminder = false;
foreach ( $mankai_sv_bd_actions as $mankai_sv_bd_action_row ) {
	if ( empty( $mankai_sv_bd_action_row['cta']['kind'] ) ) {
		continue;
	}
	if ( in_array( (string) $mankai_sv_bd_action_row['cta']['kind'], array( 'q_reminder', 'doc_reminder', 'pay_reminder' ), true ) ) {
		$mankai_sv_bd_has_reminder = true;
		break;
	}
}

if ( $mankai_sv_bd_has_reminder && function_exists( 'mankai_portal_admin_print_session_booking_reminder_script' ) ) {
	mankai_portal_admin_print_session_booking_reminder_script();
}

echo '</div></section>';
// ── Booking details (end) ──
echo '</div>'; // cp-sv-pd-comm-grid

// ── Notes (side column) ──
$mankai_sv_side_cards['notes'] = mankai_portal_session_view_part( 'session-notes', mankai_portal_session_notes_card_data( $meta ), 'mankai_portal_session_render_notes_card' );

// ── Gallery (side column) ──
$mankai_sv_side_cards['gallery'] = mankai_portal_session_view_part(
	'gallery',
	mankai_portal_session_gallery_card_data(
		$session_id,
		array(
			'gallery_id'           => $gallery_id,
			'gallery_status'       => $gallery_status,
			'gallery_title'        => $gallery_title,
			'gallery_delivered_at' => $gallery_delivered_at,
			'gallery_url'          => $gallery_url,
			'shell_terminal'       => $sv_shell_terminal,
			'type_data'            => is_array( $current_type_data ) ? $current_type_data : array(),
		)
	),
	'mankai_portal_session_render_gallery_card'
);

// ── Activity (side column) ──
$mankai_sv_side_cards['activity'] = mankai_portal_session_view_part( 'session-activity', mankai_portal_session_activity_card_data( $session_id ), 'mankai_portal_session_render_activity_card' );

// "Sent documents" section removed: each document is listed (and previewed)
// under Documents in Booking details.


// ── Print orders (paid separately, outside the session balance): print-orders-section.php ──
$mankai_sv_print_orders = mankai_portal_session_print_orders_data( $session_id );
if ( null !== $mankai_sv_print_orders ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped where built (print-orders-section.php), or the part's placeholder.
	echo mankai_portal_session_view_part( 'print-orders', $mankai_sv_print_orders, 'mankai_portal_session_render_print_orders_section' );
}

$mankai_sv_slots['main'] = (string) ob_get_clean();

// ── Side column: gallery, notes, activity; mankai_portal_session_side_cards lets a module add cards ──
// A card's function may print its script while the filter runs: that print comes first, as it did before the cards.
ob_start();
$mankai_sv_side_list = (array) apply_filters( 'mankai_portal_session_side_cards', $mankai_sv_side_cards, $session_id );
$mankai_sv_slots['side'] = (string) ob_get_clean();
foreach ( $mankai_sv_side_list as $mankai_sv_side_card ) {
	$mankai_sv_slots['side'] .= $mankai_sv_side_card; // Buffered markup, escaped where built (a card added by the filter escapes its own).
}

echo mankai_workspace_view_frame( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the frame's markup is escaped where it is made, and each slot's where the view built it.
	'session',
	'session-frame',
	mankai_workspace_frame_el(
		'div',
		array(
			'class'                        => 'wrap admin-page-layout cp-sv-wrap cp-sv-view cp-sv-view--focused cp-sv-view--flat',
			'data-cp-entity-panel-nonce'   => (string) $entity_panel_nonce,
			'data-cp-entity-type'          => 'session',
			'data-cp-entity-id'            => (string) $session_id,
			'data-cp-session-status'       => (string) $current_status,
			'data-cp-session-status-label' => (string) $status_label,
		),
		array(
			mankai_workspace_frame_slot( 'notice' ),
			mankai_workspace_frame_el(
				'div',
				array( 'class' => 'cp-sv-view-container' ),
				array(
					mankai_workspace_frame_el(
                        'a',
                        array(
							'class' => 'screen-reader-text',
							'href'  => (string) $back_url,
                        ),
                        array( __( 'Back to sessions list', 'mankai-crm' ) )
                    ),
					mankai_workspace_frame_slot( 'banner' ),
					mankai_workspace_frame_el(
						'div',
						array( 'class' => 'cp-sv-main-flow' ),
						array(
							mankai_workspace_frame_el(
								'div',
								array( 'class' => 'cp-sv-layout' ),
								array(
									mankai_workspace_frame_el( 'div', array( 'class' => 'cp-sv-layout__main' ), array( mankai_workspace_frame_slot( 'main' ) ) ),
									mankai_workspace_frame_el(
										'aside',
										array(
											'class'      => 'cp-sv-layout__side',
											'aria-label' => __( 'Gallery, notes and activity', 'mankai-crm' ),
										),
										array( mankai_workspace_frame_slot( 'side' ) )
									),
								)
							),
						)
					),
				)
			),
		)
	),
	$mankai_sv_slots
);
