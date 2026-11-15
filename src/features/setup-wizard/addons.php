<?php
/**
 * Setup wizard: the add-on steps. Each free plugin Mankai works with gets a
 * step of its own before Finish: why it is worth adding, where it stands on
 * this site, and the one link that moves it along. An add-on already in place
 * keeps its step, in its done state, with anything still worth a look (Koko's
 * cookie setting). Only an add-on that would be wrong to offer has no step
 * (FluentSMTP beside another mail plugin that already sends).
 *
 * The plugin is installed on WordPress's own screens, in a new tab, so the
 * wizard stays where it is; coming back re-reads each card
 * (mankai_portal_ajax_wizard_addons() in save.php). Needs steps.php for the icons
 * and the shared step parts.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The add-ons, each described by the feature that owns it.
 *
 * @return array<string,array<string,mixed>> Add-on id => add-on.
 */
function mankai_portal_setup_wizard_addons() {
	static $addons = null;
	if ( null !== $addons ) {
		return $addons;
	}

	$found = array();
	if ( function_exists( 'mankai_mail_delivery_status' ) ) {
		require_once dirname( __DIR__ ) . '/comm-settings/fluent-addon.php';
		$found[] = mankai_comm_fluent_addon( mankai_mail_delivery_status() );
	}
	if ( function_exists( 'mankai_portal_analytics_koko_state' ) ) {
		require_once dirname( __DIR__ ) . '/website-analytics/koko-addon.php';
		$found[] = mankai_portal_analytics_koko_addon();
	}

	/**
	 * Filter the add-ons the setup wizard offers, one step each.
	 *
	 * @param array<int,array<string,mixed>> $found Add-ons: id, name, mark (image URL), kind, offer, needed,
	 *                                              status, tone (off|warn|on), note, cta (label, url)
	 *                                              or null, step (title, sub, icon), title, lead,
	 *                                              reasons (icon, tile color, title, text), next (steps).
	 */
	$found = (array) apply_filters( 'mankai_portal_setup_wizard_addons', $found );

	$addons = array();
	foreach ( $found as $addon ) {
		$id = is_array( $addon ) ? sanitize_key( (string) ( $addon['id'] ?? '' ) ) : '';
		if ( '' !== $id ) {
			$addons[ $id ] = mankai_portal_setup_wizard_addon_defaults( $addon, $id );
		}
	}
	return $addons;
}

/**
 * One add-on with every key the step reads.
 *
 * @param array<string,mixed> $addon Add-on as its feature describes it.
 * @param string              $id    Its id.
 * @return array<string,mixed>
 */
function mankai_portal_setup_wizard_addon_defaults( array $addon, $id ) {
	$addon = array_merge(
		array(
			'name'    => $id,
			'mark'    => '',
			'kind'    => __( 'Free WordPress plugin', 'mankai-crm' ),
			'offer'   => true,
			'needed'  => true,
			'status'  => '',
			'tone'    => 'off',
			'note'    => '',
			'cta'     => null,
			'step'    => array(),
			'title'   => '',
			'lead'    => '',
			'reasons' => array(),
			'next'    => array(),
		),
		$addon
	);

	$addon['id']   = $id;
	$addon['tone'] = in_array( $addon['tone'], array( 'off', 'warn', 'on' ), true ) ? $addon['tone'] : 'off';
	$addon['cta']  = is_array( $addon['cta'] ) && '' !== (string) ( $addon['cta']['url'] ?? '' ) ? $addon['cta'] : null;
	$addon['step'] = array_merge(
		array(
			'title' => (string) $addon['name'],
			'sub'   => (string) $addon['kind'],
			'icon'  => 'sparkle',
		),
		(array) $addon['step']
	);
	if ( '' === (string) $addon['title'] ) {
		$addon['title'] = (string) $addon['name'];
	}
	return $addon;
}

/**
 * A step for every add-on worth offering, in place or not, keyed `addon-<id>`.
 *
 * @return array<string,array<string,mixed>> Step key => title, sub, icon, render.
 */
function mankai_portal_setup_wizard_addon_steps() {
	$steps = array();
	foreach ( mankai_portal_setup_wizard_addons() as $id => $addon ) {
		if ( empty( $addon['offer'] ) ) {
			continue;
		}
		$steps[ 'addon-' . $id ] = array(
			'title'  => (string) $addon['step']['title'],
			'sub'    => (string) $addon['step']['sub'],
			'icon'   => (string) $addon['step']['icon'],
			'render' => 'mankai_portal_setup_wizard_step_addon',
		);
	}
	return $steps;
}

/**
 * How many offered add-ons the site doesn't have yet (the Welcome step says so).
 *
 * @return int
 */
function mankai_portal_setup_wizard_addons_to_add() {
	$count = 0;
	foreach ( mankai_portal_setup_wizard_addons() as $addon ) {
		if ( ! empty( $addon['offer'] ) && ! empty( $addon['needed'] ) ) {
			++$count;
		}
	}
	return $count;
}

