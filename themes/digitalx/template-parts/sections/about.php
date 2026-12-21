<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id    = ltrim( trim( (string) get_field( 'about_anchor_id' ) ), '#' );
	$overline     = (string) get_field( 'about_overline' );
	$title        = (string) get_field( 'about_title' );
	$title_accent = (string) get_field( 'about_title_accent' );
	$subtitle     = (string) get_field( 'about_subtitle' );
	$acf_cards    = get_field( 'about_cards' );

	if ( empty( $title ) && empty( $title_accent ) && empty( $acf_cards ) ) {
		return;
	}
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="about">
	<div class="container about__inner section-inner">
		<div class="section-head">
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

			<?php if ( ! empty( $subtitle ) ) : ?>
				<p class="section-head__subtitle body-md">
					<?php echo esc_html( $subtitle ); ?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( is_array( $acf_cards ) && ! empty( $acf_cards ) ) : ?>
			<div class="about__grid">
				<?php foreach ( $acf_cards as $card ) : ?>
					<?php
						$icon_id    = (int) ( $card['icon'] ?? 0 );
						$icon_url   = $icon_id ? wp_get_attachment_image_url( $icon_id, 'full' ) : '';
						$decor_id   = (int) ( $card['decor'] ?? 0 );
						$decor_url  = $decor_id ? wp_get_attachment_image_url( $decor_id, 'full' ) : '';
						$tag        = (string) ( $card['tag'] ?? '' );
						$card_title = (string) ( $card['title'] ?? '' );
						$card_text  = (string) ( $card['text'] ?? '' );
						$link_label = (string) ( $card['link_label'] ?? '' );
						$link_url   = (string) ( $card['link_url'] ?? '' );
					?>
					<article class="about__card">
						<div class="about__card-head">
							<?php if ( $icon_url ) : ?>
								<span class="about__card-icon">
									<img
										src="<?php echo esc_url( $icon_url ); ?>"
										alt=""
										width="22"
										height="22"
										loading="lazy"
										aria-hidden="true"
									>
								</span>
							<?php endif; ?>

							<?php if ( ! empty( $tag ) ) : ?>
								<span class="about__card-tag overline">
									<?php echo esc_html( $tag ); ?>
								</span>
							<?php endif; ?>
						</div>

						<?php if ( ! empty( $card_title ) ) : ?>
							<h3 class="about__card-title heading-h4">
								<?php echo esc_html( $card_title ); ?>
							</h3>
						<?php endif; ?>

						<?php if ( ! empty( $card_text ) ) : ?>
							<p class="about__card-text body-lg">
								<?php echo esc_html( $card_text ); ?>
							</p>
						<?php endif; ?>

						<?php if ( ! empty( $link_label ) ) : ?>
							<a class="about__card-link label-link" href="<?php echo esc_url( $link_url ); ?>">
								<span><?php echo esc_html( $link_label ); ?></span>
								<svg class="about__card-arrow" width="16" height="16" aria-hidden="true">
									<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
								</svg>
							</a>
						<?php endif; ?>

						<?php if ( ! empty( $decor_url ) ) : ?>
							<img
								class="about__card-decor"
								src="<?php echo esc_url( $decor_url ); ?>"
								alt=""
								width="200"
								loading="lazy"
								aria-hidden="true"
							>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
