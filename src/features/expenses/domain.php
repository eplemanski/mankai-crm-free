<?php
/**
 * Expense records (invoice-account costs). Phase 1: storage + helpers only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID', 'mankai_invoice_account_id' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_AMOUNT' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_AMOUNT', 'mankai_amount' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE', 'mankai_expense_date' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_CATEGORY' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_CATEGORY', 'mankai_category' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_NOTES' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_NOTES', 'mankai_notes' );
}
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS', 'mankai_receipt_attachment_ids' );
}
/** Optional soft link / labels (no FK); display-only helpers for v2. */
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE', 'mankai_related_note' );
}
/** Comma-separated sanitized slugs (e.g. product, email). */
if ( ! defined( 'MANKAI_PORTAL_EXPENSE_META_TAG_SLUGS' ) ) {
	define( 'MANKAI_PORTAL_EXPENSE_META_TAG_SLUGS', 'mankai_tag_slugs' );
}

/**
 * Post types that may anchor an expense (invoice accounts: session, general invoice).
 *
 * @return string[]
 */
function mankai_portal_expense_get_allowed_invoice_account_post_types() {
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
 * Whether the post is a published invoice account that may receive expenses.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_expense_validate_invoice_account( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return false;
	}
	$pt = get_post_type( $post_id );
	if ( ! $pt ) {
		return false;
	}
	return in_array( $pt, mankai_portal_expense_get_allowed_invoice_account_post_types(), true );
}

/**
 * Sanitize receipt attachment IDs (must be existing attachment posts).
 *
 * @param mixed $value Array of IDs or JSON string.
 * @return int[]
 */
