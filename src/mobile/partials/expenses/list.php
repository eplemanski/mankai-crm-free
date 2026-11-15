<?php
/**
 * Expenses page: the phone list. A chip row with the search pop-out at its start (the Clients page's),
 * the total of what is listed, a row for each expense (a date tile, what it was, the amount), pages, and
 * the Add expense sheet. Data: src/mobile/expenses.php (mankai_mobile_data_expenses()).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_title
 * @var array  $mankai_rows             Rows for shared/record-row: date_ymd, title, meta, amount, receipts.
 * @var array  $mankai_expense_totals   count, amount and currency of everything listed, across the pages.
 * @var array  $mankai_chips            Period chips: key, label, url, active.
 * @var string $mankai_search_term      The search applied now.
 * @var bool   $mankai_filtered         Whether a search or a filter narrows the list.
 * @var string $mankai_search_action    The list's address.
 * @var array  $mankai_filter_preserve  The filters on the list now, kept by the search form.
 * @var string $mankai_clear_search_url The list without its search.
 * @var array  $mankai_pagination       paged, max_pages, prev_url, next_url.
 * @var string $mankai_err_code
 * @var array  $mankai_sheet            What the Add expense sheet needs (partials/expenses/sheet-add.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_route           = 'expenses';
$mankai_list_title      = isset( $mankai_title ) ? (string) $mankai_title : __( 'Expenses', 'mankai-crm' );
$mankai_rows            = isset( $mankai_rows ) && is_array( $mankai_rows ) ? $mankai_rows : array();
$mankai_expense_totals  = isset( $mankai_expense_totals ) && is_array( $mankai_expense_totals ) ? $mankai_expense_totals : array();
$mankai_chips           = isset( $mankai_chips ) && is_array( $mankai_chips ) ? $mankai_chips : array();
$mankai_search_term     = isset( $mankai_search_term ) ? (string) $mankai_search_term : '';
$mankai_filtered        = ! empty( $mankai_filtered );
$mankai_search_action   = isset( $mankai_search_action ) ? (string) $mankai_search_action : '';
$mankai_filter_preserve = isset( $mankai_filter_preserve ) && is_array( $mankai_filter_preserve ) ? $mankai_filter_preserve : array();
$mankai_pagination      = isset( $mankai_pagination ) && is_array( $mankai_pagination ) ? $mankai_pagination : array();
$mankai_sheet           = isset( $mankai_sheet ) && is_array( $mankai_sheet ) ? $mankai_sheet : array();

$mankai_err_message = '';
if ( 'account' === ( $mankai_err_code ?? '' ) ) {
	$mankai_err_message = __( 'Could not save: pick a valid invoice account.', 'mankai-crm' );
} elseif ( 'save' === ( $mankai_err_code ?? '' ) ) {
	$mankai_err_message = __( 'Could not save the expense. Try again.', 'mankai-crm' );
} elseif ( 'delete' === ( $mankai_err_code ?? '' ) ) {
	$mankai_err_message = __( 'Could not delete that expense.', 'mankai-crm' );
}

$mankai_paged     = isset( $mankai_pagination['paged'] ) ? max( 1, absint( $mankai_pagination['paged'] ) ) : 1;
$mankai_max_pages = isset( $mankai_pagination['max_pages'] ) ? max( 1, absint( $mankai_pagination['max_pages'] ) ) : 1;
$mankai_prev_url  = isset( $mankai_pagination['prev_url'] ) ? (string) $mankai_pagination['prev_url'] : '';
$mankai_next_url  = isset( $mankai_pagination['next_url'] ) ? (string) $mankai_pagination['next_url'] : '';

$mankai_sheet_id       = 'cpm-sheet-add_expense';
$mankai_primary_action = array(
	'id'              => 'add_expense',
	'label'           => __( 'Add expense', 'mankai-crm' ),
	'url'             => '#',
	'primary'         => true,
	'mobile_behavior' => 'sheet',
	'surface'         => array( 'bar' => true ),
);

// The total line: the sum when the listed expenses share a currency, else just how many there are.
$mankai_total_count = (int) ( $mankai_expense_totals['count'] ?? 0 );
$mankai_total_what  = sprintf(
	/* translators: %s: number of expenses */
	_n( '%s expense', '%s expenses', $mankai_total_count, 'mankai-crm' ),
	number_format_i18n( $mankai_total_count )
);
$mankai_total_money = '' !== (string) ( $mankai_expense_totals['currency'] ?? '' ) ? mankai_mobile_expense_money_text( (float) $mankai_expense_totals['amount'], (string) $mankai_expense_totals['currency'] ) : '';
$mankai_total_when  = '';
foreach ( $mankai_chips as $mankai_chip ) {
	if ( ! empty( $mankai_chip['active'] ) && 'all' !== $mankai_chip['key'] ) {
		$mankai_total_when = (string) $mankai_chip['label'];
	}
}

