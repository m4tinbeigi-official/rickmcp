<?php
/**
 * Policy gatekeeper, SSRF validation, option allowlisting, and secret redaction.
 *
 * @package WpMcp\Security
 */

namespace WpMcp\Security;

use WpMcp\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces capability checks, risk tier policies, SSRF checks, and safe options boundaries.
 */
class Guard {

	/**
	 * Core WordPress options explicitly allowed for controlled updates.
	 */
	public const ALLOWED_OPTIONS = [
		'blogname',
		'blogdescription',
		'timezone_string',
		'date_format',
		'time_format',
		'start_of_week',
		'posts_per_page',
		'posts_per_rss',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'default_comment_status',
		'default_ping_status',
		'comment_moderation',
		'woocommerce_store_address',
		'woocommerce_store_city',
		'woocommerce_store_postcode',
		'woocommerce_currency',
		'woocommerce_manage_stock',
		'woocommerce_notify_low_stock_amount',
		'woocommerce_notify_no_stock_amount',
	];

	private ConfirmationManager $confirmation_manager;
	private TokenManager $token_manager;

	public function __construct( ConfirmationManager $confirmation_manager ) {
		$this->confirmation_manager = $confirmation_manager;
		$this->token_manager        = new TokenManager();
	}

	public function get_confirmation_manager(): ConfirmationManager {
		return $this->confirmation_manager;
	}

	/**
	 * Authorize whether the current caller can invoke the requested tool.
	 *
	 * @param array<string, mixed> $tool         Registered tool metadata.
	 * @param array<string, mixed> $auth_context Authenticated caller info.
	 * @param array<string, mixed> $args         Tool call arguments.
	 * @return true|\WP_Error
	 */
	public function authorize_tool_call( array $tool, array $auth_context, array $args ) {
		$module    = (string) ( $tool['module'] ?? 'core' );
		$tool_name = (string) ( $tool['name'] ?? '' );
		$settings  = Plugin::get_settings();

		if ( ! Plugin::is_module_enabled( $module ) ) {
			return new \WP_Error(
				'wp_mcp_module_disabled',
				sprintf(
					/* translators: %s: module name */
					__( 'Module "%s" is disabled. Enable it in RickMCP settings to use this tool.', 'rickmcp' ),
					$module
				)
			);
		}

		$disabled_tools = is_array( $settings['disabled_tools'] ?? null ) ? $settings['disabled_tools'] : [];
		if ( in_array( $tool_name, $disabled_tools, true ) ) {
			return new \WP_Error( 'wp_mcp_tool_disabled', __( 'This tool has been disabled by the site administrator.', 'rickmcp' ) );
		}

		if ( ! empty( $settings['read_only_mode'] ) ) {
			$is_read_only = ! empty( $tool['annotations']['readOnlyHint'] ) && 'safe' === (string) ( $tool['risk_tier'] ?? 'safe' );
			if ( ! $is_read_only ) {
				return new \WP_Error(
					'wp_mcp_read_only_mode',
					__( 'Global Read-Only Mode is active. All write, update, and delete operations are blocked.', 'rickmcp' )
				);
			}
		}

		$scopes = is_array( $auth_context['scopes'] ?? null ) ? $auth_context['scopes'] : [];
		if ( ! $this->token_manager->scopes_allow_tool( $scopes, $tool ) ) {
			return new \WP_Error( 'wp_mcp_insufficient_scope', __( 'Your API token scopes do not permit calling this tool.', 'rickmcp' ) );
		}

		$capability = (string) ( $tool['capability'] ?? 'manage_options' );
		if ( '' !== $capability && ! current_user_can( $capability ) ) {
			return new \WP_Error(
				'wp_mcp_forbidden',
				sprintf(
					/* translators: %s: WordPress capability slug */
					__( 'WordPress user lacks required capability: %s', 'rickmcp' ),
					$capability
				)
			);
		}

		/**
		 * Allow custom authorization policies before executing a tool.
		 *
		 * @param true|\WP_Error       $allowed      Current decision.
		 * @param array<string, mixed> $tool         Tool metadata.
		 * @param array<string, mixed> $args         Call arguments.
		 * @param array<string, mixed> $auth_context Auth metadata.
		 */
		return apply_filters( 'wp_mcp_before_tool_execute', true, $tool, $args, $auth_context );
	}

	/**
	 * Handle two-phase confirmation or Dry-Run preview for bulk/critical operations.
	 *
	 * @param string               $tool_name   Tool identifier.
	 * @param array<string, mixed> $args        Incoming arguments.
	 * @param array<string, mixed> $preview     Impact preview payload built by the tool.
	 * @param bool                 $require_cfm Whether confirmation is enforced when not dry_run.
	 * @return array<string, mixed>|null Preview payload to return immediately if dry_run/unconfirmed, or null to proceed.
	 */
	public function check_two_phase( string $tool_name, array $args, array $preview, bool $require_cfm = true ) {
		$settings = Plugin::get_settings();
		$enforce  = $require_cfm && ! empty( $settings['require_dry_run_for_bulk'] );
		$is_dry   = ! empty( $args['dry_run'] );

		if ( $is_dry || ( $enforce && empty( $args['confirmation_token'] ) ) ) {
			$user_id = get_current_user_id();
			$token   = $this->confirmation_manager->issue_token( $user_id, $tool_name, $args );

			return [
				'status'             => 'dry_run_preview',
				'requires_approval'  => true,
				'confirmation_token' => $token,
				'expires_in_seconds' => $this->confirmation_manager->get_ttl_seconds(),
				'preview'            => $preview,
				'instruction'        => __( 'Present this preview to the user. Re-run with dry_run=false and the exact confirmation_token only after explicit approval.', 'rickmcp' ),
			];
		}

		if ( $enforce ) {
			$verified = $this->confirmation_manager->consume_token(
				(string) ( $args['confirmation_token'] ?? '' ),
				get_current_user_id(),
				$tool_name,
				$args
			);
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
		}

		return null;
	}