function mankai_portal_expense_sanitize_receipt_attachment_ids( $value ) {
	if ( is_string( $value ) ) {
		$decoded = json_decode( $value, true );
		$value   = is_array( $decoded ) ? $decoded : array();
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	$out = array();
	foreach ( $value as $id ) {
		$aid = absint( $id );
		if ( ! $aid ) {
			continue;
		}
		if ( 'attachment' !== get_post_type( $aid ) ) {
			continue;
		}
		$out[] = $aid;
	}
	return array_values( array_unique( $out ) );
}

/**
 * Restrict receipt IDs to attachments the user may reference (edit or upload context).
 *
 * @param int[] $ids     Attachment IDs.
 * @param int   $user_id User ID.
 * @return int[]
 */
function mankai_portal_expense_filter_receipt_ids_for_user( $ids, $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || empty( $ids ) ) {
		return array();
	}
	$out = array();
	foreach ( array_map( 'absint', (array) $ids ) as $aid ) {
		if ( ! $aid || 'attachment' !== get_post_type( $aid ) ) {
			continue;
		}
		if ( user_can( $user_id, 'edit_post', $aid ) ) {
			$out[] = $aid;
			continue;
		}
		$att = get_post( $aid );
		if ( $att && (int) $att->post_author === $user_id ) {
			$out[] = $aid;
			continue;
		}
		if ( user_can( $user_id, 'upload_files' ) ) {
			$out[] = $aid;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * What changing expenses through WordPress itself takes: every primitive cap of the expense post type
 * resolves to the expense cap. The meta caps (edit_post, read_post, delete_post) are not listed, so they
 * keep names of their own (edit_mankai_expense...): WordPress remembers each meta cap's name as a meta
 * capability, so naming one `mankai_portal_manage_expenses` would turn every check of that cap into "which
 * post?" and deny it (and print a map_meta_cap notice when WP_DEBUG is on).
 *
 * @return array<string,string>
 */
function mankai_portal_expense_post_type_caps() {
	$expense_cap = defined( 'MANKAI_PORTAL_EXPENSE_CAP' ) ? MANKAI_PORTAL_EXPENSE_CAP : 'mankai_portal_manage_expenses';
	$caps        = array();
	foreach ( array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_published_posts', 'edit_private_posts' ) as $primitive ) {
		$caps[ $primitive ] = $expense_cap;
	}
	return $caps;
}

/**
 * Grant expense primitive cap when finance access allows (supports mankai_portal_user_can_manage_finance filter).
 *
 * @param bool[]   $allcaps All capabilities for user.
 * @param string[] $caps    Capabilities being checked.
 * @param array    $args    Extra context.
 * @param WP_User  $user    User object.
 * @return bool[]
 */
function mankai_portal_expense_user_has_cap( $allcaps, $caps, $args, $user ) {
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CAP' ) ) {
		return $allcaps;
	}
	if ( ! in_array( MANKAI_PORTAL_EXPENSE_CAP, (array) $caps, true ) ) {
		return $allcaps;
	}
	$uid = ( $user instanceof WP_User ) ? (int) $user->ID : 0;
	if ( ! $uid ) {
		return $allcaps;
	}
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance( $uid ) ) {
		$allcaps[ MANKAI_PORTAL_EXPENSE_CAP ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'mankai_portal_expense_user_has_cap', 10, 4 );

/**
 * Persist MANKAI_PORTAL_EXPENSE_CAP on Administrator (and roles that already have
 * `manage_options`), the way its two sibling caps are registered.
 *
 * The expense CPT maps all of its primitive caps onto `mankai_portal_manage_expenses`
 * (src/cpts/all.php), and PROJECT_OVERVIEW.md documents the cap as "granted to
 * Administrator and roles with manage_options at activation" — but no `add_cap()`
 * anywhere in the tree ever granted it (audit A6-35). It existed only as a
 * runtime answer from mankai_portal_expense_user_has_cap(), so there was nothing an
 * administrator could hand to a delegated role, and `get_role()->has_cap()`
 * inspection (role editors, exports, WP-CLI) reported the cap as absent.
 *
 * Roles touched and what they gain:
 * - administrator: gains `mankai_portal_manage_expenses` persistently.
 * - any role that already holds `manage_options`: same, once, via the same
 *   migrate-version pattern as mankai_portal_register_document_template_capabilities().
 * Effective access is unchanged for both — mankai_portal_expense_user_has_cap()
 * already resolved the cap true for exactly these users, because
 * mankai_portal_user_can_manage_finance() defaults to `manage_options`. No other
 * role is touched, and no role gains finance access it did not have.
 *
 * The delegation path for a non-admin bookkeeper is still the documented
 * `mankai_portal_user_can_manage_finance` filter (src/shared/general.php): that is
 * what the Expenses screens and every other finance surface read. This only
 * makes the capability itself real and grantable.
 *
 * (Until 2026-09-28 this function and its hook sat inside the filter above, which also had lost its
 * `return $allcaps;`: every expense capability check answered no, and a second one in a request was a
 * fatal redeclare.)
 *
 * @return void
 */
function mankai_portal_register_expense_capabilities() {
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CAP' ) || ! function_exists( 'get_role' ) ) {
		return;
	}
	$cap = MANKAI_PORTAL_EXPENSE_CAP;

	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( $cap ) ) {
		$admin->add_cap( $cap );
	}

	$v = (int) get_option( 'mankai_portal_expense_cap_migrate_v', 0 );
	if ( $v < 1 ) {
		foreach ( wp_roles()->roles as $role_name => $_r ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( 'manage_options' ) && ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
		update_option( 'mankai_portal_expense_cap_migrate_v', 1, true );
	}
}
add_action( 'init', 'mankai_portal_register_expense_capabilities', 5 );

/**
 * Register expense post meta (REST off for Phase 1).
 */
function mankai_portal_expense_register_post_meta() {
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		return;
	}
	$auth = static function ( $allowed, $meta_key, $object_id, $user_id ) {
		if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) ) {
			return false;
		}
		return mankai_portal_user_can_manage_finance( (int) $user_id );
	};

	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID,
		array(
			'type'              => 'integer',
			'single'            => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_AMOUNT,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'mankai_portal_expense_sanitize_amount_meta',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'mankai_portal_expense_sanitize_expense_date_meta',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_CATEGORY,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'sanitize_key',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_NOTES,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'mankai_portal_expense_sanitize_receipt_ids_meta',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'mankai_portal_expense_sanitize_related_note_meta',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
	register_post_meta(
		MANKAI_PORTAL_EXPENSE_CPT,
		MANKAI_PORTAL_EXPENSE_META_TAG_SLUGS,
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'mankai_portal_expense_sanitize_tag_slugs_meta',
			'auth_callback'     => $auth,
			'show_in_rest'      => false,
		)
	);
}
add_action( 'init', 'mankai_portal_expense_register_post_meta', 25 );

