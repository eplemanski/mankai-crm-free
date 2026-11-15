<?php
/**
 * Public Website shortcodes owned by the CRM.
 *
 * `[mankai_testimonials]` queries plugin-owned mankai_testimonial posts.
 * Theme CSS (and homepage do_shortcode calls) stay in the theme.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `[mankai_testimonials]` — layout, count, featured, columns match the theme tag.
 *
 * @param array<string,mixed>|string $atts Shortcode attributes.
 * @return string
 */
function mankai_website_shortcode_testimonials( $atts ) {
	$atts = shortcode_atts(
		array(
			'layout'   => 'grid',
			'count'    => 6,
			'featured' => 0,
			'columns'  => 3,
		),
		$atts,
		'mankai_testimonials'
	);

	$layout   = in_array( $atts['layout'], array( 'grid', 'slider' ), true ) ? $atts['layout'] : 'grid';
	$count    = absint( $atts['count'] ) ? absint( $atts['count'] ) : 6;
	$featured = (bool) $atts['featured'];
	$columns  = in_array( (int) $atts['columns'], array( 2, 3 ), true ) ? (int) $atts['columns'] : 3;

	$args = array(
		'post_type'      => 'mankai_testimonial',
		'posts_per_page' => $count,
		'post_status'    => 'publish',
		'orderby'        => 'date',
		'order'          => 'DESC',
	);

	if ( $featured ) {
		$args['meta_query'] = array(
			array(
				'key'     => '_mankai_featured',
				'value'   => '1',
				'compare' => '=',
			),
		);
	}

	$query = new WP_Query( $args );

	if ( ! $query->have_posts() ) {
		return '';
	}

	$render_card = function_exists( 'mankai_render_testimonial_card_markup' )
		? 'mankai_render_testimonial_card_markup'
		: 'mankai_website_render_testimonial_card_markup';

	ob_start();

	if ( 'slider' === $layout ) {
		?>
		<div class="mk-testimonials-slider mk-slider" data-mk-slider data-autoplay="6000">
			<div class="mk-slider__track">
				<?php
				while ( $query->have_posts() ) {
					$query->the_post();
					call_user_func( $render_card, true );
				}
				?>
			</div>
			<div class="mk-slider__controls">
				<button type="button" class="mk-slider__btn mk-slider__btn--prev" aria-label="<?php esc_attr_e( 'Previous', 'mankai-crm' ); ?>">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
				</button>
				<button type="button" class="mk-slider__btn mk-slider__btn--next" aria-label="<?php esc_attr_e( 'Next', 'mankai-crm' ); ?>">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
				</button>
			</div>
			<div class="mk-slider__dots"></div>
		</div>
		<?php
	} else {
		?>
		<div class="mk-testimonials-grid mk-testimonials-grid--cols-<?php echo (int) $columns; ?>">
			<?php
			while ( $query->have_posts() ) {
				$query->the_post();
				call_user_func( $render_card, false );
			}
			?>
		</div>
		<?php
	}

	wp_reset_postdata();
	return (string) ob_get_clean();
}
add_shortcode( 'mankai_testimonials', 'mankai_website_shortcode_testimonials' );

/**
 * Fallback card markup when the theme helper is not loaded.
 *
 * Same classes as the theme card so companion CSS still applies.
 *
 * @param bool $wrap_slide Whether to wrap the card in a slider slide.
 * @return void
 */
function mankai_website_render_testimonial_card_markup( $wrap_slide = false ) {
	$post_id      = get_the_ID();
	$client       = get_post_meta( $post_id, '_mankai_client_name', true );
	$sub          = get_post_meta( $post_id, '_mankai_subtitle', true );
	$source       = get_post_meta( $post_id, '_mankai_source', true );
	$rating       = (int) get_post_meta( $post_id, '_mankai_rating', true );
	$quote_text   = get_post_meta( $post_id, '_mankai_quote_text', true );
	$client_photo = get_post_meta( $post_id, '_mankai_client_photo', true );
	$photo_url    = $client_photo ? wp_get_attachment_image_url( absint( $client_photo ), 'thumbnail' ) : '';

	if ( $rating < 1 || $rating > 5 ) {
		$rating = 5;
	}

	if ( $wrap_slide ) {
		echo '<div class="mk-slider__slide">';
	}
	?>
	<div class="mk-testimonial-card">
		<div class="mk-testimonial-card__stars" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: star rating from 1 to 5. */ __( '%d out of 5 stars', 'mankai-crm' ), $rating ) ); ?>">
			<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
				<span class="mk-testimonial-card__star<?php echo $i <= $rating ? ' mk-testimonial-card__star--filled' : ''; ?>">&#9733;</span>
			<?php endfor; ?>
		</div>

		<blockquote class="mk-testimonial-card__quote">
			<?php echo $quote_text ? wp_kses_post( wpautop( $quote_text ) ) : wp_kses_post( get_the_content() ); ?>
		</blockquote>

		<?php if ( $photo_url || $client ) : ?>
			<div class="mk-testimonial-card__footer">
				<?php if ( $photo_url ) : ?>
					<img src="<?php echo esc_url( $photo_url ); ?>" alt="<?php echo esc_attr( (string) $client ); ?>" class="mk-testimonial-card__avatar" loading="lazy" />
				<?php endif; ?>
				<div class="mk-testimonial-card__info">
					<?php if ( $client ) : ?>
						<div class="mk-testimonial-card__client"><?php echo esc_html( (string) $client ); ?></div>
					<?php endif; ?>
					<?php if ( $sub ) : ?>
						<div class="mk-testimonial-card__subtitle"><?php echo esc_html( (string) $sub ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $source && 'manual' !== $source ) : ?>
			<span class="mk-testimonial-card__source mk-testimonial-card__source--<?php echo esc_attr( (string) $source ); ?>">
				<?php
				echo esc_html(
					function_exists( 'mankai_website_testimonial_source_label' )
						? mankai_website_testimonial_source_label( (string) $source )
						: ucfirst( (string) $source )
				);
				?>
			</span>
		<?php endif; ?>
		<?php
		$disclosure = function_exists( 'mankai_website_testimonial_disclosure_text' )
			? mankai_website_testimonial_disclosure_text( (int) $post_id )
			: '';
		if ( $disclosure ) :
			?>
			<span class="mk-testimonial-card__disclosure"><?php echo esc_html( $disclosure ); ?></span>
		<?php endif; ?>
	</div>
	<?php
	if ( $wrap_slide ) {
		echo '</div>';
	}
}
