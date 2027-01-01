=== AppSunder Reviews for Google Places ===
Contributors: appsunder
Tags: google reviews, reviews, review slider, review widget, reviews plugin
Requires at least: 6.0
Requires PHP: 7.2
Tested up to: 7.2
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your Google reviews and star rating on your WordPress site. Free and open source, with your own Google Places API key.

== Description ==

Build instant trust with visitors by showing your real Google reviews and star rating right on your WordPress site. Setup takes a few minutes: paste a Google Places API key, choose your place, and add the widget.

There are no limits on how many Google business locations you can connect, and you can create as many widgets or shortcodes as needed to place reviews across your site. The plugin is easy to use and helps build trust with your visitors by displaying real Google reviews and your overall rating.

### Google reviews slider, grid, list and rating

* Responsive layouts: Slider, Grid, List and Rating
* Rating layout can open the reviews in a popup on click
* Floating Google rating badge with review count and a live line from your reviews, shown on every page of the site or only where you add it
* Pagination for List and Grid layouts
* Trim long reviews with a "read more" link
* UI options to customize star, text, rating and review colors
* Additional styling with your own CSS
* Works with dark themes
* Upload a custom business photo

### Embed Google reviews with Elementor, Gutenberg, WPBakery or a shortcode

* Display reviews using shortcode, widget, block, or page builders (Elementor, WPBakery, Divi, Beaver Builder, SiteOrigin)
* No limits on created widgets or shortcodes
* Optimized for performance: one CSS and one JS file, about 24 KB compressed in total, lazy-loaded images

### Google reviews, updates and privacy

