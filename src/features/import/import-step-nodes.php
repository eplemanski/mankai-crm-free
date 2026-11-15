<?php
/**
 * Settings > Import: the parts of the two step cards that are plain markup, as nodes (the file drop area and its
 * buttons, the column table, the import button and its progress), so the browser draws them like the rest of the page.
 * assets/js/clients-import.js (the PHP page) and screens/settings/import.js (the app) fill them in by id.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A button node.
 *
 * @param string $id    Id.
 * @param string $class Button classes after crm-btn.
 * @param string $label Words.
 * @param bool   $hide  Start hidden.
 * @return array<string,mixed>
 */
function mankai_import_button_node( $id, $class, $label, $hide = false ) {
	return mankai_settings_n_el(
		'button',
		array(
			'type'   => 'button',
			'class'  => 'crm-btn ' . $class,
			'id'     => $id,
			'hidden' => $hide ? true : null,
		),
		array( $label )
	);
}

/**
 * The file drop area, the Preview and Choose another file buttons and the message line (step 1).
 *
 * @return array<string,mixed>
 */
function mankai_import_picker_node() {
	$icon = mankai_settings_n_el(
		'svg',
		array(
			'width'           => '28',
			'height'          => '28',
			'viewBox'         => '0 0 24 24',
			'fill'            => 'none',
			'stroke'          => 'currentColor',
			'stroke-width'    => '1.75',
			'stroke-linecap'  => 'round',
			'stroke-linejoin' => 'round',
		),
		array(
			mankai_settings_n_el( 'path', array( 'd' => 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z' ) ),
			mankai_settings_n_el( 'polyline', array( 'points' => '14 2 14 8 20 8' ) ),
			mankai_settings_n_el(
				'line',
				array(
					'x1' => '12',
					'y1' => '18',
					'x2' => '12',
					'y2' => '12',
				)
			),
			mankai_settings_n_el( 'polyline', array( 'points' => '9 15 12 12 15 15' ) ),
		)
	);
	$zone = mankai_settings_n_el(
		'label',
		array(
			'class'    => 'cps-import__dropzone',
			'id'       => 'cpimp-dropzone',
			'for'      => 'cpimp-file',
			'tabindex' => '0',
		),
		array(
			mankai_settings_n_el(
                'span',
                array(
					'class'       => 'cps-import__dropzone-icon',
					'aria-hidden' => 'true',
                ),
                array( $icon )
            ),
			mankai_settings_n_el( 'span', array( 'class' => 'cps-import__dropzone-title' ), array( __( 'Choose a CSV file', 'mankai-crm' ) ) ),
			mankai_settings_n_el( 'span', array( 'class' => 'cps-import__dropzone-hint' ), array( __( 'Drag it here, or click to browse', 'mankai-crm' ) ) ),
			mankai_settings_n_el( 'span', array( 'class' => 'cps-import__dropzone-types' ), array( __( 'CSV files only', 'mankai-crm' ) ) ),
			mankai_settings_n_el(
				'span',
				array(
					'class'  => 'cps-import__dropzone-file',
					'id'     => 'cpimp-filename',
					'hidden' => true,
				)
			),
			mankai_settings_n_el(
				'input',
				array(
					'type'   => 'file',
					'id'     => 'cpimp-file',
					'class'  => 'cps-import__file-input',
					'accept' => '.csv,text/csv',
				)
			),
		)
	);
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cps-import__picker' ),
		array(
			$zone,
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cps-import__picker-actions' ),
				array(
					mankai_import_button_node( 'cpimp-preview', 'crm-btn--primary', __( 'Preview the import', 'mankai-crm' ) ),
					mankai_import_button_node( 'cpimp-clear', 'crm-btn--secondary', __( 'Choose another file', 'mankai-crm' ), true ),
				)
			),
			mankai_settings_n_el(
				'p',
				array(
					'class' => 'cps-import__msg',
					'id'    => 'cpimp-upload-msg',
					'role'  => 'status',
				)
			),
		)
	);
}

/**
 * The count line and the column table (step 2); the rows are added by the import script.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_import_map_table_nodes() {
	$heads = array();
	foreach ( array( __( 'Column in your file', 'mankai-crm' ), __( 'Example', 'mankai-crm' ), __( 'Import as', 'mankai-crm' ) ) as $label ) {
		$heads[] = mankai_settings_n_el( 'th', array(), array( $label ) );
	}
	return array(
		mankai_settings_n_el(
			'p',
			array(
				'class' => 'cps-import__total',
				'id'    => 'cpimp-total-hint',
			)
		),
		mankai_settings_n_el(
			'div',
			array( 'class' => 'cps-import__map-block' ),
			array(
				mankai_settings_n_el(
					'table',
					array(
						'class' => 'cps-import__table',
						'id'    => 'cpimp-map-table',
					),
					array(
						mankai_settings_n_el( 'thead', array(), array( mankai_settings_n_el( 'tr', array(), $heads ) ) ),
						mankai_settings_n_el( 'tbody', array( 'id' => 'cpimp-cols' ) ),
					)
				),
			)
		),
	);
}

/**
 * The Import clients and Start over buttons, the progress bar and the summary box (step 2).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_import_actions_nodes() {
	return array(
		mankai_settings_n_el(
			'div',
			array( 'class' => 'cps-import__actions' ),
			array(
				mankai_import_button_node( 'cpimp-run', 'crm-btn--primary', __( 'Import clients', 'mankai-crm' ) ),
				mankai_import_button_node( 'cpimp-cancel', 'crm-btn--secondary', __( 'Start over', 'mankai-crm' ) ),
			)
		),
		mankai_settings_n_el(
			'div',
			array(
				'class'  => 'cps-import__progress',
				'id'     => 'cpimp-progress',
				'hidden' => true,
			),
			array(
				mankai_settings_n_el(
					'div',
					array( 'class' => 'cps-import__bar' ),
					array( mankai_settings_n_el( 'span', array( 'id' => 'cpimp-bar-fill' ) ) )
				),
				mankai_settings_n_el(
					'p',
					array(
						'class' => 'cps-import__msg',
						'id'    => 'cpimp-run-msg',
						'role'  => 'status',
					)
				),
			)
		),
		mankai_settings_n_el(
			'div',
			array(
				'class'  => 'cps-import__result',
				'id'     => 'cpimp-result',
				'role'   => 'status',
				'hidden' => true,
			)
		),
	);
}
