<?php
/**
 * The suggested privacy policy text for Settings > Privacy > Policy Guide.
 *
 * It says what Mankai CRM stores, which cookies it sets, who the data goes to and how a person's
 * data is exported and erased. Every statement here is something the code does; when the code
 * changes, this text changes with it. WordPress shows it as suggested text the studio copies into
 * its own privacy policy, and shows a notice when the text changes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A paragraph.
 *
 * @param string $text Already translated text.
 * @return string
 */
function mankai_privacy_policy_p( $text ) {
	return '<p>' . esc_html( $text ) . '</p>';
}

/**
 * A heading.
 *
 * @param string $text Already translated text.
 * @return string
 */
function mankai_privacy_policy_h( $text ) {
	return '<h3>' . esc_html( $text ) . '</h3>';
}

/**
 * A bulleted list.
 *
 * @param string[] $items Already translated items.
 * @return string
 */
function mankai_privacy_policy_list( array $items ) {
	$html = '';
	foreach ( $items as $item ) {
		$html .= '<li>' . esc_html( $item ) . '</li>';
	}
	return '<ul>' . $html . '</ul>';
}

/**
 * What is collected, and why.
 *
 * @return string
 */
function mankai_privacy_policy_collected() {
	return mankai_privacy_policy_h( __( 'What we collect and why', 'mankai-crm' ) )
		. mankai_privacy_policy_p( __( 'We use Mankai CRM to run our client work. It keeps the following about you in this website\'s database. All of it is used only to run our business with you: to answer you, plan and carry out sessions, deliver your photos, send invoices and keep our accounts.', 'mankai-crm' ) )
		. mankai_privacy_policy_list(
			array(
				__( 'Enquiries and bookings: the name, email address and phone number you give us, and the details you enter about your session or event, such as the date, place and notes, and your answers to our forms and questionnaires.', 'mankai-crm' ),
				__( 'Your account: when you book, or when we add you as a client, we create an account on this website. It holds your name, email address, phone number, the shipping address you give for print orders, and our own notes about working with you. You can sign in with a password or with a one-time code we email you.', 'mankai-crm' ),
				__( 'Files you send: any photos or documents you upload in a form or in the client area are stored in a private folder. They are not public: only we, or you when you are signed in, can open them.', 'mankai-crm' ),
				__( 'Agreements: when you sign an agreement online we keep the document you signed, the name you typed, the date and time, and the IP address and browser you used. We keep this as evidence of what was agreed.', 'mankai-crm' ),
				__( 'Quotes, invoices and payments: what was offered and bought, the amounts, the dates, and a payment reference from the payment service. We do not receive or store your full card number.', 'mankai-crm' ),
				__( 'Gift cards and coupons: the code, its value and balance, and the email address a gift card was bought for.', 'mankai-crm' ),
				__( 'Messages: what you write to us through the chat on this website, the client area or by replying to our emails, and what we write back, with the time and the page you were on. We keep a scrambled (hashed) form of your IP address and browser type, not the address itself.', 'mankai-crm' ),
				__( 'Galleries: when we share a gallery with you we record that you opened it, the photos you pick or mark as favourites, your notes on photos, and any print orders.', 'mankai-crm' ),
				__( 'Drives: when we log a drive to your session we keep its date, how far it was, where it went and why, so that we can claim the mileage as a business expense.', 'mankai-crm' ),
				__( 'Email history: a log of the emails this website sent to you, with the subject, the date and whether it was delivered. It is deleted automatically after 90 days.', 'mankai-crm' ),
				__( 'Testimonials: if you leave a review we may publish it with the name you give.', 'mankai-crm' ),
				__( 'Activity history: a record of what happened on your account, such as a reminder being sent or a gallery being opened.', 'mankai-crm' ),
			)
		);
}

/**
 * Cookies and browser storage.
 *
 * @return string
 */
function mankai_privacy_policy_cookies() {
	return mankai_privacy_policy_h( __( 'Cookies and browser storage', 'mankai-crm' ) )
		. mankai_privacy_policy_p( __( 'This website sets the following cookies for clients and visitors when you use the features that need them:', 'mankai-crm' ) )
		. mankai_privacy_policy_list(
			array(
				__( 'mankai_conv_visitor (up to 30 days): lets the chat on this website recognise you, so your conversation carries on if you come back.', 'mankai-crm' ),
				__( 'mankai_conv_ followed by a number: keeps you in one conversation after you opened it from a link in an email.', 'mankai-crm' ),
				__( 'mankai_gu_ followed by a number (30 days): remembers that you entered the password for one gallery.', 'mankai-crm' ),
				__( 'mankai_portal_surface (1 day): remembers whether you are using the installed app or the browser.', 'mankai-crm' ),
				__( 'mankai_conv_portal_clear (5 minutes): set when you sign out, so the chat on your device is cleared.', 'mankai-crm' ),
				__( 'WordPress sign-in cookies (wordpress_logged_in_ and wordpress_test_cookie): set when you sign in to your account.', 'mankai-crm' ),
			)
		)
		. mankai_privacy_policy_p( __( 'Booking and questionnaire forms also keep a draft of your answers in your browser for up to 7 days so you do not lose them. This stays on your device.', 'mankai-crm' ) );
}

