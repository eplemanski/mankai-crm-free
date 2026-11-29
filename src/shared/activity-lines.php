<?php
/**
 * One activity row as a sentence: "Dana Lee booked a Family session for Oct 24".
 *
 * Built when the row is read, from the ids it keeps, so a renamed client or a moved session
 * reads right and old rows read as well as new ones. Amounts appear only for people who manage
 * the studio's money. When the record a row is about is gone, its stored headline is shown.
 * The sentences themselves: activity-line-sentences.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A row as a sentence, with where it links and how it looks.
 *
 * @param array<string,mixed> $row  An activity log row (metadata as stored or decoded).
 * @param array<string,mixed> $args finance (bool): whether amounts may show. Default: what
 *                                  mankai_portal_user_can_manage_finance() says for the viewer.
 * @return array{who:string,who_id:int,who_kind:string,text:string,html:string,url:string,icon:string,tone:string,kind:string,description:string}
 *         who is the person in bold (who did it, else whose it is; '' when the sentence names
 *         nobody), who_kind staff, client or ''. text is the plain sentence, html the same
 *         escaped with who in <strong>. url is a staff page or ''. icon is a key of
 *         mankai_dashboard_overview_icon(); tone is good, info, warn, bad or muted.
 */
function mankai_portal_activity_line( $row, $args = array() ) {
	$row = function_exists( 'mankai_portal_activity_log_normalize_row' ) ? mankai_portal_activity_log_normalize_row( $row ) : (array) $row;
	// Headlines were stored with their entities ("Print &amp; Product Release"): plain text from here on.
	$row['title'] = mankai_portal_activity_plain( $row['title'] ?? '' );
	$type         = sanitize_key( (string) ( $row['activity_type'] ?? '' ) );
	$meta         = isset( $row['metadata'] ) && is_array( $row['metadata'] ) ? $row['metadata'] : array();
	$info         = mankai_portal_activity_type_info( $type, $meta, (string) ( $row['actor_type'] ?? '' ) );
	$finance      = isset( $args['finance'] ) ? (bool) $args['finance'] : ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() );
	$money        = 'money' === $info['kind'];
	$title        = mankai_portal_activity_translate_title( $type, $row['title'], $meta ); // What the writer stored, in the reader's language.
	if ( $money && ! $finance ) {
		$labels = mankai_portal_activity_type_labels();
		$title  = $labels[ $type ] ?? __( 'Payment activity', 'mankai-crm' ); // The stored headline of a money row carries its amount.
	}

	$c    = mankai_portal_activity_line_context( $row, $type, $meta, $finance );
	$said = $c['gone'] ? mankai_portal_activity_sentence_gone( $c ) : mankai_portal_activity_sentence( $c );
	$line = array(
		'who'         => '',
		'who_id'      => 0,
		'who_kind'    => '',
		'text'        => $title,
		'html'        => esc_html( $title ),
		'url'         => mankai_portal_activity_line_url( $c ),
		'icon'        => $info['icon'],
		'tone'        => mankai_portal_activity_line_tone( $type, $meta, $info['tone'] ),
		'kind'        => $info['kind'],
		'description' => ( $money && ! $finance ) ? '' : mankai_portal_activity_translate_description( (string) ( $row['description'] ?? '' ) ),
	);
	if ( ! is_array( $said ) || '' === (string) ( $said['fmt'] ?? '' ) ) {
		return $line;
	}

	$words = array_map( 'strval', (array) $said['args'] );
	$bold  = isset( $said['bold'] ) ? (int) $said['bold'] : -1;
	$safe  = array_map( 'esc_html', $words );
	if ( $bold >= 0 && isset( $safe[ $bold ] ) && '' !== $safe[ $bold ] ) {
		$person           = 'client' === ( $said['person'] ?? '' ) ? 'client' : 'by';
		$line['who']      = $words[ $bold ];
		$line['who_id']   = 'client' === $person ? (int) $c['client_id'] : (int) $c['by_id'];
		$line['who_kind'] = 'client' === $person ? 'client' : ( 'system' === $c['by_kind'] ? '' : $c['by_kind'] );
		$safe[ $bold ]    = '<strong>' . $safe[ $bold ] . '</strong>';
	}
	$line['text'] = vsprintf( $said['fmt'], $words );
	$line['html'] = vsprintf( esc_html( $said['fmt'] ), $safe );
	return $line;
}

