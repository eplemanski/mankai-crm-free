<?php
/**
 * Setup wizard: the Chat assistant step.
 *
 * Asks whether to set up the chat assistant and says plainly what it is: not AI, it answers only from the studio's
 * own settings, packages and calendar, and it can hand a visitor to a person. "Set it up" turns the assistant and the
 * chat bubble on (the bubble is off on a new install), keeps the name the studio gives it (empty for "<studio>
 * assistant") and fills in the voice picked from the three wording presets (src/features/guided-chat/wording-presets.php).
 * "Not now" changes nothing. A re-run shows what is set now.
 *
 * Saved with the rest of the wizard on every step (mankai_portal_wizard_persist_from_post() in save.php); a voice
 * replaces the wording only when the studio picks a different one, so moving between steps never undoes their own
 * edits. Needs steps.php for the icons and the shared step parts.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The step, when the guided chat is there to set up.
 *
 * @return array<string,array<string,mixed>> Step key => title, sub, icon, render.
 */
function mankai_portal_setup_wizard_chat_steps() {
	if ( ! function_exists( 'mankai_gchat_get_settings' ) || ! function_exists( 'mankai_gchat_presets' ) ) {
		return array();
	}
	return array(
		'chat' => array(
			'title'  => __( 'Chat assistant', 'mankai-crm' ),
			'sub'    => __( 'Answers on your website', 'mankai-crm' ),
			'icon'   => 'chat',
			'render' => 'mankai_portal_setup_wizard_step_chat',
		),
	);
}

/**
 * What the step shows: whether the assistant is on (with the chat bubble), its name, its default name and its voice.
 *
 * @return array{on:bool,name:string,default_name:string,preset:string}
 */
function mankai_portal_setup_wizard_chat_state() {
	$gchat = mankai_gchat_get_settings();
	$chat  = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	return array(
		'on'           => ! empty( $gchat['enabled'] ) && ! empty( $chat['widget_enabled'] ),
		'name'         => (string) $gchat['name'],
		'default_name' => mankai_gchat_default_assistant_name(),
		'preset'       => null !== mankai_gchat_preset( (string) $gchat['preset'] ) ? (string) $gchat['preset'] : '',
	);
}

/**
 * The step: what the assistant is, Set it up or Not now, then its name and its voice.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_chat( array $s, array $ctx ) {
	unset( $s );
	$c = mankai_portal_setup_wizard_chat_state();
	mankai_portal_setup_wizard_head( $ctx, __( 'A chat assistant on your website?', 'mankai-crm' ), __( 'It answers the questions visitors ask most, day and night, and hands them to you when you are around.', 'mankai-crm' ) );
	$facts = array(
		array( 'shield', 'violet', __( 'Not AI', 'mankai-crm' ), __( 'It answers only from your own settings, packages and calendar, and says it is an automated assistant.', 'mankai-crm' ) ),
		array( 'calendar', 'blue', __( 'Real dates', 'mankai-crm' ), __( 'Visitors check a day against your calendar and go to your booking page with it picked.', 'mankai-crm' ) ),
		array( 'people', 'green', __( 'You, when it matters', 'mankai-crm' ), __( 'A visitor can ask for a person. You get a card in the CRM and choose to accept.', 'mankai-crm' ) ),
	);
	?>
	<div class="cp-setup__body">
		<ul class="cp-setup__outcomes">
			<?php foreach ( $facts as $fact ) : ?>
				<li class="cp-setup__outcome">
					<span class="cp-setup__tile cp-setup__tile--<?php echo esc_attr( $fact[1] ); ?>"><?php mankai_portal_setup_wizard_icon( $fact[0] ); ?></span>
					<span class="cp-setup__outcome-text">
						<span class="cp-setup__outcome-title"><?php echo esc_html( $fact[2] ); ?></span>
						<span class="cp-setup__outcome-sub"><?php echo esc_html( $fact[3] ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		mankai_portal_setup_wizard_segmented(
			'cp_setup_chat',
			array(
				'on'   => __( 'Set it up', 'mankai-crm' ),
				'skip' => __( 'Not now', 'mankai-crm' ),
			),
			$c['on'] ? 'on' : 'skip',
			__( 'Set up the chat assistant', 'mankai-crm' )
		);
		?>
		<div class="cp-setup__chat" data-chat-fields<?php echo $c['on'] ? '' : ' hidden'; ?>>
			<div class="cp-setup__field">
				<label for="cp-setup-chat-name"><?php esc_html_e( 'Assistant name', 'mankai-crm' ); ?></label>
				<input type="text" id="cp-setup-chat-name" name="cp_setup_chat_name" value="<?php echo esc_attr( $c['name'] ); ?>" placeholder="<?php echo esc_attr( $c['default_name'] ); ?>" maxlength="<?php echo esc_attr( (string) MANKAI_GCHAT_NAME_MAX ); ?>" />
				<p class="cp-setup__hint"><?php esc_html_e( 'Leave it empty to use the name shown. Whatever the name, the chat opens by saying it is an automated assistant.', 'mankai-crm' ); ?></p>
			</div>
			<p class="cp-setup__subhead"><?php esc_html_e( 'Its voice', 'mankai-crm' ); ?></p>
			<?php mankai_portal_setup_wizard_chat_presets( $c['preset'] ); ?>
			<p class="cp-setup__hint"><?php esc_html_e( 'Picking a voice fills in everything it says. You can change any line later in Settings, under Chat assistant. Setting it up also switches on the chat bubble on your website.', 'mankai-crm' ); ?></p>
		</div>
		<p class="cp-setup__hint" data-chat-skip<?php echo $c['on'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Not now changes nothing. You can set it up any time in Settings, under Chat assistant.', 'mankai-crm' ); ?></p>
	</div>
	<?php
}

/**
 * The voices as cards to pick from, each with three of its lines, two at a time in the shared card slider
 * (src/shell/card-slider.php): drag, swipe, the arrows or the dots show the others.
 *
 * @param string $current The voice in use, '' for none (nothing is picked, and the wording stays as it is).
 * @return void
 */
