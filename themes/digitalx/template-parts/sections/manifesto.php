<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$post_id   = get_the_ID();
	$anchor_id = ltrim( trim( (string) get_field( 'manifesto_anchor_id', $post_id ) ), '#' );
	$overline  = trim( (string) get_field( 'manifesto_overline', $post_id ) );
	$part_1    = trim( (string) get_field( 'manifesto_part_1', $post_id ) );
	$part_2    = trim( (string) get_field( 'manifesto_part_2', $post_id ) );
	$part_3    = trim( (string) get_field( 'manifesto_part_3', $post_id ) );
	$part_4    = trim( (string) get_field( 'manifesto_part_4', $post_id ) );
	$caption   = trim( (string) get_field( 'manifesto_caption', $post_id ) );

	if (
		empty( $overline ) &&
		empty( $part_1 ) &&
		empty( $part_2 ) &&
		empty( $part_3 ) &&
		empty( $part_4 ) &&
		empty( $caption )
	) {
		return;
	}
?>
<section class="manifesto"<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?>>
	<div class="container manifesto__inner section-inner">
		<div class="manifesto__content">
			<?php if ( ! empty( $overline ) ) : ?>
				<p class="section-head__overline manifesto__overline overline"><?php echo esc_html( $overline ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $part_1 ) || ! empty( $part_2 ) || ! empty( $part_3 ) || ! empty( $part_4 ) ) : ?>
				<h2 class="manifesto__title">
					<?php if ( ! empty( $part_1 ) ) : ?>
						<span class="manifesto__part manifesto__part--muted"><?php echo esc_html( $part_1 ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $part_2 ) ) : ?>
						<span class="manifesto__part manifesto__part--primary"><?php echo esc_html( $part_2 ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $part_3 ) ) : ?>
						<span class="manifesto__part manifesto__part--accent"><?php echo esc_html( $part_3 ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $part_4 ) ) : ?>
						<span class="manifesto__part manifesto__part--muted"><?php echo esc_html( $part_4 ); ?></span>
					<?php endif; ?>
				</h2>
			<?php endif; ?>

			<?php if ( ! empty( $caption ) ) : ?>
				<p class="manifesto__caption body-md"><?php echo esc_html( $caption ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</section>
