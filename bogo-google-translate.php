<?php
/**
 * Plugin Name: Bogo Google Translate
 * Description: Translates the Bogo default-language source into each language with the Google Cloud Translation API (v2) and saves the title, content and excerpt to the translated posts.
 * Version: 1.0.0
 * Author: mgn
 * Requires Plugins: bogo
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bogo-google-translate
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BGT_VERSION', '1.0.0' );
define( 'BGT_PLUGIN_FILE', __FILE__ );
define( 'BGT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BGT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BGT_OPTION_API_KEY', 'bgt_api_key' );

require_once BGT_PLUGIN_DIR . 'includes/translator.php';
require_once BGT_PLUGIN_DIR . 'includes/glossary.php';
require_once BGT_PLUGIN_DIR . 'includes/settings.php';
require_once BGT_PLUGIN_DIR . 'includes/metabox.php';

// 翻訳ファイル (languages/*.mo) は WordPress 4.6 以降、Domain Path 指定により
// 必要時に自動ロードされるため load_plugin_textdomain() の明示呼び出しは不要。

/**
 * Bogo が有効でない場合は管理画面で警告する。
 */
add_action( 'admin_init', function () {
	if ( ! function_exists( 'bogo_get_post_translations' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Bogo Google Translate requires the Bogo plugin to be active.', 'bogo-google-translate' );
			echo '</p></div>';
		} );
	}
} );
