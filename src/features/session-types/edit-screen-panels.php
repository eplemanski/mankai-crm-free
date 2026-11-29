<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the form around it and its summary panels, each a list
 * of module rows whose facts sum up what the matching drawer holds.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words in the head of each summary panel: its title, the line under it and the pill after the title (Basics'
 * "Required").
 *
 * @param string               $id   The panel's element id (cp-ste-acc-basics, -pricing, -package or -more).
 * @param array<string, mixed> $view Editor values: without the add-ons module (st_addons_module) the package panel is
 *                                   "Package" and speaks of no extras.
 * @return array{title:string,desc:string,pill:string}
 */
function mankai_portal_admin_session_type_edit_panel_head( $id, array $view = array() ) {
	$heads = array(
		'cp-ste-acc-basics'  => array(
			'title' => __( 'Basics', 'mankai-crm' ),
			'desc'  => __( 'This is what clients first see when choosing a session. Keep the name clear and the pitch short.', 'mankai-crm' ),
			'pill'  => __( 'Required', 'mankai-crm' ),
		),
		'cp-ste-acc-pricing' => array(
			'title' => __( 'Pricing & booking', 'mankai-crm' ),
			'desc'  => __( 'Base price, payment at booking, extra-photo rates, and when this type can be booked.', 'mankai-crm' ),
			'pill'  => '',
		),
		'cp-ste-acc-package' => array(
			'title' => __( 'Package & add-ons', 'mankai-crm' ),
			'desc'  => __( 'Define what is included in the base price, then optional extras clients can add at booking.', 'mankai-crm' ),
			'pill'  => '',
		),
		'cp-ste-acc-more'    => array(
			'title' => __( 'More settings', 'mankai-crm' ),
			'desc'  => __( 'Client policies, automation presets, and how this type appears in lists and booking.', 'mankai-crm' ),
			'pill'  => '',
		),
	);
	if ( 'cp-ste-acc-package' === $id && empty( $view['st_addons_module'] ) ) {
		$heads[ $id ]['title'] = __( 'Package', 'mankai-crm' );
		$heads[ $id ]['desc']  = __( 'Define what is included in the base price.', 'mankai-crm' );
	}
	return $heads[ $id ];
}

/**
 * The Basics panel's field words: each label, the line of help under it and its placeholder.
 *
 * @return array<string,string>
 */
function mankai_portal_admin_session_type_edit_basics_words() {
	return array(
		'label'                     => __( 'Display name', 'mankai-crm' ),
		'label_help'                => __( 'Shown in session type dropdowns and client-facing materials.', 'mankai-crm' ),
		'label_placeholder'         => __( 'e.g. Wedding photography', 'mankai-crm' ),
		'tagline'                   => __( 'Tagline', 'mankai-crm' ),
		'tagline_placeholder'       => __( 'e.g. Timeless portraits for individuals and families.', 'mankai-crm' ),
		'desc'                      => __( 'Full description', 'mankai-crm' ),
		'desc_placeholder'          => __( 'Describe what this session is, who it is for, and what makes it special...', 'mankai-crm' ),
		'category'                  => __( 'Category', 'mankai-crm' ),
		'category_none'             => __( 'Uncategorised', 'mankai-crm' ),
		'category_help'             => __( 'Groups this session into a row on your booking page.', 'mankai-crm' ),
		'portfolio'                 => __( 'Portfolio link', 'mankai-crm' ),
		'portfolio_none'            => __( 'None', 'mankai-crm' ),
		'portfolio_custom'          => __( 'Custom link', 'mankai-crm' ),
		'portfolio_help'            => __( 'Shown as “See portfolio” on this session’s card.', 'mankai-crm' ),
		'portfolio_url'             => __( 'Custom link', 'mankai-crm' ),
		'portfolio_url_placeholder' => 'https://',
	);
}

/**
 * The Basics panel: display name, tagline, full description, category and portfolio link.
 *
 * @param string               $n    Form field name prefix (cp_st).
 * @param array<string, mixed> $view Editor values (mankai_portal_admin_session_type_edit_values()).
 * @return void
 */
