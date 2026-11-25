<?php
/**
 * Admin settings page: Design, Matching & Fallback, BYOK AI Provider, and Pro hooks.
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_Admin {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpfh_brp_test_ai', array( $this, 'ajax_test_ai' ) );
	}

	/**
	 * Add submenu under Settings.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_options_page(
			__( 'ForgeHub Related Products AI', 'forgehub-blog-related-products-ai' ),
			__( 'Related Products AI', 'forgehub-blog-related-products-ai' ),
			'manage_options',
			'forgehub-blog-related-products-ai',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register option group and sanitizer.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_brp_settings_group',
			'wpfh_brp_settings',
			array( $this, 'sanitize_settings' )
		);
	}

	/**
	 * Enqueue settings CSS and JS with filemtime cache-busting.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-blog-related-products-ai' !== $hook ) {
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
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wpfh_brp_admin_nonce' ),
				'providers' => WPFH_BRP_AI::get_providers(),
				'i18n'      => array(
					'testing'      => __( 'Testing AI connection...', 'forgehub-blog-related-products-ai' ),
					'bulkRunning'  => __( 'Running bulk AI matching...', 'forgehub-blog-related-products-ai' ),
					'bulkComplete' => __( 'Bulk AI matching complete.', 'forgehub-blog-related-products-ai' ),
					'netError'     => __( 'Network error. Please try again.', 'forgehub-blog-related-products-ai' ),
				),
			)
		);
	}

	/**
	 * Sanitize all plugin settings.
	 *
	 * @param array $input Raw form input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$defaults = wpfh_brp_defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		$out['title']        = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : $defaults['title'];
		$out['limit']        = isset( $input['limit'] ) ? max( 1, min( 8, absint( $input['limit'] ) ) ) : $defaults['limit'];
		$out['layout']       = isset( $input['layout'] ) && in_array( $input['layout'], array( 'sidebar', 'compact', 'cards' ), true ) ? $input['layout'] : 'sidebar';
		$out['theme']        = isset( $input['theme'] ) && in_array( $input['theme'], array( 'dark', 'light', 'auto' ), true ) ? $input['theme'] : 'dark';
		$accent              = isset( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : '';
		$out['accent_color'] = $accent ? $accent : '#38bdf8';

		$out['show_thumb']   = ! empty( $input['show_thumb'] ) ? 1 : 0;
		$out['show_price']   = ! empty( $input['show_price'] ) ? 1 : 0;
		$out['show_excerpt'] = ! empty( $input['show_excerpt'] ) ? 1 : 0;
		$out['show_badge']   = ! empty( $input['show_badge'] ) ? 1 : 0;
		$out['show_reason']  = ! empty( $input['show_reason'] ) ? 1 : 0;
		$out['badge_text']   = isset( $input['badge_text'] ) ? sanitize_text_field( $input['badge_text'] ) : $defaults['badge_text'];
		$out['cta_text']     = isset( $input['cta_text'] ) ? sanitize_text_field( $input['cta_text'] ) : $defaults['cta_text'];
		$out['auto_append']  = ! empty( $input['auto_append'] ) ? 1 : 0;

		$out['enable_fallback']    = ! empty( $input['enable_fallback'] ) ? 1 : 0;
		$out['fallback_min_score'] = isset( $input['fallback_min_score'] ) ? max( 1, min( 20, absint( $input['fallback_min_score'] ) ) ) : 2;

		$excluded_raw = isset( $input['excluded_ids_csv'] ) ? (string) $input['excluded_ids_csv'] : '';
		$excluded_ids = array();
		if ( '' !== trim( $excluded_raw ) ) {
			foreach ( explode( ',', $excluded_raw ) as $part ) {
				$pid = absint( trim( $part ) );
				if ( $pid > 0 ) {
					$excluded_ids[] = $pid;
				}
			}
		} elseif ( isset( $input['excluded_ids'] ) && is_array( $input['excluded_ids'] ) ) {
			$excluded_ids = array_values( array_filter( array_map( 'absint', $input['excluded_ids'] ) ) );
		}
		$out['excluded_ids'] = array_values( array_unique( $excluded_ids ) );

		$raw_pts = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array( 'post' );
		$out['post_types'] = ! empty( $raw_pts ) ? array_values( array_unique( $raw_pts ) ) : array( 'post' );

		$providers                 = array_keys( WPFH_BRP_AI::get_providers() );
		$out['ai_provider']        = isset( $input['ai_provider'] ) && in_array( $input['ai_provider'], $providers, true ) ? $input['ai_provider'] : 'gemini';
		$out['ai_api_key']         = isset( $input['ai_api_key'] ) ? sanitize_text_field( trim( (string) $input['ai_api_key'] ) ) : '';
		$out['ai_model']           = isset( $input['ai_model'] ) ? sanitize_text_field( $input['ai_model'] ) : $defaults['ai_model'];
		$out['ai_custom_model']    = isset( $input['ai_custom_model'] ) ? sanitize_text_field( trim( (string) $input['ai_custom_model'] ) ) : '';
		$out['ai_custom_endpoint'] = isset( $input['ai_custom_endpoint'] ) ? esc_url_raw( trim( (string) $input['ai_custom_endpoint'] ) ) : '';
		$out['ai_language']        = isset( $input['ai_language'] ) ? sanitize_text_field( $input['ai_language'] ) : 'en';
		$out['ai_custom_prompt']   = isset( $input['ai_custom_prompt'] ) ? sanitize_textarea_field( $input['ai_custom_prompt'] ) : '';

		$out['pro_auto_on_publish'] = ! empty( $input['pro_auto_on_publish'] ) ? 1 : 0;
		$out['pro_track_clicks']    = ! empty( $input['pro_track_clicks'] ) ? 1 : 0;

		return $out;
	}

	/**
	 * Render admin settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s          = wpfh_brp_get_settings();
		$providers  = WPFH_BRP_AI::get_providers();
		$cur_prov   = isset( $providers[ $s['ai_provider'] ] ) ? $s['ai_provider'] : 'gemini';
		$public_pts = get_post_types( array( 'public' => true ), 'objects' );
		unset( $public_pts['attachment'], $public_pts['product'] );
		?>
		<div class="wrap wpfh-brp-admin-wrap">
			<h1><?php esc_html_e( 'ForgeHub Blog Related Products AI', 'forgehub-blog-related-products-ai' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Display relevant WooCommerce products on blog posts using manual picks, BYOK AI matching, or smart keyword fallback. If no products match a post, the widget automatically hides itself.', 'forgehub-blog-related-products-ai' ); ?>
			</p>

			<div class="wpfh-brp-shortcode-bar">
				<strong><?php esc_html_e( 'Shortcode:', 'forgehub-blog-related-products-ai' ); ?></strong>
				<code>[forgehub_related_products]</code>
				<span><?php esc_html_e( 'or with overrides:', 'forgehub-blog-related-products-ai' ); ?></span>
				<code>[forgehub_related_products title="Recommended Tools" limit="3" layout="sidebar" theme="dark"]</code>
			</div>

			<form method="post" action="options.php" id="wpfh_brp_settings_form">
				<?php settings_fields( 'wpfh_brp_settings_group' ); ?>

				<div class="wpfh-brp-card">
					<h2><?php esc_html_e( '1. Design & Display Settings', 'forgehub-blog-related-products-ai' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wpfh_brp_title"><?php esc_html_e( 'Box Heading', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="text" id="wpfh_brp_title" name="wpfh_brp_settings[title]" value="<?php echo esc_attr( $s['title'] ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_limit"><?php esc_html_e( 'Max Products to Show', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="number" id="wpfh_brp_limit" name="wpfh_brp_settings[limit]" value="<?php echo esc_attr( (string) $s['limit'] ); ?>" min="1" max="8" class="small-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_layout"><?php esc_html_e( 'Layout', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<select id="wpfh_brp_layout" name="wpfh_brp_settings[layout]">
									<option value="sidebar" <?php selected( $s['layout'], 'sidebar' ); ?>><?php esc_html_e( 'Sidebar List', 'forgehub-blog-related-products-ai' ); ?></option>
									<option value="compact" <?php selected( $s['layout'], 'compact' ); ?>><?php esc_html_e( 'Compact List', 'forgehub-blog-related-products-ai' ); ?></option>
									<option value="cards" <?php selected( $s['layout'], 'cards' ); ?>><?php esc_html_e( 'Card Grid', 'forgehub-blog-related-products-ai' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_theme"><?php esc_html_e( 'Color Theme', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<select id="wpfh_brp_theme" name="wpfh_brp_settings[theme]">
									<option value="dark" <?php selected( $s['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark (High-Contrast Slate)', 'forgehub-blog-related-products-ai' ); ?></option>
									<option value="light" <?php selected( $s['theme'], 'light' ); ?>><?php esc_html_e( 'Light (Clean White)', 'forgehub-blog-related-products-ai' ); ?></option>
									<option value="auto" <?php selected( $s['theme'], 'auto' ); ?>><?php esc_html_e( 'Auto (Inherit Theme Colors)', 'forgehub-blog-related-products-ai' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_accent"><?php esc_html_e( 'Accent Color', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="color" id="wpfh_brp_accent" name="wpfh_brp_settings[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Visible Elements', 'forgehub-blog-related-products-ai' ); ?></th>
							<td>
								<fieldset>
									<label><input type="checkbox" name="wpfh_brp_settings[show_thumb]" value="1" <?php checked( $s['show_thumb'], 1 ); ?> /> <?php esc_html_e( 'Product thumbnail', 'forgehub-blog-related-products-ai' ); ?></label><br />
									<label><input type="checkbox" name="wpfh_brp_settings[show_price]" value="1" <?php checked( $s['show_price'], 1 ); ?> /> <?php esc_html_e( 'Price / Free-Pro label', 'forgehub-blog-related-products-ai' ); ?></label><br />
									<label><input type="checkbox" name="wpfh_brp_settings[show_excerpt]" value="1" <?php checked( $s['show_excerpt'], 1 ); ?> /> <?php esc_html_e( 'Short product description', 'forgehub-blog-related-products-ai' ); ?></label><br />
									<label><input type="checkbox" name="wpfh_brp_settings[show_badge]" value="1" <?php checked( $s['show_badge'], 1 ); ?> /> <?php esc_html_e( 'Header badge', 'forgehub-blog-related-products-ai' ); ?></label><br />
									<label><input type="checkbox" name="wpfh_brp_settings[show_reason]" value="1" <?php checked( $s['show_reason'], 1 ); ?> /> <?php esc_html_e( 'Show AI match reason instead of excerpt (when AI matched)', 'forgehub-blog-related-products-ai' ); ?></label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_badge_text"><?php esc_html_e( 'Badge Text', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="text" id="wpfh_brp_badge_text" name="wpfh_brp_settings[badge_text]" value="<?php echo esc_attr( $s['badge_text'] ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_cta_text"><?php esc_html_e( 'CTA Link Text', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="text" id="wpfh_brp_cta_text" name="wpfh_brp_settings[cta_text]" value="<?php echo esc_attr( $s['cta_text'] ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Auto-Append After Post', 'forgehub-blog-related-products-ai' ); ?></th>
							<td>
								<label><input type="checkbox" name="wpfh_brp_settings[auto_append]" value="1" <?php checked( $s['auto_append'], 1 ); ?> /> <?php esc_html_e( 'Automatically append related products cards below single blog post content (in addition to sidebar shortcode/widget).', 'forgehub-blog-related-products-ai' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="wpfh-brp-card">
					<h2><?php esc_html_e( '2. Matching Priority & Keyword Fallback', 'forgehub-blog-related-products-ai' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Keyword & Category Fallback', 'forgehub-blog-related-products-ai' ); ?></th>
							<td>
								<label><input type="checkbox" name="wpfh_brp_settings[enable_fallback]" value="1" <?php checked( $s['enable_fallback'], 1 ); ?> /> <?php esc_html_e( 'When a post has no manual or AI-matched products, match locally by shared keywords, categories, and tags.', 'forgehub-blog-related-products-ai' ); ?></label>
								<p class="description"><?php esc_html_e( 'If no product meets the minimum relevance score, the widget stays hidden automatically.', 'forgehub-blog-related-products-ai' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_min_score"><?php esc_html_e( 'Minimum Fallback Score', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<input type="number" id="wpfh_brp_min_score" name="wpfh_brp_settings[fallback_min_score]" value="<?php echo esc_attr( (string) $s['fallback_min_score'] ); ?>" min="1" max="20" class="small-text" />
								<p class="description"><?php esc_html_e( 'Higher values require stronger title/category overlap (recommended: 2–4).', 'forgehub-blog-related-products-ai' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_excluded"><?php esc_html_e( 'Excluded Product IDs', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_brp_excluded" name="wpfh_brp_settings[excluded_ids_csv]" value="<?php echo esc_attr( implode( ', ', array_map( 'absint', (array) $s['excluded_ids'] ) ) ); ?>" class="regular-text" placeholder="12, 45, 78" />
								<p class="description"><?php esc_html_e( 'Comma-separated WooCommerce product IDs to exclude from all recommendations.', 'forgehub-blog-related-products-ai' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Enabled Post Types', 'forgehub-blog-related-products-ai' ); ?></th>
							<td>
								<?php foreach ( $public_pts as $pt_obj ) : ?>
									<label style="margin-right:12px;">
										<input type="checkbox" name="wpfh_brp_settings[post_types][]" value="<?php echo esc_attr( $pt_obj->name ); ?>" <?php checked( in_array( $pt_obj->name, (array) $s['post_types'], true ) ); ?> />
										<?php echo esc_html( $pt_obj->labels->singular_name ); ?>
									</label>
								<?php endforeach; ?>
							</td>
						</tr>
					</table>
				</div>

				<div class="wpfh-brp-card">
					<h2><?php esc_html_e( '3. BYOK AI Provider Settings', 'forgehub-blog-related-products-ai' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Bring Your Own Key (BYOK): requests go directly from your WordPress site to your chosen AI provider with zero middleman fees.', 'forgehub-blog-related-products-ai' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_provider"><?php esc_html_e( 'AI Provider', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<select id="wpfh_brp_ai_provider" name="wpfh_brp_settings[ai_provider]">
									<?php foreach ( $providers as $pkey => $pdata ) : ?>
										<option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( $cur_prov, $pkey ); ?>><?php echo esc_html( $pdata['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( ! empty( $providers[ $cur_prov ]['key_url'] ) ) : ?>
									<a id="wpfh_brp_key_link" href="<?php echo esc_url( $providers[ $cur_prov ]['key_url'] ); ?>" target="_blank" rel="noopener noreferrer" style="margin-left:8px;"><?php esc_html_e( 'Get API Key &rarr;', 'forgehub-blog-related-products-ai' ); ?></a>
								<?php else : ?>
									<a id="wpfh_brp_key_link" href="#" target="_blank" rel="noopener noreferrer" style="margin-left:8px;display:none;"><?php esc_html_e( 'Get API Key &rarr;', 'forgehub-blog-related-products-ai' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_api_key"><?php esc_html_e( 'API Key', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<input type="password" id="wpfh_brp_ai_api_key" name="wpfh_brp_settings[ai_api_key]" value="<?php echo esc_attr( $s['ai_api_key'] ); ?>" class="regular-text" autocomplete="off" />
								<button type="button" class="button" id="wpfh_brp_test_ai_btn"><?php esc_html_e( 'Test AI Connection', 'forgehub-blog-related-products-ai' ); ?></button>
								<span id="wpfh_brp_test_ai_result" class="wpfh-brp-inline-status"></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_model"><?php esc_html_e( 'Preset Model', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<select id="wpfh_brp_ai_model" name="wpfh_brp_settings[ai_model]">
									<?php
									$models = isset( $providers[ $cur_prov ]['models'] ) ? $providers[ $cur_prov ]['models'] : array();
									foreach ( $models as $m_id => $m_label ) :
										?>
										<option value="<?php echo esc_attr( $m_id ); ?>" <?php selected( $s['ai_model'], $m_id ); ?>><?php echo esc_html( $m_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_custom_model"><?php esc_html_e( 'Custom Model ID (Optional Override)', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_brp_ai_custom_model" name="wpfh_brp_settings[ai_custom_model]" value="<?php echo esc_attr( $s['ai_custom_model'] ); ?>" class="regular-text" placeholder="e.g. gemini-2.5-pro, gpt-4.1, llama-3.3-70b-versatile" />
								<p class="description"><?php esc_html_e( 'Type any model ID freely. If filled, this overrides the preset model dropdown.', 'forgehub-blog-related-products-ai' ); ?></p>
							</td>
						</tr>
						<tr id="wpfh_brp_custom_endpoint_row" style="<?php echo 'custom' === $cur_prov ? '' : 'display:none;'; ?>">
							<th scope="row"><label for="wpfh_brp_ai_custom_endpoint"><?php esc_html_e( 'Custom Endpoint Base URL', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td>
								<input type="url" id="wpfh_brp_ai_custom_endpoint" name="wpfh_brp_settings[ai_custom_endpoint]" value="<?php echo esc_attr( $s['ai_custom_endpoint'] ); ?>" class="regular-text" placeholder="https://api.groq.com/openai/v1" />
								<p class="description"><?php esc_html_e( 'OpenAI-compatible base URL (without /chat/completions).', 'forgehub-blog-related-products-ai' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_language"><?php esc_html_e( 'Output Language', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><input type="text" id="wpfh_brp_ai_language" name="wpfh_brp_settings[ai_language]" value="<?php echo esc_attr( $s['ai_language'] ); ?>" class="small-text" placeholder="en" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_brp_ai_custom_prompt"><?php esc_html_e( 'Custom Matching Instructions (Optional)', 'forgehub-blog-related-products-ai' ); ?></label></th>
							<td><textarea id="wpfh_brp_ai_custom_prompt" name="wpfh_brp_settings[ai_custom_prompt]" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Prefer security products for hardening tutorials; never match unrelated items.', 'forgehub-blog-related-products-ai' ); ?>"><?php echo esc_textarea( $s['ai_custom_prompt'] ); ?></textarea></td>
						</tr>
					</table>
				</div>

				<?php do_action( 'wpfh_brp_admin_settings_fields', $s ); ?>

				<?php submit_button( __( 'Save Settings', 'forgehub-blog-related-products-ai' ) ); ?>
			</form>

			<?php do_action( 'wpfh_brp_admin_after_form', $s ); ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler: Test AI connection using live form values.
	 *
	 * @return void
	 */
	public function ajax_test_ai() {
		check_ajax_referer( 'wpfh_brp_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-blog-related-products-ai' ) ) );
		}

		$settings = array(
			'ai_provider'        => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'gemini',
			'ai_api_key'         => isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '',
			'ai_model'           => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
			'ai_custom_model'    => isset( $_POST['custom_model'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_model'] ) ) : '',
			'ai_custom_endpoint' => isset( $_POST['custom_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['custom_endpoint'] ) ) : '',
		);

		$res = WPFH_BRP_AI::test_connection( $settings );
		if ( ! $res['success'] ) {
			wp_send_json_error( array( 'message' => $res['message'] ) );
		}

		wp_send_json_success( array( 'message' => $res['message'] ) );
	}
}
