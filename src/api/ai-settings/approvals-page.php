<?php
/**
 * Settings > Approvals, as nodes: each draft waiting for the studio, with what it would do, the words the studio may
 * change, and a choice to send it or not (saved with the page's Save button, save.php). Below them, what was decided
 * in the last 30 days.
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
function mankai_api_approvals_nodes() {
	$waiting = mankai_api_approvals_waiting();
	$nodes   = array();
	if ( ! $waiting ) {
		$nodes[] = mankai_settings_n_card(
			'mankai-api-approvals',
			__( 'Approvals', 'mankai-crm' ),
			array(
				'desc' => __( 'Nothing is waiting. When a connected app or AI assistant wants to do something set to Ask first (such as messaging a client), it waits here until you send it.', 'mankai-crm' ),
				'icon' => 'check',
				'tone' => 'green',
			),
			array()
		);
	}
	foreach ( $waiting as $item ) {
		$nodes[] = mankai_api_approval_card( $item );
	}
	$recent = mankai_api_approvals_recent_card();
	if ( $recent ) {
		$nodes[] = $recent;
	}
	return $nodes;
}

/**
 * One waiting draft's card.
 *
 * @param array<string,mixed> $item The draft.
 * @return array<string,mixed>
 */
function mankai_api_approval_card( array $item ) {
	$id      = sanitize_key( (string) $item['id'] );
	$ability = mankai_api_ability( (string) $item['ability'] );
	$body    = array();
	foreach ( (array) $item['changes'] as $line ) {
		$body[] = mankai_settings_n_row( array( 'stack' => true ), array( mankai_settings_n_el( 'p', array(), array( (string) $line ) ) ) );
	}
	foreach ( null !== $ability ? (array) $ability['editable'] : array() as $field ) {
		$body[] = mankai_api_approval_edit_row( $id, (string) $field, $item, $ability );
	}
	$body[] = mankai_settings_n_row(
		array(
			'label' => __( 'Your choice', 'mankai-crm' ),
			'hint'  => __( 'Saved when you press Save. Send runs it as you, after checking again that you may.', 'mankai-crm' ),
			'for'   => 'mankai-api-decide-' . $id,
		),
		array(
			mankai_settings_n_select(
				array(
					'id'      => 'mankai-api-decide-' . $id,
					'name'    => 'mankai_api_decide[' . $id . '][decision]',
					'value'   => '',
					'options' => array(
						''        => __( 'Leave it waiting', 'mankai-crm' ),
						'send'    => __( 'Send it', 'mankai-crm' ),
						'decline' => __( 'Do not send it', 'mankai-crm' ),
					),
				)
			),
		)
	);
	return mankai_settings_n_card(
		'mankai-api-approval-' . $id,
		(string) $item['summary'],
		array(
			/* translators: 1: the connected app's name, 2: when it asked. */
			'desc' => sprintf( __( 'Drafted by %1$s on %2$s. Nothing has been sent or changed yet.', 'mankai-crm' ), (string) $item['app'], wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), (int) $item['created'] ) ),
			'icon' => 'chat',
			'tone' => 'amber',
		),
		$body
	);
}

/**
 * A row to change one of a draft's words before sending it.
 *
 * @param string              $id      The draft's id, cleaned.
 * @param string              $field   The input the studio may change.
 * @param array<string,mixed> $item    The draft.
 * @param array<string,mixed> $ability The ability.
 * @return array<string,mixed>
 */
function mankai_api_approval_edit_row( $id, $field, array $item, array $ability ) {
	$spec   = (array) ( $ability['input_schema']['properties'][ $field ] ?? array() );
	$long   = (int) ( $spec['maxLength'] ?? 0 ) > 200;
	$dom_id = 'mankai-api-edit-' . $id . '-' . sanitize_key( $field );
	$attrs  = array(
		'id'    => $dom_id,
		'name'  => 'mankai_api_decide[' . $id . '][edits][' . sanitize_key( $field ) . ']',
		'value' => (string) ( $item['input'][ $field ] ?? '' ),
		'type'  => $long ? 'textarea' : 'text',
	);
	if ( $long ) {
		$attrs['rows'] = 5;
	}
	return mankai_settings_n_row(
		array(
			'label' => ucfirst( str_replace( '_', ' ', $field ) ),
			'for'   => $dom_id,
			'stack' => $long,
		),
		array( mankai_settings_n_input( $attrs ) )
	);
}

/**
 * The words for a decided draft's outcome.
 *
 * @return array<string,string>
 */
function mankai_api_approval_outcomes() {
	return array(
		'sent'     => __( 'Sent', 'mankai-crm' ),
		'declined' => __( 'Not sent', 'mankai-crm' ),
		'expired'  => __( 'Expired', 'mankai-crm' ),
		'failed'   => __( 'Could not be done', 'mankai-crm' ),
	);
}

/**
 * What was decided lately, newest first (at most 20), or null when nothing was.
 *
 * @return array<string,mixed>|null
 */
function mankai_api_approvals_recent_card() {
	$outcomes = mankai_api_approval_outcomes();
	$rows     = array();
	foreach ( mankai_api_approvals() as $item ) {
		if ( ! isset( $outcomes[ $item['status'] ] ) || ! mankai_api_user_can_approve( $item ) ) {
			continue;
		}
		$who    = get_userdata( (int) $item['decided_by'] );
		$hint   = $who ? sprintf( /* translators: 1: the app, 2: who decided. */ __( 'Drafted by %1$s, decided by %2$s', 'mankai-crm' ), (string) $item['app'], $who->display_name ) : sprintf( /* translators: %s: the app. */ __( 'Drafted by %s', 'mankai-crm' ), (string) $item['app'] );
		$hint  .= '' !== (string) $item['note'] ? '. ' . (string) $item['note'] : '';
		$rows[] = mankai_settings_n_row(
			array(
				'label' => (string) $item['summary'],
				'hint'  => $hint,
			),
			array(
				mankai_settings_n_el(
                    'span',
                    array(
						'class' => trim(
                            'cps-field-status ' . ( array(
								'sent'   => 'is-ok',
								'failed' => 'is-error',
                            )[ $item['status'] ] ?? '' )
						),
                    ),
                    array( $outcomes[ $item['status'] ] )
                ),
            )
		);
		if ( count( $rows ) >= 20 ) {
			break;
		}
	}
	if ( ! $rows ) {
		return null;
	}
	return mankai_settings_n_card(
		'mankai-api-approvals-recent',
		__( 'Decided lately', 'mankai-crm' ),
		array(
			'desc' => __( 'The last 30 days. The activity log keeps the full record.', 'mankai-crm' ),
			'icon' => 'clock',
			'tone' => 'slate',
		),
		$rows
	);
}
