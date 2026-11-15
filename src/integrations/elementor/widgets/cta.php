<?php
/**
 * Call-to-action widget.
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
 * Heading + button, optional identity CTA and background image.
 */
class Mankai_Elementor_Widget_Cta extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the call-to-action widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-cta';
	}

	/**
	 * Returns the translated call-to-action panel title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Call to Action', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the call-to-action widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-button';
	}

	/**
	 * Registers the Elementor controls for the call-to-action widget.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_cta_content_controls();

		$this->register_style_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Registers the Call to Action content section: text, button, identity switch, background and layout.
	 *
	 * @return void
	 */
	private function register_cta_content_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Call to Action', 'mankai-crm' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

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

		$this->register_cta_button_controls();

		$this->add_control(
			'background_image',
			array(
				'label'       => esc_html__( 'Background image', 'mankai-crm' ),
				'type'        => \Elementor\Controls_Manager::MEDIA,
				'media_types' => array( 'image' ),
				'default'     => array(
					'url' => '',
					'id'  => '',
				),
			)
		);

		/*
		 * Audit A2-14. The renderer read $settings['layout'] with no control.
		 * Options are the five ids in mankai_website_design_cta_ids() plus 'center',
		 * which is the fallback this widget has always used and stays the default
		 * so no existing CTA changes appearance.
		 */
		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'center'           => esc_html__( 'Center', 'mankai-crm' ),
					'closer-curve'     => esc_html__( 'Closer curve', 'mankai-crm' ),
					'split-panel'      => esc_html__( 'Split panel', 'mankai-crm' ),
					'inline-rule'      => esc_html__( 'Inline rule', 'mankai-crm' ),
					'photo-scrim'      => esc_html__( 'Photo scrim', 'mankai-crm' ),
					'boxed-invitation' => esc_html__( 'Boxed invitation', 'mankai-crm' ),
				),
				'default' => 'center',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Registers the button label, button URL and identity CTA controls.
	 *
	 * @return void
	 */
	private function register_cta_button_controls() {
		$this->add_control(
			'button_label',
			array(
				'label'   => esc_html__( 'Button label', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'button_url',
			array(
				'label'   => esc_html__( 'Button URL', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'default' => array(
					'url' => '',
				),
			)
		);

		$this->add_control(
			'use_identity_cta',
			array(
				'label'        => esc_html__( 'Use identity CTA', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
	}

	/**
	 * Band, box, the three text parts and the button.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$band   = '{{WRAPPER}} .mk-cta';
		$box    = '{{WRAPPER}} .mk-cta__box, {{WRAPPER}} .mk-cta__content';
		$button = '{{WRAPPER}} .mk-cta .mk-btn';
		$scrim  = '{{WRAPPER}} .mk-cta__bg::after';

		$this->mk_style_section( 'cta_style_band', esc_html__( 'Band', 'mankai-crm' ) );
		$this->mk_surface( 'cta_band', $band );
		$this->mk_align( 'cta_band_align', esc_html__( 'Alignment', 'mankai-crm' ), '{{WRAPPER}} .mk-cta__content' );
		$this->mk_slider(
			'cta_band_min_height',
			esc_html__( 'Minimum height', 'mankai-crm' ),
			$band,
			'min-height: {{SIZE}}{{UNIT}};',
			array( 'px', 'vh' ),
			array(
				'px' => array(
					'min' => 0,
					'max' => 900,
				),
				'vh' => array(
					'min' => 0,
					'max' => 100,
				),
			)
		);
		$this->mk_color( 'cta_scrim_color', esc_html__( 'Photo scrim', 'mankai-crm' ), $scrim, 'background-color' );
		$this->mk_end_section();

		$this->mk_style_section( 'cta_style_box', esc_html__( 'Content box', 'mankai-crm' ) );
		$this->mk_background( 'cta_box', $box );
		$this->mk_border( 'cta_box', $box );
		$this->mk_radius( 'cta_box_radius', $box );
		$this->mk_shadow( 'cta_box', $box );
		$this->mk_dimensions( 'cta_box_padding', $box, 'padding' );
		$this->mk_slider(
			'cta_box_max_width',
			esc_html__( 'Maximum width', 'mankai-crm' ),
			'{{WRAPPER}} .mk-cta__content',
			'max-width: {{SIZE}}{{UNIT}};',
			array( 'px', '%' ),
			array(
				'px' => array(
					'min' => 240,
					'max' => 1400,
				),
				'%'  => array(
					'min' => 20,
					'max' => 100,
				),
			)
		);
		$this->mk_end_section();

		$this->mk_style_section( 'cta_style_eyebrow', esc_html__( 'Eyebrow', 'mankai-crm' ) );
		$this->mk_text( 'cta_eyebrow', '{{WRAPPER}} .mk-cta__eyebrow' );
		$this->mk_end_section();

		$this->mk_style_section( 'cta_style_heading', esc_html__( 'Heading', 'mankai-crm' ) );
		$this->mk_text( 'cta_heading', '{{WRAPPER}} .mk-cta__heading' );
		$this->mk_end_section();

		$this->mk_style_section( 'cta_style_text', esc_html__( 'Text', 'mankai-crm' ) );
		$this->mk_text( 'cta_text', '{{WRAPPER}} .mk-cta__text, {{WRAPPER}} .mk-cta__text p' );
		$this->mk_end_section();

		$this->mk_style_section( 'cta_style_button', esc_html__( 'Button', 'mankai-crm' ) );
		$this->mk_typography( 'cta_button', $button );
		$this->start_controls_tabs( 'cta_button_tabs' );
		$this->start_controls_tab( 'cta_button_tab_normal', array( 'label' => esc_html__( 'Normal', 'mankai-crm' ) ) );
		$this->mk_color( 'cta_button_color', esc_html__( 'Color', 'mankai-crm' ), $button );
		$this->mk_color( 'cta_button_background', esc_html__( 'Background', 'mankai-crm' ), $button, 'background-color' );
		$this->end_controls_tab();
		$this->start_controls_tab( 'cta_button_tab_hover', array( 'label' => esc_html__( 'Hover', 'mankai-crm' ) ) );
		$this->mk_color( 'cta_button_color_hover', esc_html__( 'Color', 'mankai-crm' ), $button . ':hover' );
		$this->mk_color(
			'cta_button_background_hover',
			esc_html__( 'Background', 'mankai-crm' ),
			$button . ':hover',
			'background-color'
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->mk_border( 'cta_button', $button );
		$this->mk_radius( 'cta_button_radius', $button );
		$this->mk_dimensions( 'cta_button_padding', $button, 'padding' );
		$this->mk_slider(
			'cta_button_spacing',
			esc_html__( 'Space above', 'mankai-crm' ),
			$button,
			'margin-top: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Prints the call-to-action block from the widget settings.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_cta' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$label = isset( $settings['button_label'] ) ? (string) $settings['button_label'] : '';
		$url   = '';
		$ext   = false;
		$nof   = false;
		if ( isset( $settings['button_url'] ) ) {
			if ( is_array( $settings['button_url'] ) ) {
				$url = (string) ( $settings['button_url']['url'] ?? '' );
				$ext = ! empty( $settings['button_url']['is_external'] );
				$nof = ! empty( $settings['button_url']['nofollow'] );
			} else {
				$url = (string) $settings['button_url'];
			}
		}

		if ( ! empty( $settings['use_identity_cta'] ) && 'yes' === $settings['use_identity_cta'] ) {
			$url   = '';
			$label = '';
		}

		$image_id = 0;
		if ( isset( $settings['background_image'] ) && is_array( $settings['background_image'] ) ) {
			$image_id = absint( $settings['background_image']['id'] ?? 0 );
		}

		$layout = isset( $settings['layout'] ) ? (string) $settings['layout'] : 'center';
		if ( 'default' === $layout ) {
			$layout = 'center';
		}

		$this->render_open();
		mankai_elementor_print_html(
			mankai_website_render_cta(
				array(
					'eyebrow'            => $settings['eyebrow'] ?? '',
					'heading'            => $settings['heading'] ?? '',
					'button_label'       => $label,
					'button_url'         => $url,
					'layout'             => $layout,
					'image_id'           => $image_id,
					'button_is_external' => $ext,
					'button_nofollow'    => $nof,
				)
			)
		);
		$this->render_close();
	}
}
