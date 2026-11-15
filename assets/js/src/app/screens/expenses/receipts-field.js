/**
 * The dialog's Receipts field (mankai_portal_admin_expenses_form_echo_receipts_field(), form-sections.php)
 * and one receipt's tile, as assets/js/expense-receipts.js draws it on the PHP page (buildChip()): a link
 * to the private file with its kind's drawing, its name and "PDF receipt · Tap to open", and a remove
 * button. The uploader's settings attribute is left out: no uploader script reads it on this route.
 */
import { h, svg } from '../../shell/dom.js';

const DRAW = {
	pdf: [
		[
			'path',
			{
				d: 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6z',
				stroke: 'currentColor',
				'stroke-width': '1.75',
				'stroke-linejoin': 'round',
			},
		],
		[
			'path',
			{
				d: 'M14 2v6h6M8 13h8M8 17h5',
				stroke: 'currentColor',
				'stroke-width': '1.75',
				'stroke-linecap': 'round',
			},
		],
	],
	image: [
		[
			'rect',
			{
				x: '3',
				y: '3',
				width: '18',
				height: '18',
				rx: '2.5',
				stroke: 'currentColor',
				'stroke-width': '1.75',
			},
		],
		[ 'circle', { cx: '8.5', cy: '8.5', r: '1.75', fill: 'currentColor' } ],
		[
			'path',
			{
				d: 'M21 15l-5.2-5.2a1 1 0 00-1.4 0L5 21',
				stroke: 'currentColor',
				'stroke-width': '1.75',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			},
		],
	],
	file: [
		[
			'path',
			{
				d: 'M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9l-7-7z',
				stroke: 'currentColor',
				'stroke-width': '1.75',
				'stroke-linejoin': 'round',
			},
		],
		[
			'path',
			{
				d: 'M13 2v7h7',
				stroke: 'currentColor',
				'stroke-width': '1.75',
				'stroke-linejoin': 'round',
			},
		],
	],
};

const IMAGES = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'bmp', 'svg' ];

/**
 * A drawing with the size and namespace attribute the markup carries.
 *
 * @param {Object} attrs The picture's attributes.
 * @param {Array}  parts [ tag, attributes ] each.
 * @return {SVGElement} The picture.
 */
function picture( attrs, parts ) {
	return svg(
		'svg',
		attrs,
		parts.map( ( [ tag, a ] ) => svg( tag, a ) )
	);
}

/**
 * The kind of a file by its name: pdf, image or file.
 *
 * @param {string} name The file's name.
 * @return {string} The kind.
 */
function kindOf( name ) {
	const ext = String( name || '' )
		.split( '.' )
		.pop()
		.toLowerCase();
	if ( 'pdf' === ext ) {
		return 'pdf';
	}
	return IMAGES.includes( ext ) ? 'image' : 'file';
}

/**
 * One receipt's tile.
 *
 * @param {Object}   r { id, url, name }.
 * @param {Function} t Words.
 * @return {HTMLElement} `li.cp-ex-file-chip`; its remove button is the screen's.
 */
export function receiptChip( r, t ) {
	const name =
		r.name ||
		String( t( 'receipt_attachment' ) ).replace( '%d', String( r.id ) );
	const kind = kindOf( r.name );
	const labels = {
		pdf: 'receipt_pdf',
		image: 'receipt_image',
		file: 'receipt_file',
	};
	return h(
		'li',
		{ class: 'cp-ex-file-chip' },
		h(
			'a',
			{
				class: 'cp-ex-file-chip__link',
				href: r.url,
				target: '_blank',
				rel: 'noopener',
				title: name,
			},
			h(
				'span',
				{
					class:
						'cp-ex-file-chip__icon cp-ex-file-chip__icon--' + kind,
				},
				picture(
					{
						viewBox: '0 0 24 24',
						width: '20',
						height: '20',
						fill: 'none',
						xmlns: 'http://www.w3.org/2000/svg',
						'aria-hidden': 'true',
					},
					DRAW[ kind ]
				)
			),
			h(
				'span',
				{ class: 'cp-ex-file-chip__body' },
				h( 'span', { class: 'cp-ex-file-chip__name' }, name ),
				h(
					'span',
					{ class: 'cp-ex-file-chip__meta' },
					t( labels[ kind ] ) + ' · ' + t( 'receipt_open' )
				)
			)
		),
		h(
			'button',
			{
				type: 'button',
				class: 'cp-ex-file-chip__remove',
				'aria-label': String( t( 'receipt_remove' ) ).replace(
					'%s',
					name
				),
			},
			picture(
				{
					viewBox: '0 0 24 24',
					width: '16',
					height: '16',
					fill: 'none',
					'aria-hidden': 'true',
				},
				[
					[
						'path',
						{
							d: 'M6 6l12 12M18 6L6 18',
							stroke: 'currentColor',
							'stroke-width': '2',
							'stroke-linecap': 'round',
						},
					],
				]
			)
		)
	);
}

