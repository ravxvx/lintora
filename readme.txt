=== Lintora – SEO & Accessibility Audit for Elementor ===
Contributors: ravxvx
Tags: elementor, accessibility, seo, wcag, alt text
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO and accessibility checker for Elementor: finds missing ALT text, bad heading structure and empty links, and selects the widget to fix.

== Description ==

Lintora checks pages built with Elementor for common **SEO and accessibility (WCAG) problems** and takes you straight to the widget that causes them. It works with the free version of Elementor and with Elementor Pro. It is made by SmartSite.ie and is not affiliated with Elementor.

Most audit tools give you a list of HTML snippets and leave you to work out which widget they belong to. Lintora knows the Elementor structure: every issue shows the widget it comes from, and one click opens it in the editor.

= Audit inside the Elementor editor =

* An **Audit** button in the editor with the number of errors on the page
* The list updates while you edit, so you see the problem disappear when you fix it
* Click an issue and Lintora **selects the widget** in Elementor and highlights it in the preview
* Filter by Accessibility or SEO, read "How to fix" with Elementor-specific steps and the WCAG criterion
* **Published page check**: loads the live page with your theme and SEO plugin and checks the title tag, meta description, language, number of H1 headings, noindex and zoom

= Site report for all Elementor pages =

* Audits every page, post, landing page and template (header, footer, popup…) built with Elementor, including drafts
* Errors, warnings and notices per page, "What to fix first" across the whole site
* **Fix in Elementor** links open the page in the editor with the faulty widget selected
* Filter by issue or category, search, CSV export
* Optional "Audit" column in the Pages and Posts lists

= What Lintora checks =

Accessibility (WCAG 2.2):

* Images without ALT text, ALT text that is a file name (IMG_1234.jpg)
* Links and buttons without an accessible name: icon links, social icons, linked images, slider arrows, menu toggles
* Empty headings and skipped heading levels (H2 → H4)
* Form fields with only a placeholder and no label
* Videos, maps and embeds without a title
* Video or audio that plays sound automatically, carousels that move automatically
* Links to "#" or "javascript:", links opening a new tab without warning
* Positive tabindex, focusable elements inside aria-hidden, duplicate IDs used by labels, data tables without header cells
* Page language and disabled pinch zoom (published page)

SEO:

* Missing H1, more than one H1 (also the common theme title + Elementor heading duplicate)
* Vague link text such as "Read more" or "Click here" (English, Polish, German, Spanish, French, Italian and Dutch built in, add your own)
* Images without width and height (layout shift, Core Web Vitals)
* Pages with little text and pages without internal links
* Missing or overlong title and meta description, noindex, canonical pointing elsewhere (published page)

= Honest results =

Automated tests can find many common barriers, but not all of them. Lintora does not show a "compliance score" and does not claim that a page is accessible. Colour contrast, keyboard use, focus order and the meaning of your content still need a manual check. The "What is checked" tab lists every check with its severity, WCAG reference and fix.

Lintora does not add an accessibility overlay or toolbar and does not change your pages. It only reads them.

= Privacy =

Everything runs on your own site. Lintora does not send your content to any external service, does not use tracking and has no account or API key. The published page check is a request from your server to your own site.

= Works well with =

* **Serplio – SEO Workspace** for meta titles, descriptions, Search Console and keyword work
* **Ramply – Accessibility Audit & Fixes** for a site-wide WCAG scan of WooCommerce stores, AI ALT text and an accessibility statement

== Installation ==

1. Make sure Elementor is installed and active.
2. Install Lintora from Plugins → Add New, or upload the ZIP file, and activate it.
3. Open any page in Elementor and click **Audit** in the bottom-right corner.
4. To check the whole site go to **Elementor → SEO & A11y Audit** and click **Audit all pages**.

== Frequently Asked Questions ==

= Does Lintora work with the free Elementor? =

Yes. Elementor Pro is not required. Pro widgets (forms, carousels, theme builder templates) are checked as well when you use them.

= Does it make my site WCAG or European Accessibility Act compliant? =

No plugin can do that on its own. Lintora finds common problems and helps you fix them at the source, in Elementor. Compliance depends on your whole site, your content and a manual review.

= Why does the editor say "No H1 in the Elementor content"? =

Many themes print the page title as an H1 above the Elementor content, which Lintora cannot see in the editor. Click **Check published page** to check the page as visitors get it. If you use the "Elementor Canvas" or "Elementor Full Width" template, the theme title is not shown and a missing H1 is reported as an error.

= Why is the published page not checked? =

Only published pages without a password can be loaded as a visitor. Lintora uses a request from your server to your own site (a loopback request). If your host blocks those, Lintora shows the reason instead of guessing.

= Does the audit slow down my site? =

No. Nothing is loaded for visitors. Lintora runs only in the Elementor editor and on its own admin screen, when you open them.

= Is my content sent anywhere? =

No. Lintora does not use any external service.

= Can I change the checks? =

Developers can change titles, help texts and severity with the `lintora_check_definitions` filter, the vague link texts with `lintora_vague_link_words` and the audited post types with `lintora_post_types`.

== Screenshots ==

1. Audit panel in the Elementor editor: click an issue to select the widget.
2. Site report with errors, warnings and notices for every Elementor page.
3. Issue details with "Fix in Elementor" links and how to fix them.
4. Published page check: title, meta description, language and H1 count.
5. Every check with its severity, WCAG criterion and fix.

== Changelog ==

= 1.0.1 =
* Fix: issues found in Elementor 4 atomic elements (e-heading, e-image, e-button…) in the site report are now linked to the element itself instead of its parent container, so "Fix in Elementor" selects the right element.
* Tested with Elementor 4.4.3.

= 1.0.0 =
* First release: audit panel in the Elementor editor, site report, published page check, 33 checks, CSV export, Pages list column.

== Upgrade Notice ==

= 1.0.1 =
Better support for Elementor 4 atomic elements in the site report.

= 1.0.0 =
First release.
