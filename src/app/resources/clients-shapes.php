<?php
/**
 * The shapes the `clients` resource sends (src/app/resources/clients.php): a list row, what the list draws around its
 * rows, one person's drawer, and the screen's words. Each names every field it sends; tests/AppClientsTest.php fixes
 * the keys.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row of the list, as the PHP row prints it (mankai_admin_portal_clients_hub_echo_row()).
 *
 * @param array<string,mixed> $row From mankai_admin_portal_clients_hub_row_data().
 * @return array<string,mixed>
 */
function mankai_app_shape_clients_row( array $row ) {
	$type   = mankai_admin_portal_client_segment_badge( (string) $row['type'] );
	$status = mankai_admin_portal_client_relationship_status_badge( (string) $row['status'] );
	$ts     = (int) ( $row['metrics']['last_activity_ts'] ?? 0 );
	return array(
		'kind'    => (string) $row['kind'],
		'id'      => (int) $row['id'],
		'name'    => (string) $row['name'],
		'tagline' => (string) $row['tagline'],
		'avatar'  => mankai_app_shape_person_avatar( (array) $row['avatar'] ),
		'type'    => array(
			'key'   => (string) $row['type'],
			'label' => $type['label'],
			'class' => $type['class'],
		),
		'status'  => array(
			'key'   => (string) $row['status'],
			'label' => $status['label'],
			'class' => $status['class'],
		),
		'revenue' => array(
			'main'  => (string) ( $row['money']['main'] ?? '' ),
			'other' => (string) ( $row['money']['other'] ?? '' ),
		),
		'last'    => array(
			'raw'  => mankai_app_date( $ts )['raw'],
			'text' => mankai_admin_portal_client_list_last_activity_text( (array) $row['metrics'] ),
		),
	);
}

/**
 * What the page draws around the rows, from the list data the PHP page draws it from: the totals and the pages, the
 * filters in force, the title, the search form's carried filters, the Type column, the Last activity order link and
 * the view as address arguments.
 *
 * @param array<string,mixed> $data  From mankai_clients_get_list_data().
 * @param array<string,mixed> $slice From mankai_admin_portal_clients_hub_page_slice().
 * @return array<string,mixed>
 */
function mankai_app_shape_clients_meta( array $data, array $slice ) {
	$type    = (string) $data['type_filter'];
	$tag     = (string) ( $data['tag_filter'] ?? '' );
	$search  = (string) $data['search_term'];
	$sorted  = 'last_activity' === (string) $data['users_sort'];
	$carry   = mankai_admin_portal_clients_list_view_args( $data ) + ( $sorted ? array_filter( (array) $data['sort_preserve'], 'strlen' ) : array() );
	$params  = (array) $data['list_profile_args'] + ( $slice['paged'] > 1 ? array( 'cp_cl_page' => (string) $slice['paged'] ) : array() );
	$column  = mankai_admin_portal_clients_list_column_filter( $data );
	$section = $column['sections'][0];
	$tags    = $column['sections'][1] ?? null;
	return array(
		'may'      => array( 'create' => mankai_app_is_staff() ),
		'total'    => (int) $slice['total'],
		'page'     => (int) $slice['paged'],
		'pages'    => (int) $slice['max_pages'],
		'per_page' => (int) $slice['per_page'],
		'filtered' => '' !== $type . $tag . $search,
		'heading'  => (string) $data['hub_label'],
		'filters'  => array(
			'type'   => $type,
			'tag'    => $tag,
			'search' => $search,
			'sort'   => (string) $data['users_sort'],
			'order'  => (string) $data['users_order'],
		),
		'search'   => array(
			'action' => mankai_app_url( (string) $data['search_action'] ),
			'carry'  => (object) array_map( 'strval', $carry ),
		),
		'type'     => array(
			'display'   => (string) $column['display'],
			'active'    => (bool) $column['active'],
			'limit'     => (int) $section['limit'],
			'options'   => mankai_app_shape_clients_filter_options( (array) $section['options'] ),
			'clear_url' => mankai_app_url( (string) $column['clear_url'] ),
		),
		'tags'     => $tags ? array(
			'label'   => (string) $tags['label'],
			'limit'   => (int) $tags['limit'],
			'options' => mankai_app_shape_clients_filter_options( (array) $tags['options'] ),
		) : null,
		'sort'     => array(
			'url'  => mankai_app_url( (string) $data['last_activity_sort_url'] ),
			'hint' => $sorted ? ( 'asc' === (string) $data['users_order'] ? ' ↑' : ' ↓' ) : '',
		),
		'pager'    => $slice['total'] > 0 ? mankai_app_shape_clients_pager( $data, $slice ) : null,
		'clear'    => mankai_app_url( (string) $data['base_url'] ),
		'params'   => (object) array_map( 'strval', $params ),
	);
}

