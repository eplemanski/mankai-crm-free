<?php
/**
 * Guided chat settings as nodes, the fine-tuning half: the "More settings" card with its closed sections (timing,
 * every line the assistant says, and the extras the chat bubble adds), and the data the wording editor's script
 * keeps each line's preview in step with. The assistant card is in settings-nodes.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fine-tuning card: closed sections for timing and wording, then the chat bubble's own extras.
 *
 * @param array<int,array<string,mixed>> $extras The chat bubble's sections (features/conversations/widget-settings-nodes.php).
 * @return array<string,mixed> A card node.
 */
function mankai_gchat_more_card_node( array $extras ) {
	$settings = mankai_gchat_get_settings();
	$timing   = mankai_gchat_n_fold(
		__( 'Timing', 'mankai-crm' ),
		__( 'When the assistant says you reply, and how long a time stays held.', 'mankai-crm' ),
		array(
			mankai_gchat_n_number_row(
				'gchat[reply_days]',
				'cp-gchat-reply-days',
				(int) $settings['reply_days'],
				array(
					'label'  => __( 'Reply within', 'mankai-crm' ),
					'hint'   => __( 'The assistant tells visitors when to expect an answer, like “by Tuesday”. Counted in days your calendar is open.', 'mankai-crm' ),
					'suffix' => __( 'business days', 'mankai-crm' ),
					'min'    => 1,
					'max'    => 7,
					'ph'     => '1',
				)
			),
			mankai_gchat_n_number_row(
				'gchat[hold_minutes]',
				'cp-gchat-hold-minutes',
				(int) $settings['hold_minutes'],
				array(
					'label'  => __( 'Hold a time for', 'mankai-crm' ),
					'hint'   => __( 'How long a time stays reserved for a visitor while they finish booking.', 'mankai-crm' ),
					'suffix' => __( 'minutes', 'mankai-crm' ),
					'min'    => 5,
					'max'    => 30,
					'ph'     => '10',
				)
			),
		)
	);
	return mankai_settings_n_card(
		'cps-sec-chat-more',
		__( 'More settings', 'mankai-crm' ),
		array(
			'desc' => __( 'Fine-tuning. It all works as it comes.', 'mankai-crm' ),
			'icon' => 'tool',
			'tone' => 'slate',
		),
		array( mankai_settings_n_el( 'div', array( 'class' => 'cp-gchat-folds' ), array_merge( array( $timing, mankai_gchat_wording_fold_node() ), $extras ) ) )
	);
}

/**
 * The closed "What the assistant says" section: every line the assistant says, in closed groups, each with a text box
 * and a live preview. The header name has its own field (the name above), so its line is not listed here.
 *
 * @return array<string,mixed> A section node.
 */
function mankai_gchat_wording_fold_node() {
	$groups    = array();
	$lines     = mankai_gchat_wording_lines();
	$overrides = mankai_gchat_wording_overrides();
	$samples   = mankai_gchat_wording_sample_vars();
	foreach ( mankai_gchat_wording_groups() as $group_key => $group_label ) {
		$in_group = array_filter(
			$lines,
			static function ( $line ) use ( $group_key ) {
				return $line['group'] === $group_key;
			}
		);
		if ( $in_group ) {
			$groups[] = mankai_gchat_n_wording_group( $group_label, $in_group, $overrides, $samples );
		}
	}
	return mankai_gchat_n_fold(
		__( 'What the assistant says', 'mankai-crm' ),
		__( 'Every line comes ready-made. An empty line uses the standard wording.', 'mankai-crm' ),
		array( mankai_settings_n_el( 'div', array( 'class' => 'cp-gchat-wording' ), $groups ) )
	);
}

/**
 * Every line of the wording editor: the standard lines but the assistant's header name (it has its own field).
 *
 * @return array<string,array{group:string,label:string,text:string,vars:string[]}>
 */
function mankai_gchat_wording_lines() {
	return array_diff_key( mankai_gchat_wording_defaults(), array( 'assistant_label' => true ) );
}

/**
 * One collapsible group of lines.
 *
 * @param string                                                                   $label     Group label.
 * @param array<string,array{group:string,label:string,text:string,vars:string[]}> $lines     The group's lines by key.
 * @param array<string,string>                                                     $overrides Lines the studio changed.
 * @param array<string,string>                                                     $samples   Placeholder => example value.
 * @return array<string,mixed> A details node.
 */
