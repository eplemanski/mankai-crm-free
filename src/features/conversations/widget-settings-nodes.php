<?php
/**
 * The chat page (Settings > Communications > Chat assistant) as nodes (src/shell/settings-nodes.php): the PHP page
 * prints them (widget-settings.php) and the browser-drawn page draws the same list. The page is its own form, so its
 * nodes are the form element and everything inside it. The chat assistant's cards are in
 * features/guided-chat/settings-nodes.php and settings-wording-nodes.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The chat page: the assistant card, the chat bubble card, and the "More settings" card (which holds the bubble's
 * away message and nudge as closed sections), inside the one form that posts to admin-post.
 *
 * @param array<string,string> $request   `nonce` and `referer`: what only the PHP page's own post needs (the nonce is
 *                                         minted per load, so it is not part of what a page's version hashes).
 * @param bool                 $hide_save Hide the form's own Save (the command bar submits it).
 * @return array<int,array<string,mixed>>
 */
function mankai_conv_widget_settings_nodes( array $request = array(), $hide_save = true ) {
	$s      = mankai_conv_get_settings();
	$hidden = static function ( $name, $value, $id = null ) {
		return mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'id'    => $id,
				'name'  => $name,
				'value' => $value,
			)
		);
	};
	$kids   = array(
		$hidden( '_wpnonce', (string) ( $request['nonce'] ?? '' ), '_wpnonce' ),
		$hidden( '_wp_http_referer', (string) ( $request['referer'] ?? '' ) ),
		$hidden( 'action', 'mankai_conv_save_widget_settings' ),
	);
	$kids   = array_merge(
		$kids,
		mankai_gchat_assistant_nodes( mankai_gchat_get_settings() ),
		array(
			mankai_conv_n_bubble_card( $s ),
			mankai_gchat_more_card_node( mankai_conv_n_extra_folds( $s ) ),
			mankai_settings_n_el(
				'p',
				array( 'class' => 'cps-fallback-save' ),
				array(
					mankai_settings_n_el(
						'button',
						array(
							'type'  => 'submit',
							'class' => 'crm-btn crm-btn--success' . ( $hide_save ? ' screen-reader-text' : '' ),
						),
						array( __( 'Save settings', 'mankai-crm' ) )
					),
				)
			),
		)
	);
	return array(
		mankai_settings_n_el(
			'form',
			array(
				'id'              => 'cp-conv-widget-settings-form',
				'class'           => 'cp-conv-widget-settings',
				'method'          => 'post',
				'action'          => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'data-gchat-data' => wp_json_encode( mankai_gchat_wording_script_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
			),
			$kids
		),
	);
}

/**
 * The card of one chat feature that is on or off: its switch in the card's header. While it is off, the card's
 * fields stay visible, dimmed.
 *
 * @param string           $id     Card id.
 * @param string           $title  Card title.
 * @param string           $name   Enable field name.
 * @param bool             $on     On.
 * @param string           $a11y   Accessible name for the switch.
 * @param string           $desc   Line under the title.
 * @param array<int,array> $body   Nodes.
 * @return array<string,mixed>
 */
function mankai_conv_n_panel( $id, $title, $name, $on, $a11y, $desc, array $body ) {
	return mankai_settings_n_card(
		$id,
		$title,
		array(
			'desc'  => $desc,
			'icon'  => 'chat',
			'tone'  => 'teal',
			'class' => $on ? '' : 'is-off',
		),
		$body,
		array(
			mankai_settings_n_switch(
				$name,
				$on,
				array(
					'id'    => 'cp-conv-opt-' . sanitize_key( (string) $name ),
					'off'   => null,
					'label' => $a11y,
					'attrs' => array( 'data-cps-card-switch' => true ),
				)
			),
		)
	);
}

/**
 * Live chat: the chat bubble card and its greeting.
 *
 * @param array<string,mixed> $s Chat settings.
 * @return array<string,mixed> A card node.
 */
function mankai_conv_n_bubble_card( array $s ) {
	return mankai_conv_n_panel(
		'cps-sec-chat-bubble',
		__( 'Chat bubble', 'mankai-crm' ),
		'widget_enabled',
		! empty( $s['widget_enabled'] ),
		__( 'Show live chat on your website', 'mankai-crm' ),
		__( 'A chat bubble on every page of your website. Messages arrive in Messages. It never shows on your client portal or at checkout.', 'mankai-crm' ),
		array(
			mankai_settings_n_row(
				array(
					'label' => __( 'Greeting', 'mankai-crm' ),
					'hint'  => __( 'The first thing visitors read when they open the chat.', 'mankai-crm' ),
					'for'   => 'cp-conv-greeting',
					'stack' => true,
				),
				array(
					mankai_settings_n_input(
						array(
							'id'          => 'cp-conv-greeting',
							'name'        => 'widget_greeting',
							'value'       => (string) ( $s['widget_greeting'] ?? '' ),
							'placeholder' => __( 'Hi! Send a message and we’ll get back to you.', 'mankai-crm' ),
						)
					),
				)
			),
			mankai_conv_n_color_row( $s ),
		)
	);
}

