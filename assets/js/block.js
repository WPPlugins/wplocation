(function (blocks, element, editor, components, i18n) {
    var el = element.createElement;
    var __ = i18n.__;
    blocks.registerBlockType('wplocation/country-content', {
        title: __('Country visibility', 'wplocation'),
        icon: 'location-alt', category: 'widgets',
        attributes: { countries: { type: 'string', default: '' }, mode: { type: 'string', default: 'include' } },
        edit: function (props) {
            return el('div', { className: 'wplocation-country-block-editor' },
                el('p', null, __('Country visibility', 'wplocation')),
                el(components.SelectControl, { label: __('Show this content', 'wplocation'), value: props.attributes.mode, options: [{ label: __('Only in selected countries', 'wplocation'), value: 'include' }, { label: __('Except in selected countries', 'wplocation'), value: 'exclude' }], onChange: function (value) { props.setAttributes({ mode: value }); } }),
                el(components.TextControl, { label: __('Country codes or names, separated by commas', 'wplocation'), help: __('For example: US, Pakistan. Content is hidden if the location is unknown.', 'wplocation'), value: props.attributes.countries, onChange: function (value) { props.setAttributes({ countries: value }); } }),
                el(editor.InnerBlocks));
        },
        save: function () { return el(editor.InnerBlocks.Content); }
    });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);
