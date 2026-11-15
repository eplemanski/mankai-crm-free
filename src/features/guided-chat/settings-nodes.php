<?php
/**
 * Guided chat settings (Settings > Communications > Chat assistant) as nodes (src/shell/settings-nodes.php): the
 * "Chat assistant" card up front and the pieces the "More settings" card is built from. The PHP page prints the nodes
 * (features/conversations/widget-settings.php) and the browser-drawn page draws the same list, so every word, id,
 * name and value is decided here.
 *
 * Short and calm when it opens: the card up front holds what studios actually set (on or off, the assistant's name
 * and picture, the topics, live chat and who gets its requests). Everything else is fine-tuning, folded away in the
 * "More settings" card as closed sections with chevrons (settings-wording-nodes.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small line icon: the shapes in a 24px grid, drawn in the text colour.
 *
 * @param array<int,array{0:string,1:array<string,string>}> $shapes Tag and attributes of each shape.
 * @param array<string,string>                              $attrs  Attributes of the svg (class, size, stroke).
 * @return array<string,mixed> An element node.
 */
function mankai_gchat_n_svg( array $shapes, array $attrs ) {
	$kids = array();
	foreach ( $shapes as $shape ) {
		$kids[] = mankai_settings_n_el( $shape[0], $shape[1] );
	}
	return mankai_settings_n_el(
		'svg',
		array_merge(
			array(
				'viewBox'     => '0 0 24 24',
				'aria-hidden' => 'true',
				'focusable'   => 'false',
			),
			$attrs
		),
		$kids
	);
}

/**
 * The stroked icon attributes (a line icon: no fill, the text colour as stroke).
 *
 * @param string $classes Class on the icon.
 * @param int    $size    Width and height.
 * @return array<string,string|null> No class attribute when there is none.
 */
function mankai_gchat_n_stroke( $classes, $size ) {
	return array(
		'class'           => '' === (string) $classes ? null : $classes,
		'width'           => (string) $size,
		'height'          => (string) $size,
		'fill'            => 'none',
		'stroke'          => 'currentColor',
		'stroke-width'    => '2',
		'stroke-linecap'  => 'round',
		'stroke-linejoin' => 'round',
	);
}

/**
 * The chevron of a closed section.
 *
 * @param string $classes Class on the icon.
 * @return array<string,mixed>
 */
function mankai_gchat_n_chevron( $classes ) {
	return mankai_gchat_n_svg( array( array( 'path', array( 'd' => 'M6 9l6 6 6-6' ) ) ), mankai_gchat_n_stroke( $classes, 18 ) );
}

/**
 * One closed section of the "More settings" card: a title, one line on what is inside, and a chevron.
 *
 * @param string           $title Section title.
 * @param string           $hint  What is inside.
 * @param array<int,array> $body  Nodes.
 * @param string           $extra Extra class on the section ('cp-gchat-fold--no-rule': no line above it).
 * @return array<string,mixed>
 */
function mankai_gchat_n_fold( $title, $hint, array $body, $extra = '' ) {
	return mankai_settings_n_el(
		'details',
		array( 'class' => trim( 'cp-gchat-fold ' . $extra ) ),
		array(
			mankai_settings_n_el(
				'summary',
				array( 'class' => 'cp-gchat-fold__head' ),
				array(
					mankai_settings_n_el(
						'span',
						array( 'class' => 'cp-gchat-fold__text' ),
						array(
							mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-fold__title' ), array( $title ) ),
							mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-fold__hint' ), array( $hint ) ),
						)
					),
					mankai_gchat_n_chevron( 'cp-gchat-fold__chevron' ),
				)
			),
			mankai_settings_n_el( 'div', array( 'class' => 'cp-gchat-fold__body' ), $body ),
		)
	);
}

/**
 * The topic switches on the settings page: plain label and one line saying what the topic shows.
 *
 * "Talk to a person" has no switch of its own here: the "Let visitors ask for a person" row turns it on and off.
 *
 * @return array<string,array{0:string,1:string}> Topic key => label, hint.
 */
function mankai_gchat_settings_topic_texts() {
	return array(
		'dates'    => array( __( 'Check a date', 'mankai-crm' ), __( 'Visitors pick a day, see if it is open and hold a time.', 'mankai-crm' ) ),
		'packages' => array( __( 'Packages and prices', 'mankai-crm' ), __( 'Your session types with what they cost.', 'mankai-crm' ) ),
		'how'      => array( __( 'How booking works', 'mankai-crm' ), __( 'The steps from booking to getting the gallery.', 'mankai-crm' ) ),
		'where'    => array( __( 'Where we shoot', 'mankai-crm' ), __( 'The places you set on your session types.', 'mankai-crm' ) ),
		'hours'    => array( __( 'Hours and replies', 'mankai-crm' ), __( 'Your weekly hours and how fast you answer.', 'mankai-crm' ) ),
		'portal'   => array( __( 'My gallery or order', 'mankai-crm' ), __( 'Where clients sign in to find their gallery.', 'mankai-crm' ) ),
		'message'  => array( __( 'Leave a message', 'mankai-crm' ), __( 'A short form for anything else. It lands in Messages.', 'mankai-crm' ) ),
	);
}

