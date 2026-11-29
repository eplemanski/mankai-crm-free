<?php
/**
 * The quote editor's Details, Session and Notes tabs (editor-panes.php has the
 * tab row and Items). Same markup and classes as the invoice editor
 * (assets/css/components/doc-editor.css); every input posts a name
 * mankai_quote_input_fields() reads (input.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everyone a quote can be for: clients, leads with an account, and leads with
 * only an email (the Clients list's people), keyed like the client field.
 *
 * @return array<string,array{name:string,email:string,kind:string}> "u:<id>" / "l:<id>" => person.
 */
function mankai_quote_editor_people() {
	if ( ! function_exists( 'mankai_admin_portal_classify_users' ) && is_readable( dirname( __DIR__ ) . '/clients/users-page.php' ) ) {
		require_once dirname( __DIR__ ) . '/clients/users-page.php';
	}
	if ( ! function_exists( 'mankai_admin_portal_classify_users' ) ) {
		return array();
	}
	$rows = mankai_admin_portal_classify_users( true );
	if ( function_exists( 'mankai_admin_portal_append_email_only_leads' ) ) {
		$rows = mankai_admin_portal_append_email_only_leads( $rows );
	}

	$people = array();
	foreach ( $rows as $row ) {
		$person = is_array( $row ) ? mankai_quote_editor_person( $row ) : null;
		if ( null !== $person ) {
			$people[ $person[0] ] = $person[1];
		}
	}
	uasort(
		$people,
		static function ( $a, $b ) {
			return strcasecmp( $a['name'] . $a['email'], $b['name'] . $b['email'] );
		}
	);
	return $people;
}

/**
 * One Clients-list row as a person the quote can be for.
 *
 * @param array<string,mixed> $row mankai_admin_portal_classify_users() row.
 * @return array{0:string,1:array{name:string,email:string,kind:string}}|null
 */
function mankai_quote_editor_person( array $row ) {
	if ( ! empty( $row['is_email_only_lead'] ) ) {
		$lid   = absint( $row['lead_id'] ?? 0 );
		$email = sanitize_email( (string) ( $row['lead_email'] ?? '' ) );
		if ( ! $lid || ! is_email( $email ) ) {
			return null;
		}
		return array(
			'l:' . $lid,
			array(
				'name'  => (string) ( $row['lead_name'] ?? '' ),
				'email' => $email,
				'kind'  => __( 'Lead', 'mankai-crm' ),
			),
		);
	}
	$user = $row['user'] ?? null;
	if ( ! $user instanceof WP_User ) {
		return null;
	}
	$name = mankai_i18n_full_name( get_user_meta( $user->ID, 'first_name', true ), get_user_meta( $user->ID, 'last_name', true ) );
	return array(
		'u:' . (int) $user->ID,
		array(
			'name'  => '' !== $name ? $name : (string) $user->display_name,
			'email' => sanitize_email( (string) $user->user_email ),
			'kind'  => 'Client' === ( $row['type'] ?? '' ) ? '' : __( 'Lead', 'mankai-crm' ),
		),
	);
}

/**
 * The picker's people, with the quote's own client first when the Clients
 * list leaves them out (a client since archived, a changed role).
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return array<string,array{name:string,email:string,kind:string}>
 */
function mankai_quote_editor_client_choices( array $ctx ) {
	$people = mankai_quote_editor_people();
	$key    = (string) $ctx['client_key'];
	if ( '' !== $key && ! isset( $people[ $key ] ) ) {
		$people = array(
			$key => array(
				'name'  => (string) ( $ctx['quote']['client_name'] ?? '' ),
				'email' => (string) ( $ctx['quote']['client_email'] ?? '' ),
				'kind'  => '',
			),
		) + $people;
	}
	return $people;
}

/**
 * How a person reads in the field once picked: "Name (email)".
 *
 * @param array{name:string,email:string} $person Person.
 * @return string
 */
function mankai_quote_editor_person_label( array $person ) {
	return '' !== $person['email'] ? $person['name'] . ' (' . $person['email'] . ')' : $person['name'];
}

