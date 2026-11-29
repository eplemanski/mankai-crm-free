<?php
/**
 * Default settings: the three session types a new install ships with.
 *
 * Sweep 5 moved these rows out of mankai_portal_get_default_session_types() (core/defaults.php), one function per
 * row. The rows and their order are unchanged.
 *
 * Loaded from defaults.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the shipped portrait session type.
 *
 * @return array<string, mixed> The session type row.
 */
function mankai_portal_get_default_session_type_portrait() {
	return array(
		'key'                    => 'portrait',
		'label'                  => __( 'Portrait Session', 'mankai-crm' ),
		'tagline'                => __( 'Timeless, natural portraits for individuals and families.', 'mankai-crm' ),
		'category'               => 'portraits',
		'portfolio_url'          => '',
		'description'            => __( 'A relaxed, guided portrait session focused on capturing authentic moments. Ideal for individuals, couples, or families who want beautiful images for personal use, gifts, or wall art.', 'mankai-crm' ),
		'default_duration'       => 60,
		'base_price'             => '250.00',
		'deposit_at_booking'     => '50.00',
		'retainer_required'      => 1,
		'retainer_amount'        => '50.00',
		'deliverables_included'  => __( '20 fully edited high-resolution digital images delivered via private online gallery.', 'mankai-crm' ),
		'add_ons'                => __( 'Additional images available at $15/image. Rush delivery (48hr) available for $75.', 'mankai-crm' ),
		'turnaround_days'        => 14,
		'location_type'          => 'outdoor',
		'location_notes'         => __( 'Session held at a location of your choice (park, home, urban backdrop). Travel up to 30 miles included.', 'mankai-crm' ),
		'what_to_expect'         => __( 'We\'ll spend an hour together in a relaxed setting. I\'ll guide you through poses so you never feel awkward. Bring outfit changes if desired.', 'mankai-crm' ),
		'preparation_notes'      => __( 'Choose solid or complementary colors. Avoid busy patterns. Arrive 10 minutes early. Bring water and comfortable shoes.', 'mankai-crm' ),
		'contract_required'      => 1,
		'questionnaire_required' => 1,
		'max_gallery_images'     => 20,
		'gallery_access_days'    => 30,
		'print_ordering_enabled' => 1,
		'booking_notice_days'    => 3,
		'cancellation_policy'    => __( 'Retainer is non-refundable. Rescheduling allowed with 48-hour notice.', 'mankai-crm' ),
		'available_days'         => array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' ),
		'available_start_time'   => '09:00',
		'available_end_time'     => '17:00',
		'slot_duration'          => 0,
		'buffer_before'          => 0,
		'buffer_after'           => 0,
		'max_bookings_per_day'   => 3,
		'active'                 => 1,
		'archived'               => 0,
		'archived_at'            => 0,
		'offering_window'        => 'year_round',
		'offering_dates'         => array(),
		'offering_day_times'     => array(),
	);
}

/**
 * Returns the shipped wedding session type.
 *
 * @return array<string, mixed> The session type row.
 */