/**
 * A sentence for mankai_portal_activity_line(): a translated format and what fills it.
 *
 * @param string   $fmt    Format with numbered placeholders.
 * @param string[] $args   What fills them.
 * @param string   $person Who the bold placeholder is: by (who did it), client, or '' for nobody.
 * @param int      $bold   Which arg is that person (0 for the first).
 * @return array{fmt:string,args:string[],person:string,bold:int}
 */
function mankai_portal_activity_said( $fmt, array $args = array(), $person = 'by', $bold = 0 ) {
	return array(
		'fmt'    => (string) $fmt,
		'args'   => $args,
		'person' => (string) $person,
		'bold'   => '' === $person ? -1 : (int) $bold,
	);
}

/**
 * Everything a sentence needs to know about one row: who did it, whose it is, its session and
 * the record it is about, read from the records as they are now.
 *
 * @param array<string,mixed> $row     Normalized row.
 * @param string              $type    Activity type slug.
 * @param array<string,mixed> $meta    The row's details.
 * @param bool                $finance Whether amounts may show.
 * @return array<string,mixed>
 */
function mankai_portal_activity_line_context( array $row, $type, array $meta, $finance ) {
	$session_id = absint( $row['session_id'] ?? 0 );
	$object     = sanitize_key( (string) ( $row['object_type'] ?? '' ) );
	$object_id  = absint( $row['object_id'] ?? 0 );
	$client_id  = absint( $row['client_user_id'] ?? 0 );
	if ( '' === $object && '' === (string) ( $row['kind'] ?? '' ) ) {
		// A row from before the new columns, not yet backfilled: work them out now.
		$refs      = mankai_portal_activity_refs( $type, $session_id, absint( $row['project_id'] ?? 0 ), $meta );
		$object    = $refs['object_type'];
		$object_id = $refs['object_id'];
		$client_id = $client_id ? $client_id : $refs['client_user_id'];
	}

	$session_live = $session_id > 0 && mankai_portal_activity_post_live( $session_id );
	$posts        = array( 'session', 'lead', 'quote', 'invoice', 'gallery', 'payment' );
	$gone         = in_array( $object, $posts, true ) && $object_id > 0 && ! mankai_portal_activity_post_live( $object_id );
	$client       = mankai_portal_activity_user_name( $client_id );
	if ( '' === $client && ! $gone ) {
		$client = mankai_portal_activity_record_person( $object, $object_id, $meta );
	}

	$c = array(
		'type'        => $type,
		'meta'        => $meta,
		'title'       => (string) ( $row['title'] ?? '' ),
		'finance'     => (bool) $finance,
		'object_type' => $object,
		'object_id'   => $object_id,
		'gone'        => $gone,
		'session_id'  => $session_live ? $session_id : 0,
		'client_id'   => $client_id,
		'client'      => $client,
		'has_client'  => '' !== $client,
		'a_session'   => mankai_portal_activity_session_phrase( $session_live ? $session_id : 0, false ),
		'the_session' => mankai_portal_activity_session_phrase( $session_live ? $session_id : 0, true ),
	);
	return $c + mankai_portal_activity_line_actor( $row, $type, $c );
}

/**
 * Who did it: a staff member, the client (their own things are theirs whoever the request ran
 * as), or an automation.
 *
 * @param array<string,mixed> $row  Normalized row.
 * @param string              $type Activity type slug.
 * @param array<string,mixed> $c    Context so far (client, client_id).
 * @return array{actor:string,by:string,by_id:int,by_kind:string}
 */
function mankai_portal_activity_line_actor( array $row, $type, array $c ) {
	$actor    = sanitize_key( (string) ( $row['actor_type'] ?? 'system' ) );
	$actor_id = absint( $row['actor_user_id'] ?? 0 );
	if ( 'user' === $actor ) {
		$name = mankai_portal_activity_user_name( $actor_id );
		return array(
			'actor'   => 'user',
			'by'      => '' !== $name ? $name : __( 'The studio', 'mankai-crm' ),
			'by_id'   => $actor_id,
			'by_kind' => 'staff',
		);
	}
	if ( 'client' === $actor || in_array( $type, mankai_portal_activity_client_types(), true ) ) {
		$name = ( $actor_id && $actor_id !== (int) $c['client_id'] ) ? mankai_portal_activity_user_name( $actor_id ) : '';
		$name = '' !== $name ? $name : (string) $c['client'];
		return array(
			'actor'   => 'client',
			'by'      => '' !== $name ? $name : __( 'A client', 'mankai-crm' ),
			'by_id'   => $actor_id ? $actor_id : (int) $c['client_id'],
			'by_kind' => 'client',
		);
	}
	return array(
		'actor'   => 'system',
		'by'      => __( 'An automation', 'mankai-crm' ),
		'by_id'   => 0,
		'by_kind' => 'system',
	);
}