function mankai_gchat_n_wording_group( $label, array $lines, array $overrides, array $samples ) {
	$changed = count( array_intersect_key( $overrides, $lines ) );
	$kids    = array(
		mankai_settings_n_el(
			'summary',
			array( 'class' => 'cp-gchat-group__head' ),
			array(
				mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-group__title' ), array( $label ) ),
				/* translators: %d: number of lines in a group of assistant wording. */
				mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-group__count' ), array( sprintf( _n( '%d line', '%d lines', count( $lines ), 'mankai-crm' ), count( $lines ) ) ) ),
				mankai_settings_n_el(
					'span',
					array(
						'class'              => 'cp-gchat-group__changed',
						'data-gchat-changed' => true,
						'hidden'             => ! $changed,
					),
					/* translators: %d: number of lines the studio changed in a group. */
					array( sprintf( __( '%d changed', 'mankai-crm' ), $changed ) )
				),
				mankai_gchat_n_chevron( 'cp-gchat-group__chevron' ),
			)
		),
	);
	foreach ( $lines as $key => $line ) {
		$kids[] = mankai_gchat_n_wording_line( $key, $line, (string) ( $overrides[ $key ] ?? '' ), $samples );
	}
	return mankai_settings_n_el(
		'details',
		array(
			'class'            => 'cp-gchat-group',
			'data-gchat-group' => true,
		),
		$kids
	);
}

/**
 * One line: its name, the text box, the placeholders it understands, a reset pill and the preview bubble.
 *
 * @param string                                                     $key      Line key.
 * @param array{group:string,label:string,text:string,vars:string[]} $line     The line's default definition.
 * @param string                                                     $override The studio's text, empty for the default.
 * @param array<string,string>                                       $samples  Placeholder => example value.
 * @return array<string,mixed> A div node.
 */
function mankai_gchat_n_wording_line( $key, array $line, $override, array $samples ) {
	$id   = 'cp-gchat-w-' . $key;
	$vars = array();
	if ( $line['vars'] ) {
		$vars[] = mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-line__vars-label' ), array( __( 'Fills in by itself', 'mankai-crm' ) ) );
		foreach ( $line['vars'] as $var ) {
			$vars[] = mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-chip' ), array( '{' . $var . '}' ) );
		}
	}
	return mankai_settings_n_el(
		'div',
		array(
			'class'           => 'cp-gchat-line',
			'data-gchat-line' => true,
		),
		array(
			mankai_settings_n_el(
				'label',
				array(
					'class' => 'cp-gchat-line__label',
					'for'   => $id,
				),
				array( $line['label'] )
			),
			mankai_settings_n_input(
				array(
					'type'        => 'textarea',
					'id'          => $id,
					'name'        => 'gchat_wording[' . $key . ']',
					'value'       => $override,
					'placeholder' => $line['text'],
					'rows'        => 2,
					'attrs'       => array(
						'maxlength'        => MANKAI_GCHAT_WORDING_MAX,
						'data-gchat-input' => $key,
					),
				)
			),
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cp-gchat-line__tools' ),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-line__vars' ), $vars ),
					mankai_settings_n_el(
						'button',
						array(
							'type'             => 'button',
							'class'            => 'cp-gchat-reset',
							'data-gchat-reset' => true,
							'hidden'           => '' === $override,
						),
						array( __( 'Reset to default', 'mankai-crm' ) )
					),
				)
			),
			mankai_settings_n_el(
				'div',
				array( 'class' => 'cp-gchat-line__preview' ),
				array(
					mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-line__preview-label' ), array( __( 'What visitors see', 'mankai-crm' ) ) ),
					mankai_settings_n_el(
						'p',
						array(
							'class'              => 'cp-gchat-bubble',
							'data-gchat-preview' => true,
						),
						array( mankai_gchat_wording_fill( '' !== $override ? $override : $line['text'], $samples ) )
					),
				)
			),
		)
	);
}

/**
 * What the editor's script (assets/js/guided-chat-wording.js) keeps each line's preview in step with: the standard
 * lines, the example values the placeholders fill in with, every preset's lines, and the words it shows. It rides on
 * the form as one attribute, so the script reads it from the page it is started on.
 *
 * @return array<string,mixed>
 */
function mankai_gchat_wording_script_data() {
	return array(
		'defaults' => wp_list_pluck( mankai_gchat_wording_lines(), 'text' ),
		'samples'  => mankai_gchat_wording_sample_vars(),
		'presets'  => mankai_gchat_preset_script_data(),
		'strings'  => array(
			/* translators: %d: number of lines the studio changed in a group. */
			'changed'    => __( '%d changed', 'mankai-crm' ),
			'pickPhoto'  => __( 'Choose the assistant’s picture', 'mankai-crm' ),
			/* translators: %s: name of a wording preset, such as "Friendly and helpful". */
			'presetDone' => __( 'The %s wording is filled in under More settings, in What the assistant says. Save settings to keep it.', 'mankai-crm' ),
		),
	);
}
