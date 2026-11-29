<?php
/**
 * Settings > Communications: its pages.
 *
 * Communications is a rail parent with no page of its own. Its pages:
 *
 *   settings/comm-smtp  Email delivery  - who sends outgoing email, a test email, FluentSMTP setup.
 *   settings/comm-log   Delivery log    - one paginated table of every message
 *                                         the site tried to send.
 *   settings/comm-chat  Live chat       - the public chat bubble's settings.
 *
 * The old `comm-style` (email palette) page is gone: the email design builder
 * replaced palettes, and the slug now forwards to Email delivery
 * (mankai_admin_portal_settings_tab_aliases()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is
// built from $wpdb->prefix; every value goes through prepare().

/**
 * Settings tab slugs owned by the Communications group, in rail order.
 *
 * @return string[]
 */
function mankai_comm_settings_tab_slugs() {
	return array( 'comm-smtp', 'comm-log', 'comm-chat' );
}

/**
 * Whether a settings tab slug belongs to the Communications group.
 *
 * @param string $tab Tab slug.
 * @return bool
 */
function mankai_comm_settings_is_comm_tab( $tab ) {
	return in_array( (string) $tab, mankai_comm_settings_tab_slugs(), true );
}

/**
 * URL for one of the Communications pages.
 *
 * @param string               $tab  Tab slug (comm-smtp|comm-log|comm-chat).
 * @param array<string, mixed> $args Extra query args.
 * @return string
 */
function mankai_comm_settings_tab_url( $tab, array $args = array() ) {
	$tab = mankai_comm_settings_is_comm_tab( $tab ) ? (string) $tab : 'comm-smtp';
	if ( function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		return mankai_admin_portal_get_settings_tab_url( $tab, $args );
	}
	return '';
}

/*
 * -------------------------------------------------------------------------
 * 1. Email delivery
 * -------------------------------------------------------------------------
 */

/**
 * Settings > Communications > Email delivery. Nothing on it is saved, so the
 * command bar shows no Save.
 *
 * @return void
 */
function mankai_comm_settings_render_smtp_page() {
	mankai_settings_print( mankai_comm_settings_smtp_page_nodes() );
	mankai_comm_print_connection_form_script();
}

/**
 * Email delivery as nodes (connection-form.php, read the first time they are asked for): what the PHP page prints
 * and the browser-drawn page draws.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_comm_settings_smtp_page_nodes() {
	if ( ! function_exists( 'mankai_comm_settings_smtp_nodes' ) ) {
		require_once __DIR__ . '/connection-form.php';
	}
	return mankai_comm_settings_smtp_nodes();
}

/*
 * -------------------------------------------------------------------------
 * 2. Delivery log
 * -------------------------------------------------------------------------
 */

/**
 * Status filter options for the delivery log.
 *
 * @return array<string,string> Slug => label ('' = all).
 */
function mankai_comm_settings_log_status_labels() {
	return array(
		''           => __( 'All', 'mankai-crm' ),
		'sent'       => __( 'Sent', 'mankai-crm' ),
		'failed'     => __( 'Failed', 'mankai-crm' ),
		'retrying'   => __( 'Retrying', 'mankai-crm' ),
		'handed_off' => __( 'Handed to a mail plugin', 'mankai-crm' ),
	);
}

/**
 * Status pill class for a delivery-log row.
 *
 * @param string $status Row status.
 * @return string
 */
function mankai_comm_settings_log_status_pill_class( $status ) {
	$map = array(
		'sent'       => 'cp-admin-status--success',
		'failed'     => 'cp-admin-status--danger',
		'retrying'   => 'cp-admin-status--warning',
		'handed_off' => 'cp-admin-status--info',
	);
	return isset( $map[ (string) $status ] ) ? $map[ (string) $status ] : 'cp-admin-status--neutral';
}

/**
 * One page of mankai_mail_log rows plus the matching total.
 *
 * Real SQL LIMIT/OFFSET — the table grows on every send, so the old
 * "SELECT … LIMIT 25" panel could never show anything older than the last day
 * or two on a busy studio.
 *
 * Both filters are index-backed: `status_created (status, created_at)` and
 * `event (event_key, created_at)` (src/core/mail.php). Nothing filters on
 * `transport`, which has no index and would mean a full scan per keystroke.
 * A full address searches `to_hash` (indexed); anything else matches the masked
 * address or the subject.
 *
 * @param string $status   Status filter ('' = all).
 * @param string $event    event_key filter ('' = all kinds).
 * @param int    $paged    1-based page.
 * @param int    $per_page Rows per page.
 * @param string $search   Recipient or subject words ('' = none).
 * @return array{rows:array<int,array<string,mixed>>,total:int}
 */
