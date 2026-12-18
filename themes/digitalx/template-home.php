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
?>
<div class="process-pin" data-process-pin>
	<div class="process-pin__sticky">
		<?php
		get_template_part( 'template-parts/sections/process' );
		get_template_part( 'template-parts/sections/blog' );
		?>
	</div>
</div>
<?php
get_template_part( 'template-parts/sections/contact' );

get_footer();