$mankai_search_popout = array(
	'sp_id'          => 'cpm-expenses-search-panel',
	'sp_label'       => __( 'Search expenses', 'mankai-crm' ),
	'sp_name'        => 'cp_ex_search',
	'sp_value'       => $mankai_search_term,
	'sp_placeholder' => __( 'Search expenses', 'mankai-crm' ),
);
?>
<div class="cpm-hub cpm-hub--expenses" data-route="<?php echo esc_attr( $mankai_route ); ?>">
	<?php
	mankai_mobile_header(
		array(
			'title'          => $mankai_list_title,
			'primary_action' => $mankai_primary_action,
		)
	);
	?>

	<?php if ( $mankai_err_message ) : ?>
		<p class="cpm-hub__notice cpm-hub__notice--err" role="alert"><?php echo esc_html( $mankai_err_message ); ?></p>
	<?php endif; ?>

	<?php if ( $mankai_search_action ) : ?>
		<div class="cpm-hub__filters-wrap cpm-searchpop is-at-start<?php echo '' !== $mankai_search_term ? ' is-search-open' : ''; ?>" data-cpm-filter-fade data-cpm-searchpop data-applied="<?php echo esc_attr( $mankai_search_term ); ?>">
			<?php mankai_portal_echo_get_form_open( $mankai_search_action, 'cpm-hub__search-form', array_merge( array_map( 'strval', array_keys( $mankai_filter_preserve ) ), array( 'cp_surface', 'cp_ex_page', 'cp_ex_search' ) ), 'search' ); ?>
				<input type="hidden" name="cp_surface" value="mobile" />
				<input type="hidden" name="cp_ex_page" value="1" />
				<?php foreach ( $mankai_filter_preserve as $mankai_filter_key => $mankai_filter_value ) : ?>
					<?php if ( 'cp_ex_search' !== $mankai_filter_key && null !== $mankai_filter_value && '' !== $mankai_filter_value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( (string) $mankai_filter_key ); ?>" value="<?php echo esc_attr( (string) $mankai_filter_value ); ?>" />
					<?php endif; ?>
				<?php endforeach; ?>
				<div class="cpm-hub__filters cpm-searchpop__row" role="tablist" aria-label="<?php esc_attr_e( 'Period', 'mankai-crm' ); ?>">
					<?php mankai_mobile_partial( 'shared/search-popout', array_merge( $mankai_search_popout, array( 'sp_part' => 'toggle' ) ) ); ?>
					<?php foreach ( $mankai_chips as $mankai_chip ) : ?>
						<a href="<?php echo esc_url( (string) $mankai_chip['url'] ); ?>"
							class="cpm-hub__chip<?php echo ! empty( $mankai_chip['active'] ) ? ' is-active' : ''; ?>"
							data-cpm-ajax
							role="tab"
							aria-selected="<?php echo ! empty( $mankai_chip['active'] ) ? 'true' : 'false'; ?>">
							<?php echo esc_html( (string) $mankai_chip['label'] ); ?>
						</a>
					<?php endforeach; ?>
				</div>
				<?php mankai_mobile_partial( 'shared/search-popout', array_merge( $mankai_search_popout, array( 'sp_part' => 'panel' ) ) ); ?>
			</form>
		</div>
	<?php endif; ?>

	<div class="cpm-hub__list">
		<?php if ( $mankai_total_count > 0 ) : ?>
			<p class="cpm-hub__total">
				<span class="cpm-hub__total-figure"><?php echo esc_html( '' !== $mankai_total_money ? $mankai_total_money : $mankai_total_what ); ?></span>
				<span class="cpm-hub__total-caption"><?php echo esc_html( implode( ' · ', array_filter( array( $mankai_total_when, '' !== $mankai_total_money ? $mankai_total_what : '' ) ) ) ); ?></span>
			</p>
		<?php endif; ?>
		<div class="cpm-dash-row-list" role="list">
			<?php if ( empty( $mankai_rows ) && '' !== $mankai_search_term ) : ?>
				<?php
				mankai_mobile_partial(
					'shared/empty-state',
					array(
						'icon'         => 'search',
						/* translators: %s: what the person searched for */
						'message'      => sprintf( __( 'No expenses match “%s”.', 'mankai-crm' ), $mankai_search_term ),
						'action_label' => __( 'Clear search', 'mankai-crm' ),
						'action_url'   => (string) ( $mankai_clear_search_url ?? '' ),
						'action_icon'  => 'x',
						'action_ajax'  => true,
					)
				);
				?>
			<?php elseif ( empty( $mankai_rows ) ) : ?>
				<?php
				mankai_mobile_partial(
					'shared/empty-state',
					array(
						'icon'         => 'dollar',
						'message'      => $mankai_filtered ? __( 'No expenses in this period.', 'mankai-crm' ) : __( 'No expenses yet.', 'mankai-crm' ),
						'action_label' => __( 'Add expense', 'mankai-crm' ),
						'action_sheet' => $mankai_sheet_id,
						'action_icon'  => 'plus',
					)
				);
				?>
			<?php else : ?>
				<?php foreach ( $mankai_rows as $mankai_row ) : ?>
					<?php
					mankai_mobile_partial(
						'shared/record-row',
						array(
							'row_day'       => (string) $mankai_row['date_ymd'],
							'row_title'     => (string) $mankai_row['title'],
							'row_meta'      => (string) $mankai_row['meta'],
							'row_end'       => (string) $mankai_row['amount'],
							'row_note'      => ! empty( $mankai_row['receipts'] ) ? __( 'Receipt', 'mankai-crm' ) : '',
							'row_note_icon' => 'paperclip',
						)
					);
					?>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $mankai_max_pages > 1 && ( $mankai_prev_url || $mankai_next_url ) ) : ?>
		<nav class="cpm-hub__pager" aria-label="<?php esc_attr_e( 'Expense list pages', 'mankai-crm' ); ?>">
			<?php if ( $mankai_prev_url ) : ?>
				<a class="cpm-hub__pager-link" href="<?php echo esc_url( $mankai_prev_url ); ?>" data-cpm-ajax><?php esc_html_e( 'Newer', 'mankai-crm' ); ?></a>
			<?php endif; ?>
			<span class="cpm-meta">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: current page, 2: total pages */
						__( 'Page %1$d of %2$d', 'mankai-crm' ),
						$mankai_paged,
						$mankai_max_pages
					)
				);
				?>
			</span>
			<?php if ( $mankai_next_url ) : ?>
				<a class="cpm-hub__pager-link" href="<?php echo esc_url( $mankai_next_url ); ?>" data-cpm-ajax><?php esc_html_e( 'Older', 'mankai-crm' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

	<?php
	if ( $mankai_search_action ) {
		mankai_portal_print_script_file( 'mankai-mobile-search-popout', 'assets/js/mobile/search-popout.js' );
	}
	mankai_mobile_sheet(
		$mankai_sheet_id,
		__( 'Add expense', 'mankai-crm' ),
		static function () use ( $mankai_sheet, $mankai_sheet_id ) {
			mankai_mobile_partial( 'expenses/sheet-add', array_merge( $mankai_sheet, array( 'sheet_id' => $mankai_sheet_id ) ) );
		}
	);
	?>
</div>
