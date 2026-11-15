<?php
/**
 * Clients hub - mobile list (flat rows, message + optional call).
 *
 * @package Mankai_CRM
 *
 * @var string $mankai_title
 * @var array  $mankai_rows
 * @var array  $mankai_actions
 * @var string $mankai_search_action
 * @var array  $mankai_filters
 * @var string $mankai_search_placeholder
 * @var array  $mankai_type_chip_urls
 * @var string $mankai_type_filter
 * @var array  $mankai_list_sort_preserve
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_route              = 'users';
$mankai_list_title         = isset( $mankai_title ) ? (string) $mankai_title : __( 'Clients', 'mankai-crm' );
$mankai_rows               = $mankai_rows ?? array();
$mankai_actions            = $mankai_actions ?? array();
$mankai_search_placeholder = $mankai_search_placeholder ?? __( 'Search clients', 'mankai-crm' );
$mankai_filters            = $mankai_filters ?? array();
$mankai_search_action      = $mankai_search_action ?? '';
$mankai_type_chip_urls     = $mankai_type_chip_urls ?? array();
$mankai_type_filter        = isset( $mankai_type_filter ) ? (string) $mankai_type_filter : '';
$mankai_list_sort_preserve = isset( $mankai_list_sort_preserve ) && is_array( $mankai_list_sort_preserve ) ? $mankai_list_sort_preserve : array();

$mankai_add_client_sheet      = isset( $mankai_add_client_sheet ) && is_array( $mankai_add_client_sheet ) ? $mankai_add_client_sheet : array();
$mankai_open_add_client_sheet = ! empty( $mankai_open_add_client_sheet );

$mankai_overflow_actions = array_values(
	array_filter(
		$mankai_actions,
		static function ( $mankai_a ) {
			return ! empty( $mankai_a['surface']['overflow'] );
		}
	)
);
$mankai_primary_action   = mankai_mobile_header_first_bar_action( $mankai_actions );

$mankai_clients_has_more = ! empty( $mankai_clients_has_more );
$mankai_load_more_url    = isset( $mankai_load_more_url ) ? (string) $mankai_load_more_url : '';
$mankai_search_term      = trim( (string) ( $mankai_filters['search'] ?? '' ) );
$mankai_search_open      = '' !== $mankai_search_term;
$mankai_search_popout    = array(
	'sp_id'          => 'cpm-clients-search-panel',
	'sp_label'       => __( 'Search clients', 'mankai-crm' ),
	'sp_name'        => 'cp_search',
	'sp_value'       => $mankai_search_term,
	'sp_placeholder' => $mankai_search_placeholder,
);
// What the "nothing found" state's button goes back to: the list, in the same Clients / Leads view.
$mankai_clear_search_url = ( $mankai_type_filter && in_array( $mankai_type_filter, array( 'client', 'lead' ), true ) )
	? add_query_arg( 'cp_type', $mankai_type_filter, $mankai_search_action )
	: $mankai_search_action;
// What a row's page needs to take Back to this same view of the list.
$mankai_people_args = array_filter(
	array(
		'cp_type'   => in_array( $mankai_type_filter, array( 'client', 'lead' ), true ) ? $mankai_type_filter : '',
		'cp_search' => $mankai_search_term,
	)
);
?>
<div class="cpm-clients-page" data-route="<?php echo esc_attr( $mankai_route ); ?>">
	<?php
	mankai_mobile_header(
		array(
			'title'          => $mankai_list_title,
			'primary_action' => $mankai_primary_action,
		)
	);
	?>

	<?php if ( $mankai_search_action ) : ?>
		<div class="cpm-clients-page__filters-wrap cpm-searchpop is-at-start<?php echo $mankai_search_open ? ' is-search-open' : ''; ?>" data-cpm-filter-fade data-cpm-searchpop data-applied="<?php echo esc_attr( $mankai_search_term ); ?>">
			<form method="get" action="<?php echo esc_url( $mankai_search_action ); ?>" class="cpm-clients-page__search-form" id="cpm-clients-search-form">
				<input type="hidden" name="cp_surface" value="mobile" />
				<input type="hidden" name="route" value="users" />
				<input type="hidden" name="page" value="mankai" />
				<?php if ( $mankai_type_filter && in_array( $mankai_type_filter, array( 'client', 'lead' ), true ) ) : ?>
					<input type="hidden" name="cp_type" value="<?php echo esc_attr( $mankai_type_filter ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $mankai_list_sort_preserve['cp_users_sort'] ) && 'last_activity' === $mankai_list_sort_preserve['cp_users_sort'] ) : ?>
					<input type="hidden" name="cp_users_sort" value="last_activity" />
					<input type="hidden" name="cp_users_order" value="<?php echo esc_attr( $mankai_list_sort_preserve['cp_users_order'] ?? 'desc' ); ?>" />
				<?php endif; ?>

				<?php if ( $mankai_type_chip_urls ) : ?>
					<div class="cpm-clients-page__filters cpm-searchpop__row" role="tablist" aria-label="<?php esc_attr_e( 'Contact type', 'mankai-crm' ); ?>">
						<?php mankai_mobile_partial( 'shared/search-popout', array_merge( $mankai_search_popout, array( 'sp_part' => 'toggle' ) ) ); ?>
						<?php
						foreach ( $mankai_type_chip_urls as $mankai_chip ) :
							$mankai_ck     = (string) ( $mankai_chip['key'] ?? '' );
							$mankai_clbl   = (string) ( $mankai_chip['label'] ?? '' );
							$mankai_curl   = (string) ( $mankai_chip['url'] ?? '' );
							$mankai_active = ( $mankai_type_filter === $mankai_ck ) || ( '' === $mankai_ck && '' === $mankai_type_filter );
							?>
							<a href="<?php echo esc_url( $mankai_curl ); ?>"
								class="cpm-clients-page__chip<?php echo $mankai_active ? ' is-active' : ''; ?>"
								data-cpm-ajax
								role="tab"
								aria-selected="<?php echo $mankai_active ? 'true' : 'false'; ?>">
								<?php echo esc_html( $mankai_clbl ); ?>
							</a>
						<?php endforeach; ?>
					</div>
					<?php mankai_mobile_partial( 'shared/search-popout', array_merge( $mankai_search_popout, array( 'sp_part' => 'panel' ) ) ); ?>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( $mankai_search_term && $mankai_rows ) : ?>
			<p class="cpm-clients-page__results-hint">
				<?php
				printf(
					/* translators: %s: search query */
					esc_html__( 'Results for “%s”', 'mankai-crm' ),
					'<strong>' . esc_html( $mankai_search_term ) . '</strong>'
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<div class="cpm-dash-row-list cpm-clients-page__list" role="list">
		<?php if ( empty( $mankai_rows ) && '' !== $mankai_search_term ) : ?>
			<?php
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'         => 'search',
					/* translators: %s: what the person searched for */
					'message'      => sprintf( __( 'No clients match “%s”.', 'mankai-crm' ), $mankai_search_term ),
					'action_label' => __( 'Clear search', 'mankai-crm' ),
					'action_url'   => $mankai_clear_search_url,
					'action_icon'  => 'x',
					'action_ajax'  => true,
				)
			);
			?>
		<?php elseif ( empty( $mankai_rows ) ) : ?>
			<?php
			mankai_mobile_partial(
				'shared/empty-state',
				array(
					'icon'    => 'users',
					'message' => 'lead' === $mankai_type_filter ? __( 'No leads yet.', 'mankai-crm' ) : __( 'No clients yet.', 'mankai-crm' ),
				)
			);
			?>
		<?php else : ?>
			<?php
			foreach ( $mankai_rows as $mankai_row ) :
				$mankai_rname       = (string) ( $mankai_row['name'] ?? '' );
				$mankai_rem         = (string) ( $mankai_row['email'] ?? '' );
				$mankai_rph         = trim( (string) ( $mankai_row['phone'] ?? '' ) );
				$mankai_message_url = (string) ( $mankai_row['message_url'] ?? '' );
				$mankai_tel_href    = $mankai_rph ? 'tel:' . preg_replace( '/[^\d+]/', '', $mankai_rph ) : '';
				$mankai_meta        = $mankai_rem ? $mankai_rem : ( $mankai_rph ? $mankai_rph : '' );
				$mankai_avatar_key  = $mankai_rem ? $mankai_rem : $mankai_rname;
				$mankai_user_id     = absint( $mankai_row['user_id'] ?? 0 );
				$mankai_photo_url   = ( $mankai_user_id && function_exists( 'mankai_ui_person_photo_url' ) ) ? (string) mankai_ui_person_photo_url( $mankai_user_id ) : '';
				$mankai_detail_url  = mankai_mobile_people_url( $mankai_user_id, absint( $mankai_row['lead_id'] ?? 0 ), $mankai_people_args );
				/* translators: %s: client name */
				$mankai_message_label = sprintf( __( 'Message %s', 'mankai-crm' ), $mankai_rname );
				/* translators: %s: client name */
				$mankai_call_label = sprintf( __( 'Call %s', 'mankai-crm' ), $mankai_rname );
				?>
				<div class="cpm-client-row" role="listitem">
					<?php if ( $mankai_detail_url ) : ?>
					<a class="cpm-client-row__main" href="<?php echo esc_url( $mankai_detail_url ); ?>">
					<?php else : ?>
					<div class="cpm-client-row__main">
					<?php endif; ?>
						<div class="cpm-client-row__avatar" aria-hidden="true">
							<?php
							if ( function_exists( 'mankai_ui_person_avatar_html' ) ) {
								echo wp_kses( mankai_ui_person_avatar_html( $mankai_rname, $mankai_avatar_key, 'sm', '', $mankai_photo_url ), mankai_mobile_allowed_html() );
							} else {
								$mankai_initials = '';
								foreach ( preg_split( '/\s+/', trim( $mankai_rname ) ) as $mankai_part ) {
									if ( $mankai_part ) {
										$mankai_initials .= strtoupper( substr( $mankai_part, 0, 1 ) );
									}
								}
								$mankai_initials = substr( $mankai_initials, 0, 2 );
								echo '<span class="cpm-client-row__avatar-fallback">' . esc_html( '' !== $mankai_initials ? $mankai_initials : '?' ) . '</span>';
							}
							?>
						</div>
						<div class="cpm-client-row__info">
							<span class="cpm-client-row__name"><?php echo esc_html( $mankai_rname ); ?></span>
							<?php if ( $mankai_meta ) : ?>
								<span class="cpm-client-row__meta"><?php echo esc_html( $mankai_meta ); ?></span>
							<?php endif; ?>
						</div>
					<?php echo $mankai_detail_url ? '</a>' : '</div>'; ?>
					<?php if ( $mankai_message_url || $mankai_tel_href ) : ?>
					<div class="cpm-client-row__actions">
						<?php if ( $mankai_message_url ) : ?>
							<a class="cpm-client-row__btn cpm-client-row__btn--message" href="<?php echo esc_url( $mankai_message_url ); ?>"
								aria-label="<?php echo esc_attr( $mankai_message_label ); ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
							</a>
						<?php endif; ?>
						<?php if ( $mankai_tel_href ) : ?>
							<a class="cpm-client-row__btn cpm-client-row__btn--call" href="<?php echo esc_url( $mankai_tel_href ); ?>"
								aria-label="<?php echo esc_attr( $mankai_call_label ); ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>
							</a>
						<?php endif; ?>
					</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $mankai_clients_has_more ) && ! empty( $mankai_load_more_url ) ) : ?>
		<div class="cpm-clients-page__load-more">
			<a class="cpm-load-more-btn" href="<?php echo esc_url( $mankai_load_more_url ); ?>" data-cpm-ajax>
				<?php mankai_mobile_print_icon( 'chevron-down', 18 ); ?>
				<span class="cpm-action__label"><?php esc_html_e( 'Load more', 'mankai-crm' ); ?></span>
			</a>
		</div>
	<?php endif; ?>

	<?php
	if ( $mankai_overflow_actions ) {
		mankai_mobile_sheet(
			'cpm-sheet-clients-overflow',
			__( 'More actions', 'mankai-crm' ),
			static function () use ( $mankai_overflow_actions ) {
				$mankai_destructive = array();
				$mankai_normal      = array();
				foreach ( $mankai_overflow_actions as $mankai_a ) {
					if ( ! empty( $mankai_a['destructive'] ) ) {
						$mankai_destructive[] = $mankai_a;
					} else {
						$mankai_normal[] = $mankai_a;
					}
				}
				echo '<div class="cpm-action-sheet-group">';
				foreach ( $mankai_normal as $mankai_a ) {
					echo '<div class="cpm-action-sheet-item">';
					mankai_m_render_action_button( $mankai_a );
					echo '</div>';
				}
				echo '</div>';
				if ( $mankai_destructive ) {
					echo '<div class="cpm-action-sheet-sep"></div>';
					echo '<div class="cpm-action-sheet-group cpm-action-sheet-group--danger">';
					foreach ( $mankai_destructive as $mankai_a ) {
						echo '<div class="cpm-action-sheet-item">';
						mankai_m_render_action_button( $mankai_a );
						echo '</div>';
					}
					echo '</div>';
				}
			}
		);
	}
	?>

	<?php
	if ( $mankai_search_action ) {
		mankai_portal_print_script_file( 'mankai-mobile-search-popout', 'assets/js/mobile/search-popout.js' );
	}

	if ( ! empty( $mankai_add_client_sheet['nonce'] ) ) {
		mankai_mobile_sheet(
			'cpm-sheet-add-client',
			__( 'Add client', 'mankai-crm' ),
			static function () use ( $mankai_add_client_sheet, $mankai_open_add_client_sheet ) {
				mankai_mobile_partial(
					'clients/add',
					array_merge(
						$mankai_add_client_sheet,
						array(
							'title'      => __( 'Add client', 'mankai-crm' ),
							'open_sheet' => $mankai_open_add_client_sheet ? 'cpm-sheet-add-client' : '',
						)
					)
				);
			}
		);
	}
	?>
</div>
