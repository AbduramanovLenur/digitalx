<?php
$lang = digitalx_get_lang();

$acf_nav   = digitalx_get_option( 'header_nav', false );
$nav_items = array();

if ( is_array( $acf_nav ) ) {
	foreach ( $acf_nav as $row ) {
		$label = (string) ( $row[ 'label_' . $lang ] ?? '' );
		$url   = (string) ( $row[ 'url_' . $lang ] ?? '' );

		if ( empty( $label ) ) {
			continue;
		}

		$nav_items[] = array(
			'index' => sprintf( '[%02d]', count( $nav_items ) + 1 ),
			'label' => $label,
			'url'   => $url,
		);
	}
}

$cta_text = (string) digitalx_get_option( 'header_cta_text' );
$cta_url  = (string) digitalx_get_option( 'header_cta_url' );

$languages = array();
if ( function_exists( 'pll_the_languages' ) ) {
	$pll_langs = pll_the_languages( array( 'raw' => 1 ) );
	if ( is_array( $pll_langs ) ) {
		foreach ( $pll_langs as $item ) {
			$languages[] = array(
				'code'    => strtoupper( (string) ( $item['slug'] ?? '' ) ),
				'url'     => (string) ( $item['url'] ?? '' ),
				'current' => ! empty( $item['current_lang'] ),
			);
		}
	}
}

$menu_title = (string) digitalx_get_option( 'header_mobile_title' );
$copyright  = (string) digitalx_get_option( 'site_copyright' );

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
?>

<div
	id="mobile-menu"
	class="mobile-menu"
	data-mobile-menu
	aria-hidden="true"
	role="dialog"
	aria-modal="true"
	aria-label="<?php echo esc_attr( $menu_title ); ?>"
>
	<div class="mobile-menu__wrap">
		<div class="container mobile-menu__body">
			<?php if ( ! empty( $menu_title ) ) : ?>
				<p class="mobile-menu__title overline"><?php echo esc_html( $menu_title ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $nav_items ) ) : ?>
				<nav class="mobile-menu__nav" aria-label="<?php echo esc_attr( $menu_title ); ?>">
					<ul class="mobile-menu__list">
						<?php foreach ( $nav_items as $item ) : ?>
							<li class="mobile-menu__item">
								<a class="mobile-menu__link" href="<?php echo esc_url( $item['url'] ); ?>">
									<span class="mobile-menu__link-main">
										<span class="mobile-menu__index overline"><?php echo esc_html( $item['index'] ); ?></span>
										<span class="mobile-menu__label heading-h2"><?php echo esc_html( $item['label'] ); ?></span>
									</span>
									<svg
										class="mobile-menu__arrow"
										width="20"
										height="20"
										aria-hidden="true"
									>
										<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
									</svg>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>

			<div class="mobile-menu__bottom">
				<?php if ( ! empty( $languages ) ) : ?>
					<div class="mobile-menu__langs">
						<?php foreach ( $languages as $item ) : ?>
							<a
								class="mobile-menu__lang label-nav<?php echo $item['current'] ? ' is-active' : ''; ?>"
								href="<?php echo esc_url( $item['url'] ); ?>"
								hreflang="<?php echo esc_attr( strtolower( $item['code'] ) ); ?>"
							>
								<?php echo esc_html( $item['code'] ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $cta_text ) ) : ?>
					<a class="mobile-menu__cta label-btn" href="<?php echo esc_url( $cta_url ); ?>">
						<span><?php echo esc_html( $cta_text ); ?></span>
						<svg class="mobile-menu__cta-icon" width="16" height="16" aria-hidden="true">
							<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
						</svg>
					</a>
				<?php endif; ?>

				<div class="mobile-menu__footer">
					<?php if ( ! empty( $socials ) ) : ?>
						<ul class="mobile-menu__socials">
							<?php foreach ( $socials as $social ) : ?>
								<li>
									<a
										class="mobile-menu__social"
										href="<?php echo esc_url( $social['url'] ); ?>"
										aria-label="<?php echo esc_attr( $social['alt'] ); ?>"
										target="_blank"
										rel="noopener noreferrer"
									>
										<img
											src="<?php echo esc_url( $social['icon_url'] ); ?>"
											alt="<?php echo esc_attr( $social['alt'] ); ?>"
											width="24"
											height="24"
											loading="lazy"
										>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<?php if ( ! empty( $copyright ) ) : ?>
						<p class="mobile-menu__copy caption">
							<?php echo esc_html( $copyright ); ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
