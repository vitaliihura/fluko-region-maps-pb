# Fluko Region Maps

![Fluko Region Maps](.wordpress-org/banner-1544x500.png)

Interactive maps of the world and countries by region: colors, hints, links,
markers, CSV and Google Sheets. No requests from visitors to other sites.

The plugin is free, there is no paid version. The maps are inside it, so no key
and no account is needed.

## What it does

<img src=".wordpress-org/screenshot-1.png" alt="A map of the United States with states colored by the number of dealers and an open hint" width="820">

- The world, Europe and 104 maps of countries by region are inside the plugin.
  Any other outlines come from a GeoJSON file.
- A region has a color, a value or a group with a legend, and a hint with text,
  links and a picture.
- Markers show shops, dealers and branches. Visitors choose a group and find a
  place by its name or address.
- Data comes from the editor, a CSV file, cells pasted from a spreadsheet or a
  Google sheet that the map follows.
- The map is SVG in the page: it is visible without JavaScript and works with a
  mouse, a finger, a keyboard and a screen reader.
- A block, a shortcode and an Elementor widget put a map on a page.

| Dealers with groups and a list | Groups with a legend |
|---|---|
| ![Markers of dealers in Germany with buttons for the groups](.wordpress-org/screenshot-3.png) | ![Countries of Europe in three groups with a legend](.wordpress-org/screenshot-6.png) |

| Regions in the editor | Markers in the editor |
|---|---|
| ![A state is chosen, its value, hint and picture are on the right](.wordpress-org/screenshot-2.png) | ![A marker with its place, address and group](.wordpress-org/screenshot-4.png) |

A table is checked before anything changes:

<img src=".wordpress-org/screenshot-5.png" alt="The report about pasted cells names a line that was not understood" width="560">

## Limits

- These are maps of regions, not of streets. There are no routes and no search
  by an address from a map service.
- Where borders are disputed, the maps follow the point of view of Ukraine in
  Natural Earth. Countries whose own regions are disputed are not in the list,
  a GeoJSON file can be uploaded for them.
- A Google sheet has to be open to anyone with the link.

## Requirements

- WordPress 6.7 or newer
- PHP 8.1 or newer

## Installation

Download the archive from the release on this page and upload it on the
Plugins screen. Then open Fluko Maps in the admin menu, press New map and
choose a country.

## Help

Questions and bug reports go to support@vitaliihura.com. Security issues go to
the same address with Security in the subject, see [SECURITY.md](SECURITY.md).

## For developers

The compiled scripts and styles in `assets/dist` are built from `assets/src`:

```bash
npm ci && npm run build
```

Every hook appeared in 1.0.0, signatures stay stable within a minor version.

| Hook | Type | What it is for |
|---|---|---|
| `fluko_maps_loaded` | action | Runs after the plugin has built its modules: `$plugin` |
| `fluko_maps_map` | filter | Settings of a map before it is drawn: `$settings, $id` |
| `fluko_maps_region_label` | filter | Text of a region for the hint, the list and screen readers: `$label, $code, $id` |
| `fluko_maps_marker_label` | filter | The same for a marker: `$label, $marker, $id` |
| `fluko_maps_template` | filter | Template file of the map: `$file, $name` |
| `fluko_maps_enqueue_styles` | filter | Whether the styles load with a map: `$enqueue` |
| `fluko_maps_log_directory` | filter | Folder of the plugin log: `$directory` |
| `fluko_maps_log_retention_days` | filter | How many days the log is kept: `$days` |

A theme can replace the template with a copy in
`yourtheme/fluko-region-maps/map.php`.

## License

GPL-2.0-or-later. Outlines are made from Natural Earth, which is in the public
domain. Licenses of the bundled fonts and data are in the `licenses` folder.
