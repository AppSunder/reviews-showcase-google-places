# Origin

This repository starts from "Rich Showcase for Google Reviews" (WordPress.org slug `widget-google-reviews`) version 7.2, copyright RichPlugins (support@richplugins.com), licensed GPL-2.0-or-later. The initial commit is the unmodified upstream source.

The rebuild will remove the RichPlugins hosted connector (app.richplugins.com) and the cdn.reviewsplugin.com asset loading, and make the Google Places calls send a Referer header so Places API keys can keep HTTP-referrer restrictions. Original copyright and license notices are kept in every file that carries them.

## The rpi library

The `rpi` JavaScript and CSS (`assets/src/vendor/rpi-*.js`, `rpi-*.css`) is RichPlugins code. It is not an extra download of unknown terms: the unmodified upstream 7.2 package, as distributed on WordPress.org, already contained all of it (see `assets/7.2/js/public-main.js`, `assets/7.2/js/admin-main.js` and `assets/7.2/css/public-main.css` in the first commit, da4d777), under the plugin's `License: GPLv2 or later` header. We use it on that basis, as a fork of a GPL-2.0-or-later work. We have not independently verified that RichPlugins wrote every line; that is the same position as for the rest of the upstream code. If RichPlugins or a third party raises a provenance or licence concern, replace the library (tracked as APPS-17).
