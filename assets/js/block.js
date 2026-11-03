(function (blocks, element, editor, components, i18n) {
    'use strict';
    var el = element.createElement;
    var __ = i18n.__;
    var names = typeof wplocation_block_data !== 'undefined' ? wplocation_block_data.countries : {};
    var countries = Object.keys(names).map(function (iso) { return { iso: iso, name: names[iso], label: names[iso] + ' (' + iso + ')' }; });
    function countryFor(value) {
        value = String(value).trim().toLowerCase();
        return countries.find(function (country) { return country.iso.toLowerCase() === value || country.name.toLowerCase() === value || country.label.toLowerCase() === value; });
    }
    function selectedCountries(value) {
        value = String(value || '');
        countries.filter(function (country) { return country.name.indexOf(',') !== -1; }).forEach(function (country) {
            var escaped = country.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            value = value.replace(new RegExp(escaped, 'gi'), country.iso);
        });
        return Array.from(new Set(value.split(',').map(countryFor).filter(Boolean).map(function (country) { return country.iso; })));
    }
    blocks.registerBlockType('wplocation/country-content', {
        apiVersion: 3,
        title: __('Country visibility', 'wplocation'),
        description: __('Show a content section to a selected country audience.', 'wplocation'),
        icon: 'location-alt', category: 'widgets', supports: { html: false },
        attributes: { countries: { type: 'string', default: '' }, mode: { type: 'string', default: 'include' } },
        edit: function (props) {
            var selected = selectedCountries(props.attributes.countries);
            var countryLabels = selected.map(function (iso) { return names[iso] + ' (' + iso + ')'; });
            var mode = props.attributes.mode;
            var summary = !selected.length ? __('Choose at least one country to show this section.', 'wplocation') :
                (mode === 'exclude' ? __('Hidden in the selected countries.', 'wplocation') : __('Visible only in the selected countries.', 'wplocation'));
            return el(element.Fragment, null,
                el(editor.InspectorControls, null,
                    el(components.PanelBody, { title: __('Country audience', 'wplocation'), initialOpen: true },
                        el(components.SelectControl, { label: __('Show this section', 'wplocation'), value: mode, __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, options: [
                            { label: __('Only in selected countries', 'wplocation'), value: 'include' },
                            { label: __('Except in selected countries', 'wplocation'), value: 'exclude' }
                        ], onChange: function (value) { props.setAttributes({ mode: value }); } }),
                        el(components.FormTokenField, {
                            label: __('Countries', 'wplocation'), value: countryLabels,
                            suggestions: countries.map(function (country) { return country.label; }),
                            __next40pxDefaultSize: true, __nextHasNoMarginBottom: true,
                            __experimentalValidateInput: function (value) { return Boolean(countryFor(value)); },
                            onChange: function (values) {
                                var codes = values.map(countryFor).filter(Boolean).map(function (country) { return country.iso; });
                                props.setAttributes({ countries: Array.from(new Set(codes)).join(', ') });
                            }
                        }),
                        el('p', null, __('Search a country name or enter a two-letter code. Unknown location stays hidden, including exclude rules.', 'wplocation'))
                    )
                ),
                el('div', editor.useBlockProps({ className: 'wplocation-country-block-editor' }),
                    el('div', { className: 'wplocation-block-heading' },
                        el('span', { className: 'dashicons dashicons-location-alt', 'aria-hidden': true }),
                        el('strong', null, __('Country visibility', 'wplocation')),
                        el('span', { className: 'wplocation-block-mode' }, mode === 'exclude' ? __('Exclude', 'wplocation') : __('Include', 'wplocation'))
                    ),
                    el('p', { className: 'wplocation-block-summary' }, summary),
                    selected.length ? el('p', { className: 'wplocation-block-countries' }, countryLabels.join(' · ')) : null,
                    el('p', { className: 'wplocation-block-note' }, __('Editor content is always visible here. Test the published page and your cache for allowed, denied and unknown countries.', 'wplocation')),
                    el('div', { className: 'wplocation-block-content' }, el(editor.InnerBlocks))
                )
            );
        },
        save: function () { return el(editor.InnerBlocks.Content); }
    });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);
