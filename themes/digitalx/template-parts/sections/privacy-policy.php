<?php
while ( have_posts() ) :
	the_post();
	?>

<section class="privacy">
	<div class="container privacy__inner">
		<div class="privacy__head">
			<?php
			if ( function_exists( 'yoast_breadcrumb' ) ) {
				yoast_breadcrumb( '<nav class="privacy__breadcrumbs caption" aria-label="Breadcrumb">', '</nav>' );
			}
			?>

			<h1 class="privacy__title display-h1"><?php the_title(); ?></h1>
		</div>

		<div class="privacy__content body-md">
			<?php the_content(); ?>
		</div>
	</div>
</section>
<?php endwhile; ?>
