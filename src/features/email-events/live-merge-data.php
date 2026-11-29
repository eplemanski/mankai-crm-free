<?php
/**
 * The live values of a studio email's merge tags: what the real record, or the context the caller
 * passed, says.
 *
 * Each helper is one part of mankai_portal_email_events_get_live_merge_data() (mankai-crm-email-events.php),
 * which calls them in this order and joins what they return. Values travel in one array, keyed by
 * the names the original function used for them.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The client user a merge data call is about: the record's owner, else the one the context names.
 *
 * @param array<string, mixed> $context    Event context.
 * @param int                  $project_id The record the email is about, or 0.
 * @return int User ID, or 0.
 */
function mankai_portal_email_events_live_user_id( array $context, $project_id ) {
	$user_id = 0;

	if ( $project_id ) {
		$user_id = mankai_portal_get_project_owner( $project_id );
	}
	if ( ! $user_id && ! empty( $context['client_user_id'] ) ) {
		$user_id = absint( $context['client_user_id'] );
	}
	return $user_id;
}

/**
 * The client's name and address and the record's name, from the user and the record, else the context.
 *
 * @param array<string, mixed> $context    Event context.
 * @param int                  $project_id The record the email is about, or 0.
 * @param int                  $user_id    The client user, or 0.
 * @return array{client_name: string, client_email: string, project_name: string}
 */
function mankai_portal_email_events_live_client_values( array $context, $project_id, $user_id ) {
	$user         = $user_id ? get_user_by( 'id', $user_id ) : null;
	$client_name  = $user && ! empty( $user->display_name ) ? (string) $user->display_name : '';
	$client_email = $user && ! empty( $user->user_email ) ? (string) $user->user_email : '';

	if ( ! $client_name && ! empty( $context['client_name'] ) ) {
		$client_name = sanitize_text_field( (string) $context['client_name'] );
	}
	if ( ! $client_email && ! empty( $context['client_email'] ) ) {
		$client_email = sanitize_email( (string) $context['client_email'] );
	}

	$project_name = $project_id ? get_the_title( $project_id ) : '';
	if ( ! $project_name && ! empty( $context['project_name'] ) ) {
		$project_name = sanitize_text_field( (string) $context['project_name'] );
	}

	return array(
		'client_name'  => $client_name,
		'client_email' => $client_email,
		'project_name' => $project_name,
	);
}

/**
 * The greeting line to use: the stored one, or a name-free hello when it needs a name no one knows.
 *
 * @param string               $greeting   The stored greeting, such as "Hey {{client_name}},".
 * @param array<string, mixed> $merge_data Resolved merge values.
 * @return string
 */
function mankai_portal_email_events_greeting_for_merge( $greeting, array $merge_data ) {
	$greeting = (string) $greeting;
	if ( false === strpos( $greeting, '{{client_name}}' ) || '' !== trim( (string) ( $merge_data['client_name'] ?? '' ) ) ) {
		return $greeting;
	}
	return _x( 'Hello,', 'email greeting used when the client name is not known', 'mankai-crm' );
}

/**
 * The context with the session and gallery values a caller did not supply filled in.
 *
 * @param array<string, mixed> $context Event context.
 * @return array<string, mixed> The context; a value the caller supplied always wins.
 */
function mankai_portal_email_events_live_backfill_context( array $context ) {
	// A4-07: back-fill session / gallery values for callers that only pass an
	// entity id (the workflow engine). A value the caller supplied always wins.
	foreach ( mankai_portal_email_events_derive_entity_context( $context ) as $d_key => $d_val ) {
		if ( empty( $context[ $d_key ] ) ) {
			$context[ $d_key ] = $d_val;
		}
	}
	return $context;
}

/**
 * The record's status, the amounts and the dates a money email prints.
 *
 * @param array<string, mixed> $context    Event context.
 * @param int                  $project_id The record the email is about, or 0.
 * @return array<string, mixed> project_status, status_label, currency, amount_due, remaining, paid, due_date and payment_date.
 */
