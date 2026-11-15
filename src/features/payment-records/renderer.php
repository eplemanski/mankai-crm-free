<?php
/**
 * Staff admin: master list of client-payment records: the labels, the method icon and the list's helpers the
 * browser-drawn Payment records screen reads (src/app/resources/payment-records.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/list-page-data.php';
require_once __DIR__ . '/list-page-sections.php';

/**
 * Localized payment status for finance transaction lists.
 *
 * @param string $slug Raw payment_status meta.
 * @return string
 */
function mankai_portal_admin_finance_pr_payment_status_label( $slug ) {
	$slug   = sanitize_key( (string) $slug );
	$labels = array(
		'completed'  => __( 'Completed', 'mankai-crm' ),
		'pending'    => __( 'Pending', 'mankai-crm' ),
		'processing' => __( 'Processing', 'mankai-crm' ),
		'failed'     => __( 'Failed', 'mankai-crm' ),
		'refunded'   => __( 'Refunded', 'mankai-crm' ),
		'cancelled'  => __( 'Cancelled', 'mankai-crm' ),
		'canceled'   => __( 'Canceled', 'mankai-crm' ),
	);
	if ( isset( $labels[ $slug ] ) ) {
		return $labels[ $slug ];
	}
	return mankai_get_payment_status_label( $slug );
}

/**
 * Localized payment method for finance transaction lists.
 *
 * @param string $method Raw payment_method meta.
 * @return string
 */
function mankai_portal_admin_finance_pr_payment_method_label( $method ) {
	$m      = strtolower( sanitize_text_field( (string) $method ) );
	$labels = array(
		'stripe'        => __( 'Stripe', 'mankai-crm' ),
		'paypal'        => __( 'PayPal', 'mankai-crm' ),
		'manual'        => __( 'Manual', 'mankai-crm' ),
		'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
		'card'          => __( 'Card', 'mankai-crm' ),
		'check'         => __( 'Check', 'mankai-crm' ),
		'cash'          => __( 'Cash', 'mankai-crm' ),
		'gift_card'     => __( 'Gift card', 'mankai-crm' ),
		'other'         => __( 'Other', 'mankai-crm' ),
	);
	if ( isset( $labels[ $m ] ) ) {
		return $labels[ $m ];
	}
	return $m ? ucfirst( $m ) : '-';
}

/**
 * Normalize payment method slug for icons/labels (aliases → canonical).
 *
 * @param string $method Raw payment method.
 * @return string
 */
function mankai_portal_admin_finance_pr_normalize_payment_method( $method ) {
	$m       = strtolower( sanitize_key( (string) $method ) );
	$aliases = array(
		'credit_card' => 'card',
		'creditcard'  => 'card',
		'cc'          => 'card',
		'ach'         => 'bank_transfer',
		'wire'        => 'bank_transfer',
		'bank'        => 'bank_transfer',
		'cheque'      => 'check',
		'giftcard'    => 'gift_card',
		'gift'        => 'gift_card',
		'stripe_card' => 'stripe',
		'stripe_ach'  => 'stripe',
	);
	return isset( $aliases[ $m ] ) ? $aliases[ $m ] : $m;
}

/**
 * Compact brand/method glyph for Payment Records method column.
 *
 * Brand marks use official Simple Icons / SVG Logos paths (Stripe S, PayPal PP).
 *
 * @param string $method Raw payment method slug.
 * @return string Safe SVG/HTML (empty when unknown/blank).
 */
