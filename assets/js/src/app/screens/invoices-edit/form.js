/**
 * The invoice editor's fields: what the form would post, by name (the resource puts them back under the form's
 * names, src/app/resources/invoice-editor.php), and the fields that follow each other as the PHP page's script makes
 * them (assets/js/invoice-editor.js): the plan shows for Deposit + plan, the 0% warning with the tax switch, Use
 * default with a due date; a preset fills the plan's numbers and a number changed by hand makes it a custom plan;
 * the due day follows the start date until it is changed by hand. Nothing here adds money up.
 */

import { postedValue } from '../doc-editor/markup.js';

/**
 * The form's fields as the resource takes them. A field the form only has in some states is sent only when it
 * is there and enabled, as a browser posts a form.
 *
 * @param {HTMLFormElement} form  The form.
 * @param {Object}          lines The rows (createLines()).
 * @return {Object} The arguments.
 */
export function formArgs( form, lines ) {
	const el = ( name ) => {
		const input = form.elements.namedItem( name );
		return input && ! input.disabled ? input : null;
	};
	const value = ( name ) => ( el( name ) ? postedValue( el( name ) ) : '' );
	const args = {
		id: parseInt( value( 'cp_general_invoice_id' ), 10 ) || 0,
		title: value( 'cp_general_invoice_title' ),
		client: value( 'cp_general_invoice_client' ),
		deposit: value( 'cp_general_invoice_deposit_percent' ),
		months: value( 'cp_general_invoice_plan_months' ),
		fee: value( 'cp_general_invoice_finance_charge_percent' ),
		due_day: value( 'cp_general_invoice_billing_due_day' ),
		start: value( 'cp_general_invoice_billing_start' ),
		due: value( 'cp_general_invoice_due_date' ),
		notes: value( 'cp_general_invoice_admin_notes' ),
		tax: Boolean(
			el( 'cp_general_invoice_taxes_enabled' ) &&
			el( 'cp_general_invoice_taxes_enabled' ).checked
		),
		rows: lines.rows( [ 'id', 'label', 'qty', 'unit_price', 'note' ] ),
	};
	const mode = form.querySelector(
		'input[name="cp_general_invoice_payment_mode"]:checked'
	);
	if ( mode ) {
		args.mode = mode.value;
	}
	if ( el( 'cp_general_invoice_payment_plan_preset' ) ) {
		args.preset = value( 'cp_general_invoice_payment_plan_preset' );
	}
	const recalc = el( 'cp_general_invoice_tax_recalc' );
	if ( recalc ) {
		args.tax_recalc = recalc.checked;
	}
	const draft = form.querySelector(
		'input[name="cp_general_invoice_save_as_draft"]:checked'
	);
	if ( draft && ! draft.disabled ) {
		args.draft = '1' === draft.value;
	}
	return args;
}

/**
 * The plan, the tax warning and the due date's Use default, kept in step with the fields.
 *
 * @param {HTMLFormElement} form    The form.
 * @param {Object[]}        presets The payment plan presets.
 * @return {Object} { sync(), onPlanField( event ) }.
 */
export function planFields( form, presets ) {
	const byId = ( id ) => form.querySelector( '#' + id );
	const plan = byId( 'cp-doc-editor-plan' );
	const preset = byId( 'cp-doc-editor-preset' );
	const start = byId( 'cp-doc-editor-start' );
	const dueDay = byId( 'cp-doc-editor-due-day' );
	const due = byId( 'cp-doc-editor-due' );
	const dueClear = byId( 'cp-doc-editor-due-clear' );
	const tax = byId( 'cp-doc-editor-tax' );
	const taxZero = byId( 'cp-doc-editor-tax-zero' );
	let applying = false;

	const startDay = () => {
		const parts = start ? String( start.value ).split( '-' ) : [];
		const day = 3 === parts.length ? parseInt( parts[ 2 ], 10 ) : NaN;
		return day >= 1 && day <= 31 ? day : null;
	};
	const set = ( input, value ) => {
		if ( input ) {
			input.value = null === value || undefined === value ? '' : value;
		}
	};
	let dueDayTouched =
		Boolean( dueDay ) &&
		'' !== dueDay.value &&
		parseInt( dueDay.value, 10 ) !== startDay();

	function sync() {
		const mode = form.querySelector(
			'input[name="cp_general_invoice_payment_mode"]:checked'
		);
		if ( plan ) {
			plan.hidden = ! mode || 'deposit_and_plan' !== mode.value;
		}
		if ( taxZero && tax ) {
			taxZero.hidden = ! tax.checked;
		}
		syncDue();
	}
	function syncDue() {
		if ( dueClear && due ) {
			dueClear.hidden = ! due.value;
		}
	}
	function applyPreset( key ) {
		const p = presets.find( ( item ) => String( item.key ) === key );
		if ( ! p ) {
			return;
		}
		applying = true;
		set( byId( 'cp-doc-editor-deposit' ), p.deposit_percent );
		set( byId( 'cp-doc-editor-months' ), p.plan_months );
		set( byId( 'cp-doc-editor-fee' ), p.finance_charge_percent );
		if ( p.billing_start_date ) {
			set( start, p.billing_start_date );
		}
		const day = startDay();
		if ( null !== day ) {
			set( dueDay, day );
		} else if ( null !== p.billing_due_day ) {
			set( dueDay, p.billing_due_day || '' );
		}
		dueDayTouched = false;
		applying = false;
	}
	function onPlanField( event ) {
		const target = event.target;
		if ( applying || ! plan || ! plan.contains( target ) ) {
			return;
		}
		if ( target === preset ) {
			applyPreset( preset.value );
			return;
		}
		// A number changed by hand makes this a custom plan.
		if ( preset ) {
			preset.value = '';
		}
		if ( target === start && ! dueDayTouched ) {
			set( dueDay, startDay() );
		}
		if ( target === dueDay ) {
			dueDayTouched =
				'' !== dueDay.value &&
				parseInt( dueDay.value, 10 ) !== startDay();
		}
	}
	return { sync, syncDue, onPlanField };
}
