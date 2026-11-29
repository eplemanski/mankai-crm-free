<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether documents hub and signing should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_docs_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * The [mankai_all_documents] shortcode: one document's signing view when the address names it
 * (cp_doc_project, cp_doc_instance); nothing otherwise.
 *
 * @return string
 */
function mankai_portal_shortcode_all_documents() {
	mankai_portal_set_active_route_hint( 'documents' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$view_project  = mankai_request_get_int( 'cp_doc_project' );
	$view_instance = mankai_request_get_key( 'cp_doc_instance' );

	if ( $view_project && '' !== $view_instance ) {
		return mankai_portal_render_document_signing_view( $view_project, $view_instance );
	}

	return '';
}

/**
 * Human-readable type pill for a rendered document instance (from template category).
 *
 * @param array<string, mixed> $inst Instance row from project_documents meta.
 * @return string
 */
function mankai_portal_hub_get_type_label_for_instance( array $inst ) {
	$cat = sanitize_key( (string) ( $inst['category'] ?? '' ) );
	if ( '' === $cat ) {
		return __( 'Document', 'mankai-crm' );
	}
	if ( function_exists( 'mankai_portal_doc_get_categories' ) ) {
		$cats = mankai_portal_doc_get_categories();
		if ( isset( $cats[ $cat ] ) && '' !== (string) $cats[ $cat ] ) {
			return sanitize_text_field( (string) $cats[ $cat ] );
		}
	}
	return ucwords( str_replace( '_', ' ', $cat ) );
}

/**
 * Collect quote rows for the documents hub (same visibility as legacy quotes list).
 *
 * @param int $user_id User ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_hub_collect_quotes( $user_id ) {
	$user_id   = absint( $user_id );
	$items     = array();
	$quotes    = function_exists( 'mankai_quote_get_for_user' ) ? mankai_quote_get_for_user( $user_id, 80 ) : array();
	$visible   = array( 'sent', 'changes_requested', 'approved', 'declined' );
	$view_base = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'quote_view' ) : '';

	$status_labels = array(
		'sent'              => array(
			'label' => __( 'Awaiting Response', 'mankai-crm' ),
			'class' => 'cp-pill cp-pill--active',
		),
		'changes_requested' => array(
			'label' => __( 'Changes Requested', 'mankai-crm' ),
			'class' => 'cp-pill cp-pill--pending',
		),
		'approved'          => array(
			'label' => __( 'Approved', 'mankai-crm' ),
			'class' => 'cp-pill cp-pill--confirmed',
		),
		'declined'          => array(
			'label' => __( 'Declined', 'mankai-crm' ),
			'class' => 'cp-pill cp-pill--draft',
		),
	);

	foreach ( (array) $quotes as $q ) {
		if ( ! is_object( $q ) || empty( $q->ID ) ) {
			continue;
		}
		$status = get_post_meta( $q->ID, 'mankai_quote_status', true );
		if ( ! in_array( $status, $visible, true ) ) {
			continue;
		}
		$ts = strtotime( $q->post_date );
		if ( ! $ts ) {
			$ts = time();
		}
		$meta  = get_post_meta( $q->ID );
		$mv    = function ( $key ) use ( $meta ) {
			return $meta[ mankai_portal_meta_key( $key ) ][0] ?? '';
		};
		$total = function_exists( 'mankai_quote_format_currency' )
			? mankai_quote_format_currency( $mv( 'total_price' ), $mv( 'currency' ) ? $mv( 'currency' ) : mankai_portal_get_default_currency() )
			: '';
		$si    = $status_labels[ $status ] ?? array(
			'label' => mankai_get_quote_status_label( (string) $status ),
			'class' => 'cp-pill',
		);
		$title = sanitize_text_field( (string) ( $q->post_title ? $q->post_title : _x( 'Quote', 'price quote document', 'mankai-crm' ) ) );
		$url   = $view_base ? add_query_arg( 'quote_id', absint( $q->ID ), $view_base ) : '#';

		$items[] = array(
			'kind'        => 'quote',
			'ts'          => $ts,
			'title'       => $title,
			'subtitle'    => $total ? $total : _x( 'Quote', 'price quote document', 'mankai-crm' ),
			'type_label'  => _x( 'Quote', 'price quote document', 'mankai-crm' ),
			'badge'       => $si['label'],
			'badge_class' => $si['class'],
			'url'         => $url,
			'action'      => __( 'View', 'mankai-crm' ),
		);
	}

	return $items;
}

/**
 * Photographer mode: session-based document hub items.
 *
 * @param int $user_id User ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_hub_collect_docs_photographer( $user_id ) {
	$items       = array();
	$user_id     = absint( $user_id );
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	// Newest first, sessions with no date yet included (ordering by the date meta would leave them out); the page
	// sorts the documents by their own dates.
	$sessions_query = new WP_Query(
		array(
			'post_type'      => $session_cpt,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'meta_query'     => array(
				array(
					'key'   => 'mankai_client_user_id',
					'value' => $user_id,
					'type'  => 'NUMERIC',
				),
			),
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	foreach ( $sessions_query->posts as $sess_post ) {
		$session_id = absint( $sess_post->ID );
		$sess_title = $sess_post->post_title ? sanitize_text_field( $sess_post->post_title ) : sprintf(
			/* translators: %d: session ID */
			__( 'Session #%d', 'mankai-crm' ),
			$session_id
		);
		$sess_date = (string) get_post_meta( $session_id, 'mankai_session_date', true );
		$sess_ts   = $sess_date ? strtotime( $sess_date ) : strtotime( (string) $sess_post->post_modified );

		$instances = function_exists( 'mankai_portal_doc_get_project_instances' )
			? mankai_portal_doc_get_project_instances( $session_id )
			: array();

		foreach ( (array) $instances as $inst ) {
			$inst_title  = sanitize_text_field( (string) ( $inst['title'] ?? __( 'Document', 'mankai-crm' ) ) );
			$instance_id = sanitize_key( (string) ( $inst['instance_id'] ?? '' ) );
			$is_signed   = function_exists( 'mankai_portal_doc_is_signed' ) && mankai_portal_doc_is_signed( $inst );
			$view_url    = function_exists( 'mankai_portal_doc_get_view_url' )
				? mankai_portal_doc_get_view_url( $session_id, $instance_id )
				: '#';

			$raw_ts = (string) ( $inst['rendered_at'] ?? $inst['signed_at'] ?? '' );
			$ts     = $raw_ts ? strtotime( $raw_ts ) : ( $sess_ts ? $sess_ts : time() );

			$badge = $is_signed ? __( 'Signed', 'mankai-crm' ) : __( 'Needs Signature', 'mankai-crm' );
			$cls   = $is_signed ? 'cp-pill cp-pill--signed' : 'cp-pill cp-pill--needs_signature';
			$sub   = $sess_date
				? sprintf(
					/* translators: 1: session title, 2: formatted date */
					__( '%1$s - %2$s', 'mankai-crm' ),
					$sess_title,
					mankai_portal_client_date_wall( 'long', strtotime( $sess_date ) )
				)
				: $sess_title;
			$type = mankai_portal_hub_get_type_label_for_instance( $inst );

			$items[] = array(
				'kind'        => 'doc',
				'ts'          => $ts,
				'title'       => $inst_title,
				'subtitle'    => $sub,
				'type_label'  => $type,
				'badge'       => $badge,
				'badge_class' => $cls,
				'url'         => $view_url,
				'action'      => $is_signed ? __( 'View', 'mankai-crm' ) : __( 'Review & Sign', 'mankai-crm' ),
			);
		}
	}

	wp_reset_postdata();

	return $items;
}

