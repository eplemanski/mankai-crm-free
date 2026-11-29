<?php
/**
 * The contact form's markup and script data, split out of mankai_fb_render_contact_form_shortcode() (booking-form.php):
 * the look read from the form styles, the flat field list, the grouped field markup, and the script data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the contact form's wrapper style and button text.
 *
 * The wrapper style carries the accent colour, corner radius and button radius from the portal form styles.
 *
 * @param array<string,mixed> $settings Contact form settings.
 * @return array{wrap_style:string,btn_text:string} The inline custom properties for the wrapper, and the button label.
 */
function mankai_fb_contact_form_look( $settings ) {
	$pf            = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$form_styles   = is_array( $pf['form_styles'] ?? null ) ? $pf['form_styles'] : array();
	$accent_hex    = sanitize_hex_color( $form_styles['accent_color'] ?? '' );
	$accent        = $accent_hex ? $accent_hex : '#0a0a0a';
	$radius        = absint( $form_styles['border_radius'] ?? 8 );
	$btn_style     = sanitize_key( $form_styles['button_style'] ?? 'filled' );
	$btn_radius    = 'rounded' === $btn_style ? '999px' : $radius . 'px';
	$btn_text      = (string) ( $settings['button_text'] ?? __( 'Send Message', 'mankai-crm' ) );
	$cf_wrap_style = '--cp-cf-accent:' . esc_attr( $accent ) . ';--cp-cf-radius:' . absint( $radius ) . 'px;--cp-cf-btn-radius:' . esc_attr( $btn_radius ) . ';';
	return array(
		'wrap_style' => $cf_wrap_style,
		'btn_text'   => $btn_text,
	);
}

/**
 * Returns the contact form's fields from every step as one list.
 *
 * @param array<string,mixed> $form The contact form.
 * @return array<int,mixed> The fields in step order.
 */
function mankai_fb_contact_form_flat_fields( array $form ) {
	$steps  = $form['steps'] ?? array();
	$fields = array();
	foreach ( $steps as $step ) {
		foreach ( (array) ( $step['fields'] ?? array() ) as $f ) {
			$fields[] = $f;
		}
	}
	return $fields;
}

/**
 * Prints the contact form's fields, grouped in fieldsets: your details, the sitting, and your message.
 *
 * The markup between the PHP tags is printed byte for byte as the shortcode printed it, tabs included.
 *
 * @param array<int,mixed> $fields The fields from mankai_fb_contact_form_flat_fields().
 */
