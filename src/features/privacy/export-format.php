<?php
/**
 * How a record becomes rows in a personal data export.
 *
 * WordPress shows an export as groups of items, each item a list of name/value rows. A Mankai
 * record is a post plus its meta, so an item is the post's title, status and dates followed by
 * every meta value worth showing, named in plain words. Secrets (links, tokens, passwords) and
 * WordPress's own bookkeeping never go into an export.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain names for the meta keys people ask about most. Any other key is named from the key itself.
 *
 * @return array<string,string>
 */
function mankai_privacy_key_labels() {
	return array(
		'client_name'                  => __( 'Name', 'mankai-crm' ),
		'client_email'                 => __( 'Email', 'mankai-crm' ),
		'client_user_id'               => __( 'Account number', 'mankai-crm' ),
		'lead_status'                  => __( 'Status', 'mankai-crm' ),
		'form_answers'                 => __( 'Form answers', 'mankai-crm' ),
		'notes'                        => __( 'Notes', 'mankai-crm' ),
		'source'                       => __( 'Where it came from', 'mankai-crm' ),
		'session_date'                 => __( 'Session date', 'mankai-crm' ),
		'session_time'                 => __( 'Session time', 'mankai-crm' ),
		'session_duration'             => __( 'Session length (minutes)', 'mankai-crm' ),
		'session_location'             => __( 'Location', 'mankai-crm' ),
		'session_notes'                => __( 'Session notes', 'mankai-crm' ),
		'session_type'                 => __( 'Session type', 'mankai-crm' ),
		'session_status'               => __( 'Session status', 'mankai-crm' ),
		'total_amount'                 => __( 'Total', 'mankai-crm' ),
		'retainer_amount'              => __( 'Retainer', 'mankai-crm' ),
		'currency'                     => __( 'Currency', 'mankai-crm' ),
		'_mankai_fin_total'                => __( 'Total on the books', 'mankai-crm' ),
		'_mankai_fin_paid'                 => __( 'Paid so far', 'mankai-crm' ),
		'_mankai_fin_due'                  => __( 'Balance due', 'mankai-crm' ),
		'_mankai_questionnaire_answers'    => __( 'Questionnaire answers', 'mankai-crm' ),
		'_mankai_contract_signature'       => __( 'Contract signature', 'mankai-crm' ),
		'_mankai_contract_signed_at'       => __( 'Contract signed at', 'mankai-crm' ),
		'_mankai_contract_ip'              => __( 'IP address when the contract was signed', 'mankai-crm' ),
		'_mankai_contract_ua'              => __( 'Browser when the contract was signed', 'mankai-crm' ),
		'_mankai_signed_contract'          => __( 'Signed agreement', 'mankai-crm' ),
		'mankai_invoice_line_items'        => __( 'Line items', 'mankai-crm' ),
		'line_items'                   => __( 'Line items', 'mankai-crm' ),
		'invoice_status'               => __( 'Invoice status', 'mankai-crm' ),
		'quote_status'                 => __( 'Quote status', 'mankai-crm' ),
		'mankai_invoice_admin_notes'       => __( 'Studio notes', 'mankai-crm' ),
		'internal_note'                => __( 'Studio note', 'mankai-crm' ),
		'amount'                       => __( 'Amount', 'mankai-crm' ),
		'payment_amount'               => __( 'Amount', 'mankai-crm' ),
		'payment_method'               => __( 'Payment method', 'mankai-crm' ),
		'payment_status'               => __( 'Payment status', 'mankai-crm' ),
		'payment_note'                 => __( 'Payment note', 'mankai-crm' ),
		'paid_at'                      => __( 'Paid at', 'mankai-crm' ),
		'gateway_provider'             => __( 'Payment service', 'mankai-crm' ),
		'gateway_transaction_id'       => __( 'Payment service reference', 'mankai-crm' ),
		'print_order_items'            => __( 'Print order items', 'mankai-crm' ),
		'print_order_shipping_address' => __( 'Shipping address', 'mankai-crm' ),
		'print_order_status'           => __( 'Print order status', 'mankai-crm' ),
		'print_order_admin_notes'      => __( 'Studio notes on the order', 'mankai-crm' ),
		'gallery_title'                => __( 'Gallery title', 'mankai-crm' ),
		'gallery_status'               => __( 'Gallery status', 'mankai-crm' ),
		'expiry_date'                  => __( 'Gallery expires', 'mankai-crm' ),
		'selections_record'            => __( 'Photo picks (as sent)', 'mankai-crm' ),
		'_mankai_client_name'              => __( 'Name shown', 'mankai-crm' ),
		'_mankai_client_user_id'           => __( 'Account number', 'mankai-crm' ),
		'_mankai_session_id'               => __( 'Session number', 'mankai-crm' ),
		'_mankai_quote_text'               => __( 'Testimonial', 'mankai-crm' ),
		'_mankai_rating'                   => __( 'Rating', 'mankai-crm' ),
		'trip_date'                    => __( 'Date of the drive', 'mankai-crm' ),
		'from_label'                   => __( 'Started from', 'mankai-crm' ),
		'to_label'                     => __( 'Went to', 'mankai-crm' ),
		'purpose'                      => __( 'Purpose of the drive', 'mankai-crm' ),
		'distance'                     => __( 'Distance one way', 'mankai-crm' ),
		'round_trip'                   => __( 'Round trip (1 = yes)', 'mankai-crm' ),
		'rate_override'                => __( 'Rate for this drive', 'mankai-crm' ),
		'session_id'                   => __( 'Session number', 'mankai-crm' ),
	);
}

