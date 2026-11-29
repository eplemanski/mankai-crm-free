<?php
/**
 * Onboarding UI: floating progress widget + slide-in setup panel.
 *
 * Printed on every /mkportal page (wp_footer) until dismissed. Markup is
 * rendered server-side from the current payload; JS only patches state.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/footer-script.php';

/**
 * SVG progress ring (pathLength=100 so dashoffset maps 1:1 to percent).
 *
 * @param int    $pct   Percent complete.
 * @param string $class Extra class for the wrapper.
 * @return string
 */
function mankai_portal_onboarding_ring_svg( $pct, $class = '' ) {
	$pct = max( 0, min( 100, (int) $pct ) );
	$off = 100 - $pct;
	$cls = 'cp-ob-ring' . ( $class ? ' ' . $class : '' );
	return '<span class="' . esc_attr( $cls ) . '" aria-hidden="true">'
		. '<svg viewBox="0 0 40 40" focusable="false">'
		. '<circle class="cp-ob-ring__track" cx="20" cy="20" r="16" pathlength="100"></circle>'
		. '<circle class="cp-ob-ring__fill" cx="20" cy="20" r="16" pathlength="100" style="stroke-dashoffset:' . esc_attr( (string) $off ) . '"></circle>'
		. '</svg>'
		. '<span class="cp-ob-ring__pct" data-cp-ob-ring-pct>' . esc_html( (string) $pct ) . '%</span>'
		. '</span>';
}

/**
 * One task row inside the panel.
 *
 * @param array $t Task payload entry.
 */
