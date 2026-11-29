<?php
/**
 * What the Overview's To do card is made of: one function per kind of work, each answering with the group
 * (key, label, count, more_url, rows most urgent first) or an empty array while nothing is waiting. The
 * card itself and the rule that picks its five rows are in overview-todo.php.
 *
 * Every count is the number of rows the list the group links to holds, because each group reads its
 * list's own rule: Replies is the Messages Needs Reply tab (and its badge), New inquiries is the
 * Clients list's New inquiries choice, Payments past due and Quote changes requested are the Invoices
 * list's Overdue status and the Quotes list's Changes requested status. The three groups that read a
 * whole list are kept, every row of them, for ten minutes (the Overview's KPI cache works the same way)
 * and dropped the moment an invoice, payment, quote, session, lead or client changes.
 *
 * Today's Tasks (src/shell/minibrain-todo.php) reads these same sources for all of their rows, so the
 * deck holds what the card counts. Each row therefore carries what that deck needs besides what the
 * card prints: `id` (the item key a snooze is stored under), `entity_type`, `entity_id` and `who`.
 *
 * Most urgent first means: the reply waiting longest, the newest inquiry (a fresh one is where a quick
 * answer counts most; the Clients list still keeps its own longest-waiting-first order), the most overdue
 * payment, the quote asked about longest ago.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A UTC datetime from the conversations table as a Unix timestamp.
 *
 * @param string $utc "Y-m-d H:i:s" in UTC.
 * @return int 0 when empty or unreadable.
 */
function mankai_dashboard_overview_todo_utc_ts( $utc ) {
	$utc = trim( (string) $utc );
	return '' === $utc ? 0 : (int) strtotime( $utc . ' UTC' );
}

/**
 * How long something has been waiting, as a pill: a plain solid pill at first, red once it reads two days or
 * more (the count rounds, so a day and a half already says "2 days": the colour follows the words).
 *
 * @param int    $since Unix timestamp it started waiting.
 * @param int    $now   Unix timestamp for now.
 * @param string $style 'waiting' reads "Waiting 2 days"; anything else reads "2 days ago".
 * @return array{0:string,1:string} Pill tone and text; empty without a start time.
 */
function mankai_dashboard_overview_todo_age_pill( $since, $now, $style ) {
	$since = (int) $since;
	if ( $since < 1 || (int) $now < $since ) {
		return array();
	}
	return array(
		( (int) $now - $since ) >= (int) ( 1.5 * DAY_IN_SECONDS ) ? 'red' : '',
		'waiting' === $style
			/* translators: %s: how long, e.g. "2 days" */
			? sprintf( __( 'Waiting %s', 'mankai-crm' ), mankai_portal_time_span( $since, (int) $now ) )
			: mankai_portal_time_ago( $since, (int) $now ),
	);
}

