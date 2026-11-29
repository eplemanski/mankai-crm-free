<?php
/**
 * What the Clients pane says about a person's export and erase requests: the status line for each, the
 * next step it offers, and the words of the confirm dialog that stands in front of every step.
 *
 * Every confirm says what really happens and what the person will be told: a request emails them a link, a
 * resend replaces that link, the download goes to their address, the erase ends with WordPress's notice that
 * it was fulfilled. The logic is in client-requests.php; the pane's script (assets/js/client-privacy.js)
 * only shows what this file gives it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How the person is named in the pane's sentences: their first name, or "this person" when there is none.
 *
 * @param array $subject From mankai_privacy_client_subject().
 * @return string
 */
function mankai_privacy_client_call_name( array $subject ) {
	return '' !== $subject['first'] ? $subject['first'] : __( 'this person', 'mankai-crm' );
}

/**
 * A date as the pane shows it, month and day in the site's time zone.
 *
 * @param int $timestamp Unix time.
 * @return string
 */
function mankai_privacy_client_short_date( $timestamp ) {
	return wp_date( _x( 'M j', 'Short date: month and day', 'mankai-crm' ), (int) $timestamp );
}

/**
 * The status line for one kind of request.
 *
 * @param string $type    export or erase.
 * @param array  $state   From mankai_privacy_client_request_state().
 * @param array  $subject From mankai_privacy_client_subject().
 * @return string
 */
function mankai_privacy_client_line( $type, array $state, array $subject ) {
	$who  = mankai_privacy_client_call_name( $subject );
	$date = $state['when'] ? mankai_privacy_client_short_date( $state['when'] ) : '';
	switch ( $state['state'] ) {
		case 'pending':
			/* translators: 1: the person's first name, 2: the date the confirmation email was sent, such as Nov 2. */
			return sprintf( __( 'Waiting for %1$s to confirm (sent %2$s)', 'mankai-crm' ), $who, $date );
		case 'confirmed':
			if ( ! $state['by_person'] ) {
				// Added in WordPress's privacy tools as already confirmed: nobody clicked a link.
				/* translators: %s: the date the request was added, such as Nov 3. */
				return sprintf( 'export' === $type ? __( 'Ready to send the download (added in WordPress\'s privacy tools on %s)', 'mankai-crm' ) : __( 'Ready to erase (added in WordPress\'s privacy tools on %s)', 'mankai-crm' ), $date );
			}
			if ( 'export' === $type ) {
				/* translators: 1: the person's first name, 2: the date they confirmed, such as Nov 3. */
				return sprintf( __( '%1$s confirmed on %2$s. Ready to send the download.', 'mankai-crm' ), $who, $date );
			}
			/* translators: 1: the person's first name, 2: the date they confirmed, such as Nov 3. */
			return sprintf( __( '%1$s confirmed on %2$s. Ready to erase.', 'mankai-crm' ), $who, $date );
		case 'done':
			/* translators: %s: a date, such as Nov 4. */
			return sprintf( 'export' === $type ? __( 'Download sent on %s', 'mankai-crm' ) : __( 'Erased on %s', 'mankai-crm' ), $date );
		case 'failed':
			return __( 'The last request expired. You can start a new one.', 'mankai-crm' );
	}
	return __( 'Not requested', 'mankai-crm' );
}

/**
 * What the next click on a kind of request does: request (start one), resend (the link again), send (the
 * download, export only) or erase (now, erase only).
 *
 * @param string $type  export or erase.
 * @param string $state The request's state.
 * @return string
 */
function mankai_privacy_client_next( $type, $state ) {
	if ( 'pending' === $state ) {
		return 'resend';
	}
	if ( 'confirmed' === $state ) {
		return 'export' === $type ? 'send' : 'erase';
	}
	return 'request';
}

/**
 * The words on the pane's button for the next step, when that step belongs in the status line.
 *
 * @param string $next From mankai_privacy_client_next().
 * @return string '' when the step is started from the Actions menu only.
 */