/**
 * Who the data is shared with.
 *
 * @return string
 */
function mankai_privacy_policy_sharing() {
	return mankai_privacy_policy_h( __( 'Who we share your data with', 'mankai-crm' ) )
		. mankai_privacy_policy_list(
			array(
				__( 'Stripe and PayPal take card and PayPal payments, if this website accepts them. When you pay, you give your payment details to them, not to us. We send them the amount, the currency, what the payment is for and a reference, and we receive the amount and a payment reference back. On a page that shows the PayPal button, your browser also loads a script from PayPal, so PayPal sees your IP address and browser details. Stripe and PayPal are not used until the studio enters its keys.', 'mankai-crm' ),
				__( 'The email service this website uses to send email receives each email we send you, with its recipient and content.', 'mankai-crm' ),
				__( 'OpenStreetMap (Nominatim), only if the studio has switched on address lookups: the address or place typed for the studio or for a session is sent to OpenStreetMap to find its coordinates. Nothing else is sent, and no name.', 'mankai-crm' ),
				__( 'sunrise-sunset.org, only if the studio has switched on sun times: a latitude, a longitude and a date are sent to work out sunrise, sunset and golden hour. No name or client detail is sent.', 'mankai-crm' ),
				__( 'Freemius, only if the website owner chose to allow it when the plugin was activated: it receives information about this website and its administrator account, not information about our clients.', 'mankai-crm' ),
				__( 'The address the studio has entered for a webhook step in an automatic workflow: when the workflow runs, it receives the record\'s ID, type and title, the client\'s ID and email address, the time and this website\'s address.', 'mankai-crm' ),
				__( 'Apps and AI assistants the studio connects to this website (Settings > Connected apps), only if it connects any: each one sees and changes only what the studio allowed it, acting as a staff member, and every change it makes is logged. Messages to you that an app writes wait for the studio to approve them, unless the studio chose otherwise. You can ask the studio to keep your records away from AI assistants altogether.', 'mankai-crm' ),
				__( 'The web address the studio or a connected app has set for an app\'s webhooks: when something happens, such as a session booked or a payment received, it receives the kind of event, the time and the IDs of the records involved. It never receives your messages or your contact details.', 'mankai-crm' ),
				__( 'Push notifications, only for the studio\'s own staff who allow them on a device: the notification is delivered through the push service of the staff member\'s browser maker. Client details are not sent to it.', 'mankai-crm' ),
			)
		);
}

/**
 * How long, and the person's rights.
 *
 * @return string
 */
function mankai_privacy_policy_rights() {
	return mankai_privacy_policy_h( __( 'How long we keep your data', 'mankai-crm' ) )
		. mankai_privacy_policy_p( __( 'We keep your client records for as long as we work together. We keep invoices, payments, quotes and signed agreements for the time the law requires us to keep business and tax records. Emails in the delivery log are deleted after 90 days. The activity history is kept until we delete it. A message to you that a connected app drafts waits for our approval for up to 14 days, and stays listed for 30 days after we decide on it.', 'mankai-crm' ) )
		. mankai_privacy_policy_h( __( 'Your rights', 'mankai-crm' ) )
		. mankai_privacy_policy_p( __( 'You can ask us for a copy of the personal data we hold about you, and you can ask us to delete it. We answer these requests through WordPress\'s privacy tools, which collect your data from every part of Mankai CRM.', 'mankai-crm' ) )
		. mankai_privacy_policy_p( __( 'When we delete your data, we remove your account details, messages, form answers, files you sent, photo picks and inquiries. We keep what the law requires us to keep: invoices, payments, quotes and sessions stay in our accounts with your name, email address, notes and shipping address removed, drives we logged for mileage stay without where they went, and signed agreements are kept as they were signed. Gift cards keep their balance.', 'mankai-crm' ) );
}

/**
 * The text for Settings > Privacy > Policy Guide.
 *
 * @return string
 */
function mankai_privacy_policy_text() {
	$tutorial = '<p class="privacy-policy-tutorial">' . esc_html__( 'Mankai CRM keeps your clients\' information in this website\'s database and in a private folder on your hosting. The text below describes what it stores and sets. Read it through, remove anything you do not use (for example gift cards or the chat), add the number of years you keep tax records, and check the services listed against the ones you have switched on. Then copy it into your privacy policy.', 'mankai-crm' ) . '</p>'
		. '<p class="privacy-policy-tutorial">' . esc_html__( 'To answer a client who asks for their data, use Tools > Export Personal Data. To delete it, use Tools > Erase Personal Data. Both collect the data from every part of Mankai CRM. Erasing keeps your invoices, payments and signed agreements, as the law requires, and removes the person from them.', 'mankai-crm' ) . '</p>';
	return '<div class="wp-suggested-text">'
		. $tutorial
		. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'mankai-crm' ) . '</strong> '
		. mankai_privacy_policy_collected()
		. mankai_privacy_policy_cookies()
		. mankai_privacy_policy_sharing()
		. mankai_privacy_policy_rights()
		. '</div>';
}
