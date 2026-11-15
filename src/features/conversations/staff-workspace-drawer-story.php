<?php
/**
 * Staff Messages Details drawer: the lines of its "What's happening" section.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns how long ago a UTC datetime was, or '' when there is nothing to say.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_staff_story_ago( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc || ! function_exists( 'mankai_conv_staff_relative_time' ) ) {
		return '';
	}
	$out = mankai_conv_staff_relative_time( $utc );
	return '-' === $out ? '' : $out;
}

/**
 * Returns escaped text wrapped in <strong>.
 *
 * @param string $text Text to emphasise.
 * @return string
 */
function mankai_conv_staff_story_strong( $text ) {
	return '<strong>' . esc_html( (string) $text ) . '</strong>';
}

/**
 * Adds one line to the story unless its html is empty.
 *
 * @param array<int, array{tone: string, html: string}> $lines Story lines so far.
 * @param string                                        $tone  Tone: act, wait, ok, warn or info.
 * @param string                                        $html  Escaped html.
 * @return void
 */
function mankai_conv_staff_story_add( array &$lines, $tone, $html ) {
	if ( '' !== $html ) {
		$lines[] = array(
			'tone' => $tone,
			'html' => $html,
		);
	}
}

/**
 * Returns the story lines about who this is and where they came from.
 *
 * @param array<string, mixed> $conversation Conversation row.
 * @param int                  $client_id    Linked WP user id, or 0.
 * @param bool                 $is_guest     Whether this is a guest chat.
 * @param string               $started      How long ago the chat started, or ''.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_origin( $conversation, $client_id, $is_guest, $started ) {
	$lines = array();

	if ( $client_id ) {
		mankai_conv_staff_story_add( $lines, 'info', esc_html__( 'This is one of your clients, so they can also see this conversation in their portal.', 'mankai-crm' ) );
	} elseif ( ! $is_guest ) {
		mankai_conv_staff_story_add( $lines, 'info', esc_html__( 'This person is a lead in your CRM.', 'mankai-crm' ) );
	} elseif ( 'widget' === (string) ( $conversation['origin'] ?? '' ) ) {
		mankai_conv_staff_story_add(
			$lines,
			'info',
			'' !== $started
				/* translators: %s: relative time, e.g. "12 minutes ago" */
				? esc_html( sprintf( __( 'A visitor started this chat from your website %s.', 'mankai-crm' ), $started ) )
				: esc_html__( 'A visitor started this chat from your website.', 'mankai-crm' )
		);
	}

	return $lines;
}

/**
 * Returns the story lines about whether staff can reach the person.
 *
 * @param string $identity        Conversation identity_state.
 * @param bool   $is_guest        Whether this is a guest chat.
 * @param string $email           Confirmed contact email, or ''.
 * @param string $submitted_email Unconfirmed email typed into the chat, or ''.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_reach( $identity, $is_guest, $email, $submitted_email ) {
	$lines = array();

	switch ( $identity ) {
		case 'anonymous':
			if ( $is_guest ) {
				mankai_conv_staff_story_add( $lines, 'warn', esc_html__( "They haven't left an email, so you can only reach them while they are still in the chat.", 'mankai-crm' ) );
			}
			break;
		case 'asserted':
		case 'claim_pending':
			if ( '' !== $submitted_email ) {
				mankai_conv_staff_story_add(
					$lines,
					'wait',
					sprintf(
						/* translators: %s: email address */
						esc_html__( 'They gave %s and we sent a link to confirm it. Treat it as unconfirmed until they click it.', 'mankai-crm' ),
						mankai_conv_staff_story_strong( $submitted_email )
					)
				);
			} else {
				mankai_conv_staff_story_add( $lines, 'wait', esc_html__( "They gave an email and we sent a link to confirm it. It isn't confirmed yet.", 'mankai-crm' ) );
			}
			break;
		case 'ambiguous':
			mankai_conv_staff_story_add( $lines, 'warn', esc_html__( 'Their email matches more than one contact. Pick the right one before sharing anything private.', 'mankai-crm' ) );
			break;
		case 'verified':
			mankai_conv_staff_story_add(
				$lines,
				'ok',
				'' !== $email
					/* translators: %s: email address */
					? sprintf( esc_html__( 'Their email is confirmed, so replies also reach them at %s.', 'mankai-crm' ), mankai_conv_staff_story_strong( $email ) )
					: esc_html__( 'Their email is confirmed, so replies can reach them after they leave.', 'mankai-crm' )
			);
			break;
		case 'staff_linked':
			mankai_conv_staff_story_add( $lines, 'ok', esc_html__( 'Someone on your team linked this chat to their client record.', 'mankai-crm' ) );
			break;
	}

	return $lines;
}