/**
 * Replies: conversations the Messages Needs Reply tab lists, the longest-waiting first, less the ones where the
 * client only ticked a task card (nothing was written, so there is nothing to answer). The count is that tab's count
 * less those, so it can read lower than the Messages badge.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix timestamp for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_replies( $limit = 5, $now = 0 ) {
	if ( ! function_exists( 'mankai_conv_staff_needs_reply_count' ) || ! function_exists( 'mankai_conv_user_is_staff' ) || ! mankai_conv_user_is_staff() ) {
		return array();
	}
	$count = (int) mankai_conv_staff_needs_reply_count();
	if ( $count < 1 ) {
		return array();
	}
	$waiting = function_exists( 'mankai_conv_staff_oldest_waiting_ids' ) ? mankai_conv_staff_oldest_waiting_ids( 500 ) : array();
	$ticked  = function_exists( 'mankai_conv_staff_card_only_waiting_ids' ) ? mankai_conv_staff_card_only_waiting_ids( $waiting ) : array();
	$count   = max( 0, $count - count( $ticked ) );
	if ( $count < 1 ) {
		return array();
	}
	$ids = array_slice( array_values( array_diff( $waiting, $ticked ) ), 0, max( 1, (int) $limit ) );
	$by  = array();
	if ( $ids && function_exists( 'mankai_conv_staff_query_list' ) ) {
		// The Messages list reads 50 conversations at most per query.
		foreach ( array_chunk( $ids, 50 ) as $chunk ) {
			$list = mankai_conv_staff_query_list( '', '', 1, count( $chunk ), 0, array( 'ids' => $chunk ) );
			foreach ( (array) ( $list['rows'] ?? array() ) as $found ) {
				$by[ (int) $found['id'] ] = $found;
			}
		}
	}
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$rows = array();
	foreach ( $ids as $id ) {
		if ( ! isset( $by[ $id ] ) ) {
			continue;
		}
		$rows[] = array(
			'id'          => 'comm_reply_' . $id,
			'entity_type' => 'conversation',
			'entity_id'   => $id,
			'who'         => (string) $by[ $id ]['display_name'],
			'icon'        => 'message',
			'tone'        => 'blue',
			/* translators: %s: the client's name */
			'title'       => sprintf( __( 'Reply to %s', 'mankai-crm' ), (string) $by[ $id ]['display_name'] ),
			'sub'         => (string) ( $by[ $id ]['preview'] ?? '' ),
			'pill'        => mankai_dashboard_overview_todo_age_pill( mankai_dashboard_overview_todo_utc_ts( (string) ( $by[ $id ]['last_client_at'] ?? '' ) ), $now, 'waiting' ),
			'url'         => function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( $id ) : '',
		);
	}
	return array(
		'key'      => 'replies',
		'label'    => __( 'Replies', 'mankai-crm' ),
		'count'    => $count,
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_conv_staff_list_url' ) ? mankai_conv_staff_list_url( array( 'bucket' => 'needs_reply' ) ) : '',
	);
}

/**
 * Where an inquiry came from, in the words the studio would use: the form it came through, else its source.
 *
 * @param int $lead_id Lead post ID.
 * @return string '' when it says nothing useful.
 */
function mankai_dashboard_overview_todo_lead_source( $lead_id ) {
	$form = absint( get_post_meta( $lead_id, 'mankai_intake_form_id', true ) );
	if ( $form && '' !== trim( (string) get_the_title( $form ) ) ) {
		return trim( (string) get_the_title( $form ) );
	}
	$source = trim( (string) get_post_meta( $lead_id, 'mankai_source', true ) );
	$named  = array(
		'communications_email' => __( 'Email', 'mankai-crm' ),
		'contact_form'         => __( 'Contact form', 'mankai-crm' ),
		'studio'               => __( 'Added by you', 'mankai-crm' ),
	);
	if ( isset( $named[ $source ] ) ) {
		return $named[ $source ];
	}
	if ( 0 === strpos( $source, 'http' ) ) {
		return __( 'Website form', 'mankai-crm' );
	}
	return false === strpos( $source, ' ' ) && false !== strpos( $source, '_' ) ? ucfirst( str_replace( '_', ' ', $source ) ) : $source;
}

/**
 * The people the Clients list's New inquiries choice holds: how many, and who, the newest first. It is that
 * choice's own rule (src/features/clients/new-inquiries.php) run over the same directory the list is made
 * from, so the count is the number of rows the list holds.
 *
 * @return array{count:int,rows:array<int,array<string,mixed>>}
 */
function mankai_dashboard_overview_todo_inquiries_data() {
	$none = array(
		'count' => 0,
		'rows'  => array(),
	);
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}
	if ( ! function_exists( 'mankai_clients_new_inquiry_people' ) || ! function_exists( 'mankai_admin_portal_classify_users' ) || ! function_exists( 'mankai_admin_portal_append_email_only_leads' ) ) {
		return $none;
	}
	$people = mankai_clients_new_inquiry_people( mankai_admin_portal_append_email_only_leads( mankai_admin_portal_classify_users() ) );
	$keep   = array();
	// That function lists the longest waiting first; the card wants the newest first.
	foreach ( array_slice( array_reverse( $people ), 0, mankai_dashboard_overview_todo_deck_rows() ) as $person ) {
		$keep[] = array(
			'id'     => (int) $person['lead']['id'],
			'name'   => mankai_clients_directory_entry_name( $person['entry'] ),
			'since'  => (int) $person['lead']['since'],
			'source' => mankai_dashboard_overview_todo_lead_source( (int) $person['lead']['id'] ),
		);
	}
	return array(
		'count' => count( $people ),
		'rows'  => $keep,
	);
}

