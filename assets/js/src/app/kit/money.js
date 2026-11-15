/**
 * An amount as the plugin's money formatter prints it (mankai_portal_format_money(), src/shared/formatting.php):
 * `<span class="cp-money"><strong>$</strong>1,234.00</span>`. Drawn from the answer's money shape (CONTRACT section
 * 2, rule 8, with the two printed parts mankai_app_finance_money() adds): the browser formats nothing.
 */
import { h } from '../shell/dom.js';

/**
 * The amount's markup.
 *
 * @param {Object} m { symbol, figure } (and raw, currency, text).
 * @return {HTMLElement} `span.cp-money`.
 */
export function money( m ) {
	return h(
		'span',
		{ class: 'cp-money' },
		h( 'strong', null, m.symbol ),
		m.figure
	);
}
