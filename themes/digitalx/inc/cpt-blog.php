<?php
function digitalx_register_blog_cpt(): void {
	$labels = array(
		'name'                  => 'Блог',
		'singular_name'         => 'Заметка',
		'menu_name'             => 'Блог',
		'name_admin_bar'        => 'Заметка',
		'add_new'               => 'Добавить заметку',
		'add_new_item'          => 'Добавить новую заметку',
		'new_item'              => 'Новая заметка',
		'edit_item'             => 'Редактировать заметку',
		'view_item'             => 'Просмотреть заметку',
		'all_items'             => 'Все заметки',
		'search_items'          => 'Искать заметки',
		'not_found'             => 'Заметки не найдены',
		'not_found_in_trash'    => 'В корзине заметок не найдено',
		'featured_image'        => 'Обложка заметки',
		'set_featured_image'    => 'Установить обложку заметки',
		'remove_featured_image' => 'Удалить обложку заметки',
		'use_featured_image'    => 'Использовать как обложку заметки',
	);

	register_post_type(
		'dx_blog',
		array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => true,
			'show_in_rest'        => true,
			'has_archive'         => false,
			'rewrite'             => array(
				'slug'       => 'blog',
				'with_front' => false,
			),
			'menu_position'       => 22,
			'menu_icon'           => 'dashicons-edit-page',
			'supports'            => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
		)
	);

	$tax_labels = array(
		'name'              => 'Категории блога',
		'singular_name'     => 'Категория блога',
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
		'dx_blog_cat',
		array( 'dx_blog' ),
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
add_action( 'init', 'digitalx_register_blog_cpt' );

function digitalx_pll_blog_post_types( array $post_types, bool $is_settings ): array {
	$post_types['dx_blog'] = 'dx_blog';
	return $post_types;
}
add_filter( 'pll_get_post_types', 'digitalx_pll_blog_post_types', 10, 2 );

function digitalx_pll_blog_taxonomies( array $taxonomies, bool $is_settings ): array {
	$taxonomies['dx_blog_cat'] = 'dx_blog_cat';
	return $taxonomies;
}
add_filter( 'pll_get_taxonomies', 'digitalx_pll_blog_taxonomies', 10, 2 );

function digitalx_pll_blog_sync_admin_lang(): void {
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

	$is_blog_screen = (
		( 'post-new.php' === $pagenow && 'dx_blog' === $post_type ) ||
		( 'post.php' === $pagenow && $post_id > 0 && 'dx_blog' === get_post_type( $post_id ) ) ||
		( in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && 'dx_blog_cat' === $taxonomy )
	);

	if ( $is_blog_screen ) {
		if ( isset( $pll->model->cache ) && method_exists( $pll->model->cache, 'clean' ) ) {
			$pll->model->cache->clean( 'post_types' );
			$pll->model->cache->clean( 'taxonomies' );
		}
		$pll->set_current_language();
	}
}
add_action( 'init', 'digitalx_pll_blog_sync_admin_lang', 20 );

function digitalx_get_blog_read_time( int $post_id ): string {
	$custom = function_exists( 'get_field' ) ? trim( (string) get_field( 'blog_read_time', $post_id ) ) : '';
	if ( ! empty( $custom ) ) {
		return $custom;
	}

	$content    = (string) get_post_field( 'post_content', $post_id );
	$plain_text = trim( wp_strip_all_tags( strip_shortcodes( $content ) ) );
	if ( empty( $plain_text ) ) {
		return '';
	}

	$words   = preg_split( '/\s+/u', $plain_text, -1, PREG_SPLIT_NO_EMPTY );
	$minutes = max( 1, (int) ceil( count( $words ) / 180 ) );

	$lang = function_exists( 'digitalx_get_lang' ) ? digitalx_get_lang() : 'ru';
	if ( 'en' === $lang ) {
		return $minutes . ' min read';
	}
	if ( 'uz' === $lang ) {
		return $minutes . ' daqiqa o‘qish';
	}

	return $minutes . ' мин чтения';
}

function digitalx_register_blog_fields(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
			array(
				'key'                   => 'group_dx_blog',
				'title'                 => 'Данные заметки',
				'fields'                => array(
					array(
						'key'          => 'field_dx_blog_note_code',
						'label'        => 'Номер / код заметки',
						'name'         => 'blog_note_code',
						'type'         => 'text',
						'instructions' => 'Если оставить пустым, сформируется автоматически: NOTE 01.',
						'placeholder'  => 'Например: NOTE 01',
						'wrapper'      => array( 'width' => '34' ),
					),
					array(
						'key'          => 'field_dx_blog_read_time',
						'label'        => 'Время чтения',
						'name'         => 'blog_read_time',
						'type'         => 'text',
						'instructions' => 'Если оставить пустым, рассчитается автоматически по тексту.',
						'placeholder'  => 'Например: 5 мин чтения',
						'wrapper'      => array( 'width' => '33' ),
					),
					array(
						'key'         => 'field_dx_blog_read_more_label',
						'label'       => 'Текст ссылки в карточке',
						'name'        => 'blog_read_more_label',
						'type'        => 'text',
						'placeholder' => 'По умолчанию из секции (Читать заметку)',
						'wrapper'     => array( 'width' => '33' ),
					),
					array(
						'key'         => 'field_dx_blog_excerpt',
						'label'       => 'Краткое описание (лид)',
						'name'        => 'blog_excerpt',
						'type'        => 'textarea',
						'rows'        => 3,
						'required'    => 1,
						'placeholder' => 'Краткий анонс для карточки на главной и подзаголовка статьи',
					),
				),
				'location'              => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'dx_blog',
						),
					),
				),
				'position'              => 'acf_after_title',
				'style'                 => 'default',
				'label_placement'       => 'top',
				'instruction_placement' => 'label',
			'active'                => true,
		)
	);
}
add_action( 'acf/init', 'digitalx_register_blog_fields' );

function digitalx_blog_yoast_breadcrumbs( array $links ): array {
	if ( ! is_singular( 'dx_blog' ) || count( $links ) <= 2 ) {
		return $links;
	}

	return array( $links[0], end( $links ) );
}
add_filter( 'wpseo_breadcrumb_links', 'digitalx_blog_yoast_breadcrumbs' );

function digitalx_redirect_blog_archive(): void {
	if ( is_admin() ) {
		return;
	}

	$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$request_path = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );

	if ( is_post_type_archive( 'dx_blog' ) || ( is_404() && preg_match( '#^(?:(?:ru|en|uz)/)?blog$#i', $request_path ) ) ) {
		$home_url = function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' );
		wp_safe_redirect( $home_url, 302 );
		exit;
	}
}
add_action( 'template_redirect', 'digitalx_redirect_blog_archive' );
