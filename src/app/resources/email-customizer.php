<?php
/**
 * Resource `email-customizer`: the Emails list (route `email-customizer`, src/features/email-customizer/renderer.php)
 * as data.
 *
 * `list` reads through the page's own functions (list-data.php, list-filters.php, list-rows.php), so the types, the
 * Enabled filter and its counts, the search, the tabs, the words of the empty states and the pages are the page's for the
 * same address. Its arguments are the page's address arguments (ec_tab, cp_ec_enabled, cp_ec_search, cp_ec_page) and the
 * remembered view applies as on the page. What the add-on that edits emails adds arrives as data: the New email
 * template and Email design addresses (the mankai_portal_email_customizer_list_urls filter) and each row's buttons (the
 * mankai_portal_email_customizer_row_links filter), both only where emails can be edited.
 *
 * The write is the page's own: `toggle` switches one email through mankai_admin_portal_ec_set_enabled()
 * (src/features/email-customizer/switch-guard.php), the function the page's admin-ajax handler saves through, with its
 * refusals (an email that does not exist; off for one that is always sent). A write to an email carries that email's
 * `version` from its row; an older one answers `conflict` with the email as it now is.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';
require_once __DIR__ . '/email-customizer-strings.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/email-customizer/renderer.php' );
}

/**
 * Permission for every operation here: the page's and its handler's, whoever manages the studio.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_email_customizer_may( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The collection's version: every email as the list shows it, and whether emails can be edited.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_email_customizer_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( array( mankai_admin_portal_email_list_all_rows(), mankai_portal_email_editor_module_present() ) );
}

/**
 * An email's version: changes whenever what the list shows of its switch does.
 *
 * @param array<string,mixed> $row A row (mankai_admin_portal_email_list_rows()).
 * @return string
 */
function mankai_app_email_customizer_row_version( array $row ) {
	return mankai_app_version_of( array( (string) $row['key'], 'wp' === $row['toggle'], ! empty( $row['enabled'] ), (string) $row['locked'] ) );
}

/**
 * The buttons the add-on that edits emails puts on a row, as data.
 *
 * @param array<string,mixed> $row A row (mankai_admin_portal_email_list_rows()).
 * @return array<int,array<string,mixed>> Each: label, url, variant, confirm (title, message, ok) or null.
 */
function mankai_app_email_customizer_row_links( array $row ) {
	$links = array();
	/**
	 * The buttons on one row of the Emails list, as data. The add-on that edits emails answers it (Edit, and Delete
	 * on a studio email).
	 *
	 * @param array<int,array<string,mixed>> $links Links so far.
	 * @param array<string,mixed>            $row   The row: key, label, enabled, locked, subject and toggle (ec or wp).
	 */
	$found = (array) apply_filters( 'mankai_portal_email_customizer_row_links', $links, $row );
	$out   = array();
	foreach ( $found as $link ) {
		$link  = (array) $link;
		$ask   = isset( $link['confirm'] ) && is_array( $link['confirm'] ) ? $link['confirm'] : null;
		$out[] = array(
			'label'   => (string) ( $link['label'] ?? '' ),
			'url'     => mankai_app_url( (string) ( $link['url'] ?? '' ) ),
			'variant' => 'danger' === ( $link['variant'] ?? '' ) ? 'danger' : 'primary',
			'confirm' => null === $ask ? null : array(
				'title'   => (string) ( $ask['title'] ?? '' ),
				'message' => (string) ( $ask['message'] ?? '' ),
				'ok'      => (string) ( $ask['ok'] ?? '' ),
			),
		);
	}
	return $out;
}

/**
 * One email, as its row prints it.
 *
 * @param array<string,mixed> $row           A row (mankai_admin_portal_email_list_rows()).
 * @param bool                $can_customize Whether emails can be edited here (the Actions cell shows).
 * @return array<string,mixed>
 */