/**
 * A filter menu section's choices: words, how many, in force, and the address.
 *
 * @param array<int,array<string,mixed>> $options From mankai_admin_portal_clients_list_type_section() or
 *                                                mankai_admin_portal_clients_list_tag_section().
 * @return array<int,array{label:string,count:int,active:bool,url:string}>
 */
function mankai_app_shape_clients_filter_options( array $options ) {
	$out = array();
	foreach ( $options as $option ) {
		$out[] = array(
			'label'  => (string) $option['label'],
			'count'  => (int) $option['count'],
			'active' => (bool) $option['active'],
			'url'    => mankai_app_url( (string) $option['url'] ),
		);
	}
	return $out;
}

/**
 * The pages: the first and last person shown and the total, each { raw, text } (text as the pages print the
 * numbers), and the first page's address with the argument a page number goes in: page n > 1 is
 * `list_url + '&' + page_arg + '=' + n`, as mankai_admin_portal_clients_hub_list_url() builds it.
 *
 * @param array<string,mixed> $data  From mankai_clients_get_list_data().
 * @param array<string,mixed> $slice From mankai_admin_portal_clients_hub_page_slice().
 * @return array<string,mixed>
 */
function mankai_app_shape_clients_pager( array $data, array $slice ) {
	$num = static function ( $n ) {
		return array(
			'raw'  => (int) $n,
			'text' => (string) number_format_i18n( (int) $n ),
		);
	};
	$per = (int) $slice['per_page'];
	return array(
		'from'     => $num( ( ( (int) $slice['paged'] - 1 ) * $per ) + 1 ),
		'to'       => $num( min( (int) $slice['total'], (int) $slice['paged'] * $per ) ),
		'total'    => $num( (int) $slice['total'] ),
		'list_url' => mankai_app_url( mankai_admin_portal_clients_hub_list_url( $data, 1 ) ),
		'page_arg' => 'cp_cl_page',
	);
}

/**
 * A client's notes as they were typed. WordPress's text cleaner stores them with "&lt;", "&amp;" and "&quot;"
 * written into the text after a "<"; the PHP drawer turns that back once, in one pass (typedNotes() in
 * assets/js/cp-clients-hub.js), and so does this, so the drawn drawer and its Edit field show the same.
 *
 * @param string $notes The stored notes.
 * @return string
 */
function mankai_app_clients_typed_notes( $notes ) {
	return strtr(
		(string) $notes,
		array(
			'&amp;'  => '&',
			'&lt;'   => '<',
			'&gt;'   => '>',
			'&quot;' => '"',
			'&#039;' => "'",
		)
	);
}

/**
 * One person's drawer, from the page's pane data (mankai_admin_portal_clients_hub_pane_data()): the fields the pane
 * and its Edit form show, the avatar as parts (the page sends it as markup), and a version for the writes. Not sent:
 * the pane's message snippet, which the pane never shows.
 *
 * @param array<string,mixed> $pane The page's pane data.
 * @return array<string,mixed>
 */