function mankai_portal_admin_finance_pr_payment_method_icon_html( $method ) {
	$m = mankai_portal_admin_finance_pr_normalize_payment_method( $method );
	if ( '' === $m ) {
		return '';
	}

	// Official Stripe "S" (Simple Icons) on brand purple.
	$stripe = '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<rect width="24" height="24" rx="6" fill="#635BFF"/>'
		. '<svg x="5" y="5" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">'
		. '<path fill="#fff" d="M13.976 9.15c-2.172-.806-3.356-1.426-3.356-2.409 0-.831.683-1.305 1.901-1.305 2.227 0 4.515.858 6.09 1.631l.89-5.494C18.252.975 15.697 0 12.165 0 9.667 0 7.589.654 6.104 1.872 4.56 3.147 3.757 4.992 3.757 7.218c0 4.039 2.467 5.76 6.476 7.219 2.585.92 3.445 1.574 3.445 2.583 0 .98-.84 1.545-2.354 1.545-1.875 0-4.965-.921-6.99-2.109l-.9 5.555C5.175 22.99 8.385 24 11.714 24c2.641 0 4.843-.624 6.328-1.813 1.664-1.305 2.525-3.236 2.525-5.732 0-4.128-2.524-5.851-6.594-7.305z"/>'
		. '</svg></svg>';

	// Official dual-color PayPal PP mark (SVG Logos / PayPal brand blues).
	$paypal = '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<rect width="24" height="24" rx="6" fill="#F0F4F8"/>'
		. '<svg x="5" y="3.25" width="14" height="17.5" viewBox="0 0 256 302" aria-hidden="true">'
		. '<path fill="#253B80" d="M217.168 23.507C203.234 7.625 178.046.816 145.823.816h-93.52A13.39 13.39 0 0 0 39.076 12.11L.136 259.077c-.774 4.87 2.997 9.28 7.933 9.28h57.736l14.5-91.971l-.45 2.88c1.033-6.501 6.593-11.296 13.177-11.296h27.436c53.898 0 96.101-21.892 108.429-85.221c.366-1.873.683-3.696.957-5.477q-2.334-1.236 0 0c3.671-23.407-.025-39.34-12.686-53.765"/><path fill="#253B80" d="M102.397 68.84a11.7 11.7 0 0 1 5.053-1.14h73.318c8.682 0 16.78.565 24.18 1.756a102 102 0 0 1 6.177 1.182a90 90 0 0 1 8.59 2.347c3.638 1.215 7.026 2.63 10.14 4.287c3.67-23.416-.026-39.34-12.687-53.765C203.226 7.625 178.046.816 145.823.816H52.295C45.71.816 40.108 5.61 39.076 12.11L.136 259.068c-.774 4.878 2.997 9.282 7.925 9.282h57.744L95.888 77.58a11.72 11.72 0 0 1 6.509-8.74"/><path fill="#179BD7" d="M228.897 82.749c-12.328 63.32-54.53 85.221-108.429 85.221H93.024c-6.584 0-12.145 4.795-13.168 11.296L61.817 293.621c-.674 4.262 2.622 8.124 6.934 8.124h48.67a11.71 11.71 0 0 0 11.563-9.88l.474-2.48l9.173-58.136l.591-3.213a11.71 11.71 0 0 1 11.562-9.88h7.284c47.147 0 84.064-19.154 94.852-74.55c4.503-23.15 2.173-42.478-9.739-56.054c-3.613-4.112-8.1-7.508-13.327-10.28c-.283 1.79-.59 3.604-.957 5.477"/><path fill="#222D65" d="M216.952 72.128a90 90 0 0 0-5.818-1.49a110 110 0 0 0-6.177-1.174c-7.408-1.199-15.5-1.765-24.19-1.765h-73.309a11.6 11.6 0 0 0-5.053 1.149a11.68 11.68 0 0 0-6.51 8.74l-15.582 98.798l-.45 2.88c1.025-6.501 6.585-11.296 13.17-11.296h27.444c53.898 0 96.1-21.892 108.428-85.221c.367-1.873.675-3.688.958-5.477q-4.682-2.47-10.14-4.279a83 83 0 0 0-2.77-.865"/>'
		. '</svg></svg>';

	$svgs = array(
		'stripe'        => $stripe,
		'paypal'        => $paypal,
		'card'          => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#1e293b"/><rect x="4.5" y="7" width="15" height="10" rx="1.75" fill="#fff"/><rect x="4.5" y="9.25" width="15" height="2.25" fill="#334155"/><rect x="6.25" y="13.5" width="4.5" height="1.5" rx="0.4" fill="#94a3b8"/></svg>',
		'bank_transfer' => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#334155"/><path fill="#fff" d="M12 5.5L19 9v1.5H5V9l7-3.5zm-5 6h1.75v4.25H7V11.5zm3.25 0H12v4.25h-1.75V11.5zm3.25 0h1.75v4.25H13.5V11.5zm3.25 0H18.5v4.25H16.75V11.5zM5.5 17.25h13V19h-13v-1.75z"/></svg>',
		'cash'          => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#15803d"/><rect x="4.75" y="7.5" width="14.5" height="9" rx="1.5" fill="#fff"/><circle cx="12" cy="12" r="2.35" fill="none" stroke="#15803d" stroke-width="1.5"/><circle cx="7.35" cy="12" r="0.9" fill="#86efac"/><circle cx="16.65" cy="12" r="0.9" fill="#86efac"/></svg>',
		'check'         => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#475569"/><rect x="4.75" y="7" width="14.5" height="10" rx="1.25" fill="#fff"/><path fill="none" stroke="#475569" stroke-width="1.25" stroke-linecap="round" d="M7 10h6.5M7 12.5h10M7 15h4"/><path fill="none" stroke="#16a34a" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" d="M14.2 14.1l1.35 1.35 2.55-2.7"/></svg>',
		'manual'        => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#64748b"/><path fill="#fff" d="M14.85 6.35a1.6 1.6 0 0 1 2.26 2.26l-.7.7-2.26-2.26.7-.7zm-1.41 1.41l2.26 2.26-5.66 5.66H7.78v-2.26l5.66-5.66z"/></svg>',
		'gift_card'     => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#be185d"/><path fill="#fff" d="M7 10.25h10c.7 0 1.25.55 1.25 1.25v6c0 .7-.55 1.25-1.25 1.25H7c-.7 0-1.25-.55-1.25-1.25v-6c0-.7.55-1.25 1.25-1.25zm4.25 0v8.5h1.5v-8.5h-1.5zM5.75 12.5h12.5v1.5H5.75v-1.5zm6.25-2.25c-1.15-1.7-2.85-1.85-2.85-.75 0 .7.7 1.15 1.45 1.6.35.2.85.45 1.4.7.55-.25 1.05-.5 1.4-.7.75-.45 1.45-.9 1.45-1.6 0-1.1-1.7-.95-2.85.75z"/></svg>',
		'other'         => '<svg class="cp-pr-method-icon__svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect width="24" height="24" rx="6" fill="#94a3b8"/><circle cx="8" cy="12" r="1.35" fill="#fff"/><circle cx="12" cy="12" r="1.35" fill="#fff"/><circle cx="16" cy="12" r="1.35" fill="#fff"/></svg>',
	);

	if ( ! isset( $svgs[ $m ] ) ) {
		$svgs[ $m ] = $svgs['other'];
	}

	return '<span class="cp-pr-method-icon cp-pr-method-icon--' . esc_attr( $m ) . '">' . $svgs[ $m ] . '</span>';
}

