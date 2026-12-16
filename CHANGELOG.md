# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/).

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