function mankai_privacy_client_next_label( $next ) {
	$labels = array(
		'resend' => __( 'Resend confirmation', 'mankai-crm' ),
		'send'   => __( 'Send the download', 'mankai-crm' ),
		'erase'  => __( 'Erase now', 'mankai-crm' ),
	);
	return $labels[ $next ] ?? '';
}

/**
 * How many days an emailed download link works (WordPress deletes the file then).
 *
 * @return int
 */
function mankai_privacy_client_export_days() {
	$seconds = (int) apply_filters( 'wp_privacy_export_expiration', 3 * DAY_IN_SECONDS ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, so the dialog states the expiry the email will state.
	return max( 1, (int) round( $seconds / DAY_IN_SECONDS ) );
}

/**
 * The confirm dialog that stands in front of a step.
 *
 * @param string $type    export or erase.
 * @param string $next    From mankai_privacy_client_next().
 * @param array  $subject From mankai_privacy_client_subject().
 * @param array  $state   From mankai_privacy_client_request_state().
 * @return array{title:string,message:string,detail:string,ok:string,danger:bool}
 */
function mankai_privacy_client_confirm_copy( $type, $next, array $subject, array $state ) {
	$who   = mankai_privacy_client_call_name( $subject );
	$email = $subject['email'];
	$date  = $state['when'] ? mankai_privacy_client_short_date( $state['when'] ) : '';
	$copy  = array(
		'title'   => 'export' === $type ? __( 'Export personal data', 'mankai-crm' ) : __( 'Erase personal data', 'mankai-crm' ),
		'message' => '',
		'detail'  => '',
		'ok'      => __( 'Email the confirmation link', 'mankai-crm' ),
		'danger'  => false,
	);
	if ( 'resend' === $next ) {
		$copy['title'] = __( 'Resend the confirmation link?', 'mankai-crm' );
		/* translators: 1: the person's first name, 2: their email address, 3: the date the first link was sent, such as Nov 2. */
		$copy['message'] = sprintf( __( 'We\'ll email %1$s (%2$s) a new link to confirm this request. The link sent on %3$s will stop working.', 'mankai-crm' ), $who, $email, $date );
		$copy['ok']      = __( 'Resend confirmation', 'mankai-crm' );
	} elseif ( 'send' === $next ) {
		$days = mankai_privacy_client_export_days();
		/* translators: 1: the person's first name, 2: their email address, 3: the date they confirmed, such as Nov 3, 4: how long the link works, such as 3 days. */
		$copy['message'] = sprintf( __( '%1$s confirmed this request on %3$s. Mankai will gather what it holds about them and email a download link to %2$s. The link works for %4$s.', 'mankai-crm' ), $who, $email, $date, sprintf( _n( '%d day', '%d days', $days, 'mankai-crm' ), $days ) );
		if ( ! $state['by_person'] ) {
			/* translators: 1: the person's first name, 2: their email address, 3: the date the request was added, such as Nov 3, 4: how long the link works, such as 3 days. */
			$copy['message'] = sprintf( __( 'This request was added in WordPress\'s privacy tools on %3$s, so %1$s has not confirmed it. Mankai will gather what it holds about them and email a download link to %2$s. The link works for %4$s.', 'mankai-crm' ), $who, $email, $date, sprintf( _n( '%d day', '%d days', $days, 'mankai-crm' ), $days ) );
		}
		$copy['title'] = __( 'Send the download', 'mankai-crm' );
		$copy['ok']    = __( 'Send the download', 'mankai-crm' );
	} elseif ( 'erase' === $next ) {
		/* translators: 1: the person's first name, 2: their email address. */
		$copy['message'] = sprintf( __( 'This cannot be undone. Mankai will erase what it holds about %1$s now, and WordPress will email %2$s to say the request was fulfilled.', 'mankai-crm' ), $who, $email );
		if ( ! $state['by_person'] ) {
			/* translators: 1: the person's first name, 2: their email address. */
			$copy['message'] = sprintf( __( 'This request was added in WordPress\'s privacy tools, so %1$s has not confirmed it. This cannot be undone. Mankai will erase what it holds about %1$s now, and WordPress will email %2$s to say the request was fulfilled.', 'mankai-crm' ), $who, $email );
		}
		$copy['detail'] = '<p><strong>' . esc_html__( 'Removed:', 'mankai-crm' ) . '</strong> ' . esc_html__( 'account details and profile photo, messages and email history, form answers, files they sent, their photo picks and inquiries.', 'mankai-crm' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Kept for the law and your books:', 'mankai-crm' ) . '</strong> ' . esc_html__( 'invoices, quotes, payments and sessions stay with their dates and amounts, without the name, email address, notes or shipping address. Signed agreements stay as they were signed. Mileage drives and gift card balances stay without personal details.', 'mankai-crm' ) . '</p>';
		$copy['title']  = __( 'Erase personal data?', 'mankai-crm' );
		$copy['ok']     = __( 'Erase now', 'mankai-crm' );
		$copy['danger'] = true;
	} elseif ( 'export' === $type ) {
		/* translators: 1: the person's first name, 2: their email address. */
		$copy['message'] = sprintf( __( 'We\'ll email %1$s (%2$s) a link to confirm this request. Once %1$s confirms, you can send a download of their data from here.', 'mankai-crm' ), $who, $email );
	} else {
		/* translators: 1: the person's first name, 2: their email address. */
		$copy['message'] = sprintf( __( 'We\'ll email %1$s (%2$s) a link to confirm this request. Nothing is erased until %1$s confirms and you choose Erase now here.', 'mankai-crm' ), $who, $email );
	}
	return $copy;
}

/**
 * One kind of request as the pane shows it.
 *
 * @param string $type    export or erase.
 * @param array  $state   From mankai_privacy_client_request_state().
 * @param array  $subject From mankai_privacy_client_subject().
 * @return array<string,mixed>
 */
function mankai_privacy_client_status_entry( $type, array $state, array $subject ) {
	$next = mankai_privacy_client_next( $type, $state['state'] );
	return array(
		'state'      => $state['state'],
		'request'    => $state['request_id'],
		'line'       => mankai_privacy_client_line( $type, $state, $subject ),
		'next'       => $next,
		'next_label' => mankai_privacy_client_next_label( $next ),
		'confirm'    => mankai_privacy_client_confirm_copy( $type, $next, $subject, $state ),
	);
}

/**
 * Everything the pane needs about one person's two requests.
 *
 * @param string $kind      user or lead.
 * @param int    $client_id User id or lead id.
 * @return array<string,mixed>|WP_Error
 */
function mankai_privacy_client_status_payload( $kind, $client_id ) {
	$subject = mankai_privacy_client_subject( $kind, $client_id );
	if ( is_wp_error( $subject ) ) {
		// A person whose erase finished is anonymous, or (a lead) gone: say when, from the request, not "not found".
		$notice = in_array( $subject->get_error_code(), array( 'missing', 'erased' ), true ) ? mankai_privacy_client_erased_notice( $kind, $client_id ) : '';
		return '' !== $notice ? new WP_Error( 'erased', $notice ) : $subject;
	}
	$status = array();
	foreach ( mankai_privacy_client_types() as $type => $action_name ) {
		$state           = mankai_privacy_client_request_state( mankai_privacy_client_find_request( $subject['email'], $action_name ) );
		$status[ $type ] = mankai_privacy_client_status_entry( $type, $state, $subject );
	}
	return array(
		'kind'   => $subject['kind'],
		'id'     => $subject['id'],
		'name'   => $subject['name'],
		'email'  => $subject['email'],
		'can'    => array(
			'export' => mankai_privacy_client_user_can( 'export' ),
			'erase'  => mankai_privacy_client_user_can( 'erase' ),
		),
		'status' => $status,
		'tools'  => array(
			'export' => admin_url( 'export-personal-data.php' ),
			'erase'  => admin_url( 'erase-personal-data.php' ),
		),
	);
}

/**
 * The pane script's words (the pane's own wording is in the payload above).
 *
 * @return array<string,string>
 */
function mankai_privacy_client_script_strings() {
	return array(
		'actions'      => __( 'Actions', 'mankai-crm' ),
		'exportItem'   => __( 'Export personal data', 'mankai-crm' ),
		'eraseItem'    => __( 'Erase personal data', 'mankai-crm' ),
		'section'      => __( 'Personal data', 'mankai-crm' ),
		'exportName'   => __( 'Export', 'mankai-crm' ),
		'eraseName'    => __( 'Erase', 'mankai-crm' ),
		'checking'     => __( 'Checking…', 'mankai-crm' ),
		'toolsLink'    => __( 'Open in WordPress\'s privacy tools', 'mankai-crm' ),
		'cancel'       => __( 'Cancel', 'mankai-crm' ),
		'failed'       => __( 'That did not work. Try again.', 'mankai-crm' ),
		'unavailable'  => __( 'Personal data requests are not available for this person.', 'mankai-crm' ),
		/* translators: %s: an email address. */
		'requested'    => __( 'Confirmation link sent to %s.', 'mankai-crm' ),
		/* translators: %s: an email address. */
		'resent'       => __( 'New confirmation link sent to %s.', 'mankai-crm' ),
		/* translators: %s: an email address. */
		'downloadSent' => __( 'Download link sent to %s.', 'mankai-crm' ),
		/* translators: 1: the step being run, 2: how many steps there are. */
		'gathering'    => __( 'Gathering data, step %1$s of %2$s', 'mankai-crm' ),
		/* translators: 1: the step being run, 2: how many steps there are. */
		'erasing'      => __( 'Erasing, step %1$s of %2$s', 'mankai-crm' ),
		'erasedTitle'  => __( 'Personal data erased', 'mankai-crm' ),
		/* translators: %s: an email address. */
		'erasedSent'   => __( 'WordPress emailed %s to say the request was fulfilled. Here is what happened to each kind of data.', 'mankai-crm' ),
		/* translators: %s: an email address. */
		'erasedNoMail' => __( 'WordPress could not email %s to say the request was fulfilled. Here is what happened to each kind of data.', 'mankai-crm' ),
		'removed'      => __( 'Removed', 'mankai-crm' ),
		'kept'         => _x( 'Kept', 'privacy: this data is kept', 'mankai-crm' ),
		'close'        => __( 'Close', 'mankai-crm' ),
	);
}

/**
 * Loads the pane's script with the nonce and the words, for a person who may use any of the tools.
 *
 * @param string[] $deps The scripts it loads after: the PHP hub's pane script; none on a browser-drawn page, whose screen
 *                       draws the pane (src/app/screens/users.php).
 * @return void
 */
function mankai_privacy_client_enqueue( $deps = array( 'mankai-clients-hub' ) ) {
	if ( ! mankai_privacy_client_user_can( 'export' ) && ! mankai_privacy_client_user_can( 'erase' ) ) {
		return;
	}
	$rel  = 'assets/js/client-privacy.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	// The Actions menu is the shared More menu (components/more-menu.css), closed by its script.
	if ( function_exists( 'mankai_admin_portal_more_menu_enqueue' ) ) {
		mankai_admin_portal_more_menu_enqueue();
	}
	wp_enqueue_script( 'mankai-client-privacy', trailingslashit( MANKAI_PORTAL_URL ) . $rel, (array) $deps, ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' ) . '.' . filemtime( $path ), true );
	wp_localize_script(
		'mankai-client-privacy',
		'mankaiClientPrivacy',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mankai_privacy_client' ),
			'i18n'    => mankai_privacy_client_script_strings(),
		)
	);
}