function mankai_comm_settings_log_query( $status = '', $event = '', $paged = 1, $per_page = 25, $search = '' ) {
	$empty = array(
		'rows'  => array(),
		'total' => 0,
	);

	if ( ! function_exists( 'mankai_mail_log_ready' ) || ! function_exists( 'mankai_mail_log_table' ) || ! mankai_mail_log_ready() ) {
		return $empty;
	}

	global $wpdb;
	if ( ! ( $wpdb instanceof wpdb ) ) {
		return $empty;
	}

	$status   = array_key_exists( (string) $status, mankai_comm_settings_log_status_labels() ) ? (string) $status : '';
	$event    = mankai_comm_settings_log_sanitize_event( $event );
	$paged    = max( 1, (int) $paged );
	$per_page = max( 1, min( 200, (int) $per_page ) );
	$table    = mankai_mail_log_table();

	$clauses = array();
	$params  = array();
	if ( '' !== $status ) {
		$clauses[] = 'status = %s';
		$params[]  = $status;
	}
	if ( '' !== $event ) {
		$clauses[] = 'event_key = %s';
		$params[]  = $event;
	}
	$search = trim( (string) $search );
	if ( '' !== $search && is_email( $search ) && function_exists( 'mankai_mail_to_hash' ) ) {
		$clauses[] = 'to_hash = %s';
		$params[]  = mankai_mail_to_hash( $search );
	} elseif ( '' !== $search ) {
		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$clauses[] = '(to_display LIKE %s OR subject LIKE %s)';
		array_push( $params, $like, $like );
	}
	$where = $clauses ? ' WHERE ' . implode( ' AND ', $clauses ) : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$total = (int) ( $params
		? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table}{$where}", $params ) ) // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where carries the placeholders for $params.
		: $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );

	if ( $total < 1 ) {
		return $empty;
	}

	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	if ( $paged > $max_pages ) {
		$paged = $max_pages;
	}

	$args = array_merge( $params, array( $per_page, ( $paged - 1 ) * $per_page ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $args holds $where's values, then the two LIMIT values.
			"SELECT to_display, recipients, subject, event_key, caller, trigger_type, context_type, context_id, status, transport, transport_detail, from_address, attempts, error, created_at, sent_at
			 FROM {$table}{$where}
			 ORDER BY id DESC
			 LIMIT %d OFFSET %d",
			$args
		),
		ARRAY_A
	);

	return array(
		'rows'  => is_array( $rows ) ? $rows : array(),
		'total' => $total,
	);
}

/**
 * Normalize an incoming event_key filter to one the log actually contains.
 *
 * @param string $event Raw value.
 * @return string Valid event_key, or '' for "all kinds".
 */
function mankai_comm_settings_log_sanitize_event( $event ) {
	$event = trim( (string) $event );
	if ( '' === $event ) {
		return '';
	}
	return array_key_exists( $event, mankai_comm_settings_log_event_options() ) ? $event : '';
}

/**
 * Kinds present in the log, as value => label, for the Kind column filter.
 *
 * DISTINCT over the leading column of the `event (event_key, created_at)` index,
 * so this stays a loose index scan rather than a table scan as the log grows.
 *
 * @return array<string,string> '' => "All kinds", then one entry per stored key.
 */
function mankai_comm_settings_log_event_options() {
	static $cached = null;
	if ( null !== $cached ) {
		return $cached;
	}

	$cached = array( '' => __( 'All kinds', 'mankai-crm' ) );

	if ( ! function_exists( 'mankai_mail_log_ready' ) || ! function_exists( 'mankai_mail_log_table' ) || ! mankai_mail_log_ready() ) {
		return $cached;
	}

	global $wpdb;
	if ( ! ( $wpdb instanceof wpdb ) ) {
		return $cached;
	}

	$table = mankai_mail_log_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$keys = $wpdb->get_col( "SELECT DISTINCT event_key FROM {$table} WHERE event_key <> '' ORDER BY event_key ASC" );

	$found = array();
	foreach ( (array) $keys as $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			continue;
		}
		$found[ $key ] = mankai_comm_settings_log_event_label( $key );
	}
	natcasesort( $found );

	$cached = array_merge( $cached, $found );
	return $cached;
}

/**
 * Human label for a mail-log event_key, when the email-events catalog knows it.
 *
 * @param string $event_key Stored event key.
 * @return string Label, or '' when unknown/blank.
 */
function mankai_comm_settings_log_event_label( $event_key ) {
	$event_key = trim( (string) $event_key );
	if ( '' === $event_key ) {
		return '';
	}

	static $defs = null;
	if ( null === $defs ) {
		$defs = array();
		if ( function_exists( 'mankai_portal_email_events_get_event_definitions' ) ) {
			$got = mankai_portal_email_events_get_event_definitions();
			if ( is_array( $got ) ) {
				$defs = $got;
			}
		}
	}

	$named = mankai_comm_settings_log_site_kind_label( $event_key );
	if ( '' !== $named ) {
		return $named;
	}
	$label = (string) ( $defs[ $event_key ]['label'] ?? '' );
	if ( '' !== $label && $label !== $event_key ) {
		return $label;
	}
	// A custom template saved without a name, or deleted since: its key is a random id.
	if ( 0 === strpos( $event_key, 'custom_' ) ) {
		return __( 'Custom email', 'mankai-crm' );
	}

	return ucfirst( str_replace( array( '_', '-' ), ' ', $event_key ) );
}

