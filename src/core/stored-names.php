<?php
/**
 * The names the plugin stores its records under.
 *
 * Until November 2026 three of the plugin's post types and the post meta of its records had generic names
 * (client-sessions, client_user_id, currency, email ...), which another plugin or a theme can use too. They now
 * carry the plugin's prefix: the post types are MANKAI_PORTAL_SESSION_CPT, MANKAI_PORTAL_PAYMENT_CPT and
 * MANKAI_PORTAL_GALLERY_CPT, and each generic key K is stored as mankai_K (_K as _mankai_K). The client's phone
 * number moved from billing_phone (WooCommerce's name) and phone to mankai_phone.
 *
 * Code that reads or writes a fixed key names the stored key directly. Code that starts from a field name (a
 * form field, a saved setting, a workflow rule, a record built as field => value) passes it through
 * mankai_portal_meta_key() where it reaches the meta API, and mankai_portal_meta_field() turns a stored key back
 * into its field name. Existing sites' data is moved once by src/core/stored-names-migration.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post types that were renamed: old name => current name.
 *
 * @return array<string,string>
 */
function mankai_portal_renamed_post_types() {
	return array(
		'client-sessions'  => MANKAI_PORTAL_SESSION_CPT,
		'client-payments'  => MANKAI_PORTAL_PAYMENT_CPT,
		'client-galleries' => MANKAI_PORTAL_GALLERY_CPT,
	);
}

/**
 * The plugin's own post types whose post meta was renamed, under their current names and, for the three that were
 * renamed, their old ones (a site that is still moving its data has both). Client projects are retired, but their
 * posts still carry client and money meta that the privacy tools read.
 *
 * @return string[]
 */
function mankai_portal_stored_names_post_types() {
	$types = array_merge(
		array_values( mankai_portal_renamed_post_types() ),
		array_keys( mankai_portal_renamed_post_types() ),
		array( 'client-projects', 'cp-invoices', 'cp-quotes', 'cp-leads', 'cp-intake-forms', 'cp-portal-expense', 'cp-portal-trip', 'cp_workflow' ),
		function_exists( 'mankai_portal_prefixed_post_types' ) ? array_values( mankai_portal_prefixed_post_types() ) : array()
	);
	foreach ( array( 'MANKAI_PORTAL_INVOICE_CPT', 'MANKAI_QUOTE_CPT', 'MANKAI_PORTAL_LEAD_CPT', 'MANKAI_PORTAL_INTAKE_FORM_CPT', 'MANKAI_PORTAL_EXPENSE_CPT', 'MANKAI_PORTAL_TRIP_CPT', 'MANKAI_PORTAL_WF_POST_TYPE' ) as $constant ) {
		if ( defined( $constant ) ) {
			$types[] = (string) constant( $constant );
		}
	}
	return array_values( array_unique( array_filter( $types ) ) );
}

/**
 * The generic post meta keys the plugin used to store on its own records (each is now stored with the prefix).
 */
