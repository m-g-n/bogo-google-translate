<?php
/**
 * 翻訳用語辞書 (カスタム投稿タイプ bgt_glossary)。
 *
 * 1 投稿 = 1 用語。post_title が原語 (既定ロケール)、
 * 各翻訳先ロケールの訳語を post_meta (_bgt_term_{locale}) に保存する。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BGT_GLOSSARY_CPT', 'bgt_glossary' );
define( 'BGT_GLOSSARY_META_PREFIX', '_bgt_term_' );

/**
 * 辞書 CPT を登録する。
 */
add_action( 'init', function () {
	register_post_type(
		BGT_GLOSSARY_CPT,
		array(
			'labels'          => array(
				'name'               => __( 'Translation Glossary', 'bogo-google-translate' ),
				'singular_name'      => __( 'Term', 'bogo-google-translate' ),
				'add_new'            => __( 'Add Term', 'bogo-google-translate' ),
				'add_new_item'       => __( 'Add Term', 'bogo-google-translate' ),
				'edit_item'          => __( 'Edit Term', 'bogo-google-translate' ),
				'new_item'           => __( 'New Term', 'bogo-google-translate' ),
				'search_items'       => __( 'Search Terms', 'bogo-google-translate' ),
				'not_found'          => __( 'No terms found', 'bogo-google-translate' ),
				'menu_name'          => __( 'Translation Glossary', 'bogo-google-translate' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-translation',
			'menu_position'   => 80,
			'capability_type' => 'post',
			'hierarchical'    => false,
			'supports'        => array( 'title' ),
			'has_archive'     => false,
			'rewrite'         => false,
			'query_var'       => false,
		)
	);
} );

/**
 * 訳語入力メタボックスを登録する。
 */
add_action( 'add_meta_boxes', function () {
	add_meta_box(
		'bgt_glossary_terms',
		__( 'Translations per Language', 'bogo-google-translate' ),
		'bgt_render_glossary_metabox',
		BGT_GLOSSARY_CPT,
		'normal',
		'high'
	);
} );

/**
 * 既定ロケール以外の利用可能ロケール一覧を返す。
 *
 * @return string[]
 */
function bgt_target_locales() {
	if ( ! function_exists( 'bogo_available_locales' ) ) {
		return array();
	}

	$default = function_exists( 'bogo_get_default_locale' ) ? bogo_get_default_locale() : 'ja';

	return array_values( array_diff( (array) bogo_available_locales(), array( $default ) ) );
}

/**
 * 訳語入力メタボックスを描画する。
 *
 * @param WP_Post $post 編集中の用語投稿。
 */
function bgt_render_glossary_metabox( $post ) {
	wp_nonce_field( 'bgt_glossary_save', 'bgt_glossary_nonce' );

	$locales = bgt_target_locales();

	if ( empty( $locales ) ) {
		echo '<p>' . esc_html__( 'Add target languages in Bogo first.', 'bogo-google-translate' ) . '</p>';
		return;
	}

	echo '<p class="description">' . esc_html__( 'Enter the source term (default language) in the title field, and its translation for each language below. Languages left blank are translated automatically.', 'bogo-google-translate' ) . '</p>';
	echo '<table class="form-table"><tbody>';

	foreach ( $locales as $locale ) {
		$meta_key = BGT_GLOSSARY_META_PREFIX . $locale;
		$value    = get_post_meta( $post->ID, $meta_key, true );
		$label    = function_exists( 'bogo_get_language_native_name' )
			? bogo_get_language_native_name( $locale )
			: $locale;

		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s <code>%3$s</code></label></th><td><input type="text" id="%1$s" name="bgt_terms[%3$s]" value="%4$s" class="regular-text" /></td></tr>',
			esc_attr( 'bgt_term_' . $locale ),
			esc_html( $label ),
			esc_html( $locale ),
			esc_attr( $value )
		);
	}

	echo '</tbody></table>';
}

/**
 * 訳語メタを保存する。
 *
 * @param int $post_id 投稿 ID。
 */
add_action( 'save_post_' . BGT_GLOSSARY_CPT, function ( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	$nonce = isset( $_POST['bgt_glossary_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bgt_glossary_nonce'] ) ) : '';

	if ( ! wp_verify_nonce( $nonce, 'bgt_glossary_save' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$terms = isset( $_POST['bgt_terms'] ) && is_array( $_POST['bgt_terms'] )
		? array_map( 'sanitize_text_field', wp_unslash( $_POST['bgt_terms'] ) )
		: array();

	foreach ( bgt_target_locales() as $locale ) {
		$meta_key = BGT_GLOSSARY_META_PREFIX . $locale;
		$value    = isset( $terms[ $locale ] ) ? $terms[ $locale ] : '';

		if ( '' === $value ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, $value );
		}
	}
} );

/**
 * 一覧画面に訳語カラムを追加する。
 */
add_filter( 'manage_' . BGT_GLOSSARY_CPT . '_posts_columns', function ( $columns ) {
	$new = array();

	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;

		if ( 'title' === $key ) {
			foreach ( bgt_target_locales() as $locale ) {
				$new[ 'bgt_' . $locale ] = function_exists( 'bogo_get_language_native_name' )
					? bogo_get_language_native_name( $locale )
					: $locale;
			}
		}
	}

	return $new;
} );

add_action( 'manage_' . BGT_GLOSSARY_CPT . '_posts_custom_column', function ( $column, $post_id ) {
	if ( 0 === strpos( $column, 'bgt_' ) ) {
		$locale = substr( $column, 4 );
		echo esc_html( get_post_meta( $post_id, BGT_GLOSSARY_META_PREFIX . $locale, true ) );
	}
}, 10, 2 );

/**
 * 指定ロケールの用語辞書マップ (原語 => 訳語) を返す。
 *
 * 原語の長い順にソートして返す (部分一致による誤置換を防ぐため)。
 *
 * @param string $locale 翻訳先ロケール。
 * @return array<string,string>
 */
function bgt_get_glossary_map( $locale ) {
	$meta_key = BGT_GLOSSARY_META_PREFIX . $locale;

	$query = new WP_Query( array(
		'post_type'              => BGT_GLOSSARY_CPT,
		'post_status'            => 'publish',
		'posts_per_page'         => -1,
		'meta_key'               => $meta_key,
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
		'suppress_filters'       => true,
	) );

	$map = array();

	foreach ( $query->posts as $p ) {
		$source = trim( $p->post_title );
		$target = trim( (string) get_post_meta( $p->ID, $meta_key, true ) );

		if ( '' !== $source && '' !== $target ) {
			$map[ $source ] = $target;
		}
	}

	// 原語が長いものから置換する。
	uksort( $map, function ( $a, $b ) {
		return mb_strlen( $b ) - mb_strlen( $a );
	} );

	return $map;
}
