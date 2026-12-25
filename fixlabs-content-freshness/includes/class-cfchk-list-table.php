<?php
/**
 * Freshness list table.
 *
 * @package FixLabs_Content_Freshness
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists posts by freshness.
 */
class CFCHK_List_Table extends WP_List_Table {

	/**
	 * Allowed status filters.
	 *
	 * @var string[]
	 */
	private $statuses = array( 'all', 'stale', 'ageing', 'fresh', 'years' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cfchk_post',
				'plural'   => 'cfchk_posts',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current status filter.
	 *
	 * @return string
	 */
	public function current_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter.
		$status = isset( $_GET['cfchk_status'] ) ? sanitize_key( wp_unslash( $_GET['cfchk_status'] ) ) : 'stale';
		return in_array( $status, $this->statuses, true ) ? $status : 'stale';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array();
		if ( $this->get_bulk_actions() ) {
			$columns['cb'] = '<input type="checkbox" />';
		}
		$columns = array_merge(
			$columns,
			array(
			'title'     => __( 'Title', 'fixlabs-content-freshness' ),
			'status'    => __( 'Freshness', 'fixlabs-content-freshness' ),
			'updated'   => __( 'Last updated or reviewed', 'fixlabs-content-freshness' ),
			'old_years' => __( 'Outdated years', 'fixlabs-content-freshness' ),
			'actions'   => __( 'Action', 'fixlabs-content-freshness' ),
			)
		);

		/**
		 * Filters the freshness list columns.
		 *
		 * @param array $columns Column key => label.
		 */
		return (array) apply_filters( 'cfchk_list_columns', $columns );
	}

	/**
	 * Bulk actions (added by add-ons).
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		/**
		 * Filters bulk actions on the freshness list.
		 *
		 * @param array $actions Action key => label.
		 */
		return (array) apply_filters( 'cfchk_bulk_actions', array() );
	}

	/**
	 * Checkbox column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_cb( $post ) {
		return sprintf( '<input type="checkbox" name="post[]" value="%d" />', (int) $post->ID );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		/**
		 * Filters sortable columns on the freshness list.
		 *
		 * @param array $columns Sortable columns.
		 */
		return (array) apply_filters( 'cfchk_sortable_columns', array( 'updated' => array( 'updated', false ) ) );
	}

	/**
	 * Status links above the table.
	 *
	 * @return array
	 */
	protected function get_views() {
		$labels  = array(
			'stale'  => __( 'Stale', 'fixlabs-content-freshness' ),
			'ageing' => __( 'Ageing', 'fixlabs-content-freshness' ),
			'years'  => __( 'Outdated years', 'fixlabs-content-freshness' ),
			'fresh'  => __( 'Fresh', 'fixlabs-content-freshness' ),
			'all'    => __( 'All', 'fixlabs-content-freshness' ),
		);
		$current = $this->current_status();
		$views   = array();
		foreach ( $labels as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page'         => 'cfchk',
					'cfchk_status' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( CFCHK_Scanner::count( $key ) ) )
			);
		}
		return $views;
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = 20;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only sorting.
		$order = ( isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ) ? 'DESC' : 'ASC';
		// phpcs:enable

		$query = new WP_Query(
			CFCHK_Scanner::query_args(
				$this->current_status(),
				array(
					'posts_per_page' => $per_page,
					'paged'          => $this->get_pagenum(),
					'order'          => $order,
				)
			)
		);

		$this->items           = $query->posts;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Message when empty.
	 */
	public function no_items() {
		if ( 'stale' === $this->current_status() ) {
			esc_html_e( 'No stale posts. Your content is in good shape.', 'fixlabs-content-freshness' );
		} else {
			esc_html_e( 'No posts found.', 'fixlabs-content-freshness' );
		}
	}

	/**
	 * Title column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_title( $post ) {
		$title = _draft_or_post_title( $post );
		$edit  = get_edit_post_link( $post->ID );
		$out   = $edit
			? sprintf( '<strong><a class="row-title" href="%1$s">%2$s</a></strong>', esc_url( $edit ), esc_html( $title ) )
			: sprintf( '<strong>%s</strong>', esc_html( $title ) );

		$actions = array(
			'view' => sprintf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( get_permalink( $post ) ), esc_html__( 'View', 'fixlabs-content-freshness' ) ),
		);
		$type    = get_post_type_object( $post->post_type );
		if ( $type && count( CFCHK_Settings::post_types() ) > 1 ) {
			$out .= ' <span class="cfchk-type">' . esc_html( $type->labels->singular_name ) . '</span>';
		}
		return $out . $this->row_actions( $actions );
	}

	/**
	 * Status column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_status( $post ) {
		return CFCHK_Admin::badge( get_post_meta( $post->ID, CFCHK_Scanner::META_FRESH, true ), $post->ID );
	}

	/**
	 * Last updated column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_updated( $post ) {
		$fresh = get_post_meta( $post->ID, CFCHK_Scanner::META_FRESH, true );
		if ( ! $fresh ) {
			return '&mdash;';
		}
		$ts = strtotime( $fresh . ' UTC' );
		return sprintf(
			'%1$s<br><span class="description">%2$s</span>',
			esc_html( CFCHK_Admin::age_text( $fresh ) ),
			esc_html( wp_date( get_option( 'date_format' ), $ts ) )
		);
	}

	/**
	 * Outdated years column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_old_years( $post ) {
		$years = get_post_meta( $post->ID, CFCHK_Scanner::META_YEARS, true );
		if ( ! $years ) {
			return '&mdash;';
		}
		$hits = get_post_meta( $post->ID, CFCHK_Scanner::META_HITS, true );
		$hits = is_array( $hits ) ? $hits : array();
		$out  = '';
		foreach ( explode( ',', $years ) as $year ) {
			$out .= '<div class="cfchk-hit"><span class="cfchk-year">' . esc_html( $year ) . '</span>';
			if ( ! empty( $hits[ $year ] ) && CFCHK_Scanner::IN_TITLE === $hits[ $year ] ) {
				$out .= ' <span class="cfchk-phrase cfchk-phrase--title">' . esc_html__( 'in title', 'fixlabs-content-freshness' ) . '</span>';
			} elseif ( ! empty( $hits[ $year ] ) ) {
				$out .= ' <span class="cfchk-phrase">&ldquo;' . esc_html( $hits[ $year ] ) . '&rdquo;</span>';
			}
			$out .= '</div>';
		}
		return $out;
	}

	/**
	 * Action column.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected function column_actions( $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		return sprintf(
			'<a class="button button-small" href="%1$s">%2$s</a> <a class="button button-small" href="%3$s">%4$s</a>',
			esc_url( get_edit_post_link( $post->ID ) ),
			esc_html__( 'Update', 'fixlabs-content-freshness' ),
			esc_url( CFCHK_Admin::review_url( $post->ID ) ),
			esc_html__( 'Mark reviewed', 'fixlabs-content-freshness' )
		);
	}

	/**
	 * Fallback column.
	 *
	 * @param WP_Post $item        Post.
	 * @param string  $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		/**
		 * Filters the output of an add-on column. Return escaped HTML.
		 *
		 * @param string  $value       Output.
		 * @param string  $column_name Column key.
		 * @param WP_Post $item        Post.
		 */
		return (string) apply_filters( 'cfchk_list_column_value', '', $column_name, $item );
	}
}
