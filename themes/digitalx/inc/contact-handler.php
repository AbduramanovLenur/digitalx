<?php
defined( 'ABSPATH' ) || exit;

function digitalx_contact_get_message( string $type, string $lang ): string {
	$allowed_langs = array( 'ru', 'en', 'uz' );
	$safe_lang     = in_array( $lang, $allowed_langs, true ) ? $lang : 'ru';
	$field_name    = 'mail_' . $type . '_' . $safe_lang;
	$value         = function_exists( 'get_field' ) ? trim( (string) get_field( $field_name, 'option' ) ) : '';

	if ( ! empty( $value ) ) {
		return $value;
	}

	if ( 'success' === $type ) {
		return 'Заявка отправлена!';
	}

	return 'Не удалось отправить заявку. Попробуйте позже.';
}

function digitalx_contact_get_client_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
}

function digitalx_contact_sign_timestamp( int $ts ): string {
	return wp_hash( $ts . '|digitalx_contact_ts' );
}

function digitalx_contact_is_valid_origin(): bool {
	if ( empty( $_SERVER['HTTP_ORIGIN'] ) ) {
		return true;
	}
	$origin_host = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST );
	$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
	return ! empty( $origin_host ) && ! empty( $site_host ) && 0 === strcasecmp( $origin_host, $site_host );
}

function digitalx_contact_is_rate_limited(): bool {
	$ip           = digitalx_contact_get_client_ip();
	$ip_hash      = md5( $ip );
	$cooldown_key = 'digitalx_contact_cd_' . $ip_hash;
	$window_key   = 'digitalx_contact_rl_' . $ip_hash;

	if ( get_transient( $cooldown_key ) ) {
		return true;
	}

	$count = (int) get_transient( $window_key );
	if ( $count >= 5 ) {
		return true;
	}

	set_transient( $cooldown_key, 1, 15 );
	set_transient( $window_key, $count + 1, 10 * MINUTE_IN_SECONDS );
	return false;
}

function digitalx_contact_get_recipients(): array {
	$raw        = function_exists( 'get_field' ) ? (string) get_field( 'mail_recipient', 'option' ) : '';
	$candidates = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
	$recipients = array();

	foreach ( $candidates as $candidate ) {
		$clean = sanitize_email( $candidate );
		if ( is_email( $clean ) ) {
			$recipients[] = $clean;
		}
	}

	if ( empty( $recipients ) ) {
		$admin_email = sanitize_email( (string) get_option( 'admin_email' ) );
		if ( is_email( $admin_email ) ) {
			$recipients[] = $admin_email;
		}
	}

	return array_values( array_unique( $recipients ) );
}

