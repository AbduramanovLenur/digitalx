<?php
$text  = (string) get_field( 'text' );
$id    = ! empty( $block['anchor'] ) ? $block['anchor'] : '';
$class = 'dx-callout';

if ( ! empty( $block['className'] ) ) {
	$class .= ' ' . $block['className'];
}

if ( empty( trim( wp_strip_all_tags( $text ) ) ) ) {
	if ( ! empty( $is_preview ) ) {
		echo '<div class="dx-block-empty">Акцентная цитата — введите текст в панели справа. Выделите слова жирным для бирюзового акцента.</div>';
	}
	return;
}

$allowed_html = array(
	'p'      => array(),
	'br'     => array(),
	'strong' => array(),
	'b'      => array(),
	'em'     => array(),
	'span'   => array(),
);
?>

<blockquote<?php echo ! empty( $id ) ? ' id="' . esc_attr( $id ) . '"' : ''; ?> class="<?php echo esc_attr( $class ); ?>">
	<div class="dx-callout__text heading-h3">
		<?php echo wp_kses( $text, $allowed_html ); ?>
	</div>
</blockquote>
