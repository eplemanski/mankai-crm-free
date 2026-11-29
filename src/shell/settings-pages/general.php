<?php
/**
 * Settings > General: the studio's name, email and time zone, its legal
 * details, its logos, which features are on, and whether Mankai changes
 * WordPress's own screens.
 *
 * The name and email are the ones clients see everywhere: the portal, the
 * booking page, invoices, quotes, contracts and emails. They, the time zone
 * and the Galleries and Print shop switches are also what the setup wizard
 * asks for, so this is where they change after setup. The legal details are
 * what invoices, quotes and the money reports print under the studio's name.
 *
 * The page is built as nodes (settings-nodes.php): the PHP page prints them, and the browser-drawn page draws
 * the same list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_general() {
	mankai_settings_print( mankai_admin_portal_settings_general_nodes() );
}

/**
 * General page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_general_nodes() {
	$pf    = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell = is_array( $pf['shell'] ?? null ) ? $pf['shell'] : array();

	return array(
		mankai_settings_n_card(
			'cps-sec-business',
			__( 'Your studio', 'mankai-crm' ),
			array(
				'desc' => __( 'How clients see you on your portal, booking page, invoices, quotes and emails.', 'mankai-crm' ),
				'icon' => 'studio',
				'tone' => 'blue',
			),
			mankai_admin_portal_settings_studio_nodes( $shell )
		),
		mankai_admin_portal_settings_language_node(),
		mankai_admin_portal_settings_legal_details_node( $pf ),
		mankai_admin_portal_settings_logos_node( $shell ),
		mankai_admin_portal_settings_features_node(),
		mankai_admin_portal_settings_wp_changes_node(),
	);
}

/**
 * Legal details: the legal business name, address, phone and tax ID that
 * invoices, quotes and the money reports print (business-details.php).
 *
 * The name and tax ID are stored in `invoicing.business`. The address and
 * phone are the website's contact details (`mankai_canvas_identity`), so the
 * save (mankai_admin_portal_sync_general_tab_to_studio_identity()) writes them
 * there and the website shows the same ones.
 *
 * @param array<string,mixed> $pf Foundation settings.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_legal_details_node( array $pf ) {
	$business = is_array( $pf['invoicing']['business'] ?? null ) ? $pf['invoicing']['business'] : array();
	$identity = function_exists( 'mankai_website_get_identity' ) ? (array) mankai_website_get_identity() : array();
	$studio   = sanitize_text_field( (string) ( $pf['shell']['brand_text'] ?? '' ) );
	$website  = __( 'Your website shows it too.', 'mankai-crm' );

	$rows = array(
		array( 'name', __( 'Legal business name', 'mankai-crm' ), __( 'The name you’re registered under, if it isn’t your studio name.', 'mankai-crm' ), (string) ( $business['legal_name'] ?? '' ), '' !== $studio ? $studio : __( 'Golden Light Photography', 'mankai-crm' ), 'organization' ),
		array( 'address', __( 'Address', 'mankai-crm' ), $website, (string) ( $identity['address'] ?? '' ), __( '123 Main St, Austin, TX 78701', 'mankai-crm' ), 'street-address' ),
		array( 'phone', __( 'Phone', 'mankai-crm' ), $website, (string) ( $identity['phone'] ?? '' ), __( '(555) 123-4567', 'mankai-crm' ), 'tel' ),
		array( 'tax_id_label', __( 'Tax ID name', 'mankai-crm' ), __( 'What it’s called where you are, like EIN, VAT or ABN.', 'mankai-crm' ), (string) ( $business['tax_id_label'] ?? '' ), __( 'EIN', 'mankai-crm' ), 'off' ),
		array( 'tax_id', __( 'Tax ID', 'mankai-crm' ), '', (string) ( $business['tax_id'] ?? '' ), __( '12-3456789', 'mankai-crm' ), 'off' ),
	);
	return mankai_settings_n_card(
		'cps-sec-legal',
		__( 'Legal details', 'mankai-crm' ),
		array(
			'desc' => __( 'Printed on your invoices, quotes and money reports. Leave a box empty to leave it off.', 'mankai-crm' ),
			'icon' => 'invoice',
			'tone' => 'teal',
		),
		array_map( 'mankai_admin_portal_settings_legal_row_node', $rows )
	);
}

/**
 * One Legal details row: the words, then its box (the address box takes two lines).
 *
 * @param array{0:string,1:string,2:string,3:string,4:string,5:string} $row Field, label, hint, value, placeholder, autocomplete.
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_legal_row_node( array $row ) {
	list( $field, $label, $hint, $value, $placeholder, $autocomplete ) = $row;
	$id = 'cps-legal-' . str_replace( '_', '-', $field );

	return mankai_settings_n_row(
		array(
			'label' => $label,
			'hint'  => $hint,
			'for'   => $id,
			'stack' => true,
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'address' === $field ? 'textarea' : ( 'phone' === $field ? 'tel' : 'text' ),
					'id'          => $id,
					'name'        => 'cps[legal][' . $field . ']',
					'value'       => $value,
					'placeholder' => $placeholder,
					'rows'        => 2,
					'size'        => in_array( $field, array( 'phone', 'tax_id_label', 'tax_id' ), true ) ? 'medium' : 'full',
					'attrs'       => array(
						'autocomplete'     => $autocomplete,
						'aria-describedby' => '' !== $hint ? $id . '-hint' : null,
					),
				)
			),
		)
	);
}

/**
 * Studio name, email (with Send a test) and time zone.
 *
 * @param array<string,mixed> $shell Foundation `shell` settings.
 * @return array<int,array<string,mixed>> Rows.
 */
