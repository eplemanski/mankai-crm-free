<?php
/**
 * Where a gallery is, for the studio: its status, what the client has done with their picks,
 * and the next step. One reader for the galleries list (its cards and its stage row) and the
 * gallery editor's status card, so they never disagree. The client's screens read the same
 * order from mankai_portal_gallery_client_stage() (client-stage.php).
 *
 * Stages ('key'), the list group they fall in, their picks pill and the editor's sentence:
 *   draft      drafts     -                 Not shared yet. Publish it when the photos are ready.
 *   waiting    client     No picks yet      Waiting for Luca to pick their 25 included photos.
 *   picking    client     Picking · 4/25    Luca has picked 4 of the 25 included photos and hasn't sent them yet.
 *   paying     client     Payment due       Luca sent 30 picks, 5 more than the 25 included. The extras wait on payment.
 *   picked     picked     Picks in · 25     Luca picked 25 photos. Edit them, then deliver.
 *   shared     shared     -                 Luca can view the photos. Deliver them when you're ready.
 *   delivered  delivered  -                 Delivered Sep 20. Luca has the finished photos.
 *   archived   archived   -                 Archived. The client can't open it.
 * Amber pills are the client's turn, purple is the studio's.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list groups in workflow order, with the pill tone each one's count wears.
 *
 * @return array<string,array{label: string, tone: string}>
 */
function mankai_portal_gallery_staff_stage_groups() {
	return array(
		'drafts'    => array(
			'label' => __( 'Drafts', 'mankai-crm' ),
			'tone'  => 'neutral',
		),
		'client'    => array(
			'label' => __( 'Waiting on client', 'mankai-crm' ),
			'tone'  => 'warning',
		),
		'picked'    => array(
			'label' => __( 'Picks in', 'mankai-crm' ),
			'tone'  => 'accent',
		),
		'shared'    => array(
			'label' => __( 'Shared', 'mankai-crm' ),
			'tone'  => 'info',
		),
		'delivered' => array(
			'label' => __( 'Delivered', 'mankai-crm' ),
			'tone'  => 'success',
		),
		'archived'  => array(
			'label' => __( 'Archived', 'mankai-crm' ),
			'tone'  => 'neutral',
		),
	);
}

/**
 * The client's first name for the stage sentences: the gallery's client, else the session's,
 * else "The client".
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_gallery_staff_stage_client( array $gallery ) {
	$user_id = (int) ( $gallery['client_user_id'] ?? 0 );
	if ( ! $user_id && ! empty( $gallery['session_id'] ) ) {
		$user_id = (int) get_post_meta( (int) $gallery['session_id'], 'mankai_client_user_id', true );
	}
	$user = $user_id ? get_userdata( $user_id ) : false;
	if ( ! $user ) {
		return __( 'The client', 'mankai-crm' );
	}
	$first = trim( (string) get_user_meta( (int) $user->ID, 'first_name', true ) );
	return '' !== $first ? $first : (string) $user->display_name;
}

/**
 * One stage record.
 *
 * @param string                                  $key   Stage key.
 * @param string                                  $group List group.
 * @param array{label: string, tone: string}|null $pill  Picks pill, or null.
 * @param string                                  $short Card text.
 * @param string                                  $next  Editor sentence.
 * @return array{key: string, group: string, pill: array{label: string, tone: string}|null, short: string, next: string}
 */
function mankai_portal_gallery_staff_stage_make( $key, $group, $pill, $short, $next ) {
	return array(
		'key'   => $key,
		'group' => $group,
		'pill'  => $pill,
		'short' => $short,
		'next'  => $next,
	);
}

/**
 * The gallery's stage for the studio.
 *
 * @param array<string,mixed>                 $gallery Gallery record (mankai_portal_get_gallery()).
 * @param array<int,array<string,mixed>>|null $images  Its photos, when already loaded.
 * @return array{key: string, group: string, pill: array{label: string, tone: string}|null, short: string, next: string}
 */
