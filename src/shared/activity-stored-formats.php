<?php
/**
 * The English words activity rows were stored with, shown in the reader's language (see stored-text.php).
 *
 * Every writer of an activity row (mankai_portal_log_activity(), mankai_portal_activity_log_dispatch()) stored a headline
 * and sometimes a description. A row with no sentence of its own (activity-line-sentences.php), or whose record is gone,
 * shows them as stored; here they are matched against the formats the writers used. A format a writer builds with
 * sprintf() is listed in English with its placeholders, and its translation beside it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The headlines writers store as one fixed text, bookings to galleries.
 *
 * @return array<string,array{0:mixed,1?:array}>
 */
function mankai_portal_activity_stored_titles_fixed() {
	return array(
		'Booking submitted'                         => array( __( 'Booking submitted', 'mankai-crm' ) ),
		'Booking waiting for the client to confirm' => array( __( 'Booking waiting for the client to confirm', 'mankai-crm' ) ),
		'Booking added to the client’s account'     => array( __( 'Booking added to the client’s account', 'mankai-crm' ) ),
		'Session created'                           => array( __( 'Session created', 'mankai-crm' ) ),
		'Session created from an online booking'    => array( __( 'Session created from an online booking', 'mankai-crm' ) ),
		'Session created from an accepted quote'    => array( __( 'Session created from an accepted quote', 'mankai-crm' ) ),
		'Session added by the studio'               => array( __( 'Session added by the studio', 'mankai-crm' ) ),
		'Session added from the calendar'           => array( __( 'Session added from the calendar', 'mankai-crm' ) ),
		'Session rescheduled'                       => array( __( 'Session rescheduled', 'mankai-crm' ) ),
		'Session details edited'                    => array( __( 'Session details edited', 'mankai-crm' ) ),
		'Appointment booked'                        => array( __( 'Appointment booked', 'mankai-crm' ) ),
		'Lead appointment scheduled'                => array( __( 'Lead appointment scheduled', 'mankai-crm' ) ),
		'Payment overdue'                           => array( __( 'Payment overdue', 'mankai-crm' ) ),
		'Invoice created'                           => array( __( 'Invoice created', 'mankai-crm' ) ),
		'Milestone invoice created'                 => array( __( 'Milestone invoice created', 'mankai-crm' ) ),
		'Invoice updated'                           => array( __( 'Invoice updated', 'mankai-crm' ) ),
		'Invoice draft saved'                       => array( __( 'Invoice draft saved', 'mankai-crm' ) ),
		'Invoice draft updated'                     => array( __( 'Invoice draft updated', 'mankai-crm' ) ),
		'Invoice line items saved'                  => array( __( 'Invoice line items saved', 'mankai-crm' ) ),
		'Appointment invoice account created'       => array( __( 'Appointment invoice account created', 'mankai-crm' ) ),
		'Print order placed'                        => array( __( 'Print order placed', 'mankai-crm' ) ),
		'Questionnaire completed'                   => array( __( 'Questionnaire completed', 'mankai-crm' ) ),
		'Quote sent'                                => array( __( 'Quote sent', 'mankai-crm' ) ),
		'Quote sent again'                          => array( __( 'Quote sent again', 'mankai-crm' ) ),
		'Quote extended'                            => array( __( 'Quote extended', 'mankai-crm' ) ),
		'Quote approved'                            => array( __( 'Quote approved', 'mankai-crm' ) ),
		'Quote opened by the client'                => array( __( 'Quote opened by the client', 'mankai-crm' ) ),
		'Quote changes requested'                   => array( __( 'Quote changes requested', 'mankai-crm' ) ),
		'Quote declined'                            => array( __( 'Quote declined', 'mankai-crm' ) ),
		'Gallery created'                           => array( __( 'Gallery created', 'mankai-crm' ) ),
		'Gallery published'                         => array( __( 'Gallery published', 'mankai-crm' ) ),
		'Gallery delivered'                         => array( __( 'Gallery delivered', 'mankai-crm' ) ),
		'Gallery selections submitted'              => array( __( 'Gallery selections submitted', 'mankai-crm' ) ),
		'Gallery opened by the client'              => array( __( 'Gallery opened by the client', 'mankai-crm' ) ),
		'Gallery closing reminder sent'             => array( __( 'Gallery closing reminder sent', 'mankai-crm' ) ),
		'Proofs removed from gallery'               => array( __( 'Proofs removed from gallery', 'mankai-crm' ) ),
		'Held photos deleted'                       => array( __( 'Held photos deleted', 'mankai-crm' ) ),
	);
}