function mankai_portal_admin_session_type_edit_basics_panel( $n, array $view ) {
	$key                  = $view['key'];
	$label                = $view['label'];
	$tagline              = $view['tagline'];
	$desc                 = $view['desc'];
	$st_category          = $view['st_category'];
	$st_cat_options       = $view['st_cat_options'];
	$st_portfolio_mode    = $view['st_portfolio_mode'];
	$st_portfolio_choices = $view['st_portfolio_choices'];
	$st_portfolio_url     = $view['st_portfolio_url'];
	$words                = mankai_portal_admin_session_type_edit_basics_words();
	$head                 = mankai_portal_admin_session_type_edit_panel_head( 'cp-ste-acc-basics' );

	// ────────────────────────────────────────────────────────────
	// Basics (name + pitch only — appearance chrome is last)
	// ────────────────────────────────────────────────────────────
	mankai_portal_admin_session_type_edit_acc_open(
		'cp-ste-acc-basics',
		$head['title'],
		$head['desc'],
		true,
		'<span class="cp-ste-panel__count">' . esc_html( $head['pill'] ) . '</span>'
	);

	echo '<div class="cp-ste-grid cp-ste-grid--1">';

	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-label">' . esc_html( $words['label'] ) . ' <span class="cp-ste-required" aria-hidden="true">*</span></label>';
	echo '<input id="cp-st-label" type="text" name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $label ) . '" placeholder="' . esc_attr( $words['label_placeholder'] ) . '" required />';
	echo '<span class="cp-ste-help">' . esc_html( $words['label_help'] ) . '</span>';
	echo '</div>';

	echo '<input id="cp-st-key" type="hidden" name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $key ) . '" />';

	echo '<div class="cp-ste-field cp-ste-field--full">';
	echo '<label for="cp-st-tagline">' . esc_html( $words['tagline'] ) . '</label>';
	echo '<input id="cp-st-tagline" type="text" name="' . esc_attr( $n ) . '[tagline]" value="' . esc_attr( $tagline ) . '" placeholder="' . esc_attr( $words['tagline_placeholder'] ) . '" />';
	echo '</div>';

	echo '<div class="cp-ste-field cp-ste-field--full">';
	echo '<label for="cp-st-desc">' . esc_html( $words['desc'] ) . '</label>';
	echo '<textarea id="cp-st-desc" name="' . esc_attr( $n ) . '[description]" class="cp-ste-tall" rows="5" placeholder="' . esc_attr( $words['desc_placeholder'] ) . '">' . esc_textarea( $desc ) . '</textarea>';
	echo '</div>';

	echo '<div class="cp-ste-grid cp-ste-grid--2 cp-ste-basics-meta">';

	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-category">' . esc_html( $words['category'] ) . '</label>';
	echo '<select id="cp-st-category" name="' . esc_attr( $n ) . '[category]">';
	echo '<option value=""' . selected( '', $st_category, false ) . '>' . esc_html( $words['category_none'] ) . '</option>';
	foreach ( $st_cat_options as $st_cat_opt ) {
		$opt_key = (string) $st_cat_opt['key'];
		echo '<option value="' . esc_attr( $opt_key ) . '"' . selected( $opt_key, $st_category, false ) . '>' . esc_html( (string) $st_cat_opt['name'] ) . '</option>';
	}
	echo '</select>';
	echo '<span class="cp-ste-help">' . esc_html( $words['category_help'] ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ste-field">';
	echo '<label for="cp-st-portfolio-mode">' . esc_html( $words['portfolio'] ) . '</label>';
	echo '<select id="cp-st-portfolio-mode" name="' . esc_attr( $n ) . '[portfolio_mode]">';
	echo '<option value=""' . selected( '', $st_portfolio_mode, false ) . '>' . esc_html( $words['portfolio_none'] ) . '</option>';
	foreach ( $st_portfolio_choices as $st_pf_choice ) {
		$st_pf_id = (int) ( $st_pf_choice['id'] ?? 0 );
		echo '<option value="' . esc_attr( (string) $st_pf_id ) . '"' . selected( (string) $st_pf_id, $st_portfolio_mode, false ) . '>' . esc_html( mankai_portal_admin_session_type_edit_portfolio_choice_label( $st_pf_choice ) ) . '</option>';
	}
	echo '<option value="custom"' . selected( 'custom', $st_portfolio_mode, false ) . '>' . esc_html( $words['portfolio_custom'] ) . '</option>';
	echo '</select>';
	echo '<span class="cp-ste-help">' . esc_html( $words['portfolio_help'] ) . '</span>';
	echo '</div>';

	echo '</div>'; // split

	echo '<div id="cp-st-portfolio-custom" class="cp-ste-field cp-ste-field--full cp-ste-portfolio-custom"' . ( 'custom' === $st_portfolio_mode ? '' : ' hidden' ) . '>';
	echo '<label for="cp-st-portfolio-url">' . esc_html( $words['portfolio_url'] ) . '</label>';
	echo '<input id="cp-st-portfolio-url" type="url" inputmode="url" name="' . esc_attr( $n ) . '[portfolio_url]" value="' . esc_attr( $st_portfolio_url ) . '" placeholder="' . esc_attr( $words['portfolio_url_placeholder'] ) . '" autocomplete="url"' . ( 'custom' === $st_portfolio_mode ? '' : ' disabled' ) . ' />';
	echo '</div>';

	echo '</div>'; // grid
	mankai_portal_admin_session_type_edit_acc_close();
}

/**
 * One Portfolio link choice's label.
 *
 * @param array<string,mixed> $choice A choice (mankai_portal_admin_session_type_edit_portfolio_choices()).
 * @return string
 */
function mankai_portal_admin_session_type_edit_portfolio_choice_label( array $choice ) {
	return function_exists( 'mankai_session_type_portfolio_choice_label' )
		? (string) mankai_session_type_portfolio_choice_label( $choice )
		: (string) ( $choice['title'] ?? (int) ( $choice['id'] ?? 0 ) );
}

/**
 * The Pricing & booking panel: the Pricing, Extra photos and Scheduling module rows. On the way it works out the
 * values the drawers and the preview script reuse, in the order the editor has always worked them out.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param array<string, mixed> $view Editor values.
 * @return array<string, mixed> What it worked out: the money format, extra-photo pricing, weekday labels, included
 *                              images, package facts, and the deposit's hidden field values.
 */
function mankai_portal_admin_session_type_edit_pricing_panel( $item, array $view ) {
	$head = mankai_portal_admin_session_type_edit_panel_head( 'cp-ste-acc-pricing' );
	$work = mankai_portal_admin_session_type_edit_pricing_work( $item, $view );

	// ────────────────────────────────────────────────────────────
	// Pricing & booking
	// ────────────────────────────────────────────────────────────
	mankai_portal_admin_session_type_edit_acc_open( 'cp-ste-acc-pricing', $head['title'], $head['desc'], true );
	mankai_portal_admin_session_type_edit_print_modules( $work['modules'] );
	mankai_portal_admin_session_type_edit_acc_close();

	return $work['worked'];
}

/**
 * The Pricing & booking panel's module rows and what working them out gives the drawers and the preview script.
 * Both renderers (the PHP page and the resource the browser draws from) read it from here.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param array<string, mixed> $view Editor values.
 * @return array{modules:array<int,array<string,mixed>>,worked:array<string,mixed>} The rows (id, title, facts) and
 *         what the panel worked out: the money format, extra-photo pricing, package facts and the deposit's hidden
 *         field values.
 */
function mankai_portal_admin_session_type_edit_pricing_work( $item, array $view ) {
	$deposit_is_full = $view['deposit_is_full'];
	$deposit_fixed   = $view['deposit_fixed'];

	$ret_req_hidden = ( ! $deposit_is_full ) ? 1 : 0;
	$dep_hidden_val = $deposit_is_full ? '-1' : $deposit_fixed;

	$money         = mankai_portal_admin_session_type_edit_money_format();
	$pricing_facts = mankai_portal_admin_session_type_edit_pricing_facts( $view, $money['fmt_money_short'] );

	// Extra-photo / scheduling / package values prepared for summaries + drawers.
	$upsell       = mankai_portal_admin_session_type_edit_upsell_values( $item, $money['fmt_money_short'] );
	$extras_facts = mankai_portal_admin_session_type_edit_extras_facts( $upsell, $money['fmt_money_short'] );
	$sched_facts  = mankai_portal_admin_session_type_edit_schedule_facts( $view );
	$package      = mankai_portal_admin_session_type_edit_package_facts( $item, $view );

	return array(
		'modules' => array(
			array(
				'id'    => 'pricing',
				'title' => __( 'Pricing & booking', 'mankai-crm' ),
				'facts' => $pricing_facts,
			),
			array(
				'id'    => 'extras',
				'title' => __( 'Extra photos', 'mankai-crm' ),
				'facts' => $extras_facts,
			),
			array(
				'id'    => 'scheduling',
				'title' => __( 'Scheduling', 'mankai-crm' ),
				'facts' => $sched_facts,
			),
		),
		'worked'  => array_merge(
			$money,
			$upsell,
			$package,
			array(
				'ret_req_hidden' => $ret_req_hidden,
				'dep_hidden_val' => $dep_hidden_val,
			)
		),
	);
}

/**
 * Summary row that opens a slide-in edit drawer. While the browser's resource collects the rows an add-on adds
 * through the editor's hooks (mankai_portal_admin_session_type_module_rows_sink()), the row is kept as data
 * instead of printed.
 *
 * @param string                                       $id    Drawer id slug.
 * @param string                                       $title Module title.
 * @param array<int, array{icon?:string,text?:string}> $facts Dynamic icon facts.
 */
function mankai_portal_admin_session_type_module_row( $id, $title, $facts ) {
	$id = sanitize_key( $id );
	if ( mankai_portal_admin_session_type_module_rows_sink(
        'add',
        array(
			'id'    => $id,
			'title' => $title,
			'facts' => $facts,
        )
    ) ) {
		return;
	}
	echo '<div class="cp-ste-module" data-ste-module="' . esc_attr( $id ) . '">';
	echo '<div class="cp-ste-module__head">';
	echo '<h3 class="cp-ste-module__title">' . esc_html( $title ) . '</h3>';
	echo mankai_admin_portal_edit_pill( __( 'Edit', 'mankai-crm' ), 'cp-ste-module__edit', array( 'data-ste-drawer' => $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<div class="cp-ste-module__summary">';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper returns escaped markup.
	echo mankai_portal_admin_session_type_module_facts_html( $facts, $id );
	echo '</div>';
	echo '</div>';
}

/**
 * Collects module rows instead of printing them: `start` begins collecting, `add` keeps one row (true while
 * collecting, false when the row is to be printed) and `take` ends it and answers the rows kept.
 *
 * @param string                   $step start, add or take.
 * @param array<string,mixed>|null $row  The row to keep (id, title, facts) for `add`.
 * @return bool|array<int,array<string,mixed>>
 */
function mankai_portal_admin_session_type_module_rows_sink( $step, $row = null ) {
	static $kept = null;
	if ( 'start' === $step ) {
		$kept = array();
		return true;
	}
	if ( 'take' === $step ) {
		$out  = (array) $kept;
		$kept = null;
		return $out;
	}
	if ( null === $kept ) {
		return false;
	}
	$kept[] = $row;
	return true;
}

/**
 * Prints module rows inside a panel's compact block.
 *
 * @param array<int,array<string,mixed>> $modules Rows: id, title, facts.
 * @return void
 */
function mankai_portal_admin_session_type_edit_print_modules( array $modules ) {
	echo '<div class="cp-ste-compact-block--modules">';
	foreach ( $modules as $module ) {
		mankai_portal_admin_session_type_module_row( $module['id'], $module['title'], $module['facts'] );
	}
	echo '</div>';
}

/**
 * The Pricing module row's facts: the price (or what the first phase takes at booking), duration, delivery time,
 * and how clients pay.
 *
 * @param array<string, mixed> $view            Editor values.
 * @param callable             $fmt_money_short Short money format.
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_pricing_facts( array $view, callable $fmt_money_short ) {
	$price           = $view['price'];
	$st_billing_mode = $view['st_billing_mode'];
	$dur             = $view['dur'];
	$turnover        = $view['turnover'];
	$st_milestones   = $view['st_milestones'];
	$deposit_is_full = $view['deposit_is_full'];
	$deposit_fixed   = $view['deposit_fixed'];

	$pricing_facts = array();
	$price_num     = (float) ( '' !== $price ? $price : '0' );
	if ( 'milestones' === $st_billing_mode ) {
		if ( $price_num > 0 ) {
			$pricing_facts[] = array(
				'icon' => 'money-alt',
				'text' => sprintf(
					/* translators: %s: first-phase amount due at booking, with currency symbol */
					__( '%s at booking', 'mankai-crm' ),
					$fmt_money_short( $price_num )
				),
			);
		}
	} else {
		$pricing_facts[] = array(
			'icon' => 'money-alt',
			'text' => $fmt_money_short( $price_num ),
		);
	}
	if ( (int) $dur > 0 ) {
		$pricing_facts[] = array(
			'icon' => 'clock',
			'text' => mankai_portal_st_duration_label( (int) $dur ),
		);
	}
	if ( (int) $turnover > 0 ) {
		$pricing_facts[] = array(
			'icon' => 'backup',
			'text' => sprintf(
				/* translators: %d: delivery days */
				__( '%d-day delivery', 'mankai-crm' ),
				(int) $turnover
			),
		);
	}
	if ( 'milestones' === $st_billing_mode ) {
		$phase_n         = count( $st_milestones );
		$pricing_facts[] = array(
			'icon' => 'list-view',
			'text' => sprintf(
				/* translators: %d: phase count */
				_n( '%d phase', '%d phases', $phase_n, 'mankai-crm' ),
				$phase_n
			),
		);
	} elseif ( $deposit_is_full ) {
		$pricing_facts[] = array(
			'icon' => 'yes-alt',
			'text' => __( 'Pay in full at booking', 'mankai-crm' ),
		);
	} elseif ( (float) $deposit_fixed > 0 ) {
		$pricing_facts[] = array(
			'icon' => 'tickets-alt',
			'text' => sprintf(
				/* translators: %s: deposit amount, with currency symbol */
				__( '%s deposit', 'mankai-crm' ),
				$fmt_money_short( $deposit_fixed )
			),
		);
	} else {
		$pricing_facts[] = array(
			'icon' => 'tickets-alt',
			'text' => __( 'No deposit', 'mankai-crm' ),
		);
	}

	return $pricing_facts;
}

