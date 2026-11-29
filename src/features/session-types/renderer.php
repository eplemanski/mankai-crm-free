<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/bulk-archive.php';
require_once __DIR__ . '/header-actions.php';
require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/list-rows.php';
require_once __DIR__ . '/editor-script.php';
require_once __DIR__ . '/edit-screen-values.php';
require_once __DIR__ . '/edit-screen-panels.php';
require_once __DIR__ . '/edit-screen-drawers.php';
require_once __DIR__ . '/editor-form.php';
require_once __DIR__ . '/edit-screen-preview-strings.php';

/**
 * Returns labels for the offering window choices.
 *
 * @return array<string, string>
 */
function mankai_portal_session_type_offering_window_labels() {
	return array(
		'year_round'   => __( 'All year round', 'mankai-crm' ),
		'seasonal'     => __( 'Seasonal', 'mankai-crm' ),
		'limited_time' => __( 'Limited time', 'mankai-crm' ),
	);
}

/**
 * Normalizes a raw offering window value to a known key.
 *
 * @param mixed $v Raw value.
 * @return string year_round|seasonal|limited_time
 */
function mankai_portal_session_type_normalize_offering_window( $v ) {
	$v = sanitize_key( (string) $v );
	return in_array( $v, array( 'year_round', 'seasonal', 'limited_time' ), true ) ? $v : 'year_round';
}

// ── Standalone Session Types admin page ──

/**
 * Nonced admin-post URL for one Categories manager action.
 *
 * The check_admin_referer() call reads $_REQUEST, so a nonced GET link and the modal's
 * POST both satisfy the one nonce the handler checks.
 *
 * @param array<string, string> $args Query args beyond `action`.
 * @return string
 */
function mankai_portal_admin_session_type_categories_action_url( array $args ) {
	$url = add_query_arg(
		array_merge( array( 'action' => 'mankai_session_type_categories_save' ), $args ),
		admin_url( 'admin-post.php' )
	);
	return wp_nonce_url( $url, 'mankai_session_type_categories_save', 'cp_stc_nonce' );
}

// ── Session Types LIST ──

// mankai_portal_st_duration_label() is defined in src/portal/session-view.php
// (function_exists-guarded there too). That file is core/eager and this one
// is staff-eager, so on every request path where this file loads at all,
// session-view.php's definition has already run and this guard is always
// satisfied — a duplicate copy here would never execute. It previously did
// duplicate it (with a latent always-singular bug the live copy doesn't
// have), which was removed as dead code (A6-43).

// ── Session Type EDIT / CREATE ──

/**
 * Open an always-visible fieldset panel on the session type edit form
 * (quotes/invoices create flatten parity).
 *
 * @param string $id        Stable element id.
 * @param string $title     Legend title.
 * @param string $desc      Short description shown at the top of the panel body.
 * @param bool   $open      Unused (kept for call-site compatibility).
 * @param string $pill_html Optional escaped pill markup after the title.
 */
function mankai_portal_admin_session_type_edit_acc_open( $id, $title, $desc, $open = false, $pill_html = '' ) {
	unset( $open );
	echo '<fieldset class="cp-ste-panel" id="' . esc_attr( $id ) . '">';
	echo '<legend class="cp-ste-panel__header">';
	echo '<span class="cp-ste-panel__title">' . esc_html( $title ) . '</span>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller supplies escaped pill markup.
	echo (string) $pill_html;
	echo '</legend>';
	echo '<div class="cp-ste-panel__body">';
	if ( '' !== $desc ) {
		echo '<p class="cp-ste-panel__desc">' . esc_html( $desc ) . '</p>';
	}
}

/**
 * Close a session type edit fieldset panel.
 */
function mankai_portal_admin_session_type_edit_acc_close() {
	echo '</div></fieldset>';
}

/**
 * Render a module fact list (icon + dynamic text).
 *
 * @param array<int, array{icon?:string,text?:string}> $facts Fact rows.
 * @param string                                       $id    Optional list element id slug (cp-ste-sum-{id}).
 * @return string Escaped HTML list.
 */
