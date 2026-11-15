<?php
/**
 * Guided chat settings: the "Personality" row and its dialog (the wording presets, wording-presets.php).
 *
 * "Choose a personality" opens the CRM's choice dialog (src/shell/choice-dialog.php) with the six presets as
 * cards, each with a few of its lines so the studio hears the voice. Picking one asks once, plainly, because it
 * replaces every line; then assets/js/guided-chat-wording.js fills the "What the assistant says" editor with the
 * preset and the page saves it the normal way (Save settings). Nothing is stored until then. Loaded with
 * settings-ui.php. The row and the dialog are nodes (the dialog is the shared choice dialog's markup, built from
 * elements; its scripts, choice-dialog.js and card-slider.js, are loaded by the page).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The row: the voice in use, the button that opens the dialog, and the field Save settings stores it from; then the
 * line that says the wording was filled in (shown by the editor's script).
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<int,array<string,mixed>> A row node and a paragraph node.
 */
function mankai_gchat_preset_row_nodes( array $settings ) {
	$preset = mankai_gchat_preset( (string) $settings['preset'] );
	return array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Personality', 'mankai-crm' ),
				'hint'  => __( 'A ready-made voice for everything the assistant says. You can still change any line.', 'mankai-crm' ),
				'for'   => 'cp-gchat-preset-open',
			),
			array(
				mankai_settings_n_el(
					'span',
					array(
						'class'                     => 'cp-gchat-preset-now',
						'data-gchat-preset-current' => true,
					),
					array( $preset ? $preset['label'] : __( 'Standard wording', 'mankai-crm' ) )
				),
				mankai_settings_n_el(
					'button',
					array(
						'type'                       => 'button',
						'class'                      => 'crm-btn crm-btn--secondary',
						'id'                         => 'cp-gchat-preset-open',
						'data-cp-choice-dialog-open' => 'cp-gchat-presets',
					),
					array( __( 'Choose a personality', 'mankai-crm' ) )
				),
				mankai_settings_n_el(
					'input',
					array(
						'type'                    => 'hidden',
						'name'                    => 'gchat[preset]',
						'value'                   => $preset ? (string) $settings['preset'] : '',
						'data-gchat-preset-field' => true,
					)
				),
			)
		),
		mankai_settings_n_el(
			'p',
			array(
				'class'                  => 'cp-gchat-preset-done',
				'data-gchat-preset-done' => true,
				'role'                   => 'status',
				'hidden'                 => true,
			)
		),
	);
}

/**
 * An element node with a class (and attributes); strings and nodes inside it.
 *
 * @param string                  $tag   Tag.
 * @param string                  $class Class list.
 * @param array<int,array|string> $kids  Children.
 * @param array<string,mixed>     $attrs More attributes.
 * @return array<string,mixed>
 */
function mankai_gchat_preset_el( $tag, $class, array $kids = array(), array $attrs = array() ) {
	return mankai_settings_n_el( $tag, array_merge( array( 'class' => $class ), $attrs ), $kids );
}

/**
 * A small line icon: the chevrons of the dialog's buttons and of the slider's arrows.
 *
 * @param string $class  Class on the svg ('' for none).
 * @param string $shape  Shape tag (path or polyline).
 * @param string $points The shape's d or points.
 * @param string $width  Stroke width.
 * @return array<string,mixed>
 */
function mankai_gchat_preset_icon( $class, $shape, $points, $width ) {
	return mankai_settings_n_el(
		'svg',
		array(
			'class'           => '' !== $class ? $class : null,
			'viewBox'         => '0 0 24 24',
			'width'           => '16',
			'height'          => '16',
			'fill'            => 'none',
			'stroke'          => 'currentColor',
			'stroke-width'    => $width,
			'stroke-linecap'  => 'round',
			'stroke-linejoin' => 'round',
			'aria-hidden'     => 'true',
			'focusable'       => 'false',
		),
		array( mankai_settings_n_el( $shape, 'path' === $shape ? array( 'd' => $points ) : array( 'points' => $points ) ) )
	);
}

/**
 * A button of the dialog.
 *
 * @param string                  $class Classes after crm-btn.
 * @param array<int,array|string> $kids  Children.
 * @param array<string,mixed>     $attrs Attributes.
 * @return array<string,mixed>
 */
function mankai_gchat_preset_button( $class, array $kids, array $attrs ) {
	return mankai_gchat_preset_el( 'button', 'crm-btn ' . $class, $kids, array_merge( array( 'type' => 'button' ), $attrs ) );
}