/**
 * An expense amount for storage: a non-negative decimal string.
 *
 * @param mixed $value Raw meta.
 * @return string Decimal string safe for storage.
 */
function mankai_portal_expense_sanitize_amount_meta( $value ) {
	$v = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( $value ) : (float) $value;
	if ( $v < 0 ) {
		$v = 0.0;
	}
	return function_exists( 'mankai_portal_round_money' ) ? (string) mankai_portal_round_money( $v ) : (string) round( $v, 2 );
}

/**
 * An expense date for storage as Y-m-d (other readable dates are converted), or '' when unreadable.
 *
 * @param mixed $value Raw meta.
 * @return string Y-m-d or empty.
 */
function mankai_portal_expense_sanitize_expense_date_meta( $value ) {
	$s = sanitize_text_field( (string) $value );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ) {
		return $s;
	}
	$t = strtotime( $s );
	if ( $t ) {
		return function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', $t ) : gmdate( 'Y-m-d', $t );
	}
	return '';
}

/**
 * How the expense list is ordered: by the day the money was spent, newest first, then by when the record was made.
 *
 * It used to sort by the record's own creation time, so an expense typed in today for last month sat at the top
 * of a list whose date column then ran down the page out of order (on the phone and on desktop, which share the
 * list's query). An expense with no date (an old import) still lists, after the dated ones: the date sits in a
 * meta clause that does not need one, so nothing drops out of the list or out of its total.
 *
 * @param array<string, mixed> $query_args WP_Query arguments of the list.
 * @return array<string, mixed> The same arguments with that ordering, and the meta clause it orders by, added.
 */
function mankai_portal_expenses_list_order_args( array $query_args ) {
	$meta = isset( $query_args['meta_query'] ) && is_array( $query_args['meta_query'] ) ? $query_args['meta_query'] : array( 'relation' => 'AND' );

	$meta['cp_expense_date_order'] = array(
		'relation'        => 'OR',
		'cp_expense_date' => array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
			'compare' => 'EXISTS',
			'type'    => 'DATE',
		),
		array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
			'compare' => 'NOT EXISTS',
		),
	);

	$query_args['meta_query'] = $meta;
	$query_args['orderby']    = array(
		'cp_expense_date' => 'DESC',
		'date'            => 'DESC',
		'ID'              => 'DESC',
	);
	unset( $query_args['order'] );
	return $query_args;
}

/**
 * Plain text note (no HTML). Max length 500.
 *
 * @param mixed $value Raw meta.
 * @return string
 */
function mankai_portal_expense_sanitize_related_note_meta( $value ) {
	$s = sanitize_textarea_field( (string) $value );
	$s = wp_strip_all_tags( $s );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $s, 0, 500 );
	}
	return substr( $s, 0, 500 );
}

/**
 * Comma-separated slug list (max 25 tags).
 *
 * @param mixed $value Comma-separated string or array of slugs.
 * @return string
 */
