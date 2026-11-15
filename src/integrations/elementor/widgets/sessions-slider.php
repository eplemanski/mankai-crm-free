<?php
/**
 * Offerings slider widget (mankai_session, publish only).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Mankai_Elementor_Widget_Base' ) ) {
	return;
}

/**
 * Offerings catalog slider — same .mk-slider shell as testimonials.
 */
class Mankai_Elementor_Widget_Sessions_Slider extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the Elementor widget name for the sessions slider.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-sessions-slider';
	}

	/**
	 * Returns the translated title shown for the sessions slider.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Sessions Slider', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the sessions slider.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-slider-push';
	}

	/**
	 * Returns the script handles the sessions slider depends on.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array_values( array_unique( array_merge( parent::get_script_depends(), array( 'mankai-website-nav' ) ) ) );
	}

	/**
	 * Registers the sessions slider content and style controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Sessions', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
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

		$this->add_control(
			'type',
			array(
				'label'   => esc_html__( 'Type slug', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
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

		$this->add_responsive_control(
			'slides_per_view',
			array(
				'label'     => esc_html__( 'Slides per view', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					''  => esc_html__( 'Default', 'mankai-crm' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'selectors' => array(
					'{{WRAPPER}} .mk-slider__slide' => 'flex: 0 0 calc((100% - (({{VALUE}} - 1) * var(--mk-grid-gap, 1rem))) / {{VALUE}}); min-width: 0; max-width: none;',
				),
			)
		);

		$this->end_controls_section();

		$this->register_style_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Card, photo, title, price and the slider chrome.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$card   = '{{WRAPPER}} .mk-card, {{WRAPPER}} .mk-offering-card';
		$media  = '{{WRAPPER}} .mk-card__media';
		$title  = '{{WRAPPER}} .mk-card__title';
		$link   = '{{WRAPPER}} .mk-card__title a';
		$arrows = '{{WRAPPER}} .mk-slider__btn';
		$dot    = '{{WRAPPER}} .mk-slider__dot::after';

		$this->mk_style_section( 'ss_style_card', esc_html__( 'Card', 'mankai-crm' ) );
		$this->mk_surface( 'ss_card', $card );
		$this->mk_dimensions( 'ss_card_body_padding', '{{WRAPPER}} .mk-card__body', 'padding', esc_html__( 'Body padding', 'mankai-crm' ) );
		$this->mk_align( 'ss_card_align', esc_html__( 'Text alignment', 'mankai-crm' ), '{{WRAPPER}} .mk-card__body' );
		$this->mk_slider( 'ss_track_gap', esc_html__( 'Gap', 'mankai-crm' ), '{{WRAPPER}} .mk-slider__track', 'gap: {{SIZE}}{{UNIT}};' );
		$this->mk_end_section();

		$this->mk_style_section( 'ss_style_media', esc_html__( 'Photo', 'mankai-crm' ) );
		$this->add_responsive_control(
			'ss_media_ratio',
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
		$this->mk_radius( 'ss_media_radius', $media . ', ' . $media . ' img' );
		$this->mk_end_section();

		$this->mk_style_section( 'ss_style_title', esc_html__( 'Title', 'mankai-crm' ) );
		$this->mk_typography( 'ss_title', $title );
		$this->mk_link( 'ss_title_link', $link );
		$this->mk_end_section();

		$this->mk_style_section( 'ss_style_meta', esc_html__( 'Price and meta', 'mankai-crm' ) );
		$this->mk_text( 'ss_price', '{{WRAPPER}} .mk-offering-card__price', false );
		$this->mk_typography( 'ss_meta', '{{WRAPPER}} .mk-card__meta', esc_html__( 'Meta typography', 'mankai-crm' ) );
		$this->mk_color( 'ss_meta_color', esc_html__( 'Meta color', 'mankai-crm' ), '{{WRAPPER}} .mk-card__meta' );
		$this->mk_end_section();

		$this->mk_style_section( 'ss_style_chrome', esc_html__( 'Arrows and dots', 'mankai-crm' ) );
		$this->mk_slider(
			'ss_arrow_box',
			esc_html__( 'Button size', 'mankai-crm' ),
			$arrows,
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};',
			array( 'px' ),
			array(
				'px' => array(
					'min' => 24,
					'max' => 96,
				),
			)
		);
		$this->mk_color( 'ss_arrow_color', esc_html__( 'Arrow color', 'mankai-crm' ), $arrows );
		$this->mk_background( 'ss_arrow', $arrows, esc_html__( 'Arrow background', 'mankai-crm' ) );
		$this->mk_border( 'ss_arrow', $arrows );
		$this->mk_radius( 'ss_arrow_radius', $arrows );
		$this->mk_color( 'ss_dot_color', esc_html__( 'Dot color', 'mankai-crm' ), $dot, 'background-color' );
		$this->mk_color(
			'ss_dot_color_active',
			esc_html__( 'Active dot color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-slider__dot--active::after, {{WRAPPER}} .mk-slider__dot[aria-current="true"]::after',
			'background-color'
		);
		$this->mk_typography( 'ss_pause', '{{WRAPPER}} .mk-slider__pause', esc_html__( 'Pause control typography', 'mankai-crm' ) );
		$this->mk_color( 'ss_pause_color', esc_html__( 'Pause control color', 'mankai-crm' ), '{{WRAPPER}} .mk-slider__pause' );
		$this->mk_end_section();
	}

	/**
	 * Renders published offerings in the sessions slider.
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
					'count'      => $settings['count'] ?? 6,
					'featured'   => $settings['featured'] ?? '',
					'type'       => $settings['type'] ?? '',
					'show_price' => $settings['show_price'] ?? 'yes',
					'layout'     => 'slider',
				)
			)
		);
		$this->render_close();
	}
}
