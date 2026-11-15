<?php
/**
 * Resource `workflows`, its other pages and the paid module's controls: a system workflow's summary and a custom
 * workflow's (what the free plugin draws of a builder address, workflows-page.php, system-view.php and
 * custom-view.php), and the controls a paid module adds to the list, read from the filter
 * `mankai_app_workflows_actions` and cleaned here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the free plugin draws of a builder address: a system workflow's read-only summary, a custom workflow's, or, for
 * a new workflow or one that is gone, the list (mankai_portal_admin_workflows_render_detail()).
 *
 * @param string $edit_id The workflow id asked for ('' for a new one).
 * @return array<string,mixed>
 */
function mankai_app_workflows_detail_answer( $edit_id ) {
	$workflow = '' !== $edit_id ? mankai_portal_wf_get( $edit_id ) : null;
	$back     = mankai_app_url( mankai_admin_portal_url( 'workflows' ) );
	if ( $workflow && ! empty( $workflow['_system'] ) ) {
		$p = mankai_portal_workflows_system_view_parts( $workflow );
		return mankai_app_ok(
			array(
				'title'       => mankai_app_shown_text( $p['title'] ),
				'description' => mankai_app_shown_text( $p['description'] ),
				'starts'      => $p['starts'],
				'then'        => $p['then'],
			),
			array(
				'view'    => 'system',
				'back'    => $back,
				'version' => mankai_app_version_of( $p ),
			)
		);
	}
	if ( ! $workflow ) {
		// A new workflow, which needs the builder, or one that no longer exists: the list, as the page's redirect
		// (mankai_portal_wf_redirect_unopenable(), list-manage.php) sends them there.
		return mankai_app_workflows_list_answer( array() );
	}
	$p = mankai_portal_admin_workflows_custom_view_parts( $workflow );
	$m = mankai_portal_wf_row_manage_parts( $workflow );
	return mankai_app_ok(
		array(
			'title'       => mankai_app_shown_text( $p['title'] ),
			'description' => mankai_app_shown_text( $p['description'] ),
			'state'       => $p['state'],
			'starts'      => mankai_app_shown_text( $p['starts'] ),
			'then'        => $p['then'],
			'steps'       => array_map( 'mankai_app_shown_text', $p['steps'] ),
			'none'        => $p['none'],
			'toggle'      => array(
				'label' => $m['toggle']['label'],
				'url'   => mankai_app_url( $m['toggle']['url'] ),
			),
			'delete'      => array(
				'label'   => $m['delete']['label'],
				'url'     => mankai_app_url( $m['delete']['url'] ),
				'confirm' => mankai_portal_wf_delete_confirm_attrs(),
			),
		),
		array(
			'view'    => 'custom',
			'back'    => $back,
			'version' => mankai_app_version_of( $p ),
		)
	);
}

/**
 * One control a module asked for, cleaned: a key, a label, a look, and either an address or "run the row action".
 *
 * @param mixed $raw What the filter gave for the control.
 * @return array<string,mixed>|null
 */
function mankai_app_workflows_clean_action( $raw ) {
	if ( ! is_array( $raw ) || '' === sanitize_key( (string) ( $raw['key'] ?? '' ) ) || '' === (string) ( $raw['label'] ?? '' ) ) {
		return null;
	}
	$url     = mankai_app_url( (string) ( $raw['url'] ?? '' ) );
	$confirm = $raw['confirm'] ?? null;
	return array(
		'key'     => sanitize_key( (string) $raw['key'] ),
		'label'   => (string) $raw['label'],
		'short'   => (string) ( $raw['short'] ?? '' ),
		'variant' => in_array( $raw['variant'] ?? '', array( 'primary', 'secondary', 'danger' ), true ) ? (string) $raw['variant'] : 'secondary',
		'url'     => $url,
		'class'   => implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', (string) ( $raw['class'] ?? '' ) ) ) ) ),
		'op'      => ! empty( $raw['run'] ),
		'confirm' => is_array( $confirm ) ? array(
			'title'   => (string) ( $confirm['title'] ?? '' ),
			'message' => (string) ( $confirm['message'] ?? '' ),
			'ok'      => (string) ( $confirm['ok'] ?? '' ),
		) : null,
	);
}

/**
 * The controls a paid module adds to the list: New workflow in the bar, and, on a custom workflow's row, controls
 * before and after Run history. Free code names no module and asks no licence: the filter's answer is all there is.
 *
 * @param array<int,array<string,mixed>> $workflows The custom workflows on the page.
 * @return array{bar:array<int,array<string,mixed>>,rows:array<string,array{before:array,after:array}>}
 */
function mankai_app_workflows_paid_actions( array $workflows ) {
	/**
	 * The controls a paid module adds to the Workflows list (the browser-drawn list; the PHP list has the actions
	 * `mankai_portal_wf_list_bar_actions` and `mankai_portal_wf_list_row_actions_before` / `_after`).
	 *
	 * @param array<string,mixed>            $actions   Empty until a module answers: `bar` (a list of controls) and `rows`
	 *                                                  (workflow id => `before` and `after`, each a list of controls). A control:
	 *                                                  `key`, `label`, `short` (bar only), `variant` (primary, secondary or
	 *                                                  danger), `url` (the control's link; a page load), `run` (true: a press runs
	 *                                                  the row action `key` instead of following the link) and `confirm`
	 *                                                  (`title`, `message`, `ok`) where it asks first.
	 * @param array<int,array<string,mixed>> $workflows The custom workflows on the page.
	 */
	$raw = apply_filters( 'mankai_app_workflows_actions', array(), $workflows );
	$raw = is_array( $raw ) ? $raw : array();
	$out = array(
		'bar'  => array(),
		'rows' => array(),
	);
	foreach ( (array) ( $raw['bar'] ?? array() ) as $control ) {
		$control = mankai_app_workflows_clean_action( $control );
		if ( null !== $control && '' !== $control['url'] ) {
			$out['bar'][] = $control;
		}
	}
	foreach ( (array) ( $raw['rows'] ?? array() ) as $id => $places ) {
		$cell = array(
			'before' => array(),
			'after'  => array(),
		);
		foreach ( array_keys( $cell ) as $place ) {
			foreach ( (array) ( $places[ $place ] ?? array() ) as $control ) {
				$control = mankai_app_workflows_clean_action( $control );
				if ( null !== $control ) {
					$cell[ $place ][] = $control;
				}
			}
		}
		$out['rows'][ (string) $id ] = $cell;
	}
	return $out;
}
