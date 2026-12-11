( function ( wp ) {
	var el = wp.element.createElement, SSR = wp.serverSideRender, useBlockProps = wp.blockEditor.useBlockProps;
	[ [ 'efbts/site-header', 'Site header — edit the menu in Appearance → Menus and the Donate button in Site buttons & links.' ],
	  [ 'efbts/site-footer', 'Site footer — edit links in Appearance → Menus (Footer links) and Site buttons & links.' ] ].forEach( function ( b ) {
		wp.blocks.registerBlockType( b[ 0 ], {
			apiVersion: 3, title: b[ 0 ] === 'efbts/site-header' ? 'Site header' : 'Site footer', category: 'theme',
			supports: { html: false, inserter: false },
			edit: function () { return el( 'div', useBlockProps( { title: b[ 1 ] } ), el( SSR, { block: b[ 0 ] } ) ); },
			save: function () { return null; }
		} );
	} );
} )( window.wp );