/**
 * Label for an email WordPress, another plugin or a theme sent (src/core/mail-observer.php
 * names them), or '' for Mankai's own kinds.
 *
 * @param string $event_key Stored kind.
 * @return string
 */
function mankai_comm_settings_log_site_kind_label( $event_key ) {
	$core = array(
		'wp_retrieve_password'                 => __( 'WordPress: password reset', 'mankai-crm' ),
		'wp_new_user_notification'             => __( 'WordPress: new account', 'mankai-crm' ),
		'wp_new_user_notification_email'       => __( 'WordPress: new account welcome', 'mankai-crm' ),
		'wp_new_user_notification_email_admin' => __( 'WordPress: new account (to admin)', 'mankai-crm' ),
		'wp_password_change_email'             => __( 'WordPress: password changed', 'mankai-crm' ),
		'wp_email_change_email'                => __( 'WordPress: email address changed', 'mankai-crm' ),
		'wp_core_password_change_admin'        => __( 'WordPress: password changed (to admin)', 'mankai-crm' ),
		'wp_core_account_change'               => __( 'WordPress: password or email changed', 'mankai-crm' ),
		'wp_core_email_change_confirm'         => __( 'WordPress: confirm new email address', 'mankai-crm' ),
		'wp_core_privacy'                      => __( 'WordPress: privacy request', 'mankai-crm' ),
		'wp_core_comment'                      => __( 'WordPress: comment notice', 'mankai-crm' ),
		'wp_core_updates'                      => __( 'WordPress: updates notice', 'mankai-crm' ),
		'wp_core_admin_email'                  => __( 'WordPress: site admin email change', 'mankai-crm' ),
		'wp_core_recovery'                     => __( 'WordPress: recovery mode', 'mankai-crm' ),
		'wp_core_other'                        => __( 'WordPress: other', 'mankai-crm' ),
		'mankai_direct'                        => __( 'Mankai CRM: other', 'mankai-crm' ),
		'other'                                => __( 'Other', 'mankai-crm' ),
	);
	if ( isset( $core[ $event_key ] ) ) {
		return $core[ $event_key ];
	}
	foreach ( array(
		'plugin_' => /* translators: %s: plugin folder name. */ __( 'Plugin: %s', 'mankai-crm' ),
		'theme_'  => /* translators: %s: theme folder name. */ __( 'Theme: %s', 'mankai-crm' ),
	) as $prefix => $format ) {
		if ( 0 === strpos( $event_key, $prefix ) ) {
			return sprintf( $format, ucwords( str_replace( array( '-', '_' ), ' ', substr( $event_key, strlen( $prefix ) ) ) ) );
		}
	}
	return '';
}

/**
 * What caused a send, in words: scheduled, a signed-in person or a visitor, and the record.
 *
 * @param array<string,mixed> $row A mankai_mail_log row.
 * @return string
 */
function mankai_comm_settings_log_cause( array $row ) {
	$triggers = array(
		'scheduled' => __( 'Scheduled', 'mankai-crm' ),
		'user'      => __( 'Someone signed in', 'mankai-crm' ),
		'visitor'   => __( 'A visitor', 'mankai-crm' ),
		'cli'       => __( 'Command line', 'mankai-crm' ),
	);
	$parts    = array();
	$trigger  = (string) ( $row['trigger_type'] ?? '' );
	if ( isset( $triggers[ $trigger ] ) ) {
		$parts[] = $triggers[ $trigger ];
	}
	$type = (string) ( $row['context_type'] ?? '' );
	$id   = absint( $row['context_id'] ?? 0 );
	if ( '' !== $type && $id ) {
		$parts[] = ucfirst( str_replace( '_', ' ', $type ) ) . ' #' . $id;
	}
	// The code that sent it, for mail no Mankai event or WordPress function names.
	$key    = (string) ( $row['event_key'] ?? '' );
	$caller = (string) ( $row['caller'] ?? '' );
	if ( '' !== $caller && 0 !== strpos( $key, 'wp_' ) && ( '' === $key || '' !== mankai_comm_settings_log_site_kind_label( $key ) ) ) {
		$parts[] = $caller;
	}
	return implode( ' · ', $parts );
}

/**
 * How a message went out, in words. Rows from before the log knew the details say only
 * whether the Email delivery account carried them.
 *
 * @param array<string,mixed> $row A mankai_mail_log row.
 * @return string
 */
function mankai_comm_settings_log_transport_label( array $row ) {
	$detail = trim( (string) ( $row['transport_detail'] ?? '' ) );
	if ( '' !== $detail ) {
		return $detail;
	}
	$legacy = array(
		'smtp'     => __( 'Your email account', 'mankai-crm' ),
		'php_mail' => __( 'Host mail (PHP mail)', 'mankai-crm' ),
		'plugin'   => __( 'A mail plugin', 'mankai-crm' ),
	);
	return $legacy[ (string) ( $row['transport'] ?? '' ) ] ?? __( 'WordPress', 'mankai-crm' );
}

/**
 * What to do about a failed (or unreported) message, from its error.
 *
 * @param string $status Row status.
 * @param string $error  Stored error.
 * @return string
 */
