<?php
$items = get_field( 'items' );
$id    = ! empty( $block['anchor'] ) ? $block['anchor'] : '';
$class = 'dx-checklist';

if ( ! empty( $block['className'] ) ) {
	$class .= ' ' . $block['className'];
}

if ( empty( $items ) || ! is_array( $items ) ) {
	if ( ! empty( $is_preview ) ) {
		echo '<div class="dx-block-empty">Список с галочками — добавьте пункты в панели справа.</div>';
	}
	return;
}
?>

<ul<?php echo ! empty( $id ) ? ' id="' . esc_attr( $id ) . '"' : ''; ?> class="<?php echo esc_attr( $class ); ?>">
	<?php foreach ( $items as $row ) : ?>
		<?php $text = trim( (string) ( $row['text'] ?? '' ) ); ?>
		<?php if ( empty( $text ) ) : ?>
			<?php continue; ?>
		<?php endif; ?>
		<li class="dx-checklist__item">
			<div class="dx-checklist__row body-lg">
				<?php if ( ! empty( $is_preview ) ) : ?>
					<svg class="dx-checklist__icon" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">
						<path d="M3.75 9.375L7.125 12.75L14.25 5.625" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
					</svg>
				<?php else : ?>
					<svg class="dx-checklist__icon" width="20" height="20" aria-hidden="true">
						<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-check' ); ?>"></use>
					</svg>
				<?php endif; ?>
				<span><?php echo esc_html( $text ); ?></span>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
