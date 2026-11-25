<?php
/**
 * Post Editor Meta Box: Manual product picker + Single-post BYOK AI Matcher.
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_Metabox {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post', array( $this, 'save_metabox' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpfh_brp_match_single', array( $this, 'ajax_match_single' ) );
		add_action( 'wp_ajax_wpfh_brp_clear_ai', array( $this, 'ajax_clear_ai' ) );
	}

	/**
	 * Register meta box on enabled post types.
	 *
	 * @return void
	 */
	public function register_metabox() {
		$settings   = wpfh_brp_get_settings();
		$post_types = is_array( $settings['post_types'] ) && ! empty( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );

		foreach ( $post_types as $pt ) {
			add_meta_box(
				'wpfh_brp_metabox',
				__( 'ForgeHub Related Products AI', 'forgehub-blog-related-products-ai' ),
				array( $this, 'render_metabox' ),
				sanitize_key( $pt ),
				'normal',
				'default'
			);
		}
	}

	/**
	 * Enqueue admin CSS/JS on post editor screens.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$css = WPFH_BRP_PATH . 'assets/css/admin.css';
		$js  = WPFH_BRP_PATH . 'assets/js/admin.js';

		wp_enqueue_style(
			'wpfh-brp-admin',
			WPFH_BRP_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : WPFH_BRP_VERSION
		);

		wp_enqueue_script(
			'wpfh-brp-admin',
			WPFH_BRP_URL . 'assets/js/admin.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : WPFH_BRP_VERSION,
			true
		);

		wp_localize_script(
			'wpfh-brp-admin',
			'wpfhBrpAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpfh_brp_admin_nonce' ),
				'i18n'    => array(
					'matching'   => __( 'Matching products with AI...', 'forgehub-blog-related-products-ai' ),
					'clearing'   => __( 'Clearing AI cache...', 'forgehub-blog-related-products-ai' ),
					'noMatches'  => __( 'AI found no closely relevant products for this post. The box will remain hidden unless manual products are selected.', 'forgehub-blog-related-products-ai' ),
					'remove'     => __( 'Remove', 'forgehub-blog-related-products-ai' ),
					'moveUp'     => __( 'Up', 'forgehub-blog-related-products-ai' ),
					'moveDown'   => __( 'Down', 'forgehub-blog-related-products-ai' ),
					'netError'   => __( 'Network error. Please try again.', 'forgehub-blog-related-products-ai' ),
				),
			)
		);
	}

	/**
	 * Render meta box content.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public function render_metabox( $post ) {
		wp_nonce_field( 'wpfh_brp_save_metabox', 'wpfh_brp_metabox_nonce' );

		if ( ! WPFH_BRP_Matcher::has_woocommerce() ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is required to assign or match products.', 'forgehub-blog-related-products-ai' ) . '</p>';
			return;
		}

		$mode         = get_post_meta( $post->ID, WPFH_BRP_Matcher::META_MODE, true );
		$mode         = in_array( $mode, array( 'auto', 'manual_only', 'hide' ), true ) ? $mode : 'auto';
		$custom_title = (string) get_post_meta( $post->ID, WPFH_BRP_Matcher::META_TITLE, true );
		$manual_ids   = get_post_meta( $post->ID, WPFH_BRP_Matcher::META_MANUAL, true );
		$manual_ids   = is_array( $manual_ids ) ? array_map( 'absint', $manual_ids ) : array();
		$ai_ids       = get_post_meta( $post->ID, WPFH_BRP_Matcher::META_AI_IDS, true );
		$ai_ids       = is_array( $ai_ids ) ? array_map( 'absint', $ai_ids ) : array();
		$ai_reasons   = get_post_meta( $post->ID, WPFH_BRP_Matcher::META_AI_REASONS, true );
		$ai_reasons   = is_array( $ai_reasons ) ? $ai_reasons : array();
		$ai_updated   = (string) get_post_meta( $post->ID, WPFH_BRP_Matcher::META_AI_UPDATED, true );

		$catalog      = WPFH_BRP_Matcher::get_product_catalog();
		$product_map  = array();
		foreach ( $catalog as $item ) {
			$product_map[ (int) $item['id'] ] = $item['title'];
		}
		?>
		<div class="wpfh-brp-metabox-wrap" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
			<div class="wpfh-brp-meta-grid">
				<div class="wpfh-brp-meta-field">
					<label for="wpfh_brp_mode"><strong><?php esc_html_e( 'Display Mode', 'forgehub-blog-related-products-ai' ); ?></strong></label>
					<select id="wpfh_brp_mode" name="wpfh_brp_mode" class="widefat">
						<option value="auto" <?php selected( $mode, 'auto' ); ?>><?php esc_html_e( 'Auto (Manual → AI Match → Keyword Fallback)', 'forgehub-blog-related-products-ai' ); ?></option>
						<option value="manual_only" <?php selected( $mode, 'manual_only' ); ?>><?php esc_html_e( 'Manual Only (Hide if no manual products)', 'forgehub-blog-related-products-ai' ); ?></option>
						<option value="hide" <?php selected( $mode, 'hide' ); ?>><?php esc_html_e( 'Hide Related Products on This Post', 'forgehub-blog-related-products-ai' ); ?></option>
					</select>
				</div>
				<div class="wpfh-brp-meta-field">
					<label for="wpfh_brp_custom_title"><strong><?php esc_html_e( 'Custom Box Heading (Optional)', 'forgehub-blog-related-products-ai' ); ?></strong></label>
					<input type="text" id="wpfh_brp_custom_title" name="wpfh_brp_custom_title" class="widefat" value="<?php echo esc_attr( $custom_title ); ?>" placeholder="<?php esc_attr_e( 'Leave blank to use global heading', 'forgehub-blog-related-products-ai' ); ?>" />
				</div>
			</div>

			<div class="wpfh-brp-section-box">
				<h4><?php esc_html_e( 'Manual Product Assignment (Highest Priority)', 'forgehub-blog-related-products-ai' ); ?></h4>
				<p class="description"><?php esc_html_e( 'Pick specific products to pin for this article. Manual assignments are never overwritten by AI.', 'forgehub-blog-related-products-ai' ); ?></p>

				<div class="wpfh-brp-picker-controls">
					<input type="text" id="wpfh_brp_product_filter" class="regular-text" placeholder="<?php esc_attr_e( 'Filter products by name...', 'forgehub-blog-related-products-ai' ); ?>" />
					<select id="wpfh_brp_product_select">
						<option value=""><?php esc_html_e( '— Select a product to add —', 'forgehub-blog-related-products-ai' ); ?></option>
						<?php foreach ( $catalog as $item ) : ?>
							<option value="<?php echo esc_attr( (string) $item['id'] ); ?>"><?php echo esc_html( $item['title'] . ' (#' . $item['id'] . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button" id="wpfh_brp_add_manual"><?php esc_html_e( 'Add Product', 'forgehub-blog-related-products-ai' ); ?></button>
				</div>

				<ul id="wpfh_brp_manual_list" class="wpfh-brp-selected-list">
					<?php foreach ( $manual_ids as $pid ) : ?>
						<?php
						if ( ! isset( $product_map[ $pid ] ) ) {
							continue;
						}
						?>
						<li class="wpfh-brp-chip" data-id="<?php echo esc_attr( (string) $pid ); ?>">
							<input type="hidden" name="wpfh_brp_manual_products[]" value="<?php echo esc_attr( (string) $pid ); ?>" />
							<span class="wpfh-brp-chip-label"><?php echo esc_html( $product_map[ $pid ] . ' (#' . $pid . ')' ); ?></span>
							<span class="wpfh-brp-chip-actions">
								<button type="button" class="button-link wpfh-brp-move-up"><?php esc_html_e( 'Up', 'forgehub-blog-related-products-ai' ); ?></button>
								<button type="button" class="button-link wpfh-brp-move-down"><?php esc_html_e( 'Down', 'forgehub-blog-related-products-ai' ); ?></button>
								<button type="button" class="button-link wpfh-brp-remove"><?php esc_html_e( 'Remove', 'forgehub-blog-related-products-ai' ); ?></button>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<div class="wpfh-brp-section-box">
				<div class="wpfh-brp-ai-header">
					<h4><?php esc_html_e( 'BYOK AI Product Matcher', 'forgehub-blog-related-products-ai' ); ?></h4>
					<div class="wpfh-brp-ai-buttons">
						<button type="button" class="button button-primary" id="wpfh_brp_run_ai" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
							<?php esc_html_e( 'Match Products with AI', 'forgehub-blog-related-products-ai' ); ?>
						</button>
						<button type="button" class="button" id="wpfh_brp_clear_ai" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
							<?php esc_html_e( 'Clear AI Cache', 'forgehub-blog-related-products-ai' ); ?>
						</button>
					</div>
				</div>

				<div id="wpfh_brp_ai_status" class="wpfh-brp-status" aria-live="polite"></div>

				<div id="wpfh_brp_ai_results" class="wpfh-brp-ai-results">
					<?php if ( ! empty( $ai_ids ) ) : ?>
						<?php if ( '' !== $ai_updated ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: last AI match timestamp */
									esc_html__( 'Last AI match: %s', 'forgehub-blog-related-products-ai' ),
									esc_html( $ai_updated )
								);
								?>
							</p>
						<?php endif; ?>
						<ul class="wpfh-brp-ai-list">
							<?php foreach ( $ai_ids as $pid ) : ?>
								<?php
								$title  = isset( $product_map[ $pid ] ) ? $product_map[ $pid ] : '#' . $pid;
								$reason = isset( $ai_reasons[ $pid ] ) ? $ai_reasons[ $pid ] : '';
								?>
								<li>
									<strong><?php echo esc_html( $title ); ?></strong>
									<?php if ( '' !== $reason ) : ?>
										<span class="wpfh-brp-ai-reason"> — <?php echo esc_html( $reason ); ?></span>
									<?php endif; ?>
									<button type="button" class="button-link wpfh-brp-promote-manual" data-id="<?php echo esc_attr( (string) $pid ); ?>" data-label="<?php echo esc_attr( $title . ' (#' . $pid . ')' ); ?>">
										<?php esc_html_e( 'Pin to Manual', 'forgehub-blog-related-products-ai' ); ?>
									</button>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No cached AI matches yet. Click "Match Products with AI" to analyze this post against your store catalog.', 'forgehub-blog-related-products-ai' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save meta box fields securely.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public function save_metabox( $post_id, $post ) {
		if ( ! isset( $_POST['wpfh_brp_metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpfh_brp_metabox_nonce'] ) ), 'wpfh_brp_save_metabox' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$mode = isset( $_POST['wpfh_brp_mode'] ) ? sanitize_key( wp_unslash( $_POST['wpfh_brp_mode'] ) ) : 'auto';
		if ( ! in_array( $mode, array( 'auto', 'manual_only', 'hide' ), true ) ) {
			$mode = 'auto';
		}
		update_post_meta( $post_id, WPFH_BRP_Matcher::META_MODE, $mode );

		$custom_title = isset( $_POST['wpfh_brp_custom_title'] ) ? sanitize_text_field( wp_unslash( $_POST['wpfh_brp_custom_title'] ) ) : '';
		if ( '' !== $custom_title ) {
			update_post_meta( $post_id, WPFH_BRP_Matcher::META_TITLE, $custom_title );
		} else {
			delete_post_meta( $post_id, WPFH_BRP_Matcher::META_TITLE );
		}

		$raw_manual = isset( $_POST['wpfh_brp_manual_products'] ) && is_array( $_POST['wpfh_brp_manual_products'] )
			? array_map( 'absint', wp_unslash( $_POST['wpfh_brp_manual_products'] ) )
			: array();
		$manual_ids = array_values( array_unique( array_filter( $raw_manual ) ) );

		if ( ! empty( $manual_ids ) ) {
			update_post_meta( $post_id, WPFH_BRP_Matcher::META_MANUAL, $manual_ids );
		} else {
			delete_post_meta( $post_id, WPFH_BRP_Matcher::META_MANUAL );
		}
	}

	/**
	 * AJAX handler: Run single-post BYOK AI matching.
	 *
	 * @return void
	 */
	public function ajax_match_single() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied or invalid post ID.', 'forgehub-blog-related-products-ai' ) ) );
		}

		$result = WPFH_BRP_Matcher::run_ai_match_for_post( $post_id, true );
		if ( ! $result['success'] ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		$formatted = array();
		foreach ( $result['matches'] as $row ) {
			$pid     = absint( $row['id'] );
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
			$formatted[] = array(
				'id'     => $pid,
				'title'  => $product ? $product->get_name() : '#' . $pid,
				'score'  => (int) $row['score'],
				'reason' => (string) $row['reason'],
			);
		}

		wp_send_json_success(
			array(
				'matches' => $formatted,
				'updated' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * AJAX handler: Clear cached AI matches for a post.
	 *
	 * @return void
	 */
	public function ajax_clear_ai() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied or invalid post ID.', 'forgehub-blog-related-products-ai' ) ) );
		}

		delete_post_meta( $post_id, WPFH_BRP_Matcher::META_AI_IDS );
		delete_post_meta( $post_id, WPFH_BRP_Matcher::META_AI_REASONS );
		delete_post_meta( $post_id, WPFH_BRP_Matcher::META_AI_UPDATED );

		wp_send_json_success( array( 'message' => __( 'AI cache cleared.', 'forgehub-blog-related-products-ai' ) ) );
	}
}
