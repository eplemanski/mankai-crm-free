<?php
/**
 * Sessions hub - mobile list (flattened rows matching the home Coming up list).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_title
 * @var array  $mankai_entities
 * @var array  $mankai_actions
 * @var string $mankai_search_action
 * @var string $mankai_list_view
 * @var string $mankai_filter_action
 * @var array  $mankai_list_ctx
 * @var string $mankai_empty_message
 * @var array  $mankai_views
 * @var bool   $mankai_truncated     True when the list query hit list_limit (B5-21).
 * @var int    $mankai_list_limit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_route = 'sessions';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- included by mankai_mobile_partial(), so $mankai_title is a local variable here.
$mankai_title         = $mankai_title ?? __( 'Sessions', 'mankai-crm' );
$mankai_entities      = $mankai_entities ?? array();
$mankai_actions       = $mankai_actions ?? array();
$mankai_empty_message = $mankai_empty_message ?? __( 'No sessions yet.', 'mankai-crm' );
$mankai_search_action = $mankai_search_action ?? '';
$mankai_list_ctx      = $mankai_list_ctx ?? array();
$mankai_list_view     = $mankai_list_view ?? 'upcoming';
$mankai_filter_action = $mankai_filter_action ?? '';
$mankai_views         = $mankai_views ?? array();
$mankai_truncated     = ! empty( $mankai_truncated );
$mankai_list_limit    = isset( $mankai_list_limit ) ? max( 1, (int) $mankai_list_limit ) : 100;

$mankai_overflow_actions = array_values(
	array_filter(
		$mankai_actions,
		static function ( $mankai_a ) {
			return ! empty( $mankai_a['surface']['overflow'] );
		}
	)
);
$mankai_primary_action   = mankai_mobile_header_first_bar_action( $mankai_actions );
$mankai_filter_base      = $mankai_search_action;
?>
<div class="cpm-sessions-page" data-route="<?php echo esc_attr( $mankai_route ); ?>">
	<?php
	mankai_mobile_header(
		array(
			'title'          => $mankai_title,
			'primary_action' => $mankai_primary_action,
		)
	);
	?>

	<?php if ( ! empty( $mankai_views ) && $mankai_filter_base ) : ?>
	<div class="cpm-sessions-page__filters-wrap is-at-start" data-cpm-filter-fade>
		<div class="cpm-sessions-page__filters" role="tablist" aria-label="<?php esc_attr_e( 'Session views', 'mankai-crm' ); ?>">
			<?php
			foreach ( $mankai_views as $mankai_slug => $mankai_label ) :
				$mankai_is_active = ( $mankai_list_view === $mankai_slug );
				$mankai_chip_args = array(
					'cp_surface' => 'mobile',
					'cp_view'    => $mankai_slug,
				);
				if ( $mankai_filter_action ) {
					$mankai_chip_args['cp_filter_action'] = $mankai_filter_action;
				}
				$mankai_chip_url = add_query_arg( $mankai_chip_args, $mankai_filter_base );
				?>
			<a href="<?php echo esc_url( $mankai_chip_url ); ?>"
				class="cpm-sessions-page__chip<?php echo $mankai_is_active ? ' is-active' : ''; ?>"
				data-cpm-ajax
				role="tab"
				aria-selected="<?php echo $mankai_is_active ? 'true' : 'false'; ?>">
				<?php echo esc_html( $mankai_label ); ?>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>

	<?php
	/*
	 * The list query's order: upcoming soonest first, then past most recent first, then
	 * undated. Each part gets a title when more than one part is on the list.
	 */
	$mankai_list_today   = current_time( 'Y-m-d' );
	$mankai_list_groups  = array();
	$mankai_group_titles = array(
		'upcoming' => _x( 'Upcoming', 'sessions still ahead', 'mankai-crm' ),
		'past'     => __( 'Past', 'mankai-crm' ),
		'nodate'   => __( 'No date', 'mankai-crm' ),
	);
	foreach ( $mankai_entities as $mankai_entity ) {
		$mankai_entity_ymd = (string) ( $mankai_entity['date_ymd'] ?? '' );
		$mankai_group_key  = '' === $mankai_entity_ymd ? 'nodate' : ( $mankai_entity_ymd >= $mankai_list_today ? 'upcoming' : 'past' );

		$mankai_list_groups[ $mankai_group_key ][] = $mankai_entity;
	}
	?>
	<div class="cpm-sessions-page__list">
		<?php if ( empty( $mankai_entities ) ) : ?>
		<div class="cpm-dash-row-list">
			<?php
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'    => 'calendar',
					'message' => $mankai_empty_message,
				)
			);
			?>
		</div>
		<?php endif; ?>
		<?php foreach ( $mankai_list_groups as $mankai_group_key => $mankai_group_entities ) : ?>
		<div class="cpm-sessions-page__group">
			<?php if ( count( $mankai_list_groups ) > 1 ) : ?>
			<h2 class="cpm-dashboard__heading cpm-sessions-page__group-title"><?php echo esc_html( $mankai_group_titles[ $mankai_group_key ] ); ?></h2>
			<?php endif; ?>
			<div class="cpm-dash-row-list" role="list">
			<?php
			foreach ( $mankai_group_entities as $mankai_entity ) :
				$mankai_entity_url    = (string) ( $mankai_entity['url'] ?? '#' );
				$mankai_entity_title  = (string) ( $mankai_entity['title'] ?? '' );
				$mankai_entity_client = (string) ( $mankai_entity['client'] ?? '' );
				$mankai_time_label    = (string) ( $mankai_entity['time_label'] ?? '' );
				$mankai_date_ymd      = (string) ( $mankai_entity['date_ymd'] ?? '' );
				$mankai_badge         = function_exists( 'mankai_mobile_date_badge_parts' )
					? mankai_mobile_date_badge_parts( $mankai_date_ymd )
					: array(
						'month' => '',
						'day'   => '',
					);
				?>
			<div class="cpm-ev-card" role="listitem">
				<a href="<?php echo esc_url( $mankai_entity_url ); ?>" class="cpm-ev-card__link">
					<?php if ( ! empty( $mankai_badge['month'] ) && ! empty( $mankai_badge['day'] ) ) : ?>
					<div class="cpm-ev-card__date-badge">
						<span class="cpm-ev-card__month"><?php echo esc_html( $mankai_badge['month'] ); ?></span>
						<span class="cpm-ev-card__day"><?php echo esc_html( $mankai_badge['day'] ); ?></span>
					</div>
					<?php endif; ?>
					<div class="cpm-ev-card__body">
						<span class="cpm-ev-card__title"><?php echo esc_html( $mankai_entity_title ); ?></span>
						<?php if ( $mankai_entity_client ) : ?>
							<span class="cpm-ev-card__meta"><?php echo esc_html( $mankai_entity_client ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $mankai_time_label ) : ?>
					<div class="cpm-ev-card__right">
						<span class="cpm-ev-card__time"><?php echo esc_html( $mankai_time_label ); ?></span>
					</div>
					<?php endif; ?>
				</a>
			</div>
			<?php endforeach; ?>
			</div>
		</div>
		<?php endforeach; ?>
		<?php
		/*
		 * B5-21: the list query stops at $mankai_list_limit rows. The notice sits INSIDE
		 * .cpm-sessions-page__list so ajax-nav's region swap carries it on a chip
		 * tap; as a sibling it would need a region of its own, and it uses the
		 * generic .cpm-meta hint style rather than any swapped region class.
		 */
		if ( $mankai_truncated ) :
			?>
		<div class="cpm-dash-row-list">
			<p class="cpm-meta" role="note" data-cpm-sessions-truncated>
				<?php
				printf(
					/* translators: %d: maximum number of sessions the mobile sessions list shows. */
					esc_html__( 'Showing the first %d sessions.', 'mankai-crm' ),
					(int) $mankai_list_limit
				);
				?>
			</p>
		</div>
		<?php endif; ?>
	</div>

	<?php
	if ( $mankai_overflow_actions ) {
		mankai_mobile_sheet(
			'cpm-sheet-sessions-overflow',
			__( 'More actions', 'mankai-crm' ),
			static function () use ( $mankai_overflow_actions ) {
				echo '<div class="cpm-action-sheet-group">';
				foreach ( $mankai_overflow_actions as $mankai_a ) {
					echo '<div class="cpm-action-sheet-item">';
					mankai_m_render_action_button( $mankai_a );
					echo '</div>';
				}
				echo '</div>';
			}
		);
	}

	$mankai_use_portal = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' );
	$mankai_ns_return  = $mankai_use_portal ? mankai_admin_portal_url( 'sessions', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_sheet(
		'cpm-sheet-new-session',
		__( 'New session', 'mankai-crm' ),
		static function () use ( $mankai_ns_return ) {
			mankai_mobile_partial(
				'shared/sheet-new-session',
				array(
					'return_url' => $mankai_ns_return,
					'sheet_id'   => 'cpm-sheet-new-session',
				)
			);
		}
	);
	?>
</div>