/**
 * The Extra photos module row's facts: the type's own rates, or the studio defaults it follows.
 *
 * @param array<string, mixed> $upsell          Extra-photo pricing (mankai_portal_admin_session_type_edit_upsell_values()).
 * @param callable             $fmt_money_short Short money format.
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_extras_facts( array $upsell, callable $fmt_money_short ) {
	$up_override = $upsell['up_override'];
	$up_pp       = $upsell['up_pp'];
	$up_wg_on    = $upsell['up_wg_on'];
	$up_wg_price = $upsell['up_wg_price'];
	$g_pp        = $upsell['g_pp'];
	$g_wg_on     = $upsell['g_wg_on'];
	$g_wg_price  = $upsell['g_wg_price'];

	$extras_facts = array();
	if ( $up_override ) {
		$extras_facts[] = array(
			'icon' => 'admin-generic',
			'text' => __( 'Custom pricing', 'mankai-crm' ),
		);
		if ( '' !== $up_pp && (float) $up_pp > 0 ) {
			$extras_facts[] = array(
				'icon' => 'camera',
				/* translators: %s: this type's price per extra photo, with currency symbol */
				'text' => sprintf( __( '%s / photo', 'mankai-crm' ), $fmt_money_short( $up_pp ) ),
			);
		}
		if ( $up_wg_on && '' !== $up_wg_price && (float) $up_wg_price > 0 ) {
			$extras_facts[] = array(
				'icon' => 'images-alt2',
				/* translators: %s: this type's whole-gallery price, with currency symbol */
				'text' => sprintf( __( '%s whole gallery', 'mankai-crm' ), $fmt_money_short( $up_wg_price ) ),
			);
		}
		if ( count( $extras_facts ) === 1 ) {
			$extras_facts[] = array(
				'icon' => 'warning',
				'text' => __( 'Rates not set yet', 'mankai-crm' ),
			);
		}
	} else {
		$extras_facts[] = array(
			'icon' => 'admin-site-alt3',
			'text' => __( 'Studio defaults', 'mankai-crm' ),
		);
		$extras_facts[] = array(
			'icon' => 'camera',
			'text' => $g_pp > 0
				/* translators: %s: the studio's default price per extra photo, with currency symbol */
				? sprintf( __( '%s / extra photo', 'mankai-crm' ), $fmt_money_short( $g_pp ) )
				: __( 'No per-photo charge', 'mankai-crm' ),
		);
		if ( $g_wg_on && $g_wg_price > 0 ) {
			$extras_facts[] = array(
				'icon' => 'images-alt2',
				/* translators: %s: the studio's default whole-gallery price, with currency symbol */
				'text' => sprintf( __( '%s whole gallery', 'mankai-crm' ), $fmt_money_short( $g_wg_price ) ),
			);
		}
	}

	return $extras_facts;
}

