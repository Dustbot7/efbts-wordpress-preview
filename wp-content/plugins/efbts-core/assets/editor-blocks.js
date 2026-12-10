( function ( wp ) {
	var el = wp.element.createElement;
	var SSR = wp.serverSideRender;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var Disabled = wp.components.Disabled;

	var help = {
		'efbts/events-table': 'Lists every published event by date. Change events under Events in the dashboard menu.',
		'efbts/event-list': 'Shows each event with its poster and buttons. The gala ballot appears under any event with "Show the gala ranking ballot" ticked.',
		'efbts/upcoming-events': 'Shows the next few events. Change events under Events in the dashboard menu.',
		'efbts/sponsor-grid': 'Sponsor logos in a 3-column grid. Change them under Sponsors in the dashboard menu.',
		'efbts/stats': 'Big numbers. Change them under Key stats in the dashboard menu.',
		'efbts/timeline': 'History timeline. Change entries under History timeline in the dashboard menu.',
		'efbts/gala-ballot': 'The gala ranking ballot. Change participants under Gala ballot in the dashboard menu.',
		'efbts/contact-form': 'Contact form. Messages arrive under Messages in the dashboard menu.',
		'efbts/social-links': 'Facebook and Instagram icons. Change the addresses under Settings → EFBTS social links.',
		'efbts/members-area': 'Members sign-in and document library. Add members under Members in the dashboard menu. Use this on the Members page only.'
	};

	Object.keys( help ).forEach( function ( name ) {
		var settings = {
			icon: 'heart',
			description: help[ name ],
			edit: function ( props ) {
				var controls = null;
				if ( name === 'efbts/upcoming-events' ) {
					controls = el( InspectorControls, null, el( PanelBody, { title: 'Settings' },
						el( RangeControl, { label: 'How many events', min: 1, max: 6, value: props.attributes.limit, onChange: function ( v ) { props.setAttributes( { limit: v } ); } } ) ) );
				}
				if ( name === 'efbts/sponsor-grid' ) {
					controls = el( InspectorControls, null, el( PanelBody, { title: 'Settings' },
						el( ToggleControl, { label: 'Show thank-you notes under logos', checked: !! props.attributes.showNotes, onChange: function ( v ) { props.setAttributes( { showNotes: v } ); } } ) ) );
				}
				return el( 'div', useBlockProps(), controls,
					el( 'p', { className: 'efbts-editor-label' }, help[ name ] ),
					el( Disabled, null, el( SSR, { block: name, attributes: props.attributes } ) ) );
			},
			save: function () { return null; }
		};
		if ( ! wp.blocks.getBlockType( name ) ) {
			wp.blocks.registerBlockType( name, settings ); // merges with the PHP definition
		}
	} );
} )( window.wp );