function mankai_admin_portal_settings_studio_nodes( array $shell ) {
	$config = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$global = is_array( $config['global'] ?? null ) ? $config['global'] : array();

	// The shell value wins; the public-site identity row and the email
	// settings only fill a blank, so a name set elsewhere is never lost.
	$name = sanitize_text_field( (string) ( $shell['brand_text'] ?? '' ) );
	if ( '' === $name && function_exists( 'mankai_website_get_identity' ) ) {
		$identity = mankai_website_get_identity();
		$name     = sanitize_text_field( (string) ( $identity['studio_name'] ?? '' ) );
	}
	if ( '' === $name ) {
		$name = sanitize_text_field( (string) ( $global['email_business_name'] ?? '' ) );
	}
	$email = sanitize_email( (string) ( $global['admin_test_email'] ?? '' ) );
	if ( '' === $email ) {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	}
	$timezone = (string) get_option( 'timezone_string', '' );

	return array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Studio name', 'mankai-crm' ),
				'for'   => 'cps-brand-text',
				'stack' => true,
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => 'cps-brand-text',
						'name'        => 'cps[brand_text]',
						'value'       => $name,
						'placeholder' => __( 'Golden Light Photography', 'mankai-crm' ),
						'attrs'       => array( 'autocomplete' => 'organization' ),
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Studio email', 'mankai-crm' ),
				'hint'  => __( 'Printed on invoices, quotes and contracts, and the help address on your login page. Emails are sent the way Settings > Email delivery shows. Studio notices (new bookings, payments, workflow alerts) go here.', 'mankai-crm' ),
				'for'   => 'cps-studio-email',
				'stack' => true,
			),
			array(
				mankai_settings_n_input(
					array(
						'type'        => 'email',
						'id'          => 'cps-studio-email',
						'name'        => 'cps[studio_email]',
						'value'       => $email,
						'placeholder' => __( 'hello@yourstudio.com', 'mankai-crm' ),
						'attrs'       => array(
							'autocomplete'     => 'email',
							'aria-describedby' => 'cps-studio-email-hint',
						),
						'button'      => array(
							'label' => __( 'Send a test', 'mankai-crm' ),
							'attrs' => array( 'data-cps-test-email' => 'cps-studio-email' ),
						),
					)
				),
				mankai_settings_n_el(
					'p',
					array(
						'class'  => 'cps-field-status',
						'id'     => 'cps-studio-email-status',
						'role'   => 'status',
						'hidden' => true,
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Time zone', 'mankai-crm' ),
				'hint'  => '' === $timezone
					? __( 'Pick the city you work in. A fixed UTC offset ignores daylight saving, so booking times and reminders drift for half the year.', 'mankai-crm' )
					: __( 'Booking times, reminders and due dates use it.', 'mankai-crm' ),
				'for'   => 'cps-timezone',
			),
			array( mankai_admin_portal_settings_timezone_node( $timezone ) )
		),
	);
}

