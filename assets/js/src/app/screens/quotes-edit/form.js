/**
 * The quote editor's fields: what the form would post, by name (the resource puts them back under the form's names,
 * src/app/resources/quote-editor.php), and the session type's fill-in, as the PHP page's script does it
 * (assets/js/quote-editor.js applyType(), addTypeLine()): a type fills the length and the deposit where they are
 * empty, and its price becomes a line once (never when a line has its name; after asking when the quote already
 * has priced lines). The values put in fields are PHP's (the type's price_field and retainer_field); the browser
 * only compares a price with zero to decide.
 */
import { toast, confirm } from '../../kit/feedback.js';
import { postedValue } from '../doc-editor/markup.js';

/**
 * The form's fields as the resource takes them.
 *
 * @param {HTMLFormElement} form  The form.
 * @param {Object}          lines The rows (createLines()).
 * @return {Object} The arguments.
 */
export function formArgs( form, lines ) {
	const value = ( name ) => {
		const input = form.elements.namedItem( name );
		return input && ! input.disabled ? postedValue( input ) : '';
	};
	const type = form.querySelector(
		'input[name="cp_quote_discount_type"]:checked'
	);
	const args = {
		id: parseInt( value( 'cp_quote_id' ), 10 ) || 0,
		title: value( 'cp_quote_title' ),
		client: value( 'cp_quote_client' ),
		valid: value( 'mankai_quote_valid_until' ),
		discount: value( 'cp_quote_discount_value' ),
		type: value( 'cp_quote_session_type' ),
		date: value( 'cp_quote_session_date' ),
		time: value( 'cp_quote_session_time' ),
		duration: value( 'cp_quote_session_duration' ),
		location: value( 'cp_quote_session_location' ),
		retainer: value( 'cp_quote_retainer' ),
		notes: value( 'cp_quote_notes' ),
		internal: value( 'cp_quote_internal_note' ),
		rows: lines.rows( [
			'id',
			'description',
			'qty',
			'unit_price',
			'note',
			'optional',
			'default_on',
		] ),
	};
	if ( type ) {
		args.discount_type = type.value;
	}
	return args;
}

/**
 * The session type's fill-in.
 *
 * @param {Object} s The editor (index.js): { form, lines, d, w, changed }.
 * @return {Function} ( select ) => fills in for the chosen type.
 */
export function typeFiller( s ) {
	const types = {};
	s.d.types.forEach( ( t ) => ( types[ t.key ] = t ) );
	const fillIn = ( text, t ) =>
		String( text || '' )
			.replace( '%1$s', t.label )
			.replace( '%2$s', t.price_text || '' );
	const rows = () => [ ...s.form.querySelectorAll( '.cp-doc-editor__line' ) ];
	const field = ( line, name ) =>
		line.querySelector( `input[name$="[${ name }]"]` );
	const setIfEmpty = ( id, value ) => {
		const input = s.form.querySelector( '#' + id );
		if ( input && ! input.value && value ) {
			input.value = String( value );
		}
	};

	function addTypeLine( t ) {
		const empty = rows().find(
			( line ) =>
				! field( line, 'description' ).value &&
				! field( line, 'unit_price' ).value
		);
		// Filled as the PHP page's script fills a row: the fields' values, not their markup.
		const line = empty || s.lines.add();
		field( line, 'description' ).value = t.label;
		field( line, 'unit_price' ).value = t.price_field;
		s.changed();
		toast( {
			variant: 'success',
			title: s.w.type_line_done,
			message: fillIn( s.w.type_line_added, t ),
		} );
	}

	return ( select ) => {
		const t = types[ select.value ];
		if ( ! t ) {
			return;
		}
		setIfEmpty( 'cp-doc-editor-duration', t.duration );
		setIfEmpty( 'cp-doc-editor-retainer', t.retainer_field );
		if (
			! t.priced ||
			rows().some(
				( line ) =>
					field( line, 'description' ).value.trim() === t.label
			)
		) {
			return;
		}
		if (
			! rows().some(
				( line ) => parseFloat( field( line, 'unit_price' ).value ) > 0
			)
		) {
			addTypeLine( t );
			return;
		}
		confirm( {
			title: s.w.type_line_title,
			message: fillIn( s.w.type_line_ask, t ),
			confirmLabel: s.w.type_line_add,
			cancelLabel: s.w.type_line_skip,
		} ).then( ( ok ) => ok && addTypeLine( t ) );
	};
}
