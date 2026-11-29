<?php
/**
 * Approvals: a change a connected app asked for in `ask` mode (permissions.php), kept as a draft until someone at the
 * studio sends it or does not (Settings > Approvals, and "Approvals waiting" on the Overview's to-do list).
 *
 * The app is answered at once with `waiting_for_approval` and the draft's id, and can ask how it went with the
 * `approvals.check` ability. On Send, Mankai checks again that the person sending may do it and may touch the record,
 * then runs the ability as them, and the activity log says who drafted it and who approved it. A draft nobody decides
 * expires after 14 days with nothing sent; a decided one stays listed for 30 days.
 *
 * Stored in the `mankai_api_approvals` option (not autoloaded), newest first, at most 300, with how many wait in
 * `mankai_api_approvals_waiting` (autoloaded). Each draft:
 * `id`, `ability`, `input` (clean), `summary` and `changes` (its dry run), `connection` (id, '' for an assistant
 * signed in as a person), `app` (name), `user_id` (the person it acts as), `key` (its idempotency key's hash),
 * `created`, `status` (`waiting`, `sending` while it runs, `sent`, `declined`, `expired`, `failed`), `decided`,
 * `decided_by`, `note`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option the drafts are kept in.
 *
 * @return string
 */
function mankai_api_approvals_option() {
	return 'mankai_api_approvals';
}

/**
 * How long a draft waits, and how long a decided one stays listed, in seconds.
 *
 * @return array{wait:int,keep:int}
 */
function mankai_api_approvals_ages() {
	return array(
		'wait' => 14 * DAY_IN_SECONDS,
		'keep' => 30 * DAY_IN_SECONDS,
	);
}

/**
 * Every draft, newest first: undecided ones past their time marked expired, old decided ones dropped.
 *
 * @param int|null $now Unix time (tests), or null for now.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_approvals( $now = null ) {
	$now    = null === $now ? time() : (int) $now;
	$ages   = mankai_api_approvals_ages();
	$stored = get_option( mankai_api_approvals_option(), array() );
	$out    = array();
	foreach ( is_array( $stored ) ? $stored : array() as $item ) {
		if ( ! is_array( $item ) || empty( $item['id'] ) ) {
			continue;
		}
		if ( 'waiting' === ( $item['status'] ?? '' ) && $now - (int) $item['created'] > $ages['wait'] ) {
			$item['status']  = 'expired';
			$item['decided'] = (int) $item['created'] + $ages['wait'];
		}
		if ( 'waiting' !== $item['status'] && $now - (int) ( $item['decided'] ?? 0 ) > $ages['keep'] ) {
			continue;
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * Save the drafts.
 *
 * @param array<int,array<string,mixed>> $items Newest first.
 * @return void
 */
function mankai_api_approvals_save( array $items ) {
	$items = array_slice( array_values( $items ), 0, 300 );
	update_option( mankai_api_approvals_option(), $items, false );
	$waiting = count(
		array_filter(
			$items,
			static function ( $item ) {
				return 'waiting' === ( $item['status'] ?? '' );
			}
		)
	);
	if ( (int) get_option( mankai_api_approvals_count_option(), 0 ) !== $waiting ) {
		update_option( mankai_api_approvals_count_option(), $waiting, true );
	}
}

/**
 * The option that holds how many drafts wait (autoloaded, so the Overview knows without reading the drafts).
 *
 * @return string
 */
function mankai_api_approvals_count_option() {
	return 'mankai_api_approvals_waiting';
}

/**
 * One draft, or null.
 *
 * @param string $id Its id.
 * @return array<string,mixed>|null
 */
function mankai_api_approval( $id ) {
	foreach ( mankai_api_approvals() as $item ) {
		if ( (string) $item['id'] === (string) $id ) {
			return $item;
		}
	}
	return null;
}

/**
 * Write one draft back.
 *
 * @param array<string,mixed> $changed The draft, changed.
 * @return void
 */