/**
 * New inquiries: the Clients list's New inquiries choice, the newest first.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix timestamp for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_inquiries( $limit = 5, $now = 0 ) {
	$data = mankai_dashboard_overview_todo_kept()['inquiries'];
	if ( (int) $data['count'] < 1 ) {
		return array();
	}
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$rows = array();
	foreach ( array_slice( (array) $data['rows'], 0, max( 1, (int) $limit ) ) as $rec ) {
		$rows[] = array(
			'id'          => 'lead_new_' . $rec['id'],
			'entity_type' => 'lead',
			'entity_id'   => $rec['id'],
			'who'         => $rec['name'],
			'icon'        => 'userplus',
			'tone'        => 'violet',
			'title'       => '' !== $rec['name'] ? $rec['name'] : __( 'New inquiry', 'mankai-crm' ),
			'sub'         => $rec['source'],
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['since'], $now, 'ago' ),
			'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'leads', array( 'cp_view_lead' => $rec['id'] ) ) : '',
		);
	}
	return array(
		'key'      => 'inquiries',
		'label'    => __( 'New inquiries', 'mankai-crm' ),
		'count'    => (int) $data['count'],
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'users', array( 'cp_type' => 'inquiry' ) ) : '',
	);
}

/**
 * Drop the kept groups (an invoice, payment, quote, session, lead or client changed).
 *
 * @return void
 */
function mankai_dashboard_overview_todo_cache_clear() {
	delete_transient( 'mankai_dash_todo_kept_v3' );
	// The session and follow-up parts of the card (overview-todo-sessions.php, overview-todo-followups.php).
	delete_transient( 'mankai_dash_todo_sessions_v1' );
	delete_transient( 'mankai_dash_todo_follow_v1' );
}

/**
 * Days past its due date after which a balance is an old one: the payment reminders never go further back than
 * this (src/shared/payment-reminder-ladder.php), so it is a stale debt, not a task for today.
 *
 * @return int
 */
function mankai_dashboard_overview_todo_old_days() {
	return function_exists( 'mankai_portal_pay_reminders_max_age_days' ) ? (int) mankai_portal_pay_reminders_max_age_days() : 30;
}

/**
 * Why a past due payment is a task for the studio and not the payment reminders': they are switched off ('off'), they
 * skip this record ('skipped': stopped for it, no client, imported ...), or they have sent all they will for this
 * due date ('cap'). '' means the reminders have it, so it is not a task.
 *
 * @param int  $entity_id Session or invoice post ID.
 * @param bool $ladder    Whether the automatic reminders are on.
 * @return string
 */
function mankai_dashboard_overview_todo_payment_reason( $entity_id, $ladder ) {
	if ( ! $ladder ) {
		return 'off';
	}
	if ( function_exists( 'mankai_portal_pay_reminders_skip_reason' ) && '' !== mankai_portal_pay_reminders_skip_reason( $entity_id ) ) {
		return 'skipped';
	}
	if ( function_exists( 'mankai_portal_obligation_pay_run_is_exhausted' ) && mankai_portal_obligation_pay_run_is_exhausted( $entity_id ) ) {
		return 'cap';
	}
	return '';
}

/**
 * What the Invoices list calls Overdue: how many, and which, in its own order (most overdue first); and,
 * from the same pass over the same snapshot, what is outstanding in all (the list's Outstanding view) and how
 * much of it is past due, per currency. The Money card's Outstanding line reads those totals, so that line, the
 * group's count, "N more" and the Invoices list are one set of rows.
 *
 * @return array{count:int,rows:array<int,array<string,mixed>>,owed:array<string,array{owed:float,late:float}>}
 */
