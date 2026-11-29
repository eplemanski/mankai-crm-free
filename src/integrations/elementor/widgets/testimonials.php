<?php
/**
 * Testimonials widget — centered pull-quote section from mankai_testimonial posts.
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
 * Grid or slider of published testimonials.
 */
class Mankai_Elementor_Widget_Testimonials extends Mankai_Elementor_Widget_Base {

	/**
	 * Returns the Elementor widget name for testimonials.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'mankai-testimonials';
	}

	/**
	 * Returns the translated title shown for the testimonials widget.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Testimonials', 'mankai-crm' );
	}

	/**
	 * Returns the Elementor icon class for the testimonials widget.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-testimonial';
	}

	/**
	 * Returns the script handles the testimonials widget depends on.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array_values( array_unique( array_merge( parent::get_script_depends(), array( 'mankai-website-nav' ) ) ) );
	}

	/**
	 * Registers the testimonials content, layout, and style controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_testimonial_content_controls();

		$this->register_style_controls();

		// Audit A2-15: the base class registers the Motion section, and its
		// settings are read back by motion_wrapper_attrs() at render time. Without
		// this call the panel never appeared and the read always came back empty.
		parent::register_controls();
	}

	/**
	 * Registers the Testimonials content section: heading text, count, layout and slider behaviour.
	 *
	 * @return void
	 */
	private function register_testimonial_content_controls() {
		$this->start_controls_section(
			'content',
			array(
				'label' => esc_html__( 'Testimonials', 'mankai-crm' ),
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

		$this->register_testimonial_layout_controls();
		$this->register_testimonial_slider_controls();
		$this->register_testimonial_slides_per_view_control();

		$this->end_controls_section();
	}

	/**
	 * Registers the responsive Columns control and the Layout switch (quotes or slider).
	 *
	 * @return void
	 */
	private function register_testimonial_layout_controls() {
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

		/*
		 * Audit A2-14. The renderer supports a slider layout and read
		 * $settings['layout'] for it, but no control existed - so the widget
		 * could never be switched out of quotes mode from the panel.
		 */
		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'mankai-crm' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'quotes' => esc_html__( 'Quotes', 'mankai-crm' ),
					'slider' => esc_html__( 'Slider', 'mankai-crm' ),
				),
				'default' => 'quotes',
			)
		);
	}

	/**
	 * Registers the slider-only controls: autoplay, its interval, arrows and dots.
	 *
	 * @return void
	 */
	private function register_testimonial_slider_controls() {
		/*
		 * Slider behaviour. Every default repeats what the renderer already
		 * did for a slider — autoplay on at 6000ms, arrows and dots shown —
		 * so turning the Layout to Slider produces exactly the markup it
		 * produced before these four controls existed.
		 */
		$this->add_control(
			'autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'slider' ),
			)
		);

		$this->add_control(
			'autoplay_ms',
			array(
				'label'       => esc_html__( 'Autoplay interval (ms)', 'mankai-crm' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 1500,
				'max'         => 20000,
				'step'        => 500,
				'default'     => 6000,
				'description' => esc_html__( 'A pause control is always printed under the dots while autoplay is on.', 'mankai-crm' ),
				'condition'   => array(
					'layout'   => 'slider',
					'autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_arrows',
			array(
				'label'        => esc_html__( 'Arrows', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'slider' ),
			)
		);

		$this->add_control(
			'show_dots',
			array(
				'label'        => esc_html__( 'Dots', 'mankai-crm' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'slider' ),
			)
		);
	}

	/**
	 * Registers the responsive Slides per view control, which is pure CSS.
	 *
	 * @return void
	 */
	private function register_testimonial_slides_per_view_control() {
		/*
		 * Slides per view is pure CSS: an empty value leaves the sheet's own
		 * three-across basis alone, so an untouched slider is unchanged.
		 */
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

				/*
				 * 1rem is the quotes slider's own track gap
				 * (website/index.css, `.mk-quotes--slider .mk-slider__track`),
				 * so the track keeps adding up exactly at any count.
				 */
				'selectors' => array(
					'{{WRAPPER}} .mk-slider__slide' => 'flex: 0 0 calc((100% - (({{VALUE}} - 1) * 1rem)) / {{VALUE}}); min-width: 0; max-width: none;',
				),
				'condition' => array( 'layout' => 'slider' ),
			)
		);
	}

	/**
	 * Every visual part of the section, the card and the slider chrome.
	 *
	 * @return void
	 */
	protected function register_style_controls() {
		$card   = '{{WRAPPER}} .mk-testimonial-card';
		$arrows = '{{WRAPPER}} .mk-slider__btn';
		$dot    = '{{WRAPPER}} .mk-slider__dot::after';
		$pause  = '{{WRAPPER}} .mk-slider__pause';

		$this->register_head_style_controls();
		$this->register_card_style_controls( $card );
		$this->register_star_style_controls();
		$this->register_quote_style_controls();
		$this->register_author_style_controls();
		$this->register_avatar_style_controls();
		$this->register_arrow_style_controls( $arrows );
		$this->register_dot_style_controls( $dot );
		$this->register_pause_style_controls( $pause );
	}

	/**
	 * Registers the Section head style section: alignment, eyebrow, heading and lede.
	 *
	 * @return void
	 */
	private function register_head_style_controls() {
		// ── Section head ────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_head', esc_html__( 'Section head', 'mankai-crm' ) );
		$this->mk_align( 'ts_head_align', esc_html__( 'Alignment', 'mankai-crm' ), '{{WRAPPER}} .mk-sechead' );
		$this->add_control(
			'ts_eyebrow_heading',
			array(
				'label'     => esc_html__( 'Eyebrow', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->mk_text( 'ts_eyebrow', '{{WRAPPER}} .mk-sechead__eyebrow' );
		$this->add_control(
			'ts_heading_heading',
			array(
				'label'     => esc_html__( 'Heading', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->mk_text( 'ts_heading', '{{WRAPPER}} .mk-sechead__title' );
		$this->add_control(
			'ts_lede_heading',
			array(
				'label'     => esc_html__( 'Lede', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->mk_text( 'ts_lede', '{{WRAPPER}} .mk-sechead__lede' );
		$this->mk_end_section();
	}

	/**
	 * Registers the Card style section: surface, text alignment and the gap between cards.
	 *
	 * @param string $card Selector for the testimonial card.
	 * @return void
	 */
	private function register_card_style_controls( $card ) {
		// ── Card ────────────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_card', esc_html__( 'Card', 'mankai-crm' ) );
		$this->mk_surface( 'ts_card', $card );
		$this->mk_align( 'ts_card_align', esc_html__( 'Text alignment', 'mankai-crm' ), $card );
		$this->mk_slider(
			'ts_grid_gap',
			esc_html__( 'Gap', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonials-grid, {{WRAPPER}} .mk-quotes__stack, {{WRAPPER}} .mk-quotes__portraits, {{WRAPPER}} .mk-slider__track',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Stars style section: filled and empty colours, size and spacing.
	 *
	 * @return void
	 */
	private function register_star_style_controls() {
		// ── Stars ───────────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_stars', esc_html__( 'Stars', 'mankai-crm' ) );
		$this->mk_color(
			'ts_star_color',
			esc_html__( 'Filled color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__star--filled'
		);
		$this->mk_color(
			'ts_star_empty_color',
			esc_html__( 'Empty color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__star'
		);
		$this->mk_slider(
			'ts_star_size',
			esc_html__( 'Size', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__star',
			'font-size: {{SIZE}}{{UNIT}};',
			array( 'px', 'em' ),
			array(
				'px' => array(
					'min' => 8,
					'max' => 48,
				),
				'em' => array(
					'min'  => 0.5,
					'max'  => 4,
					'step' => 0.1,
				),
			)
		);
		$this->mk_slider(
			'ts_stars_spacing',
			esc_html__( 'Space below', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__stars',
			'margin-bottom: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Quote style section: quote text and the quote mark colour.
	 *
	 * @return void
	 */
	private function register_quote_style_controls() {
		// ── Quote ───────────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_quote', esc_html_x( 'Quote', 'testimonial: the quote text', 'mankai-crm' ) );
		$this->mk_text( 'ts_quote', '{{WRAPPER}} .mk-testimonial-card__quote' );
		$this->mk_color(
			'ts_quote_mark_color',
			esc_html__( 'Quote mark color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-quote__mark'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Author style section: name, role and the space above the footer.
	 *
	 * @return void
	 */
	private function register_author_style_controls() {
		// ── Author ──────────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_author', esc_html__( 'Author', 'mankai-crm' ) );
		$this->add_control(
			'ts_name_heading',
			array(
				'label' => esc_html__( 'Name', 'mankai-crm' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);
		$this->mk_text( 'ts_name', '{{WRAPPER}} .mk-testimonial-card__name', false );
		$this->add_control(
			'ts_role_heading',
			array(
				'label'     => esc_html__( 'Role', 'mankai-crm' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->mk_text( 'ts_role', '{{WRAPPER}} .mk-testimonial-card__subtitle', false );
		$this->mk_slider(
			'ts_footer_spacing',
			esc_html__( 'Space above', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__footer',
			'margin-top: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the Avatar style section: size, radius and border.
	 *
	 * @return void
	 */
	private function register_avatar_style_controls() {
		// ── Avatar ──────────────────────────────────────────────────────
		$this->mk_style_section( 'ts_style_avatar', esc_html__( 'Avatar', 'mankai-crm' ) );
		$this->mk_slider(
			'ts_avatar_size',
			esc_html__( 'Size', 'mankai-crm' ),
			'{{WRAPPER}} .mk-testimonial-card__avatar',
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; object-fit: cover;',
			array( 'px', 'rem' ),
			array(
				'px'  => array(
					'min' => 24,
					'max' => 160,
				),
				'rem' => array(
					'min'  => 1.5,
					'max'  => 10,
					'step' => 0.1,
				),
			)
		);
		$this->mk_radius( 'ts_avatar_radius', '{{WRAPPER}} .mk-testimonial-card__avatar' );
		$this->mk_border( 'ts_avatar', '{{WRAPPER}} .mk-testimonial-card__avatar' );
		$this->mk_end_section();
	}

	/**
	 * Registers the slider Arrows style section, shown only for the slider layout with arrows on.
	 *
	 * @param string $arrows Selector for the slider arrow buttons.
	 * @return void
	 */
	private function register_arrow_style_controls( $arrows ) {
		// ── Arrows ──────────────────────────────────────────────────────
		$this->mk_style_section(
			'ts_style_arrows',
			esc_html__( 'Arrows', 'mankai-crm' ),
			array(
				'condition' => array(
					'layout'      => 'slider',
					'show_arrows' => 'yes',
				),
			)
		);
		$this->mk_slider(
			'ts_arrow_box',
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
		$this->mk_slider(
			'ts_arrow_icon',
			esc_html__( 'Icon size', 'mankai-crm' ),
			$arrows . ' svg',
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			array( 'px' ),
			array(
				'px' => array(
					'min' => 8,
					'max' => 48,
				),
			)
		);
		$this->mk_color( 'ts_arrow_color', esc_html__( 'Icon color', 'mankai-crm' ), $arrows );
		$this->mk_background( 'ts_arrow', $arrows );
		$this->mk_border( 'ts_arrow', $arrows );
		$this->mk_radius( 'ts_arrow_radius', $arrows );
		$this->mk_color( 'ts_arrow_color_hover', esc_html__( 'Hover icon color', 'mankai-crm' ), $arrows . ':hover' );
		$this->mk_color(
			'ts_arrow_bg_hover',
			esc_html__( 'Hover background', 'mankai-crm' ),
			$arrows . ':hover',
			'background-color'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the slider Dots style section, shown only for the slider layout with dots on.
	 *
	 * @param string $dot Selector for the dot indicator.
	 * @return void
	 */
	private function register_dot_style_controls( $dot ) {
		// ── Dots ────────────────────────────────────────────────────────
		$this->mk_style_section(
			'ts_style_dots',
			esc_html__( 'Dots', 'mankai-crm' ),
			array(
				'condition' => array(
					'layout'    => 'slider',
					'show_dots' => 'yes',
				),
			)
		);
		$this->mk_slider(
			'ts_dot_size',
			esc_html__( 'Dot size', 'mankai-crm' ),
			$dot,
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			array( 'px' ),
			array(
				'px' => array(
					'min' => 4,
					'max' => 24,
				),
			)
		);
		$this->mk_color( 'ts_dot_color', esc_html__( 'Color', 'mankai-crm' ), $dot, 'background-color' );
		$this->mk_color(
			'ts_dot_color_active',
			esc_html__( 'Active color', 'mankai-crm' ),
			'{{WRAPPER}} .mk-slider__dot--active::after, {{WRAPPER}} .mk-slider__dot[aria-current="true"]::after',
			'background-color'
		);
		$this->mk_slider(
			'ts_dots_gap',
			esc_html__( 'Gap', 'mankai-crm' ),
			'{{WRAPPER}} .mk-slider__dots',
			'gap: {{SIZE}}{{UNIT}};'
		);
		$this->mk_end_section();
	}

	/**
	 * Registers the slider Pause control style section, shown only while autoplay is on.
	 *
	 * @param string $pause Selector for the pause button.
	 * @return void
	 */
	private function register_pause_style_controls( $pause ) {
		// ── Pause control ───────────────────────────────────────────────
		$this->mk_style_section(
			'ts_style_pause',
			esc_html__( 'Pause control', 'mankai-crm' ),
			array(
				'condition' => array(
					'layout'   => 'slider',
					'autoplay' => 'yes',
				),
			)
		);
		$this->mk_typography( 'ts_pause', $pause );
		$this->mk_color( 'ts_pause_color', esc_html__( 'Color', 'mankai-crm' ), $pause );
		$this->mk_background( 'ts_pause', $pause );
		$this->mk_border( 'ts_pause', $pause );
		$this->mk_radius( 'ts_pause_radius', $pause );
		$this->mk_dimensions( 'ts_pause_padding', $pause, 'padding' );
		$this->mk_color( 'ts_pause_color_hover', esc_html__( 'Hover color', 'mankai-crm' ), $pause . ':hover' );
		$this->mk_end_section();
	}

	/**
	 * Renders published testimonials as a quote grid or slider.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! function_exists( 'mankai_website_render_testimonials' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$layout = ( isset( $settings['layout'] ) && 'slider' === $settings['layout'] ) ? 'slider' : 'quotes';

		$this->render_open();
		mankai_elementor_print_html(
			mankai_website_render_testimonials(
				array(
					'count'          => $settings['count'] ?? 6,
					'columns'        => $settings['columns'] ?? 3,
					'columns_tablet' => $settings['columns_tablet'] ?? '',
					'columns_mobile' => $settings['columns_mobile'] ?? '',
					'featured'       => $settings['featured'] ?? '',
					'heading'        => $settings['heading'] ?? '',
					'eyebrow'        => $settings['eyebrow'] ?? '',
					'lede'           => $settings['lede'] ?? '',
					'layout'         => $layout,
					'show_avatar'    => true,
					'autoplay'       => ( ! isset( $settings['autoplay'] ) || 'yes' === $settings['autoplay'] ),
					'autoplay_ms'    => isset( $settings['autoplay_ms'] ) ? absint( $settings['autoplay_ms'] ) : 6000,
					'show_arrows'    => ( ! isset( $settings['show_arrows'] ) || 'yes' === $settings['show_arrows'] ),
					'show_dots'      => ( ! isset( $settings['show_dots'] ) || 'yes' === $settings['show_dots'] ),
				)
			)
		);
		$this->render_close();
	}

	/**
	 * One centered pull-quote.
	 *
	 * @param int $post_id Testimonial ID.
	 * @return void
	 */
	protected function render_quote( $post_id ) {
		$post_id = absint( $post_id );
		$client  = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_mankai_client_name', true ) : '';
		$sub     = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_mankai_subtitle', true ) : '';
		$source  = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_mankai_source', true ) : '';
		$rating  = function_exists( 'get_post_meta' ) ? (int) get_post_meta( $post_id, '_mankai_rating', true ) : 5;
		$quote   = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_mankai_quote_text', true ) : '';
		$photo   = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $post_id, '_mankai_client_photo', true ) ) : 0;
		if ( $rating < 1 || $rating > 5 ) {
			$rating = 5;
		}
		if ( '' === $quote && function_exists( 'get_post_field' ) ) {
			$quote = (string) get_post_field( 'post_content', $post_id );
		}
		if ( '' === $client && function_exists( 'get_the_title' ) ) {
			$client = (string) get_the_title( $post_id );
		}

		echo '<figure class="mk-quote mk-testimonial-card">';
		/* translators: %d: star rating from 1 to 5. */
		echo '<div class="mk-quote__stars mk-testimonial-card__stars" aria-label="' . esc_attr( sprintf( __( '%d out of 5 stars', 'mankai-crm' ), $rating ) ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			echo '<span class="mk-testimonial-card__star' . ( $i <= $rating ? ' mk-testimonial-card__star--filled' : '' ) . '" aria-hidden="true">&#9733;</span>';
		}
		echo '</div>';

		echo '<blockquote class="mk-quote__text mk-testimonial-card__quote">';
		echo wp_kses_post( wpautop( $quote ) );
		echo '</blockquote>';

		echo '<figcaption class="mk-quote__who mk-testimonial-card__footer">';
		if ( $photo > 0 && function_exists( 'mankai_website_index_attachment_image' ) ) {
			$avatar = mankai_website_index_attachment_image(
				$photo,
				'mankai-avatar', // An image made before the rename keeps its mk-avatar file (mankai_website_index_size_name()).
				array(
					'alt'   => $client,
					'class' => 'mk-quote__photo mk-testimonial-card__avatar',
					'lcp'   => false,
				),
				'48px'
			);
			mankai_elementor_print_html( str_replace( 'loading="lazy"', 'loading="eager"', $avatar ) );
		}
		echo '<span class="mk-quote__by">';
		if ( '' !== $client ) {
			echo '<cite class="mk-quote__name mk-testimonial-card__client mk-testimonial-card__name">' . esc_html( $client ) . '</cite>';
		}
		if ( '' !== $sub ) {
			echo '<span class="mk-quote__meta mk-testimonial-card__subtitle">' . esc_html( $sub ) . '</span>';
		}
		if ( '' !== $source && 'manual' !== $source ) {
			$source_label = function_exists( 'mankai_website_testimonial_source_label' )
				? mankai_website_testimonial_source_label( $source )
				: ucfirst( $source );
			echo '<span class="mk-testimonial-card__source mk-testimonial-card__source--' . esc_attr( $source ) . '">' . esc_html( $source_label ) . '</span>';
		}
		$disclosure = function_exists( 'mankai_website_testimonial_disclosure_text' )
			? mankai_website_testimonial_disclosure_text( $post_id )
			: '';
		if ( '' !== $disclosure ) {
			echo '<span class="mk-testimonial-card__disclosure">' . esc_html( $disclosure ) . '</span>';
		}
		echo '</span>';
		echo '</figcaption>';
		echo '</figure>';
	}
}