/**
 * A user's display name as plain text.
 *
 * @param int $user_id User ID.
 * @return string '' when there is no such user.
 */
function mankai_portal_activity_user_name( $user_id ) {
	$user_id = absint( $user_id );
	$user    = $user_id ? get_userdata( $user_id ) : false;
	return is_object( $user ) ? trim( wp_strip_all_tags( (string) $user->display_name ) ) : '';
}

/**
 * Whether a post is still there (not deleted, not in the trash). Asked once per post in a
 * request: WordPress keeps no note of a post it didn't find, and a feed of rows about deleted
 * records would otherwise look each one up again for every row.
 *
 * @param int       $post_id Post ID.
 * @param bool|null $gone    True to note, without asking, that the post is gone: the feed says so
 *                           after loading a page's posts in one query (mankai_portal_activity_feed_prime()).
 * @return bool
 */
function mankai_portal_activity_post_live( $post_id, $gone = null ) {
	static $live = array();
	$post_id     = absint( $post_id );
	if ( true === $gone ) {
		$live[ $post_id ] = false;
	}
	if ( ! isset( $live[ $post_id ] ) ) {
		$status           = $post_id ? get_post_status( $post_id ) : false;
		$live[ $post_id ] = false !== $status && 'trash' !== $status;
	}
	return $live[ $post_id ];
}

/**
 * Text with its tags dropped and its entities turned back into characters.
 *
 * @param mixed $text A title, a name.
 * @return string
 */
