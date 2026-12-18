<?php
function digitalx_register_about_fields(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
		array(
			'key'            => 'group_digitalx_about_page',
			'title'          => 'Страница «О нас»',
			'fields'         => array(
				array(
					'key'   => 'field_about_page_tab_hero',
					'label' => 'О компании',
					'type'  => 'tab',
				),
				array(
					'key'         => 'field_about_hero_anchor_id',
					'label'       => 'ID секции (якорь)',
					'name'        => 'about_hero_anchor_id',
					'type'        => 'text',
					'placeholder' => 'Введите ID без #, например: about',
				),
				array(
					'key'         => 'field_about_hero_overline',
					'label'       => 'Надзаголовок (верхний)',
					'name'        => 'about_hero_overline',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: [02] О компании',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_about_hero_title',
					'label'       => 'Заголовок H1 (основная часть)',
					'name'        => 'about_hero_title',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: О',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_hero_title_accent',
					'label'       => 'Заголовок H1 (акцентная часть)',
					'name'        => 'about_hero_title_accent',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: DigitalX',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_hero_text',
					'label'       => 'Описание справа (верхнее)',
					'name'        => 'about_hero_text',
					'type'        => 'textarea',
					'rows'        => 3,
					'required'    => 1,
					'placeholder' => 'DigitalX — технологическая компания, объединяющая экспертизу...',
					'wrapper'     => array( 'width' => '65' ),
				),
				array(
					'key'           => 'field_about_hero_image',
					'label'         => 'Изображение',
					'name'          => 'about_hero_image',
					'type'          => 'image',
					'required'      => 1,
					'return_format' => 'id',
					'preview_size'  => 'medium',
					'library'       => 'all',
					'wrapper'       => array( 'width' => '35' ),
				),
				array(
					'key'         => 'field_about_intro_overline',
					'label'       => 'Надзаголовок (нижний блок)',
					'name'        => 'about_intro_overline',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: Кто мы',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_about_intro_title',
					'label'       => 'Заголовок H2 (основная часть)',
					'name'        => 'about_intro_title',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: На пересечении',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_intro_title_accent',
					'label'       => 'Заголовок H2 (акцентная часть)',
					'name'        => 'about_intro_title_accent',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Например: технологий, бизнеса и инноваций',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_intro_text',
					'label'       => 'Описание справа (нижний блок)',
					'name'        => 'about_intro_text',
					'type'        => 'textarea',
					'rows'        => 4,
					'required'    => 1,
					'placeholder' => 'Мы работаем на пересечении технологий, бизнеса и инноваций...',
				),
			),
			'location'       => array(
				array(
					array(
						'param'    => 'page_template',
						'operator' => '==',
						'value'    => 'template-about.php',
					),
				),
			),
			'hide_on_screen' => array( 'the_content', 'excerpt', 'discussion', 'comments' ),
		)
	);
}
add_action( 'acf/init', 'digitalx_register_about_fields' );