function mankai_api_approval_put( array $changed ) {
	$items = mankai_api_approvals();
	foreach ( $items as $i => $item ) {
		if ( $item['id'] === $changed['id'] ) {
			$items[ $i ] = $changed;
			mankai_api_approvals_save( $items );
			return;
		}
	}
	array_unshift( $items, $changed );
	mankai_api_approvals_save( $items );
}

/**
 * The drafts still waiting that the current person may decide.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_approvals_waiting() {
	$out = array();
	foreach ( mankai_api_approvals() as $item ) {
		if ( 'waiting' === $item['status'] && mankai_api_user_can_approve( $item ) ) {
			$out[] = $item;
		}
	}
	return $out;
}

/**
 * Whether the current person may decide a draft: staff who run the studio; for anything about money, only staff who
 * manage it.
 *
 * @param array<string,mixed> $item The draft.
 * @return bool
 */
function mankai_api_user_can_approve( array $item ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$ability = mankai_api_ability( (string) $item['ability'] );
	$area    = null !== $ability ? explode( '.', (string) $ability['scope'] )[0] : '';
	return 'money' !== $area || ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() );
}

/**
 * Keep a change as a draft for the studio, and the answer the app gets. The same call sent again with the same
 * idempotency key answers the draft it made the first time.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context, with `caller`.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_approval_queue( array $ability, array $input, array $context ) {
	$connection = is_array( $context['caller']['connection'] ?? null ) ? $context['caller']['connection'] : array();
	$key        = mankai_api_idempotency_store_key( $ability, $context );
	if ( '' !== $key ) {
		foreach ( mankai_api_approvals() as $item ) {
			if ( ( $item['key'] ?? '' ) === $key ) {
				return mankai_api_approval_answer( $item );
			}
		}
	}
	$said = mankai_api_dry_run( $ability, $input, $context );
	if ( is_wp_error( $said ) ) {
		return $said;
	}
	$item = array(
		'id'         => 'ap-' . strtolower( wp_generate_password( 12, false, false ) ),
		'ability'    => $ability['name'],
		'input'      => $input,
		'summary'    => $said['summary'],
		'changes'    => $said['changes'],
		'connection' => (string) ( $connection['id'] ?? '' ),
		'app'        => (string) ( $connection['name'] ?? __( 'An AI assistant', 'mankai-crm' ) ),
		'user_id'    => (int) get_current_user_id(),
		'key'        => $key,
		'created'    => time(),
		'status'     => 'waiting',
		'decided'    => 0,
		'decided_by' => 0,
		'note'       => '',
	);
	mankai_api_approval_put( $item );
	/**
	 * Fires when a connected app's change is waiting for the studio's approval.
	 *
	 * @param array<string,mixed> $item The draft.
	 */
	do_action( 'mankai_api_approval_waiting', $item );
	return mankai_api_approval_answer( $item );
}

/**
 * What an app is told about its draft.
 *
 * @param array<string,mixed> $item The draft.
 * @return array<string,mixed>
 */
function mankai_api_approval_answer( array $item ) {
	$words = array(
		'waiting'  => __( 'Waiting for the studio to approve it. Nothing has been sent or changed yet.', 'mankai-crm' ),
		'sending'  => __( 'The studio approved it, and it is being done now.', 'mankai-crm' ),
		'sent'     => __( 'The studio approved it, and it was done.', 'mankai-crm' ),
		'declined' => __( 'The studio decided not to send it. Nothing was sent or changed.', 'mankai-crm' ),
		'expired'  => __( 'Nobody approved it in 14 days, so it expired. Nothing was sent or changed.', 'mankai-crm' ),
		'failed'   => __( 'The studio approved it, but it could not be done.', 'mankai-crm' ),
	);
	return array(
		'status'      => 'waiting' === $item['status'] ? 'waiting_for_approval' : (string) $item['status'],
		'approval_id' => (string) $item['id'],
		'summary'     => (string) $item['summary'],
		'message'     => $words[ $item['status'] ] ?? '',
	);
}

require_once __DIR__ . '/approvals-decide.php';
