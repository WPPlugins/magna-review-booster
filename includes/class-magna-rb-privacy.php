<?php
/**
 * WordPress privacy tools: policy text, personal data exporter and eraser.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy integration.
 */
class Magna_RB_Privacy {

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you send us a private message from our review page, we store your star rating, your message and, if you give them, your name and email address. We use them only to read and reply to your message. If you tick the box that allows it, we may show your message with your first name on our website.', 'magna-review-booster' ) . '</p>'
			. '<p>' . esc_html__( 'When you tap the button to leave a public review, we count the tap and the star rating you picked, if any. We do not store your IP address or any other details with that count. The public review site (for example Google) has its own privacy policy.', 'magna-review-booster' ) . '</p>';
		wp_add_privacy_policy_content( 'Magna Review Booster', wp_kses_post( $text ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['magna-review-booster'] = array(
			'exporter_friendly_name' => __( 'Review Booster feedback', 'magna-review-booster' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['magna-review-booster'] = array(
			'eraser_friendly_name' => __( 'Review Booster feedback', 'magna-review-booster' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports feedback for one email address.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function export( $email ) {
		$items = array();
		foreach ( Magna_RB_DB::by_email( $email ) as $row ) {
			$items[] = array(
				'group_id'    => 'magna-review-booster',
				'group_label' => __( 'Review feedback', 'magna-review-booster' ),
				'item_id'     => 'magna-rb-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'magna-review-booster' ),
						'value' => $row['created_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Rating', 'magna-review-booster' ),
						'value' => (string) $row['rating'],
					),
					array(
						'name'  => __( 'Name', 'magna-review-booster' ),
						'value' => $row['name'],
					),
					array(
						'name'  => __( 'Message', 'magna-review-booster' ),
						'value' => $row['message'],
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erases feedback for one email address.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function erase( $email ) {
		$removed = false;
		foreach ( Magna_RB_DB::by_email( $email ) as $row ) {
			$removed = Magna_RB_DB::anonymize( (int) $row['id'] ) || $removed;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
