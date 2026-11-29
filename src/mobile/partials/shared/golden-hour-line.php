<?php
/**
 * Golden hour line — day's windows (dashboard) or session in/out status.
 *
 * @package Mankai_CRM
 * @var string $mankai_gh_morning        Compact morning range.
 * @var string $mankai_gh_evening        Compact afternoon/evening range.
 * @var string $mankai_gh_status         Optional `in` / `out` for a specific session.
 * @var string $mankai_gh_status_label   Optional status sentence (replaces time windows).
 * @var string $mankai_wrapper_class     Optional extra classes on the line root.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_gh_morning      = trim( (string) ( $mankai_gh_morning ?? '' ) );
$mankai_gh_evening      = trim( (string) ( $mankai_gh_evening ?? '' ) );
$mankai_gh_status       = sanitize_html_class( (string) ( $mankai_gh_status ?? '' ) );
$mankai_gh_status_label = trim( (string) ( $mankai_gh_status_label ?? '' ) );
$mankai_wrapper_class   = isset( $mankai_wrapper_class ) ? trim( (string) $mankai_wrapper_class ) : '';
$mankai_has_status_line = ( '' !== $mankai_gh_status_label );
$mankai_has_golden_hour = $mankai_has_status_line || ( '' !== $mankai_gh_morning || '' !== $mankai_gh_evening );

if ( ! $mankai_has_golden_hour ) {
	return;
}

$mankai_line_class = 'cpm-gh-line';
if ( $mankai_has_status_line ) {
	$mankai_line_class .= ' cpm-gh-line--status';
	if ( '' !== $mankai_gh_status ) {
		$mankai_line_class .= ' cpm-gh-line--' . $mankai_gh_status;
	}
}
if ( '' !== $mankai_wrapper_class ) {
	$mankai_line_class .= ' ' . $mankai_wrapper_class;
}

if ( $mankai_has_status_line ) :
	?>
<p class="<?php echo esc_attr( $mankai_line_class ); ?>">
	<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
	<span class="cpm-gh-line__status"><?php echo esc_html( $mankai_gh_status_label ); ?></span>
</p>
	<?php
	return;
endif;
?>
<p class="<?php echo esc_attr( $mankai_line_class ); ?>">

	<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>

	<span class="cpm-gh-line__slots">

		<?php if ( '' !== $mankai_gh_morning ) : ?>

			<span class="cpm-gh-line__slot">

				<span class="cpm-gh-line__when"><?php echo esc_html_x( 'Morning', 'golden hour window', 'mankai-crm' ); ?></span>

				<span class="cpm-gh-line__time"><?php echo esc_html( $mankai_gh_morning ); ?></span>

			</span>

		<?php endif; ?>

		<?php if ( '' !== $mankai_gh_morning && '' !== $mankai_gh_evening ) : ?>

			<span class="cpm-gh-line__rule" aria-hidden="true"></span>

		<?php endif; ?>

		<?php if ( '' !== $mankai_gh_evening ) : ?>

			<span class="cpm-gh-line__slot">

				<span class="cpm-gh-line__when"><?php echo esc_html_x( 'Afternoon', 'golden hour window', 'mankai-crm' ); ?></span>

				<span class="cpm-gh-line__time"><?php echo esc_html( $mankai_gh_evening ); ?></span>

			</span>

		<?php endif; ?>

	</span>

</p>
