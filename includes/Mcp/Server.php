<?php
/**
 * JSON-RPC 2.0 Model Context Protocol (MCP) Server Engine.
 *
 * @package WpMcp\Mcp
 */

namespace WpMcp\Mcp;

use WpMcp\Audit\AuditLogger;
use WpMcp\Audit\SnapshotManager;
use WpMcp\Plugin;
use WpMcp\Security\Guard;
use WpMcp\Security\TokenManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes MCP JSON-RPC 2.0 requests and executes guarded tools/resources/prompts.
 */
class Server {

	/**
	 * Supported MCP specification revision.
	 */
	public const PROTOCOL_VERSION = '2025-03-26';

	private Registry $registry;
	private Guard $guard;
	private AuditLogger $audit_logger;
	private SnapshotManager $snapshot_manager;
	private TokenManager $token_manager;

	public function __construct(
		Registry $registry,
		Guard $guard,
		AuditLogger $audit_logger,
		SnapshotManager $snapshot_manager
	) {
		$this->registry         = $registry;
		$this->guard            = $guard;
		$this->audit_logger     = $audit_logger;
		$this->snapshot_manager = $snapshot_manager;
		$this->token_manager    = new TokenManager();
	}

	/**
	 * Handle a single or batched JSON-RPC 2.0 payload.
	 *
	 * @param mixed                $payload      Decoded JSON payload.
	 * @param array<string, mixed> $auth_context Authenticated caller metadata.
	 * @return array<string, mixed>|array<int, array<string, mixed>>|null Null for notifications.
	 */
	public function handle_payload( $payload, array $auth_context ) {
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			return $this->jsonrpc_error( null, -32600, 'Invalid JSON-RPC Request.' );
		}

		// Handle JSON-RPC batch requests.
		if ( array_keys( $payload ) === range( 0, count( $payload ) - 1 ) ) {
			$responses = [];
			foreach ( $payload as $item ) {
				$resp = $this->handle_single_request( $item, $auth_context );
				if ( null !== $resp ) {
					$responses[] = $resp;
				}
			}
			return empty( $responses ) ? null : $responses;
		}

