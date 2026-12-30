( function ( $ ) {
	function syncAllDay() {
		var allDay = $( '[data-calplugin-all-day]' ).is( ':checked' );
		$( '[data-calplugin-time]' ).prop( 'disabled', allDay );
	}

	$( syncAllDay );
	$( document ).on( 'change', '[data-calplugin-all-day]', syncAllDay );

	var frame;
	$( '#calplugin-choose-image' ).on( 'click', function ( event ) {
		event.preventDefault();
		if ( frame ) {
			frame.open();
			return;
		}
		frame = wp.media( {
			title: window.calpluginAdmin ? window.calpluginAdmin.chooseImage : 'Choose image',
			button: { text: window.calpluginAdmin ? window.calpluginAdmin.useImage : 'Use image' },
			multiple: false,
		} );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
			$( '#calplugin-image-id' ).val( attachment.id );
			$( '#calplugin-image-preview' ).html( '<img src="' + url + '" alt="" />' );
		} );
		frame.open();
	} );

	function syncColor() {
		var custom = $( '[data-calplugin-custom-color]' ).is( ':checked' );
		$( '[data-calplugin-color]' ).prop( 'disabled', ! custom );
	}
	$( syncColor );
	$( document ).on( 'change', '[data-calplugin-custom-color]', syncColor );

	$( '#calplugin-remove-image' ).on( 'click', function ( event ) {
		event.preventDefault();
		$( '#calplugin-image-id' ).val( '' );
		$( '#calplugin-image-preview' ).empty();
	} );

	$( document ).on( 'click', '[data-calplugin-copy]', function ( event ) {
		event.preventDefault();
		var button = this;
		var input = document.getElementById( button.getAttribute( 'data-calplugin-copy' ) );
		if ( ! input ) {
			return;
		}
		input.focus();
		input.select();
		var copied = function () {
			var original = button.getAttribute( 'data-label' ) || button.textContent;
			button.setAttribute( 'data-label', original );
			button.textContent = button.getAttribute( 'data-copied' ) || 'Copied';
			window.setTimeout( function () {
				button.textContent = original;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( input.value ).then( copied ).catch( function () {
				document.execCommand( 'copy' );
				copied();
			} );
		} else {
			document.execCommand( 'copy' );
			copied();
		}
	} );
} )( jQuery );
