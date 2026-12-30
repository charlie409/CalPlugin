( function ( blocks, element, blockEditor, components, i18n, serverSideRender ) {
	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var TextControl = components.TextControl;
	var ServerSideRender = serverSideRender;

	blocks.registerBlockType( 'calplugin/calendar', {
		edit: function ( props ) {
			var attributes = props.attributes;
			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Calendar', 'calplugin' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'View', 'calplugin' ),
							value: attributes.view,
							options: [
								{ label: __( 'Site default', 'calplugin' ), value: '' },
								{ label: __( 'Month', 'calplugin' ), value: 'month' },
								{ label: __( 'Week', 'calplugin' ), value: 'week' },
								{ label: __( 'List', 'calplugin' ), value: 'list' },
								{ label: __( 'Grid', 'calplugin' ), value: 'grid' },
								{ label: __( 'Masonry', 'calplugin' ), value: 'masonry' },
								{ label: __( 'Carousel', 'calplugin' ), value: 'carousel' },
								{ label: __( 'Slider', 'calplugin' ), value: 'slider' },
								{ label: __( 'Day', 'calplugin' ), value: 'day' },
							],
							onChange: function ( value ) {
								props.setAttributes( { view: value } );
							},
						} ),
						el( TextControl, {
							label: __( 'Title', 'calplugin' ),
							value: attributes.title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							},
						} )
					)
				),
				el( ServerSideRender, {
					block: 'calplugin/calendar',
					attributes: attributes,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n,
	window.wp.serverSideRender
);
