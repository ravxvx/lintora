# Lintora – SEO & Accessibility Audit for Elementor

WordPress plugin by SmartSite.ie: SEO and accessibility (WCAG 2.2) audit for pages built with Elementor. Audit panel in the Elementor editor (click an issue to select the widget) and a site report for all Elementor pages, templates and drafts.

- Main file: `lintora.php`, classes in `includes/class-lintora-*.php` (prefix `Lintora_`), text domain `lintora`, requires Elementor.
- Check logic: `assets/js/checks.js` (one engine for editor and report); check names/severity/help: `includes/class-lintora-checks.php`.
- Release: bump `Version` in `lintora.php` and `Stable tag` in `readme.txt`, merge, then Actions → "Deploy to WordPress.org" → Run workflow (needs secrets `SVN_USERNAME`, `SVN_PASSWORD` and variable `WPORG_LIVE=true`). Only after wp.org approves the plugin.
