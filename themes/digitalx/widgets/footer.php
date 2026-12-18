<?php
$lang = digitalx_get_lang();

$desc      = (string) digitalx_get_option( 'footer_desc' );
$top_text  = (string) digitalx_get_option( 'footer_top_text' );
$copyright = (string) digitalx_get_option( 'site_copyright' );

$acf_socials = digitalx_get_option( 'site_socials', false );
$socials     = array();

if ( is_array( $acf_socials ) ) {
	foreach ( $acf_socials as $row ) {
		$icon_id  = (int) ( $row['icon'] ?? 0 );
		$icon_url = $icon_id ? wp_get_attachment_image_url( $icon_id, 'full' ) : '';
		$url      = (string) ( $row['url'] ?? '' );

		if ( empty( $icon_url ) || empty( $url ) ) {
			continue;
		}

		$alt = (string) get_post_meta( $icon_id, '_wp_attachment_image_alt', true );
		if ( empty( $alt ) ) {
			$alt = (string) get_the_title( $icon_id );
		}

		$socials[] = array(
			'icon_url' => $icon_url,
			'alt'      => $alt,
			'url'      => $url,
		);
	}
}

$acf_cols = digitalx_get_option( 'footer_columns', false );
$columns  = array();

if ( is_array( $acf_cols ) ) {
	foreach ( $acf_cols as $col ) {
		$title = (string) ( $col[ 'title_' . $lang ] ?? '' );
		$links = array();

		if ( ! empty( $col['links'] ) && is_array( $col['links'] ) ) {
			foreach ( $col['links'] as $link ) {
				$label = (string) ( $link[ 'label_' . $lang ] ?? '' );
				$url   = (string) ( $link[ 'url_' . $lang ] ?? '' );

				if ( empty( $label ) ) {
					continue;
				}

				$links[] = array(
					'label'       => $label,
					'url'         => $url,
					'is_external' => ! empty( $link['is_external'] ),
				);
			}
		}

		if ( empty( $title ) && empty( $links ) ) {
			continue;
		}

		$columns[] = array(
			'title' => $title,
			'links' => $links,
		);
	}
}
?>

<footer class="footer">
	<div class="container footer__inner">
		<div class="footer__top">
			<div class="footer__info">
				<?php if ( ! empty( $desc ) ) : ?>
					<p class="footer__desc heading-h5">
						<?php echo esc_html( $desc ); ?>
					</p>
				<?php endif; ?>

				<?php if ( ! empty( $socials ) ) : ?>
					<ul class="footer__socials">
						<?php foreach ( $socials as $social ) : ?>
							<li class="footer__social">
								<a
									class="footer__social-link"
									href="<?php echo esc_url( $social['url'] ); ?>"
									aria-label="<?php echo esc_attr( $social['alt'] ); ?>"
									target="_blank"
									rel="noopener noreferrer"
								>
									<img
										src="<?php echo esc_url( $social['icon_url'] ); ?>"
										alt="<?php echo esc_attr( $social['alt'] ); ?>"
										width="32"
										height="32"
										loading="lazy"
									>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $columns ) ) : ?>
				<div class="footer__cols">
					<?php foreach ( $columns as $col ) : ?>
						<div class="footer__col">
							<?php if ( ! empty( $col['title'] ) ) : ?>
								<div class="footer__col-title overline">
									<?php echo esc_html( $col['title'] ); ?>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $col['links'] ) ) : ?>
								<ul class="footer__list">
									<?php foreach ( $col['links'] as $link ) : ?>
										<li>
											<a
												class="footer__link body-sm"
												href="<?php echo esc_url( $link['url'] ); ?>"
												<?php if ( $link['is_external'] ) : ?>
													target="_blank"
													rel="noopener noreferrer"
												<?php endif; ?>
											>
												<span><?php echo esc_html( $link['label'] ); ?></span>
												<?php if ( $link['is_external'] ) : ?>
													<span class="footer__link-icon" aria-hidden="true">↗</span>
												<?php endif; ?>
											</a>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="footer__bar">
			<?php if ( ! empty( $copyright ) ) : ?>
				<p class="footer__copy caption">
					<?php echo esc_html( $copyright ); ?>
				</p>
			<?php endif; ?>

			<?php if ( ! empty( $top_text ) ) : ?>
				<button class="footer__top-btn body-sm" type="button" data-scroll-top>
					<span><?php echo esc_html( $top_text ); ?></span>
					<svg class="footer__top-icon" width="24" height="24" aria-hidden="true">
						<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-chevron-up' ); ?>"></use>
					</svg>
				</button>
			<?php endif; ?>
		</div>

		<div class="footer__brand" aria-hidden="true">
			digitalX
		</div>
	</div>
</footer>