/**
 * An add-on step: the add-on's card and what it does for the studio. While it
 * isn't in place yet: what comes after the install, and that it can wait.
 *
 * @param array<string,mixed> $s   Wizard state.
 * @param array<string,mixed> $ctx Step key, index and total.
 * @return void
 */
function mankai_portal_setup_wizard_step_addon( array $s, array $ctx ) {
	unset( $s );
	$addons = mankai_portal_setup_wizard_addons();
	$addon  = $addons[ substr( (string) $ctx['key'], strlen( 'addon-' ) ) ] ?? null;
	if ( ! $addon ) {
		return;
	}
	mankai_portal_setup_wizard_head( $ctx, (string) $addon['title'], (string) $addon['lead'] );
	?>
	<div class="cp-setup__body">
		<div class="cp-setup__addon-slot" data-addon="<?php echo esc_attr( $addon['id'] ); ?>" role="status" aria-live="polite">
			<?php mankai_portal_setup_wizard_addon_card( $addon ); ?>
		</div>
		<?php if ( $addon['reasons'] ) : ?>
			<p class="cp-setup__subhead"><?php echo $addon['needed'] ? esc_html__( 'Why it’s worth adding', 'mankai-crm' ) : esc_html__( 'What it does for you', 'mankai-crm' ); ?></p>
			<ul class="cp-setup__outcomes">
				<?php foreach ( (array) $addon['reasons'] as $reason ) : ?>
					<li class="cp-setup__outcome">
						<span class="cp-setup__tile cp-setup__tile--<?php echo esc_attr( (string) ( $reason[1] ?? 'blue' ) ); ?>"><?php mankai_portal_setup_wizard_icon( (string) ( $reason[0] ?? 'check' ) ); ?></span>
						<span class="cp-setup__outcome-text">
							<span class="cp-setup__outcome-title"><?php echo esc_html( (string) ( $reason[2] ?? '' ) ); ?></span>
							<span class="cp-setup__outcome-sub"><?php echo esc_html( (string) ( $reason[3] ?? '' ) ); ?></span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $addon['needed'] ) : ?>
			<div class="cp-setup__addon-foot">
				<?php
				if ( $addon['next'] ) {
					mankai_portal_setup_wizard_help( __( 'What happens after I install it?', 'mankai-crm' ), array_map( 'strval', (array) $addon['next'] ) );
				}
				?>
				<p class="cp-setup__hint"><?php esc_html_e( 'Not now? Press Continue. It waits for you in Settings, under Integrations.', 'mankai-crm' ); ?></p>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * An add-on's card: its mark, name and status, then what to do next and the
 * button that does it. Re-read when the studio comes back from installing.
 *
 * @param array<string,mixed> $addon Add-on from mankai_portal_setup_wizard_addons().
 * @return void
 */
function mankai_portal_setup_wizard_addon_card( array $addon ) {
	?>
	<div class="cp-setup__addon cp-setup__addon--<?php echo esc_attr( $addon['tone'] ); ?>">
		<div class="cp-setup__addon-head">
			<?php if ( '' !== (string) $addon['mark'] ) : ?>
				<img class="cp-setup__addon-mark" src="<?php echo esc_url( (string) $addon['mark'] ); ?>" alt="" width="48" height="48" />
			<?php endif; ?>
			<span class="cp-setup__addon-text">
				<span class="cp-setup__addon-name"><?php echo esc_html( (string) $addon['name'] ); ?></span>
				<span class="cp-setup__addon-kind"><?php echo esc_html( (string) $addon['kind'] ); ?></span>
			</span>
			<span class="cp-setup__addon-status">
				<?php
				if ( 'on' === $addon['tone'] ) {
					mankai_portal_setup_wizard_icon( 'check' );
				}
				echo esc_html( (string) $addon['status'] );
				?>
			</span>
		</div>
		<div class="cp-setup__addon-action">
			<p class="cp-setup__addon-note"><?php echo esc_html( (string) $addon['note'] ); ?></p>
			<?php if ( $addon['cta'] ) : ?>
				<a class="crm-btn crm-btn--primary" href="<?php echo esc_url( (string) $addon['cta']['url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<span><?php echo esc_html( (string) ( $addon['cta']['label'] ?? '' ) ); ?></span>
					<?php mankai_portal_setup_wizard_icon( 'external' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Every add-on's card as it stands now, for the re-read.
 *
 * @return array<string,string> Add-on id => card markup.
 */
function mankai_portal_setup_wizard_addon_payload() {
	$payload = array();
	foreach ( mankai_portal_setup_wizard_addons() as $id => $addon ) {
		ob_start();
		mankai_portal_setup_wizard_addon_card( $addon );
		$payload[ $id ] = (string) ob_get_clean();
	}
	return $payload;
}