/**
 * Unified documents + quotes hub (card grid, intermingled by date).
 *
 * @param string $route_key Portal route key for shell wrapping.
 * @return string
 */
function mankai_portal_render_unified_documents_hub( $route_key = 'documents' ) {
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$route_key       = sanitize_key( (string) $route_key );
	$is_quotes_route = ( 'quotes' === $route_key );

	$user_id = get_current_user_id();
	$items   = mankai_portal_hub_collect_quotes( $user_id );

	if ( ! $is_quotes_route ) {
		$items = array_merge( $items, mankai_portal_hub_collect_docs_photographer( $user_id ) );
	}

	usort(
		$items,
		static function ( $a, $b ) {
			return (int) ( $b['ts'] ?? 0 ) <=> (int) ( $a['ts'] ?? 0 );
		}
	);

	$is_photo = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	if ( $is_quotes_route ) {
		$page_title   = __( 'Quotes', 'mankai-crm' );
		$page_note    = __( 'Your quotes and proposals - newest first.', 'mankai-crm' );
		$empty_title  = __( 'No quotes yet', 'mankai-crm' );
		$empty_body   = __( 'When a quote is shared with you, it will appear here.', 'mankai-crm' );
		$page_classes = 'cp-documents-page cp-quotes-list-page';
	} else {
		$page_title   = __( 'Documents', 'mankai-crm' );
		$page_note    = $is_photo
			? __( 'Quotes, contracts, and forms for your sessions - newest first.', 'mankai-crm' )
			: __( 'Quotes, contracts, and forms - newest first.', 'mankai-crm' );
		$empty_title  = __( 'Nothing here yet', 'mankai-crm' );
		$empty_body   = __( 'When quotes or documents are shared with you, they will appear here.', 'mankai-crm' );
		$page_classes = 'cp-documents-page';
	}

	if ( mankai_portal_docs_is_pwa_surface() ) {
		$page_classes .= ' cp-documents-page--pwa';
	}

	$html  = '<div class="' . esc_attr( $page_classes ) . '">';
	$html .= '<div class="cp-page-head">';
	$html .= '<h2 class="cp-section-title cp-page-title">' . esc_html( $page_title ) . '</h2>';
	$html .= '<p class="cp-muted cp-page-note">' . esc_html( $page_note ) . '</p>';
	$html .= '</div>';

	if ( empty( $items ) ) {
		$html .= '<div class="cp-card"><div class="cp-empty-state">';
		if ( function_exists( 'mankai_illust_markup' ) ) {
			$html .= mankai_illust_markup( 'contract-pending', array( 'placement' => 'empty' ) );
		} else {
			$html .= '<span class="cp-empty-state__icon"><svg viewBox="0 0 24 24" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>';
		}
		$html .= '<h3>' . esc_html( $empty_title ) . '</h3>';
		$html .= '<p>' . esc_html( $empty_body ) . '</p>';
		$html .= '</div></div>';
		$html .= '</div>';
		return mankai_portal_wrap_portal( $html, 0, $route_key );
	}

	$html .= '<div class="cp-doc-hub-grid">';
	foreach ( $items as $row ) {
		$kind = sanitize_key( (string) ( $row['kind'] ?? 'doc' ) );
		$url  = esc_url( (string) ( $row['url'] ?? '#' ) );
		$ext  = ! empty( $row['external'] );
		$ac   = sanitize_text_field( (string) ( $row['action'] ?? __( 'View', 'mankai-crm' ) ) );

		$icon = 'quote' === $kind ? 'dashicons-media-text' : 'dashicons-media-document';

		$html    .= '<a class="cp-doc-hub-card" href="' . $url . '"' . ( $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>';
		$html    .= '<span class="cp-doc-hub-card__icon" aria-hidden="true"><span class="dashicons ' . esc_attr( $icon ) . '"></span></span>';
		$html    .= '<span class="cp-doc-hub-card__body">';
		$html    .= '<span class="cp-doc-hub-card__pills">';
		$type_lbl = sanitize_text_field( (string) ( $row['type_label'] ?? '' ) );
		if ( '' !== $type_lbl ) {
			$html .= '<span class="cp-doc-hub-card__pill cp-doc-hub-card__pill--type"><span class="cp-pill cp-pill--doc-type">' . esc_html( $type_lbl ) . '</span></span>';
		}
		$html .= '<span class="cp-doc-hub-card__pill cp-doc-hub-card__pill--status"><span class="' . esc_attr( mankai_portal_sanitize_class_list( (string) ( $row['badge_class'] ?? 'cp-pill' ) ) ) . '">' . esc_html( (string) ( $row['badge'] ?? '' ) ) . '</span></span>';
		$html .= '</span>';
		$html .= '<span class="cp-doc-hub-card__title">' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</span>';
		$html .= '<span class="cp-doc-hub-card__subtitle">' . esc_html( (string) ( $row['subtitle'] ?? '' ) ) . '</span>';
		$html .= '<span class="cp-doc-hub-card__cta">' . esc_html( $ac ) . ' <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></span>';
		$html .= '</span>';
		$html .= '</a>';
	}
	$html .= '</div>';
	$html .= '</div>';

	return mankai_portal_wrap_portal( $html, 0, $route_key );
}


// ====== DOCUMENT SIGNING / VIEWING ======

/**
 * One document for its client: the letter as it reads now (mankai_portal_doc_signing_content()), then the
 * signing panel with its script, or the receipt once signed.
 *
 * @param int    $project_id  Session the document belongs to.
 * @param string $instance_id Document instance.
 * @return string
 */
function mankai_portal_render_document_signing_view( $project_id, $instance_id ) {
	$project_id  = absint( $project_id );
	$instance_id = sanitize_key( $instance_id );
	$user_id     = get_current_user_id();
	$user        = wp_get_current_user();

	$client_id = absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) );
	if ( $client_id !== $user_id && ! current_user_can( 'manage_options' ) ) {
		$html  = '<div class="cp-documents-page cp-dv">';
		$html .= '<header class="cp-dv-intro">';
		$html .= '<h1 class="cp-dv-title">' . esc_html__( 'Access denied', 'mankai-crm' ) . '</h1>';
		$html .= '<p class="cp-dv-lead">' . esc_html__( 'You do not have access to this document. Please contact support if you need help.', 'mankai-crm' ) . '</p>';
		$html .= '</header></div>';
		return mankai_portal_wrap_portal( $html, $project_id, 'documents' );
	}

	$instance = function_exists( 'mankai_portal_doc_get_instance' )
		? mankai_portal_doc_get_instance( $project_id, $instance_id )
		: null;

	if ( ! $instance ) {
		$html  = '<div class="cp-documents-page cp-dv">';
		$html .= '<header class="cp-dv-intro">';
		$html .= '<h1 class="cp-dv-title">' . esc_html__( 'Document not found', 'mankai-crm' ) . '</h1>';
		$html .= '<p class="cp-dv-lead">' . esc_html__( 'We could not find this document. It may have been removed.', 'mankai-crm' ) . '</p>';
		$html .= '</header></div>';
		return mankai_portal_wrap_portal( $html, $project_id, 'documents' );
	}

	$shown         = mankai_portal_doc_signing_content( $project_id, $instance ); // Exactly what the signature's fingerprint covers.
	$doc_title     = '' !== $shown['title'] ? $shown['title'] : __( 'Document', 'mankai-crm' );
	$is_signed     = function_exists( 'mankai_portal_doc_is_signed' ) && mankai_portal_doc_is_signed( $instance );
	$rendered_at   = $instance['rendered_at'] ?? '';
	$raw_title     = get_the_title( $project_id );
	$project_title = sanitize_text_field(
		(string) ( $raw_title ? $raw_title : sprintf(
			/* translators: %d: linked record ID */
			__( 'Record #%d', 'mankai-crm' ),
			$project_id
		) )
	);
	$type_label = function_exists( 'mankai_portal_hub_get_type_label_for_instance' )
		? mankai_portal_hub_get_type_label_for_instance( $instance )
		: __( 'Document', 'mankai-crm' );

	$settings    = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell       = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	$studio      = function_exists( 'mankai_portal_get_resolved_shell_brand_text' )
		? (string) mankai_portal_get_resolved_shell_brand_text( $shell )
		: sanitize_text_field( (string) ( $shell['brand_text'] ?? get_bloginfo( 'name' ) ) );
	$logo_url    = function_exists( 'mankai_portal_get_client_logo_url' )
		? (string) mankai_portal_get_client_logo_url( 'light' )
		: (string) ( $shell['logo_url'] ?? '' );
	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$pdf_url     = ( function_exists( 'mankai_portal_doc_pdf_url' ) )
		? (string) mankai_portal_doc_pdf_url( $project_id, $instance_id )
		: '';

	// Only a session has a portal page to go back to; anything else falls
	// through to the generic destination below.
	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $project_id );
	if ( $is_session && function_exists( 'mankai_portal_hub_return_url' ) ) {
		$docs_url = mankai_portal_hub_return_url( 'documents', $project_id );
		$back_lbl = __( '← Back to session', 'mankai-crm' );
	} else {
		$docs_url = function_exists( 'mankai_portal_documents_archive_redirect_url' )
			? mankai_portal_documents_archive_redirect_url()
			: home_url( '/account/sessions/' );
		$back_lbl = __( '← Go back', 'mankai-crm' );
	}

	$nonce    = wp_create_nonce( 'mankai_portal_doc_sign' );
	$ajax_url = admin_url( 'admin-ajax.php' );
	$dl_html  = '<a class="cp-dv-dl" href="' . esc_url( '' !== $pdf_url ? $pdf_url : '#' ) . '" aria-label="' . esc_attr__( 'Download', 'mankai-crm' ) . '" title="' . esc_attr__( 'Download', 'mankai-crm' ) . '"';
	if ( '' === $pdf_url ) {
		$dl_html .= ' onclick="window.print();return false;"';
	}
	$dl_html .= '>';
	$dl_html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
	$dl_html .= '</a>';
	$is_pwa   = mankai_portal_docs_is_pwa_surface();
	$sent_lbl = '';
	if ( $rendered_at ) {
		$sent_lbl = sprintf(
			/* translators: %s: formatted date */
			__( 'Sent %s', 'mankai-crm' ),
			mankai_portal_client_date_wall( 'long', strtotime( $rendered_at ) )
		);
	}
	$html  = '<div class="cp-documents-page cp-doc-sign-view cp-dv' . ( $is_pwa ? ' cp-doc-sign-view--pwa' : '' ) . '" data-cp-dv data-signed="' . ( $is_signed ? '1' : '0' ) . '">';
	$html .= '<div class="cp-doc-sign-page-back">';
	$html .= mankai_portal_render_back_link(
		esc_html( $back_lbl ),
		$docs_url,
		array(
			'wrap'   => false,
			'return' => true,
		)
	);
	$html .= '</div>';

	$html .= '<header class="cp-dv-intro cp-doc-sign-header">';
	$html .= '<div class="cp-doc-sign-header__info">';
	$html .= '<h1 class="cp-dv-title cp-section-title cp-page-title">' . esc_html( $doc_title ) . '</h1>';
	$html .= '</div></header>';

	$html .= '<article class="cp-dv-sheet">';
	$html .= '<section class="cp-dv-doc">';
	$html .= '<header class="cp-dv-doc-top">';
	$html .= '<div class="cp-dv-from">';
	if ( $logo_url ) {
		$html .= '<img src="' . esc_url( $logo_url ) . '" alt="" width="34" height="34" />';
	} else {
		$html .= '<b aria-hidden="true"></b>';
	}
	$html .= '<div class="cp-dv-from-copy"><strong>' . esc_html( $studio ? $studio : get_bloginfo( 'name' ) ) . '</strong>';
	$html .= '<small>' . esc_html( $project_title ) . '</small>';
	$html .= '</div></div>';
	$html .= '<div class="cp-dv-meta">';
	$html .= '<span class="cp-dv-meta-kicker cp-pill">' . esc_html( $type_label ) . '</span>';
	$html .= '<div class="cp-dv-meta-copy">';
	$html .= '<span class="cp-dv-meta-status">' . esc_html( $is_signed ? __( 'Signed', 'mankai-crm' ) : __( 'Needs your signature', 'mankai-crm' ) ) . '</span>';
	if ( $sent_lbl ) {
		$html .= '<small>' . esc_html( $sent_lbl ) . '</small>';
	}
	$html .= '</div></div></header>';

	$body_html_out = function_exists( 'mankai_portal_doc_format_body_html' ) ? mankai_portal_doc_format_body_html( $shown['body_html'] ) : $shown['body_html'];
	$html         .= '<div class="cp-doc-sign-body">' . wp_kses_post( $body_html_out ) . '</div>';
	$html         .= '</section>';

	if ( $is_signed ) {
		$signed_ts    = ! empty( $instance['signed_at'] ) ? strtotime( $instance['signed_at'] ) : false;
		$signed_date  = $signed_ts ? mankai_portal_client_date_wall( 'long', $signed_ts ) . ' ' . mankai_portal_client_date_wall( 'time', $signed_ts ) : '';
		$signer_name  = sanitize_text_field( (string) ( $instance['signature'] ?? '' ) );
		$signer_email = sanitize_text_field( (string) ( mankai_portal_doc_with_booking_evidence( $project_id, $instance )['signer_email'] ?? '' ) ); // Read through from the booking copy of the same signing.

		$html .= '<aside class="cp-dv-panel cp-dv-panel--signed">';
		$html .= $dl_html;
		$html .= '<div class="cp-dv-panel-head">';
		$html .= '<span class="cp-dv-signed-mark" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>';
		$html .= '<div class="cp-dv-panel-head__copy">';
		$html .= '<p class="cp-dv-panel-kicker">' . esc_html__( 'Signed', 'mankai-crm' ) . '</p>';
		$html .= '<div class="cp-doc-sign-receipt__title">' . esc_html__( 'Document signed', 'mankai-crm' ) . '</div>';
		$html .= '</div></div>';
		$html .= '<div class="cp-doc-sign-receipt">';
		$html .= '<p class="cp-doc-sign-receipt__detail"><span>' . esc_html__( 'Signed by', 'mankai-crm' ) . '</span><b>' . esc_html( $signer_name ) . '</b></p>';
		if ( $signer_email ) {
			$html .= '<p class="cp-doc-sign-receipt__detail"><span>' . esc_html__( 'Email', 'mankai-crm' ) . '</span><b>' . esc_html( $signer_email ) . '</b></p>';
		}
		if ( $signed_date ) {
			$html .= '<p class="cp-doc-sign-receipt__detail"><span>' . esc_html__( 'Date', 'mankai-crm' ) . '</span><b>' . esc_html( $signed_date ) . '</b></p>';
		}
		$html .= '</div></aside>';
	} else {
		$default_name = esc_attr( $user->display_name ? $user->display_name : '' );
		$html        .= '<aside class="cp-dv-panel cp-dv-panel--sign cp-doc-sign-action" id="cpDocSignBlock">';
		$html        .= $dl_html;
		$html        .= '<div class="cp-dv-panel-head">';
		$html        .= '<p class="cp-dv-panel-kicker">' . esc_html__( 'Your signature', 'mankai-crm' ) . '</p>';
		$html        .= '<h3 class="cp-doc-sign-action__title">' . esc_html__( 'Sign this document', 'mankai-crm' ) . '</h3>';
		$html        .= '<p class="cp-doc-sign-action__sub">' . esc_html__( 'Type your full name and confirm below. That is your signature.', 'mankai-crm' ) . '</p>';
		$html        .= '</div>';
		$html        .= '<div class="cp-dv-panel-form">';
		$html        .= '<div class="cp-dv-sign-row">';
		$html        .= '<label class="cp-dv-field-label" for="cpDocSignerName">' . esc_html__( 'Full legal name', 'mankai-crm' ) . '</label>';
		$html        .= '<div class="cp-dv-sign-name">';
		$html        .= '<input type="text" id="cpDocSignerName" class="cp-doc-sign-input" name="cp_doc_signer_name" size="1" placeholder="' . esc_attr__( 'Type your full legal name', 'mankai-crm' ) . '" value="' . $default_name . '" autocomplete="off" />';
		$html        .= '<button type="button" id="cpDocSignBtn" class="cp-doc-sign-submit" disabled>' . esc_html__( 'Sign document', 'mankai-crm' ) . '</button>';
		$html        .= '</div>';
		$html        .= '</div>';
		$html        .= '<div class="cp-doc-sign-confirm">';
		$html        .= '<input type="checkbox" id="cpDocSignCheck" />';
		$html        .= '<label for="cpDocSignCheck">' . esc_html__( 'I have read this document in full and agree to the terms described above.', 'mankai-crm' ) . '</label>';
		$html        .= '</div>';
		$html        .= '<div id="cpDocSignMsg" class="cp-doc-sign-msg"></div>';
		$html        .= '</div></aside>';

		ob_start();
		mankai_portal_print_script_file(
			'mankai-portal-document-sign',
			'assets/js/portal-document-sign.js',
			array( 'mankaiDocSign' => mankai_portal_document_sign_script_data( $project_id, $instance_id, $nonce, $ajax_url, mankai_portal_doc_content_fingerprint( $project_id, $instance ) ) )
		);
		$html .= (string) ob_get_clean();
	}

	$html .= '</article>';

	$html .= '<p class="cp-dv-foot">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: message the studio link */
			__( 'Questions about this document? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Questions about this document? Get in touch with the studio.', 'mankai-crm' );
	}
	$html .= '</p>';

	$html .= '</div>';

	return mankai_portal_wrap_portal( $html, $project_id, 'documents' );
}

