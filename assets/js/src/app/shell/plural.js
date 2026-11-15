/**
 * The locale's plural rule, read from the Plural-Forms header PHP sends
 * ("nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);").
 *
 * The expression is C: n, whole numbers, ( ), ! * / % + - < <= > >= == != && || ? :. It is read
 * by the small parser below into a function; nothing is ever evaluated as code (no eval, no
 * Function). An expression it cannot read gives the English rule.
 */

const TOKEN = /\s*(\d+|n|&&|\|\||==|!=|<=|>=|[-+*/%<>!?:()])/y;

const BINARY = {
	'||': [ 1, ( a, b ) => ( a || b ? 1 : 0 ) ],
	'&&': [ 2, ( a, b ) => ( a && b ? 1 : 0 ) ],
	'==': [ 3, ( a, b ) => ( a === b ? 1 : 0 ) ],
	'!=': [ 3, ( a, b ) => ( a !== b ? 1 : 0 ) ],
	'<': [ 4, ( a, b ) => ( a < b ? 1 : 0 ) ],
	'<=': [ 4, ( a, b ) => ( a <= b ? 1 : 0 ) ],
	'>': [ 4, ( a, b ) => ( a > b ? 1 : 0 ) ],
	'>=': [ 4, ( a, b ) => ( a >= b ? 1 : 0 ) ],
	'+': [ 5, ( a, b ) => a + b ],
	'-': [ 5, ( a, b ) => a - b ],
	'*': [ 6, ( a, b ) => a * b ],
	'/': [ 6, ( a, b ) => ( b ? Math.trunc( a / b ) : 0 ) ],
	'%': [ 6, ( a, b ) => ( b ? a % b : 0 ) ],
};

/**
 * The expression's tokens.
 *
 * @param {string} text The expression.
 * @return {string[]} The tokens.
 */
function tokens( text ) {
	const out = [];
	TOKEN.lastIndex = 0;
	while ( TOKEN.lastIndex < text.length ) {
		const at = TOKEN.lastIndex;
		const match = TOKEN.exec( text );
		if ( ! match ) {
			if ( /^\s*$/.test( text.slice( at ) ) ) {
				break;
			}
			throw new Error( 'plural' );
		}
		out.push( match[ 1 ] );
	}
	return out;
}

/**
 * Reads tokens into a function of n (precedence climbing).
 *
 * @param {string[]} list The tokens.
 * @return {Function} ( n ) => number.
 */
function parse( list ) {
	let at = 0;
	const peek = () => list[ at ];
	const take = ( want ) => {
		if ( undefined !== want && list[ at ] !== want ) {
			throw new Error( 'plural' );
		}
		return list[ at++ ];
	};
	const unary = () => {
		const token = take();
		if ( '!' === token ) {
			const inner = unary();
			return ( n ) => ( inner( n ) ? 0 : 1 );
		}
		if ( '-' === token ) {
			const inner = unary();
			return ( n ) => -inner( n );
		}
		if ( '(' === token ) {
			const inner = ternary();
			take( ')' );
			return inner;
		}
		if ( 'n' === token ) {
			return ( n ) => n;
		}
		if ( /^\d+$/.test( token || '' ) ) {
			const value = Number( token );
			return () => value;
		}
		throw new Error( 'plural' );
	};
	const binary = ( min ) => {
		let left = unary();
		while ( BINARY[ peek() ] && BINARY[ peek() ][ 0 ] >= min ) {
			const [ level, apply ] = BINARY[ take() ];
			const right = binary( level + 1 );
			const before = left;
			left = ( n ) => apply( before( n ), right( n ) );
		}
		return left;
	};
	const ternary = () => {
		const test = binary( 1 );
		if ( '?' !== peek() ) {
			return test;
		}
		take( '?' );
		const yes = ternary();
		take( ':' );
		const no = ternary();
		return ( n ) => ( test( n ) ? yes( n ) : no( n ) );
	};
	const whole = ternary();
	if ( at !== list.length ) {
		throw new Error( 'plural' );
	}
	return whole;
}

/**
 * The plural rule of a Plural-Forms header (or of its plural= expression alone).
 *
 * @param {string} header The header.
 * @return {Function} ( n ) => index of the form; the English rule when the header cannot be read.
 */
export function pluralRule( header ) {
	const english = ( n ) => ( 1 === n ? 0 : 1 );
	const text = String( header || '' );
	const found = /plural\s*=\s*([^;]+);?\s*$/.exec( text );
	const nplurals = /nplurals\s*=\s*(\d+)/.exec( text );
	try {
		const rule = parse( tokens( found ? found[ 1 ] : text ) );
		const most = nplurals ? Number( nplurals[ 1 ] ) - 1 : Infinity;
		return ( n ) =>
			Math.max(
				0,
				Math.min(
					most,
					Number( rule( Math.abs( Math.trunc( n ) ) ) ) || 0
				)
			);
	} catch {
		return english;
	}
}
