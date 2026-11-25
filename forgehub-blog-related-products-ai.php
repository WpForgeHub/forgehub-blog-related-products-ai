<?php
/**
 * Plugin Name:       ForgeHub Blog Related Products AI
 * Plugin URI:        https://wpforgehub.com/product/blog-related-products-ai/
 * Description:       Connect blog posts with relevant WooCommerce products via manual assignment, BYOK AI matching, or smart keyword fallback with customizable display.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-blog-related-products-ai
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_BRP_VERSION', '1.0.0' );
define( 'WPFH_BRP_FILE', __FILE__ );
define( 'WPFH_BRP_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_BRP_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * License gate wrapper (Freemius SDK is bundled only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_brp_fs' ) ) {
	function wpfh_brp_fs() {
		global $wpfh_brp_fs;

		if ( ! isset( $wpfh_brp_fs ) ) {
			$fs_product_id = '0';
			$fs_path       = WPFH_BRP_PATH . 'freemius/start.php';

			if ( '0' !== $fs_product_id && file_exists( $fs_path ) ) {
				require_once $fs_path;
			}

			if ( '0' !== $fs_product_id && function_exists( 'fs_dynamic_init' ) ) {
				$wpfh_brp_fs = fs_dynamic_init(
					array(
						'id'             => $fs_product_id,
						'slug'           => 'forgehub-blog-related-products-ai',
						'type'           => 'plugin',
						'public_key'     => '',
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-blog-related-products-ai',
							'first-path' => 'options-general.php?page=forgehub-blog-related-products-ai',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_brp_fs->add_action( 'after_uninstall', 'wpfh_brp_uninstall_cleanup' );
			} else {
				$wpfh_brp_fs = new class {
					public function can_use_premium_code() {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-blog-related-products-ai', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/blog-related-products-ai/#pricing';
					}
				};
			}
		}

		return $wpfh_brp_fs;
	}

	wpfh_brp_fs();
}

/**
 * Cleanup options when uninstalled via Freemius Pro hook.
 *
 * @return void
 */
function wpfh_brp_uninstall_cleanup() {
	delete_option( 'wpfh_brp_settings' );
	delete_option( 'wpfh_brp_analytics' );
}
// </wpfh-pro-only>

/**
 * Return default plugin settings.
 *
 * @return array
 */
function wpfh_brp_defaults() {
	return array(
		'title'               => __( 'Related Products', 'forgehub-blog-related-products-ai' ),
		'limit'               => 3,
		'layout'              => 'sidebar',
		'theme'               => 'dark',
		'accent_color'        => '#38bdf8',
		'show_thumb'          => 1,
		'show_price'          => 1,
		'show_excerpt'        => 1,
		'show_badge'          => 1,
		'show_reason'         => 0,
		'badge_text'          => __( 'Recommended', 'forgehub-blog-related-products-ai' ),
		'cta_text'            => __( 'View Product', 'forgehub-blog-related-products-ai' ),
		'auto_append'         => 0,
		'enable_fallback'     => 1,
		'fallback_min_score'  => 2,
		'excluded_ids'        => array(),
		'post_types'          => array( 'post' ),
		'ai_provider'         => 'gemini',
		'ai_api_key'          => '',
		'ai_model'            => 'gemini-2.0-flash',
		'ai_custom_model'     => '',
		'ai_custom_endpoint'  => '',
		'ai_language'         => 'en',
		'ai_custom_prompt'    => '',
		'pro_auto_on_publish' => 0,
		'pro_track_clicks'    => 1,
	);
}

/**
 * Get merged plugin settings.
 *
 * @return array
 */
function wpfh_brp_get_settings() {
	$opt = get_option( 'wpfh_brp_settings', array() );
	return wp_parse_args( is_array( $opt ) ? $opt : array(), wpfh_brp_defaults() );
}

/**
 * Add Settings link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function wpfh_brp_action_links( $links ) {
	$settings_url  = admin_url( 'options-general.php?page=forgehub-blog-related-products-ai' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-blog-related-products-ai' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wpfh_brp_action_links' );

require_once WPFH_BRP_PATH . 'includes/class-wpfh-brp-ai.php';
require_once WPFH_BRP_PATH . 'includes/class-wpfh-brp-matcher.php';
require_once WPFH_BRP_PATH . 'includes/class-wpfh-brp-frontend.php';
require_once WPFH_BRP_PATH . 'includes/class-wpfh-brp-metabox.php';
require_once WPFH_BRP_PATH . 'includes/class-wpfh-brp-admin.php';

/**
 * Initialize plugin components.
 *
 * @return void
 */
function wpfh_brp_init() {
	WPFH_BRP_Matcher::get_instance();
	WPFH_BRP_Frontend::get_instance();

	if ( is_admin() || wp_doing_ajax() ) {
		WPFH_BRP_Metabox::get_instance();
		WPFH_BRP_Admin::get_instance();
	}

	// <wpfh-pro-only>
	$pro_file = WPFH_BRP_PATH . 'includes/pro/class-wpfh-brp-pro.php';
	if ( file_exists( $pro_file ) && function_exists( 'wpfh_brp_fs' ) && wpfh_brp_fs()->can_use_premium_code() ) {
		require_once $pro_file;
		WPFH_BRP_Pro::get_instance();
	}
	// </wpfh-pro-only>
}
add_action( 'plugins_loaded', 'wpfh_brp_init', 20 );
