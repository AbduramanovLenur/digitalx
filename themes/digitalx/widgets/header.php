<?php
$lang = digitalx_get_lang();

$logo_id  = (int) digitalx_get_option( 'header_logo', false );
$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';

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

$languages    = array();
$current_lang = strtoupper( $lang );

if ( function_exists( 'pll_the_languages' ) ) {
	$pll_langs = pll_the_languages( array( 'raw' => 1 ) );
	if ( is_array( $pll_langs ) ) {
		foreach ( $pll_langs as $item ) {
			$code = strtoupper( (string) ( $item['slug'] ?? '' ) );
			if ( ! empty( $item['current_lang'] ) ) {
				$current_lang = $code;
			}
			$languages[] = array(
				'code'    => $code,
				'url'     => (string) ( $item['url'] ?? '' ),
				'current' => ! empty( $item['current_lang'] ),
			);
		}
	}
}
?>

<header class="header" data-header>
	<div class="container header__inner">
		<?php if ( $logo_url ) : ?>
			<a
				class="header__logo"
				href="<?php echo esc_url( function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' ) ); ?>"
				aria-label="<?php esc_attr_e( 'DigitalX — На главную', 'digitalx' ); ?>"
			>
				<img
					src="<?php echo esc_url( $logo_url ); ?>"
					alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"
					width="97"
					height="44"
					loading="eager"
				>
			</a>
		<?php endif; ?>

		<?php if ( ! empty( $nav_items ) ) : ?>
			<nav
				class="header__nav"
				aria-label="<?php esc_attr_e( 'Основная навигация', 'digitalx' ); ?>"
			>
				<ul class="header__menu">
					<?php foreach ( $nav_items as $item ) : ?>
						<li class="header__menu-item">
							<a
								class="header__menu-link label-nav"
								href="<?php echo esc_url( $item['url'] ); ?>"
							>
								<?php if ( ! empty( $item['index'] ) ) : ?>
									<span class="header__menu-index">
										<?php echo esc_html( $item['index'] ); ?>
									</span>
								<?php endif; ?>
								<span class="header__menu-text">
									<?php echo esc_html( $item['label'] ); ?>
								</span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<div class="header__actions">
			<?php if ( ! empty( $languages ) ) : ?>
				<div class="header__lang" data-lang-switcher>
					<button
						class="header__lang-btn label-nav"
						type="button"
						data-lang-toggle
						aria-expanded="false"
						aria-haspopup="listbox"
					>
						<span>
							<?php echo esc_html( $current_lang ); ?>
						</span>
						<svg class="header__lang-icon" width="14" height="14" aria-hidden="true">
							<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-chevron-down' ); ?>"></use>
						</svg>
					</button>

					<ul class="header__lang-dropdown" role="listbox">
						<?php foreach ( $languages as $item ) : ?>
							<li>
								<a
									class="header__lang-option label-nav<?php echo $item['current'] ? ' is-active' : ''; ?>"
									href="<?php echo esc_url( $item['url'] ); ?>"
									hreflang="<?php echo esc_attr( strtolower( $item['code'] ) ); ?>"
									role="option"
									aria-selected="<?php echo $item['current'] ? 'true' : 'false'; ?>"
								>
									<?php echo esc_html( $item['code'] ); ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $cta_text ) ) : ?>
				<a class="header__cta label-btn" href="<?php echo esc_url( $cta_url ); ?>">
					<span><?php echo esc_html( $cta_text ); ?></span>
					<svg class="header__cta-icon" width="16" height="16" aria-hidden="true">
						<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
					</svg>
				</a>
			<?php endif; ?>

			<button
				class="header__burger"
				type="button"
				data-mobile-menu-open
				aria-expanded="false"
				aria-controls="mobile-menu"
				aria-label="<?php esc_attr_e( 'Открыть меню', 'digitalx' ); ?>"
			>
				<span></span>
				<span></span>
				<span></span>
			</button>
		</div>
	</div>
</header>
