/* global jQuery, bgtData */
( function ( $ ) {
	'use strict';

	$( function () {
		var $btn = $( '#bgt-translate-btn' );

		if ( ! $btn.length ) {
			return;
		}

		$btn.on( 'click', function () {
			var sourceId = $btn.data( 'source' );
			var nonce = $( '#bgt_nonce' ).val();
			var $spinner = $( '#bgt-spinner' );
			var $result = $( '#bgt-result' );

			$btn.prop( 'disabled', true );
			$spinner.addClass( 'is-active' );
			$result.css( 'color', '' ).text( bgtData.i18n.running );

			$.post( bgtData.ajaxUrl, {
				action: 'bgt_translate',
				nonce: nonce,
				source_id: sourceId
			} ).done( function ( response ) {
				if ( response && response.success ) {
					$result.css( 'color', '#1a7f37' ).text( response.data.message );
				} else {
					var msg = ( response && response.data && response.data.message ) ? response.data.message : 'unknown error';
					$result.css( 'color', '#b32d2e' ).text( bgtData.i18n.error + msg );
				}
			} ).fail( function () {
				$result.css( 'color', '#b32d2e' ).text( bgtData.i18n.error + 'request failed' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
				$spinner.removeClass( 'is-active' );
			} );
		} );
	} );
}( jQuery ) );
