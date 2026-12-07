<?php
defined( 'ABSPATH' ) || exit;

/**
 * AI providers for AI Agent mode. Each provider has its own saved key and
 * model. Three wire formats cover them all: the Anthropic Messages API, the
 * OpenAI Responses API (GPT and Codex models), and OpenAI-style Chat
 * Completions (Gemini, Grok, DeepSeek, Mistral, Groq, OpenRouter, local).
 *
 * The agent loop only sees the normalized shape returned by call():
 * append (items to add to the conversation), texts, and calls (id, name, input).
 */
class WPC_Providers {

	public static function all() {
		$p = array(
			'anthropic'  => array(
				'label'   => 'Claude (Anthropic)',
				'short'   => 'Claude',
				'api'     => 'anthropic',
				'base'    => 'https://api.anthropic.com/v1',
				'key_url' => 'https://console.anthropic.com/settings/keys',
				'key_ph'  => 'sk-ant-…',
				'model'   => 'claude-sonnet-5-5',
				'models'  => array(
					'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (recommended)',
					'claude-opus-5-5'   => 'Claude Opus 5.5 (most capable)',
					'claude-haiku-5-5'  => 'Claude Haiku 5.5 (fastest)',
				),
				'note'    => 'The same models Claude Code uses.',
			),
			'openai'     => array(
				'label'   => 'OpenAI (GPT & Codex)',
				'short'   => 'OpenAI',
				'api'     => 'responses',
				'base'    => 'https://api.openai.com/v1',
				'key_url' => 'https://platform.openai.com/api-keys',
				'key_ph'  => 'sk-…',
				'model'   => 'gpt-5.2',
				'models'  => array(
					'gpt-5.2'       => 'GPT-5.2',
					'gpt-5.2-codex' => 'GPT-5.2 Codex (the Codex agent model)',
					'gpt-5-mini'    => 'GPT-5 mini (cheaper)',
				),
				'note'    => 'Codex models run through the Responses API, same as the Codex CLI.',
			),
			'gemini'     => array(
				'label'   => 'Google Gemini',
				'short'   => 'Gemini',
				'api'     => 'chat',
				'base'    => 'https://generativelanguage.googleapis.com/v1beta/openai',
				'key_url' => 'https://aistudio.google.com/apikey',
				'key_ph'  => 'AIza…',
				'model'   => 'gemini-flash-latest',
				'models'  => array(
					'gemini-flash-latest' => 'Gemini Flash (latest)',
					'gemini-pro-latest'   => 'Gemini Pro (latest)',
				),
			),
			'xai'        => array(
				'label'   => 'xAI Grok',
				'short'   => 'Grok',
				'api'     => 'chat',
				'base'    => 'https://api.x.ai/v1',
				'key_url' => 'https://console.x.ai',
				'key_ph'  => 'xai-…',
				'model'   => 'grok-4',
				'models'  => array( 'grok-4' => 'Grok 4' ),
			),
			'deepseek'   => array(
				'label'   => 'DeepSeek',
				'short'   => 'DeepSeek',
				'api'     => 'chat',
				'base'    => 'https://api.deepseek.com',
				'key_url' => 'https://platform.deepseek.com/api_keys',
				'key_ph'  => 'sk-…',
				'model'   => 'deepseek-chat',
				'models'  => array( 'deepseek-chat' => 'DeepSeek Chat' ),
			),
			'mistral'    => array(
				'label'   => 'Mistral',
				'short'   => 'Mistral',
				'api'     => 'chat',
				'base'    => 'https://api.mistral.ai/v1',
				'key_url' => 'https://console.mistral.ai/api-keys',
				'key_ph'  => 'Paste key',
				'model'   => 'mistral-medium-latest',
				'models'  => array(
					'mistral-medium-latest' => 'Mistral Medium (latest)',
					'mistral-large-latest'  => 'Mistral Large (latest)',
				),
			),
			'groq'       => array(
				'label'   => 'Groq',
				'short'   => 'Groq',
				'api'     => 'chat',
				'base'    => 'https://api.groq.com/openai/v1',
				'key_url' => 'https://console.groq.com/keys',
				'key_ph'  => 'gsk_…',
				'model'   => 'openai/gpt-oss-120b',
				'models'  => array( 'openai/gpt-oss-120b' => 'GPT-OSS 120B' ),
			),
			'openrouter' => array(
				'label'   => 'OpenRouter (hundreds of models)',
				'short'   => 'OpenRouter',
				'api'     => 'chat',
				'base'    => 'https://openrouter.ai/api/v1',
				'key_url' => 'https://openrouter.ai/keys',
				'key_ph'  => 'sk-or-…',
				'model'   => 'openrouter/auto',
				'models'  => array( 'openrouter/auto' => 'Auto (OpenRouter picks)' ),
				'note'    => 'One key for models from every lab. Pick a model that supports tool calling.',
			),
			'custom'     => array(
				'label'      => 'Custom / local (OpenAI-compatible)',
				'short'      => 'Custom',
				'api'        => 'chat',
				'base'       => '',
				'key_url'    => '',
				'key_ph'     => 'Leave empty if not needed',
				'model'      => '',
				'models'     => array(),
				'key_opt'    => true,
				'note'       => 'Ollama, LM Studio, vLLM, Azure OpenAI or any server with an OpenAI-style /chat/completions endpoint. The model must support tool calling.',
			),
		);
		return apply_filters( 'wpc_providers', $p );
	}

	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** The provider that runs agent jobs. */
	public static function active() {
		$id = (string) WPC_Plugin::get( 'provider' );
		return self::get( $id ) ? $id : 'anthropic';
	}

