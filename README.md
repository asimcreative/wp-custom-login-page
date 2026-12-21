# WP Custom Login Page: customize the WordPress login page, hide wp-login.php and limit login attempts

WP Custom Login Page is a free, open-source WordPress plugin for site owners and agencies that brands the `wp-login.php` screen with your logo, colours, background and custom CSS in a **live preview**. It can also move the login form to a custom login URL and **limit login attempts** with a temporary lockout, so one small plugin replaces three. Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

```bash
cd wp-content/plugins && git clone https://github.com/asimcreative/wp-custom-login-page.git
```

[![CI](https://github.com/asimcreative/wp-custom-login-page/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/wp-custom-login-page/actions/workflows/ci.yml) [![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE) [![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/) [![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-21759b.svg)](https://wordpress.org/) [![Tested up to 7.2](https://img.shields.io/badge/tested%20up%20to-7.2-21759b.svg)](readme.txt) [![Code style: WPCS](https://img.shields.io/badge/code%20style-WPCS-8892bf.svg)](phpcs.xml.dist)

![The WordPress login page branded with WP Custom Login Page: a custom store logo, light grey background, rounded form and dark green Log In button](docs/screenshot.png)

Client sites should not greet their owners with the WordPress logo, and the login form is the page bots hit most. Most login customizer plugins ship a template marketplace and load Google Fonts; most security plugins do fifty things. This plugin does the login screen well and nothing else: no external requests, no tracking, no page builder.

## Features

### Branding
- **Logo** from the media library, with width, height, link and accessible text. The logo links to your home page instead of wordpress.org.
- **Colours** for the page background, form, form text, links, button and button text. Empty means "WordPress default", so you only change what you need.
- **Background image** with cover, fit or tile modes.
- **Corner radius** for the form and button.
- **Custom CSS**, printed last so it wins.
- **Hide** the "Go to site" link and the language switcher.
- **Live preview** in a customizer-like screen: controls on the left, the login page on the right, updated as you type, with desktop, tablet and mobile widths.
- Built on CSS custom properties with the core values as fallbacks, so it does not fight core CSS or plugins that add fields to the form (two-factor, CAPTCHA).

### Security
- **Custom login URL** (optional): serve the login form at `/team-door/` (your choice). Direct requests for `wp-login.php` and `wp-register.php` get your theme's 404 page, and logged-out visits to `wp-admin` go to `/404/` instead of revealing the new address. Links WordPress prints (logout, lost password, reset emails) are rewritten automatically.
- **Safe fallback** for the custom URL: reserved words (`login`, `admin`, `wp-admin`, ...) and addresses used by existing posts or pages are refused, the new URL is shown and emailed to you when it changes, nothing is written to `.htaccess`, and one line in `wp-config.php` switches it off if you forget it.
- **Limit login attempts**: lock an address out after N failures within M minutes, for a time you choose. Works for the login form and XML-RPC, and blocks even a correct password during a lockout.
- **IPv6 aware**: IPv6 addresses are counted per /64 network, so an attacker cannot rotate through the billions of addresses in one connection.
- **Proxy aware, safely**: reads `REMOTE_ADDR` by default. Cloudflare, `X-Forwarded-For` or `X-Real-IP` are read only when the request comes from a trusted proxy you list, and `X-Forwarded-For` is read from the right, so a client cannot fake its address by sending the header itself.
- **Allowlist** of IP addresses and CIDR ranges (IPv4 and IPv6) that are never locked out.
- **Attempts left** shown on the login form, and a clear lockout message.
- **Generic error messages**: "The username or password is incorrect." instead of telling attackers which usernames exist.
- **Lockout log** on the settings screen with an **Unlock** button.

## Requirements

- WordPress 6.6 or later (tested up to 7.2)
- PHP 7.4 or later (8.x supported)
- The custom login URL is for single sites; on multisite networks branding and attempt limits work, the custom URL is not offered in this version.

## Installation

1. Download the latest release zip from the [GitHub repository](https://github.com/asimcreative/wp-custom-login-page), or clone it into `wp-content/plugins/wp-custom-login-page`.
2. Upload it via **Plugins → Add New → Upload Plugin** and activate **WP Custom Login Page**.
3. Open **Settings → Login Page**, pick a logo and colours and watch the preview, then save.
4. Optional: type a word under **Custom login URL**, save, and bookmark the address shown at the top of the screen.

```bash
cd wp-content/plugins
git clone https://github.com/asimcreative/wp-custom-login-page.git
```

## Usage examples

**A shop in Karachi with a green brand:** logo `logo.png`, page background `#f5f5f4`, button `#01411c`, links `#01411c`, radius `8`. The login page now matches the storefront and the logo links to the shop.

**A client site you maintain:** set the custom login URL to `team-door`. Staff log in at `https://example.com/team-door/`, bots hitting `/wp-login.php` get a 404, and five wrong passwords lock that address out for 20 minutes.

**Custom CSS:**

```css
/* Wider form, no shadow, rounded inputs. */
.login #login { width: 360px; }
.login form { box-shadow: none; }
.login input[type="text"],
.login input[type="password"] { border-radius: 6px; }
```

## Settings reference

Settings are stored in the `wpclp_settings` option and edited under **Settings → Login Page** (requires `manage_options`). Recent lockouts are stored in `wpclp_lockouts`; counters are transients (`wpclp_f_*`, `wpclp_l_*`).

| Setting | Key | Values | Default |
| --- | --- | --- | --- |
| Logo image | `logo_id` | image attachment ID | `0` (WordPress logo) |
| Logo width / height | `logo_width`, `logo_height` | 16-400 px | `84` |
| Logo link | `logo_url` | `http(s)://` URL or `/path` | home page |
| Logo text | `logo_title` | text, max 200 chars | site name |
| Page / form background, form text, links, button, button text | `background_color`, `form_background`, `form_text_color`, `link_color`, `button_color`, `button_text_color` | `#rgb` or `#rrggbb`, empty = default | empty |
| Background image | `background_image_id` | image attachment ID | `0` |
| Background image size | `background_size` | `cover`, `contain`, `repeat` | `cover` |
| Corner radius | `form_radius` | 0-32 px | `0` |
| Custom CSS | `custom_css` | CSS, max 20,000 bytes (`<` is removed where it could start an HTML tag) | empty |
| Hide "Go to site" / language switcher | `hide_back_link`, `hide_language_switcher` | bool | `false` |
| Custom login URL | `login_slug` | 3-50 chars `a-z 0-9 - _`, not reserved | empty (off) |
| 404 for logged-out wp-admin | `hide_wp_admin` | bool | `true` |
| Limit failed logins | `limit_enabled` | bool | `true` |
| Attempts allowed | `max_attempts` | 1-50 | `5` |
| Within (minutes) | `window_minutes` | 1-1440 | `15` |
| Lockout length (minutes) | `lockout_minutes` | 1-10080 | `20` |
| Visitor address from | `ip_source` | `REMOTE_ADDR`, `HTTP_CF_CONNECTING_IP`, `HTTP_X_FORWARDED_FOR`, `HTTP_X_REAL_IP` | `REMOTE_ADDR` |
| Trusted proxies | `trusted_proxies` | IPs and CIDR ranges, max 100 | empty (headers ignored) |
| Allowlist | `allowlist` | IPs and CIDR ranges, max 100 | empty |
| Generic error messages | `generic_errors` | bool | `true` |

## Hooks

| Hook | Type | Arguments | Use it to |
| --- | --- | --- | --- |
| `wpclp_settings` | filter | `array $settings` | Force settings from code (a must-use plugin or another plugin; the theme loads too late). The result is sanitized again. |
| `wpclp_client_ip` | filter | `string $ip, array $server` | Work out the visitor address yourself for an unusual proxy setup. |
| `wpclp_lockout` | action | `string $ip, string $username, int $until` | Log or alert when an address gets locked out. |
| `wpclp_blocked_request` | action | none | Run code before a direct `wp-login.php` request gets the 404 page. |
| `wpclp_blocked_admin_redirect` | filter | `string $url` | Send logged-out `wp-admin` visitors somewhere other than `/404/`. |

```php
// Email the site owner on every lockout.
add_action( 'wpclp_lockout', function ( $ip, $username, $until ) {
	wp_mail(
		get_option( 'admin_email' ),
		'Login lockout',
		sprintf( '%s was locked out after trying "%s". Lockout ends at %s.', $ip, $username, wp_date( 'H:i', $until ) )
	);
}, 10, 3 );

// Brand colour from code, for every site built from the same starter.
add_filter( 'wpclp_settings', function ( $settings ) {
	$settings['button_color'] = '#01411c';
	return $settings;
} );
```

## FAQ

### Is WP Custom Login Page free?

Yes. It is free, open-source software licensed GPL-2.0-or-later. It makes no external requests and has no tracking.

### I forgot my custom login URL. How do I get back in?

Add `define( 'WPCLP_DISABLE_LOGIN_URL', true );` to `wp-config.php` and log in at `wp-login.php` as usual. The address was also emailed to you when you set it. Renaming the plugin folder over FTP works too, since the plugin writes nothing to `.htaccess`.

### Is hiding the login URL real security?

It is noise reduction. Bots that hammer `/wp-login.php` get a 404 and stop filling your logs, but anyone who sees a "log in to comment" link learns the address. Strong passwords and the attempt limit do the real work.

### Which word can I use for the login URL?

3 to 50 lowercase letters, digits, dashes or underscores. WordPress words (`login`, `admin`, `wp-admin`, `dashboard`, `feed`, ...) and the address of any existing post or page are refused.

### Why does everyone get locked out together when my site is behind Cloudflare?

Behind a proxy every visitor arrives from the proxy's address. Set **Visitor address comes from** to Cloudflare (or your proxy's header) and list the addresses the proxy connects from under **Trusted proxies** (for Cloudflare, the ranges published at [cloudflare.com/ips](https://www.cloudflare.com/ips/)). The header is only read when `REMOTE_ADDR` is one of those trusted proxies, so a visitor who reaches the server directly cannot fake an address. For `X-Forwarded-For`, the plugin reads the list from the right, skips trusted proxies and uses the first address that is not one; anything the client put at the left of the header is ignored.

### What if I lock myself out?

Wait for the lockout to end, ask another administrator to click **Unlock**, or add your IP to the allowlist from another network. You can also delete the plugin's `wpclp_l_*` transients.

### Will it break two-factor, CAPTCHA or WooCommerce login forms?

No. The plugin only styles the core login screen through core hooks and does not replace the form. WooCommerce "My Account" logins go through `authenticate`, so the attempt limit covers them too.

### Does the live preview change my site before I save?

No. The preview is a copy of the login screen shown only to you; changes go live when you click **Save Changes**.

### Does it work on multisite?

Branding and attempt limits work on every site of a network. The custom login URL is not offered on multisite networks in this version.

### Does the plugin store personal data?

Lockouts store the IP address and the username that was tried, for the last 50 lockouts, visible to administrators. Counters are temporary and expire. Everything is removed when the plugin is deleted.

## Development

```bash
composer install
composer test    # PHPUnit: settings, CSS builder, login URL rules, IP helpers, limiter, guard, uninstall
composer phpcs   # WordPress coding standards
```

`Settings`, `Css`, `LoginUrl`, `Ip`, `Limiter` and `LockoutLog` do not call WordPress and are tested with plain PHPUnit. `LoginGuard`, `CustomLoginUrl` and `uninstall.php` are tested with small WordPress stand-ins in `tests/stubs`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

---

Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).