function mankai_comm_settings_log_error_hint( $status, $error ) {
	if ( 'handed_off' === $status ) {
		return __( 'A mail plugin took this email and never said whether it went. Check that plugin’s own log.', 'mankai-crm' );
	}
	if ( 'failed' !== $status && 'retrying' !== $status ) {
		return '';
	}
	$hints = array(
		'/could not connect|failed to connect|timed out|connection refused|network is unreachable|stream_socket_client/i' => __( 'The site could not reach the mail server; the host is probably blocking mail ports. Use an API connection to your email service in FluentSMTP instead (Email delivery shows how).', 'mankai-crm' ),
		'/authenticat|username and password|\b53[45]\b|invalid login|bad credentials/i' => __( 'The mail server refused the sign-in. Check the username and password in your mail plugin (FluentSMTP: its connection settings); Gmail and Microsoft 365 need an app password.', 'mankai-crm' ),
		'/sender address|not owned by|from address|\b553\b|5\.7\.1|relay/i' => __( 'The mail server refused the From address. In your mail plugin, set the From email to the address you sign in with.', 'mankai-crm' ),
		'/invalid address|recipient|at least one recipient/i' => __( 'The address looks wrong. Check the recipient’s email address.', 'mankai-crm' ),
		'/mail\(\)|instantiate mail function/i' => __( 'The host’s own mail failed. Set up FluentSMTP: Email delivery shows how.', 'mankai-crm' ),
	);
	foreach ( $hints as $pattern => $hint ) {
		if ( preg_match( $pattern, (string) $error ) ) {
			return $hint;
		}
	}
	return __( 'Open Email delivery and send a test email to see what happens now.', 'mankai-crm' );
}

/**
 * Canonical Delivery-log URL for one filter/page combination.
 *
 * Every filter option and pager link is a real href pointing here. The list
 * loads it in place (src/shell/live-list.php), and the link stays the no-JS path
 * *and* the failure path: anything unexpected is an ordinary visit.
 *
 * @param string $status Status filter ('' = all).
 * @param string $event  Kind filter ('' = all kinds).
 * @param int    $paged  1-based page (1 omits the arg).
 * @param string $search Recipient or subject search ('' = none).
 * @return string
 */
function mankai_comm_settings_log_url( $status = '', $event = '', $paged = 1, $search = '' ) {
	$args = array();
	if ( '' !== (string) $status ) {
		$args['cp_mail_status'] = (string) $status;
	}
	if ( '' !== (string) $event ) {
		$args['cp_mail_event'] = (string) $event;
	}
	if ( '' !== (string) $search ) {
		$args['cp_mail_q'] = (string) $search;
	}
	if ( (int) $paged > 1 ) {
		$args['cp_mail_page'] = (int) $paged;
	}
	return mankai_comm_settings_tab_url( 'comm-log', $args );
}

/**
 * Filter state for the current request.
 *
 * @param array<string,mixed> $src $_GET, unslashed.
 * @return array{status:string,event:string,paged:int,search:string}
 */
function mankai_comm_settings_log_read_state( array $src ) {
	$status = isset( $src['cp_mail_status'] ) ? sanitize_key( (string) $src['cp_mail_status'] ) : '';
	if ( ! array_key_exists( $status, mankai_comm_settings_log_status_labels() ) ) {
		$status = '';
	}
	// Not sanitize_key(): event_key is whatever the sender stored, and lowercasing
	// it here would quietly break a filter on a key that is not already snake_case.
	// mankai_comm_settings_log_sanitize_event() is the real guard — it only returns a
	// value that the table itself contains.
	$event = isset( $src['cp_mail_event'] ) ? sanitize_text_field( (string) $src['cp_mail_event'] ) : '';
	$paged = isset( $src['cp_mail_page'] ) ? absint( $src['cp_mail_page'] ) : 1;

	$search = isset( $src['cp_mail_q'] ) ? sanitize_text_field( (string) $src['cp_mail_q'] ) : '';

	return array(
		'status' => $status,
		'event'  => mankai_comm_settings_log_sanitize_event( $event ),
		'paged'  => max( 1, $paged ),
		'search' => function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 100 ) : substr( $search, 0, 100 ),
	);
}

/**
 * How many messages hold each value of one column, among those the other column's filter leaves:
 * the column filters' counts. Both columns lead an index (mankai_comm_settings_log_query()).
 *
 * @param string $column 'status' or 'event'.
 * @param string $other  The other column's filter ('' = all).
 * @return array{counts:array<string,int>,total:int}
 */
