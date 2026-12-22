<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id    = ltrim( trim( (string) get_field( 'services_anchor_id' ) ), '#' );
	$overline     = (string) get_field( 'services_overline' );
	$title        = (string) get_field( 'services_title' );
	$title_accent = (string) get_field( 'services_title_accent' );
	$subtitle     = (string) get_field( 'services_subtitle' );
	$items        = get_field( 'services_items' );

	if ( empty( $title ) && empty( $title_accent ) && empty( $items ) ) {
		return;
	}
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="services">
	<div class="container services__inner section-inner">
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

		<?php if ( ! empty( $items ) && is_array( $items ) ) : ?>
			<div class="services__list" data-accordion>
				<?php foreach ( $items as $index => $item ) : ?>
					<?php
						$is_open     = 0 === $index;
						$panel_id    = 'services-panel-' . ( $index + 1 );
						$item_code   = sprintf( 'S-%02d', $index + 1 );
						$item_title  = (string) ( $item['title'] ?? '' );
						$item_tags   = (string) ( $item['tags'] ?? '' );
						$description = (string) ( $item['description'] ?? '' );
						$features    = ! empty( $item['features'] ) && is_array( $item['features'] ) ? $item['features'] : array();
						$cta_label   = (string) ( $item['cta_label'] ?? '' );
						$cta_url     = (string) ( $item['cta_url'] ?? '' );
						$image_id    = (int) ( $item['image'] ?? 0 );
						$image_url   = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';
						$image_alt   = $image_id ? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '';
					?>
					<article class="services__item<?php echo $is_open ? ' is-open' : ''; ?>" data-accordion-item>
						<button
							class="services__trigger"
							type="button"
							data-accordion-trigger
							aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>"
							aria-controls="<?php echo esc_attr( $panel_id ); ?>"
						>
							<span class="services__trigger-left">
								<span class="services__index overline"><?php echo esc_html( $item_code ); ?></span>
								<?php if ( ! empty( $item_title ) ) : ?>
									<span class="services__item-title heading-h3"><?php echo esc_html( $item_title ); ?></span>
								<?php endif; ?>
							</span>

							<span class="services__trigger-right">
								<?php if ( ! empty( $item_tags ) ) : ?>
									<span class="services__tags body-sm"><?php echo esc_html( $item_tags ); ?></span>
								<?php endif; ?>

								<span class="services__toggle" aria-hidden="true">
									<svg class="services__toggle-icon" width="20" height="20">
										<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-chevron-down' ); ?>"></use>
									</svg>
								</span>
							</span>
						</button>

						<div
							id="<?php echo esc_attr( $panel_id ); ?>"
							class="services__panel"
							role="region"
							aria-hidden="<?php echo $is_open ? 'false' : 'true'; ?>"
						>
							<div class="services__panel-inner">
								<div class="services__content">
									<div class="services__info">
										<?php if ( ! empty( $description ) ) : ?>
											<p class="services__desc body-lg"><?php echo esc_html( $description ); ?></p>
										<?php endif; ?>

										<?php if ( ! empty( $features ) ) : ?>
											<ul class="services__features">
												<?php foreach ( $features as $feature ) : ?>
													<?php $feature_text = (string) ( $feature['text'] ?? '' ); ?>
													<?php if ( ! empty( $feature_text ) ) : ?>
														<li class="services__feature body-md">
															<svg class="services__feature-icon" width="18" height="18" aria-hidden="true">
																<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-check' ); ?>"></use>
															</svg>
															<span><?php echo esc_html( $feature_text ); ?></span>
														</li>
													<?php endif; ?>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>

										<?php if ( ! empty( $cta_label ) ) : ?>
											<a class="services__cta label-btn" href="<?php echo esc_url( $cta_url ); ?>">
												<span><?php echo esc_html( $cta_label ); ?></span>
												<svg class="services__cta-icon" width="16" height="16" aria-hidden="true">
													<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
												</svg>
											</a>
										<?php endif; ?>
									</div>

									<?php if ( ! empty( $image_url ) ) : ?>
										<div class="services__media">
											<img
												src="<?php echo esc_url( $image_url ); ?>"
												alt="<?php echo esc_attr( ! empty( $image_alt ) ? $image_alt : $item_title ); ?>"
												loading="lazy"
												width="424"
												height="240"
											>
										</div>
									<?php endif; ?>
								</div>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