function mankai_portal_get_default_session_type_wedding() {
	return array(
		'key'                    => 'wedding',
		'label'                  => __( 'Wedding Photography', 'mankai-crm' ),
		'tagline'                => __( 'Full-day coverage of your most important day.', 'mankai-crm' ),
		'category'               => 'weddings',
		'portfolio_url'          => '',
		'description'            => __( 'Comprehensive wedding day coverage from getting ready through the first dance. Documentary-style storytelling blended with elegant portraiture. Every detail, every emotion, beautifully preserved.', 'mankai-crm' ),
		'default_duration'       => 480,
		'base_price'             => '2500.00',
		'deposit_at_booking'     => '500.00',
		'retainer_required'      => 1,
		'retainer_amount'        => '500.00',
		'deliverables_included'  => __( '400+ fully edited high-resolution images, private online gallery, print release, and a highlight slideshow.', 'mankai-crm' ),
		'add_ons'                => __( 'Second shooter (+$400), engagement session (+$300), rehearsal dinner coverage (+$500), premium album design (+$800).', 'mankai-crm' ),
		'turnaround_days'        => 42,
		'location_type'          => 'both',
		'location_notes'         => __( 'Coverage at ceremony and reception venues. Travel within 60 miles included. Destination weddings available - contact for pricing.', 'mankai-crm' ),
		'what_to_expect'         => __( 'I work quietly and unobtrusively throughout your day. We\'ll schedule 30-45 minutes for portraits of the couple. A detailed timeline review call happens 2 weeks before the wedding.', 'mankai-crm' ),
		'preparation_notes'      => __( 'Share your venue details, vendor contacts, and must-have shot list via the questionnaire. Book your engagement session 3+ months before the wedding.', 'mankai-crm' ),
		'contract_required'      => 1,
		'questionnaire_required' => 1,
		'max_gallery_images'     => 0,
		'gallery_access_days'    => 365,
		'print_ordering_enabled' => 1,
		'booking_notice_days'    => 30,
		'cancellation_policy'    => __( 'Retainer is non-refundable and secures your date. Remaining balance due 14 days before wedding.', 'mankai-crm' ),
		'available_days'         => array( 'friday', 'saturday', 'sunday' ),
		'available_start_time'   => '08:00',
		'available_end_time'     => '20:00',
		'slot_duration'          => 0,
		'buffer_before'          => 0,
		'buffer_after'           => 0,
		'max_bookings_per_day'   => 1,
		'active'                 => 1,
		'archived'               => 0,
		'archived_at'            => 0,
		'offering_window'        => 'seasonal',
		'offering_dates'         => array(),
		'offering_day_times'     => array(),
	);
}

/**
 * Returns the shipped headshot session type.
 *
 * @return array<string, mixed> The session type row.
 */
function mankai_portal_get_default_session_type_headshot() {
	return array(
		'key'                    => 'headshot',
		'label'                  => __( 'Professional Headshots', 'mankai-crm' ),
		'tagline'                => __( 'Polished, confident images for your professional brand.', 'mankai-crm' ),
		'category'               => 'headshots',
		'portfolio_url'          => '',
		'description'            => __( 'Quick, efficient headshot session designed for professionals, actors, speakers, and executives. Clean, timeless backgrounds with a focus on expression and confidence.', 'mankai-crm' ),
		'default_duration'       => 30,
		'base_price'             => '150.00',
		'retainer_required'      => 0,
		'retainer_amount'        => '0.00',
		'deliverables_included'  => __( '5 fully retouched high-resolution headshots delivered via download link within 5 business days.', 'mankai-crm' ),
		'add_ons'                => __( 'Additional retouched images at $25/image. LinkedIn banner photo (+$50). Wardrobe change (+$40, adds 20 minutes).', 'mankai-crm' ),
		'turnaround_days'        => 5,
		'location_type'          => 'studio',
		'location_notes'         => __( 'Held at my studio with multiple backdrop color options. On-location headshots available at an additional travel fee.', 'mankai-crm' ),
		'what_to_expect'         => __( 'A fast-paced, efficient session. We\'ll shoot multiple expressions and angles in a short time. Most clients are done and out the door in under 30 minutes.', 'mankai-crm' ),
		'preparation_notes'      => __( 'Come with hair and makeup done (or allow extra time). Bring 1-2 tops in solid, professional colors. Avoid white or very light colors against light backdrops.', 'mankai-crm' ),
		'contract_required'      => 0,
		'questionnaire_required' => 0,
		'max_gallery_images'     => 5,
		'gallery_access_days'    => 14,
		'print_ordering_enabled' => 0,
		'booking_notice_days'    => 1,
		'cancellation_policy'    => __( '24-hour cancellation notice required. No-shows forfeit session fee.', 'mankai-crm' ),
		'available_days'         => array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' ),
		'available_start_time'   => '09:00',
		'available_end_time'     => '18:00',
		'slot_duration'          => 0,
		'buffer_before'          => 0,
		'buffer_after'           => 0,
		'max_bookings_per_day'   => 5,
		'active'                 => 1,
		'archived'               => 0,
		'archived_at'            => 0,
		'offering_window'        => 'limited_time',
		'offering_dates'         => array(),
		'offering_day_times'     => array(),
	);
}
