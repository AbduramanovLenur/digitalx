<?php
/**
 * Template Name: Home Page
 */

get_header();

get_template_part( 'template-parts/sections/hero' );
get_template_part( 'template-parts/sections/highlights' );
get_template_part( 'template-parts/sections/about' );
get_template_part( 'template-parts/sections/services' );
get_template_part( 'template-parts/sections/products' );
get_template_part( 'template-parts/sections/manifesto' );
get_template_part( 'template-parts/sections/process' );
get_template_part( 'template-parts/sections/blog' );
get_template_part( 'template-parts/sections/contact' );

get_footer();
