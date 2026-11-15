<?php
/**
 * Shared admin table header labels with subtle Dashicons (scanability).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_admin_table_th_inner' ) ) {
	/**
	 * Inner markup for a <th>: low-contrast icon + label (label may be empty for icon-only cells).
	 *
	 * @param string $kind  Icon key (see map below).
	 * @param string $label Visible header text (plain; will be escaped). Empty = icon only.
	 * @return string       Safe HTML.
	 */
	function mankai_portal_admin_table_th_inner( $kind, $label ) {
		static $map = null;
		if ( null === $map ) {
			$map = array(
				'session'       => 'calendar-alt',
				'gallery'       => 'format-gallery',
				'client'        => 'admin-users',
				'date'          => 'calendar',
				'created'       => 'calendar',
				'status'        => 'flag',
				'money'         => 'money-alt',
				'amount'        => 'money-alt',
				'actions'       => 'menu',
				'type'          => 'tag',
				'progress'      => 'chart-line',
				'payment'       => 'money-alt',
				'invoice'       => 'media-text',
				'quote'         => 'media-document',
				'valid_until'   => 'clock',
				'name'          => 'id',
				'email'         => 'email',
				'title'         => 'editor-alignleft',
				'next_step'     => 'arrow-right-alt',
				'idle'          => 'dashboard',
				'account'       => 'building',
				'category'      => 'category',
				'source'        => 'admin-links',
				'method'        => 'admin-tools',
				'id'            => 'editor-code',
				'txn'           => 'editor-code',
				'description'   => 'editor-alignleft',
				'message'       => 'editor-paragraph',
				'sales_tax'     => 'money-alt',
				'workflow'      => 'randomize',
				'trigger'       => 'controls-play',
				'steps'         => 'list-view',
				'enabled'       => 'yes-alt',
				'last_run'      => 'backup',
				'runs'          => 'update',
				'issues'        => 'warning',
				'period'        => 'calendar-alt',
				'income'        => 'money-alt',
				'expenses'      => 'money-alt',
				'payments'      => 'tickets-alt',
				'accounts'      => 'portfolio',
				'total_paid'    => 'money-alt',
				'activity'      => 'clock',
				'last_booked'   => 'calendar-alt',
				'images'        => 'format-image',
				'time'          => 'clock',
				'details'       => 'clipboard',
				'entity'        => 'admin-page',
				'completed'     => 'yes',
				'archived'      => 'archive',
				'due'           => 'calendar',
				'code'          => 'editor-code',
				'discount'      => 'chart-bar',
				'applies'       => 'admin-links',
				'usage'         => 'chart-area',
				'assigned_user' => 'admin-users',
				'recipient'     => 'email-alt',
				'bound_user'    => 'admin-users',
				'value'         => 'money-alt',
				'balance'       => 'money-alt',
				'charge'        => 'money-alt',
				'price'         => 'money-alt',
				'remove'        => 'dismiss',
				'subject'       => 'editor-alignleft',
				'duration'      => 'clock',
				'buffer'        => 'schedule',
				'display_name'  => 'admin-appearance',
				'when'          => 'clock',
				'applied_to'    => 'admin-page',
				'outcome'       => 'flag',
				'generic'       => 'admin-generic',
				'event'         => 'list-view',
				'note'          => 'editor-italic',
				'label'         => 'tag',
				'width'         => 'leftright',
				'height'        => 'sort',
				'preview'       => 'visibility',
				'active'        => 'yes-alt',
			);
		}

		$kind = sanitize_key( (string) $kind );
		$slug = isset( $map[ $kind ] ) ? $map[ $kind ] : $map['generic'];
		if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
			$slug = 'admin-generic';
		}

		$icon = '<span class="dashicons dashicons-' . esc_attr( $slug ) . ' crm-th-inner__icon" aria-hidden="true"></span>';
		$text = ( '' !== (string) $label ) ? '<span class="crm-th-inner__text">' . esc_html( $label ) . '</span>' : '';

		return '<span class="crm-th-inner">' . $icon . $text . '</span>';
	}
}
