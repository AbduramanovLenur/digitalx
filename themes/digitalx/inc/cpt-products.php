<?php
/**
 * Custom Post Type: Products (Наши продукты)
 * Taxonomy: Product Categories (Категории продуктов)
 * Polylang translatable + ACF fields.
 *
 * Single page is disabled for now (public => false, publicly_queryable => false).
 * When a single page is needed later, switch public/publicly_queryable to true
 * and set rewrite => array( 'slug' => 'products' ).
 */

function digitalx_register_products_cpt(): void {
	$labels = array(
		'name'                  => 'Продукты',
		'singular_name'         => 'Продукт',
		'menu_name'             => 'Продукты',
		'name_admin_bar'        => 'Продукт',
		'add_new'               => 'Добавить продукт',
		'add_new_item'          => 'Добавить новый продукт',
		'new_item'              => 'Новый продукт',
		'edit_item'             => 'Редактировать продукт',
		'view_item'             => 'Просмотреть продукт',
		'all_items'             => 'Все продукты',
		'search_items'          => 'Искать продукты',
		'not_found'             => 'Продукты не найдены',
		'not_found_in_trash'    => 'В корзине продуктов не найдено',
		'featured_image'        => 'Изображение продукта',
		'set_featured_image'    => 'Установить изображение продукта',
		'remove_featured_image' => 'Удалить изображение продукта',
		'use_featured_image'    => 'Использовать как изображение продукта',
	);

	register_post_type(
		'dx_product',
		array(
			'labels'              => $labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-screenoptions',
			'supports'            => array( 'title', 'thumbnail', 'page-attributes' ),
		)
	);

	$tax_labels = array(
		'name'              => 'Категории продуктов',
		'singular_name'     => 'Категория продукта',
		'search_items'      => 'Искать категории',
		'all_items'         => 'Все категории',
		'parent_item'       => 'Родительская категория',
		'parent_item_colon' => 'Родительская категория:',
		'edit_item'         => 'Редактировать категорию',
		'update_item'       => 'Обновить категорию',
		'add_new_item'      => 'Добавить категорию',
		'new_item_name'     => 'Название новой категории',
		'menu_name'         => 'Категории',
	);

	register_taxonomy(
		'dx_product_cat',
		array( 'dx_product' ),
		array(
			'labels'             => $tax_labels,
			'hierarchical'       => true,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_admin_column'  => true,
			'show_in_nav_menus'  => false,
			'show_in_rest'       => true,
			'rewrite'            => false,
			'query_var'          => false,
		)
	);
}
add_action( 'init', 'digitalx_register_products_cpt' );

/**
 * Enable Polylang translation support for dx_product CPT and dx_product_cat taxonomy.
 */
add_filter(
	'pll_get_post_types',
	function ( array $post_types, bool $is_settings ): array {
		$post_types['dx_product'] = 'dx_product';
		return $post_types;
	},
	10,
	2
);

add_filter(
	'pll_get_taxonomies',
	function ( array $taxonomies, bool $is_settings ): array {
		$taxonomies['dx_product_cat'] = 'dx_product_cat';
		return $taxonomies;
	},
	10,
	2
);

/**
 * Polylang runs set_current_language() on setup_theme (before theme CPT/taxonomy registration on init).
 * Re-run it on dx_product / dx_product_cat admin screens so the category metabox filters terms by the post's language.
 */
add_action(
	'init',
	function (): void {
		if ( ! is_admin() || ! function_exists( 'PLL' ) ) {
			return;
		}

		$pll = PLL();
		if ( ! is_object( $pll ) || ! method_exists( $pll, 'set_current_language' ) ) {
			return;
		}

		$pagenow   = $GLOBALS['pagenow'] ?? '';
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$taxonomy  = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		$post_id   = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;

		$is_product_screen = (
			( 'post-new.php' === $pagenow && 'dx_product' === $post_type ) ||
			( 'post.php' === $pagenow && $post_id > 0 && 'dx_product' === get_post_type( $post_id ) ) ||
			( in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && 'dx_product_cat' === $taxonomy )
		);

		if ( $is_product_screen ) {
			if ( isset( $pll->model->cache ) && method_exists( $pll->model->cache, 'clean' ) ) {
				$pll->model->cache->clean( 'post_types' );
				$pll->model->cache->clean( 'taxonomies' );
			}
			$pll->set_current_language();
		}
	},
	20
);

