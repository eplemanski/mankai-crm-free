<?php
/**
 * Dashboard - unanswered message rows (inbox card look, no status).
 *
 * @package Mankai_CRM
 *
 * @var array $mankai_messages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_messages = $mankai_messages ?? array();
if ( empty( $mankai_messages ) ) {
	return;
}
?>
<div class="cpm-dash-row-list cpm-dash-row-list--inbox" role="list">
	<?php foreach ( $mankai_messages as $mankai_msg ) : ?>
		<?php
		$mankai_url    = (string) ( $mankai_msg['url'] ?? '#' );
		$mankai_name   = (string) ( $mankai_msg['title'] ?? '' );
		$mankai_email  = (string) ( $mankai_msg['contact_email'] ?? '' );
		$mankai_prev   = (string) ( $mankai_msg['preview'] ?? '' );
		$mankai_when   = (string) ( $mankai_msg['time'] ?? '' );
		$mankai_unread = ! empty( $mankai_msg['unread'] );
		$mankai_av_url = (string) ( $mankai_msg['avatar_url'] ?? '' );
		$mankai_av_in  = (string) ( $mankai_msg['avatar_initials'] ?? '' );
		$mankai_albl   = $mankai_unread
			? sprintf(
				/* translators: %s: sender name. */
				__( 'Unread: %s', 'mankai-crm' ),
				$mankai_name
			)
			: $mankai_name;
		?>
		<a href="<?php echo esc_url( $mankai_url ); ?>"
			class="cpm-thread-card<?php echo $mankai_unread ? ' is-unread' : ''; ?>"
			role="listitem"
			aria-label="<?php echo esc_attr( $mankai_albl ); ?>">
			<div class="cpm-thread-card__row">
				<div class="cpm-thread-card__avatar-wrap">
					<?php if ( $mankai_unread ) : ?>
						<span class="cpm-thread-card__unread-dot" aria-hidden="true"></span>
					<?php endif; ?>
					<?php
					if ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
						echo wp_kses( mankai_ui_person_avatar_html( $mankai_name, $mankai_name . ( $mankai_email ? '#' . $mankai_email : '' ), 'lg', '', $mankai_av_url ), mankai_mobile_allowed_html() );
					} elseif ( $mankai_av_url ) {
						echo '<img src="' . esc_url( $mankai_av_url ) . '" alt="" class="cpm-thread-card__avatar-img" width="48" height="48" loading="lazy" decoding="async" />';
					} else {
						echo '<span class="cpm-thread-card__avatar-fallback" aria-hidden="true">' . esc_html( '' !== (string) $mankai_av_in ? $mankai_av_in : '?' ) . '</span>';
					}
					?>
				</div>
				<div class="cpm-thread-card__info">
					<div class="cpm-thread-card__top">
						<span class="cpm-thread-card__sender"><?php echo esc_html( $mankai_name ); ?></span>
						<?php if ( $mankai_when ) : ?>
							<span class="cpm-thread-card__time"><?php echo esc_html( $mankai_when ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $mankai_prev ) : ?>
						<span class="cpm-thread-card__preview"><?php echo esc_html( wp_strip_all_tags( $mankai_prev ) ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</a>
	<?php endforeach; ?>
</div>
