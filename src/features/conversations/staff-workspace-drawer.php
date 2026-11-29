<?php
/**
 * Staff Messages Details drawer: the data it gathers and its sections.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

/**
 * Finds the contact's confirmed email and, for a guest, the unconfirmed one they typed into the chat.
 *
 * @param int   $conversation_id Conversation ID.
 * @param array $participants    Participants.
 * @return array{email: string, submitted: string}
 */
function mankai_conv_staff_drawer_emails( $conversation_id, $participants ) {
	$email = '';
	if ( function_exists( 'mankai_conv_staff_can_see_participant_email' ) && mankai_conv_staff_can_see_participant_email() ) {
		foreach ( $participants as $part ) {
			if ( 'client' === (string) ( $part['party_type'] ?? '' ) && ! empty( $part['contact_email'] ) ) {
				$email = sanitize_email( (string) $part['contact_email'] );
				break;
			}
		}
	}
	// A guest who typed an email into the chat has no confirmed contact yet, so
	// the participant loop above finds nothing. Show what they submitted, and
	// flag it as unconfirmed, rather than leaving staff with no address at all.
	$submitted_email = '';
	if ( '' === $email
		&& function_exists( 'mankai_conv_staff_can_see_participant_email' ) && mankai_conv_staff_can_see_participant_email()
		&& function_exists( 'mankai_conv_claim_latest' ) ) {
		$claim = mankai_conv_claim_latest( $conversation_id );
		if ( is_array( $claim ) && 'verified' !== (string) ( $claim['state'] ?? '' ) ) {
			$submitted_email = sanitize_email( (string) ( $claim['email'] ?? '' ) );
		}
	}

	return array(
		'email'     => $email,
		'submitted' => $submitted_email,
	);
}

/**
 * Picks the six newest files shared in the thread.
 *
 * @param array $messages Loaded thread messages.
 * @return array<int, array<string, mixed>>
 */
function mankai_conv_staff_drawer_files( $messages ) {
	$files = array();
	if ( function_exists( 'mankai_conv_attachment_records_from_row' ) ) {
		foreach ( array_reverse( $messages ) as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			foreach ( mankai_conv_attachment_records_from_row( $msg ) as $att ) {
				if ( is_array( $att ) && ! empty( $att['filename'] ) && empty( $att['unavailable'] ) ) {
					$files[] = $att;
				}
			}
			if ( count( $files ) >= 6 ) {
				break;
			}
		}
		$files = array_slice( $files, 0, 6 );
	}

	return $files;
}

/**
 * Finds the client account behind a contact and the staff profile link to it.
 *
 * @param int $contact_id Contact ID, or 0.
 * @return array{client_id: int, profile_url: string}
 */
function mankai_conv_staff_drawer_client_links( $contact_id ) {
	$profile_url = '';
	$client_id   = 0;
	if ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact   = mankai_contact_get( $contact_id );
		$client_id = is_array( $contact ) ? absint( $contact['wp_user_id'] ?? 0 ) : 0;
		if ( $client_id && defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && function_exists( 'mankai_admin_portal_url' ) ) {
			$profile_url = mankai_admin_portal_url( 'users', array( 'cp_user_id' => $client_id ) );
		} elseif ( $client_id && function_exists( 'admin_url' ) ) {
			$profile_url = add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-users',
					'cp_user_id' => $client_id,
				),
				admin_url( 'admin.php' )
			);
		}
	}

	return array(
		'client_id'   => $client_id,
		'profile_url' => $profile_url,
	);
}

/**
 * Echoes the drawer heading and its close button.
 *
 * @return void
 */
function mankai_conv_staff_drawer_echo_head() {
	echo '<div class="cp-conv-workspace__drawer-head">';
	echo '<h3>' . esc_html__( 'Details', 'mankai-crm' ) . '</h3>';
	echo '<button type="button" class="cp-conv-workspace__drawer-x" data-cp-conv-drawer-close="1" aria-label="' . esc_attr__( 'Close details', 'mankai-crm' ) . '">';
	echo '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg>';
	echo '</button>';
	echo '</div>';
}

