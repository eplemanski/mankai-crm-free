<?php
/**
 * The invoice editor's tabbed pane (route `invoices-edit`, editor.php):
 * Items, Details, Payment and Notes.
 *
 * Every input posts the name mankai_portal_save_general_invoice_core() reads, so
 * the same form feeds the preview and the save (editor-ajax.php). No totals
 * here: the preview is the one place money is added up.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tab row. "Preview" only shows on a phone, where the preview has no room beside the pane.
 *
 * @return void
 */
function mankai_portal_invoice_editor_echo_tabs() {
	$tabs = array(
		'items'   => __( 'Items', 'mankai-crm' ),
		'details' => __( 'Details', 'mankai-crm' ),
		'payment' => __( 'Payment', 'mankai-crm' ),
		'notes'   => __( 'Notes', 'mankai-crm' ),
		'preview' => __( 'Preview', 'mankai-crm' ),
	);
	echo '<div class="cp-doc-editor__tabs" role="tablist" aria-label="' . esc_attr__( 'Invoice sections', 'mankai-crm' ) . '">';
	foreach ( $tabs as $key => $label ) {
		$on       = 'items' === $key;
		$controls = 'preview' === $key ? 'cp-doc-editor-preview' : 'cp-doc-editor-panel-' . $key;
		echo '<button type="button" role="tab" class="cp-doc-editor__tab' . ( $on ? ' is-active' : '' ) . ( 'preview' === $key ? ' cp-doc-editor__tab--preview' : '' ) . '"'
			. ' id="cp-doc-editor-tab-' . esc_attr( $key ) . '" data-tab="' . esc_attr( $key ) . '" aria-controls="' . esc_attr( $controls ) . '"'
			. ' aria-selected="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $on ? '0' : '-1' ) . '">' . esc_html( $label ) . '</button>';
	}
	echo '</div>';
}

/**
 * Open one tab panel.
 *
 * @param string $key    Tab key.
 * @param bool   $active Whether it shows first.
 * @return void
 */
function mankai_portal_invoice_editor_panel_open( $key, $active = false ) {
	echo '<div class="cp-doc-editor__panel' . ( $active ? ' is-active' : '' ) . '" id="cp-doc-editor-panel-' . esc_attr( $key ) . '" data-panel="' . esc_attr( $key ) . '"'
		. ' role="tabpanel" aria-labelledby="cp-doc-editor-tab-' . esc_attr( $key ) . '"' . ( $active ? '' : ' hidden' ) . '>';
}

/**
 * A chevron for a disclosure (never a triangle).
 *
 * @return string
 */