		return $this->handle_single_request( $payload, $auth_context );
	}

	/**
	 * Dispatch an individual JSON-RPC 2.0 message.
	 *
	 * @param mixed                $msg          Single message.
	 * @param array<string, mixed> $auth_context Caller context.
	 * @return array<string, mixed>|null
	 */
	private function handle_single_request( $msg, array $auth_context ): ?array {
		if ( ! is_array( $msg ) || '2.0' !== (string) ( $msg['jsonrpc'] ?? '' ) || empty( $msg['method'] ) ) {
			return $this->jsonrpc_error( $msg['id'] ?? null, -32600, 'Invalid JSON-RPC 2.0 request envelope.' );
		}

		$id     = $msg['id'] ?? null;
		$method = (string) $msg['method'];
		$params = is_array( $msg['params'] ?? null ) ? $msg['params'] : [];

		// Notifications have no id and do not return a response payload.
		if ( 0 === strpos( $method, 'notifications/' ) && null === $id ) {
			return null;
		}

		switch ( $method ) {
			case 'initialize':
				return $this->jsonrpc_result(
					$id,
					[
						'protocolVersion' => self::PROTOCOL_VERSION,
						'capabilities'    => [
							'tools'       => [ 'listChanged' => true ],
							'resources'   => [ 'subscribe' => true, 'listChanged' => true ],
							'prompts'     => [ 'listChanged' => true ],
							'logging'     => new \stdClass(),
							'completions' => new \stdClass(),
						],
						'serverInfo'      => [
							'name'    => 'rickmcp',
							'version' => WP_MCP_VERSION,
						],
						'instructions'    => sprintf(
							'Connected to WordPress site "%s" (%s). Prefer read-only tools first, and always inspect dry_run previews before confirming bulk or critical mutations.',
							get_bloginfo( 'name' ),
							home_url()
						),
					]
				);

			case 'ping':
				return $this->jsonrpc_result( $id, new \stdClass() );

			case 'tools/list':
				return $this->jsonrpc_result(
					$id,
					[ 'tools' => $this->registry->get_visible_tools_for_mcp( $auth_context ) ]
				);

			case 'tools/call':
				return $this->execute_tool_call( $id, $params, $auth_context );

			case 'resources/list':
				return $this->jsonrpc_result(
					$id,
					[ 'resources' => $this->registry->get_visible_resources_for_mcp( $auth_context ) ]
				);

			case 'resources/templates/list':
				return $this->jsonrpc_result(
					$id,
					[ 'resourceTemplates' => $this->registry->get_resource_templates_for_mcp() ]
				);

			case 'resources/read':
				return $this->execute_resource_read( $id, $params, $auth_context );

			case 'prompts/list':
				return $this->jsonrpc_result(
					$id,
					[ 'prompts' => $this->registry->get_prompts_for_mcp() ]
				);

			case 'prompts/get':
				return $this->execute_prompt_get( $id, $params );

			case 'logging/setLevel':
				return $this->execute_set_log_level( $id, $params );

			case 'resources/subscribe':
				return $this->execute_resource_subscribe( $id, $params, true );

			case 'resources/unsubscribe':
				return $this->execute_resource_subscribe( $id, $params, false );

			case 'completion/complete':
				return $this->execute_completion_complete( $id, $params );

			default:
				return $this->jsonrpc_error( $id, -32601, sprintf( 'Method not found: %s', $method ) );
		}
	}

	/**
	 * Execute a registered tool with authorization, snapshots, and audit logging.
	 *
	 * @param mixed                $id           JSON-RPC request ID.
	 * @param array<string, mixed> $params       Call params (`name`, `arguments`).
	 * @param array<string, mixed> $auth_context Caller context.
	 * @return array<string, mixed>
	 */
	private function execute_tool_call( $id, array $params, array $auth_context ): array {
		$tool_name = sanitize_key( (string) ( $params['name'] ?? '' ) );
		$args      = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : [];

		if ( '' === $tool_name ) {
			return $this->jsonrpc_error( $id, -32602, 'Missing required tool name.' );
		}

		$tool = $this->registry->get_tool( $tool_name );
		if ( null === $tool ) {
			return $this->jsonrpc_error( $id, -32602, sprintf( 'Unknown MCP tool: %s', $tool_name ) );
		}

		$authz = $this->guard->authorize_tool_call( $tool, $auth_context, $args );
		if ( is_wp_error( $authz ) ) {
			$this->audit_logger->log(
				[
					'user_id'        => $auth_context['user_id'] ?? 0,
					'token_id'       => $auth_context['token_id'] ?? 0,
					'tool_name'      => $tool_name,
					'module'         => $tool['module'],
					'risk_tier'      => $tool['risk_tier'],
					'status'         => 'denied',
					'args'           => $args,
					'result_summary' => $authz->get_error_message(),
					'ip_address'     => $auth_context['ip'] ?? '',
				]
			);

			return $this->tool_error_result( $id, $authz->get_error_message(), $authz->get_error_code() );
		}

		// Optional pre-mutation snapshot resolution.
		$snapshot    = null;
		$target_type = null;
		$target_id   = null;

		if ( is_callable( $tool['snapshot'] ?? null ) && empty( $args['dry_run'] ) ) {
			$target_info = call_user_func( $tool['snapshot'], $args );
			if ( is_array( $target_info ) && ! empty( $target_info['type'] ) && isset( $target_info['id'] ) ) {
				$target_type = (string) $target_info['type'];
				$target_id   = $target_info['id'];
				$snapshot    = $this->snapshot_manager->capture(
					$target_type,
					$target_id,
					is_array( $target_info['context'] ?? null ) ? $target_info['context'] : []
				);
			}
		}

		try {
			$result = call_user_func( $tool['callback'], $args, $this->guard, $auth_context );
		} catch ( \Throwable $e ) {
			$this->audit_logger->log(
				[
					'user_id'        => $auth_context['user_id'] ?? 0,
					'token_id'       => $auth_context['token_id'] ?? 0,
					'tool_name'      => $tool_name,
					'module'         => $tool['module'],
					'risk_tier'      => $tool['risk_tier'],
					'status'         => 'error',
					'args'           => $args,
					'result_summary' => $e->getMessage(),
					'target_type'    => $target_type,
					'target_id'      => $target_id,
					'ip_address'     => $auth_context['ip'] ?? '',
				]
			);

			return $this->tool_error_result( $id, 'Internal execution error: ' . $e->getMessage(), 'wp_mcp_exception' );
		}

		if ( is_wp_error( $result ) ) {
			$this->audit_logger->log(
				[
					'user_id'        => $auth_context['user_id'] ?? 0,
					'token_id'       => $auth_context['token_id'] ?? 0,
					'tool_name'      => $tool_name,
					'module'         => $tool['module'],
					'risk_tier'      => $tool['risk_tier'],
					'status'         => 'error',
					'args'           => $args,
					'result_summary' => $result->get_error_message(),
					'target_type'    => $target_type,
					'target_id'      => $target_id,
					'ip_address'     => $auth_context['ip'] ?? '',
				]
			);

			return $this->tool_error_result( $id, $result->get_error_message(), (string) $result->get_error_code() );
		}

		$is_dry_run = is_array( $result ) && ( 'dry_run_preview' === ( $result['status'] ?? '' ) );
		if ( null === $target_id && is_array( $result ) && isset( $result['id'] ) ) {
			$target_id = $result['id'];
		}

		$this->audit_logger->log(
			[
				'user_id'        => $auth_context['user_id'] ?? 0,
				'token_id'       => $auth_context['token_id'] ?? 0,
				'tool_name'      => $tool_name,
				'module'         => $tool['module'],
				'risk_tier'      => $tool['risk_tier'],
				'status'         => $is_dry_run ? 'dry_run' : 'success',
				'args'           => $args,
				'result_summary' => is_string( $result ) ? $result : (string) wp_json_encode( $result ),
				'target_type'    => $target_type,
				'target_id'      => $target_id,
				'snapshot'       => $is_dry_run ? null : $snapshot,
				'ip_address'     => $auth_context['ip'] ?? '',
			]
		);

		$encoded = is_string( $result ) ? $result : (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( ! $is_dry_run ) {
			/**
			 * Fires after an MCP tool executes successfully.
			 *
			 * @param array<string, mixed> $tool         Tool metadata.
			 * @param array<string, mixed> $args         Call arguments.
			 * @param mixed                $result       Tool result.
			 * @param array<string, mixed> $auth_context Caller context.
			 */
			do_action( 'wp_mcp_after_tool_execute', $tool, $args, $result, $auth_context );
		}

		return $this->jsonrpc_result(
			$id,
			[
				'content' => [
					[
						'type' => 'text',
						'text' => $encoded,
					],
				],
				'isError' => false,
			]
		);
	}

	/**
	 * Read an MCP resource URI.
	 *
	 * @param mixed                $id           JSON-RPC ID.
	 * @param array<string, mixed> $params       Params containing `uri`.
	 * @param array<string, mixed> $auth_context Caller context.
	 * @return array<string, mixed>
	 */
	private function execute_resource_read( $id, array $params, array $auth_context ): array {
		$uri = trim( (string) ( $params['uri'] ?? '' ) );
		if ( '' === $uri ) {
			return $this->jsonrpc_error( $id, -32602, 'Missing required resource URI.' );
		}

		$res = $this->registry->find_resource_or_template( $uri );
		if ( null === $res ) {
			return $this->jsonrpc_error( $id, -32002, sprintf( 'Resource not found: %s', $uri ) );
		}

		if ( ! Plugin::is_module_enabled( (string) $res['module'] ) ) {
			return $this->jsonrpc_error( $id, -32003, 'Module for requested resource is disabled.' );
		}

		$scopes = is_array( $auth_context['scopes'] ?? null ) ? $auth_context['scopes'] : [];
		if ( ! $this->token_manager->scopes_allow_tool( $scopes, [ 'module' => $res['module'], 'risk_tier' => 'safe' ] ) ) {
			return $this->jsonrpc_error( $id, -32003, 'Insufficient token scope for this resource.' );
		}

		$cap = (string) $res['capability'];
		if ( '' !== $cap && ! current_user_can( $cap ) ) {
			return $this->jsonrpc_error( $id, -32003, 'WordPress user lacks required capability for this resource.' );
		}

		$data = call_user_func( $res['callback'], $uri );
		$text = is_string( $data ) ? $data : (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return $this->jsonrpc_result(
			$id,
			[
				'contents' => [
					[
						'uri'      => $res['uri'],
						'mimeType' => $res['mimeType'],
						'text'     => $text,
					],
				],
			]
		);
	}

	/**
	 * Render a registered MCP prompt template.
	 *
	 * @param mixed                $id     JSON-RPC ID.
	 * @param array<string, mixed> $params Prompt name and arguments.
	 * @return array<string, mixed>
	 */
	private function execute_prompt_get( $id, array $params ): array {
		$name = sanitize_key( (string) ( $params['name'] ?? '' ) );
		$args = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : [];

		$prompt = $this->registry->get_prompt( $name );
		if ( null === $prompt ) {
			return $this->jsonrpc_error( $id, -32602, sprintf( 'Prompt not found: %s', $name ) );
		}

		$messages = call_user_func( $prompt['callback'], $args );

		return $this->jsonrpc_result(
			$id,
			[
				'description' => $prompt['description'],
				'messages'    => $messages,
			]
		);
	}

	/**
	 * Build a standard JSON-RPC success response.
	 *
	 * @param mixed $id     Request ID.
	 * @param mixed $result Result payload.
	 * @return array<string, mixed>
	 */
	private function jsonrpc_result( $id, $result ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		];
	}

	/**
	 * Build an MCP tool-level error payload (`isError: true`).
	 *
	 * @param mixed  $id      Request ID.
	 * @param string $message Error details.
	 * @param string $code    Error identifier.
	 * @return array<string, mixed>
	 */
	private function tool_error_result( $id, string $message, string $code ): array {
		return $this->jsonrpc_result(
			$id,
			[
				'content' => [
					[
						'type' => 'text',
						'text' => (string) wp_json_encode(
							[
								'error'   => true,
								'code'    => $code,
								'message' => $message,
							],
							JSON_UNESCAPED_UNICODE
						),
					],
				],
				'isError' => true,
			]
		);
	}

	/**
	 * Build a JSON-RPC protocol error response.
	 *
	 * @param mixed  $id      Request ID.
	 * @param int    $code    JSON-RPC numeric error code.
	 * @param string $message Error message.
	 * @return array<string, mixed>
	 */
	private function jsonrpc_error( $id, int $code, string $message ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => [
				'code'    => $code,
				'message' => $message,
			],
		];
	}

	/**
	 * Handle MCP logging/setLevel request.
	 *
	 * @param mixed                $id     Request ID.
	 * @param array<string, mixed> $params Params containing `level`.
	 */
	private function execute_set_log_level( $id, array $params ): array {
		$level   = strtolower( sanitize_key( (string) ( $params['level'] ?? '' ) ) );
		$allowed = [ 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency' ];

		if ( ! in_array( $level, $allowed, true ) ) {
			return $this->jsonrpc_error( $id, -32602, 'Invalid log level. Expected one of: ' . implode( ', ', $allowed ) );
		}

		update_option( 'wp_mcp_log_level', $level, false );

		return $this->jsonrpc_result( $id, new \stdClass() );
	}

	/**
	 * Handle MCP resources/subscribe and resources/unsubscribe requests.
	 *
	 * @param mixed                $id        Request ID.
	 * @param array<string, mixed> $params    Params containing `uri`.
	 * @param bool                 $subscribe True to subscribe, false to unsubscribe.
	 */
	private function execute_resource_subscribe( $id, array $params, bool $subscribe ): array {
		$uri = esc_url_raw( trim( (string) ( $params['uri'] ?? '' ) ) );
		if ( '' === $uri ) {
			return $this->jsonrpc_error( $id, -32602, 'Missing required resource uri.' );
		}

		$subs = get_option( 'wp_mcp_resource_subscriptions', [] );
		$subs = is_array( $subs ) ? $subs : [];

		if ( $subscribe ) {
			if ( ! in_array( $uri, $subs, true ) ) {
				$subs[] = $uri;
			}
		} else {
			$subs = array_values( array_diff( $subs, [ $uri ] ) );
		}

		update_option( 'wp_mcp_resource_subscriptions', $subs, false );

		return $this->jsonrpc_result( $id, new \stdClass() );
	}

	/**
	 * Handle MCP completion/complete request for prompt and resource template arguments.
	 *
	 * @param mixed                $id     Request ID.
	 * @param array<string, mixed> $params Completion request params.
	 */
	private function execute_completion_complete( $id, array $params ): array {
		$ref      = is_array( $params['ref'] ?? null ) ? $params['ref'] : [];
		$arg      = is_array( $params['argument'] ?? null ) ? $params['argument'] : [];
		$ref_type = (string) ( $ref['type'] ?? '' );
		$arg_name = (string) ( $arg['name'] ?? '' );
		$prefix   = strtolower( (string) ( $arg['value'] ?? '' ) );
		$values   = [];

		if ( 'ref/prompt' === $ref_type ) {
			if ( 'post_type' === $arg_name ) {
				$types  = get_post_types( [ 'public' => true ], 'names' );
				$values = is_array( $types ) ? array_values( $types ) : [ 'post', 'page' ];
			} elseif ( 'days' === $arg_name ) {
				$values = [ '7', '14', '30', '90' ];
			}
		} elseif ( 'ref/resource' === $ref_type ) {
			$uri = (string) ( $ref['uri'] ?? '' );
			if ( 'id' === $arg_name ) {
				$post_type = false !== strpos( $uri, 'woocommerce://orders' ) ? 'shop_order' : ( false !== strpos( $uri, 'woocommerce://products' ) ? 'product' : 'post' );
				$posts     = get_posts(
					[
						'post_type'      => $post_type,
						'post_status'    => 'any',
						'posts_per_page' => 20,
						'fields'         => 'ids',
					]
				);
				if ( is_array( $posts ) ) {
					$values = array_map( 'strval', $posts );
				}
			}
		}

		if ( '' !== $prefix ) {
			$values = array_values(
				array_filter(
					$values,
					static fn( string $v ): bool => 0 === strpos( strtolower( $v ), $prefix )
				)
			);
		}

		$values = array_slice( $values, 0, 100 );

		return $this->jsonrpc_result(
			$id,
			[
				'completion' => [
					'values'  => $values,
					'total'   => count( $values ),
					'hasMore' => false,
				],
			]
		);
	}

	/**
	 * Queue an MCP server notification (e.g., notifications/tools/list_changed).
	 *
	 * @param string               $method Notification method.
	 * @param array<string, mixed> $params Optional params.
	 */
	public static function queue_notification( string $method, array $params = [] ): void {
		$queue   = get_option( 'wp_mcp_notification_queue', [] );
		$queue   = is_array( $queue ) ? $queue : [];
		$queue[] = [
			'jsonrpc' => '2.0',
			'method'  => $method,
			'params'  => empty( $params ) ? new \stdClass() : $params,
		];
		update_option( 'wp_mcp_notification_queue', array_slice( $queue, -50 ), false );
	}

	/**
	 * Drain pending MCP notifications.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function drain_notifications(): array {
		$queue = get_option( 'wp_mcp_notification_queue', [] );
		if ( ! empty( $queue ) ) {
			update_option( 'wp_mcp_notification_queue', [], false );
		}
		return is_array( $queue ) ? $queue : [];
	}
}
