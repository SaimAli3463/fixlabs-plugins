<?php
/**
 * Admin screens.
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin pages and actions.
 */
class KCCHK_Admin {

	const CAP      = 'edit_others_posts';
	const PER_PAGE = 20;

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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_kcchk_sign', array( __CLASS__, 'ajax_sign' ) );
		add_action( 'wp_ajax_kcchk_analyze', array( __CLASS__, 'ajax_analyze' ) );
		add_action( 'admin_post_kcchk_ignore', array( __CLASS__, 'handle_ignore' ) );
		add_action( 'admin_post_kcchk_detach', array( __CLASS__, 'handle_detach' ) );
		add_action( 'admin_post_kcchk_clear_ignored', array( __CLASS__, 'handle_clear_ignored' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KCCHK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		self::$hooks['dashboard'] = add_menu_page(
			__( 'Keyword Overlap', 'fixlabs-keyword-cannibalization' ),
			__( 'Keyword Overlap', 'fixlabs-keyword-cannibalization' ),
			self::CAP,
			'kcchk',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-randomize',
			27
		);
		add_submenu_page( 'kcchk', __( 'Keyword Overlap', 'fixlabs-keyword-cannibalization' ), __( 'Overlap groups', 'fixlabs-keyword-cannibalization' ), self::CAP, 'kcchk', array( __CLASS__, 'render_dashboard' ) );
		self::$hooks['settings'] = add_submenu_page( 'kcchk', __( 'Keyword Overlap Settings', 'fixlabs-keyword-cannibalization' ), __( 'Settings', 'fixlabs-keyword-cannibalization' ), 'manage_options', 'kcchk-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Settings link on Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=kcchk-settings' ) ), esc_html__( 'Settings', 'fixlabs-keyword-cannibalization' ) ) );
		return $links;
	}

	/**
	 * Assets on our pages only.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'kcchk-admin', KCCHK_URL . 'assets/admin.css', array(), KCCHK_VERSION );
		if ( self::$hooks['dashboard'] === $hook ) {
			wp_enqueue_script( 'kcchk-admin', KCCHK_URL . 'assets/admin.js', array(), KCCHK_VERSION, true );
			wp_localize_script(
				'kcchk-admin',
				'kcchkScan',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'kcchk_scan' ),
					/* translators: %s: number of posts. */
					'reading'   => __( 'Reading posts… %s left', 'fixlabs-keyword-cannibalization' ),
					'comparing' => __( 'Comparing posts…', 'fixlabs-keyword-cannibalization' ),
					'done'      => __( 'Done. Reloading…', 'fixlabs-keyword-cannibalization' ),
					'failed'    => __( 'The analysis stopped. Reload the page to try again.', 'fixlabs-keyword-cannibalization' ),
				)
			);
		}
	}

	/**
	 * AJAX: build signatures.
	 */
	public static function ajax_sign() {
		check_ajax_referer( 'kcchk_scan', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'left' => KCCHK_Scanner::sign_batch( 100 ) ) );
	}

	/**
	 * AJAX: compare posts.
	 */
	public static function ajax_analyze() {
		check_ajax_referer( 'kcchk_scan', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		$results = KCCHK_Scanner::analyze();
		wp_send_json_success( array( 'groups' => count( $results['groups'] ) ) );
	}

	/**
	 * Mark a group as not competing.
	 */
	public static function handle_ignore() {
		check_admin_referer( 'kcchk_ignore' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'fixlabs-keyword-cannibalization' ), 403 );
		}
		$posts = isset( $_POST['posts'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['posts'] ) ) : array();
		if ( count( $posts ) > 1 ) {
			KCCHK_Scanner::ignore_posts( $posts );
			KCCHK_Scanner::analyze();
		}
		self::back( 'kcchk_ignored' );
	}

	/**
	 * Take one post out of its group.
	 */
	public static function handle_detach() {
		check_admin_referer( 'kcchk_detach' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'fixlabs-keyword-cannibalization' ), 403 );
		}
		$post   = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		$others = isset( $_POST['posts'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['posts'] ) ) : array();
		if ( $post && $others ) {
			KCCHK_Scanner::ignore_post_from( $post, $others );
			KCCHK_Scanner::analyze();
		}
		self::back( 'kcchk_detached' );
	}

	/**
	 * Clear all ignored groups.
	 */
	public static function handle_clear_ignored() {
		check_admin_referer( 'kcchk_clear_ignored' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'fixlabs-keyword-cannibalization' ), 403 );
		}
		KCCHK_Scanner::clear_ignored();
		self::back( 'kcchk_cleared' );
	}

	/**
	 * Redirect back with a flag.
	 *
	 * @param string $flag Query flag.
	 */
	private static function back( $flag ) {
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=kcchk' );
		}
		wp_safe_redirect( add_query_arg( $flag, 1, remove_query_arg( array( 'kcchk_ignored', 'kcchk_cleared', 'kcchk_detached' ), $back ) ) );
		exit;
	}

	/**
	 * Notices after actions.
	 */
	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flags after nonce-checked redirects.
		$messages = array(
			'kcchk_ignored'  => __( 'Group marked as not competing. It will stay hidden in future scans.', 'fixlabs-keyword-cannibalization' ),
			'kcchk_cleared'  => __( 'All ignored groups were cleared. They will show again after the next analysis.', 'fixlabs-keyword-cannibalization' ),
			'kcchk_detached' => __( 'Post taken out of the group. The other posts stay grouped.', 'fixlabs-keyword-cannibalization' ),
		);
		foreach ( $messages as $flag => $message ) {
			if ( isset( $_GET[ $flag ] ) ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $message ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Level of a score.
	 *
	 * @param int $score Score.
	 * @return string high|possible
	 */
	public static function level( $score ) {
		return $score >= 80 ? 'high' : 'possible';
	}

	/**
	 * Main page.
	 */
	public static function render_dashboard() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$results  = KCCHK_Scanner::results();
		$stale    = KCCHK_Scanner::is_stale();
		$unsigned = KCCHK_Scanner::count_unsigned();
		$groups   = $results ? self::live_groups( $results['groups'] ) : array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( ! in_array( $view, array( 'all', 'high', 'possible' ), true ) ) {
			$view = 'all';
		}

		$high     = array_filter(
			$groups,
			function ( $g ) {
				return 'high' === self::level( $g['score'] );
			}
		);
		$possible = array_filter(
			$groups,
			function ( $g ) {
				return 'possible' === self::level( $g['score'] );
			}
		);
		$involved = 0;
		foreach ( $groups as $g ) {
			$involved += count( $g['posts'] );
		}
		$shown = 'high' === $view ? $high : ( 'possible' === $view ? $possible : $groups );
		$shown = array_values( $shown );
		$pages = max( 1, (int) ceil( count( $shown ) / self::PER_PAGE ) );
		$paged = min( $paged, $pages );
		$page  = array_slice( $shown, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$base  = admin_url( 'admin.php?page=kcchk' );
		?>
		<div class="wrap kcchk-wrap">
			<h1><?php esc_html_e( 'Keyword Overlap', 'fixlabs-keyword-cannibalization' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Groups of posts that target the same topic and may compete with each other in search results.', 'fixlabs-keyword-cannibalization' ); ?></p>

			<?php if ( $stale ) : ?>
				<div class="notice notice-info inline kcchk-scan" id="kcchk-scan" data-left="<?php echo esc_attr( $unsigned ); ?>">
					<p>
						<span class="kcchk-scan__text">
							<?php
							echo esc_html(
								$results
									? __( 'Your posts changed since the last analysis.', 'fixlabs-keyword-cannibalization' )
									: __( 'Your posts have not been analyzed yet.', 'fixlabs-keyword-cannibalization' )
							);
							?>
						</span>
						<button type="button" class="button button-primary kcchk-scan__start"><?php esc_html_e( 'Analyze now', 'fixlabs-keyword-cannibalization' ); ?></button>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $results ) : ?>
				<div class="kcchk-cards">
					<a class="kcchk-card kcchk-card--high" href="<?php echo esc_url( add_query_arg( 'view', 'high', $base ) ); ?>">
						<span class="kcchk-card__num"><?php echo esc_html( number_format_i18n( count( $high ) ) ); ?></span>
						<span class="kcchk-card__label"><?php esc_html_e( 'High overlap groups', 'fixlabs-keyword-cannibalization' ); ?></span>
					</a>
					<a class="kcchk-card kcchk-card--possible" href="<?php echo esc_url( add_query_arg( 'view', 'possible', $base ) ); ?>">
						<span class="kcchk-card__num"><?php echo esc_html( number_format_i18n( count( $possible ) ) ); ?></span>
						<span class="kcchk-card__label"><?php esc_html_e( 'Possible overlap groups', 'fixlabs-keyword-cannibalization' ); ?></span>
					</a>
					<div class="kcchk-card kcchk-card--posts">
						<span class="kcchk-card__num"><?php echo esc_html( number_format_i18n( $involved ) ); ?></span>
						<span class="kcchk-card__label">
							<?php
							/* translators: %s: number of posts checked. */
							echo esc_html( sprintf( __( 'Posts involved (of %s checked)', 'fixlabs-keyword-cannibalization' ), number_format_i18n( $results['posts'] ) ) );
							?>
						</span>
					</div>
					<div class="kcchk-card kcchk-card--time">
						<span class="kcchk-card__num kcchk-card__num--small">
							<?php
							/* translators: %s: time span. */
							echo esc_html( sprintf( __( '%s ago', 'fixlabs-keyword-cannibalization' ), human_time_diff( $results['time'] ) ) );
							?>
						</span>
						<span class="kcchk-card__label"><?php esc_html_e( 'Last analysis', 'fixlabs-keyword-cannibalization' ); ?></span>
					</div>
				</div>

				<ul class="subsubsub">
					<?php
					$links = array(
						'all'      => array( __( 'All', 'fixlabs-keyword-cannibalization' ), count( $groups ) ),
						'high'     => array( __( 'High overlap', 'fixlabs-keyword-cannibalization' ), count( $high ) ),
						'possible' => array( __( 'Possible overlap', 'fixlabs-keyword-cannibalization' ), count( $possible ) ),
					);
					$last  = array_key_last( $links );
					foreach ( $links as $key => $link ) {
						printf(
							'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>%5$s</li>',
							esc_url( add_query_arg( 'view', $key, $base ) ),
							$view === $key ? ' class="current" aria-current="page"' : '',
							esc_html( $link[0] ),
							esc_html( number_format_i18n( $link[1] ) ),
							$key === $last ? '' : ' |'
						);
					}
					?>
				</ul>
				<div class="clear"></div>

				<?php if ( ! $page ) : ?>
					<div class="kcchk-empty"><p><?php esc_html_e( 'No overlapping posts found. Each post targets its own topic.', 'fixlabs-keyword-cannibalization' ); ?></p></div>
				<?php endif; ?>

				<?php
				foreach ( $page as $group ) {
					self::render_group( $group );
				}

				if ( $pages > 1 ) {
					echo '<div class="tablenav"><div class="tablenav-pages">';
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', add_query_arg( 'view', $view, $base ) ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					echo '</div></div>';
				}
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Drop posts that are no longer published, and groups left with one post.
	 *
	 * @param array $groups Stored groups.
	 * @return array
	 */
	private static function live_groups( $groups ) {
		$ids = array();
		foreach ( $groups as $g ) {
			$ids = array_merge( $ids, $g['posts'] );
		}
		if ( $ids ) {
			_prime_post_caches( array_unique( $ids ), false, true );
		}
		$live = array();
		foreach ( $groups as $g ) {
			$g['posts'] = array_values(
				array_filter(
					$g['posts'],
					function ( $id ) {
						return 'publish' === get_post_status( $id );
					}
				)
			);
			if ( count( $g['posts'] ) > 1 ) {
				$live[] = $g;
			}
		}
		return $live;
	}

	/**
	 * One group card.
	 *
	 * @param array $group Group.
	 */
	private static function render_group( $group ) {
		$level = self::level( $group['score'] );
		$rows  = array();
		foreach ( $group['posts'] as $id ) {
			$post = get_post( $id );
			$sig  = get_post_meta( $id, KCCHK_Scanner::META_SIG, true );
			$cat  = ! empty( $sig['cat'] ) ? get_term( $sig['cat'] ) : null;

			$rows[] = array(
				'post'     => $post,
				'words'    => isset( $sig['words'] ) ? (int) $sig['words'] : 0,
				'comments' => (int) $post->comment_count,
				'keyword'  => isset( $sig['kw_text'] ) ? $sig['kw_text'] : '',
				'cat'      => ( $cat && ! is_wp_error( $cat ) ) ? $cat->name : '',
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				if ( $a['words'] !== $b['words'] ) {
					return $b['words'] - $a['words'];
				}
				if ( $a['comments'] !== $b['comments'] ) {
					return $b['comments'] - $a['comments'];
				}
				return strcmp( $b['post']->post_date_gmt, $a['post']->post_date_gmt );
			}
		);

		if ( ! empty( $group['keyword'] ) ) {
			$advice = __( 'These posts use the same focus keyword. Keep one post for that keyword and give the others a different focus keyword, or merge them.', 'fixlabs-keyword-cannibalization' );
		} elseif ( 'high' === $level ) {
			$advice = __( 'Very similar topics. Merge the others into the suggested post, then redirect their URLs to it.', 'fixlabs-keyword-cannibalization' );
		} else {
			$advice = __( 'Possible overlap. If they answer the same question, merge them. If not, make each title and angle clearly different.', 'fixlabs-keyword-cannibalization' );
		}
		?>
		<div class="kcchk-group kcchk-group--<?php echo esc_attr( $level ); ?>">
			<div class="kcchk-group__head">
				<span class="kcchk-score kcchk-score--<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $group['score'] ); ?></span>
				<strong class="kcchk-group__label">
					<?php echo esc_html( 'high' === $level ? __( 'High overlap', 'fixlabs-keyword-cannibalization' ) : __( 'Possible overlap', 'fixlabs-keyword-cannibalization' ) ); ?>
				</strong>
				<?php if ( ! empty( $group['keyword'] ) ) : ?>
					<span class="kcchk-flag"><?php esc_html_e( 'Same focus keyword', 'fixlabs-keyword-cannibalization' ); ?></span>
				<?php endif; ?>
				<span class="kcchk-words">
					<?php esc_html_e( 'Shared words:', 'fixlabs-keyword-cannibalization' ); ?>
					<?php foreach ( $group['words'] as $word ) : ?>
						<span class="kcchk-word"><?php echo esc_html( $word ); ?></span>
					<?php endforeach; ?>
				</span>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kcchk-ignore">
					<input type="hidden" name="action" value="kcchk_ignore" />
					<?php wp_nonce_field( 'kcchk_ignore' ); ?>
					<?php foreach ( $group['posts'] as $id ) : ?>
						<input type="hidden" name="posts[]" value="<?php echo esc_attr( $id ); ?>" />
					<?php endforeach; ?>
					<button type="submit" class="button button-small"><?php esc_html_e( 'Not competing', 'fixlabs-keyword-cannibalization' ); ?></button>
				</form>
			</div>
			<p class="kcchk-advice"><?php echo esc_html( $advice ); ?></p>
			<table class="widefat striped kcchk-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post', 'fixlabs-keyword-cannibalization' ); ?></th>
						<th><?php esc_html_e( 'Published', 'fixlabs-keyword-cannibalization' ); ?></th>
						<th><?php esc_html_e( 'Words', 'fixlabs-keyword-cannibalization' ); ?></th>
						<th><?php esc_html_e( 'Comments', 'fixlabs-keyword-cannibalization' ); ?></th>
						<th><?php esc_html_e( 'Category', 'fixlabs-keyword-cannibalization' ); ?></th>
						<th><?php esc_html_e( 'Focus keyword', 'fixlabs-keyword-cannibalization' ); ?></th>
						<?php if ( count( $rows ) > 2 ) : ?>
							<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'fixlabs-keyword-cannibalization' ); ?></span></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $i => $row ) : ?>
						<?php
						$post = $row['post'];
						$edit = get_edit_post_link( $post->ID );
						?>
						<tr>
							<td>
								<?php if ( 0 === $i ) : ?>
									<span class="kcchk-keep" title="<?php esc_attr_e( 'Longest post: the best one to keep if you merge', 'fixlabs-keyword-cannibalization' ); ?>"><?php esc_html_e( 'Keep', 'fixlabs-keyword-cannibalization' ); ?></span>
								<?php endif; ?>
								<?php if ( $edit ) : ?>
									<a href="<?php echo esc_url( $edit ); ?>"><strong><?php echo esc_html( get_the_title( $post ) ); ?></strong></a>
								<?php else : ?>
									<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong>
								<?php endif; ?>
								<br><a class="kcchk-url" href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) ); ?></a>
							</td>
							<td><?php echo esc_html( get_the_date( '', $post ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $row['words'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $row['comments'] ) ); ?></td>
							<td><?php echo $row['cat'] ? esc_html( $row['cat'] ) : '&mdash;'; ?></td>
							<td><?php echo $row['keyword'] ? esc_html( $row['keyword'] ) : '&mdash;'; ?></td>
							<?php if ( count( $rows ) > 2 ) : ?>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="kcchk_detach" />
										<input type="hidden" name="post" value="<?php echo esc_attr( $post->ID ); ?>" />
										<?php wp_nonce_field( 'kcchk_detach' ); ?>
										<?php foreach ( $group['posts'] as $other ) : ?>
											<input type="hidden" name="posts[]" value="<?php echo esc_attr( $other ); ?>" />
										<?php endforeach; ?>
										<button type="submit" class="button-link kcchk-detach" title="<?php esc_attr_e( 'This post is not competing with the others in this group', 'fixlabs-keyword-cannibalization' ); ?>"><?php esc_html_e( 'Not this one', 'fixlabs-keyword-cannibalization' ); ?></button>
									</form>
								</td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Register settings.
	 */
	public static function register_settings() {
		register_setting(
			'kcchk_settings_group',
			KCCHK_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'KCCHK_Settings', 'sanitize' ),
				'default'           => KCCHK_Settings::defaults(),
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
		$s       = KCCHK_Settings::get();
		$name    = KCCHK_Settings::OPTION;
		$results = KCCHK_Scanner::results();
		$ignored = count( KCCHK_Scanner::ignored() );
		?>
		<div class="wrap kcchk-wrap">
			<h1><?php esc_html_e( 'Keyword Overlap Settings', 'fixlabs-keyword-cannibalization' ); ?></h1>
			<div class="kcchk-settings">
				<div class="kcchk-settings__main">
					<form method="post" action="options.php">
						<?php settings_fields( 'kcchk_settings_group' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="kcchk-threshold"><?php esc_html_e( 'Minimum overlap score', 'fixlabs-keyword-cannibalization' ); ?></label></th>
								<td>
									<input type="number" min="40" max="95" id="kcchk-threshold" name="<?php echo esc_attr( $name ); ?>[threshold]" value="<?php echo esc_attr( $s['threshold'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Groups scoring below this are hidden. 60 is a good start; raise it if you see too many unrelated groups. 80+ is shown as high overlap.', 'fixlabs-keyword-cannibalization' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Check these content types', 'fixlabs-keyword-cannibalization' ); ?></th>
								<td>
									<fieldset>
										<?php foreach ( KCCHK_Settings::available_post_types() as $type ) : ?>
											<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?> /> <?php echo esc_html( $type->labels->name ); ?></label><br />
										<?php endforeach; ?>
									</fieldset>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="kcchk-filler"><?php esc_html_e( 'Extra words to ignore', 'fixlabs-keyword-cannibalization' ); ?></label></th>
								<td>
									<textarea id="kcchk-filler" name="<?php echo esc_attr( $name ); ?>[filler]" rows="3" class="large-text" placeholder="pc, android, review"><?php echo esc_textarea( $s['filler'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Words your site uses in many titles that do not describe the topic, separated by commas. Common words like "the", "guide", "best" and "ultimate" are already ignored.', 'fixlabs-keyword-cannibalization' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Common site words', 'fixlabs-keyword-cannibalization' ); ?></th>
								<td>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[auto_common]" value="1" <?php checked( ! empty( $s['auto_common'] ) ); ?> /> <?php esc_html_e( 'Ignore words that appear in more than 30% of titles', 'fixlabs-keyword-cannibalization' ); ?></label>
									<?php if ( $results && ! empty( $results['common'] ) ) : ?>
										<p class="description">
											<?php
											/* translators: %s: list of words. */
											echo esc_html( sprintf( __( 'Currently ignored on your site: %s', 'fixlabs-keyword-cannibalization' ), implode( ', ', $results['common'] ) ) );
											?>
										</p>
									<?php endif; ?>
								</td>
							</tr>
						</table>
						<?php submit_button(); ?>
					</form>

					<h2><?php esc_html_e( 'Ignored groups', 'fixlabs-keyword-cannibalization' ); ?></h2>
					<p>
						<?php
						/* translators: %s: number of pairs. */
						echo esc_html( sprintf( _n( '%s pair of posts is marked as not competing.', '%s pairs of posts are marked as not competing.', $ignored, 'fixlabs-keyword-cannibalization' ), number_format_i18n( $ignored ) ) );
						?>
					</p>
					<?php if ( $ignored ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="kcchk_clear_ignored" />
							<?php wp_nonce_field( 'kcchk_clear_ignored' ); ?>
							<?php submit_button( __( 'Show ignored groups again', 'fixlabs-keyword-cannibalization' ), 'secondary', 'submit', false ); ?>
						</form>
					<?php endif; ?>
				</div>

				<aside class="kcchk-pro">
					<h2><?php esc_html_e( 'Keyword Overlap Pro', 'fixlabs-keyword-cannibalization' ); ?></h2>
					<p><?php esc_html_e( 'Coming soon. Fix overlap faster with:', 'fixlabs-keyword-cannibalization' ); ?></p>
					<ul>
						<li><?php esc_html_e( 'One-click merge helper with 301 redirects', 'fixlabs-keyword-cannibalization' ); ?></li>
						<li><?php esc_html_e( 'Google Search Console clicks for each post', 'fixlabs-keyword-cannibalization' ); ?></li>
						<li><?php esc_html_e( 'Compare headings and content, not only titles', 'fixlabs-keyword-cannibalization' ); ?></li>
						<li><?php esc_html_e( 'Email alerts when a new post overlaps an old one', 'fixlabs-keyword-cannibalization' ); ?></li>
						<li><?php esc_html_e( 'CSV and PDF reports for clients', 'fixlabs-keyword-cannibalization' ); ?></li>
					</ul>
					<hr />
					<p>
						<?php esc_html_e( 'Also by FixLabs: FixLabs Content Freshness finds outdated posts and old years.', 'fixlabs-keyword-cannibalization' ); ?>
						<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=fixlabs-content-freshness&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Find it in Plugins', 'fixlabs-keyword-cannibalization' ); ?></a>
					</p>
				</aside>
			</div>
		</div>
		<?php
	}
}
