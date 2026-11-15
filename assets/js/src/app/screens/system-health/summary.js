/**
 * What sits above the panels (renderer.php): the notices the page's address asks for (caches cleared, a
 * job's Retry result), the summary strip, and the plain-text report the Copy button copies, in a textarea
 * that is never shown. Every word and class is the server's.
 */
import { h } from '../../shell/dom.js';
import { pill } from './rows.js';

/**
 * A notice strip: the same box as the summary, with a pill and a sentence.
 *
 * @param {Object} notice { tone, label, message }.
 * @return {HTMLElement} The strip.
 */
function noticeStrip( notice ) {
	const ok = 'ok' === notice.tone;
	return h(
		'div',
		{
			class:
				'cp-syshealth-summary cp-syshealth-summary--' +
				( ok ? 'ok' : 'warn' ),
			role: 'status',
		},
		h(
			'div',
			{ class: 'cp-syshealth-summary__main' },
			h(
				'span',
				{
					class:
						'cp-admin-status ' +
						( ok
							? 'cp-admin-status--success'
							: 'cp-admin-status--warning' ),
				},
				notice.label
			),
			h(
				'span',
				{ class: 'cp-syshealth-summary__headline' },
				notice.message
			)
		)
	);
}

/**
 * The summary strip.
 *
 * @param {Object} summary { tone, status, headline, counts }.
 * @return {HTMLElement} The strip.
 */
function summaryStrip( summary ) {
	return h(
		'div',
		{
			class: 'cp-syshealth-summary cp-syshealth-summary--' + summary.tone,
		},
		h(
			'div',
			{ class: 'cp-syshealth-summary__main' },
			pill( summary.status ),
			h(
				'span',
				{ class: 'cp-syshealth-summary__headline' },
				summary.headline
			),
			h(
				'span',
				{ class: 'cp-syshealth-summary__counts' },
				summary.counts
			)
		)
	);
}

/**
 * The parts above the panels.
 *
 * @param {Object} meta The list's meta (notices, summary, report).
 * @return {Array<HTMLElement>} The notices, the summary and the report's textarea.
 */
export function summaryParts( meta ) {
	return [
		...meta.notices.map( noticeStrip ),
		summaryStrip( meta.summary ),
		h(
			'textarea',
			{
				id: 'cp-syshealth-report',
				class: 'cp-syshealth-report-source',
				readonly: true,
				'aria-hidden': 'true',
				tabindex: '-1',
			},
			meta.report
		),
	];
}
