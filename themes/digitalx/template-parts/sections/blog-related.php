<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$current_id = get_the_ID();

	$query_args = array(
		'post_type'      => 'dx_blog',
		'post_status'    => 'publish',
		'posts_per_page' => 2,
		'post__not_in'   => $current_id ? array( $current_id ) : array(),
		'orderby'        => array(
			'menu_order' => 'ASC',
			'date'       => 'DESC',
		),
	);

	if ( function_exists( 'pll_current_language' ) ) {
		$current_lang = pll_current_language();
		if ( ! empty( $current_lang ) ) {
			$query_args['lang'] = $current_lang;
		}
	}

	$related_query = new WP_Query( $query_args );

	if ( ! $related_query->have_posts() ) {
		return;
	}

	$overline      = trim( (string) digitalx_get_option( 'blog_related_overline' ) );
	$title         = trim( (string) digitalx_get_option( 'blog_related_title' ) );
	$title_accent  = trim( (string) digitalx_get_option( 'blog_related_title_accent' ) );
	$btn_label     = trim( (string) digitalx_get_option( 'blog_related_btn_label' ) );
	$btn_url       = trim( (string) digitalx_get_option( 'blog_related_btn_url' ) );
	$default_link  = trim( (string) digitalx_get_option( 'blog_related_card_link' ) );
?>

<section class="blog-related">
	<div class="container blog-related__inner">
		<div class="section-head blog-related__head">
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

			<?php if ( ! empty( $btn_label ) ) : ?>
				<a
					class="blog-related__all label-btn"
					href="<?php echo esc_url( ! empty( $btn_url ) ? $btn_url : '#' ); ?>"
				>
					<span><?php echo esc_html( $btn_label ); ?></span>
					<svg class="blog-related__all-icon" width="16" height="16" aria-hidden="true">
						<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
					</svg>
				</a>
			<?php endif; ?>
		</div>

		<div class="blog-related__grid">
			<?php
			while ( $related_query->have_posts() ) :
				$related_query->the_post();

				$post_id    = get_the_ID();
				$post_title = get_the_title();
				$permalink  = get_permalink( $post_id );
				$excerpt    = trim( (string) get_field( 'blog_excerpt', $post_id ) );
				$link_label = trim( (string) get_field( 'blog_read_more_label', $post_id ) );

				if ( empty( $link_label ) ) {
					$link_label = ! empty( $default_link ) ? $default_link : 'Читать заметку';
				}

				$terms    = get_the_terms( $post_id, 'dx_blog_cat' );
				$category = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : '';

				$thumb_id  = get_post_thumbnail_id( $post_id );
				$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'large' ) : '';
				$thumb_alt = $thumb_id ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';
				?>
				<article class="blog-related__card">
					<?php if ( ! empty( $thumb_url ) ) : ?>
						<div class="blog-related__card-media">
							<img
								src="<?php echo esc_url( $thumb_url ); ?>"
								alt="<?php echo esc_attr( ! empty( $thumb_alt ) ? $thumb_alt : $post_title ); ?>"
								loading="lazy"
								height="200"
								width="240"
							>
						</div>
					<?php endif; ?>

					<div class="blog-related__card-body">
						<?php if ( ! empty( $category ) ) : ?>
							<div class="blog-related__card-top">
								<span class="card-tag overline"><?php echo esc_html( $category ); ?></span>
							</div>
						<?php endif; ?>

						<h3 class="blog-related__card-title heading-h4"><?php echo esc_html( $post_title ); ?></h3>

						<?php if ( ! empty( $excerpt ) ) : ?>
							<p class="blog-related__card-desc body-sm"><?php echo esc_html( $excerpt ); ?></p>
						<?php endif; ?>

						<div class="blog-related__card-footer">
							<a class="blog-related__card-link label-link" href="<?php echo esc_url( $permalink ); ?>">
								<span><?php echo esc_html( $link_label ); ?></span>
								<svg class="blog-related__card-arrow" width="16" height="16" aria-hidden="true">
									<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-right' ); ?>"></use>
								</svg>
							</a>
						</div>
					</div>
				</article>
			<?php endwhile; ?>
			<?php wp_reset_postdata(); ?>
		</div>
	</div>
</section>
