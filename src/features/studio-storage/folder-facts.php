<?php
/**
 * Files: whose a numbered folder is, read from its own record.
 *
 * A gallery, a print order or a conversation: its name, its client, its state as a small pill, and where to
 * open it. The Files screens ask through mankai_portal_storage_folder_identity() (index-identity.php). Nothing here
 * writes.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A state as a pill: its words and its colour (a variant of .cp-admin-status).
 *
 * @param string $kind gallery|print|orphan|conversation.
 * @param string $slug The record's own state (a gallery's draft, published, delivered...).
 * @return array{label:string,tone:string} Empty label when there is no state to show.
 */
function mankai_studio_storage_status_pill( $kind, $slug ) {
	$slug = sanitize_key( (string) $slug );
	$maps = array(
		'gallery'      => array(
			'draft'     => array( __( 'Draft', 'mankai-crm' ), 'neutral' ),
			'published' => array( __( 'Published', 'mankai-crm' ), 'info' ),
			'delivered' => array( __( 'Delivered', 'mankai-crm' ), 'success' ),
			'locked'    => array( __( 'Locked', 'mankai-crm' ), 'neutral' ),
			'archived'  => array( __( 'Archived', 'mankai-crm' ), 'neutral' ),
		),
		'print'        => array(
			'pending'         => array( __( 'Awaiting payment', 'mankai-crm' ), 'warning' ),
			'pending_payment' => array( __( 'Awaiting payment', 'mankai-crm' ), 'warning' ),
			'paid'            => array( __( 'New', 'mankai-crm' ), 'info' ),
			'processing'      => array( __( 'Processing', 'mankai-crm' ), 'info' ),
			'printing'        => array( __( 'Printing', 'mankai-crm' ), 'info' ),
			'ready_to_ship'   => array( __( 'Ready to ship', 'mankai-crm' ), 'warning' ),
			'pickup'          => array( __( 'Pickup', 'mankai-crm' ), 'warning' ),
			'shipped'         => array( __( 'Shipped', 'mankai-crm' ), 'info' ),
			'delivered'       => array( __( 'Delivered', 'mankai-crm' ), 'success' ),
			'cancelled'       => array( __( 'Cancelled', 'mankai-crm' ), 'danger' ),
		),
		'conversation' => array(
			'open'     => array( __( 'Open', 'mankai-crm' ), 'info' ),
			'closed'   => array( _x( 'Closed', 'gallery status: closed to new uploads', 'mankai-crm' ), 'neutral' ),
			'archived' => array( __( 'Archived', 'mankai-crm' ), 'neutral' ),
			'spam'     => array( __( 'Spam', 'mankai-crm' ), 'danger' ),
		),
	);
	if ( 'orphan' === $kind ) {
		return array(
			'label' => __( 'No owner', 'mankai-crm' ),
			'tone'  => 'warning',
		);
	}
	if ( '' === $slug ) {
		return array(
			'label' => '',
			'tone'  => 'neutral',
		);
	}
	$hit = $maps[ $kind ][ $slug ] ?? array( ucwords( str_replace( '_', ' ', $slug ) ), 'neutral' );
	return array(
		'label' => $hit[0],
		'tone'  => $hit[1],
	);
}

/**
 * Who a folder belongs to, how it is named and where it is opened, by kind.
 *
 * @param string $kind gallery|print|orphan|conversation.
 * @param int    $id   Folder id.
 * @return array<string, mixed> name, client (always something to print), clientName and clientUrl (empty when
 *         nobody is known), why (the folder's own sentence, also searched), status (the record's own state),
 *         statusLabel, statusTone, openUrl and path.
 */
function mankai_studio_storage_folder_identity( $kind, $id ) {
	$id = (int) $id;
	if ( 'gallery' === $kind ) {
		$who = mankai_studio_storage_gallery_identity( $id );
	} elseif ( 'print' === $kind ) {
		$who = mankai_studio_storage_print_identity( $id );
	} elseif ( 'conversation' === $kind ) {
		$who = mankai_studio_storage_conversation_identity( $id );
	} else {
		$who = array(
			'name'       => 'galleries/' . $id . '/',
			'client'     => __( 'Unknown', 'mankai-crm' ),
			'clientName' => '',
			'clientUrl'  => '',
			'why'        => __( 'Folder is on disk. The gallery post is gone. Safe leftover from a failed delete.', 'mankai-crm' ),
			'status'     => 'orphan',
			'openUrl'    => '',
			'path'       => 'mankai-private/galleries/' . $id . '/',
		);
	}
	$pill               = mankai_studio_storage_status_pill( $kind, (string) $who['status'] );
	$who['statusLabel'] = $pill['label'];
	$who['statusTone']  = $pill['tone'];
	$who['name']        = '' !== (string) $who['name'] ? $who['name'] : mankai_studio_storage_folder_fallback_name( $kind, $id );
	return $who;
}

/**
 * A folder's name when its record has none.
 *
 * @param string $kind gallery|print|orphan|conversation.
 * @param int    $id   Folder id.
 * @return string
 */