function mankai_portal_activity_plain( $text ) {
	return trim( wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * A post's own title as plain text.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function mankai_portal_activity_post_title( $post_id ) {
	return $post_id ? mankai_portal_activity_plain( get_post_field( 'post_title', absint( $post_id ), 'raw' ) ) : '';
}

/**
 * The person a record names when they have no account: a lead's or a quote's own name, or
 * the name Messages has for a conversation.
 *
 * @param string              $record    Record type.
 * @param int                 $record_id Record id.
 * @param array<string,mixed> $meta      The row's details.
 * @return string '' when it names nobody.
 */
function mankai_portal_activity_record_person( $record, $record_id, array $meta ) {
	if ( in_array( $record, array( 'lead', 'quote' ), true ) && $record_id ) {
		$name = trim( wp_strip_all_tags( (string) get_post_meta( $record_id, 'mankai_client_name', true ) ) );
		return ( '' !== $name || 'quote' === $record ) ? $name : mankai_portal_activity_post_title( $record_id );
	}
	$conversation = absint( $meta['conversation_id'] ?? 0 );
	if ( 'task' === $record && ! $conversation && function_exists( 'mankai_conv_card_get' ) ) {
		$card         = mankai_conv_card_get( $record_id );
		$conversation = is_array( $card ) ? absint( $card['conversation_id'] ?? 0 ) : 0;
	}
	if ( $conversation ) {
		$people = mankai_portal_activity_conversation_people( array( $conversation ) );
		return (string) ( $people[ $conversation ]['name'] ?? '' );
	}
	return '';
}

/**
 * A session in a sentence: "a Family session for Oct 24", or "the Family session on Oct 24"
 * for one already spoken of. "the session" when there is none to describe.
 *
 * @param int  $session_id Session post ID, or 0.
 * @param bool $definite   True for "the ...".
 * @param bool $with_date  False to leave the date out (a sentence about it moving).
 * @return string
 */
function mankai_portal_activity_session_phrase( $session_id, $definite, $with_date = true ) {
	$type = '';
	$date = '';
	if ( $session_id ) {
		$key  = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
		$type = ( '' !== $key && function_exists( 'mankai_get_session_type_label' ) ) ? trim( wp_strip_all_tags( (string) mankai_get_session_type_label( $key ) ) ) : '';
		// "Family session" is the type "Family": the sentence says "session" itself.
		$word = __( 'session', 'mankai-crm' );
		// A word with Latin letters ends at a word boundary; Chinese and Japanese have none, so their word is cut as it stands.
		$edge = preg_match( '/\p{Latin}/u', $word ) ? '\b' : '';
		$type = trim( (string) preg_replace( '/\s*(?:\bsessions?|' . $edge . preg_quote( $word, '/' ) . ')\s*$/iu', '', $type ) );
		$date = $with_date ? mankai_portal_activity_short_date( (string) get_post_meta( $session_id, 'mankai_session_date', true ) ) : '';
	}
	if ( $definite ) {
		if ( '' !== $type && '' !== $date ) {
			/* translators: 1: session type, e.g. "Family", 2: date, e.g. "Oct 24" */
			return sprintf( __( 'the %1$s session on %2$s', 'mankai-crm' ), $type, $date );
		}
		if ( '' !== $type ) {
			/* translators: %s: session type, e.g. "Family" */
			return sprintf( __( 'the %s session', 'mankai-crm' ), $type );
		}
		/* translators: %s: date, e.g. "Oct 24" */
		return '' !== $date ? sprintf( __( 'the session on %s', 'mankai-crm' ), $date ) : __( 'the session', 'mankai-crm' );
	}
	$an = (bool) preg_match( '/^[aeiou]/i', $type );
	if ( '' !== $type && '' !== $date ) {
		/* translators: 1: session type, e.g. "Family" ("an" before a vowel: "an Engagement session"), 2: date, e.g. "Oct 24" */
		return $an ? sprintf( __( 'an %1$s session for %2$s', 'mankai-crm' ), $type, $date ) : sprintf( __( 'a %1$s session for %2$s', 'mankai-crm' ), $type, $date );
	}
	if ( '' !== $type ) {
		/* translators: %s: session type, e.g. "Family" ("an" before a vowel) */
		return $an ? sprintf( __( 'an %s session', 'mankai-crm' ), $type ) : sprintf( __( 'a %s session', 'mankai-crm' ), $type );
	}
	/* translators: %s: date, e.g. "Oct 24" */
	return '' !== $date ? sprintf( __( 'a session for %s', 'mankai-crm' ), $date ) : __( 'a session', 'mankai-crm' );
}

/**
 * A stored day as "Oct 24" (with the year when it isn't this one), and "Oct 24 at 3:30 pm"
 * when a time comes with it.
 *
 * @param string $ymd  Y-m-d.
 * @param string $time Stored time ("15:30"), or ''.
 * @return string '' when the day can't be read.
 */
function mankai_portal_activity_short_date( $ymd, $time = '' ) {
	$ymd = trim( (string) $ymd );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return '';
	}
	$time = trim( (string) $time );
	$when = date_create( $ymd . ( '' !== $time ? ' ' . $time : ' 12:00' ), wp_timezone() );
	if ( ! $when ) {
		$when = date_create( $ymd . ' 12:00', wp_timezone() );
		$time = '';
	}
	if ( ! $when ) {
		return '';
	}
	$stamp = $when->getTimestamp();
	$day   = mankai_portal_client_date( wp_date( 'Y', $stamp ) === wp_date( 'Y' ) ? 'short' : 'short_year', $stamp );
	if ( '' === $time ) {
		return (string) $day;
	}
	/* translators: 1: date, e.g. "Oct 24", 2: time, e.g. "3:30 pm" */
	return sprintf( __( '%1$s at %2$s', 'mankai-crm' ), $day, mankai_portal_client_date( 'time', $stamp ) );
}

/**
 * An amount as text, or '' when the viewer may not see amounts or there is none.
 *
 * @param array<string,mixed> $c        Line context.
 * @param mixed               $amount   Amount.
 * @param string              $currency Currency code ('' for the studio's).
 * @return string
 */
function mankai_portal_activity_line_money( array $c, $amount, $currency = '' ) {
	if ( empty( $c['finance'] ) || ! is_numeric( $amount ) || (float) $amount <= 0 || ! function_exists( 'mankai_portal_format_money_plain' ) ) {
		return '';
	}
	return (string) mankai_portal_format_money_plain( (float) $amount, (string) $currency );
}

/**
 * What comes after the colon in a stored headline ("Task sent: Bring a blanket"), for when
 * the record that holds the name is gone.
 *
 * @param string $title Stored headline.
 * @return string '' when it has no such part.
 */