/**
 * A Y-m-d date from the request, or '' when it isn't one.
 *
 * @param string $s Raw date string.
 * @return string Y-m-d or empty if invalid.
 */
function mankai_portal_admin_finance_pr_sanitize_ymd( $s ) {
	$s = sanitize_text_field( (string) $s );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ) {
		return '';
	}
	$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $s, wp_timezone() );
	return $dt ? $s : '';
}

/**
 * Invoice account CPTs used to resolve client → entity IDs for filters.
 *
 * @return string[]
 */
function mankai_portal_admin_finance_pr_invoice_entity_types() {
	$types = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT ) {
		$types[] = MANKAI_PORTAL_SESSION_CPT;
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT && post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		$types[] = MANKAI_PORTAL_INVOICE_CPT;
	}
	return array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
}

/**
 * Entity post IDs for a client filter (meta client_user_id on invoice accounts).
 *
 * @param int $client_id 0 = unassigned, >0 = user id, -1 = skip filter (all).
 * @return int[]|null Null means no filter; empty array means no matches.
 */
function mankai_portal_admin_finance_pr_entity_ids_for_client( $client_id ) {
	$client_id = (int) $client_id;
	if ( $client_id < 0 ) {
		return null;
	}

	$types = mankai_portal_admin_finance_pr_invoice_entity_types();
	if ( empty( $types ) ) {
		return array();
	}

	$post_type_arg = count( $types ) === 1 ? $types[0] : $types;

	if ( 0 === $client_id ) {
		$args = array(
			'post_type'              => $post_type_arg,
			'post_status'            => 'publish',
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'compare' => 'NOT EXISTS',
				),
			),
		);
		if ( function_exists( 'mankai_portal_query_all_post_ids' ) ) {
			return mankai_portal_query_all_post_ids( $args, 500, 5000 );
		}
		$args['posts_per_page'] = 500;
		$args['fields']         = 'ids';
		$q                      = new WP_Query( $args );
		return array_map( 'absint', (array) $q->posts );
	}

	$args = array(
		'post_type'              => $post_type_arg,
		'post_status'            => 'publish',
		'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'meta_query'             => array(
			array(
				'key'     => 'mankai_client_user_id',
				'value'   => (string) $client_id,
				'compare' => '=',
			),
		),
	);
	if ( function_exists( 'mankai_portal_query_all_post_ids' ) ) {
		return mankai_portal_query_all_post_ids( $args, 500, 5000 );
	}
	$args['posts_per_page'] = 500;
	$args['fields']         = 'ids';
	$q                      = new WP_Query( $args );
	return array_map( 'absint', (array) $q->posts );
}

