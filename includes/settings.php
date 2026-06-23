<?php
/**
 * API キーを保存する設定ページ。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_options_page(
		__( 'Bogo Google Translate', 'bogo-google-translate' ),
		__( 'Bogo Google Translate', 'bogo-google-translate' ),
		'manage_options',
		'bogo-google-translate',
		'bgt_render_settings_page'
	);
} );

add_action( 'admin_init', function () {
	register_setting(
		'bgt_settings_group',
		BGT_OPTION_API_KEY,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'bgt_sanitize_api_key',
			'default'           => '',
		)
	);

	add_settings_section(
		'bgt_main_section',
		'',
		'__return_false',
		'bogo-google-translate'
	);

	add_settings_field(
		BGT_OPTION_API_KEY,
		__( 'Google Cloud Translation API key (v2)', 'bogo-google-translate' ),
		'bgt_render_api_key_field',
		'bogo-google-translate',
		'bgt_main_section'
	);
} );

/**
 * API キーをサニタイズする。
 *
 * @param string $value 入力値。
 * @return string
 */
function bgt_sanitize_api_key( $value ) {
	return trim( sanitize_text_field( (string) $value ) );
}

/**
 * API キー入力フィールドを描画する。
 */
function bgt_render_api_key_field() {
	// wp-config.php の定数で固定されている場合は、定数を優先する旨を表示しフィールドを無効化する。
	if ( bgt_api_key_is_constant() ) {
		echo '<input type="text" value="' . esc_attr__( '(Set via the BGT_API_KEY constant in wp-config.php)', 'bogo-google-translate' ) . '" class="regular-text" disabled />';
		echo '<p class="description">' . esc_html__( 'The BGT_API_KEY constant is defined in wp-config.php, so it takes precedence. The value on this page is not used.', 'bogo-google-translate' ) . '</p>';
		return;
	}

	$value = get_option( BGT_OPTION_API_KEY, '' );
	printf(
		'<input type="text" name="%s" value="%s" class="regular-text" autocomplete="off" />',
		esc_attr( BGT_OPTION_API_KEY ),
		esc_attr( $value )
	);
	echo '<p class="description">' . esc_html__( 'Enter your v2 API key (it starts with "AIza...").', 'bogo-google-translate' ) . '</p>';
	echo '<p class="description">' . wp_kses(
		__( 'Alternatively, add <code>define( \'BGT_API_KEY\', \'AIza...\' );</code> to <code>wp-config.php</code>, which takes precedence.', 'bogo-google-translate' ),
		array( 'code' => array() )
	) . '</p>';
}

/**
 * 設定ページ本体を描画する。
 */
function bgt_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Bogo Google Translate', 'bogo-google-translate' ); ?></h1>
		<form method="post" action="options.php">
			<?php
			settings_fields( 'bgt_settings_group' );
			do_settings_sections( 'bogo-google-translate' );
			submit_button();
			?>
		</form>
		<p class="description">
			<?php echo esc_html__( 'A "Google Translate" box appears in the sidebar of the post and page editor. You can translate the source (default language) into each translation and save it.', 'bogo-google-translate' ); ?>
		</p>
	</div>
	<?php
}
