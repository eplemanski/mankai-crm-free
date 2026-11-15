<?php
/**
 * Onboarding tasks: the built-in task definitions, one function per group, in the order
 * mankai_portal_onboarding_tasks() lists them. Sweep 5 split that function's one array into these; every
 * definition is unchanged.
 *
 * Each function gets the URL builder mankai_portal_onboarding_tasks() made and returns its group's tasks in
 * order. The task shape is documented on mankai_portal_onboarding_tasks().
 *
 * Loaded from onboarding.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Business tasks: the logo and business name, currency and tax, and the studio location.
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_business( $url ) {
	return array(
		array(
			'id'     => 'brand_identity',
			'group'  => 'business',
			'title'  => __( 'Add your logo and business name', 'mankai-crm' ),
			'why'    => __( 'They appear on every invoice, email, and client page you send.', 'mankai-crm' ),
			'time'   => 2,
			'url'    => $url( 'settings', array( 'cps_tab' => 'general' ) ),
			'detect' => static function () {
				$f     = mankai_portal_onboarding_foundation();
				$shell = isset( $f['shell'] ) && is_array( $f['shell'] ) ? $f['shell'] : array();
				$name  = trim( (string) ( $shell['brand_text'] ?? '' ) );
				$logo  = trim( (string) ( $shell['logo_url'] ?? '' ) ) . trim( (string) ( $shell['logo_url_light'] ?? '' ) );
				return '' !== $name && '' !== $logo;
			},
		),
		array(
			'id'     => 'currency_tax',
			'group'  => 'business',
			'title'  => __( 'Confirm currency and tax', 'mankai-crm' ),
			'why'    => __( 'Every quote, invoice, and payment uses these defaults.', 'mankai-crm' ),
			'time'   => 1,
			'url'    => $url( 'settings', array( 'cps_tab' => 'invoicing-tax' ) ),
			'detect' => static function () {
				return '1' === (string) get_option( defined( 'MANKAI_PORTAL_OPT_WIZARD_DONE' ) ? MANKAI_PORTAL_OPT_WIZARD_DONE : 'mankai_portal_wizard_completed', '' );
			},
		),
		array(
			'id'     => 'studio_location',
			'group'  => 'business',
			'title'  => __( 'Set your studio location', 'mankai-crm' ),
			'why'    => __( 'Unlocks golden hour and sunrise/sunset times on sessions and the calendar.', 'mankai-crm' ),
			'time'   => 1,
			'url'    => $url( 'settings', array( 'cps_tab' => 'cal-location' ) ),
			'module' => 'sessions',
			'detect' => static function () {
				return '' !== trim( (string) get_option( 'mankai_cal_home_lat', '' ) )
					&& '' !== trim( (string) get_option( 'mankai_cal_home_lng', '' ) );
			},
		),
	);
}

/**
 * Client tasks: the first client, and importing existing clients (optional).
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_clients( $url ) {
	return array(
		array(
			'id'     => 'first_client',
			'group'  => 'clients',
			'title'  => __( 'Add your first client', 'mankai-crm' ),
			'why'    => __( 'Clients are the foundation - every session, invoice, gallery, and payment belongs to one.', 'mankai-crm' ),
			'time'   => 1,
			'url'    => $url( 'users' ),
			'detect' => static function () {
				return mankai_portal_onboarding_has_clients( 1 );
			},
		),
		array(
			'id'       => 'import_clients',
			'group'    => 'clients',
			'title'    => __( 'Import your existing clients', 'mankai-crm' ),
			'why'      => __( 'Bring your history with you - a CSV import creates everyone at once.', 'mankai-crm' ),
			'time'     => 5,
			'url'      => $url( 'settings', array( 'cps_tab' => 'import' ) ),
			'optional' => true,
			'detect'   => static function () {
				return get_option( MANKAI_PORTAL_ONBOARDING_FLAG_IMPORT, false )
					|| mankai_portal_onboarding_has_clients( 5 );
			},
		),
	);
}

/**
 * Work tasks (the group is labelled Sessions while the Sessions module is on): the first session type,
 * session and client gallery, a questionnaire on a session type (optional), and an intake form.
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_work( $url ) {
	return array(
		array(
			'id'     => 'first_session_type',
			'group'  => 'work',
			'title'  => __( 'Create your first session type', 'mankai-crm' ),
			'why'    => __( 'Session types define pricing, duration, and deposits - booking and galleries build on them.', 'mankai-crm' ),
			'time'   => 5,
			'url'    => $url( 'session-types' ),
			'module' => 'sessions',
			'detect' => static function () {
				$f     = mankai_portal_onboarding_foundation();
				$types = isset( $f['session_types'] ) && is_array( $f['session_types'] ) ? $f['session_types'] : array();
				return count( array_filter( $types ) ) > 0;
			},
		),
		array(
			'id'     => 'first_session',
			'group'  => 'work',
			'title'  => __( 'Book your first session', 'mankai-crm' ),
			'why'    => __( 'A session ties together the client, schedule, payments, and gallery in one place.', 'mankai-crm' ),
			'time'   => 2,
			'url'    => $url( 'sessions' ),
			'module' => 'sessions',
			'detect' => static function () {
				return mankai_portal_onboarding_has_posts( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' );
			},
		),
		array(
			'id'      => 'first_gallery',
			'group'   => 'work',
			'title'   => __( 'Create your first client gallery', 'mankai-crm' ),
			'why'     => __( 'Galleries handle proofing, selections, and final delivery for a session.', 'mankai-crm' ),
			'time'    => 3,
			'url'     => $url( 'galleries' ),
			'module'  => 'galleries',
			'feature' => 'galleries',
			'detect'  => static function () {
				return mankai_portal_onboarding_has_posts( defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery' );
			},
		),
		array(
			'id'       => 'questionnaire_form',
			'group'    => 'work',
			'title'    => __( 'Attach a questionnaire to a session type', 'mankai-crm' ),
			'why'      => __( 'Collects shoot details from the client automatically when they book.', 'mankai-crm' ),
			'time'     => 5,
			'url'      => $url( 'forms' ),
			'module'   => 'sessions',
			'optional' => true,
			'detect'   => 'mankai_portal_onboarding_has_session_type_form',
		),

		array(
			'id'     => 'first_intake_form',
			'group'  => 'work',
			'title'  => __( 'Publish an intake form', 'mankai-crm' ),
			'why'    => __( 'Turns inquiries into structured leads instead of scattered emails.', 'mankai-crm' ),
			'time'   => 5,
			'url'    => $url( 'forms' ),
			'module' => '',
			'detect' => static function () {
				return mankai_portal_onboarding_has_posts( defined( 'MANKAI_PORTAL_INTAKE_FORM_CPT' ) ? MANKAI_PORTAL_INTAKE_FORM_CPT : 'mankai_crm_form' );
			},
		),
	);
}

/**
 * Scheduling task: the first appointment on the calendar.
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_scheduling( $url ) {
	return array(
		array(
			'id'     => 'first_appointment',
			'group'  => 'scheduling',
			'title'  => __( 'Schedule your first appointment', 'mankai-crm' ),
			'why'    => __( 'Consultations and calls live on the calendar next to your booked work.', 'mankai-crm' ),
			'time'   => 2,
			'url'    => $url( 'calendar' ),
			'detect' => static function () {
				return mankai_portal_onboarding_has_post_with_meta(
					defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead',
					array(
						array(
							'key'     => 'mankai_appointment_date',
							'value'   => '',
							'compare' => '!=',
						),
					)
				);
			},
		),
	);
}

/**
 * Money tasks: connecting Stripe or PayPal (optional), and recording the first payment.
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_money( $url ) {
	return array(
		array(
			'id'       => 'payment_provider',
			'group'    => 'money',
			'title'    => __( 'Connect Stripe or PayPal', 'mankai-crm' ),
			'why'      => __( 'Lets clients pay invoices and deposits online instead of by hand.', 'mankai-crm' ),
			'time'     => 5,
			'url'      => $url( 'settings', array( 'cps_tab' => 'payments' ) ),
			'optional' => true,
			'detect'   => static function () {
				$st = '' !== trim( (string) get_option( 'mankai_portal_stripe_publishable_key', '' ) )
					&& '' !== trim( (string) mankai_portal_gateway_secret_get( 'mankai_portal_stripe_secret_key' ) );
				$pp = '' !== trim( (string) get_option( 'mankai_portal_paypal_client_id', '' ) );
				return $st || $pp;
			},
		),
		array(
			'id'     => 'first_payment',
			'group'  => 'money',
			'title'  => __( 'Record your first payment', 'mankai-crm' ),
			'why'    => __( 'Paid-to-date and remaining balances across the CRM come from payment records.', 'mankai-crm' ),
			'time'   => 1,
			'url'    => $url( 'payment-records' ),
			'detect' => static function () {
				return mankai_portal_onboarding_has_posts( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment' );
			},
		),
	);
}

/**
 * Website tasks: the plugin's own catalogs (the first session group, portfolio gallery, testimonial and
 * blog post), the booking page, and the website design, which stays gated on the companion theme (its
 * Engine).
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_website( $url ) {
	return array(
		array(
			'id'          => 'first_website_offering',
			'group'       => 'website',
			'title'       => __( 'Add your first session group', 'mankai-crm' ),
			'why'         => __( 'Session groups are the public session packages clients see on your website.', 'mankai-crm' ),
			'time'        => 5,
			'url'         => $url( 'website-session-offerings', array( 'mk_new' => '1' ) ),
			'module'      => 'sessions',
			/* D14: hidden in any-theme mode unless legacy offerings still exist. */
			'legacy_type' => 'mankai_session',
			'detect'      => static function () {
				return mankai_portal_onboarding_has_posts( 'mankai_session', true );
			},
		),
		array(
			'id'          => 'first_website_gallery',
			'group'       => 'website',
			'title'       => __( 'Add your first portfolio gallery', 'mankai-crm' ),
			'why'         => __( 'Portfolio galleries show finished work on the public site - separate from client proofing galleries.', 'mankai-crm' ),
			'time'        => 5,
			'url'         => $url( 'website-public-galleries', array( 'mk_new' => '1' ) ),
			/* D14: hidden in any-theme mode unless legacy galleries still exist. */
			'legacy_type' => 'mankai_portfolio',
			'detect'      => static function () {
				return mankai_portal_onboarding_has_posts( 'mankai_portfolio', true );
			},
		),
		array(
			'id'     => 'first_website_testimonial',
			'group'  => 'website',
			'title'  => __( 'Add your first testimonial', 'mankai-crm' ),
			'why'    => __( 'Reviews on your site help new clients trust you before they inquire.', 'mankai-crm' ),
			'time'   => 2,
			'url'    => $url( 'website-testimonials', array( 'mk_panel' => 'new' ) ),
			'detect' => static function () {
				return mankai_portal_onboarding_has_posts( 'mankai_testimonial', true );
			},
		),
		array(
			'id'     => 'first_website_post',
			'group'  => 'website',
			'title'  => __( 'Write your first blog post', 'mankai-crm' ),
			'why'    => __( 'A post gives clients something to read and search engines something to find.', 'mankai-crm' ),
			'time'   => 10,
			'url'    => $url( 'website-blog', array( 'mk_new' => '1' ) ),
			'detect' => static function () {
				return mankai_portal_onboarding_has_posts( 'post', true );
			},
		),
		array(
			'id'     => 'booking_page',
			'group'  => 'website',
			'title'  => __( 'Set up your booking page', 'mankai-crm' ),
			'why'    => __( 'Add at least one bookable session type - the booking page has nothing to offer without one.', 'mankai-crm' ),
			'time'   => 3,
			'url'    => $url( 'settings', array( 'cps_tab' => 'routing' ) ),
			'detect' => static function () {
				if ( ! function_exists( 'mankai_portal_get_session_types_list' ) ) {
					return false;
				}
				foreach ( mankai_portal_get_session_types_list() as $st ) {
					if ( ! is_array( $st ) || '' === sanitize_key( (string) ( $st['key'] ?? '' ) ) ) {
						continue;
					}
					if ( ! empty( $st['archived'] ) ) {
						continue;
					}
					if ( ! isset( $st['active'] ) || ! empty( $st['active'] ) ) {
						return true;
					}
				}
				return false;
			},
		),
		array(
			'id'       => 'website_design',
			'group'    => 'website',
			'title'    => __( 'Customize your website design', 'mankai-crm' ),
			'why'      => __( 'Your site is the first thing clients see - make it match your brand.', 'mankai-crm' ),
			'time'     => 10,
			'url'      => $url( 'website' ),
			'theme'    => true,
			'optional' => true,
			'detect'   => static function () {
				$opts = get_option( 'mankai_engine_options', array() );
				return is_array( $opts ) && ! empty( $opts );
			},
		),
	);
}

