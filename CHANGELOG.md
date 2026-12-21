# Changelog

All notable changes to this project are documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/).

## 1.0.2 - 2026-12-21

### Security

- With a custom login URL set, a request such as `/wp-login.php/x` still ran `wp-login.php` (the server treats `/x` as PATH_INFO), so the login form loaded at an unblocked address and its form action revealed the custom URL. Every path segment is now checked, so these requests get the 404 page too.
- With a custom login URL set, `wp-login.php?action=postpass` stays reachable for the password form of protected posts. A request that made WordPress run another action at that address (`action=login` in the POST body, or `checkemail` in the query string) got the login form or a page linking to the custom URL. These requests now get the 404 page; the password form of protected posts works as before.

### Fixed

- The custom CSS filter damaged valid CSS: `scroll-behavior` and `overscroll-behavior` lost part of their name (`scroll- smooth`), and range media queries such as `@media (width < 600px)` lost the `<`. Only the old `behavior` property and a `<` that could start an HTML tag are removed now, and the filter repeats until nothing is left to remove.

## 1.0.1 - 2026-12-16

### Security

- The visitor address was taken from the left-most `X-Forwarded-For` entry whenever that header was chosen, and from `CF-Connecting-IP` or `X-Real-IP` without checking who sent them. A client could send its own header to get a new address on every request (and never be locked out) or to pose as an allowlisted address. Proxy headers are now read only when `REMOTE_ADDR` is a trusted proxy, and `X-Forwarded-For` is read from the right: trusted proxies are skipped and the first address that is not one is used. `REMOTE_ADDR` is still the default.

### Added

- "Trusted proxies" setting (`trusted_proxies`): IP addresses and CIDR ranges your proxy or load balancer connects from. Sites that read a proxy header must fill it in after updating, otherwise the direct connection address is used.
- Tests for spoofed `X-Forwarded-For`, `CF-Connecting-IP` and `X-Real-IP` headers.

## 1.0.0 - 2026-12-16

### Added

- Login screen branding: logo with size, link and text; page, form, text, link, button and button-text colours; background image with cover, fit and tile modes; corner radius; custom CSS.
- Options to hide the "Go to site" link and the language switcher.
- Customizer-like settings screen with a live preview (desktop, tablet and mobile widths), updated over `postMessage` as settings change.
- Optional custom login URL: the login form is served at `/<slug>/`, direct `wp-login.php` and `wp-register.php` requests get the theme's 404 page, logged-out `wp-admin` visits go to `/404/`, and core login links and emails are rewritten.
- Safe fallbacks for the custom URL: reserved and in-use slugs are refused, the new URL is shown and emailed on change, `WPCLP_DISABLE_LOGIN_URL` switches it off from `wp-config.php`, and nothing is written to `.htaccess`.
- Login attempt limits with lockout, covering the login form and XML-RPC; IPv6 counted per /64; optional Cloudflare, `X-Forwarded-For` and `X-Real-IP` support; IP and CIDR allowlist.
- Attempts-left notice, lockout message and generic "username or password is incorrect" errors.
- Lockout log with an Unlock action.
- Filters and actions: `wpclp_settings`, `wpclp_client_ip`, `wpclp_lockout`, `wpclp_blocked_request`, `wpclp_blocked_admin_redirect`.
- Uninstall cleanup for single sites and multisite.
- PHPUnit tests for settings, CSS output, login URL rules, IP helpers, the limiter, the login guard and uninstall.
