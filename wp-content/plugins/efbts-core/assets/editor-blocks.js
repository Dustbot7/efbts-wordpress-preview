/* Editor side of the EFBTS blocks: a live preview (rendered by the server) plus plain-English settings on the right. */
(function (wp) {
	var el = wp.element.createElement;
	var be = wp.blockEditor, c = wp.components;
	var SSR = wp.serverSideRender;
	(window.efbtsBlocks || []).forEach(function (b) {
		if (wp.blocks.getBlockType(b.name)) return;
		wp.blocks.registerBlockType(b.name, {
			apiVersion: 3,
			title: b.title,
			icon: b.icon,
			category: 'efbts',
			edit: function (props) {
				var fields = Object.keys(b.attrs).map(function (k) {
					var a = b.attrs[k];
					var common = { key: k, label: a.label, value: props.attributes[k], __nextHasNoMarginBottom: true, onChange: function (v) { var o = {}; o[k] = v; props.setAttributes(o); } };
					if (a.options) return el(c.SelectControl, Object.assign({}, common, { options: Object.keys(a.options).map(function (o) { return { value: o, label: a.options[o] }; }) }));
					if (a.type === 'textarea') return el(c.TextareaControl, Object.assign({ rows: 7 }, common));
					return el(c.TextControl, Object.assign({ __next40pxDefaultSize: true }, common));
				});
				return el('div', be.useBlockProps({ className: 'efbts-ssr' }),
					el(be.InspectorControls, null,
						el(c.PanelBody, { title: 'Settings', initialOpen: true },
							el('p', { className: 'efbts-ssr-help' }, b.help),
							fields
						)
					),
					el(c.Disabled, null, el(SSR, { block: b.name, attributes: props.attributes, httpMethod: 'POST' }))
				);
			},
			save: function () { return null; }
		});
	});
})(window.wp);