/**
 * The Scheduling module row's facts: the availability mode, slot length and buffers. The availability add-on
 * adds its weekdays, hours and offered dates in place of the studio calendar fact (filter
 * `mankai_portal_session_type_edit_schedule_facts`).
 *
 * @param array<string, mixed> $view Editor values.
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_schedule_facts( array $view ) {
	$slot_duration = $view['slot_duration'];
	$buffer_before = $view['buffer_before'];
	$buffer_after  = $view['buffer_after'];

	$sched_facts = array(
		array(
			'icon' => 'calendar-alt',
			'text' => 'global' === ( $view['avail_source'] ?? 'global' ) ? __( 'Studio calendar', 'mankai-crm' ) : rtrim( (string) ( $view['avail_summary'] ?? '' ), '.' ),
		),
	);
	/**
	 * Filters the availability facts of the Scheduling module row.
	 *
	 * @param array<int, array<string, string>> $sched_facts The studio calendar fact.
	 * @param array<string, mixed>              $view        Editor values.
	 */
	$sched_facts = apply_filters( 'mankai_portal_session_type_edit_schedule_facts', $sched_facts, $view );
	if ( (int) $slot_duration > 0 ) {
		$sched_facts[] = array(
			'icon' => 'clock',
			/* translators: %d: minutes */
			'text' => sprintf( __( '%d min slots', 'mankai-crm' ), (int) $slot_duration ),
		);
	}
	if ( (int) $buffer_before > 0 || (int) $buffer_after > 0 ) {
		$sched_facts[] = array(
			'icon' => 'leftright',
			'text' => sprintf(
				/* translators: 1: buffer before minutes, 2: buffer after minutes */
				__( 'Buffers %1$d / %2$d min', 'mankai-crm' ),
				(int) $buffer_before,
				(int) $buffer_after
			),
		);
	}

	return $sched_facts;
}