/**
 * Returns the story lines about whether the person is in the chat right now.
 *
 * @param string $status       Conversation status.
 * @param array  $participants Participants.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_presence( $status, $participants ) {
	$lines = array();

	if ( 'open' === $status && function_exists( 'mankai_conv_staff_client_last_seen' ) ) {
		$seen = trim( mankai_conv_staff_client_last_seen( $participants ) );
		$ts   = '' !== $seen ? strtotime( $seen . ' UTC' ) : false;
		if ( $ts ) {
			$age    = time() - $ts;
			$window = defined( 'MANKAI_CONV_PRESENCE_WINDOW' ) ? (int) MANKAI_CONV_PRESENCE_WINDOW : 90;
			if ( $age <= $window ) {
				mankai_conv_staff_story_add( $lines, 'ok', esc_html__( 'They are looking at the chat right now.', 'mankai-crm' ) );
			} elseif ( $age <= 15 * 60 ) {
				mankai_conv_staff_story_add( $lines, 'info', esc_html__( 'They were in the chat a few minutes ago.', 'mankai-crm' ) );
			}
		}
	}

	return $lines;
}

/**
 * Returns the story lines about whose turn it is.
 *
 * @param array<string, mixed> $conversation Conversation row.
 * @param string               $status       Conversation status.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_turn( $conversation, $status ) {
	$lines = array();

	$client_at = trim( (string) ( $conversation['last_client_at'] ?? '' ) );
	$staff_at  = trim( (string) ( $conversation['last_staff_at'] ?? '' ) );
	if ( 'open' === $status ) {
		if ( '' !== $client_at && ( '' === $staff_at || strcmp( $client_at, $staff_at ) > 0 ) ) {
			$when = mankai_conv_staff_story_ago( $client_at );
			mankai_conv_staff_story_add(
				$lines,
				'act',
				'' !== $when
					/* translators: %s: relative time */
					? esc_html( sprintf( __( 'Waiting on your reply. Their last message was %s.', 'mankai-crm' ), $when ) )
					: esc_html__( 'Waiting on your reply.', 'mankai-crm' )
			);
		} elseif ( '' !== $staff_at ) {
			$when = mankai_conv_staff_story_ago( $staff_at );
			mankai_conv_staff_story_add(
				$lines,
				'info',
				'' !== $when
					/* translators: %s: relative time */
					? esc_html( sprintf( __( 'You replied %s. The ball is in their court.', 'mankai-crm' ), $when ) )
					: esc_html__( 'You replied last. The ball is in their court.', 'mankai-crm' )
			);
		}
	} elseif ( 'closed' === $status ) {
		$when = mankai_conv_staff_story_ago( $conversation['ended_at'] ?? '' );
		mankai_conv_staff_story_add(
			$lines,
			'info',
			'' !== $when
				/* translators: %s: relative time */
				? esc_html( sprintf( __( 'Closed %s. It opens again if they write back.', 'mankai-crm' ), $when ) )
				: esc_html__( 'This conversation is closed. It opens again if they write back.', 'mankai-crm' )
		);
	} elseif ( 'archived' === $status ) {
		$when = mankai_conv_staff_story_ago( $conversation['ended_at'] ?? '' );
		mankai_conv_staff_story_add(
			$lines,
			'info',
			'' !== $when
				/* translators: %s: relative time */
				? esc_html( sprintf( __( 'This chat ended and was archived %s. It stays here as a record.', 'mankai-crm' ), $when ) )
				: esc_html__( 'This chat ended and was archived. It stays here as a record.', 'mankai-crm' )
		);
	}

	return $lines;
}

/**
 * Returns the story line about the latest email alert to the person, when it matters.
 *
 * @param array<int, array<string, mixed>> $history Notify events, newest first.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_alerts( $history ) {
	$lines = array();

	foreach ( $history as $event ) {
		$kind = sanitize_key( (string) ( $event['event'] ?? '' ) );
		$when = mankai_conv_staff_story_ago( $event['created_at'] ?? '' );
		if ( 'notify_failed' === $kind ) {
			mankai_conv_staff_story_add( $lines, 'warn', esc_html__( "We tried to email them about your reply, but it didn't send.", 'mankai-crm' ) );
		} elseif ( 'notify_sent' === $kind ) {
			mankai_conv_staff_story_add(
				$lines,
				'info',
				'' !== $when
					/* translators: %s: relative time */
					? esc_html( sprintf( __( 'They were emailed about your reply %s, since they had left the chat.', 'mankai-crm' ), $when ) )
					: esc_html__( 'They were emailed about your reply, since they had left the chat.', 'mankai-crm' )
			);
		} elseif ( 'notify_queued' === $kind ) {
			mankai_conv_staff_story_add( $lines, 'info', esc_html__( "If they don't see your reply soon, we'll email them about it.", 'mankai-crm' ) );
		}
		if ( in_array( $kind, array( 'notify_failed', 'notify_sent', 'notify_queued' ), true ) ) {
			break;
		}
	}

	return $lines;
}

/**
 * Returns the story line about how the person rated the chat.
 *
 * @param array<string, mixed> $conversation Conversation row.
 * @return array<int, array{tone: string, html: string}>
 */
function mankai_conv_staff_story_rating( $conversation ) {
	$lines = array();

	if ( function_exists( 'mankai_conv_csat_get' ) ) {
		$csat = mankai_conv_csat_get( absint( $conversation['id'] ?? 0 ) );
		if ( is_array( $csat ) ) {
			$score = (int) $csat['score'];
			$scale = function_exists( 'mankai_conv_csat_scale_max' ) ? (int) mankai_conv_csat_scale_max() : 5;
			$word  = function_exists( 'mankai_conv_csat_score_label' ) ? (string) mankai_conv_csat_score_label( $score ) : '';
			$text  = '' !== $word
				/* translators: 1: score, 2: highest score, 3: word for the score, e.g. "Good" */
				? sprintf( __( 'They rated the chat %1$d out of %2$d (%3$s).', 'mankai-crm' ), $score, $scale, $word )
				/* translators: 1: score, 2: highest score */
				: sprintf( __( 'They rated the chat %1$d out of %2$d.', 'mankai-crm' ), $score, $scale );
			$html = esc_html( $text );
			if ( '' !== (string) $csat['comment'] ) {
				$html .= ' <q>' . esc_html( (string) $csat['comment'] ) . '</q>';
			}
			mankai_conv_staff_story_add( $lines, $score >= (int) ceil( $scale * 0.6 ) ? 'ok' : 'warn', $html );
		}
	}

	return $lines;
}
