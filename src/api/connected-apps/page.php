<?php
/**
 * Settings > Connected apps, as nodes (src/shell/settings-nodes.php): what the PHP page prints and the browser draws.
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
function mankai_api_apps_nodes() {
	$nodes = array( mankai_api_apps_intro_card() );
	foreach ( mankai_api_connections() as $connection ) {
		$nodes[] = mankai_api_apps_connection_card( $connection );
	}
	$nodes[] = mankai_api_apps_new_card();
	return $nodes;
}

/**
 * The first card: what this page is, and a new key when one was just made.
 *
 * @return array<string,mixed>
 */
function mankai_api_apps_intro_card() {
	$body = array(
		mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'name'  => 'mankai_api_new[present]',
				'value' => '1',
			)
		),
	);
	$made = mankai_api_apps_new_key();
	if ( null !== $made ) {
		$body[] = mankai_api_apps_live(
			mankai_settings_n_row(
				array( 'stack' => true ),
				array( mankai_settings_n_notice( __( 'Copy this key now. It is shown once; if it is lost, remove the app and add it again.', 'mankai-crm' ), 'warn' ) )
			)
		);
		$body[] = mankai_api_apps_live( mankai_api_apps_copy_row( __( 'Key', 'mankai-crm' ), 'mankai-api-new-key', $made['password'] ) );
		$body[] = mankai_api_apps_live( mankai_api_apps_copy_row( __( 'User name', 'mankai-crm' ), 'mankai-api-new-user', $made['login'] ) );
		$body[] = mankai_api_apps_live( mankai_api_apps_copy_row( __( 'Address', 'mankai-crm' ), 'mankai-api-new-url', rest_url( 'mankai-crm/v2/' ) ) );
	}
	if ( ! mankai_api_apps_keys_available() ) {
		$body[] = mankai_settings_n_row(
			array( 'stack' => true ),
			array( mankai_settings_n_notice( __( 'This site cannot make keys yet: WordPress only allows them on a site with HTTPS. Add-ons on this site work without one.', 'mankai-crm' ), 'warn' ) )
		);
	}
	return mankai_settings_n_card(
		'mankai-api-apps',
		__( 'Connected apps', 'mankai-crm' ),
		array(
			'desc' => __( 'Add-ons, outside services and AI assistants that work with your studio through the Mankai API. Each one only sees and changes what you allow here, and never more than the person it acts as. AI assistants never touch money or delete anything, and nothing an app sends reaches a client unless you allow it.', 'mankai-crm' ),
			'icon' => 'link',
			'tone' => 'violet',
		),
		$body
	);
}

/**
 * A row with a value to copy.
 *
 * @param string $label Its label.
 * @param string $id    Its box's id.
 * @param string $value The value.
 * @return array<string,mixed>
 */
function mankai_api_apps_copy_row( $label, $id, $value ) {
	return mankai_settings_n_row(
		array(
			'label' => $label,
			'for'   => $id,
		),
		array(
			mankai_settings_n_copy(
				array(
					'id'    => $id,
					'value' => $value,
					'mono'  => true,
				)
			),
		)
	);
}

/**
 * Mark a node as one that changes by itself while the page is open (a key shown once, how long ago the app was used,
 * its last deliveries): the browser-drawn page leaves it out of the page's version, so the next save is not refused
 * as stale because it changed.
 *
 * @param array<string,mixed> $node The node.
 * @return array<string,mixed>
 */
function mankai_api_apps_live( array $node ) {
	$node['live'] = true;
	return $node;
}

/**
 * Whether this site can make keys (WordPress's application passwords).
 *
 * @return bool
 */
function mankai_api_apps_keys_available() {
	return function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
}

/**
 * One connection's card.
 *
 * @param array<string,mixed> $connection The connection.
 * @return array<string,mixed>
 */