function mankai_portal_email_events_live_billing_values( array $context, $project_id ) {
	$project_status = $project_id ? mankai_portal_get_project_status( $project_id ) : sanitize_text_field( (string) ( $context['project_status'] ?? '' ) );
	if ( '' === $project_status ) {
		$project_status = 'active';
	}
	$status_label = mankai_portal_get_project_status_label( $project_status );
	if ( ! empty( $context['status_label'] ) ) {
		$status_label = sanitize_text_field( (string) $context['status_label'] );
	}

	$currency = $project_id ? mankai_portal_get_currency( $project_id ) : sanitize_text_field( (string) ( $context['currency'] ?? mankai_portal_get_default_currency() ) );
	$currency = $currency ? strtoupper( $currency ) : mankai_portal_get_default_currency();

	$amount_due = isset( $context['amount_due'] ) ? mankai_portal_to_float( $context['amount_due'] ) : ( $project_id ? mankai_portal_calc_min_due( $project_id ) : 0.0 );
	$remaining  = isset( $context['remaining_balance'] ) ? mankai_portal_to_float( $context['remaining_balance'] ) : ( $project_id ? mankai_portal_calc_remaining( $project_id ) : 0.0 );
	$paid       = isset( $context['paid_amount'] ) ? mankai_portal_to_float( $context['paid_amount'] ) : ( $project_id && function_exists( 'mankai_portal_calc_paid_to_date' ) ? (float) mankai_portal_calc_paid_to_date( $project_id ) : 0.0 );

	$due_date = '';
	if ( isset( $context['due_date'] ) ) {
		$due_date = mankai_portal_email_events_normalize_date_label( $context['due_date'] );
	} elseif ( $project_id ) {
		$next = mankai_portal_calc_next_due_date( $project_id );
		if ( ! empty( $next['date'] ) && ( $next['date'] instanceof DateTimeInterface ) ) {
			$due_date = mankai_portal_email_events_normalize_date_label( $next['date'] );
		}
	}

	$payment_date = '';
	if ( isset( $context['payment_date'] ) ) {
		$payment_date = mankai_portal_email_events_normalize_date_label( $context['payment_date'] );
	}
	if ( '' === $payment_date ) {
		$payment_date = mankai_portal_client_date_wall( 'long', current_time( 'timestamp' ) );
	}

	return array(
		'project_status' => $project_status,
		'status_label'   => $status_label,
		'currency'       => $currency,
		'amount_due'     => $amount_due,
		'remaining'      => $remaining,
		'paid'           => $paid,
		'due_date'       => $due_date,
		'payment_date'   => $payment_date,
	);
}

/**
 * The update and document wording of a merge data call.
 *
 * @param array<string, mixed> $context Event context.
 * @return array<string, string> update_title, update_sum, document_name, document_type and document_status.
 */
function mankai_portal_email_events_live_text_values( array $context ) {
	// EMV-02: no stock template uses these any more (they belonged to the
	// retired manual_project_update_published), but they stay resolvable for
	// custom templates. The fallbacks no longer say "project".
	$update_title = sanitize_text_field( (string) ( $context['update_title'] ?? _x( 'Update', 'noun: a project update', 'mankai-crm' ) ) );
	$update_sum   = sanitize_text_field( wp_strip_all_tags( (string) ( $context['update_summary'] ?? __( 'Your update has been posted.', 'mankai-crm' ) ) ) );

	$document_name   = sanitize_text_field( (string) ( $context['document_name'] ?? __( 'Document', 'mankai-crm' ) ) );
	$document_type   = sanitize_text_field( (string) ( $context['document_type'] ?? __( 'document', 'mankai-crm' ) ) );
	$document_status = sanitize_text_field( (string) ( $context['document_status'] ?? '' ) );
	if ( '' === $document_status ) {
		$document_status = __( 'External Document', 'mankai-crm' );
	}

	return array(
		'update_title'    => $update_title,
		'update_sum'      => $update_sum,
		'document_name'   => $document_name,
		'document_type'   => $document_type,
		'document_status' => $document_status,
	);
}

