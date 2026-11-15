/**
 * The check panels (renderer.php, mankai_portal_admin_system_health_page()): one flat panel per group, a row
 * per check with its name, its status pill and its words, a Test connection button where an integration has
 * one, under the queue check the failed background jobs with Retry or the reason there is none, and under the private
 * folder's check the Move panel the server makes (meta.move: its markup, whose script the view runs). Every
 * status, pill class and sentence is the server's; nothing is worked out here.
 */
import { h } from '../../shell/dom.js';
import { serverNodes } from '../../kit/pane-host.js';

/**
 * A status pill.
 *
 * @param {Object} status { text, pill }.
 * @return {HTMLElement} The pill.
 */
export const pill = ( status ) =>
	h( 'span', { class: status.pill }, status.text );

/**
 * The form a retryable job offers (the one the PHP page prints, posted to admin-post.php).
 *
 * @param {Object}   job  { retry: { job_id, nonce } }.
 * @param {Object}   meta The list's meta (post_url).
 * @param {Function} t    Words.
 * @return {HTMLFormElement} The form.
 */
function retryForm( job, meta, t ) {
	const path =
		window.location.pathname +
		window.location.search
			.replace( /([?&])mankai_app=[^&]*&?/, '$1' )
			.replace( /[?&]$/, '' );
	const hidden = ( attrs ) =>
		h( 'input', Object.assign( { type: 'hidden' }, attrs ) );
	return h(
		'form',
		{ method: 'post', action: meta.post_url },
		// The marker the admin portal's script puts first in every POST form it finds at load.
		hidden( { name: '_cp_admin_portal_referer', value: '1' } ),
		hidden( { name: 'action', value: 'mankai_portal_health_retry_job' } ),
		hidden( { name: 'job_id', value: String( job.retry.job_id ) } ),
		hidden( { id: '_wpnonce', name: '_wpnonce', value: job.retry.nonce } ),
		hidden( { name: '_wp_http_referer', value: path } ),
		h(
			'button',
			{
				type: 'submit',
				class: 'crm-btn crm-btn--secondary crm-btn--sm',
			},
			t( 'retry_job' )
		)
	);
}

/**
 * The failed jobs under the queue check.
 *
 * @param {Array}    jobs The jobs ({ summary, retry, reason }).
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {Array<HTMLElement>} The note and a block per job.
 */
function failedJobs( jobs, meta, t ) {
	if ( ! jobs.length ) {
		return [];
	}
	return [
		h( 'span', { class: 'cp-syshealth-detail-note' }, meta.jobs_note ),
		...jobs.map( ( job ) =>
			h(
				'div',
				{ class: 'cp-syshealth-test' },
				h(
					'span',
					{ class: 'cp-syshealth-test-result' },
					h( 'span', { class: 'description' }, job.summary )
				),
				job.retry
					? retryForm( job, meta, t )
					: h(
							'span',
							{ class: 'cp-syshealth-test-result' },
							h(
								'span',
								{
									class: 'cp-admin-status cp-admin-status--neutral',
								},
								t( 'not_retryable' )
							),
							h( 'span', { class: 'description' }, job.reason )
						)
			)
		),
	];
}

/**
 * The Test connection button and the place its result goes.
 *
 * @param {string}   id The check's id (the integration).
 * @param {Function} t  Words.
 * @return {HTMLElement} The block.
 */
function testBlock( id, t ) {
	return h(
		'div',
		{ class: 'cp-syshealth-test' },
		h(
			'button',
			{
				type: 'button',
				class: 'crm-btn crm-btn--secondary crm-btn--sm cp-syshealth-test-btn',
				'data-cp-conn-test': id,
				'data-busy-label': t( 'testing' ),
			},
			t( 'test' )
		),
		h( 'span', {
			class: 'cp-syshealth-test-result',
			'data-for': id,
			'aria-live': 'polite',
		} )
	);
}

/**
 * The link a row offers (Turn off or Turn on the browser-drawn screens): the page's own, to the page's admin-post.
 *
 * @param {Object} link { label, url }.
 * @return {HTMLElement} The block.
 */
function switchBlock( link ) {
	return h(
		'div',
		{ class: 'cp-syshealth-test' },
		h(
			'a',
			{
				href: link.url,
				class: 'crm-btn crm-btn--secondary crm-btn--sm',
			},
			link.label
		)
	);
}

/**
 * One check's row.
 *
 * @param {Object}   row  A check ({ id, label, status, value, detail, test, jobs }).
 * @param {Object}   meta The list's meta.
 * @param {Function} t    Words.
 * @return {HTMLElement} The `<li>`.
 */
function checkRow( row, meta, t ) {
	return h(
		'li',
		{ class: 'cp-syshealth-row' },
		h(
			'div',
			{ class: 'cp-syshealth-row__check' },
			h( 'span', { class: 'cp-syshealth-check-label' }, row.label )
		),
		h( 'div', { class: 'cp-syshealth-row__status' }, pill( row.status ) ),
		h(
			'div',
			{ class: 'cp-syshealth-row__detail' },
			'' !== row.value
				? h( 'span', { class: 'cp-syshealth-detail-value' }, row.value )
				: null,
			'' !== row.detail
				? h( 'span', { class: 'cp-syshealth-detail-note' }, row.detail )
				: null,
			row.test ? testBlock( row.id, t ) : null,
			failedJobs( row.jobs, meta, t ),
			'private_media_root' === row.id && meta.move
				? serverNodes( meta.move.html, document )
				: null,
			'app_screens' === row.id && meta.switch
				? switchBlock( meta.switch )
				: null
		)
	);
}

/**
 * One group's panel.
 *
 * @param {Object}   group { label, rows }.
 * @param {Object}   meta  The list's meta.
 * @param {Function} t     Words.
 * @return {HTMLElement} The fieldset.
 */
export function groupPanel( group, meta, t ) {
	return h(
		'fieldset',
		{ class: 'cp-syshealth-panel' },
		h(
			'legend',
			{ class: 'cp-syshealth-panel__header' },
			h( 'span', { class: 'cp-syshealth-panel__title' }, group.label )
		),
		h(
			'div',
			{ class: 'cp-syshealth-panel__body' },
			h(
				'ul',
				{ class: 'cp-syshealth-list' },
				group.rows.map( ( row ) => checkRow( row, meta, t ) )
			)
		)
	);
}