/**
 * The chat bubble's colour: the shared colour field (swatch, hex box, Reset). Empty is the charcoal default.
 *
 * @param array<string,mixed> $s Chat settings.
 * @return array<string,mixed> A row node.
 */
function mankai_conv_n_color_row( array $s ) {
	return mankai_settings_n_row(
		array(
			'label' => __( 'Chat bubble colour', 'mankai-crm' ),
			'hint'  => __( 'The colour of the round button. The icon and words turn white or black to stay readable.', 'mankai-crm' ),
			'for'   => 'cp-conv-widget-color',
		),
		array(
			mankai_settings_n_color(
				array(
					'id'      => 'cp-conv-widget-color',
					'name'    => 'widget_color',
					'value'   => mankai_conv_widget_color( $s ),
					'default' => mankai_conv_widget_color_default(),
					'label'   => __( 'Chat bubble colour', 'mankai-crm' ),
				)
			),
		)
	);
}

/**
 * The away message's text box.
 *
 * @param array<string,mixed> $s Chat settings.
 * @return array<string,mixed> A row node.
 */
function mankai_conv_n_away_row( array $s ) {
	return mankai_settings_n_row(
		array(
			'label' => __( 'Message', 'mankai-crm' ),
			'for'   => 'cp-conv-away-message',
			'stack' => true,
		),
		array(
			mankai_settings_n_input(
				array(
					'type'        => 'textarea',
					'id'          => 'cp-conv-away-message',
					'name'        => 'away_message',
					'value'       => (string) ( $s['away_message'] ?? '' ),
					'placeholder' => __( 'We’re away right now. Leave a message and we’ll reply when we’re back.', 'mankai-crm' ),
					'rows'        => 3,
				)
			),
		)
	);
}

/**
 * The nudge's text and its delay.
 *
 * @param array<string,mixed> $s Chat settings.
 * @return array<int,array<string,mixed>> Two row nodes.
 */
function mankai_conv_n_nudge_rows( array $s ) {
	return array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Nudge text', 'mankai-crm' ),
				'for'   => 'cp-conv-nudge-message',
				'stack' => true,
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => 'cp-conv-nudge-message',
						'name'        => 'nudge_message',
						'value'       => (string) ( $s['nudge_message'] ?? '' ),
						'placeholder' => __( 'Hi there! Any questions?', 'mankai-crm' ),
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'Show it after', 'mankai-crm' ),
				'for'   => 'cp-conv-nudge-delay',
			),
			array(
				mankai_settings_n_input(
					array(
						'type'        => 'number',
						'id'          => 'cp-conv-nudge-delay',
						'name'        => 'nudge_delay',
						'value'       => (string) absint( $s['nudge_delay'] ?? 12 ),
						'placeholder' => '12',
						'suffix'      => __( 'seconds', 'mankai-crm' ),
						'size'        => 'short',
						'attrs'       => array(
							'min'  => 3,
							'max'  => 600,
							'step' => 1,
						),
					)
				),
			)
		),
	);
}

/**
 * The away message and the nudge as closed sections of the "More settings" card, each with its switch inside.
 *
 * @param array<string,mixed> $s Chat settings.
 * @return array<int,array<string,mixed>> Two section nodes.
 */
function mankai_conv_n_extra_folds( array $s ) {
	$folds = array(
		'away'  => array( __( 'Away message', 'mankai-crm' ), __( 'Shown outside your business hours (your weekly hours in Booking > Availability). Visitors can still write.', 'mankai-crm' ), __( 'Show an away message outside business hours', 'mankai-crm' ) ),
		'nudge' => array( __( 'Need-help nudge', 'mankai-crm' ), __( 'A small bubble that pops out of the chat after a few seconds. Closing it hides it for a week.', 'mankai-crm' ), __( 'Show a need-help nudge after a delay', 'mankai-crm' ) ),
	);
	$out   = array();
	foreach ( $folds as $key => $text ) {
		$out[] = mankai_gchat_n_fold(
			$text[0],
			$text[1],
			array_merge(
				array(
					mankai_settings_n_switch_row(
						$key . '_enabled',
						! empty( $s[ $key . '_enabled' ] ),
						$text[2],
						'',
						array(
							'id'  => 'cp-conv-opt-' . $key . '_enabled',
							'off' => null,
						)
					),
				),
				'away' === $key ? array( mankai_conv_n_away_row( $s ) ) : mankai_conv_n_nudge_rows( $s )
			),
			'away' === $key ? 'cp-gchat-fold--no-rule' : ''
		);
	}
	return $out;
}