/**
 * One pane of the dialog: the header, the body and the footer bar (the frame every dialog shares,
 * src/shell/choice-dialog.php).
 *
 * @param string                         $name   Pane name.
 * @param string                         $title  The question.
 * @param string                         $lede   The line under it.
 * @param array<int,array<string,mixed>> $body   Nodes.
 * @param array<int,array<string,mixed>> $footer Buttons.
 * @param bool                           $first  Whether it shows first.
 * @return array<string,mixed>
 */
function mankai_gchat_preset_pane( $name, $title, $lede, array $body, array $footer, $first ) {
	return mankai_gchat_preset_el(
		'section',
		'cp-choice-dialog__pane',
		array(
			mankai_gchat_preset_el(
				'div',
				'cp-choice-dialog__head',
				array(
					mankai_gchat_preset_el( 'h2', 'cp-choice-dialog__title', array( $title ) ),
					mankai_gchat_preset_el( 'p', 'cp-choice-dialog__lede', array( $lede ) ),
				)
			),
			mankai_gchat_preset_el( 'div', 'cp-choice-dialog__body', $body ),
			mankai_gchat_preset_el( 'div', 'cp-choice-dialog__footer cp-shell-popup__footer', $footer ),
		),
		array(
			'data-cp-choice-dialog-pane' => $name,
			'hidden'                     => $first ? null : true,
		)
	);
}

/**
 * The dialog: the six presets as cards, then one plain question before the wording is replaced.
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<string,mixed> An element node (the dialog's root, hidden until it is opened).
 */
function mankai_gchat_preset_dialog_node( array $settings ) {
	$current = (string) $settings['preset'];
	$pick    = mankai_gchat_preset_pane(
		'pick',
		__( 'Choose a personality', 'mankai-crm' ),
		__( 'Each one fills in every line the assistant says, in its own voice. It is not AI: the assistant still answers only from your own setup.', 'mankai-crm' ),
		array( mankai_gchat_preset_cards_node( $current ) ),
		array(
			mankai_gchat_preset_button( 'crm-btn--secondary', array( __( 'Cancel', 'mankai-crm' ) ), array( 'data-cp-choice-dialog-close' => true ) ),
		),
		true
	);
	$confirm = mankai_gchat_preset_pane(
		'confirm',
		__( 'Replace the wording?', 'mankai-crm' ),
		__( 'Every line the assistant says is replaced, including lines you changed yourself. You can still change any line afterwards.', 'mankai-crm' ),
		array(
			mankai_gchat_preset_el(
				'p',
				'cp-gchat-preset-confirm',
				array(
					mankai_gchat_preset_el( 'span', 'cp-gchat-preset-confirm__label', array( __( 'New wording', 'mankai-crm' ) ) ),
					mankai_settings_n_el( 'strong', array( 'data-gchat-preset-name' => true ) ),
				)
			),
		),
		array(
			mankai_gchat_preset_button(
				'crm-btn--secondary',
				array( mankai_gchat_preset_icon( 'cp-choice-dialog__icon', 'polyline', '15 18 9 12 15 6', '2.2' ), __( 'Back', 'mankai-crm' ) ),
				array( 'data-cp-choice-dialog-go' => 'pick' )
			),
			mankai_gchat_preset_button(
				'crm-btn--primary',
				array( __( 'Replace the wording', 'mankai-crm' ) ),
				array(
					'data-gchat-preset-apply'     => true,
					'data-cp-choice-dialog-close' => true,
				)
			),
		),
		false
	);
	return mankai_gchat_preset_el(
		'div',
		'cp-choice-dialog',
		array(
			mankai_gchat_preset_el( 'div', 'cp-choice-dialog__backdrop', array(), array( 'data-cp-choice-dialog-close' => true ) ),
			mankai_gchat_preset_el(
				'div',
				'cp-choice-dialog__dialog',
				array(
					mankai_gchat_preset_el(
						'button',
						'cp-choice-dialog__close',
						array( mankai_gchat_preset_el( 'span', 'dashicons dashicons-no-alt', array(), array( 'aria-hidden' => 'true' ) ) ),
						array(
							'type'                        => 'button',
							'data-cp-choice-dialog-close' => true,
							'aria-label'                  => __( 'Close', 'mankai-crm' ),
						)
					),
					$pick,
					$confirm,
				),
				array(
					'role'       => 'dialog',
					'aria-modal' => 'true',
					'aria-label' => __( 'Choose a personality', 'mankai-crm' ),
					'tabindex'   => '-1',
				)
			),
		),
		array(
			'id'     => 'cp-gchat-presets',
			'hidden' => true,
		)
	);
}