function mankai_portal_invoice_editor_chevron() {
	return '<svg class="cp-doc-editor__chevron" viewBox="0 0 10 6" width="10" height="6" aria-hidden="true" focusable="false">'
		. '<path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/**
 * A field label outside .crm-field, for fields with a button inside them.
 *
 * @param string $input_id Input id.
 * @param string $label    Text.
 * @return void
 */
function mankai_portal_invoice_editor_echo_label( $input_id, $label ) {
	echo '<label class="cp-doc-editor__label" for="' . esc_attr( $input_id ) . '">' . esc_html( $label ) . '</label>';
}

/**
 * One line row: the description with Remove beside it, Qty and Unit price,
 * then the line's note. Its total shows on the preview, not here. `$index` is
 * the row key in cp_general_invoice_rows[]; the template row uses `__i__`,
 * which the script swaps for the next key.
 *
 * @param string               $index  Row key.
 * @param array<string,string> $row    mankai_portal_invoice_editor_form_row() shape.
 * @param string               $symbol Currency symbol.
 * @return void
 */
function mankai_portal_invoice_editor_echo_line( $index, array $row, $symbol ) {
	$name = 'cp_general_invoice_rows[' . $index . ']';
	$id   = 'cp-doc-editor-line-' . $index;

	echo '<div class="cp-doc-editor__line" data-row="' . esc_attr( $index ) . '">';
	echo '<input type="hidden" name="' . esc_attr( $name . '[id]' ) . '" value="' . esc_attr( $row['id'] ) . '" />';
	echo '<div class="cp-doc-editor__line-head">';
	echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-label' ) . '">' . esc_html__( 'Description', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input cp-doc-editor__line-desc" id="' . esc_attr( $id . '-label' ) . '" name="' . esc_attr( $name . '[label]' ) . '" value="' . esc_attr( $row['label'] ) . '" placeholder="' . esc_attr__( 'Description', 'mankai-crm' ) . '" />';
	echo '<button type="button" class="cp-doc-editor__line-remove" data-remove-line aria-label="' . esc_attr__( 'Remove this line', 'mankai-crm' ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
	echo '</div>';

	echo '<div class="cp-doc-editor__line-nums">';
	echo '<div class="crm-field cp-doc-editor__qty"><label for="' . esc_attr( $id . '-qty' ) . '">' . esc_html__( 'Qty', 'mankai-crm' ) . '</label>';
	echo '<input type="number" class="crm-field__input" id="' . esc_attr( $id . '-qty' ) . '" name="' . esc_attr( $name . '[qty]' ) . '" value="' . esc_attr( $row['qty'] ) . '" min="0" step="any" inputmode="decimal" /></div>';
	echo '<div class="crm-field cp-doc-editor__price"><label for="' . esc_attr( $id . '-price' ) . '">' . esc_html__( 'Unit price', 'mankai-crm' ) . '</label>';
	echo '<span class="crm-field__money"><span class="crm-field__money-prefix" aria-hidden="true">' . esc_html( $symbol ) . '</span>';
	echo '<input type="number" class="crm-field__input" id="' . esc_attr( $id . '-price' ) . '" name="' . esc_attr( $name . '[unit_price]' ) . '" value="' . esc_attr( $row['unit_price'] ) . '" min="0" step="0.01" inputmode="decimal" placeholder="0.00" /></span></div>';
	echo '</div>';

	echo '<details class="cp-doc-editor__note"' . ( '' !== trim( $row['note'] ) ? ' open' : '' ) . '>';
	echo '<summary class="cp-doc-editor__note-toggle"><span>' . esc_html__( 'Note on this line', 'mankai-crm' ) . '</span>' . mankai_portal_invoice_editor_chevron() . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-note' ) . '">' . esc_html__( 'Note on this line', 'mankai-crm' ) . '</label>';
	echo '<textarea class="crm-field__input cp-doc-editor__note-input" id="' . esc_attr( $id . '-note' ) . '" name="' . esc_attr( $name . '[note]' ) . '" rows="2" placeholder="' . esc_attr__( 'Shown under this line on the invoice', 'mankai-crm' ) . '">' . esc_textarea( $row['note'] ) . '</textarea>';
	echo '</details>';
	echo '</div>';
}

/**
 * Items: the line rows, Add line, and the row template.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_items_panel( array $ctx ) {
	$symbol = (string) mankai_portal_get_currency_symbol( (string) $ctx['currency'] );
	$rows   = array_values( $ctx['rows'] );

	mankai_portal_invoice_editor_panel_open( 'items', true );
	echo '<div class="cp-doc-editor__lines" id="cp-doc-editor-lines" data-next-row="' . esc_attr( (string) count( $rows ) ) . '">';
	foreach ( $rows as $index => $row ) {
		mankai_portal_invoice_editor_echo_line( (string) $index, $row, $symbol );
	}
	echo '</div>';
	echo '<button type="button" class="crm-btn crm-btn--primary crm-btn--sm cp-doc-editor__add" id="cp-doc-editor-add-line">'
		. '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>'
		. '<span>' . esc_html__( 'Add line', 'mankai-crm' ) . '</span></button>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'Each line’s total shows on the preview. A line with no price is left off the invoice.', 'mankai-crm' ) . '</p>';
	echo '<template id="cp-doc-editor-line-tpl">';
	mankai_portal_invoice_editor_echo_line( '__i__', mankai_portal_invoice_editor_form_row( array() ), $symbol );
	echo '</template>';
	echo '</div>';
}

/**
 * The client picker: a search field with the client list under it.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_client_field( array $ctx ) {
	$clients = mankai_portal_invoice_editor_client_choices( (int) $ctx['client_id'] );
	$current = $clients[ (int) $ctx['client_id'] ] ?? null;

	echo '<div class="cp-doc-editor__field">';
	mankai_portal_invoice_editor_echo_label( 'cp-doc-editor-client-search', __( 'Client', 'mankai-crm' ) );
	echo '<div class="cp-doc-editor__affix cp-doc-editor__combo">';
	echo '<input type="hidden" name="cp_general_invoice_client" id="cp-doc-editor-client" value="' . esc_attr( $current ? (string) $ctx['client_id'] : '' ) . '" />';
	echo '<input type="text" class="crm-field__input" id="cp-doc-editor-client-search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="cp-doc-editor-client-list" autocomplete="off"'
		. ' value="' . esc_attr( $current ? $current['label'] : '' ) . '" placeholder="' . esc_attr__( 'Search your clients', 'mankai-crm' ) . '" />';
	echo '<button type="button" class="cp-doc-editor__affix-btn" id="cp-doc-editor-client-clear"' . ( $current ? '' : ' hidden' ) . '>' . esc_html__( 'Clear', 'mankai-crm' ) . '</button>';
	echo '<ul class="cp-doc-editor__options" id="cp-doc-editor-client-list" role="listbox" aria-label="' . esc_attr__( 'Clients', 'mankai-crm' ) . '" hidden>';
	foreach ( $clients as $uid => $client ) {
		echo '<li class="cp-doc-editor__option" role="option" id="cp-doc-editor-client-' . esc_attr( (string) $uid ) . '" data-id="' . esc_attr( (string) $uid ) . '" data-label="' . esc_attr( $client['label'] ) . '" aria-selected="false">'
			. '<span class="cp-doc-editor__option-name">' . esc_html( $client['name'] ) . '</span>'
			. ( '' !== $client['email'] ? '<span class="cp-doc-editor__option-email">' . esc_html( $client['email'] ) . '</span>' : '' ) . '</li>';
	}
	echo '<li class="cp-doc-editor__options-empty" id="cp-doc-editor-client-empty" role="presentation" hidden>' . esc_html__( 'No client matches that.', 'mankai-crm' ) . '</li>';
	echo '</ul></div></div>';
}

/**
 * Users to bill, as the old editor listed them (up to 500, by name), plus the current client.
 *
 * @param int $current_id The invoice's client.
 * @return array<int,array{name:string,email:string,label:string}>
 */
function mankai_portal_invoice_editor_client_choices( $current_id ) {
	$users   = get_users(
		array(
			'fields'  => array( 'ID', 'display_name', 'user_email' ),
			'orderby' => 'display_name',
			'order'   => 'ASC',
			'number'  => 500,
		)
	);
	$current = $current_id > 0 ? get_userdata( $current_id ) : false;
	if ( $current ) {
		array_unshift( $users, $current );
	}

	$out = array();
	foreach ( (array) $users as $user ) {
		$uid = absint( $user->ID );
		if ( ! $uid || isset( $out[ $uid ] ) ) {
			continue;
		}
		$name        = trim( (string) $user->display_name );
		$name        = '' !== $name ? $name : sprintf( /* translators: %d: user ID. */ __( 'User #%d', 'mankai-crm' ), $uid );
		$email       = sanitize_email( (string) $user->user_email );
		$out[ $uid ] = array(
			'name'  => $name,
			'email' => $email,
			'label' => '' !== $email ? $name . ' (' . $email . ')' : $name,
		);
	}
	return $out;
}

/**
 * A Settings tab's address, or '' where the shell has none.
 *
 * @param string $tab Settings tab key (invoicing-plans, invoicing-tax).
 * @return string
 */
function mankai_portal_invoice_editor_settings_url( $tab ) {
	return function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ? (string) mankai_admin_portal_get_settings_tab_url( $tab ) : '';
}

/**
 * The due date's hint: the studio's default number of days.
 *
 * @return string
 */
function mankai_portal_invoice_editor_due_hint() {
	$days = mankai_portal_invoice_default_due_days();
	/* translators: %d: number of days. */
	return sprintf( _n( 'Leave it empty to use your default: due %d day after the invoice is issued.', 'Leave it empty to use your default: due %d days after the invoice is issued.', $days, 'mankai-crm' ), $days );
}

/**
 * What choosing Open means: whether it also emails the client.
 *
 * @param bool $open_mail Whether opening emails the client (mankai_portal_invoice_ready_email_is_on()).
 * @return string
 */
function mankai_portal_invoice_editor_open_sub( $open_mail ) {
	return $open_mail
		? __( 'Saving puts it in your client’s portal, ready to pay, and emails them a link. It needs a client.', 'mankai-crm' )
		: __( 'Saving puts it in your client’s portal, ready to pay. It needs a client.', 'mankai-crm' );
}

/**
 * The Tax switch's words: the tax's name, the studio's rate, whether that rate is 0%, and the recalculate line an
 * invoice saved at another rate carries.
 *
 * @param float|null $locked The rate the invoice was saved with (mankai_portal_get_locked_tax_rate()), or null.
 * @return array{label:string,sub:string,zero:bool,recalc:?string}
 */
function mankai_portal_invoice_editor_tax_words( $locked ) {
	$rate = (float) mankai_portal_get_sales_tax_rate_percent();
	return array(
		'label'  => (string) mankai_portal_get_sales_tax_label(),
		/* translators: %s: the studio's tax rate, e.g. 8.25 */
		'sub'    => sprintf( __( 'Your rate, %s%%, is added to every line.', 'mankai-crm' ), number_format_i18n( $rate, 2 ) ),
		'zero'   => $rate <= 0,
		/* translators: %s: the tax rate this invoice was saved with, e.g. 8.25 */
		'recalc' => null === $locked ? null : sprintf( __( 'Recalculate tax at today’s rate. This invoice was saved at %s%%.', 'mankai-crm' ), number_format_i18n( (float) $locked, 2 ) ),
	);
}

/**
 * Due date, with "Use default" inside the field while it holds a date.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_due_field( array $ctx ) {
	$settings = mankai_portal_invoice_editor_settings_url( 'invoicing-plans' );

	echo '<div class="cp-doc-editor__field">';
	mankai_portal_invoice_editor_echo_label( 'cp-doc-editor-due', __( 'Due date', 'mankai-crm' ) );
	echo '<div class="cp-doc-editor__affix">';
	echo '<input type="date" class="crm-field__input" id="cp-doc-editor-due" name="cp_general_invoice_due_date" value="' . esc_attr( (string) $ctx['due'] ) . '" aria-describedby="cp-doc-editor-due-hint" />';
	echo '<button type="button" class="cp-doc-editor__affix-btn" id="cp-doc-editor-due-clear"' . ( '' === (string) $ctx['due'] ? ' hidden' : '' ) . '>' . esc_html__( 'Use default', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '<p class="cp-doc-editor__hint" id="cp-doc-editor-due-hint">';
	echo esc_html( mankai_portal_invoice_editor_due_hint() );
	if ( '' !== $settings ) {
		echo ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Change the default', 'mankai-crm' ) . '</a>';
	}
	echo '</p></div>';
}

/**
 * One radio choice card.
 *
 * @param string $name    Input name.
 * @param string $value   Input value.
 * @param bool   $checked Checked.
 * @param string $title   Bold line.
 * @param string $sub     What choosing it means.
 * @return void
 */
function mankai_portal_invoice_editor_echo_choice( $name, $value, $checked, $title, $sub ) {
	echo '<label class="cp-doc-editor__choice"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $checked ? ' checked' : '' ) . ' />';
	echo '<span class="cp-doc-editor__choice-text"><span class="cp-doc-editor__choice-title">' . esc_html( $title ) . '</span>';
	echo '<span class="cp-doc-editor__choice-sub">' . esc_html( $sub ) . '</span></span></label>';
}

/**
 * Draft or open. A draft becomes open on a save with "Open" chosen (the save
 * publishes it); an open invoice cannot go back to draft, so it only says so.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_status_field( array $ctx ) {
	$is_draft = ! empty( $ctx['is_draft'] );

	echo '<div class="cp-doc-editor__field">';
	if ( $is_draft ) {
		echo '<fieldset class="cp-doc-editor__choices" id="cp-doc-editor-status">';
		echo '<legend class="cp-doc-editor__label">' . esc_html__( 'Status', 'mankai-crm' ) . '</legend>';
		mankai_portal_invoice_editor_echo_choice( 'cp_general_invoice_save_as_draft', '1', true, __( 'Draft', 'mankai-crm' ), __( 'Only your team sees it. Save as often as you like.', 'mankai-crm' ) );
		mankai_portal_invoice_editor_echo_choice(
			'cp_general_invoice_save_as_draft',
			'',
			false,
			__( 'Open', 'mankai-crm' ),
			mankai_portal_invoice_editor_open_sub( ! empty( $ctx['open_mail'] ) )
		);
		echo '</fieldset>';
	} else {
		echo '<span class="cp-doc-editor__label">' . esc_html__( 'Status', 'mankai-crm' ) . '</span>';
	}
	// Shown by the script once a save opens a draft.
	echo '<p class="cp-doc-editor__status-note" id="cp-doc-editor-status-open"' . ( $is_draft ? ' hidden' : '' ) . '><span class="cp-doc-editor__choice-title">' . esc_html__( 'Open', 'mankai-crm' ) . '</span> '
		. esc_html__( 'Your client can see this invoice in their portal and pay it.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}

/**
 * Details: title, client, due date and status.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_details_panel( array $ctx ) {
	mankai_portal_invoice_editor_panel_open( 'details' );
	echo '<div class="crm-field cp-doc-editor__field"><label for="cp-doc-editor-title">' . esc_html__( 'Invoice title', 'mankai-crm' ) . '</label>';
	echo '<input type="text" class="crm-field__input" id="cp-doc-editor-title" name="cp_general_invoice_title" value="' . esc_attr( (string) $ctx['title'] ) . '" placeholder="' . esc_attr__( 'e.g. Wedding photography', 'mankai-crm' ) . '" /></div>';
	mankai_portal_invoice_editor_echo_client_field( $ctx );
	mankai_portal_invoice_editor_echo_due_field( $ctx );
	mankai_portal_invoice_editor_echo_status_field( $ctx );
	if ( ! empty( $ctx['is_print'] ) ) {
		echo '<p class="cp-doc-editor__hint">' . esc_html__( 'This invoice is for a print order, so it stays in the print order billing category.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
}

/**
 * One number field in the plan grid.
 *
 * @param array<int,string> $spec Input id, name, label, value, min, max ('' for none), step.
 * @return void
 */
function mankai_portal_invoice_editor_echo_number( array $spec ) {
	list( $id, $name, $label, $value, $min, $max, $step ) = $spec;
	echo '<div class="crm-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	echo '<input type="number" class="crm-field__input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"'
		. ' min="' . esc_attr( $min ) . '"' . ( '' !== $max ? ' max="' . esc_attr( $max ) . '"' : '' ) . ' step="' . esc_attr( $step ) . '" inputmode="decimal" /></div>';
}

/**
 * The deposit + plan fields: a preset, then the numbers it fills in.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_plan_fields( array $ctx ) {
	$settings = mankai_portal_invoice_editor_settings_url( 'invoicing-plans' );

	echo '<div class="cp-doc-editor__plan" id="cp-doc-editor-plan"' . ( 'deposit_and_plan' === $ctx['mode'] ? '' : ' hidden' ) . '>';
	if ( ! empty( $ctx['presets'] ) ) {
		echo '<div class="crm-field"><label for="cp-doc-editor-preset">' . esc_html__( 'Payment plan', 'mankai-crm' ) . '</label>';
		echo '<select class="crm-field__input" id="cp-doc-editor-preset" name="cp_general_invoice_payment_plan_preset">';
		echo '<option value="">' . esc_html__( 'Custom plan', 'mankai-crm' ) . '</option>';
		foreach ( $ctx['presets'] as $key => $preset ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $ctx['preset'], (string) $key, false ) . '>' . esc_html( (string) $preset['label'] ) . '</option>';
		}
		echo '</select><p class="cp-doc-editor__hint">' . esc_html__( 'A preset fills in the numbers below. Change any of them for a custom plan.', 'mankai-crm' ) . '</p></div>';
	} elseif ( '' !== $settings ) {
		echo '<p class="cp-doc-editor__hint">' . esc_html__( 'Save plans you use often as presets in Settings.', 'mankai-crm' ) . ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Set up presets', 'mankai-crm' ) . '</a></p>';
	}

	echo '<div class="cp-doc-editor__grid">';
	$inputs = array(
		array( 'cp-doc-editor-deposit', 'cp_general_invoice_deposit_percent', __( 'Deposit %', 'mankai-crm' ), (string) $ctx['deposit'], '0', '100', '1' ),
		array( 'cp-doc-editor-months', 'cp_general_invoice_plan_months', __( 'Monthly payments', 'mankai-crm' ), (string) $ctx['months'], '0', '', '1' ),
		array( 'cp-doc-editor-fee', 'cp_general_invoice_finance_charge_percent', __( 'Plan fee %', 'mankai-crm' ), (string) $ctx['fee'], '0', '', '0.01' ),
		array( 'cp-doc-editor-due-day', 'cp_general_invoice_billing_due_day', __( 'Due day of the month', 'mankai-crm' ), $ctx['due_day'] ? (string) $ctx['due_day'] : '', '1', '31', '1' ),
	);
	foreach ( $inputs as $input ) {
		mankai_portal_invoice_editor_echo_number( $input );
	}
	echo '<div class="crm-field cp-doc-editor__span"><label for="cp-doc-editor-start">' . esc_html__( 'Payments start', 'mankai-crm' ) . '</label>';
	echo '<input type="date" class="crm-field__input" id="cp-doc-editor-start" name="cp_general_invoice_billing_start" value="' . esc_attr( (string) $ctx['billing_start'] ) . '" /></div>';
	echo '</div>';
	echo '<p class="cp-doc-editor__hint">' . esc_html__( 'The deposit is due on the invoice’s due date. Monthly payments then fall on the due day, from the start date.', 'mankai-crm' ) . '</p>';
	echo '</div>';
}

/**
 * Sales tax on or off, and the rate lock an existing invoice may carry.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_tax_fields( array $ctx ) {
	$words    = mankai_portal_invoice_editor_tax_words( $ctx['tax_locked'] );
	$settings = mankai_portal_invoice_editor_settings_url( 'invoicing-tax' );

	echo '<label class="cp-doc-editor__switch-row" for="cp-doc-editor-tax">';
	echo '<span class="cp-doc-editor__choice-text"><span class="cp-doc-editor__choice-title">' . esc_html( $words['label'] ) . '</span>';
	echo '<span class="cp-doc-editor__choice-sub">' . esc_html( $words['sub'] ) . '</span></span>';
	echo '<span class="cp-doc-editor__switch"><input type="checkbox" id="cp-doc-editor-tax" name="cp_general_invoice_taxes_enabled" value="1"' . checked( ! empty( $ctx['tax_on'] ), true, false ) . ' />';
	echo '<span class="cp-doc-editor__switch-track" aria-hidden="true"></span></span></label>';
	if ( $words['zero'] ) {
		echo '<p class="cp-doc-editor__warn" id="cp-doc-editor-tax-zero"' . ( empty( $ctx['tax_on'] ) ? ' hidden' : '' ) . '>' . esc_html__( 'Your rate is 0%, so no tax is added yet.', 'mankai-crm' );
		if ( '' !== $settings ) {
			echo ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Set your rate', 'mankai-crm' ) . '</a>';
		}
		echo '</p>';
	}

	if ( null === $words['recalc'] ) {
		return;
	}
	echo '<label class="cp-doc-editor__check"><input type="checkbox" name="cp_general_invoice_tax_recalc" value="1"' . checked( ! empty( $ctx['tax_recalc'] ), true, false ) . ' />';
	echo '<span>' . esc_html( $words['recalc'] ) . '</span></label>';
}

/**
 * Payment: pay in full or deposit + plan, the plan, and sales tax.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_payment_panel( array $ctx ) {
	mankai_portal_invoice_editor_panel_open( 'payment' );
	echo '<fieldset class="cp-doc-editor__choices">';
	echo '<legend class="cp-doc-editor__label">' . esc_html__( 'How your client pays', 'mankai-crm' ) . '</legend>';
	mankai_portal_invoice_editor_echo_choice( 'cp_general_invoice_payment_mode', 'pay_in_full', 'deposit_and_plan' !== $ctx['mode'], __( 'Pay in full', 'mankai-crm' ), __( 'One payment for the whole invoice.', 'mankai-crm' ) );
	mankai_portal_invoice_editor_echo_choice( 'cp_general_invoice_payment_mode', 'deposit_and_plan', 'deposit_and_plan' === $ctx['mode'], __( 'Deposit + plan', 'mankai-crm' ), __( 'A deposit first, then the rest in monthly payments.', 'mankai-crm' ) );
	echo '</fieldset>';
	mankai_portal_invoice_editor_echo_plan_fields( $ctx );
	echo '<div class="cp-doc-editor__section-label">' . esc_html__( 'Tax', 'mankai-crm' ) . '</div>';
	mankai_portal_invoice_editor_echo_tax_fields( $ctx );
	echo '</div>';
}

/**
 * Notes: the team's internal notes, never shown to the client.
 *
 * @param array<string,mixed> $ctx mankai_portal_invoice_editor_context().
 * @return void
 */
function mankai_portal_invoice_editor_echo_notes_panel( array $ctx ) {
	mankai_portal_invoice_editor_panel_open( 'notes' );
	echo '<p class="cp-doc-editor__private"><span class="dashicons dashicons-lock" aria-hidden="true"></span>'
		. '<span><strong>' . esc_html__( 'Only your team sees these notes.', 'mankai-crm' ) . '</strong> ' . esc_html__( 'They never appear on the invoice, in emails or in the client portal.', 'mankai-crm' ) . '</span></p>';
	echo '<div class="crm-field"><label for="cp-doc-editor-notes">' . esc_html__( 'Internal notes', 'mankai-crm' ) . '</label>';
	echo '<textarea class="crm-field__input" id="cp-doc-editor-notes" name="cp_general_invoice_admin_notes" rows="8" placeholder="' . esc_attr__( 'Payment context, agreements, follow-up details…', 'mankai-crm' ) . '">' . esc_textarea( (string) $ctx['notes'] ) . '</textarea></div>';
	echo '</div>';
}
