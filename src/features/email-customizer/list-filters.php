<?php
/**
 * The Emails list's rows and filters (route email-customizer): each type's templates (built-in,
 * the studio's own, WordPress account), the ones the Enabled filter and the search leave, the type
 * tabs over the table and what the Enabled column filter is made of. The browser-drawn list
 * (src/app/resources/email-customizer.php) reads them.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's types, key => tab label.
 *
 * @return array<string,string>
 */
function mankai_admin_portal_email_list_types() {
	return array(
		'system'    => __( 'Built-in', 'mankai-crm' ),
		'custom'    => __( 'Your templates', 'mankai-crm' ),
		'wordpress' => __( 'WordPress account', 'mankai-crm' ),
	);
}

/**
 * The addresses of the list's "New email template" and "Email design" buttons. Only the add-on that
 * edits emails has them to give (the mankai_portal_email_customizer_list_urls filter); without it, or when
 * emails can't be edited, both are '' and the buttons are not drawn.
 *
 * @param bool $can_customize Whether emails can be edited here.
 * @return array{new:string,design:string}
 */
function mankai_admin_portal_email_list_urls( $can_customize ) {
	$urls = $can_customize ? (array) apply_filters( 'mankai_portal_email_customizer_list_urls', array() ) : array();

	return array(
		'new'    => (string) ( $urls['new'] ?? '' ),
		'design' => (string) ( $urls['design'] ?? '' ),
	);
}

/**
 * Why a template goes out whatever its switch says, or '' when the switch decides. Which ones do is
 * mankai_portal_email_event_always_sent() (src/features/email-events/always-sent.php), the same rule
 * the sending code follows: a chat visitor has been told the confirm link is on its way and can't
 * carry on without it.
 *
 * @param string $key Template key.
 * @return string
 */
function mankai_admin_portal_email_list_always_sent_note( $key ) {
	return function_exists( 'mankai_portal_email_event_always_sent' ) && mankai_portal_email_event_always_sent( $key )
		? __( 'Always sent: visitors need this link to continue.', 'mankai-crm' )
		: '';
}

/**
 * An email's subject as its list row shows it: the saved one, or the default when nothing is saved; a saved subject
 * that is still the English stock text reads as the stock text of the language in force, as the email itself does when
 * it is sent (mankai_portal_email_events_follow_stock_language()).
 *
 * @param string $option    The settings option the email is saved in.
 * @param string $event_key Event key.
 * @param mixed  $saved     Saved subject ('' or missing: none).
 * @param mixed  $fallback  The default subject in the language in force.
 * @return string
 */
function mankai_admin_portal_email_list_subject( $option, $event_key, $saved, $fallback ) {
	$saved = is_string( $saved ) ? $saved : '';
	if ( '' === $saved ) {
		return (string) $fallback;
	}
	$foreign = function_exists( 'mankai_portal_email_events_stock_language_is_english' ) && ! mankai_portal_email_events_stock_language_is_english();
	if ( $foreign && function_exists( 'mankai_portal_email_events_is_english_stock' ) && mankai_portal_email_events_is_english_stock( $option, $event_key, 'subject', $saved ) ) {
		return (string) $fallback;
	}
	return $saved;
}

/**
 * Every type's rows, in list order.
 *
 * @param array<string,array> $system_defs    System events the work modules allow, key => definition.
 * @param array<string,array> $events_cfg     Saved settings of the system events.
 * @param array<string,array> $custom_cfg     The studio's own templates.
 * @param array<string,array> $wp_definitions WordPress emails, key => definition.
 * @param array<string,array> $wp_events_cfg  Saved settings of the WordPress emails.
 * @return array<string,array<int,array<string,mixed>>> Type => rows (key, label, enabled, locked (why
 *                                                     it always sends, or ''), subject, toggle).
 */
