<?php
	if ( ! function_exists( 'get_field' ) ) {
		return;
	}

	$post_id             = get_the_ID();
	$anchor_id           = ltrim( trim( (string) get_field( 'contact_anchor_id', $post_id ) ), '#' );
	$overline            = trim( (string) get_field( 'contact_overline', $post_id ) );
	$title               = trim( (string) get_field( 'contact_title', $post_id ) );
	$subtitle            = trim( (string) get_field( 'contact_subtitle', $post_id ) );
	$steps_title         = trim( (string) get_field( 'contact_steps_title', $post_id ) );
	$steps               = get_field( 'contact_steps', $post_id );
	$name_label          = trim( (string) get_field( 'contact_name_label', $post_id ) );
	$name_placeholder    = trim( (string) get_field( 'contact_name_placeholder', $post_id ) );
	$name_required       = (bool) get_field( 'contact_name_required', $post_id );
	$company_label       = trim( (string) get_field( 'contact_company_label', $post_id ) );
	$company_placeholder = trim( (string) get_field( 'contact_company_placeholder', $post_id ) );
	$company_required    = (bool) get_field( 'contact_company_required', $post_id );
	$phone_label         = trim( (string) get_field( 'contact_phone_label', $post_id ) );
	$phone_placeholder   = trim( (string) get_field( 'contact_phone_placeholder', $post_id ) );
	$phone_required      = (bool) get_field( 'contact_phone_required', $post_id );
	$email_label         = trim( (string) get_field( 'contact_email_label', $post_id ) );
	$email_placeholder   = trim( (string) get_field( 'contact_email_placeholder', $post_id ) );
	$email_required      = (bool) get_field( 'contact_email_required', $post_id );
	$type_label          = trim( (string) get_field( 'contact_type_label', $post_id ) );
	$type_required       = (bool) get_field( 'contact_type_required', $post_id );
	$project_types       = get_field( 'contact_project_types', $post_id );
	$budget_label        = trim( (string) get_field( 'contact_budget_label', $post_id ) );
	$budget_placeholder  = trim( (string) get_field( 'contact_budget_placeholder', $post_id ) );
	$budget_required     = (bool) get_field( 'contact_budget_required', $post_id );
	$budgets             = get_field( 'contact_budgets', $post_id );
	$message_label       = trim( (string) get_field( 'contact_message_label', $post_id ) );
	$message_placeholder = trim( (string) get_field( 'contact_message_placeholder', $post_id ) );
	$message_required    = (bool) get_field( 'contact_message_required', $post_id );
	$file_title          = trim( (string) get_field( 'contact_file_title', $post_id ) );
	$file_hint           = trim( (string) get_field( 'contact_file_hint', $post_id ) );
	$file_required       = (bool) get_field( 'contact_file_required', $post_id );
	$consent             = trim( (string) get_field( 'contact_consent', $post_id ) );
	$submit_label        = trim( (string) get_field( 'contact_submit_label', $post_id ) );
	$consent_allowed     = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'br'     => array(),
		'span'   => array(),
	);

	if ( empty( $title ) && empty( $submit_label ) ) {
		return;
	}
