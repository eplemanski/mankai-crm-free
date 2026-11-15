<?php
/**
 * Offerings grid widget (mankai_session, publish only).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Group_Control_Typography;

if ( ! class_exists( 'Mankai_Elementor_Widget_Base' ) ) {
	return;
}

/**
 * Offerings catalog grid with optional type filters.
 */
class Mankai_Elementor_Widget_Sessions_Grid extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the sessions grid widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-sessions-grid';
	}

	/**
	 * Returns the translated sessions grid panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Sessions Grid', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the sessions grid widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	/**
	 * Returns the script handles the sessions grid needs.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array_values( array_unique( array_merge( parent::get_script_depends(), array( 'mankai-website-nav' ) ) ) );
	}

	/**
	 * Registers the Elementor controls for the sessions grid widget.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_sessions_content_controls();

		$this->register_style_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Registers the Sessions content section: heading text, filters and the responsive Columns control.
	 *
	 * @return void
	 */
	private function register_sessions_content_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Sessions', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->register_sessions_heading_controls();
		$this->register_sessions_filter_controls();

		/*
		 * Audit A2-14. The renderer reads columns / columns_tablet /
		 * columns_mobile but nothing registered them, so the grid was stuck at
		 * its fallback of 3 with no way to change it. One responsive control
		 * generates all three keys, which is exactly what the renderer reads.
		 */
		$this->add_responsive_control(
			'columns',
			array(
				'label'   => esc_html__( 'Columns', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'default' => '3',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Registers the eyebrow, heading, lede, count and featured-only controls.
	 *
	 * @return void
	 */
	private function register_sessions_heading_controls() {
		$this->add_control(
			'eyebrow',
			array(
				'label'   => esc_html__( 'Eyebrow', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'   => esc_html__( 'Heading', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'lede',
			array(
				'label'   => esc_html__( 'Lede', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => '',
			)
		);

		$this->add_control(
			'count',
			array(
				'label'   => esc_html__( 'Count', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 24,
				'default' => 6,
			)
		);

		$this->add_control(
			'featured',
			array(
				'label'        => esc_html__( 'Featured only', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
	}

	/**
	 * Registers the type slug, price, filter and exclude-current controls.
	 *
	 * @return void
	 */
	private function register_sessions_filter_controls() {
		$this->add_control(
			'type',
			array(
				'label'       => esc_html__( 'Type slug', 'mankai-crm' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Optional mankai_session_type slug.', 'mankai-crm' ),
			)
		);

		$this->add_control(
			'show_price',
			array(
				'label'        => esc_html__( 'Show price', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_filters',
			array(
				'label'        => esc_html__( 'Show filters', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'exclude_current',
			array(
				'label'        => esc_html__( 'Exclude current session group', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
	}

	/**
	 * Section head, grid, card, photo, title, price and filters.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$grid  = '{{WRAPPER}} .mk-offerings-grid';
		$card  = '{{WRAPPER}} .mk-card, {{WRAPPER}} .mk-offering-card';
		$media = '{{WRAPPER}} .mk-card__media';
		$title = '{{WRAPPER}} .mk-card__title';
		$link  = '{{WRAPPER}} .mk-card__title a';

		$this->mk_style_section( 'sg_style_head', esc_html__( 'Section head', 'mankai-crm' ) );
		$this->mk_align( 'sg_head_align', esc_html__( 'Alignment', 'mankai-crm' ), '{{WRAPPER}} .mk-sechead' );
		$this->mk_text( 'sg_eyebrow', '{{WRAPPER}} .mk-sechead__eyebrow' );
		$this->mk_text( 'sg_heading', '{{WRAPPER}} .mk-sechead__title' );
		$this->mk_text( 'sg_lede', '{{WRAPPER}} .mk-sechead__lede' );
		$this->mk_end_section();

		$this->mk_style_section( 'sg_style_grid', esc_html__( 'Grid', 'mankai-crm' ) );
		$this->mk_slider( 'sg_grid_gap', esc_html__( 'Gap', 'mankai-crm' ), $grid, 'gap: {{SIZE}}{{UNIT}};' );
		$this->mk_end_section();

		$this->mk_style_section( 'sg_style_card', esc_html__( 'Card', 'mankai-crm' ) );
		$this->mk_surface( 'sg_card', $card );
		$this->mk_dimensions( 'sg_card_body_padding', '{{WRAPPER}} .mk-card__body', 'padding', esc_html__( 'Body padding', 'mankai-crm' ) );
		$this->mk_align( 'sg_card_align', esc_html__( 'Text alignment', 'mankai-crm' ), '{{WRAPPER}} .mk-card__body' );
		$this->mk_end_section();

		$this->mk_style_section( 'sg_style_media', esc_html__( 'Photo', 'mankai-crm' ) );
		$this->add_responsive_control(
			'sg_media_ratio',
			array(
				'label'     => esc_html__( 'Aspect ratio', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					''       => esc_html__( 'Default', 'mankai-crm' ),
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
		$this->mk_radius( 'sg_media_radius', $media . ', ' . $media . ' img' );
		$this->mk_end_section();

		$this->mk_style_section( 'sg_style_title', esc_html__( 'Title', 'mankai-crm' ) );
		$this->mk_typography( 'sg_title', $title );
		$this->mk_link( 'sg_title_link', $link );
		$this->mk_slider( 'sg_title_spacing', esc_html__( 'Space below', 'mankai-crm' ), $title, 'margin-bottom: {{SIZE}}{{UNIT}};' );
		$this->mk_end_section();

		$this->mk_style_section( 'sg_style_meta', esc_html__( 'Price and meta', 'mankai-crm' ) );
		$this->mk_text( 'sg_price', '{{WRAPPER}} .mk-offering-card__price', false );
		$this->mk_typography( 'sg_meta', '{{WRAPPER}} .mk-card__meta', esc_html__( 'Meta typography', 'mankai-crm' ) );
		$this->mk_color( 'sg_meta_color', esc_html__( 'Meta color', 'mankai-crm' ), '{{WRAPPER}} .mk-card__meta' );
		$this->mk_typography( 'sg_excerpt', '{{WRAPPER}} .mk-card__excerpt', esc_html__( 'Excerpt typography', 'mankai-crm' ) );
		$this->mk_color( 'sg_excerpt_color', esc_html__( 'Excerpt color', 'mankai-crm' ), '{{WRAPPER}} .mk-card__excerpt' );
		$this->mk_end_section();

		$this->mk_style_section(
			'sg_style_filters',
			esc_html__( 'Filters', 'mankai-crm' ),
			array( 'condition' => array( 'show_filters' => 'yes' ) )
		);
		$this->mk_typography( 'sg_filter', '{{WRAPPER}} [data-mk-filter]' );
		$this->mk_color( 'sg_filter_color', esc_html__( 'Color', 'mankai-crm' ), '{{WRAPPER}} [data-mk-filter]' );
		$this->mk_color(
			'sg_filter_background',
			esc_html__( 'Background', 'mankai-crm' ),
			'{{WRAPPER}} [data-mk-filter]',
			'background-color'
		);
		$this->mk_border( 'sg_filter', '{{WRAPPER}} [data-mk-filter]' );
		$this->mk_radius( 'sg_filter_radius', '{{WRAPPER}} [data-mk-filter]' );
		$this->mk_color(
			'sg_filter_active_color',
			esc_html__( 'Active color', 'mankai-crm' ),
			'{{WRAPPER}} [data-mk-filter].is-active'
		);
		$this->mk_color(
			'sg_filter_active_background',
			esc_html__( 'Active background', 'mankai-crm' ),
			'{{WRAPPER}} [data-mk-filter].is-active',
			'background-color'
		);
		$this->mk_end_section();
	}

	/**
	 * Prints the offerings catalog as a grid.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_offerings' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$this->render_open();
		mankai_elementor_print_html(
			mankai_website_render_offerings(
				array(
					'count'           => $settings['count'] ?? 6,
					'columns'         => $settings['columns'] ?? 3,
					'columns_tablet'  => $settings['columns_tablet'] ?? '',
					'columns_mobile'  => $settings['columns_mobile'] ?? '',
					'featured'        => $settings['featured'] ?? '',
					'type'            => $settings['type'] ?? '',
					'show_price'      => $settings['show_price'] ?? 'yes',
					'show_filters'    => $settings['show_filters'] ?? '',
					'exclude_current' => $settings['exclude_current'] ?? '',
					'heading'         => $settings['heading'] ?? '',
					'eyebrow'         => $settings['eyebrow'] ?? '',
					'lede'            => $settings['lede'] ?? '',
					'layout'          => 'grid',
				)
			)
		);
		$this->render_close();
	}
}
