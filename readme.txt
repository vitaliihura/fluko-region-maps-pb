=== Fluko Region Maps ===
Contributors: vitaliihura
Tags: map, interactive map, world map, svg map, choropleth
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Interactive maps of the world and countries by region: colors, hints, links, markers, CSV and Google Sheets. No requests from visitors to other sites.

== Description ==

Show where you work, which regions you deliver to, how a number differs from state to state, or where your dealers are. Choose a map, click regions, give them colors, hints and links, and put the map on a page with a block, a shortcode or an Elementor widget.

The plugin is free, there is no paid version. The maps are inside the plugin: no key, no account, and browsers of visitors ask no other site for anything.

= Maps =

* The world, Europe and 104 maps of countries by region, among them the United States, Canada, the United Kingdom, Germany, France, Italy, Spain, Poland, Ukraine, Australia, Brazil and Japan. France also by departments, Italy and Spain also by provinces.
* A country that is not there, districts or your own sales areas: upload a GeoJSON file, and it becomes a map with the same features. Up to 1000 regions.
* Alaska, the Canary Islands, French overseas regions and other remote places are drawn in their own boxes, so the main part stays large.

= Regions =

* A color for each region, a color by value, or named groups with a legend, for example Office and Opens soon.
* A hint with text, bold and italic, links and a picture. A region can also lead to a page.
* Names, codes or values right on the map. Labels that do not fit are left out instead of covering each other.

= Markers =

* Branches, shops, dealers: a name, an address, a picture, a link and a group.
* Paste coordinates or a link from an online map, or click the place.
* Visitors can choose a group of markers and find a place by its name or address.

= Data from a table =

* Upload a CSV file or paste cells from a spreadsheet. A report shows what will change and which lines were not understood, before anything changes.
* Connect a Google sheet, and the map follows it every hour or once a day.
* Download the data as CSV, edit it and upload it again.

= For everyone who visits =

* The map is part of the page as SVG and is visible without JavaScript.
* It works with a mouse, a finger and a keyboard. Under the map there is a list of the regions and markers, for screen readers and for people who prefer text.
* Visitors can zoom in. The page still scrolls as usual over the map.

= Borders =

Outlines come from Natural Earth, which is in the public domain. Where borders are disputed, the maps follow the point of view of Ukraine in that source, with Crimea as a part of Ukraine; Kosovo and Taiwan are separate regions. Countries whose own regions are disputed are not in the list. Outlines you upload are shown as they are in your file.

= Logs and diagnostics =

The plugin keeps its own log of errors and warnings and reports problems in Tools > Site Health. Fluko Maps > Diagnostics shows recent errors, the log and a debug mode that switches itself off. No personal data, card numbers or API keys are written to the log.

= External services =

The maps are part of the plugin and are drawn by your server. Browsers of visitors ask no other site for anything.

The plugin connects to another server only when you paste a link to a Google sheet in the editor of a map. Then your server downloads the sheet from Google (docs.google.com and googleusercontent.com): when you press Get the data now and on the schedule you chose, every hour or once a day. Google gets the address of the sheet and the IP address of your server. The service is provided by Google: [terms of service](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy).

= Source code =

The full source, including the uncompressed JavaScript and SCSS in `assets/src`, is in this plugin and on GitHub: https://github.com/vitaliihura/fluko-region-maps-pb. To build the assets run `npm ci && npm run build`.

= Fonts =

The settings screens use the Inter and Unbounded fonts, bundled with the plugin and loaded only on its own admin screens. Both are licensed under the SIL Open Font License 1.1: https://openfontlicense.org.

== Installation ==

1. Install the plugin on the Plugins screen and activate it.
2. Open Fluko Maps and press New map. Choose a country.
3. Click regions, set colors, hints and links, add markers, and save.
4. Add the Region map block to a page, or paste the shortcode of the map.

== Frequently Asked Questions ==

= What are the requirements? =

WordPress 6.7 or newer and PHP 8.1 or newer.

= My country is not in the list. What can I do? =

Press Upload outlines in the form of a new map and choose a GeoJSON file with longitude and latitude. Many statistics offices publish such files. Check that the license of the file lets you use it on a site.

= Does it show streets? =

No. These are maps of regions. For streets and routes use an online map service.

= Does it find coordinates by an address? =

No, that needs a paid service. Copy the coordinates or the link from any online map and paste them, or click the place on the map.

= Does the Google sheet have to be public? =

Anyone with the link must be able to view it. Your server reads the sheet, not the visitors. If the sheet cannot be read, the map keeps its last data and you see the reason in the list of maps.

= Will the map slow my page down? =

A country adds about 5 to 25 KB to the page after compression, the world about 50 KB. The script and the styles load only on pages with a map.

= Does it work with Elementor and other builders? =

There is a widget for Elementor. In other builders use the shortcode.

= Can I transfer maps from MapGeo? =

If MapGeo (Interactive Geo Maps) was used on the site, the list of maps has a button for that. Regions, colors, hints, links and markers become new maps, and a report names what could not be taken. Nothing changes in MapGeo. Fluko Region Maps is not connected with its authors.

= Can my theme change the markup of the map? =

Yes. Copy a file from the plugin `templates` folder to `yourtheme/fluko-region-maps/` and edit the copy.

= Who can edit maps? =

Administrators only.

= What happens when I delete the plugin? =

Your maps stay in the database, so that a later installation finds them. To remove them too, turn on the deletion of data on the Settings tab first.

== Screenshots ==

1. A map on a page: states colored by the number of dealers, and a hint with a picture and links.
2. The editor: choose a region on the map or in the list, give it a value, a hint and a picture.
3. Dealers as markers in groups, with buttons for the groups and a list with a search.
4. A marker in the editor: its place, address and group.
5. A table is checked before anything changes, and a line that was not understood is named.
6. Named groups with a legend and the names of countries on the map.
7. The look of a map: colors, groups, legend and labels.
8. All maps with their shortcodes and the pages they are on.

== Changelog ==

= 1.0.0 =
* First release.