/**
 * The time zone dropdown: WordPress's city list, in the kit's field box.
 *
 * @param string $timezone Stored city ('' when WordPress holds a UTC offset).
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_timezone_node( $timezone ) {
	$options = array();
	if ( '' === $timezone ) {
		$options[] = mankai_settings_n_el(
			'option',
			array(
				'value'    => '',
				'selected' => true,
			),
			array( __( 'Choose your city', 'mankai-crm' ) )
		);
	}
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-ctl cps-ctl--select cps-ctl--medium' ),
		array(
			mankai_settings_n_el(
				'select',
				array(
					'class'            => 'cps-ctl__input',
					'id'               => 'cps-timezone',
					'name'             => 'cps[timezone]',
					'aria-describedby' => 'cps-timezone-hint',
				),
				array_merge( $options, mankai_admin_portal_settings_timezone_choices( $timezone ) )
			),
			mankai_settings_n_el(
				'svg',
				array(
					'class'           => 'cps-ctl__chevron',
					'viewBox'         => '0 0 24 24',
					'width'           => '16',
					'height'          => '16',
					'fill'            => 'none',
					'stroke'          => 'currentColor',
					'stroke-width'    => '2',
					'stroke-linecap'  => 'round',
					'stroke-linejoin' => 'round',
					'aria-hidden'     => 'true',
					'focusable'       => 'false',
				),
				array( mankai_settings_n_el( 'path', array( 'd' => 'M6 9l6 6 6-6' ) ) )
			),
		)
	);
}

/**
 * WordPress's own city list (wp_timezone_choice(), a core function whose list is only printed as markup) as
 * option and group nodes: the value, the selected mark and the words of each, as WordPress prints them.
 *
 * @param string $timezone Stored city.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_timezone_choices( $timezone ) {
	$out    = array();
	$group  = null;
	$option = null;
	$tags   = new WP_HTML_Tag_Processor( wp_timezone_choice( $timezone, get_user_locale() ) );
	while ( $tags->next_token() ) {
		$type = $tags->get_token_type();
		$tag  = '#tag' === $type ? (string) $tags->get_tag() : '';
		if ( '#text' === $type && null !== $option ) {
			$option['kids'][] = $tags->get_modifiable_text();
		} elseif ( 'OPTGROUP' === $tag ) {
			if ( $tags->is_tag_closer() && null !== $group ) {
				$out[] = $group;
				$group = null;
			} elseif ( ! $tags->is_tag_closer() ) {
				$group = mankai_settings_n_el( 'optgroup', array( 'label' => (string) $tags->get_attribute( 'label' ) ) );
			}
		} elseif ( 'OPTION' === $tag && ! $tags->is_tag_closer() ) {
			$selected = $tags->get_attribute( 'selected' );
			$option   = mankai_settings_n_el(
				'option',
				array(
					'value'    => (string) $tags->get_attribute( 'value' ),
					'selected' => null === $selected ? null : $selected,
				)
			);
		} elseif ( 'OPTION' === $tag && null !== $option ) {
			if ( null !== $group ) {
				$group['kids'][] = $option;
			} else {
				$out[] = $option;
			}
			$option = null;
		}
	}
	return $out;
}

/**
 * Logos: each shown on the background it is used on, with Upload / Replace / Remove.
 *
 * @param array<string,mixed> $shell Foundation `shell` settings.
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_logos_node( array $shell ) {
	$main = esc_url_raw( (string) ( $shell['logo_url'] ?? '' ) );
	$dark = esc_url_raw( (string) ( $shell['logo_url_light'] ?? '' ) );

	return mankai_settings_n_card(
		'cps-sec-logos',
		__( 'Logo', 'mankai-crm' ),
		array(
			'desc' => __( 'Each box shows your logo on the background it’s used on. A PNG or SVG with a transparent background works best.', 'mankai-crm' ),
			'icon' => 'image',
			'tone' => 'violet',
		),
		array(
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-logos' ),
				array(
					mankai_admin_portal_settings_logo_slot_node(
						array(
							'id'    => 'cps-logo-url',
							'name'  => 'cps[logo_url]',
							'url'   => $main,
							'title' => __( 'Main logo', 'mankai-crm' ),
							'hint'  => __( 'On white: invoices, quotes, emails and galleries.', 'mankai-crm' ),
						)
					),
					mankai_admin_portal_settings_logo_slot_node(
						array(
							'id'       => 'cps-logo-url-light',
							'name'     => 'cps[logo_url_light]',
							'url'      => $dark,
							'title'    => __( 'Logo for dark backgrounds', 'mankai-crm' ),
							'hint'     => __( 'On dark areas, like your portal’s header. Leave it empty if your main logo reads on both.', 'mankai-crm' ),
							'dark'     => true,
							'fallback' => $main,
						)
					),
				)
			),
		)
	);
}

/**
 * One logo box: the preview on its background, what it is for, and its buttons.
 *
 * @param array<string,mixed> $slot id, name, url, title, hint, dark, fallback (addresses already through esc_url_raw()).
 * @return array<string,mixed>
 */
