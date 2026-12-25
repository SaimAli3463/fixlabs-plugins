<?php
/**
 * Builds post signatures and stores overlap results.
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scanner.
 */
class KCCHK_Scanner {

	const META_SIG     = '_kcchk_sig';
	const META_SIG_KEY = '_kcchk_sig_key';
	const OPT_RESULTS  = 'kcchk_results';
	const OPT_STALE    = 'kcchk_stale';
	const OPT_IGNORED  = 'kcchk_ignored';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 10, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'mark_stale' ) );
		add_action( 'update_option_' . KCCHK_Settings::OPTION, array( __CLASS__, 'mark_stale' ) );
	}

	/**
	 * Key that changes when signatures must be rebuilt.
	 *
	 * @return string
	 */
	public static function sig_key() {
		return '3-' . md5( implode( ',', KCCHK_Settings::extra_filler() ) );
	}

	/**
	 * Results need a fresh analysis.
	 */
	public static function mark_stale() {
		update_option( self::OPT_STALE, 1, false );
	}

	/**
	 * Post saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post instanceof WP_Post && in_array( $post->post_type, KCCHK_Settings::post_types(), true ) ) {
			self::build_signature( $post );
			self::mark_stale();
		}
	}

	/**
	 * Post published or unpublished.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
			self::mark_stale();
		}
	}

	/**
	 * Read the focus keyword from Yoast SEO or Rank Math.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function focus_keyword( $post_id ) {
		$keyword = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
		if ( ! $keyword ) {
			$rank_math = (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true );
			$parts     = explode( ',', $rank_math );
			$keyword   = trim( $parts[0] );
		}
		return is_string( $keyword ) ? trim( $keyword ) : '';
	}

	/**
	 * Primary category ID (Yoast or Rank Math primary, else the first category).
	 *
	 * @param WP_Post $post Post.
	 * @return int
	 */
	public static function primary_category( $post ) {
		foreach ( array( '_yoast_wpseo_primary_category', 'rank_math_primary_category' ) as $key ) {
			$id = absint( get_post_meta( $post->ID, $key, true ) );
			if ( $id ) {
				return $id;
			}
		}
		if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			return 0;
		}
		$cats    = wp_get_post_categories( $post->ID );
		$default = (int) get_option( 'default_category' );
		foreach ( $cats as $cat ) {
			if ( (int) $cat !== $default ) {
				return (int) $cat;
			}
		}
		return 0;
	}

	/**
	 * Build and store one post's signature.
	 *
	 * @param int|WP_Post $post Post.
	 */
	public static function build_signature( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return;
		}
		$extra   = KCCHK_Settings::extra_filler();
		$names   = array();
		$keyword = self::focus_keyword( $post->ID );
		$tags    = is_object_in_taxonomy( $post->post_type, 'post_tag' ) ? wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ) : array();
		$text    = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );

		$sig = array(
			'title'   => KCCHK_Analyzer::tokens( $post->post_title, $extra, $names ),
			'slug'    => KCCHK_Analyzer::tokens( str_replace( '-', ' ', $post->post_name ), $extra ),
			'head'    => KCCHK_Analyzer::tokens( KCCHK_Analyzer::head( $post->post_title ), $extra ),
			'keyword' => $keyword ? KCCHK_Analyzer::tokens( $keyword, array(), $names, false ) : array(),
			'kw_text' => $keyword,
			'cat'     => self::primary_category( $post ),
			'tags'    => array_map( 'intval', (array) $tags ),
			'words'   => '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) ),
			'names'   => $names,
		);

		update_post_meta( $post->ID, self::META_SIG, $sig );
		update_post_meta( $post->ID, self::META_SIG_KEY, self::sig_key() );
	}

	/**
	 * Arguments for published posts without a current signature.
	 *
	 * @param array $extra Extra args.
	 * @return array
	 */
	private static function unsigned_args( $extra ) {
		return array_merge(
			array(
				'post_type'              => KCCHK_Settings::post_types(),
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => self::META_SIG_KEY,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::META_SIG_KEY,
						'value'   => self::sig_key(),
						'compare' => '!=',
					),
				),
			),
			$extra
		);
	}

	/**
	 * Posts waiting for a signature.
	 *
	 * @return int
	 */
	public static function count_unsigned() {
		$q = new WP_Query( self::unsigned_args( array( 'posts_per_page' => 1 ) ) );
		return (int) $q->found_posts;
	}

	/**
	 * Build signatures for the next batch.
	 *
	 * @param int $limit Batch size.
	 * @return int Posts still waiting.
	 */
	public static function sign_batch( $limit = 100 ) {
		$q = new WP_Query(
			self::unsigned_args(
				array(
					'posts_per_page' => absint( $limit ),
					'no_found_rows'  => true,
				)
			)
		);
		foreach ( $q->posts as $id ) {
			self::build_signature( $id );
		}
		if ( $q->posts ) {
			self::mark_stale();
		}
		return self::count_unsigned();
	}

	/**
	 * Ignored pair keys.
	 *
	 * @return string[]
	 */
	public static function ignored() {
		$ignored = get_option( self::OPT_IGNORED, array() );
		return is_array( $ignored ) ? $ignored : array();
	}

	/**
	 * Mark every pair inside a set of posts as "not competing".
	 *
	 * @param int[] $post_ids Post IDs.
	 */
	public static function ignore_posts( $post_ids ) {
		$ids     = array_values( array_unique( array_map( 'absint', $post_ids ) ) );
		$ignored = array_flip( self::ignored() );
		$count   = count( $ids );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$ignored[ min( $ids[ $i ], $ids[ $j ] ) . '-' . max( $ids[ $i ], $ids[ $j ] ) ] = true;
			}
		}
		update_option( self::OPT_IGNORED, array_keys( $ignored ), false );
	}

	/**
	 * Take one post out of a group: ignore its pairs with the other posts only.
	 *
	 * @param int   $post_id Post to take out.
	 * @param int[] $others  The other posts in the group.
	 */
	public static function ignore_post_from( $post_id, $others ) {
		$post_id = absint( $post_id );
		$ignored = array_flip( self::ignored() );
		foreach ( array_map( 'absint', $others ) as $other ) {
			if ( $other && $other !== $post_id ) {
				$ignored[ min( $post_id, $other ) . '-' . max( $post_id, $other ) ] = true;
			}
		}
		update_option( self::OPT_IGNORED, array_keys( $ignored ), false );
	}

	/**
	 * Forget all ignored pairs.
	 */
	public static function clear_ignored() {
		delete_option( self::OPT_IGNORED );
		self::mark_stale();
	}

	/**
	 * Compare all signed posts and store the groups.
	 *
	 * @return array Stored results.
	 */
	public static function analyze() {
		$settings = KCCHK_Settings::get();
		$ids      = get_posts(
			array(
				'post_type'              => KCCHK_Settings::post_types(),
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		update_meta_cache( 'post', $ids );

		$sigs  = array();
		$names = array();
		foreach ( $ids as $id ) {
			$sig = get_post_meta( $id, self::META_SIG, true );
			if ( is_array( $sig ) && isset( $sig['title'] ) ) {
				$sigs[ $id ] = $sig;
				$names      += (array) $sig['names'];
			}
		}

		$found  = KCCHK_Analyzer::find_pairs( $sigs, (int) $settings['threshold'], $settings['auto_common'] ? 0.3 : 0, self::ignored() );
		$groups = KCCHK_Analyzer::group( $found['pairs'] );

		foreach ( $groups as &$group ) {
			$group['words'] = array();
			foreach ( $group['shared'] as $stem ) {
				$group['words'][] = isset( $names[ $stem ] ) ? $names[ $stem ] : $stem;
			}
			unset( $group['pairs'] );
		}
		unset( $group );

		$common_words = array();
		foreach ( $found['common'] as $stem ) {
			$common_words[] = isset( $names[ $stem ] ) ? $names[ $stem ] : $stem;
		}

		$results = array(
			'time'      => time(),
			'posts'     => count( $sigs ),
			'threshold' => (int) $settings['threshold'],
			'groups'    => $groups,
			'common'    => $common_words,
		);
		update_option( self::OPT_RESULTS, $results, false );
		update_option( self::OPT_STALE, 0, false );
		return $results;
	}

	/**
	 * Stored results.
	 *
	 * @return array|null
	 */
	public static function results() {
		$results = get_option( self::OPT_RESULTS );
		return is_array( $results ) ? $results : null;
	}

	/**
	 * Whether results need refreshing.
	 *
	 * @return bool
	 */
	public static function is_stale() {
		return ! self::results() || (bool) get_option( self::OPT_STALE ) || self::count_unsigned() > 0;
	}
}
