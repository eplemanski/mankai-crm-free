<?php
/**
 * Date range for a column filter: the choices people reach for first (Today, Last 7 days, This month,
 * Last month, This year, All time), then a From and To pair with a month calendar of bordered day tiles,
 * and one Apply button. The header of the column says the range in words ("Last 7 days", "Oct 1 – Oct
 * 10, 2026") rather than two dates.
 *
 * The panel is a GET form, so a list keeps its address, its other filters and its in-place loading
 * (src/shell/live-list.php) exactly as it had with two date boxes. The form's two hidden fields carry
 * the days (Y-m-d) under the list's own argument names; assets/js/date-range-picker.js draws the
 * calendar and writes into them. Choosing a quick choice submits at once.
 *
 * How a list uses it: mankai_admin_portal_date_range_filter_html() gives a column filter (the header and its
 * panel, escaped). Styles: components/date-range-picker.css. Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A day as a date filter takes it: a real date written Y-m-d.
 *
 * @param mixed $value A day.
 * @return string The day, or '' when it isn't one.
 */
function mankai_admin_portal_date_range_day( $value ) {
	$value = trim( (string) $value );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}
	$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
	return ( $day && $day->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/**
 * The quick choices, for a day (today on the studio's clock unless given): label and the first and last
 * day each one means. All time is no range at all.
 *
 * @param string $today A Y-m-d day to count from; today when empty.
 * @return array<string,array{label:string,from:string,to:string}> Key => choice, in the order they show.
 */
function mankai_admin_portal_date_range_quick_choices( $today = '' ) {
	$today = mankai_admin_portal_date_range_day( $today );
	$today = '' !== $today ? $today : (string) wp_date( 'Y-m-d' );
	$now   = new DateTimeImmutable( $today . ' 12:00:00', wp_timezone() );
	$ymd   = static function ( $relative ) use ( $now ) {
		return $now->modify( $relative )->format( 'Y-m-d' );
	};
	return array(
		'today'      => array(
			'label' => __( 'Today', 'mankai-crm' ),
			'from'  => $today,
			'to'    => $today,
		),
		'last-7'     => array(
			'label' => __( 'Last 7 days', 'mankai-crm' ),
			'from'  => $ymd( '-6 days' ),
			'to'    => $today,
		),
		'this-month' => array(
			'label' => __( 'This month', 'mankai-crm' ),
			'from'  => $ymd( 'first day of this month' ),
			'to'    => $ymd( 'last day of this month' ),
		),
		'last-month' => array(
			'label' => __( 'Last month', 'mankai-crm' ),
			'from'  => $ymd( 'first day of last month' ),
			'to'    => $ymd( 'last day of last month' ),
		),
		'this-year'  => array(
			'label' => __( 'This year', 'mankai-crm' ),
			'from'  => $now->format( 'Y' ) . '-01-01',
			'to'    => $now->format( 'Y' ) . '-12-31',
		),
		'all'        => array(
			'label' => __( 'All time', 'mankai-crm' ),
			'from'  => '',
			'to'    => '',
		),
	);
}

/**
 * A range for a filtered column's header, in words: the quick choice it is ("Last 7 days"), else the days
 * ("Oct 1 – Oct 10, 2026", "From Oct 1, 2026", "Until Oct 10, 2026"), or '' without either end.
 *
 * @param string $from  First day, Y-m-d or ''.
 * @param string $to    Last day, Y-m-d or ''.
 * @param string $today A Y-m-d day to count from; today when empty.
 * @return string
 */
function mankai_admin_portal_date_range_words( $from, $to, $today = '' ) {
	$from = mankai_admin_portal_date_range_day( $from );
	$to   = mankai_admin_portal_date_range_day( $to );
	if ( '' === $from && '' === $to ) {
		return '';
	}
	foreach ( mankai_admin_portal_date_range_quick_choices( $today ) as $choice ) {
		if ( '' !== $choice['from'] && $choice['from'] === $from && $choice['to'] === $to ) {
			return $choice['label'];
		}
	}
	$day = static function ( $ymd, $with_year ) {
		return date_i18n( $with_year ? __( 'M j, Y', 'mankai-crm' ) : __( 'M j', 'mankai-crm' ), (int) strtotime( $ymd . ' 12:00:00' ) );
	};
	if ( '' !== $from && '' !== $to ) {
		if ( $from === $to ) {
			return $day( $from, true );
		}
		/* translators: 1: first day, 2: last day */
		return sprintf( __( '%1$s – %2$s', 'mankai-crm' ), $day( $from, substr( $from, 0, 4 ) !== substr( $to, 0, 4 ) ), $day( $to, true ) );
	}
	if ( '' !== $from ) {
		/* translators: %s: first day */
		return sprintf( __( 'From %s', 'mankai-crm' ), $day( $from, true ) );
	}
	/* translators: %s: last day */
	return sprintf( __( 'Until %s', 'mankai-crm' ), $day( $to, true ) );
}

/**
 * A date column's filter: the header (the range in words, a solid blue pill while a range is set) and
 * its panel.
 *
 * @param array<string,mixed> $args {
 *     The column and its range.
 *
 *     @type string               $key       The column's key (unique on the page).
 *     @type string               $label     The column's name ("Date").
 *     @type string               $action    The list's address (the form's action).
 *     @type array<string,string> $names     'from' and 'to': the list's address arguments for the two days.
 *     @type string               $from      The first day in force, Y-m-d or ''.
 *     @type string               $to        The last day in force, Y-m-d or ''.
 *     @type array<string,string> $carry     The list's other filters: argument => value, kept when it submits.
 *     @type string               $clear_url The list without this filter.
 *     @type array<string,mixed>  $field     A choice of which date the range reads (Payment records'): name,
 *                                           label, value, options (value => label). Optional.
 *     @type string               $idle      What the header says without a range (the label). Optional.
 *     @type bool                 $active    Whether the column is filtered even without a range (a chosen
 *                                           $field). Optional.
 * }
 * @return string Escaped markup.
 */
function mankai_admin_portal_date_range_filter_html( array $args ) {
	$words = mankai_admin_portal_date_range_words( (string) ( $args['from'] ?? '' ), (string) ( $args['to'] ?? '' ) );
	$label = (string) ( $args['label'] ?? '' );
	return mankai_admin_portal_column_filter_html(
		array(
			'key'       => (string) ( $args['key'] ?? '' ),
			'label'     => $label,
			'display'   => '' !== $words ? $words : (string) ( $args['idle'] ?? $label ),
			'active'    => '' !== $words || ! empty( $args['active'] ),
			'kind'      => 'dates',
			'dates'     => $args,
			'clear_url' => (string) ( $args['clear_url'] ?? '' ),
		)
	);
}

/**
 * The panel's content: the GET form with the quick choices, the two days, the calendar and Apply.
 *
 * @param array<string,mixed> $args See mankai_admin_portal_date_range_filter_html().
 * @return string Escaped markup.
 */
function mankai_admin_portal_date_range_form_html( array $args ) {
	$key   = sanitize_key( (string) ( $args['key'] ?? '' ) );
	$names = array_merge(
		array(
			'from' => 'from',
			'to'   => 'to',
		),
		(array) ( $args['names'] ?? array() )
	);
	$from  = mankai_admin_portal_date_range_day( $args['from'] ?? '' );
	$to    = mankai_admin_portal_date_range_day( $args['to'] ?? '' );
	$carry = (array) ( $args['carry'] ?? array() );
	$field = (array) ( $args['field'] ?? array() );
	$own   = array_merge( array_keys( $carry ), array_values( $names ), isset( $field['name'] ) ? array( (string) $field['name'] ) : array() );
	$today = (string) wp_date( 'Y-m-d' );

	$attrs  = mankai_admin_portal_live_form_attrs( $key );
	$attrs .= ' data-cp-date-range data-cp-date-today="' . esc_attr( $today ) . '" data-cp-date-week="' . esc_attr( (string) mankai_portal_week_start() ) . '"';
	$attrs .= ' data-cp-date-strings="' . esc_attr( (string) wp_json_encode( mankai_admin_portal_date_range_strings() ) ) . '"';

	ob_start();
	mankai_portal_echo_get_form_open( (string) ( $args['action'] ?? '' ), 'cp-date-range', $own, '', '', $attrs );
	foreach ( $carry as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
	}
	echo '<input type="hidden" name="' . esc_attr( (string) $names['from'] ) . '" value="' . esc_attr( $from ) . '" data-cp-date-value="from" />';
	echo '<input type="hidden" name="' . esc_attr( (string) $names['to'] ) . '" value="' . esc_attr( $to ) . '" data-cp-date-value="to" />';
	$head = (string) ob_get_clean();

	return $head
		. mankai_admin_portal_date_range_quick_html( $from, $to, $today )
		. '<div class="cp-date-range__main">'
		. mankai_admin_portal_date_range_field_html( $field )
		. mankai_admin_portal_date_range_inputs_html( $key, $from, $to )
		. '<div class="cp-date-range__calendar" data-cp-date-calendar></div>'
		. '<button type="submit" class="crm-btn crm-btn--primary cp-date-range__apply">' . esc_html__( 'Apply', 'mankai-crm' ) . '</button>'
		. '</div></form>';
}

/**
 * The quick choices: one button each, carrying its two days; the one that matches the range in force is
 * pressed.
 *
 * @param string $from  The first day in force.
 * @param string $to    The last day in force.
 * @param string $today Today on the studio's clock.
 * @return string Escaped markup.
 */
function mankai_admin_portal_date_range_quick_html( $from, $to, $today ) {
	$html = '<div class="cp-date-range__quick" role="group" aria-label="' . esc_attr__( 'Quick choices', 'mankai-crm' ) . '">';
	foreach ( mankai_admin_portal_date_range_quick_choices( $today ) as $choice ) {
		$on    = $choice['from'] === $from && $choice['to'] === $to && ( '' !== $from || '' !== $to );
		$html .= '<button type="button" class="cp-date-range__quick-btn' . ( $on ? ' is-active' : '' ) . '" data-cp-date-quick data-from="' . esc_attr( $choice['from'] ) . '" data-to="' . esc_attr( $choice['to'] ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $choice['label'] ) . '</button>';
	}
	return $html . '</div>';
}

/**
 * The two days as fields people can type in or fill from the calendar, in words ("Oct 1, 2026").
 *
 * @param string $key  The column's key.
 * @param string $from The first day in force.
 * @param string $to   The last day in force.
 * @return string Escaped markup.
 */
function mankai_admin_portal_date_range_inputs_html( $key, $from, $to ) {
	$text   = static function ( $ymd ) {
		return '' !== $ymd ? date_i18n( __( 'M j, Y', 'mankai-crm' ), (int) strtotime( $ymd . ' 12:00:00' ) ) : '';
	};
	$fields = array(
		'from' => array( __( 'From', 'mankai-crm' ), __( 'Start date', 'mankai-crm' ), $from ),
		'to'   => array( _x( 'To', 'end of a date range', 'mankai-crm' ), __( 'End date', 'mankai-crm' ), $to ),
	);
	$html   = '<div class="cp-date-range__fields">';
	foreach ( $fields as $which => $field ) {
		$id    = 'cp-dr-' . $key . '-' . $which;
		$html .= '<div class="cp-date-range__field"><label class="cp-date-range__label" for="' . esc_attr( $id ) . '">' . esc_html( $field[0] ) . '</label>';
		$html .= '<input type="text" class="crm-field__input cp-date-range__input" id="' . esc_attr( $id ) . '" data-cp-date-input="' . esc_attr( $which ) . '" value="' . esc_attr( $text( $field[2] ) ) . '" placeholder="' . esc_attr( $field[1] ) . '" autocomplete="off" spellcheck="false" /></div>';
	}
	return $html . '</div><p class="cp-date-range__error" role="alert" hidden>' . esc_html__( 'Use a date like Oct 1, 2026.', 'mankai-crm' ) . '</p>';
}

/**
 * A choice of which date the range reads (Payment records' post date or paid date), as a pair of pills
 * the form submits with the range.
 *
 * @param array<string,mixed> $field name, label, value, options (value => label).
 * @return string Escaped markup, '' without options.
 */
function mankai_admin_portal_date_range_field_html( array $field ) {
	$options = (array) ( $field['options'] ?? array() );
	if ( ! $options || '' === (string) ( $field['name'] ?? '' ) ) {
		return '';
	}
	$html = '<fieldset class="cp-date-range__which"><legend class="cp-date-range__label">' . esc_html( (string) ( $field['label'] ?? '' ) ) . '</legend><div class="cp-date-range__pills">';
	foreach ( $options as $value => $label ) {
		$html .= '<label class="cp-date-range__pill"><input type="radio" name="' . esc_attr( (string) $field['name'] ) . '" value="' . esc_attr( (string) $value ) . '"' . checked( (string) ( $field['value'] ?? '' ), (string) $value, false ) . ' /><span>' . esc_html( (string) $label ) . '</span></label>';
	}
	return $html . '</div></fieldset>';
}

/**
 * The words the calendar script shows (it has no PHP of its own to ask).
 *
 * @return array<string,string>
 */
function mankai_admin_portal_date_range_strings() {
	return array(
		'prev' => __( 'Previous month', 'mankai-crm' ),
		'next' => __( 'Next month', 'mankai-crm' ),
	);
}

/**
 * Load the calendar script (once per page).
 *
 * @return void
 */
function mankai_admin_portal_date_range_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_column_filter_enqueue' ) ) {
		mankai_admin_portal_column_filter_enqueue();
	}
	$js = 'assets/js/date-range-picker.js';
	wp_enqueue_script( 'mankai-date-range', trailingslashit( MANKAI_PORTAL_URL ) . $js, array( 'mankai-column-filter' ), mankai_portal_get_asset_version( $js ), true );
}
