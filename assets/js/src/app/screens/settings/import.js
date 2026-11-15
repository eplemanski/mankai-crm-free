/**
 * Settings > Import, the wizard (the clients CSV import): choose or drop a .csv, preview it (`import.preview`),
 * match its columns, choose the email, confirm, then import it in chunks (`import.run`) with a progress bar and a
 * summary. The steps' markup is the page's nodes (src/features/import/clients-import.php); this binds to it by
 * the ids the PHP page's own script (assets/js/clients-import.js) binds to, and sends through the door instead of
 * admin-ajax, each write with a request id so a chunk sent twice imports once. Every word, the column fields and
 * the chunk size come in the page's data (`import`); nothing is decided here.
 */
import { ActionIds } from '../../shell/api.js';
import { confirmChoice } from '../../shell/legacy.js';
import { h, svg } from '../../shell/dom.js';

const RESOURCE = 'import';

/**
 * The elements the wizard works on.
 *
 * @param {Element} page The page element.
 * @return {Object} By name.
 */
function parts( page ) {
	const get = ( id ) => page.querySelector( '#' + id );
	return {
		file: get( 'cpimp-file' ),
		zone: get( 'cpimp-dropzone' ),
		name: get( 'cpimp-filename' ),
		clear: get( 'cpimp-clear' ),
		preview: get( 'cpimp-preview' ),
		msg: get( 'cpimp-upload-msg' ),
		map: get( 'cps-sec-import-map' ),
		cols: get( 'cpimp-cols' ),
		total: get( 'cpimp-total-hint' ),
		run: get( 'cpimp-run' ),
		cancel: get( 'cpimp-cancel' ),
		progress: get( 'cpimp-progress' ),
		bar: get( 'cpimp-bar-fill' ),
		runMsg: get( 'cpimp-run-msg' ),
		result: get( 'cpimp-result' ),
	};
}

/**
 * Puts a line in a message box.
 *
 * @param {Element} el      The box.
 * @param {string}  text    The line.
 * @param {boolean} isError Whether it is an error.
 */
function setMsg( el, text, isError ) {
	el.textContent = text || '';
	el.classList.toggle( 'is-error', Boolean( isError ) );
}

/**
 * The same field as every settings select, for one column.
 *
 * @param {Object} words The page's `import` data.
 * @param {number} idx   Column index.
 * @param {string} guess The field PHP guessed.
 * @param {string} label The column's name.
 * @return {HTMLElement} The field.
 */