/**
 * Echoes the contact card: avatar, name, email (flagged when unconfirmed) and the profile link.
 *
 * @param string $name            Contact display name.
 * @param int    $conversation_id Conversation ID.
 * @param string $email           Confirmed email, or ''.
 * @param string $submitted_email Unconfirmed email, or ''.
 * @param string $profile_url     Staff profile URL, or ''.
 * @return void
 */
function mankai_conv_staff_drawer_echo_contact( $name, $conversation_id, $email, $submitted_email, $profile_url ) {
	echo '<div class="cp-conv-workspace__contact-card">';
	if ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
		echo wp_kses( mankai_conv_ui_avatar_html( $name, $name . '#' . $conversation_id, 'xl' ), mankai_conv_allowed_html() );
	}
	echo '<p class="cp-conv-workspace__contact-name">' . esc_html( $name ) . '</p>';
	if ( '' !== $email ) {
		echo '<p class="cp-conv-workspace__contact-email">' . esc_html( $email ) . '</p>';
	} elseif ( '' !== $submitted_email ) {
		echo '<p class="cp-conv-workspace__contact-email">' . esc_html( $submitted_email ) . '</p>';
		echo '<span class="cp-conv-chip cp-conv-chip--wait">' . esc_html__( 'Unconfirmed', 'mankai-crm' ) . '</span>';
	}
	if ( '' !== $profile_url ) {
		echo '<div class="cp-conv-workspace__contact-quick">';
		echo '<a class="cp-conv-pillbtn" href="' . esc_url( $profile_url ) . '">' . esc_html__( 'View profile', 'mankai-crm' ) . '</a>';
		echo '</div>';
	}
	echo '</div>';
}

/**
 * Echoes the "What's happening" section.
 *
 * @param array<int, array{tone: string, html: string}> $story Lines from mankai_conv_staff_drawer_story().
 * @return void
 */
function mankai_conv_staff_drawer_echo_story( $story ) {
	if ( $story ) {
		echo '<section class="cp-conv-workspace__dsec">';
		echo '<h4>' . esc_html__( "What's happening", 'mankai-crm' ) . '</h4>';
		echo '<ul class="cp-conv-workspace__story">';
		foreach ( $story as $line ) {
			echo '<li class="cp-conv-workspace__story-line cp-conv-workspace__story-line--' . esc_attr( $line['tone'] ) . '">' . wp_kses( $line['html'], mankai_conv_allowed_html() ) . '</li>';
		}
		echo '</ul>';
		echo '</section>';
	}
}

/**
 * Echoes the "Waiting on them" section: the client's open requests, or the open task cards.
 *
 * @param array $obligation_rows Open requests for the client account.
 * @param array $open_cards      Open task cards for the contact.
 * @return void
 */
