<?php
/**
 * Admin screens: overview, feedback inbox, settings.
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Magna_RB_Admin {

	const SLUG = 'magna-review-booster';

	/**
	 * Capability needed for every screen. Filterable so owners can let editors read feedback.
	 *
	 * @return string
	 */
	public static function cap() {
		/**
		 * Filters the capability needed to use Review Booster screens.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'magna_rb_capability', 'manage_options' );
	}

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_magna_rb_create_page', array( __CLASS__, 'create_page' ) );
		add_action( 'admin_post_magna_rb_status', array( __CLASS__, 'change_status' ) );
		add_action( 'admin_post_magna_rb_export', array( __CLASS__, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MAGNA_RB_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ) . '">' . esc_html__( 'Settings', 'magna-review-booster' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		$counts = Magna_RB_DB::status_counts();
		$new    = (int) $counts['new'];
		/**
		 * Filters the admin menu title.
		 *
		 * @param string $title Menu title.
		 */
		$title  = (string) apply_filters( 'magna_rb_menu_title', __( 'Review Booster', 'magna-review-booster' ) );
		$bubble = $new ? ' <span class="awaiting-mod count-' . $new . '"><span class="pending-count">' . number_format_i18n( $new ) . '</span></span>' : '';

		add_menu_page(
			$title,
			esc_html( $title ) . $bubble,
			self::cap(),
			self::SLUG,
			array( __CLASS__, 'page_overview' ),
			'dashicons-star-filled',
			58
		);
		add_submenu_page( self::SLUG, __( 'Overview', 'magna-review-booster' ), __( 'Overview', 'magna-review-booster' ), self::cap(), self::SLUG, array( __CLASS__, 'page_overview' ) );
		$hook = add_submenu_page( self::SLUG, __( 'Feedback', 'magna-review-booster' ), __( 'Feedback', 'magna-review-booster' ) . $bubble, self::cap(), self::SLUG . '-feedback', array( __CLASS__, 'page_feedback' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'handle_bulk' ) );
		}
		add_submenu_page( self::SLUG, __( 'Settings', 'magna-review-booster' ), __( 'Settings', 'magna-review-booster' ), 'manage_options', self::SLUG . '-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Admin CSS/JS, only on this plugin's screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'magna-rb-admin', MAGNA_RB_URL . 'assets/css/admin.css', array(), MAGNA_RB_VERSION );
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_script( 'magna-rb-qrcode', MAGNA_RB_URL . 'assets/js/vendor/qrcode.js', array(), MAGNA_RB_VERSION, true );
			wp_enqueue_script( 'magna-rb-admin', MAGNA_RB_URL . 'assets/js/admin.js', array( 'magna-rb-qrcode', 'wp-i18n' ), MAGNA_RB_VERSION, true );
			wp_set_script_translations( 'magna-rb-admin', 'magna-review-booster' );
		}
		if ( false !== strpos( $hook, self::SLUG . '-settings' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_script( 'magna-rb-settings', MAGNA_RB_URL . 'assets/js/settings.js', array( 'jquery', 'wp-color-picker' ), MAGNA_RB_VERSION, true );
		}
	}

	/**
	 * The page that holds the review form, if one was created or picked.
	 *
	 * @return WP_Post|null
	 */
	public static function review_page() {
		$id   = (int) get_option( 'magna_rb_page_id', 0 );
		$page = $id ? get_post( $id ) : null;
		if ( $page && 'trash' !== $page->post_status ) {
			return $page;
		}
		return null;
	}

	/**
	 * Creates a review page with the form block.
	 */
	public static function create_page() {
		if ( ! current_user_can( 'publish_pages' ) || ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-review-booster' ), 403 );
		}
		check_admin_referer( 'magna_rb_create_page' );
		if ( ! self::review_page() ) {
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Leave a review', 'magna-review-booster' ),
					'post_name'    => 'review',
					'post_content' => '<!-- wp:magna-review-booster/review-form /-->',
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				update_option( 'magna_rb_page_id', (int) $id, false );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&magna_rb_notice=page' ) );
		exit;
	}

	/**
	 * Changes feedback status from a row link or bulk action.
	 */
	public static function change_status() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-review-booster' ), 403 );
		}
		check_admin_referer( 'magna_rb_status' );
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$ids    = isset( $_REQUEST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['ids'] ) ) : array();
		$done   = Magna_RB_DB::set_status( $ids, $status );
		$back   = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::SLUG . '-feedback' );
		wp_safe_redirect( add_query_arg( 'magna_rb_done', $done, remove_query_arg( 'magna_rb_done', $back ) ) );
		exit;
	}

	/**
	 * Bulk actions from the feedback table (posted back to the same screen).
	 */
	public static function handle_bulk() {
		if ( ! isset( $_POST['ids'], $_POST['_wpnonce'] ) ) {
			return;
		}
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-review-booster' ), 403 );
		}
		check_admin_referer( 'bulk-magna_rb_feedback' );
		$action = '';
		foreach ( array( 'action', 'action2' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && '-1' !== $_POST[ $field ] ) {
				$action = sanitize_key( wp_unslash( $_POST[ $field ] ) );
				break;
			}
		}
		$map  = array(
			'mark_read'   => 'read',
			'show_site'   => 'testimonial',
			'hide'        => 'hidden',
			'unhide'      => 'read',
			'mark_unread' => 'new',
		);
		$done = 0;
		if ( isset( $map[ $action ] ) ) {
			$done = Magna_RB_DB::set_status( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ), $map[ $action ] );
		}
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::SLUG . '-feedback' );
		wp_safe_redirect( add_query_arg( 'magna_rb_done', $done, remove_query_arg( 'magna_rb_done', $back ) ) );
		exit;
	}

	/**
	 * Downloads all visible feedback as CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'magna-review-booster' ), 403 );
		}
		check_admin_referer( 'magna_rb_export' );
		$data = Magna_RB_DB::query_feedback(
			array(
				'status'   => 'all',
				'rating'   => 0,
				'search'   => '',
				'orderby'  => 'created_at',
				'order'    => 'DESC',
				'per_page' => 100000,
				'page'     => 1,
			)
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=review-feedback-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the CSV download.
		fputcsv( $out, array( 'date_utc', 'rating', 'name', 'email', 'message', 'may_publish', 'status' ), ',', '"', '\\' );
		foreach ( $data['rows'] as $row ) {
			$cells = array( $row['created_at'], $row['rating'], $row['name'], $row['email'], $row['message'], $row['publish_ok'], $row['status'] );
			// Stop spreadsheet formulas in customer text.
			$cells = array_map(
				function ( $cell ) {
					$cell = (string) $cell;
					return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
				},
				$cells
			);
			fputcsv( $out, $cells, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the output stream.
		exit;
	}

	/**
	 * Overview screen.
	 */
	public static function page_overview() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		$s       = Magna_RB_Settings::get();
		$stats   = Magna_RB_DB::stats( 30 );
		$counts  = Magna_RB_DB::status_counts();
		$page    = self::review_page();
		$link    = $page ? get_permalink( $page ) : '';
		$max_bar = max( 1, max( $stats['bars'] ) );
		$notice  = isset( $_GET['magna_rb_notice'] ) ? sanitize_key( wp_unslash( $_GET['magna_rb_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag.
		?>
		<div class="wrap magna-rb-admin">
			<h1><?php echo esc_html( (string) apply_filters( 'magna_rb_menu_title', __( 'Review Booster', 'magna-review-booster' ) ) ); ?></h1>
			<?php if ( 'page' === $notice && $page ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Your review page is live. Share the link or print the QR code below.', 'magna-review-booster' ); ?></p></div>
			<?php endif; ?>

			<div class="magna-rb-admin__grid">
				<div class="magna-rb-admin__main">
					<?php if ( ! $s['review_url'] || ! $page ) : ?>
						<div class="magna-rb-panel">
							<h2><?php esc_html_e( 'Get started', 'magna-review-booster' ); ?></h2>
							<ol class="magna-rb-steps">
								<li class="<?php echo $s['review_url'] ? 'is-done' : ''; ?>">
									<?php esc_html_e( 'Add your public review link (for example your Google review link).', 'magna-review-booster' ); ?>
									<?php if ( ! $s['review_url'] ) : ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ); ?>"><?php esc_html_e( 'Open settings', 'magna-review-booster' ); ?></a>
									<?php endif; ?>
								</li>
								<li class="<?php echo $page ? 'is-done' : ''; ?>">
									<?php esc_html_e( 'Create your review page, or add the "Review Booster form" block or [magna_review_booster] shortcode to any page.', 'magna-review-booster' ); ?>
								</li>
								<li><?php esc_html_e( 'Share the link or QR code with customers after their visit.', 'magna-review-booster' ); ?></li>
							</ol>
						</div>
					<?php endif; ?>

					<div class="magna-rb-panel">
						<h2><?php esc_html_e( 'Last 30 days', 'magna-review-booster' ); ?></h2>
						<div class="magna-rb-cards">
							<div class="magna-rb-stat"><span class="magna-rb-stat__num"><?php echo esc_html( $stats['ratings'] ? number_format_i18n( $stats['average'], 1 ) : '-' ); ?></span><span class="magna-rb-stat__label"><?php esc_html_e( 'Average rating', 'magna-review-booster' ); ?></span></div>
							<div class="magna-rb-stat"><span class="magna-rb-stat__num"><?php echo esc_html( number_format_i18n( $stats['ratings'] ) ); ?></span><span class="magna-rb-stat__label"><?php esc_html_e( 'Ratings', 'magna-review-booster' ); ?></span></div>
							<div class="magna-rb-stat"><span class="magna-rb-stat__num"><?php echo esc_html( number_format_i18n( $stats['clicks'] ) ); ?></span><span class="magna-rb-stat__label"><?php esc_html_e( 'Public review taps', 'magna-review-booster' ); ?></span></div>
							<div class="magna-rb-stat"><span class="magna-rb-stat__num"><?php echo esc_html( number_format_i18n( $stats['messages'] ) ); ?></span><span class="magna-rb-stat__label"><?php esc_html_e( 'Private messages', 'magna-review-booster' ); ?></span></div>
						</div>
						<div class="magna-rb-bars">
							<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
								<div class="magna-rb-bar">
									<span class="magna-rb-bar__label"><?php echo esc_html( $star ); ?> &#9733;</span>
									<progress class="magna-rb-bar__track" max="<?php echo esc_attr( (string) $max_bar ); ?>" value="<?php echo esc_attr( (string) (int) $stats['bars'][ $star ] ); ?>" aria-hidden="true"></progress>
									<span class="magna-rb-bar__count"><?php echo esc_html( number_format_i18n( $stats['bars'][ $star ] ) ); ?></span>
								</div>
							<?php endfor; ?>
						</div>
						<p>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-feedback' ) ); ?>">
								<?php
								/* translators: %s: number of unread messages. */
								echo esc_html( sprintf( _n( 'Open feedback (%s new)', 'Open feedback (%s new)', (int) $counts['new'], 'magna-review-booster' ), number_format_i18n( (int) $counts['new'] ) ) );
								?>
							</a>
						</p>
					</div>

					<div class="magna-rb-panel">
						<h2><?php esc_html_e( 'Share your review page', 'magna-review-booster' ); ?></h2>
						<?php if ( $page ) : ?>
							<div class="magna-rb-share">
								<div class="magna-rb-share__qr" id="magna-rb-qr" data-url="<?php echo esc_url( $link ); ?>" data-name="<?php echo esc_attr( $s['business_name'] ); ?>"></div>
								<div class="magna-rb-share__info">
									<label for="magna-rb-link"><strong><?php esc_html_e( 'Review page link', 'magna-review-booster' ); ?></strong></label>
									<input type="text" readonly id="magna-rb-link" class="large-text code" value="<?php echo esc_url( $link ); ?>">
									<p>
										<button type="button" class="button" id="magna-rb-copy"><?php esc_html_e( 'Copy link', 'magna-review-booster' ); ?></button>
										<button type="button" class="button" id="magna-rb-download"><?php esc_html_e( 'Download QR code', 'magna-review-booster' ); ?></button>
										<button type="button" class="button" id="magna-rb-print"><?php esc_html_e( 'Print a counter card', 'magna-review-booster' ); ?></button>
										<a class="button-link" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'magna-review-booster' ); ?></a>
									</p>
									<p class="description"><?php esc_html_e( 'Put the QR code by your register, on receipts or table cards, or send the link in your follow-up emails. Ask every customer the same way and never offer a reward for a review.', 'magna-review-booster' ); ?></p>
								</div>
							</div>
							<div class="magna-rb-print-card" id="magna-rb-print-card" aria-hidden="true">
								<p class="magna-rb-print-card__title"><?php esc_html_e( 'How was your visit?', 'magna-review-booster' ); ?></p>
								<?php if ( '' !== $s['business_name'] ) : ?>
									<p class="magna-rb-print-card__name"><?php echo esc_html( $s['business_name'] ); ?></p>
								<?php endif; ?>
								<div class="magna-rb-print-card__qr" id="magna-rb-print-qr"></div>
								<p class="magna-rb-print-card__text"><?php esc_html_e( 'Scan to leave a review or send us a private message.', 'magna-review-booster' ); ?></p>
								<p class="magna-rb-print-card__url"><?php echo esc_html( $link ); ?></p>
							</div>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="magna_rb_create_page">
								<?php wp_nonce_field( 'magna_rb_create_page' ); ?>
								<p><?php esc_html_e( 'Create a page called "Leave a review" with the review form on it. You can edit or move it like any other page.', 'magna-review-booster' ); ?></p>
								<?php submit_button( __( 'Create my review page', 'magna-review-booster' ), 'primary', 'submit', false ); ?>
							</form>
						<?php endif; ?>
					</div>
					<?php
					/**
					 * Fires after the built-in panels on the overview screen.
					 *
					 * @param array $stats 30-day stats.
					 */
					do_action( 'magna_rb_overview_after', $stats );
					?>
				</div>

				<div class="magna-rb-admin__side">
					<div class="magna-rb-panel">
						<h2><?php esc_html_e( 'Fair by design', 'magna-review-booster' ); ?></h2>
						<p><?php esc_html_e( 'Every customer sees the same choices, whatever rating they pick: leave a public review, send you a private message, or both. Nothing is hidden from unhappy customers, which keeps you in line with Google review policy and the FTC rule on consumer reviews.', 'magna-review-booster' ); ?></p>
					</div>
					<?php
					/**
					 * Filters whether the Pro information box is shown. Pro and white-label setups turn it off.
					 *
					 * @param bool $show Show the box.
					 */
					if ( apply_filters( 'magna_rb_show_pro_box', true ) ) :
						?>
					<div class="magna-rb-panel magna-rb-pro">
						<h2><?php esc_html_e( 'Review Booster Pro', 'magna-review-booster' ); ?></h2>
						<p><?php esc_html_e( 'Pro is a separate plugin for businesses that want to ask more customers with less effort:', 'magna-review-booster' ); ?></p>
						<ul>
							<li><?php esc_html_e( 'Automatic review request emails after WooCommerce orders', 'magna-review-booster' ); ?></li>
							<li><?php esc_html_e( 'Several locations, each with its own review link', 'magna-review-booster' ); ?></li>
							<li><?php esc_html_e( 'Printable table tents and posters', 'magna-review-booster' ); ?></li>
							<li><?php esc_html_e( 'Weekly feedback summary by email', 'magna-review-booster' ); ?></li>
						</ul>
						<p><a href="https://magnawebworks.com/plugins/review-booster/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about Pro', 'magna-review-booster' ); ?><span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'magna-review-booster' ); ?></span></a></p>
						<p class="description"><?php esc_html_e( 'Everything in this free plugin keeps working without Pro.', 'magna-review-booster' ); ?></p>
					</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Feedback inbox.
	 */
	public static function page_feedback() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		require_once MAGNA_RB_DIR . 'includes/class-magna-rb-list-table.php';
		$table = new Magna_RB_List_Table();
		$table->prepare_items();
		$done = isset( $_GET['magna_rb_done'] ) ? absint( wp_unslash( $_GET['magna_rb_done'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only counter.
		?>
		<div class="wrap magna-rb-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Feedback', 'magna-review-booster' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=magna_rb_export' ), 'magna_rb_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'magna-review-booster' ); ?></a>
			<hr class="wp-header-end">
			<?php if ( null !== $done ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %s: number of messages updated. */
					echo esc_html( sprintf( _n( '%s message updated.', '%s messages updated.', $done, 'magna-review-booster' ), number_format_i18n( $done ) ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG . '-feedback' ); ?>">
				<?php
				$table->search_box( __( 'Search feedback', 'magna-review-booster' ), 'magna-rb-search' );
				?>
			</form>
			<form method="post">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Registers settings with the Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'magna_rb',
			Magna_RB_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Magna_RB_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);

		$page = self::SLUG . '-settings';
		add_settings_section( 'magna_rb_business', __( 'Your business', 'magna-review-booster' ), '__return_false', $page );
		add_settings_section( 'magna_rb_page', __( 'Review page wording', 'magna-review-booster' ), '__return_false', $page );
		add_settings_section( 'magna_rb_private', __( 'Private messages', 'magna-review-booster' ), '__return_false', $page );
		add_settings_section( 'magna_rb_look', __( 'Look and data', 'magna-review-booster' ), '__return_false', $page );

		$fields = array(
			array( 'business_name', __( 'Business name', 'magna-review-booster' ), 'text', 'magna_rb_business', '' ),
			array( 'review_url', __( 'Public review link', 'magna-review-booster' ), 'url', 'magna_rb_business', __( 'Paste your Google review link (in Google Business Profile, choose "Ask for reviews" and copy the link) or your Google Place ID. Any https link works, for example Facebook or Tripadvisor.', 'magna-review-booster' ) ),
			array( 'platform', __( 'Review site name', 'magna-review-booster' ), 'text', 'magna_rb_business', __( 'Shown on the button, for example "Review us on Google".', 'magna-review-booster' ) ),
			array( 'heading', __( 'Heading', 'magna-review-booster' ), 'text', 'magna_rb_page', '' ),
			array( 'intro', __( 'Intro text', 'magna-review-booster' ), 'textarea', 'magna_rb_page', __( 'Keep it neutral. Ask for honest feedback, not for good reviews.', 'magna-review-booster' ) ),
			array( 'thank_you', __( 'Thank-you message', 'magna-review-booster' ), 'textarea', 'magna_rb_page', '' ),
			array( 'ask_contact', __( 'Ask for name and email', 'magna-review-booster' ), 'checkbox', 'magna_rb_private', __( 'Both are always optional for the customer.', 'magna-review-booster' ) ),
			array( 'allow_testimonials', __( 'Testimonials', 'magna-review-booster' ), 'checkbox', 'magna_rb_private', __( 'Let customers tick a box that allows you to show their message and first name on your site. You still choose which ones to show.', 'magna-review-booster' ) ),
			array( 'privacy_note', __( 'Privacy note', 'magna-review-booster' ), 'textarea', 'magna_rb_private', __( 'Shown under the form, with a link to your privacy policy page if you have one.', 'magna-review-booster' ) ),
			array( 'notify', __( 'Email me new messages', 'magna-review-booster' ), 'checkbox', 'magna_rb_private', '' ),
			array( 'notify_email', __( 'Send emails to', 'magna-review-booster' ), 'email', 'magna_rb_private', '' ),
			array( 'style', __( 'Style', 'magna-review-booster' ), 'style', 'magna_rb_look', '' ),
			array( 'accent', __( 'Accent color', 'magna-review-booster' ), 'color', 'magna_rb_look', '' ),
			array( 'delete_on_uninstall', __( 'Remove data on delete', 'magna-review-booster' ), 'checkbox', 'magna_rb_look', __( 'Delete all feedback and settings when the plugin is deleted. Leave this off to keep your feedback if you reinstall.', 'magna-review-booster' ) ),
		);
		foreach ( $fields as $field ) {
			add_settings_field(
				'magna_rb_' . $field[0],
				$field[1],
				array( __CLASS__, 'field' ),
				$page,
				$field[3],
				array(
					'key'       => $field[0],
					'type'      => $field[2],
					'help'      => $field[4],
					'label_for' => 'checkbox' === $field[2] || 'style' === $field[2] ? '' : 'magna_rb_' . $field[0],
				)
			);
		}
	}

	/**
	 * Renders one settings field.
	 *
	 * @param array $args key, type, help.
	 */
	public static function field( $args ) {
		$s     = Magna_RB_Settings::get();
		$key   = $args['key'];
		$name  = Magna_RB_Settings::OPTION . '[' . $key . ']';
		$id    = 'magna_rb_' . $key;
		$value = isset( $s[ $key ] ) ? $s[ $key ] : '';

		switch ( $args['type'] ) {
			case 'textarea':
				printf( '<textarea class="large-text" rows="3" id="%1$s" name="%2$s">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( 1, (int) $value, false ),
					esc_html( $args['help'] )
				);
				return;
			case 'style':
				foreach ( array(
					'light' => __( 'Light card', 'magna-review-booster' ),
					'dark'  => __( 'Dark card', 'magna-review-booster' ),
				) as $opt => $label ) {
					printf( '<label class="magna-rb-radio"><input type="radio" name="%1$s" value="%2$s" %3$s> %4$s</label> ', esc_attr( $name ), esc_attr( $opt ), checked( $value, $opt, false ), esc_html( $label ) );
				}
				break;
			case 'color':
				printf( '<input type="text" class="magna-rb-color" id="%1$s" name="%2$s" value="%3$s" data-default-color="#c9a24b">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'url':
				printf( '<input type="text" class="large-text code" id="%1$s" name="%2$s" value="%3$s" placeholder="https://g.page/r/...">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			case 'email':
				printf( '<input type="email" class="regular-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				break;
			default:
				printf( '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
		if ( '' !== $args['help'] ) {
			echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
		}
	}

	/**
	 * Settings screen.
	 */
	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap magna-rb-admin">
			<h1><?php esc_html_e( 'Review Booster settings', 'magna-review-booster' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'magna_rb' );
				do_settings_sections( self::SLUG . '-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
