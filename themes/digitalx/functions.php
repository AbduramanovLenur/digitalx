<?php
$sprite_path = get_template_directory() . '/dist/assets/icons/sprite.svg';
$sprite_ver  = file_exists( $sprite_path ) ? '?v=' . filemtime( $sprite_path ) : '';
define( 'DIGITALX_SPRITE', get_template_directory_uri() . '/dist/assets/icons/sprite.svg' . $sprite_ver );
define( 'DIGITALX_IMAGES', get_template_directory_uri() . '/dist/assets/images/' );

require_once get_template_directory() . '/inc/acf-options.php';
require_once get_template_directory() . '/inc/acf-home.php';
require_once get_template_directory() . '/inc/contact-handler.php';

function digitalx_scripts() {
	if ( is_page_template( 'template-home.php' ) ) {
		$index_css = get_template_directory() . '/dist/css/pages/index.css';
		if ( file_exists( $index_css ) ) {
			wp_enqueue_style(
				'digitalx-main',
				get_template_directory_uri() . '/dist/css/pages/index.css',
				array(),
				filemtime( $index_css ),
				'all'
			);
		}

		$index_js = get_template_directory() . '/dist/js/index.js';
		if ( file_exists( $index_js ) ) {
			wp_enqueue_script(
				'digitalx-main',
				get_template_directory_uri() . '/dist/js/index.js',
				array(),
				filemtime( $index_js ),
				true
			);
		}
	}
}
add_action( 'wp_enqueue_scripts', 'digitalx_scripts' );

function digitalx_setup() {
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support(
		'html5',
		array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		)
	);
}
add_action( 'after_setup_theme', 'digitalx_setup' );

function digitalx_content_width() {
	$GLOBALS['content_width'] = apply_filters( 'digitalx_content_width', 640 );
}
add_action( 'after_setup_theme', 'digitalx_content_width', 0 );