/**
 * The card up front: the assistant's switch, its name and picture, its topics, and live chat with who answers it.
 * The presets dialog follows it.
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<int,array<string,mixed>> The card, then the dialog.
 */
function mankai_gchat_assistant_nodes( array $settings ) {
	$on   = ! empty( $settings['enabled'] );
	$body = array_merge(
		array( mankai_gchat_n_identity_row( $settings ) ),
		mankai_gchat_preset_row_nodes( $settings ),
		array(
			mankai_gchat_n_topic_row( $settings ),
			mankai_settings_n_switch_row(
				'gchat[live_handoff]',
				! empty( $settings['live_handoff'] ),
				__( 'Let visitors ask for a person', 'mankai-crm' ),
				__( 'You get a card in the CRM and choose to accept. Offered only while someone has the CRM open.', 'mankai-crm' ),
				array(
					'id'    => 'cp-gchat-live',
					'attrs' => array( 'data-cps-reveal' => 'cp-gchat-live-staff' ),
				)
			),
			mankai_gchat_n_live_staff_row( $settings ),
		)
	);
	$card = mankai_settings_n_card(
		'cps-sec-chat-assistant',
		__( 'Chat assistant', 'mankai-crm' ),
		array(
			'desc'  => __( 'Answers common questions from your own setup. It opens inside the chat bubble below.', 'mankai-crm' ),
			'icon'  => 'zap',
			'tone'  => 'blue',
			'class' => $on ? '' : 'is-off',
		),
		$body,
		array(
			mankai_settings_n_switch(
				'gchat[enabled]',
				$on,
				array(
					'id'    => 'cp-gchat-enabled',
					'label' => __( 'Show the chat assistant', 'mankai-crm' ),
					'attrs' => array( 'data-cps-card-switch' => true ),
				)
			),
		)
	);
	return array(
		$card,
		mankai_gchat_preset_dialog_node( $settings ),
	);
}

/**
 * The assistant's own name and picture. Both are optional; empty means the standard name and the chat's own mark.
 *
 * The picture is a circle, like a person's photo in the CRM (the Account panel's): the picture, or the assistant's
 * mark on its solid color, with a camera badge on its edge that adds a picture or, once there is one, opens a small
 * menu to choose another or remove it. Nothing is stored until Save settings.
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<string,mixed> A row node.
 */
function mankai_gchat_n_identity_row( array $settings ) {
	$photo_id = mankai_gchat_assistant_photo_id();
	$photo    = $photo_id && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '';
	$default  = mankai_gchat_default_assistant_name();
	return mankai_settings_n_row(
		array(
			'label' => __( 'Name and picture', 'mankai-crm' ),
			'hint'  => __( 'Its first line in the chat tells visitors it is an automated assistant.', 'mankai-crm' ),
			'for'   => 'cp-gchat-name',
			'stack' => true,
		),
		array(
			mankai_settings_n_el(
				'div',
				array(
					'class'               => 'cp-gchat-identity',
					'data-gchat-identity' => true,
				),
				array(
					mankai_gchat_n_avatar_picker( $photo ),
					mankai_settings_n_el(
						'input',
						array(
							'type'             => 'hidden',
							'name'             => 'gchat[photo]',
							'value'            => (string) $photo_id,
							'data-gchat-photo' => true,
						)
					),
					mankai_settings_n_el(
						'div',
						array( 'class' => 'cp-gchat-identity__name' ),
						array(
							mankai_settings_n_input(
								array(
									'id'          => 'cp-gchat-name',
									'name'        => 'gchat[name]',
									'value'       => (string) $settings['name'],
									'placeholder' => $default,
									'attrs'       => array(
										'maxlength'        => MANKAI_GCHAT_NAME_MAX,
										'aria-describedby' => 'cp-gchat-name-hint',
										'data-gchat-name'  => true,
									),
								)
							),
							mankai_settings_n_el(
								'p',
								array( 'class' => 'cp-gchat-identity__preview' ),
								array(
									__( 'Shows as', 'mankai-crm' ) . ' ',
									mankai_settings_n_el(
										'strong',
										array(
											'data-gchat-name-shown' => true,
											'data-default' => $default,
										),
										array( mankai_gchat_assistant_name() )
									),
								)
							),
						)
					),
				)
			),
		)
	);
}

