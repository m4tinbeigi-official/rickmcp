<?php
/**
 * Exhaustive Automated Test Suite for WP-MCP.
 *
 * @package WpMcp\Tests
 */

require_once __DIR__ . '/bootstrap.php';

use WpMcp\Activator;
use WpMcp\Plugin;
use WpMcp\Security\Guard;
use WpMcp\Security\TokenManager;

$passed = 0;
$failed = 0;

function assert_true( bool $cond, string $message ): void {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "  [PASS] {$message}\n";
	} else {
		++$failed;
		echo "  [FAIL] {$message}\n";
	}
}

function assert_same( $expected, $actual, string $message ): void {
	global $passed, $failed;
	if ( $expected === $actual ) {
		++$passed;
		echo "  [PASS] {$message}\n";
	} else {
		++$failed;
		echo "  [FAIL] {$message} (expected " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . ")\n";
	}
}

echo "Running WP-MCP Automated Test Suite...\n\n";

// --- 1. Activation & Default Safe Opt-In Settings ---
echo "1. Activation & Default Settings\n";
Activator::activate();
$settings = Plugin::get_settings();
assert_true( ! empty( $settings['enabled_modules']['content'] ), 'Content module enabled by default' );
assert_true( ! empty( $settings['enabled_modules']['woocommerce'] ), 'WooCommerce module enabled by default' );
assert_true( empty( $settings['enabled_modules']['users'] ), 'Users module disabled by default (Opt-In)' );
assert_true( empty( $settings['enabled_modules']['system'] ), 'System module disabled by default (Opt-In)' );
assert_true( empty( $settings['enabled_modules']['plugins'] ), 'Plugins module disabled by default (Opt-In)' );

// Boot plugin + third-party custom tool hook.
add_action(
	'wp_mcp_register_tools',
	static function ( \WpMcp\Mcp\Registry $registry ): void {
		$registry->register_tool(
			'custom_echo_tool',
			[
				'module'     => 'discovery',
				'title'      => 'Custom Hook Tool',
				'capability' => 'read',
				'risk_tier'  => 'safe',
				'callback'   => static fn( array $args ): array => [ 'echoed' => $args['msg'] ?? 'ok' ],
			]
		);
	}
);
$plugin = Plugin::instance();
$plugin->init();
$plugin->boot_registry();

// --- 2. Token Management & Authentication ---
echo "\n2. Scoped Token Management & Authenticator\n";
$tok_mgr    = $plugin->get_token_manager();
$full_tok   = $tok_mgr->create_token( 1, 'Full Admin', TokenManager::PRESETS['full_admin'], [ '127.0.0.1' ], 30 );
$ro_tok     = $tok_mgr->create_token( 2, 'Read Only Editor', TokenManager::PRESETS['read_only'] );
assert_true( ! is_wp_error( $full_tok ) && 0 === strpos( $full_tok['token'], 'wpmcp_live_' ), 'Full admin token generated with wpmcp_live_ prefix' );
assert_same( 2, count( $tok_mgr->list_tokens() ), 'Two tokens stored without plaintext exposure' );

$blocked_ip = $tok_mgr->verify_token( $full_tok['token'], '198.51.100.9' );
assert_true( is_wp_error( $blocked_ip ) && 'wp_mcp_ip_blocked' === $blocked_ip->get_error_code(), 'Token rejects unauthorized IP address' );

$req = new WP_REST_Request( 'POST', '/wp-mcp/v1/mcp' );
$req->set_header( 'Authorization', 'Bearer ' . $full_tok['token'] );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$auth_res = $plugin->get_rest_controller()->permission_mcp_request( $req );
assert_same( true, $auth_res, 'Bearer token passes REST permission_mcp_request' );
assert_same( 1, get_current_user_id(), 'Authenticator switches active WordPress user to token owner' );

// Test Application Password fallback.
$app_req = new WP_REST_Request( 'POST', '/wp-mcp/v1/mcp' );
$app_req->set_header( 'Authorization', 'Basic ' . base64_encode( 'admin:valid-app-pass' ) );
assert_same( true, $plugin->get_rest_controller()->permission_mcp_request( $app_req ), 'Application Password Basic Auth succeeds' );

// --- 3. MCP Handshake, Discovery & Scope Filtering ---
echo "\n3. MCP Protocol Handshake, Resources, Prompts & Scope Filtering\n";
$server = $plugin->get_server();
$init   = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize' ], [ 'scopes' => [ '*' ], 'user_id' => 1 ] );
assert_same( '2025-03-26', $init['result']['protocolVersion'] ?? '', 'initialize returns MCP 2025-03-26 protocolVersion' );
assert_same( 'rickmcp', $init['result']['serverInfo']['name'] ?? '', 'initialize identifies serverInfo.name as rickmcp' );

// Read-only token should only see safe tools (and never opt-in disabled modules).
wp_set_current_user( 2 );
$ro_tools_res = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list' ], [ 'scopes' => [ 'read' ], 'user_id' => 2 ] );
$ro_names     = array_column( $ro_tools_res['result']['tools'], 'name' );
assert_true( in_array( 'wp_mcp_list_posts', $ro_names, true ), 'Read-only scope sees wp_mcp_list_posts' );
assert_true( ! in_array( 'wp_mcp_create_post', $ro_names, true ), 'Read-only scope cannot see write tool wp_mcp_create_post' );
assert_true( ! in_array( 'wp_mcp_list_users', $ro_names, true ), 'Disabled opt-in module tool wp_mcp_list_users hidden' );

// Admin full scope sees custom hook tool & resources/prompts.
wp_set_current_user( 1 );
$full_tools = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list' ], [ 'scopes' => [ '*' ], 'user_id' => 1 ] );
$full_names = array_column( $full_tools['result']['tools'], 'name' );
assert_true( in_array( 'custom_echo_tool', $full_names, true ), 'Third-party hook wp_mcp_register_tools registers custom tool' );

$res_read = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 4, 'method' => 'resources/read', 'params' => [ 'uri' => 'wordpress://site/overview' ] ], [ 'scopes' => [ '*' ], 'user_id' => 1 ] );
assert_true( false !== strpos( $res_read['result']['contents'][0]['text'] ?? '', 'Test WordPress Store' ), 'resources/read returns live site overview JSON' );

$prompt_get = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 5, 'method' => 'prompts/get', 'params' => [ 'name' => 'woo_store_daily_briefing' ] ], [ 'scopes' => [ '*' ], 'user_id' => 1 ] );
assert_true( ! empty( $prompt_get['result']['messages'] ), 'prompts/get renders prompt messages' );

// --- 4. Content Creation, Snapshot Capture & 1-Click Rollback ---
echo "\n4. Content Creation, Gutenberg Blocks, Snapshot & 1-Click Rollback\n";
$ctx_admin = [ 'scopes' => [ '*' ], 'user_id' => 1, 'token_id' => $full_tok['id'], 'ip' => '127.0.0.1' ];
$created   = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 6,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_create_post',
			'arguments' => [
				'title'  => 'Original AI Article',
				'status' => 'publish',
				'blocks' => [
					[ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerHTML' => '<p>Hello MCP!</p>' ],
				],
			],
		],
	],
	$ctx_admin
);
$created_json = json_decode( $created['result']['content'][0]['text'], true );
$post_id      = (int) ( $created_json['id'] ?? 0 );
assert_true( $post_id > 0, 'wp_mcp_create_post created Gutenberg post #' . $post_id );
assert_true( false !== strpos( get_post( $post_id )->post_content, '<!-- wp:core/paragraph -->' ), 'Gutenberg blocks serialized properly' );

// Update post (captures pre-mutation snapshot).
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 7,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_update_post',
			'arguments' => [
				'post_id' => $post_id,
				'title'   => 'Mutated Wrong Title',
			],
		],
	],
	$ctx_admin
);
assert_same( 'Mutated Wrong Title', get_post( $post_id )->post_title, 'Post title updated before rollback' );

$logs    = $plugin->get_audit_logger()->get_logs( 10 );
$upd_log = null;
foreach ( $logs as $l ) {
	if ( 'wp_mcp_update_post' === $l['tool_name'] ) {
		$upd_log = $l;
		break;
	}
}
assert_true( null !== $upd_log && $upd_log['has_snapshot'], 'Audit log captured pre-mutation snapshot' );

