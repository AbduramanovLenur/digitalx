<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id          = ltrim( trim( (string) get_field( 'blog_anchor_id' ) ), '#' );
	$overline           = (string) get_field( 'blog_overline' );
	$title              = (string) get_field( 'blog_title' );
	$title_accent       = (string) get_field( 'blog_title_accent' );
	$default_link_label = trim( (string) get_field( 'blog_default_link_label' ) );
	$selected_ids       = get_field( 'blog_items' );

	$query_args = array(
		'post_type'      => 'dx_blog',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
	);

	if ( ! empty( $selected_ids ) && is_array( $selected_ids ) ) {
		$selected_ids                 = array_map( 'intval', $selected_ids );
		$query_args['post__in']       = $selected_ids;
		$query_args['orderby']        = 'post__in';
		$query_args['posts_per_page'] = count( $selected_ids );
	} else {
		$query_args['orderby'] = array(
			'menu_order' => 'ASC',
			'date'       => 'DESC',
		);

		if ( function_exists( 'pll_current_language' ) ) {
			$current_lang = pll_current_language();
			if ( ! empty( $current_lang ) ) {
				$query_args['lang'] = $current_lang;
			}
		}
	}

	$blog_query = new WP_Query( $query_args );

	if ( ! $blog_query->have_posts() && empty( $title ) && empty( $title_accent ) ) {
		return;
	}

	$total_slides  = (int) $blog_query->post_count;
	$total_display = str_pad( (string) max( $total_slides, 1 ), 2, '0', STR_PAD_LEFT );
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="blog" data-section-slider>
	<div class="container section-inner">
		<div class="section-head blog__head">
			<div class="section-head__left">
				<?php if ( ! empty( $overline ) ) : ?>
					<p class="section-head__overline overline"><?php echo esc_html( $overline ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $title ) || ! empty( $title_accent ) ) : ?>
					<h2 class="section-head__title heading-h2">
						<?php echo esc_html( $title ); ?>
						<?php if ( ! empty( $title_accent ) ) : ?>
							<span><?php echo esc_html( $title_accent ); ?></span>
						<?php endif; ?>
					</h2>
				<?php endif; ?>
			</div>

			<?php if ( $total_slides > 0 ) : ?>
				<div class="section-head__controls">
					<div class="section-head__counter" data-slider-counter aria-live="polite">
						01 / <?php echo esc_html( $total_display ); ?>
					</div>

					<div class="section-head__nav">
						<button
							class="section-head__arrow"
							type="button"
							data-slider-prev
							aria-label="Предыдущий слайд"
						>
							<svg width="20" height="20" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-left' ); ?>"></use>
							</svg>
						</button>

						<button
							class="section-head__arrow"
							type="button"
							data-slider-next
							aria-label="Следующий слайд"
						>
							<svg width="20" height="20" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-right-lg' ); ?>"></use>
							</svg>
						</button>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( $blog_query->have_posts() ) : ?>
			<div class="blog__slider swiper" data-slider-container>
				<div class="blog__wrapper swiper-wrapper">
					<?php
						$slide_index = 0;
						while ( $blog_query->have_posts() ) :
							$blog_query->the_post();
							$slide_index++;

							$post_id    = get_the_ID();
							$post_title = get_the_title();
							$permalink  = get_permalink( $post_id );
							$note_code  = trim( (string) get_field( 'blog_note_code', $post_id ) );
							$excerpt    = trim( (string) get_field( 'blog_excerpt', $post_id ) );
							$link_label = trim( (string) get_field( 'blog_read_more_label', $post_id ) );

							if ( empty( $note_code ) ) {
								$note_code = sprintf( 'NOTE %02d', $slide_index );
							}

							if ( empty( $link_label ) ) {
								$link_label = ! empty( $default_link_label ) ? $default_link_label : 'Читать заметку';
							}

							$terms    = get_the_terms( $post_id, 'dx_blog_cat' );
							$category = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : '';

							$thumb_id  = get_post_thumbnail_id( $post_id );
							$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'large' ) : '';
							$thumb_alt = $thumb_id ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
						?>
						<div class="blog__slide swiper-slide">
							<article class="blog__card">
								<div class="blog__card-top">
									<?php if ( ! empty( $category ) ) : ?>
										<span class="card-tag overline"><?php echo esc_html( $category ); ?></span>
									<?php endif; ?>

									<span class="blog__card-code overline"><?php echo esc_html( $note_code ); ?></span>
								</div>

								<?php if ( ! empty( $thumb_url ) ) : ?>
									<div class="blog__card-media">
										<img
											src="<?php echo esc_url( $thumb_url ); ?>"
											alt="<?php echo esc_attr( ! empty( $thumb_alt ) ? $thumb_alt : $post_title ); ?>"
											loading="lazy"
											width="384"
											height="152"
										>
									</div>
								<?php endif; ?>

								<div class="blog__card-body">
									<h3 class="blog__card-title heading-h4"><?php echo esc_html( $post_title ); ?></h3>

									<?php if ( ! empty( $excerpt ) ) : ?>
										<p class="blog__card-desc body-md"><?php echo esc_html( $excerpt ); ?></p>
									<?php endif; ?>

									<div class="blog__card-footer">
										<a class="blog__card-link label-link" href="<?php echo esc_url( $permalink ); ?>">
											<span><?php echo esc_html( $link_label ); ?></span>
											<svg class="blog__card-arrow" width="16" height="16" aria-hidden="true">
												<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-right' ); ?>"></use>
											</svg>
										</a>
									</div>
								</div>
							</article>
						</div>
					<?php endwhile; ?>
				</div>
			</div>
			<?php wp_reset_postdata(); ?>
		<?php endif; ?>
	</div>
</section>