function mankai_app_shape_clients_pane( array $pane ) {
	$kind  = 'lead' === ( $pane['kind'] ?? '' ) ? 'lead' : 'user';
	$id    = (int) ( $pane['id'] ?? 0 );
	$name  = (string) ( $pane['name'] ?? '' );
	$parts = 'lead' === $kind
		? mankai_ui_person_avatar_parts( $name, $name . '#lead' . $id, 'lg' )
		: mankai_ui_person_avatar_user_parts( $id, $name, 'lg' );
	$out   = array(
		'kind'         => $kind,
		'id'           => $id,
		'name'         => $name,
		'first'        => (string) ( $pane['first'] ?? '' ),
		'last'         => (string) ( $pane['last'] ?? '' ),
		'email'        => (string) ( $pane['email'] ?? '' ),
		'phone'        => (string) ( $pane['phone'] ?? '' ),
		'notes'        => mankai_app_clients_typed_notes( (string) ( $pane['notes'] ?? '' ) ),
		'type'         => 'client' === ( $pane['type'] ?? '' ) ? 'client' : 'lead',
		'login'        => ! empty( $pane['login'] ),
		'avatar'       => mankai_app_shape_person_avatar( $parts ),
		'spent'        => (string) ( $pane['spent'] ?? '' ),
		'balance'      => (string) ( $pane['balance'] ?? '' ),
		'tone'         => (string) ( $pane['balance_tone'] ?? '' ),
		'other'        => (string) ( $pane['balance_other'] ?? '' ),
		'sessions'     => array_map( 'mankai_app_shape_clients_session', array_values( (array) ( $pane['sessions'] ?? array() ) ) ),
		'messages_url' => mankai_app_url( (string) ( $pane['messages_url'] ?? '' ) ),
		'profile_url'  => mankai_app_url( (string) ( $pane['wp_profile_url'] ?? '' ) ),
	) + mankai_app_shape_clients_options( $kind, $id ) + mankai_app_shape_clients_language( $kind, $id );
	return array( 'version' => mankai_app_version_of( $out ) ) + $out;
}

/**
 * A lead's language on the drawer and its Edit (src/features/forms/lead-locale.php): the one stored ('' for the
 * studio's default) and the client language picker's options. An account's language is set on its own edit screen.
 *
 * @param string $kind user|lead.
 * @param int    $id   The person.
 * @return array{language:string,languages:array<int,array{0:string,1:string}>}
 */
function mankai_app_shape_clients_language( $kind, $id ) {
	if ( 'lead' !== $kind || $id <= 0 || ! function_exists( 'mankai_lead_locale' ) ) {
		return array(
			'language'  => '',
			'languages' => array(),
		);
	}
	return array(
		'language'  => mankai_lead_locale( (int) $id ),
		'languages' => mankai_lead_locale_options(),
	);
}

/**
 * An account's own options on the drawer: its tags and whether it is kept away from AI, and whether this person may
 * change them (staff who may edit the account). A lead with no account has neither.
 *
 * @param string $kind user|lead.
 * @param int    $id   The person.
 * @return array{tags:string[],kept_from_ai:bool,may_change:bool}
 */
function mankai_app_shape_clients_options( $kind, $id ) {
	if ( 'user' !== $kind || $id <= 0 ) {
		return array(
			'tags'         => array(),
			'kept_from_ai' => false,
			'may_change'   => false,
		);
	}
	mankai_app_clients_load_options();
	return array(
		'tags'         => mankai_client_tags( $id ),
		'kept_from_ai' => mankai_api_client_kept_from_ai( $id ),
		'may_change'   => mankai_app_is_staff() && current_user_can( 'edit_user', $id ),
	);
}

/**
 * Read the client tags (src/features/clients/tags.php) and the AI switch (src/api/privacy.php), each once.
 *
 * @return void
 */
function mankai_app_clients_load_options() {
	$src = dirname( __DIR__, 2 );
	if ( ! function_exists( 'mankai_client_tags' ) ) {
		require_once $src . '/features/clients/tags.php';
	}
	if ( ! function_exists( 'mankai_api_client_kept_from_ai' ) ) {
		require_once $src . '/api/privacy.php';
	}
}

/**
 * One line of the drawer's Session history.
 *
 * @param array<string,mixed> $line From mankai_admin_portal_clients_hub_session_lines().
 * @return array{title:string,detail:string,url:string}
 */
