<?php
/**
 * Admin screens.
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, pages, columns and widget.
 */
class CFCHK_Admin {

	/**
	 * Capability needed to see the freshness dashboard.
	 */
	const CAP = 'edit_others_posts';

	/**
	 * Page hook suffixes.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'post_columns' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_cfchk_mark_reviewed', array( __CLASS__, 'handle_mark_reviewed' ) );
		add_action( 'wp_ajax_cfchk_scan_batch', array( __CLASS__, 'ajax_scan_batch' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CFCHK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu pages.
	 */
	public static function menu() {
		self::$hooks['dashboard'] = add_menu_page(
			__( 'Content Freshness', 'fixlabs-content-freshness' ),
			__( 'Content Freshness', 'fixlabs-content-freshness' ),
			self::CAP,
			'cfchk',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-update',
			26
		);
		add_submenu_page( 'cfchk', __( 'Freshness Dashboard', 'fixlabs-content-freshness' ), __( 'Dashboard', 'fixlabs-content-freshness' ), self::CAP, 'cfchk', array( __CLASS__, 'render_dashboard' ) );
		self::$hooks['settings'] = add_submenu_page( 'cfchk', __( 'Content Freshness Settings', 'fixlabs-content-freshness' ), __( 'Settings', 'fixlabs-content-freshness' ), 'manage_options', 'cfchk-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=cfchk-settings' ) ), esc_html__( 'Settings', 'fixlabs-content-freshness' ) )
		);
		return $links;
	}

	/**
	 * CSS and JS on our pages and the Posts screens.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		$screen  = get_current_screen();
		$ours    = in_array( $hook, self::$hooks, true );
		$listing = $screen && 'edit' === $screen->base && in_array( $screen->post_type, CFCHK_Settings::post_types(), true );
		if ( ! $ours && ! $listing && 'index.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cfchk-admin', CFCHK_URL . 'assets/admin.css', array(), CFCHK_VERSION );

		if ( isset( self::$hooks['dashboard'] ) && self::$hooks['dashboard'] === $hook ) {
			wp_enqueue_script( 'cfchk-admin', CFCHK_URL . 'assets/admin.js', array(), CFCHK_VERSION, true );
			wp_localize_script(
				'cfchk-admin',
				'cfchkScan',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'cfchk_scan' ),
					/* translators: %s: number of posts. */
					'left'    => __( 'Scanning… %s posts left', 'fixlabs-content-freshness' ),
					'done'    => __( 'Scan complete. Reloading…', 'fixlabs-content-freshness' ),
					'failed'  => __( 'The scan stopped. Reload the page to continue.', 'fixlabs-content-freshness' ),
				)
			);
		}
	}

	/**
	 * Freshness badge HTML.
	 *
	 * @param string $fresh_gmt Stored freshness date.
	 * @param int    $post_id   Post ID.
	 * @return string
	 */
	public static function badge( $fresh_gmt, $post_id = 0 ) {
		$status = CFCHK_Scanner::status_for( $fresh_gmt, $post_id );
		return sprintf(
			'<span class="cfchk-badge cfchk-badge--%1$s">%2$s</span>',
			esc_attr( $status ),
			esc_html( CFCHK_Scanner::status_label( $status ) )
		);
	}

	/**
	 * Exact age such as "11 months ago", counted in calendar months.
	 *
	 * @param string $fresh_gmt Date in GMT (Y-m-d H:i:s).
	 * @return string
	 */
	public static function age_text( $fresh_gmt ) {
		$utc  = new DateTimeZone( 'UTC' );
		$then = date_create( $fresh_gmt, $utc );
		if ( ! $then ) {
			return '';
		}
		$diff   = $then->diff( new DateTime( 'now', $utc ) );
		$months = $diff->y * 12 + $diff->m;
		if ( $months < 1 ) {
			if ( $diff->days < 1 ) {
				return __( 'Today', 'fixlabs-content-freshness' );
			}
			/* translators: %s: number of days. */
			return sprintf( _n( '%s day ago', '%s days ago', $diff->days, 'fixlabs-content-freshness' ), number_format_i18n( $diff->days ) );
		}
		/* translators: %s: number of months. */
		return sprintf( _n( '%s month ago', '%s months ago', $months, 'fixlabs-content-freshness' ), number_format_i18n( $months ) );
	}

	/**
	 * Secure link that marks a post as reviewed.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function review_url( $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'cfchk_mark_reviewed',
					'post'   => absint( $post_id ),
				),
				admin_url( 'admin-post.php' )
			),
			'cfchk_review_' . absint( $post_id )
		);
	}

	/**
	 * Mark a post as reviewed.
	 */
	public static function handle_mark_reviewed() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'cfchk_review_' . $post_id );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to review this post.', 'fixlabs-content-freshness' ), 403 );
		}

		CFCHK_Scanner::mark_reviewed( $post_id );

		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=cfchk' );
		}
		wp_safe_redirect( add_query_arg( 'cfchk_reviewed', 1, remove_query_arg( 'cfchk_reviewed', $back ) ) );
		exit;
	}

	/**
	 * Scan a batch of posts (AJAX).
	 */
	public static function ajax_scan_batch() {
		check_ajax_referer( 'cfchk_scan', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'left' => CFCHK_Scanner::scan_batch( 50 ) ) );
	}

	/**
	 * Admin notices.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a nonce-checked redirect.
		if ( isset( $_GET['cfchk_reviewed'] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'Post marked as reviewed. Its freshness clock has been reset.', 'fixlabs-content-freshness' )
			);
		}
	}

	/**
	 * Main dashboard page.
	 */
	public static function render_dashboard() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		require_once CFCHK_DIR . 'includes/class-cfchk-list-table.php';

		$unscanned = CFCHK_Scanner::count_unscanned();
		$settings  = CFCHK_Settings::get();
		$table     = new CFCHK_List_Table();

		// Bulk actions run first, so the counts below already include their changes.
		$bulk = $table->current_action();
		if ( $bulk ) {
			check_admin_referer( 'bulk-cfchk_posts' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified just above.
			$ids = isset( $_GET['post'] ) ? array_map( 'absint', (array) wp_unslash( $_GET['post'] ) ) : array();

			/**
			 * Fires when a bulk action is submitted on the freshness dashboard.
			 * Print any message from the cfchk_dashboard_before_table action.
			 *
			 * @param string $bulk Action key.
			 * @param int[]  $ids  Selected post IDs.
			 */
			do_action( 'cfchk_bulk_action', $bulk, $ids );
		}
		$table->prepare_items();

		$cards = array(
			'stale'  => __( 'Stale posts', 'fixlabs-content-freshness' ),
			'ageing' => __( 'Ageing posts', 'fixlabs-content-freshness' ),
			'years'  => __( 'Outdated years', 'fixlabs-content-freshness' ),
			'fresh'  => __( 'Fresh posts', 'fixlabs-content-freshness' ),
		);
		?>
		<div class="wrap cfchk-wrap">
			<h1><?php esc_html_e( 'Content Freshness', 'fixlabs-content-freshness' ); ?></h1>
			<p class="description">
				<?php
				printf(
					/* translators: 1: months, 2: months. */
					esc_html__( 'Posts not updated or reviewed for %1$d+ months are stale; %2$d+ months are ageing.', 'fixlabs-content-freshness' ),
					(int) $settings['stale_months'],
					(int) $settings['ageing_months']
				);
				?>
			</p>

			<?php if ( $unscanned > 0 ) : ?>
				<div class="notice notice-info inline cfchk-scan" id="cfchk-scan" data-left="<?php echo esc_attr( $unscanned ); ?>">
					<p>
						<span class="cfchk-scan__text">
							<?php
							printf(
								/* translators: %s: number of posts. */
								esc_html( _n( '%s post needs a freshness scan.', '%s posts need a freshness scan.', $unscanned, 'fixlabs-content-freshness' ) ),
								esc_html( number_format_i18n( $unscanned ) )
							);
							?>
						</span>
						<button type="button" class="button button-primary cfchk-scan__start"><?php esc_html_e( 'Scan now', 'fixlabs-content-freshness' ); ?></button>
					</p>
				</div>
			<?php endif; ?>

			<div class="cfchk-cards">
				<?php foreach ( $cards as $key => $label ) : ?>
					<a class="cfchk-card cfchk-card--<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( add_query_arg( 'cfchk_status', $key, admin_url( 'admin.php?page=cfchk' ) ) ); ?>">
						<span class="cfchk-card__num"><?php echo esc_html( number_format_i18n( CFCHK_Scanner::count( $key ) ) ); ?></span>
						<span class="cfchk-card__label"><?php echo esc_html( $label ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>

			<?php
			/**
			 * Fires above the freshness list (add-ons add filters or notices here).
			 */
			do_action( 'cfchk_dashboard_before_table' );

			$table->views();
			?>
			<form method="get">
				<input type="hidden" name="page" value="cfchk" />
				<input type="hidden" name="cfchk_status" value="<?php echo esc_attr( $table->current_status() ); ?>" />
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Register settings.
	 */
	public static function register_settings() {
		register_setting(
			'cfchk_settings_group',
			CFCHK_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'CFCHK_Settings', 'sanitize' ),
				'default'           => CFCHK_Settings::defaults(),
			)
		);
	}

	/**
	 * Settings page.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = CFCHK_Settings::get();
		$name     = CFCHK_Settings::OPTION;
		?>
		<div class="wrap cfchk-wrap">
			<h1><?php esc_html_e( 'Content Freshness Settings', 'fixlabs-content-freshness' ); ?></h1>
			<div class="cfchk-settings">
				<form method="post" action="options.php" class="cfchk-settings__main">
					<?php settings_fields( 'cfchk_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="cfchk-ageing"><?php esc_html_e( 'Ageing after', 'fixlabs-content-freshness' ); ?></label></th>
							<td>
								<input type="number" min="1" max="60" id="cfchk-ageing" name="<?php echo esc_attr( $name ); ?>[ageing_months]" value="<?php echo esc_attr( $settings['ageing_months'] ); ?>" class="small-text" />
								<?php esc_html_e( 'months', 'fixlabs-content-freshness' ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="cfchk-stale"><?php esc_html_e( 'Stale after', 'fixlabs-content-freshness' ); ?></label></th>
							<td>
								<input type="number" min="2" max="120" id="cfchk-stale" name="<?php echo esc_attr( $name ); ?>[stale_months]" value="<?php echo esc_attr( $settings['stale_months'] ); ?>" class="small-text" />
								<?php esc_html_e( 'months', 'fixlabs-content-freshness' ); ?>
								<p class="description"><?php esc_html_e( 'Counted from the last update or the last time you marked the post as reviewed.', 'fixlabs-content-freshness' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Check these content types', 'fixlabs-content-freshness' ); ?></th>
							<td>
								<fieldset>
									<?php foreach ( CFCHK_Settings::available_post_types() as $type ) : ?>
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $settings['post_types'], true ) ); ?> />
											<?php echo esc_html( $type->labels->name ); ?>
										</label><br />
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Outdated years', 'fixlabs-content-freshness' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[check_content]" value="1" <?php checked( ! empty( $settings['check_content'] ) ); ?> />
									<?php esc_html_e( 'Also look inside post content (phrases like "as of 2024", "updated 2024", "2024 net worth")', 'fixlabs-content-freshness' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Past years in titles are always flagged. Historical years (more than 15 years ago) are ignored.', 'fixlabs-content-freshness' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>

				<?php if ( has_action( 'cfchk_settings_sidebar' ) ) : ?>
					<aside class="cfchk-pro"><?php do_action( 'cfchk_settings_sidebar' ); ?></aside>
				<?php else : ?>
				<aside class="cfchk-pro">
					<h2><?php esc_html_e( 'Content Freshness Pro', 'fixlabs-content-freshness' ); ?></h2>
					<p><?php esc_html_e( 'Coming soon. Save more time with:', 'fixlabs-content-freshness' ); ?></p>
					<ul>
						<li><?php esc_html_e( 'Different rules per category or post type', 'fixlabs-content-freshness' ); ?></li>
						<li><?php esc_html_e( 'Email reminders for posts that need updating', 'fixlabs-content-freshness' ); ?></li>
						<li><?php esc_html_e( 'Priority score so your most valuable posts come first', 'fixlabs-content-freshness' ); ?></li>
						<li><?php esc_html_e( 'Stale-fact finder for prices, "latest" and "currently"', 'fixlabs-content-freshness' ); ?></li>
						<li><?php esc_html_e( 'Bulk actions and author reports', 'fixlabs-content-freshness' ); ?></li>
					</ul>
				</aside>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Freshness column and row action on Posts screens.
	 */
	public static function post_columns() {
		foreach ( CFCHK_Settings::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Add the column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['cfchk_freshness'] = __( 'Freshness', 'fixlabs-content-freshness' );
		return $columns;
	}

	/**
	 * Render the column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'cfchk_freshness' !== $column ) {
			return;
		}
		$fresh = get_post_meta( $post_id, CFCHK_Scanner::META_FRESH, true );
		echo $fresh ? self::badge( $fresh, $post_id ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes its parts.
		$years = get_post_meta( $post_id, CFCHK_Scanner::META_YEARS, true );
		if ( $years ) {
			/* translators: %s: list of years. */
			echo '<br><span class="cfchk-year-note">' . esc_html( sprintf( __( 'Mentions %s', 'fixlabs-content-freshness' ), str_replace( ',', ', ', $years ) ) ) . '</span>';
		}
	}

	/**
	 * "Mark reviewed" row action.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( 'publish' === $post->post_status && in_array( $post->post_type, CFCHK_Settings::post_types(), true ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['cfchk_review'] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::review_url( $post->ID ) ), esc_html__( 'Mark reviewed', 'fixlabs-content-freshness' ) );
		}
		return $actions;
	}

	/**
	 * WordPress dashboard widget.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( self::CAP ) ) {
			wp_add_dashboard_widget( 'cfchk_widget', __( 'Content Freshness', 'fixlabs-content-freshness' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/**
	 * Widget output.
	 */
	public static function render_widget() {
		$stale  = CFCHK_Scanner::count( 'stale' );
		$ageing = CFCHK_Scanner::count( 'ageing' );
		$years  = CFCHK_Scanner::count( 'years' );
		$url    = admin_url( 'admin.php?page=cfchk' );
		?>
		<ul class="cfchk-widget">
			<li><span class="cfchk-badge cfchk-badge--stale"><?php echo esc_html( number_format_i18n( $stale ) ); ?></span> <?php esc_html_e( 'stale posts need updating', 'fixlabs-content-freshness' ); ?></li>
			<li><span class="cfchk-badge cfchk-badge--ageing"><?php echo esc_html( number_format_i18n( $ageing ) ); ?></span> <?php esc_html_e( 'posts are ageing', 'fixlabs-content-freshness' ); ?></li>
			<li><span class="cfchk-badge cfchk-badge--years"><?php echo esc_html( number_format_i18n( $years ) ); ?></span> <?php esc_html_e( 'posts mention an outdated year', 'fixlabs-content-freshness' ); ?></li>
		</ul>
		<p><a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open freshness dashboard', 'fixlabs-content-freshness' ); ?></a></p>
		<?php
	}
}
