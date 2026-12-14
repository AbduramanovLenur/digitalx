<?php
defined( 'ABSPATH' ) || exit;

function digitalx_get_lang(): string {
	if ( function_exists( 'pll_current_language' ) ) {
		$lang = pll_current_language( 'slug' );
		if ( in_array( $lang, array( 'ru', 'en', 'uz' ), true ) ) {
			return $lang;
		}
	}

	return 'ru';
}

function digitalx_get_option( string $field, bool $localized = true ) {
	if ( ! function_exists( 'get_field' ) ) {
		return null;
	}

	$key = $localized ? $field . '_' . digitalx_get_lang() : $field;

	return get_field( $key, 'option' );
}

function digitalx_register_options_page(): void {
	if ( ! function_exists( 'acf_add_options_page' ) ) {
		return;
	}

	acf_add_options_page(
		array(
			'page_title' => 'Настройки сайта',
			'menu_title' => 'Настройки сайта',
			'menu_slug'  => 'site-settings',
			'capability' => 'edit_posts',
			'icon_url'   => 'dashicons-admin-generic',
			'position'   => 2,
			'post_id'    => 'option',
			'redirect'   => false,
		)
	);
}
add_action( 'acf/init', 'digitalx_register_options_page' );

function digitalx_register_options_fields(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
		array(
			'key'      => 'group_digitalx_site_settings',
			'title'    => 'Глобальные настройки темы',
			'fields'   => array(
				array(
					'key'   => 'field_tab_header',
					'label' => 'Header',
					'type'  => 'tab',
				),
				array(
					'key'           => 'field_header_logo',
					'label'         => 'Логотип (общий для всех языков)',
					'name'          => 'header_logo',
					'type'          => 'image',
					'required'      => 1,
					'return_format' => 'id',
					'preview_size'  => 'medium',
					'library'       => 'all',
				),
				array(
					'key'          => 'field_header_nav',
					'label'        => 'Пункты меню',
					'name'         => 'header_nav',
					'type'         => 'repeater',
					'required'     => 1,
					'min'          => 1,
					'max'          => 5,
					'layout'       => 'block',
					'button_label' => 'Добавить пункт меню',
					'sub_fields'   => array(
						array(
							'key'      => 'field_header_nav_label_ru',
							'label'    => 'Название (RU)',
							'name'     => 'label_ru',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '33' ),
						),
						array(
							'key'      => 'field_header_nav_label_en',
							'label'    => 'Название (EN)',
							'name'     => 'label_en',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '33' ),
						),
						array(
							'key'      => 'field_header_nav_label_uz',
							'label'    => 'Название (UZ)',
							'name'     => 'label_uz',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '34' ),
						),
						array(
							'key'         => 'field_header_nav_url_ru',
							'label'       => 'Ссылка (RU)',
							'name'        => 'url_ru',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => '/ или #about',
							'wrapper'     => array( 'width' => '33' ),
						),
						array(
							'key'         => 'field_header_nav_url_en',
							'label'       => 'Ссылка (EN)',
							'name'        => 'url_en',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => '/en/ или #about',
							'wrapper'     => array( 'width' => '33' ),
						),
						array(
							'key'         => 'field_header_nav_url_uz',
							'label'       => 'Ссылка (UZ)',
							'name'        => 'url_uz',
							'type'        => 'text',
							'required'    => 1,
							'placeholder' => '/uz/ или #about',
							'wrapper'     => array( 'width' => '34' ),
						),
					),
				),
				array(
					'key'         => 'field_header_cta_text_ru',
					'label'       => 'Текст кнопки CTA (RU)',
					'name'        => 'header_cta_text_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Обсудить проект',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_cta_text_en',
					'label'       => 'Текст кнопки CTA (EN)',
					'name'        => 'header_cta_text_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Discuss project',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_cta_text_uz',
					'label'       => 'Текст кнопки CTA (UZ)',
					'name'        => 'header_cta_text_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Loyihani muhokama qilish',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_header_cta_url_ru',
					'label'       => 'Ссылка кнопки CTA (RU)',
					'name'        => 'header_cta_url_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '#discuss-project',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_cta_url_en',
					'label'       => 'Ссылка кнопки CTA (EN)',
					'name'        => 'header_cta_url_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '#discuss-project',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_cta_url_uz',
					'label'       => 'Ссылка кнопки CTA (UZ)',
					'name'        => 'header_cta_url_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '#discuss-project',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_header_mobile_title_ru',
					'label'       => 'Заголовок мобильного меню (RU)',
					'name'        => 'header_mobile_title_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Меню',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_mobile_title_en',
					'label'       => 'Заголовок мобильного меню (EN)',
					'name'        => 'header_mobile_title_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Menu',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_header_mobile_title_uz',
					'label'       => 'Заголовок мобильного меню (UZ)',
					'name'        => 'header_mobile_title_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Menyu',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'   => 'field_tab_socials',
					'label' => 'Соцсети',
					'type'  => 'tab',
				),
				array(
					'key'          => 'field_site_socials',
					'label'        => 'Соцсети (общие для всех языков)',
					'name'         => 'site_socials',
					'type'         => 'repeater',
					'layout'       => 'table',
					'button_label' => 'Добавить соцсеть',
					'sub_fields'   => array(
						array(
							'key'           => 'field_site_socials_icon',
							'label'         => 'Иконка',
							'name'          => 'icon',
							'type'          => 'image',
							'required'      => 1,
							'return_format' => 'id',
							'preview_size'  => 'thumbnail',
							'library'       => 'all',
							'wrapper'       => array( 'width' => '35' ),
						),
						array(
							'key'         => 'field_site_socials_url',
							'label'       => 'Ссылка',
							'name'        => 'url',
							'type'        => 'url',
							'required'    => 1,
							'placeholder' => 'https://...',
							'wrapper'     => array( 'width' => '65' ),
						),
					),
				),
				array(
					'key'   => 'field_tab_general',
					'label' => 'Общие',
					'type'  => 'tab',
				),
				array(
					'key'         => 'field_site_copyright_ru',
					'label'       => 'Копирайт (RU)',
					'name'        => 'site_copyright_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '© 2026 DigitalX',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_site_copyright_en',
					'label'       => 'Копирайт (EN)',
					'name'        => 'site_copyright_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '© 2026 DigitalX',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_site_copyright_uz',
					'label'       => 'Копирайт (UZ)',
					'name'        => 'site_copyright_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => '© 2026 DigitalX',
					'wrapper'     => array( 'width' => '34' ),
				),
			),
			'location' => array(
				array(
					array(
						'param'    => 'options_page',
						'operator' => '==',
						'value'    => 'site-settings',
					),
				),
			),
		)
	);
}
add_action( 'acf/init', 'digitalx_register_options_fields' );