/**
 * The Package module row's facts (included images, print ordering, the first deliverable) and the included image
 * count the Package drawer shows.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param array<string, mixed> $view Editor values.
 * @return array<string, mixed> included_images_val and pkg_facts.
 */
function mankai_portal_admin_session_type_edit_package_facts( $item, array $view ) {
	$preset_images  = $view['preset_images'];
	$max_img        = $view['max_img'];
	$print_ordering = $view['print_ordering'];
	$dlv            = $view['dlv'];

	$included_images_val = function_exists( 'mankai_portal_session_type_included_images' ) ? mankai_portal_session_type_included_images( is_array( $item ) ? $item : array() ) : max( (int) $preset_images, (int) $max_img );
	$pkg_facts           = array();
	$pkg_facts[]         = array(
		'icon' => 'format-gallery',
		'text' => (int) $included_images_val > 0
			/* translators: %d: included image count */
			? sprintf( _n( '%d image', '%d images', (int) $included_images_val, 'mankai-crm' ), (int) $included_images_val )
			: __( 'Unlimited images', 'mankai-crm' ),
	);
	$pkg_facts[]         = array(
		'icon' => 'cart',
		'text' => $print_ordering ? __( 'Print ordering on', 'mankai-crm' ) : __( 'Print ordering off', 'mankai-crm' ),
	);
	$dlv_split           = preg_split( '/\r\n|\r|\n/', (string) $dlv );
	$dlv_lines           = array_values( array_filter( array_map( 'trim', $dlv_split ? $dlv_split : array() ) ) );
	if ( ! empty( $dlv_lines ) ) {
		$pkg_facts[] = array(
			'icon' => 'editor-ul',
			'text' => $dlv_lines[0] . ( count( $dlv_lines ) > 1 ? '…' : '' ),
		);
	}

	return array(
		'included_images_val' => $included_images_val,
		'pkg_facts'           => $pkg_facts,
	);
}