function mankai_fb_render_contact_form_field_groups( array $fields ) {
	$cf_group     = '';
	$cf_group_for = static function ( $field ) {
		$id   = (string) ( $field['id'] ?? '' );
		$type = (string) ( $field['type'] ?? 'text' );
		if ( in_array( $id, array( 'cf_name', 'cf_email', 'cf_phone' ), true ) ) {
			return 'you';
		}
		if ( 'textarea' === $type || 'cf_message' === $id ) {
			return 'message';
		}
		return 'sitting';
	};
	$cf_legends   = array(
		'you'     => __( 'Your details', 'mankai-crm' ),
		'sitting' => __( 'The sitting', 'mankai-crm' ),
		'message' => __( 'Your message', 'mankai-crm' ),
	);
	foreach ( $fields as $f ) :
		$fid    = (string) ( $f['id'] ?? '' );
		$ftype  = $f['type'] ?? 'text';
		$flbl   = (string) ( $f['label'] ?? '' );
		$fph    = (string) ( $f['placeholder'] ?? '' );
		$freq   = ! empty( $f['required'] );
		$group  = $cf_group_for( $f );
		$half   = in_array( $fid, array( 'cf_name', 'cf_email', 'cf_event_type', 'cf_preferred_date', 'cf_project_type', 'cf_budget' ), true );
		$fclass = 'cp-cf-field ' . ( $half ? 'cp-cf-field--half' : 'cp-cf-field--full mk-field--full' );
		if ( $group !== $cf_group ) {
			if ( '' !== $cf_group ) {
				echo '</fieldset>';
			}
			echo '<fieldset class="mk-fieldgrid">';
			echo '<legend class="mk-eyebrow">' . esc_html( $cf_legends[ $group ] ?? $cf_legends['you'] ) . '</legend>';
			$cf_group = $group;
		}
		?>
			<div class="<?php echo esc_attr( $fclass ); ?>">
				<label class="cp-cf-label" for="cp-cf-<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $flbl ); ?><?php echo $freq ? '<span class="cp-cf-req">*</span>' : ''; ?></label>
				<?php if ( 'textarea' === $ftype ) : ?>
					<textarea class="cp-cf-textarea" id="cp-cf-<?php echo esc_attr( $fid ); ?>" name="fields[<?php echo esc_attr( $fid ); ?>]" placeholder="<?php echo esc_attr( $fph ); ?>" <?php echo $freq ? 'required' : ''; ?>></textarea>
				<?php elseif ( 'select' === $ftype && ! empty( $f['options'] ) ) : ?>
					<select class="cp-cf-select" id="cp-cf-<?php echo esc_attr( $fid ); ?>" name="fields[<?php echo esc_attr( $fid ); ?>]" <?php echo $freq ? 'required' : ''; ?>>
						<option value=""><?php echo esc_html( $fph ? $fph : __( '- Select -', 'mankai-crm' ) ); ?></option>
						<?php
						foreach ( (array) $f['options'] as $opt ) :
							$opt_val = is_array( $opt ) ? ( $opt['value'] ?? $opt['label'] ?? '' ) : $opt;
							$opt_lbl = is_array( $opt ) ? ( $opt['label'] ?? $opt_val ) : $opt;
							?>
							<option value="<?php echo esc_attr( $opt_val ); ?>"><?php echo esc_html( $opt_lbl ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'email' === $ftype ) : ?>
					<input type="email" class="cp-cf-input" id="cp-cf-<?php echo esc_attr( $fid ); ?>" name="fields[<?php echo esc_attr( $fid ); ?>]" placeholder="<?php echo esc_attr( $fph ); ?>" <?php echo $freq ? 'required' : ''; ?> />
				<?php elseif ( 'date' === $ftype ) : ?>
					<input type="date" class="cp-cf-input" id="cp-cf-<?php echo esc_attr( $fid ); ?>" name="fields[<?php echo esc_attr( $fid ); ?>]" <?php echo $freq ? 'required' : ''; ?> />
				<?php else : ?>
					<input type="text" class="cp-cf-input" id="cp-cf-<?php echo esc_attr( $fid ); ?>" name="fields[<?php echo esc_attr( $fid ); ?>]" placeholder="<?php echo esc_attr( $fph ); ?>" <?php echo $freq ? 'required' : ''; ?> />
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
			<?php
			if ( '' !== $cf_group ) {
				echo '</fieldset>';
			}
}

/**
 * Prints the contact form's fields, then the marketing box when the studio turned it on for this form
 * (mankai_consent_box_html(), src/features/forms/consent-box.php): after the last field, before the button. While it
 * is off nothing more is printed.
 *
 * @param array<int,mixed> $fields The fields from mankai_fb_contact_form_flat_fields().
 */
function mankai_fb_render_contact_form_fields_and_box( array $fields ) {
	mankai_fb_render_contact_form_field_groups( $fields );
	if ( function_exists( 'mankai_consent_box_html' ) ) {
		echo mankai_consent_box_html( 'inquiry' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_consent_box_html().
	}
}

/**
 * Returns the data the contact form script is given.
 *
 * @param string $cf_draft_scope Device draft key: per site, form and mode.
 * @param string $ajax_url       The admin-ajax URL the form posts to.
 * @param string $btn_text       The submit button label.
 * @return array<string,mixed> Draft scope, AJAX URL, button text and the script's messages.
 */
function mankai_fb_contact_form_script_data( $cf_draft_scope, $ajax_url, $btn_text ) {
	return array(
		'draftScope' => $cf_draft_scope,
		'ajaxUrl'    => $ajax_url,
		'buttonText' => $btn_text,
		'i18n'       => array(
			'restored'  => __( 'We restored the message you started earlier on this device.', 'mankai-crm' ),
			'startOver' => __( 'Start over', 'mankai-crm' ),
			'network'   => __( 'We couldn’t reach the website. Check your internet connection and try again - your message is saved on this device.', 'mankai-crm' ),
			'badReply'  => __( 'The website didn’t respond properly. Please try again in a moment - your message is saved on this device.', 'mankai-crm' ),
			'failed'    => __( 'Something went wrong while sending. Please try again - your message is saved on this device.', 'mankai-crm' ),
			'required'  => __( 'Please fill in all required fields.', 'mankai-crm' ),
			'sending'   => __( 'Sending...', 'mankai-crm' ),
		),
	);
}