/**
 * The headlines writers store as one fixed text, messages, leads and the rest.
 *
 * @return array<string,array{0:mixed,1?:array}>
 */
function mankai_portal_activity_stored_titles_more() {
	return array(
		'Conversation started'          => array( __( 'Conversation started', 'mankai-crm' ) ),
		'Conversation message received' => array( __( 'Conversation message received', 'mankai-crm' ) ),
		'Conversation closed'           => array( __( 'Conversation closed', 'mankai-crm' ) ),
		'Conversation reopened'         => array( __( 'Conversation reopened', 'mankai-crm' ) ),
		'Conversation archived'         => array( __( 'Conversation archived', 'mankai-crm' ) ),
		'Conversation updated'          => array( __( 'Conversation updated', 'mankai-crm' ) ),
		'Chat rated'                    => array( __( 'Chat rated', 'mankai-crm' ) ),
		'Lead submitted'                => array( __( 'Lead submitted', 'mankai-crm' ) ),
		'Lead converted to a session'   => array( __( 'Lead converted to a session', 'mankai-crm' ) ),
		'Intake form submitted'         => array( __( 'Intake form submitted', 'mankai-crm' ) ),
		'Contact form submitted'        => array( __( 'Contact form submitted', 'mankai-crm' ) ),
		'Client added'                  => array( __( 'Client added', 'mankai-crm' ) ),
		'Files cleaned out'             => array( __( 'Files cleaned out', 'mankai-crm' ) ),
		'Document'                      => array( __( 'Document', 'mankai-crm' ) ),
		'Document signed'               => array( __( 'Document signed', 'mankai-crm' ) ),
		'Refund recorded'               => array( __( 'Refund recorded', 'mankai-crm' ) ),
		'Session Update'                => array( __( 'Session Update', 'mankai-crm' ) ),
		'Project Update'                => array( __( 'Project Update', 'mankai-crm' ) ),
		// Rows of types nothing writes any more (to-dos, the old inbox).
		'To-do archived'                => array( __( 'To-do archived', 'mankai-crm' ) ),
		'To-do reopened'                => array( __( 'To-do reopened', 'mankai-crm' ) ),
		'To-do reminder sent'           => array( __( 'To-do reminder sent', 'mankai-crm' ) ),
		'Inbound reply received'        => array( __( 'Inbound reply received', 'mankai-crm' ) ),
		'Communication thread created'  => array( __( 'Communication thread created', 'mankai-crm' ) ),
	);
}

/**
 * The headlines writers build with sprintf(): the English format, its translation and what each argument is.
 *
 * @return array<string,array{0:mixed,1?:array}>
 */
