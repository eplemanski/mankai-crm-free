<?php
/**
 * Gallery expiry as the client sees it:
 *
 * - "Available until Oct 28" (solid amber in the last 7 days) on the gallery and the Galleries list.
 * - A gallery past its date, in the 'closed' mode (the default), is a closed page instead of
 *   the gallery. In 'view_only' mode the gallery stays, with a notice and nothing to download,
 *   pick or print.
 * - "Ask for more time" (the gallery's own client only, once a day) emails the studio
 *   (admin-post action mankai_gallery_more_time). The Access panel shows when they asked.
 *
 * Styles: assets/css/portal-gallery-expiry.css, queued by whatever prints one of these parts.
 * Loaded from expiry-hooks.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_gallery_more_time', 'mankai_portal_gallery_handle_more_time_request' );

/**
 * Queue the client expiry styles (client portal routes render before wp_head, so this lands in
 * the head).
 *
 * @return void
 */
function mankai_portal_gallery_expiry_enqueue_client_style() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_style' ) || wp_style_is( 'mankai-portal-gallery-expiry', 'enqueued' ) ) {
		return;
	}
	$rel = 'assets/css/portal-gallery-expiry.css';
	$ver = function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION;
	wp_enqueue_style( 'mankai-portal-gallery-expiry', trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), $ver );
}

/**
 * The closing date in words: "Available until Oct 28", then "Downloads ended Oct 28" once a
 * view-only gallery has passed its date, "Closed after Oct 28" once a closed one has. '' when the
 * gallery has no closing date. The pill says this, and so does the client's session page.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string Plain text.
 */
function mankai_portal_gallery_until_text( $gallery ) {
	$date = mankai_portal_gallery_expiry_sanitize_date( is_array( $gallery ) ? ( $gallery['expiry_date'] ?? '' ) : '' );
	if ( '' === $date ) {
		return '';
	}
	$label = mankai_portal_gallery_expiry_label( $date );
	if ( mankai_portal_gallery_is_expired( $gallery ) && 'view_only' === mankai_portal_gallery_expired_mode() ) {
		/* translators: %s: the gallery's last day, e.g. "Oct 28" */
		return sprintf( __( 'Downloads ended %s', 'mankai-crm' ), $label );
	}
	if ( mankai_portal_gallery_is_expired( $gallery ) ) {
		/* translators: %s: the gallery's last day, e.g. "Oct 28" */
		return sprintf( __( 'Closed after %s', 'mankai-crm' ), $label );
	}
	/* translators: %s: the gallery's last day, e.g. "Oct 28" */
	return sprintf( __( 'Available until %s', 'mankai-crm' ), $label );
}

/**
 * The closing-date pill: mankai_portal_gallery_until_text() on solid blue, amber from 7 days out, red
 * once the gallery has passed its date. '' when the gallery has no closing date.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string HTML.
 */
function mankai_portal_gallery_until_pill( $gallery ) {
	$text = mankai_portal_gallery_until_text( $gallery );
	if ( '' === $text ) {
		return '';
	}
	mankai_portal_gallery_expiry_enqueue_client_style();
	$class = 'cp-g-until';
	if ( mankai_portal_gallery_is_expired( $gallery ) ) {
		$class .= ' cp-g-until--closed';
	} elseif ( mankai_portal_gallery_expiry_days_left( mankai_portal_gallery_expiry_sanitize_date( $gallery['expiry_date'] ) ) <= 7 ) {
		$class .= ' cp-g-until--soon';
	}
	return '<span class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
}

/**
 * The page a closed gallery shows instead of its photos: its name, when it closed, and, for its
 * own client, Ask for more time.
 *
 * @param array<string,mixed> $gallery          Gallery record.
 * @param bool                $is_public_access Whether this is a share-link visitor.
 * @return string HTML.
 */