function mankai_admin_portal_settings_logo_slot_node( array $slot ) {
	$url      = (string) $slot['url'];
	$fallback = (string) ( $slot['fallback'] ?? '' );
	$shown    = '' !== $url ? $url : $fallback;
	$class    = 'cps-logo' . ( ! empty( $slot['dark'] ) ? ' cps-logo--dark' : '' ) . ( '' === $url ? ' is-empty' : '' );

	$stage = array(
		mankai_settings_n_el(
			'img',
			array(
				'class'  => 'cps-logo__img',
				'alt'    => '',
				'src'    => '' !== $shown ? $shown : null,
				'hidden' => '' === $shown,
			)
		),
		mankai_settings_n_el(
            'span',
            array(
				'class'  => 'cps-logo__empty',
				'hidden' => '' !== $shown,
            ),
            array( __( 'No logo yet', 'mankai-crm' ) )
        ),
	);
	if ( '' !== $fallback ) {
		$stage[] = mankai_settings_n_el(
            'span',
            array(
				'class'  => 'cps-logo__badge',
				'hidden' => '' !== $url,
            ),
            array( __( 'Using your main logo', 'mankai-crm' ) )
        );
	}
	$actions = array(
		mankai_settings_n_el(
			'button',
			array(
				'type'               => 'button',
				'class'              => 'crm-btn crm-btn--secondary crm-btn--sm cps-logo__pick',
				'data-cps-logo-pick' => true,
				'data-label-add'     => _x( 'Upload', 'button: upload a file', 'mankai-crm' ),
				'data-label-replace' => __( 'Replace', 'mankai-crm' ),
			),
			array( '' !== $url ? __( 'Replace', 'mankai-crm' ) : _x( 'Upload', 'button: upload a file', 'mankai-crm' ) )
		),
		mankai_settings_n_el(
			'button',
			array(
				'type'                => 'button',
				'class'               => 'cps-logo__remove',
				'data-cps-logo-clear' => true,
				'hidden'              => '' === $url,
			),
			array( __( 'Remove', 'mankai-crm' ) )
		),
	);
	return mankai_settings_n_el(
		'div',
		array(
			'class'         => $class,
			'data-cps-logo' => true,
			'data-fallback' => $fallback,
		),
		array(
			mankai_settings_n_el( 'div', array( 'class' => 'cps-logo__stage' ), $stage ),
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-logo__body' ),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cps-logo__title' ), array( (string) $slot['title'] ) ),
					mankai_settings_n_el( 'span', array( 'class' => 'cps-logo__hint' ), array( (string) $slot['hint'] ) ),
					mankai_settings_n_el( 'span', array( 'class' => 'cps-logo__actions' ), $actions ),
				)
			),
			mankai_settings_n_el(
				'input',
				array(
					'type'                => 'hidden',
					'id'                  => (string) $slot['id'],
					'name'                => (string) $slot['name'],
					'value'               => $url,
					'data-cps-logo-input' => true,
				)
			),
		)
	);
}