/**
 * The chat's mark, drawn from the one definition (mankai_gchat_mark_svg()).
 *
 * @return array<string,mixed> An element node.
 */
function mankai_gchat_n_mark() {
	preg_match_all( '/<path d="([^"]+)"/', mankai_gchat_mark_svg(), $found );
	$shapes = array();
	foreach ( $found[1] as $d ) {
		$shapes[] = array( 'path', array( 'd' => $d ) );
	}
	return mankai_gchat_n_svg(
		$shapes,
		array(
			'width'  => '16',
			'height' => '16',
			'fill'   => 'currentColor',
		)
	);
}

/**
 * The camera on the picture's badge.
 *
 * @return array<string,mixed> An element node.
 */
function mankai_gchat_n_camera() {
	return mankai_gchat_n_svg(
		array(
			array( 'path', array( 'd' => 'M4 8.5A1.5 1.5 0 0 1 5.5 7h2.2l1.5-2h5.6l1.5 2h2.2A1.5 1.5 0 0 1 20 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 17.5z' ) ),
			array(
				'circle',
				array(
					'cx' => '12',
					'cy' => '12.8',
					'r'  => '3.3',
				),
			),
		),
		mankai_gchat_n_stroke( '', 16 )
	);
}

/**
 * The picture circle and its camera badge: a button that adds a picture, or, with one in place, a small menu (the
 * shared More menu) with Choose a new picture and Remove picture. assets/js/guided-chat-wording.js swaps them.
 *
 * @param string $photo The picture's address, '' for the mark.
 * @return array<string,mixed> An element node.
 */
function mankai_gchat_n_avatar_picker( $photo ) {
	$has = '' !== $photo;
	$btn = static function ( $attrs, $label ) {
		return mankai_settings_n_el( 'button', $attrs, array( mankai_settings_n_el( 'span', array(), array( $label ) ) ) );
	};
	return mankai_settings_n_el(
		'div',
		array( 'class' => 'cp-gchat-avatar' ),
		array(
			mankai_settings_n_el(
				'span',
				array(
					'class'           => 'cp-gchat-avatar__face cp-gchat-mark' . ( $has ? ' has-photo' : '' ),
					'data-gchat-mark' => true,
				),
				array(
					mankai_settings_n_el(
						'img',
						array(
							'alt' => '',
							'src' => $has ? $photo : null,
						)
					),
					mankai_gchat_n_mark(),
				)
			),
			mankai_settings_n_el(
				'span',
				array( 'class' => 'cp-gchat-avatar__slot' ),
				array(
					mankai_settings_n_el(
						'button',
						array(
							'type'                  => 'button',
							'class'                 => 'cp-gchat-avatar__badge',
							'data-gchat-photo-pick' => true,
							'data-gchat-photo-add'  => true,
							'aria-label'            => __( 'Add a picture', 'mankai-crm' ),
							'title'                 => __( 'Add a picture', 'mankai-crm' ),
							'hidden'                => $has,
						),
						array( mankai_gchat_n_camera() )
					),
					mankai_settings_n_el(
						'details',
						array(
							'class'                 => 'cp-more-menu cp-more-menu--start cp-gchat-avatar__menu',
							'data-cp-more-menu'     => true,
							'data-gchat-photo-menu' => true,
							'hidden'                => ! $has,
						),
						array(
							mankai_settings_n_el(
								'summary',
								array(
									'class'      => 'cp-gchat-avatar__badge',
									'aria-label' => __( 'Change the picture', 'mankai-crm' ),
									'title'      => __( 'Change the picture', 'mankai-crm' ),
								),
								array( mankai_gchat_n_camera() )
							),
							mankai_settings_n_el(
								'div',
								array( 'class' => 'cp-more-menu__panel' ),
								array(
									$btn(
										array(
											'type'  => 'button',
											'class' => 'cp-more-menu__item',
											'data-gchat-photo-pick' => true,
										),
										__( 'Choose a new picture', 'mankai-crm' )
									),
									$btn(
										array(
											'type'  => 'button',
											'class' => 'cp-more-menu__item cp-more-menu__item--danger',
											'data-gchat-photo-remove' => true,
										),
										__( 'Remove picture', 'mankai-crm' )
									),
								)
							),
						)
					),
				)
			),
		)
	);
}

/**
 * Who gets live chat requests: search the team and add people (the shared person picker, for several, kept as the
 * server-made piece it prints). Nobody added means everyone who answers Messages gets the card.
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<string,mixed> A row node.
 */
