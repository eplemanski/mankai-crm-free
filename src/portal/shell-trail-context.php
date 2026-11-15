<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out the parent route and the record ID for a trail from the route and the request.
 *
 * @param string $route_key    Current route.
 * @param string $parent_route Parent route found so far, or an empty string.
 * @param int    $here_id      Record ID found so far.
 * @return array{parent:string,here_id:int} Parent route and record ID.
 */
function mankai_portal_resolve_shell_trail_parent( $route_key, $parent_route, $here_id ) {
	if ( 'quote_view' === $route_key ) {
		$quote_id = mankai_request_get_int( 'quote_id' );
		if ( $quote_id < 1 ) {
			$quote_id = $here_id;
		}
		if ( $quote_id > 0 ) {
			$here_id = $quote_id;
			if ( '' === $parent_route ) {
				$parent_route = 'quotes';
			}
		}
	}

	// Invoice view lives on the billing URL with an entity selected.
	if ( '' === $parent_route && 'billing' === $route_key && $here_id > 0 ) {
		$parent_route = 'billing';
	}

	// Print-order record lives on the print-shop URL.
	if ( '' === $parent_route && 'print_shop' === $route_key ) {
		$print_id = mankai_request_get_int( 'cp_print_order' );
		if ( $print_id > 0 ) {
			$parent_route = 'print_shop';
			$here_id      = $print_id;
		}
	}

	// Document review/sign lives on the leftover documents URL.
	if ( '' === $parent_route && 'documents' === $route_key ) {
		$doc_project  = mankai_request_get_int( 'cp_doc_project' );
		$doc_instance = mankai_request_get_key( 'cp_doc_instance' );
		if ( $doc_project < 1 ) {
			$doc_project = $here_id;
		}
		if ( $doc_project > 0 && '' !== $doc_instance ) {
			$parent_route = 'sessions';
			$here_id      = $doc_project;
		}
	}

	// Gallery view is a tool page: Close back to the session when one is linked.
	if ( '' === $parent_route && 'gallery_view' === $route_key ) {
		$parent_route = 'sessions';
	}

	return array(
		'parent'  => $parent_route,
		'here_id' => $here_id,
	);
}

/**
 * Returns the action label shown in the header trail for a record page.
 *
 * @param string $route_key Current route.
 * @param int    $here_id   Record ID.
 * @return string Label, or an empty string when the route has no action label.
 */
function mankai_portal_get_shell_trail_here_label( $route_key, $here_id ) {
	$here_lbl = '';

	// Header titles describe the action, never the session or document name.
	if ( 'documents' === $route_key && $here_id > 0 && mankai_portal_user_can_access_session( get_current_user_id(), $here_id ) ) {
		$doc_instance = mankai_request_get_key( 'cp_doc_instance' );
		if ( '' !== $doc_instance ) {
			$here_lbl = __( 'Sign your contract', 'mankai-crm' );
			if ( function_exists( 'mankai_portal_doc_get_instance' ) && function_exists( 'mankai_portal_doc_is_signed' ) ) {
				$inst = mankai_portal_doc_get_instance( $here_id, $doc_instance );
				if ( is_array( $inst ) && mankai_portal_doc_is_signed( $inst ) ) {
					$here_lbl = __( 'View contract', 'mankai-crm' );
				}
			}
		}
	} elseif ( 'questionnaire_fill' === $route_key ) {
		if ( $here_id < 1 ) {
			$here_id = mankai_request_get_int( 'id' );
		}
		$q_done   = $here_id > 0 && function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
			&& mankai_portal_is_session_questionnaire_done_for_ui( $here_id );
		$here_lbl = $q_done
			? __( 'View questionnaire', 'mankai-crm' )
			: __( 'Complete questionnaire', 'mankai-crm' );
	} elseif ( 'billing' === $route_key && $here_id > 0 && mankai_portal_billing_record_is_viewable( $here_id, get_current_user_id() ) ) {
		if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $here_id ) ) {
			$here_lbl = __( 'Invoices', 'mankai-crm' );
		} else {
			$here_lbl = __( 'View invoice', 'mankai-crm' );
			$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
			if ( function_exists( 'mankai_portal_calc_remaining' ) && (float) mankai_portal_calc_remaining( $here_id ) > $tol ) {
				$here_lbl = __( 'Pay invoice', 'mankai-crm' );
			}
		}
	} elseif ( 'quote_view' === $route_key && ( $here_id < 1 || mankai_portal_user_can_view_quote( $here_id ) ) ) {
		$here_lbl = __( 'View quote', 'mankai-crm' );
		$quote    = ( $here_id > 0 && function_exists( 'mankai_quote_get' ) ) ? mankai_quote_get( $here_id ) : null;
		$q_status = is_array( $quote ) ? sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ) : '';
		if ( 'sent' === $q_status ) {
			$here_lbl = __( 'Review quote', 'mankai-crm' );
		}
	} elseif ( 'gallery_view' === $route_key ) {
		$here_lbl = __( 'View gallery', 'mankai-crm' );
	} elseif ( 'print_shop' === $route_key && $here_id > 0 ) {
		$here_lbl = __( 'View print order', 'mankai-crm' );
	} elseif ( 'session_view' === $route_key ) {
		$here_lbl = __( 'View session', 'mankai-crm' );
	}

	return $here_lbl;
}
