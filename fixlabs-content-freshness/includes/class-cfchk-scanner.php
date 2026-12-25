<?php
/**
 * Scans posts for age and outdated years.
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post scanner and freshness queries.
 */
class CFCHK_Scanner {

	const META_FRESH    = '_cfchk_fresh';
	const META_YEARS    = '_cfchk_old_years';
	const META_SCAN     = '_cfchk_scan';
	const META_REVIEWED = '_cfchk_reviewed';
	const META_AGEING_AT = '_cfchk_ageing_at';
	const META_STALE_AT  = '_cfchk_stale_at';
	const META_HITS     = '_cfchk_year_hits';

	/**
	 * Marker stored when a year was found in the title.
	 */
	const IN_TITLE = '#title';

	/**
	 * How many years back an "old year" is still flagged.
	 * Older years are usually history (birth years, founding dates), not stale facts.
	 */
	const YEAR_WINDOW = 15;

	/**
	 * Titles: only recent years count ("Guide 2025"). Older title years are usually
	 * part of a name or history ("London 2012 Olympics", "Golf Games in 2015").
	 */
	const TITLE_YEAR_WINDOW = 5;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 10, 2 );
	}

	/**
	 * Key that changes when results must be recalculated (new year or new settings).
	 *
	 * @return string
	 */
	public static function scan_key() {
		$settings = CFCHK_Settings::get();
		$key      = '5-' . self::current_year() . '-' . ( $settings['check_content'] ? '1' : '0' ) . '-' . (int) $settings['ageing_months'] . '-' . (int) $settings['stale_months'];

		/**
		 * Filters the scan key. Add-ons change it to trigger a rescan when their rules change.
		 *
		 * @param string $key Scan key.
		 */
		return (string) apply_filters( 'cfchk_scan_key', $key );
	}

	/**
	 * Months after which a post counts as ageing and stale.
	 *
	 * @param WP_Post $post Post.
	 * @return array { ageing:int, stale:int }
	 */
	public static function rule_months( $post ) {
		$settings = CFCHK_Settings::get();

		/**
		 * Filters the ageing and stale months for one post (add-ons use this for per-category rules).
		 *
		 * @param array   $months { ageing:int, stale:int }.
		 * @param WP_Post $post   Post.
		 */
		$months = (array) apply_filters(
			'cfchk_rule_months',
			array(
				'ageing' => (int) $settings['ageing_months'],
				'stale'  => (int) $settings['stale_months'],
			),
			$post
		);
		$ageing = max( 1, absint( isset( $months['ageing'] ) ? $months['ageing'] : $settings['ageing_months'] ) );
		$stale  = max( $ageing + 1, absint( isset( $months['stale'] ) ? $months['stale'] : $settings['stale_months'] ) );
		return array(
			'ageing' => $ageing,
			'stale'  => $stale,
		);
	}

	/**
	 * Add months to a GMT date.
	 *
	 * @param string $date_gmt Date (Y-m-d H:i:s, GMT).
	 * @param int    $months   Months.
	 * @return string
	 */
	public static function add_months( $date_gmt, $months ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( $date_gmt . ' UTC +' . absint( $months ) . ' months' ) );
	}

	/**
	 * Current year in the site's time zone.
	 *
	 * @return int
	 */
	public static function current_year() {
		return (int) wp_date( 'Y' );
	}

	/**
	 * Rescan a post whenever it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, CFCHK_Settings::post_types(), true ) ) {
			return;
		}
		self::scan_post( $post );
	}

	/**
	 * Calculate and store freshness data for one post.
	 *
	 * @param int|WP_Post $post Post.
	 */
	public static function scan_post( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return;
		}

		$modified = $post->post_modified_gmt;
		if ( empty( $modified ) || '0000-00-00 00:00:00' === $modified ) {
			$modified = $post->post_date_gmt;
		}
		$reviewed = get_post_meta( $post->ID, self::META_REVIEWED, true );
		$fresh    = ( $reviewed && $reviewed > $modified ) ? $reviewed : $modified;

		update_post_meta( $post->ID, self::META_FRESH, $fresh );

		$months = self::rule_months( $post );
		update_post_meta( $post->ID, self::META_AGEING_AT, self::add_months( $fresh, $months['ageing'] ) );
		update_post_meta( $post->ID, self::META_STALE_AT, self::add_months( $fresh, $months['stale'] ) );

		$settings = CFCHK_Settings::get();
		$hits     = self::find_old_year_hits( $post->post_title, $settings['check_content'] ? $post->post_content : '' );
		if ( $hits ) {
			update_post_meta( $post->ID, self::META_YEARS, implode( ',', array_keys( $hits ) ) );
			update_post_meta( $post->ID, self::META_HITS, $hits );
		} else {
			delete_post_meta( $post->ID, self::META_YEARS );
			delete_post_meta( $post->ID, self::META_HITS );
		}

		update_post_meta( $post->ID, self::META_SCAN, self::scan_key() );

		/**
		 * Fires after a post's freshness data was saved.
		 *
		 * @param WP_Post $post  Post.
		 * @param string  $fresh Last updated or reviewed date (GMT).
		 */
		do_action( 'cfchk_post_scanned', $post, $fresh );
	}

	/**
	 * Find past years that make a post look outdated.
	 *
	 * Every recent past year in the title counts. In the content only years
	 * used in "freshness" phrases count (as of 2024, updated 2024, 2024 net worth, best ... 2024),
	 * so history such as "born in 1985" is not flagged.
	 *
	 * @param string   $title        Post title.
	 * @param string   $content      Post content (empty to skip).
	 * @param int|null $current_year Override for the current year (tests).
	 * @return int[] Sorted list of years.
	 */
	public static function find_old_years( $title, $content = '', $current_year = null ) {
		return array_keys( self::find_old_year_hits( $title, $content, $current_year ) );
	}

	/**
	 * Like find_old_years(), but also returns the phrase that triggered each year.
	 *
	 * @param string   $title        Post title.
	 * @param string   $content      Post content (empty to skip).
	 * @param int|null $current_year Override for the current year (tests).
	 * @return array Year => phrase (first match), sorted by year.
	 */
	public static function find_old_year_hits( $title, $content = '', $current_year = null ) {
		$current = $current_year ? (int) $current_year : self::current_year();
		$min     = $current - self::YEAR_WINDOW;
		$found   = array();
		$year    = '((?:19|20)\d{2})';

		$add = function ( $matches, $in_title ) use ( &$found, $current, $min ) {
			$lowest = $in_title ? $current - self::TITLE_YEAR_WINDOW : $min;
			foreach ( $matches as $match ) {
				$y = (int) $match[1];
				if ( $y >= $lowest && $y < $current && ! isset( $found[ $y ] ) ) {
					$phrase      = trim( preg_replace( '/\s+/', ' ', $match[0] ) );
					$found[ $y ] = $in_title ? self::IN_TITLE : self::short( $phrase );
				}
			}
		};

		if ( preg_match_all( '/\b' . $year . '\b/', (string) $title, $m, PREG_SET_ORDER ) ) {
			$add( $m, true );
		}

		if ( '' !== (string) $content ) {
			// Keep headings, paragraphs and list items apart so a phrase never runs across two blocks.
			$text     = preg_replace( '#</(?:p|h[1-6]|li|div|td|th|blockquote|figcaption)>|<br\s*/?>#i', "$0\n.\n", (string) $content );
			$text     = wp_strip_all_tags( strip_shortcodes( $text ) );
			$patterns = array(
				'/\bas of\s+(?:[a-z]+\s+)?(?:\d{1,2},?\s+)?' . $year . '\b/i',
				'/\b(?:last\s+)?updated?\s+(?:in\s+|on\s+|for\s+)?(?:[a-z]+\s+)?(?:\d{1,2},?\s+)?' . $year . '\b/i',
				'/\b' . $year . '\s+(?:update|edition|guide|list|review|net\s+worth|prices?|rankings?)\b/i',
				'/\bnet\s+worth\s+(?:in\s+|of\s+|for\s+|as\s+of\s+)?' . $year . '\b/i',
				'/\b(?:this|current)\s+year\s*\(\s*' . $year . '\s*\)/i',
				'/\b(?:best|top)\s+[^.!?\n]{0,60}?\b' . $year . '\b/i',
			);
			foreach ( $patterns as $pattern ) {
				if ( preg_match_all( $pattern, $text, $m, PREG_SET_ORDER ) ) {
					$add( $m, false );
				}
			}
		}

		ksort( $found );
		return $found;
	}

	/**
	 * Shorten a phrase for display.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function short( $text ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 70 ) {
			return '…' . mb_substr( $text, -69 );
		}
		return $text;
	}

	/**
	 * Record that a post was reviewed today.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function mark_reviewed( $post_id ) {
		update_post_meta( $post_id, self::META_REVIEWED, gmdate( 'Y-m-d H:i:s' ) );
		self::scan_post( $post_id );
	}

	/**
	 * Cutoff date (GMT) for a number of months ago.
	 *
	 * @param int $months Months.
	 * @return string
	 */
	public static function cutoff( $months ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( '-' . absint( $months ) . ' months' ) );
	}

	/**
	 * Freshness status for a stored date.
	 *
	 * @param string $fresh_gmt Date in GMT (Y-m-d H:i:s).
	 * @param int    $post_id   Post ID, to use the post's own deadlines.
	 * @return string fresh|ageing|stale|unknown
	 */
	public static function status_for( $fresh_gmt, $post_id = 0 ) {
		if ( empty( $fresh_gmt ) ) {
			return 'unknown';
		}
		if ( $post_id ) {
			$stale_at  = get_post_meta( $post_id, self::META_STALE_AT, true );
			$ageing_at = get_post_meta( $post_id, self::META_AGEING_AT, true );
			if ( $stale_at && $ageing_at ) {
				$now = gmdate( 'Y-m-d H:i:s' );
				if ( $now >= $stale_at ) {
					return 'stale';
				}
				return $now >= $ageing_at ? 'ageing' : 'fresh';
			}
		}
		$settings = CFCHK_Settings::get();
		if ( $fresh_gmt < self::cutoff( $settings['stale_months'] ) ) {
			return 'stale';
		}
		if ( $fresh_gmt < self::cutoff( $settings['ageing_months'] ) ) {
			return 'ageing';
		}
		return 'fresh';
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'fresh'   => __( 'Fresh', 'fixlabs-content-freshness' ),
			'ageing'  => __( 'Ageing', 'fixlabs-content-freshness' ),
			'stale'   => __( 'Stale', 'fixlabs-content-freshness' ),
			'unknown' => __( 'Not scanned', 'fixlabs-content-freshness' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['unknown'];
	}

	/**
	 * WP_Query arguments for a status filter.
	 *
	 * @param string $status all|stale|ageing|fresh|years.
	 * @param array  $extra  Extra query args.
	 * @return array
	 */
	public static function query_args( $status = 'all', $extra = array() ) {
		$now = gmdate( 'Y-m-d H:i:s' );

		$args = array(
			'post_type'              => CFCHK_Settings::post_types(),
			'post_status'            => 'publish',
			'meta_key'               => self::META_FRESH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_type'              => 'DATETIME',
			'orderby'                => 'meta_value',
			'order'                  => 'ASC',
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		);

		$clauses = array();
		switch ( $status ) {
			case 'stale':
				$clauses[] = array(
					'key'     => self::META_STALE_AT,
					'value'   => $now,
					'compare' => '<=',
					'type'    => 'DATETIME',
				);
				break;
			case 'ageing':
				$clauses[] = array(
					'key'     => self::META_AGEING_AT,
					'value'   => $now,
					'compare' => '<=',
					'type'    => 'DATETIME',
				);
				$clauses[] = array(
					'key'     => self::META_STALE_AT,
					'value'   => $now,
					'compare' => '>',
					'type'    => 'DATETIME',
				);
				break;
			case 'fresh':
				$clauses[] = array(
					'key'     => self::META_AGEING_AT,
					'value'   => $now,
					'compare' => '>',
					'type'    => 'DATETIME',
				);
				break;
			case 'years':
				$clauses[] = array(
					'key'     => self::META_YEARS,
					'compare' => 'EXISTS',
				);
				break;
		}
		if ( $clauses ) {
			$args['meta_query'] = $clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		/**
		 * Filters the freshness query (add-ons use this for sorting and extra filters).
		 *
		 * @param array  $args   WP_Query arguments.
		 * @param string $status Status filter.
		 */
		return (array) apply_filters( 'cfchk_query_args', array_merge( $args, $extra ), $status );
	}

	/**
	 * Count posts for a status.
	 *
	 * @param string $status Status filter.
	 * @return int
	 */
	public static function count( $status = 'all' ) {
		$query = new WP_Query(
			self::query_args(
				$status,
				array(
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'orderby'        => 'none',
				)
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Arguments for posts that still need a scan.
	 *
	 * @param array $extra Extra args.
	 * @return array
	 */
	private static function unscanned_args( $extra ) {
		return array_merge(
			array(
				'post_type'              => CFCHK_Settings::post_types(),
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => self::META_SCAN,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::META_SCAN,
						'value'   => self::scan_key(),
						'compare' => '!=',
					),
				),
			),
			$extra
		);
	}

	/**
	 * Number of posts that still need a scan.
	 *
	 * @return int
	 */
	public static function count_unscanned() {
		$query = new WP_Query( self::unscanned_args( array( 'posts_per_page' => 1 ) ) );
		return (int) $query->found_posts;
	}

	/**
	 * Scan the next batch of posts.
	 *
	 * @param int $limit Batch size.
	 * @return int Posts still waiting after this batch.
	 */
	public static function scan_batch( $limit = 50 ) {
		$query = new WP_Query(
			self::unscanned_args(
				array(
					'posts_per_page' => absint( $limit ),
					'no_found_rows'  => true,
				)
			)
		);
		foreach ( $query->posts as $post_id ) {
			self::scan_post( $post_id );
		}
		return self::count_unscanned();
	}
}
