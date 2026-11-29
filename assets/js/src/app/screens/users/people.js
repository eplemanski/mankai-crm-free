/**
 * The Clients hub's panes at work, the jobs the PHP page's cp-clients-hub.js does (that script is not on
 * an app page: the screen owns these behaviours, one owner each): a row opens its person's drawer, Edit
 * opens over it, + New client and every add-client trigger on the page open New client (the shared Add
 * client pop-up stays closed here), the scrims, Cancel, × and Escape close, and the writes go through
 * the resource `clients` (save, create, give portal access; reset password in foot-actions.js; tags and
 * Keep away from AI in options.js). The
 * address keeps the open person and New client, as the PHP script keeps them.
 */
import { toast, confirm } from '../../kit/feedback.js';
import { busy } from '../../kit/busy.js';
import { ActionIds } from '../../shell/api.js';
import { markSaved } from '../../shell/legacy.js';
import { drawPerson, setStatus } from './drawer.js';
import { drawAdd, drawEdit, formValues } from './forms.js';
import { bindFoot } from './foot-actions.js';
import { bindOptions } from './options.js';
import { bindPeople } from './people-events.js';
import { clientsOp, paneAddress } from './state.js';

export class People {
	/**
	 * @param {Object} ctx   The screen's context.
	 * @param {Object} panes The panes (panes.js).
	 */
	constructor( ctx, panes ) {
		this.ctx = ctx;
		this.t = ctx.t;
		this.doc = ctx.root.ownerDocument;
		this.ids = new ActionIds();
		this.panes = panes;
		this.s = { kind: '', id: 0, add: false, edit: false, person: null };
		this.foot = null;
		this.note = '';
		bindFoot( ctx, panes.view, {
			person: () => this.s.person,
			parts: () => this.foot,
			edit: () => this.openEdit(),
			grant: ( control ) => this.grant( control ),
			write: ( op, args, control ) => this.write( op, args, control ),
		} );
		bindOptions( ctx, panes.view, {
			person: () => this.s.person,
			write: ( op, args, control ) => this.write( op, args, control ),
			show: ( person ) => this.show( person ),
			fail: ( message ) => this.fail( message ),
		} );
		bindPeople( ctx, panes, this );
	}

	/**
	 * A refusal, as the PHP script shows it: an error toast.
	 *
	 * @param {string} message The answer's words.
	 */
	fail( message ) {
		toast( { variant: 'error', title: this.t( 'failed' ), message } );
	}

	/**
	 * The address with the open person and New client, changed as the PHP pane script changes it: the
	 * current history entry, its state kept, and nothing else on the page (not ctx.replaceAddress(),
	 * which is a redirect's address and carries the notices' links along, as a page load would).
	 *
	 * @param {string}  kind    user, lead or ''.
	 * @param {number}  id      The person, or 0.
	 * @param {boolean} withAdd New client is open.
	 */
	at( kind, id, withAdd = false ) {
		if ( this.ctx.signal && this.ctx.signal.aborted ) {
			return;
		}
		const win = this.doc.defaultView;
		win.history.replaceState(
			win.history.state,
			'',
			paneAddress( win.location.href, kind, id, withAdd )
		);
	}

	/**
	 * Opens or closes a pane's root.
	 *
	 * @param {Element} root The root.
	 * @param {boolean} on   Open.
	 */
	setOpen( root, on ) {
		root.classList.toggle( 'is-on', on );
		root.setAttribute( 'aria-hidden', on ? 'false' : 'true' );
		this.markRows();
	}

	/** The page as the open panes leave it (cp-clients-hub.js, syncChrome()). */
	markRows() {
		const s = this.s;
		const body = this.doc.body;
		body.classList.toggle(
			'is-cl-drawer-open',
			!! ( s.id || s.add || s.edit )
		);
		body.classList.toggle( 'is-cl-form-open', !! ( s.add || s.edit ) );
		this.panes.add.root.classList.toggle(
			'is-stacked',
			!! ( s.add && s.id )
		);
		this.panes.edit.root.classList.toggle(
			'is-stacked',
			!! ( s.edit && s.id )
		);
		const table = this.doc.getElementById( 'cp-clients-hub-table' );
		if ( ! table ) {
			return;
		}
		table
			.querySelectorAll( 'tr.is-open' )
			.forEach( ( tr ) => tr.classList.remove( 'is-open' ) );
		const row = s.id
			? table.querySelector(
					`tr[data-kind="${ s.kind }"][data-id="${ s.id }"]`
				)
			: null;
		if ( row ) {
			row.classList.add( 'is-open' );
		}
	}

	/**
	 * Draws a person in the drawer.
	 *
	 * @param {Object} person The person.
	 */
	show( person ) {
		this.s.person = person;
		this.foot = drawPerson( this.panes.view, person, this.t );
		if ( this.note ) {
			setStatus( this.foot.status, this.note );
			this.note = '';
		}
	}

	/**
	 * Opens the drawer on a person: the shell at once, their data when it comes.
	 *
	 * @param {string}      kind     user or lead.
	 * @param {number}      id       The person.
	 * @param {boolean}     thenEdit Open Edit over it once drawn.
	 * @param {Object|null} answer   Their `open` answer when it is already here (printed with the page).
	 * @return {Promise<void>} Resolves when drawn or refused.
	 */
	async openPerson( kind, id, thenEdit = false, answer = null ) {
		Object.assign( this.s, { kind, id } );
		this.setOpen( this.panes.view.root, true );
		this.at( kind, id );
		if ( ! answer ) {
			try {
				answer = await this.ctx.ask(
					clientsOp( 'open', { kind, id } )
				);
			} catch {
				return; // The screen has gone.
			}
		}
		if ( ! answer.ok || ! answer.data ) {
			this.fail( answer.ok ? '' : answer.error.message );
			return;
		}
		this.show( answer.data );
		if ( thenEdit ) {
			this.openEdit();
		}
	}

