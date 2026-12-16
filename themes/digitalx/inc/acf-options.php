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
				array(
					'key'   => 'field_tab_footer',
					'label' => 'Footer',
					'type'  => 'tab',
				),
				array(
					'key'         => 'field_footer_desc_ru',
					'label'       => 'Описание (RU)',
					'name'        => 'footer_desc_ru',
					'type'        => 'textarea',
					'rows'        => 3,
					'required'    => 1,
					'placeholder' => 'Создаём собственные технологические продукты и цифровые решения для бизнеса.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_footer_desc_en',
					'label'       => 'Описание (EN)',
					'name'        => 'footer_desc_en',
					'type'        => 'textarea',
					'rows'        => 3,
					'required'    => 1,
					'placeholder' => 'We build our own tech products and digital solutions for business.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_footer_desc_uz',
					'label'       => 'Описание (UZ)',
					'name'        => 'footer_desc_uz',
					'type'        => 'textarea',
					'rows'        => 3,
					'required'    => 1,
					'placeholder' => 'Biznes uchun texnologik mahsulotlar va raqamli yechimlar yaratamiz.',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'          => 'field_footer_columns',
					'label'        => 'Колонки навигации',
					'name'         => 'footer_columns',
					'type'         => 'repeater',
					'required'     => 1,
					'min'          => 1,
					'max'          => 4,
					'layout'       => 'block',
					'button_label' => 'Добавить колонку',
					'sub_fields'   => array(
						array(
							'key'      => 'field_footer_col_title_ru',
							'label'    => 'Заголовок (RU)',
							'name'     => 'title_ru',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '33' ),
						),
						array(
							'key'      => 'field_footer_col_title_en',
							'label'    => 'Заголовок (EN)',
							'name'     => 'title_en',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '33' ),
						),
						array(
							'key'      => 'field_footer_col_title_uz',
							'label'    => 'Заголовок (UZ)',
							'name'     => 'title_uz',
							'type'     => 'text',
							'required' => 1,
							'wrapper'  => array( 'width' => '34' ),
						),
						array(
							'key'          => 'field_footer_col_links',
							'label'        => 'Ссылки',
							'name'         => 'links',
							'type'         => 'repeater',
							'required'     => 1,
							'min'          => 1,
							'layout'       => 'block',
							'button_label' => 'Добавить ссылку',
							'sub_fields'   => array(
								array(
									'key'      => 'field_footer_link_label_ru',
									'label'    => 'Текст (RU)',
									'name'     => 'label_ru',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '33' ),
								),
								array(
									'key'      => 'field_footer_link_label_en',
									'label'    => 'Текст (EN)',
									'name'     => 'label_en',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '33' ),
								),
								array(
									'key'      => 'field_footer_link_label_uz',
									'label'    => 'Текст (UZ)',
									'name'     => 'label_uz',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '34' ),
								),
								array(
									'key'      => 'field_footer_link_url_ru',
									'label'    => 'Ссылка (RU)',
									'name'     => 'url_ru',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '28' ),
								),
								array(
									'key'      => 'field_footer_link_url_en',
									'label'    => 'Ссылка (EN)',
									'name'     => 'url_en',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '28' ),
								),
								array(
									'key'      => 'field_footer_link_url_uz',
									'label'    => 'Ссылка (UZ)',
									'name'     => 'url_uz',
									'type'     => 'text',
									'required' => 1,
									'wrapper'  => array( 'width' => '28' ),
								),
								array(
									'key'     => 'field_footer_link_external',
									'label'   => 'Внешняя ↗',
									'name'    => 'is_external',
									'type'    => 'true_false',
									'ui'      => 1,
									'wrapper' => array( 'width' => '16' ),
								),
							),
						),
					),
				),
				array(
					'key'         => 'field_footer_top_text_ru',
					'label'       => 'Кнопка «Наверх» (RU)',
					'name'        => 'footer_top_text_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Go to top',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_footer_top_text_en',
					'label'       => 'Кнопка «Наверх» (EN)',
					'name'        => 'footer_top_text_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Go to top',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_footer_top_text_uz',
					'label'       => 'Кнопка «Наверх» (UZ)',
					'name'        => 'footer_top_text_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Go to top',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'   => 'field_tab_mail',
					'label' => 'Заявки / Почта',
					'type'  => 'tab',
				),
				array(
					'key'          => 'field_mail_recipient',
					'label'        => 'Email получателя заявок',
					'name'         => 'mail_recipient',
					'type'         => 'text',
					'required'     => 1,
					'placeholder'  => 'info@digitalx.uz',
					'instructions' => 'Можно указать несколько адресов через запятую.',
					'wrapper'      => array( 'width' => '50' ),
				),
				array(
					'key'         => 'field_mail_subject',
					'label'       => 'Тема письма',
					'name'        => 'mail_subject',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Новая заявка с сайта DigitalX',
					'wrapper'     => array( 'width' => '50' ),
				),
				array(
					'key'         => 'field_mail_success_ru',
					'label'       => 'Сообщение об успехе (RU)',
					'name'        => 'mail_success_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Заявка отправлена! Мы скоро свяжемся с вами.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_mail_success_en',
					'label'       => 'Сообщение об успехе (EN)',
					'name'        => 'mail_success_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Request sent! We will contact you soon.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_mail_success_uz',
					'label'       => 'Сообщение об успехе (UZ)',
					'name'        => 'mail_success_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Ariza yuborildi! Tez orada bog‘lanamiz.',
					'wrapper'     => array( 'width' => '34' ),
				),
				array(
					'key'         => 'field_mail_error_ru',
					'label'       => 'Сообщение об ошибке (RU)',
					'name'        => 'mail_error_ru',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Не удалось отправить заявку. Попробуйте позже.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_mail_error_en',
					'label'       => 'Сообщение об ошибке (EN)',
					'name'        => 'mail_error_en',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Failed to send request. Please try again later.',
					'wrapper'     => array( 'width' => '33' ),
				),
				array(
					'key'         => 'field_mail_error_uz',
					'label'       => 'Сообщение об ошибке (UZ)',
					'name'        => 'mail_error_uz',
					'type'        => 'text',
					'required'    => 1,
					'placeholder' => 'Arizani yuborib bo‘lmadi. Keyinroq urinib ko‘ring.',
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