function mankai_portal_gallery_staff_stage( array $gallery, $images = null ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$status     = sanitize_key( (string) ( $gallery['gallery_status'] ?? '' ) );
	$client     = mankai_portal_gallery_staff_stage_client( $gallery );

	if ( 'archived' === $status ) {
		return mankai_portal_gallery_staff_stage_make( 'archived', 'archived', null, __( 'Archived', 'mankai-crm' ), __( 'Archived. The client can’t open it.', 'mankai-crm' ) );
	}
	if ( 'delivered' === $status ) {
		$when  = (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true );
		$time  = '' !== $when ? strtotime( $when ) : false;
		$short = $time
			/* translators: %s: short date, like "Sep 20" */
			? sprintf( __( 'Delivered %s', 'mankai-crm' ), date_i18n( _x( 'M j', 'short date', 'mankai-crm' ), $time ) )
			: __( 'Delivered', 'mankai-crm' );
		/* translators: 1: "Delivered Sep 20", 2: the client's first name */
		return mankai_portal_gallery_staff_stage_make( 'delivered', 'delivered', null, $short, sprintf( __( '%1$s. %2$s has the finished photos.', 'mankai-crm' ), $short, $client ) );
	}
	if ( 'published' !== $status ) {
		return mankai_portal_gallery_staff_stage_make( 'draft', 'drafts', null, __( 'Not shared yet', 'mankai-crm' ), __( 'Not shared yet. Publish it when the photos are ready.', 'mankai-crm' ) );
	}
	if ( ! function_exists( 'mankai_portal_gallery_needs_client_selections' ) || ! mankai_portal_gallery_needs_client_selections( $gallery ) ) {
		/* translators: %s: the client's first name */
		return mankai_portal_gallery_staff_stage_make( 'shared', 'shared', null, __( 'Client can view', 'mankai-crm' ), sprintf( __( '%s can view the photos. Deliver them when you’re ready.', 'mankai-crm' ), $client ) );
	}

	if ( null === $images ) {
		$images = function_exists( 'mankai_portal_get_gallery_images' ) ? mankai_portal_get_gallery_images( $gallery_id ) : array();
	}
	$picked   = count( array_filter( array_column( (array) $images, 'client_selected' ) ) );
	$included = function_exists( 'mankai_portal_resolve_included_images_for_gallery' ) ? (int) mankai_portal_resolve_included_images_for_gallery( $gallery ) : 0;
	return mankai_portal_gallery_staff_stage_picks( $gallery, $client, $picked, $included );
}

/**
 * The stage of a published gallery that asks for picks.
 *
 * Picks count as in once the client has sent at least one and nothing is owed on extras (the
 * same test that freezes them, mankai_portal_gallery_lock_selections_if_settled()).
 *
 * @param array<string,mixed> $gallery  Gallery record.
 * @param string              $client   The client's first name.
 * @param int                 $picked   Photos picked.
 * @param int                 $included Photos the package includes (0 = no limit).
 * @return array{key: string, group: string, pill: array{label: string, tone: string}|null, short: string, next: string}
 */