/**
 * The Package & add-ons panel: the Package and Add-ons module rows.
 *
 * @param array<string, mixed> $view Editor values, with the pricing panel's.
 * @return array<string, int> addon_count: how many add-on rows the type has.
 */
function mankai_portal_admin_session_type_edit_package_panel( array $view ) {
	$head = mankai_portal_admin_session_type_edit_panel_head( 'cp-ste-acc-package', $view );
	$work = mankai_portal_admin_session_type_edit_package_work( $view );

	// ────────────────────────────────────────────────────────────
	// Package & add-ons (the Add-ons row only when the add-ons module supplies its drawer)
	// ────────────────────────────────────────────────────────────
	mankai_portal_admin_session_type_edit_acc_open( 'cp-ste-acc-package', $head['title'], $head['desc'], false );
	mankai_portal_admin_session_type_edit_print_modules( $work['modules'] );
	mankai_portal_admin_session_type_edit_acc_close();

	return array( 'addon_count' => $work['addon_count'] );
}

/**
 * The Package & add-ons panel's module rows, and how many add-on rows the type has.
 *
 * @param array<string, mixed> $view Editor values, with the pricing panel's.
 * @return array{modules:array<int,array<string,mixed>>,addon_count:int}
 */
function mankai_portal_admin_session_type_edit_package_work( array $view ) {
	$addon_items = $view['addon_items'];
	$addon_count = is_array( $addon_items ) ? count( $addon_items ) : 0;

	$modules = array(
		array(
			'id'    => 'package',
			'title' => __( 'Package', 'mankai-crm' ),
			'facts' => $view['pkg_facts'],
		),
	);
	// The Add-ons row only when the add-ons module supplies its drawer; the module words its facts.
	if ( ! empty( $view['st_addons_module'] ) ) {
		$modules[] = array(
			'id'    => 'addons',
			'title' => __( 'Add-ons', 'mankai-crm' ),
			'facts' => apply_filters( 'mankai_portal_session_type_addons_facts', array(), $addon_count ),
		);
	}

	return array(
		'modules'     => $modules,
		'addon_count' => $addon_count,
	);
}

/**
 * The More settings panel: the Client experience, Automation and Appearance & status module rows.
 *
 * @param array<string, mixed> $item Stored session type row.
 * @param array<string, mixed> $view Editor values.
 * @return array<string, mixed> The preset values the drawers reuse (mankai_portal_admin_session_type_edit_preset_values()).
 */