$rb = $plugin->get_audit_logger()->rollback_log( $upd_log['id'] );
assert_true( ! is_wp_error( $rb ) && ! empty( $rb['restored'] ), '1-Click Rollback executed successfully' );
assert_same( 'Original AI Article', get_post( $post_id )->post_title, 'Rollback restored exact original post title' );

// --- 5. WooCommerce Variable Products & Two-Phase Dry-Run Bulk Pricing ---
echo "\n5. WooCommerce Variable Products & Two-Phase Dry-Run Guard\n";
$prod_call = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 8,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woo_create_product',
			'arguments' => [
				'name'          => 'AI Smart Mug',
				'type'          => 'variable',
				'regular_price' => '100',
				'variations'    => [
					[ 'sku' => 'MUG-BLK', 'regular_price' => '100', 'stock_quantity' => 15, 'attributes' => [ 'color' => 'Black' ] ],
				],
			],
		],
	],
	$ctx_admin
);
$prod_json = json_decode( $prod_call['result']['content'][0]['text'], true );
$prod_id   = (int) ( $prod_json['id'] ?? 0 );
assert_true( $prod_id > 0 && 1 === count( $prod_json['variations'] ), 'Variable WooCommerce product & variation created' );

// Dry-run bulk price update (+20%).
$dry_call = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 9,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woo_bulk_update_prices',
			'arguments' => [
				'product_ids'      => [ $prod_id ],
				'adjustment_type'  => 'percent',
				'adjustment_value' => 20,
				'dry_run'          => true,
			],
		],
	],
	$ctx_admin
);
$dry_json = json_decode( $dry_call['result']['content'][0]['text'], true );
assert_same( 'dry_run_preview', $dry_json['status'] ?? '', 'Bulk update returns dry_run_preview without mutating' );
assert_same( '100', wc_get_product( $prod_id )->get_regular_price(), 'Product price unchanged during dry_run' );

// Attempting execution with altered adjustment_value using original confirmation_token must fail!
$tamper_call = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 10,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woo_bulk_update_prices',
			'arguments' => [
				'product_ids'        => [ $prod_id ],
				'adjustment_type'    => 'percent',
				'adjustment_value'   => 99,
				'dry_run'            => false,
				'confirmation_token' => $dry_json['confirmation_token'],
			],
		],
	],
	$ctx_admin
);
assert_true( ! empty( $tamper_call['result']['isError'] ), 'Tampered arguments with confirmation token rejected' );

// Valid execution with identical parameters & confirmation_token.
$exec_call = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 11,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woo_bulk_update_prices',
			'arguments' => [
				'product_ids'        => [ $prod_id ],
				'adjustment_type'    => 'percent',
				'adjustment_value'   => 20,
				'dry_run'            => false,
				'confirmation_token' => $dry_json['confirmation_token'],
			],
		],
	],
	$ctx_admin
);
$exec_json = json_decode( $exec_call['result']['content'][0]['text'], true );
assert_same( 1, $exec_json['updated_count'] ?? 0, 'Confirmed bulk price update applied to 1 product' );
assert_same( '120', wc_get_product( $prod_id )->get_regular_price(), 'Product price accurately updated from 100 to 120' );

// --- 6. SSRF Guard, Secret Redaction, Option Allowlist, Self-Lockout & Kill Switch ---
echo "\n6. Security Hardening (SSRF, Secret Redaction, Allowlist, Self-Lockout, Kill Switch, Rate Limit)\n";
assert_true( is_wp_error( Guard::validate_remote_url( 'http://127.0.0.1/secret.png' ) ), 'SSRF guard blocks 127.0.0.1' );
assert_true( is_wp_error( Guard::validate_remote_url( 'http://169.254.169.254/latest/meta-data' ) ), 'SSRF guard blocks AWS/cloud metadata IP' );
assert_true( is_wp_error( Guard::validate_remote_url( 'file:///etc/passwd' ) ), 'SSRF guard blocks file:// scheme' );

$redacted = Guard::redact_secrets( 'Error with Bearer abc.def.ghi and wpmcp_live_12345secret and password=mysecret' );
assert_true( false === strpos( $redacted, 'abc.def.ghi' ) && false === strpos( $redacted, '12345secret' ) && false === strpos( $redacted, 'mysecret' ), 'Log secret redaction strips tokens and passwords' );

assert_true( Guard::is_option_allowed( 'blogname' ), 'Option allowlist permits blogname' );
assert_true( ! Guard::is_option_allowed( 'active_plugins' ), 'Option allowlist blocks active_plugins' );
assert_true( ! Guard::is_option_allowed( 'wp_mcp_settings' ), 'Option allowlist blocks wp_mcp_* internal options' );

// Enable plugins module temporarily to verify self-deactivation lock.
$s = Plugin::get_settings();
$s['enabled_modules']['plugins'] = true;
update_option( 'wp_mcp_settings', $s );
$self_lock = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 12,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_toggle_plugin',
			'arguments' => [
				'plugin_file' => 'rickmcp/rickmcp.php',
				'action'      => 'deactivate',
			],
		],
	],
	$ctx_admin
);
assert_true( ! empty( $self_lock['result']['isError'] ) && false !== strpos( $self_lock['result']['content'][0]['text'], 'wp_mcp_self_lockout_blocked' ), 'Plugin cannot deactivate itself via MCP' );

// Emergency Kill Switch test.
update_option( 'wp_mcp_kill_switch', '1' );
$ks_check = $plugin->get_rest_controller()->permission_mcp_request( $req );
assert_true( is_wp_error( $ks_check ) && 'wp_mcp_kill_switch_active' === $ks_check->get_error_code(), 'Kill Switch halts all MCP traffic immediately' );
update_option( 'wp_mcp_kill_switch', '0' );

// Rate Limiter test.
$s['rate_limit_per_minute'] = 2;
update_option( 'wp_mcp_settings', $s );
$rl_ctx = [ 'token_id' => 999, 'user_id' => 1, 'ip' => '127.0.0.1' ];
assert_same( true, $plugin->get_rate_limiter()->check_and_increment( $rl_ctx ), 'Rate limiter request 1 allowed' );
assert_same( true, $plugin->get_rate_limiter()->check_and_increment( $rl_ctx ), 'Rate limiter request 2 allowed' );
$rl_3 = $plugin->get_rate_limiter()->check_and_increment( $rl_ctx );
assert_true( is_wp_error( $rl_3 ) && 'wp_mcp_rate_limited' === $rl_3->get_error_code(), 'Rate limiter blocks request 3 above threshold' );

// --- 7. Modular Famous-Plugin Add-ons (Default Seed, Execution, Toggle, Uninstall, Reinstall, ZIP) ---
echo "\n7. Modular Famous-Plugin Add-ons Lifecycle & Execution\n";
$addon_mgr = $plugin->get_addon_manager();
$addons    = $addon_mgr->list_addons();
assert_true( count( $addons ) >= 12, 'Famous-plugin add-ons discovered and seeded by default' );

$el_addon = null;
foreach ( $addons as $a ) {
	if ( 'elementor' === $a['slug'] ) {
		$el_addon = $a;
		break;
	}
}
assert_true( null !== $el_addon && $el_addon['installed'] && $el_addon['active'] && $el_addon['target_plugin_active'], 'Elementor add-on installed, active, and detected on site' );

// Verify Elementor, ACF, LiteSpeed, Polylang tools appear in MCP tools/list.
$tools_after_addons = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 13, 'method' => 'tools/list' ], $ctx_admin );
$addon_tool_names   = array_column( $tools_after_addons['result']['tools'], 'name' );
assert_true( in_array( 'wp_mcp_elementor_update_widget_text', $addon_tool_names, true ), 'Elementor add-on registers MCP tools' );
assert_true( in_array( 'wp_mcp_acf_update_fields', $addon_tool_names, true ), 'ACF add-on registers MCP tools' );
assert_true( in_array( 'wp_mcp_lscache_purge', $addon_tool_names, true ), 'LiteSpeed Cache add-on registers MCP tools' );
assert_true( in_array( 'wp_mcp_polylang_link_translations', $addon_tool_names, true ), 'Polylang add-on registers MCP tools' );

