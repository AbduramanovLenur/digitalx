<?php
$sprite_path = get_template_directory() . '/dist/assets/icons/sprite.svg';
$sprite_ver  = file_exists( $sprite_path ) ? '?v=' . filemtime( $sprite_path ) : '';
define( 'DIGITALX_SPRITE', get_template_directory_uri() . '/dist/assets/icons/sprite.svg' . $sprite_ver );
define( 'DIGITALX_IMAGES', get_template_directory_uri() . '/dist/assets/images/' );
define( 'DIGITALX_VIDEOS', get_template_directory_uri() . '/dist/assets/videos/' );
define( 'DIGITALX_FONTS', get_template_directory_uri() . '/dist/assets/fonts/' );

require_once get_template_directory() . '/inc/acf-options.php';
require_once get_template_directory() . '/inc/cpt-products.php';
require_once get_template_directory() . '/inc/cpt-blog.php';
require_once get_template_directory() . '/inc/blocks.php';
require_once get_template_directory() . '/inc/acf-home.php';
require_once get_template_directory() . '/inc/acf-about.php';
require_once get_template_directory() . '/inc/contact-handler.php';

function digitalx_get_dist_asset( string $type, string $name ): ?array {
	$candidates = array(
		"/dist/{$type}/{$name}.min.{$type}",
		"/dist/{$type}/{$name}.{$type}",
	);

	foreach ( $candidates as $rel_path ) {
		$abs_path = get_template_directory() . $rel_path;
		if ( file_exists( $abs_path ) ) {
			return array(
				'uri'     => get_template_directory_uri() . $rel_path,
				'version' => filemtime( $abs_path ),
			);
		}
	}

	return null;
}

function digitalx_preload_fonts(): void {
	$fonts = array(
		'GoogleSans-Regular.woff2',
		'GoogleSans-Medium.woff2',
		'GoogleSans-Bold.woff2',
	);

	foreach ( $fonts as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin="anonymous">' . "\n",
			esc_url( DIGITALX_FONTS . $font )
		);
	}
}
add_action( 'wp_head', 'digitalx_preload_fonts', 1 );

function digitalx_scripts() {
	if ( is_page_template( 'template-home.php' ) ) {
		$index_css = digitalx_get_dist_asset( 'css', 'index' );
		if ( $index_css ) {
			wp_enqueue_style(
				'digitalx-main',
				$index_css['uri'],
				array(),
				$index_css['version'],
				'all'
			);
		}

		$index_js = digitalx_get_dist_asset( 'js', 'index' );
		if ( $index_js ) {
			wp_enqueue_script(
				'digitalx-main',
				$index_js['uri'],
				array(),
				$index_js['version'],
				true
			);
		}
	} elseif ( is_singular( 'dx_blog' ) ) {
		$blog_css = digitalx_get_dist_asset( 'css', 'single-blog' );
		if ( $blog_css ) {
			wp_enqueue_style(
				'digitalx-single-blog',
				$blog_css['uri'],
				array(),
				$blog_css['version'],
				'all'
			);
		}

		$blog_js = digitalx_get_dist_asset( 'js', 'single-blog' );
		if ( $blog_js ) {
			wp_enqueue_script(
				'digitalx-single-blog',
				$blog_js['uri'],
				array(),
				$blog_js['version'],
				true
			);
		}
	} elseif ( is_page_template( 'template-about.php' ) ) {
		$about_css = digitalx_get_dist_asset( 'css', 'about' );
		if ( $about_css ) {
			wp_enqueue_style(
				'digitalx-about',
				$about_css['uri'],
				array(),
				$about_css['version'],
				'all'
			);
		}

		$about_js = digitalx_get_dist_asset( 'js', 'about' );
		if ( $about_js ) {
			wp_enqueue_script(
				'digitalx-about',
				$about_js['uri'],
				array(),
				$about_js['version'],
				true
			);
		}
	} elseif ( is_page_template( 'template-privacy.php' ) ) {
		$privacy_css = digitalx_get_dist_asset( 'css', 'privacy' );
		if ( $privacy_css ) {
			wp_enqueue_style(
				'digitalx-privacy',
				$privacy_css['uri'],
				array(),
				$privacy_css['version'],
				'all'
			);
		}

		$privacy_js = digitalx_get_dist_asset( 'js', 'privacy' );
		if ( $privacy_js ) {
			wp_enqueue_script(
				'digitalx-privacy',
				$privacy_js['uri'],
				array(),
				$privacy_js['version'],
				true
			);
		}
	}

	if ( digitalx_is_snowfall_enabled() ) {
		$snowfall_css = digitalx_get_dist_asset( 'css', 'snowfall' );
		if ( $snowfall_css ) {
			wp_enqueue_style(
				'digitalx-snowfall',
				$snowfall_css['uri'],
				array(),
				$snowfall_css['version'],
				'all'
			);
		}

		$snowfall_js = digitalx_get_dist_asset( 'js', 'snowfall' );
		if ( $snowfall_js ) {
			wp_enqueue_script(
				'digitalx-snowfall',
				$snowfall_js['uri'],
				array(),
				$snowfall_js['version'],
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