function mankai_portal_admin_session_type_edit_more_panel( $item, array $view ) {
	// Prep values for remaining module summaries.
	$presets = mankai_portal_admin_session_type_edit_preset_values( $item );
	$rows    = mankai_portal_admin_session_type_edit_more_modules( $view, $presets );
	$head    = mankai_portal_admin_session_type_edit_panel_head( 'cp-ste-acc-more' );

	mankai_portal_admin_session_type_edit_acc_open( 'cp-ste-acc-more', $head['title'], $head['desc'], false );
	echo '<div class="cp-ste-compact-block--modules">';
	mankai_portal_admin_session_type_module_row( $rows['client']['id'], $rows['client']['title'], $rows['client']['facts'] );
	mankai_portal_admin_session_type_edit_more_hook( 'after_client', $item, $view );
	mankai_portal_admin_session_type_module_row( $rows['automation']['id'], $rows['automation']['title'], $rows['automation']['facts'] );
	mankai_portal_admin_session_type_module_row( $rows['appearance']['id'], $rows['appearance']['title'], $rows['appearance']['facts'] );
	mankai_portal_admin_session_type_edit_more_hook( 'more_rows', $item, $view );
	echo '</div>';
	mankai_portal_admin_session_type_edit_acc_close();

	return $presets;
}

/**
 * The More settings panel's own module rows: Client experience, Automation and Appearance & status. The rows a paid
 * module adds between and after them come from mankai_portal_admin_session_type_edit_more_hook().
 *
 * @param array<string, mixed> $view    Editor values.
 * @param array<string, mixed> $presets Preset values (mankai_portal_admin_session_type_edit_preset_values()).
 * @return array<string,array<string,mixed>> client, automation and appearance, each id, title and facts.
 */
function mankai_portal_admin_session_type_edit_more_modules( array $view, array $presets ) {
	return array(
		'client'     => array(
			'id'    => 'client',
			'title' => __( 'Client experience', 'mankai-crm' ),
			'facts' => mankai_portal_admin_session_type_edit_client_facts( $view, $presets ),
		),
		'automation' => array(
			'id'    => 'automation',
			'title' => __( 'Automation', 'mankai-crm' ),
			'facts' => mankai_portal_admin_session_type_edit_automation_facts( $presets ),
		),
		'appearance' => array(
			'id'    => 'appearance',
			'title' => __( 'Appearance & status', 'mankai-crm' ),
			'facts' => mankai_portal_admin_session_type_edit_appearance_facts( $view, $presets ),
		),
	);
}

/**
 * Fires one of the two hooks a module adds More settings rows through.
 *
 * @param string               $which `after_client` (after Client experience: an add-on's Client changes row) or
 *                                    `more_rows` (after the last row: an add-on's To-do checklist row).
 * @param array<string, mixed> $item  Stored session type row.
 * @param array<string, mixed> $view  Editor values.
 * @return void
 */
function mankai_portal_admin_session_type_edit_more_hook( $which, $item, array $view ) {
	if ( 'after_client' === $which ) {
		/**
		 * Module rows after Client experience (an add-on's Client changes row). Each opens its drawer from
		 * mankai_portal_session_type_edit_after_client_drawer.
		 *
		 * @param array<string, mixed> $item Stored session type row.
		 * @param array<string, mixed> $view Editor values.
		 */
		do_action( 'mankai_portal_session_type_edit_after_client_module', $item, $view );
		return;
	}
	/**
	 * Fires after the More settings module rows, for a row a module adds (the add-on checklists'
	 * "To-do checklist" row). Its drawer goes through mankai_portal_session_type_editor_drawers.
	 *
	 * @param string               $key  The type's key ('' on the add screen).
	 * @param array<string, mixed> $item Stored session type row.
	 */
	do_action( 'mankai_portal_session_type_editor_more_rows', (string) ( $view['key'] ?? '' ), is_array( $item ) ? $item : array() );
}