const MANKAI_PORTAL_RENAMED_META_KEYS = array(
	// RENAMED-META-KEYS-START.
	'_deleted_client_user_id',
	'_failed_payment_amount',
	'_failed_payment_txn',
	'_orphaned_from',
	'_payment_record_failed',
	'accepted_by',
	'additional_photo_rate',
	'amount',
	'applies_to_project_balance',
	'appointment_buffer_after',
	'appointment_buffer_before',
	'appointment_date',
	'appointment_duration',
	'appointment_id',
	'appointment_outcome',
	'appointment_reference_url',
	'appointment_status',
	'appointment_time',
	'appointment_type_id',
	'approved_at',
	'asset_submissions',
	'billing_due_day',
	'billing_start_date',
	'booking_addons',
	'booking_addons_total',
	'booking_extra_location_count',
	'booking_extra_shooter_count',
	'booking_paid_in_full',
	'booking_paid_in_full_at',
	'booking_payment_id',
	'booking_payment_mode',
	'booking_payment_txn_id',
	'booking_questionnaire_embedded',
	'category',
	'changes_reason',
	'changes_requested_at',
	'client_choices',
	'client_email',
	'client_name',
	'client_user_id',
	'client_username',
	'contact_id',
	'contract_required',
	'contract_signed',
	'contract_signed_at',
	'contract_signed_date',
	'contract_url',
	'conversation_id',
	'converted_to',
	'created_at',
	'currency',
	'decline_reason',
	'declined_at',
	'declined_by',
	'delivered_at',
	'delivered_files',
	'deposit_at_booking',
	'deposit_percent',
	'dev_appointment_outcome',
	'dev_appointment_timeline',
	'dev_figma_url',
	'dev_repo_url',
	'dev_resource_links',
	'discount_type',
	'discount_value',
	'distance',
	'due_date',
	'duration',
	'email',
	'expense_date',
	'expiry_date',
	'finance_charge_percent',
	'form_answers',
	'from_label',
	'gallery_cover_blob_id',
	'gallery_cover_image',
	'gallery_held_images',
	'gallery_id',
	'gallery_images',
	'gallery_mode',
	'gallery_password',
	'gallery_public_token',
	'gallery_status',
	'gallery_title',
	'gateway_provider',
	'gateway_transaction_id',
	'idempotency_key',
	'image_count',
	'incentive_photos_granted',
	'included_images',
	'intake_form_id',
	'intake_summary_url',
	'internal_note',
	'internal_notes',
	'invoice_account_id',
	'invoice_id',
	'invoice_number',
	'invoice_status',
	'invoice_total',
	'invoice_type',
	'issue_date',
	'issued_at',
	'last_viewed_at',
	'lead_id',
	'lead_locale', // Added later (a lead's language, src/features/forms/lead-locale.php): never stored unprefixed, so stored as mankai_lead_locale.
	'lead_phone',
	'lead_status',
	'line_items',
	'migrated_from_lead_id',
	'next_due_date',
	'next_due_date_override',
	'notes',
	'original_monthly_amount',
	'paid_amount',
	'paid_at',
	'payment_amount',
	'payment_category',
	'payment_due_date',
	'payment_fully_received',
	'payment_fully_received_at',
	'payment_id',
	'payment_method',
	'payment_mode',
	'payment_note',
	'payment_pending',
	'payment_pending_at',
	'payment_plan_preset',
	'payment_status',
	'payment_type',
	'paypal_order_id',
	'phone',
	'plan_months',
	'planning_fee_paid',
	'planning_fee_payment_id',
	'planning_fee_txn_id',
	'print_order_activity',
	'print_order_admin_notes',
	'print_order_archived',
	'print_order_gallery_id',
	'print_order_items',
	'print_order_number',
	'print_order_problem',
	'print_order_problem_note',
	'print_order_rush',
	'print_order_shipping_address',
	'print_order_shipping_mode',
	'print_order_status',
	'print_order_tracking_note',
	'print_order_tracking_url',
	'print_ordering_enabled',
	'project_action_items',
	'project_documents',
	'project_id',
	'project_pricing_guide',
	'project_updates',
	'project_url',
	'protection_enabled',
	'published_at',
	'purpose',
	'questionnaire_completed',
	'questionnaire_portal_completed',
	'quote_client_user_id',
	'quote_mode',
	'quote_status',
	'rate_override',
	'receipt_attachment_ids',
	'related_note',
	'retainer_amount',
	'retainer_paid',
	'retainer_paid_at',
	'retainer_payment_id',
	'retainer_required',
	'retainer_txn_id',
	'round_trip',
	'selection_enabled',
	'selection_limit',
	'selections_extras_paid',
	'selections_extras_paid_at',
	'selections_locked',
	'selections_record',
	'selections_sent_count',
	'selections_submitted',
	'selections_submitted_at',
	'selections_whole_gallery',
	'sender_email',
	'sent_at',
	'session_buffer_after',
	'session_buffer_before',
	'session_code',
	'session_date',
	'session_day_timeline',
	'session_duration',
	'session_id',
	'session_location',
	'session_notes',
	'session_status',
	'session_time',
	'session_travel_note',
	'session_type',
	'shipping_address',
	'source',
	'start_date',
	'tag_slugs',
	'to_label',
	'total_amount',
	'total_price',
	'transaction_id',
	'trip_date',
	'unit',
	'user_id',
	'valid_until',
	'view_count',
	'viewed_at',
	'watermark_enabled',
	// RENAMED-META-KEYS-END.
);

/**
 * The generic post meta keys the plugin used to store on its own records.
 *
 * @return string[]
 */
function mankai_portal_renamed_meta_keys() {
	return MANKAI_PORTAL_RENAMED_META_KEYS;
}

/**
 * The stored key for a field name: mankai_K for a generic key K the plugin renamed, _mankai_K for _K, and anything
 * else (an already prefixed key, another plugin's key) unchanged.
 *
 * @param string $name Field name or meta key.
 * @return string
 */