function fieldSelect( words, idx, guess, label ) {
	const options = Object.keys( words.fields ).map( ( value ) => {
		const option = h( 'option', { value }, words.fields[ value ] );
		option.selected = value === guess;
		return option;
	} );
	return h(
		'div',
		{ class: 'cps-ctl cps-ctl--select cps-ctl--full' },
		h(
			'select',
			{
				class: 'cps-ctl__input cpimp-col',
				'data-idx': String( idx ),
				'aria-label': words.i18n.importAs.replace( '%s', label ),
			},
			options
		),
		svg(
			'svg',
			{
				class: 'cps-ctl__chevron',
				viewBox: '0 0 24 24',
				width: '16',
				height: '16',
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			svg( 'path', { d: 'M6 9l6 6 6-6' } )
		)
	);
}

/**
 * One row of the column table: the column, an example, and what to import it as.
 *
 * @param {Object} words  The page's `import` data.
 * @param {Object} data   The preview's answer.
 * @param {string} header The column's header.
 * @param {number} idx    Column index.
 * @return {HTMLElement} The row.
 */
function columnRow( words, data, header, idx ) {
	const label = header || words.i18n.column.replace( '%d', idx + 1 );
	const bits = ( data.sample || [] )
		.map( ( row ) =>
			row && null !== row[ idx ] && undefined !== row[ idx ]
				? row[ idx ]
				: ''
		)
		.filter( Boolean )
		.slice( 0, 2 );
	return h(
		'tr',
		null,
		h( 'td', null, label ),
		h( 'td', { class: 'cps-import__sample' }, bits.join( ', ' ) ),
		h(
			'td',
			null,
			fieldSelect(
				words,
				idx,
				( data.guess && data.guess[ idx ] ) || '',
				label
			)
		)
	);
}

/**
 * The wizard's state and steps: one object per page shown.
 */
class Wizard {
	/**
	 * @param {Object}  ctx   The screen's context.
	 * @param {Element} page  The page element.
	 * @param {Object}  words The page's `import` data: { i18n, fields }.
	 */
	constructor( ctx, page, words ) {
		this.ctx = ctx;
		this.page = page;
		this.words = words;
		this.el = parts( page );
		this.ids = new ActionIds();
		this.token = '';
		this.running = false;
	}

	/**
	 * One of the page's words.
	 *
	 * @param {string} key The word.
	 * @return {string} It.
	 */
	say( key ) {
		return this.words.i18n[ key ];
	}

	/** Shows the chosen file, or nothing. */
	showFile() {
		const el = this.el;
		const file = el.file.files && el.file.files[ 0 ];
		el.zone.classList.toggle( 'is-selected', Boolean( file ) );
		el.name.hidden = ! file;
		el.name.textContent = file ? file.name : '';
		el.clear.hidden = ! file;
		if ( file ) {
			setMsg( el.msg, '', false );
		}
	}

	/** Chosen file cleared. */
	reset() {
		this.el.file.value = '';
		this.showFile();
		setMsg( this.el.msg, '', false );
	}

	/**
	 * Sends one write through the door with its request id.
	 *
	 * @param {string} op   The operation.
	 * @param {Object} args Its arguments.
	 * @return {Promise<Object|null>} The answer, or null when the screen has gone.
	 */
	async send( op, args ) {
		const action = op + JSON.stringify( args );
		const answer = await this.ctx
			.ask( {
				id: 'write',
				resource: RESOURCE,
				op,
				args: Object.assign( {}, args, {
					request_id: this.ids.of( action ),
				} ),
			} )
			.catch( () => null );
		if ( answer ) {
			this.ids.settle( action, answer );
		}
		return answer;
	}

	/**
	 * Draws the column table of a preview and shows the second step.
	 *
	 * @param {Object} data The preview's answer.
	 */
	showMapping( data ) {
		const el = this.el;
		this.token = data.token;
		el.cols.replaceChildren(
			...( data.headers || [] ).map( ( header, idx ) =>
				columnRow( this.words, data, header, idx )
			)
		);
		el.total.textContent =
			1 === data.total
				? this.say( 'oneRow' )
				: this.say( 'rows' ).replace( '%d', data.total );
		el.map.hidden = false;
		el.result.hidden = true;
		el.progress.hidden = true;
		el.map.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
	}

	/** Reads the file and asks for its preview. */
	preview() {
		const el = this.el;
		if ( ! el.file.files || ! el.file.files.length ) {
			setMsg( el.msg, this.say( 'noFile' ), true );
			return;
		}
		setMsg( el.msg, this.say( 'reading' ), false );
		const reader = new this.ctx.root.ownerDocument.defaultView.FileReader();
		reader.onload = async ( event ) => {
			const answer = await this.send( 'preview', {
				csv_text: String( event.target.result || '' ),
			} );
			if ( ! answer ) {
				setMsg( el.msg, this.say( 'uploadFailed' ), true );
			} else if ( answer.ok && answer.data && answer.data.token ) {
				setMsg( el.msg, '', false );
				this.showMapping( answer.data );
			} else {
				setMsg(
					el.msg,
					( answer.error && answer.error.message ) ||
						this.say( 'error' ),
					true
				);
			}
		};
		reader.readAsText( el.file.files[ 0 ] );
	}

	/**
	 * The column choices as the old script gathers them.
	 *
	 * @return {{map:Object,emailMapped:boolean}} Column index => field.
	 */
	gather() {
		const map = {};
		let emailMapped = false;
		this.page.querySelectorAll( '.cpimp-col' ).forEach( ( select ) => {
			map[ select.getAttribute( 'data-idx' ) ] = select.value;
			emailMapped = emailMapped || 'email' === select.value;
		} );
		return { map, emailMapped };
	}

	/**
	 * Gives the buttons back and says how the import ended.
	 *
	 * @param {string}  text    The line.
	 * @param {boolean} isError Whether it is an error.
	 */
	stopped( text, isError ) {
		setMsg( this.el.runMsg, text, isError );
		this.el.run.disabled = false;
		this.el.cancel.disabled = false;
		this.running = false;
	}

	/**
	 * Shows the totals when the import has finished.
	 *
	 * @param {Object} totals The summed counts.
	 */
	finish( totals ) {
		this.stopped( this.say( 'doneMsg' ), false );
		this.el.result.replaceChildren(
			h( 'strong', null, this.say( 'doneMsg' ) ),
			...[
				[ 'created', totals.created ],
				[ 'skippedExisting', totals.skipped_existing ],
				[ 'skippedInvalid', totals.skipped_invalid ],
				[ 'failed', totals.failed ],
			].map( ( [ key, n ] ) =>
				h( 'div', null, this.say( key ).replace( '%d', n ) )
			)
		);
		this.el.result.hidden = false;
	}

	/**
	 * Imports chunk by chunk, until PHP says it is done.
	 *
	 * @param {Object} job { mapping, mode, totals }.
	 */
	async runFrom( job ) {
		let offset = 0;
		for (;;) {
			const answer = await this.send( 'run', {
				token: this.token,
				mapping: job.mapping,
				email_mode: job.mode,
				offset,
			} );
			if ( ! answer || ! answer.ok ) {
				this.stopped(
					answer
						? answer.error.message || this.say( 'error' )
						: this.say( 'midway' ),
					true
				);
				return;
			}
			const d = answer.data;
			Object.keys( job.totals ).forEach( ( key ) => {
				job.totals[ key ] += d[ key ];
			} );
			this.el.bar.style.width =
				( d.total
					? Math.min(
							100,
							Math.round( ( d.next_offset / d.total ) * 100 )
						)
					: 100 ) + '%';
			if ( d.done ) {
				this.finish( job.totals );
				return;
			}
			offset = d.next_offset;
		}
	}

	/** Import clicked: needs an Email column, then asks first. */
	async confirmAndRun() {
		const el = this.el;
		const g = this.gather();
		if ( ! g.emailMapped ) {
			setMsg( el.runMsg, this.say( 'needEmail' ), true );
			el.progress.hidden = false;
			return;
		}
		const yes = await confirmChoice( {
			title: this.say( 'confirmTitle' ),
			message: this.say( 'confirm' ),
			confirmLabel: this.say( 'confirmOk' ),
		} );
		if ( ! yes || this.running ) {
			return;
		}
		this.running = true;
		el.run.disabled = true;
		el.cancel.disabled = true;
		el.progress.hidden = false;
		el.result.hidden = true;
		setMsg( el.runMsg, this.say( 'importing' ), false );
		const checked = this.page.querySelector(
			'input[name="cpimp_email_mode"]:checked'
		);
		this.runFrom( {
			mapping: JSON.stringify( g.map ),
			mode: checked ? checked.value : 'none',
			totals: {
				created: 0,
				skipped_existing: 0,
				skipped_invalid: 0,
				failed: 0,
			},
		} );
	}

	/** Binds the steps' buttons. */
	bind() {
		const { ctx, el } = this;
		ctx.on( el.file, 'change', () => this.showFile() );
		ctx.on( el.clear, 'click', ( event ) => {
			event.preventDefault();
			event.stopPropagation();
			this.reset();
		} );
		ctx.on( el.cancel, 'click', () => {
			el.map.hidden = true;
			this.reset();
		} );
		ctx.on( el.preview, 'click', () => this.preview() );
		ctx.on( el.run, 'click', () => this.confirmAndRun() );
		bindDropzone( ctx, el, this.words, () => this.showFile() );
	}
}

/**
 * Starts the wizard on the page.
 *
 * @param {Object}  ctx   The screen's context.
 * @param {Element} page  The page element.
 * @param {Object}  words The page's `import` data: { i18n, fields }.
 */
export function startImport( ctx, page, words ) {
	new Wizard( ctx, page, words ).bind();
}

/**
 * The dropzone: dragging a .csv onto it, and Enter or Space opening the file chooser.
 *
 * @param {Object}   ctx      The screen's context.
 * @param {Object}   el       The wizard's elements.
 * @param {Object}   words    The page's `import` data.
 * @param {Function} showFile Shows the chosen file.
 */
function bindDropzone( ctx, el, words, showFile ) {
	const over = ( on ) => ( event ) => {
		event.preventDefault();
		event.stopPropagation();
		el.zone.classList.toggle( 'is-dragover', on );
	};
	[ 'dragenter', 'dragover' ].forEach( ( type ) =>
		ctx.on( el.zone, type, over( true ) )
	);
	[ 'dragleave', 'drop' ].forEach( ( type ) =>
		ctx.on( el.zone, type, over( false ) )
	);
	ctx.on( el.zone, 'drop', ( event ) => {
		const file = event.dataTransfer && event.dataTransfer.files[ 0 ];
		if ( ! file ) {
			return;
		}
		if ( ! ( file.name || '' ).toLowerCase().endsWith( '.csv' ) ) {
			setMsg( el.msg, words.i18n.noFile, true );
			return;
		}
		const win = ctx.root.ownerDocument.defaultView;
		const transfer = new win.DataTransfer();
		transfer.items.add( file );
		el.file.files = transfer.files;
		showFile();
	} );
	ctx.on( el.zone, 'keydown', ( event ) => {
		if ( 'Enter' === event.key || ' ' === event.key ) {
			event.preventDefault();
			el.file.click();
		}
	} );
}
