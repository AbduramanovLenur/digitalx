<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$post_id      = get_the_ID();
	$anchor_id    = ltrim( trim( (string) get_field( 'process_anchor_id', $post_id ) ), '#' );
	$overline     = trim( (string) get_field( 'process_overline', $post_id ) );
	$title        = trim( (string) get_field( 'process_title', $post_id ) );
	$title_accent = trim( (string) get_field( 'process_title_accent', $post_id ) );
	$steps        = get_field( 'process_steps', $post_id );

	if ( empty( $title ) && empty( $title_accent ) && empty( $steps ) ) {
		return;
	}

	$thresholds = array( 0.09, 0.36, 0.64, 0.91 );
?>
<section
	class="process"
	data-process
	<?php echo ! empty( $anchor_id ) ? 'id="' . esc_attr( $anchor_id ) . '"' : ''; ?>
>
	<div class="process__sticky">
		<div class="container process__inner section-inner">
			<div class="process__head">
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

			<?php if ( is_array( $steps ) && ! empty( $steps ) ) : ?>
				<div class="process__stage">
					<svg
						class="process__arc"
						viewBox="0 0 1200 320"
						preserveAspectRatio="none"
						fill="none"
						aria-hidden="true"
					>
						<path class="process__arc-track" d="M 0 230 Q 600 -50 1200 230" />
						<path class="process__arc-progress" d="M 0 230 Q 600 -50 1200 230" pathLength="100" />
					</svg>

					<ol class="process__list">
						<?php foreach ( $steps as $index => $step ) : ?>
							<?php
							$step_title = trim( (string) ( $step['title'] ?? '' ) );
							$step_text  = trim( (string) ( $step['text'] ?? '' ) );
							if ( empty( $step_title ) && empty( $step_text ) ) {
								continue;
							}
							$num       = str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT );
							$threshold = $thresholds[ $index ] ?? ( ( $index + 1 ) / max( 1, count( $steps ) ) );
							?>
							<li class="process__item">
								<div
									class="process__card process__card--<?php echo esc_attr( (string) ( $index + 1 ) ); ?>"
									data-process-item
									data-threshold="<?php echo esc_attr( (string) $threshold ); ?>"
								>
									<span class="process__dot" aria-hidden="true"></span>
									<div class="process__body">
										<span class="process__num overline"><?php echo esc_html( $num ); ?></span>
										<?php if ( ! empty( $step_title ) ) : ?>
											<h3 class="process__item-title heading-h5"><?php echo esc_html( $step_title ); ?></h3>
										<?php endif; ?>
										<?php if ( ! empty( $step_text ) ) : ?>
											<p class="process__item-text body-md"><?php echo esc_html( $step_text ); ?></p>
										<?php endif; ?>
									</div>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>

					<img
						class="process__decor"
						src="<?php echo esc_url( DIGITALX_IMAGES . 'process/decor.svg' ); ?>"
						alt=""
						width="248"
						height="410"
						loading="lazy"
						aria-hidden="true"
					>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
