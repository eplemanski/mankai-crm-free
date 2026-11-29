<?php
/**
 * Settings > AI and apps, as nodes (src/shell/settings-nodes.php): the pause switch, the emails, a mode for each
 * area, a mode for each action that changes something, and what no setting opens.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_ai_nodes() {
	$permissions = mankai_api_permissions();
	return array(
		mankai_api_ai_main_card( $permissions ),
		mankai_api_ai_areas_card( $permissions ),
		mankai_api_ai_actions_card( $permissions ),
		mankai_api_ai_never_card(),
	);
}

/**
 * The modes a dropdown offers, after a first choice that leaves it to the next setting.
 *
 * @param string $inherit What the first choice says.
 * @return array<string,string>
 */
function mankai_api_ai_mode_options( $inherit ) {
	return array( '' => (string) $inherit ) + mankai_api_modes();
}

/**
 * The first card: the pause switch and the emails.
 *
 * @param array<string,mixed> $permissions The studio's permissions.
 * @return array<string,mixed>
 */
function mankai_api_ai_main_card( array $permissions ) {
	$waiting = count( mankai_api_approvals_waiting() );
	$body    = array(
		mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'name'  => 'mankai_api_perm[present]',
				'value' => '1',
			)
		),
		mankai_settings_n_switch_row( 'mankai_api_perm[paused]', $permissions['paused'], __( 'Pause every app', 'mankai-crm' ), __( 'On: no connected app or AI assistant can see or do anything until you turn this off. Your own work in Mankai is not affected.', 'mankai-crm' ), array( 'id' => 'mankai-api-paused' ) ),
		mankai_settings_n_switch_row( 'mankai_api_perm[emails]', $permissions['emails'], __( 'Email me', 'mankai-crm' ), __( 'When something waits for your approval (at most one email an hour) and when a new app asks to connect.', 'mankai-crm' ), array( 'id' => 'mankai-api-emails' ) ),
	);
	if ( $waiting > 0 ) {
		$row = mankai_settings_n_row(
			array( 'stack' => true ),
			/* translators: %d: how many drafts wait. */
			array( mankai_settings_n_notice( sprintf( _n( '%d draft is waiting for your approval under Settings > Approvals.', '%d drafts are waiting for your approval under Settings > Approvals.', $waiting, 'mankai-crm' ), $waiting ), 'warn' ) )
		);
		// Drafts arrive while the page is open: the browser-drawn page leaves this row out of its version (settings-nodes.php).
		$row['live'] = true;
		$body[]      = $row;
	}
	return mankai_settings_n_card(
		'mankai-api-ai',
		__( 'AI and apps', 'mankai-crm' ),
		array(
			'desc' => __( 'What connected apps and AI assistants may do on their own. Automatic: it just happens, and the activity log says so. Ask first: it waits under Settings > Approvals until you send it. Off: never. Each app can be set apart under Settings > Connected apps.', 'mankai-crm' ),
			'icon' => 'lock',
			'tone' => 'violet',
		),
		$body
	);
}

/**
 * The areas card: one dropdown per area.
 *
 * @param array<string,mixed> $permissions The studio's permissions.
 * @return array<string,mixed>
 */
function mankai_api_ai_areas_card( array $permissions ) {
	$body = array();
	foreach ( mankai_api_scope_areas() as $area => $label ) {
		$id     = 'mankai-api-mode-' . $area;
		$body[] = mankai_settings_n_row(
			array(
				'label' => $label,
				'for'   => $id,
			),
			array(
				mankai_settings_n_select(
					array(
						'id'      => $id,
						'name'    => 'mankai_api_perm[areas][' . $area . ']',
						'value'   => (string) ( $permissions['areas'][ $area ] ?? '' ),
						'options' => mankai_api_ai_mode_options( __( 'Standard', 'mankai-crm' ) ),
					)
				),
			)
		);
	}
	return mankai_settings_n_card(
		'mankai-api-ai-areas',
		__( 'By area', 'mankai-crm' ),
		array(
			'desc' => __( 'Standard: seeing and changing things is Automatic, and anything that reaches a client (an email, a message, a reminder) asks first.', 'mankai-crm' ),
			'icon' => 'layers',
			'tone' => 'blue',
		),
		$body
	);
}

/**
 * The actions card: one dropdown for each ability that changes something.
 *
 * @param array<string,mixed> $permissions The studio's permissions.
 * @return array<string,mixed>
 */
function mankai_api_ai_actions_card( array $permissions ) {
	$body = array();
	foreach ( mankai_api_abilities() as $name => $ability ) {
		if ( 'read' === $ability['risk'] ) {
			continue;
		}
		$id     = 'mankai-api-mode-' . sanitize_html_class( str_replace( '.', '-', $name ) );
		$body[] = mankai_settings_n_row(
			array(
				'label' => $ability['label'],
				'hint'  => mankai_api_ai_action_hint( $ability ),
				'for'   => $id,
			),
			array(
				mankai_settings_n_select(
					array(
						'id'      => $id,
						'name'    => 'mankai_api_perm[abilities][' . $name . ']',
						'value'   => (string) ( $permissions['abilities'][ $name ] ?? '' ),
						'options' => mankai_api_ai_mode_options( __( 'As its area', 'mankai-crm' ) ),
					)
				),
			)
		);
	}
	return mankai_settings_n_card(
		'mankai-api-ai-actions',
		__( 'Each action', 'mankai-crm' ),
		array(
			'desc' => __( 'Set one action apart from its area, such as letting reminders go out on their own while messages still ask first.', 'mankai-crm' ),
			'icon' => 'list',
			'tone' => 'teal',
		),
		$body
	);
}

/**
 * One action's hint: what it touches, and whether AI may ever do it.
 *
 * @param array<string,mixed> $ability The ability.
 * @return string
 */
function mankai_api_ai_action_hint( array $ability ) {
	if ( mankai_api_hard_blocked_for_ai( $ability ) ) {
		return __( 'Outside services only: AI assistants never do this, whatever you choose.', 'mankai-crm' );
	}
	return 'sends-to-clients' === $ability['risk']
		? __( 'Reaches a client. Standard: asks first.', 'mankai-crm' )
		: __( 'Changes something only your studio sees. Standard: Automatic.', 'mankai-crm' );
}

/**
 * What no setting opens.
 *
 * @return array<string,mixed>
 */
function mankai_api_ai_never_card() {
	$lines = array(
		__( 'AI assistants never move money, refund, change an amount or delete anything.', 'mankai-crm' ),
		__( 'No app can change staff, roles, keys, these settings or your licence.', 'mankai-crm' ),
		__( 'No app ever sees a password or card details.', 'mankai-crm' ),
		__( 'A client you keep away from AI (on their page) is never shown to an AI assistant.', 'mankai-crm' ),
		__( 'Every app keeps to limits: 100 changes an hour and 10 messages to clients an hour, unless you change them for that app.', 'mankai-crm' ),
	);
	$kids  = array();
	foreach ( $lines as $line ) {
		$kids[] = mankai_settings_n_el( 'p', array(), array( $line ) );
	}
	return mankai_settings_n_card(
		'mankai-api-ai-never',
		__( 'Always, whatever you choose', 'mankai-crm' ),
		array(
			'icon' => 'shield',
			'tone' => 'slate',
		),
		array( mankai_settings_n_row( array( 'stack' => true ), $kids ) )
	);
}
