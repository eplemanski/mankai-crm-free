<?php
/**
 * Shared partial: the phone app's search pop-out, in two parts a list page prints inside its own form.
 *
 *   'toggle'  the round search button that sits at the start of the page's chip row.
 *   'panel'   the full-width field it opens over that row: a rounded field with a search icon, a clear
 *             button once there is text, and Cancel. assets/js/mobile/search-popout.js opens and closes it.
 *
 * The page's root element (the chip row's wrapper) carries data-cpm-searchpop, the class is-search-open while
 * the field shows (the server sets it for a search that is applied), and data-applied with that search term.
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_sp_part        'toggle' or 'panel'.
 * @var string $mankai_sp_id          Id of the panel (the toggle's aria-controls).
 * @var string $mankai_sp_label       What the search is for, as the button's accessible name ("Search clients").
 * @var string $mankai_sp_name        Name of the search input in the page's form.
 * @var string $mankai_sp_value       The search term that is applied now, or ''.
 * @var string $mankai_sp_placeholder Placeholder: names what the field searches.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sp_part        = isset( $mankai_sp_part ) ? (string) $mankai_sp_part : 'panel';
$mankai_sp_id          = isset( $mankai_sp_id ) ? (string) $mankai_sp_id : 'cpm-search-panel';
$mankai_sp_label       = isset( $mankai_sp_label ) ? (string) $mankai_sp_label : __( 'Search', 'mankai-crm' );
$mankai_sp_name        = isset( $mankai_sp_name ) ? (string) $mankai_sp_name : 'cp_search';
$mankai_sp_value       = isset( $mankai_sp_value ) ? (string) $mankai_sp_value : '';
$mankai_sp_placeholder = isset( $mankai_sp_placeholder ) ? (string) $mankai_sp_placeholder : $mankai_sp_label;

if ( 'toggle' === $mankai_sp_part ) :
	?>
<button type="button" class="cpm-searchpop__toggle" aria-label="<?php echo esc_attr( $mankai_sp_label ); ?>" aria-expanded="<?php echo '' !== $mankai_sp_value ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $mankai_sp_id ); ?>">
	<?php mankai_mobile_print_icon( 'search', 16 ); ?>
</button>
	<?php
	return;
endif;
?>
<div class="cpm-searchpop__panel" id="<?php echo esc_attr( $mankai_sp_id ); ?>" role="search">
	<div class="cpm-searchpop__field<?php echo '' !== $mankai_sp_value ? ' has-text' : ''; ?>">
		<span class="cpm-searchpop__icon"><?php mankai_mobile_print_icon( 'search', 18 ); ?></span>
		<input type="search" class="cpm-searchpop__input" name="<?php echo esc_attr( $mankai_sp_name ); ?>"
			value="<?php echo esc_attr( $mankai_sp_value ); ?>"
			placeholder="<?php echo esc_attr( $mankai_sp_placeholder ); ?>"
			aria-label="<?php echo esc_attr( $mankai_sp_placeholder ); ?>"
			autocomplete="off" autocapitalize="off" spellcheck="false"
			inputmode="search" enterkeyhint="search" />
		<button type="button" class="cpm-searchpop__clear" aria-label="<?php esc_attr_e( 'Clear search', 'mankai-crm' ); ?>">
			<?php mankai_mobile_print_icon( 'x', 12 ); ?>
		</button>
	</div>
	<button type="button" class="cpm-searchpop__cancel"><?php esc_html_e( 'Cancel', 'mankai-crm' ); ?></button>
</div>