/**
 * Map a raw payment status slug to a Desktop V2 status-pill variant.
 *
 * Variant names align with the V2 design system catalogued in
 * docs/V2-EXEC-DESIGN-SYSTEM.md §2 and the soft/solid token families
 * in assets/css/desktop/_foundation.css §5. Renderers wrap the
 * status label in a pill carrying the V2 variant + solid emphasis
 * (success/danger/info get solid; warning/neutral stay soft).
 *
 * Statuses come from mankai_portal_admin_finance_pr_payment_status_label():
 * completed | pending | processing | failed | refunded | cancelled | canceled.
 *
 * @param string $status Raw payment status slug.
 * @return string Variant: success | warning | danger | info | neutral.
 */
function mankai_payment_status_to_v2_variant( $status ) {
	$map = array(
		'completed'  => 'success',
		'pending'    => 'warning',
		'processing' => 'info',
		'failed'     => 'danger',
		'refunded'   => 'neutral',
		'cancelled'  => 'danger',
		'canceled'   => 'danger',
	);
	$key = sanitize_key( (string) $status );
	return isset( $map[ $key ] ) ? $map[ $key ] : 'neutral';
}

/**
 * The hidden fields a per-control GET form carries so the other filters stay, in the order the form prints them
 * (the browser screen's search form carries the same).
 *
 * @param array $fa      Filter args (same shape as $fpr_filters_args).
 * @param array $exclude Param names to omit (the control that owns this form).
 * @return array<string,string> Name => value.
 */
function mankai_portal_admin_payment_records_filter_carry_pairs( array $fa, array $exclude = array() ) {
	$portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE;
	$pairs  = array();
	if ( ! $portal && ! in_array( 'page', $exclude, true ) ) {
		$pairs['page'] = 'cp-ledger-portal-payment-records';
	}

	$search = (string) ( $fa['search'] ?? '' );
	if ( '' !== $search ) {
		$pairs['cp_pr_search'] = $search;
	}
	$df = (string) ( $fa['df_in'] ?? '' );
	if ( '' !== $df ) {
		$pairs['cp_pr_df'] = $df;
	}
	$dt = (string) ( $fa['dt_in'] ?? '' );
	if ( '' !== $dt ) {
		$pairs['cp_pr_dt'] = $dt;
	}
	$dsrc = (string) ( $fa['dsrc'] ?? 'post' );
	if ( 'post' !== $dsrc && '' !== $dsrc ) {
		$pairs['cp_pr_dsrc'] = $dsrc;
	}
	$client_id = (int) ( $fa['client_id'] ?? -1 );
	if ( $client_id >= 0 ) {
		$pairs['cp_pr_client'] = (string) $client_id;
	}
	$status = (string) ( $fa['status_in'] ?? '' );
	if ( '' !== $status ) {
		$pairs['cp_pr_status'] = $status;
	}
	$method = (string) ( $fa['method_in'] ?? '' );
	if ( '' !== $method ) {
		$pairs['cp_pr_method'] = $method;
	}
	$entity = (int) ( $fa['entity_in'] ?? 0 );
	if ( $entity > 0 ) {
		$pairs['cp_pr_entity'] = (string) $entity;
	}

	return array_diff_key( $pairs, array_flip( array_diff( $exclude, array( 'page' ) ) ) );
}