	public static function model( $id ) {
		$models = (array) WPC_Plugin::get( 'models' );
		$p      = self::get( $id );
		if ( ! empty( $models[ $id ] ) ) {
			return (string) $models[ $id ];
		}
		return $p ? (string) $p['model'] : '';
	}

	public static function base_url( $id ) {
		if ( 'custom' === $id ) {
			return untrailingslashit( (string) WPC_Plugin::get( 'custom_base_url' ) );
		}
		$p = self::get( $id );
		return $p ? untrailingslashit( $p['base'] ) : '';
	}

	/** Has everything it needs to run a job. */
	public static function ready( $id ) {
		$p = self::get( $id );
		if ( ! $p || '' === self::base_url( $id ) || '' === self::model( $id ) ) {
			return false;
		}
		return ! empty( $p['key_opt'] ) || '' !== WPC_Plugin::provider_key( $id );
	}

	/** Has the owner set this provider up at all (key saved, or base URL for custom). */
	public static function configured( $id ) {
		return 'custom' === $id ? '' !== self::base_url( $id ) : '' !== WPC_Plugin::provider_key( $id );
	}

	public static function label( $id, $with_model = false ) {
		$p = self::get( $id );
		$l = $p ? $p['short'] : $id;
		return $with_model ? $l . ' · ' . self::model( $id ) : $l;
	}

	/* ---------- Conversation shape ---------- */

	public static function start( $id, $prompt ) {
		return array(
			array(
				'role'    => 'user',
				'content' => $prompt,
			),
		);
	}

	/**
	 * Tool results to add after a step. Each result: id, name, content, is_error.
	 */
	public static function results_items( $id, $results ) {
		$p = self::get( $id );
		switch ( $p ? $p['api'] : '' ) {
			case 'anthropic':
				$blocks = array();
				foreach ( $results as $r ) {
					$blocks[] = array(
						'type'        => 'tool_result',
						'tool_use_id' => $r['id'],
						'content'     => $r['content'],
						'is_error'    => ! empty( $r['is_error'] ),
					);
				}
				return array( array( 'role' => 'user', 'content' => $blocks ) );

			case 'responses':
				$items = array();
				foreach ( $results as $r ) {
					$items[] = array(
						'type'    => 'function_call_output',
						'call_id' => $r['id'],
						'output'  => ( ! empty( $r['is_error'] ) ? 'ERROR: ' : '' ) . $r['content'],
					);
				}
				return $items;

			default:
				$items = array();
				foreach ( $results as $r ) {
					$m = array(
						'role'         => 'tool',
						'tool_call_id' => $r['id'],
						'content'      => ( ! empty( $r['is_error'] ) ? 'ERROR: ' : '' ) . $r['content'],
					);
					if ( 'mistral' === $id ) {
						$m['name'] = $r['name'];
					}
					$items[] = $m;
				}
				return $items;
		}
	}