function mankai_api_apps_connection_card( array $connection ) {
	$id     = $connection['id'];
	$base   = 'mankai_api_conn[' . $id . ']';
	$dom    = 'mankai-api-' . sanitize_html_class( $id );
	$body   = array(
		mankai_settings_n_el(
			'input',
			array(
				'type'  => 'hidden',
				'name'  => $base . '[present]',
				'value' => '1',
			)
		),
	);
	$body[] = mankai_api_apps_last_used_row( $connection );
	foreach ( mankai_api_apps_areas_for( $connection ) as $area => $label ) {
		$body[] = mankai_api_apps_area_row( $base, $dom, $area, $label, $connection['scopes'] );
	}
	$body   = array_merge( $body, mankai_api_apps_rules_rows( $base, $dom, $connection ) );
	$body[] = mankai_settings_n_switch_row(
        $base . '[remove]',
        false,
        __( 'Remove this app', 'mankai-crm' ),
        __( 'When you save, it is removed and its key stops working.', 'mankai-crm' ),
        array(
			'id'   => $dom . '-remove',
			'tone' => 'danger',
        )
    );
	$on     = mankai_settings_n_switch(
		$base . '[active]',
		'active' === $connection['status'],
		array(
			'id'    => $dom . '-active',
			'label' => 'pending' === $connection['status'] ? __( 'Approve', 'mankai-crm' ) : __( 'On', 'mankai-crm' ),
		)
	);
	return mankai_settings_n_card(
		$dom,
		'' !== $connection['name'] ? $connection['name'] : __( 'Unnamed app', 'mankai-crm' ),
		array(
			'desc' => mankai_api_apps_connection_line( $connection ),
			'icon' => 'addon' === $connection['kind'] ? 'layers' : ( 'assistant' === $connection['kind'] ? 'chat' : 'link' ),
			'tone' => 'pending' === $connection['status'] ? 'amber' : ( 'paused' === $connection['status'] ? 'slate' : 'green' ),
		),
		$body,
		array( $on )
	);
}

/**
 * When the app last did something.
 *
 * @param array<string,mixed> $connection The connection.
 * @return array<string,mixed>
 */
function mankai_api_apps_last_used_row( array $connection ) {
	$used = $connection['last_used']
		/* translators: %s: how long ago, such as "3 hours". */
		? sprintf( __( '%s ago', 'mankai-crm' ), human_time_diff( $connection['last_used'] ) )
		: __( 'Not used yet', 'mankai-crm' );
	return mankai_api_apps_live( mankai_settings_n_row( array( 'label' => __( 'Last used', 'mankai-crm' ) ), array( mankai_settings_n_el( 'p', array( 'class' => 'cps-field-status' ), array( $used ) ) ) ) );
}

/**
 * One line about a connection: what kind it is, how it stands, what it asked for.
 *
 * @param array<string,mixed> $connection The connection.
 * @return string
 */
function mankai_api_apps_connection_line( array $connection ) {
	$kinds  = array(
		'addon'     => __( 'Add-on on this site', 'mankai-crm' ),
		'service'   => __( 'Outside service', 'mankai-crm' ),
		'assistant' => __( 'AI assistant', 'mankai-crm' ),
	);
	$states = array(
		'pending' => __( 'asking to connect: turn on Approve and choose what it may touch', 'mankai-crm' ),
		'active'  => __( 'on', 'mankai-crm' ),
		'paused'  => __( 'paused', 'mankai-crm' ),
	);
	$line   = $kinds[ $connection['kind'] ] . ', ' . $states[ $connection['status'] ] . '.';
	$scopes = $connection['scopes'];
	// A write permission already covers seeing the same area.
	$asked = array_filter(
		$connection['requested'],
		static function ( $scope ) use ( $scopes ) {
			return ! mankai_api_scopes_cover( $scopes, $scope );
		}
	);
	if ( $asked ) {
		/* translators: %s: permissions, such as "Clients and leads: see". */
		$line .= ' ' . sprintf( __( 'It also asks for: %s.', 'mankai-crm' ), implode( '; ', array_map( 'mankai_api_scope_label', $asked ) ) );
	}
	return $line;
}