/**
 * One preset's card: its name (and "In use"), the voice in one line, three of its lines and "Use this voice".
 *
 * @param string              $key     Preset key.
 * @param array<string,mixed> $preset  The preset (mankai_gchat_presets()).
 * @param bool                $current Whether it is the one in use.
 * @return array<string,mixed>
 */
function mankai_gchat_preset_card_node( $key, array $preset, $current ) {
	$head = array( mankai_gchat_preset_el( 'span', 'cp-gchat-preset__name', array( $preset['label'] ) ) );
	if ( $current ) {
		$head[] = mankai_gchat_preset_el( 'span', 'cp-gchat-preset__now', array( __( 'In use', 'mankai-crm' ) ) );
	}
	$lines = array();
	foreach ( mankai_gchat_preset_samples( $key ) as $line ) {
		$lines[] = mankai_gchat_preset_el( 'span', 'cp-gchat-preset__line', array( $line ) );
	}
	return mankai_gchat_preset_el(
		'button',
		'cp-gchat-preset cp-card-slider__slide',
		array(
			mankai_gchat_preset_el( 'span', 'cp-gchat-preset__head', $head ),
			mankai_gchat_preset_el( 'span', 'cp-gchat-preset__desc', array( $preset['desc'] ) ),
			mankai_gchat_preset_el( 'span', 'cp-gchat-preset__lines', $lines ),
			mankai_gchat_preset_el( 'span', 'cp-gchat-preset__go', array( __( 'Use this voice', 'mankai-crm' ), mankai_gchat_preset_icon( 'cp-choice-dialog__icon', 'polyline', '9 18 15 12 9 6', '2.2' ) ) ),
		),
		array(
			'type'                     => 'button',
			'data-gchat-preset'        => (string) $key,
			'data-label'               => $preset['label'],
			'data-cp-choice-dialog-go' => 'confirm',
			'data-cp-slide-current'    => $current ? true : null,
		)
	);
}

/**
 * The preset cards, two at a time in the shared card slider (src/shell/card-slider.php), opening on the one in use.
 *
 * @param string $current The preset in use, '' for none.
 * @return array<string,mixed> The slider (an element node).
 */
function mankai_gchat_preset_cards_node( $current ) {
	$cards = array();
	foreach ( mankai_gchat_presets() as $key => $preset ) {
		$cards[] = mankai_gchat_preset_card_node( $key, $preset, $key === $current );
	}
	$arrow = static function ( $attr, $label, $path ) {
		return mankai_gchat_preset_el(
			'button',
			'cp-card-slider__arrow',
			array( mankai_gchat_preset_icon( '', 'path', $path, '2.25' ) ),
			array(
				'type'       => 'button',
				$attr        => true,
				'aria-label' => $label,
			)
		);
	};
	return mankai_gchat_preset_el(
		'div',
		'cp-card-slider cp-gchat-presets',
		array(
			mankai_gchat_preset_el( 'div', 'cp-card-slider__track', $cards, array( 'data-cp-card-slider-track' => true ) ),
			mankai_gchat_preset_el(
				'div',
				'cp-card-slider__nav',
				array(
					$arrow( 'data-cp-card-slider-prev', __( 'Previous', 'mankai-crm' ), 'M15 18l-6-6 6-6' ),
					mankai_gchat_preset_el( 'span', 'cp-card-slider__dots', array(), array( 'data-cp-card-slider-dots' => true ) ),
					$arrow( 'data-cp-card-slider-next', __( 'Next', 'mankai-crm' ), 'M9 18l6-6-6-6' ),
				),
				array(
					'data-cp-card-slider-nav' => true,
					'hidden'                  => true,
				)
			),
		),
		array(
			'data-cp-card-slider'  => true,
			'role'                 => 'region',
			'aria-roledescription' => __( 'carousel', 'mankai-crm' ),
			'aria-label'           => __( 'Personalities', 'mankai-crm' ),
			/* translators: 1: page number, 2: number of pages. */
			'data-page-label'      => __( 'Page %1$s of %2$s', 'mankai-crm' ),
		)
	);
}

/**
 * Every preset's lines, for the editor's script to fill in.
 *
 * @return array<string,array{label:string,lines:array<string,string>}>
 */
function mankai_gchat_preset_script_data() {
	$out = array();
	foreach ( mankai_gchat_presets() as $key => $preset ) {
		$out[ $key ] = array(
			'label' => $preset['label'],
			'lines' => $preset['lines'],
		);
	}
	return $out;
}
