<?php
/**
 * Google Cloud Translation API (v2) クライアント。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API キーを取得する。
 *
 * wp-config.php 等で定数 BGT_API_KEY が定義されていればそれを最優先で使い、
 * 未定義の場合は設定ページ (DB オプション) の値を使う。
 *
 * @return string API キー。未設定なら空文字。
 */
function bgt_get_api_key() {
	if ( defined( 'BGT_API_KEY' ) && '' !== trim( (string) BGT_API_KEY ) ) {
		return trim( (string) BGT_API_KEY );
	}

	return (string) get_option( BGT_OPTION_API_KEY, '' );
}

/**
 * API キーが wp-config.php の定数で固定されているか。
 *
 * @return bool
 */
function bgt_api_key_is_constant() {
	return defined( 'BGT_API_KEY' ) && '' !== trim( (string) BGT_API_KEY );
}

/**
 * Bogo のロケール (例: en_US, ko_KR, zh_CN) を
 * Google Translate の言語コード (例: en, ko, zh-CN) に変換する。
 *
 * @param string $locale Bogo ロケール。
 * @return string Google 言語コード。
 */
function bgt_locale_to_google_lang( $locale ) {
	$map = array(
		'zh_CN' => 'zh-CN',
		'zh_TW' => 'zh-TW',
		'zh_HK' => 'zh-TW',
		'pt_BR' => 'pt',
		'pt_PT' => 'pt',
	);

	if ( isset( $map[ $locale ] ) ) {
		return $map[ $locale ];
	}

	// それ以外は先頭の言語サブタグを使う (en_US -> en, ko_KR -> ko)。
	$parts = preg_split( '/[_-]/', $locale );

	return strtolower( $parts[0] );
}

/**
 * 複数のテキストをまとめて翻訳する。
 *
 * @param string[] $texts       翻訳元テキストの配列 (キーは保持される)。
 * @param string   $source_lang 翻訳元言語コード (例: ja)。
 * @param string   $target_lang 翻訳先言語コード (例: en)。
 * @param string   $format      'text' または 'html'。
 * @return array|WP_Error 同じキーで翻訳結果を返す。失敗時は WP_Error。
 */
function bgt_translate_texts( $texts, $source_lang, $target_lang, $format = 'text' ) {
	$api_key = bgt_get_api_key();

	if ( empty( $api_key ) ) {
		return new WP_Error( 'bgt_no_api_key', __( 'API key is not configured.', 'bogo-google-translate' ) );
	}

	// 空でないテキストだけを送信対象にする。
	$keys     = array();
	$payloadq = array();

	foreach ( $texts as $key => $text ) {
		if ( '' !== trim( (string) $text ) ) {
			$keys[]     = $key;
			$payloadq[] = (string) $text;
		}
	}

	if ( empty( $payloadq ) ) {
		// 翻訳すべき中身が無い場合は元の配列をそのまま返す。
		return $texts;
	}

	// Google v2 は複数テキストを q=...&q=... (インデックス無し) で受け取るため、
	// クエリ文字列を手動で組み立てる (http_build_query は q[0]= 形式になり認識されない)。
	$pairs = array();

	foreach ( $payloadq as $text ) {
		$pairs[] = 'q=' . rawurlencode( $text );
	}

	$pairs[] = 'source=' . rawurlencode( $source_lang );
	$pairs[] = 'target=' . rawurlencode( $target_lang );
	$pairs[] = 'format=' . rawurlencode( ( 'html' === $format ) ? 'html' : 'text' );

	$response = wp_remote_post(
		'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode( $api_key ),
		array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			'body'    => implode( '&', $pairs ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== (int) $code ) {
		$message = isset( $data['error']['message'] )
			? $data['error']['message']
			/* translators: %d: HTTP status code returned by the Translation API */
			: sprintf( __( 'Translation API returned an error (HTTP %d).', 'bogo-google-translate' ), $code );

		return new WP_Error( 'bgt_api_error', $message );
	}

	if ( empty( $data['data']['translations'] ) || ! is_array( $data['data']['translations'] ) ) {
		return new WP_Error( 'bgt_bad_response', __( 'The Translation API response was malformed.', 'bogo-google-translate' ) );
	}

	$translations = $data['data']['translations'];
	$result       = $texts; // 空テキストは元のまま残す。

	foreach ( $keys as $i => $key ) {
		if ( isset( $translations[ $i ]['translatedText'] ) ) {
			$result[ $key ] = $translations[ $i ]['translatedText'];
		}
	}

	return $result;
}

/**
 * 用語辞書を適用しつつ 1 フィールドを翻訳する。
 *
 * 登録語を「翻訳されないプレースホルダ」に退避してから翻訳し、
 * 翻訳後に登録訳語へ置換することで、固有名詞等を意図した訳語に固定する。
 *
 * @param string                $text        翻訳元テキスト。
 * @param string                $source_lang 翻訳元言語コード。
 * @param string                $target_lang 翻訳先言語コード。
 * @param string                $base_format 'text' または 'html'。
 * @param array<string,string>  $glossary    原語 => 訳語 (長い順に並んでいる前提)。
 * @return string|WP_Error
 */
function bgt_translate_field( $text, $source_lang, $target_lang, $base_format, $glossary = array() ) {
	$text = (string) $text;

	if ( '' === trim( $text ) ) {
		return $text;
	}

	$protected    = $text;
	$placeholders = array();
	$i            = 0;

	foreach ( $glossary as $source => $target ) {
		if ( '' === $source || false === mb_strpos( $protected, $source ) ) {
			continue;
		}

		$token = '__BGT_' . $i . '__';
		// notranslate でラップし Google に翻訳させない。
		$protected = str_replace( $source, '<span class="notranslate">' . $token . '</span>', $protected );
		$placeholders[ $token ] = $target;
		$i++;
	}

	// プレースホルダを使った場合は html で送る必要がある (notranslate を効かせるため)。
	$used_html = ( $i > 0 ) || ( 'html' === $base_format );
	$format    = $used_html ? 'html' : $base_format;

	$res = bgt_translate_texts( array( 'x' => $protected ), $source_lang, $target_lang, $format );

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	$out = $res['x'];

	// プレースホルダを登録訳語へ戻す (span ラッパごと置換、念のため素のトークンも処理)。
	foreach ( $placeholders as $token => $target ) {
		$out = preg_replace(
			'/<span[^>]*class="[^"]*notranslate[^"]*"[^>]*>\s*' . preg_quote( $token, '/' ) . '\s*<\/span>/u',
			$target,
			$out
		);
		$out = str_replace( $token, $target, $out );
	}

	// テキストフィールドを html で送った場合は、タグとエンティティを除去して素のテキストに戻す。
	if ( 'html' !== $base_format && $used_html ) {
		$out = wp_strip_all_tags( $out );
		$out = html_entity_decode( $out, ENT_QUOTES, 'UTF-8' );
	}

	return $out;
}