function mankai_dashboard_overview_todo_payments_data() {
	$none = array(
		'count' => 0,
		'rows'  => array(),
		'owed'  => array(),
	);
	if ( ! function_exists( 'mankai_workspace_invoices_snapshot' ) || ! function_exists( 'mankai_workspace_invoices_list_sort' ) ) {
		return $none;
	}
	$site = function_exists( 'mankai_portal_rollup_default_currency' ) ? strtoupper( (string) mankai_portal_rollup_default_currency() ) : 'USD';
	$late = array();
	$owed = array();
	foreach ( (array) ( mankai_workspace_invoices_snapshot()['records'] ?? array() ) as $rec ) {
		$status = (string) ( $rec['st'] ?? '' );
		if ( function_exists( 'mankai_workspace_invoices_list_in_view' ) ? ! mankai_workspace_invoices_list_in_view( $rec, 'outstanding' ) : ! in_array( $status, array( 'open', 'partial', 'overdue' ), true ) ) {
			continue;
		}
		$code = strtoupper( trim( (string) ( $rec['cur'] ?? '' ) ) );
		$code = '' !== $code ? $code : $site;
		$left = max( 0.0, (float) ( $rec['rem'] ?? 0 ) );
		if ( ! isset( $owed[ $code ] ) ) {
			$owed[ $code ] = array(
				'owed' => 0.0,
				'late' => 0.0,
			);
		}
		$owed[ $code ]['owed'] += $left;
		if ( 'overdue' === $status ) {
			$owed[ $code ]['late'] += $left;
			$late[]                 = $rec;
		}
	}
	$ladder = function_exists( 'mankai_portal_pay_reminders_settings' ) ? ! empty( mankai_portal_pay_reminders_settings()['enabled'] ) : false;
	$now    = mankai_dashboard_overview_todo_clock();
	$keep   = array();
	$old    = array();
	foreach ( array_slice( mankai_workspace_invoices_list_sort( $late, 'all', $now ), 0, mankai_dashboard_overview_todo_deck_rows() ) as $rec ) {
		$row  = array(
			'id'   => (int) $rec['id'],
			'kind' => (string) $rec['k'],
			'name' => (string) $rec['n'],
			'who'  => (string) $rec['cn'],
			'cur'  => (string) $rec['cur'],
			'rem'  => (float) $rec['rem'],
			'due'  => (int) $rec['due'],
		);
		$days = $row['due'] > 0 && function_exists( 'mankai_workspace_invoices_list_day_diff' ) ? (int) mankai_workspace_invoices_list_day_diff( $row['due'], $now ) : 0;
		if ( $days > mankai_dashboard_overview_todo_old_days() ) {
			$old[] = $row;
			continue;
		}
		$row['reason'] = mankai_dashboard_overview_todo_payment_reason( $row['id'], $ladder );
		if ( '' !== $row['reason'] ) {
			$keep[] = $row;
		}
	}
	return array(
		'count' => count( $keep ),
		'rows'  => $keep,
		'old'   => $old,
		'owed'  => array_map(
			static function ( $row ) {
				return array(
					'owed' => round( $row['owed'], 2 ),
					'late' => round( $row['late'], 2 ),
				);
			},
			$owed
		),
	);
}

/**
 * What clients owe and how much of it is past due, in the site currency (other currencies by themselves): the
 * figures of the Money card's Outstanding line. It is the invoice snapshot's, the Invoices list's, the Money
 * review's and the Payments past due group's source, read from the same kept copy, so the Overview does not
 * show two different past due totals. Money, so only for a user who manages the studio's finances.
 *
 * @return array{currency:string,owed:float,late:float,other:array<string,float>} Empty without that permission.
 */
function mankai_dashboard_overview_outstanding() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return array();
	}
	$site  = function_exists( 'mankai_portal_rollup_default_currency' ) ? strtoupper( (string) mankai_portal_rollup_default_currency() ) : 'USD';
	$by    = (array) ( mankai_dashboard_overview_todo_kept()['payments']['owed'] ?? array() );
	$other = array();
	foreach ( $by as $code => $row ) {
		if ( (string) $code !== $site && (float) $row['owed'] > 0 ) {
			$other[ (string) $code ] = (float) $row['owed'];
		}
	}
	return array(
		'currency' => $site,
		'owed'     => (float) ( $by[ $site ]['owed'] ?? 0 ),
		'late'     => (float) ( $by[ $site ]['late'] ?? 0 ),
		'other'    => $other,
	);
}

