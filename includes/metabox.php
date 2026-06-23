<?php
/**
 * 投稿編集画面のメタボックスと翻訳実行 (AJAX) ハンドラ。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * メタボックスを登録する。
 */
add_action( 'add_meta_boxes', function () {
	if ( ! function_exists( 'bogo_localizable_post_types' ) ) {
		return;
	}

	foreach ( bogo_localizable_post_types() as $post_type ) {
		add_meta_box(
			'bgt_translate_box',
			__( 'Google Translate', 'bogo-google-translate' ),
			'bgt_render_metabox',
			$post_type,
			'side',
			'high'
		);
	}
} );

/**
 * メタボックスを描画する。
 *
 * @param WP_Post $post 編集中の投稿。
 */
function bgt_render_metabox( $post ) {
	$default_locale = bogo_get_default_locale();
	$post_locale    = bogo_get_post_locale( $post->ID );

	// 同一グループ内の原文 (既定ロケール) を特定する。
	$source = bgt_get_source_post( $post );

	if ( ! $source ) {
		echo '<p>' . esc_html__( 'The source (default language) post was not found. Create a translation first.', 'bogo-google-translate' ) . '</p>';
		return;
	}

	// 原文以外の翻訳版を翻訳対象とする。
	$translations = bogo_get_post_translations( $source->ID );
	$targets      = array();

	foreach ( $translations as $locale => $t_post ) {
		if ( $locale === $default_locale ) {
			continue;
		}
		$targets[ $locale ] = $t_post;
	}

	if ( empty( $targets ) ) {
		echo '<p>' . esc_html__( 'There are no translations to write to. Add a translation in Bogo.', 'bogo-google-translate' ) . '</p>';
		return;
	}

	if ( empty( bgt_get_api_key() ) ) {
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: settings page URL */
				__( 'Please register an API key on the <a href="%s">settings page</a> first.', 'bogo-google-translate' ),
				esc_url( admin_url( 'options-general.php?page=bogo-google-translate' ) )
			),
			array( 'a' => array( 'href' => array() ) )
		) . '</p>';
		return;
	}

	wp_nonce_field( 'bgt_translate', 'bgt_nonce' );
	?>
	<p>
		<?php
		printf(
			/* translators: %s: source language name */
			esc_html__( 'Source: %s', 'bogo-google-translate' ),
			'<strong>' . esc_html( bogo_get_language_native_name( $default_locale ) ) . '</strong>'
		);
		?>
		<?php if ( $source->ID !== $post->ID ) : ?>
			<br><span class="description"><?php echo esc_html__( 'This post is a translation. It will be overwritten based on the source.', 'bogo-google-translate' ); ?></span>
		<?php endif; ?>
	</p>
	<p><?php echo esc_html__( 'Targets (will be overwritten):', 'bogo-google-translate' ); ?></p>
	<ul style="margin:0 0 8px 1em;list-style:disc;">
		<?php foreach ( $targets as $locale => $t_post ) : ?>
			<li><?php echo esc_html( bogo_get_language_native_name( $locale ) ); ?> (<?php echo esc_html( $locale ); ?>)</li>
		<?php endforeach; ?>
	</ul>
	<button type="button" class="button button-primary" id="bgt-translate-btn" data-source="<?php echo esc_attr( $source->ID ); ?>">
		<?php echo esc_html__( 'Translate & Save', 'bogo-google-translate' ); ?>
	</button>
	<span class="spinner" id="bgt-spinner" style="float:none;margin:0 0 0 6px;"></span>
	<p id="bgt-result" style="margin-top:8px;"></p>
	<?php
}

/**
 * 翻訳元 (既定ロケールの投稿) を取得する。編集中の投稿が原文ならそれ自身を返す。
 *
 * @param WP_Post $post 編集中の投稿。
 * @return WP_Post|null
 */
function bgt_get_source_post( $post ) {
	$default_locale = bogo_get_default_locale();

	if ( bogo_get_post_locale( $post->ID ) === $default_locale ) {
		return $post;
	}

	$translations = bogo_get_post_translations( $post->ID );

	return isset( $translations[ $default_locale ] ) ? $translations[ $default_locale ] : null;
}

