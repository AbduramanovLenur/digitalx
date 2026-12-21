<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$post_id         = get_the_ID();
	$anchor_id       = trim( (string) get_field( 'hero_anchor_id', $post_id ) );
	$overline        = trim( (string) get_field( 'hero_overline', $post_id ) );
	$title_top       = trim( (string) get_field( 'hero_title_top', $post_id ) );
	$title_accent    = trim( (string) get_field( 'hero_title_accent', $post_id ) );
	$title_bottom    = trim( (string) get_field( 'hero_title_bottom', $post_id ) );
	$text            = trim( (string) get_field( 'hero_text', $post_id ) );
	$primary_label   = trim( (string) get_field( 'hero_primary_label', $post_id ) );
	$primary_url     = trim( (string) get_field( 'hero_primary_url', $post_id ) );
	$secondary_label = trim( (string) get_field( 'hero_secondary_label', $post_id ) );
	$secondary_url   = trim( (string) get_field( 'hero_secondary_url', $post_id ) );

	if (
		empty( $overline ) &&
		empty( $title_top ) &&
		empty( $title_accent ) &&
		empty( $title_bottom ) &&
		empty( $text ) &&
		empty( $primary_label ) &&
		empty( $secondary_label )
	) {
		return;
	}
?>
<section class="hero"<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?>>
	<div class="hero__bg" aria-hidden="true">
		<video
			class="hero__video"
			autoplay
			muted
			loop
			playsinline
			preload="auto"
			poster="<?php echo esc_url( DIGITALX_IMAGES . 'hero/hero-bg.webp' ); ?>"
			disablepictureinpicture
		>
			<source src="<?php echo esc_url( DIGITALX_VIDEOS . 'hero/hero-bg.webm' ); ?>" type="video/webm">
		</video>
	</div>

	<div class="container hero__inner">
		<div class="hero__content">
			<?php if ( ! empty( $overline ) ) : ?>
				<p class="hero__overline overline"><?php echo esc_html( $overline ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $title_top ) || ! empty( $title_accent ) || ! empty( $title_bottom ) ) : ?>
				<h1 class="hero__title display-h1">
					<?php if ( ! empty( $title_top ) ) : ?>
						<span class="hero__title-line"><?php echo esc_html( $title_top ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $title_accent ) ) : ?>
						<span class="hero__title-line hero__title-line--accent"><?php echo esc_html( $title_accent ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $title_bottom ) ) : ?>
						<span class="hero__title-line"><?php echo esc_html( $title_bottom ); ?></span>
					<?php endif; ?>
				</h1>
			<?php endif; ?>

			<?php if ( ! empty( $text ) ) : ?>
				<p class="hero__text body-lg"><?php echo esc_html( $text ); ?></p>
			<?php endif; ?>

			<?php if ( ( ! empty( $primary_label ) && ! empty( $primary_url ) ) || ( ! empty( $secondary_label ) && ! empty( $secondary_url ) ) ) : ?>
				<div class="hero__actions">
					<?php if ( ! empty( $primary_label ) && ! empty( $primary_url ) ) : ?>
						<a class="hero__btn hero__btn--primary label-btn" href="<?php echo esc_url( $primary_url ); ?>">
							<span><?php echo esc_html( $primary_label ); ?></span>
							<svg class="hero__btn-icon hero__btn-icon--up-right" width="16" height="16" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
							</svg>
						</a>
					<?php endif; ?>

					<?php if ( ! empty( $secondary_label ) && ! empty( $secondary_url ) ) : ?>
						<a class="hero__btn hero__btn--secondary label-btn" href="<?php echo esc_url( $secondary_url ); ?>">
							<span><?php echo esc_html( $secondary_label ); ?></span>
							<svg class="hero__btn-icon hero__btn-icon--right" width="16" height="16" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-right' ); ?>"></use>
							</svg>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