/**
 * What the Quotes list calls Changes requested: how many, and which (asked longest ago first).
 *
 * @return array{count:int,rows:array<int,array<string,mixed>>}
 */
function mankai_dashboard_overview_todo_quotes_data() {
	$none = array(
		'count' => 0,
		'rows'  => array(),
	);
	if ( ! function_exists( 'mankai_quote_workspace_snapshot' ) || ! defined( 'MANKAI_QUOTE_CPT' ) ) {
		return $none;
	}
	$asked = array();
	foreach ( (array) ( mankai_quote_workspace_snapshot()['records'] ?? array() ) as $rec ) {
		if ( 'changes_requested' === ( $rec['st'] ?? '' ) ) {
			$asked[] = $rec;
		}
	}
	usort(
		$asked,
		static function ( $a, $b ) {
			$order = ( (int) $a['chg'] > 0 ? (int) $a['chg'] : PHP_INT_MAX ) <=> ( (int) $b['chg'] > 0 ? (int) $b['chg'] : PHP_INT_MAX );
			return 0 !== $order ? $order : (int) $a['id'] <=> (int) $b['id'];
		}
	);
	$keep = array();
	foreach ( array_slice( $asked, 0, mankai_dashboard_overview_todo_deck_rows() ) as $rec ) {
		$keep[] = array(
			'id'    => (int) $rec['id'],
			'name'  => (string) $rec['n'],
			'who'   => '' !== (string) $rec['cn'] ? (string) $rec['cn'] : (string) $rec['ce'],
			'total' => (float) $rec['tot'],
			'cur'   => (string) $rec['cur'],
			'asked' => (int) $rec['chg'],
		);
	}
	return array(
		'count' => count( $asked ),
		'rows'  => $keep,
	);
}

/**
 * Whether a kept copy holds every row it counts (up to the most Today's Tasks reads of one kind). One made
 * before the rows were all kept holds five at most, and would leave the rest out of Today's Tasks.
 *
 * @param mixed $cached What the transient gave.
 * @return bool
 */