/**
 * The drop zone: the file chooser, its face (drawing, words), the busy spinner and the error line.
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The zone.
 */
function dropZone( t ) {
	return h(
		'div',
		{
			class: 'cp-ex-files-dropzone cp-entity-upload-dropzone',
			id: 'cp-ex-files-dropzone_modal',
			tabindex: '0',
			role: 'group',
			'aria-label': t( 'receipts_aria' ),
		},
		h( 'input', {
			type: 'file',
			class: 'cp-ex-files-input cp-entity-upload-input',
			id: 'cp-ex-files-input_modal',
			multiple: true,
			accept: 'image/*,application/pdf,.pdf',
			tabindex: '-1',
		} ),
		h(
			'label',
			{
				for: 'cp-ex-files-input_modal',
				class: 'cp-entity-upload-dropzone__face',
			},
			h(
				'span',
				{
					class: 'cp-entity-upload-dropzone__icon',
					'aria-hidden': 'true',
				},
				picture(
					{
						width: '22',
						height: '22',
						viewBox: '0 0 24 24',
						fill: 'none',
						xmlns: 'http://www.w3.org/2000/svg',
					},
					[
						[
							'path',
							{
								d: 'M12 4v12m0 0l-4-4m4 4l4-4',
								stroke: 'currentColor',
								'stroke-width': '1.75',
								'stroke-linecap': 'round',
								'stroke-linejoin': 'round',
							},
						],
						[
							'path',
							{
								d: 'M4 15v2a3 3 0 003 3h10a3 3 0 003-3v-2',
								stroke: 'currentColor',
								'stroke-width': '1.75',
								'stroke-linecap': 'round',
							},
						],
					]
				)
			),
			h(
				'span',
				{ class: 'cp-entity-upload-dropzone__title' },
				t( 'receipts_drop' )
			),
			h(
				'span',
				{ class: 'cp-entity-upload-dropzone__hint' },
				t( 'receipts_hint' )
			)
		),
		h( 'span', {
			class: 'cp-ex-files-dropzone__spinner',
			hidden: true,
			'aria-hidden': 'true',
		} ),
		h( 'p', {
			class: 'cp-ex-files-error',
			id: 'cp-ex-files-error_modal',
			hidden: true,
		} )
	);
}

/**
 * The Receipts field, empty (the screen adds the tiles and their hidden fields).
 *
 * @param {Function} t Words.
 * @return {HTMLElement} The field.
 */
export function receiptsField( t ) {
	return h(
		'div',
		{
			class: 'crm-field cp-ex-files-field cp-ep-field cp-ep-field--upload cp-ex-files-field--stacked',
		},
		h(
			'span',
			{ class: 'crm-field__label cp-ep-field__label' },
			t( 'field_receipts' )
		),
		dropZone( t ),
		h(
			'div',
			{
				class: 'cp-ex-files-uploaded',
				id: 'cp-ex-files-uploaded_modal',
				hidden: true,
			},
			h(
				'p',
				{ class: 'cp-ex-files-uploaded__label' },
				t( 'receipts_uploaded' )
			),
			h( 'ul', {
				id: 'cp-expense-receipt-list_modal',
				class: 'cp-ex-files-list cp-entity-upload-filelist',
				'aria-live': 'polite',
			} )
		),
		h( 'div', { id: 'cp-expense-receipt-inputs_modal' } )
	);
}
