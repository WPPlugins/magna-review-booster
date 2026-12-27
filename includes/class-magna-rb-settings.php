<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the single settings option.
 */
class Magna_RB_Settings {

	const OPTION = 'magna_rb_settings';

	/**
	 * Default settings. Text defaults are translated at read time.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'business_name'       => get_bloginfo( 'name' ),
			'review_url'          => '',
			'platform'            => 'Google',
			'heading'             => __( 'How was your visit?', 'magna-review-booster' ),
			'intro'               => __( 'Thanks for choosing us. You can leave a public review, send us a private message, or both. Every message is read by a real person.', 'magna-review-booster' ),
			'thank_you'           => __( 'Thank you! Your message went straight to our team.', 'magna-review-booster' ),
			'privacy_note'        => __( 'We only use your details to read and reply to your message.', 'magna-review-booster' ),
			'ask_contact'         => 1,
			'allow_testimonials'  => 1,
			'notify'              => 1,
			'notify_email'        => get_option( 'admin_email' ),
			'style'               => 'light',
			'accent'              => '#c9a24b',
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Builds the public review URL. Accepts a full https link or a Google Place ID.
	 *
	 * @param string $raw Raw input.
	 * @return string Clean https URL or empty string.
	 */
	public static function normalize_review_url( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^ChIJ[A-Za-z0-9_\-]{10,}$/', $raw ) ) {
			return 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $raw );
		}
		$url = esc_url_raw( $raw, array( 'https' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( array( 'business_name', 'platform', 'heading' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_text_field( $input[ $key ] ), 0, 120 ) : $defaults[ $key ];
		}
		foreach ( array( 'intro', 'thank_you', 'privacy_note' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_textarea_field( $input[ $key ] ), 0, 500 ) : $defaults[ $key ];
		}
		if ( '' === $out['platform'] ) {
			$out['platform'] = 'Google';
		}
		if ( '' === $out['heading'] ) {
			$out['heading'] = $defaults['heading'];
		}

		$raw_url           = isset( $input['review_url'] ) ? $input['review_url'] : '';
		$out['review_url'] = self::normalize_review_url( $raw_url );
		if ( '' !== trim( (string) $raw_url ) && '' === $out['review_url'] ) {
			$old               = get_option( self::OPTION, array() );
			$out['review_url'] = ( is_array( $old ) && isset( $old['review_url'] ) ) ? (string) $old['review_url'] : '';
			add_settings_error( self::OPTION, 'magna_rb_review_url', __( 'The review link must start with https:// (or be a Google Place ID that starts with ChIJ). Your previous link was kept.', 'magna-review-booster' ) );
		}

		foreach ( array( 'ask_contact', 'allow_testimonials', 'notify', 'delete_on_uninstall' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$email               = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		$out['notify_email'] = is_email( $email ) ? $email : get_option( 'admin_email' );

		$out['style']  = ( isset( $input['style'] ) && 'dark' === $input['style'] ) ? 'dark' : 'light';
		$accent        = isset( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : '';
		$out['accent'] = $accent ? $accent : $defaults['accent'];

		return $out;
	}
}