function mankai_conv_staff_drawer_echo_waiting( $obligation_rows, $open_cards ) {
	if ( $obligation_rows || $open_cards ) {
		echo '<section class="cp-conv-workspace__dsec">';
		echo '<h4>' . esc_html__( 'Waiting on them', 'mankai-crm' ) . '</h4>';
		if ( $obligation_rows ) {
			foreach ( $obligation_rows as $row ) {
				if ( ! is_array( $row ) || '' === (string) ( $row['title'] ?? '' ) ) {
					continue;
				}
				$sub = sanitize_text_field( (string) ( $row['sub'] ?? '' ) );
				if ( '' === $sub ) {
					$sub = __( 'Waiting on the client', 'mankai-crm' );
				}
				echo '<div class="cp-conv-workspace__ditem">';
				echo '<i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="3.5" y="6" width="17" height="13" rx="2.5"/><path d="M3.5 10.5h17"/><path d="M7 15.5h4"/></svg></i>';
				echo '<span class="cp-conv-workspace__ditem-text"><b>' . esc_html( (string) $row['title'] ) . '</b><small>' . esc_html( $sub ) . '</small></span>';
				echo '<span class="cp-conv-chip cp-conv-chip--open">' . esc_html( (string) ( $row['cta'] ?? __( 'Open', 'mankai-crm' ) ) ) . '</span>';
				echo '</div>';
			}
		} elseif ( $open_cards ) {
			foreach ( $open_cards as $card ) {
				if ( ! is_array( $card ) ) {
					continue;
				}
				$state  = function_exists( 'mankai_conv_card_state_label' )
				? mankai_conv_card_state_label( sanitize_key( (string) ( $card['state'] ?? '' ) ) )
				: (string) ( $card['state'] ?? '' );
				$nudges = absint( $card['nudge_count'] ?? 0 );
				$sub    = $nudges > 0
				? sprintf(
					/* translators: %d: nudge count */
					_n( 'Nudged %d time', 'Nudged %d times', $nudges, 'mankai-crm' ),
					$nudges
				)
					: __( 'Waiting on the client', 'mankai-crm' );
				echo '<div class="cp-conv-workspace__ditem">';
				echo '<i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="3.5" y="6" width="17" height="13" rx="2.5"/><path d="M3.5 10.5h17"/><path d="M7 15.5h4"/></svg></i>';
				echo '<span class="cp-conv-workspace__ditem-text"><b>' . esc_html( (string) ( $card['title'] ?? '' ) ) . '</b><small>' . esc_html( $sub ) . '</small></span>';
				echo '<span class="cp-conv-chip cp-conv-chip--open">' . esc_html( $state ) . '</span>';
				echo '</div>';
			}
		}
		echo '</section>';
	}
}

/**
 * Echoes the "Shared files" section.
 *
 * @param array<int, array<string, mixed>> $files Files shared in the thread.
 * @return void
 */
function mankai_conv_staff_drawer_echo_files( $files ) {
	if ( $files ) {
		echo '<section class="cp-conv-workspace__dsec">';
		echo '<h4>' . esc_html__( 'Shared files', 'mankai-crm' ) . '</h4>';
		foreach ( $files as $att ) {
			$type = strtoupper( (string) ( $att['type'] ?? '' ) );
			$meta = trim( $type . ( ! empty( $att['size_label'] ) ? ' · ' . (string) $att['size_label'] : '' ), ' ·' );
			echo '<div class="cp-conv-workspace__ditem cp-conv-workspace__ditem--file">';
			echo '<i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M13.5 3.5H7A1.5 1.5 0 0 0 5.5 5v14A1.5 1.5 0 0 0 7 20.5h10a1.5 1.5 0 0 0 1.5-1.5V8.5l-5-5Z"/><path d="M13.5 3.5v5h5"/></svg></i>';
			echo '<span class="cp-conv-workspace__ditem-text"><b>' . esc_html( (string) ( $att['filename'] ?? '' ) ) . '</b>';
			if ( '' !== $meta ) {
				echo '<small>' . esc_html( $meta ) . '</small>';
			}
			echo '</span></div>';
		}
		echo '</section>';
	}
}

/**
 * Echoes the "Manage" section: transcript download, close, archive or reopen, and revoke links.
 *
 * @param array<string, mixed> $conversation    Conversation row.
 * @param int                  $conversation_id Conversation ID.
 * @param string               $status          Conversation status.
 * @param string               $thread_url      POST target.
 * @return void
 */