// Create Elementor-enabled page and test widget update + 1-click Rollback.
$el_page_id = wp_insert_post( [ 'post_title' => 'Landing', 'post_type' => 'page', 'post_status' => 'publish' ] );
$orig_tree  = [
	[
		'id'       => 'sec1',
		'elType'   => 'section',
		'elements' => [
			[
				'id'         => 'head1',
				'elType'     => 'widget',
				'widgetType' => 'heading',
				'settings'   => [ 'title' => 'Old Hero Heading' ],
			],
		],
	],
];
update_post_meta( $el_page_id, '_elementor_data', json_encode( $orig_tree ) );

$el_upd = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 14,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_elementor_update_widget_text',
			'arguments' => [
				'post_id'    => $el_page_id,
				'element_id' => 'head1',
				'settings'   => [ 'title' => 'AI Updated Heading' ],
			],
		],
	],
	$ctx_admin
);
$el_upd_json = json_decode( $el_upd['result']['content'][0]['text'], true );
assert_true( ! empty( $el_upd_json['updated'] ), 'Elementor widget text updated via MCP' );
$decoded_el = json_decode( get_post_meta( $el_page_id, '_elementor_data', true ), true );
assert_same( 'AI Updated Heading', $decoded_el[0]['elements'][0]['settings']['title'] ?? '', 'Elementor JSON updated cleanly' );

// Rollback Elementor change.
$el_logs = $plugin->get_audit_logger()->get_logs( 5 );
$el_rb   = $plugin->get_audit_logger()->rollback_log( $el_logs[0]['id'] );
assert_true( ! is_wp_error( $el_rb ) && ! empty( $el_rb['restored'] ), 'Elementor change rolled back in 1 click' );
$restored_el = json_decode( get_post_meta( $el_page_id, '_elementor_data', true ), true );
assert_same( 'Old Hero Heading', $restored_el[0]['elements'][0]['settings']['title'] ?? '', 'Rollback restored original Elementor heading' );

// Test LiteSpeed Cache purge & Polylang linking.
$purged_hook = false;
add_action( 'litespeed_purge_all', static function () use ( &$purged_hook ): void { $purged_hook = true; } );
$server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 15, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_lscache_purge', 'arguments' => [ 'scope' => 'all' ] ] ], $ctx_admin );
assert_true( $purged_hook, 'LiteSpeed Cache purge triggered litespeed_purge_all action' );

$p_fa = wp_insert_post( [ 'post_title' => 'Persian Post', 'post_status' => 'publish' ] );
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 16,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_polylang_link_translations',
			'arguments' => [ 'translations' => [ 'en' => $post_id, 'fa' => $p_fa ] ],
		],
	],
	$ctx_admin
);
assert_same( 'fa', pll_get_post_language( $p_fa ), 'Polylang add-on linked translated post language' );

// Test Deactivate -> Uninstall (Delete) -> Reinstall lifecycle.
$addon_mgr->set_addon_active( 'elementor', false );
$plugin->boot_registry();
$after_deact = array_column( $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 17, 'method' => 'tools/list' ], $ctx_admin )['result']['tools'], 'name' );
assert_true( ! in_array( 'wp_mcp_elementor_get_page_data', $after_deact, true ), 'Deactivating Elementor add-on hides its MCP tools' );

$uninst = $addon_mgr->uninstall( 'elementor' );
$after_uninst_list = $addon_mgr->list_addons();
$el_uninst_row     = array_values( array_filter( $after_uninst_list, static fn( array $x ): bool => 'elementor' === $x['slug'] ) )[0] ?? [];
assert_true( ! empty( $uninst['uninstalled'] ) && empty( $el_uninst_row['installed'] ), 'Uninstalling Elementor add-on marks it uninstalled cleanly' );

$reinst = $addon_mgr->install_bundled( 'elementor' );
$plugin->boot_registry();
$after_reinst = array_column( $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 18, 'method' => 'tools/list' ], $ctx_admin )['result']['tools'], 'name' );
assert_true( ! empty( $reinst['installed'] ) && in_array( 'wp_mcp_elementor_get_page_data', $after_reinst, true ), 'Reinstalling bundled Elementor add-on restores its active state and MCP tools' );

// --- 8. Admin Author Metadata & Social Links ---
echo "\n8. Author Metadata, Links & Plugin Row Meta\n";
$admin_page = new \WpMcp\Admin\AdminPage( $plugin->get_registry(), $tok_mgr, $plugin->get_audit_logger() );
$row_meta   = $admin_page->add_plugin_row_meta( [], WP_MCP_BASENAME );
$meta_blob  = implode( ' ', $row_meta );
assert_same( 'Rick Sanchez', \WpMcp\Admin\AdminPage::AUTHOR_NAME, 'Author name set to Rick Sanchez' );
assert_same( 'https://ricksanchez.ir', \WpMcp\Admin\AdminPage::AUTHOR_URL, 'Author URL set to ricksanchez.ir' );
assert_true( false !== strpos( $meta_blob, 'https://ricksanchez.ir' ), 'Plugin row meta links to ricksanchez.ir' );
assert_true( false !== strpos( $meta_blob, 'https://x.com/m4tinbeigi' ), 'Plugin row meta links to X profile' );
assert_true( false !== strpos( $meta_blob, 'https://instagram.com/m4tinbeigi' ), 'Plugin row meta links to Instagram profile' );
assert_true( false !== strpos( $meta_blob, 'https://linkedin.com/in/matinbeigi' ), 'Plugin row meta links to LinkedIn profile' );

// --- 9. OAuth 2.1 + PKCE, Usage Analytics, Retention Cron, Multisite, FSE, Base64 Media & 12 Add-ons ---
echo "\n9. OAuth 2.1 + PKCE, Extended Modules, i18n, and All 12 Add-ons\n";

// All 14 add-ons seeded.
assert_true( count( $addon_mgr->list_addons() ) >= 12, 'Famous-plugin add-ons discovered and seeded' );
assert_true( in_array( 'wp_mcp_wprocket_purge', $addon_tool_names, true ), 'WP Rocket add-on registered' );
assert_true( in_array( 'wp_mcp_gf_list_forms', $addon_tool_names, true ), 'Gravity Forms add-on registered' );
assert_true( in_array( 'wp_mcp_wpml_list_languages', $addon_tool_names, true ), 'WPML add-on registered' );
assert_true( in_array( 'wp_mcp_tutor_list_courses', $addon_tool_names, true ), 'Tutor LMS add-on registered' );
assert_true( in_array( 'wp_mcp_woodmart_update_option', $addon_tool_names, true ), 'WoodMart Theme add-on registered' );
assert_true( in_array( 'wp_mcp_astra_update_setting', $addon_tool_names, true ), 'Astra Theme add-on registered' );
assert_true( in_array( 'wp_mcp_jannah_update_option', $addon_tool_names, true ), 'Jannah Theme add-on registered' );

// WoodMart option update + Rollback.
update_option( 'xts-woodmart-options', [ 'promo_bar' => '0' ] );
$wm_upd = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 19,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_woodmart_update_option', 'arguments' => [ 'key' => 'promo_bar', 'value' => '1' ] ],
	],
	$ctx_admin
);
assert_same( '1', get_option( 'xts-woodmart-options' )['promo_bar'] ?? '', 'WoodMart theme option updated via MCP' );
$wm_logs = $plugin->get_audit_logger()->get_logs( 1 );
$plugin->get_audit_logger()->rollback_log( $wm_logs[0]['id'] );
assert_same( '0', get_option( 'xts-woodmart-options' )['promo_bar'] ?? '', 'WoodMart option rolled back cleanly' );

// WoodMart HTML Block creation & retrieval.
wp_set_current_user( 1 );
$wm_block_res = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 20,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woodmart_save_html_block',
			'arguments' => [
				'title'   => 'Header Mega Menu Promo',
				'content' => '<div class="promo-box">Special 20% Off</div>',
			],
		],
	],
	$ctx_admin
);
$wm_block_data    = json_decode( $wm_block_res['result']['content'][0]['text'] ?? '{}', true );
$created_block_id = $wm_block_data['id'] ?? 0;
assert_true( $created_block_id > 0, 'WoodMart HTML block created via MCP' );

$wm_block_get = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 21,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woodmart_get_html_block',
			'arguments' => [ 'id' => $created_block_id ],
		],
	],
	$ctx_admin
);
$wm_get_data = json_decode( $wm_block_get['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'Header Mega Menu Promo', $wm_get_data['title'] ?? '', 'WoodMart HTML block retrieved accurately' );

// WoodMart Header Builder active header switch.
update_option( 'whb_saved_headers', [ 'header_light' => [ 'name' => 'Light Header' ], 'header_dark' => [ 'name' => 'Dark Header' ] ] );
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 22,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woodmart_set_active_header',
			'arguments' => [ 'header_id' => 'header_dark' ],
		],
	],
	$ctx_admin
);
assert_same( 'header_dark', get_option( 'whb_main_header' ), 'WoodMart active header set via MCP' );