function mankai_app_shape_clients_session( $line ) {
	$line = (array) $line;
	return array(
		'title'  => (string) ( $line['title'] ?? '' ),
		'detail' => (string) ( $line['detail'] ?? '' ),
		'url'    => mankai_app_url( (string) ( $line['url'] ?? '' ) ),
	);
}

/**
 * `strings`: the words the page prints that are not in the data, each the same call the PHP page makes (the hub's
 * markup and the words it hands its pane script).
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_clients_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		mankai_app_clients_list_words() + mankai_app_clients_pane_words(),
		array( 'writes' => mankai_app_resource_writes( 'clients' ) )
	);
}

/**
 * The list's words (list-hub.php, list-filters.php).
 *
 * @return array<string,string>
 */
function mankai_app_clients_list_words() {
	return array(
		'title'                => __( 'Clients', 'mankai-crm' ),
		'description'          => __( 'Search by name or email, filter by type, and open a person.', 'mankai-crm' ),
		'search'               => __( 'Search', 'mankai-crm' ),
		'search_label'         => __( 'Search clients', 'mankai-crm' ),
		'search_placeholder'   => __( 'Search clients…', 'mankai-crm' ),
		'new_client'           => __( '+ New client', 'mankai-crm' ),
		'col_client'           => __( 'Client', 'mankai-crm' ),
		'col_type'             => __( 'Type', 'mankai-crm' ),
		'col_revenue'          => __( 'Revenue', 'mankai-crm' ),
		'col_last'             => __( 'Last activity', 'mankai-crm' ),
		'col_status'           => __( 'Status', 'mankai-crm' ),
		'col_actions'          => __( 'Actions', 'mankai-crm' ),
		'view'                 => __( 'View', 'mankai-crm' ),
		'no_activity'          => __( 'No activity', 'mankai-crm' ),
		'pagination_label'     => __( 'Client list pagination', 'mankai-crm' ),
		/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
		'showing'              => __( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
		'people'               => __( 'people', 'mankai-crm' ),
		'previous'             => __( 'Previous', 'mankai-crm' ),
		'next'                 => __( 'Next', 'mankai-crm' ),
		'empty_filtered_title' => __( 'No people match your filters', 'mankai-crm' ),
		'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
		'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
		'empty_title'          => __( 'No clients yet', 'mankai-crm' ),
		'empty_text'           => __( 'Clients are the foundation of your CRM - every session, invoice, gallery, and payment belongs to one. Add your first client to unlock the rest.', 'mankai-crm' ),
		'load_failed'          => __( 'The list did not load', 'mankai-crm' ),
		'retry'                => __( 'Try again', 'mankai-crm' ),
	);
}

/**
 * The panes' words (list-hub.php: the pane shells and the words the page gives its pane script).
 *
 * @return array<string,string>
 */
function mankai_app_clients_pane_words() {
	return array(
		'details'            => __( 'Client details', 'mankai-crm' ),
		'close'              => __( 'Close', 'mankai-crm' ),
		'new_title'          => __( 'New client', 'mankai-crm' ),
		'new_meta'           => __( 'Name, contact, and notes. Nobody is emailed.', 'mankai-crm' ),
		'cancel'             => __( 'Cancel', 'mankai-crm' ),
		'create'             => __( 'Create client', 'mankai-crm' ),
		'edit_meta'          => __( 'Name, contact, notes, and password.', 'mankai-crm' ),
		'save'               => __( 'Save', 'mankai-crm' ),
		'none_notes'         => __( 'None yet.', 'mankai-crm' ),
		'no_sessions'        => __( 'No sessions yet.', 'mankai-crm' ),
		'no_session_detail'  => __( 'No date yet.', 'mankai-crm' ),
		'no_email'           => __( 'No email', 'mankai-crm' ),
		'no_phone'           => __( 'No phone', 'mankai-crm' ),
		'open_messages'      => __( 'Open messages', 'mankai-crm' ),
		'sending_reset'      => __( 'Sending reset…', 'mankai-crm' ),
		/* translators: %s: the client's email address */
		'reset_confirm'      => __( 'Send a password reset to %s?', 'mankai-crm' ),
		'reset_confirm_none' => __( 'Send a password reset email?', 'mankai-crm' ),
		'send_reset'         => __( 'Send', 'mankai-crm' ),
		'client'             => __( 'Client', 'mankai-crm' ),
		'lead'               => __( 'Lead', 'mankai-crm' ),
		'client_value'       => __( 'Client value', 'mankai-crm' ),
		'notes'              => __( 'Notes', 'mankai-crm' ),
		'sessions'           => __( 'Session history', 'mankai-crm' ),
		'wp_profile'         => __( 'WP profile', 'mankai-crm' ),
		'reset_password'     => __( 'Reset password', 'mankai-crm' ),
		'login'              => __( 'Give portal access', 'mankai-crm' ),
		'edit'               => __( 'Edit', 'mankai-crm' ),
		'person'             => __( 'Person', 'mankai-crm' ),
		'family_first'       => mankai_i18n_family_name_first() ? '1' : '',
		'first'              => __( 'First name', 'mankai-crm' ),
		'last'               => __( 'Last name', 'mankai-crm' ),
		'email'              => __( 'Email', 'mankai-crm' ),
		'phone'              => __( 'Phone', 'mankai-crm' ),
		'ph_first'           => __( 'e.g. Jane', 'mankai-crm' ),
		'ph_last'            => __( 'e.g. Smith', 'mankai-crm' ),
		'ph_email'           => __( 'jane@example.com', 'mankai-crm' ),
		'ph_phone'           => __( '(555) 123-4567', 'mankai-crm' ),
		'ph_notes'           => __( 'Optional notes', 'mankai-crm' ),
		'internal_notes'     => __( 'Internal notes', 'mankai-crm' ),
		'password'           => __( 'Password', 'mankai-crm' ),
		'new_password'       => __( 'New password', 'mankai-crm' ),
		'password_hint'      => __( 'Studio only. Prefer sending a reset from View.', 'mankai-crm' ),
		'no_login_hint'      => __( 'Give them portal access first, then you can set a password here.', 'mankai-crm' ),
		'type'               => __( 'Type', 'mankai-crm' ),
		'this_person'        => __( 'This person is', 'mankai-crm' ),
		'saved'              => __( 'Saved.', 'mankai-crm' ),
		'created'            => __( 'Created.', 'mankai-crm' ),
		'reset_sent'         => __( 'Password reset email sent.', 'mankai-crm' ),
		'failed'             => __( 'That did not work. Try again.', 'mankai-crm' ),
		'need_name_email'    => __( 'Add a name and a valid email.', 'mankai-crm' ),
		'language'           => __( 'Language', 'mankai-crm' ),
		'language_hint'      => __( 'The language their emails and documents are written in.', 'mankai-crm' ),
	) + mankai_app_clients_option_words();
}

/**
 * The words of the drawer's Tags and AI assistants sections.
 *
 * @return array<string,string>
 */
function mankai_app_clients_option_words() {
	return array(
		'tags'         => __( 'Tags', 'mankai-crm' ),
		'no_tags'      => __( 'No tags yet.', 'mankai-crm' ),
		'tag_label'    => __( 'New tag', 'mankai-crm' ),
		'ph_tag'       => __( 'e.g. VIP', 'mankai-crm' ),
		'add_tag'      => __( 'Add', 'mankai-crm' ),
		/* translators: %s: a tag. */
		'remove_tag'   => __( 'Remove tag %s', 'mankai-crm' ),
		'ai'           => __( 'AI assistants', 'mankai-crm' ),
		'keep_from_ai' => __( 'Keep away from AI', 'mankai-crm' ),
		'keep_hint'    => __( 'AI assistants never see this client or anything about them. Your own work and other apps are not affected.', 'mankai-crm' ),
		'kept_from_ai' => __( 'This client is kept away from AI.', 'mankai-crm' ),
		'shown_to_ai'  => __( 'AI assistants can see this client again.', 'mankai-crm' ),
	);
}
