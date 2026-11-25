<?php
/**
 * Core matching engine: Manual assignment -> Cached BYOK AI -> Keyword/Category fallback.
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_Matcher {

	const META_MANUAL     = '_wpfh_brp_manual_products';
	const META_MODE       = '_wpfh_brp_mode';
	const META_TITLE      = '_wpfh_brp_custom_title';
	const META_AI_IDS     = '_wpfh_brp_ai_products';
	const META_AI_REASONS = '_wpfh_brp_ai_reasons';
	const META_AI_UPDATED = '_wpfh_brp_ai_updated';

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'save_post_product', array( $this, 'flush_catalog_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_catalog_cache' ) );
	}

	/**
	 * Check whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Flush cached product catalog transient.
	 *
	 * @return void
	 */
	public function flush_catalog_cache() {
		delete_transient( 'wpfh_brp_catalog_v1' );
	}

	/**
	 * Fetch lightweight published WooCommerce product catalog for matching.
	 *
	 * @param array $excluded_ids Optional excluded product IDs.
	 * @return array
	 */
	public static function get_product_catalog( $excluded_ids = array() ) {
		if ( ! self::has_woocommerce() ) {
			return array();
		}

		$cached = get_transient( 'wpfh_brp_catalog_v1' );
		if ( ! is_array( $cached ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 150,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);

			$cached = array();
			foreach ( $ids as $pid ) {
				$product = wc_get_product( $pid );
				if ( ! $product ) {
					continue;
				}
				$cats = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
				$tags = wp_get_post_terms( $pid, 'product_tag', array( 'fields' => 'names' ) );
				$desc = wp_trim_words( wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ), 28 );

				$cached[] = array(
					'id'         => (int) $pid,
					'title'      => $product->get_name(),
					'categories' => is_array( $cats ) ? array_values( $cats ) : array(),
					'tags'       => is_array( $tags ) ? array_values( $tags ) : array(),
					'summary'    => $desc,
				);
			}

			set_transient( 'wpfh_brp_catalog_v1', $cached, 15 * MINUTE_IN_SECONDS );
		}

		$excluded = array_map( 'absint', is_array( $excluded_ids ) ? $excluded_ids : array() );
		if ( empty( $excluded ) ) {
			return $cached;
		}

		$filtered = array();
		foreach ( $cached as $item ) {
			if ( ! in_array( (int) $item['id'], $excluded, true ) ) {
				$filtered[] = $item;
			}
		}
		return $filtered;
	}

	/**
	 * Build post context array for AI or keyword matching.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_post_context( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}

		$cats = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
		$tags = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );

		$excerpt = has_excerpt( $post_id ) ? get_the_excerpt( $post ) : '';
		$body    = wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ), 180 );

		return array(
			'id'         => (int) $post_id,
			'title'      => get_the_title( $post ),
			'categories' => is_array( $cats ) ? array_values( $cats ) : array(),
			'tags'       => is_array( $tags ) ? array_values( $tags ) : array(),
			'excerpt'    => wp_strip_all_tags( $excerpt ),
			'snippet'    => $body,
		);
	}

	/**
	 * Resolve related products for a post.
	 *
	 * Returns empty array when hidden or when no relevant products exist ("only show if matched").
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Optional overrides: limit, fallback.
	 * @return array ['source' => string, 'items' => array]
	 */
	public static function get_related_products( $post_id, $args = array() ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! self::has_woocommerce() ) {
			return array( 'source' => 'none', 'items' => array() );
		}

		$settings = wpfh_brp_get_settings();
		$limit    = isset( $args['limit'] ) && absint( $args['limit'] ) > 0 ? absint( $args['limit'] ) : absint( $settings['limit'] );
		$limit    = max( 1, min( 8, $limit ) );
		$excluded = array_map( 'absint', is_array( $settings['excluded_ids'] ) ? $settings['excluded_ids'] : array() );

		$mode = get_post_meta( $post_id, self::META_MODE, true );
		if ( 'hide' === $mode ) {
			return array( 'source' => 'hidden', 'items' => array() );
		}

		// 1. Manual product assignments (highest priority).
		$manual_ids = get_post_meta( $post_id, self::META_MANUAL, true );
		$manual_ids = self::filter_valid_product_ids( $manual_ids, $excluded, $limit );
		if ( ! empty( $manual_ids ) ) {
			$items = array();
			foreach ( $manual_ids as $pid ) {
				$items[] = array(
					'id'     => $pid,
					'reason' => '',
					'score'  => 100,
				);
			}
			return array( 'source' => 'manual', 'items' => $items );
		}

		if ( 'manual_only' === $mode ) {
			return array( 'source' => 'none', 'items' => array() );
		}

		// 2. Cached AI matches.
		$ai_ids     = get_post_meta( $post_id, self::META_AI_IDS, true );
		$ai_reasons = get_post_meta( $post_id, self::META_AI_REASONS, true );
		$ai_reasons = is_array( $ai_reasons ) ? $ai_reasons : array();
		$ai_ids     = self::filter_valid_product_ids( $ai_ids, $excluded, $limit );

		if ( ! empty( $ai_ids ) ) {
			$items = array();
			foreach ( $ai_ids as $pid ) {
				$items[] = array(
					'id'     => $pid,
					'reason' => isset( $ai_reasons[ $pid ] ) ? (string) $ai_reasons[ $pid ] : '',
					'score'  => 90,
				);
			}
			return array( 'source' => 'ai', 'items' => $items );
		}

		// 3. Local keyword/category fallback (optional).
		$use_fallback = isset( $args['fallback'] ) ? (bool) $args['fallback'] : ! empty( $settings['enable_fallback'] );
		if ( ! $use_fallback ) {
			return array( 'source' => 'none', 'items' => array() );
		}

		$min_score = max( 1, absint( $settings['fallback_min_score'] ) );
		$fallback  = self::match_by_keywords( $post_id, $limit, $min_score, $excluded );
		if ( ! empty( $fallback ) ) {
			return array( 'source' => 'fallback', 'items' => $fallback );
		}

		return array( 'source' => 'none', 'items' => array() );
	}

	/**
	 * Run live BYOK AI match for a single post and persist result to post meta.
	 *
	 * @param int  $post_id   Post ID.
	 * @param bool $overwrite Whether to overwrite existing AI match.
	 * @return array ['success' => bool, 'matches' => array, 'error' => string]
	 */
	public static function run_ai_match_for_post( $post_id, $overwrite = true ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! self::has_woocommerce() ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => __( 'WooCommerce must be active and a valid post is required.', 'forgehub-blog-related-products-ai' ),
			);
		}

		if ( ! $overwrite ) {
			$existing = get_post_meta( $post_id, self::META_AI_IDS, true );
			if ( is_array( $existing ) && ! empty( $existing ) ) {
				return array(
					'success' => true,
					'matches' => array(),
					'skipped' => true,
					'error'   => '',
				);
			}
		}

		$settings = wpfh_brp_get_settings();
		$excluded = array_map( 'absint', is_array( $settings['excluded_ids'] ) ? $settings['excluded_ids'] : array() );
		$catalog  = self::get_product_catalog( $excluded );
		$context  = self::get_post_context( $post_id );
		$limit    = max( 1, min( 8, absint( $settings['limit'] ) ) );

		$result = WPFH_BRP_AI::match_products( $context, $catalog, $limit, $settings );
		if ( ! $result['success'] ) {
			return $result;
		}

		$ids     = array();
		$reasons = array();
		foreach ( $result['matches'] as $row ) {
			$pid             = absint( $row['id'] );
			$ids[]           = $pid;
			$reasons[ $pid ] = sanitize_text_field( (string) $row['reason'] );
		}

		update_post_meta( $post_id, self::META_AI_IDS, $ids );
		update_post_meta( $post_id, self::META_AI_REASONS, $reasons );
		update_post_meta( $post_id, self::META_AI_UPDATED, current_time( 'mysql' ) );

		return $result;
	}

	/**
	 * Local zero-API keyword, tag, and category overlap scorer.
	 *
	 * @param int   $post_id   Post ID.
	 * @param int   $limit     Max items.
	 * @param int   $min_score Minimum score threshold.
	 * @param array $excluded  Excluded product IDs.
	 * @return array
	 */
	public static function match_by_keywords( $post_id, $limit = 3, $min_score = 2, $excluded = array() ) {
		$context = self::get_post_context( $post_id );
		if ( empty( $context ) ) {
			return array();
		}

		$catalog = self::get_product_catalog( $excluded );
		if ( empty( $catalog ) ) {
			return array();
		}

		$title_tokens = self::tokenize( $context['title'] );
		$tax_tokens   = self::tokenize( implode( ' ', array_merge( $context['categories'], $context['tags'] ) ) );
		$body_tokens  = self::tokenize( $context['excerpt'] . ' ' . $context['snippet'] );

		$scored = array();
		foreach ( $catalog as $item ) {
			$prod_title = self::tokenize( $item['title'] );
			$prod_tax   = self::tokenize( implode( ' ', array_merge( $item['categories'], $item['tags'] ) ) );
			$prod_desc  = self::tokenize( $item['summary'] );

			$score  = 0;
			$score += count( array_intersect( $title_tokens, $prod_title ) ) * 4;
			$score += count( array_intersect( $title_tokens, $prod_tax ) ) * 3;
			$score += count( array_intersect( $tax_tokens, $prod_title ) ) * 3;
			$score += count( array_intersect( $tax_tokens, $prod_tax ) ) * 2;
			$score += count( array_intersect( $body_tokens, $prod_title ) ) * 2;
			$score += count( array_intersect( $title_tokens, $prod_desc ) );

			if ( $score >= $min_score ) {
				$scored[] = array(
					'id'     => (int) $item['id'],
					'score'  => $score,
					'reason' => '',
				);
			}
		}

		if ( empty( $scored ) ) {
			return array();
		}

		usort(
			$scored,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return array_slice( $scored, 0, $limit );
	}

	/**
	 * Filter array of product IDs to published WooCommerce products, excluding ignored IDs.
	 *
	 * @param mixed $raw_ids  Raw ID list.
	 * @param array $excluded Excluded IDs.
	 * @param int   $limit    Max count.
	 * @return array
	 */
	private static function filter_valid_product_ids( $raw_ids, $excluded, $limit ) {
		if ( ! is_array( $raw_ids ) || empty( $raw_ids ) ) {
			return array();
		}
		$valid = array();
		foreach ( $raw_ids as $id ) {
			$pid = absint( $id );
			if ( ! $pid || in_array( $pid, $excluded, true ) || in_array( $pid, $valid, true ) ) {
				continue;
			}
			$product = wc_get_product( $pid );
			if ( $product && 'publish' === $product->get_status() ) {
				$valid[] = $pid;
				if ( count( $valid ) >= $limit ) {
					break;
				}
			}
		}
		return $valid;
	}

	/**
	 * Extract normalized keywords (removing short tokens and common stop words).
	 *
	 * @param string $text Input text.
	 * @return array
	 */
	private static function tokenize( $text ) {
		$text  = strtolower( wp_strip_all_tags( (string) $text ) );
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		static $stop = array(
			'the', 'and', 'for', 'with', 'your', 'that', 'this', 'from', 'into', 'how',
			'you', 'are', 'can', 'our', 'all', 'use', 'using', 'best', 'guide', 'tips',
			'wordpress', 'plugin', 'plugins', 'product', 'products', 'blog', 'post', 'site',
			'bir', 'ile', 'icin', 'veya', 'olan', 'gibi', 'daha', 'nasil', 'nedir',
		);

		$tokens = array();
		foreach ( $parts as $word ) {
			if ( strlen( $word ) < 3 || in_array( $word, $stop, true ) ) {
				continue;
			}
			$tokens[ $word ] = $word;
		}
		return array_values( $tokens );
	}
}