function mankai_portal_gallery_closed_page( array $gallery, $is_public_access ) {
	mankai_portal_gallery_expiry_enqueue_client_style();
	$title = '' !== (string) ( $gallery['post_title'] ?? '' ) ? (string) $gallery['post_title'] : __( 'Gallery', 'mankai-crm' );
	$back  = ! $is_public_access && function_exists( 'mankai_portal_get_gallery_back_url' ) ? (string) mankai_portal_get_gallery_back_url( $gallery ) : '';
	$style = function_exists( 'mankai_portal_get_shell_style_attr' ) ? (string) mankai_portal_get_shell_style_attr() : '';
	$label = mankai_portal_gallery_expiry_label( (string) ( $gallery['expiry_date'] ?? '' ), true ); // '' when the saved date couldn't be read.
	/* translators: %s: the gallery's last day, e.g. "October 28, 2026" */
	$when = '' !== $label ? sprintf( __( 'It was open until %s.', 'mankai-crm' ), $label ) : '';
	$note = $is_public_access ? '' : __( 'Your photos are safe, and your photographer can open it again.', 'mankai-crm' );
	$logo = function_exists( 'mankai_portal_get_client_logo_url' ) ? (string) mankai_portal_get_client_logo_url( 'light' ) : '';

	$html  = '<div class="cp-g-closed-page"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
	$html .= '<div class="cp-g-closed-wrap">';
	$html .= '<div class="cp-g-closed-card">';
	$html .= '<div class="cp-g-closed-card__lead">';
	if ( '' !== $logo ) {
		$html .= '<span class="cp-g-closed-card__mark cp-g-closed-card__mark--logo"><img src="' . esc_url( $logo ) . '" alt="" /></span>';
	} else {
		$html .= '<span class="cp-g-closed-card__mark" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>';
	}
	$html .= '<h1 class="cp-g-closed-card__title">' . esc_html( $title ) . '</h1>';
	$html .= '<p class="cp-g-closed-card__status">' . esc_html__( 'This gallery has closed', 'mankai-crm' ) . '</p>';
	$html .= '</div>';
	if ( '' !== $when ) {
		$html .= '<p class="cp-g-closed-card__when">' . esc_html( $when ) . '</p>';
	}
	if ( '' !== $note ) {
		$html .= '<p class="cp-g-closed-card__note">' . esc_html( $note ) . '</p>';
	}
	$actions = $is_public_access ? '' : mankai_portal_gallery_more_time_block( $gallery );
	if ( '' !== $back ) {
		$actions .= '<a class="cp-g-closed-card__back" href="' . esc_url( $back ) . '">' . esc_html__( 'Back', 'mankai-crm' ) . '</a>';
	}
	if ( '' !== $actions ) {
		$html .= '<div class="cp-g-closed-card__actions">' . $actions . '</div>';
	}
	$html .= '</div></div></div>';
	return $html;
}

/**
 * The notice over a view-only gallery that has passed its date, with Ask for more time for its
 * own client. '' unless $state is 'view_only'.
 *
 * @param array<string,mixed> $gallery          Gallery record.
 * @param string              $state            mankai_portal_gallery_viewer_expiry_state().
 * @param bool                $is_public_access Whether this is a share-link visitor.
 * @return string HTML.
 */
function mankai_portal_gallery_view_only_notice( array $gallery, $state, $is_public_access ) {
	if ( 'view_only' !== $state ) {
		return '';
	}
	mankai_portal_gallery_expiry_enqueue_client_style();
	$label = mankai_portal_gallery_expiry_label( (string) ( $gallery['expiry_date'] ?? '' ) );
	$text  = '' !== $label
		/* translators: %s: the gallery's last day, e.g. "Oct 28" */
		? sprintf( __( 'This gallery closed after %s. You can still look through the photos, but downloads, picks and prints are off.', 'mankai-crm' ), $label )
		: __( 'This gallery has closed. You can still look through the photos, but downloads, picks and prints are off.', 'mankai-crm' );
	$html  = '<div class="cp-ug-toast-bar cp-g-closed-bar" role="status">';
	$html .= '<p class="cp-g-closed-bar__text">' . esc_html( $text ) . '</p>';
	$html .= $is_public_access ? '' : mankai_portal_gallery_more_time_block( $gallery );
	return $html . '</div>';
}