function mankai_dashboard_overview_todo_kept_is_whole( $cached ) {
	if ( ! is_array( $cached ) || ! isset( $cached['payments']['owed'] ) ) {
		return false;
	}
	foreach ( array( 'inquiries', 'payments', 'quotes' ) as $part ) {
		if ( ! isset( $cached[ $part ]['rows'] ) || count( (array) $cached[ $part ]['rows'] ) < min( (int) ( $cached[ $part ]['count'] ?? 0 ), mankai_dashboard_overview_todo_deck_rows() ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The language a kept to-do list was written in. Its rows carry finished words ("Contract not sent yet", a status), so
 * a list kept in one language is made again for a reader in another (a language switch, a studio member who reads
 * the CRM in their own profile language).
 *
 * @return string
 */
function mankai_dashboard_overview_todo_cache_lang() {
	return function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : ( function_exists( 'determine_locale' ) ? (string) determine_locale() : '' );
}

/**
 * Whether a kept to-do list was written in the language in force.
 *
 * @param mixed $cached The kept list.
 * @return bool
 */
function mankai_dashboard_overview_todo_cache_lang_ok( $cached ) {
	return is_array( $cached ) && ( $cached['lang'] ?? null ) === mankai_dashboard_overview_todo_cache_lang();
}

/**
 * The groups that read a whole list (New inquiries, Payments past due, Quote changes requested), every row of
 * them, kept ten minutes and for one day: the card takes its five rows from them and Today's Tasks goes through
 * all. A change to an invoice, payment, quote, session, lead or client drops them
 * (mankai_dashboard_overview_todo_cache_clear()), and a new day starts them over (a payment turns overdue at midnight).
 *
 * @return array{day:string,inquiries:array<string,mixed>,payments:array<string,mixed>,quotes:array<string,mixed>}
 */
function mankai_dashboard_overview_todo_kept() {
	$day    = current_time( 'Y-m-d' );
	$cached = get_transient( 'mankai_dash_todo_kept_v3' );
	if ( ( $cached['day'] ?? '' ) === $day && mankai_dashboard_overview_todo_kept_is_whole( $cached ) && mankai_dashboard_overview_todo_cache_lang_ok( $cached ) ) {
		return $cached;
	}
	$data = array(
		'lang'      => mankai_dashboard_overview_todo_cache_lang(),
		'day'       => $day,
		'inquiries' => mankai_dashboard_overview_todo_inquiries_data(),
		'payments'  => mankai_dashboard_overview_todo_payments_data(),
		'quotes'    => mankai_dashboard_overview_todo_quotes_data(),
	);
	set_transient( 'mankai_dash_todo_kept_v3', $data, 10 * MINUTE_IN_SECONDS );
	return $data;
}

/**
 * An amount the way the Invoices and Quotes lists write it.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_dashboard_overview_todo_money( $amount, $currency ) {
	return function_exists( 'mankai_workspace_money_short' ) ? (string) mankai_workspace_money_short( $amount, $currency ) : number_format_i18n( (float) $amount, 2 );
}

/**
 * The one row that stands for every balance more than 30 days late: how many, how much, and the list they are in.
 *
 * @param array<int,array<string,mixed>> $old Those balances (payments data rows).
 * @param int                            $now Unix time.
 * @return array<string,mixed> A card row.
 */
function mankai_dashboard_overview_todo_old_balances_row( array $old, $now ) {
	$list = array();
	$sum  = array();
	foreach ( $old as $rec ) {
		$code         = strtoupper( (string) $rec['cur'] );
		$sum[ $code ] = ( $sum[ $code ] ?? 0.0 ) + (float) $rec['rem'];
		$days         = $rec['due'] > 0 && function_exists( 'mankai_workspace_invoices_list_day_diff' ) ? max( 0, (int) mankai_workspace_invoices_list_day_diff( $rec['due'], $now ) ) : 0;
		$list[]       = array(
			'who'    => '' !== $rec['who'] ? $rec['who'] : $rec['name'],
			'amount' => mankai_dashboard_overview_todo_money( $rec['rem'], $rec['cur'] ),
			/* translators: %d: days past the due date */
			'late'   => sprintf( _n( '%d day late', '%d days late', $days, 'mankai-crm' ), $days ),
		);
	}
	$totals = array();
	foreach ( $sum as $code => $amount ) {
		$totals[] = mankai_dashboard_overview_todo_money( $amount, $code );
	}
	$count = count( $old );
	return array(
		'id'          => 'fin_old_balances',
		'entity_type' => 'digest',
		'entity_id'   => 0,
		'who'         => '',
		'icon'        => 'receipt',
		'tone'        => 'rose',
		/* translators: %d: how many balances are more than 30 days late */
		'title'       => sprintf( _n( '%d overdue balance older than 30 days', '%d overdue balances older than 30 days', $count, 'mankai-crm' ), $count ),
		'sub'         => implode( ' · ', $totals ),
		'pill'        => array( 'red', __( 'Old', 'mankai-crm' ) ),
		'url'         => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'invoices', array( 'cp_filter_status' => 'overdue' ) ) : '',
		'list'        => array_slice( $list, 0, 12 ),
		'count'       => $count,
	);
}

/**
 * Payments past due: the Invoices list's Overdue status, the most overdue first. Money, so only for a
 * user who manages the studio's finances.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix timestamp for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_payments( $limit = 5, $now = 0 ) {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return array();
	}
	$data = mankai_dashboard_overview_todo_kept()['payments'];
	$old  = (array) ( $data['old'] ?? array() );
	if ( (int) $data['count'] < 1 && ! $old ) {
		return array();
	}
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$rows = array();
	foreach ( array_slice( (array) $data['rows'], 0, max( 1, (int) $limit ) ) as $rec ) {
		$late  = $rec['due'] > 0 && function_exists( 'mankai_workspace_invoices_list_day_diff' ) ? max( 0, (int) mankai_workspace_invoices_list_day_diff( $rec['due'], $now ) ) : 0;
		$money = mankai_dashboard_overview_todo_money( $rec['rem'], $rec['cur'] );
		$url   = '';
		if ( 'sess' === $rec['kind'] && function_exists( 'mankai_workspace_invoices_session_url' ) ) {
			$url = mankai_workspace_invoices_session_url( $rec['id'] );
		} elseif ( function_exists( 'mankai_workspace_url' ) ) {
			$url = mankai_workspace_url(
				array(
					'entity' => 'invoice',
					'route'  => 'invoices',
				),
				array( 'cp_invoice_id' => $rec['id'] )
			);
		}
		$is_session = 'sess' === $rec['kind'];
		$rows[]     = array(
			'id'          => ( $is_session ? 'fin_overdue_' : 'fin_inv_overdue_' ) . $rec['id'],
			'entity_type' => $is_session ? 'session' : 'invoice',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'receipt',
			'tone'        => 'rose',
			'title'       => '' !== $rec['who'] ? $rec['who'] : ( '' !== $rec['name'] ? $rec['name'] : __( 'Past due payment', 'mankai-crm' ) ),
			'sub'         => '' !== $rec['who'] && '' !== $rec['name'] ? $money . ' · ' . $rec['name'] : $money,
			/* translators: %d: days past the due date */
			'pill'        => array( 'red', $late > 0 ? sprintf( _n( '%d day late', '%d days late', $late, 'mankai-crm' ), $late ) : __( 'Past due', 'mankai-crm' ) ),
			'url'         => $url,
			'reason'      => (string) ( $rec['reason'] ?? '' ),
			'amount'      => $money,
			'late'        => $late,
		);
	}
	// The balances too old to chase today are one card at the end, not one card each.
	if ( $old && count( $rows ) < max( 1, (int) $limit ) ) {
		$rows[] = mankai_dashboard_overview_todo_old_balances_row( $old, $now );
	}
	return array(
		'key'      => 'payments',
		'label'    => __( 'Payments past due', 'mankai-crm' ),
		'count'    => (int) $data['count'] + ( $old ? 1 : 0 ),
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'invoices', array( 'cp_filter_status' => 'overdue' ) ) : '',
	);
}

