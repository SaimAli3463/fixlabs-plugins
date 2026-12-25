<?php
/**
 * Text normalizing and overlap scoring. No database access, so it is easy to test.
 *
 * @package FixLabs_Keyword_Cannibalization
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure scoring helpers.
 */
class KCCHK_Analyzer {

	/**
	 * Common English words and SEO filler words that say nothing about the topic.
	 *
	 * @var string[]
	 */
	const STOPWORDS = array(
		'a', 'about', 'after', 'all', 'also', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'been', 'before', 'being', 'but', 'by',
		'can', 'could', 'did', 'do', 'does', 'doing', 'for', 'from', 'get', 'got', 'had', 'has', 'have', 'here', 'how', 'i', 'if',
		'in', 'into', 'is', 'it', 'its', 'just', 'me', 'more', 'most', 'my', 'no', 'not', 'now', 'of', 'on', 'one', 'or', 'our',
		'out', 'over', 'should', 'so', 'some', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these', 'they', 'this',
		'those', 'through', 'to', 'too', 'up', 'us', 'very', 'was', 'we', 'were', 'what', 'when', 'where', 'which', 'while', 'who',
		'why', 'will', 'with', 'would', 'you', 'your', 'yours',
	);

	/**
	 * Headline and SEO filler words, ignored in titles and URLs (not in focus keywords).
	 *
	 * @var string[]
	 */
	const SEO_FILLER = array(
		'ultimate', 'complete', 'comprehensive', 'definitive', 'essential', 'full', 'guide', 'guides', 'best', 'top', 'tips',
		'tricks', 'step', 'steps', 'easy', 'simple', 'quick', 'new', 'latest', 'updated', 'update', 'review', 'reviews', 'vs',
		'versus', 'everything', 'need', 'know', 'things', 'ways', 'explained', 'overview', 'introduction', 'beginners', 'beginner',
		'deep', 'dive', 'discover', 'exploring', 'explore', 'insights', 'analysis', 'look', 'inside', 'really', 'actually', 'today',
		'year', 'years', 'free', 'like', 'pick', 'picks', 'buyer', 'buyers', 'buying', 'manual', 'handbook', 'checklist',
		'master', 'mastering', 'classic', 'journey', 'digital', 'virtual', 'epic', 'experience', 'experiences', 'perfect',
		'engaging', 'fun', 'exciting', 'amazing', 'awesome', 'great', 'everything', 'world', 'every', 'way', 'ways', 'finding',
	);

