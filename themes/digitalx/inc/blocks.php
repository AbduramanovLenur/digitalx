<?php
function digitalx_register_block_category( array $categories ): array {
	array_unshift(
		$categories,
		array(
			'slug'  => 'digitalx',
			'title' => 'DigitalX',
			'icon'  => null,
		)
	);
	return $categories;
}
add_filter( 'block_categories_all', 'digitalx_register_block_category' );

function digitalx_register_blocks(): void {
	$blocks_dir = get_template_directory() . '/blocks';

	register_block_type( $blocks_dir . '/checklist' );
	register_block_type( $blocks_dir . '/callout' );
}
add_action( 'init', 'digitalx_register_blocks' );

function digitalx_enqueue_editor_blocks_assets(): void {
	if ( ! is_admin() || ! function_exists( 'digitalx_get_dist_asset' ) ) {
		return;
	}

	$editor_css = digitalx_get_dist_asset( 'css', 'editor-blocks' );
	if ( $editor_css ) {
		wp_enqueue_style(
			'digitalx-editor-blocks',
			$editor_css['uri'],
			array(),
			$editor_css['version'],
			'all'
		);
	}
}
add_action( 'enqueue_block_assets', 'digitalx_enqueue_editor_blocks_assets' );

function digitalx_register_blocks_fields(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
			array(
				'key'    => 'group_block_dx_checklist',
				'title'  => 'Список с галочками',
				'fields' => array(
					array(
						'key'          => 'field_block_dx_checklist_items',
						'label'        => 'Пункты списка',
						'name'         => 'items',
						'type'         => 'repeater',
						'min'          => 1,
						'layout'       => 'table',
						'button_label' => 'Добавить пункт',
						'sub_fields'   => array(
							array(
								'key'         => 'field_block_dx_checklist_item_text',
								'label'       => 'Текст пункта',
								'name'        => 'text',
								'type'        => 'text',
								'required'    => 1,
								'placeholder' => 'Например: Кто наш пользователь и какая у него задача?',
							),
						),
					),
				),
				'location' => array(
					array(
						array(
							'param'    => 'block',
							'operator' => '==',
							'value'    => 'digitalx/checklist',
						),
					),
				),
				'active'   => true,
			)
		);

		acf_add_local_field_group(
			array(
				'key'    => 'group_block_dx_callout',
				'title'  => 'Акцентная цитата',
				'fields' => array(
					array(
						'key'          => 'field_block_dx_callout_text',
						'label'        => 'Текст цитаты',
						'name'         => 'text',
						'type'         => 'wysiwyg',
						'instructions' => 'Выделите нужные слова жирным (Bold) — они автоматически подсветятся бирюзовым акцентным цветом.',
						'tabs'         => 'visual',
						'toolbar'      => 'basic',
						'media_upload' => 0,
						'delay'        => 0,
						'required'     => 1,
					),
				),
				'location' => array(
					array(
						array(
							'param'    => 'block',
							'operator' => '==',
							'value'    => 'digitalx/callout',
						),
					),
				),
			'active'   => true,
		)
	);
}
add_action( 'acf/init', 'digitalx_register_blocks_fields' );
