/**
 * Putting the form's held fields on its controls, and A drawer is printed with
 * the values the stored type has; the fields the resource holds are those after the page's own rewrites (the way to pay
 * sets the deposit fields, phases are numbered), so they are laid over the controls once the drawers are drawn.
 */

/**
 * Puts one field's value on the controls of that name: a text control takes the values in the order the name appears
 * (a switch's hidden "off" first), a box or radio is checked when its value is among them, a select chooses its option.
 *
 * @param {Element}         scope The form, or the part of it to put the value in.
 * @param {string}          name  The field name.
 * @param {string|string[]} value The value, or the values the name posts.
 */
export function putField( scope, name, value ) {
	const values = [].concat( value );
	let next = 0;
	for ( const el of scope.querySelectorAll( 'input, select, textarea' ) ) {
		if ( el.name !== name ) {
			continue;
		}
		if ( 'checkbox' === el.type || 'radio' === el.type ) {
			el.checked = values.includes( el.value );
		} else if ( 'select-multiple' === el.type ) {
			for ( const option of el.options ) {
				option.selected = values.includes( option.value );
			}
		} else {
			el.value = undefined === values[ next ] ? '' : values[ next ];
			next++;
		}
	}
}

/**
 * Lays held fields over the form's controls.
 *
 * @param {Element} scope  The form, or the part of it to put the values in.
 * @param {Object}  fields name => value, or the list of values.
 */
export function putFields( scope, fields ) {
	Object.keys( fields ).forEach( ( name ) =>
		putField( scope, name, fields[ name ] )
	);
}

/**
 * Sets the boxes that post nothing (the retainer box the page keeps).
 *
 * @param {Element} scope  The form, or the part of it the boxes are in.
 * @param {Object}  checks id => checked.
 */
export function putChecks( scope, checks ) {
	Object.keys( checks ).forEach( ( id ) => {
		const box = scope.querySelector( '#' + id );
		if ( box ) {
			box.checked = checks[ id ];
		}
	} );
}