function mankai_portal_admin_session_type_module_facts_html( $facts, $id = '' ) {
	$id_attr = '' !== $id ? ' id="cp-ste-sum-' . esc_attr( sanitize_key( $id ) ) . '"' : '';
	$html    = '<ul class="cp-ste-module__facts"' . $id_attr . '>';
	if ( is_array( $facts ) ) {
		foreach ( $facts as $fact ) {
			if ( ! is_array( $fact ) ) {
				continue;
			}
			$icon = sanitize_key( (string) ( $fact['icon'] ?? 'yes-alt' ) );
			$text = (string) ( $fact['text'] ?? '' );
			if ( '' === $text ) {
				continue;
			}
			$html .= '<li class="cp-ste-module__fact">';
			$html .= '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
			$html .= '<span class="cp-ste-module__fact-text">' . esc_html( $text ) . '</span>';
			$html .= '</li>';
		}
	}
	$html .= '</ul>';
	return $html;
}

/**
 * Open a session-type slide-in drawer shell (fields stay in the form).
 *
 * @param string $id    Drawer id slug.
 * @param string $title Panel title.
 */
function mankai_portal_admin_session_type_drawer_open( $id, $title ) {
	$id = sanitize_key( $id );
	echo '<aside class="cp-ste-drawer" id="cp-ste-drawer-' . esc_attr( $id ) . '" data-ste-drawer-panel="' . esc_attr( $id ) . '" aria-hidden="true" hidden>';
	echo '<div class="cp-ste-drawer__header">';
	echo '<h2 class="cp-ste-drawer__title" id="cp-ste-drawer-' . esc_attr( $id ) . '-title">' . esc_html( $title ) . '</h2>';
	echo '<button type="button" class="cp-ste-drawer__close" data-ste-drawer-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</div>';
	echo '<div class="cp-ste-drawer__body">';
}

/**
 * Close a session-type slide-in drawer shell.
 */
function mankai_portal_admin_session_type_drawer_close() {
	echo '</div>'; // body
	echo '<div class="cp-ste-drawer__footer">';
	echo '<button type="button" class="crm-btn crm-btn--primary" data-ste-drawer-close>' . esc_html__( 'Done', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</aside>';
}

/**
 * One session-type phase card (template only — no invoice).
 *
 * @param int                  $index Row index.
 * @param array<string, mixed> $row   Sanitized type milestone.
 * @return void
 */
function mankai_portal_admin_session_type_render_phase_row( $index, array $row ) {
	$index    = absint( $index );
	$mid      = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
	$title    = isset( $row['title'] ) ? (string) $row['title'] : '';
	$amount   = isset( $row['amount'] ) ? (string) $row['amount'] : '0.00';
	$row_desc = isset( $row['description'] ) ? (string) $row['description'] : '';
	$sort     = isset( $row['sort'] ) ? absint( $row['sort'] ) : ( $index * 10 );
	$uid      = 'cp-st-ph-' . $index;
	$base     = 'cp_st[milestones][' . $index . ']';

	echo '<div class="cp-ste-ms-card" data-cp-st-phase-row="1">';
	echo '<div class="cp-ste-ms-card__row cp-ste-ms-card__row--title-amt">';
	echo '<div class="cp-ste-ms-card__title-wrap">';
	echo '<label class="cp-ste-ms-card__field-label" for="' . esc_attr( $uid ) . '-title">' . esc_html__( 'Title', 'mankai-crm' ) . '</label>';
	echo '<input id="' . esc_attr( $uid ) . '-title" class="cp-ste-ms-field cp-ste-ms-title cp-ste-ms-card__title-input" type="text" name="' . esc_attr( $base ) . '[title]" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr__( 'e.g. Booking · Gallery', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Phase title', 'mankai-crm' ) . '" />';
	echo '</div>';
	echo '<div class="cp-ste-ms-card__amount-wrap">';
	echo '<label class="cp-ste-ms-card__field-label" for="' . esc_attr( $uid ) . '-amt">' . esc_html__( 'Amount', 'mankai-crm' ) . '</label>';
	echo '<input id="' . esc_attr( $uid ) . '-amt" class="cp-ste-ms-field cp-ste-ms-amt cp-ste-ms-card__amount-input" type="number" step="0.01" min="0" name="' . esc_attr( $base ) . '[amount]" value="' . esc_attr( $amount ) . '" />';
	echo '</div>';
	echo '</div>';
	echo '<details class="cp-ste-ms-desc-fold">';
	echo '<summary class="cp-ste-ms-desc-fold__summary"><span class="cp-ste-ms-card__desc-label">' . esc_html__( 'Description', 'mankai-crm' ) . '</span><span class="cp-ste-ms-desc-fold__chev" aria-hidden="true">›</span></summary>';
	echo '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '-desc">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<textarea id="' . esc_attr( $uid ) . '-desc" class="cp-ste-ms-field cp-ste-ms-desc cp-ste-ms-card__desc" rows="2" name="' . esc_attr( $base ) . '[description]" placeholder="' . esc_attr__( 'Extra detail on the invoice', 'mankai-crm' ) . '">' . esc_textarea( $row_desc ) . '</textarea>';
	echo '</details>';
	echo '<input type="hidden" class="cp-ste-ms-field cp-ste-ms-id" name="' . esc_attr( $base ) . '[id]" value="' . esc_attr( $mid ) . '" />';
	echo '<input type="hidden" class="cp-ste-ms-field cp-ste-ms-sort" name="' . esc_attr( $base ) . '[sort]" value="' . esc_attr( (string) $sort ) . '" />';
	echo '<footer class="cp-ste-ms-card__footer">';
	echo '<div class="cp-ste-ms-toolbar" role="toolbar" aria-label="' . esc_attr__( 'Reorder phase', 'mankai-crm' ) . '">';
	echo '<button type="button" class="crm-btn crm-btn--sm cp-ste-ms-icon-btn cp-ste-ms-field cp-ste-ms-up" aria-label="' . esc_attr__( 'Move up', 'mankai-crm' ) . '"><span aria-hidden="true">↑</span></button>';
	echo '<button type="button" class="crm-btn crm-btn--sm cp-ste-ms-icon-btn cp-ste-ms-field cp-ste-ms-down" aria-label="' . esc_attr__( 'Move down', 'mankai-crm' ) . '"><span aria-hidden="true">↓</span></button>';
	echo '<button type="button" class="crm-btn crm-btn--danger crm-btn--sm cp-ste-ms-icon-btn cp-ste-ms-field cp-ste-ms-remove" aria-label="' . esc_attr__( 'Remove phase', 'mankai-crm' ) . '"><span aria-hidden="true">×</span></button>';
	echo '</div>';
	echo '</footer>';
	echo '</div>';
}