function mankai_portal_activity_stored_titles_built() {
	return array(
		/* translators: %s: formatted money */
		'Payment received (%s)'                         => array( __( 'Payment received (%s)', 'mankai-crm' ) ),
		/* translators: %s: formatted money */
		'Tip received (%s)'                             => array( __( 'Tip received (%s)', 'mankai-crm' ) ),
		/* translators: %s: payment provider, e.g. "Stripe" */
		'Refund recorded (%s)'                          => array( __( 'Refund recorded (%s)', 'mankai-crm' ) ),
		/* translators: %s: document title */
		'Document sent: %s'                             => array( __( 'Document sent: %s', 'mankai-crm' ) ),
		/* translators: %s: document title */
		'Document signed: %s'                           => array( __( 'Document signed: %s', 'mankai-crm' ) ),
		/* translators: %s: document title */
		'New Document: %s'                              => array( __( 'New Document: %s', 'mankai-crm' ) ),
		/* translators: %s: document title */
		'Document Signed: %s'                           => array( __( 'Document Signed: %s', 'mankai-crm' ) ),
		/* translators: %s: session status, e.g. "Shoot completed" */
		'Session status: %s'                            => array( __( 'Session status: %s', 'mankai-crm' ), array( 1 => 'session_status' ) ),
		/* translators: %s: appointment status, e.g. "Rescheduled" */
		'Appointment status: %s'                        => array( __( 'Appointment status: %s', 'mankai-crm' ), array( 1 => 'appointment_status' ) ),
		/* translators: %s: task title */
		'Task sent: %s'                                 => array( __( 'Task sent: %s', 'mankai-crm' ), array( 1 => 'card_title' ) ),
		/* translators: %s: task title */
		'Reminder sent: %s'                             => array( __( 'Reminder sent: %s', 'mankai-crm' ), array( 1 => 'card_title' ) ),
		/* translators: %s: task title */
		'Task done: %s'                                 => array( __( 'Task done: %s', 'mankai-crm' ), array( 1 => 'card_title' ) ),
		/* translators: %s: task title */
		'Task cancelled: %s'                            => array( __( 'Task cancelled: %s', 'mankai-crm' ), array( 1 => 'card_title' ) ),
		/* translators: %s: title */
		'To-do assigned: %s'                            => array( __( 'To-do assigned: %s', 'mankai-crm' ) ),
		/* translators: %s: status */
		'To-do status: %s'                              => array( __( 'To-do status: %s', 'mankai-crm' ), array( 1 => 'action_status' ) ),
		/* translators: 1: coupon code, 2: discount percent */
		'Coupon applied: %1$s (%2$s%% off)'             => array( __( 'Coupon applied: %1$s (%2$s%% off)', 'mankai-crm' ) ),
		/* translators: %s: masked gift card code */
		'Gift card redeemed (%s)'                       => array( __( 'Gift card redeemed (%s)', 'mankai-crm' ) ),
		/* translators: %s: add-on names */
		'Added to the balance: %s'                      => array( __( 'Added to the balance: %s', 'mankai-crm' ) ),
		/* translators: 1: the old client's name, 2: the new client's name. */
		'Moved from %1$s to %2$s by staff'              => array( __( 'Moved from %1$s to %2$s by staff', 'mankai-crm' ) ),
		/* translators: 1: job ID, 2: queue name, 3: who retried */
		'Background job #%1$d (%2$s) re-queued by %3$s' => array( __( 'Background job #%1$d (%2$s) re-queued by %3$s', 'mankai-crm' ), array( 3 => mankai_portal_activity_stored_arg( 'job_actor' ) ) ),
		/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
		'Cleaned out %1$s: %2$s, %3$s'                  => array(
			/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
			__( 'Cleaned out %1$s: %2$s, %3$s', 'mankai-crm' ),
			array(
				1 => mankai_portal_activity_stored_arg( 'folder_name' ),
				2 => mankai_portal_activity_stored_arg( 'file_count' ),
			),
		),
	);
}

/**
 * The descriptions writers store, as the English format they are built from.
 *
 * @return array<string,array{0:mixed,1?:array}>
 */