function digitalx_handle_contact_form(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_send_json_error( array( 'message' => 'Method not allowed.' ), 405 );
	}

	$lang        = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : 'ru';
	$success_msg = digitalx_contact_get_message( 'success', $lang );
	$error_msg   = digitalx_contact_get_message( 'error', $lang );

	if ( ! digitalx_contact_is_valid_origin() || ! check_ajax_referer( 'digitalx_contact_nonce', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => $error_msg ), 403 );
	}

	$honeypot = isset( $_POST['website'] ) ? trim( (string) wp_unslash( $_POST['website'] ) ) : '';
	if ( ! empty( $honeypot ) ) {
		wp_send_json_success( array( 'message' => $success_msg ) );
	}

	$form_ts  = isset( $_POST['form_ts'] ) ? absint( $_POST['form_ts'] ) : 0;
	$form_sig = isset( $_POST['form_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['form_sig'] ) ) : '';
	$elapsed  = time() - $form_ts;
	if (
		$form_ts <= 0 ||
		! hash_equals( digitalx_contact_sign_timestamp( $form_ts ), $form_sig ) ||
		$elapsed < 2 ||
		$elapsed > 12 * HOUR_IN_SECONDS
	) {
		wp_send_json_error( array( 'message' => $error_msg ), 403 );
	}

	if ( digitalx_contact_is_rate_limited() ) {
		wp_send_json_error( array( 'message' => $error_msg ), 429 );
	}

	$post_id      = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$valid_source = $post_id > 0 && 'template-home.php' === get_page_template_slug( $post_id ) && function_exists( 'get_field' );

	$name_required    = $valid_source ? (bool) get_field( 'contact_name_required', $post_id ) : true;
	$company_required = $valid_source ? (bool) get_field( 'contact_company_required', $post_id ) : false;
	$phone_required   = $valid_source ? (bool) get_field( 'contact_phone_required', $post_id ) : true;
	$email_required   = $valid_source ? (bool) get_field( 'contact_email_required', $post_id ) : false;
	$type_required    = $valid_source ? (bool) get_field( 'contact_type_required', $post_id ) : true;
	$budget_required  = $valid_source ? (bool) get_field( 'contact_budget_required', $post_id ) : false;
	$message_required = $valid_source ? (bool) get_field( 'contact_message_required', $post_id ) : false;
	$file_required    = $valid_source ? (bool) get_field( 'contact_file_required', $post_id ) : false;

	$name    = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 120 ) : '';
	$company = isset( $_POST['company'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['company'] ) ), 0, 150 ) : '';
	$phone   = isset( $_POST['phone'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['phone'] ) ), 0, 40 ) : '';
	$email   = isset( $_POST['email'] ) ? mb_substr( sanitize_email( wp_unslash( $_POST['email'] ) ), 0, 150 ) : '';
	$budget  = isset( $_POST['budget'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['budget'] ) ), 0, 100 ) : '';
	$comment = isset( $_POST['comment'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ), 0, 3000 ) : '';
	$consent = ! empty( $_POST['consent'] );

	$raw_types     = isset( $_POST['project_type'] ) && is_array( $_POST['project_type'] ) ? array_slice( wp_unslash( $_POST['project_type'] ), 0, 20 ) : array();
	$project_types = array_values(
		array_filter(
			array_map(
				static function ( $item ) {
					return mb_substr( sanitize_text_field( (string) $item ), 0, 80 );
				},
				$raw_types
			)
		)
	);

	if (
		! $consent ||
		( $name_required && empty( $name ) ) ||
		( $company_required && empty( $company ) ) ||
		( $phone_required && empty( $phone ) ) ||
		( $email_required && empty( $email ) ) ||
		( ! empty( $email ) && ! is_email( $email ) ) ||
		( $type_required && empty( $project_types ) ) ||
		( $budget_required && empty( $budget ) ) ||
		( $message_required && empty( $comment ) )
	) {
		wp_send_json_error( array( 'message' => $error_msg ), 400 );
	}

	$attachments = array();
	$temp_file   = '';
	$has_file    = isset( $_FILES['attachment'] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES['attachment']['error'];

	if ( $file_required && ! $has_file ) {
		wp_send_json_error( array( 'message' => $error_msg ), 400 );
	}

	if ( $has_file ) {
		$file = $_FILES['attachment'];
		if ( UPLOAD_ERR_OK !== (int) $file['error'] || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => $error_msg ), 400 );
		}

		$max_bytes = 20 * 1024 * 1024;
		if ( (int) $file['size'] > $max_bytes ) {
			wp_send_json_error( array( 'message' => $error_msg ), 400 );
		}

		$allowed_mimes = array(
			'pdf'  => 'application/pdf',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'zip'  => 'application/zip',
		);

		$original_name = sanitize_file_name( (string) wp_unslash( $file['name'] ) );
		$ext           = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$checked       = wp_check_filetype_and_ext( $file['tmp_name'], $original_name, $allowed_mimes );

		if (
			empty( $ext ) ||
			! isset( $allowed_mimes[ $ext ] ) ||
			preg_match( '/\.(php|phtml|phar|exe|sh|js|html?)\./i', $original_name ) ||
			empty( $checked['ext'] ) ||
			empty( $checked['type'] )
		) {
			wp_send_json_error( array( 'message' => $error_msg ), 400 );
		}

		$temp_dir = trailingslashit( sys_get_temp_dir() ) . 'digitalx-' . wp_generate_password( 12, false );
		if ( ! wp_mkdir_p( $temp_dir ) ) {
			wp_send_json_error( array( 'message' => $error_msg ), 500 );
		}

		$temp_file = trailingslashit( $temp_dir ) . $original_name;
		if ( ! move_uploaded_file( $file['tmp_name'], $temp_file ) ) {
			@rmdir( $temp_dir );
			wp_send_json_error( array( 'message' => $error_msg ), 500 );
		}

		$attachments[] = $temp_file;
	}

	$recipients = digitalx_contact_get_recipients();
	if ( empty( $recipients ) ) {
		if ( $temp_file && file_exists( $temp_file ) ) {
			@unlink( $temp_file );
			@rmdir( dirname( $temp_file ) );
		}
		wp_send_json_error( array( 'message' => $error_msg ), 500 );
	}

	$raw_subject = function_exists( 'get_field' ) ? trim( (string) get_field( 'mail_subject', 'option' ) ) : '';
	$subject     = ! empty( $raw_subject ) ? $raw_subject : 'Новая заявка с сайта ' . get_bloginfo( 'name' );
	$subject     = preg_replace( '/[\r\n]+/', ' ', $subject );

	$rows = array(
		'Имя'         => $name,
		'Компания'    => $company,
		'Телефон'     => $phone,
		'Email'       => $email,
		'Тип проекта' => implode( ', ', $project_types ),
		'Бюджет'      => $budget,
		'Комментарий' => $comment,
		'Язык сайта'  => strtoupper( $lang ),
	);

	$body_lines = array(
		'<h2>' . esc_html( $subject ) . '</h2>',
		'<table cellpadding="8" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#d9e2e5;font-family:sans-serif;font-size:14px;">',
	);

	foreach ( $rows as $label => $value ) {
		if ( empty( $value ) ) {
			continue;
		}
		$body_lines[] = sprintf(
			'<tr><th align="left" style="background:#f4f8f9;color:#07171c;">%s</th><td>%s</td></tr>',
			esc_html( $label ),
			nl2br( esc_html( $value ) )
		);
	}

	$body_lines[] = '</table>';
	$body         = implode( "\n", $body_lines );

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( ! empty( $email ) && is_email( $email ) ) {
		$safe_reply_name = preg_replace( '/[\r\n<>"]+/', '', $name );
		$headers[]       = ! empty( $safe_reply_name )
			? sprintf( 'Reply-To: %s <%s>', $safe_reply_name, $email )
			: sprintf( 'Reply-To: %s', $email );
	}

	$sent = false;
	try {
		$sent = wp_mail( $recipients, $subject, $body, $headers, $attachments );
	} finally {
		if ( $temp_file && file_exists( $temp_file ) ) {
			@unlink( $temp_file );
			@rmdir( dirname( $temp_file ) );
		}
	}

	if ( ! $sent ) {
		wp_send_json_error( array( 'message' => $error_msg ), 500 );
	}

	wp_send_json_success( array( 'message' => $success_msg ) );
}

add_action( 'wp_ajax_digitalx_send_contact', 'digitalx_handle_contact_form' );
add_action( 'wp_ajax_nopriv_digitalx_send_contact', 'digitalx_handle_contact_form' );
