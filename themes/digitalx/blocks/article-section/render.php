<?php
	$heading       = trim( (string) get_field( 'heading' ) );
	$heading_tag   = (string) get_field( 'heading_tag' );
	$text          = (string) get_field( 'text' );
	$image_id      = (int) get_field( 'image' );
	$image_caption = trim( (string) get_field( 'image_caption' ) );

	$allowed_tags = array( 'h2', 'h3', 'h4', 'h5' );
	if ( ! in_array( $heading_tag, $allowed_tags, true ) ) {
		$heading_tag = 'h2';
	}

	$heading_classes = array(
		'h2' => 'heading-h2',
		'h3' => 'heading-h3',
		'h4' => 'heading-h4',
		'h5' => 'heading-h5',
	);
	$heading_class = $heading_classes[ $heading_tag ];

	$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';
	$image_alt = $image_id ? trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) : '';

	$id    = ! empty( $block['anchor'] ) ? $block['anchor'] : '';
	$class = 'dx-article-block';

	if ( ! empty( $block['className'] ) ) {
		$class .= ' ' . $block['className'];
	}

	$has_text = ! empty( trim( wp_strip_all_tags( $text ) ) );

	if ( empty( $heading ) && ! $has_text && empty( $image_url ) ) {
		if ( ! empty( $is_preview ) ) {
			echo '<div class="dx-block-empty">Текстовый блок — заполните текст, заголовок и/или изображение в панели справа.</div>';
		}
		return;
	}

	$allowed_html = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'a'      => array(
			'href'   => array(),
			'target' => array(),
			'rel'    => array(),
		),
	);
?>

<div<?php echo ! empty( $id ) ? ' id="' . esc_attr( $id ) . '"' : ''; ?> class="<?php echo esc_attr( $class ); ?>">
	<?php if ( ! empty( $heading ) ) : ?>
		<<?php echo esc_attr( $heading_tag ); ?> class="dx-article-block__title <?php echo esc_attr( $heading_class ); ?>">
			<?php echo esc_html( $heading ); ?>
		</<?php echo esc_attr( $heading_tag ); ?>>
	<?php endif; ?>

	<?php if ( $has_text ) : ?>
		<div class="dx-article-block__text body-lg">
			<?php echo wp_kses( $text, $allowed_html ); ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $image_url ) ) : ?>
		<figure class="dx-article-block__media">
			<img
				src="<?php echo esc_url( $image_url ); ?>"
				alt="<?php echo esc_attr( ! empty( $image_alt ) ? $image_alt : ( ! empty( $image_caption ) ? $image_caption : $heading ) ); ?>"
				loading="lazy"
				width="880"
				height="425"
			>
			<?php if ( ! empty( $image_caption ) ) : ?>
				<figcaption class="dx-article-block__caption caption">
					<?php echo esc_html( $image_caption ); ?>
				</figcaption>
			<?php endif; ?>
		</figure>
	<?php endif; ?>
</div>
