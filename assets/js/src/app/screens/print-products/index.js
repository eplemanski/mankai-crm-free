/**
 * The print catalog (docs/implementation/browser-app/screens/print-products.md): the Products list (route
 * `print-products`) and the print shop editor (route `print-products-edit`), one chunk. Each route reads and writes
 * its own resource (`print-products`, `print-shop-editor`); this file starts the view the route names.
 */
import { createList } from './list.js';
import { createEditor } from './editor.js';
import { createRunner } from './runner.js';

/**
 * Starts the screen.
 *
 * @param {Object} ctx The screen's context.
 * @return {Object} { stop, update( params ), refresh() }.
 */
export function start( ctx ) {
	const editing = 'print-products-edit' === ctx.route;
	const runner = createRunner( ctx, editing ? EDITOR : LIST );
	runner.view = ( editing ? createEditor : createList )( ctx, runner );
	runner.load( ctx.first && ctx.first[ runner.cfg.read ] ? ctx.first : null );
	return {
		stop() {
			runner.stop();
		},
		update( params ) {
			runner.params = params;
			return runner.load( null );
		},
		refresh: () => runner.load( null ),
	};
}

/** The list's operations. */
const LIST = {
	resource: 'print-products',
	read: 'list',
	readArgs: ( params ) => ( {
		cp_shop_state: params.cp_shop_state || '',
		from_list: !! params.from_list,
	} ),
};

/** The editor's operations. */
const EDITOR = {
	resource: 'print-shop-editor',
	read: 'shop',
	readArgs: ( params ) => ( { shop: params.shop || '' } ),
};
