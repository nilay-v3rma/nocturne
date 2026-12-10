// Replaces the "Play trailer" link with the video when pressed.
// Without JavaScript the link simply opens the video's own page.
document.querySelectorAll( '.nct-trailer__play' ).forEach( ( link ) => {
	link.addEventListener( 'click', ( event ) => {
		if ( event.ctrlKey || event.metaKey || event.shiftKey ) {
			return;
		}
		event.preventDefault();
		const frame = document.createElement( 'iframe' );
		frame.src = link.dataset.embed + ( link.dataset.embed.includes( '?' ) ? '&' : '?' ) + 'autoplay=1';
		frame.title = link.dataset.title;
		frame.allow = 'autoplay; fullscreen; encrypted-media';
		frame.referrerPolicy = 'strict-origin-when-cross-origin';
		link.replaceWith( frame );
		frame.focus();
	} );
} );