/**
 * The areas a connection's card offers: every area, except for an add-on, which is offered what it asked for and what
 * it has.
 *
 * @param array<string,mixed> $connection The connection.
 * @return array<string,string> Area => label.
 */
function mankai_api_apps_areas_for( array $connection ) {
	$areas = mankai_api_scope_areas();
	if ( 'addon' !== $connection['kind'] ) {
		return $areas;
	}
	$wanted = array();
	foreach ( array_merge( $connection['requested'], $connection['scopes'] ) as $scope ) {
		$wanted[ (string) strtok( $scope, '.' ) ] = true;
	}
	return array_intersect_key( $areas, $wanted );
}

/**
 * One area's row: nothing, see, or see and change.
 *
 * @param string   $base   The fields' name prefix.
 * @param string   $dom    The id prefix.
 * @param string   $area   The area.
 * @param string   $label  Its label.
 * @param string[] $scopes Granted scopes.
 * @return array<string,mixed>
 */
function mankai_api_apps_area_row( $base, $dom, $area, $label, array $scopes ) {
	$options = array(
		''      => __( 'Nothing', 'mankai-crm' ),
		'read'  => __( 'See', 'mankai-crm' ),
		'write' => __( 'See and change', 'mankai-crm' ),
	);
	if ( ! mankai_api_is_scope( $area . '.write' ) ) {
		unset( $options['write'] );
	}
	$value = in_array( $area . '.write', $scopes, true ) ? 'write' : ( in_array( $area . '.read', $scopes, true ) ? 'read' : '' );
	$id    = $dom . '-area-' . $area;
	return mankai_settings_n_row(
		array(
			'label' => $label,
			'for'   => $id,
		),
		array(
			mankai_settings_n_select(
				array(
					'id'      => $id,
					'name'    => $base . '[areas][' . $area . ']',
					'value'   => $value,
					'options' => $options,
				)
			),
		)
	);
}

/**
 * The card that adds an outside service or AI assistant, with a new key.
 *
 * @return array<string,mixed>
 */
function mankai_api_apps_new_card() {
	$body = array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Name', 'mankai-crm' ),
				'hint'  => __( 'So you know it later, such as "Claude" or "My booking sheet".', 'mankai-crm' ),
				'for'   => 'mankai-api-new-name',
			),
			array(
				mankai_settings_n_input(
					array(
						'id'    => 'mankai-api-new-name',
						'name'  => 'mankai_api_new[name]',
						'attrs' => array( 'maxlength' => '60' ),
					)
				),
			)
		),
		mankai_settings_n_row(
			array(
				'label' => __( 'What it is', 'mankai-crm' ),
				'for'   => 'mankai-api-new-kind',
			),
			array(
				mankai_settings_n_select(
					array(
						'id'      => 'mankai-api-new-kind',
						'name'    => 'mankai_api_new[kind]',
						'value'   => 'assistant',
						'options' => array(
							'assistant' => __( 'An AI assistant', 'mankai-crm' ),
							'service'   => __( 'Another service or app', 'mankai-crm' ),
						),
					)
				),
			)
		),
	);
	foreach ( mankai_api_scope_areas() as $area => $label ) {
		$body[] = mankai_api_apps_area_row( 'mankai_api_new', 'mankai-api-new', $area, $label, array() );
	}
	return mankai_settings_n_card(
		'mankai-api-new',
		__( 'Add an app', 'mankai-crm' ),
		array(
			'desc' => __( 'Gives a new app a key that acts as you. Type its name, choose what it may touch, and save: the key is shown once at the top of this page.', 'mankai-crm' ),
			'icon' => 'lock',
			'tone' => 'blue',
		),
		$body
	);
}
