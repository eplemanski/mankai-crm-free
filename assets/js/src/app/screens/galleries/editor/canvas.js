/**
 * The editor's canvas (edit-screen-sections.php: mankai_portal_gallery_editor_echo_main(), editor-status.php): the
 * Images panel (watermark warning, proofs bar, the status row with Add photos, the tiles, held photos) and the
 * client's Selections panel. The pieces the old scripts replace with markup the server answers stay server-made.
 */
import { h } from '../../../shell/dom.js';
import { serverNodes } from '../../../kit/pane-host.js';
import { illustration } from '../../../kit/illustration.js';
import { lineIcon } from './icons.js';

/**
 * One tool button of a tile. The page script owns the clicks, by delegation on `data-cp-g-tool`.
 *
 * @param {string} cls   The button's modifier class.
 * @param {string} label Its title and accessible name.
 * @param {string} icon  The drawing.
 * @param {Object} more  More attributes (a link's).
 * @param {string} tag   `button` or `a`.
 * @return {HTMLElement} The tool.
 */
function tool( cls, label, icon, more, tag ) {
	return h(
		tag,
		Object.assign(
			{
				class: 'cp-g-thumb__tool' + cls,
				title: label,
				'aria-label': label,
			},
			'button' === tag ? { type: 'button' } : {},
			more
		),
		lineIcon( icon, 14, '2', { 'aria-hidden': 'true' } )
	);
}

/**
 * One photo's tile: the cover badge, the pick mark, the picture and the tools (set as cover, view, remove).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} tile One entry of `main.tiles`.
 * @return {HTMLElement} `li.cp-g-thumb`.
 */
function photoTile( ctx, tile ) {
	const t = ctx.t;
	return h(
		'li',
		{
			class: [
				'cp-g-thumb',
				{ 'is-cover': tile.cover, 'is-selected': tile.selected },
			],
			'data-att-id': String( tile.att_id ),
			'data-blob-id': tile.blob_id ? String( tile.blob_id ) : null,
			'data-bytes': String( tile.bytes ),
			'data-view': tile.view_url,
			title: tile.filename,
			style: '--ar:' + tile.ar,
		},
		h( 'span', { class: 'cp-g-thumb__cover-badge' }, t( 'cover' ) ),
		h( 'span', { class: 'cp-g-thumb__selected' }, '✓' ),
		h(
			'div',
			{
				class: 'cp-g-thumb__media',
				style: 'aspect-ratio:var(--ar,1)',
			},
			h( 'img', {
				src: tile.src,
				srcset: tile.srcset || null,
				sizes: tile.srcset ? tile.sizes : null,
				loading: 'lazy',
				decoding: 'async',
				alt: tile.filename,
			} )
		),
		h(
			'div',
			{ class: 'cp-g-thumb__overlay' },
			h(
				'div',
				{
					class: 'cp-g-thumb__tools',
					role: 'group',
					'aria-label': t( 'image_actions' ),
				},
				tool(
					' cp-g-thumb__tool--cover',
					t( 'set_cover' ),
					'star',
					{ 'data-cp-g-tool': 'cover' },
					'button'
				),
				tool(
					'',
					t( 'view_image' ),
					'eye',
					{ href: tile.view_url, 'data-cp-g-view': true },
					'a'
				),
				tool(
					' cp-g-thumb__tool--danger',
					t( 'remove_image' ),
					'trash',
					{ 'data-cp-g-tool': 'remove' },
					'button'
				)
			)
		)
	);
}

/**
 * The photos: the empty state, or the masonry grid (a video's tile is the video module's server-made markup).
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} main The `main` part.
 * @return {HTMLElement} The empty state or `ul.cp-g-grid`.
 */
function images( ctx, main ) {
	if ( ! main.tiles.length ) {
		return h(
			'div',
			{ class: 'cp-g-images-empty', role: 'status' },
			main.illust
				? h(
						'div',
						{ class: 'cp-illust-nest', 'aria-hidden': 'true' },
						illustration( main.illust )
					)
				: null,
			h(
				'p',
				{ class: 'cp-g-images-empty__text' },
				ctx.t( 'images_empty' )
			)
		);
	}
	return h(
		'ul',
		{
			class: 'cp-g-grid cp-g-grid--masonry',
			id: 'cp-g-image-grid',
		},
		main.tiles.map( ( tile ) =>
			'html' === tile.kind
				? serverNodes( tile.html, ctx.root.ownerDocument )
				: photoTile( ctx, tile )
		)
	);
}

/**
 * The status row with the Add photos button.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} main The `main` part.
 * @return {HTMLElement} `div.cp-g-canvas-toolbar`.
 */
function toolbar( ctx, main ) {
	const doc = ctx.root.ownerDocument;
	return h(
		'div',
		{ class: 'cp-g-canvas-toolbar' },
		h(
			'div',
			{ class: 'cp-g-canvas-toolbar__lead' },
			h( 'span', { class: 'cp-g-canvas-toolbar__count' }, main.count ),
			main.stages.map( ( one ) => serverNodes( one.html, doc ) )
		),
		h(
			'button',
			{
				type: 'button',
				id: 'cp-g-upload-btn',
				class: 'crm-btn crm-btn--primary crm-btn--sm',
			},
			main.upload.label
		),
		h( 'input', {
			type: 'file',
			id: 'cp-g-ingest-input',
			class: 'screen-reader-text',
			accept: main.upload.accept,
			multiple: true,
			tabindex: '-1',
			'aria-hidden': 'true',
		} )
	);
}

/**
 * The canvas.
 *
 * @param {Object} ctx  The screen's context.
 * @param {Object} main The `main` part.
 * @return {HTMLElement} `section.cp-g-main`.
 */
export function editorCanvas( ctx, main ) {
	const doc = ctx.root.ownerDocument;
	return h(
		'section',
		{ class: 'cp-g-main' },
		h(
			'div',
			{ class: 'cp-g-panel is-active', id: 'cp-g-panel-images' },
			serverNodes( main.warning.html, doc ),
			serverNodes( main.proofs_bar.html, doc ),
			toolbar( ctx, main ),
			h( 'div', {
				class: 'cp-g-upload-zone cp-g-upload-zone--canvas',
				id: 'cp-g-upload-zone',
				'aria-hidden': 'true',
			} ),
			images( ctx, main ),
			serverNodes( main.proofs_held.html, doc )
		),
		serverNodes( main.selections.html, doc )
	);
}