/**
 * A plain name for a meta key.
 *
 * @param string $key Meta key.
 * @return string
 */
function mankai_privacy_key_label( $key ) {
	$labels = mankai_privacy_key_labels();
	if ( isset( $labels[ $key ] ) ) {
		return $labels[ $key ];
	}
	$words = trim( str_replace( '_', ' ', preg_replace( '/^_?(cp|mk)_/', '', (string) $key ) ) );
	return ucfirst( '' !== $words ? $words : (string) $key );
}

/**
 * Whether a meta key stays out of an export: WordPress bookkeeping, test seed markers and anything
 * that is a secret rather than information about the person.
 *
 * @param string $key Meta key.
 * @return bool
 */
function mankai_privacy_key_is_hidden( $key ) {
	$key = (string) $key;
	if ( 0 === strpos( $key, '_edit_' ) || 0 === strpos( $key, '_wp_' ) || mankai_privacy_erased_key() === $key ) {
		return true;
	}
	if ( preg_match( '/(token|secret|nonce|password|verifier|api_key|_seed$|_marker$|_migrated$|_fu_entity$|^_cp_(edu|crm_dummy|presets_applied|session_reminder_sent|auto_trigger|schedule_sequence|fin_synced|el_email_test|pwa_))/i', $key ) ) {
		return true;
	}
	return false;
}

/**
 * One meta value as text.
 *
 * @param mixed $value Value as WordPress returns it (already unserialized).
 * @return string '' when there is nothing to show.
 */
function mankai_privacy_flatten_value( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? __( 'Yes', 'mankai-crm' ) : __( 'No', 'mankai-crm' );
	}
	if ( is_scalar( $value ) ) {
		return trim( (string) $value );
	}
	if ( is_array( $value ) || is_object( $value ) ) {
		$array = (array) $value;
		if ( ! $array ) {
			return '';
		}
		$json = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $json ) ? $json : '';
	}
	return '';
}