?>
<section class="contact"<?php echo ! empty( $anchor_id ) ? ' id="' . esc_attr( $anchor_id ) . '"' : ''; ?>>
	<div class="container contact__inner section-inner">
		<div class="contact__card">
			<div class="contact__info">
				<?php if ( ! empty( $overline ) ) : ?>
					<p class="contact__overline overline"><?php echo esc_html( $overline ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $title ) ) : ?>
					<h2 class="contact__title heading-h2"><?php echo esc_html( $title ); ?></h2>
				<?php endif; ?>

				<?php if ( ! empty( $subtitle ) ) : ?>
					<p class="contact__subtitle body-md"><?php echo esc_html( $subtitle ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $steps_title ) || ( is_array( $steps ) && ! empty( $steps ) ) ) : ?>
					<div class="contact__steps-block">
						<?php if ( ! empty( $steps_title ) ) : ?>
							<p class="contact__steps-title overline"><?php echo esc_html( $steps_title ); ?></p>
						<?php endif; ?>

						<?php if ( is_array( $steps ) && ! empty( $steps ) ) : ?>
							<ol class="contact__steps">
								<?php foreach ( $steps as $index => $step ) : ?>
									<?php
									$step_title = trim( (string) ( $step['title'] ?? '' ) );
									$step_text  = trim( (string) ( $step['text'] ?? '' ) );
									if ( empty( $step_title ) && empty( $step_text ) ) {
										continue;
									}
									?>
									<li class="contact__step">
										<span class="contact__step-num label-link"><?php echo esc_html( (string) ( $index + 1 ) ); ?></span>
										<div class="contact__step-body">
											<?php if ( ! empty( $step_title ) ) : ?>
												<p class="contact__step-title heading-h5"><?php echo esc_html( $step_title ); ?></p>
											<?php endif; ?>
											<?php if ( ! empty( $step_text ) ) : ?>
												<p class="contact__step-text body-sm"><?php echo esc_html( $step_text ); ?></p>
											<?php endif; ?>
										</div>
									</li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="contact__form-wrap">
				<form
					class="contact__form"
					action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
					method="post"
					enctype="multipart/form-data"
					data-contact-form
				>
					<?php $form_ts = time(); ?>
					<input type="hidden" name="action" value="digitalx_send_contact">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'digitalx_contact_nonce' ) ); ?>">
					<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $post_id ); ?>">
					<input type="hidden" name="lang" value="<?php echo esc_attr( function_exists( 'digitalx_get_lang' ) ? digitalx_get_lang() : 'ru' ); ?>">
					<input type="hidden" name="form_ts" value="<?php echo esc_attr( (string) $form_ts ); ?>">
					<input type="hidden" name="form_sig" value="<?php echo esc_attr( function_exists( 'digitalx_contact_sign_timestamp' ) ? digitalx_contact_sign_timestamp( $form_ts ) : '' ); ?>">
					<input class="contact__hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
					<div class="contact__row">
						<div class="contact__field">
							<?php if ( ! empty( $name_label ) ) : ?>
								<label class="contact__label caption" for="contact-name">
									<?php echo esc_html( rtrim( $name_label, ' *' ) ); ?>
									<?php if ( $name_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</label>
							<?php endif; ?>
							<input
								class="contact__input body-sm"
								id="contact-name"
								type="text"
								name="name"
								placeholder="<?php echo esc_attr( $name_placeholder ); ?>"
								<?php echo $name_required ? 'required' : ''; ?>
							>
						</div>

						<div class="contact__field">
							<?php if ( ! empty( $company_label ) ) : ?>
								<label class="contact__label caption" for="contact-company">
									<?php echo esc_html( rtrim( $company_label, ' *' ) ); ?>
									<?php if ( $company_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</label>
							<?php endif; ?>
							<input
								class="contact__input body-sm"
								id="contact-company"
								type="text"
								name="company"
								placeholder="<?php echo esc_attr( $company_placeholder ); ?>"
								<?php echo $company_required ? 'required' : ''; ?>
							>
						</div>
					</div>

					<div class="contact__row">
						<div class="contact__field">
							<?php if ( ! empty( $phone_label ) ) : ?>
								<label class="contact__label caption" for="contact-phone">
									<?php echo esc_html( rtrim( $phone_label, ' *' ) ); ?>
									<?php if ( $phone_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</label>
							<?php endif; ?>
							<input
								class="contact__input body-sm"
								id="contact-phone"
								type="tel"
								name="phone"
								placeholder="<?php echo esc_attr( $phone_placeholder ); ?>"
								<?php echo $phone_required ? 'required' : ''; ?>
							>
						</div>

						<div class="contact__field">
							<?php if ( ! empty( $email_label ) ) : ?>
								<label class="contact__label caption" for="contact-email">
									<?php echo esc_html( rtrim( $email_label, ' *' ) ); ?>
									<?php if ( $email_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</label>
							<?php endif; ?>
							<input
								class="contact__input body-sm"
								id="contact-email"
								type="email"
								name="email"
								placeholder="<?php echo esc_attr( $email_placeholder ); ?>"
								<?php echo $email_required ? 'required' : ''; ?>
							>
						</div>
					</div>

					<?php if ( is_array( $project_types ) && ! empty( $project_types ) ) : ?>
						<div class="contact__field">
							<?php if ( ! empty( $type_label ) ) : ?>
								<span class="contact__label caption">
									<?php echo esc_html( rtrim( $type_label, ' *' ) ); ?>
									<?php if ( $type_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</span>
							<?php endif; ?>

							<div class="contact__chips"<?php echo $type_required ? ' data-contact-required-group' : ''; ?>>
								<?php foreach ( $project_types as $type_index => $type_item ) : ?>
									<?php
									$item_label = trim( (string) ( $type_item['label'] ?? '' ) );
									if ( empty( $item_label ) ) {
										continue;
									}
									?>
									<label class="contact__chip">
										<input
											class="contact__chip-input"
											type="checkbox"
											name="project_type[]"
											value="<?php echo esc_attr( $item_label ); ?>"
											<?php echo ( $type_required && 0 === $type_index ) ? 'required' : ''; ?>
										>
										<span class="contact__chip-body body-sm">
											<svg class="contact__chip-check" width="14" height="14" aria-hidden="true">
												<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-check' ); ?>"></use>
											</svg>
											<span><?php echo esc_html( $item_label ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( is_array( $budgets ) && ! empty( $budgets ) ) : ?>
						<div class="contact__field">
							<?php if ( ! empty( $budget_label ) ) : ?>
								<label class="contact__label caption" for="contact-budget">
									<?php echo esc_html( rtrim( $budget_label, ' *' ) ); ?>
									<?php if ( $budget_required ) : ?>
										<span class="contact__required" aria-hidden="true">*</span>
									<?php endif; ?>
								</label>
							<?php endif; ?>

							<div class="contact__select-wrap">
								<select class="contact__select body-sm" id="contact-budget" name="budget"<?php echo $budget_required ? ' required' : ''; ?>>
									<?php if ( ! empty( $budget_placeholder ) ) : ?>
										<option value="" disabled selected><?php echo esc_html( $budget_placeholder ); ?></option>
									<?php endif; ?>
									<?php foreach ( $budgets as $budget_item ) : ?>
										<?php
										$budget_text = trim( (string) ( $budget_item['label'] ?? '' ) );
										if ( empty( $budget_text ) ) {
											continue;
										}
										?>
										<option value="<?php echo esc_attr( $budget_text ); ?>"><?php echo esc_html( $budget_text ); ?></option>
									<?php endforeach; ?>
								</select>
								<svg class="contact__select-icon" width="18" height="18" aria-hidden="true">
									<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-chevron-down' ); ?>"></use>
								</svg>
							</div>
						</div>
					<?php endif; ?>

					<div class="contact__field">
						<?php if ( ! empty( $message_label ) ) : ?>
							<label class="contact__label caption" for="contact-comment">
								<?php echo esc_html( rtrim( $message_label, ' *' ) ); ?>
								<?php if ( $message_required ) : ?>
									<span class="contact__required" aria-hidden="true">*</span>
								<?php endif; ?>
							</label>
						<?php endif; ?>
						<textarea
							class="contact__textarea body-sm"
							id="contact-comment"
							name="comment"
							rows="4"
							placeholder="<?php echo esc_attr( $message_placeholder ); ?>"
							<?php echo $message_required ? 'required' : ''; ?>
						></textarea>
					</div>

					<?php if ( ! empty( $file_title ) || ! empty( $file_hint ) ) : ?>
						<label class="contact__dropzone" data-contact-dropzone>
							<input
								class="contact__file-input"
								type="file"
								name="attachment"
								accept=".pdf,.docx,.pptx,.zip"
								data-contact-file-input
								<?php echo $file_required ? 'required' : ''; ?>
							>
							<svg class="contact__dropzone-icon" width="20" height="20" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-paperclip' ); ?>"></use>
							</svg>
							<span class="contact__dropzone-text">
								<?php if ( ! empty( $file_title ) ) : ?>
									<span class="contact__dropzone-title label-nav" data-contact-file-title>
										<?php echo esc_html( rtrim( $file_title, ' *' ) ); ?>
										<?php if ( $file_required ) : ?>
											<span class="contact__required" aria-hidden="true">*</span>
										<?php endif; ?>
									</span>
								<?php endif; ?>
								<?php if ( ! empty( $file_hint ) ) : ?>
									<span class="contact__dropzone-hint caption" data-contact-file-hint><?php echo esc_html( $file_hint ); ?></span>
								<?php endif; ?>
							</span>
							<button
								class="contact__dropzone-remove"
								type="button"
								data-contact-file-remove
								aria-label="<?php esc_attr_e( 'Удалить файл', 'digitalx' ); ?>"
							>
								<svg width="14" height="14" aria-hidden="true">
									<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-close' ); ?>"></use>
								</svg>
							</button>
						</label>
					<?php endif; ?>

					<?php if ( ! empty( $consent ) ) : ?>
						<label class="contact__consent">
							<input class="contact__checkbox-input" type="checkbox" name="consent" required>
							<span class="contact__checkbox-box" aria-hidden="true">
								<svg class="contact__checkbox-icon" width="14" height="14">
									<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-check' ); ?>"></use>
								</svg>
							</span>
							<span class="contact__consent-text body-sm">
								<?php echo wp_kses( $consent, $consent_allowed ); ?>
							</span>
						</label>
					<?php endif; ?>

					<?php if ( ! empty( $submit_label ) ) : ?>
						<button class="contact__submit label-btn" type="submit" data-contact-submit>
							<span><?php echo esc_html( $submit_label ); ?></span>
							<svg class="contact__submit-icon" width="16" height="16" aria-hidden="true">
								<use href="<?php echo esc_url( DIGITALX_SPRITE . '#icon-send' ); ?>"></use>
							</svg>
						</button>
					<?php endif; ?>

					<p class="contact__status body-sm" data-contact-status role="status" aria-live="polite"></p>
				</form>
			</div>
		</div>
	</div>
</section>