	/* ---------- Calling the API ---------- */

	/**
	 * One model turn.
	 *
	 * @param array $tools Generic tools: name, description, schema.
	 * @return array|WP_Error { append: array, texts: string[], calls: array[] (id, name, input) }
	 */
	public static function call( $id, $messages, $tools, $system, $max_tokens = 8000 ) {
		$p = self::get( $id );
		if ( ! $p ) {
			return new WP_Error( 'wpc_provider', 'Unknown AI provider "' . $id . '".' );
		}
		if ( ! self::ready( $id ) ) {
			return new WP_Error( 'wpc_no_key', $p['short'] . ' is not set up yet. Add its API key in WP-Connect → Settings.' );
		}
		switch ( $p['api'] ) {
			case 'anthropic':
				return self::call_anthropic( $id, $messages, $tools, $system, $max_tokens );
			case 'responses':
				return self::call_responses( $id, $messages, $tools, $system, $max_tokens );
			default:
				return self::call_chat( $id, $messages, $tools, $system, $max_tokens );
		}
	}

	/** Quick check that the key and model work. */
	public static function test( $id ) {
		$r = self::call( $id, self::start( $id, 'Reply with the single word: ready' ), array(), 'You are a connection test.', 200 );
		return is_wp_error( $r ) ? $r : true;
	}

