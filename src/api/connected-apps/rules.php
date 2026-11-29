<?php
/**
 * Settings > Connected apps: an app's own rules on its card (a mode for each area it may touch, which beats the
 * studio's choice under Settings > AI and apps), its limits, and where its events go (the web address, its signing
 * secret shown once, and its last deliveries).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows the card adds for an app's rules, limits and events.
 *
 * @param string              $base       The fields' name prefix.
 * @param string              $dom        The id prefix.
 * @param array<string,mixed> $connection The connection.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_apps_rules_rows( $base, $dom, array $connection ) {
	$rows   = array();
	$modes  = array( '' => __( 'As under AI and apps', 'mankai-crm' ) ) + mankai_api_modes();
	$labels = mankai_api_scope_areas();
	foreach ( mankai_api_apps_granted_areas( $connection ) as $area ) {
		$id     = $dom . '-mode-' . $area;
		$rows[] = mankai_settings_n_row(
			array(
				/* translators: %s: an area, such as "Messages and email". */
				'label' => sprintf( __( '%s: on its own', 'mankai-crm' ), $labels[ $area ] ?? $area ),
				'for'   => $id,
			),
			array(
				mankai_settings_n_select(
					array(
						'id'      => $id,
						'name'    => $base . '[modes][' . $area . ']',
						'value'   => (string) ( $connection['modes'][ $area ] ?? '' ),
						'options' => $modes,
					)
				),
			)
		);
	}
	return array_merge( $rows, mankai_api_apps_limit_rows( $base, $dom, $connection ), mankai_api_apps_webhook_rows( $base, $dom, $connection ) );
}

/**
 * The areas a connection may touch at all, in the page's order.
 *
 * @param array<string,mixed> $connection The connection.
 * @return string[]
 */
function mankai_api_apps_granted_areas( array $connection ) {
	$granted = array();
	foreach ( (array) $connection['scopes'] as $scope ) {
		$granted[ (string) strtok( (string) $scope, '.' ) ] = true;
	}
	return array_values( array_intersect( array_keys( mankai_api_scope_areas() ), array_keys( $granted ) ) );
}

/**
 * The limit boxes.
 *
 * @param string              $base       The fields' name prefix.
 * @param string              $dom        The id prefix.
 * @param array<string,mixed> $connection The connection.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_apps_limit_rows( $base, $dom, array $connection ) {
	$now    = mankai_api_limits_for( $connection );
	$labels = array(
		'changes_hour' => __( 'Changes an hour', 'mankai-crm' ),
		'changes_day'  => __( 'Changes a day', 'mankai-crm' ),
		'client_hour'  => __( 'Messages to clients an hour', 'mankai-crm' ),
		'client_day'   => __( 'Messages to clients a day', 'mankai-crm' ),
	);
	$rows   = array();
	foreach ( $labels as $key => $label ) {
		$id     = $dom . '-limit-' . str_replace( '_', '-', $key );
		$rows[] = mankai_settings_n_row(
			array(
				'label' => $label,
				'hint'  => 'changes_hour' === $key ? __( 'Past a limit, the app is told to wait. 0 means none.', 'mankai-crm' ) : '',
				'for'   => $id,
			),
			array(
				mankai_settings_n_input(
					array(
						'id'    => $id,
						'type'  => 'number',
						'name'  => $base . '[limits][' . $key . ']',
						'value' => (string) $now[ $key ],
						'size'  => 'short',
						'attrs' => array(
							'min' => '0',
							'max' => '100000',
						),
					)
				),
			)
		);
	}
	return $rows;
}

/**
 * The events rows: the web address, a new secret shown once, and the last deliveries.
 *
 * @param string              $base       The fields' name prefix.
 * @param string              $dom        The id prefix.
 * @param array<string,mixed> $connection The connection.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_apps_webhook_rows( $base, $dom, array $connection ) {
	$rows   = array(
		mankai_settings_n_row(
			array(
				'label' => __( 'Send its events to', 'mankai-crm' ),
				'hint'  => __( 'An https address. Mankai posts what happens in the areas it may see, signed with a secret. Empty: nothing is sent.', 'mankai-crm' ),
				'for'   => $dom . '-webhook',
			),
			array(
				mankai_settings_n_input(
					array(
						'id'          => $dom . '-webhook',
						'type'        => 'url',
						'name'        => $base . '[webhook_url]',
						'value'       => (string) $connection['webhook_url'],
						'placeholder' => 'https://',
						'attrs'       => array( 'maxlength' => '500' ),
					)
				),
			)
		),
	);
	$secret = mankai_api_apps_new_secret( (string) $connection['id'] );
	if ( '' !== $secret ) {
		$rows[] = mankai_api_apps_live( mankai_settings_n_row( array( 'stack' => true ), array( mankai_settings_n_notice( __( 'Copy this signing secret now. It is shown once; saving a new address makes a new one.', 'mankai-crm' ), 'warn' ) ) ) );
		$rows[] = mankai_api_apps_live( mankai_api_apps_copy_row( __( 'Signing secret', 'mankai-crm' ), $dom . '-secret', $secret ) );
	}
	$problem = mankai_api_apps_webhook_problem( (string) $connection['id'] );
	if ( '' !== $problem ) {
		$rows[] = mankai_api_apps_live( mankai_settings_n_row( array( 'stack' => true ), array( mankai_settings_n_notice( $problem, 'danger' ) ) ) );
	}
	$log = mankai_api_apps_delivery_lines( (string) $connection['id'] );
	if ( $log ) {
		$rows[] = mankai_api_apps_live( mankai_settings_n_row( array( 'label' => __( 'Last deliveries', 'mankai-crm' ) ), $log ) );
	}
	return $rows;
}

/**
 * The connection's last five deliveries, one line each.
 *
 * @param string $id The connection's id.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_apps_delivery_lines( $id ) {
	$words = array(
		'delivered' => __( 'delivered', 'mankai-crm' ),
		'retrying'  => __( 'will try again', 'mankai-crm' ),
		'failed'    => __( 'failed', 'mankai-crm' ),
	);
	$lines = array();
	foreach ( array_slice( (array) ( mankai_api_webhook_log()[ $id ] ?? array() ), 0, 5 ) as $row ) {
		$lines[] = mankai_settings_n_el(
			'p',
			array( 'class' => 'cps-field-status' . ( 'delivered' === ( $row['outcome'] ?? '' ) ? ' is-ok' : ( 'failed' === ( $row['outcome'] ?? '' ) ? ' is-error' : '' ) ) ),
			/* translators: 1: an event, such as "gallery.delivered", 2: what happened, 3: the answer's code, 4: when. */
			array( sprintf( __( '%1$s: %2$s (%3$s), %4$s', 'mankai-crm' ), (string) ( $row['event'] ?? '' ), $words[ $row['outcome'] ?? '' ] ?? '', (string) ( $row['code'] ?? '' ), wp_date( 'Y-m-d H:i', (int) ( $row['at'] ?? 0 ) ) ) )
		);
	}
	return $lines;
}