function mankai_portal_activity_title_tail( $title ) {
	$at = strpos( (string) $title, ': ' );
	return false === $at ? '' : trim( substr( (string) $title, $at + 2 ) );
}

/**
 * Where a row links: the record it is about, else its session, else its client.
 *
 * @param array<string,mixed> $c Line context.
 * @return string Staff URL, or ''.
 */
function mankai_portal_activity_line_url( array $c ) {
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	$id      = (int) $c['object_id'];
	$session = $c['session_id'] ? mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => (int) $c['session_id'] ) ) : '';
	$thread  = absint( $c['meta']['conversation_id'] ?? 0 );
	if ( 'task' === $c['object_type'] && ! $thread && function_exists( 'mankai_conv_card_get' ) ) {
		$card   = mankai_conv_card_get( $id );
		$thread = is_array( $card ) ? absint( $card['conversation_id'] ?? 0 ) : 0;
	}
	if ( $thread && in_array( $c['object_type'], array( 'conversation', 'task' ), true ) ) {
		return function_exists( 'mankai_conv_staff_thread_url' ) ? mankai_conv_staff_thread_url( $thread ) : mankai_admin_portal_url( 'conversations/' . $thread );
	}
	if ( ! $c['gone'] && $id ) {
		$pages = array(
			'quote'   => array( 'quotes', 'cp_quote_id' ),
			'lead'    => array( 'users', 'cp_view_lead' ),
			'invoice' => array( 'invoices', 'cp_invoice_id' ),
			'gallery' => array( 'galleries', 'cp_edit_gallery' ),
			'client'  => array( 'users', 'cp_user_id' ),
		);
		if ( isset( $pages[ $c['object_type'] ] ) ) {
			return mankai_admin_portal_url( $pages[ $c['object_type'] ][0], array( $pages[ $c['object_type'] ][1] => $id ) );
		}
		if ( 'payment' === $c['object_type'] && 'print_order' === sanitize_key( (string) get_post_meta( $id, 'mankai_payment_category', true ) ) ) {
			return mankai_admin_portal_url( 'print-orders', array( 'cp_print_order_id' => $id ) );
		}
	}
	if ( '' !== $session ) {
		return $session;
	}
	return $c['client_id'] ? mankai_admin_portal_url( 'users', array( 'cp_user_id' => (int) $c['client_id'] ) ) : '';
}

/**
 * A row's tone: its type's, turned by what the row says (a cancellation is bad news, a
 * delivered session good, a low rating bad).
 *
 * @param string              $type Activity type slug.
 * @param array<string,mixed> $meta The row's details.
 * @param string              $tone The type's tone.
 * @return string good, info, warn, bad or muted.
 */
function mankai_portal_activity_line_tone( $type, array $meta, $tone ) {
	$status = sanitize_key( (string) ( $meta['status'] ?? '' ) );
	if ( in_array( $type, array( 'session_status_changed', 'appointment_status_changed' ), true ) ) {
		if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
			return 'bad';
		}
		return in_array( $status, array( 'delivered', 'completed', 'shoot_completed', 'confirmed' ), true ) ? 'good' : $tone;
	}
	if ( 'conversation_rated' === $type && absint( $meta['max'] ?? 5 ) > 0 ) {
		$share = absint( $meta['score'] ?? 0 ) / absint( $meta['max'] ?? 5 );
		return $share <= 0.4 ? 'bad' : ( $share < 0.8 ? 'warn' : 'good' );
	}
	return (string) $tone;
}

/**
 * A short name for each type with no amount in it: what a money row is called to someone who
 * may not see amounts, and a column an export can use.
 *
 * @return array<string,string> Type => label.
 */