	private static function headers( $id ) {
		$key = WPC_Plugin::provider_key( $id );
		if ( 'anthropic' === $id ) {
			return array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			);
		}
		$h = array( 'content-type' => 'application/json' );
		if ( '' !== $key ) {
			$h['authorization'] = 'Bearer ' . $key;
		}
		if ( 'openrouter' === $id ) {
			$h['HTTP-Referer'] = home_url( '/' );
			$h['X-Title']      = 'WP-Connect';
		}
		return $h;
	}

	private static function request( $id, $method, $path, $body = null ) {
		$p    = self::get( $id );
		$args = array(
			'method'  => $method,
			'timeout' => 'GET' === $method ? 20 : 150,
			'headers' => self::headers( $id ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::base_url( $id ) . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'wpc_api', 'Could not reach ' . $p['short'] . ': ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = 'HTTP ' . $code;
			if ( isset( $data['error']['message'] ) ) {
				$msg = $data['error']['message'];
			} elseif ( isset( $data[0]['error']['message'] ) ) {
				$msg = $data[0]['error']['message']; // Gemini sometimes wraps errors in a list.
			} elseif ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
				$msg = $data['message'];
			} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$msg = $data['error'];
			} elseif ( isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
				$msg = $data['detail'];
			}
			// Gemini and Grok answer a bad key with 400 instead of 401.
			if ( 401 === $code || 403 === $code || ( 400 === $code && preg_match( '/api[ _-]?key/i', $msg ) ) ) {
				$msg = 'The API key was rejected (' . $msg . '). Check it in WP-Connect → Settings.';
			} elseif ( 404 === $code ) {
				$msg .= ' (Check the model name "' . self::model( $id ) . '".)';
			}
			return new WP_Error( 'wpc_api', $p['short'] . ' error: ' . WPC_Abilities::clip( $msg, 500 ) );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wpc_api', 'Unexpected reply from ' . $p['short'] . '.' );
		}
		return $data;
	}

	/** JSON-decoded history turns {} into []; put objects back where the API needs them. */
	private static function obj( $v ) {
		return ( is_array( $v ) && empty( $v ) ) ? new stdClass() : $v;
	}

	private static function schema( $s ) {
		$s = is_array( $s ) ? $s : array( 'type' => 'object' );
		if ( ! isset( $s['type'] ) ) {
			$s['type'] = 'object';
		}
		$s['properties'] = isset( $s['properties'] ) ? self::obj( $s['properties'] ) : new stdClass();
		return $s;
	}

	/* Anthropic Messages API */

	private static function call_anthropic( $id, $messages, $tools, $system, $max_tokens ) {
		foreach ( $messages as &$m ) {
			if ( is_array( $m['content'] ) ) {
				foreach ( $m['content'] as &$b ) {
					if ( isset( $b['type'] ) && 'tool_use' === $b['type'] ) {
						$b['input'] = self::obj( isset( $b['input'] ) ? $b['input'] : array() );
					}
				}
				unset( $b );
			}
		}
		unset( $m );
		$body = array(
			'model'      => self::model( $id ),
			'max_tokens' => $max_tokens,
			'system'     => $system,
			'messages'   => $messages,
		);
		if ( $tools ) {
			$body['tools'] = array();
			foreach ( $tools as $t ) {
				$body['tools'][] = array(
					'name'         => $t['name'],
					'description'  => $t['description'],
					'input_schema' => self::schema( $t['schema'] ),
				);
			}
		}
		$data = self::request( $id, 'POST', '/messages', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return new WP_Error( 'wpc_api', 'Unexpected reply from Claude.' );
		}
		$out = array(
			'append' => array( array( 'role' => 'assistant', 'content' => $data['content'] ) ),
			'texts'  => array(),
			'calls'  => array(),
		);
		foreach ( $data['content'] as $block ) {
			if ( 'text' === $block['type'] && '' !== trim( $block['text'] ) ) {
				$out['texts'][] = $block['text'];
			} elseif ( 'tool_use' === $block['type'] ) {
				$out['calls'][] = array(
					'id'    => $block['id'],
					'name'  => $block['name'],
					'input' => (array) $block['input'],
				);
			}
		}
		return $out;
	}

	/* OpenAI Responses API (GPT, Codex) */

	private static function call_responses( $id, $messages, $tools, $system, $max_tokens ) {
		$body = array(
			'model'             => self::model( $id ),
			'instructions'      => $system,
			'input'             => $messages,
			'max_output_tokens' => max( 200, $max_tokens ),
		);
		if ( $tools ) {
			$body['tools'] = array();
			foreach ( $tools as $t ) {
				$body['tools'][] = array(
					'type'        => 'function',
					'name'        => $t['name'],
					'description' => $t['description'],
					'parameters'  => self::schema( $t['schema'] ),
					'strict'      => false,
				);
			}
		}
		$data = self::request( $id, 'POST', '/responses', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['output'] ) || ! is_array( $data['output'] ) ) {
			return new WP_Error( 'wpc_api', 'Unexpected reply from OpenAI.' );
		}
		$out = array(
			'append' => array(),
			'texts'  => array(),
			'calls'  => array(),
		);
		foreach ( $data['output'] as $item ) {
			$type = isset( $item['type'] ) ? $item['type'] : '';
			if ( 'message' === $type ) {
				$out['append'][] = $item;
				foreach ( (array) $item['content'] as $c ) {
					if ( isset( $c['type'], $c['text'] ) && 'output_text' === $c['type'] && '' !== trim( $c['text'] ) ) {
						$out['texts'][] = $c['text'];
					}
				}
			} elseif ( 'function_call' === $type ) {
				$out['append'][] = $item;
				$args            = json_decode( (string) $item['arguments'], true );
				$out['calls'][]  = array(
					'id'    => $item['call_id'],
					'name'  => $item['name'],
					'input' => is_array( $args ) ? $args : array(),
				);
			} elseif ( 'reasoning' === $type ) {
				$out['append'][] = $item; // Reasoning models need these passed back alongside their calls.
			}
		}
		return $out;
	}

	/* OpenAI-style Chat Completions (Gemini, Grok, DeepSeek, Mistral, Groq, OpenRouter, local) */

	private static function call_chat( $id, $messages, $tools, $system, $max_tokens ) {
		$body = array(
			'model'    => self::model( $id ),
			'messages' => array_merge( array( array( 'role' => 'system', 'content' => $system ) ), $messages ),
		);
		if ( $tools ) {
			$body['tools'] = array();
			foreach ( $tools as $t ) {
				$body['tools'][] = array(
					'type'     => 'function',
					'function' => array(
						'name'        => $t['name'],
						'description' => $t['description'],
						'parameters'  => self::schema( $t['schema'] ),
					),
				);
			}
		}
		$data = self::request( $id, 'POST', '/chat/completions', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['choices'][0]['message'] ) ) {
			return new WP_Error( 'wpc_api', 'Unexpected reply from ' . self::label( $id ) . '.' );
		}
		$msg = $data['choices'][0]['message'];

		// Keep only the fields every provider accepts back, plus Gemini's thought signatures.
		$keep = array(
			'role'    => 'assistant',
			'content' => isset( $msg['content'] ) && is_string( $msg['content'] ) ? $msg['content'] : '',
		);
		$out  = array(
			'append' => array(),
			'texts'  => array(),
			'calls'  => array(),
		);
		if ( '' !== trim( $keep['content'] ) ) {
			$out['texts'][] = $keep['content'];
		}
		if ( ! empty( $msg['tool_calls'] ) && is_array( $msg['tool_calls'] ) ) {
			$keep['tool_calls'] = array();
			foreach ( $msg['tool_calls'] as $i => $tc ) {
				if ( empty( $tc['function']['name'] ) ) {
					continue;
				}
				$call_id = ! empty( $tc['id'] ) ? (string) $tc['id'] : 'call_' . wp_generate_password( 12, false ) . $i;
				$argstr  = isset( $tc['function']['arguments'] ) ? $tc['function']['arguments'] : '';
				$args    = is_array( $argstr ) ? $argstr : json_decode( (string) $argstr, true );
				$entry   = array(
					'id'       => $call_id,
					'type'     => 'function',
					'function' => array(
						'name'      => $tc['function']['name'],
						'arguments' => is_string( $argstr ) && '' !== $argstr ? $argstr : wp_json_encode( self::obj( is_array( $args ) ? $args : array() ) ),
					),
				);
				if ( isset( $tc['extra_content'] ) ) {
					$entry['extra_content'] = $tc['extra_content'];
				}
				$keep['tool_calls'][] = $entry;
				$out['calls'][]       = array(
					'id'    => $call_id,
					'name'  => $tc['function']['name'],
					'input' => is_array( $args ) ? $args : array(),
				);
			}
			if ( ! $keep['tool_calls'] ) {
				unset( $keep['tool_calls'] );
			}
		}
		if ( ! empty( $msg['reasoning_content'] ) && ! empty( $keep['tool_calls'] ) ) {
			$keep['reasoning_content'] = $msg['reasoning_content']; // DeepSeek thinking mode needs it back during tool use.
		}
		$out['append'][] = $keep;
		return $out;
	}

	/* ---------- Model list ---------- */

	/** Model ids available to the saved key, for the settings picker. */
	public static function list_models( $id ) {
		if ( ! self::configured( $id ) ) {
			return new WP_Error( 'wpc_no_key', 'Save a key first.' );
		}
		$data = self::request( $id, 'GET', '/models' . ( 'anthropic' === $id ? '?limit=100' : '' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = isset( $data['data'] ) ? $data['data'] : ( isset( $data['models'] ) ? $data['models'] : array() );
		$ids  = array();
		foreach ( (array) $rows as $r ) {
			$m = isset( $r['id'] ) ? $r['id'] : ( isset( $r['name'] ) ? $r['name'] : '' );
			$m = preg_replace( '#^models/#', '', (string) $m );
			if ( '' === $m ) {
				continue;
			}
			// Skip models that can't run an agent (images, audio, embeddings, moderation).
			if ( preg_match( '/(embed|tts|whisper|dall-e|image|audio|moderation|transcribe|realtime|search|aqa|imagen|veo|guard)/i', $m ) ) {
				continue;
			}
			$ids[] = $m;
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return $ids;
	}
}