function mankai_portal_activity_stored_descriptions() {
	return array(
		/* translators: %s: money amount the coupon took off */
		'Discount applied: %s.'                     => array( __( 'Discount applied: %s.', 'mankai-crm' ) ),
		/* translators: 1: money amount applied, 2: remaining balance on the card */
		'Applied %1$s. Remaining on card: %2$s.'    => array( __( 'Applied %1$s. Remaining on card: %2$s.', 'mankai-crm' ) ),
		/* translators: 1: amount added, 2: balance now due */
		'%1$s added. The balance is now %2$s.'      => array( __( '%1$s added. The balance is now %2$s.', 'mankai-crm' ) ),
		/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
		'%1$s was deleted from private storage: %2$s, %3$s.' => array(
			/* translators: 1: what was deleted ("Conversation 26"), 2: number of files with the word, 3: a size */
			__( '%1$s was deleted from private storage: %2$s, %3$s.', 'mankai-crm' ),
			array(
				1 => mankai_portal_activity_stored_arg( 'folder_name' ),
				2 => mankai_portal_activity_stored_arg( 'file_count' ),
			),
		),
		/* translators: %d: number of days */
		'The gallery had been closed for %d days.'  => array( __( 'The gallery had been closed for %d days.', 'mankai-crm' ) ),
		'The client entered the code that was emailed to them.' => array( __( 'The client entered the code that was emailed to them.', 'mankai-crm' ) ),
		/* translators: 1: the client's name, 2: what happens next. */
		'Booked without signing in, with the email address of the client %1$s. %2$s' => array( __( 'Booked without signing in, with the email address of the client %1$s. %2$s', 'mankai-crm' ), array( 2 => mankai_portal_activity_stored_arg( 'claim_next' ) ) ),
		/* translators: 1: number of held proofs, 2: the space they took, e.g. "1.4 GB" */
		'1 held proof deleted for good (%s).'       => array( static fn( $size ) => sprintf( _n( '%1$d held proof deleted for good (%2$s).', '%1$d held proofs deleted for good (%2$s).', 1, 'mankai-crm' ), 1, $size ) ),
		/* translators: 1: number of held proofs, 2: the space they took, e.g. "1.4 GB" */
		'%1$d held proofs deleted for good (%2$s).' => array( static fn( $count, $size ) => sprintf( _n( '%1$d held proof deleted for good (%2$s).', '%1$d held proofs deleted for good (%2$s).', (int) $count, 'mankai-crm' ), (int) $count, $size ) ),
		/* translators: 1: number of proofs, 2: the space they take, e.g. "1.4 GB" */
		'1 proof removed from the gallery and kept on this site (%s).' => array( static fn( $size ) => sprintf( _n( '%1$d proof removed from the gallery and kept on this site (%2$s).', '%1$d proofs removed from the gallery and kept on this site (%2$s).', 1, 'mankai-crm' ), 1, $size ) ),
		/* translators: 1: number of proofs, 2: the space they take, e.g. "1.4 GB" */
		'%1$d proofs removed from the gallery and kept on this site (%2$s).' => array( static fn( $count, $size ) => sprintf( _n( '%1$d proof removed from the gallery and kept on this site (%2$s).', '%1$d proofs removed from the gallery and kept on this site (%2$s).', (int) $count, 'mankai-crm' ), (int) $count, $size ) ),
	);
}

/**
 * A function that puts back words inside a stored text that are themselves a stored sentence or a unit: a file count, who
 * retried a job, what happens next to a booking waiting for its client.
 *
 * @param string $kind file_count, job_actor or claim_next.
 * @return Closure Takes the captured text, gives the text to show.
 */
function mankai_portal_activity_stored_arg( $kind ) {
	return static function ( $value ) use ( $kind ) {
		return mankai_portal_activity_stored_argument( $kind, (string) $value );
	};
}

/**
 * Words inside a stored text that are themselves a stored sentence or a unit.
 *
 * @param string $kind  file_count, job_actor or claim_next.
 * @param string $value The captured text.
 * @return string
 */
function mankai_portal_activity_stored_argument( $kind, $value ) {
	if ( 'file_count' === $kind && 1 === preg_match( '/^(\d+) files?$/', $value, $m ) && function_exists( 'mankai_portal_storage_count_words' ) ) {
		return mankai_portal_storage_count_words( (int) $m[1], 'other' );
	}
	if ( 'folder_name' === $kind && 1 === preg_match( '/^(Gallery|Conversation) (\d+)$/', $value, $m ) ) {
		/* translators: %d: gallery number */
		$gallery = __( 'Gallery %d', 'mankai-crm' );
		/* translators: %d: conversation number */
		$thread = __( 'Conversation %d', 'mankai-crm' );
		return sprintf( 'Gallery' === $m[1] ? $gallery : $thread, (int) $m[2] );
	}
	if ( 'job_actor' === $kind ) {
		if ( 1 === preg_match( '/^user #(\d+)$/', $value, $m ) ) {
			/* translators: %d: user ID */
			return sprintf( __( 'user #%d', 'mankai-crm' ), (int) $m[1] );
		}
		return 'system' === $value ? __( 'system', 'mankai-crm' ) : $value;
	}
	if ( 'claim_next' === $kind ) {
		$next = array(
			'A code was emailed to them. The booking joins their account when they enter it.' => array( __( 'A code was emailed to them. The booking joins their account when they enter it.', 'mankai-crm' ) ),
			'No code could be sent. The booking stays with the studio.' => array( __( 'No code could be sent. The booking stays with the studio.', 'mankai-crm' ) ),
		);
		$said = mankai_stored_text_translate( $value, $next );
		return '' !== $said ? $said : $value;
	}
	return $value;
}

