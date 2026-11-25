<?php
/**
 * Frontend shortcode [forgehub_related_products], Gutenberg block, widget, and auto-append.
 *
 * Renders nothing when no related products match ("conditional display").
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_Frontend {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'forgehub_related_products', array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_filter( 'the_content', array( $this, 'maybe_append_to_content' ), 30 );
	}

	/**
	 * Register frontend CSS and JS with filemtime cache-busting.
	 *
	 * @return void
	 */
	public function register_assets() {
		$css_path = WPFH_BRP_PATH . 'assets/css/front.css';
		$js_path  = WPFH_BRP_PATH . 'assets/js/front.js';

		wp_register_style(
			'wpfh-brp-front',
			WPFH_BRP_URL . 'assets/css/front.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_BRP_VERSION
		);

		wp_register_script(
			'wpfh-brp-front',
			WPFH_BRP_URL . 'assets/js/front.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_BRP_VERSION,
			true
		);

		$track_enabled = (bool) apply_filters( 'wpfh_brp_click_tracking_enabled', false );
		wp_localize_script(
			'wpfh-brp-front',
			'wpfhBrpFront',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wpfh_brp_click' ),
				'trackEnabled' => $track_enabled ? 1 : 0,
			)
		);
	}

	/**
	 * Register dynamic Gutenberg block.
	 *
	 * @return void
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'forgehub/related-products',
			array(
				'attributes'      => array(
					'title'  => array( 'type' => 'string', 'default' => '' ),
					'limit'  => array( 'type' => 'number', 'default' => 0 ),
					'layout' => array( 'type' => 'string', 'default' => '' ),
					'theme'  => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => array( $this, 'render_shortcode' ),
			)
		);
	}

	/**
	 * Register classic widget.
	 *
	 * @return void
	 */
	public function register_widget() {
		register_widget( 'WPFH_BRP_Widget' );
	}

	/**
	 * Optionally append related products box after single post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function maybe_append_to_content( $content ) {
		$settings = wpfh_brp_get_settings();
		if ( empty( $settings['auto_append'] ) || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_types = is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post' );
		if ( ! is_singular( $post_types ) ) {
			return $content;
		}

		$box = $this->render_shortcode( array( 'layout' => 'cards' ) );
		if ( '' === $box ) {
			return $content;
		}

		return $content . $box;
	}

	/**
	 * Render [forgehub_related_products] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ) {
		if ( ! WPFH_BRP_Matcher::has_woocommerce() ) {
			return '';
		}

		$s    = wpfh_brp_get_settings();
		$atts = shortcode_atts(
			array(
				'post_id'      => 0,
				'title'        => '',
				'limit'        => $s['limit'],
				'layout'       => $s['layout'],
				'theme'        => $s['theme'],
				'accent_color' => $s['accent_color'],
				'show_thumb'   => $s['show_thumb'],
				'show_price'   => $s['show_price'],
				'show_excerpt' => $s['show_excerpt'],
				'show_badge'   => $s['show_badge'],
				'show_reason'  => $s['show_reason'],
				'badge_text'   => $s['badge_text'],
				'cta_text'     => $s['cta_text'],
				'fallback'     => '',
			),
			is_array( $atts ) ? $atts : array(),
			'forgehub_related_products'
		);

		$post_id = absint( $atts['post_id'] );
		if ( ! $post_id ) {
			$post_id = is_singular() ? get_queried_object_id() : get_the_ID();
		}
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return '';
		}

		$limit        = absint( $atts['limit'] ) > 0 ? absint( $atts['limit'] ) : absint( $s['limit'] );
		$match_args   = array( 'limit' => $limit );
		if ( '' !== (string) $atts['fallback'] ) {
			$match_args['fallback'] = (bool) absint( $atts['fallback'] );
		}

		$matched = WPFH_BRP_Matcher::get_related_products( $post_id, $match_args );
		if ( empty( $matched['items'] ) ) {
			// Conditional display: render nothing when no product matches.
			return '';
		}

		$custom_post_title = get_post_meta( $post_id, WPFH_BRP_Matcher::META_TITLE, true );
		$title             = '' !== trim( (string) $atts['title'] )
			? sanitize_text_field( $atts['title'] )
			: ( '' !== trim( (string) $custom_post_title ) ? sanitize_text_field( $custom_post_title ) : $s['title'] );

		$layout       = in_array( $atts['layout'], array( 'sidebar', 'compact', 'cards' ), true ) ? $atts['layout'] : $s['layout'];
		$theme        = in_array( $atts['theme'], array( 'dark', 'light', 'auto' ), true ) ? $atts['theme'] : $s['theme'];
		$accent       = sanitize_hex_color( $atts['accent_color'] ) ? sanitize_hex_color( $atts['accent_color'] ) : '#38bdf8';
		$show_thumb   = (int) $atts['show_thumb'];
		$show_price   = (int) $atts['show_price'];
		$show_excerpt = (int) $atts['show_excerpt'];
		$show_badge   = (int) $atts['show_badge'];
		$show_reason  = (int) $atts['show_reason'];
		$badge_text   = sanitize_text_field( $atts['badge_text'] );
		$cta_text     = sanitize_text_field( $atts['cta_text'] );

		wp_enqueue_style( 'wpfh-brp-front' );
		wp_enqueue_script( 'wpfh-brp-front' );

		$classes = sprintf(
			'wpfh-brp-box wpfh-brp-layout-%s wpfh-brp-theme-%s',
			esc_attr( $layout ),
			esc_attr( $theme )
		);

		ob_start();
		?>
		<section class="<?php echo esc_attr( $classes ); ?>" style="--wpfh-brp-accent:<?php echo esc_attr( $accent ); ?>;" data-wpfh-brp-source="<?php echo esc_attr( $matched['source'] ); ?>" data-wpfh-brp-post="<?php echo esc_attr( (string) $post_id ); ?>" aria-label="<?php echo esc_attr( $title ); ?>">
			<div class="wpfh-brp-header">
				<h4 class="wpfh-brp-title"><?php echo esc_html( $title ); ?></h4>
				<?php if ( $show_badge && '' !== $badge_text ) : ?>
					<span class="wpfh-brp-header-badge"><?php echo esc_html( $badge_text ); ?></span>
				<?php endif; ?>
			</div>
			<ul class="wpfh-brp-list">
				<?php
				foreach ( $matched['items'] as $item ) :
					$pid     = absint( $item['id'] );
					$product = wc_get_product( $pid );
					if ( ! $product || 'publish' !== $product->get_status() ) {
						continue;
					}
					$permalink = get_permalink( $pid );
					$name      = $product->get_name();
					$thumb_id  = $product->get_image_id();
					$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'thumbnail' ) : '';
					$raw_desc  = $product->get_short_description() ? $product->get_short_description() : get_the_excerpt( $pid );
					$excerpt   = wp_trim_words( wp_strip_all_tags( (string) $raw_desc ), 14 );
					$price_txt = $this->format_price_label( $product );
					$reason    = isset( $item['reason'] ) ? trim( (string) $item['reason'] ) : '';
					?>
					<li class="wpfh-brp-item">
						<a href="<?php echo esc_url( $permalink ); ?>" class="wpfh-brp-link" data-wpfh-brp-pid="<?php echo esc_attr( (string) $pid ); ?>" data-wpfh-brp-post="<?php echo esc_attr( (string) $post_id ); ?>">
							<?php if ( $show_thumb && $thumb_url ) : ?>
								<span class="wpfh-brp-thumb-wrap">
									<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $name ); ?>" class="wpfh-brp-thumb" loading="lazy" width="48" height="48" />
								</span>
							<?php endif; ?>
							<span class="wpfh-brp-meta">
								<span class="wpfh-brp-name"><?php echo esc_html( $name ); ?></span>
								<?php if ( $show_reason && '' !== $reason ) : ?>
									<span class="wpfh-brp-reason"><?php echo esc_html( $reason ); ?></span>
								<?php elseif ( $show_excerpt && '' !== $excerpt ) : ?>
									<span class="wpfh-brp-excerpt"><?php echo esc_html( $excerpt ); ?></span>
								<?php endif; ?>
								<span class="wpfh-brp-footer-row">
									<?php if ( $show_price && '' !== $price_txt ) : ?>
										<span class="wpfh-brp-price"><?php echo esc_html( $price_txt ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $cta_text ) : ?>
										<span class="wpfh-brp-cta"><?php echo esc_html( $cta_text ); ?> &rarr;</span>
									<?php endif; ?>
								</span>
							</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build a clean plain-text price label for high-contrast display.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private function format_price_label( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$min = (float) $product->get_variation_price( 'min', true );
			$max = (float) $product->get_variation_price( 'max', true );
			if ( $min <= 0 && $max > 0 ) {
				return __( 'Free / Pro', 'forgehub-blog-related-products-ai' );
			}
			if ( $min <= 0 && $max <= 0 ) {
				return __( 'Free', 'forgehub-blog-related-products-ai' );
			}
			return wp_strip_all_tags( wc_price( $min ) );
		}
		$price = (float) $product->get_price();
		if ( $price <= 0 ) {
			return __( 'Free', 'forgehub-blog-related-products-ai' );
		}
		return wp_strip_all_tags( wc_price( $price ) );
	}
}

class WPFH_BRP_Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'wpfh_brp_widget',
			__( 'ForgeHub Related Products AI', 'forgehub-blog-related-products-ai' ),
			array(
				'description' => __( 'Displays WooCommerce products related to the current blog post (hidden automatically if none match).', 'forgehub-blog-related-products-ai' ),
			)
		);
	}

	public function widget( $args, $instance ) {
		$atts = array();
		if ( ! empty( $instance['title'] ) ) {
			$atts['title'] = $instance['title'];
		}
		if ( ! empty( $instance['limit'] ) ) {
			$atts['limit'] = absint( $instance['limit'] );
		}
		$html = WPFH_BRP_Frontend::get_instance()->render_shortcode( $atts );
		if ( '' === $html ) {
			return;
		}
		echo wp_kses_post( $args['before_widget'] );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $html;
		echo wp_kses_post( $args['after_widget'] );
	}

	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : '';
		$limit = isset( $instance['limit'] ) ? absint( $instance['limit'] ) : 3;
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title (optional):', 'forgehub-blog-related-products-ai' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Max products:', 'forgehub-blog-related-products-ai' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" min="1" max="8" value="<?php echo esc_attr( (string) $limit ); ?>" />
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'limit' => isset( $new_instance['limit'] ) ? max( 1, min( 8, absint( $new_instance['limit'] ) ) ) : 3,
		);
	}
}