/**
 * 管理画面用スクリプトを読み込む。
 *
 * @param string $hook 現在の管理画面フック。
 */
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
		return;
	}

	wp_enqueue_script(
		'bgt-admin',
		BGT_PLUGIN_URL . 'assets/admin.js',
		array( 'jquery' ),
		BGT_VERSION,
		true
	);

	wp_localize_script( 'bgt-admin', 'bgtData', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'i18n'    => array(
			'running' => __( 'Translating...', 'bogo-google-translate' ),
			'done'    => __( 'Done.', 'bogo-google-translate' ),
			'error'   => __( 'Error: ', 'bogo-google-translate' ),
		),
	) );
} );

/**
 * 翻訳実行 AJAX ハンドラ。
 */
add_action( 'wp_ajax_bgt_translate', 'bgt_ajax_translate' );

function bgt_ajax_translate() {
	$nonce     = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	$source_id = isset( $_POST['source_id'] ) ? absint( $_POST['source_id'] ) : 0;

	if ( ! wp_verify_nonce( $nonce, 'bgt_translate' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'bogo-google-translate' ) ) );
	}

	if ( ! $source_id || ! current_user_can( 'edit_post', $source_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission.', 'bogo-google-translate' ) ) );
	}

	$source = get_post( $source_id );

	if ( ! $source ) {
		wp_send_json_error( array( 'message' => __( 'The source post was not found.', 'bogo-google-translate' ) ) );
	}

	$default_locale = bogo_get_default_locale();
	$source_lang    = bgt_locale_to_google_lang( $default_locale );
	$translations   = bogo_get_post_translations( $source->ID );

	$updated = array();
	$errors  = array();

	foreach ( $translations as $locale => $t_post ) {
		if ( $locale === $default_locale ) {
			continue;
		}

		if ( ! current_user_can( 'edit_post', $t_post->ID ) ) {
			$errors[] = sprintf( '%s: %s', $locale, __( 'No edit permission', 'bogo-google-translate' ) );
			continue;
		}

		$target_lang = bgt_locale_to_google_lang( $locale );

		// この言語の用語辞書を読み込む。
		$glossary = function_exists( 'bgt_get_glossary_map' ) ? bgt_get_glossary_map( $locale ) : array();

		// タイトル・抜粋は text、本文は html。辞書を適用しながらフィールド単位で翻訳する。
		$fields = array(
			'title'   => array( $source->post_title, 'text' ),
			'excerpt' => array( $source->post_excerpt, 'text' ),
			'content' => array( $source->post_content, 'html' ),
		);

		$translated = array();
		$field_err  = null;

		foreach ( $fields as $name => $field ) {
			$value = bgt_translate_field( $field[0], $source_lang, $target_lang, $field[1], $glossary );

			if ( is_wp_error( $value ) ) {
				$field_err = $value;
				break;
			}

			$translated[ $name ] = $value;
		}

		if ( null !== $field_err ) {
			$errors[] = sprintf( '%s: %s', $locale, $field_err->get_error_message() );
			continue;
		}

		$result = wp_update_post(
			array(
				'ID'           => $t_post->ID,
				'post_title'   => $translated['title'],
				'post_excerpt' => $translated['excerpt'],
				'post_content' => $translated['content'],
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			$errors[] = sprintf( '%s: %s', $locale, $result->get_error_message() );
			continue;
		}

		$updated[] = bogo_get_language_native_name( $locale );
	}

	if ( empty( $updated ) && ! empty( $errors ) ) {
		wp_send_json_error( array( 'message' => implode( ' / ', $errors ) ) );
	}

	$message = sprintf(
		/* translators: %s: comma separated language names */
		__( 'Translated and saved: %s', 'bogo-google-translate' ),
		implode( ', ', $updated )
	);

	if ( ! empty( $errors ) ) {
		$message .= ' / ' . __( 'Some failed: ', 'bogo-google-translate' ) . implode( ' / ', $errors );
	}

	wp_send_json_success( array( 'message' => $message ) );
}
