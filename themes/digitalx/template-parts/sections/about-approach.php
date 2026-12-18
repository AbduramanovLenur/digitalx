<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id   = ltrim( trim( (string) get_field( 'about_approach_anchor_id' ) ), '#' );
	$overline    = trim( (string) get_field( 'about_approach_overline' ) );
	$title_parts = get_field( 'about_approach_title_parts' );
	$items       = get_field( 'about_approach_items' );

	if ( empty( $overline ) && empty( $title_parts ) && empty( $items ) ) {
		return;
	}

	$allowed_tones = array( 'muted', 'primary', 'accent' );
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="about-approach">
	<div class="container about-approach__inner section-inner">
		<?php if ( ! empty( $overline ) ) : ?>
			<p class="section-head__overline about-approach__overline overline"><?php echo esc_html( $overline ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $title_parts ) && is_array( $title_parts ) ) : ?>
			<h2 class="about-approach__title">
				<?php foreach ( $title_parts as $part ) : ?>
					<?php
					$part_text = (string) ( $part['text'] ?? '' );
					$part_tone = (string) ( $part['tone'] ?? 'primary' );
					if ( empty( trim( $part_text ) ) ) {
						continue;
					}
					if ( ! in_array( $part_tone, $allowed_tones, true ) ) {
						$part_tone = 'primary';
					}
					?>
					<span class="about-approach__part about-approach__part--<?php echo esc_attr( $part_tone ); ?>"><?php echo esc_html( $part_text ); ?></span>
				<?php endforeach; ?>
			</h2>
		<?php endif; ?>

		<?php if ( ! empty( $items ) && is_array( $items ) ) : ?>
			<ol class="about-approach__grid">
				<?php foreach ( $items as $index => $item ) : ?>
					<?php
					$item_title = trim( (string) ( $item['title'] ?? '' ) );
					$item_text  = trim( (string) ( $item['text'] ?? '' ) );
					if ( empty( $item_title ) && empty( $item_text ) ) {
						continue;
					}
					$num = str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT );
					?>
					<li class="about-approach__item">
						<div class="about-approach__card">
							<span class="about-approach__card-num caption"><?php echo esc_html( $num ); ?></span>

							<?php if ( ! empty( $item_title ) ) : ?>
								<h3 class="about-approach__card-title heading-h3"><?php echo esc_html( $item_title ); ?></h3>
							<?php endif; ?>

							<?php if ( ! empty( $item_text ) ) : ?>
								<p class="about-approach__card-text body-md"><?php echo esc_html( $item_text ); ?></p>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</div>
</section>