function mankai_portal_gallery_staff_stage_picks( array $gallery, $client, $picked, $included ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$locked     = (bool) get_post_meta( $gallery_id, 'mankai_selections_locked', true );
	// Picks that are in stay in, with the number sent, after their proofs are removed (pick-record.php).
	$picked = function_exists( 'mankai_portal_gallery_picks_sent' ) ? mankai_portal_gallery_picks_sent( $gallery_id, $picked ) : $picked;
	$sent   = $locked || ( $picked > 0 && get_post_meta( $gallery_id, 'mankai_selections_submitted', true ) );
	$owed   = ( $sent && ! $locked && function_exists( 'mankai_portal_gallery_extras_owed' ) ) ? (float) mankai_portal_gallery_extras_owed( $gallery, $picked ) : 0.0;

	if ( $sent && $owed <= 0 ) {
		$pill = array(
			/* translators: %d: number of photos the client picked */
			'label' => $picked > 0 ? sprintf( __( 'Picks in · %d', 'mankai-crm' ), $picked ) : __( 'Picks in', 'mankai-crm' ),
			'tone'  => 'accent',
		);
		/* translators: 1: the client's first name, 2: number of photos they picked */
		$next = sprintf( _n( '%1$s picked %2$d photo. Edit it, then deliver.', '%1$s picked %2$d photos. Edit them, then deliver.', $picked, 'mankai-crm' ), $client, $picked );
		if ( $picked < 1 ) {
			/* translators: %s: the client's first name */
			$next = sprintf( __( '%s sent their picks. Edit them, then deliver.', 'mankai-crm' ), $client );
		}
		return mankai_portal_gallery_staff_stage_make( 'picked', 'picked', $pill, __( 'Ready to edit', 'mankai-crm' ), $next );
	}
	if ( $sent ) {
		$extras = max( 0, $picked - $included );
		$pill   = array(
			'label' => __( 'Payment due', 'mankai-crm' ),
			'tone'  => 'warning',
		);
		/* translators: %d: number of extra photos */
		$short = sprintf( _n( '%d extra photo', '%d extra photos', $extras, 'mankai-crm' ), $extras );
		/* translators: 1: the client's first name, 2: photos picked, 3: extra photos, 4: photos included */
		$next = sprintf( _n( '%1$s sent %2$d pick, %3$d more than the %4$d included. The extras wait on payment.', '%1$s sent %2$d picks, %3$d more than the %4$d included. The extras wait on payment.', $picked, 'mankai-crm' ), $client, $picked, $extras, $included );
		return mankai_portal_gallery_staff_stage_make( 'paying', 'client', $pill, $short, $next );
	}
	if ( $picked < 1 ) {
		$pill = array(
			'label' => __( 'No picks yet', 'mankai-crm' ),
			'tone'  => 'warning',
		);
		/* translators: %s: the client's first name */
		$short = sprintf( __( 'Waiting on %s', 'mankai-crm' ), $client );
		$next  = $included > 0
			/* translators: 1: the client's first name, 2: number of photos included */
			? sprintf( _n( 'Waiting for %1$s to pick their %2$d included photo.', 'Waiting for %1$s to pick their %2$d included photos.', $included, 'mankai-crm' ), $client, $included )
			/* translators: %s: the client's first name */
			: sprintf( __( 'Waiting for %s to pick photos.', 'mankai-crm' ), $client );
		return mankai_portal_gallery_staff_stage_make( 'waiting', 'client', $pill, $short, $next );
	}
	$pill = array(
		'label' => $included > 0
			/* translators: 1: photos picked, 2: photos included, as in "Picking · 4/25" */
			? sprintf( __( 'Picking · %1$d/%2$d', 'mankai-crm' ), $picked, $included )
			/* translators: %d: photos picked so far */
			: sprintf( __( 'Picking · %d', 'mankai-crm' ), $picked ),
		'tone'  => 'warning',
	);
	$next = $included > 0
		/* translators: 1: the client's first name, 2: photos picked, 3: photos included */
		? sprintf( _n( '%1$s has picked %2$d of the %3$d included photo and hasn’t sent them yet.', '%1$s has picked %2$d of the %3$d included photos and hasn’t sent them yet.', $included, 'mankai-crm' ), $client, $picked, $included )
		/* translators: 1: the client's first name, 2: photos picked */
		: sprintf( _n( '%1$s has picked %2$d photo and hasn’t sent it yet.', '%1$s has picked %2$d photos and hasn’t sent them yet.', $picked, 'mankai-crm' ), $client, $picked );
	return mankai_portal_gallery_staff_stage_make( 'picking', 'client', $pill, __( 'Not sent yet', 'mankai-crm' ), $next );
}

/**
 * A stage as one line: its picks pill (when it has one) and its words, escaped.
 *
 * @param array<string,mixed>  $stage From mankai_portal_gallery_staff_stage().
 * @param string               $words 'next' for the sentence (the editor), 'short' for the few words.
 * @param string               $base  Class of the line; the pill and the words get -pill and -text.
 * @param array<string,string> $attrs More attributes for the line.
 * @return string
 */
function mankai_portal_gallery_staff_stage_line( array $stage, $words = 'short', $base = 'cp-g-stage', array $attrs = array() ) {
	$html = '<p class="' . esc_attr( $base ) . '" data-stage="' . esc_attr( (string) $stage['key'] ) . '"';
	foreach ( $attrs as $name => $value ) {
		$html .= ' ' . sanitize_key( $name ) . '="' . esc_attr( (string) $value ) . '"';
	}
	$html .= '>' . mankai_portal_gallery_staff_stage_pill( $stage, $base . '-pill' );
	$html .= '<span class="' . esc_attr( $base ) . '-text">' . esc_html( (string) ( 'next' === $words ? $stage['next'] : $stage['short'] ) ) . '</span>';
	return $html . '</p>';
}

/**
 * A stage's picks pill, escaped, or '' when the stage has none.
 *
 * @param array<string,mixed> $stage From mankai_portal_gallery_staff_stage().
 * @param string              $cls   Class for the pill besides the status-pill ones.
 * @param string              $title Tooltip, if any.
 * @return string
 */
function mankai_portal_gallery_staff_stage_pill( array $stage, $cls, $title = '' ) {
	if ( empty( $stage['pill'] ) ) {
		return '';
	}
	$tone = sanitize_html_class( (string) $stage['pill']['tone'] );
	return '<span class="' . esc_attr( 'cp-admin-status cp-admin-status--' . $tone . ' ' . $cls ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>' . esc_html( (string) $stage['pill']['label'] ) . '</span>';
}
