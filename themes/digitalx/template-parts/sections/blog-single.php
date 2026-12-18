<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	while ( have_posts() ) :
		the_post();

		$post_id      = get_the_ID();
		$post_title   = get_the_title();
		$permalink    = get_permalink( $post_id );
		$share_label  = trim( (string) digitalx_get_option( 'blog_share_label' ) );
		$copied_label = trim( (string) digitalx_get_option( 'blog_copied_label' ) );

		$note_code = trim( (string) get_field( 'blog_note_code', $post_id ) );
		$excerpt   = trim( (string) get_field( 'blog_excerpt', $post_id ) );
		$read_time = function_exists( 'digitalx_get_blog_read_time' ) ? digitalx_get_blog_read_time( $post_id ) : '';
		$post_date = get_the_date( 'd.m.Y', $post_id );
		$post_iso  = get_the_date( 'c', $post_id );

		$terms    = get_the_terms( $post_id, 'dx_blog_cat' );
		$category = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : '';

		$meta_items = array();
		if ( ! empty( $note_code ) ) {
			$meta_items[] = esc_html( $note_code );
		}
		if ( ! empty( $post_date ) ) {
			$meta_items[] = sprintf(
				'<time datetime="%s">%s</time>',
				esc_attr( $post_iso ),
				esc_html( $post_date )
			);
		}
		if ( ! empty( $read_time ) ) {
			$meta_items[] = esc_html( $read_time );
		}

		$thumb_id  = get_post_thumbnail_id( $post_id );
		$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'full' ) : '';
		$thumb_alt = $thumb_id ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';

		$encoded_url   = rawurlencode( $permalink );
		$encoded_title = rawurlencode( $post_title );
		$share_links   = array(
			'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $encoded_url,
			'telegram' => 'https://t.me/share/url?url=' . $encoded_url . '&text=' . $encoded_title,
			'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url,
		);
?>

<article class="blog-single">
	<div class="container blog-single__inner">
		<div class="blog-single__head">
			<?php
				if ( function_exists( 'yoast_breadcrumb' ) ) {
					yoast_breadcrumb( '<nav class="blog-single__breadcrumbs caption" aria-label="Breadcrumb">', '</nav>' );
				}
			?>

			<?php if ( ! empty( $category ) || ! empty( $meta_items ) ) : ?>
				<div class="blog-single__meta">
					<?php if ( ! empty( $category ) ) : ?>
						<span class="card-tag overline"><?php echo esc_html( $category ); ?></span>
					<?php endif; ?>

					<?php if ( ! empty( $meta_items ) ) : ?>
						<span class="blog-single__meta-info caption">
							<?php echo wp_kses( implode( ' · ', $meta_items ), array( 'time' => array( 'datetime' => array() ) ) ); ?>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<h1 class="blog-single__title display-h1"><?php echo esc_html( $post_title ); ?></h1>

			<?php if ( ! empty( $excerpt ) ) : ?>
				<p class="blog-single__lead body-lg"><?php echo esc_html( $excerpt ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $thumb_url ) ) : ?>
			<div class="blog-single__cover">
				<img
					src="<?php echo esc_url( $thumb_url ); ?>"
					alt="<?php echo esc_attr( ! empty( $thumb_alt ) ? $thumb_alt : $post_title ); ?>"
					width="1440"
					height="640"
					fetchpriority="high"
					decoding="async"
				>
			</div>
		<?php endif; ?>

		<div class="blog-single__layout">
			<aside class="blog-single__aside">
				<div class="blog-single__share">
					<?php if ( ! empty( $share_label ) ) : ?>
						<span class="blog-single__share-label overline"><?php echo esc_html( $share_label ); ?></span>
					<?php endif; ?>

					<div class="blog-single__share-list">
						<a
							class="blog-single__share-btn"
							href="<?php echo esc_url( $share_links['linkedin'] ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="LinkedIn"
						>
							<svg width="32" height="32" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-linkedin' ); ?>"></use>
							</svg>
						</a>

						<button
							class="blog-single__share-btn"
							type="button"
							data-copy-link="<?php echo esc_url( $permalink ); ?>"
							data-copy-label="<?php echo esc_attr( $copied_label ); ?>"
							aria-label="Instagram"
						>
							<svg width="32" height="32" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-instagram' ); ?>"></use>
							</svg>
						</button>

						<a
							class="blog-single__share-btn"
							href="<?php echo esc_url( $share_links['telegram'] ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="Telegram"
						>
							<svg width="32" height="32" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-telegram' ); ?>"></use>
							</svg>
						</a>

						<a
							class="blog-single__share-btn"
							href="<?php echo esc_url( $share_links['facebook'] ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							aria-label="Facebook"
						>
							<svg width="32" height="32" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-facebook' ); ?>"></use>
							</svg>
						</a>
					</div>

					<span class="blog-single__share-feedback caption" data-copy-feedback aria-live="polite"></span>
				</div>
			</aside>

			<div class="blog-single__content">
				<?php the_content(); ?>
			</div>
		</div>
	</div>
</article>
<?php endwhile; ?>