/**
 * One person in the client picker: their avatar (the colour they have
 * everywhere in the CRM), name, and whether they are a lead, with their email.
 *
 * @param string               $pkey "u:<id>" / "l:<id>".
 * @param array<string,string> $p    Person: name, email, kind.
 * @return void
 */
function mankai_quote_editor_echo_person_option( $pkey, array $p ) {
	$name   = '' !== $p['name'] ? $p['name'] : $p['email'];
	$sub    = implode( ' · ', array_filter( array( $p['kind'], $p['email'] ), 'strlen' ) );
	$user   = 0 === strpos( $pkey, 'u:' ) ? absint( substr( $pkey, 2 ) ) : 0;
	$avatar = function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( $name, $name . ( $user ? '#' . $user : '' ), 'sm', 'cp-doc-editor__option-avatar' ) : '';

	echo '<li class="cp-doc-editor__option" role="option" id="cp-doc-editor-client-' . esc_attr( str_replace( ':', '-', $pkey ) ) . '" data-id="' . esc_attr( $pkey ) . '" data-label="' . esc_attr( mankai_quote_editor_person_label( $p ) ) . '" aria-selected="false">';
	echo $avatar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_ui_person_avatar_html() escapes its parts.
	echo '<span class="cp-doc-editor__option-text"><span class="cp-doc-editor__option-name">' . esc_html( $name ) . '</span>';
	if ( '' !== $sub ) {
		echo '<span class="cp-doc-editor__option-email">' . esc_html( $sub ) . '</span>';
	}
	echo '</span></li>';
}

/**
 * The client picker: a search field with the people list under it.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_client_field( array $ctx ) {
	$people  = mankai_quote_editor_client_choices( $ctx );
	$key     = (string) $ctx['client_key'];
	$current = '' !== $key && isset( $people[ $key ] ) ? $people[ $key ] : null;

	echo '<div class="cp-doc-editor__field">';
	echo '<label class="cp-doc-editor__label" for="cp-doc-editor-client-search">' . esc_html__( 'Client', 'mankai-crm' ) . '</label>';
	echo '<div class="cp-doc-editor__affix cp-doc-editor__combo">';
	echo '<input type="hidden" name="cp_quote_client" id="cp-doc-editor-client" value="' . esc_attr( $current ? $key : '' ) . '" />';
	echo '<input type="text" class="crm-field__input" id="cp-doc-editor-client-search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="cp-doc-editor-client-list" autocomplete="off"'
		. ' value="' . esc_attr( $current ? mankai_quote_editor_person_label( $current ) : '' ) . '" placeholder="' . esc_attr__( 'Search your clients and leads', 'mankai-crm' ) . '" />';
	echo '<button type="button" class="cp-doc-editor__affix-btn" id="cp-doc-editor-client-clear"' . ( $current ? '' : ' hidden' ) . '>' . esc_html__( 'Clear', 'mankai-crm' ) . '</button>';
	echo '<ul class="cp-doc-editor__options" id="cp-doc-editor-client-list" role="listbox" aria-label="' . esc_attr__( 'Clients and leads', 'mankai-crm' ) . '" hidden>';
	foreach ( $people as $pkey => $p ) {
		mankai_quote_editor_echo_person_option( (string) $pkey, $p );
	}
	echo '<li class="cp-doc-editor__options-empty" id="cp-doc-editor-client-empty" role="presentation" hidden>' . esc_html__( 'No client or lead matches that.', 'mankai-crm' ) . '</li>';
	echo '</ul></div>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'A lead gets a client account when you send the quote, so they can accept it in their portal.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}

/**
 * Valid until, with "Use default" inside the field while it holds a date.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_valid_field( array $ctx ) {
	$own      = mankai_quote_clean_ymd( $ctx['quote']['valid_until'] ?? '' );
	$settings = function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? mankai_admin_portal_get_settings_tab_url( 'invoicing-plans' ) : '';
	$hint     = mankai_quote_editor_valid_hint();

	echo '<div class="cp-doc-editor__field">';
	echo '<label class="cp-doc-editor__label" for="cp-doc-editor-valid">' . esc_html__( 'Valid until', 'mankai-crm' ) . '</label>';
	echo '<div class="cp-doc-editor__affix">';
	echo '<input type="date" class="crm-field__input" id="cp-doc-editor-valid" name="mankai_quote_valid_until" value="' . esc_attr( $own ) . '" aria-describedby="cp-doc-editor-valid-hint" />';
	echo '<button type="button" class="cp-doc-editor__affix-btn" id="cp-doc-editor-valid-clear"' . ( '' === $own ? ' hidden' : '' ) . '>' . esc_html__( 'Use default', 'mankai-crm' ) . '</button>';
	echo '</div><p class="cp-doc-editor__hint" id="cp-doc-editor-valid-hint">' . esc_html( $hint );
	if ( '' !== $settings ) {
		echo ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Change the default', 'mankai-crm' ) . '</a>';
	}
	echo '</p></div>';
}

/**
 * Valid until's hint: the studio's default number of days, or none.
 *
 * @return string
 */
