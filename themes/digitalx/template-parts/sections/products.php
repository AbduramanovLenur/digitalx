<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id          = ltrim( trim( (string) get_field( 'products_anchor_id' ) ), '#' );
	$overline           = (string) get_field( 'products_overline' );
	$title              = (string) get_field( 'products_title' );
	$title_accent       = (string) get_field( 'products_title_accent' );
	$default_link_label = (string) get_field( 'products_default_link_label' );
	$selected_ids       = get_field( 'products_items' );

	$query_args = array(
		'post_type'      => 'dx_product',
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

	$products_query = new WP_Query( $query_args );

	if ( ! $products_query->have_posts() && empty( $title ) && empty( $title_accent ) ) {
		return;
	}

	$total_slides  = (int) $products_query->post_count;
	$total_display = str_pad( (string) max( $total_slides, 1 ), 2, '0', STR_PAD_LEFT );
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="products" data-section-slider>
	<div class="container section-inner">
		<div class="section-head products__head">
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
					<div class="section-head__counter label-nav" data-slider-counter aria-live="polite">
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

		<?php if ( $products_query->have_posts() ) : ?>
			<div class="products__slider swiper" data-slider-container>
				<div class="products__wrapper swiper-wrapper">
					<?php
					$slide_index = 0;
					while ( $products_query->have_posts() ) :
						$products_query->the_post();
						$slide_index++;

						$post_id     = get_the_ID();
						$post_title  = get_the_title();
						$meta_code   = trim( (string) get_field( 'product_meta_code', $post_id ) );
						$badge       = trim( (string) get_field( 'product_badge', $post_id ) );
						$description = trim( (string) get_field( 'product_description', $post_id ) );
						$specs       = get_field( 'product_specs', $post_id );
						$link_label  = trim( (string) get_field( 'product_link_label', $post_id ) );
						$link_url    = trim( (string) get_field( 'product_link_url', $post_id ) );
						$is_external = (bool) get_field( 'product_link_external', $post_id );

						if ( empty( $meta_code ) ) {
							$meta_code = sprintf( 'CF-%02d / %s', $slide_index, mb_strtoupper( $post_title ) );
						}

						if ( empty( $link_label ) ) {
							$link_label = $default_link_label;
						}

						$terms    = get_the_terms( $post_id, 'dx_product_cat' );
						$category = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : '';

						$thumb_id  = get_post_thumbnail_id( $post_id );
						$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'large' ) : '';
						$thumb_alt = $thumb_id ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
						?>
						<div class="products__slide swiper-slide">
							<article class="products__card">
								<div class="products__card-top">
									<span class="products__card-code overline"><?php echo esc_html( $meta_code ); ?></span>

									<?php if ( ! empty( $badge ) ) : ?>
										<span class="products__card-badge caption"><?php echo esc_html( $badge ); ?></span>
									<?php endif; ?>
								</div>

								<?php if ( ! empty( $thumb_url ) ) : ?>
									<div class="products__card-media">
										<img
											src="<?php echo esc_url( $thumb_url ); ?>"
											alt="<?php echo esc_attr( ! empty( $thumb_alt ) ? $thumb_alt : $post_title ); ?>"
											loading="lazy"
											height="360"
											width="558"
										>
									</div>
								<?php endif; ?>

								<div class="products__card-body">
									<div class="products__card-head">
										<h3 class="products__card-title heading-h3"><?php echo esc_html( $post_title ); ?></h3>

										<?php if ( ! empty( $category ) ) : ?>
											<span class="card-tag overline"><?php echo esc_html( $category ); ?></span>
										<?php endif; ?>
									</div>

									<?php if ( ! empty( $description ) ) : ?>
										<p class="products__card-desc body-lg"><?php echo esc_html( $description ); ?></p>
									<?php endif; ?>

									<?php if ( ! empty( $specs ) && is_array( $specs ) ) : ?>
										<dl class="products__specs">
											<?php foreach ( $specs as $spec ) : ?>
												<?php
												$spec_label = trim( (string) ( $spec['label'] ?? '' ) );
												$spec_value = trim( (string) ( $spec['value'] ?? '' ) );
												?>
												<?php if ( ! empty( $spec_label ) || ! empty( $spec_value ) ) : ?>
													<div class="products__spec">
														<dt class="products__spec-label body-md"><?php echo esc_html( $spec_label ); ?></dt>
														<dd class="products__spec-value body-md"><?php echo esc_html( $spec_value ); ?></dd>
													</div>
												<?php endif; ?>
											<?php endforeach; ?>
										</dl>
									<?php endif; ?>

									<?php if ( ! empty( $link_label ) ) : ?>
										<div class="products__card-footer">
											<?php if ( ! empty( $link_url ) ) : ?>
												<a
													class="products__card-link label-link"
													href="<?php echo esc_url( $link_url ); ?>"
													<?php echo $is_external ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
												>
													<span><?php echo esc_html( $link_label ); ?></span>
													<svg class="products__card-arrow" width="16" height="16" aria-hidden="true">
														<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
													</svg>
												</a>
											<?php else : ?>
												<span class="products__card-link products__card-link--static label-link">
													<span><?php echo esc_html( $link_label ); ?></span>
													<svg class="products__card-arrow" width="16" height="16" aria-hidden="true">
														<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
													</svg>
												</span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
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
