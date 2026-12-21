=== WP Custom Login Page ===
Contributors: asimcreative
Tags: custom login, login page, hide login, limit login attempts, login customizer
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customize the WordPress login page with your logo, colours and CSS in a live preview. Optional custom login URL and login attempt limits.

== Description ==

WP Custom Login Page replaces the WordPress logo and colours on the login screen with your own brand, and adds two security options that usually need separate plugins: a custom login URL and limits on failed login attempts.

= Branding =

* Logo from the media library with size, link and accessible text.
* Colours for the background, form, text, links and button.
* Background image (cover, fit or tile) and corner radius.
* Custom CSS.
* Hide the "Go to site" link and the language switcher.
* Live preview with desktop, tablet and mobile widths: see every change before you save.

= Security =

* Optional custom login URL. wp-login.php shows your 404 page, logged-out wp-admin visits do not reveal the new address, and core links and emails are rewritten.
* Safe fallback: reserved words and existing page addresses are refused, the new URL is emailed to you, and define( 'WPCLP_DISABLE_LOGIN_URL', true ); in wp-config.php switches it off.
* Limit login attempts with a temporary lockout; covers the login form and XML-RPC.
* IPv6 addresses counted per /64 network.
* Proxy support (Cloudflare, X-Forwarded-For, X-Real-IP) only when you choose it, and only for requests from trusted proxies you list.
* Allowlist of IP addresses and CIDR ranges.
* Generic "username or password is incorrect" message.
* Lockout log with an Unlock button.

= For developers =

Hooks: `wpclp_settings`, `wpclp_client_ip`, `wpclp_lockout`, `wpclp_blocked_request`, `wpclp_blocked_admin_redirect`. See the README on GitHub for examples.

= Privacy =

No external requests, no tracking, no telemetry. Lockouts store the IP address and the username that was tried (last 50 lockouts), visible to administrators and removed when the plugin is deleted.

== Installation ==

1. Upload the `wp-custom-login-page` folder to `/wp-content/plugins/`, or install the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to Settings > Login Page, design the login screen in the live preview and save.
4. Optional: set a custom login URL and bookmark the address shown at the top of the screen.

== Frequently Asked Questions ==

= Is WP Custom Login Page free? =

Yes. It is free, open-source software licensed GPL-2.0-or-later. It makes no external requests and has no tracking.

= I forgot my custom login URL. How do I get back in? =

Add `define( 'WPCLP_DISABLE_LOGIN_URL', true );` to wp-config.php and log in at wp-login.php as usual. The address was also emailed to you when you set it. Renaming the plugin folder over FTP works too, since the plugin writes nothing to .htaccess.

= Is hiding the login URL real security? =

It is noise reduction. Bots that hammer /wp-login.php get a 404 and stop filling your logs, but anyone who sees a "log in to comment" link learns the address. Strong passwords and the attempt limit do the real work.

= Which word can I use for the login URL? =

3 to 50 lowercase letters, digits, dashes or underscores. WordPress words (login, admin, wp-admin, dashboard, feed, ...) and the address of any existing post or page are refused.

= Why does everyone get locked out together when my site is behind Cloudflare? =

Behind a proxy every visitor arrives from the proxy's address. Set "Visitor address comes from" to Cloudflare (or your proxy's header) and list the addresses the proxy connects from under "Trusted proxies" (for Cloudflare, the ranges published at cloudflare.com/ips). The header is only read when REMOTE_ADDR is one of those trusted proxies, so a visitor who reaches the server directly cannot fake an address. For X-Forwarded-For, the plugin reads the list from the right, skips trusted proxies and uses the first address that is not one.

= What if I lock myself out? =

Wait for the lockout to end, ask another administrator to click Unlock, or add your IP to the allowlist from another network. You can also delete the plugin's wpclp_l_* transients.

= Will it break two-factor, CAPTCHA or WooCommerce login forms? =

No. The plugin only styles the core login screen through core hooks and does not replace the form. WooCommerce "My Account" logins go through the authenticate filter, so the attempt limit covers them too.

= Does the live preview change my site before I save? =

No. The preview is a copy of the login screen shown only to you; changes go live when you click Save Changes.

= Does it work on multisite? =

Branding and attempt limits work on every site of a network. The custom login URL is not offered on multisite networks in this version.

= Does the plugin store personal data? =

Lockouts store the IP address and the username that was tried, for the last 50 lockouts, visible to administrators. Counters are temporary and expire. Everything is removed when the plugin is deleted.

== Changelog ==

= 1.0.2 =
* Security: with a custom login URL set, two kinds of requests still reached the login form or a page that showed the custom URL: wp-login.php followed by extra path text (/wp-login.php/x), and wp-login.php?action=postpass combined with another action. Both now get the 404 page.
* Fix: the custom CSS filter no longer damages scroll-behavior, overscroll-behavior and range media queries such as (width < 600px).

= 1.0.1 =
* Security: proxy headers are read only when the request comes from a trusted proxy listed in the new "Trusted proxies" setting, and X-Forwarded-For is read from the right (first address that is not a trusted proxy). Before, a client could send its own X-Forwarded-For header to dodge lockouts or pose as an allowlisted address.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Security fix for sites that use a custom login URL: two kinds of requests could still reveal it.

= 1.0.1 =
Security fix for sites that read the visitor address from a proxy header. After updating, list your proxy's addresses under "Trusted proxies", or the plugin uses the direct connection address.

= 1.0.0 =
Initial release.