/**
 * Save an app's own rules and limits into the connection (before it is saved), from its posted fields.
 *
 * @param array<string,mixed> $connection The connection.
 * @param array<string,mixed> $fields     Its posted fields.
 * @return array<string,mixed> The connection, changed.
 */
function mankai_api_apps_posted_rules( array $connection, array $fields ) {
	if ( isset( $fields['modes'] ) && is_array( $fields['modes'] ) ) {
		$modes = array();
		foreach ( $fields['modes'] as $area => $mode ) {
			$modes[ sanitize_key( (string) $area ) ] = sanitize_key( (string) $mode );
		}
		$connection['modes'] = mankai_api_clean_modes( array_intersect_key( $modes, mankai_api_scope_areas() ) + array_diff_key( (array) $connection['modes'], mankai_api_scope_areas() ) );
	}
	if ( isset( $fields['limits'] ) && is_array( $fields['limits'] ) ) {
		$limits = mankai_api_clean_limits( $fields['limits'], mankai_api_limits_for( $connection ) );
		// Kept only where the studio differs from the defaults, so a later change to a default reaches this app.
		$connection['limits'] = array_diff_assoc( $limits, mankai_api_default_limits() );
	}
	return $connection;
}

/**
 * Save an app's web address (after the connection is saved): a new one gets a new secret, shown once; a bad one is
 * refused and said on the page.
 *
 * @param array<string,mixed> $connection The connection as saved.
 * @param array<string,mixed> $fields     Its posted fields.
 * @return void
 */
function mankai_api_apps_save_webhook( array $connection, array $fields ) {
	if ( ! array_key_exists( 'webhook_url', $fields ) || trim( (string) $fields['webhook_url'] ) === (string) $connection['webhook_url'] ) {
		return;
	}
	$set = mankai_api_webhook_set( $connection, sanitize_text_field( (string) $fields['webhook_url'] ) );
	if ( is_wp_error( $set ) ) {
		mankai_api_apps_once( 'problem', (string) $connection['id'], $set->get_error_message() );
	} elseif ( '' !== $set['secret'] ) {
		mankai_api_apps_once( 'secret', (string) $connection['id'], $set['secret'] );
	}
}

/**
 * Something to show once on the next look at the page, for the person saving (five minutes at most), or read it back
 * (kept for the rest of this request, as the browser-drawn page builds its nodes more than once).
 *
 * @param string      $kind  `secret` or `problem`.
 * @param string      $id    The connection's id.
 * @param string|null $value What to show, or null to read.
 * @return string
 */
function mankai_api_apps_once( $kind, $id, $value = null ) {
	static $seen = array();
	$name        = 'mankai_api_once_' . sanitize_key( $kind ) . '_' . get_current_user_id();
	if ( null !== $value ) {
		if ( isset( $seen[ $name ] ) ) {
			// This request built the page before saving (the browser-drawn page): it shows it again in its answer, so
			// nothing waits for a next look.
			$seen[ $name ][ $id ] = (string) $value;
			return (string) $value;
		}
		$all        = get_transient( $name );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = (string) $value;
		set_transient( $name, $all, 5 * MINUTE_IN_SECONDS );
		return (string) $value;
	}
	if ( ! isset( $seen[ $name ] ) ) {
		$stored        = get_transient( $name );
		$seen[ $name ] = is_array( $stored ) ? $stored : array();
		delete_transient( $name );
	}
	return (string) ( $seen[ $name ][ $id ] ?? '' );
}

/**
 * A signing secret made on the last save, to show once.
 *
 * @param string $id The connection's id.
 * @return string
 */
function mankai_api_apps_new_secret( $id ) {
	return mankai_api_apps_once( 'secret', $id );
}

/**
 * Why the last save refused an app's web address.
 *
 * @param string $id The connection's id.
 * @return string
 */
function mankai_api_apps_webhook_problem( $id ) {
	return mankai_api_apps_once( 'problem', $id );
}
