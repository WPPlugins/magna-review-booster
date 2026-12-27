<?php
/**
 * Database tables and data access.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own custom tables.

/**
 * Feedback and event storage.
 *
 * Direct queries are used on purpose: the data lives in the plugin's own tables,
 * changes often and is only read on admin screens or for small widgets.
 */
class Magna_RB_DB {

	/**
	 * Feedback table name.
	 *
	 * @return string
	 */
	public static function feedback_table() {
		global $wpdb;
		return $wpdb->prefix . 'magna_rb_feedback';
	}

	/**
	 * Events table name.
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'magna_rb_events';
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install();
		if ( false === get_option( Magna_RB_Settings::OPTION ) ) {
			add_option( Magna_RB_Settings::OPTION, Magna_RB_Settings::defaults() );
		}
	}

	/**
	 * Runs the installer when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'magna_rb_db_version' ) !== MAGNA_RB_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$feedback = self::feedback_table();
		$events   = self::events_table();

		dbDelta(
			"CREATE TABLE {$feedback} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			rating tinyint(1) unsigned NOT NULL DEFAULT 0,
			name varchar(100) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			message text NOT NULL,
			publish_ok tinyint(1) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'new',
			page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at),
			KEY email (email)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			type varchar(20) NOT NULL DEFAULT '',
			rating tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY type_created (type,created_at)
			) {$charset};"
		);
		update_option( 'magna_rb_db_version', MAGNA_RB_DB_VERSION, false );
	}

	/**
	 * Adds a feedback row.
	 *
	 * @param array $data Clean data.
	 * @return int New id or 0.
	 */
	public static function add_feedback( $data ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::feedback_table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'rating'     => (int) $data['rating'],
				'name'       => (string) $data['name'],
				'email'      => (string) $data['email'],
				'message'    => (string) $data['message'],
				'publish_ok' => (int) $data['publish_ok'],
				'status'     => 'new',
				'page_id'    => (int) $data['page_id'],
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Logs an anonymous event (google_click or rating).
	 *
	 * @param string $type   Event type.
	 * @param int    $rating 0-5.
	 */
	public static function add_event( $type, $rating ) {
		global $wpdb;
		$wpdb->insert(
			self::events_table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'type'       => $type,
				'rating'     => max( 0, min( 5, (int) $rating ) ),
			),
			array( '%s', '%s', '%d' )
		);
	}

	/**
	 * One feedback row.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get_feedback( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::feedback_table(), $id ), ARRAY_A );
	}

	/**
	 * Changes the status of feedback rows.
	 *
	 * @param int[]  $ids    Row ids.
	 * @param string $status new|read|testimonial|hidden.
	 * @return int Rows changed.
	 */
	public static function set_status( $ids, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'new', 'read', 'testimonial', 'hidden' ), true ) ) {
			return 0;
		}
		$count = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			if ( ! $id ) {
				continue;
			}
			$where = array( 'id' => $id );
			if ( 'testimonial' === $status ) {
				$where['publish_ok'] = 1;
			}
			$count += (int) $wpdb->update( self::feedback_table(), array( 'status' => $status ), $where, array( '%s' ), array( '%d', '%d' ) );
		}
		return $count;
	}

	/**
	 * Lists feedback for the admin table.
	 *
	 * @param array $args status, rating, search, orderby, order, per_page, page.
	 * @return array { rows: array, total: int }
	 */
	public static function query_feedback( $args ) {
		global $wpdb;
		$table    = self::feedback_table();
		$status   = 'all' === $args['status'] ? '' : (string) $args['status'];
		$rating   = (int) $args['rating'];
		$search   = (string) $args['search'];
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );
		$by_star  = 'rating' === $args['orderby'];
		$asc      = 'ASC' === strtoupper( (string) $args['order'] );

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE ( ( %s = '' AND status <> 'hidden' ) OR status = %s )
				AND ( %d = 0 OR rating = %d )
				AND ( %s = '' OR name LIKE %s OR email LIKE %s OR message LIKE %s )",
				$table,
				$status,
				$status,
				$rating,
				$rating,
				$search,
				$like,
				$like,
				$like
			)
		);

		if ( $by_star ) {
			$sort = $asc ? 'rating_asc' : 'rating_desc';
		} else {
			$sort = $asc ? 'date_asc' : 'date_desc';
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( ( %s = '' AND status <> 'hidden' ) OR status = %s )
				AND ( %d = 0 OR rating = %d )
				AND ( %s = '' OR name LIKE %s OR email LIKE %s OR message LIKE %s )
				ORDER BY
					CASE WHEN %s = 'rating_asc' THEN rating END ASC,
					CASE WHEN %s = 'rating_desc' THEN rating END DESC,
					CASE WHEN %s = 'date_asc' THEN created_at END ASC,
					created_at DESC,
					id DESC
				LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$rating,
				$rating,
				$search,
				$like,
				$like,
				$like,
				$sort,
				$sort,
				$sort,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Counts rows per status.
	 *
	 * @return array status => count
	 */
	public static function status_counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', self::feedback_table() ), ARRAY_A );
		$out  = array(
			'new'         => 0,
			'read'        => 0,
			'testimonial' => 0,
			'hidden'      => 0,
		);
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Approved testimonials for the public widget.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function testimonials( $limit ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, rating, name, message FROM %i WHERE status = 'testimonial' AND publish_ok = 1 ORDER BY created_at DESC LIMIT %d",
				self::feedback_table(),
				(int) $limit
			),
			ARRAY_A
		);
	}

	/**
	 * Stats for the last N days.
	 *
	 * @param int $days Days back.
	 * @return array
	 */
	public static function stats( $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) $days );

		$messages = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', self::feedback_table(), $since ) );
		$clicks   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'google_click' AND created_at >= %s", self::events_table(), $since ) );
		$ratings  = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT rating, COUNT(*) AS n FROM (
					SELECT rating FROM %i WHERE rating > 0 AND created_at >= %s
					UNION ALL
					SELECT rating FROM %i WHERE rating > 0 AND created_at >= %s
				) r GROUP BY rating',
				self::feedback_table(),
				$since,
				self::events_table(),
				$since
			),
			ARRAY_A
		);

		$bars  = array_fill( 1, 5, 0 );
		$sum   = 0;
		$count = 0;
		foreach ( $ratings as $row ) {
			$star = (int) $row['rating'];
			if ( $star >= 1 && $star <= 5 ) {
				$bars[ $star ] = (int) $row['n'];
				$sum          += $star * (int) $row['n'];
				$count        += (int) $row['n'];
			}
		}
		return array(
			'messages' => $messages,
			'clicks'   => $clicks,
			'ratings'  => $count,
			'average'  => $count ? round( $sum / $count, 1 ) : 0,
			'bars'     => $bars,
		);
	}

	/**
	 * Rows for one email address (privacy tools).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function by_email( $email ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC', self::feedback_table(), $email ), ARRAY_A );
	}

	/**
	 * Removes personal data from one row (privacy eraser). The rating stays for stats.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function anonymize( $id ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::feedback_table(),
			array(
				'name'       => '',
				'email'      => '',
				'message'    => '',
				'publish_ok' => 0,
				'status'     => 'hidden',
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
	}
}