	closeView() {
		if ( this.s.edit || this.s.add ) {
			return;
		}
		Object.assign( this.s, { kind: '', id: 0, person: null } );
		this.setOpen( this.panes.view.root, false );
		this.at( '', 0 );
	}

	openAdd() {
		this.s.add = true;
		this.setOpen( this.panes.add.root, true );
		drawAdd( this.panes.add.body, this.t );
		this.at( this.s.kind, this.s.id, true );
	}

	closeAdd() {
		this.s.add = false;
		this.setOpen( this.panes.add.root, false );
		this.at( this.s.kind, this.s.id );
	}

	openEdit() {
		if ( ! this.s.person ) {
			return;
		}
		this.s.edit = true;
		this.setOpen( this.panes.edit.root, true );
		drawEdit( this.panes.edit, this.s.person, this.t );
	}

	closeEdit() {
		this.s.edit = false;
		this.setOpen( this.panes.edit.root, false );
	}

	/** Escape closes the top pane. */
	escape() {
		if ( this.s.edit ) {
			this.closeEdit();
		} else if ( this.s.add ) {
			this.closeAdd();
		} else if ( this.s.id ) {
			this.closeView();
		}
	}

	/**
	 * One write, its control busy until the answer; the action keeps its request id until a definitive
	 * answer, so pressing again never writes twice.
	 *
	 * @param {string}       op      The operation.
	 * @param {Object}       args    Its arguments.
	 * @param {Element|null} control The control that started it.
	 * @return {Promise<Object|null>} The answer, or null (the screen has gone, or a second press).
	 */
	async write( op, args, control ) {
		const action = JSON.stringify( [ op, args ] );
		const sent = Object.assign( {}, args, {
			request_id: this.ids.of( action ),
		} );
		const answer = await busy( control, () =>
			this.ctx.ask( clientsOp( op, sent ) ).catch( () => null )
		);
		if ( answer ) {
			this.ids.settle( action, answer );
		}
		return answer || null;
	}

	/** Edit's Save. */
	async save() {
		const p = this.s.person;
		if ( ! p ) {
			return;
		}
		const fields = formValues( this.panes.edit.body, 'cp-cl-edit' );
		const args = Object.assign(
			{ kind: p.kind, id: p.id, version: p.version },
			fields
		);
		const answer = await this.write( 'save', args, this.panes.edit.save );
		if ( ! answer ) {
			return;
		}
		if ( ! answer.ok ) {
			this.fail( answer.error.message );
			return;
		}
		toast( { variant: 'success', title: '', message: this.t( 'saved' ) } );
		this.closeEdit();
		this.show( answer.data );
	}

	/** New client's Create client: then the page loads again with the new person's drawer open. */
	async create() {
		const add = this.panes.add;
		const fields = formValues( add.body, 'cp-cl-add' );
		if ( ! fields.email || ! ( fields.first + fields.last ).trim() ) {
			this.fail( this.t( 'need_name_email' ) );
			return;
		}
		fields.type = fields.type || 'client';
		const answer = await this.write( 'create', fields, add.save );
		if ( ! answer ) {
			return;
		}
		if ( ! answer.ok ) {
			this.fail( answer.error.message );
			return;
		}
		toast( {
			variant: 'success',
			title: '',
			message: this.t( 'created' ),
		} );
		markSaved( add.root );
		const where = this.doc.defaultView.location;
		where.href = paneAddress(
			where.href,
			answer.data.kind,
			answer.data.id
		);
	}

	/**
	 * Give portal access: the confirm first, in the page's words; only a yes makes the account. The
	 * drawer then shows the account, with the outcome on its status line.
	 *
	 * @param {Element} control The button.
	 */
	async grant( control ) {
		const p = this.s.person;
		const asked = await this.ctx
			.ask( clientsOp( 'invite', { id: p.id } ) )
			.catch( () => null );
		if ( ! asked || ! asked.ok ) {
			this.fail( asked ? asked.error.message : '' );
			return;
		}
		const yes = await confirm( {
			title: asked.data.title,
			message: asked.data.message,
			confirmLabel: asked.data.ok,
			cancelLabel: asked.data.cancel,
		} );
		const answer = yes
			? await this.write(
					'grant',
					{ id: p.id, version: p.version },
					control
				)
			: null;
		if ( ! answer ) {
			return;
		}
		if ( ! answer.ok || ! answer.data.person ) {
			this.fail( answer.ok ? '' : answer.error.message );
			return;
		}
		toast( {
			variant: 'success',
			title: '',
			message: answer.data.message,
		} );
		this.note = answer.data.message;
		this.openPerson( 'user', answer.data.person.id, false, {
			ok: true,
			data: answer.data.person,
		} );
	}

	/**
	 * What the page's address opens on load (the PHP pane: the person's drawer, with Edit over it for
	 * cp_edit_user; else New client for cp_open_add_client), from the `open` answer.
	 *
	 * @param {Object|null} open   The `open` answer.
	 * @param {Object}      target { kind, id, edit } the address names (id 0 for none).
	 */
	openFirst( open, target ) {
		if ( target.id ) {
			this.openPerson( target.kind, target.id, target.edit, open );
		} else if ( open && open.ok && open.meta.add ) {
			this.openAdd();
		}
	}

	/** Takes the panes' marks off the page. */
	stop() {
		this.doc.body.classList.remove(
			'is-cl-drawer-open',
			'is-cl-form-open'
		);
	}
}