/**
 * Name/value rows for a record's meta.
 *
 * @param array<string,mixed> $meta      From get_post_meta( $id ): key => list of values.
 * @param string[]            $skip_keys Keys to leave out as well.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_meta_rows( array $meta, array $skip_keys = array() ) {
	$rows = array();
	ksort( $meta );
	foreach ( mankai_portal_meta_fields( $meta ) as $key => $values ) {
		if ( mankai_privacy_key_is_hidden( $key ) || in_array( $key, $skip_keys, true ) ) {
			continue;
		}
		// get_post_meta( $id ) with no key hands back the stored strings, so serialized values are still text here.
		$values = array_map( 'mankai_portal_unserialize_data_only', (array) $values );
		$value  = mankai_privacy_flatten_value( 1 === count( $values ) ? reset( $values ) : $values );
		if ( '' === $value ) {
			continue;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			$value = mankai_privacy_export_time( $value ); // A record's times (paid, signed, sent) are kept in site time.
		}
		$rows[] = array(
			'name'  => mankai_privacy_key_label( (string) $key ),
			'value' => $value,
		);
	}
	return $rows;
}

/**
 * One post as an export item.
 *
 * @param int                 $post_id     Post id.
 * @param string              $group_id    Export group id.
 * @param string              $group_label Export group name.
 * @param array<string,mixed> $opts        skip_keys: meta keys to leave out. extra_rows: rows to add.
 * @return array<string,mixed>|null Null when the post is gone.
 */
function mankai_privacy_post_export_item( $post_id, $group_id, $group_label, array $opts = array() ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}
	$rows = array(
		array(
			'name'  => __( 'Title', 'mankai-crm' ),
			'value' => (string) $post->post_title,
		),
		array(
			'name'  => __( 'Status', 'mankai-crm' ),
			'value' => (string) $post->post_status,
		),
		array(
			'name'  => __( 'Created', 'mankai-crm' ),
			'value' => mankai_privacy_export_time( (string) $post->post_date ),
		),
	);
	$body = trim( wp_strip_all_tags( (string) $post->post_content ) );
	if ( '' !== $body ) {
		$rows[] = array(
			'name'  => __( 'Content', 'mankai-crm' ),
			'value' => $body,
		);
	}
	$rows = array_merge( $rows, mankai_privacy_meta_rows( (array) get_post_meta( $post->ID ), (array) ( $opts['skip_keys'] ?? array() ) ), (array) ( $opts['extra_rows'] ?? array() ) );
	return array(
		'group_id'    => $group_id,
		'group_label' => $group_label,
		'item_id'     => $group_id . '-' . (int) $post->ID,
		'data'        => $rows,
	);
}

/**
 * Name/value rows from a database row, for the rows of Mankai's own tables.
 *
 * @param array<string,mixed>  $row   Row.
 * @param array<string,string> $names Column => plain name; only these columns are shown.
 * @param array<string,bool>   $times Columns that hold a time => whether it is stored in UTC (the plugin's own
 *                                    tables) rather than site time. Each is shown on the site's clock, its zone named.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_row_rows( array $row, array $names, array $times = array() ) {
	$rows = array();
	foreach ( $names as $column => $name ) {
		$value = mankai_privacy_flatten_value( $row[ $column ] ?? '' );
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			continue;
		}
		if ( isset( $times[ $column ] ) ) {
			$value = mankai_privacy_export_time( $value, $times[ $column ] );
		}
		$rows[] = array(
			'name'  => $name,
			'value' => $value,
		);
	}
	return $rows;
}

/**
 * A time in the export: on the site's clock with its time zone named. The plugin keeps some times in site time
 * (records and their meta, the activity log, gift cards) and some in UTC (its own tables: contacts, conversations,
 * the email log); shown as stored, a contact "Added 03:38" sat beside a session at 22:28 the same evening.
 *
 * @param string $value  Stored time.
 * @param bool   $is_utc Whether it is stored in UTC.
 * @return string
 */
function mankai_privacy_export_time( $value, $is_utc = false ) {
	if ( ! function_exists( 'mankai_portal_export_site_time_labelled' ) ) {
		return (string) $value;
	}
	$out = mankai_portal_export_site_time_labelled( (string) $value, (bool) $is_utc );
	return '' !== $out ? $out : (string) $value;
}
