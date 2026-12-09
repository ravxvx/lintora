<?php
/**
 * Admin screens: site report, settings, list column and CSV export.
 *
 * @package Lintora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Lintora_Admin {

	const SLUG = 'lintora';

	/**
	 * Hook suffix of the report page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Registers hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 9999 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_lintora_csv', array( $this, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LINTORA_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_init', array( $this, 'list_columns' ) );
	}

	/**
	 * Parent menu: Elementor's menu when present, otherwise Tools.
	 *
	 * @return string
	 */
	private static function parent_slug() {
		global $admin_page_hooks;
		if ( is_array( $admin_page_hooks ) && isset( $admin_page_hooks['elementor'] ) ) {
			return 'elementor';
		}
		return 'tools.php';
	}

	/**
	 * URL of the report page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		$url = '';
		if ( function_exists( 'menu_page_url' ) ) {
			$url = menu_page_url( self::SLUG, false );
		}
		if ( ! $url ) {
			$base = Lintora_Plugin::elementor_ready() ? 'admin.php' : 'tools.php';
			$url  = admin_url( $base . '?page=' . self::SLUG );
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Adds the menu item.
	 */
	public function menu() {
		$this->hook = (string) add_submenu_page(
			self::parent_slug(),
			__( 'Lintora – SEO & Accessibility Audit', 'lintora' ),
			__( 'SEO & A11y Audit', 'lintora' ),
			'edit_posts',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Audit', 'lintora' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the settings.
	 */
	public function register_settings() {
		register_setting(
			'lintora_settings_group',
			Lintora_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Lintora_Settings', 'sanitize' ),
				'default'           => Lintora_Settings::defaults(),
			)
		);
	}

	/**
	 * Enqueues assets on the report page.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function enqueue( $hook ) {
		if ( in_array( $hook, array( 'edit.php' ), true ) ) {
			wp_enqueue_style( 'lintora-admin', LINTORA_URL . 'assets/css/admin.css', array(), LINTORA_VERSION );
			return;
		}
		if ( ! $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'lintora-admin', LINTORA_URL . 'assets/css/admin.css', array(), LINTORA_VERSION );
		// Only the report tab needs the scripts.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'report';
		if ( 'checks' === $tab || ( 'settings' === $tab && current_user_can( 'manage_options' ) ) ) {
			return;
		}

		Lintora_Editor::register_engine();
		wp_enqueue_style( 'lintora-admin', LINTORA_URL . 'assets/css/admin.css', array(), LINTORA_VERSION );
		wp_enqueue_script( 'lintora-report', LINTORA_URL . 'assets/js/report.js', array( 'lintora-checks', 'wp-i18n' ), LINTORA_VERSION, true );
		wp_set_script_translations( 'lintora-report', 'lintora' );

		$settings = Lintora_Settings::get();
		wp_localize_script(
			'lintora-report',
			'lintoraReport',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Lintora_Ajax::NONCE ),
				'pageCheck' => (int) $settings['page_check'],
				'canReset'  => current_user_can( 'manage_options' ) ? 1 : 0,
				'csvUrl'    => wp_nonce_url( admin_url( 'admin-post.php?action=lintora_csv' ), 'lintora_csv' ),
			)
		);
	}

	/**
	 * Renders the report page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// Tab switch only, no data change.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'report';
		if ( 'settings' === $tab && ! current_user_can( 'manage_options' ) ) {
			$tab = 'report';
		}
		?>
		<div class="wrap lintora-wrap">
			<h1 class="lintora-title"><span class="lintora-logo" aria-hidden="true"></span><?php esc_html_e( 'Lintora – SEO & Accessibility Audit', 'lintora' ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Lintora sections', 'lintora' ); ?>">
				<a href="<?php echo esc_url( self::page_url() ); ?>" class="nav-tab <?php echo 'report' === $tab ? 'nav-tab-active' : ''; ?>" <?php echo 'report' === $tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Site report', 'lintora' ); ?></a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( self::page_url( array( 'tab' => 'settings' ) ) ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>" <?php echo 'settings' === $tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Settings', 'lintora' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( self::page_url( array( 'tab' => 'checks' ) ) ); ?>" class="nav-tab <?php echo 'checks' === $tab ? 'nav-tab-active' : ''; ?>" <?php echo 'checks' === $tab ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'What is checked', 'lintora' ); ?></a>
			</nav>

			<?php
			if ( ! Lintora_Plugin::elementor_ready() ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Lintora needs Elementor. Activate Elementor to audit your pages.', 'lintora' ) . '</p></div>';
			}

			if ( 'settings' === $tab ) {
				$this->render_settings();
			} elseif ( 'checks' === $tab ) {
				$this->render_checks();
			} else {
				$this->render_report();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Report tab (filled by report.js).
	 */
	private function render_report() {
		?>
		<p class="lintora-intro"><?php esc_html_e( 'Checks every page, post and template built with Elementor for common SEO and accessibility problems. Click an issue to open the page in Elementor with the widget selected.', 'lintora' ); ?></p>

		<div class="lintora-toolbar">
			<button type="button" class="button button-primary" id="lintora-scan-all"><?php esc_html_e( 'Audit all pages', 'lintora' ); ?></button>
			<button type="button" class="button" id="lintora-scan-stop" hidden><?php esc_html_e( 'Stop', 'lintora' ); ?></button>
			<a class="button" id="lintora-csv" href="#"><?php esc_html_e( 'Export CSV', 'lintora' ); ?></a>
			<span class="lintora-progress" id="lintora-progress" role="status" aria-live="polite"></span>
		</div>

		<div class="lintora-summary" id="lintora-summary" aria-live="polite"></div>

		<div class="lintora-top" id="lintora-top"></div>

		<div class="lintora-filters">
			<label for="lintora-filter-text" class="screen-reader-text"><?php esc_html_e( 'Search pages', 'lintora' ); ?></label>
			<input type="search" id="lintora-filter-text" placeholder="<?php esc_attr_e( 'Search pages…', 'lintora' ); ?>">
			<label for="lintora-filter-code" class="screen-reader-text"><?php esc_html_e( 'Filter by issue', 'lintora' ); ?></label>
			<select id="lintora-filter-code"><option value=""><?php esc_html_e( 'All issues', 'lintora' ); ?></option></select>
			<label for="lintora-filter-cat" class="screen-reader-text"><?php esc_html_e( 'Filter by category', 'lintora' ); ?></label>
			<select id="lintora-filter-cat">
				<option value=""><?php esc_html_e( 'SEO and accessibility', 'lintora' ); ?></option>
				<option value="a11y"><?php esc_html_e( 'Accessibility', 'lintora' ); ?></option>
				<option value="seo"><?php esc_html_e( 'SEO', 'lintora' ); ?></option>
			</select>
		</div>

		<table class="widefat striped lintora-table" id="lintora-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Page', 'lintora' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'lintora' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Errors', 'lintora' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Warnings', 'lintora' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Notices', 'lintora' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last audit', 'lintora' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lintora' ); ?></span></th>
				</tr>
			</thead>
			<tbody><tr><td colspan="7"><?php esc_html_e( 'Loading…', 'lintora' ); ?></td></tr></tbody>
		</table>

		<p class="description lintora-disclaimer"><?php esc_html_e( 'Automated checks find many common problems but not all of them. Colour contrast, keyboard use, focus order and the meaning of your content still need a manual check. Lintora does not calculate a compliance score.', 'lintora' ); ?></p>
		<?php
	}

	/**
	 * Settings tab.
	 */
	private function render_settings() {
		$s = Lintora_Settings::get();
		?>
		<form method="post" action="options.php" class="lintora-settings">
			<?php settings_fields( 'lintora_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Elementor editor', 'lintora' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( Lintora_Settings::OPTION ); ?>[editor_button]" value="1" <?php checked( $s['editor_button'] ); ?>> <?php esc_html_e( 'Show the Lintora audit button in the Elementor editor', 'lintora' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Published page check', 'lintora' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( Lintora_Settings::OPTION ); ?>[page_check]" value="1" <?php checked( $s['page_check'] ); ?>> <?php esc_html_e( 'Also load published pages as a visitor to check the title, meta description, language, H1 count, noindex and zoom', 'lintora' ); ?></label>
						<p class="description"><?php esc_html_e( 'Uses a request from your server to your own site (loopback). Nothing is sent to other servers.', 'lintora' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Pages list', 'lintora' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( Lintora_Settings::OPTION ); ?>[list_column]" value="1" <?php checked( $s['list_column'] ); ?>> <?php esc_html_e( 'Show an "Audit" column in the Pages and Posts lists', 'lintora' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="lintora-thin"><?php esc_html_e( 'Little text threshold', 'lintora' ); ?></label></th>
					<td>
						<input type="number" min="0" max="5000" step="10" id="lintora-thin" name="<?php echo esc_attr( Lintora_Settings::OPTION ); ?>[thin_words]" value="<?php echo esc_attr( (string) $s['thin_words'] ); ?>" class="small-text"> <?php esc_html_e( 'words', 'lintora' ); ?>
						<p class="description"><?php esc_html_e( 'Pages with fewer words in the Elementor content get a notice. 0 turns this hint off.', 'lintora' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lintora-vague"><?php esc_html_e( 'Extra vague link texts', 'lintora' ); ?></label></th>
					<td>
						<textarea id="lintora-vague" name="<?php echo esc_attr( Lintora_Settings::OPTION ); ?>[vague_words]" rows="4" cols="40" aria-describedby="lintora-vague-desc"><?php echo esc_textarea( implode( "\n", $s['vague_words'] ) ); ?></textarea>
						<p class="description" id="lintora-vague-desc"><?php esc_html_e( 'One per line. Added to the built-in list ("read more", "click here", "więcej", "mehr"…).', 'lintora' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<h2><?php esc_html_e( 'Saved results', 'lintora' ); ?></h2>
			<p><button type="button" class="button" id="lintora-reset" data-nonce="<?php echo esc_attr( wp_create_nonce( Lintora_Ajax::NONCE ) ); ?>" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"><?php esc_html_e( 'Delete all saved audit results', 'lintora' ); ?></button> <span id="lintora-reset-status" role="status"></span></p>
			<?php
			wp_print_inline_script_tag(
				'document.getElementById("lintora-reset").addEventListener("click",function(){var b=this,s=document.getElementById("lintora-reset-status"),f=new FormData();f.append("action","lintora_reset");f.append("nonce",b.dataset.nonce);b.disabled=true;fetch(b.dataset.url,{method:"POST",credentials:"same-origin",body:f}).then(function(r){return r.json();}).then(function(j){s.textContent=j&&j.success?' . wp_json_encode( __( 'Deleted.', 'lintora' ) ) . ':' . wp_json_encode( __( 'Could not delete.', 'lintora' ) ) . ';b.disabled=false;});});'
			);
			?>
		<?php endif; ?>
		<?php
	}

	/**
	 * "What is checked" tab.
	 */
	private function render_checks() {
		$labels = array(
			'error'   => __( 'Error', 'lintora' ),
			'warning' => __( 'Warning', 'lintora' ),
			'notice'  => __( 'Notice', 'lintora' ),
			'a11y'    => __( 'Accessibility', 'lintora' ),
			'seo'     => __( 'SEO', 'lintora' ),
			'both'    => __( 'SEO + accessibility', 'lintora' ),
		);
		?>
		<p><?php esc_html_e( 'Checks whose code starts with "p_" run only on published pages loaded as a visitor; the others run on the Elementor content, both in the editor and in the site report.', 'lintora' ); ?></p>
		<table class="widefat striped lintora-checks-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Check', 'lintora' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Severity', 'lintora' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Category', 'lintora' ); ?></th>
				<th scope="col"><?php esc_html_e( 'WCAG', 'lintora' ); ?></th>
				<th scope="col"><?php esc_html_e( 'How to fix', 'lintora' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( Lintora_Checks::definitions() as $code => $def ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $def['title'] ); ?></strong><br><code><?php echo esc_html( $code ); ?></code></td>
					<td><span class="lintora-sev lintora-sev-<?php echo esc_attr( $def['severity'] ); ?>"><?php echo esc_html( $labels[ $def['severity'] ] ); ?></span></td>
					<td><?php echo esc_html( $labels[ $def['category'] ] ); ?></td>
					<td><?php echo esc_html( $def['wcag'] ? $def['wcag'] : '—' ); ?></td>
					<td><?php echo esc_html( $def['help'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Adds the Audit column to Pages and Posts.
	 */
	public function list_columns() {
		$settings = Lintora_Settings::get();
		if ( empty( $settings['list_column'] ) ) {
			return;
		}
		foreach ( array( 'page', 'post' ) as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'column_content' ), 10, 2 );
		}
	}

	/**
	 * Adds the column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$columns['lintora'] = esc_html__( 'Audit', 'lintora' );
		return $columns;
	}

	/**
	 * Prints the column value.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'lintora' !== $column || ! Lintora_Plugin::is_built_with_elementor( $post_id ) ) {
			return;
		}
		$result = Lintora_Store::get( $post_id );
		if ( ! $result ) {
			echo '<span class="lintora-col-none">' . esc_html__( 'Not audited', 'lintora' ) . '</span>';
			return;
		}
		$c = $result['counts'];
		if ( 0 === $c['error'] + $c['warning'] + $c['notice'] ) {
			echo '<span class="lintora-col-ok">' . esc_html__( 'No issues found', 'lintora' ) . '</span>';
			return;
		}
		$parts = array();
		if ( $c['error'] ) {
			/* translators: %d: number of errors. */
			$parts[] = '<span class="lintora-col-error">' . esc_html( sprintf( _n( '%d error', '%d errors', $c['error'], 'lintora' ), $c['error'] ) ) . '</span>';
		}
		if ( $c['warning'] ) {
			/* translators: %d: number of warnings. */
			$parts[] = '<span class="lintora-col-warning">' . esc_html( sprintf( _n( '%d warning', '%d warnings', $c['warning'], 'lintora' ), $c['warning'] ) ) . '</span>';
		}
		if ( $c['notice'] ) {
			/* translators: %d: number of notices. */
			$parts[] = '<span class="lintora-col-notice">' . esc_html( sprintf( _n( '%d notice', '%d notices', $c['notice'], 'lintora' ), $c['notice'] ) ) . '</span>';
		}
		echo wp_kses(
			implode( '<br>', $parts ),
			array(
				'span' => array( 'class' => array() ),
				'br'   => array(),
			)
		);
	}

	/**
	 * Streams a CSV of all saved issues.
	 */
	public function export_csv() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lintora' ), 403 );
		}
		check_admin_referer( 'lintora_csv' );

		$defs = Lintora_Checks::definitions();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=lintora-audit-' . gmdate( 'Y-m-d' ) . '.csv' );

		$rows   = array();
		$rows[] = array( 'Page', 'URL', 'Status', 'Where', 'Severity', 'Category', 'Issue', 'WCAG', 'Element ID', 'Widget', 'Snippet', 'Detail', 'Audited (UTC)' );
		foreach ( Lintora_Plugin::elementor_post_ids() as $id ) {
			$result = Lintora_Store::get( $id );
			if ( ! $result ) {
				continue;
			}
			$sets = array( 'content' => $result['issues'] );
			if ( ! empty( $result['page']['issues'] ) ) {
				$sets['published page'] = $result['page']['issues'];
			}
			foreach ( $sets as $where => $issues ) {
				foreach ( $issues as $issue ) {
					$def    = isset( $defs[ $issue['code'] ] ) ? $defs[ $issue['code'] ] : null;
					$rows[] = array(
						get_the_title( $id ),
						get_permalink( $id ),
						get_post_status( $id ),
						$where,
						$def ? $def['severity'] : '',
						$def ? $def['category'] : '',
						$def ? $def['title'] : $issue['code'],
						$def ? $def['wcag'] : '',
						$issue['element'],
						$issue['widget'],
						$issue['snippet'],
						$issue['detail'],
						gmdate( 'Y-m-d H:i', (int) $result['time'] ),
					);
				}
			}
		}

		$out = fopen( 'php://output', 'w' );
		foreach ( $rows as $row ) {
			// Neutralise spreadsheet formulas.
			$row = array_map(
				static function ( $value ) {
					$value = (string) $value;
					return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
				},
				$row
			);
			fputcsv( $out, $row, ',', '"', '\\' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
		fclose( $out );
		exit;
	}
}