// WoodMart clear cache.
$wm_cache_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 23,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_woodmart_clear_cache',
			'arguments' => (object) [],
		],
	],
	$ctx_admin
);
$wm_cache_data = json_decode( $wm_cache_res['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $wm_cache_data['cleared'] ), 'WoodMart cache purged via MCP' );

// Astra Theme Tests: Setting update + Rollback.
update_option( 'astra-settings', [ 'site-content-width' => 1200 ] );
$astra_upd = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 30,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_astra_update_setting', 'arguments' => [ 'key' => 'site-content-width', 'value' => 1280 ] ],
	],
	$ctx_admin
);
assert_same( 1280, get_option( 'astra-settings' )['site-content-width'] ?? 0, 'Astra theme setting updated via MCP' );
$astra_logs = $plugin->get_audit_logger()->get_logs( 1 );
$plugin->get_audit_logger()->rollback_log( $astra_logs[0]['id'] );
assert_same( 1200, get_option( 'astra-settings' )['site-content-width'] ?? 0, 'Astra setting rolled back cleanly' );

// Astra Palette update.
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 31,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_astra_update_palette',
			'arguments' => [
				'active_preset' => 'palette-2',
				'palette'       => [ '#0055ff', '#0044cc', '#222222', '#666666', '#f5f5f5', '#ffffff', '#111111', '#e5e5e5', '#0a0a0a' ],
			],
		],
	],
	$ctx_admin
);
$astra_palette_res = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 32,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_astra_get_palette', 'arguments' => (object) [] ],
	],
	$ctx_admin
);
$astra_palette_data = json_decode( $astra_palette_res['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'palette-2', $astra_palette_data['active_preset'] ?? '', 'Astra global palette updated and retrieved' );

// Astra Custom Layout save & retrieve.
$astra_layout_res = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 33,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_astra_save_custom_layout',
			'arguments' => [
				'title'       => 'Custom Header Promo',
				'content'     => '<div class="banner">Sale 50%</div>',
				'layout_type' => 'hooks',
				'action_hook' => 'astra_header_before',
			],
		],
	],
	$ctx_admin
);
$astra_layout_data = json_decode( $astra_layout_res['result']['content'][0]['text'] ?? '{}', true );
$astra_layout_id   = $astra_layout_data['id'] ?? 0;
assert_true( $astra_layout_id > 0, 'Astra Custom Layout created via MCP' );

$astra_layout_get = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 34,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_astra_get_custom_layout', 'arguments' => [ 'id' => $astra_layout_id ] ],
	],
	$ctx_admin
);
$astra_layout_got = json_decode( $astra_layout_get['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'astra_header_before', $astra_layout_got['action_hook'] ?? '', 'Astra Custom Layout retrieved accurately' );

// Astra page meta update & get.
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 35,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_astra_update_page_meta',
			'arguments' => [
				'post_id' => 100,
				'meta'    => [
					'site-sidebar-layout'           => 'no-sidebar',
					'theme-transparent-header-meta' => 'enabled',
				],
			],
		],
	],
	$ctx_admin
);
$astra_meta_res = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 36,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_astra_get_page_meta', 'arguments' => [ 'post_id' => 100 ] ],
	],
	$ctx_admin
);
$astra_meta_data = json_decode( $astra_meta_res['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'no-sidebar', $astra_meta_data['astra']['site-sidebar-layout'] ?? '', 'Astra page meta updated and retrieved' );

// Astra clear cache.
$astra_cache_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 37,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_astra_clear_cache', 'arguments' => (object) [] ],
	],
	$ctx_admin
);
$astra_cache_data = json_decode( $astra_cache_res['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $astra_cache_data['cleared'] ), 'Astra cache purged via MCP' );

// Jannah Theme Tests: Option update + Rollback.
update_option( 'tie_options', [ 'dark_mode' => 'no' ] );
$jannah_upd = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 40,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_jannah_update_option', 'arguments' => [ 'key' => 'dark_mode', 'value' => 'yes' ] ],
	],
	$ctx_admin
);
assert_same( 'yes', get_option( 'tie_options' )['dark_mode'] ?? '', 'Jannah theme option updated via MCP' );
$jannah_logs = $plugin->get_audit_logger()->get_logs( 1 );
$plugin->get_audit_logger()->rollback_log( $jannah_logs[0]['id'] );
assert_same( 'no', get_option( 'tie_options' )['dark_mode'] ?? '', 'Jannah option rolled back cleanly' );

// Jannah post options update & get.
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 41,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_jannah_update_post_options',
			'arguments' => [
				'post_id' => 100,
				'options' => [
					'tie_sidebar_pos' => 'full',
					'tie_post_head'   => 'video',
					'tie_video_url'   => 'https://youtube.com/watch?v=rickmcp',
				],
			],
		],
	],
	$ctx_admin
);
$jannah_post_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 42,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_jannah_get_post_options', 'arguments' => [ 'post_id' => 100 ] ],
	],
	$ctx_admin
);
$jannah_post_data = json_decode( $jannah_post_res['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'full', $jannah_post_data['jannah']['tie_sidebar_pos'] ?? '', 'Jannah post options updated and retrieved' );

// Jannah Taqyeem review box update & get.
$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 43,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_jannah_update_post_reviews',
			'arguments' => [
				'post_id'  => 100,
				'title'    => 'Comprehensive Jannah Review',
				'summary'  => 'One of the best magazine themes ever built.',
				'style'    => 'points',
				'criteria' => [
					[ 'text' => 'Performance', 'score' => 95 ],
					[ 'text' => 'Features', 'score' => 85 ],
				],
				'pros'     => [ 'Fast loading', 'Rich widgets' ],
				'cons'     => [ 'Many settings' ],
			],
		],
	],
	$ctx_admin
);
$jannah_rev_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 44,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_jannah_get_post_reviews', 'arguments' => [ 'post_id' => 100 ] ],
	],
	$ctx_admin
);
$jannah_rev_data = json_decode( $jannah_rev_res['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'Comprehensive Jannah Review', $jannah_rev_data['title'] ?? '', 'Jannah Taqyeem review title saved accurately' );
assert_same( 90.0, (float) ( $jannah_rev_data['total'] ?? 0 ), 'Jannah Taqyeem review score computed correctly' );

// Jannah ad space inspect & update.
$jannah_ads_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 45,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_jannah_get_ad_blocks', 'arguments' => (object) [] ],
	],
	$ctx_admin
);
$jannah_ads_data = json_decode( $jannah_ads_res['result']['content'][0]['text'] ?? '{}', true );
assert_true( isset( $jannah_ads_data['slots']['banner_header'] ), 'Jannah ad spots inspected via MCP' );

$server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 46,
		'method'  => 'tools/call',
		'params'  => [
			'name'      => 'wp_mcp_jannah_update_ad_block',
			'arguments' => [
				'slot_id' => 'banner_header',
				'active'  => true,
				'img_url' => 'https://example.com/ad-leaderboard.png',
				'url'     => 'https://example.com/special-deal',
			],
		],
	],
	$ctx_admin
);
$jannah_opt = get_option( 'tie_options' );
assert_same( 'https://example.com/ad-leaderboard.png', $jannah_opt['banner_header']['img'] ?? '', 'Jannah ad block updated via MCP' );