function mankai_comm_settings_log_counts( $column, $other ) {
	$out = array(
		'counts' => array(),
		'total'  => 0,
	);
	global $wpdb;
	if ( ! function_exists( 'mankai_mail_log_ready' ) || ! function_exists( 'mankai_mail_log_table' ) || ! mankai_mail_log_ready() || ! ( $wpdb instanceof wpdb ) ) {
		return $out;
	}
	$group = 'status' === $column ? 'status' : 'event_key';
	$where = 'status' === $column ? 'event_key' : 'status';
	if ( '' === (string) $other ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS v, COUNT(*) AS n FROM %i GROUP BY %i', $group, mankai_mail_log_table(), $group ), ARRAY_A );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS v, COUNT(*) AS n FROM %i WHERE %i = %s GROUP BY %i', $group, mankai_mail_log_table(), $where, (string) $other, $group ), ARRAY_A );
	}
	foreach ( (array) $rows as $row ) {
		$out['counts'][ (string) $row['v'] ] = (int) $row['n'];
		$out['total']                       += (int) $row['n'];
	}
	return $out;
}

/**
 * A filtered column's header (Kind or Status): the shared column filter (src/shell/column-filter.php),
 * one option per kind or status with its messages. The header shows the chosen one; choosing it
 * again, or Clear, drops it and keeps the other column's filter. The log redraws in place
 * (src/shell/live-list.php).
 *
 * @param string                                          $key   'event' (Kind) or 'status'.
 * @param array{status:string,event:string,search:string} $state Current filters.
 * @return string Escaped markup.
 */
function mankai_comm_settings_log_column_filter_html( $key, array $state ) {
	if ( ! function_exists( 'mankai_admin_portal_column_filter_html' ) ) {
		return esc_html( 'status' === $key ? __( 'Status', 'mankai-crm' ) : __( 'Kind', 'mankai-crm' ) );
	}
	return mankai_admin_portal_column_filter_html( mankai_comm_settings_log_column_filter_args( $key, $state ) );
}

/**
 * The arguments of a column filter of the log (what mankai_admin_portal_column_filter_html() takes): the page
 * prints them as markup and the browser-drawn page reads them as data.
 *
 * @param string                                          $key   'event' (Kind) or 'status'.
 * @param array{status:string,event:string,search:string} $state Current filters.
 * @return array<string,mixed>
 */