function mankai_admin_portal_email_list_rows( array $system_defs, array $events_cfg, array $custom_cfg, array $wp_definitions, array $wp_events_cfg ) {
	$rows = array_fill_keys( array_keys( mankai_admin_portal_email_list_types() ), array() );
	foreach ( $system_defs as $key => $def ) {
		$cfg              = $events_cfg[ $key ] ?? array();
		$locked           = mankai_admin_portal_email_list_always_sent_note( $key );
		$rows['system'][] = array(
			'key'     => $key,
			'label'   => $def['label'] ?? $key,
			'enabled' => '' !== $locked || ! isset( $cfg['enabled'] ) || (bool) $cfg['enabled'],
			'locked'  => $locked,
			'subject' => mankai_admin_portal_email_list_subject( defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config', (string) $key, $cfg['subject'] ?? '', $def['subject_default'] ?? '' ),
			'toggle'  => 'ec',
		);
	}
	foreach ( $custom_cfg as $key => $tmpl ) {
		$rows['custom'][] = array(
			'key'     => $key,
			'label'   => $tmpl['label'] ?? $key,
			'enabled' => ! empty( $tmpl['enabled'] ),
			'locked'  => '',
			'subject' => $tmpl['subject'] ?? '',
			'toggle'  => 'ec',
		);
	}
	foreach ( $wp_definitions as $key => $def ) {
		$cfg                 = $wp_events_cfg[ $key ] ?? array();
		$rows['wordpress'][] = array(
			'key'     => $key,
			'label'   => $def['label'] ?? $key,
			'enabled' => isset( $cfg['enabled'] ) ? (bool) $cfg['enabled'] : true,
			'locked'  => '',
			'subject' => mankai_admin_portal_email_list_subject( 'mankai_portal_wp_email_events_config', (string) $key, $cfg['subject'] ?? '', $def['subject_default'] ?? '' ),
			'toggle'  => 'wp',
		);
	}
	return $rows;
}

/**
 * The rows the Enabled filter and the search leave.
 *
 * @param array<int,array<string,mixed>> $rows    One type's rows.
 * @param string                         $enabled 'on', 'off' or '' for both.
 * @param string                         $search  Words to find in the name, subject or key, or ''.
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_email_list_filter_rows( array $rows, $enabled, $search ) {
	$lower  = static fn( $text ) => function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	$needle = $lower( (string) $search );
	$keep   = static function ( $row ) use ( $enabled, $needle, $lower ) {
		if ( '' !== (string) $enabled && ! empty( $row['enabled'] ) !== ( 'on' === $enabled ) ) {
			return false;
		}
		$text = (string) ( $row['label'] ?? '' ) . ' ' . (string) ( $row['subject'] ?? '' ) . ' ' . (string) ( $row['key'] ?? '' );
		return '' === $needle || false !== strpos( $lower( $text ), $needle );
	};
	return array_values( array_filter( $rows, $keep ) );
}

/**
 * The list's address with its type, Enabled filter and search, and a change (a value of '' drops
 * that one; the built-in type is the list's default).
 *
 * @param array<string,mixed>  $fa     Filter args: base_url, tab, enabled, search.
 * @param array<string,string> $change Query arg => value.
 * @return string
 */
function mankai_admin_portal_email_list_url( array $fa, array $change = array() ) {
	$query = array_merge(
		array(
			'ec_tab'        => (string) ( $fa['tab'] ?? '' ),
			'cp_ec_enabled' => (string) ( $fa['enabled'] ?? '' ),
			'cp_ec_search'  => (string) ( $fa['search'] ?? '' ),
		),
		$change
	);
	$query = array_filter( $query, static fn( $value, $arg ) => '' !== (string) $value && ! ( 'ec_tab' === $arg && 'system' === $value ), ARRAY_FILTER_USE_BOTH );
	return add_query_arg( array_map( 'rawurlencode', $query ), (string) ( $fa['base_url'] ?? '' ) );
}

/**
 * Whether the studio's own templates tab has nothing to show and nothing to make one with: emails cannot be edited
 * here and no template of the studio's own is saved. A saved one stays listed, with its switch.
 *
 * @param array<string,mixed> $fa Filter args: can_customize (absent: the tab shows), all_rows (type => rows).
 * @return bool
 */
function mankai_admin_portal_email_list_custom_tab_hidden( array $fa ) {
	return array_key_exists( 'can_customize', $fa ) && ! $fa['can_customize'] && empty( $fa['all_rows']['custom'] );
}

/**
 * What the type tabs are made from: the tabs, the templates each holds and the shared tabs' arguments.
 *
 * @param array<string,mixed> $fa Filter args: base_url, tab, enabled, search, all_rows (type => rows).
 * @return array{0:array<string,array<string,string>>,1:array<string,int>,2:array<string,mixed>} Tabs, counts, args
 *                                                                                              (mankai_admin_portal_list_tabs_html()).
 */
function mankai_admin_portal_email_list_tab_parts( array $fa ) {
	$tabs   = array();
	$counts = array();
	foreach ( mankai_admin_portal_email_list_types() as $type => $label ) {
		if ( 'custom' === $type && mankai_admin_portal_email_list_custom_tab_hidden( $fa ) ) {
			continue;
		}
		$tabs[ $type ]   = array( 'label' => $label );
		$counts[ $type ] = count( mankai_admin_portal_email_list_filter_rows( (array) ( $fa['all_rows'][ $type ] ?? array() ), (string) ( $fa['enabled'] ?? '' ), (string) ( $fa['search'] ?? '' ) ) );
	}
	$args = array(
		'param'    => 'ec_tab',
		'active'   => (string) ( $fa['tab'] ?? 'system' ),
		'base_url' => mankai_admin_portal_email_list_url( $fa, array( 'ec_tab' => '' ) ),
		'label'    => __( 'Emails by type', 'mankai-crm' ),
		'all'      => false,
	);
	return array( $tabs, $counts, $args );
}

/**
 * The shared column filter's arguments for one filtered column (the browser-drawn list sends them as data).
 *
 * @param array<string,mixed> $fa     Filter args (mankai_admin_portal_email_list_url()).
 * @param array<string,mixed> $column One column of the filter (mankai_admin_portal_email_list_enabled_column()).
 * @return array<string,mixed> For mankai_admin_portal_column_filter_html().
 */
function mankai_admin_portal_email_list_column_filter_args( array $fa, array $column ) {
	$param   = (string) $column['param'];
	$current = (string) $column['current'];
	$options = array();
	foreach ( (array) $column['choices'] as $value => $label ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => (string) $label,
			'count'  => (int) ( $column['counts'][ $value ] ?? 0 ),
			'active' => $on,
			'url'    => mankai_admin_portal_email_list_url( $fa, array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => (string) $column['key'],
		'label'     => (string) $column['label'],
		'display'   => (string) ( $column['choices'][ $current ] ?? $column['label'] ),
		'active'    => (string) ( $column['default'] ?? '' ) !== $current,
		'sections'  => array(
			array(
				'total'   => (int) $column['total'],
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_admin_portal_email_list_url( $fa, array( $param => '' ) ),
	);
}

/**
 * The Enabled column's filter: the choices, how many rows each would leave under the search, and the one chosen.
 *
 * @param array<string,mixed> $fa Filter args: tab, enabled, search, all_rows (type => rows).
 * @return array<string,mixed> One column of the filter, for mankai_admin_portal_email_list_column_filter_args().
 */
function mankai_admin_portal_email_list_enabled_column( array $fa ) {
	$tab    = (string) ( $fa['tab'] ?? 'system' );
	$in_tab = mankai_admin_portal_email_list_filter_rows( (array) ( $fa['all_rows'][ $tab ] ?? array() ), '', (string) ( $fa['search'] ?? '' ) );
	$on     = count( array_filter( array_column( $in_tab, 'enabled' ) ) );

	return array(
		'key'     => 'ec-enabled',
		'label'   => __( 'Enabled', 'mankai-crm' ),
		'param'   => 'cp_ec_enabled',
		'current' => (string) ( $fa['enabled'] ?? '' ),
		'choices' => array(
			'on'  => __( 'On', 'mankai-crm' ),
			'off' => __( 'Off', 'mankai-crm' ),
		),
		'counts'  => array(
			'on'  => $on,
			'off' => count( $in_tab ) - $on,
		),
		'total'   => count( $in_tab ),
	);
}

/**
 * What the table says when there's nothing to list: its icon, title and text, whether the filters caused it, and the
 * button under it (Clear filters, or New email template on the studio's own type), or null for none.
 *
 * @param array<string,mixed> $fa            Filter args: tab, enabled, search, clear_list_url.
 * @param bool                $can_customize Whether templates can be created here.
 * @param string              $new_url       The new template address.
 * @return array{icon:string,title:string,text:string,filtered:bool,cta:array{url:string,label:string,variant:string}|null}
 */
function mankai_admin_portal_email_list_empty_parts( array $fa, $can_customize, $new_url ) {
	$tab      = (string) ( $fa['tab'] ?? 'system' );
	$filtered = '' !== (string) ( $fa['enabled'] ?? '' ) || '' !== (string) ( $fa['search'] ?? '' );
	$empties  = array(
		'custom'    => array( 'email-alt2', __( 'No templates of your own yet', 'mankai-crm' ), $can_customize ? __( 'Create an email template to use in your workflows. It can go out automatically or be sent by hand.', 'mankai-crm' ) : '' ),
		'wordpress' => array( 'admin-site-alt3', __( 'No WordPress account emails found', 'mankai-crm' ), __( 'Make sure the email events module is active.', 'mankai-crm' ) ),
		'system'    => array( 'email-alt', __( 'No built-in emails for the work modules you use', 'mankai-crm' ), __( 'Turn on Sessions, or check that email events are registered.', 'mankai-crm' ) ),
	);

	list( $icon, $title, $text ) = $filtered
		? array( 'search', __( 'No templates match these filters', 'mankai-crm' ), __( 'Try a different search or clear the filters.', 'mankai-crm' ) )
		: ( $empties[ $tab ] ?? $empties['system'] );

	$cta = null;
	if ( $filtered ) {
		$cta = array(
			'url'     => (string) ( $fa['clear_list_url'] ?? '' ),
			'label'   => __( 'Clear filters', 'mankai-crm' ),
			'variant' => 'secondary',
		);
	} elseif ( 'custom' === $tab && $can_customize ) {
		$cta = array(
			'url'     => (string) $new_url,
			'label'   => __( 'New email template', 'mankai-crm' ),
			'variant' => 'primary',
		);
	}

	return array(
		'icon'     => $icon,
		'title'    => $title,
		'text'     => $text,
		'filtered' => $filtered,
		'cta'      => $cta,
	);
}
