<?php
defined( 'ABSPATH' ) || exit;

function digitalx_register_home_fields(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
		array(
			'key'      => 'group_digitalx_home_page',
			'title'    => 'Секции главной страницы',
			'fields'   => array(
				array(
					'key'   => 'field_home_tab_about',
					'label' => 'О компании',
					'type'  => 'tab',
				),
				array(
					'key'         => 'field_about_anchor_id',
					'label'       => 'ID секции (якорь)',
					'name'        => 'about_anchor_id',
					'type'        => 'text',
					'placeholder' => 'Введите ID без #, например: about',
				),
				array(
					'key'         => 'field_about_overline',
					'label'       => 'Надзаголовок',
					'name'        => 'about_overline',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Введите надзаголовок, например: [01] О компании',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_about_title',
					'label'       => 'Заголовок (основная часть)',
					'name'        => 'about_title',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Основная часть, например: О',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_title_accent',
					'label'       => 'Заголовок (акцентная часть)',
					'name'        => 'about_title_accent',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Акцентная часть, например: DigitalX',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_about_subtitle',
					'label'       => 'Подзаголовок справа',
					'name'        => 'about_subtitle',
					'type'        => 'textarea',
					'rows'        => 2,
					'required'    => 1,
					'placeholder' => 'Введите краткое описание справа от заголовка',
				),
				array(
					'key'          => 'field_about_cards',
					'label'        => 'Карточки',
					'name'         => 'about_cards',
					'type'         => 'repeater',
					'required'     => 1,
					'min'          => 1,
					'max'          => 2,
					'layout'       => 'block',
					'button_label' => 'Добавить карточку',
					'sub_fields'   => array(
						array(
							'key'           => 'field_about_card_icon',
							'label'         => 'Иконка',
							'name'          => 'icon',
							'type'          => 'image',
							'required'      => 1,
							'return_format' => 'id',
							'preview_size'  => 'thumbnail',
							'library'       => 'all',
							'wrapper'       => array( 'width' => '30' ),
						),
						array(
							'key'         => 'field_about_card_tag',
							'label'       => 'Тег (верхняя подпись)',
							'name'        => 'tag',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => 'Верхняя подпись, например: Наша цель',
							'wrapper'     => array( 'width' => '35' ),
						),
						array(
							'key'         => 'field_about_card_title',
							'label'       => 'Заголовок карточки',
							'name'        => 'title',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => 'Введите заголовок, например: О нас',
							'wrapper'     => array( 'width' => '35' ),
						),
						array(
							'key'         => 'field_about_card_text',
							'label'       => 'Описание',
							'name'        => 'text',
							'type'        => 'textarea',
							'rows'        => 4,
							'required'    => 1,
							'placeholder' => 'Введите описание карточки',
						),
						array(
							'key'         => 'field_about_card_link_label',
							'label'       => 'Текст ссылки',
							'name'        => 'link_label',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => 'Текст кнопки, например: Подробно',
							'wrapper'     => array( 'width' => '50' ),
						),
						array(
							'key'         => 'field_about_card_link_url',
							'label'       => 'URL ссылки',
							'name'        => 'link_url',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => 'Введите ссылку, например: /about/ или #products',
							'wrapper'     => array( 'width' => '50' ),
						),
					),
				),
			),
			'location' => array(
				array(
					array(
						'param'    => 'page_template',
						'operator' => '==',
						'value'    => 'template-home.php',
					),
				),
			),
		)
	);
}
add_action( 'acf/init', 'digitalx_register_home_fields' );
