<?php
/**
 * Public review page: shortcodes, blocks, form handling and click counting.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 *
 * Every visitor sees the same two choices in the same order, whatever rating they pick:
 * the public review link and the private message form. Nothing is hidden based on the rating.
 */
class Magna_RB_Frontend {

	const MESSAGE_MAX = 2000;

	/**
	 * Number of forms printed on this request (for unique ids).
	 *
	 * @var int
	 */
	private static $instance = 0;

	/**
	 * Hooks run on init.
	 */
	public static function init() {
		wp_register_style( 'magna-rb-frontend', MAGNA_RB_URL . 'assets/css/frontend.css', array(), MAGNA_RB_VERSION );
		wp_register_script(
			'magna-rb-frontend',
			MAGNA_RB_URL . 'assets/js/frontend.js',
			array(),
			MAGNA_RB_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		add_shortcode( 'magna_review_booster', array( __CLASS__, 'shortcode_form' ) );
		add_shortcode( 'magna_review_booster_testimonials', array( __CLASS__, 'shortcode_testimonials' ) );

		register_block_type(
			MAGNA_RB_DIR . 'blocks/review-form',
			array( 'render_callback' => array( __CLASS__, 'render_form_block' ) )
		);
		register_block_type(
			MAGNA_RB_DIR . 'blocks/testimonials',
			array( 'render_callback' => array( __CLASS__, 'render_testimonials_block' ) )
		);

		add_action( 'admin_post_nopriv_magna_rb_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_magna_rb_submit', array( __CLASS__, 'handle_submit' ) );
	}

	/**
	 * REST route used to count taps on the public review button.
	 */
	public static function register_rest() {
		register_rest_route(
			'magna-review-booster/v1',
			'/click',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_click' ),
				'permission_callback' => '__return_true', // Public, anonymous counter. Rate limited below.
				'args'                => array(
					'rating' => array(
						'type'              => 'integer',
						'minimum'           => 0,
						'maximum'           => 5,
						'default'           => 0,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Counts a tap on the public review button. Stores only the time and the optional star rating.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_click( $request ) {
		if ( self::rate_limited( 'click', 20 ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 429 );
		}
		$rating = (int) $request->get_param( 'rating' );
		Magna_RB_DB::add_event( 'google_click', ( $rating >= 1 && $rating <= 5 ) ? $rating : 0 );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Simple per-visitor rate limit. The IP address is hashed and kept only in a short-lived transient.
	 *
	 * @param string $bucket Name.
	 * @param int    $max    Max hits per 10 minutes.
	 * @return bool True when over the limit.
	 */
	private static function rate_limited( $bucket, $max ) {
		$ip_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = filter_var( $ip_raw, FILTER_VALIDATE_IP ) ? $ip_raw : 'unknown';
		$key    = 'magna_rb_rl_' . $bucket . '_' . substr( wp_hash( $ip ), 0, 20 );
		$hits   = (int) get_transient( $key );
		if ( $hits >= $max ) {
			return true;
		}
		set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Enqueues the front-end stylesheet and, once per request, the accent color as inline CSS
	 * attached to it with wp_add_inline_style().
	 *
	 * @param string $accent Hex color from settings.
	 */
	private static function enqueue_style( $accent ) {
		static $done = false;
		wp_enqueue_style( 'magna-rb-frontend' );
		$accent = sanitize_hex_color( (string) $accent );
		if ( ! $done && $accent ) {
			wp_add_inline_style( 'magna-rb-frontend', '.magna-rb{--magna-rb-accent:' . $accent . ';}' );
			$done = true;
		}
	}

	/**
	 * Shortcode [magna_review_booster].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_form( $atts ) {
		$atts = shortcode_atts(
			array(
				'heading' => '',
			),
			$atts,
			'magna_review_booster'
		);
		return self::render_form( $atts );
	}

	/**
	 * Block render callback for the review form.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_form_block( $attributes ) {
		$heading = isset( $attributes['heading'] ) ? (string) $attributes['heading'] : '';
		$html    = self::render_form( array( 'heading' => $heading ) );
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * Builds the review form HTML.
	 *
	 * @param array $atts heading.
	 * @return string
	 */
	public static function render_form( $atts ) {
		/**
		 * Filters the settings used for one form, for example to show a different review link per location.
		 *
		 * @param array $settings Settings.
		 * @param array $atts     Shortcode or block attributes.
		 */
		$s               = (array) apply_filters( 'magna_rb_form_settings', Magna_RB_Settings::get(), $atts );
		$s               = array_merge( Magna_RB_Settings::get(), $s );
		$s['review_url'] = Magna_RB_Settings::normalize_review_url( $s['review_url'] );
		++self::$instance;
		$uid = 'magna-rb-' . self::$instance;

		self::enqueue_style( $s['accent'] );
		wp_enqueue_script( 'magna-rb-frontend' );

		$heading = '' !== trim( (string) $atts['heading'] ) ? $atts['heading'] : $s['heading'];

		// Read-only status flag added to the URL after the form posts. It only picks which message to show.
		$status = isset( $_GET['magna_rb'] ) ? sanitize_key( wp_unslash( $_GET['magna_rb'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own redirect.

		$privacy_url = get_privacy_policy_url();
		$platform    = $s['platform'];

		ob_start();
		?>
		<div class="magna-rb magna-rb--<?php echo esc_attr( $s['style'] ); ?>" id="<?php echo esc_attr( $uid ); ?>">
			<div class="magna-rb__card">
				<?php if ( 'sent' === $status ) : ?>
					<div class="magna-rb__done" role="status">
						<span class="magna-rb__tick" aria-hidden="true">&#10003;</span>
						<p class="magna-rb__title"><?php echo esc_html( $s['thank_you'] ); ?></p>
						<?php if ( $s['review_url'] ) : ?>
							<p class="magna-rb__sub"><?php esc_html_e( 'If you would also like to share your experience publicly, you are welcome to.', 'magna-review-booster' ); ?></p>
							<a class="magna-rb__btn magna-rb__btn--primary magna-rb__public" href="<?php echo esc_url( $s['review_url'] ); ?>" target="_blank" rel="noopener" data-magna-rb-click="<?php echo esc_url( rest_url( 'magna-review-booster/v1/click' ) ); ?>">
								<?php
								/* translators: %s: review site name, for example Google. */
								echo esc_html( sprintf( __( 'Review us on %s', 'magna-review-booster' ), $platform ) );
								?>
							</a>
						<?php endif; ?>
					</div>
				<?php else : ?>
				<form class="magna-rb__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php if ( '' !== $s['business_name'] ) : ?>
						<p class="magna-rb__kicker"><?php echo esc_html( $s['business_name'] ); ?></p>
					<?php endif; ?>
					<h2 class="magna-rb__title"><?php echo esc_html( $heading ); ?></h2>
					<?php if ( '' !== $s['intro'] ) : ?>
						<p class="magna-rb__intro"><?php echo esc_html( $s['intro'] ); ?></p>
					<?php endif; ?>

					<?php if ( in_array( $status, array( 'error', 'expired', 'busy' ), true ) ) : ?>
						<p class="magna-rb__alert" role="alert">
							<?php
							if ( 'expired' === $status ) {
								esc_html_e( 'This page timed out. Please write your message again and press send.', 'magna-review-booster' );
							} elseif ( 'busy' === $status ) {
								esc_html_e( 'Too many messages were sent from here. Please wait a few minutes and try again.', 'magna-review-booster' );
							} else {
								esc_html_e( 'Please write a short message, or pick a star rating, before sending.', 'magna-review-booster' );
							}
							?>
						</p>
					<?php endif; ?>

					<fieldset class="magna-rb__stars">
						<legend><?php esc_html_e( 'Your rating (optional)', 'magna-review-booster' ); ?></legend>
						<div class="magna-rb__stars-row">
							<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
								<input type="radio" id="<?php echo esc_attr( $uid . '-star-' . $star ); ?>" name="magna_rb_rating" value="<?php echo esc_attr( $star ); ?>">
								<label for="<?php echo esc_attr( $uid . '-star-' . $star ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %d: number of stars. */ _n( '%d star', '%d stars', $star, 'magna-review-booster' ), $star ) ); ?>">
									<span aria-hidden="true">&#9733;</span>
									<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %d: number of stars. */ _n( '%d star', '%d stars', $star, 'magna-review-booster' ), $star ) ); ?></span>
								</label>
							<?php endfor; ?>
						</div>
					</fieldset>

					<div class="magna-rb__choices">
						<?php if ( $s['review_url'] ) : ?>
							<div class="magna-rb__choice">
								<p class="magna-rb__label"><?php esc_html_e( 'Share it publicly', 'magna-review-booster' ); ?></p>
								<a class="magna-rb__btn magna-rb__btn--primary magna-rb__public" href="<?php echo esc_url( $s['review_url'] ); ?>" target="_blank" rel="noopener" data-magna-rb-click="<?php echo esc_url( rest_url( 'magna-review-booster/v1/click' ) ); ?>">
									<?php
									/* translators: %s: review site name, for example Google. */
									echo esc_html( sprintf( __( 'Review us on %s', 'magna-review-booster' ), $platform ) );
									?>
									<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'magna-review-booster' ); ?></span>
								</a>
							</div>
							<p class="magna-rb__or"><span><?php esc_html_e( 'or', 'magna-review-booster' ); ?></span></p>
						<?php elseif ( current_user_can( 'manage_options' ) ) : ?>
							<p class="magna-rb__alert">
								<?php esc_html_e( 'Only you can see this: add your public review link in Review Booster settings to show the review button here.', 'magna-review-booster' ); ?>
							</p>
						<?php endif; ?>

						<div class="magna-rb__choice">
							<p class="magna-rb__label"><?php esc_html_e( 'Send us a private message', 'magna-review-booster' ); ?></p>
							<label class="magna-rb__field-label" for="<?php echo esc_attr( $uid . '-message' ); ?>"><?php esc_html_e( 'Your message', 'magna-review-booster' ); ?></label>
							<textarea id="<?php echo esc_attr( $uid . '-message' ); ?>" name="magna_rb_message" rows="4" maxlength="<?php echo esc_attr( self::MESSAGE_MAX ); ?>"></textarea>

							<?php if ( $s['ask_contact'] ) : ?>
								<div class="magna-rb__row">
									<div>
										<label class="magna-rb__field-label" for="<?php echo esc_attr( $uid . '-name' ); ?>"><?php esc_html_e( 'Name (optional)', 'magna-review-booster' ); ?></label>
										<input type="text" id="<?php echo esc_attr( $uid . '-name' ); ?>" name="magna_rb_name" maxlength="100" autocomplete="name">
									</div>
									<div>
										<label class="magna-rb__field-label" for="<?php echo esc_attr( $uid . '-email' ); ?>"><?php esc_html_e( 'Email, if you would like a reply (optional)', 'magna-review-booster' ); ?></label>
										<input type="email" id="<?php echo esc_attr( $uid . '-email' ); ?>" name="magna_rb_email" maxlength="190" autocomplete="email">
									</div>
								</div>
							<?php endif; ?>

							<?php if ( $s['allow_testimonials'] ) : ?>
								<label class="magna-rb__check">
									<input type="checkbox" name="magna_rb_publish_ok" value="1">
									<span><?php esc_html_e( 'You may show my message and first name on your website.', 'magna-review-booster' ); ?></span>
								</label>
							<?php endif; ?>

							<div class="magna-rb__hp" aria-hidden="true">
								<label for="<?php echo esc_attr( $uid . '-website' ); ?>"><?php esc_html_e( 'Leave this field empty', 'magna-review-booster' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid . '-website' ); ?>" name="magna_rb_website" tabindex="-1" autocomplete="off">
							</div>

							<?php
							/**
							 * Prints extra fields inside the private message form.
							 *
							 * @param array $atts Shortcode or block attributes.
							 */
							do_action( 'magna_rb_form_fields', $atts );
							?>
							<input type="hidden" name="action" value="magna_rb_submit">
							<input type="hidden" name="magna_rb_page" value="<?php echo esc_attr( (string) get_queried_object_id() ); ?>">
							<?php wp_nonce_field( 'magna_rb_submit', 'magna_rb_nonce' ); ?>
							<button type="submit" class="magna-rb__btn magna-rb__btn--secondary"><?php esc_html_e( 'Send private message', 'magna-review-booster' ); ?></button>

							<?php if ( '' !== $s['privacy_note'] || $privacy_url ) : ?>
								<p class="magna-rb__fine">
									<?php echo esc_html( $s['privacy_note'] ); ?>
									<?php if ( $privacy_url ) : ?>
										<a href="<?php echo esc_url( $privacy_url ); ?>"><?php esc_html_e( 'Privacy policy', 'magna-review-booster' ); ?></a>
									<?php endif; ?>
								</p>
							<?php endif; ?>
						</div>
					</div>
				</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Handles the private message form (admin-post.php).
	 */
	public static function handle_submit() {
		$page_id = isset( $_POST['magna_rb_page'] ) ? absint( wp_unslash( $_POST['magna_rb_page'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only used to build the return URL; the nonce is checked next.
		// Go back to the page the form was on (keeps its query string, for example a location). wp_safe_redirect() limits it to this site.
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		}
		$back = remove_query_arg( 'magna_rb', $back );

		if ( ! isset( $_POST['magna_rb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['magna_rb_nonce'] ) ), 'magna_rb_submit' ) ) {
			self::redirect( $back, 'expired' );
		}

		// Honeypot: bots fill the hidden field. Pretend it worked.
		if ( ! empty( $_POST['magna_rb_website'] ) ) {
			self::redirect( $back, 'sent' );
		}

		$message = isset( $_POST['magna_rb_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['magna_rb_message'] ) ) : '';
		$message = mb_substr( trim( $message ), 0, self::MESSAGE_MAX );
		$rating  = isset( $_POST['magna_rb_rating'] ) ? absint( wp_unslash( $_POST['magna_rb_rating'] ) ) : 0;
		$rating  = ( $rating >= 1 && $rating <= 5 ) ? $rating : 0;

		if ( '' === $message && ! $rating ) {
			self::redirect( $back, 'error' );
		}
		/**
		 * Filters how many private messages one visitor (IP address) may send per 10 minutes.
		 * Raise it if customers share one in-store tablet.
		 *
		 * @param int $max Default 10.
		 */
		if ( self::rate_limited( 'form', max( 1, (int) apply_filters( 'magna_rb_rate_limit', 10 ) ) ) ) {
			self::redirect( $back, 'busy' );
		}

		$s     = Magna_RB_Settings::get();
		$name  = '';
		$email = '';
		if ( $s['ask_contact'] ) {
			$name  = isset( $_POST['magna_rb_name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['magna_rb_name'] ) ), 0, 100 ) : '';
			$email = isset( $_POST['magna_rb_email'] ) ? sanitize_email( wp_unslash( $_POST['magna_rb_email'] ) ) : '';
			$email = is_email( $email ) ? $email : '';
		}
		$publish_ok = ( $s['allow_testimonials'] && '' !== $message && ! empty( $_POST['magna_rb_publish_ok'] ) ) ? 1 : 0;

		$id = Magna_RB_DB::add_feedback(
			array(
				'rating'     => $rating,
				'name'       => $name,
				'email'      => $email,
				'message'    => $message,
				'publish_ok' => $publish_ok,
				'page_id'    => $page_id,
			)
		);

		if ( $id ) {
			self::notify( $id );
			/**
			 * Fires after a private message is saved.
			 *
			 * @param int $id Feedback id.
			 */
			do_action( 'magna_rb_feedback_received', $id );
		}
		self::redirect( $back, $id ? 'sent' : 'error' );
	}

	/**
	 * Redirects back to the review page with a status flag and exits.
	 *
	 * @param string $url    Page URL.
	 * @param string $status Status flag.
	 */
	private static function redirect( $url, $status ) {
		$url = add_query_arg( 'magna_rb', $status, $url ) . '#magna-rb-1';
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Emails the site owner about a new private message.
	 *
	 * @param int $id Feedback id.
	 */
	private static function notify( $id ) {
		$s = Magna_RB_Settings::get();
		if ( ! $s['notify'] || ! is_email( $s['notify_email'] ) ) {
			return;
		}
		$row = Magna_RB_DB::get_feedback( $id );
		if ( ! $row ) {
			return;
		}
		$stars = (int) $row['rating'] ? str_repeat( '★', (int) $row['rating'] ) . str_repeat( '☆', 5 - (int) $row['rating'] ) : __( 'No rating', 'magna-review-booster' );

		/* translators: %s: star rating, for example ★★★★☆. */
		$subject = sprintf( __( 'New private feedback (%s)', 'magna-review-booster' ), $stars );
		$lines   = array(
			/* translators: %s: star rating. */
			sprintf( __( 'Rating: %s', 'magna-review-booster' ), $stars ),
			/* translators: %s: customer name. */
			sprintf( __( 'Name: %s', 'magna-review-booster' ), '' !== $row['name'] ? $row['name'] : '-' ),
			/* translators: %s: customer email. */
			sprintf( __( 'Email: %s', 'magna-review-booster' ), '' !== $row['email'] ? $row['email'] : '-' ),
			'',
			'' !== $row['message'] ? $row['message'] : __( '(No message, rating only.)', 'magna-review-booster' ),
			'',
			/* translators: %s: link to the feedback inbox. */
			sprintf( __( 'Open your feedback inbox: %s', 'magna-review-booster' ), admin_url( 'admin.php?page=magna-review-booster-feedback' ) ),
		);
		$headers = array();
		if ( '' !== $row['email'] ) {
			$headers[] = 'Reply-To: ' . $row['email'];
		}
		wp_mail( $s['notify_email'], $subject, implode( "\n", $lines ), $headers );
	}

	/**
	 * Shortcode [magna_review_booster_testimonials count="6"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_testimonials( $atts ) {
		$atts = shortcode_atts(
			array(
				'count' => 6,
			),
			$atts,
			'magna_review_booster_testimonials'
		);
		return self::render_testimonials( (int) $atts['count'] );
	}

	/**
	 * Block render callback for testimonials.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_testimonials_block( $attributes ) {
		$count = isset( $attributes['count'] ) ? (int) $attributes['count'] : 6;
		return '<div ' . get_block_wrapper_attributes() . '>' . self::render_testimonials( $count ) . '</div>';
	}

	/**
	 * Testimonials HTML. Only shows messages the customer agreed to share and the owner approved.
	 *
	 * @param int $count Number to show (1-24).
	 * @return string
	 */
	public static function render_testimonials( $count ) {
		$count = max( 1, min( 24, $count ) );
		$rows  = Magna_RB_DB::testimonials( $count );
		$s     = Magna_RB_Settings::get();

		self::enqueue_style( $s['accent'] );

		if ( ! $rows ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="magna-rb__empty">' . esc_html__( 'Only you can see this: no testimonials yet. In Review Booster > Feedback, use "Show on site" on messages customers agreed to share.', 'magna-review-booster' ) . '</p>';
			}
			return '';
		}

		ob_start();
		?>
		<div class="magna-rb magna-rb-testimonials magna-rb--<?php echo esc_attr( $s['style'] ); ?>">
			<?php foreach ( $rows as $row ) : ?>
				<figure class="magna-rb-testimonial">
					<?php if ( (int) $row['rating'] ) : ?>
						<div class="magna-rb-testimonial__stars" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: number of stars. */ _n( '%d out of 5 stars', '%d out of 5 stars', (int) $row['rating'], 'magna-review-booster' ), (int) $row['rating'] ) ); ?>">
							<?php echo esc_html( str_repeat( '★', (int) $row['rating'] ) . str_repeat( '☆', 5 - (int) $row['rating'] ) ); ?>
						</div>
					<?php endif; ?>
					<blockquote><p><?php echo esc_html( $row['message'] ); ?></p></blockquote>
					<figcaption><?php echo esc_html( self::first_name( $row['name'] ) ); ?></figcaption>
				</figure>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * First name only, for public display.
	 *
	 * @param string $name Full name.
	 * @return string
	 */
	public static function first_name( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return __( 'A customer', 'magna-review-booster' );
		}
		$parts = preg_split( '/\s+/', $name );
		return $parts[0];
	}
}