/**
 * Ask for more time, for the gallery's own client: the button, or when they already asked in the
 * last day, when that was. '' for anyone else and for galleries still open.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @return string HTML.
 */
function mankai_portal_gallery_more_time_block( array $gallery ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	$user_id    = (int) get_current_user_id();
	if ( ! $gallery_id || ! $user_id || (int) ( $gallery['client_user_id'] ?? 0 ) !== $user_id || ! mankai_portal_gallery_is_expired( $gallery ) ) {
		return '';
	}
	$asked = mankai_portal_gallery_more_time_asked_at( $gallery_id );
	if ( $asked && time() - $asked < DAY_IN_SECONDS ) {
		/* translators: %s: date the client asked, e.g. "Oct 29" */
		return '<p class="cp-g-ask__note" role="status">' . esc_html( sprintf( __( 'You asked for more time on %s. Your photographer will be in touch.', 'mankai-crm' ), wp_date( 'M j', $asked ) ) ) . '</p>';
	}
	$html = '';
	// The request's redirect names the gallery it failed for; a page can show several galleries.
	$answer = mankai_request_get_key( 'cp_more_time' ); // Only picks the message shown after the request's redirect.
	$failed = 'failed-' . $gallery_id;
	if ( $answer === $failed ) {
		$html .= '<p class="cp-g-ask__note cp-g-ask__note--error" role="alert">' . esc_html__( 'Your request couldn’t be sent. Try again, or reply to one of your photographer’s emails.', 'mankai-crm' ) . '</p>';
	}
	$html .= '<form class="cp-g-ask" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	$html .= '<input type="hidden" name="action" value="mankai_gallery_more_time" />';
	$html .= '<input type="hidden" name="gallery_id" value="' . esc_attr( (string) $gallery_id ) . '" />';
	$html .= wp_nonce_field( 'mankai_gallery_more_time_' . $gallery_id, 'cp_more_time_nonce', true, false );
	$html .= '<button type="submit" class="cp-g-ask__btn">' . esc_html__( 'Ask for more time', 'mankai-crm' ) . '</button>';
	return $html . '</form>';
}

/**
 * When the client last asked for more time on this gallery.
 *
 * @param int $gallery_id Gallery post ID.
 * @return int Unix time; 0 when they never asked.
 */
function mankai_portal_gallery_more_time_asked_at( $gallery_id ) {
	return absint( get_post_meta( absint( $gallery_id ), '_mankai_gallery_more_time_asked_at', true ) );
}

/**
 * Where Ask for more time returns to: the page it was sent from, else the gallery.
 *
 * @param int $gallery_id Gallery post ID.
 * @return string
 */
function mankai_portal_gallery_more_time_return_url( $gallery_id ) {
	$fallback = function_exists( 'mankai_portal_get_view_gallery_url' ) ? (string) mankai_portal_get_view_gallery_url( $gallery_id ) : home_url( '/' );
	$referer  = (string) wp_get_referer();
	$url      = '' !== $referer ? (string) wp_validate_redirect( $referer, $fallback ) : $fallback;
	return remove_query_arg( 'cp_more_time', $url );
}

/**
 * Admin-post (the gallery's own client): Ask for more time on a gallery past its date. Emails the
 * studio at most once a day, then returns to the page it came from.
 *
 * @return void
 */