/**
 * The portal and record links before the context's own are applied.
 *
 * @param int $project_id The record the email is about, or 0.
 * @return array{portal_url: string, project_url: string}
 */
function mankai_portal_email_events_live_default_links( $project_id ) {
	$portal_url  = mankai_portal_get_dashboard_url();
	$project_url = $project_id ? mankai_portal_get_view_project_url( $project_id ) : mankai_portal_get_projects_page_url();

	return array(
		'portal_url'  => $portal_url,
		'project_url' => $project_url,
	);
}

/**
 * The document link, the signer and the action item a merge data call carries.
 *
 * @param array<string, mixed> $context     Event context.
 * @param string               $project_url The record link before the context's own is applied.
 * @return array<string, string> document_url, user_name, signer_name, signed_date and the action_item_ values.
 */
function mankai_portal_email_events_live_sign_values( array $context, $project_url ) {
	$document_url = ! empty( $context['document_url'] ) ? esc_url_raw( (string) $context['document_url'] ) : $project_url;
	$user_name    = sanitize_text_field( (string) ( $context['user_name'] ?? '' ) );
	if ( '' === $user_name ) {
		$cu = wp_get_current_user();
		if ( $cu && $cu->exists() ) {
			$user_name = sanitize_text_field( (string) ( $cu->display_name ? $cu->display_name : $cu->user_login ) );
		}
	}
	$signer_name = sanitize_text_field( (string) ( $context['signer_name'] ?? '' ) );
	$signed_date = sanitize_text_field( (string) ( $context['signed_date'] ?? '' ) );

	$action_item_title         = sanitize_text_field( (string) ( $context['action_item_title'] ?? '' ) );
	$action_item_description   = wp_kses_post( (string) ( $context['action_item_description'] ?? '' ) );
	$action_item_due           = wp_kses_post( (string) ( $context['action_item_due'] ?? '' ) );
	$reopen_plain              = isset( $context['action_item_reopen_reason'] ) ? sanitize_textarea_field( (string) $context['action_item_reopen_reason'] ) : '';
	$action_item_reopen_reason = $reopen_plain ? nl2br( esc_html( $reopen_plain ) ) : '';

	return array(
		'document_url'              => $document_url,
		'user_name'                 => $user_name,
		'signer_name'               => $signer_name,
		'signed_date'               => $signed_date,
		'action_item_title'         => $action_item_title,
		'action_item_description'   => $action_item_description,
		'action_item_due'           => $action_item_due,
		'action_item_reopen_reason' => $action_item_reopen_reason,
	);
}

/**
 * The portal, record, session and support links, the context's own winning over the defaults.
 *
 * @param array<string, mixed> $context     Event context.
 * @param string               $portal_url  The portal link before the context's own is applied.
 * @param string               $project_url The record link before the context's own is applied.
 * @return array{portal_url: string, project_url: string, session_url: string, support_url: string}
 */
function mankai_portal_email_events_live_link_values( array $context, $portal_url, $project_url ) {
	$support_url = mankai_portal_get_support_page_url();

	if ( ! empty( $context['portal_url'] ) ) {
		$portal_url = esc_url_raw( (string) $context['portal_url'] );
	}
	if ( ! empty( $context['project_url'] ) ) {
		$project_url = esc_url_raw( (string) $context['project_url'] );
	}
	// EMV-02: {{session_url}} is the current name for the record link, and
	// {{project_url}} is its retained alias. Either context key wins over the
	// derived value, and both tags always render the same URL.
	$session_url = ! empty( $context['session_url'] )
		? esc_url_raw( (string) $context['session_url'] )
		: $project_url;
	if ( ! empty( $context['support_url'] ) ) {
		$support_url = esc_url_raw( (string) $context['support_url'] );
	}

	return array(
		'portal_url'  => $portal_url,
		'project_url' => $project_url,
		'session_url' => $session_url,
		'support_url' => $support_url,
	);
}

