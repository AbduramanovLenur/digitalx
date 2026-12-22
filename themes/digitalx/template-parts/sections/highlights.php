<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$anchor_id = ltrim( trim( (string) get_field( 'highlights_anchor_id' ) ), '#' );
	$items     = array();

	for ( $i = 1; $i <= 4; $i++ ) {
		$label = (string) get_field( 'highlights_' . $i . '_label' );
		$title = (string) get_field( 'highlights_' . $i . '_title' );

		if ( empty( $label ) && empty( $title ) ) {
			continue;
		}

		$items[] = array(
			'label' => $label,
			'title' => $title,
		);
	}

	if ( empty( $items ) ) {
		return;
	}
?>

<section<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?> class="highlights">
	<div class="container">
		<ul class="highlights__grid">
			<?php foreach ( $items as $item ) : ?>
				<li class="highlights__item">
					<div class="highlights__card">
						<?php if ( ! empty( $item['label'] ) ) : ?>
							<p class="highlights__label overline">
								<?php echo esc_html( $item['label'] ); ?>
							</p>
						<?php endif; ?>

						<?php if ( ! empty( $item['title'] ) ) : ?>
							<h2 class="highlights__title heading-h5">
								<?php echo esc_html( $item['title'] ); ?>
							</h2>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