function mankai_portal_gallery_handle_more_time_request() {
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	check_admin_referer( 'mankai_gallery_more_time_' . $gallery_id, 'cp_more_time_nonce' );
	$gallery = $gallery_id && function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	$user_id = (int) get_current_user_id();
	if ( ! is_array( $gallery ) || ! $user_id || (int) ( $gallery['client_user_id'] ?? 0 ) !== $user_id || current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Only the gallery’s client can ask for more time.', 'mankai-crm' ), esc_html__( 'Not allowed', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	$back  = mankai_portal_gallery_more_time_return_url( $gallery_id );
	$asked = mankai_portal_gallery_more_time_asked_at( $gallery_id );
	if ( ! mankai_portal_gallery_is_expired( $gallery ) || ( $asked && time() - $asked < DAY_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$sent = mankai_portal_gallery_more_time_email_studio( $gallery, wp_get_current_user() );
	if ( $sent ) {
		update_post_meta( $gallery_id, '_mankai_gallery_more_time_asked_at', time() );
	}
	wp_safe_redirect( add_query_arg( 'cp_more_time', $sent ? 'sent' : 'failed-' . $gallery_id, $back ) );
	exit;
}

/**
 * Email the studio that a client wants more time with their gallery, with a link to its editor.
 *
 * @param array<string,mixed> $gallery Gallery record.
 * @param WP_User             $client  The client asking.
 * @return bool Whether the email went out.
 */
function mankai_portal_gallery_more_time_email_studio( array $gallery, $client ) {
	$gallery_id = absint( $gallery['ID'] ?? 0 );
	/**
	 * Who hears about a client asking for more time with their gallery.
	 *
	 * @param string              $email   Address (default: the studio's own, mankai_portal_studio_email()).
	 * @param array<string,mixed> $gallery Gallery record.
	 */
	$to = sanitize_email( (string) apply_filters( 'mankai_portal_gallery_more_time_recipient', function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : (string) get_option( 'admin_email' ), $gallery ) );
	if ( ! is_email( $to ) || ! ( $client instanceof WP_User ) ) {
		return false;
	}
	$name  = sanitize_text_field( $client->display_name ? $client->display_name : $client->user_login );
	$title = sanitize_text_field( '' !== (string) ( $gallery['post_title'] ?? '' ) ? (string) $gallery['post_title'] : __( 'their gallery', 'mankai-crm' ) );
	/* translators: 1: client name, 2: gallery name */
	$subject = sprintf( __( '%1$s asked for more time with %2$s', 'mankai-crm' ), $name, $title );
	$label   = mankai_portal_gallery_expiry_label( (string) ( $gallery['expiry_date'] ?? '' ), true ); // '' when the saved date couldn't be read.
	$line    = '' !== $label
		/* translators: 1: client name, 2: gallery name, 3: the gallery's last day, e.g. "October 28, 2026" */
		? sprintf( __( '%1$s would like more time with %2$s, which closed after %3$s.', 'mankai-crm' ), $name, $title, $label )
		/* translators: 1: client name, 2: gallery name */
		: sprintf( __( '%1$s would like more time with %2$s, which has closed.', 'mankai-crm' ), $name, $title );
	$body    = '<p>' . esc_html( $line ) . '</p>';
	$body   .= '<p>' . esc_html__( 'Open the gallery’s Access panel to give more time. Tick Email the client and they will know right away.', 'mankai-crm' ) . '</p>';
	$url     = function_exists( 'mankai_portal_gallery_staff_editor_url' ) ? (string) mankai_portal_gallery_staff_editor_url( $gallery_id ) : admin_url();
	$html    = function_exists( 'mankai_portal_email_wrap_fragment' )
		? mankai_portal_email_wrap_fragment(
			$body,
			array(
				'subject'   => $subject,
				'cta_label' => __( 'Open the gallery', 'mankai-crm' ),
				'cta_url'   => $url,
			)
		)
		: $body;
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( is_email( $client->user_email ) ) {
		$headers[] = 'Reply-To: ' . sanitize_email( $client->user_email );
	}
	if ( function_exists( 'mankai_mail' ) ) {
		$args = array(
			'event_key'    => 'gallery_more_time_request',
			'context_type' => 'gallery',
			'context_id'   => $gallery_id,
			'headers'      => $headers,
			'retry'        => false,
		);
		return mankai_mail( $to, $subject, $html, $args );
	}
	return wp_mail( $to, $subject, $html, $headers );
}
