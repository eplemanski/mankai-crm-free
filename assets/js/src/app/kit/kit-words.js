/**
 * The words the list parts take (filter menus and the date range), from the shell's own `kit_*` words
 * (src/app/shell-strings.php), in the shape filterMenu(), dateRange() and columnHead() read.
 */

/**
 * The kit's words.
 *
 * @param {Function} t Words (ctx.t).
 * @return {Object} { menu, dates }.
 */
export function kitWords( t ) {
	return {
		menu: {
			clear: t( 'kit_filter_clear' ),
			find: t( 'kit_column_find' ),
			none: t( 'kit_filter_none' ),
			empty: t( 'kit_filter_empty' ),
			more: ( n ) => t( 'kit_filter_more', [ n ] ),
		},
		dates: {
			prev: t( 'kit_dates_prev' ),
			next: t( 'kit_dates_next' ),
			quick: t( 'kit_dates_quick' ),
			from: t( 'kit_dates_from' ),
			to: t( 'kit_dates_to' ),
			startDate: t( 'kit_dates_start' ),
			endDate: t( 'kit_dates_end' ),
			hint: t( 'kit_dates_hint' ),
			apply: t( 'kit_dates_apply' ),
		},
	};
}