function mankai_gchat_n_live_staff_row( array $settings ) {
	$staff  = function_exists( 'mankai_conv_inbound_staff_user_ids' ) ? mankai_conv_inbound_staff_user_ids() : array();
	$people = array();
	foreach ( $staff as $uid ) {
		$user = get_userdata( $uid );
		if ( $user instanceof WP_User ) {
			$people[ (int) $uid ] = mankai_admin_portal_person_picker_user( $user ) + array( 'photo' => function_exists( 'mankai_ui_person_photo_url' ) ? (string) mankai_ui_person_photo_url( (int) $uid ) : '' );
		}
	}
	$picker = static function () use ( $people, $settings ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_person_picker_multi_html() returns escaped markup.
		echo mankai_admin_portal_person_picker_multi_html(
			$people,
			array(
				'name'         => 'gchat[live_staff][]',
				'id'           => 'cp-gchat-live-pick',
				'values'       => array_values( array_intersect( array_keys( $people ), (array) $settings['live_staff'] ) ),
				'input_class'  => 'cp-gchat-team__search',
				'placeholder'  => __( 'Search your team…', 'mankai-crm' ),
				'list_label'   => __( 'Your team', 'mankai-crm' ),
				'chosen_label' => __( 'People who get chat requests', 'mankai-crm' ),
				'empty'        => __( 'Nobody on your team matches that.', 'mankai-crm' ),
			)
		);
	};
	return mankai_settings_n_row(
		array(
			'label'  => __( 'Who gets chat requests', 'mankai-crm' ),
			'hint'   => __( 'The card shows on these people’s CRM screens. Nobody added means everyone gets it.', 'mankai-crm' ),
			'for'    => 'cp-gchat-live-pick-search',
			'id'     => 'cp-gchat-live-staff',
			'stack'  => true,
			'hidden' => empty( $settings['live_handoff'] ),
		),
		array(
			mankai_settings_n_el(
				'input',
				array(
					'type'  => 'hidden',
					'name'  => 'gchat[live_staff][]',
					'value' => '0',
				)
			),
			mankai_settings_n_el( 'div', array( 'class' => 'cp-gchat-team' ), array( mankai_settings_n_piece( $picker ) ) ),
		)
	);
}

/**
 * The row of topic switches: one line per topic the visitor can pick.
 *
 * @param array<string,mixed> $settings mankai_gchat_get_settings().
 * @return array<string,mixed> A row node.
 */
function mankai_gchat_n_topic_row( array $settings ) {
	$texts = mankai_gchat_settings_topic_texts();
	$list  = array();
	foreach ( mankai_gchat_topic_keys() as $key ) {
		if ( ! isset( $texts[ $key ] ) ) {
			continue;
		}
		$id     = 'cp-gchat-topic-' . $key;
		$list[] = mankai_settings_n_el(
			'div',
			array( 'class' => 'cp-gchat-topic' ),
			array(
				mankai_settings_n_el(
					'label',
					array(
						'class' => 'cp-gchat-topic__text',
						'for'   => $id,
					),
					array(
						mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-topic__name' ), array( $texts[ $key ][0] ) ),
						mankai_settings_n_el( 'span', array( 'class' => 'cp-gchat-topic__hint' ), array( $texts[ $key ][1] ) ),
					)
				),
				mankai_settings_n_switch(
					'gchat[topics][' . $key . ']',
					! empty( $settings['topics'][ $key ] ),
					array(
						'id'    => $id,
						'label' => $texts[ $key ][0],
					)
				),
			)
		);
	}
	return mankai_settings_n_row(
		array(
			'label' => __( 'What visitors can ask about', 'mankai-crm' ),
			'hint'  => __( 'A topic shows only when your setup has something for it.', 'mankai-crm' ),
			'stack' => true,
		),
		array( mankai_settings_n_el( 'div', array( 'class' => 'cp-gchat-topics' ), $list ) )
	);
}

/**
 * A row with one small number box.
 *
 * @param string              $name  Field name.
 * @param string              $id    Input id.
 * @param int                 $value Current value.
 * @param array<string,mixed> $args  label, hint, suffix, min, max, ph (placeholder).
 * @return array<string,mixed> A row node.
 */
function mankai_gchat_n_number_row( $name, $id, $value, array $args ) {
	return mankai_settings_n_row(
		array(
			'label' => (string) $args['label'],
			'hint'  => (string) $args['hint'],
			'for'   => $id,
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'number',
					'id'          => $id,
					'name'        => $name,
					'value'       => (string) $value,
					'placeholder' => (string) $args['ph'],
					'suffix'      => (string) $args['suffix'],
					'size'        => 'short',
					'attrs'       => array(
						'min'              => (int) $args['min'],
						'max'              => (int) $args['max'],
						'step'             => 1,
						'aria-describedby' => $id . '-hint',
					),
				)
			),
		)
	);
}