function mankai_portal_meta_key( $name ) {
	static $renamed = null;
	if ( null === $renamed ) {
		$renamed = array_flip( mankai_portal_renamed_meta_keys() );
	}
	$name = (string) $name;
	if ( ! isset( $renamed[ $name ] ) ) {
		return $name;
	}
	return '_' === $name[0] ? '_mankai_' . substr( $name, 1 ) : 'mankai_' . $name;
}

/**
 * The field name of a stored key: the reverse of mankai_portal_meta_key() (a key it did not rename comes back as it is).
 *
 * @param string $key Stored meta key.
 * @return string
 */
function mankai_portal_meta_field( $key ) {
	$key = (string) $key;
	if ( 0 === strpos( $key, 'mankai_' ) ) {
		$field = substr( $key, 7 );
	} elseif ( 0 === strpos( $key, '_mankai_' ) ) {
		$field = '_' . substr( $key, 8 );
	} else {
		return $key;
	}
	return mankai_portal_meta_key( $field ) === $key ? $field : $key;
}

/**
 * A list keyed by stored meta keys (a register list, or get_post_meta() of a whole post), keyed by field names.
 *
 * @param array<string,mixed> $by_key Values keyed by stored key.
 * @return array<string,mixed>
 */
function mankai_portal_meta_fields( array $by_key ) {
	$out = array();
	foreach ( $by_key as $key => $value ) {
		$out[ mankai_portal_meta_field( (string) $key ) ] = $value;
	}
	return $out;
}

/**
 * Post types plus the old names of the ones that were renamed, for reads that must also find the records of a site
 * that is still moving its data (the privacy tools, uninstall).
 *
 * @param string[] $types Post types.
 * @return string[]
 */
function mankai_portal_post_types_with_legacy( array $types ) {
	$old = array_flip( mankai_portal_renamed_post_types() );
	foreach ( array_values( $types ) as $type ) {
		if ( isset( $old[ $type ] ) ) {
			$types[] = $old[ $type ];
		}
	}
	return array_values( array_unique( array_map( 'strval', $types ) ) );
}

/**
 * Meta keys under their stored names plus, for the renamed ones, their old generic names.
 *
 * @param string[] $keys Field names or meta keys.
 * @return string[]
 */
function mankai_portal_meta_keys_with_legacy( array $keys ) {
	$out = array();
	foreach ( $keys as $key ) {
		$out[] = mankai_portal_meta_key( (string) $key );
		$out[] = mankai_portal_meta_field( (string) $key );
	}
	return array_values( array_unique( $out ) );
}

/**
 * The generic name a stored key had before the rename, or '' when the key was not renamed.
 *
 * @param string $key Stored meta key.
 * @return string
 */
function mankai_portal_meta_legacy_key( $key ) {
	$field = mankai_portal_meta_field( $key );
	return $field !== (string) $key ? $field : '';
}

/** User meta key of a client's phone number. */
if ( ! defined( 'MANKAI_PORTAL_USER_PHONE_META' ) ) {
	define( 'MANKAI_PORTAL_USER_PHONE_META', 'mankai_phone' );
}

/**
 * The user meta keys a client's phone number was kept under before mankai_phone, first choice first. The plugin no
 * longer writes them; they are read when a client has no mankai_phone yet (a site still moving its data, an
 * account another plugin such as WooCommerce filled in, or a number the client typed on the portal's Account page
 * before that page saved to mankai_phone).
 *
 * @return string[]
 */
function mankai_portal_legacy_user_phone_keys() {
	return array( 'billing_phone', 'phone', '_mankai_portal_phone', '_cp_portal_phone' ); // _cp_portal_phone: a site still moving its user meta to the prefix.
}

/**
 * A user's phone number.
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_portal_user_phone( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return '';
	}
	if ( metadata_exists( 'user', $user_id, MANKAI_PORTAL_USER_PHONE_META ) ) {
		return trim( (string) get_user_meta( $user_id, MANKAI_PORTAL_USER_PHONE_META, true ) );
	}
	foreach ( mankai_portal_legacy_user_phone_keys() as $legacy ) {
		$phone = trim( (string) get_user_meta( $user_id, $legacy, true ) );
		if ( '' !== $phone ) {
			return $phone;
		}
	}
	return '';
}

/**
 * Save a user's phone number. An empty number is saved as empty, not deleted, so an old number under a legacy key
 * does not come back.
 *
 * @param int    $user_id User ID.
 * @param string $phone   Sanitized phone number.
 * @return void
 */
function mankai_portal_set_user_phone( $user_id, $phone ) {
	$user_id = absint( $user_id );
	if ( $user_id ) {
		update_user_meta( $user_id, MANKAI_PORTAL_USER_PHONE_META, wp_slash( trim( (string) $phone ) ) );
	}
}