/**
 * A stored headline in the reader's language.
 *
 * A headline a studio typed (an update posted by hand) is shown as typed. A headline the plugin wrote is matched against
 * the formats its writers use; one no format matches shows the type's name instead, in any language but English.
 *
 * @param string              $type  Activity type slug.
 * @param string              $title The stored headline, as plain text.
 * @param array<string,mixed> $meta  The row's details.
 * @return string
 */
function mankai_portal_activity_translate_title( $type, $title, array $meta = array() ) {
	if ( 'manual_update' === $type && 0 !== strpos( sanitize_key( (string) ( $meta['source'] ?? '' ) ), 'document_' ) ) {
		return $title;
	}
	$said = mankai_stored_text_translate( $title, mankai_portal_activity_stored_titles_fixed() + mankai_portal_activity_stored_titles_more() + mankai_portal_activity_stored_titles_built() );
	if ( '' !== $said ) {
		return $said;
	}
	$labels = mankai_portal_activity_type_labels();
	if ( 'manual_update' === $type || ! isset( $labels[ $type ] ) || ! function_exists( 'mankai_i18n_in_english' ) ) {
		return $title;
	}
	$english = mankai_i18n_in_english( 'mankai_portal_activity_type_labels' );
	return $english[ $type ] === $labels[ $type ] ? $title : $labels[ $type ];
}

/**
 * A stored description in the reader's language: the format it was built from, a sentence at a time when it holds several.
 *
 * @param string $description The stored text (may hold a little markup).
 * @return string The description to show.
 */
function mankai_portal_activity_translate_description( $description ) {
	$description = (string) $description;
	$formats     = mankai_portal_activity_stored_descriptions();
	$whole       = mankai_stored_text_translate( $description, $formats );
	if ( '' !== $whole || '' === trim( $description ) ) {
		return '' !== $whole ? $whole : $description;
	}
	$sentences = preg_split( '/(?<=\.) (?=[A-Z])/', $description );
	if ( ! is_array( $sentences ) || count( $sentences ) < 2 ) {
		return mankai_portal_activity_translate_document_description( $description );
	}
	$known = 0;
	foreach ( $sentences as $at => $sentence ) {
		$said = mankai_stored_text_translate( $sentence, $formats );
		if ( '' !== $said ) {
			$sentences[ $at ] = $said;
			++$known;
		}
	}
	return $known ? implode( ' ', $sentences ) : mankai_portal_activity_translate_document_description( $description );
}

/**
 * The update a sent or signed document posted for its client, in the reader's language (the studio keeps the document's
 * title and the link as they are).
 *
 * @param string $description Stored text with markup.
 * @return string
 */
function mankai_portal_activity_translate_document_description( $description ) {
	$link = array(
		'>Review &amp; Sign<'    => '>' . esc_html__( 'Review & Sign', 'mankai-crm' ) . '<',
		'>View signed document<' => '>' . esc_html__( 'View signed document', 'mankai-crm' ) . '<',
	);
	if ( 1 === preg_match( '#^A new document has been shared with you: (<strong>.*?</strong>)\.(.*)$#su', $description, $m ) ) {
		/* translators: %s: the document's title. */
		$description = sprintf( __( 'A new document has been shared with you: %s.', 'mankai-crm' ), $m[1] ) . $m[2];
	} elseif ( 1 === preg_match( '#^(<strong>.*?</strong>) has been signed by (.*?)\.(.*)$#su', $description, $m ) ) {
		/* translators: 1: the document's title, 2: the name that signed it. */
		$description = sprintf( __( '%1$s has been signed by %2$s.', 'mankai-crm' ), $m[1], $m[2] ) . $m[3];
	} else {
		return $description;
	}
	return strtr( $description, $link );
}