/**
 * The invoice number and link a money email prints.
 *
 * @param array<string, mixed> $context    Event context.
 * @param int                  $project_id The record the email is about, or 0.
 * @param string               $portal_url The portal link, the fallback for the invoice link.
 * @return array{invoice_number: string, invoice_url: string}
 */
function mankai_portal_email_events_live_invoice_values( array $context, $project_id, $portal_url ) {
	// EMV2-01: the money templates address an invoice, so they need the record
	// the bill hangs on. project_id is the frozen polymorphic key, but the
	// workflow engine and the obligation facade pass session_id / entity_id,
	// so fall through the same way derive_entity_context() does.
	$billable_id = $project_id;
	if ( ! $billable_id ) {
		foreach ( array( 'session_id', 'entity_id', 'invoice_id' ) as $bk ) {
			$billable_id = absint( $context[ $bk ] ?? 0 );
			if ( $billable_id ) {
				break;
			}
		}
	}
	$invoice_number = sanitize_text_field( (string) ( $context['invoice_number'] ?? '' ) );
	if ( '' === $invoice_number && empty( $context['payment_receipt_no_invoice'] ) ) {
		$invoice_number = mankai_portal_email_events_invoice_number( $billable_id );
	}
	$invoice_url = array_key_exists( 'invoice_url', $context )
		? esc_url_raw( (string) $context['invoice_url'] )
		: mankai_portal_email_events_invoice_url( $billable_id, $portal_url );

	return array(
		'invoice_number' => $invoice_number,
		'invoice_url'    => $invoice_url,
	);
}

/**
 * The studio, client, money, document and link merge values.
 *
 * @param array<string, mixed> $context Event context.
 * @param array<string, mixed> $v       The values the helpers above returned, joined.
 * @return array<string, mixed> Merge values keyed by tag.
 */
function mankai_portal_email_events_live_core_tags( array $context, array $v ) {
	return array(
		'site_name'                 => function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ),
		// A4-06: lead_auto_reply's only button is {{site_url}}.
		'site_url'                  => esc_url_raw( (string) ( $context['site_url'] ?? home_url( '/' ) ) ),
		'support_email'             => sanitize_email( (string) ( $context['support_email'] ?? mankai_portal_email_events_get_support_email_value() ) ),
		'client_name'               => $v['client_name'],
		'client_email'              => $v['client_email'],
		'project_name'              => sanitize_text_field( (string) $v['project_name'] ),
		'project_status'            => sanitize_text_field( (string) $v['project_status'] ),
		'status_label'              => sanitize_text_field( (string) $v['status_label'] ),
		'amount_due'                => mankai_portal_email_events_format_money_plain( $v['amount_due'], $v['currency'] ),
		'remaining_balance'         => ! empty( $context['payment_receipt_no_invoice'] ) ? '' : mankai_portal_email_events_format_money_plain( $v['remaining'], $v['currency'] ),
		'paid_amount'               => mankai_portal_email_events_format_money_plain( $v['paid'], $v['currency'] ),
		'tip_amount'                => sanitize_text_field( (string) ( $context['tip_amount'] ?? '' ) ),
		'due_date'                  => sanitize_text_field( (string) $v['due_date'] ),
		'payment_date'              => sanitize_text_field( (string) $v['payment_date'] ),
		'invoice_number'            => $v['invoice_number'],
		'invoice_url'               => esc_url_raw( (string) $v['invoice_url'] ),
		'update_title'              => $v['update_title'],
		'update_summary'            => $v['update_sum'],
		'document_name'             => $v['document_name'],
		'document_type'             => $v['document_type'],
		'document_status'           => $v['document_status'],
		'document_url'              => $v['document_url'],
		'user_name'                 => $v['user_name'],
		'signer_name'               => $v['signer_name'],
		'signed_date'               => $v['signed_date'],
		'action_item_title'         => $v['action_item_title'],
		'action_item_description'   => $v['action_item_description'],
		'action_item_due'           => $v['action_item_due'],
		'action_item_reopen_reason' => $v['action_item_reopen_reason'],
		'portal_url'                => esc_url_raw( (string) $v['portal_url'] ),
		'project_url'               => esc_url_raw( (string) $v['project_url'] ),
		'support_url'               => esc_url_raw( (string) $v['support_url'] ),
	);
}