/**
 * Communication tasks: connecting outbound email, and sending the first email from the CRM.
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_communication( $url ) {
	return array(
		array(
			'id'     => 'connect_email',
			'group'  => 'communication',
			'title'  => __( 'Connect your outbound email', 'mankai-crm' ),
			'why'    => __( 'FluentSMTP sends your quotes, invoices and replies through a proper email service, so they reach inboxes instead of spam.', 'mankai-crm' ),
			'time'   => 5,
			'url'    => $url( 'settings', array( 'cps_tab' => 'comm-smtp' ) ),
			'detect' => static function () {
				return function_exists( 'mankai_mail_delivery_status' ) && 'host' !== mankai_mail_delivery_status()['mode'];
			},
		),
		array(
			'id'     => 'first_email',
			'group'  => 'communication',
			'title'  => __( 'Send your first email from the CRM', 'mankai-crm' ),
			'why'    => __( 'Sent mail is logged, so you can see that outbound delivery is working.', 'mankai-crm' ),
			'time'   => 2,
			'url'    => $url( 'users' ),
			'detect' => static function () {
				if ( ! function_exists( 'mankai_mail_log_ready' ) || ! mankai_mail_log_ready() ) {
					return false;
				}
				if ( ! function_exists( 'mankai_mail_log_table' ) ) {
					return false;
				}
				global $wpdb;
				$table = mankai_mail_log_table();
				$found = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						'sent'
					)
				);
				return ! empty( $found );
			},
		),
	);
}

/**
 * Automation tasks: the first workflow, and reviewing the automatic emails (optional).
 *
 * @param callable $url Builds a task's one-click URL from a route and query args (see mankai_portal_onboarding_tasks()).
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_tasks_automation( $url ) {
	return array(
		array(
			'id'     => 'first_workflow',
			'group'  => 'automation',
			'title'  => __( 'Create your first workflow', 'mankai-crm' ),
			'why'    => __( 'Automate the busywork - reminders, follow-ups, and status changes run themselves.', 'mankai-crm' ),
			'time'   => 5,
			'url'    => $url( 'workflows' ),
			'detect' => static function () {
				if ( function_exists( 'mankai_portal_wf_get_all' ) ) {
					return count( (array) mankai_portal_wf_get_all() ) > 0;
				}
				return mankai_portal_onboarding_has_posts( defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow', true );
			},
		),
		array(
			'id'       => 'email_templates',
			'group'    => 'automation',
			'title'    => __( 'Review your automatic emails', 'mankai-crm' ),
			'why'      => __( 'Booking confirmations and payment receipts go out in your voice, not a robot’s.', 'mankai-crm' ),
			'time'     => 5,
			'url'      => $url( 'email-customizer' ),
			'optional' => true,
			'detect'   => static function () {
				return false !== get_option( defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config', false );
			},
		),
	);
}