/**
 * Quote changes requested: the Quotes list's Changes requested status, asked longest ago first.
 *
 * @param int $limit Rows to bring.
 * @param int $now   Unix timestamp for now (0: the clock).
 * @return array<string,mixed>
 */
function mankai_dashboard_overview_todo_quotes( $limit = 5, $now = 0 ) {
	$data = mankai_dashboard_overview_todo_kept()['quotes'];
	if ( (int) $data['count'] < 1 ) {
		return array();
	}
	$now  = $now > 0 ? (int) $now : mankai_dashboard_overview_todo_clock();
	$rows = array();
	foreach ( array_slice( (array) $data['rows'], 0, max( 1, (int) $limit ) ) as $rec ) {
		$money  = mankai_dashboard_overview_todo_money( $rec['total'], $rec['cur'] );
		$rows[] = array(
			'id'          => 'quote_changes_' . $rec['id'],
			'entity_type' => 'quote',
			'entity_id'   => $rec['id'],
			'who'         => $rec['who'],
			'icon'        => 'file',
			'tone'        => 'teal',
			'title'       => '' !== $rec['who'] ? $rec['who'] : ( '' !== $rec['name'] ? $rec['name'] : _x( 'Quote', 'price quote document', 'mankai-crm' ) ),
			'sub'         => '' !== $rec['who'] && '' !== $rec['name'] ? $rec['name'] . ' · ' . $money : $money,
			'pill'        => mankai_dashboard_overview_todo_age_pill( $rec['asked'], $now, 'ago' ),
			'url'         => function_exists( 'mankai_workspace_url' ) && function_exists( 'mankai_quote_workspace_provider_min' ) ? mankai_workspace_url( mankai_quote_workspace_provider_min(), array( 'cp_quote_id' => $rec['id'] ) ) : '',
		);
	}
	return array(
		'key'      => 'quotes',
		'label'    => __( 'Quote changes requested', 'mankai-crm' ),
		'count'    => (int) $data['count'],
		'rows'     => $rows,
		'more_url' => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'quotes', array( 'cp_filter_status' => 'changes_requested' ) ) : '',
	);
}