function mankai_portal_onboarding_render_task_row( array $t ) {
	$cls = 'cp-ob-task';
	if ( ! empty( $t['done'] ) ) {
		$cls .= ' is-done';
	}
	if ( ! empty( $t['skipped'] ) ) {
		$cls .= ' is-skipped';
	}
	$url = (string) $t['url'];

	echo '<div class="' . esc_attr( $cls ) . '" data-task="' . esc_attr( (string) $t['id'] ) . '">';

	echo '<span class="cp-ob-task__check" aria-hidden="true">';
	echo '<svg viewBox="0 0 20 20" focusable="false"><path class="cp-ob-task__tick" d="M5.5 10.5l3 3 6-7" fill="none" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
	echo '</span>';

	echo '<div class="cp-ob-task__main">';
	if ( '' !== $url ) {
		echo '<a class="cp-ob-task__title" href="' . esc_url( $url ) . '">' . esc_html( (string) $t['title'] ) . '</a>';
	} else {
		echo '<span class="cp-ob-task__title">' . esc_html( (string) $t['title'] ) . '</span>';
	}
	if ( '' !== (string) $t['why'] ) {
		echo '<p class="cp-ob-task__why">' . esc_html( (string) $t['why'] ) . '</p>';
	}
	echo '<div class="cp-ob-task__meta">';
	if ( (int) $t['time'] > 0 ) {
		/* translators: %d: estimated minutes */
		echo '<span class="cp-ob-chip cp-ob-chip--time">' . esc_html( sprintf( __( '~%d min', 'mankai-crm' ), (int) $t['time'] ) ) . '</span>';
	}
	if ( ! empty( $t['optional'] ) ) {
		echo '<span class="cp-ob-chip cp-ob-chip--optional">' . esc_html__( 'Optional', 'mankai-crm' ) . '</span>';
	}
	echo '<span class="cp-ob-chip cp-ob-chip--skipped">' . esc_html__( 'Skipped', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ob-chip cp-ob-chip--done">' . esc_html__( 'Done', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '</div>';

	echo '<div class="cp-ob-task__aside">';
	if ( '' !== $url ) {
		echo '<a class="cp-ob-task__go" href="' . esc_url( $url ) . '" aria-label="' . esc_attr__( 'Open', 'mankai-crm' ) . '"><span aria-hidden="true">&rarr;</span></a>';
	}
	if ( ! empty( $t['optional'] ) ) {
		echo '<button type="button" class="cp-ob-task__skip" data-cp-ob-skip="' . esc_attr( (string) $t['id'] ) . '" data-skipped="' . ( ! empty( $t['skipped'] ) ? '1' : '0' ) . '">';
		echo esc_html( ! empty( $t['skipped'] ) ? __( 'Undo', 'mankai-crm' ) : __( 'Skip', 'mankai-crm' ) );
		echo '</button>';
	}
	echo '</div>';

	echo '</div>';
}

/**
 * Tasks that completed on this scan, as id and title, for the celebration toasts.
 *
 * @param array<string,mixed> $payload Payload from mankai_portal_onboarding_payload().
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_onboarding_newly_completed_tasks( array $payload ) {
	$newly_out = array();
	foreach ( $payload['groups'] as $g ) {
		foreach ( $g['tasks'] as $t ) {
			if ( in_array( $t['id'], $payload['newly'], true ) ) {
				$newly_out[] = array(
					'id'    => $t['id'],
					'title' => $t['title'],
				);
			}
		}
	}
	return $newly_out;
}

/**
 * The collapsed bubble: the progress ring as a button that opens the setup guide.
 *
 * @param array<string,mixed> $p           Progress from the payload.
 * @param string              $panel_title The panel's title, the button's tooltip.
 * @return void
 */
function mankai_portal_onboarding_render_fab( array $p, $panel_title ) {
	echo '<button type="button" class="cp-ob-fab" id="cp-ob-fab" aria-label="' . esc_attr__( 'Open setup guide', 'mankai-crm' ) . '" title="' . esc_attr( $panel_title ) . '">';
	echo mankai_portal_onboarding_ring_svg( (int) $p['pct'], 'cp-ob-ring--fab' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_portal_onboarding_ring_svg() escapes the class and the percentage; the rest is fixed markup.
	echo '</button>';
}

/**
 * The expanded widget card: the progress ring, how many tasks are done, Continue setup and Minimize.
 *
 * @param array<string,mixed> $p Progress from the payload.
 * @return void
 */
function mankai_portal_onboarding_render_card( array $p ) {
	echo '<div class="cp-ob-card" id="cp-ob-card" role="complementary" aria-label="' . esc_attr__( 'Setup progress', 'mankai-crm' ) . '">';
	echo '<div class="cp-ob-card__body">';
	echo mankai_portal_onboarding_ring_svg( (int) $p['pct'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_portal_onboarding_ring_svg() escapes the class and the percentage; the rest is fixed markup.
	echo '<div class="cp-ob-card__text">';
	echo '<span class="cp-ob-card__count">';
	printf(
		/* translators: 1: completed count, 2: total count */
		esc_html__( '%1$s of %2$s tasks done', 'mankai-crm' ),
		'<b data-cp-ob-done>' . esc_html( (string) $p['done'] ) . '</b>',
		'<b data-cp-ob-total>' . esc_html( (string) $p['total'] ) . '</b>'
	);
	echo '</span>';
	echo '<span class="cp-ob-card__hint">' . esc_html__( 'Tasks complete on their own as you work.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '</div>';
	echo '<div class="cp-ob-card__actions">';
	echo '<button type="button" class="cp-ob-btn cp-ob-btn--primary" id="cp-ob-open">' . esc_html__( 'Continue setup', 'mankai-crm' ) . '</button>';
	echo '<button type="button" class="cp-ob-iconbtn" id="cp-ob-collapse" aria-label="' . esc_attr__( 'Minimize', 'mankai-crm' ) . '"><span aria-hidden="true">&#8211;</span></button>';
	echo '</div>';
	echo '</div>';
}

/**
 * The all-done celebration card: the confetti burst, the message and Dismiss forever.
 *
 * @return void
 */
function mankai_portal_onboarding_render_done_card() {
	echo '<div class="cp-ob-done" id="cp-ob-done" role="status">';
	echo '<span class="cp-ob-done__burst" aria-hidden="true">';
	for ( $i = 0; $i < 12; $i++ ) {
		echo '<i></i>';
	}
	echo '</span>';
	echo '<span class="cp-ob-done__emoji" aria-hidden="true">🎉</span>';
	echo '<div class="cp-ob-done__text">';
	echo '<b>' . esc_html__( 'Your CRM is ready.', 'mankai-crm' ) . '</b>';
	echo '<span>' . esc_html__( 'Every setup task is complete.', 'mankai-crm' ) . '</span>';
	echo '</div>';
	echo '<button type="button" class="cp-ob-btn cp-ob-btn--primary" id="cp-ob-dismiss-done">' . esc_html__( 'Dismiss forever', 'mankai-crm' ) . '</button>';
	echo '</div>';
}

/**
 * The backdrop and the slide-in panel: its title and close button, the progress bar, the task groups, and
 * the foot with Hide setup guide.
 *
 * @param array<string,mixed> $payload     Payload from mankai_portal_onboarding_payload().
 * @param array<string,mixed> $p           Progress from the payload.
 * @param string              $panel_title The panel's title.
 * @return void
 */
function mankai_portal_onboarding_render_panel( array $payload, array $p, $panel_title ) {
	echo '<div class="cp-ob-backdrop" id="cp-ob-backdrop" aria-hidden="true"></div>';
	echo '<aside class="cp-ob-panel" id="cp-ob-panel" role="dialog" aria-modal="true" aria-labelledby="cp-ob-panel-title" aria-hidden="true">';

	echo '<header class="cp-ob-panel__head">';
	echo '<div class="cp-ob-panel__head-text">';
	echo '<h2 class="cp-ob-panel__title" id="cp-ob-panel-title">' . esc_html( $panel_title ) . '</h2>';
	echo '<p class="cp-ob-panel__sub">' . esc_html__( 'Go at your own pace - each task unlocks a part of your CRM, and they check themselves off as you work.', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '<button type="button" class="cp-ob-panel__close" id="cp-ob-close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</header>';

	echo '<div class="cp-ob-panel__progress">';
	echo '<div class="cp-ob-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) $p['pct'] ) . '">';
	echo '<span class="cp-ob-bar__fill" data-cp-ob-bar style="width:' . esc_attr( (string) $p['pct'] ) . '%"></span>';
	echo '</div>';
	echo '<span class="cp-ob-panel__progress-label">';
	printf(
		/* translators: 1: completed count, 2: total count, 3: percent */
		esc_html__( '%1$s of %2$s done · %3$s%%', 'mankai-crm' ),
		'<b data-cp-ob-done>' . esc_html( (string) $p['done'] ) . '</b>',
		'<b data-cp-ob-total>' . esc_html( (string) $p['total'] ) . '</b>',
		'<b data-cp-ob-pct>' . esc_html( (string) $p['pct'] ) . '</b>'
	);
	echo '</span>';
	echo '</div>';

	mankai_portal_onboarding_render_panel_groups( $payload );

	echo '<footer class="cp-ob-panel__foot">';
	echo '<span class="cp-ob-panel__foot-note">' . esc_html__( 'Tasks complete automatically - nothing to tick off.', 'mankai-crm' ) . '</span>';
	echo '<button type="button" class="cp-ob-linkbtn" id="cp-ob-hide">' . esc_html__( 'Hide setup guide', 'mankai-crm' ) . '</button>';
	echo '</footer>';

	echo '</aside>';
}

/**
 * The panel body: each task group as a collapsible list of its task rows, the first unfinished group open.
 *
 * @param array<string,mixed> $payload Payload from mankai_portal_onboarding_payload().
 * @return void
 */
function mankai_portal_onboarding_render_panel_groups( array $payload ) {
	echo '<div class="cp-ob-panel__body">';
	$first_open_done = false;
	foreach ( $payload['groups'] as $g ) {
		$g_open = ! $first_open_done && $g['done'] < $g['total'];
		if ( $g_open ) {
			$first_open_done = true;
		}
		echo '<details class="cp-ob-group" data-group="' . esc_attr( (string) $g['id'] ) . '"' . ( $g_open ? ' open' : '' ) . '>';
		echo '<summary class="cp-ob-group__sum">';
		echo '<span class="cp-ob-group__label">' . esc_html( (string) $g['label'] ) . '</span>';
		echo '<span class="cp-ob-group__count" data-cp-ob-group-count>' . esc_html( $g['done'] . '/' . $g['total'] ) . '</span>';
		echo '<span class="cp-ob-group__chev" aria-hidden="true"></span>';
		echo '</summary>';
		echo '<div class="cp-ob-group__tasks">';
		foreach ( $g['tasks'] as $t ) {
			mankai_portal_onboarding_render_task_row( $t );
		}
		echo '</div>';
		echo '</details>';
	}
	echo '</div>';
}

/**
 * Print widget + panel in the portal footer.
 */
function mankai_portal_onboarding_render_footer() {
	if ( ! function_exists( 'mankai_portal_onboarding_should_render' ) || ! mankai_portal_onboarding_should_render() ) {
		return;
	}

	$newly   = mankai_portal_onboarding_scan();
	$payload = mankai_portal_onboarding_payload( $newly );
	$p       = $payload['progress'];

	// Map newly-completed ids to titles for celebration toasts.
	$newly_out = mankai_portal_onboarding_newly_completed_tasks( $payload );

	$panel_title = __( 'Set up your studio', 'mankai-crm' );
	$all_done    = ! empty( $p['all_done'] );

	echo '<div id="cp-ob-root" class="cp-ob-root' . ( $all_done ? ' is-alldone' : '' ) . '">';
	mankai_portal_onboarding_render_fab( $p, $panel_title );
	mankai_portal_onboarding_render_card( $p );
	mankai_portal_onboarding_render_done_card();
	mankai_portal_onboarding_render_panel( $payload, $p, $panel_title );
	echo '</div>';

	$cfg = mankai_portal_onboarding_footer_config( $newly_out, $all_done, $payload );
	mankai_portal_onboarding_print_footer_script( $cfg );
}
add_action( 'wp_footer', 'mankai_portal_onboarding_render_footer', 40 );