function mankai_conv_staff_drawer_echo_manage( $conversation, $conversation_id, $status, $thread_url ) {
	echo '<section class="cp-conv-workspace__dsec cp-conv-workspace__dsec--manage">';
	echo '<h4>' . esc_html__( 'Manage', 'mankai-crm' ) . '</h4>';

	// One row of icon tiles. Paths are fixed strings authored here, never input.
	$tile_icon = static function ( $d ) {
		echo '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . esc_attr( $d ) . '"/></svg>';
	};

	echo '<div class="cp-conv-workspace__actions">';

	if ( function_exists( 'mankai_conv_transcript_download_url' ) ) {
		$transcript_pdf = mankai_conv_transcript_download_url( $conversation_id, 'pdf' );
		if ( '' !== $transcript_pdf ) {
			// Client-facing export: internal notes are deliberately left out.
			echo '<a class="cp-conv-workspace__action" href="' . esc_url( $transcript_pdf ) . '" title="' . esc_attr__( 'Download transcript', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Download transcript', 'mankai-crm' ) . '">';
			$tile_icon( 'M12 4v10m0 0 4-4m-4 4-4-4M5 19h14' );
			echo '<span>' . esc_html__( 'Transcript', 'mankai-crm' ) . '</span></a>';
		}
	}

	// Lifecycle. A guest chat is archived, a lead or client thread is closed, and
	// only a closed thread can come back. Archived chats get no tile here.
	$lifecycle_action = '';
	$lifecycle_label  = '';
	$lifecycle_short  = '';
	$lifecycle_path   = '';
	if ( 'open' === $status ) {
		$lifecycle_action = 'end';
		if ( function_exists( 'mankai_conv_is_guest_chat' ) && mankai_conv_is_guest_chat( $conversation ) ) {
			$lifecycle_label = __( 'Archive chat', 'mankai-crm' );
			$lifecycle_short = _x( 'Archive', 'button: archive it', 'mankai-crm' );
			$lifecycle_path  = 'M4 4.5h16v3.5H4zM5.5 8v10.5A1.5 1.5 0 0 0 7 20h10a1.5 1.5 0 0 0 1.5-1.5V8M10 12h4';
		} else {
			$lifecycle_label = __( 'Close conversation', 'mankai-crm' );
			$lifecycle_short = __( 'Close', 'mankai-crm' );
			$lifecycle_path  = 'M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0M8.5 12.2l2.4 2.4 4.6-4.8';
		}
	} elseif ( 'closed' === $status ) {
		$lifecycle_action = 'reopen';
		$lifecycle_label  = __( 'Reopen conversation', 'mankai-crm' );
		$lifecycle_short  = __( 'Reopen', 'mankai-crm' );
		$lifecycle_path   = 'M4.5 12a7.5 7.5 0 0 1 12.8-5.3L19.5 9M19.5 4.5V9H15M19.5 12a7.5 7.5 0 0 1-12.8 5.3L4.5 15M4.5 19.5V15H9';
	}
	if ( '' !== $lifecycle_action ) {
		echo '<form method="post" action="' . esc_url( $thread_url ) . '">';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( 'mankai_conv_staff_thread_' . $conversation_id );
		}
		echo '<input type="hidden" name="cp_conv_staff_action" value="' . esc_attr( $lifecycle_action ) . '" />';
		echo '<button type="submit" class="cp-conv-workspace__action" title="' . esc_attr( $lifecycle_label ) . '" aria-label="' . esc_attr( $lifecycle_label ) . '">';
		$tile_icon( $lifecycle_path );
		echo '<span>' . esc_html( $lifecycle_short ) . '</span></button>';
		echo '</form>';
	}

	echo '<form method="post" action="' . esc_url( $thread_url ) . '">';
	if ( function_exists( 'wp_nonce_field' ) ) {
		wp_nonce_field( 'mankai_conv_staff_thread_' . $conversation_id );
	}
	echo '<input type="hidden" name="cp_conv_staff_action" value="revoke_tokens" />';
	echo '<button type="submit" class="cp-conv-workspace__action cp-conv-workspace__action--danger" title="' . esc_attr__( 'Revoke access links', 'mankai-crm' ) . '" aria-label="' . esc_attr__( 'Revoke access links', 'mankai-crm' ) . '">';
	$tile_icon( 'M10 13.5a3.5 3.5 0 0 0 5 0l3-3a3.5 3.5 0 0 0-5-5l-.8.8M14 10.5a3.5 3.5 0 0 0-5 0l-3 3a3.5 3.5 0 0 0 5 5l.8-.8M4 4l16 16' );
	echo '<span>' . esc_html__( 'Revoke links', 'mankai-crm' ) . '</span></button>';
	echo '</form>';

	echo '</div>';
	echo '</section>';
}