/**
 * Register ACF fields for dx_product CPT.
 */
add_action(
	'acf/init',
	function (): void {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}

		acf_add_local_field_group(
			array(
				'key'                   => 'group_dx_product',
				'title'                 => 'Данные продукта',
				'fields'                => array(
					array(
						'key'          => 'field_dx_product_meta_code',
						'label'        => 'Код в шапке карточки (слева)',
						'name'         => 'product_meta_code',
						'type'         => 'text',
						'instructions' => 'Если оставить пустым, сформируется автоматически: CF-01 / НАЗВАНИЕ.',
						'placeholder'  => 'Например: CF-01 / FONOTEKA',
						'wrapper'      => array( 'width' => '50' ),
					),
					array(
						'key'         => 'field_dx_product_badge',
						'label'       => 'Подпись в шапке карточки (справа)',
						'name'        => 'product_badge',
						'type'        => 'text',
						'placeholder' => 'Например: Собственный продукт',
						'wrapper'     => array( 'width' => '50' ),
					),
					array(
						'key'         => 'field_dx_product_description',
						'label'       => 'Краткое описание',
						'name'        => 'product_description',
						'type'        => 'textarea',
						'rows'        => 4,
						'required'    => 1,
						'placeholder' => 'Введите краткое описание продукта для карточки',
					),
					array(
						'key'          => 'field_dx_product_specs',
						'label'        => 'Характеристики (список ключ — значение)',
						'name'         => 'product_specs',
						'type'         => 'repeater',
						'layout'       => 'table',
						'button_label' => 'Добавить характеристику',
						'sub_fields'   => array(
							array(
								'key'         => 'field_dx_product_spec_label',
								'label'       => 'Название',
								'name'        => 'label',
								'type'        => 'text',
								'required'    => 1,
								'placeholder' => 'Например: Категория, Платформа, Рынок',
								'wrapper'     => array( 'width' => '40' ),
							),
							array(
								'key'         => 'field_dx_product_spec_value',
								'label'       => 'Значение',
								'name'        => 'value',
								'type'        => 'text',
								'required'    => 1,
								'placeholder' => 'Например: Music tech, Стриминг',
								'wrapper'     => array( 'width' => '60' ),
							),
						),
					),
					array(
						'key'         => 'field_dx_product_link_label',
						'label'       => 'Текст ссылки',
						'name'        => 'product_link_label',
						'type'        => 'text',
						'placeholder' => 'По умолчанию берётся из настроек секции (Подробнее о проекте)',
						'wrapper'     => array( 'width' => '40' ),
					),
					array(
						'key'         => 'field_dx_product_link_url',
						'label'       => 'URL ссылки',
						'name'        => 'product_link_url',
						'type'        => 'text',
						'placeholder' => 'Например: https://example.com или #contact',
						'wrapper'     => array( 'width' => '40' ),
					),
					array(
						'key'           => 'field_dx_product_link_external',
						'label'         => 'В новой вкладке',
						'name'          => 'product_link_external',
						'type'          => 'true_false',
						'ui'            => 1,
						'default_value' => 0,
						'wrapper'       => array( 'width' => '20' ),
					),
				),
				'location'              => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'dx_product',
						),
					),
				),
				'position'              => 'normal',
				'style'                 => 'default',
				'label_placement'       => 'top',
				'instruction_placement' => 'label',
				'hide_on_screen'        => array( 'the_content', 'excerpt', 'discussion', 'comments', 'author' ),
				'active'                => true,
			)
		);
	}
);
