<?php
/**
 * The phone app's Account page, printed inside the account slide-over (src/features/account-settings/renderer.php, through
 * partials/index.php there). It is for the account's settings and nothing else (the owner, 2026-11-14): who you
 * are, centered at the top, then one closed section per subject: your details, how you sign in, and the sections
 * phone modules add on the mankai_mobile_account_settings_sections hook (notifications, Today's Tasks, offline).
 * Logging out and signing out of other devices are on the More page (src/mobile/partials/more/index.php).
 *
 * Fields, labels and buttons are the phone kit (src/mobile/sheet-kit.php; mobile.css "CPM FORM KIT"). A section is
 * mankai_mobile_account_section_open( $id, $title ), its content, then mankai_mobile_account_section_close(): a
 * native details element, closed until it is tapped, so the page is a short list and not everything at once.
 * The desktop panel's markup is src/features/account-settings/partials/desktop.php.
 *
 * @package Mankai_CRM
 *
 * @var WP_User $mankai_user
 * @var string  $mankai_hero_name
 * @var string  $mankai_first_name
 * @var string  $mankai_last_name
 * @var string  $mankai_phone
 * @var string  $mankai_member_since
 * @var bool    $mankai_has_custom_avatar
 * @var string  $mankai_admin_post
 * @var string  $mankai_form_id
 * @var string  $mankai_return_url
 * @var string  $mankai_nonce_account
 * @var string  $mankai_nonce_avatar
 * @var bool    $mankai_saved_account
 * @var bool    $mankai_saved_avatar
 * @var bool    $mankai_removed_avatar
 * @var bool    $mankai_avatar_error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_user = isset( $mankai_user ) && $mankai_user instanceof WP_User ? $mankai_user : wp_get_current_user();

// What the last save said, on the page's message line: green when it worked, red when it did not.
$mankai_notice    = '';
$mankai_notice_ok = true;
if ( ! empty( $mankai_saved_account ) ) {
	$mankai_notice = __( 'Settings saved.', 'mankai-crm' );
} elseif ( ! empty( $mankai_saved_avatar ) ) {
	$mankai_notice = __( 'Profile photo updated.', 'mankai-crm' );
} elseif ( ! empty( $mankai_removed_avatar ) ) {
	$mankai_notice = __( 'Profile photo removed.', 'mankai-crm' );
} elseif ( ! empty( $mankai_avatar_error ) ) {
	$mankai_notice    = __( 'Upload failed. Use JPEG, PNG, GIF, or WebP.', 'mankai-crm' );
	$mankai_notice_ok = false;
}
?>
<div class="cpm-acct" data-route="account-settings">

	<?php // The panel's header holds only Close; the page's name is read out, and the person is what the eye lands on. ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Account settings', 'mankai-crm' ); ?></h1>

	<div class="cpm-acct__me">
		<form method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" enctype="multipart/form-data" class="cpm-acct__photo">
			<input type="hidden" name="action" value="mankai_portal_mobile_avatar_upload" />
			<input type="hidden" name="cp_portal_mobile_avatar_nonce" value="<?php echo esc_attr( $mankai_nonce_avatar ); ?>" />
			<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
			<label class="cpm-acct__avatar-ring" for="cpm-acct-avatar-file">
				<?php
				if ( function_exists( 'mankai_ui_person_avatar' ) ) {
					echo wp_kses( mankai_ui_person_avatar( $mankai_user->ID, $mankai_hero_name, 'xl' ), mankai_mobile_allowed_html() );
				}
				?>
				<span class="cpm-acct__camera" aria-hidden="true"><?php mankai_mobile_print_icon( 'camera', 16 ); ?></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Change profile picture', 'mankai-crm' ); ?></span>
			</label>
			<input type="file" id="cpm-acct-avatar-file" name="cp_mobile_avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" class="cpm-acct__file-input" data-cpm-acct-photo />
		</form>
		<p class="cpm-acct__name"><?php echo esc_html( $mankai_hero_name ); ?></p>
		<p class="cpm-acct__line"><?php echo esc_html( $mankai_user->user_email ); ?></p>
		<?php if ( '' !== $mankai_member_since ) : ?>
			<p class="cpm-acct__line">
				<?php
				/* translators: %s: month and year */
				echo esc_html( sprintf( __( 'Since %s', 'mankai-crm' ), $mankai_member_since ) );
				?>
			</p>
		<?php endif; ?>
		<div class="cpm-acct__photo-links">
			<label class="cpm-acct__photo-link" for="cpm-acct-avatar-file"><?php esc_html_e( 'Change photo', 'mankai-crm' ); ?></label>
			<?php if ( $mankai_has_custom_avatar ) : ?>
				<form method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" class="cpm-acct__remove"
					data-cp-confirm="<?php esc_attr_e( 'Your photo is taken off your account. You can choose a new one any time.', 'mankai-crm' ); ?>"
					data-cp-confirm-title="<?php esc_attr_e( 'Remove your photo?', 'mankai-crm' ); ?>"
					data-cp-confirm-ok="<?php esc_attr_e( 'Remove photo', 'mankai-crm' ); ?>"
					data-cp-confirm-danger="1">
					<input type="hidden" name="action" value="mankai_portal_mobile_avatar_remove" />
					<input type="hidden" name="cp_portal_mobile_avatar_nonce" value="<?php echo esc_attr( $mankai_nonce_avatar ); ?>" />
					<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
					<button type="submit" class="cpm-acct__photo-link cpm-acct__photo-link--remove"><?php esc_html_e( 'Remove photo', 'mankai-crm' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( '' !== $mankai_notice ) : ?>
		<p class="cpm-form-msg<?php echo $mankai_notice_ok ? ' is-ok' : ''; ?>" role="<?php echo $mankai_notice_ok ? 'status' : 'alert'; ?>"><?php echo esc_html( $mankai_notice ); ?></p>
	<?php endif; ?>

	<div class="cpm-acct__secs">
		<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" class="cpm-acct__form" novalidate>
			<input type="hidden" name="action" value="mankai_portal_mobile_account_save" />
			<input type="hidden" name="cp_portal_mobile_account_nonce" value="<?php echo esc_attr( $mankai_nonce_account ); ?>" />
			<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />

			<?php echo wp_kses( mankai_mobile_account_section_open( 'details', __( 'Your details', 'mankai-crm' ) ), mankai_mobile_allowed_html() ); ?>
			<div class="cpm-field-row">
				<?php foreach ( mankai_i18n_name_field_order() as $mankai_name_part ) : ?>
					<?php if ( 'first' === $mankai_name_part ) : ?>
						<div class="cpm-field">
							<label class="cpm-label" for="cpm-acct-fn"><?php esc_html_e( 'First name', 'mankai-crm' ); ?></label>
							<input class="cpm-input" type="text" id="cpm-acct-fn" name="cp_mobile_first_name" value="<?php echo esc_attr( $mankai_first_name ); ?>" autocomplete="given-name" placeholder="<?php esc_attr_e( 'Jane', 'mankai-crm' ); ?>" />
						</div>
					<?php else : ?>
						<div class="cpm-field">
							<label class="cpm-label" for="cpm-acct-ln"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
							<input class="cpm-input" type="text" id="cpm-acct-ln" name="cp_mobile_last_name" value="<?php echo esc_attr( $mankai_last_name ); ?>" autocomplete="family-name" placeholder="<?php esc_attr_e( 'Smith', 'mankai-crm' ); ?>" />
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-acct-ph"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
				<input class="cpm-input" type="tel" id="cpm-acct-ph" name="cp_mobile_phone" value="<?php echo esc_attr( $mankai_phone ); ?>" autocomplete="tel" placeholder="<?php esc_attr_e( '(555) 123-4567', 'mankai-crm' ); ?>" />
			</div>
			<?php echo wp_kses( mankai_mobile_account_section_close(), mankai_mobile_allowed_html() ); ?>

			<?php echo wp_kses( mankai_mobile_account_section_open( 'signin', __( 'Sign-in', 'mankai-crm' ) ), mankai_mobile_allowed_html() ); ?>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-acct-email"><?php esc_html_e( 'Email', 'mankai-crm' ); ?></label>
				<input class="cpm-input" type="text" id="cpm-acct-email" value="<?php echo esc_attr( $mankai_user->user_email ); ?>" autocomplete="off" readonly />
			</div>
			<div class="cpm-field">
				<label class="cpm-label" for="cpm-acct-login"><?php esc_html_e( 'Username', 'mankai-crm' ); ?></label>
				<input class="cpm-input" type="text" id="cpm-acct-login" value="<?php echo esc_attr( $mankai_user->user_login ); ?>" autocomplete="off" readonly />
			</div>
			<?php // No phone opens a desktop screen, WordPress's own profile included (owner, 2026-09-25): the line only says where to go. ?>
			<p class="cpm-help"><?php esc_html_e( 'To change your email or password, use a computer.', 'mankai-crm' ); ?></p>
			<?php echo wp_kses( mankai_mobile_account_section_close(), mankai_mobile_allowed_html() ); ?>
		</form>

		<?php do_action( 'mankai_mobile_account_settings_sections', $mankai_user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contract name for sections a phone module adds on the account panel. ?>
	</div>
</div>
<?php
mankai_portal_print_script_file( 'mankai-account-photo', 'assets/js/account-photo.js' );
mankai_portal_print_script_file( 'mankai-account-sections', 'assets/js/mobile/account-sections.js' );