function mankai_app_shape_email_row( array $row, $can_customize ) {
	$key   = (string) $row['key'];
	$parts = array_map(
		static function ( $part ) {
			return array(
				'tag'  => (bool) $part['tag'],
				'text' => mankai_app_shown_text( $part['text'] ),
			);
		},
		mankai_admin_portal_email_list_subject_parts( (string) $row['subject'] )
	);
	return array(
		'key'          => $key,
		'wp'           => 'wp' === $row['toggle'],
		'version'      => mankai_app_email_customizer_row_version( $row ),
		'label'        => mankai_app_shown_text( $row['label'] ),
		'subject'      => $parts,
		'icon'         => array(
			'dashicon' => mankai_portal_admin_email_template_dashicon( $key ),
			'tone'     => mankai_portal_admin_email_template_icon_tone( $key ),
		),
		'enabled'      => ! empty( $row['enabled'] ),
		'locked'       => (string) $row['locked'],
		// "Sent by <add-on> now" on an email an add-on sends in Mankai's place (src/features/email-events/takeover.php).
		'taken'        => 'wp' !== $row['toggle'] && function_exists( 'mankai_email_takeover_note' ) ? mankai_email_takeover_note( $key ) : '',
		/* translators: %s: Email template name. */
		'switch_label' => sprintf( __( 'Enable email: %s', 'mankai-crm' ), (string) $row['label'] ),
		'actions'      => $can_customize ? mankai_app_email_customizer_row_links( $row ) : array(),
	);
}

/**
 * The page's filter args for a view (mankai_admin_portal_email_list() builds the same from its address).
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_email_customizer_view( array $args ) {
	$tab = (string) ( $args['ec_tab'] ?? 'system' );
	if ( ! array_key_exists( $tab, mankai_admin_portal_email_list_types() ) ) {
		$tab = 'system';
	}
	$enabled = (string) ( $args['cp_ec_enabled'] ?? '' );
	if ( ! in_array( $enabled, array( '', 'on', 'off' ), true ) ) {
		$enabled = '';
	}
	$base = mankai_admin_portal_url( 'email-customizer' );
	$all  = mankai_admin_portal_email_list_all_rows();
	$can  = mankai_portal_email_editor_module_present();
	$hide = mankai_admin_portal_email_list_custom_tab_hidden(
		array(
			'can_customize' => $can,
			'all_rows'      => $all,
		)
	);
	if ( 'custom' === $tab && $hide ) {
		$tab = 'system'; // The tab is not shown: nothing of the studio's own, nothing to make one with.
	}
	return array(
		'search_action'  => $base,
		'base_url'       => $base,
		'clear_list_url' => 'system' === $tab ? $base : add_query_arg( 'ec_tab', $tab, $base ),
		'search'         => (string) ( $args['cp_ec_search'] ?? '' ),
		'tab'            => $tab,
		'enabled'        => $enabled,
		'all_rows'       => $all,
		'can_customize'  => $can,
	);
}

/**
 * The type tabs as data for the kit's list tabs: each tab, its count as the page prints it and its address.
 *
 * @param array<string,mixed> $fa The view's filter args.
 * @return array<string,mixed> { tabs, counts, args }.
 */
function mankai_app_email_customizer_tabs( array $fa ) {
	list( $tabs, $counts, $args ) = mankai_admin_portal_email_list_tab_parts( $fa );
	$urls                         = array();
	$shown                        = array();
	foreach ( $counts as $type => $n ) {
		$urls[ $type ]  = mankai_app_url( add_query_arg( $args['param'], $type, $args['base_url'] ) );
		$shown[ $type ] = array(
			'raw'  => (int) $n,
			'text' => (string) number_format_i18n( (int) $n ),
		);
	}
	return array(
		'tabs'   => $tabs,
		'counts' => $shown,
		'args'   => array(
			'param'  => $args['param'],
			'active' => $args['active'],
			'urls'   => $urls,
			'label'  => $args['label'],
			'all'    => false,
		),
	);
}

