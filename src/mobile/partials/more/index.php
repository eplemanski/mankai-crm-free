<?php
/**
 * The phone app's More page: the card that says who is signed in and for which studio, the list of pages the
 * bar does not hold, then the account, whatever a module adds about the account's logins on the
 * mankai_mobile_more_account_rows hook (Sign out of other devices), and the way out. This page is where the
 * account lives on the phone: no other page has an account control.
 *
 * @package Mankai_CRM
 *
 * @var WP_User $mankai_user
 * @var string  $mankai_name
 * @var string  $mankai_email
 * @var string  $mankai_studio
 * @var string  $mankai_studio_mark
 * @var string  $mankai_site
 * @var array   $mankai_items
 * @var string  $mankai_account_url
 * @var string  $mankai_logout_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_user        = isset( $mankai_user ) && $mankai_user instanceof WP_User ? $mankai_user : wp_get_current_user();
$mankai_name        = isset( $mankai_name ) ? (string) $mankai_name : '';
$mankai_email       = isset( $mankai_email ) ? (string) $mankai_email : '';
$mankai_studio      = isset( $mankai_studio ) ? (string) $mankai_studio : '';
$mankai_studio_mark = isset( $mankai_studio_mark ) ? (string) $mankai_studio_mark : '';
$mankai_site        = isset( $mankai_site ) ? (string) $mankai_site : '';
$mankai_items       = isset( $mankai_items ) && is_array( $mankai_items ) ? $mankai_items : array();
$mankai_account_url = isset( $mankai_account_url ) ? (string) $mankai_account_url : '';
$mankai_logout_url  = isset( $mankai_logout_url ) ? (string) $mankai_logout_url : '';
?>
<div class="cpm-more-page" data-route="more">

	<?php
	mankai_mobile_header( array( 'title' => __( 'More', 'mankai-crm' ) ) );
	?>

	<div class="cpm-more-page__body">

		<section class="cpm-more-card" aria-label="<?php esc_attr_e( 'Signed in', 'mankai-crm' ); ?>">
			<a class="cpm-more-who" href="<?php echo esc_url( $mankai_account_url ); ?>" data-cp-side-panel-trigger="account" aria-controls="cp-account-panel" aria-expanded="false">
				<span class="cpm-more-who__avatar" aria-hidden="true">
					<?php
					if ( function_exists( 'mankai_ui_person_avatar' ) ) {
						echo wp_kses( mankai_ui_person_avatar( $mankai_user->ID, $mankai_name, 'md', 'cpm-more-who__img' ), mankai_mobile_allowed_html() );
					}
					?>
				</span>
				<span class="cpm-more-who__text">
					<span class="cpm-more-who__name"><?php echo esc_html( $mankai_name ); ?></span>
					<span class="cpm-more-who__sub"><?php echo esc_html( $mankai_email ); ?></span>
				</span>
				<span class="cpm-more-who__go" aria-hidden="true"><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></span>
			</a>
			<?php if ( '' !== $mankai_studio ) : ?>
				<div class="cpm-more-who cpm-more-who--studio">
					<span class="cpm-more-who__mark" aria-hidden="true"><?php echo esc_html( $mankai_studio_mark ); ?></span>
					<span class="cpm-more-who__text">
						<span class="cpm-more-who__name"><?php echo esc_html( $mankai_studio ); ?></span>
						<span class="cpm-more-who__sub"><?php echo esc_html( $mankai_site ); ?></span>
					</span>
				</div>
			<?php endif; ?>
		</section>

		<nav class="cpm-more" aria-label="<?php esc_attr_e( 'More pages', 'mankai-crm' ); ?>">
			<?php if ( $mankai_items ) : ?>
				<ul class="cpm-more__list" role="list">
					<?php
					foreach ( $mankai_items as $mankai_item ) {
						mankai_mobile_more_row( $mankai_item );
					}
					?>
				</ul>
			<?php endif; ?>

			<ul class="cpm-more__list cpm-more__list--plain" role="list">
				<li class="cpm-more__row">
					<a class="cpm-more__item" href="<?php echo esc_url( $mankai_account_url ); ?>" data-cp-side-panel-trigger="account" aria-controls="cp-account-panel" aria-expanded="false">
						<span class="cpm-more__glyph" aria-hidden="true"><?php mankai_mobile_print_icon( 'user', 24 ); ?></span>
						<span class="cpm-more__label"><?php esc_html_e( 'Account settings', 'mankai-crm' ); ?></span>
						<span class="cpm-more__go" aria-hidden="true"><?php mankai_mobile_print_icon( 'chevron-right', 18 ); ?></span>
					</a>
				</li>
				<?php do_action( 'mankai_mobile_more_account_rows' ); ?>
				<li class="cpm-more__row">
					<a class="cpm-more__item cpm-more__item--out" href="<?php echo esc_url( $mankai_logout_url ); ?>">
						<span class="cpm-more__glyph" aria-hidden="true"><?php mankai_mobile_print_icon( 'log-out', 24 ); ?></span>
						<span class="cpm-more__label"><?php esc_html_e( 'Log out', 'mankai-crm' ); ?></span>
					</a>
				</li>
			</ul>
		</nav>

	</div>
</div>