function mankai_portal_activity_type_labels() {
	return array(
		'booking_submitted'             => __( 'Booking', 'mankai-crm' ),
		'booking_claim_pending'         => __( 'Booking waiting for the client', 'mankai-crm' ),
		'booking_claimed'               => __( 'Booking added to the client', 'mankai-crm' ),
		'session_client_changed'        => __( 'Session moved to another client', 'mankai-crm' ),
		'session_created'               => __( 'Session created', 'mankai-crm' ),
		'session_status_changed'        => __( 'Session status', 'mankai-crm' ),
		'session_rescheduled'           => __( 'Session rescheduled', 'mankai-crm' ),
		'session_details_edited'        => __( 'Session details edited', 'mankai-crm' ),
		'appointment_booked'            => __( 'Appointment booked', 'mankai-crm' ),
		'appointment_status_changed'    => __( 'Appointment status', 'mankai-crm' ),
		'lead_appointment_scheduled'    => __( 'Appointment scheduled', 'mankai-crm' ),
		'payment_received'              => __( 'Payment received', 'mankai-crm' ),
		'tip_payment_received'          => __( 'Tip received', 'mankai-crm' ),
		'refund_recorded'               => __( 'Refund', 'mankai-crm' ),
		'payment_addon_billed'          => __( 'Add-on added to the balance', 'mankai-crm' ),
		'invoice_overdue'               => __( 'Payment overdue', 'mankai-crm' ),
		'invoice_created'               => __( 'Invoice created', 'mankai-crm' ),
		'invoice_updated'               => __( 'Invoice updated', 'mankai-crm' ),
		'invoice_draft_created'         => __( 'Invoice draft saved', 'mankai-crm' ),
		'invoice_draft_updated'         => __( 'Invoice draft updated', 'mankai-crm' ),
		'invoice_line_items_saved'      => __( 'Invoice lines saved', 'mankai-crm' ),
		'coupon_redeemed'               => __( 'Coupon used', 'mankai-crm' ),
		'gift_card_redeemed'            => __( 'Gift card used', 'mankai-crm' ),
		'print_order_placed'            => __( 'Print order', 'mankai-crm' ),
		'document_sent'                 => __( 'Document sent', 'mankai-crm' ),
		'document_signed'               => __( 'Document signed', 'mankai-crm' ),
		'questionnaire_completed'       => __( 'Questionnaire filled in', 'mankai-crm' ),
		'quote_sent'                    => __( 'Quote sent', 'mankai-crm' ),
		'quote_resent'                  => __( 'Quote sent again', 'mankai-crm' ),
		'quote_extended'                => __( 'Quote extended', 'mankai-crm' ),
		'quote_viewed'                  => __( 'Quote opened', 'mankai-crm' ),
		'quote_approved'                => __( 'Quote accepted', 'mankai-crm' ),
		'quote_changes_requested'       => __( 'Quote changes requested', 'mankai-crm' ),
		'quote_declined'                => __( 'Quote declined', 'mankai-crm' ),
		'gallery_created'               => __( 'Gallery created', 'mankai-crm' ),
		'gallery_published'             => __( 'Gallery published', 'mankai-crm' ),
		'gallery_delivered'             => __( 'Gallery delivered', 'mankai-crm' ),
		'gallery_selections_submitted'  => __( 'Photo picks sent in', 'mankai-crm' ),
		'gallery_viewed'                => __( 'Gallery opened', 'mankai-crm' ),
		'gallery_expiring'              => __( 'Gallery closing reminder', 'mankai-crm' ),
		'gallery_proofs_removed'        => __( 'Proofs removed from gallery', 'mankai-crm' ),
		'gallery_held_photos_deleted'   => __( 'Held photos deleted', 'mankai-crm' ),
		'conversation_started'          => __( 'Conversation started', 'mankai-crm' ),
		'conversation_message_received' => __( 'Message', 'mankai-crm' ),
		'conversation_status_changed'   => __( 'Conversation status', 'mankai-crm' ),
		'conversation_rated'            => __( 'Chat rating', 'mankai-crm' ),
		'task_sent'                     => __( 'Task sent', 'mankai-crm' ),
		'task_reminder_sent'            => __( 'Task reminder', 'mankai-crm' ),
		'task_completed'                => __( 'Task done', 'mankai-crm' ),
		'task_cancelled'                => __( 'Task cancelled', 'mankai-crm' ),
		'email_sent'                    => __( 'Email sent', 'mankai-crm' ),
		'lead_created'                  => __( 'New lead', 'mankai-crm' ),
		'intake_submitted'              => __( 'Inquiry', 'mankai-crm' ),
		'contact_form_submitted'        => __( 'Contact form', 'mankai-crm' ),
		'lead_converted'                => __( 'Lead converted', 'mankai-crm' ),
		'client_added'                  => __( 'New client', 'mankai-crm' ),
		'manual_update'                 => __( 'Update posted', 'mankai-crm' ),
		'job_retried'                   => __( 'Background job retried', 'mankai-crm' ),
		'files_cleaned_out'             => __( 'Files cleaned out', 'mankai-crm' ),
		'api_call'                      => __( 'Connected app', 'mankai-crm' ),
	);
}
