<?php
/**
 * Session type detail sheet body (mobile session detail).
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_sheet Session type sheet payload from mankai_sessions_mobile_session_type_sheet().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_sheet   = isset( $mankai_sheet ) && is_array( $mankai_sheet ) ? $mankai_sheet : array();
$mankai_label   = trim( (string) ( $mankai_sheet['label'] ?? '' ) );
$mankai_tagline = trim( (string) ( $mankai_sheet['tagline'] ?? '' ) );
$mankai_blocks  = isset( $mankai_sheet['blocks'] ) && is_array( $mankai_sheet['blocks'] ) ? $mankai_sheet['blocks'] : array();
?>
<div class="cpm-session-type-sheet">
	<?php if ( $mankai_label ) : ?>
		<p class="cpm-session-type-sheet__title"><?php echo esc_html( $mankai_label ); ?></p>
	<?php endif; ?>
	<?php if ( $mankai_tagline ) : ?>
		<p class="cpm-session-type-sheet__tagline"><?php echo esc_html( $mankai_tagline ); ?></p>
	<?php endif; ?>
	<?php
	foreach ( $mankai_blocks as $mankai_block ) :
		if ( ! is_array( $mankai_block ) || 'text' !== (string) ( $mankai_block['type'] ?? '' ) ) {
			continue;
		}
		$mankai_heading = trim( (string) ( $mankai_block['heading'] ?? '' ) );
		$mankai_body    = trim( (string) ( $mankai_block['body'] ?? '' ) );
		if ( '' === $mankai_body ) {
			continue;
		}
		?>
		<section class="cpm-session-type-sheet__block">
			<?php if ( $mankai_heading ) : ?>
				<h3 class="cpm-session-type-sheet__heading"><?php echo esc_html( $mankai_heading ); ?></h3>
			<?php endif; ?>
			<p class="cpm-session-type-sheet__body"><?php echo esc_html( $mankai_body ); ?></p>
		</section>
	<?php endforeach; ?>
	<?php if ( ! $mankai_blocks ) : ?>
		<p class="cpm-form-intro"><?php esc_html_e( 'No extra session type details on file.', 'mankai-crm' ); ?></p>
	<?php endif; ?>
</div>
