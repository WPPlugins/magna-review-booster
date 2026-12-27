<?php
/**
 * Feedback inbox table.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists private messages and ratings.
 */
class Magna_RB_List_Table extends WP_List_Table {

	/**
	 * Current status view.
	 *
	 * @var string
	 */
	private $view = 'all';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'magna_rb_message',
				'plural'   => 'magna_rb_feedback',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'message'    => __( 'Message', 'magna-review-booster' ),
			'rating'     => __( 'Rating', 'magna-review-booster' ),
			'customer'   => __( 'Customer', 'magna-review-booster' ),
			'status'     => __( 'Status', 'magna-review-booster' ),
			'created_at' => __( 'Received', 'magna-review-booster' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'rating'     => array( 'rating', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts        = Magna_RB_DB::status_counts();
		$labels        = array(
			'all'         => __( 'All', 'magna-review-booster' ),
			'new'         => __( 'New', 'magna-review-booster' ),
			'read'        => __( 'Read', 'magna-review-booster' ),
			'testimonial' => __( 'On your site', 'magna-review-booster' ),
			'hidden'      => __( 'Hidden', 'magna-review-booster' ),
		);
		$counts['all'] = $counts['new'] + $counts['read'] + $counts['testimonial'];
		$views         = array();
		foreach ( $labels as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page'   => Magna_RB_Admin::SLUG . '-feedback',
					'status' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$this->view === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $key ] ) )
			);
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		if ( 'hidden' === $this->view ) {
			return array( 'unhide' => __( 'Unhide', 'magna-review-booster' ) );
		}
		return array(
			'mark_read'   => __( 'Mark as read', 'magna-review-booster' ),
			'mark_unread' => __( 'Mark as new', 'magna-review-booster' ),
			'show_site'   => __( 'Show on site (only if the customer agreed)', 'magna-review-booster' ),
			'hide'        => __( 'Hide', 'magna-review-booster' ),
		);
	}

	/**
	 * Loads rows.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters and sorting.
		$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$this->view = in_array( $status, array( 'all', 'new', 'read', 'testimonial', 'hidden' ), true ) ? $status : 'all';
		$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$orderby    = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		$order      = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable

		$per_page = 20;
		$result   = Magna_RB_DB::query_feedback(
			array(
				'status'   => $this->view,
				'rating'   => 0,
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'message' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d">', (int) $item['id'] );
	}

	/**
	 * Message column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_message( $item ) {
		$text = '' !== $item['message'] ? $item['message'] : __( '(Rating only, no message)', 'magna-review-booster' );
		$html = '<div class="magna-rb-msg' . ( 'new' === $item['status'] ? ' is-new' : '' ) . '">' . nl2br( esc_html( $text ) ) . '</div>';
		if ( (int) $item['publish_ok'] ) {
			$html .= '<p class="magna-rb-consent">' . esc_html__( 'Customer agreed to be shown on your site.', 'magna-review-booster' ) . '</p>';
		}

		$actions = array();
		if ( 'hidden' === $item['status'] ) {
			$actions['unhide'] = $this->status_link( $item, 'read', __( 'Unhide', 'magna-review-booster' ) );
		} else {
			if ( 'new' === $item['status'] ) {
				$actions['read'] = $this->status_link( $item, 'read', __( 'Mark as read', 'magna-review-booster' ) );
			}
			if ( (int) $item['publish_ok'] && 'testimonial' !== $item['status'] ) {
				$actions['show'] = $this->status_link( $item, 'testimonial', __( 'Show on site', 'magna-review-booster' ) );
			}
			if ( 'testimonial' === $item['status'] ) {
				$actions['unshow'] = $this->status_link( $item, 'read', __( 'Remove from site', 'magna-review-booster' ) );
			}
			if ( '' !== $item['email'] ) {
				$actions['reply'] = '<a href="' . esc_url( 'mailto:' . antispambot( $item['email'] ) ) . '">' . esc_html__( 'Reply by email', 'magna-review-booster' ) . '</a>';
			}
			$actions['hide'] = $this->status_link( $item, 'hidden', __( 'Hide', 'magna-review-booster' ) );
		}
		return $html . $this->row_actions( $actions );
	}

	/**
	 * Row action link.
	 *
	 * @param array  $item   Row.
	 * @param string $status New status.
	 * @param string $label  Link text.
	 * @return string
	 */
	private function status_link( $item, $status, $label ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'magna_rb_status',
					'status' => $status,
					'ids[]'  => (int) $item['id'],
				),
				admin_url( 'admin-post.php' )
			),
			'magna_rb_status'
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Rating column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_rating( $item ) {
		$rating = (int) $item['rating'];
		if ( ! $rating ) {
			return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'No rating', 'magna-review-booster' ) . '</span>';
		}
		/* translators: %d: number of stars. */
		$label = sprintf( _n( '%d out of 5 stars', '%d out of 5 stars', $rating, 'magna-review-booster' ), $rating );
		return '<span class="magna-rb-stars magna-rb-stars--' . $rating . '" role="img" aria-label="' . esc_attr( $label ) . '">' . esc_html( str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) ) . '</span>';
	}

	/**
	 * Customer column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_customer( $item ) {
		$out = '' !== $item['name'] ? '<strong>' . esc_html( $item['name'] ) . '</strong>' : '<span class="description">' . esc_html__( 'Anonymous', 'magna-review-booster' ) . '</span>';
		if ( '' !== $item['email'] ) {
			$out .= '<br><a href="' . esc_url( 'mailto:' . antispambot( $item['email'] ) ) . '">' . esc_html( antispambot( $item['email'] ) ) . '</a>';
		}
		return $out;
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = array(
			'new'         => __( 'New', 'magna-review-booster' ),
			'read'        => __( 'Read', 'magna-review-booster' ),
			'testimonial' => __( 'On your site', 'magna-review-booster' ),
			'hidden'      => __( 'Hidden', 'magna-review-booster' ),
		);
		$key    = isset( $labels[ $item['status'] ] ) ? $item['status'] : 'read';
		return '<span class="magna-rb-pill magna-rb-pill--' . esc_attr( $key ) . '">' . esc_html( $labels[ $key ] ) . '</span>';
	}

	/**
	 * Date column (stored in UTC, shown in the site's time zone).
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$time = strtotime( $item['created_at'] . ' UTC' );
		return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) );
	}

	/**
	 * Fallback column.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}

	/**
	 * Empty table text.
	 */
	public function no_items() {
		esc_html_e( 'No feedback yet. Share your review page link or QR code to start collecting it.', 'magna-review-booster' );
	}
}