/**
 * The booking, gallery, gift card, quote, appointment, print order and conversation merge values.
 *
 * @param array<string, mixed> $context    Event context.
 * @param array<string, mixed> $v          The values the helpers above returned, joined.
 * @param int                  $project_id The record the email is about, or 0.
 * @param int                  $user_id    The client user, or 0.
 * @return array<string, mixed> Merge values keyed by tag.
 */
function mankai_portal_email_events_live_extra_tags( array $context, array $v, $project_id, $user_id ) {
	return array(
		// Booking / gallery / gift card context fields
		// EMV-02: {{session_name}} is what the stock templates say where they
		// used to say {{project_name}}. It takes the caller's value, else the
		// session title derived above, else the entity title - so a session or a
		// stand-alone invoice renders a real name, never an empty sentence.
		'session_name'                      => sanitize_text_field( (string) ( ! empty( $context['session_name'] ) ? $context['session_name'] : $v['project_name'] ) ),
		'session_url'                       => esc_url_raw( (string) $v['session_url'] ),
		'session_type'                      => sanitize_text_field( (string) ( $context['session_type'] ?? '' ) ),
		'session_date'                      => sanitize_text_field( (string) ( $context['session_date'] ?? '' ) ),
		'session_time'                      => sanitize_text_field( (string) ( $context['session_time'] ?? '' ) ),
		'previous_session_date'             => sanitize_text_field( (string) ( $context['previous_session_date'] ?? '' ) ),
		'previous_session_time'             => sanitize_text_field( (string) ( $context['previous_session_time'] ?? '' ) ),
		'account_url'                       => esc_url_raw( (string) ( $context['account_url'] ?? $v['portal_url'] ) ),
		'gallery_title'                     => sanitize_text_field( (string) ( $context['gallery_title'] ?? '' ) ),
		'galleries_url'                     => esc_url_raw( (string) ( ! empty( $context['deliverables_url'] ) ? $context['deliverables_url'] : ( $context['galleries_url'] ?? '' ) ) ), // A caller that still passes the older name wins.
		'print_shop_url'                    => esc_url_raw( (string) ( $context['print_shop_url'] ?? '' ) ),
		'gc_code'                           => sanitize_text_field( (string) ( $context['gc_code'] ?? '' ) ),
		'gc_value'                          => sanitize_text_field( (string) ( $context['gc_value'] ?? '' ) ),
		'gc_balance'                        => sanitize_text_field( (string) ( $context['gc_balance'] ?? '' ) ),
		'buyer_name'                        => sanitize_text_field( (string) ( $context['buyer_name'] ?? '' ) ),
		'customer_name'                     => sanitize_text_field( (string) ( $context['customer_name'] ?? '' ) ),
		'product_name'                      => sanitize_text_field( (string) ( $context['product_name'] ?? '' ) ),
		'license_key'                       => sanitize_text_field( (string) ( $context['license_key'] ?? '' ) ),
		'expiry_date'                       => sanitize_text_field( (string) ( $context['expiry_date'] ?? '' ) ),
		'amount_paid'                       => sanitize_text_field( (string) ( $context['amount_paid'] ?? '' ) ),
		'transaction_id'                    => sanitize_text_field( (string) ( $context['transaction_id'] ?? '' ) ),
		'plugins_page_url'                  => esc_url_raw( (string) ( $context['plugins_page_url'] ?? '' ) ),
		'package_label'                     => sanitize_text_field( (string) ( $context['package_label'] ?? '' ) ),
		'quote_title'                       => sanitize_text_field( (string) ( $context['quote_title'] ?? '' ) ),
		'quote_total'                       => sanitize_text_field( (string) ( $context['quote_total'] ?? '' ) ),
		'quote_url'                         => esc_url_raw( (string) ( $context['quote_url'] ?? '' ) ),
		'admin_url'                         => esc_url_raw( (string) ( $context['admin_url'] ?? admin_url() ) ),
		'decline_message'                   => sanitize_textarea_field( (string) ( $context['decline_message'] ?? '' ) ),
		// The studio's New booking email: what a booking could not charge with no payment processor connected.
		'payment_to_collect'                => sanitize_text_field( (string) ( $context['payment_to_collect'] ?? '' ) ),
		// The client's booking confirmation: what is still owed on the booking's invoice and by when.
		'booking_balance'                   => sanitize_text_field( (string) ( $context['booking_balance'] ?? '' ) ),
		'booking_due_date'                  => sanitize_text_field( (string) ( $context['booking_due_date'] ?? '' ) ),
		// Lead calendar appointment (pre-formatted strings from caller)
		'appointment_date'                  => sanitize_text_field( (string) ( $context['appointment_date'] ?? '' ) ),
		'appointment_time'                  => sanitize_text_field( (string) ( $context['appointment_time'] ?? '' ) ),
		'appointment_duration'              => sanitize_text_field( (string) ( $context['appointment_duration'] ?? '' ) ),
		'appointment_notes'                 => wp_kses_post( (string) ( $context['appointment_notes'] ?? '' ) ),
		// Print orders (context supplied by mankai_portal_print_order_build_email_event_context)
		'print_order_number'                => sanitize_text_field( (string) ( $context['print_order_number'] ?? '' ) ),
		'print_order_status_label'          => sanitize_text_field( (string) ( $context['print_order_status_label'] ?? '' ) ),
		'print_order_previous_status_label' => sanitize_text_field( (string) ( $context['print_order_previous_status_label'] ?? '' ) ),
		'print_tracking_url'                => isset( $context['print_tracking_url'] ) ? (string) $context['print_tracking_url'] : '',
		'print_tracking_note'               => sanitize_text_field( (string) ( $context['print_tracking_note'] ?? '' ) ),
		// A4-06 / A4-09: supplied by real triggers, previously discarded.
		'questionnaire_url'                 => esc_url_raw( (string) ( $context['questionnaire_url'] ?? '' ) ),
		'review_url'                        => esc_url_raw( (string) ( $context['review_url'] ?? ( function_exists( 'mankai_review_request_url' ) ? mankai_review_request_url( $project_id, $user_id, (string) ( $context['site_url'] ?? home_url( '/' ) ) ) : ( $context['site_url'] ?? home_url( '/' ) ) ) ) ),
		'message'                           => mankai_fb_sanitize_textarea_keep_percent( (string) ( $context['message'] ?? '' ) ), // Keeps a link's %20 bytes and the typed text; the email escapes it once, where it is built.
		// A4-11: filled in by send_event() for notification-class events only.
		'unsubscribe_url'                   => esc_url_raw( (string) ( $context['unsubscribe_url'] ?? '' ) ),
		// A4-05: conversation templates. Empty until a conversation send is
		// routed through send_event(); an empty CTA suppresses the button.
		'contact_name'                      => sanitize_text_field( (string) ( $context['contact_name'] ?? $v['client_name'] ) ),
		'contact_email'                     => sanitize_email( (string) ( $context['contact_email'] ?? $v['client_email'] ) ),
		'conversation_url'                  => esc_url_raw( (string) ( $context['conversation_url'] ?? '' ) ),
		'conversation_verify_url'           => esc_url_raw( (string) ( $context['conversation_verify_url'] ?? '' ) ),
		'conversation_code'                 => (string) preg_replace( '/[^0-9 ]/', '', (string) ( $context['conversation_code'] ?? '' ) ),
		'card_title'                        => sanitize_text_field( (string) ( $context['card_title'] ?? '' ) ),
		'sender_name'                       => sanitize_text_field( (string) ( $context['sender_name'] ?? '' ) ),
	);
}