	/**
	 * Turn text into a set of topic word stems.
	 *
	 * @param string   $text  Text (title, slug or keyword).
	 * @param string[] $extra Extra filler words (lowercase).
	 * @param array    $names Filled with stem => first original word, for display.
	 * @param bool     $seo   Also drop headline filler (true for titles, false for focus keywords).
	 * @return string[] Unique stems.
	 */
	public static function tokens( $text, $extra = array(), &$names = array(), $seo = true ) {
		$text  = strtolower( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
		$text  = str_replace( array( "'", '’', '‘' ), '', $text );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$skip  = array_flip( array_merge( self::STOPWORDS, $seo ? self::SEO_FILLER : array(), $extra ) );
		$out   = array();

		foreach ( (array) $words as $word ) {
			if ( isset( $skip[ $word ] ) || ctype_digit( $word ) || self::length( $word ) < 2 ) {
				continue;
			}
			$stem = self::stem( $word );
			if ( '' === $stem || isset( $skip[ $stem ] ) ) {
				continue;
			}
			if ( ! isset( $out[ $stem ] ) ) {
				$out[ $stem ] = true;
				if ( ! isset( $names[ $stem ] ) ) {
					$names[ $stem ] = $word;
				}
			}
		}
		return array_keys( $out );
	}

	/**
	 * Very small English stemmer: makes "game", "games" and "gaming" the same stem.
	 *
	 * @param string $word Lowercase word.
	 * @return string
	 */
	public static function stem( $word ) {
		$len = self::length( $word );
		if ( $len > 4 && 'ies' === substr( $word, -3 ) ) {
			$word = substr( $word, 0, -3 ) . 'y';
		} elseif ( 'sses' === substr( $word, -4 ) ) {
			$word = substr( $word, 0, -2 );
		} elseif ( $len > 3 && 's' === substr( $word, -1 ) && ! in_array( substr( $word, -2 ), array( 'ss', 'us', 'is' ), true ) ) {
			$word = substr( $word, 0, -1 );
		}

		$len = self::length( $word );
		if ( $len > 5 && 'ing' === substr( $word, -3 ) ) {
			$word = substr( $word, 0, -3 );
		} elseif ( $len > 4 && 'ed' === substr( $word, -2 ) ) {
			$word = substr( $word, 0, -2 );
		}

		if ( self::length( $word ) > 3 && 'e' === substr( $word, -1 ) ) {
			$word = substr( $word, 0, -1 );
		}
		return $word;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $s String.
	 * @return int
	 */
	private static function length( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	}

	/**
	 * Jaccard similarity of two sets.
	 *
	 * @param string[] $a Set A.
	 * @param string[] $b Set B.
	 * @return float 0..1
	 */
	public static function jaccard( $a, $b ) {
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		$inter = count( array_intersect( $a, $b ) );
		$union = count( array_unique( array_merge( $a, $b ) ) );
		return $union ? $inter / $union : 0.0;
	}

	/**
	 * Overlap coefficient: shared words divided by the smaller set.
	 *
	 * @param string[] $a Set A.
	 * @param string[] $b Set B.
	 * @return float 0..1
	 */
	public static function overlap( $a, $b ) {
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		return count( array_intersect( $a, $b ) ) / min( count( $a ), count( $b ) );
	}

	/**
	 * The "head" of a title: the part before a colon, dash or bar
	 * ("Mile High Flea Market: My Honest Take..." -> "Mile High Flea Market").
	 *
	 * @param string $title Title.
	 * @return string Head, or '' when the title has no separator.
	 */
	public static function head( $title ) {
		$title = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );
		$parts = preg_split( '/\s*(?::|\s[-–—|]\s)\s*/u', $title, 2 );
		return ( is_array( $parts ) && 2 === count( $parts ) ) ? trim( $parts[0] ) : '';
	}

	/**
	 * Stems of all filler words (used to keep them out of the "shared words" list).
	 *
	 * @return string[]
	 */
	public static function filler_stems() {
		static $stems = null;
		if ( null === $stems ) {
			$stems = array();
			foreach ( array_merge( self::STOPWORDS, self::SEO_FILLER ) as $word ) {
				$stems[] = $word;
				$stems[] = self::stem( $word );
			}
			$stems = array_values( array_unique( $stems ) );
		}
		return $stems;
	}

	/**
	 * Main topic words of a post: its focus keyword, else its title head.
	 *
	 * @param array    $sig    Signature.
	 * @param string[] $common Words to drop.
	 * @return string[] Empty when unknown.
	 */
	public static function topic( $sig, $common ) {
		$filler = self::filler_stems();
		foreach ( array( 'keyword', 'head' ) as $key ) {
			if ( ! empty( $sig[ $key ] ) ) {
				$words = array_values( array_diff( (array) $sig[ $key ], $common, $filler ) );
				if ( $words ) {
					return $words;
				}
			}
		}
		return array();
	}

	/**
	 * Sum of word weights.
	 *
	 * @param string[] $set     Words.
	 * @param array    $weights Word => weight (missing = 1).
	 * @return float
	 */
	private static function weight( $set, $weights ) {
		$sum = 0.0;
		foreach ( $set as $t ) {
			$sum += isset( $weights[ $t ] ) ? $weights[ $t ] : 1.0;
		}
		return $sum;
	}

	/**
	 * Score how strongly two posts compete, 0..100.
	 *
	 * Each signature: title (stems), slug (stems), keyword (stems), cat (int), tags (int[]).
	 * Rare words weigh more than words used in many titles.
	 *
	 * @param array    $a       Signature A.
	 * @param array    $b       Signature B.
	 * @param string[] $common  Stems to ignore because most posts use them.
	 * @param array    $weights Stem => weight.
	 * @param string[] $generic Category words found in many posts' topics (e.g. "flea", "market").
	 * @return array { score:int, shared:string[], keyword:bool }
	 */
	public static function score( $a, $b, $common = array(), $weights = array(), $generic = array() ) {
		$ta = array_values( array_diff( $a['title'], $common ) );
		$tb = array_values( array_diff( $b['title'], $common ) );

		$shared = array_values( array_intersect( $ta, $tb ) );
		$base   = 0.0;

		// Topic cross-check: each post's main topic (focus keyword, else title head) must
		// appear in the other post's title. Stops shared title templates from matching
		// ("Mile High Flea Market: My Honest Take..." vs "Broadway Flea Market: My Honest Take...").
		$topic_a = self::topic( $a, array_merge( $common, $generic ) );
		$topic_b = self::topic( $b, array_merge( $common, $generic ) );
		if ( $topic_a && $topic_b && ! array_intersect( $topic_a, $tb ) && ! array_intersect( $topic_b, $ta ) && ! array_intersect( $topic_a, $topic_b ) ) {
			return array(
				'score'   => 0,
				'shared'  => array(),
				'keyword' => false,
			);
		}
		if ( 1 === count( $ta ) && 1 === count( $tb ) && $shared ) {
			// Only one topic word on each side: worth a look, not proof.
			$base = 65;
		} elseif ( count( $shared ) >= 2 ) {
			$w_shared = self::weight( $shared, $weights );
			$w_union  = self::weight( array_unique( array_merge( $ta, $tb ) ), $weights );
			$w_min    = min( self::weight( $ta, $weights ), self::weight( $tb, $weights ) );
			if ( $w_union > 0 && $w_min > 0 ) {
				// Blend: Jaccard is strict on long titles, overlap is fair to them.
				$base = ( 0.5 * $w_shared / $w_union + 0.5 * $w_shared / $w_min ) * 100;
			}
		}

		$keyword = false;
		$ka      = array_values( array_diff( isset( $a['keyword'] ) ? (array) $a['keyword'] : array(), $common ) );
		$kb      = array_values( array_diff( isset( $b['keyword'] ) ? (array) $b['keyword'] : array(), $common ) );
		if ( $ka && $kb ) {
			sort( $ka );
			sort( $kb );
			$k_shared = array_intersect( $ka, $kb );
			if ( $ka === $kb ) {
				$keyword = true;
				$base    = max( $base, 90 );
				$shared  = array_values( array_unique( array_merge( $shared, array_diff( $ka, self::filler_stems() ) ) ) );
			} elseif ( count( $k_shared ) >= 2 && self::jaccard( $ka, $kb ) >= 0.66 ) {
				$base   = max( $base, 70 );
				$shared = array_values( array_unique( array_merge( $shared, array_diff( $k_shared, self::filler_stems() ) ) ) );
			}
		}

		if ( $base <= 0 ) {
			return array(
				'score'   => 0,
				'shared'  => array(),
				'keyword' => false,
			);
		}

		$bonus = 0;
		if ( self::jaccard( $a['slug'], $b['slug'] ) >= 0.6 ) {
			$bonus += 5;
		}
		if ( ! empty( $a['cat'] ) && $a['cat'] === $b['cat'] ) {
			$bonus += 3;
		}
		if ( ! empty( $a['tags'] ) && ! empty( $b['tags'] ) && array_intersect( $a['tags'], $b['tags'] ) ) {
			$bonus += 2;
		}

		return array(
			'score'   => (int) min( 100, round( $base + $bonus ) ),
			'shared'  => $shared,
			'keyword' => $keyword,
		);
	}

	/**
	 * Find all pairs that score at or above the threshold.
	 *
	 * Only posts sharing at least one uncommon title word (or the same keyword) are compared,
	 * so large sites stay fast.
	 *
	 * @param array    $sigs      Post ID => signature.
	 * @param int      $threshold Minimum score.
	 * @param float    $common_at Share of posts above which a word counts as common (0 = off).
	 * @param string[] $ignored   Pair keys "minID-maxID" to skip.
	 * @return array { pairs: array[], common: string[] }
	 */
	public static function find_pairs( $sigs, $threshold, $common_at = 0.3, $ignored = array() ) {
		$total   = count( $sigs );
		$df      = array();
		$by_word = array();
		$by_kw   = array();

		foreach ( $sigs as $id => $sig ) {
			foreach ( $sig['title'] as $t ) {
				$df[ $t ]        = isset( $df[ $t ] ) ? $df[ $t ] + 1 : 1;
				$by_word[ $t ][] = $id;
			}
			if ( ! empty( $sig['keyword'] ) ) {
				$k = $sig['keyword'];
				sort( $k );
				$by_kw[ implode( ' ', $k ) ][] = $id;
			}
		}

		$common = array();
		if ( $common_at > 0 && $total >= 20 ) {
			foreach ( $df as $t => $n ) {
				if ( $n / $total > $common_at ) {
					$common[] = $t;
				}
			}
		}
		$common_set = array_flip( $common );
		$ignored    = array_flip( $ignored );

		// Category words: used in the main topic of 3+ posts ("flea market", "net worth").
		$topic_df = array();
		foreach ( $sigs as $sig ) {
			foreach ( self::topic( $sig, $common ) as $t ) {
				$topic_df[ $t ] = isset( $topic_df[ $t ] ) ? $topic_df[ $t ] + 1 : 1;
			}
		}
		$generic = array();
		foreach ( $topic_df as $t => $n ) {
			if ( $n >= 3 ) {
				$generic[] = $t;
			}
		}

		// Rarer words weigh more (inverse document frequency).
		$weights = array();
		if ( $total >= 20 ) {
			foreach ( $df as $t => $n ) {
				$weights[ $t ] = 1 + log( $total / $n );
			}
		}

		$candidates = array();
		$add_bucket = function ( $ids ) use ( &$candidates ) {
			$ids   = array_values( array_unique( $ids ) );
			$count = count( $ids );
			for ( $i = 0; $i < $count; $i++ ) {
				for ( $j = $i + 1; $j < $count; $j++ ) {
					$x = min( $ids[ $i ], $ids[ $j ] );
					$y = max( $ids[ $i ], $ids[ $j ] );
					$candidates[ $x . '-' . $y ] = true;
				}
			}
		};
		foreach ( $by_word as $t => $ids ) {
			if ( ! isset( $common_set[ $t ] ) && count( $ids ) > 1 && count( $ids ) <= 300 ) {
				$add_bucket( $ids );
			}
		}
		foreach ( $by_kw as $ids ) {
			if ( count( $ids ) > 1 ) {
				$add_bucket( $ids );
			}
		}

		$pairs = array();
		foreach ( array_keys( $candidates ) as $key ) {
			if ( isset( $ignored[ $key ] ) ) {
				continue;
			}
			list( $x, $y ) = array_map( 'intval', explode( '-', $key ) );
			$result        = self::score( $sigs[ $x ], $sigs[ $y ], $common, $weights, $generic );
			if ( $result['score'] >= $threshold ) {
				$pairs[] = array(
					'a'       => $x,
					'b'       => $y,
					'score'   => $result['score'],
					'shared'  => $result['shared'],
					'keyword' => $result['keyword'],
				);
			}
		}

		return array(
			'pairs'  => $pairs,
			'common' => $common,
		);
	}

	/**
	 * Join pairs into groups (posts connected by any pair end up together).
	 *
	 * @param array $pairs Pairs from find_pairs().
	 * @return array[] Groups { posts:int[], score:int, pairs:array[], shared:string[], keyword:bool }, strongest first.
	 */
	public static function group( $pairs ) {
		$parent = array();
		$find   = function ( $x ) use ( &$parent, &$find ) {
			if ( ! isset( $parent[ $x ] ) ) {
				$parent[ $x ] = $x;
			}
			if ( $parent[ $x ] !== $x ) {
				$parent[ $x ] = $find( $parent[ $x ] );
			}
			return $parent[ $x ];
		};
		foreach ( $pairs as $p ) {
			$ra = $find( $p['a'] );
			$rb = $find( $p['b'] );
			if ( $ra !== $rb ) {
				$parent[ $ra ] = $rb;
			}
		}

		$groups = array();
		foreach ( $pairs as $p ) {
			$root = $find( $p['a'] );
			if ( ! isset( $groups[ $root ] ) ) {
				$groups[ $root ] = array(
					'posts'   => array(),
					'score'   => 0,
					'pairs'   => array(),
					'shared'  => array(),
					'keyword' => false,
				);
			}
			$g             = &$groups[ $root ];
			$g['posts'][]  = $p['a'];
			$g['posts'][]  = $p['b'];
			$g['score']    = max( $g['score'], $p['score'] );
			$g['pairs'][]  = $p;
			$g['shared']   = array_merge( $g['shared'], $p['shared'] );
			$g['keyword']  = $g['keyword'] || $p['keyword'];
			unset( $g );
		}

		foreach ( $groups as &$g ) {
			$g['posts']  = array_values( array_unique( $g['posts'] ) );
			$g['shared'] = array_values( array_unique( $g['shared'] ) );
		}
		unset( $g );

		$groups = array_values( $groups );
		usort(
			$groups,
			function ( $x, $y ) {
				return $y['score'] - $x['score'];
			}
		);
		return $groups;
	}
}
