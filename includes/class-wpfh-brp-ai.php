<?php
/**
 * Universal BYOK Text AI Client for product-to-post matching.
 *
 * Supports 6 providers with zero server overhead:
 * Google Gemini, OpenAI, Anthropic Claude, DeepSeek, OpenRouter, and Custom OpenAI-compatible endpoints.
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPFH_BRP_AI {

	/**
	 * Supported AI providers metadata.
	 *
	 * @return array
	 */
	public static function get_providers() {
		return array(
			'gemini'     => array(
				'label'         => __( 'Google Gemini', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'gemini-2.0-flash',
				'key_url'       => 'https://aistudio.google.com/apikey',
				'models'        => array(
					'gemini-2.0-flash' => 'Gemini 2.0 Flash (Fast & Recommended)',
					'gemini-2.5-flash' => 'Gemini 2.5 Flash (Next-Gen)',
					'gemini-1.5-pro'   => 'Gemini 1.5 Pro (Deep Reasoning)',
				),
			),
			'openai'     => array(
				'label'         => __( 'OpenAI', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'gpt-4o-mini',
				'key_url'       => 'https://platform.openai.com/api-keys',
				'models'        => array(
					'gpt-4o-mini'  => 'GPT-4o Mini (Fast & Cost-Effective)',
					'gpt-4o'       => 'GPT-4o (High Precision)',
					'gpt-4.1-mini' => 'GPT-4.1 Mini',
				),
			),
			'claude'     => array(
				'label'         => __( 'Anthropic Claude', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'claude-3-5-haiku-20241022',
				'key_url'       => 'https://console.anthropic.com/settings/keys',
				'models'        => array(
					'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Fast)',
					'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet (High Precision)',
				),
			),
			'deepseek'   => array(
				'label'         => __( 'DeepSeek', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'deepseek-chat',
				'key_url'       => 'https://platform.deepseek.com/api_keys',
				'models'        => array(
					'deepseek-chat'     => 'DeepSeek-V3 / Chat (Fast)',
					'deepseek-reasoner' => 'DeepSeek-R1 / Reasoner',
				),
			),
			'openrouter' => array(
				'label'         => __( 'OpenRouter (Multi-Provider)', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'google/gemini-2.0-flash-001',
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
				'key_url'       => 'https://openrouter.ai/keys',
				'models'        => array(
					'google/gemini-2.0-flash-001' => 'Gemini 2.0 Flash (OpenRouter)',
					'openai/gpt-4o-mini'          => 'GPT-4o Mini (OpenRouter)',
					'anthropic/claude-3.5-haiku'  => 'Claude 3.5 Haiku (OpenRouter)',
					'deepseek/deepseek-chat'      => 'DeepSeek-V3 (OpenRouter)',
				),
			),
			'custom'     => array(
				'label'         => __( 'Custom OpenAI-Compatible (Ollama, Groq, vLLM)', 'forgehub-blog-related-products-ai' ),
				'default_model' => 'llama-3.3-70b-versatile',
				'key_url'       => '',
				'models'        => array(),
			),
		);
	}

	/**
	 * Resolve effective model ID (custom model overrides preset).
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function resolve_model( $settings ) {
		$custom = isset( $settings['ai_custom_model'] ) ? trim( (string) $settings['ai_custom_model'] ) : '';
		if ( '' !== $custom ) {
			return sanitize_text_field( $custom );
		}
		$model = isset( $settings['ai_model'] ) ? trim( (string) $settings['ai_model'] ) : '';
		if ( '' !== $model ) {
			return sanitize_text_field( $model );
		}
		$providers = self::get_providers();
		$provider  = isset( $settings['ai_provider'] ) ? sanitize_key( $settings['ai_provider'] ) : 'gemini';
		return isset( $providers[ $provider ]['default_model'] ) ? $providers[ $provider ]['default_model'] : 'gemini-2.0-flash';
	}

	/**
	 * Ask BYOK AI to rank and select relevant WooCommerce products for a blog post.
	 *
	 * @param array $post_context Post title, excerpt, categories, tags, content snippet.
	 * @param array $catalog      Array of candidate products (id, title, categories, tags, summary).
	 * @param int   $limit        Max products to return.
	 * @param array $settings     Optional settings override.
	 * @return array ['success' => bool, 'matches' => array, 'error' => string]
	 */
	public static function match_products( $post_context, $catalog, $limit = 3, $settings = null ) {
		if ( null === $settings ) {
			$settings = wpfh_brp_get_settings();
		}

		$provider        = ! empty( $settings['ai_provider'] ) ? sanitize_key( $settings['ai_provider'] ) : 'gemini';
		$api_key         = ! empty( $settings['ai_api_key'] ) ? trim( (string) $settings['ai_api_key'] ) : '';
		$model           = self::resolve_model( $settings );
		$custom_endpoint = ! empty( $settings['ai_custom_endpoint'] ) ? esc_url_raw( trim( (string) $settings['ai_custom_endpoint'] ) ) : '';
		$language        = ! empty( $settings['ai_language'] ) ? sanitize_text_field( $settings['ai_language'] ) : 'en';
		$custom_prompt   = ! empty( $settings['ai_custom_prompt'] ) ? sanitize_textarea_field( $settings['ai_custom_prompt'] ) : '';

		if ( '' === $api_key && 'custom' !== $provider ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => __( 'API key is missing. Configure your BYOK API key in Settings > Related Products AI.', 'forgehub-blog-related-products-ai' ),
			);
		}

		if ( 'custom' === $provider && '' === $custom_endpoint ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => __( 'Custom endpoint URL is required for the Custom provider.', 'forgehub-blog-related-products-ai' ),
			);
		}

		if ( empty( $catalog ) ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => __( 'No published WooCommerce products found to match against.', 'forgehub-blog-related-products-ai' ),
			);
		}

		$limit = max( 1, min( 8, absint( $limit ) ) );

		$system_prompt = 'You are an e-commerce merchandising assistant. Given a blog article and a product catalog, pick ONLY genuinely relevant products. If no product is relevant, return {"matches": []}. Respond ONLY with valid JSON: {"matches": [{"id": 123, "score": 92, "reason": "Short 8-12 word reason"}]}.';

		$user_payload = array(
			'task'               => sprintf( 'Select up to %d truly relevant products for this blog post. Only include products with relevance score >= 60. Write reasons in language: %s.', $limit, $language ),
			'extra_instructions' => $custom_prompt,
			'post'               => $post_context,
			'products'           => array_values( $catalog ),
		);

		$user_prompt = wp_json_encode( $user_payload, JSON_UNESCAPED_UNICODE );
		$raw         = self::dispatch_request( $provider, $api_key, $model, $custom_endpoint, $system_prompt, $user_prompt );

		if ( ! $raw['success'] ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => $raw['error'],
			);
		}

		$parsed = self::parse_matches_json( $raw['text'], $catalog, $limit );
		if ( ! $parsed['success'] ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => $parsed['error'],
			);
		}

		return array(
			'success' => true,
			'matches' => $parsed['matches'],
			'error'   => '',
		);
	}

	/**
	 * Lightweight connection test for the Settings page.
	 *
	 * @param array $settings Settings array.
	 * @return array ['success' => bool, 'message' => string]
	 */
	public static function test_connection( $settings ) {
		$provider        = ! empty( $settings['ai_provider'] ) ? sanitize_key( $settings['ai_provider'] ) : 'gemini';
		$api_key         = ! empty( $settings['ai_api_key'] ) ? trim( (string) $settings['ai_api_key'] ) : '';
		$model           = self::resolve_model( $settings );
		$custom_endpoint = ! empty( $settings['ai_custom_endpoint'] ) ? esc_url_raw( trim( (string) $settings['ai_custom_endpoint'] ) ) : '';

		if ( '' === $api_key && 'custom' !== $provider ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter an API key first.', 'forgehub-blog-related-products-ai' ),
			);
		}

		$res = self::dispatch_request(
			$provider,
			$api_key,
			$model,
			$custom_endpoint,
			'Respond with valid JSON only: {"status":"ok"}',
			'Ping test. Reply with {"status":"ok"}.'
		);

		if ( ! $res['success'] ) {
			return array(
				'success' => false,
				'message' => $res['error'],
			);
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: 1: provider name, 2: model name */
				__( 'Connected successfully to %1$s (%2$s).', 'forgehub-blog-related-products-ai' ),
				$provider,
				$model
			),
		);
	}

	/**
	 * Dispatch text completion request to selected provider.
	 *
	 * @param string $provider        Provider slug.
	 * @param string $api_key         API key.
	 * @param string $model           Model ID.
	 * @param string $custom_endpoint Custom OpenAI-compatible base URL.
	 * @param string $system_prompt   System instruction.
	 * @param string $user_prompt     User prompt.
	 * @return array ['success' => bool, 'text' => string, 'error' => string]
	 */
	private static function dispatch_request( $provider, $api_key, $model, $custom_endpoint, $system_prompt, $user_prompt ) {
		switch ( $provider ) {
			case 'gemini':
				return self::call_gemini( $api_key, $model, $system_prompt, $user_prompt );

			case 'claude':
				return self::call_claude( $api_key, $model, $system_prompt, $user_prompt );

			case 'openai':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
				return self::call_openai_compatible( 'https://api.openai.com/v1', $api_key, $model, $system_prompt, $user_prompt );

			case 'deepseek':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
				return self::call_openai_compatible( 'https://api.deepseek.com', $api_key, $model, $system_prompt, $user_prompt );

			case 'openrouter':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
				return self::call_openai_compatible( 'https://openrouter.ai/api/v1', $api_key, $model, $system_prompt, $user_prompt );

			case 'custom':
				return self::call_openai_compatible( $custom_endpoint, $api_key, $model, $system_prompt, $user_prompt );

			default:
				return array(
					'success' => false,
					'text'    => '',
					'error'   => __( 'Unsupported AI provider.', 'forgehub-blog-related-products-ai' ),
				);
		}
	}

	/**
	 * Call Google Gemini API.
	 *
	 * @param string $api_key       API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_gemini( $api_key, $model, $system_prompt, $user_prompt ) {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key );

		$payload = array(
			'systemInstruction' => array(
				'parts' => array(
					array( 'text' => $system_prompt ),
				),
			),
			'contents'          => array(
				array(
					'parts' => array(
						array( 'text' => $user_prompt ),
					),
				),
			),
			'generationConfig'  => array(
				'temperature'      => 0.2,
				'responseMimeType' => 'application/json',
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'text' => '', 'error' => $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status ) {
			$msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : sprintf( 'HTTP %d error from Gemini.', $status );
			return array( 'success' => false, 'text' => '', 'error' => $msg );
		}

		$text = isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ? (string) $body['candidates'][0]['content']['parts'][0]['text'] : '';
		return array( 'success' => true, 'text' => $text, 'error' => '' );
	}

	/**
	 * Call Anthropic Claude API.
	 *
	 * @param string $api_key       API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_claude( $api_key, $model, $system_prompt, $user_prompt ) {
		$payload = array(
			'model'      => $model,
			'max_tokens' => 600,
			'system'     => $system_prompt,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$response = wp_remote_post(
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK: user supplies own API key and chooses provider.
			'https://api.anthropic.com/v1/messages',
			array(
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'text' => '', 'error' => $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status ) {
			$msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : sprintf( 'HTTP %d error from Claude.', $status );
			return array( 'success' => false, 'text' => '', 'error' => $msg );
		}

		$text = isset( $body['content'][0]['text'] ) ? (string) $body['content'][0]['text'] : '';
		return array( 'success' => true, 'text' => $text, 'error' => '' );
	}

	/**
	 * Call OpenAI-compatible chat completions endpoint.
	 *
	 * @param string $base_url      Base API URL.
	 * @param string $api_key       API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_openai_compatible( $base_url, $api_key, $model, $system_prompt, $user_prompt ) {
		$url = rtrim( $base_url, '/' ) . '/chat/completions';

		$payload = array(
			'model'           => $model,
			'temperature'     => 0.2,
			'max_tokens'      => 600,
			'response_format' => array( 'type' => 'json_object' ),
			'messages'        => array(
				array(
					'role'    => 'system',
					'content' => $system_prompt,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$response = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'text' => '', 'error' => $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status ) {
			$msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : sprintf( 'HTTP %d error from AI endpoint.', $status );
			return array( 'success' => false, 'text' => '', 'error' => $msg );
		}

		$text = isset( $body['choices'][0]['message']['content'] ) ? (string) $body['choices'][0]['message']['content'] : '';
		return array( 'success' => true, 'text' => $text, 'error' => '' );
	}

	/**
	 * Parse and validate JSON match output against catalog IDs.
	 *
	 * @param string $text    Raw AI output.
	 * @param array  $catalog Candidate catalog items.
	 * @param int    $limit   Max results.
	 * @return array
	 */
	private static function parse_matches_json( $text, $catalog, $limit ) {
		$clean = trim( (string) $text );
		if ( preg_match( '/```(?:json)?\s*(\{.*?\})\s*```/s', $clean, $m ) ) {
			$clean = $m[1];
		}

		$data = json_decode( $clean, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) || ! isset( $data['matches'] ) || ! is_array( $data['matches'] ) ) {
			return array(
				'success' => false,
				'matches' => array(),
				'error'   => __( 'AI returned an unexpected response format. Please verify your model supports JSON output.', 'forgehub-blog-related-products-ai' ),
			);
		}

		$valid_ids = array();
		foreach ( $catalog as $item ) {
			if ( isset( $item['id'] ) ) {
				$valid_ids[ absint( $item['id'] ) ] = true;
			}
		}

		$matches = array();
		$seen    = array();
		foreach ( $data['matches'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$pid = absint( $row['id'] );
			if ( ! isset( $valid_ids[ $pid ] ) || isset( $seen[ $pid ] ) ) {
				continue;
			}
			$score = isset( $row['score'] ) ? min( 100, max( 0, (int) $row['score'] ) ) : 75;
			if ( $score < 50 ) {
				continue;
			}
			$seen[ $pid ] = true;
			$matches[]    = array(
				'id'     => $pid,
				'score'  => $score,
				'reason' => isset( $row['reason'] ) ? sanitize_text_field( (string) $row['reason'] ) : '',
			);
			if ( count( $matches ) >= $limit ) {
				break;
			}
		}

		return array(
			'success' => true,
			'matches' => $matches,
			'error'   => '',
		);
	}
}
