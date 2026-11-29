<?php
/**
 * The desktop CRM's Account panel, printed inside the account slide-over (../renderer.php, through index.php).
 * It opens as a view: the photo (a camera badge on it changes or removes it), the name, the email, and the facts
 * about the account. Edit (in the panel's footer) shows the edit view instead: one accordion per section, all closed
 * until opened: the details that can be changed here, how the person signs in, then the sections modules add on the
 * mankai_mobile_account_settings_sections hook (Notifications, Today's Tasks, Security). The footer (Edit, or Cancel and
 * Save) is the panel's, not part of this partial; assets/js/account-panel.js switches between the two views.
 * The phone app's page is src/mobile/partials/account-settings/phone.php.
 *
 * @package Mankai_CRM
 *
 * @var WP_User $mankai_user
 * @var string  $mankai_hero_name
 * @var string  $mankai_first_name
 * @var string  $mankai_last_name
 * @var string  $mankai_phone
 * @var string  $mankai_member_since
 * @var bool    $mankai_has_avatar         A photo shows (the plugin's own or an older profile picture).
 * @var bool    $mankai_has_custom_avatar  The plugin's own photo, the only one Remove can take off.
 * @var string  $mankai_admin_post
 * @var string  $mankai_wp_profile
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

$mankai_portal_icon    = static function ( $mankai_name, $mankai_size = 16 ) {
	return mankai_portal_account_panel_icon( $mankai_name, $mankai_size );
};
$mankai_portal_acc     = static function ( $mankai_id, $mankai_title, $mankai_hint ) {
	return function_exists( 'mankai_portal_account_panel_accordion_open' ) ? mankai_portal_account_panel_accordion_open( $mankai_id, $mankai_title, $mankai_hint ) : '';
};
$mankai_portal_acc_end = function_exists( 'mankai_portal_account_panel_accordion_close' ) ? mankai_portal_account_panel_accordion_close() : '';

// What the last save said, under the photo: green mark when it worked, red when it did not.
$mankai_portal_notice    = '';
$mankai_portal_notice_ok = true;
if ( ! empty( $mankai_saved_account ) ) {
	$mankai_portal_notice = __( 'Settings saved.', 'mankai-crm' );
} elseif ( ! empty( $mankai_saved_avatar ) ) {
	$mankai_portal_notice = __( 'Profile photo updated.', 'mankai-crm' );
} elseif ( ! empty( $mankai_removed_avatar ) ) {
	$mankai_portal_notice = __( 'Profile photo removed.', 'mankai-crm' );
} elseif ( ! empty( $mankai_avatar_error ) ) {
	$mankai_portal_notice    = __( 'Upload failed. Use JPEG, PNG, GIF, or WebP.', 'mankai-crm' );
	$mankai_portal_notice_ok = false;
}

$mankai_portal_photo_label = ! empty( $mankai_has_avatar ) ? __( 'Change photo', 'mankai-crm' ) : __( 'Add photo', 'mankai-crm' );
?>
<div class="cpm-acct" data-route="account-settings">

	<div class="cp-account-panel__hero">
		<div class="cp-account-panel__photo-wrap">
			<form method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" enctype="multipart/form-data" class="cp-account-panel__photo-form">
				<input type="hidden" name="action" value="mankai_portal_mobile_avatar_upload" />
				<input type="hidden" name="cp_portal_mobile_avatar_nonce" value="<?php echo esc_attr( $mankai_nonce_avatar ); ?>" />
				<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
				<span class="cp-account-panel__photo<?php echo empty( $mankai_has_avatar ) ? ' is-empty' : ''; ?>">
					<?php
					echo function_exists( 'mankai_ui_person_avatar' )
						? mankai_ui_person_avatar( $mankai_user->ID, $mankai_hero_name, 'xl' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the avatar helper escapes its own output.
						: '';
					?>
				</span>
				<?php // The badge (a real button) opens this file chooser; the input is not a second stop for the keyboard. ?>
				<input type="file" id="cpm-acct-avatar-file" name="cp_mobile_avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" class="cpm-acct__file-input" tabindex="-1" aria-hidden="true" data-cpm-acct-photo />
			</form>
			<div class="cp-account-panel__badge-slot">
				<?php if ( $mankai_has_custom_avatar ) : ?>
					<?php // A photo of the plugin's own: the badge is a small menu, Choose a new one or Remove (it asks first). ?>
					<details class="cp-more-menu cp-more-menu--end cp-account-panel__photo-menu" data-cp-more-menu>
						<summary class="cp-account-panel__badge" title="<?php echo esc_attr( $mankai_portal_photo_label ); ?>" aria-label="<?php echo esc_attr( $mankai_portal_photo_label ); ?>">
							<?php echo $mankai_portal_icon( 'camera', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</summary>
						<div class="cp-more-menu__panel">
							<button type="button" class="cp-more-menu__item" data-cpm-acct-pick>
								<?php echo $mankai_portal_icon( 'upload', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
								<span><?php esc_html_e( 'Choose a new photo', 'mankai-crm' ); ?></span>
							</button>
							<form method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" class="cp-account-panel__photo-remove"
								data-cp-confirm="<?php esc_attr_e( 'Your photo is taken off your account. You can choose a new one any time.', 'mankai-crm' ); ?>"
								data-cp-confirm-title="<?php esc_attr_e( 'Remove your photo?', 'mankai-crm' ); ?>"
								data-cp-confirm-ok="<?php esc_attr_e( 'Remove photo', 'mankai-crm' ); ?>"
								data-cp-confirm-danger="1">
								<input type="hidden" name="action" value="mankai_portal_mobile_avatar_remove" />
								<input type="hidden" name="cp_portal_mobile_avatar_nonce" value="<?php echo esc_attr( $mankai_nonce_avatar ); ?>" />
								<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />
								<button type="submit" class="cp-more-menu__item cp-more-menu__item--danger">
									<?php echo $mankai_portal_icon( 'trash', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
									<span><?php esc_html_e( 'Remove photo', 'mankai-crm' ); ?></span>
								</button>
							</form>
						</div>
					</details>
				<?php else : ?>
					<button type="button" class="cp-account-panel__badge" data-cpm-acct-pick title="<?php echo esc_attr( $mankai_portal_photo_label ); ?>" aria-label="<?php echo esc_attr( $mankai_portal_photo_label ); ?>">
						<?php echo $mankai_portal_icon( 'camera', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
					</button>
				<?php endif; ?>
			</div>
		</div>
		<p class="cp-account-panel__name"><?php echo esc_html( $mankai_hero_name ); ?></p>
		<p class="cp-account-panel__email"><?php echo esc_html( $mankai_user->user_email ); ?></p>
	</div>

	<?php if ( '' !== $mankai_portal_notice ) : ?>
		<p class="cp-account-panel__toast cp-account-panel__only-view<?php echo $mankai_portal_notice_ok ? ' is-ok' : ' is-err'; ?>" role="<?php echo $mankai_portal_notice_ok ? 'status' : 'alert'; ?>"><?php echo esc_html( $mankai_portal_notice ); ?></p>
	<?php endif; ?>

	<?php // The view: what the account is, as text. Edit in the panel's footer changes any of it. ?>
	<div class="cp-account-panel__only-view">
		<dl class="cp-account-panel__facts">
			<div class="cp-account-panel__fact">
				<dt><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></dt>
				<dd<?php echo '' === $mankai_phone ? ' class="is-ph"' : ''; ?>><?php echo esc_html( '' !== $mankai_phone ? $mankai_phone : __( 'Not added', 'mankai-crm' ) ); ?></dd>
			</div>
			<div class="cp-account-panel__fact">
				<dt><?php esc_html_e( 'Username', 'mankai-crm' ); ?></dt>
				<dd><?php echo esc_html( $mankai_user->user_login ); ?></dd>
			</div>
			<?php if ( '' !== $mankai_member_since ) : ?>
				<div class="cp-account-panel__fact">
					<dt><?php esc_html_e( 'Since', 'mankai-crm' ); ?></dt>
					<dd><?php echo esc_html( $mankai_member_since ); ?></dd>
				</div>
			<?php endif; ?>
		</dl>
		<p class="cp-account-panel__note"><?php esc_html_e( 'Use Edit to change your details and settings.', 'mankai-crm' ); ?></p>
	</div>

	<?php // The edit view: every section is an accordion, closed until opened. ?>
	<div class="cp-account-panel__only-edit">
		<?php echo $mankai_portal_acc( 'details', __( 'Your details', 'mankai-crm' ), __( 'Name and phone', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
		<form id="<?php echo esc_attr( $mankai_form_id ); ?>" method="post" action="<?php echo esc_url( $mankai_admin_post ); ?>" class="cp-account-panel__form">
			<input type="hidden" name="action" value="mankai_portal_mobile_account_save" />
			<input type="hidden" name="cp_portal_mobile_account_nonce" value="<?php echo esc_attr( $mankai_nonce_account ); ?>" />
			<input type="hidden" name="cp_mkportal_return_url" value="<?php echo esc_attr( $mankai_return_url ); ?>" />

			<div class="cp-account-panel__field-row">
				<?php foreach ( mankai_i18n_name_field_order() as $mankai_name_part ) : ?>
					<?php if ( 'first' === $mankai_name_part ) : ?>
						<div class="cp-account-panel__field">
							<label for="cpm-acct-fn"><?php esc_html_e( 'First name', 'mankai-crm' ); ?></label>
							<input type="text" id="cpm-acct-fn" name="cp_mobile_first_name" value="<?php echo esc_attr( $mankai_first_name ); ?>" autocomplete="given-name" placeholder="<?php esc_attr_e( 'Jane', 'mankai-crm' ); ?>" />
						</div>
					<?php else : ?>
						<div class="cp-account-panel__field">
							<label for="cpm-acct-ln"><?php esc_html_e( 'Last name', 'mankai-crm' ); ?></label>
							<input type="text" id="cpm-acct-ln" name="cp_mobile_last_name" value="<?php echo esc_attr( $mankai_last_name ); ?>" autocomplete="family-name" placeholder="<?php esc_attr_e( 'Smith', 'mankai-crm' ); ?>" />
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<div class="cp-account-panel__field">
				<label for="cpm-acct-ph"><?php esc_html_e( 'Phone', 'mankai-crm' ); ?></label>
				<input type="tel" id="cpm-acct-ph" name="cp_mobile_phone" value="<?php echo esc_attr( $mankai_phone ); ?>" autocomplete="tel" placeholder="<?php esc_attr_e( '(555) 123-4567', 'mankai-crm' ); ?>" />
			</div>
		</form>
		<?php echo $mankai_portal_acc_end; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>

		<?php // Email and username show here but do not change here: text rows, and a link to the place that changes them. ?>
		<?php echo $mankai_portal_acc( 'signin', __( 'Sign-in', 'mankai-crm' ), __( 'Email, username and password', 'mankai-crm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
		<dl class="cp-account-panel__facts">
			<div class="cp-account-panel__fact">
				<dt><?php esc_html_e( 'Email', 'mankai-crm' ); ?></dt>
				<dd><?php echo esc_html( $mankai_user->user_email ); ?></dd>
			</div>
			<div class="cp-account-panel__fact">
				<dt><?php esc_html_e( 'Username', 'mankai-crm' ); ?></dt>
				<dd><?php echo esc_html( $mankai_user->user_login ); ?></dd>
			</div>
		</dl>
		<a class="cp-account-panel__row-link" href="<?php echo esc_url( $mankai_wp_profile ); ?>">
			<?php echo $mankai_portal_icon( 'user', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			<span class="cp-account-panel__row-text">
				<span class="cp-account-panel__row-title"><?php esc_html_e( 'Open your WordPress profile', 'mankai-crm' ); ?></span>
				<span class="cp-account-panel__row-hint"><?php esc_html_e( 'Change your email or password there.', 'mankai-crm' ); ?></span>
			</span>
			<?php echo $mankai_portal_icon( 'chevron-right', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
		</a>
		<?php echo $mankai_portal_acc_end; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>

		<?php do_action( 'mankai_mobile_account_settings_sections', $mankai_user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Contract name for sections a phone module adds on the account panel. ?>
	</div>
</div>
<?php
mankai_portal_print_script_file( 'mankai-account-photo', 'assets/js/account-photo.js' );
mankai_portal_print_script_file( 'mankai-account-panel-modes', 'assets/js/account-panel.js' );
if ( $mankai_has_custom_avatar ) {
	// The photo menu is the shared More menu: this script closes it on an outside click and on Esc.
	mankai_portal_print_script_file( 'mankai-account-more-menu', 'assets/js/more-menu.js' );
}