/**
 * The list for a view, with what the page draws around it.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_email_customizer_answer( array $args ) {
	$fa       = mankai_app_email_customizer_view( $args );
	$can      = (bool) $fa['can_customize'];
	$urls     = mankai_admin_portal_email_list_urls( $can );
	$rows     = mankai_admin_portal_email_list_filter_rows( $fa['all_rows'][ $fa['tab'] ], $fa['enabled'], $fa['search'] );
	$page     = mankai_ap_paginate_items( $rows, 'cp_ec_page', 20, (int) ( $args['cp_ec_page'] ?? 0 ) );
	$shaped   = array();
	$to_shape = $page['items'];
	foreach ( $to_shape as $row ) {
		$shaped[] = mankai_app_shape_email_row( $row, $can );
	}
	$empty = mankai_admin_portal_email_list_empty_parts( $fa, $can, $urls['new'] );
	$meta  = array(
		'may'       => array( 'customize' => $can ),
		// Whether the bar docks when the page scrolls (the page's own script says it by this context's name).
		'work_mode' => ! empty( mankai_admin_portal_get_context_command_bar_work_mode_contexts()['email-customizer-list'] ),
		'filtered'  => '' !== $fa['enabled'] || '' !== $fa['search'],
		'filters'   => array(
			'search'  => $fa['search'],
			'tab'     => $fa['tab'],
			'enabled' => $fa['enabled'],
		),
		'base'      => mankai_app_url( $fa['base_url'] ),
		'urls'      => array(
			'new'    => mankai_app_url( $urls['new'] ),
			'design' => mankai_app_url( $urls['design'] ),
		),
		'tabs'      => mankai_app_email_customizer_tabs( $fa ),
		'column'    => mankai_app_shape_column_filter_args( mankai_admin_portal_email_list_column_filter_args( $fa, mankai_admin_portal_email_list_enabled_column( $fa ) ) ),
		'empty'     => array(
			'icon'     => $empty['icon'],
			'title'    => $empty['title'],
			'text'     => $empty['text'],
			'filtered' => $empty['filtered'],
			'cta'      => null === $empty['cta'] ? null : array(
				'url'     => mankai_app_url( $empty['cta']['url'] ),
				'label'   => $empty['cta']['label'],
				'variant' => $empty['cta']['variant'],
			),
		),
		'pager'     => mankai_app_shape_list_pager( $page, mankai_admin_portal_email_list_url( $fa ), __( 'Email template pagination', 'mankai-crm' ), __( 'templates', 'mankai-crm' ) ),
	);
	// The view this list is, as address arguments: the router writes them into the address (a remembered view too).
	$meta['params']  = (object) array_filter(
		array(
			'ec_tab'        => 'system' === $fa['tab'] ? '' : $fa['tab'],
			'cp_ec_enabled' => $fa['enabled'],
			'cp_ec_search'  => $fa['search'],
		),
		'strlen'
	);
	$meta['version'] = mankai_app_version_of( array( $shaped, $meta['filters'], $page['paged'], count( $rows ), $meta['tabs'] ) );
	return mankai_app_ok( $shaped, $meta );
}

/**
 * `list`: one page of the emails of one type the view leaves.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/email-customizer.php).
 * @return array<string,mixed>
 */
function mankai_app_email_customizer_op_list( array $args ) {
	$spec = (array) ( mankai_app_resources()['email-customizer']['ops']['list']['args'] ?? array() );
	return mankai_app_email_customizer_answer( mankai_app_list_memory_args( 'email-customizer', $args, $spec ) );
}

/**
 * The row a write names, or null when there is no such email.
 *
 * @param string $key   Email key.
 * @param bool   $is_wp A WordPress account email.
 * @return array<string,mixed>|null
 */
function mankai_app_email_customizer_find_row( $key, $is_wp ) {
	foreach ( mankai_admin_portal_email_list_all_rows() as $rows ) {
		foreach ( $rows as $row ) {
			if ( (string) $row['key'] === $key && ( 'wp' === $row['toggle'] ) === $is_wp ) {
				return $row;
			}
		}
	}
	return null;
}

/**
 * `toggle`: switch one email on or off (its key, whether it is a WordPress account email, the new state and the
 * `version` of its row), through the page's own save.
 *
 * @param array<string,mixed> $args key, wp, enabled, version.
 * @return array<string,mixed> The email as it now is; meta.message is its name.
 */
function mankai_app_email_customizer_op_toggle( array $args ) {
	$key   = (string) ( $args['key'] ?? '' );
	$is_wp = ! empty( $args['wp'] );
	$row   = mankai_app_email_customizer_find_row( $key, $is_wp );
	if ( null === $row ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_email_customizer_row_version( $row ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_email_row( $row, mankai_portal_email_editor_module_present() ) ) );
	}
	$enabled = ! empty( $args['enabled'] ) ? 1 : 0;
	$refused = mankai_admin_portal_ec_set_enabled( $key, $enabled, $is_wp );
	if ( '' !== $refused ) {
		return mankai_app_fail( 'invalid', $refused, array( 'enabled' => $refused ) );
	}
	$now = mankai_app_email_customizer_find_row( $key, $is_wp );
	return mankai_app_ok(
		mankai_app_shape_email_row( (array) $now, mankai_portal_email_editor_module_present() ),
		array( 'message' => mankai_app_shown_text( $row['label'] ) )
	);
}