/**
 * The Client experience module row's facts: contract and questionnaire requirements, the checkout contract, the
 * location type and gallery access.
 *
 * @param array<string, mixed> $view    Editor values.
 * @param array<string, mixed> $presets Preset values (mankai_portal_admin_session_type_edit_preset_values()).
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_client_facts( array $view, array $presets ) {
	$all_doc_templates = $presets['all_doc_templates'];
	$preset_contract   = $presets['preset_contract'];
	$contract          = $view['contract'];
	$questionnaire     = $view['questionnaire'];
	$location_options  = $view['location_options'];
	$loc_type          = $view['loc_type'];
	$gallery_days      = $view['gallery_days'];

	$ct_label = __( 'No contract', 'mankai-crm' );
	foreach ( $all_doc_templates as $dt ) {
		if ( (string) ( $dt['id'] ?? '' ) === (string) $preset_contract ) {
			$ct_label = (string) ( $dt['title'] ?? __( 'Untitled', 'mankai-crm' ) );
			break;
		}
	}

	$client_facts   = array();
	$client_facts[] = array(
		'icon' => 'media-document',
		'text' => $contract ? __( 'Contract required', 'mankai-crm' ) : __( 'Contract optional', 'mankai-crm' ),
	);
	if ( $preset_contract ) {
		$client_facts[] = array(
			'icon' => 'edit',
			/* translators: %s: contract template title */
			'text' => sprintf( __( 'Checkout contract: %s', 'mankai-crm' ), $ct_label ),
		);
	} else {
		$client_facts[] = array(
			'icon' => 'edit',
			'text' => __( 'No checkout contract', 'mankai-crm' ),
		);
	}
	$client_facts[] = array(
		'icon' => 'clipboard',
		'text' => $questionnaire ? __( 'Questionnaire required', 'mankai-crm' ) : __( 'Questionnaire optional', 'mankai-crm' ),
	);
	$client_facts[] = array(
		'icon' => 'location',
		'text' => isset( $location_options[ $loc_type ] ) ? $location_options[ $loc_type ] : $loc_type,
	);
	if ( (int) $gallery_days > 0 ) {
		$client_facts[] = array(
			'icon' => 'images-alt',
			/* translators: %d: gallery access days */
			'text' => sprintf( __( '%d-day gallery', 'mankai-crm' ), (int) $gallery_days ),
		);
	}

	return $client_facts;
}

/**
 * The Automation module row's facts: the auto-applied workflow, and whether new sessions get a gallery.
 *
 * @param array<string, mixed> $presets Preset values.
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_automation_facts( array $presets ) {
	$all_workflows  = $presets['all_workflows'];
	$preset_wf      = $presets['preset_wf'];
	$preset_gallery = $presets['preset_gallery'];

	$wf_label = __( 'No workflow', 'mankai-crm' );
	foreach ( $all_workflows as $wf ) {
		if ( (string) ( $wf['id'] ?? '' ) === (string) $preset_wf ) {
			$wf_label = (string) ( $wf['title'] ?? __( 'Untitled', 'mankai-crm' ) );
			break;
		}
	}
	$auto_facts   = array();
	$auto_facts[] = array(
		'icon' => 'controls-repeat',
		'text' => $wf_label,
	);
	$auto_facts[] = array(
		'icon' => 'format-gallery',
		'text' => $preset_gallery ? __( 'Auto gallery on', 'mankai-crm' ) : __( 'Auto gallery off', 'mankai-crm' ),
	);

	return $auto_facts;
}

/**
 * The Appearance & status module row's facts: color, active, offer window (the availability add-on adds the
 * offer dates when they are limited) and featured image.
 *
 * @param array<string, mixed> $view    Editor values.
 * @param array<string, mixed> $presets Preset values.
 * @return array<int, array<string, string>>
 */
function mankai_portal_admin_session_type_edit_appearance_facts( array $view, array $presets ) {
	$color_options      = $presets['color_options'];
	$ow_labels          = $presets['ow_labels'];
	$color              = $view['color'];
	$active             = $view['active'];
	$offering_window    = $view['offering_window'];
	$featured_image_url = $view['featured_image_url'];

	$appear_facts   = array();
	$appear_facts[] = array(
		'icon' => 'art',
		'text' => ( '' !== $color && isset( $color_options[ $color ] ) ) ? (string) $color_options[ $color ]['label'] : __( 'No color', 'mankai-crm' ),
	);
	$appear_facts[] = array(
		'icon' => $active ? 'yes' : 'no',
		'text' => $active ? __( 'Active', 'mankai-crm' ) : __( 'Inactive', 'mankai-crm' ),
	);
	$ow_fact        = isset( $ow_labels[ $offering_window ] ) ? $ow_labels[ $offering_window ] : $offering_window;
	/**
	 * Filters the offer window fact of the Appearance & status module row.
	 *
	 * @param string               $ow_fact The offer window's label.
	 * @param array<string, mixed> $view    Editor values.
	 */
	$ow_fact        = (string) apply_filters( 'mankai_portal_session_type_edit_offering_fact', $ow_fact, $view );
	$appear_facts[] = array(
		'icon' => 'calendar',
		'text' => $ow_fact,
	);
	$appear_facts[] = array(
		'icon' => 'format-image',
		'text' => $featured_image_url ? __( 'Featured image set', 'mankai-crm' ) : __( 'No featured image', 'mankai-crm' ),
	);

	return $appear_facts;
}

