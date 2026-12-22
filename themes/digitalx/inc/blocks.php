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
	register_block_type( $blocks_dir . '/article-section' );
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

	acf_add_local_field_group(
		array(
			'key'      => 'group_block_dx_article_section',
			'title'    => 'Текстовый блок',
			'fields'   => array(
				array(
					'key'         => 'field_block_dx_article_heading',
					'label'       => 'Заголовок (опционально)',
					'name'        => 'heading',
					'type'        => 'text',
					'placeholder' => 'Например: Начните с проблемы, а не с решения',
					'wrapper'     => array( 'width' => '75' ),
				),
				array(
					'key'           => 'field_block_dx_article_heading_tag',
					'label'         => 'Тег',
					'name'          => 'heading_tag',
					'type'          => 'select',
					'choices'       => array(
						'h2' => 'H2',
						'h3' => 'H3',
						'h4' => 'H4',
					),
					'default_value' => 'h2',
					'wrapper'       => array( 'width' => '25' ),
				),
				array(
					'key'          => 'field_block_dx_article_text',
					'label'        => 'Текст (опционально)',
					'name'         => 'text',
					'type'         => 'wysiwyg',
					'tabs'         => 'visual',
					'toolbar'      => 'basic',
					'media_upload' => 0,
					'delay'        => 0,
				),
				array(
					'key'           => 'field_block_dx_article_image',
					'label'         => 'Изображение (опционально)',
					'name'          => 'image',
					'type'          => 'image',
					'return_format' => 'id',
					'preview_size'  => 'medium',
					'library'       => 'all',
					'wrapper'       => array( 'width' => '50' ),
				),
				array(
					'key'         => 'field_block_dx_article_image_caption',
					'label'       => 'Подпись под изображением',
					'name'        => 'image_caption',
					'type'        => 'text',
					'placeholder' => 'Необязательно',
					'wrapper'     => array( 'width' => '50' ),
				),
			),
			'location' => array(
				array(
					array(
						'param'    => 'block',
						'operator' => '==',
						'value'    => 'digitalx/article-section',
					),
				),
			),
			'active'   => true,
		)
	);
}
add_action( 'acf/init', 'digitalx_register_blocks_fields' );