function mankai_quote_editor_valid_hint() {
	$days = mankai_quote_default_valid_days();
	return $days > 0
		/* translators: %d: number of days. */
		? sprintf( _n( 'Leave it empty to use your default: open for %d day after it is sent.', 'Leave it empty to use your default: open for %d days after it is sent.', $days, 'mankai-crm' ), $days )
		: __( 'Leave it empty and the quote stays open until the client answers.', 'mankai-crm' );
}

/**
 * What the quote's status means for saving it.
 *
 * @param string $status Stored status.
 * @return string
 */
function mankai_quote_editor_status_sentence( $status ) {
	switch ( $status ) {
		case 'sent':
			return __( 'The client already has this quote. Saving updates what their link shows; Save & resend emails them the new version.', 'mankai-crm' );
		case 'changes_requested':
			return __( 'The client asked for changes. Make them, then Save & send.', 'mankai-crm' );
	}
	return __( 'Only your team sees it until you send it.', 'mankai-crm' );
}

/**
 * Details: title, client and how long the quote stays open.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_details_panel( array $ctx ) {
	$display = mankai_quote_display_status( $ctx['quote'] );

	mankai_quote_editor_panel_open( 'details' );
	echo '<p class="cp-doc-editor__status-note"><span class="cp-doc-editor__pill cp-doc-editor__pill--' . esc_attr( str_replace( '_', '-', $display ) ) . '">' . esc_html( mankai_quote_status_label( $display ) ) . '</span>'
		. '<span>' . esc_html( mankai_quote_editor_status_sentence( (string) $ctx['status'] ) ) . '</span></p>';
	echo '<section class="cp-doc-editor__section">';
	echo '<div class="crm-field cp-doc-editor__field"><label for="cp-doc-editor-title">' . esc_html__( 'Quote title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input" id="cp-doc-editor-title" name="cp_quote_title" value="' . esc_attr( (string) ( $ctx['quote']['title'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'e.g. Family session in the park', 'mankai-crm' ) . '" />';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'Your client sees it on the quote.', 'mankai-crm' ) . '</p></div>';
	mankai_quote_editor_echo_client_field( $ctx );
	mankai_quote_editor_echo_valid_field( $ctx );
	echo '</section>';
	echo '</div>';
}

/**
 * The session types a quote can book, for the Session tab and its script.
 * Archived types are not offered, but the one the quote already carries stays
 * so saving cannot silently clear it (and with it the sales tax).
 *
 * @param string $keep The quote's current session type key.
 * @return array<string,array{label:string,price:float,price_text:string,duration:int,retainer:float}>
 */
function mankai_quote_editor_session_types( $keep = '' ) {
	$out  = array();
	$keep = sanitize_key( (string) $keep );
	foreach ( mankai_portal_get_session_types_list() as $type ) {
		$key = is_array( $type ) ? sanitize_key( (string) ( $type['key'] ?? '' ) ) : '';
		if ( '' === $key || ( ! empty( $type['archived'] ) && $key !== $keep ) ) {
			continue;
		}
		$price       = mankai_quote_line_number( $type['base_price'] ?? 0 );
		$out[ $key ] = array(
			'label'      => (string) ( $type['label'] ?? $key ),
			'price'      => $price,
			'price_text' => mankai_quote_format_currency( $price ), // What the editor's "Add the line?" question and note show.
			'duration'   => absint( $type['default_duration'] ?? 0 ),
			'retainer'   => mankai_quote_line_number( $type['retainer_amount'] ?? 0 ),
		);
	}
	return $out;
}