/**
 * Features: the optional parts of the CRM, on or off.
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_features_node() {
	$on = static function ( $module ) {
		return function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( $module );
	};

	return mankai_settings_n_card(
		'cps-sec-features',
		__( 'Features', 'mankai-crm' ),
		array(
			'desc' => __( 'Sessions, clients, invoices and your calendar are always on. Turn off what you don’t use and it leaves your menus.', 'mankai-crm' ),
			'icon' => 'grid',
			'tone' => 'green',
		),
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'cps[modules][present]',
					'value' => '1',
				)
			),
			mankai_settings_n_switch_row(
				'cps[modules][galleries]',
				$on( 'galleries' ),
				__( 'Client galleries', 'mankai-crm' ),
				__( 'Deliver photos in private galleries where clients view, pick favorites and download.', 'mankai-crm' ),
				array( 'id' => 'cps-module-galleries' )
			),
			mankai_settings_n_switch_row(
				'cps[modules][print]',
				$on( 'print' ),
				__( 'Print shop', 'mankai-crm' ),
				__( 'Let clients order prints of their photos from their galleries.', 'mankai-crm' ),
				array( 'id' => 'cps-module-print' )
			),
		)
	);
}

/**
 * WordPress admin: the one switch for Mankai's changes to WordPress's own screens
 * (src/features/wp-changes/switch.php). Off on a new site, on for a site that
 * already had the plugin.
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_wp_changes_node() {
	return mankai_settings_n_card(
		'cps-sec-wp-changes',
		__( 'WordPress admin', 'mankai-crm' ),
		array(
			'desc' => __( 'How much Mankai changes the WordPress screens around the CRM.', 'mankai-crm' ),
			'icon' => 'globe',
			'tone' => 'slate',
		),
		array(
			mankai_settings_n_switch_row(
				'cps[wp_changes]',
				mankai_portal_wp_changes_enabled(),
				__( 'Use Mankai in place of the WordPress screens', 'mankai-crm' ),
				__( 'On: signing in and the WordPress Dashboard open the CRM, the Posts menu is hidden and the Posts screens open Website > Blog, the Mankai logo shows in the WordPress menu and toolbar, long dashes in posts, pages and titles become hyphens, and only administrators can open wp-admin. Off: WordPress looks and works as it normally does (clients are still kept out of wp-admin and sent to their portal), and Mankai stays in its own menu.', 'mankai-crm' ),
				array( 'id' => 'cps-wp-changes' )
			),
			mankai_settings_n_switch_row(
				'cps[login_credit]',
				mankai_portal_login_credit_enabled(),
				__( 'Show "Powered by Mankai CRM" on my login page', 'mankai-crm' ),
				__( 'Adds a small "Powered by Mankai CRM" line, linked to mankaicrm.com, under the form on your own login page. Off unless you turn it on, and separate from the setting above.', 'mankai-crm' ),
				array( 'id' => 'cps-login-credit' )
			),
		)
	);
}