/**
 * Data for the signing view's script (assets/js/portal-document-sign.js): the record, the fingerprint of
 * the content shown (posted back with the signature, which is refused if the document changed since),
 * and the strings the script shows, translated here.
 *
 * @param int    $project_id  Record (session) the document belongs to.
 * @param string $instance_id Document instance.
 * @param string $nonce       mankai_portal_doc_sign nonce.
 * @param string $ajax_url    admin-ajax URL.
 * @param string $sha256      Content fingerprint (mankai_portal_doc_content_fingerprint()).
 * @return array<string, mixed>
 */
function mankai_portal_document_sign_script_data( $project_id, $instance_id, $nonce, $ajax_url, $sha256 = '' ) {
	return array(
		'nonce'      => $nonce,
		'projectId'  => (string) $project_id,
		'instanceId' => $instance_id,
		'ajaxUrl'    => $ajax_url,
		'sha256'     => (string) $sha256,
		'i18n'       => array(
			'confirmTitle'   => __( 'Sign document', 'mankai-crm' ),
			/* translators: %s: the name the client typed as their signature. */
			'confirmMessage' => __( 'You are about to sign this document as "%s". This action cannot be undone.', 'mankai-crm' ),
			'sign'           => __( 'Sign document', 'mankai-crm' ),
			'cancel'         => __( 'Cancel', 'mankai-crm' ),
			'signing'        => __( 'Signing…', 'mankai-crm' ),
			'signed'         => __( 'Document signed. Reloading...', 'mankai-crm' ),
			'failed'         => __( 'Signing failed.', 'mankai-crm' ),
			/* translators: %s: the browser's error message. */
			'networkError'   => __( 'Network error: %s', 'mankai-crm' ),
		),
	);
}