/**
 * One text-like field in the Session grid.
 *
 * @param string $id    Input id.
 * @param string $name  Input name.
 * @param string $label Label.
 * @param string $type  Input type.
 * @param string $value Value.
 * @param string $extra Extra attributes, already escaped.
 * @param string $wrap  Extra class on the field.
 * @return void
 */
function mankai_quote_editor_echo_input( $id, $name, $label, $type, $value, $extra = '', $wrap = '' ) {
	echo '<div class="crm-field' . esc_attr( '' !== $wrap ? ' ' . $wrap : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	echo '<input type="' . esc_attr( $type ) . '" class="crm-field__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $extra . ' /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is fixed, escaped attribute markup.
}

/**
 * The Session tab's fields as they show them.
 *
 * @param array<string,mixed> $q Quote row.
 * @return array{type:string,date:string,time:string,duration:string,location:string,retainer:string}
 */
function mankai_quote_editor_session_fields( array $q ) {
	$field    = static function ( $key ) use ( $q ) {
		return isset( $q[ $key ] ) && is_scalar( $q[ $key ] ) ? (string) $q[ $key ] : '';
	};
	$minutes  = absint( $field( 'session_duration' ) );
	$retainer = mankai_quote_line_number( $field( 'retainer_amount' ) );
	return array(
		'type'     => $field( 'session_type' ),
		'date'     => mankai_quote_clean_ymd( $field( 'session_date' ) ),
		'time'     => $field( 'session_time' ),
		'duration' => $minutes ? (string) $minutes : '',
		'location' => $field( 'session_location' ),
		'retainer' => $retainer > 0 ? number_format( $retainer, 2, '.', '' ) : '',
	);
}

/**
 * Session: what the quote books (type, date, time, length, place) and the
 * deposit that books it.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_session_panel( array $ctx ) {
	$symbol = (string) mankai_portal_get_currency_symbol( (string) $ctx['currency'] );
	$f      = mankai_quote_editor_session_fields( $ctx['quote'] );

	mankai_quote_editor_panel_open( 'session' );
	echo '<section class="cp-doc-editor__section">';
	echo '<div class="crm-field"><label for="cp-doc-editor-type">' . esc_html__( 'Session type', 'mankai-crm' ) . '</label>';
	echo '<select class="crm-field__input" id="cp-doc-editor-type" name="cp_quote_session_type"><option value="">' . esc_html__( 'None', 'mankai-crm' ) . '</option>';
	foreach ( mankai_quote_editor_session_types( $f['type'] ) as $key => $type ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $f['type'], $key, false ) . '>' . esc_html( $type['label'] ) . '</option>';
	}
	echo '</select><p class="cp-doc-editor__hint">' . esc_html__( 'The session this quote books when the client accepts. Choosing a type fills in its length and deposit when they are empty, and adds its price as a line on Items (when the quote already has priced lines, you are asked first). Sales tax is added at your studio\'s rate, as on an invoice.', 'mankai-crm' ) . '</p></div>';
	echo '</section>';

	echo '<section class="cp-doc-editor__section">';
	echo '<h3 class="cp-doc-editor__section-title">' . esc_html__( 'When and where', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-doc-editor__grid">';
	mankai_quote_editor_echo_input( 'cp-doc-editor-date', 'cp_quote_session_date', __( 'Date', 'mankai-crm' ), 'date', $f['date'] );
	mankai_quote_editor_echo_input( 'cp-doc-editor-time', 'cp_quote_session_time', __( 'Start time', 'mankai-crm' ), 'time', $f['time'] );
	mankai_quote_editor_echo_input( 'cp-doc-editor-duration', 'cp_quote_session_duration', __( 'Length (minutes)', 'mankai-crm' ), 'number', $f['duration'], ' min="0" step="15" inputmode="numeric" placeholder="' . esc_attr__( 'e.g. 60', 'mankai-crm' ) . '"' );
	mankai_quote_editor_echo_input( 'cp-doc-editor-location', 'cp_quote_session_location', __( 'Location', 'mankai-crm' ), 'text', $f['location'], ' placeholder="' . esc_attr__( 'e.g. Riverside Park', 'mankai-crm' ) . '"' );
	echo '</div>';
	echo '</section>';

	echo '<section class="cp-doc-editor__section">';
	echo '<label class="cp-doc-editor__section-title" for="cp-doc-editor-retainer">' . esc_html__( 'Deposit to book', 'mankai-crm' ) . '</label>';
	echo '<span class="crm-field__money"><span class="crm-field__money-prefix" aria-hidden="true">' . esc_html( $symbol ) . '</span>';
	echo '<input type="number" class="crm-field__input" id="cp-doc-editor-retainer" name="cp_quote_retainer" value="' . esc_attr( $f['retainer'] ) . '" min="0" step="0.01" inputmode="decimal" placeholder="0.00" /></span>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'Due when the client accepts; the rest follows your balance rule before the session. Leave it empty for no deposit.', 'mankai-crm' ) . '</p>';
	echo '</section>';
	echo '</div>';
}

/**
 * Notes: what the client reads on the quote, and the team's private note.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_echo_notes_panel( array $ctx ) {
	mankai_quote_editor_panel_open( 'notes' );
	mankai_quote_editor_echo_note(
		array(
			'id'          => 'cp-doc-editor-notes',
			'name'        => 'cp_quote_notes',
			'value'       => (string) ( $ctx['quote']['notes'] ?? '' ),
			'title'       => __( 'Note to the client', 'mankai-crm' ),
			'tag'         => __( 'On the quote', 'mankai-crm' ),
			'modifier'    => 'client',
			'placeholder' => __( 'What is included, what happens next, anything they should know…', 'mankai-crm' ),
			'hint'        => __( 'Shown under the items, on the quote and on the client’s quote page.', 'mankai-crm' ),
		)
	);
	mankai_quote_editor_echo_note(
		array(
			'id'          => 'cp-doc-editor-internal',
			'name'        => 'cp_quote_internal_note',
			'value'       => (string) ( $ctx['quote']['internal_note'] ?? '' ),
			'title'       => __( 'Internal note', 'mankai-crm' ),
			'tag'         => __( 'Only your team', 'mankai-crm' ),
			'modifier'    => 'team',
			'placeholder' => __( 'Budget, how they found you, what to follow up on…', 'mankai-crm' ),
			'hint'        => __( 'Never on the quote, in emails or in the client portal.', 'mankai-crm' ),
		)
	);
	echo '</div>';
}

/**
 * One note, as a plain section of the tab: its title with a tag saying who sees it, the note, and a line under it.
 *
 * @param array<string,string> $note id, name, value, title, tag, modifier (client|team), placeholder, hint.
 * @return void
 */
function mankai_quote_editor_echo_note( array $note ) {
	$lock = 'team' === $note['modifier'] ? '<span class="dashicons dashicons-lock" aria-hidden="true"></span>' : '';

	echo '<section class="cp-doc-editor__section">';
	echo '<div class="cp-doc-editor__section-head"><label class="cp-doc-editor__section-title" for="' . esc_attr( $note['id'] ) . '">' . esc_html( $note['title'] ) . '</label>';
	echo '<span class="cp-doc-editor__tag cp-doc-editor__tag--' . esc_attr( $note['modifier'] ) . '">' . $lock . esc_html( $note['tag'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $lock is a fixed icon.
	echo '<textarea class="crm-field__input" id="' . esc_attr( $note['id'] ) . '" name="' . esc_attr( $note['name'] ) . '" rows="6" placeholder="' . esc_attr( $note['placeholder'] ) . '">' . esc_textarea( $note['value'] ) . '</textarea>';
	echo '<p class="cp-doc-editor__hint">' . esc_html( $note['hint'] ) . '</p>';
	echo '</section>';
}
