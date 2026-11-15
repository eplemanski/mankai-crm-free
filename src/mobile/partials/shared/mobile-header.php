<?php
/**
 * Standard mobile route header - single pattern for all render-layer routes.
 *
 * Layout: [ Close (optional) ] [ Title, left ] ... [ Primary action ] [ Today's Tasks ]. The bar looks the same
 * on every page (assets/css/mobile/mobile.css, "STANDARDIZED MOBILE HEADER"); a page only passes what it shows.
 * There is no account control here: who is signed in, the account's settings and the way out are on the More
 * page (the owner, 2026-11-14), so Today's Tasks is the last thing at the right.
 *
 * @package Mankai_CRM
 *
 * @var string      $mankai_title            Page title (required).
 * @var string      $mankai_subtitle         Optional line under the title.
 * @var array       $mankai_golden_hour      Optional morning / evening golden hour times, shown under the title.
 * @var bool        $mankai_show_back        Show the Close pill (the phone's one leave control, mankai_mobile_close_pill()).
 * @var string      $mankai_back_url         Where the Close pill goes.
 * @var array|null  $mankai_primary_action   One R2 action (bar); rendered as a pill, with its icon. Omit if none.
 * @var string      $mankai_title_extra_html Optional HTML after title (e.g. badge) - already escaped by caller.
 * @var bool        $mankai_show_tasks       Show the Today's Tasks button. Default true.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_header_title     = isset( $mankai_title ) ? (string) $mankai_title : '';
$mankai_subtitle         = isset( $mankai_subtitle ) ? (string) $mankai_subtitle : '';
$mankai_golden_hour      = isset( $mankai_golden_hour ) && is_array( $mankai_golden_hour ) ? $mankai_golden_hour : array();
$mankai_gh_morning       = trim( (string) ( $mankai_golden_hour['morning'] ?? '' ) );
$mankai_gh_evening       = trim( (string) ( $mankai_golden_hour['evening'] ?? '' ) );
$mankai_has_golden_hour  = ( '' !== $mankai_gh_morning || '' !== $mankai_gh_evening );
$mankai_show_back        = ! empty( $mankai_show_back );
$mankai_back_url         = isset( $mankai_back_url ) ? (string) $mankai_back_url : '';
$mankai_primary_action   = isset( $mankai_primary_action ) && is_array( $mankai_primary_action ) ? $mankai_primary_action : null;
$mankai_title_extra_html = isset( $mankai_title_extra_html ) ? (string) $mankai_title_extra_html : '';
$mankai_show_tasks       = ! isset( $mankai_show_tasks ) || $mankai_show_tasks;
?>
<header class="cpm-mobile-header<?php echo ( $mankai_subtitle || $mankai_has_golden_hour ) ? ' cpm-mobile-header--has-sub' : ''; ?><?php echo $mankai_primary_action ? ' cpm-mobile-header--has-action' : ''; ?>" role="banner">
	<div class="cpm-mobile-header__leading">
		<?php if ( $mankai_show_back && $mankai_back_url ) : ?>
			<?php mankai_mobile_print_close_pill( $mankai_back_url ); ?>
		<?php endif; ?>
	</div>
	<div class="cpm-mobile-header__title-wrap">
		<h1 class="cpm-mobile-header__title">
			<?php echo esc_html( $mankai_header_title ); ?>
			<?php
			if ( $mankai_title_extra_html ) {
				echo wp_kses( $mankai_title_extra_html, mankai_mobile_allowed_html() );
			}
			?>
		</h1>
		<?php if ( $mankai_has_golden_hour ) : ?>
			<?php
			mankai_mobile_partial(
				'shared/golden-hour-line',
				array(
					'gh_morning'    => $mankai_gh_morning,
					'gh_evening'    => $mankai_gh_evening,
					'wrapper_class' => 'cpm-mobile-header__subtitle',
				)
			);
			?>
		<?php elseif ( $mankai_subtitle ) : ?>
			<p class="cpm-mobile-header__subtitle"><?php echo esc_html( $mankai_subtitle ); ?></p>
		<?php endif; ?>
	</div>
	<div class="cpm-mobile-header__trailing">
		<div class="cpm-mobile-header__actions">
			<?php
			if ( $mankai_primary_action ) {
				$mankai_primary_action['primary'] = true;
				if ( empty( $mankai_primary_action['surface'] ) || ! is_array( $mankai_primary_action['surface'] ) ) {
					$mankai_primary_action['surface'] = array( 'bar' => true );
				}
				$mankai_primary_action['surface']['bar'] = true;
				mankai_m_render_action_button( $mankai_primary_action );
			}
			?>
		</div>
		<?php
		if ( $mankai_show_tasks ) {
			mankai_mobile_header_tasks_button();
		}
		?>
	</div>
</header>
