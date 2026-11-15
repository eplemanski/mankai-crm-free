/**
 * The Files home's tiles (home-page.php): Storage, then Photos, Videos, Documents and Other.
 */
import { h } from '../../shell/dom.js';
import { filesIcon } from '../../kit/files/icons.js';
import { sentence } from '../../kit/files/parts.js';

/**
 * A bar made of coloured bits, each as wide as its share.
 *
 * @param {string}   classes The bar's classes after `cp-files-bar`.
 * @param {Object[]} bits    { kind, share }.
 * @return {HTMLElement} `div.cp-files-bar`.
 */
function bar( classes, bits ) {
	return h(
		'div',
		{ class: [ 'cp-files-bar', classes ], 'aria-hidden': 'true' },
		bits.map( ( bit ) =>
			h( 'i', {
				class: 'cp-files-tone--' + bit.kind,
				style: '--cp-files-share:' + bit.share,
			} )
		)
	);
}

/**
 * The Storage tile: everything stored, a bar split by kind, what is left, and the way to the plan's size.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} home The home answer.
 * @return {HTMLElement} The tile.
 */
export function storageTile( ctx, home ) {
	const storage = home.storage;
	const t = ctx.t;
	return h(
		'div',
		{ class: 'cp-files-tile cp-files-tile--storage' },
		h(
			'div',
			{ class: 'cp-files-tile__head' },
			h(
				'span',
				{ class: 'cp-files-circle cp-files-tone--ink' },
				filesIcon( 'disk' )
			),
			t( 'storage' ),
			h(
				'button',
				{
					type: 'button',
					class: 'cp-files-tile__set',
					id: 'cp-files-plan',
					title: t( 'plan_hint' ),
				},
				home.plan.set ? t( 'plan_change' ) : t( 'plan_size' )
			)
		),
		h(
			'div',
			{ class: 'cp-files-tile__value' },
			storage.value,
			h( 'small', null, t( 'used' ) )
		),
		bar(
			'cp-files-bar--split' +
				( storage.meter ? ' cp-files-bar--meter' : '' ),
			storage.bars
		),
		h(
			'div',
			{ class: 'cp-files-tile__foot' },
			h( 'span', null, sentence( storage.foot ) )
		)
	);
}

/**
 * One kind's tile: its size, its share of everything as a small solid bar, how many there are.
 *
 * @param {Object} tile One entry of the home's `kinds`.
 * @return {HTMLElement} A link to All files on that kind (a plain tile without the address).
 */
export function kindTile( tile ) {
	return h(
		tile.url ? 'a' : 'div',
		{ class: 'cp-files-tile', href: tile.url || null },
		h(
			'div',
			{ class: 'cp-files-tile__head' },
			h(
				'span',
				{ class: 'cp-files-circle cp-files-tone--' + tile.kind },
				filesIcon( tile.kind )
			),
			tile.label
		),
		h( 'div', { class: 'cp-files-tile__value' }, tile.size ),
		bar( '', [ { kind: tile.kind, share: tile.share } ] ),
		h(
			'div',
			{ class: 'cp-files-tile__foot' },
			h( 'span', null, tile.count ),
			h( 'span', null, tile.words )
		)
	);
}