function mankai_portal_setup_wizard_chat_presets( $current ) {
	$args = array(
		'label'       => __( 'Voices', 'mankai-crm' ),
		'class'       => 'cp-setup__voices',
		'track_attrs' => array(
			'role'       => 'radiogroup',
			'aria-label' => __( 'Its voice', 'mankai-crm' ),
		),
	);
	if ( function_exists( 'mankai_admin_portal_card_slider_open' ) ) {
		mankai_admin_portal_card_slider_open( $args );
	} else {
		echo '<div class="cp-setup__voices" role="radiogroup" aria-label="' . esc_attr( $args['track_attrs']['aria-label'] ) . '">';
	}
	?>
		<?php foreach ( mankai_gchat_presets() as $key => $preset ) : ?>
			<label class="cp-setup__voice cp-card-slider__slide">
				<input type="radio" name="cp_setup_chat_preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $current, $key ); ?> />
				<span class="cp-setup__voice-card">
					<span class="cp-setup__voice-name"><?php echo esc_html( $preset['label'] ); ?></span>
					<span class="cp-setup__voice-desc"><?php echo esc_html( $preset['desc'] ); ?></span>
					<span class="cp-setup__voice-lines">
						<?php foreach ( mankai_gchat_preset_samples( $key ) as $line ) : ?>
							<span class="cp-setup__voice-line"><?php echo esc_html( $line ); ?></span>
						<?php endforeach; ?>
					</span>
				</span>
			</label>
		<?php endforeach; ?>
	<?php
	if ( function_exists( 'mankai_admin_portal_card_slider_close' ) ) {
		mankai_admin_portal_card_slider_close();
	} else {
		echo '</div>';
	}
}

/**
 * Store the step: only "Set it up" changes anything. The assistant and the chat bubble go on, the name is kept
 * (empty for the standard one), and a voice the studio picked anew replaces the wording.
 *
 * @param array<string,mixed> $post Unslashed request.
 * @return void
 */
function mankai_portal_setup_wizard_save_chat( array $post ) {
	if ( 'on' !== (string) ( $post['cp_setup_chat'] ?? '' ) || ! function_exists( 'mankai_gchat_get_settings' ) ) {
		return;
	}
	$gchat  = mankai_gchat_get_settings();
	$before = (string) $gchat['preset'];
	$preset = is_scalar( $post['cp_setup_chat_preset'] ?? '' ) ? sanitize_key( (string) ( $post['cp_setup_chat_preset'] ?? '' ) ) : '';

	$gchat['enabled'] = true;
	$gchat['name']    = $post['cp_setup_chat_name'] ?? '';
	mankai_gchat_save_settings( $gchat );
	if ( '' !== $preset && $preset !== $before ) {
		mankai_gchat_apply_preset( $preset );
	}

	$chat = get_option( 'mankai_conv_settings', array() );
	$chat = is_array( $chat ) ? $chat : array();
	if ( empty( $chat['widget_enabled'] ) ) {
		$chat['widget_enabled'] = true;
		update_option( 'mankai_conv_settings', $chat, false );
	}
}
