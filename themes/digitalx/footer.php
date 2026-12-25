		</main>
		<?php get_template_part( 'widgets/footer' ); ?>
		<?php get_template_part( 'modals/mobile-menu' ); ?>
		<?php if ( digitalx_is_snowfall_enabled() ) : ?>
			<canvas class="snowfall" data-snowfall aria-hidden="true"></canvas>
		<?php endif; ?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