	/**
	 * Validate a remote URL to prevent SSRF attacks against internal/private networks.
	 *
	 * @param string $url Target URL.
	 * @return true|\WP_Error
	 */
	public static function validate_remote_url( string $url ) {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return new \WP_Error( 'wp_mcp_invalid_url', __( 'URL cannot be empty.', 'rickmcp' ) );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new \WP_Error( 'wp_mcp_invalid_url', __( 'Malformed URL.', 'rickmcp' ) );
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return new \WP_Error( 'wp_mcp_invalid_scheme', __( 'Only HTTP and HTTPS URLs are allowed.', 'rickmcp' ) );
		}

		$host = strtolower( (string) $parts['host'] );
		if ( in_array( $host, [ 'localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254', 'metadata.google.internal' ], true ) ) {
			return new \WP_Error( 'wp_mcp_ssrf_blocked', __( 'Access to internal or metadata hosts is blocked.', 'rickmcp' ) );
		}

		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
			return new \WP_Error( 'wp_mcp_ssrf_blocked', __( 'URL failed WordPress HTTP safety validation.', 'rickmcp' ) );
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return new \WP_Error( 'wp_mcp_ssrf_blocked', __( 'Private or reserved IP addresses are blocked.', 'rickmcp' ) );
			}
		} elseif ( function_exists( 'gethostbynamel' ) ) {
			$ips = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $ips ) ) {
				foreach ( $ips as $resolved_ip ) {
					if ( ! filter_var( $resolved_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
						return new \WP_Error( 'wp_mcp_ssrf_blocked', __( 'Target hostname resolves to a private or reserved IP address.', 'rickmcp' ) );
					}
				}
			}
		}

		return true;
	}

	/**
	 * Check whether a WordPress option name is safe to read/write via system settings tools.
	 */
	public static function is_option_allowed( string $option_name ): bool {
		$option_name = sanitize_key( $option_name );
		if ( 0 === strpos( $option_name, 'wp_mcp_' ) ) {
			return false;
		}

		$allowed = (array) apply_filters( 'wp_mcp_allowed_options', self::ALLOWED_OPTIONS );
		return in_array( $option_name, $allowed, true );
	}

	/**
	 * Redact secrets, tokens, and credentials from diagnostic/log output.
	 */
	public static function redact_secrets( string $text ): string {
		$patterns = [
			'/wpmcp_live_[a-zA-Z0-9]+/i'                             => 'wpmcp_live_[REDACTED]',
			'/Bearer\s+[A-Za-z0-9\-\._~\+\/]+=*/i'                  => 'Bearer [REDACTED]',
			'/Basic\s+[A-Za-z0-9\+\/=]+/i'                           => 'Basic [REDACTED]',
			'/(password|passwd|pwd|secret|api_key|token|auth_key|nonce)\s*([=:])\s*[\'"]?([^\s\'"&,}]+)/i' => '$1$2[REDACTED]',
			'/(mysql|postgres|redis):\/\/[^@\s]+@/i'                  => '$1://[REDACTED]@',
		];

		return (string) preg_replace( array_keys( $patterns ), array_values( $patterns ), $text );
	}

	/**
	 * Redact secrets and optionally PII (emails, phone numbers) for audit logs.
	 */
	public static function redact_for_audit( string $text ): string {
		$redacted = self::redact_secrets( $text );
		$settings = Plugin::get_settings();

		if ( ! empty( $settings['redact_pii_in_logs'] ) ) {
			$redacted = (string) preg_replace(
				'/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
				'[REDACTED_EMAIL]',
				$redacted
			);
			$redacted = (string) preg_replace(
				'/(?<!\w)(?:\+?\d{1,3}[\s\-]?)?\(?\d{3}\)?[\s\-]?\d{3}[\s\-]?\d{4}(?!\w)/',
				'[REDACTED_PHONE]',
				$redacted
			);
		}

		return $redacted;
	}

	/**
	 * Check whether a post type is permitted by the allowed_post_types policy.
	 */
	public static function is_post_type_allowed( string $post_type ): bool {
		$settings = Plugin::get_settings();
		$raw      = trim( (string) ( $settings['allowed_post_types'] ?? '' ) );

		if ( '' === $raw ) {
			return true;
		}

		$allowed = array_filter( array_map( 'sanitize_key', preg_split( '/[\s,]+/', $raw ) ?: [] ) );
		if ( empty( $allowed ) ) {
			return true;
		}

		return in_array( sanitize_key( $post_type ), $allowed, true );
	}
}