* Shows the reviews Google returns for your place, using your own Google Places API key
* Connect multiple Google business places
* Places page: every connected place with its rating and last update; update reviews, create a widget or delete the place from there
* Badges: pick a preset, set position, tone and size, then publish the badge on the whole site in one click
* Asks Google again every day, or as often as you set, for the rating, the number of reviews and up to 5 reviews (Google's limit), and keeps the ones it already has
* Fully ADA compliant: built for Accessibility
* Privacy-minded: reviews are served from your own database, and with "Store images on this site" on (the default) and the downloads succeeding, visitors' browsers make no requests to Google
* Choose which reviews to display or hide, option to hide reviews without text
* "review us on Google" button to collect new reviews
* Supports multiple languages

== Frequently Asked Questions ==

= Do I need a Google API key? =
Yes. The plugin calls Google's Places API with your own key, so you need to create one in the Google Cloud Console and enable the Places API. Restrict the key to the Places API (this is what limits a leaked key), also to your site's address, and set a daily quota cap for the Places API in the Cloud Console so a leaked key cannot run up a large bill. The plugin sends your site's address with each request, so the referrer restriction works, but on its own it does not stop someone who has the key. The plugin shows the saved key only masked and tells you when it is over a year old or was saved on a different site (a copy); a key saved before version 1.2.3 counts from the first time its settings are opened.

= Is the plugin GDPR-compliant? =
No plugin can make a site compliant by itself, and the site owner decides what is shown and how long it is kept. What the plugin does: review text and ratings are saved in your own database and shown from there, so a page view makes no request to Google for them. Business photos and reviewer avatars are copied to your site's uploads folder when "Store images on this site" is on, which is the default for each place; with it off, or when a download fails, the visitor's browser loads that picture from Google and Google can see the visit. There is also an option to show only a reviewer's first name and the initial of their last name. The WordPress personal data export and erase tools cover reviewers whose name matches a WordPress account with the requester's email (sites can add more names or profile links with the rsgp_privacy_identifiers filter); for anyone else use Settings, Advance, Remove reviewer's data, by their name or Google profile link. A removed review stays away at the next refresh too, even when Google still returns it. It stays on Google until the reviewer removes it there, and importing a file exported earlier brings it back. Reviewers' names, profile links and review text stay until you remove them or delete the place, unless you set a period under Settings, Advance: a review Google has stopped returning for that long is then removed by one of the refreshes that follow. Removal waits while a refresh reports a failure, so the period is a minimum, not a deadline.

= Can I connect multiple Google Business locations? =
Yes, there are no limits on the number of Google Business places you can connect. Reviews from multiple locations can be combined in a single widget and sorted by date, or you can create separate widgets for each location.

= Will reviews update automatically? =
Yes. Once the key is saved, the plugin refreshes the rating, the number of reviews and the reviews Google sends (see the question about 5 reviews) every day. Weekly, every two weeks or monthly can be chosen in the settings. You can also refresh them at any time from the Places page.

= Does it work with Elementor, Gutenberg, and WPBakery? =
Yes. The plugin provides a native Gutenberg block, a shortcode that works in any page builder (Elementor, WPBakery, Beaver Builder, Divi, SiteOrigin), and a classic sidebar widget. You can mix all three on the same site.

= How do I embed Google reviews on a WordPress page? =
Open Google Reviews in the admin menu, find your business in the connection wizard and save the widget. Paste its shortcode into any page, add the Google Reviews block in the editor, or place the classic widget in a sidebar.

= Why do I get only 5 reviews with my own API key? =
Google's Places API sends at most 5 reviews of a place, and there is no way to ask it for the rest. The star rating and the total number of reviews are always Google's full figures.

The plugin asks again every day, unless you choose a slower schedule, and keeps every review it has been sent, so you can end up with more than 5, but do not count on it. With Places API (New), Google picks the reviews it finds most relevant, and they can be the same ones for months, so a new review may never arrive. With the older Places API, which Google no longer offers to new projects, your 5 newest reviews are asked for as well, so new ones are picked up, except when more than 5 arrive between two refreshes.

= Can I hide some reviews? =
Yes. Every review has a hide button in the widget builder, and there is an option to hide reviews without text.

= Can I show only the best reviews? =
Yes. Set Minimum stars in the widget builder to 2, 3, 4 or 5. The plugin keeps every review it collects and only shows the ones at or above that rating, so you can lower the setting again at any time.

= Can I show different reviews on different pages? =
Yes. Add a keyword to the widget's shortcode and only the reviews that mention it are shown, for example `[rsgp_reviews id=22 keyword="blocked drain, sewer"]` on a drains page. Separate several keywords with commas; a review is shown if it mentions any of them. A keyword matches words that start with it, in any case, so "drain" also finds "drains".

If fewer than 3 reviews match, every review is shown instead, so a page never ends up with one lonely review. Change that with `min`: `min=1` shows even a single match, and `min=0` never falls back. The business rating and review count still describe the whole business. The older `[grw id=22 keyword="..."]` tag works the same way.

= Can I show only the rating without reviews? =
Yes. The Rating layout shows the stars, the score and the number of reviews, and can open the reviews in a popup on click.

= How do I add a Google rating badge to every page? =
Open Google Reviews / Widgets, click Create Widget, find your place, pick a badge design and click "Display on the site" on the Publish step. The badge floats in a corner or as a top or bottom bar on every page; one badge at a time is shown site-wide. To show a badge only on some pages, use its shortcode or the Google Reviews block instead.

= Can one badge show the rating of several locations? =
Yes. Connect several places to one badge and it shows their combined rating, weighted by the number of reviews, and the total review count.

= What happens to my data if I delete the plugin? =
Nothing, by default: your settings, widgets and the reviews collected so far are kept, so a reinstall picks up where you left off. To remove everything when the plugin is deleted, turn on Remove all data when the plugin is deleted under Google Reviews / Settings / Advanced first.

= How do I back up my reviews, or move them to another site? =
Your site's normal database backup includes them, and restoring one takes the reviews back to the day it was made. For a copy of the reviews alone, use Export reviews on the Places page. Google returns only a few reviews at a time, so the older ones cannot be fetched again: export before you delete a place or the plugin's data. Import reviews, on the same page, adds what is missing and leaves what is there alone. The file holds places, reviews, translations, hidden marks and the rating history, not widgets, settings, the Google key or stored photo files. It contains reviewers' names and profile links, so treat it as personal data, and note that importing an old file brings back a review removed since, also one removed at the reviewer's request. If an update goes wrong, restore the backup made before it, or install the earlier version; the changelog says when an older version will not see newer data.

= Does the plugin slow down my site? =
No. Reviews are served from your own database, and the plugin loads one CSS and one JS file, about 24 KB compressed in total, with lazy-loaded images.

== Screenshots ==

1. Google reviews slider with the rating header
2. Rating layout: stars, score and number of reviews
3. Slider on a dark background
4. Grid layout with the business header
5. List layout
6. Floating badge
7. Widget builder: pick a design, previewed with your own reviews once a place is connected
8. Places page: connected businesses, rating and review counts

== Support ==

If you have any questions or need help using the plugin, we recommend the following steps:

1. Check the plugin's support page in your WordPress admin under "Google Reviews / Support".
2. Contact the site developer for help with a specific issue.

== External services ==

This plugin uses the Google Places API (places.googleapis.com and maps.googleapis.com), a service of Google LLC, to fetch the name, rating, photo and reviews of the businesses you connect.

* What is sent: the Place ID, the Google Places API key you saved in the plugin settings, your site's address (as the Referer header, so a key restricted to your site works), and the review language. The text you type into the business search box in the admin is sent to Google to find your business.
* When: when you connect a place, when you click update on the Places page, and on the refresh schedule you choose in the settings. Visitors to your site cause no requests to Google for review text and ratings; a photo that is not stored on your site is loaded by the visitor's browser from Google.
* Stored: the reviews and photos Google returns are saved in your WordPress database and uploads folder, so they can be shown without asking Google on each page view.
* Terms and privacy: [Google Maps Platform Terms of Service](https://cloud.google.com/maps-platform/terms) and [Google Privacy Policy](https://policies.google.com/privacy).

== Source code ==

The scripts and styles in assets/dist are built from the readable sources in assets/src (including assets/src/vendor). The build uses Node: run npm install and npm run build in the plugin folder (package.json and scripts/build-assets.mjs are included). The full source and history are also at https://github.com/AppSunder/reviews-showcase-google-places.

== Installation ==

1. Upload the plugin files to the '/wp-content/plugins/' directory, or install the plugin through the WordPress Plugins screen directly.
2. Activate the plugin through the **Plugins** menu in the WordPress admin panel.

== Roadmap ==

* Under discussion.

== Changelog ==

= 1.4.0 =
* Changed: the plugin is now called AppSunder Reviews for Google Places, and its folder is appsunder-reviews-for-google-places. WordPress sees it as a new plugin: install and activate it, which switches Reviews Showcase for Google Places off, then delete the old one. Settings, widgets, reviews and pages with the block or shortcode stay as they are.
* Fixed: this readme said a removed review comes back at the next refresh. Since 1.3.2 it stays away.

= 1.3.2 =
* Fixed: a reviewer removed on request, under Settings, Advance or with the WordPress erase tool, stays away. Before, the next refresh brought the review back when Google still returned it. To recognise it the site keeps a code made from the review, without the name or the text; Erase all data clears it. A reviewer removed with an older version has to be removed once more if they came back.
* Fixed: the Places page on a phone no longer shows a column label over the photo.

= 1.3.1 =
* New: export the collected reviews to a file from the Places page and import them on another site or after a reset. Importing adds what is missing and leaves what is there alone.
* New: Settings, Advance keeps a short log of who changed the Google key, removed a reviewer or deleted data. The key itself is never in it.
* New: the Places page says when reviewer photos still load from Google instead of from your site.
* Fixed: the business photo in a widget could turn into an empty circle months after the place was connected, because an expired Google address was used instead of the photo saved on the site.
* Fixed: two refreshes, or a refresh and the removal of a reviewer, could run at the same time and undo each other's work.
* Fixed: a fetch or a save that fails during a refresh is now reported and tried again, and a removal that fails says so instead of passing unnoticed. The old photo stays until the new one is complete.
* Fixed: names and links in dark widgets are readable, also in a light header, and the slider can be used with the keyboard.
* Changed: the slider no longer moves by itself for visitors whose device asks for reduced motion.
* Changed: the readme says plainly what Google's limit of 5 reviews means.

= 1.3.0 =
* Changed: the plugin keeps its reviews in its own database tables (rsgp_place, rsgp_review, rsgp_review_text, rsgp_stats) instead of the ones it shared with the original Widget for Google Reviews plugin. The first page load after the update copies everything over, hidden reviews and statistics included. Back up before updating, as for any update that moves data.
* Changed: a reviewer has one review per place, as on Google. Where the old tables held one per language, the newest is kept and the words in the other languages are stored with it. The "Remove duplicate reviews" button is gone, as there is nothing left for it to do.
* Note on going back: the old tables are left as they were at the update. An older version put back afterwards shows the reviews as they were then, without anything fetched, hidden or removed since, so a reviewer removed on request has to be removed there again. Updating again later does not copy the old tables a second time.
* New: once the original plugin is deleted, Settings, Advance can remove the old tables. After that, going back to an older version needs a backup.
* Fixed: Start over and Erase all data touch only the plugin's own tables, so they work while the original plugin is installed. Uninstalling with all data also removes the old tables, but only when the original plugin is not installed. If the copy cannot finish, the refresh warning says so and it is tried again every few minutes.

= 1.2.3 =
* Faster: a widget reads only the reviews it shows. The query that picked each reviewer's newest review read the whole table for every row (about 3 seconds with 4,000 stored reviews, growing with the square of the history); it now takes a few milliseconds. A widget with no review limit reads at most the newest 500 reviews of each of its places (filter rsgp_render_review_cap).
* New: Settings, Advance can remove reviews Google has stopped returning after a period you choose (3 months or more, off by default). A review Google still returns is never removed, and a removed review is deleted for good, with its photo and text.
* Changed: the Google key is no longer printed back on the settings screens; it is shown masked with the date it was saved. An empty box keeps the saved key and there is a Remove key button. A key over a year old, or saved on a different site (a copy of this one), gets a warning. The setup guide now puts the API restriction first and adds a daily quota cap.

= 1.2.2 =
* New: the administrator is emailed once when a scheduled refresh fails (and again only for a different problem; if WordPress's task runner is off and nothing else calls it, no refresh runs and no email is sent, but the admin warning and Site Health show it once the refresh is more than six hours overdue), the warning shows on every admin screen with a Dismiss link, and Tools, Site Health has a "Google reviews refresh" test.
* New: Settings, Google says when WordPress's own task runner is switched off (DISABLE_WP_CRON) and shows the crontab line to add.
* New: personal data export and erase for reviewers through the WordPress privacy tools (they find reviewers by the name of the WordPress account with the requester's email, or by names and profile links a site adds with a filter; for any other reviewer use Settings, Advance), an exact "Remove reviewer's data" on Settings, Advance, and suggested privacy policy text. Photos, review text and the cached widget go with the review.
* Fixed: the readme no longer claims the plugin makes a site GDPR compliant or that visitors never contact Google; it now says what is stored, when photos load from Google, and what the plugin does not do yet.

= 1.2.1 =
* Fixed: Start over and Erase all data no longer drop the original plugin's tables while the original is installed (it uses the same table names). The original is also recognised when its folder was renamed.
* Fixed: "For all sites" on Start over and Erase all data needs a network administrator, only applies while the plugin is network activated, and only reaches the sites of the current network.
* Fixed: removing the plugin with "remove all data" on now deletes the downloaded review photos too.
* Fixed: the widget editor warns when a light widget is previewed on a dark page, with a one click switch to the dark look.
* Fixed: the reviews popup is only as tall as its reviews instead of a full screen of empty white.
* Fixed: widgets and pages: every widget is listed in the block and widget pickers, the keyword filter of a badge shortcode also applies to its popup, a feed title keeps its backslashes, a widget chosen by id wins over an old place id, and "See All Reviews" only shows when there is a place to link to.
* Fixed: caches: cached pages are cleared after a manual connect, a changed business photo, a deleted place and a hidden review, and the stored Maps link updates on refresh.
* Fixed: the refresh job removes every pending event when the plugin is deactivated, and clears a partial-run error once the connection works again.
* Fixed: admin screens: the Overview chart counts calendar months and ignores a slow earlier request, hiding a review reports a failed update, deleting a place checks each step, the widget editor no longer loses a change made while a save is running, and Settings forms carry their security token.
* Fixed: public pages: the lightbox returns focus to where it opened from, the popup stops scrolling to the matched review as soon as a visitor scrolls, an error from Google is escaped before it is shown, and the activation redirect no longer goes to the wrong user.
* Fixed: a second site on a network no longer fails with a redeclared function, and Create Widget only shows to users who can open it.
* Changed: more automated tests and stricter checks on the shipped files.

= 1.2.0 =
* Added: a health report on Settings, Google and a notice on the plugin's screens. It explains why Google refused a refresh (billing, a restricted key, quota, an invalid key, a network problem) and what to do next.
* Added: places that have not refreshed on schedule, a refresh that is not scheduled, and one that is overdue are flagged.
* Added: after a failed refresh the plugin waits longer before each retry (1 hour, doubling to a day), so a broken key does not use up quota.
* Fixed: one place failing no longer stops the others from refreshing, and Google answers are capped at 1 MB.

= 1.1.0 =
* Added: a `keyword` option on the shortcode, to show only the reviews that mention a word on a given page, with `min` to say how many matches are needed before it filters.
* Added: after a scheduled refresh brings in changes, the plugin clears the SiteGround, WP Rocket and LiteSpeed page caches, so visitors see the new rating and reviews.
* Added: a Settings link and a Create Widget button on the plugin's row of the Plugins page, and a new description.
* Fixed: the Edit link in the widgets list opened a new widget instead of the one clicked.
* Fixed: a corner badge no longer stretches across the whole line on a phone.
* Changed: the help page is rewritten, with no screenshots of Google's old screens.

= 1.0.0 =
* First release, under the name Reviews Showcase for Google Places. A rebuild of Rich Showcase for Google Reviews 7.2 (GPL-2.0-or-later).
* Changed: a Google Places API key is required. The hosted key-free connection has been removed.
* Fixed: Places API requests send the site address as the Referer, so keys with HTTP referrer restrictions work.
* Removed: upgrade prompts, rating prompts, the deactivation survey, and calls to third-party services.
* Changed: the plugin uses its own names (rsgp_ prefix, its own shortcode [rsgp_reviews] and block). Pages saved with [grw id=1] or the old block keep working, and the first load after an update copies the settings over without removing the old ones.
* Changed: the admin and public scripts are built from readable source with npm run build; the bundled rpi library is readable source too.
* Added: Minimum stars, to show only reviews at or above a rating while still keeping every review.
* Added: uninstall.php and an opt-in setting to remove all plugin data when the plugin is deleted. Off by default.
* Fixed: the settings page no longer describes the removed key-free mode, and PHP 7.2 can parse every file.