// Jannah clear cache.
$jannah_cache_res  = $server->handle_payload(
	[
		'jsonrpc' => '2.0',
		'id'      => 47,
		'method'  => 'tools/call',
		'params'  => [ 'name' => 'wp_mcp_jannah_clear_cache', 'arguments' => (object) [] ],
	],
	$ctx_admin
);
$jannah_cache_data = json_decode( $jannah_cache_res['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $jannah_cache_data['cleared'] ), 'Jannah cache purged via MCP' );

// OAuth 2.1 + PKCE end-to-end flow.
$oauth = $plugin->get_oauth_server();
$reg_req = new WP_REST_Request( 'POST', '/wp-mcp/v1/oauth/register' );
$reg_req->set_body( json_encode( [ 'client_name' => 'ChatGPT Test', 'redirect_uris' => [ 'https://chatgpt.com/callback' ] ] ) );
$reg_res = $oauth->handle_register( $reg_req );
$client_id = $reg_res->get_data()['client_id'] ?? '';
assert_true( '' !== $client_id, 'OAuth 2.1 dynamic client registration succeeded' );

$verifier  = 'pkce_secret_verifier_value_1234567890';
$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
wp_set_current_user( 1 );

$auth_req = new WP_REST_Request( 'POST', '/wp-mcp/v1/oauth/authorize' );
$auth_req->set_param( 'client_id', $client_id );
$auth_req->set_param( 'redirect_uri', 'https://chatgpt.com/callback' );
$auth_req->set_param( 'code_challenge', $challenge );
$auth_req->set_param( 'code_challenge_method', 'S256' );
$auth_req->set_param( 'approve', '1' );
$auth_res = $oauth->handle_authorize( $auth_req );
$auth_code = $auth_res->get_data()['code'] ?? '';
assert_true( '' !== $auth_code, 'OAuth 2.1 PKCE authorization code issued' );

$tok_req = new WP_REST_Request( 'POST', '/wp-mcp/v1/oauth/token' );
$tok_req->set_body( json_encode( [
	'grant_type'    => 'authorization_code',
	'code'          => $auth_code,
	'redirect_uri'  => 'https://chatgpt.com/callback',
	'client_id'     => $client_id,
	'code_verifier' => $verifier,
] ) );
$tok_res = $oauth->handle_token( $tok_req );
$oauth_bearer = $tok_res->get_data()['access_token'] ?? '';
assert_true( 0 === strpos( $oauth_bearer, 'wpmcp_live_' ), 'OAuth 2.1 PKCE exchange minted scoped MCP Bearer token' );

// Extended WooCommerce (customers, shipping/gateways, bulk stock dry-run).
$cust_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 20, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_woo_list_customers', 'arguments' => [] ] ], $ctx_admin );
$cust_json = json_decode( $cust_call['result']['content'][0]['text'], true );
assert_true( isset( $cust_json['customers'] ), 'WooCommerce list customers succeeded' );

$ship_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 21, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_woo_shipping_and_gateways', 'arguments' => [] ] ], $ctx_admin );
$ship_json = json_decode( $ship_call['result']['content'][0]['text'], true );
assert_same( 'Domestic', $ship_json['shipping_zones'][0]['zone_name'] ?? '', 'WooCommerce shipping zones inspected' );
assert_same( 'bacs', $ship_json['payment_gateways'][0]['id'] ?? '', 'WooCommerce payment gateways inspected' );

// Media Base64 validation (1x1 transparent PNG succeeds, fake PHP payload fails).
$tiny_png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
$b64_ok = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 22, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_upload_media_base64', 'arguments' => [ 'filename' => 'pixel.png', 'data_base64' => $tiny_png ] ] ], $ctx_admin );
assert_true( empty( $b64_ok['result']['isError'] ), 'Valid PNG base64 upload succeeded' );
$b64_bad = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 23, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_upload_media_base64', 'arguments' => [ 'filename' => 'shell.php', 'data_base64' => base64_encode( '<?php phpinfo(); ?>' ) ] ] ], $ctx_admin );
assert_true( ! empty( $b64_bad['result']['isError'] ), 'Non-image PHP payload rejected by Base64 upload guard' );

// System DB Inspect + CSV Export + Audit Retention Cleanup + Usage Stats + Multisite.
$s_en = Plugin::get_settings();
$s_en['enabled_modules']['system'] = true;
$s_en['enabled_modules']['multisite'] = true;
update_option( 'wp_mcp_settings', $s_en );
$plugin->boot_registry();

$db_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 24, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_db_inspect', 'arguments' => [] ] ], $ctx_admin );
$db_json = json_decode( $db_call['result']['content'][0]['text'], true );
assert_true( count( $db_json['tables'] ?? [] ) >= 2, 'System DB inspect returned table metadata' );

$csv_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 25, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_export_data', 'arguments' => [ 'format' => 'csv' ] ] ], $ctx_admin );
$csv_json = json_decode( $csv_call['result']['content'][0]['text'], true );
assert_true( false !== strpos( $csv_json['csv'] ?? '', 'id,title,status,slug,date' ), 'System CSV export produced formatted header' );

$ms_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 26, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_network_site_summary', 'arguments' => [ 'blog_id' => 1 ] ] ], $ctx_admin );
$ms_json = json_decode( $ms_call['result']['content'][0]['text'], true );
assert_same( 1, $ms_json['blog_id'] ?? 0, 'Multisite sub-site summary succeeded' );

// Retention cleanup deletes logs older than cutoff.
$old_id = $plugin->get_audit_logger()->log( [ 'tool_name' => 'old_test', 'module' => 'core' ] );
WpMcp_Test_State::$audit_logs[ $old_id ]['created_at'] = gmdate( 'Y-m-d H:i:s', time() - ( 120 * DAY_IN_SECONDS ) );
$purged_count = $plugin->get_audit_logger()->cleanup_expired_logs( 90 );
assert_same( 1, $purged_count, 'Audit retention cleanup removed expired log older than 90 days' );

$usage = $plugin->get_audit_logger()->get_usage_stats();
assert_true( ( $usage['total_calls'] ?? 0 ) > 0 && ! empty( $usage['top_tools'] ), 'Usage analytics computed total calls and top tools' );

// Localization & WP.org Assets verification.
assert_true( file_exists( dirname( __DIR__ ) . '/languages/rickmcp-fa_IR.mo' ), 'Compiled Persian .mo translation file exists' );
assert_true( ! empty( \WpMcp\Admin\AdminPage::get_i18n_strings()['tabGuide'] ), 'AdminPage exports full i18n dictionary' );
assert_true( file_exists( dirname( __DIR__ ) . '/wordpress-org-assets/icon-256x256.png' ) && file_exists( dirname( __DIR__ ) . '/wordpress-org-assets/banner-1544x500.png' ), 'WordPress.org icon and banner assets exist' );

// --- 10. v1.1.0 Enhancements: Security Settings, Scoping, Templates, Draft-Only, Reviews & Variations ---
echo "\n10. v1.1.0 Enhancements: Security Settings, Scoping, Templates, Draft-Only, Reviews & Variations\n";

// Slug & Action Link test.
$act_links = $admin_page->add_plugin_action_links( [] );
assert_true( false !== strpos( $act_links[0] ?? '', 'page=rickmcp' ), 'AdminPage action link points to admin.php?page=rickmcp' );

// New settings exist in defaults.
$defs = Activator::default_settings();
assert_true( array_key_exists( 'enforce_draft_only', $defs ) && array_key_exists( 'confirmation_ttl_minutes', $defs ), 'New security keys present in default settings' );

// ConfirmationManager dynamic TTL.
$conf_mgr = $plugin->get_confirmation_manager();
assert_same( 600, $conf_mgr->get_ttl_seconds(), 'ConfirmationManager computes 600s TTL for default 10 minutes' );

// Global IP Allowlist enforcement.
$s_ip = Plugin::get_settings();
$s_ip['global_ip_allowlist'] = '192.168.1.100, 192.168.1.101';
update_option( 'wp_mcp_settings', $s_ip );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$blocked_req = new WP_REST_Request( 'POST', '/wp-mcp/v1/mcp' );
$blocked_req->set_header( 'Authorization', 'Bearer ' . $full_tok['token'] );
$auth_res = $plugin->get_authenticator()->authenticate( $blocked_req );
assert_true( is_wp_error( $auth_res ) && 'wp_mcp_global_ip_blocked' === $auth_res->get_error_code(), 'Global IP allowlist rejects non-whitelisted client IP' );

// Clear IP allowlist for subsequent tests.
$s_ip['global_ip_allowlist'] = '';
update_option( 'wp_mcp_settings', $s_ip );

// Granular Token Scoping with individual tool name and SEO specialist preset.
assert_true( in_array( 'seo_specialist', array_keys( \WpMcp\Security\TokenManager::PRESETS ), true ), 'SEO specialist preset available in TokenManager' );
$tool_specific_allowed = $tok_mgr->scopes_allow_tool( [ 'wp_mcp_create_post' ], [ 'name' => 'wp_mcp_create_post', 'module' => 'content', 'risk_tier' => 'standard' ] );
assert_true( $tool_specific_allowed, 'Granular tool-level scoping permits explicitly listed tool' );

// MCP Resource Templates & dynamic URI resolution.
$tmpl_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 30, 'method' => 'resources/templates/list' ], $ctx_admin );
$templates = $tmpl_call['result']['resourceTemplates'] ?? [];
$tmpl_uris = array_column( $templates, 'uriTemplate' );
assert_true( in_array( 'wordpress://posts/{id}', $tmpl_uris, true ), 'Resource template wordpress://posts/{id} registered' );
assert_true( in_array( 'woocommerce://orders/{id}', $tmpl_uris, true ), 'Resource template woocommerce://orders/{id} registered' );