function mankai_portal_expense_sanitize_tag_slugs_meta( $value ) {
	if ( is_array( $value ) ) {
		$parts = $value;
	} else {
		$parts = preg_split( '/\s*,\s*/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
	}
	$out = array();
	foreach ( (array) $parts as $p ) {
		$k = sanitize_key( (string) $p );
		if ( '' !== $k ) {
			$out[] = $k;
		}
	}
	$out = array_values( array_unique( $out ) );
	$out = array_slice( $out, 0, 25 );
	return implode( ',', $out );
}

/**
 * An expense's receipts for storage: the JSON list of its attachment IDs.
 *
 * @param mixed $value Raw meta (JSON string of IDs).
 * @return string JSON array of attachment IDs.
 */
function mankai_portal_expense_sanitize_receipt_ids_meta( $value ) {
	$ids = mankai_portal_expense_sanitize_receipt_attachment_ids( $value );
	return wp_json_encode( $ids );
}

/**
 * Validate meta when an expense post is saved (programmatic or wp-admin).
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 */
function mankai_portal_expense_save_post_validate( $post_id, $post ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! $post || ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || MANKAI_PORTAL_EXPENSE_CPT !== $post->post_type ) {
		return;
	}
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}

	$aid = absint( get_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
	if ( $aid && ! mankai_portal_expense_validate_invoice_account( $aid ) ) {
		delete_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID );
		$aid = 0;
	}

	$raw_ids = get_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, true );
	$ids     = mankai_portal_expense_sanitize_receipt_attachment_ids( $raw_ids );
	$uid     = get_current_user_id();
	if ( $uid ) {
		$ids = mankai_portal_expense_filter_receipt_ids_for_user( $ids, $uid );
	}
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, wp_slash( wp_json_encode( $ids ) ) );

	$amt = get_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, mankai_portal_expense_sanitize_amount_meta( $amt ) );

	$ed = get_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true );
	$ed = mankai_portal_expense_sanitize_expense_date_meta( $ed );
	if ( '' === $ed ) {
		$ed = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, $ed );

	$rn = get_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE, true );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE, mankai_portal_expense_sanitize_related_note_meta( $rn ) );
}

if ( defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && MANKAI_PORTAL_EXPENSE_CPT ) {
	add_action( 'save_post_' . MANKAI_PORTAL_EXPENSE_CPT, 'mankai_portal_expense_save_post_validate', 10, 2 );
}

/**
 * Display label for the general/overhead bucket used across expense pickers.
 *
 * @return string
 */
function mankai_portal_expense_general_account_label() {
	return __( 'General / Overhead', 'mankai-crm' );
}

/**
 * Whether a post is the system General/Overhead invoice account.
 * Read-only (never creates); checks the system-role meta, falling back to the stored option.
 *
 * @param int $post_id Invoice account post ID.
 * @return bool
 */
function mankai_portal_expense_is_overhead_account_id( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY' ) && defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD' ) ) {
		if ( MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD === (string) get_post_meta( $post_id, MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY, true ) ) {
			return true;
		}
	}
	if ( defined( 'MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID' ) ) {
		return absint( get_option( MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID, 0 ) ) === $post_id;
	}
	return false;
}

/**
 * Resolve the General/Overhead account ID for write paths (creates if a finance user can).
 * Use as the default anchor for expenses not tied to a project/session/invoice.
 *
 * @return int Post ID or 0 if unavailable.
 */
function mankai_portal_expense_get_general_account_id() {
	return function_exists( 'mankai_portal_get_or_create_overhead_invoice_account_id' )
		? absint( mankai_portal_get_or_create_overhead_invoice_account_id() )
		: 0;
}

/**
 * Default "Overhead" invoice account (mankai_crm_invoice) for job-cost expenses not tied to a project/session.
 * Created once per site when a finance user hits wp-admin; ID stored in MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID.
 *
 * @return int Post ID or 0 if unavailable.
 */
