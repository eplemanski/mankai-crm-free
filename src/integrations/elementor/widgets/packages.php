<?php
/**
 * Mankai Packages — session-type package cards for a page builder.
 *
 * The only Mankai widget in the D15 bridge. Session types are option rows in
 * `mankai_portal_portal_foundation_settings`, not posts, so no stock loop or query
 * widget can iterate them; everything else an offering or portfolio item holds
 * is plain data the builder's own widgets read through the Mankai dynamic tags.
 *
 * Booking links come from mankai_session_type_cards_for_keys() and therefore from
 * mankai_fb_get_booking_url() — `/book/?form=<key>` stays the one shape (D13).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/packages-data.php';

if ( ! class_exists( 'Mankai_Elementor_Widget_Base' ) ) {
	return;
}

/**
 * Package cards from the CRM's session types.
 */
class Mankai_Elementor_Widget_Packages extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the packages widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-packages';
	}

	/**
	 * Returns the translated packages panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Mankai Packages', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the packages widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-table';
	}

	/**
	 * The card sheet is its own handle, not part of mankai_website_style_handles().
	 *
	 * @return array<int,string>
	 */
	public function get_style_depends() {
		return array_values( array_unique( array_merge( parent::get_style_depends(), array( 'mankai-package-cards' ) ) ) );
	}

	/**
	 * Registers the Elementor controls for the packages widget.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Packages', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'source',
			array(
				'label'   => esc_html__( 'Source', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'current'  => esc_html__( 'This session group', 'mankai-crm' ),
					'category' => esc_html__( 'A category', 'mankai-crm' ),
					'types'    => esc_html__( 'Chosen session types', 'mankai-crm' ),
				),
				'default' => 'current',
			)
		);

		$this->add_control(
			'category',
			array(
				'label'     => esc_html__( 'Category', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => mankai_elementor_packages_category_options(),
				'default'   => '',
				'condition' => array( 'source' => 'category' ),
			)
		);

		$this->add_control(
			'types',
			array(
				'label'       => esc_html__( 'Session types', 'mankai-crm' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => mankai_elementor_packages_type_options(),
				'default'     => array(),
				'condition'   => array( 'source' => 'types' ),
			)
		);

		$this->add_control(
			'cta_label',
			array(
				'label'   => esc_html__( 'Button label', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Book now', 'mankai-crm' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'show_portfolio',
			array(
				'label'        => esc_html__( 'Show "See portfolio"', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'heading_level',
			array(
				'label'   => esc_html__( 'Card heading level', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'p'  => 'P',
				),
				'default' => 'h3',
			)
		);

		$this->add_control(
			'empty_notice',
			array(
				'label'        => esc_html__( 'Explain an empty widget while editing', 'mankai-crm' ),
				'description'  => esc_html__( 'Only ever shown on the editor canvas. The published page prints nothing.', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		$this->register_style_controls();

		parent::register_controls();
	}

	/**
	 * Every visual part of a package card, one section each.
	 *
	 * Selectors carry the card's own hooks so the studio paints the real
	 * element, and the two action links are addressed through their full chain
	 * (`.mk-package-card .mk-package-card__actions a.mk-package-card__cta`)
	 * because the card sheet defends their colour at that specificity against
	 * the widget stylesheet's sitewide link colour — a shorter selector here would
	 * register a control that visibly does nothing.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$grid      = '{{WRAPPER}} .mk-packages__grid';
		$card      = '{{WRAPPER}} .mk-package-card';
		$media     = '{{WRAPPER}} .mk-package-card__media';
		$media_img = '{{WRAPPER}} .mk-package-card .mk-package-card__media img';
		$cta       = '{{WRAPPER}} .mk-package-card .mk-package-card__actions a.mk-package-card__cta';
		$portfolio = '{{WRAPPER}} .mk-package-card .mk-package-card__actions a.mk-package-card__portfolio';

		$this->register_grid_style_controls( $grid, $card );
		$this->register_card_style_controls( $card );
		$this->register_media_style_controls( $media, $media_img );
		$this->register_text_style_controls();
		$this->register_list_style_controls();
		$this->register_action_style_controls( $cta, $portfolio );
		$this->register_badge_style_controls();
	}

	/**
	 * Registers the Grid style section: columns, gap, card alignment and card maximum width.
	 *
	 * @param string $grid Selector for the packages grid.
	 * @param string $card Selector for a package card.
	 * @return void
	 */
	private function register_grid_style_controls( $grid, $card ) {
		// ── Grid ────────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_grid', esc_html__( 'Grid', 'mankai-crm' ) );

		$this->add_responsive_control(
			'pk_columns',
			array(
				'label'     => esc_html__( 'Columns', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					''  => esc_html__( 'Default', 'mankai-crm' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
				),
				'selectors' => array(
					$grid => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr)); max-width: none;',
				),
			)
		);

		$this->mk_slider( 'pk_grid_gap', esc_html__( 'Gap', 'mankai-crm' ), $grid, 'gap: {{SIZE}}{{UNIT}};' );

		$this->add_responsive_control(
			'pk_grid_align',
			array(
				'label'     => esc_html__( 'Card alignment in track', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'start'   => array(
						'title' => esc_html__( 'Left', 'mankai-crm' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'  => array(
						'title' => esc_html__( 'Center', 'mankai-crm' ),
						'icon'  => 'eicon-h-align-center',
					),
					'end'     => array(
						'title' => esc_html__( 'Right', 'mankai-crm' ),
						'icon'  => 'eicon-h-align-right',
					),
					'stretch' => array(
						'title' => esc_html__( 'Stretch', 'mankai-crm' ),
						'icon'  => 'eicon-grow',
					),
				),
				'selectors' => array( $grid => 'justify-items: {{VALUE}};' ),
			)
		);

		$this->mk_slider(
			'pk_card_max_width',
			esc_html__( 'Card maximum width', 'mankai-crm' ),
			$card,
			'max-width: {{SIZE}}{{UNIT}};',
			array( 'px', '%' ),
			array(
				'px' => array(
					'min' => 200,
					'max' => 900,
				),
				'%'  => array(
					'min' => 20,
					'max' => 100,
				),
			)
		);

		$this->mk_end_section();
	}

	/**
	 * Registers the Card style section: surface, body padding and hover shadow.
	 *
	 * @param string $card Selector for a package card.
	 * @return void
	 */
	private function register_card_style_controls( $card ) {
		// ── Card ────────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_card', esc_html__( 'Card', 'mankai-crm' ) );
		$this->mk_surface( 'pk_card', $card );
		$this->mk_dimensions( 'pk_body_padding', '{{WRAPPER}} .mk-package-card__body', 'padding', esc_html__( 'Body padding', 'mankai-crm' ) );
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'pk_card_shadow_hover',
				'label'    => esc_html__( 'Hover shadow', 'mankai-crm' ),
				'selector' => $card . ':hover',
			)
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Photo style section: aspect ratio, radius and the monogram tile.
	 *
	 * @param string $media     Selector for the card photo wrapper.
	 * @param string $media_img Selector for the photo image inside the card.
	 * @return void
	 */
	private function register_media_style_controls( $media, $media_img ) {
		// ── Photograph ──────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_media', esc_html__( 'Photo', 'mankai-crm' ) );

		$this->add_responsive_control(
			'pk_media_ratio',
			array(
				'label'     => esc_html__( 'Aspect ratio', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					''       => esc_html__( 'Default (4:3)', 'mankai-crm' ),
					'1 / 1'  => '1:1',
					'4 / 3'  => '4:3',
					'3 / 2'  => '3:2',
					'16 / 9' => '16:9',
					'3 / 4'  => '3:4',
					'4 / 5'  => '4:5',
				),
				'selectors' => array( $media => 'aspect-ratio: {{VALUE}};' ),
			)
		);

		$this->mk_radius( 'pk_media_radius', $media . ', ' . $media_img );
		$this->mk_background( 'pk_media_tile', '{{WRAPPER}} .mk-package-card__media--tile', esc_html__( 'Monogram tile background', 'mankai-crm' ) );
		$this->mk_color( 'pk_monogram_color', esc_html__( 'Monogram color', 'mankai-crm' ), '{{WRAPPER}} .mk-package-card__monogram' );
		$this->mk_end_section();
	}

	/**
	 * Registers the Name, Price, Description and List labels style sections.
	 *
	 * @return void
	 */
	private function register_text_style_controls() {
		// ── Name ────────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_name', esc_html__( 'Name', 'mankai-crm' ) );
		$this->mk_text( 'pk_name', '{{WRAPPER}} .mk-package-card__name' );
		$this->mk_end_section();

		// ── Price ───────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_price', esc_html__( 'Price', 'mankai-crm' ) );
		$this->mk_text( 'pk_price', '{{WRAPPER}} .mk-package-card__price', false );
		$this->mk_end_section();

		// ── Description ─────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_desc', esc_html__( 'Description', 'mankai-crm' ) );
		$this->mk_text( 'pk_desc', '{{WRAPPER}} .mk-package-card__desc' );
		$this->mk_end_section();

		// ── List labels ─────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_list_label', esc_html__( 'List labels', 'mankai-crm' ) );
		$this->mk_text( 'pk_list_label', '{{WRAPPER}} .mk-package-card__list-label' );
		$this->mk_end_section();
	}

	/**
	 * Registers the List items and List icons style sections.
	 *
	 * @return void
	 */
	private function register_list_style_controls() {
		// ── List items ──────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_list_item', esc_html__( 'List items', 'mankai-crm' ) );
		$this->mk_typography( 'pk_list_item', '{{WRAPPER}} .mk-package-card__inclusion' );
		$this->mk_color( 'pk_list_item_color', esc_html__( 'Color', 'mankai-crm' ), '{{WRAPPER}} .mk-package-card__inclusion' );
		$this->mk_slider(
			'pk_list_item_gap',
			esc_html__( 'Row spacing', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__inclusion',
			'padding-top: {{SIZE}}{{UNIT}}; padding-bottom: {{SIZE}}{{UNIT}};'
		);
		$this->mk_slider(
			'pk_list_icon_gap',
			esc_html__( 'Icon gap', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__inclusion',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();

		// ── List icons ──────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_list_icon', esc_html__( 'List icons', 'mankai-crm' ) );
		$this->mk_color(
			'pk_icon_check_color',
			esc_html__( 'Included icon color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__icon--check'
		);
		$this->mk_color(
			'pk_icon_plus_color',
			esc_html__( 'Add-on icon color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__icon--plus'
		);
		$this->mk_slider(
			'pk_icon_size',
			esc_html__( 'Icon size', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__icon',
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			array( 'px', 'em' ),
			array(
				'px' => array(
					'min' => 8,
					'max' => 40,
				),
				'em' => array(
					'min'  => 0.5,
					'max'  => 3,
					'step' => 0.1,
				),
			)
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Book link and Portfolio link style sections.
	 *
	 * @param string $cta       Selector for the book link.
	 * @param string $portfolio Selector for the portfolio link.
	 * @return void
	 */
	private function register_action_style_controls( $cta, $portfolio ) {
		// ── Actions ─────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_cta', esc_html__( 'Book link', 'mankai-crm' ) );
		$this->mk_link( 'pk_cta', $cta );
		$this->mk_slider(
			'pk_actions_spacing',
			esc_html__( 'Space above actions', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card__actions',
			'padding-top: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();

		$this->mk_style_section( 'pk_style_portfolio', esc_html__( 'Portfolio link', 'mankai-crm' ) );
		$this->mk_link( 'pk_portfolio', $portfolio );
		$this->mk_end_section();
	}

	/**
	 * Registers the Most popular badge style section and the highlighted card border.
	 *
	 * @return void
	 */
	private function register_badge_style_controls() {
		// ── Badge ───────────────────────────────────────────────────────
		$this->mk_style_section( 'pk_style_badge', esc_html__( 'Most popular badge', 'mankai-crm' ) );
		$this->mk_typography( 'pk_badge', '{{WRAPPER}} .mk-package-card__highlight' );
		$this->mk_color( 'pk_badge_color', esc_html__( 'Color', 'mankai-crm' ), '{{WRAPPER}} .mk-package-card__highlight' );
		$this->mk_background( 'pk_badge', '{{WRAPPER}} .mk-package-card__highlight' );
		$this->mk_radius( 'pk_badge_radius', '{{WRAPPER}} .mk-package-card__highlight' );
		$this->mk_dimensions( 'pk_badge_padding', '{{WRAPPER}} .mk-package-card__highlight', 'padding' );
		$this->mk_color(
			'pk_highlight_border',
			esc_html__( 'Highlighted card border', 'mankai-crm' ),
			'{{WRAPPER}} .mk-package-card--highlight',
			'border-color'
		);
		$this->mk_end_section();
	}

	/**
	 * Prints matching package cards, or an editor hint when none match.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_render_package_cards' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$cards = mankai_elementor_packages_cards( $settings );
		if ( ! $cards ) {
			$editing = function_exists( 'mankai_elementor_is_preview_or_edit' ) && mankai_elementor_is_preview_or_edit();
			if ( $editing && ( ! isset( $settings['empty_notice'] ) || 'yes' === $settings['empty_notice'] ) ) {
				echo '<p class="mk-el-packages-hint">' . esc_html( mankai_elementor_packages_empty_hint( $settings ) ) . '</p>';
			}
			return;
		}

		$this->render_open();
		mankai_elementor_print_html(
			mankai_render_package_cards(
                $cards,
				array(
					'label'          => isset( $settings['cta_label'] ) ? (string) $settings['cta_label'] : '',
					'show_portfolio' => ! isset( $settings['show_portfolio'] ) || 'yes' === $settings['show_portfolio'],
					'heading_level'  => isset( $settings['heading_level'] ) ? (string) $settings['heading_level'] : 'h3',
				)
			)
		);
		$this->render_close();
	}
}
