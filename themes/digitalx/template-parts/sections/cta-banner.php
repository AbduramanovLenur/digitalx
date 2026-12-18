<?php
	$overline        = trim( (string) digitalx_get_option( 'cta_overline' ) );
	$title           = trim( (string) digitalx_get_option( 'cta_title' ) );
	$title_accent    = trim( (string) digitalx_get_option( 'cta_title_accent' ) );
	$secondary_label = trim( (string) digitalx_get_option( 'cta_btn_secondary_label' ) );
	$secondary_url   = trim( (string) digitalx_get_option( 'cta_btn_secondary_url' ) );
	$primary_label   = trim( (string) digitalx_get_option( 'cta_btn_primary_label' ) );
	$primary_url     = trim( (string) digitalx_get_option( 'cta_btn_primary_url' ) );

	if ( empty( $title ) && empty( $title_accent ) && empty( $primary_label ) && empty( $secondary_label ) ) {
		return;
	}
?>

<section class="cta-banner">
	<div class="container cta-banner__inner">
		<div class="cta-banner__card">
			<div class="cta-banner__content">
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

			<?php if ( ! empty( $secondary_label ) || ! empty( $primary_label ) ) : ?>
				<div class="cta-banner__actions">
					<?php if ( ! empty( $secondary_label ) ) : ?>
						<a
							class="cta-banner__btn cta-banner__btn--secondary label-btn"
							href="<?php echo esc_url( ! empty( $secondary_url ) ? $secondary_url : '#' ); ?>"
						>
							<span><?php echo esc_html( $secondary_label ); ?></span>
							<svg class="cta-banner__btn-icon" width="16" height="16" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
							</svg>
						</a>
					<?php endif; ?>

					<?php if ( ! empty( $primary_label ) ) : ?>
						<a
							class="cta-banner__btn cta-banner__btn--primary label-btn"
							href="<?php echo esc_url( ! empty( $primary_url ) ? $primary_url : '#' ); ?>"
						>
							<span><?php echo esc_html( $primary_label ); ?></span>
							<svg class="cta-banner__btn-icon" width="16" height="16" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-arrow-up-right' ); ?>"></use>
							</svg>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