function mankai_studio_storage_folder_fallback_name( $kind, $id ) {
	if ( 'print' === $kind ) {
		/* translators: %d: print order number */
		return sprintf( __( 'Print order #%d', 'mankai-crm' ), $id );
	}
	if ( 'conversation' === $kind ) {
		/* translators: %d: conversation number */
		return sprintf( __( 'Conversation #%d', 'mankai-crm' ), $id );
	}
	/* translators: %d: gallery number */
	return sprintf( __( 'Gallery %d', 'mankai-crm' ), $id );
}

/**
 * A gallery folder: its title, client and state.
 *
 * @param int $id Gallery id.
 * @return array<string, mixed> See mankai_studio_storage_folder_identity().
 */
function mankai_studio_storage_gallery_identity( $id ) {
	$g      = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $id ) : false;
	$status = is_array( $g ) ? (string) ( $g['gallery_status'] ?? 'draft' ) : 'draft';
	$uid    = is_array( $g ) ? absint( $g['client_user_id'] ?? 0 ) : 0;
	$user   = ( $uid && function_exists( 'get_userdata' ) ) ? get_userdata( $uid ) : false;
	$name   = $user ? (string) $user->display_name : '';
	if ( 'delivered' === $status ) {
		$why = __( 'Delivered gallery. Client can download.', 'mankai-crm' );
	} elseif ( 'published' === $status ) {
		$why = __( 'Proofing gallery. Client can view and favorite.', 'mankai-crm' );
	} else {
		$why = __( 'Staff-only draft. Client cannot see this. Files still count against storage.', 'mankai-crm' );
	}
	return array(
		'name'       => is_array( $g ) ? (string) ( $g['post_title'] ?? '' ) : '',
		'client'     => '' !== $name ? $name : __( 'No client', 'mankai-crm' ),
		'clientName' => $name,
		'clientUrl'  => ( $user && function_exists( 'mankai_portal_client_profile_url' ) ) ? (string) mankai_portal_client_profile_url( $uid ) : '',
		'why'        => $why,
		'status'     => $status,
		'openUrl'    => function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $id ) ) : '',
		'path'       => 'mankai-private/galleries/' . $id . '/',
	);
}

/**
 * A print order folder: its title, client and state.
 *
 * @param int $id Print order (payment post) id.
 * @return array<string, mixed> See mankai_studio_storage_folder_identity().
 */
function mankai_studio_storage_print_identity( $id ) {
	$post = function_exists( 'get_post' ) ? get_post( $id ) : null;
	$uid  = $post ? absint( get_post_meta( $id, 'mankai_client_user_id', true ) ) : 0;
	$user = ( $uid && function_exists( 'get_userdata' ) ) ? get_userdata( $uid ) : false;
	$name = $user ? (string) $user->display_name : '';
	return array(
		'name'       => $post ? (string) $post->post_title : '',
		'client'     => '' !== $name ? $name : __( 'Print order', 'mankai-crm' ),
		'clientName' => $name,
		'clientUrl'  => ( $user && function_exists( 'mankai_portal_client_profile_url' ) ) ? (string) mankai_portal_client_profile_url( $uid ) : '',
		'why'        => __( 'Copied from a gallery when the order was created. Gallery delete will not remove these.', 'mankai-crm' ),
		'status'     => $post ? (string) get_post_meta( $id, 'mankai_print_order_status', true ) : '',
		'openUrl'    => function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'print-orders', array( 'cp_print_order_id' => $id ) ) : '',
		'path'       => 'mankai-private/print-orders/' . $id . '/',
	);
}

/**
 * A conversation folder: its subject, the client in it and its state.
 *
 * @param int $id Conversation id.
 * @return array<string, mixed> See mankai_studio_storage_folder_identity().
 */
function mankai_studio_storage_conversation_identity( $id ) {
	$row   = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $id ) : null;
	$name  = '';
	$uid   = 0;
	$parts = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $id, 'client' ) : array();
	if ( is_array( $parts ) && $parts ) {
		$name = sanitize_text_field( (string) ( $parts[0]['display_name'] ?? '' ) );
		$uid  = absint( $parts[0]['user_id'] ?? 0 );
	}
	return array(
		'name'       => is_array( $row ) ? sanitize_text_field( (string) ( $row['subject'] ?? '' ) ) : '',
		'client'     => '' !== $name ? $name : __( 'Conversation', 'mankai-crm' ),
		'clientName' => $name,
		'clientUrl'  => ( $uid && function_exists( 'mankai_portal_client_profile_url' ) ) ? (string) mankai_portal_client_profile_url( $uid ) : '',
		'why'        => __( 'Sent in a conversation. Not a website image.', 'mankai-crm' ),
		'status'     => is_array( $row ) ? (string) ( $row['status'] ?? '' ) : '',
		'openUrl'    => function_exists( 'mankai_conv_staff_thread_url' )
			? (string) mankai_conv_staff_thread_url( $id )
			: ( function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'conversations/' . $id ) : '' ),
		'path'       => 'mankai-private/conversations/' . $id . '/',
	);
}
