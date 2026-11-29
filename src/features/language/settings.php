<?php
/**
 * Language: the two choices on Settings > General, as nodes, and their save.
 *
 * Both rows list "Same as WordPress" and then English and every language a translation file exists for
 * (choice.php). The page is the nodes the PHP page prints and the browser-drawn page draws (settings-nodes.php); the save
 * runs from mankai_admin_portal_settings_save_general() for both.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The options of one language row: Same as WordPress, then every language there is a file for.
 *
 * @return array<string,string> Value => label.
 */
function mankai_i18n_settings_options() {
	return array( '' => __( 'Same as WordPress', 'mankai-crm' ) ) + mankai_i18n_choices();
}

/**
 * One language row.
 *
 * @param string $field Field name inside `cps`: language_staff or language_client.
 * @param string $label The row's label.
 * @param string $hint  What the choice changes.
 * @param string $value The stored choice.
 * @return array<string,mixed>
 */
function mankai_i18n_settings_row( $field, $label, $hint, $value ) {
	$id = 'cps-' . str_replace( '_', '-', $field );
	return mankai_settings_n_row(
		array(
			'label' => $label,
			'hint'  => $hint,
			'for'   => $id,
		),
		array(
			mankai_settings_n_select(
				array(
					'id'      => $id,
					'name'    => 'cps[' . $field . ']',
					'value'   => $value,
					'options' => mankai_i18n_settings_options(),
					'attrs'   => array( 'aria-describedby' => $id . '-hint' ),
				)
			),
		)
	);
}

/**
 * The Language card.
 *
 * @return array<string,mixed> The card.
 */
function mankai_admin_portal_settings_language_node() {
	return mankai_settings_n_card(
		'cps-sec-language',
		__( 'Language', 'mankai-crm' ),
		array(
			'desc' => __( 'Mankai can speak one language to you and another to your clients. Only languages that have a translation file are listed.', 'mankai-crm' ),
			'icon' => 'globe',
			'tone' => 'violet',
		),
		array(
			mankai_i18n_settings_row(
				'language_staff',
				__( 'CRM language', 'mankai-crm' ),
				__( 'The words you and your team see in Mankai.', 'mankai-crm' ),
				mankai_i18n_choice( 'staff' )
			),
			mankai_i18n_settings_row(
				'language_client',
				__( 'Language for clients', 'mankai-crm' ),
				__( 'Your booking page, the client portal, and the emails and documents your clients get. Month names follow the languages installed in WordPress.', 'mankai-crm' ),
				mankai_i18n_choice( 'client' )
			),
		)
	);
}

/**
 * Save the two choices a page posted. A choice that is not listed is stored as Same as WordPress.
 *
 * @param array<string,mixed> $data Posted `cps` fields, unslashed.
 * @return void
 */
function mankai_i18n_settings_save( array $data ) {
	foreach ( array(
		'language_staff'  => MANKAI_PORTAL_OPT_LANGUAGE_STAFF,
		'language_client' => MANKAI_PORTAL_OPT_LANGUAGE_CLIENT,
	) as $field => $option ) {
		if ( isset( $data[ $field ] ) ) {
			update_option( $option, mankai_i18n_clean_choice( $data[ $field ] ), true );
		}
	}
}