// Dynamic resource read via template.
$dyn_res_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 31, 'method' => 'resources/read', 'params' => [ 'uri' => 'wordpress://posts/100' ] ], $ctx_admin );
assert_true( ! empty( $dyn_res_call['result']['contents'][0]['text'] ), 'Reading dynamic resource template wordpress://posts/100 resolved post data' );

// Featured image tool.
WpMcp_Test_State::$posts[50] = new WP_Post( [ 'ID' => 50, 'post_title' => 'Featured Media', 'post_type' => 'attachment' ] );
$feat_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 32, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_set_post_featured_image', 'arguments' => [ 'post_id' => 100, 'media_id' => 50 ] ] ], $ctx_admin );
$feat_json = json_decode( $feat_call['result']['content'][0]['text'], true );
assert_same( 50, $feat_json['featured_media_id'] ?? 0, 'wp_mcp_set_post_featured_image assigned attachment ID' );

// Draft-only policy enforcement on post & product creation.
$s_draft = Plugin::get_settings();
$s_draft['enforce_draft_only'] = true;
update_option( 'wp_mcp_settings', $s_draft );

$draft_post = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 33, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_create_post', 'arguments' => [ 'title' => 'Live Attempt', 'status' => 'publish' ] ] ], $ctx_admin );
$draft_post_json = json_decode( $draft_post['result']['content'][0]['text'], true );
assert_same( 'draft', $draft_post_json['status'] ?? '', 'Draft-only policy forced post status to draft' );

$draft_prod = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 34, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_woo_create_product', 'arguments' => [ 'name' => 'Live Product Attempt', 'status' => 'publish' ] ] ], $ctx_admin );
$draft_prod_json = json_decode( $draft_prod['result']['content'][0]['text'], true );
assert_same( 'draft', $draft_prod_json['status'] ?? '', 'Draft-only policy forced WooCommerce product status to draft' );

$s_draft['enforce_draft_only'] = false;
update_option( 'wp_mcp_settings', $s_draft );

// WooCommerce reviews moderation tool.
$rev_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 35, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_woo_manage_reviews', 'arguments' => [ 'action' => 'list' ] ] ], $ctx_admin );
$rev_json = json_decode( $rev_call['result']['content'][0]['text'], true );
assert_true( ! empty( $rev_json['reviews'] ), 'wp_mcp_woo_manage_reviews list reviews succeeded' );

// WooCommerce variations management tool.
$var_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 36, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_woo_manage_variations', 'arguments' => [ 'product_id' => $prod_id, 'action' => 'list' ] ] ], $ctx_admin );
$var_json = json_decode( $var_call['result']['content'][0]['text'], true );
assert_same( $prod_id, $var_json['product_id'] ?? 0, 'wp_mcp_woo_manage_variations list variations succeeded' );

// Audit Log CSV Export & Snapshot Pruning.
$csv_export = $plugin->get_audit_logger()->export_logs( 'csv', 50 );
assert_true( false !== strpos( $csv_export, 'id,timestamp,user_id,tool_name' ), 'Audit log CSV export generated structured headers' );

$pruned_snaps = $plugin->get_audit_logger()->prune_snapshots( 0 );
assert_true( is_int( $pruned_snaps ), 'Audit logger prune_snapshots executed cleanly' );

// --- 11. AI Client Connection Hub (Claude, Codex, Antigravity) ---
echo "\n11. AI Client Connection Hub (Claude, Codex, Antigravity)\n";
$i18n = \WpMcp\Admin\AdminPage::get_i18n_strings();
assert_true( ! empty( $i18n['clientConnectTitle'] ), 'AI Client Hub title present in AdminPage i18n' );
assert_true( ! empty( $i18n['clientClaude'] ), 'Claude client string present in AdminPage i18n' );
assert_true( ! empty( $i18n['clientCodex'] ), 'Codex client string present in AdminPage i18n' );
assert_true( ! empty( $i18n['clientAntigravity'] ), 'Antigravity client string present in AdminPage i18n' );
assert_true( ! empty( $i18n['downloadConfig'] ), 'Download config action present in AdminPage i18n' );
assert_true( ! empty( $i18n['quickGenerateToken'] ), '1-Click quick generate token present in AdminPage i18n' );

$admin_js = file_get_contents( dirname( __DIR__ ) . '/assets/js/admin.js' );
assert_true( false !== strpos( $admin_js, 'getClaudeConfig' ), 'Claude config generator present in admin.js' );
assert_true( false !== strpos( $admin_js, 'getCodexConfig' ), 'Codex config generator present in admin.js' );
assert_true( false !== strpos( $admin_js, 'getAntigravityConfig' ), 'Antigravity config generator present in admin.js' );
assert_true( false !== strpos( $admin_js, 'downloadJsonFile' ), '1-Click download helper present in admin.js' );
assert_true( false !== strpos( $admin_js, 'data-client-tab' ), 'Client selector tab bindings present in admin.js' );

$mo_size = filesize( dirname( __DIR__ ) . '/languages/rickmcp-fa_IR.mo' );
assert_true( $mo_size > 5000, 'Persian MO file compiled and exceeds 5KB with new translations' );

// --- 12. Ecosystem Expansion: Abilities API Bridge, FSE theme.json & 31 Add-ons ---
echo "\n12. Ecosystem Expansion: Abilities API, FSE theme.json, AI Client Export & 31 Add-ons\n";
wp_set_current_user( 1 );

