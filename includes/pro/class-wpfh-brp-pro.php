<?php
/**
 * Pro Features Module: Bulk AI Matching, Auto-Match on Publish, and Click Tracking Analytics.
 *
 * Excluded automatically from the WordPress.org Free ZIP build.
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_Pro {

	const ANALYTICS_OPTION = 'wpfh_brp_analytics';

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'transition_post_status', array( $this, 'maybe_auto_match_on_publish' ), 20, 3 );
		add_filter( 'wpfh_brp_click_tracking_enabled', array( $this, 'filter_click_tracking_enabled' ) );

		add_action( 'wp_ajax_wpfh_brp_track_click', array( $this, 'ajax_track_click' ) );
		add_action( 'wp_ajax_nopriv_wpfh_brp_track_click', array( $this, 'ajax_track_click' ) );

		if ( is_admin() || wp_doing_ajax() ) {
			add_action( 'wpfh_brp_admin_settings_fields', array( $this, 'render_pro_settings_fields' ) );
			add_action( 'wpfh_brp_admin_after_form', array( $this, 'render_pro_tools_panel' ) );
			add_action( 'wp_ajax_wpfh_brp_bulk_list', array( $this, 'ajax_bulk_list' ) );
			add_action( 'wp_ajax_wpfh_brp_bulk_process_one', array( $this, 'ajax_bulk_process_one' ) );
			add_action( 'wp_ajax_wpfh_brp_reset_analytics', array( $this, 'ajax_reset_analytics' ) );
		}
	}

	/**
	 * Enable frontend click tracking beacon when configured.
	 *
	 * @return bool
	 */
	public function filter_click_tracking_enabled() {
		$s = wpfh_brp_get_settings();
		return ! empty( $s['pro_track_clicks'] );
	}

	/**
	 * Automatically run BYOK AI matching when a post transitions to publish.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public function maybe_auto_match_on_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$s          = wpfh_brp_get_settings();
		$post_types = is_array( $s['post_types'] ) ? $s['post_types'] : array( 'post' );
		if ( empty( $s['pro_auto_on_publish'] ) || ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		// Respect manual assignments and existing AI cache (overwrite protection).
		$manual = get_post_meta( $post->ID, WPFH_BRP_Matcher::META_MANUAL, true );
		if ( is_array( $manual ) && ! empty( $manual ) ) {
			return;
		}

		WPFH_BRP_Matcher::run_ai_match_for_post( $post->ID, false );
	}

	/**
	 * Record click event from frontend related products box.
	 *
	 * @return void
	 */
	public function ajax_track_click() {
		check_ajax_referer( 'wpfh_brp_click', 'nonce' );

		$s = wpfh_brp_get_settings();
		if ( empty( $s['pro_track_clicks'] ) ) {
			wp_send_json_success( array( 'tracked' => false ) );
		}

		$post_id    = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( ! $post_id || ! $product_id ) {
			wp_send_json_error( array( 'message' => 'Invalid IDs.' ) );
		}

		$data = get_option( self::ANALYTICS_OPTION, array() );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$key = $post_id . ':' . $product_id;
		if ( ! isset( $data[ $key ] ) ) {
			$data[ $key ] = array(
				'post_id'    => $post_id,
				'product_id' => $product_id,
				'clicks'     => 0,
				'last_click' => '',
			);
		}
		$data[ $key ]['clicks']     = (int) $data[ $key ]['clicks'] + 1;
		$data[ $key ]['last_click'] = current_time( 'mysql' );

		update_option( self::ANALYTICS_OPTION, $data, false );
		wp_send_json_success( array( 'tracked' => true ) );
	}

	/**
	 * Render Pro toggles inside the main settings form.
	 *
	 * @param array $s Current settings.
	 * @return void
	 */
	public function render_pro_settings_fields( $s ) {
		?>
		<div class="wpfh-brp-card">
			<h2><?php esc_html_e( '4. Pro Automation & Analytics Settings', 'forgehub-blog-related-products-ai' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Auto-Match on Publish', 'forgehub-blog-related-products-ai' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpfh_brp_settings[pro_auto_on_publish]" value="1" <?php checked( $s['pro_auto_on_publish'], 1 ); ?> />
							<?php esc_html_e( 'Automatically run BYOK AI product matching when a new blog post is published (skips posts with manual assignments).', 'forgehub-blog-related-products-ai' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Click Tracking Analytics', 'forgehub-blog-related-products-ai' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="wpfh_brp_settings[pro_track_clicks]" value="1" <?php checked( $s['pro_track_clicks'], 1 ); ?> />
							<?php esc_html_e( 'Track clicks from blog related product boxes to WooCommerce products.', 'forgehub-blog-related-products-ai' ); ?>
						</label>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render Bulk AI Matcher and Click Analytics dashboard below settings form.
	 *
	 * @param array $s Current settings.
	 * @return void
	 */
	public function render_pro_tools_panel( $s ) {
		$analytics = get_option( self::ANALYTICS_OPTION, array() );
		$analytics = is_array( $analytics ) ? array_values( $analytics ) : array();
		usort(
			$analytics,
			function ( $a, $b ) {
				return (int) ( $b['clicks'] ?? 0 ) <=> (int) ( $a['clicks'] ?? 0 );
			}
		);
		$top_pairs = array_slice( $analytics, 0, 20 );
		?>
		<div class="wpfh-brp-card">
			<h2><?php esc_html_e( 'Pro Bulk AI Matcher', 'forgehub-blog-related-products-ai' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Scan all published blog posts and match them to your WooCommerce catalog using your configured BYOK AI provider.', 'forgehub-blog-related-products-ai' ); ?></p>
			<p>
				<label>
					<input type="checkbox" id="wpfh_brp_bulk_overwrite" value="1" />
					<?php esc_html_e( 'Overwrite existing AI matches (manual product assignments are always preserved)', 'forgehub-blog-related-products-ai' ); ?>
				</label>
			</p>
			<p>
				<button type="button" class="button button-primary" id="wpfh_brp_bulk_start"><?php esc_html_e( 'Start Bulk AI Matching', 'forgehub-blog-related-products-ai' ); ?></button>
			</p>
			<div id="wpfh_brp_bulk_progress" class="wpfh-brp-bulk-progress" style="display:none;">
				<div class="wpfh-brp-progress-bar"><span id="wpfh_brp_progress_fill" style="width:0%;"></span></div>
				<p id="wpfh_brp_bulk_status"></p>
				<ul id="wpfh_brp_bulk_log" class="wpfh-brp-bulk-log"></ul>
			</div>
		</div>

		<div class="wpfh-brp-card">
			<div class="wpfh-brp-ai-header">
				<h2><?php esc_html_e( 'Pro Click Analytics (Blog → Product)', 'forgehub-blog-related-products-ai' ); ?></h2>
				<button type="button" class="button" id="wpfh_brp_reset_analytics"><?php esc_html_e( 'Reset Click Data', 'forgehub-blog-related-products-ai' ); ?></button>
			</div>
			<?php if ( empty( $top_pairs ) ) : ?>
				<p class="description"><?php esc_html_e( 'No clicks recorded yet. Clicks on related product cards will appear here.', 'forgehub-blog-related-products-ai' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Blog Post', 'forgehub-blog-related-products-ai' ); ?></th>
							<th><?php esc_html_e( 'Product', 'forgehub-blog-related-products-ai' ); ?></th>
							<th><?php esc_html_e( 'Clicks', 'forgehub-blog-related-products-ai' ); ?></th>
							<th><?php esc_html_e( 'Last Click', 'forgehub-blog-related-products-ai' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $top_pairs as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( get_edit_post_link( (int) $row['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['post_id'] ) ); ?></a></td>
								<td><a href="<?php echo esc_url( get_edit_post_link( (int) $row['product_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['product_id'] ) ); ?></a></td>
								<td><strong><?php echo esc_html( (string) absint( $row['clicks'] ) ); ?></strong></td>
								<td><?php echo esc_html( (string) $row['last_click'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX: Return list of post IDs eligible for bulk AI matching.
	 *
	 * @return void
	 */
	public function ajax_bulk_list() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-blog-related-products-ai' ) ) );
		}

		$s          = wpfh_brp_get_settings();
		$post_types = is_array( $s['post_types'] ) && ! empty( $s['post_types'] ) ? $s['post_types'] : array( 'post' );
		$overwrite  = ! empty( $_POST['overwrite'] );

		$ids = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$queue = array();
		foreach ( $ids as $pid ) {
			$manual = get_post_meta( $pid, WPFH_BRP_Matcher::META_MANUAL, true );
			if ( is_array( $manual ) && ! empty( $manual ) ) {
				continue;
			}
			if ( ! $overwrite ) {
				$ai = get_post_meta( $pid, WPFH_BRP_Matcher::META_AI_IDS, true );
				if ( is_array( $ai ) && ! empty( $ai ) ) {
					continue;
				}
			}
			$queue[] = array(
				'id'    => (int) $pid,
				'title' => get_the_title( $pid ),
			);
		}

		wp_send_json_success( array( 'posts' => $queue ) );
	}

	/**
	 * AJAX: Process a single post in the bulk AI matching queue.
	 *
	 * @return void
	 */
	public function ajax_bulk_process_one() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-blog-related-products-ai' ) ) );
		}

		$post_id   = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$overwrite = ! empty( $_POST['overwrite'] );
		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post ID.', 'forgehub-blog-related-products-ai' ) ) );
		}

		$res = WPFH_BRP_Matcher::run_ai_match_for_post( $post_id, $overwrite );
		if ( ! $res['success'] ) {
			wp_send_json_error( array( 'message' => $res['error'] ) );
		}

		wp_send_json_success(
			array(
				'matched_count' => count( $res['matches'] ),
			)
		);
	}

	/**
	 * AJAX: Reset click analytics.
	 *
	 * @return void
	 */
	public function ajax_reset_analytics() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-blog-related-products-ai' ) ) );
		}
		delete_option( self::ANALYTICS_OPTION );
		wp_send_json_success( array( 'message' => __( 'Click analytics cleared.', 'forgehub-blog-related-products-ai' ) ) );
	}
}
