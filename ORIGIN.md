# Origin

This repository starts from "Rich Showcase for Google Reviews" (WordPress.org slug `widget-google-reviews`) version 7.2, copyright RichPlugins (support@richplugins.com), licensed GPL-2.0-or-later. The initial commit is the unmodified upstream source.

The rebuild will remove the RichPlugins hosted connector (app.richplugins.com) and the cdn.reviewsplugin.com asset loading, and make the Google Places calls send a Referer header so Places API keys can keep HTTP-referrer restrictions. Original copyright and license notices are kept in every file that carries them.
