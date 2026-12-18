<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id    = ltrim( trim( (string) get_field( 'about_hero_anchor_id' ) ), '#' );
	$overline     = trim( (string) get_field( 'about_hero_overline' ) );
	$title        = trim( (string) get_field( 'about_hero_title' ) );
	$title_accent = trim( (string) get_field( 'about_hero_title_accent' ) );
	$text         = trim( (string) get_field( 'about_hero_text' ) );
	$image_id     = (int) get_field( 'about_hero_image' );
	$image_url    = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
	$image_alt    = $image_id ? trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) : '';

	$intro_overline     = trim( (string) get_field( 'about_intro_overline' ) );
	$intro_title        = trim( (string) get_field( 'about_intro_title' ) );
	$intro_title_accent = trim( (string) get_field( 'about_intro_title_accent' ) );
	$intro_text         = trim( (string) get_field( 'about_intro_text' ) );

	if (
		empty( $title ) &&
		empty( $title_accent ) &&
		empty( $text ) &&
		empty( $image_url ) &&
		empty( $intro_title ) &&
		empty( $intro_text )
	) {
		return;
	}

	$fallback_alt = trim( $title . ' ' . $title_accent );
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="about-hero">
	<div class="container about-hero__inner">
		<?php
		if ( function_exists( 'yoast_breadcrumb' ) ) {
			yoast_breadcrumb( '<nav class="about-hero__breadcrumbs caption" aria-label="Breadcrumb">', '</nav>' );
		}
		?>

		<div class="about-hero__head">
			<div class="about-hero__left">
				<?php if ( ! empty( $overline ) ) : ?>
					<p class="section-head__overline overline"><?php echo esc_html( $overline ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $title ) || ! empty( $title_accent ) ) : ?>
					<h1 class="about-hero__title">
						<?php echo esc_html( $title ); ?>
						<?php if ( ! empty( $title_accent ) ) : ?>
							<span><?php echo esc_html( $title_accent ); ?></span>
						<?php endif; ?>
					</h1>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $text ) ) : ?>
				<p class="about-hero__text body-lg">
					<?php echo esc_html( $text ); ?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $image_url ) ) : ?>
			<div class="about-hero__media">
				<img
					src="<?php echo esc_url( $image_url ); ?>"
					alt="<?php echo esc_attr( ! empty( $image_alt ) ? $image_alt : $fallback_alt ); ?>"
					width="1440"
					height="640"
					fetchpriority="high"
					decoding="async"
				>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $intro_overline ) || ! empty( $intro_title ) || ! empty( $intro_title_accent ) || ! empty( $intro_text ) ) : ?>
			<div class="about-hero__intro">
				<div class="about-hero__intro-left">
					<?php if ( ! empty( $intro_overline ) ) : ?>
						<p class="section-head__overline overline"><?php echo esc_html( $intro_overline ); ?></p>
					<?php endif; ?>

					<?php if ( ! empty( $intro_title ) || ! empty( $intro_title_accent ) ) : ?>
						<h2 class="section-head__title heading-h2">
							<?php echo esc_html( $intro_title ); ?>
							<?php if ( ! empty( $intro_title_accent ) ) : ?>
								<span><?php echo esc_html( $intro_title_accent ); ?></span>
							<?php endif; ?>
						</h2>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $intro_text ) ) : ?>
					<p class="about-hero__intro-text heading-h4">
						<?php echo esc_html( $intro_text ); ?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