function mankai_portal_get_or_create_overhead_invoice_account_id() {
	static $cached = null;
	if ( null !== $cached ) {
		return $cached;
	}
	$cached = 0;
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return 0;
	}
	if ( ! defined( 'MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID' ) || ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY' ) || ! defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD' ) ) {
		return 0;
	}
	$opt_key = MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID;
	$role    = MANKAI_PORTAL_INVOICE_ACCOUNT_ROLE_OVERHEAD;
	$mk_sys  = MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY;

	$stored_id = absint( get_option( $opt_key, 0 ) );
	if ( $stored_id && mankai_portal_expense_validate_invoice_account( $stored_id ) && (string) get_post_meta( $stored_id, $mk_sys, true ) === $role ) {
		$cached = $stored_id;
		return $cached;
	}

	$found = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_key'               => $mk_sys,
			'meta_value'             => $role,
		)
	);
	if ( ! empty( $found[0] ) ) {
		$fid = absint( $found[0] );
		update_option( $opt_key, $fid, true );
		$cached = $fid;
		return $cached;
	}

	if ( ! is_admin() || ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return 0;
	}
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return 0;
	}

	$pid = wp_insert_post(
		array(
			'post_type'    => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'  => 'publish',
			'post_title'   => __( 'Overhead', 'mankai-crm' ),
			'post_author'  => (int) $uid,
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $pid ) || ! $pid ) {
		return 0;
	}

	update_post_meta( $pid, 'mankai_client_user_id', 0 );
	update_post_meta( $pid, 'mankai_currency', mankai_portal_get_default_currency() );
	update_post_meta( $pid, 'mankai_payment_mode', 'pay_in_full' );
	update_post_meta( $pid, 'mankai_deposit_percent', 25 );
	update_post_meta( $pid, 'mankai_plan_months', 0 );
	update_post_meta( $pid, 'mankai_finance_charge_percent', '0' );
	update_post_meta( $pid, 'mankai_billing_start_date', '' );
	update_post_meta( $pid, 'mankai_billing_due_day', 0 );
	update_post_meta( $pid, 'mankai_invoice_status', 'open' );
	if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL' ) ) {
		update_post_meta( $pid, 'mankai_invoice_account_category', MANKAI_PORTAL_INVOICE_ACCOUNT_CATEGORY_GENERAL );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ) {
		update_post_meta( $pid, MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY, array() );
	} else {
		update_post_meta( $pid, 'mankai_invoice_line_items', array() );
	}
	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		update_post_meta( $pid, 'mankai_total_amount', mankai_portal_sanitize_decimal( '0' ) );
	} else {
		update_post_meta( $pid, 'mankai_total_amount', '0' );
	}
	update_post_meta( $pid, $mk_sys, $role );
	update_option( $opt_key, $pid, true );
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $pid );
	}

	$cached = $pid;
	return $cached;
}

/**
 * Ensure overhead invoice exists once a finance user loads wp-admin.
 */
function mankai_portal_maybe_ensure_overhead_invoice_account() {
	if ( ! is_admin() || ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}
	mankai_portal_get_or_create_overhead_invoice_account_id();
}
add_action( 'admin_init', 'mankai_portal_maybe_ensure_overhead_invoice_account', 15 );

/**
 * The overhead account's name in the language in force, wherever its title is read (the expense list, its export, the
 * phone app, payments): it was made with the English name ("Overhead"), and a studio reading the CRM in another
 * language reads its own word for it. A name the studio changed stays as it is (mankai_i18n_stock_text()).
 *
 * @param string $title   Post title.
 * @param int    $post_id Post ID.
 * @return string
 */
function mankai_portal_expense_overhead_title( $title, $post_id = 0 ) {
	$id = absint( get_option( MANKAI_PORTAL_OPT_OVERHEAD_INVOICE_ACCOUNT_ID, 0 ) );
	if ( ! $id || (int) $post_id !== $id || ! function_exists( 'mankai_i18n_stock_text' ) ) {
		return $title;
	}
	// the_title is printed as returned, so the title handed back is cleaned like a post title (wp_kses_post()).
	return wp_kses_post(
		(string) mankai_i18n_stock_text(
			(string) $title,
			static function () {
				return __( 'Overhead', 'mankai-crm' );
			}
		)
	);
}
add_filter( 'the_title', 'mankai_portal_expense_overhead_title', 10, 2 );