// Abilities API Bridge
$ab_disc = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 40, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_discover_abilities', 'arguments' => (object) [] ] ], $ctx_admin );
$ab_disc_json = json_decode( $ab_disc['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $ab_disc_json['abilities'] ), 'wp_mcp_discover_abilities returned registered abilities' );

$ab_info = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 41, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_get_ability_info', 'arguments' => [ 'ability' => 'core/site-health' ] ] ], $ctx_admin );
$ab_info_json = json_decode( $ab_info['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'core/site-health', $ab_info_json['id'] ?? '', 'wp_mcp_get_ability_info retrieved core/site-health' );

$ab_exec = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 42, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_execute_ability', 'arguments' => [ 'ability' => 'core/site-health', 'input' => (object) [] ] ] ], $ctx_admin );
$ab_exec_json = json_decode( $ab_exec['result']['content'][0]['text'] ?? '{}', true );
assert_same( 'healthy', $ab_exec_json['result']['status'] ?? '', 'wp_mcp_execute_ability executed successfully' );

// FSE theme.json and block patterns
$fse_upd = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 88, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_update_theme_json', 'arguments' => [ 'styles' => [ 'color' => [ 'background' => '#ffffff' ] ] ] ] ], $ctx_admin );
$fse_upd_json = json_decode( $fse_upd['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $fse_upd_json['updated'] ), 'wp_mcp_update_theme_json updated styles cleanly' );

$fse_pat = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 44, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_list_block_patterns', 'arguments' => (object) [] ] ], $ctx_admin );
$fse_pat_json = json_decode( $fse_pat['result']['content'][0]['text'] ?? '{}', true );
assert_true( isset( $fse_pat_json['patterns'] ), 'wp_mcp_list_block_patterns executed' );

// 1-Click Client Export
$exp_call = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 45, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_export_client_config', 'arguments' => [ 'client' => 'all' ] ] ], $ctx_admin );
$exp_json = json_decode( $exp_call['result']['content'][0]['text'] ?? '{}', true );
assert_true( isset( $exp_json['claude_desktop'] ) && isset( $exp_json['cursor'] ) && isset( $exp_json['antigravity'] ), 'wp_mcp_export_client_config exported all AI client configs' );

// 31 Addons discovered in catalog
$all_addons = $addon_mgr->list_addons();
assert_true( count( $all_addons ) >= 30, 'All 30+ bundled add-ons discovered in catalog' );

// --- 13. Security Hardening, CIDR, Scope Isolation & Version Consistency ---
echo "\n13. Security Hardening, CIDR, Scope Isolation & Version Consistency\n";
assert_true( \WpMcp\Security\TokenManager::ip_matches_allowlist( '192.168.1.42', [ '192.168.1.0/24' ] ), 'CIDR IPv4 allowlist matches subnet IP' );
assert_true( ! \WpMcp\Security\TokenManager::ip_matches_allowlist( '192.168.2.42', [ '192.168.1.0/24' ] ), 'CIDR IPv4 allowlist rejects out-of-subnet IP' );
assert_true( \WpMcp\Security\TokenManager::ip_matches_allowlist( '2001:db8::1', [ '2001:db8::/32' ] ), 'CIDR IPv6 allowlist matches subnet IP' );

$tm_check = $plugin->get_token_manager();
assert_true( ! $tm_check->scopes_allow_tool( [ 'read' ], [ 'name' => 'wp_mcp_list_users', 'module' => 'users', 'risk_tier' => 'safe' ] ), 'Generic read scope excludes sensitive users module' );
assert_true( ! $tm_check->scopes_allow_tool( [ 'read' ], [ 'name' => 'wp_mcp_db_inspect', 'module' => 'system', 'risk_tier' => 'safe' ] ), 'Generic read scope excludes sensitive system module' );
assert_true( $tm_check->scopes_allow_tool( [ 'users:read' ], [ 'name' => 'wp_mcp_list_users', 'module' => 'users', 'risk_tier' => 'safe' ] ), 'Module-specific users:read scope permits safe users tool' );
assert_true( $tm_check->scopes_allow_tool( [ 'read:all' ], [ 'name' => 'wp_mcp_db_inspect', 'module' => 'system', 'risk_tier' => 'safe' ] ), 'Explicit read:all scope permits safe system tool' );

$theme_json_tool = $plugin->get_registry()->get_tool( 'wp_mcp_update_theme_json' );
assert_true( is_callable( $theme_json_tool['snapshot'] ?? null ), 'wp_mcp_update_theme_json registers snapshot callback' );

$oauth_meta = $oauth->get_metadata();
assert_true( false !== strpos( (string) ( $oauth_meta['authorization_endpoint'] ?? '' ), 'wp_mcp_oauth=authorize' ), 'OAuth metadata points to browser-compatible authorization endpoint' );

$readme_txt = (string) file_get_contents( dirname( __DIR__ ) . '/readme.txt' );
assert_true( false !== strpos( $readme_txt, 'Stable tag: ' . WP_MCP_VERSION ), 'readme.txt Stable tag matches WP_MCP_VERSION' );

// --- 14. v1.3.0 Additions: Read-Only Mode, MCP Protocol, Module Tools, OAuth Refresh & Outbound Webhooks ---
echo "\n14. v1.3.0 Additions: Read-Only Mode, MCP Protocol, Module Tools, OAuth Refresh & Outbound Webhooks\n";

$v13_defaults = \WpMcp\Activator::default_settings();
assert_true( array_key_exists( 'read_only_mode', $v13_defaults ) && array_key_exists( 'outbound_webhooks_enabled', $v13_defaults ), 'v1.3.0 settings keys present in default_settings' );

// Global Read-Only Mode
$cur_set = \WpMcp\Plugin::get_settings();
$cur_set['read_only_mode'] = true;
update_option( 'wp_mcp_settings', $cur_set, false );

$ro_list = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1401, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_list_posts', 'arguments' => [ 'post_type' => 'post' ] ] ], $ctx_admin );
assert_true( empty( $ro_list['result']['isError'] ), 'Global Read-Only Mode permits safe read tool wp_mcp_list_posts' );

$ro_write = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1402, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_create_post', 'arguments' => [ 'title' => 'Blocked' ] ] ], $ctx_admin );
assert_true( ! empty( $ro_write['result']['isError'] ) && false !== strpos( $ro_write['result']['content'][0]['text'] ?? '', 'wp_mcp_read_only_mode' ), 'Global Read-Only Mode blocks write tool wp_mcp_create_post' );

$cur_set['read_only_mode'] = false;
$cur_set['allowed_post_types'] = 'post';
update_option( 'wp_mcp_settings', $cur_set, false );

$pt_blocked = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1403, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_list_posts', 'arguments' => [ 'post_type' => 'page' ] ] ], $ctx_admin );
assert_true( ! empty( $pt_blocked['result']['isError'] ) && false !== strpos( $pt_blocked['result']['content'][0]['text'] ?? '', 'wp_mcp_post_type_forbidden' ), 'allowed_post_types blocks restricted post type' );

$cur_set['allowed_post_types'] = '';
$cur_set['redact_pii_in_logs'] = true;
update_option( 'wp_mcp_settings', $cur_set, false );
$pii_masked = \WpMcp\Security\Guard::redact_for_audit( 'User alice@example.com called 555-123-4567' );
assert_true( false === strpos( $pii_masked, 'alice@example.com' ) && false !== strpos( $pii_masked, '[REDACTED_EMAIL]' ), 'PII log redaction masks email addresses' );
assert_true( false === strpos( $pii_masked, '555-123-4567' ) && false !== strpos( $pii_masked, '[REDACTED_PHONE]' ), 'PII log redaction masks phone numbers' );
$cur_set['redact_pii_in_logs'] = false;
update_option( 'wp_mcp_settings', $cur_set, false );

// MCP Protocol: logging/setLevel, resources/subscribe, completion/complete, notifications
$log_lvl = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1404, 'method' => 'logging/setLevel', 'params' => [ 'level' => 'warning' ] ], $ctx_admin );
assert_true( isset( $log_lvl['result'] ) && 'warning' === get_option( 'wp_mcp_log_level' ), 'logging/setLevel persists MCP log level' );

$res_sub = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1405, 'method' => 'resources/subscribe', 'params' => [ 'uri' => 'wordpress://site/overview' ] ], $ctx_admin );
assert_true( isset( $res_sub['result'] ) && in_array( 'wordpress://site/overview', (array) get_option( 'wp_mcp_resource_subscriptions', [] ), true ), 'resources/subscribe records resource URI' );

$res_unsub = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1406, 'method' => 'resources/unsubscribe', 'params' => [ 'uri' => 'wordpress://site/overview' ] ], $ctx_admin );
assert_true( isset( $res_unsub['result'] ) && ! in_array( 'wordpress://site/overview', (array) get_option( 'wp_mcp_resource_subscriptions', [] ), true ), 'resources/unsubscribe removes resource URI' );

$comp = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1407, 'method' => 'completion/complete', 'params' => [ 'ref' => [ 'type' => 'ref/prompt', 'name' => 'audit_site' ], 'argument' => [ 'name' => 'days', 'value' => '3' ] ] ], $ctx_admin );
assert_same( [ '30' ], $comp['result']['completion']['values'] ?? [], 'completion/complete returns matching argument suggestions' );

\WpMcp\Mcp\Server::queue_notification( 'notifications/tools/list_changed' );
$drained = \WpMcp\Mcp\Server::drain_notifications();
assert_true( 1 === count( $drained ) && 'notifications/tools/list_changed' === ( $drained[0]['method'] ?? '' ), 'Notification queue records and drains tools/list_changed' );

// New module tools registered
$reg_tools = $plugin->get_registry()->get_all_tools();
foreach ( [
	'wp_mcp_create_user',
	'wp_mcp_update_user',
	'wp_mcp_delete_user',
	'wp_mcp_destroy_user_sessions',
	'wp_mcp_update_plugin',
	'wp_mcp_delete_plugin',
	'wp_mcp_list_themes',
	'wp_mcp_switch_theme',
	'wp_mcp_delete_media',
	'wp_mcp_edit_image',
	'wp_mcp_restore_revision',
	'wp_mcp_flush_cache',
	'wp_mcp_network_create_site',
	'wp_mcp_network_toggle_plugin',
] as $expected_tool ) {
	assert_true( isset( $reg_tools[ $expected_tool ] ), "New tool registered: {$expected_tool}" );
}

