<?php
/**
 * Check definitions shared by the editor panel and the site report.
 *
 * The checks themselves run in the browser (assets/js/checks.js) on the real
 * markup Elementor produces. This class is the single source of truth for
 * their names, severity, category, WCAG reference and help text.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check definitions.
 */
class Lintora_Checks {

	/**
	 * Cached definitions.
	 *
	 * @var array|null
	 */
	private static $definitions = null;

	/**
	 * All check definitions keyed by code.
	 *
	 * Severity: error | warning | notice. Category: a11y | seo | both.
	 *
	 * @return array
	 */
	public static function definitions() {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$defs = array(
			'img_alt_missing'       => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '1.1.1',
				'title'    => __( 'Image without ALT attribute', 'lintora' ),
				'help'     => __( 'Screen readers cannot describe this image and search engines lose its context. In the Image widget, set "Alternative Text" in the Media Library or the widget settings. Decorative images should use an empty ALT (alt="").', 'lintora' ),
			),
			'img_alt_filename'      => array(
				'severity' => 'warning',
				'category' => 'both',
				'wcag'     => '1.1.1',
				'title'    => __( 'ALT text looks like a file name', 'lintora' ),
				'help'     => __( 'ALT text such as "IMG_1234.jpg" says nothing to visitors or search engines. Describe what the image shows or why it is there.', 'lintora' ),
			),
			'link_no_name'          => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '2.4.4, 4.1.2',
				'title'    => __( 'Link without an accessible name', 'lintora' ),
				'help'     => __( 'The link has no text, no ALT on its image and no aria-label, so screen readers announce only "link". Common with icon links, social icons and linked images. Add link text, an ALT to the linked image or an aria-label under Advanced → Attributes.', 'lintora' ),
			),
			'button_no_name'        => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '4.1.2',
				'title'    => __( 'Button without an accessible name', 'lintora' ),
				'help'     => __( 'Icon-only buttons (menu toggles, close buttons, slider arrows) need a label for screen readers. Add visible text or an aria-label.', 'lintora' ),
			),
			'link_vague'            => array(
				'severity' => 'warning',
				'category' => 'both',
				'wcag'     => '2.4.4',
				'title'    => __( 'Vague link text', 'lintora' ),
				'help'     => __( 'Link text like "Read more" or "Click here" does not say where the link goes. Screen reader users often browse a list of links, and search engines use link text to understand the target page. Use descriptive text, e.g. "Read more about our pricing".', 'lintora' ),
			),
			'link_fake'             => array(
				'severity' => 'warning',
				'category' => 'a11y',
				'wcag'     => '2.1.1',
				'title'    => __( 'Link with no real destination', 'lintora' ),
				'help'     => __( 'The link points to "#", "javascript:" or has no address. If it opens a popup or runs an action it should be a button; otherwise set the correct URL. Search engines cannot follow it either.', 'lintora' ),
			),
			'new_tab_no_warning'    => array(
				'severity' => 'notice',
				'category' => 'a11y',
				'wcag'     => '3.2.5',
				'title'    => __( 'Opens in a new tab without warning', 'lintora' ),
				'help'     => __( 'Opening a new tab unexpectedly disorients keyboard and screen reader users. Either open the link in the same tab or mention it, e.g. "(opens in a new tab)" in the text or aria-label.', 'lintora' ),
			),
			'heading_empty'         => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '1.3.1, 2.4.6',
				'title'    => __( 'Empty heading', 'lintora' ),
				'help'     => __( 'A heading tag with no text is announced as an empty heading and adds noise to the page outline. Delete it or add the text; use spacing settings instead of empty headings for layout.', 'lintora' ),
			),
			'heading_skip'          => array(
				'severity' => 'warning',
				'category' => 'both',
				'wcag'     => '1.3.1',
				'title'    => __( 'Skipped heading level', 'lintora' ),
				'help'     => __( 'Headings jump more than one level (for example H2 straight to H4). Headings should form an outline; pick the HTML tag by structure in the widget\'s "HTML Tag" setting and change the look with Typography instead.', 'lintora' ),
			),
			'h1_multiple'           => array(
				'severity' => 'warning',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'More than one H1 in the content', 'lintora' ),
				'help'     => __( 'Use a single H1 for the main topic of the page and H2–H6 for sections. Change the extra headings in their "HTML Tag" setting.', 'lintora' ),
			),
			'h1_missing'            => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '1.3.1, 2.4.6',
				'title'    => __( 'Page has no H1', 'lintora' ),
				'help'     => __( 'This page uses a template that does not show the page title, and the Elementor content has no H1. Set the main heading\'s "HTML Tag" to H1.', 'lintora' ),
			),
			'h1_not_in_content'     => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'No H1 in the Elementor content', 'lintora' ),
				'help'     => __( 'Your theme probably prints the page title as the H1, which is fine. Run the published page check to confirm the page has exactly one H1.', 'lintora' ),
			),
			'iframe_no_title'       => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '4.1.2',
				'title'    => __( 'Embedded frame without a title', 'lintora' ),
				'help'     => __( 'Video, map and other embeds need a title that says what they contain, e.g. "Map: our office in Dublin". Add a title attribute under Advanced → Attributes or in the embed code.', 'lintora' ),
			),
			'media_autoplay'        => array(
				'severity' => 'warning',
				'category' => 'a11y',
				'wcag'     => '1.4.2',
				'title'    => __( 'Media plays sound automatically', 'lintora' ),
				'help'     => __( 'Video or audio that starts with sound interferes with screen readers. In the Video widget turn on "Mute" with "Autoplay", or turn autoplay off.', 'lintora' ),
			),
			'carousel_autoplay'     => array(
				'severity' => 'notice',
				'category' => 'a11y',
				'wcag'     => '2.2.2',
				'title'    => __( 'Carousel moves automatically', 'lintora' ),
				'help'     => __( 'Content that moves for more than 5 seconds needs a way to pause it that also works with a keyboard. Turn off autoplay or check that "Pause on interaction" is on and the carousel can be paused.', 'lintora' ),
			),
			'positive_tabindex'     => array(
				'severity' => 'warning',
				'category' => 'a11y',
				'wcag'     => '2.4.3',
				'title'    => __( 'Positive tabindex', 'lintora' ),
				'help'     => __( 'A tabindex above 0 changes the keyboard order of the whole page and usually makes it confusing. Remove the tabindex attribute or use 0.', 'lintora' ),
			),
			'duplicate_id'          => array(
				'severity' => 'warning',
				'category' => 'a11y',
				'wcag'     => '1.3.1, 4.1.2',
				'title'    => __( 'Duplicate ID used by labels or ARIA', 'lintora' ),
				'help'     => __( 'Several elements share an ID that a label or ARIA attribute points to, so the wrong element may be announced. Make the CSS ID under Advanced unique.', 'lintora' ),
			),
			'form_no_label'         => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '1.3.1, 4.1.2',
				'title'    => __( 'Form field without a label', 'lintora' ),
				'help'     => __( 'Placeholder text is not a label: it disappears while typing and is not reliably announced. Give the field a label (it can be visually hidden) or an aria-label.', 'lintora' ),
			),
			'aria_hidden_focusable' => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '4.1.2',
				'title'    => __( 'Focusable element hidden from screen readers', 'lintora' ),
				'help'     => __( 'A link, button or field sits inside aria-hidden="true". Keyboard users can reach it but screen readers announce nothing. Remove aria-hidden or take the element out of the tab order.', 'lintora' ),
			),
			'table_no_headers'      => array(
				'severity' => 'warning',
				'category' => 'a11y',
				'wcag'     => '1.3.1',
				'title'    => __( 'Data table without header cells', 'lintora' ),
				'help'     => __( 'Tables with data need header cells (th) so screen readers can say which column or row a value belongs to. Tables used only for layout should be replaced with containers.', 'lintora' ),
			),
			'img_no_dimensions'     => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Image without width and height', 'lintora' ),
				'help'     => __( 'Without width and height the browser cannot reserve space, so the layout jumps while the page loads (Cumulative Layout Shift, part of Core Web Vitals). Use images from the Media Library or add the size attributes.', 'lintora' ),
			),
			'thin_content'          => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Little text on the page', 'lintora' ),
				'help'     => __( 'Pages with very little text rarely rank well. This is only a hint: contact pages and landing pages can be short on purpose.', 'lintora' ),
			),
			'no_internal_links'     => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'No internal links in the content', 'lintora' ),
				'help'     => __( 'Links to your other pages help visitors and search engines find related content. Menus in the header and footer are not counted here.', 'lintora' ),
			),
			'p_title_missing'       => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '2.4.2',
				'title'    => __( 'Published page has no title tag', 'lintora' ),
				'help'     => __( 'The page has no <title>. Check that your theme supports the title tag, or set an SEO title in your SEO plugin.', 'lintora' ),
			),
			'p_title_length'        => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Title is very short or very long', 'lintora' ),
				'help'     => __( 'Search results usually show about 50–60 characters of the title. Very short titles waste the space; long ones get cut off.', 'lintora' ),
			),
			'p_meta_desc_missing'   => array(
				'severity' => 'warning',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'No meta description', 'lintora' ),
				'help'     => __( 'Without a meta description search engines pick a random snippet. Write one in your SEO plugin (for example Serplio, Yoast SEO or Rank Math).', 'lintora' ),
			),
			'p_meta_desc_length'    => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Meta description is very short or very long', 'lintora' ),
				'help'     => __( 'Aim for roughly 70–160 characters so the snippet is useful and not cut off.', 'lintora' ),
			),
			'p_lang_missing'        => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '3.1.1',
				'title'    => __( 'Page language not set', 'lintora' ),
				'help'     => __( 'The html element has no lang attribute, so screen readers may read the page with the wrong pronunciation. Most themes add it automatically; check your theme or header template.', 'lintora' ),
			),
			'p_h1_missing'          => array(
				'severity' => 'error',
				'category' => 'both',
				'wcag'     => '1.3.1, 2.4.6',
				'title'    => __( 'Published page has no H1', 'lintora' ),
				'help'     => __( 'Neither the theme nor the Elementor content outputs an H1. Set the main heading of the page to H1.', 'lintora' ),
			),
			'p_h1_multiple'         => array(
				'severity' => 'warning',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Published page has more than one H1', 'lintora' ),
				'help'     => __( 'Often the theme prints the page title as H1 and the Elementor content adds another. Hide the theme title (Page Settings → Hide Title) or change one heading to H2.', 'lintora' ),
			),
			'p_noindex'             => array(
				'severity' => 'warning',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Page is set to noindex', 'lintora' ),
				'help'     => __( 'Search engines are asked not to index this page. Fine for thank-you or private pages; a mistake for pages that should rank. Check Settings → Reading and your SEO plugin.', 'lintora' ),
			),
			'p_canonical_other'     => array(
				'severity' => 'notice',
				'category' => 'seo',
				'wcag'     => '',
				'title'    => __( 'Canonical points to another URL', 'lintora' ),
				'help'     => __( 'The canonical tag tells search engines that another URL is the main version of this page. Make sure this is intended.', 'lintora' ),
			),
			'p_zoom_disabled'       => array(
				'severity' => 'error',
				'category' => 'a11y',
				'wcag'     => '1.4.4',
				'title'    => __( 'Zoom is disabled on mobile', 'lintora' ),
				'help'     => __( 'The viewport meta tag blocks pinch zoom (user-scalable=no or a low maximum-scale). Remove those values so people with low vision can zoom.', 'lintora' ),
			),
		);

		/**
		 * Filters the check definitions (titles, help, severity).
		 *
		 * Only existing codes are used; new codes need matching logic in checks.js.
		 *
		 * @param array $defs Definitions keyed by check code.
		 */
		$filtered = apply_filters( 'lintora_check_definitions', $defs );
		if ( is_array( $filtered ) ) {
			$defs = array_intersect_key( $filtered, $defs ) + $defs;
		}

		self::$definitions = $defs;
		return $defs;
	}

	/**
	 * Whether a code is a known check.
	 *
	 * @param string $code Check code.
	 * @return bool
	 */
	public static function exists( $code ) {
		$defs = self::definitions();
		return isset( $defs[ $code ] );
	}

	/**
	 * Severity of a check.
	 *
	 * @param string $code Check code.
	 * @return string
	 */
	public static function severity( $code ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $code ] ) ) {
			return 'notice';
		}
		return in_array( $defs[ $code ]['severity'], array( 'error', 'warning', 'notice' ), true ) ? $defs[ $code ]['severity'] : 'notice';
	}

	/**
	 * Data passed to the JavaScript check engine.
	 *
	 * @return array
	 */
	public static function script_data() {
		$settings = Lintora_Settings::get();
		$words    = array_merge( self::vague_link_words(), $settings['vague_words'] );

		return array(
			'defs'      => self::definitions(),
			'vague'     => array_values( array_unique( array_filter( array_map( 'strtolower', $words ) ) ) ),
			'newTab'    => self::new_tab_words(),
			'thinWords' => (int) $settings['thin_words'],
			'homeUrl'   => home_url( '/' ),
		);
	}

	/**
	 * Default vague link texts (English, Polish, German, Spanish, French, Italian, Dutch).
	 *
	 * @return array
	 */
	public static function vague_link_words() {
		$words = array(
			'click here',
			'click',
			'here',
			'read more',
			'more',
			'learn more',
			'more info',
			'more information',
			'details',
			'link',
			'this',
			'this link',
			'continue',
			'continue reading',
			'go',
			'see more',
			'view more',
			'find out more',
			'discover more',
			'kliknij',
			'kliknij tutaj',
			'tutaj',
			'tu',
			'więcej',
			'czytaj więcej',
			'czytaj dalej',
			'zobacz więcej',
			'dowiedz się więcej',
			'szczegóły',
			'link',
			'zobacz',
			'hier',
			'hier klicken',
			'mehr',
			'weiterlesen',
			'mehr erfahren',
			'mehr lesen',
			'aquí',
			'haga clic aquí',
			'leer más',
			'más',
			'ver más',
			'saber más',
			'ici',
			'cliquez ici',
			'en savoir plus',
			'lire la suite',
			'plus',
			'qui',
			'clicca qui',
			'leggi di più',
			'scopri di più',
			'altro',
			'klik hier',
			'lees meer',
			'meer',
			'meer info',
		);

		/**
		 * Filters the list of link texts reported as vague.
		 *
		 * @param array $words Lower-case link texts.
		 */
		return (array) apply_filters( 'lintora_vague_link_words', $words );
	}

	/**
	 * Words that show a link warns about opening a new tab or window.
	 *
	 * @return array
	 */
	public static function new_tab_words() {
		return array( 'new tab', 'new window', 'nowej karcie', 'nowym oknie', 'neuen tab', 'neuem tab', 'neuen fenster', 'nueva pestaña', 'nueva ventana', 'nouvel onglet', 'nouvelle fenêtre', 'nuova scheda', 'nuova finestra', 'nieuw tabblad', 'nieuw venster', 'external', 'zewnętrzn' );
	}
}