/**
 * Pricing drawer: phase templates (mode lives on the How they pay radios).
 *
 * @param array<string, mixed> $item Session type row.
 * @return void
 */
function mankai_portal_admin_session_type_render_phase_billing_fields( $item ) {
	$item   = is_array( $item ) ? $item : array();
	$norm   = function_exists( 'mankai_portal_session_type_normalize_billing_fields' )
		? mankai_portal_session_type_normalize_billing_fields( $item )
		: array(
			'billing_mode' => 'pay_in_full',
			'milestones'   => array(),
		);
	$mode   = ( 'milestones' === ( $norm['billing_mode'] ?? '' ) ) ? 'milestones' : 'pay_in_full';
	$phases = isset( $norm['milestones'] ) && is_array( $norm['milestones'] ) ? $norm['milestones'] : array();
	$show   = ( 'milestones' === $mode );
	$ms_max = mankai_portal_session_type_milestones_max();

	echo '<input type="hidden" id="cp-st-billing-mode" name="cp_st[billing_mode]" value="' . esc_attr( $mode ) . '" />';
	echo '<div id="cp-st-phases-wrap" class="cp-ste-ms-wrap"' . ( $show ? '' : ' hidden' ) . ' data-cp-st-phases="1" data-cp-ms-max="' . esc_attr( (string) $ms_max ) . '">';
	echo '<p class="cp-ste-help">' . esc_html__( 'The first phase is due at booking. Later phases become their own invoices after.', 'mankai-crm' ) . '</p>';
	echo '<div id="cp-st-phases-list" class="cp-ste-ms-list">';
	$pi = 0;
	foreach ( $phases as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		mankai_portal_admin_session_type_render_phase_row( $pi, $row );
		++$pi;
	}
	echo '</div>';
	echo '<p id="cp-st-ms-max-note" class="cp-ste-help" hidden>' . esc_html(
		sprintf(
			/* translators: %d: max phase count */
			_n( 'Maximum %d phase.', 'Maximum %d phases.', (int) $ms_max, 'mankai-crm' ),
			$ms_max
		)
	) . '</p>';
	echo '<button type="button" class="crm-btn crm-btn--secondary crm-btn--sm crm-btn--pill-outline" id="cp-st-add-phase">' . esc_html__( '+ Add phase', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

