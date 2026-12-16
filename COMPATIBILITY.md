# Compatibility

What is checked by machine, what is checked by hand, and what is known not to work. The weekly "Compatibility" workflow (`scripts/ci compat`)
writes the versions it ran against in its summary.

| What | How |
| --- | --- |
| PHP 7.2 to 8.5 | Unit tests on every change |
| WordPress 6.0 and the latest, PHP 7.4, 8.3 and 8.5 | Integration tests on every change |
| A network of sites, also a site added later | `scripts/ci multisite` on every change |
| Chromium | Every widget and admin page on every change |
| Firefox and WebKit (Safari's engine) | Every widget, weekly |
| Twenty Twenty-One, Astra, Hello Elementor, the default theme | Every widget, weekly |
| Elementor, its Shortcode element; the block editor | Weekly; on every change |
| Autoptimize, SiteGround Optimizer (scripts and styles combined), Wordfence | Every widget, weekly |
| Right to left | Pictures of every layout on every change |
| No WP-Cron | Integration test: the settings say so and give the cron line |

Paid software cannot be downloaded by the tests: Divi, WP Rocket. LiteSpeed Cache needs its own web server. Check those by hand.

## By hand, on a site before it is relied on

1. `scripts/smoke-live https://the-site/` passes before and after the install.
2. Every page with a widget, on a computer and a phone: the reviews show, the slider moves, "read more" opens.
3. The same as a visitor who is not logged in, after the cache of the site (and Cloudflare) was cleared.
4. Settings, Support: no warning about scheduled tasks, and the last refresh worked.
5. The day after: the reviews were refreshed.