function mankai_comm_settings_log_column_filter_args( $key, array $state ) {
	$is_status = 'status' === $key;
	$label     = $is_status ? __( 'Status', 'mankai-crm' ) : __( 'Kind', 'mankai-crm' );
	$current   = (string) ( $is_status ? $state['status'] : $state['event'] );
	$choices   = array_filter( $is_status ? mankai_comm_settings_log_status_labels() : mankai_comm_settings_log_event_options(), static fn( $slug ) => '' !== (string) $slug, ARRAY_FILTER_USE_KEY );
	$counts    = mankai_comm_settings_log_counts( $key, (string) ( $is_status ? $state['event'] : $state['status'] ) );
	$url       = static fn( $value ) => $is_status ? mankai_comm_settings_log_url( $value, (string) $state['event'], 1, (string) $state['search'] ) : mankai_comm_settings_log_url( (string) $state['status'], $value, 1, (string) $state['search'] );
	$options   = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => (string) $name,
			'count'  => (int) ( $counts['counts'][ $value ] ?? 0 ),
			'active' => $on,
			'url'    => $url( $on ? '' : (string) $value ),
		);
	}
	return array(
		'key'              => 'mail-' . $key,
		'label'            => $label,
		'display'          => (string) ( $choices[ $current ] ?? $label ),
		'active'           => '' !== $current,
		'find_placeholder' => __( 'Search kinds…', 'mankai-crm' ),
		'sections'         => array(
			array(
				'total'   => $counts['total'],
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url'        => $url( '' ),
	);
}

/**
 * What the Delivery log's region holds (the part a filter or the pager redraws in place,
 * src/shell/live-list.php): the table with its column filters and pager, a filtered miss inside
 * the table (so the filters stay to widen), or, when nothing was ever sent, the empty state.
 *
 * @param string $status Status filter.
 * @param string $event  Kind filter.
 * @param int    $paged  1-based page.
 * @param string $search Recipient or subject search.
 * @return string
 */
function mankai_comm_settings_log_results_html( $status = '', $event = '', $paged = 1, $search = '' ) {
	$status_labels = mankai_comm_settings_log_status_labels();
	$status        = array_key_exists( (string) $status, $status_labels ) ? (string) $status : '';
	$event         = mankai_comm_settings_log_sanitize_event( $event );
	$paged         = max( 1, (int) $paged );
	$search        = (string) $search;

	$per_page  = 25;
	$result    = mankai_comm_settings_log_query( $status, $event, $paged, $per_page, $search );
	$rows      = $result['rows'];
	$total     = $result['total'];
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	if ( $paged > $max_pages ) {
		$paged = $max_pages;
	}

	$state    = array(
		'status' => $status,
		'event'  => $event,
		'search' => $search,
	);
	$filtered = ( '' !== $status || '' !== $event || '' !== $search );
	$list_url = mankai_comm_settings_log_url( $status, $event, 1, $search );

	ob_start();

	// Nothing has ever been sent: there is no table to filter, so the empty state
	// stands on its own. A filtered miss is different — see the in-table branch
	// below, which keeps the column filters mounted so the operator can widen the
	// filter instead of only being able to reset it.
	if ( empty( $rows ) && ! $filtered ) {
		mankai_comm_settings_log_echo_empty( false );
		return (string) ob_get_clean();
	}

	echo '<div class="crm-table-wrap cp-comm-log__table-wrap">';
	echo '<table class="crm-table crm-table--hover crm-table--responsive cp-comm-log__table">';
	echo '<thead><tr>';
	echo '<th scope="col" class="cp-comm-log__th-when">' . esc_html__( 'When', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-comm-log__th-to">' . esc_html_x( 'To', 'email recipient', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-comm-log__th-subject">' . esc_html__( 'Subject', 'mankai-crm' ) . '</th>';
	echo '<th scope="col" class="cp-comm-log__th-kind cp-comm-log__th--filter">';
	echo mankai_comm_settings_log_column_filter_html( 'event', $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped markup.
	echo '</th>';
	echo '<th scope="col" class="cp-comm-log__th-status cp-comm-log__th--filter">';
	echo mankai_comm_settings_log_column_filter_html( 'status', $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped markup.
	echo '</th>';
	echo '<th scope="col" class="cp-comm-log__th-transport">' . esc_html__( 'Sent through', 'mankai-crm' ) . '</th>';
	echo '</tr></thead><tbody>';

	if ( empty( $rows ) ) {
		echo '<tr class="cp-comm-log__row cp-comm-log__row--empty"><td class="cp-comm-log__empty-cell" colspan="6">';
		mankai_comm_settings_log_echo_empty( true );
		echo '</td></tr></tbody></table></div>';
		return (string) ob_get_clean();
	}

	foreach ( $rows as $row ) {
		if ( is_array( $row ) ) {
			mankai_comm_settings_log_echo_row( $row, $status_labels );
		}
	}

	echo '</tbody></table>';

	// Pager renders before the wrap closes so it nests inside the same bordered
	// card as the table, not below it — the same shell-portal pattern used by
	// the other list pages (pagination bar inside .crm-table-wrap "(card)"). Its
	// links load in place too.
	if ( function_exists( 'mankai_ap_echo_list_pagination' ) ) {
		echo '<div data-cp-live-links>';
		mankai_ap_echo_list_pagination(
			array(
				'paged'     => $paged,
				'per_page'  => $per_page,
				'total'     => $total,
				'max_pages' => $max_pages,
				'page_arg'  => 'cp_mail_page',
			),
			$list_url,
			array(
				'aria_label' => __( 'Delivery log pagination', 'mankai-crm' ),
				'item_label' => __( 'messages', 'mankai-crm' ),
				'page_arg'   => 'cp_mail_page',
			)
		);
		echo '</div>';
	}

	echo '</div>'; // close crm-table-wrap / cp-comm-log__table-wrap.

	return (string) ob_get_clean();
}

/**
 * One message's row as words: when (date over time), to, subject with its error and hint, kind with its cause,
 * status, and how it went out. Addresses come masked: rows logged before addresses were masked (audit A7-09) are
 * masked here too, and the log never reads an address unmasked.
 *
 * @param array<string,mixed>  $row           A mankai_mail_log row.
 * @param array<string,string> $status_labels Status => label.
 * @return array<string,string> state, date, time, to, more, subject, error, hint, kind, cause, pill_class, pill, attempts, transport, from.
 */
function mankai_comm_settings_log_row_parts( array $row, array $status_labels ) {
	$row_status = (string) ( $row['status'] ?? '' );
	$pill_label = isset( $status_labels[ $row_status ] ) ? $status_labels[ $row_status ] : $row_status;
	if ( '' === trim( (string) $pill_label ) ) {
		$pill_label = __( 'Unknown', 'mankai-crm' );
	}

	$stamp = (string) ( $row['sent_at'] ?? '' );
	if ( '' === $stamp || null === ( $row['sent_at'] ?? null ) ) {
		$stamp = (string) ( $row['created_at'] ?? '' );
	}
	$date = '';
	$time = '';
	if ( '' !== $stamp ) {
		// Stored with gmdate(); shown in the site timezone, the date over the time.
		$local = strtotime( get_date_from_gmt( $stamp ) );
		$date  = mankai_portal_client_date_wall( 'short_year', $local );
		$time  = mankai_portal_client_date_wall( 'time', $local );
	}

	$to = (string) ( $row['to_display'] ?? '' );
	if ( false === strpos( $to, '***' ) && function_exists( 'mankai_mail_to_mask' ) ) {
		$to = mankai_mail_to_mask( $to );
	}

	$attempts = max( 1, absint( $row['attempts'] ?? 1 ) );
	$error    = trim( (string) ( $row['error'] ?? '' ) );
	$more     = absint( $row['recipients'] ?? 1 ) - 1;
	$kind     = mankai_comm_settings_log_event_label( (string) ( $row['event_key'] ?? '' ) );
	$subject  = trim( (string) ( $row['subject'] ?? '' ) );
	$from     = trim( (string) ( $row['from_address'] ?? '' ) );
	return array(
		'state'      => '' !== $row_status ? $row_status : 'unknown',
		'date'       => $date,
		'time'       => $time,
		'to'         => $to,
		/* translators: %d: how many more recipients the email had. */
		'more'       => $more > 0 ? sprintf( _n( '+%d more', '+%d more', $more, 'mankai-crm' ), $more ) : '',
		'subject'    => '' !== $subject ? $subject : '-',
		'error'      => $error,
		'hint'       => mankai_comm_settings_log_error_hint( $row_status, $error ),
		'kind'       => '' !== $kind ? $kind : '-',
		'cause'      => mankai_comm_settings_log_cause( $row ),
		'pill_class' => mankai_comm_settings_log_status_pill_class( $row_status ),
		'pill'       => (string) $pill_label,
		/* translators: %d: number of delivery attempts. */
		'attempts'   => $attempts > 1 ? sprintf( _n( '%d attempt', '%d attempts', $attempts, 'mankai-crm' ), $attempts ) : '',
		'transport'  => mankai_comm_settings_log_transport_label( $row ),
		/* translators: %s: the From name and address the email really went out with. */
		'from'       => '' !== $from ? sprintf( __( 'From %s', 'mankai-crm' ), $from ) : '',
	);
}

/**
 * One message's row: when, to, subject (with the error, if any), kind, status and how it went out.
 *
 * @param array<string,mixed>  $row           A mankai_mail_log row.
 * @param array<string,string> $status_labels Status => label.
 * @return void
 */
function mankai_comm_settings_log_echo_row( array $row, array $status_labels ) {
	$p    = mankai_comm_settings_log_row_parts( $row, $status_labels );
	$when = '' !== $p['date'] ? '<span class="cp-comm-log__date">' . esc_html( $p['date'] ) . '</span><span class="cp-comm-log__time">' . esc_html( $p['time'] ) . '</span>' : '-';

	echo '<tr class="cp-comm-log__row cp-comm-log__row--' . esc_attr( $p['state'] ) . '">';
	echo '<td class="cp-comm-log__when" data-label="' . esc_attr__( 'When', 'mankai-crm' ) . '">' . wp_kses( $when, array( 'span' => array( 'class' => true ) ) ) . '</td>';
	echo '<td class="cp-comm-log__to" data-label="' . esc_attr_x( 'To', 'email recipient', 'mankai-crm' ) . '">' . esc_html( $p['to'] );
	if ( '' !== $p['more'] ) {
		echo ' <span class="cp-comm-log__more">' . esc_html( $p['more'] ) . '</span>';
	}
	echo '</td>';
	echo '<td class="cp-comm-log__subject" data-label="' . esc_attr__( 'Subject', 'mankai-crm' ) . '">';
	echo '<span class="cp-comm-log__subject-text">' . esc_html( $p['subject'] ) . '</span>';
	if ( '' !== $p['error'] ) {
		echo '<span class="cp-comm-log__error">' . esc_html( $p['error'] ) . '</span>';
	}
	if ( '' !== $p['hint'] ) {
		echo '<span class="cp-comm-log__hint">' . esc_html( $p['hint'] ) . '</span>';
	}
	echo '</td>';
	echo '<td class="cp-comm-log__kind" data-label="' . esc_attr__( 'Kind', 'mankai-crm' ) . '">' . esc_html( $p['kind'] );
	if ( '' !== $p['cause'] ) {
		echo '<span class="cp-comm-log__cause">' . esc_html( $p['cause'] ) . '</span>';
	}
	echo '</td>';
	echo '<td class="cp-comm-log__status" data-label="' . esc_attr__( 'Status', 'mankai-crm' ) . '">';
	echo '<span class="cp-admin-status crm-status ' . esc_attr( $p['pill_class'] ) . '">' . esc_html( $p['pill'] ) . '</span>';
	if ( '' !== $p['attempts'] ) {
		echo ' <span class="cp-comm-log__attempts">' . esc_html( $p['attempts'] ) . '</span>';
	}
	echo '</td>';
	echo '<td class="cp-comm-log__transport" data-label="' . esc_attr__( 'Sent through', 'mankai-crm' ) . '">';
	echo esc_html( $p['transport'] );
	if ( '' !== $p['from'] ) {
		echo '<span class="cp-comm-log__from">' . esc_html( $p['from'] ) . '</span>';
	}
	echo '</td>';
	echo '</tr>';
}

/**
 * The words of the log's two empty states: nothing ever sent, and a filtered miss.
 *
 * @return array{title:string,text:string,filtered_title:string,clear:string}
 */
function mankai_comm_settings_log_empty_words() {
	return array(
		'title'          => __( 'Nothing has been sent yet', 'mankai-crm' ),
		'text'           => __( 'Invoices, booking confirmations and replies show up here once they go out.', 'mankai-crm' ),
		'filtered_title' => __( 'Nothing matches those filters', 'mankai-crm' ),
		'clear'          => __( 'Clear filters', 'mankai-crm' ),
	);
}

/**
 * The log's empty state: nothing ever sent (on its own), or a filtered miss (inside the table's
 * one row, with Clear filters, which loads in place).
 *
 * @param bool $filtered Whether the filters left nothing.
 * @return void
 */
function mankai_comm_settings_log_echo_empty( $filtered ) {
	$words = mankai_comm_settings_log_empty_words();
	echo '<div class="crm-empty cp-comm-log__empty' . ( $filtered ? ' cp-comm-log__empty--inline" role="status" data-cp-live-links>' : '" role="status">' );
	if ( function_exists( 'mankai_illust_empty_markup' ) ) {
		echo mankai_illust_empty_markup( 'no-messages', (bool) $filtered ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes.
	} else {
		echo '<span class="dashicons dashicons-email-alt crm-empty__icon-dash" aria-hidden="true"></span>';
	}
	if ( $filtered ) {
		echo '<p class="crm-empty__title">' . esc_html( $words['filtered_title'] ) . '</p>';
		echo '<a href="' . esc_url( mankai_comm_settings_log_url() ) . '" class="crm-btn crm-btn--secondary crm-empty__cta">' . esc_html( $words['clear'] ) . '</a>';
	} else {
		echo '<p class="crm-empty__title">' . esc_html( $words['title'] ) . '</p>';
		echo '<p class="crm-empty__text">' . esc_html( $words['text'] ) . '</p>';
	}
	echo '</div>';
}

/**
 * The recipient search: the shared list search form, submitting in place and carrying the
 * column filters.
 *
 * @param array{status:string,event:string,search:string} $state Current filters.
 * @return void
 */
function mankai_comm_settings_log_echo_search( array $state ) {
	if ( ! function_exists( 'mankai_portal_echo_get_form_open' ) || ! function_exists( 'mankai_admin_portal_live_form_attrs' ) ) {
		return;
	}
	echo '<div class="cp-comm-log__search" role="search">';
	mankai_portal_echo_get_form_open( mankai_comm_settings_log_url(), 'cp-admin-filter-search cp-ap-list-search-form cp-ap-list-search-form--joined', array( 'cp_mail_q', 'cp_mail_status', 'cp_mail_event', 'cp_mail_page' ), '', '', mankai_admin_portal_live_form_attrs( 'mail-log-search' ) );
	foreach ( array_filter(
		array(
			'cp_mail_status' => $state['status'],
			'cp_mail_event'  => $state['event'],
		),
		'strlen'
	) as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
	}
	echo '<input type="search" name="cp_mail_q" value="' . esc_attr( $state['search'] ) . '" aria-label="' . esc_attr__( 'Search by recipient or subject', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Recipient email or subject…', 'mankai-crm' ) . '" class="cp-admin-filter-search__input" />';
	echo '<button type="submit" class="crm-btn crm-btn--secondary cp-ap-list-search-submit cp-ap-list-search-submit--icon" aria-label="' . esc_attr__( 'Search', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-search cp-ap-list-search-submit__icon" aria-hidden="true"></span>';
	echo '<span class="screen-reader-text">' . esc_html__( 'Search', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</form>';
	echo '</div>';
}

/**
 * Settings → Communications → Delivery log.
 *
 * One flat, full-width table. The status pill row this page shipped with is gone:
 * filtering lives on the column headers it filters (Kind, Status), the shared
 * column filters, and a filter, Clear or the pager redraws #cp-comm-log-results in
 * place (src/shell/live-list.php), the address following each view.
 *
 * @return void
 */
function mankai_comm_settings_render_log_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$state = mankai_comm_settings_log_read_state( wp_unslash( mankai_request_get_source() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	echo '<div class="cp-comm-log" id="cp-comm-log">';
	echo '<div class="cp-comm-log__head">';
	echo '<p class="cp-comm-log__lead">' . esc_html__( 'Every email this site has tried to send, newest first, kept for 90 days. Addresses are partly hidden; search by a full address to find someone.', 'mankai-crm' ) . '</p>';
	mankai_comm_settings_log_echo_search( $state );
	echo '</div>';

	echo '<div class="cp-comm-log__results" id="cp-comm-log-results" role="region" aria-label="' . esc_attr__( 'Delivery log', 'mankai-crm' ) . '"' . mankai_admin_portal_live_region_attrs( 'mail-log' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an escaped attribute.
	echo mankai_comm_settings_log_results_html( $state['status'], $state['event'], $state['paged'], $state['search'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fully escaped in mankai_comm_settings_log_results_html().
	echo '</div>';

	echo '</div>';
}

/*
 * -------------------------------------------------------------------------
 * 3. Live chat
 * -------------------------------------------------------------------------
 */

/**
 * Settings → Communications → Live chat.
 *
 * @param bool $portal_shell Whether the shell command bar owns the save CTA.
 * @return void
 */
function mankai_comm_settings_render_chat_page( $portal_shell = false ) {
	if ( function_exists( 'mankai_conv_render_widget_settings_form' ) ) {
		mankai_conv_render_widget_settings_form( array( 'hide_inline_save' => (bool) $portal_shell ) );
		return;
	}
	echo '<p class="cps-page__empty">' . esc_html__( 'The chat assistant isn’t loaded, so its settings can’t be shown.', 'mankai-crm' ) . '</p>';
}
