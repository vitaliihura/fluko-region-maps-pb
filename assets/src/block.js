/**
 * Editor side of the Region map block: pick a map, see it as on the site.
 *
 * WordPress packages come from the wp global the editor already loads, which
 * keeps them out of the bundle and out of package.json.
 */
const { registerBlockType } = window.wp.blocks;
const { BlockControls, useBlockProps, InspectorControls } =
    window.wp.blockEditor;
const {
    Disabled,
    ExternalLink,
    PanelBody,
    Placeholder,
    SelectControl,
    ToolbarButton,
    ToolbarGroup,
} = window.wp.components;
const { createElement: el, Fragment } = window.wp.element;
const { __ } = window.wp.i18n;
const ServerSideRender = window.wp.serverSideRender;

const maps = window.flukoMapsBlock?.maps ?? [];
/** Empty for people who may not change maps. */
const editUrl = window.flukoMapsBlock?.edit ?? '';

const Edit = ({ attributes, setAttributes }) => {
    const { mapId } = attributes;
    const picker = el(SelectControl, {
        label: __('Map', 'fluko-region-maps'),
        value: String(mapId),
        options: [
            { value: '0', label: __('Choose a map', 'fluko-region-maps') },
            ...maps.map(({ value, label }) => ({
                value: String(value),
                label,
            })),
        ],
        onChange: (value) => setAttributes({ mapId: Number(value) }),
        __next40pxDefaultSize: true,
        __nextHasNoMarginBottom: true,
    });

    const link = mapId && editUrl ? `${editUrl}&map=${mapId}` : '';

    return el(
        Fragment,
        null,
        link &&
            el(
                BlockControls,
                null,
                el(
                    ToolbarGroup,
                    null,
                    el(
                        ToolbarButton,
                        { href: link, target: '_blank', rel: 'noopener' },
                        __('Edit map', 'fluko-region-maps')
                    )
                )
            ),
        el(
            InspectorControls,
            null,
            el(
                PanelBody,
                { title: __('Map', 'fluko-region-maps') },
                picker,
                link &&
                    el(
                        ExternalLink,
                        { href: link },
                        __('Edit map', 'fluko-region-maps')
                    )
            )
        ),
        el(
            'div',
            useBlockProps(),
            mapId
                ? el(
                      Disabled,
                      null,
                      el(ServerSideRender, {
                          block: 'fluko-maps/map',
                          attributes: { mapId },
                      })
                  )
                : el(
                      Placeholder,
                      {
                          icon: 'location-alt',
                          label: __('Region map', 'fluko-region-maps'),
                          instructions: maps.length
                              ? ''
                              : __(
                                    'There are no maps yet. Create one in Fluko Maps first.',
                                    'fluko-region-maps'
                                ),
                      },
                      maps.length ? picker : null
                  )
        )
    );
};

registerBlockType('fluko-maps/map', {
    edit: Edit,
    save: () => null,
});