// System flush cache execution
$flush_res = $server->handle_payload( [ 'jsonrpc' => '2.0', 'id' => 1408, 'method' => 'tools/call', 'params' => [ 'name' => 'wp_mcp_flush_cache', 'arguments' => [ 'object_cache' => true ] ] ], $ctx_admin );
$flush_json = json_decode( $flush_res['result']['content'][0]['text'] ?? '{}', true );
assert_true( ! empty( $flush_json['object_cache_flushed'] ), 'wp_mcp_flush_cache executes cleanly' );

// Outbound WebhookDispatcher SSRF & HMAC-SHA256 signature
$cur_set['outbound_webhooks_enabled'] = true;
$cur_set['outbound_webhook_url'] = 'http://127.0.0.1/hook';
update_option( 'wp_mcp_settings', $cur_set, false );
$wh_ssrf = $plugin->get_webhook_dispatcher()->dispatch( 'wp_mcp_test_webhook', [ 'ok' => true ], true );
assert_true( is_wp_error( $wh_ssrf ) && 'wp_mcp_ssrf_blocked' === $wh_ssrf->get_error_code(), 'Outbound webhook blocks SSRF localhost target' );

$cur_set['outbound_webhook_url'] = 'https://hooks.example.com/rickmcp';
$cur_set['outbound_webhook_secret'] = 'super_secret_hmac';
update_option( 'wp_mcp_settings', $cur_set, false );
$wh_ok = $plugin->get_webhook_dispatcher()->dispatch( 'wp_mcp_test_webhook', [ 'ok' => true ], true );
assert_true( ! is_wp_error( $wh_ok ) && ! empty( $wh_ok['sent'] ) && 0 === strpos( (string) ( $wh_ok['signature'] ?? '' ), 'sha256=' ), 'Outbound webhook dispatches with HMAC-SHA256 signature' );

// Admin settings export / reset
$rest_ctrl = new \WpMcp\Mcp\RestController(
	$server,
	$plugin->get_authenticator(),
	$plugin->get_rate_limiter(),
	$plugin->get_token_manager(),
	$plugin->get_audit_logger(),
	$plugin->get_snapshot_manager(),
	$addon_mgr
);
$exp_settings = $rest_ctrl->handle_admin_export_settings();
assert_true( isset( $exp_settings->get_data()['settings']['read_only_mode'] ), 'Admin settings export includes v1.3.0 settings' );
$reset_res = $rest_ctrl->handle_admin_reset_settings();
assert_true( ! empty( $reset_res->get_data()['reset'] ), 'Admin settings reset restores defaults cleanly' );

echo "\n15. Extended Theme & Plugin Add-ons Catalog (47+ Add-ons)\n";
$new_addon_slugs = [
	'oceanwp-theme',
	'hello-elementor-theme',
	'neve-theme',
	'blocksy-theme',
	'salient-theme',
	'avada-theme',
	'beaver-builder',
	'wpbakery',
	'w3-total-cache',
	'wp-super-cache',
	'wp-optimize',
	'solid-security',
	'tablepress',
	'popup-maker',
	'fluent-crm',
	'dokan',
];

$catalog_after = $addon_mgr->list_addons();
assert_true( count( $catalog_after ) >= 47, 'Catalog contains 47+ bundled theme and plugin add-ons' );
$catalog_slugs = array_column( $catalog_after, 'slug' );
foreach ( $new_addon_slugs as $slug ) {
	assert_true( in_array( $slug, $catalog_slugs, true ), "New add-on discovered in catalog: {$slug}" );
}

$test_registry = $plugin->get_registry();

// Verify OceanWP Theme add-on registration & execution
require_once WP_MCP_PATH . 'addons/oceanwp-theme/Addon.php';
$oceanwp_addon = new \WpMcp\Addons\Packages\OceanwpTheme\Addon();
$oceanwp_addon->register( $test_registry );
$owp_upd = $oceanwp_addon->tool_update_setting( [ 'key' => 'ocean_header_style', 'value' => 'transparent' ] );
assert_true( ! empty( $owp_upd['updated'] ) && 'transparent' === ( $oceanwp_addon->tool_get_settings( [ 'keys' => [ 'ocean_header_style' ] ] )['settings']['ocean_header_style'] ?? '' ), 'OceanWP add-on updates and reads theme_mods_oceanwp' );

// Verify Avada Theme add-on registration & execution
require_once WP_MCP_PATH . 'addons/avada-theme/Addon.php';
$avada_addon = new \WpMcp\Addons\Packages\AvadaTheme\Addon();
$avada_addon->register( $test_registry );
$av_upd = $avada_addon->tool_update_option( [ 'key' => 'header_layout', 'value' => 'v3' ] );
assert_true( ! empty( $av_upd['updated'] ) && 'v3' === ( $avada_addon->tool_get_options( [ 'keys' => [ 'header_layout' ] ] )['options']['header_layout'] ?? '' ), 'Avada add-on updates and reads fusion_options' );

// Verify TablePress add-on registration & execution
require_once WP_MCP_PATH . 'addons/tablepress/Addon.php';
$tp_post_id = wp_insert_post( [ 'post_type' => 'tablepress_table', 'post_title' => 'Pricing Table', 'post_status' => 'publish', 'post_content' => wp_json_encode( [ [ 'Plan', 'Price' ], [ 'Pro', '$49' ] ] ) ] );
update_option( 'tablepress_tables', [ 'table_post' => [ '1' => $tp_post_id ] ] );
$tp_addon = new \WpMcp\Addons\Packages\Tablepress\Addon();
$tp_addon->register( $test_registry );
$tp_list = $tp_addon->tool_list_tables();
assert_true( 1 === count( $tp_list['tables'] ) && 'Pricing Table' === $tp_list['tables'][0]['name'], 'TablePress add-on lists tables accurately' );
$tp_upd = $tp_addon->tool_update_table( [ 'table_id' => '1', 'data' => [ [ 'Plan', 'Price' ], [ 'Pro', '$59' ] ] ] );
assert_true( ! empty( $tp_upd['updated'] ) && '$59' === ( $tp_addon->tool_get_table( [ 'table_id' => '1' ] )['data'][1][1] ?? '' ), 'TablePress add-on updates and reads table rows' );

// Verify Popup Maker add-on registration & execution
require_once WP_MCP_PATH . 'addons/popup-maker/Addon.php';
$pum_id = wp_insert_post( [ 'post_type' => 'popup', 'post_title' => 'Welcome Offer', 'post_status' => 'draft' ] );
$pum_addon = new \WpMcp\Addons\Packages\PopupMaker\Addon();
$pum_addon->register( $test_registry );
$pum_tog = $pum_addon->tool_toggle_popup( [ 'popup_id' => $pum_id, 'enabled' => true ] );
assert_true( ! empty( $pum_tog['updated'] ) && 'publish' === $pum_tog['status'], 'Popup Maker add-on toggles popup status cleanly' );

// Verify Wordfence expanded add-on (6 tools + IP validation)
require_once WP_MCP_PATH . 'addons/wordfence/Addon.php';
$wf_addon = new \WpMcp\Addons\Packages\Wordfence\Addon();
$wf_addon->register( $test_registry );
$wf_status = $wf_addon->tool_get_status();
assert_true( array_key_exists( 'firewall_status', $wf_status ), 'Wordfence add-on returns firewall status' );
$wf_bad_ip = $wf_addon->tool_block_ip( [ 'ip' => 'not-an-ip' ] );
assert_true( is_wp_error( $wf_bad_ip ) && 'wp_mcp_wordfence_invalid_ip' === $wf_bad_ip->get_error_code(), 'Wordfence block_ip rejects invalid IP address' );
$wf_scan = $wf_addon->tool_trigger_scan();
assert_true( ! empty( $wf_scan['scan_started'] ), 'Wordfence trigger_scan executes cleanly' );
$wf_cfg = $wf_addon->tool_get_config();
assert_true( array_key_exists( 'config', $wf_cfg ), 'Wordfence get_config returns config structure' );
$wf_hits = $wf_addon->tool_list_live_traffic( [ 'limit' => 10 ] );
assert_true( array_key_exists( 'hits', $wf_hits ), 'Wordfence list_live_traffic returns hits array' );
$wf_bad_issue = $wf_addon->tool_resolve_issue( [ 'issue_id' => 0, 'action' => 'invalid' ] );
assert_true( is_wp_error( $wf_bad_issue ) && 'wp_mcp_wordfence_invalid_issue' === $wf_bad_issue->get_error_code(), 'Wordfence resolve_issue validates issue_id and action' );

echo "\n========================================\n";
echo "Results: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
