=== WP Custom Login Page ===
Contributors: asimcreative
Tags: custom login, login page, hide login, limit login attempts, login customizer
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Brand wp-login.php with your logo, colours and CSS in a live preview. Optional custom login URL and login attempt limits with lockout.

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

= I forgot my custom login URL. =

Add define( 'WPCLP_DISABLE_LOGIN_URL', true ); to wp-config.php and log in at wp-login.php. The address was also emailed to you when you set it.

= My site is behind Cloudflare and everyone gets locked out together. =

Set "Visitor address comes from" to Cloudflare and paste Cloudflare's IP ranges (cloudflare.com/ips) into "Trusted proxies". The header is only read for requests that come from a trusted proxy, so it cannot be faked by connecting to the server directly.

= Does it work with two-factor and CAPTCHA plugins? =

Yes. The plugin styles the core login form through core hooks and does not replace it.

= Does it work on multisite? =

Branding and attempt limits work on every site. The custom login URL is not offered on networks in this version.

== Changelog ==

= 1.0.1 =
* Security: proxy headers are read only when the request comes from a trusted proxy listed in the new "Trusted proxies" setting, and X-Forwarded-For is read from the right (first address that is not a trusted proxy). Before, a client could send its own X-Forwarded-For header to dodge lockouts or pose as an allowlisted address.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.1 =
Security fix for sites that read the visitor address from a proxy header. After updating, list your proxy's addresses under "Trusted proxies", or the plugin uses the direct connection address.

= 1.0.0 =
Initial release.
