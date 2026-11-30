<?php
/**
 * Standalone WordPress + WooCommerce Test Harness Bootstrap for WP-MCP.
 *
 * @package WpMcp\Tests
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'tests/tmp-content' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );

/**
 * Global in-memory WordPress state for deterministic tests.
 */
class WpMcp_Test_State {
	public static array $options      = [];
	public static array $transients   = [];
	public static array $posts        = [];
	public static array $post_meta    = [];
	public static array $users        = [];
	public static array $tokens       = [];
	public static array $audit_logs   = [];
	public static array $hooks        = [];
	public static array $products     = [];
	public static array $orders       = [];
	public static array $coupons      = [];
	public static int $current_user   = 0;
	public static int $next_post_id   = 100;
	public static int $next_token_id  = 1;
	public static int $next_log_id    = 1;

	public static function reset(): void {
		self::$options       = [
			'blogname'            => 'Test WordPress Store',
			'blogdescription'     => 'Just another AI-powered site',
			'active_plugins'      => [ 'rickmcp/rickmcp.php', 'woocommerce/woocommerce.php' ],
			'permalink_structure' => '/%postname%/',
		];
		self::$transients    = [];
		self::$posts         = [];
		self::$post_meta     = [];
		self::$tokens        = [];
		self::$audit_logs    = [];
		self::$hooks         = [];
		self::$products      = [];
		self::$orders        = [];
		self::$coupons       = [];
		self::$current_user  = 0;
		self::$next_post_id  = 100;
		self::$next_token_id = 1;
		self::$next_log_id   = 1;

		$admin               = new WP_User( 1, 'admin', 'admin@example.com', [ 'administrator' ] );
		$editor              = new WP_User( 2, 'editor', 'editor@example.com', [ 'editor' ] );
		self::$users         = [
			1 => $admin,
			2 => $editor,
		];
	}
}

class WP_Error {
	private string $code;
	private string $message;
	private $data;

	public function __construct( string $code = '', string $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

class WP_User {
	public int $ID;
	public string $user_login;
	public string $display_name;
	public string $user_email;
	public array $roles;

	public function __construct( int $id, string $login, string $email, array $roles ) {
		$this->ID           = $id;
		$this->user_login   = $login;
		$this->display_name = ucfirst( $login );
		$this->user_email   = $email;
		$this->roles        = $roles;
	}

	public function has_cap( string $cap ): bool {
		if ( in_array( 'administrator', $this->roles, true ) ) {
			return true;
		}
		$editor_caps = [ 'read', 'edit_posts', 'edit_others_posts', 'publish_posts', 'delete_posts', 'edit_post', 'delete_post', 'upload_files', 'manage_categories', 'moderate_comments' ];
		return in_array( $cap, $editor_caps, true );
	}

	public function set_role( string $role ): void {
		$this->roles = [ $role ];
	}
}

class WP_Post {
	public int $ID;
	public string $post_title = '';
	public string $post_content = '';
	public string $post_excerpt = '';
	public string $post_type = 'post';
	public string $post_status = 'draft';
	public string $post_name = '';
	public int $post_author = 1;
	public string $post_date_gmt = '';
	public string $post_modified_gmt = '';

	public function __construct( array $data = [] ) {
		foreach ( $data as $k => $v ) {
			if ( property_exists( $this, $k ) ) {
				$this->$k = $v;
			}
		}
	}
}

class WP_Query {
	public array $posts = [];
	public int $found_posts = 0;

	public function __construct( array $args = [] ) {
		$pt     = $args['post_type'] ?? 'post';
		$status = $args['post_status'] ?? 'any';
		foreach ( WpMcp_Test_State::$posts as $p ) {
			if ( $p->post_type !== $pt ) {
				continue;
			}
			if ( 'any' !== $status && $p->post_status !== $status ) {
				continue;
			}
			if ( ! empty( $args['s'] ) && false === stripos( $p->post_title . ' ' . $p->post_content, (string) $args['s'] ) ) {
				continue;
			}
			$this->posts[] = $p;
		}
		$this->found_posts = count( $this->posts );
	}
}

function get_posts( array $args = [] ): array {
	$q = new WP_Query( $args );
	return $q->posts;
}

class WP_REST_Request {
	private string $method;
	private string $route;
	private array $headers = [];
	private array $params = [];
	private string $body = '';
	private array $json_params = [];

	public function __construct( string $method = 'GET', string $route = '/' ) {
		$this->method = strtoupper( $method );
		$this->route  = $route;
	}

	public function set_header( string $name, string $val ): void {
		$this->headers[ strtolower( $name ) ] = $val;
	}

	public function get_header( string $name ) {
		return $this->headers[ strtolower( $name ) ] ?? null;
	}

	public function set_param( string $key, $val ): void {
		$this->params[ $key ] = $val;
	}

	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null;
	}

	public function set_body( string $body ): void {
		$this->body        = $body;
		$decoded           = json_decode( $body, true );
		$this->json_params = is_array( $decoded ) ? $decoded : [];
	}

	public function get_body(): string {
		return $this->body;
	}

	public function get_json_params(): array {
		return $this->json_params;
	}

	public function get_method(): string {
		return $this->method;
	}

	public function get_route(): string {
		return $this->route;
	}
}

class WP_REST_Response {
	public $data;
	public int $status;
	public array $headers = [];

	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	public function header( string $key, string $val ): void {
		$this->headers[ $key ] = $val;
	}

	public function get_status(): int {
		return $this->status;
	}

	public function get_data() {
		return $this->data;
	}
}

class WpMcp_Stub_Wpdb {
	public string $prefix = 'wp_';
	public int $insert_id = 0;

	public function get_charset_collate(): string {
		return 'DEFAULT CHARSET=utf8mb4';
	}

	public function prepare( string $query, ...$args ): string {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%([ids])/',
				static function ( array $matches ) use ( $arg ): string {
					if ( 'i' === $matches[1] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					}
					return 'd' === $matches[1] || is_int( $arg )
						? (string) (int) $arg
						: "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}

	public function query( string $sql ) {
		if ( false !== strpos( $sql, 'DELETE FROM' ) && false !== strpos( $sql, 'wp_mcp_audit_logs' ) && preg_match( "/created_at < '([^']+)'/", $sql, $m ) ) {
			$cutoff = strtotime( $m[1] );
			$count  = 0;
			foreach ( WpMcp_Test_State::$audit_logs as $id => $row ) {
				if ( strtotime( (string) $row['created_at'] ) < $cutoff ) {
					unset( WpMcp_Test_State::$audit_logs[ $id ] );
					++$count;
				}
			}
			return $count;
		}
		return true;
	}

	public function insert( string $table, array $data, array $format = [] ) {
		if ( false !== strpos( $table, 'wp_mcp_tokens' ) ) {
			$id = WpMcp_Test_State::$next_token_id++;
			$data['id'] = $id;
			WpMcp_Test_State::$tokens[ $id ] = $data;
			$this->insert_id = $id;
			return 1;
		}
		if ( false !== strpos( $table, 'wp_mcp_audit_logs' ) ) {
			$id = WpMcp_Test_State::$next_log_id++;
			$data['id'] = $id;
			WpMcp_Test_State::$audit_logs[ $id ] = $data;
			$this->insert_id = $id;
			return 1;
		}
		return false;
	}

	public function update( string $table, array $data, array $where ) {
		if ( false !== strpos( $table, 'wp_mcp_tokens' ) && isset( $where['id'] ) ) {
			$id = (int) $where['id'];
			if ( isset( WpMcp_Test_State::$tokens[ $id ] ) ) {
				WpMcp_Test_State::$tokens[ $id ] = array_merge( WpMcp_Test_State::$tokens[ $id ], $data );
				return 1;
			}
			return 0;
		}
		if ( false !== strpos( $table, 'wp_mcp_audit_logs' ) && isset( $where['id'] ) ) {
			$id = (int) $where['id'];
			if ( isset( WpMcp_Test_State::$audit_logs[ $id ] ) ) {
				WpMcp_Test_State::$audit_logs[ $id ] = array_merge( WpMcp_Test_State::$audit_logs[ $id ], $data );
				return 1;
			}
			return 0;
		}
		return 0;
	}

	public function get_row( string $sql, string $output = ARRAY_A ) {
		if ( false !== strpos( $sql, 'wp_mcp_tokens' ) && preg_match( "/token_hash = '([^']+)'/", $sql, $m ) ) {
			foreach ( WpMcp_Test_State::$tokens as $row ) {
				if ( $row['token_hash'] === $m[1] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'wp_mcp_audit_logs' ) && preg_match( '/id = (\d+)/', $sql, $m ) ) {
			return WpMcp_Test_State::$audit_logs[ (int) $m[1] ] ?? null;
		}
		return null;
	}

	public function get_results( string $sql, string $output = ARRAY_A ): array {
		if ( 0 === stripos( trim( $sql ), 'SHOW TABLE STATUS' ) ) {
			return [
				[ 'Name' => 'wp_posts', 'Rows' => 42, 'Data_length' => 16384, 'Index_length' => 4096 ],
				[ 'Name' => 'wp_mcp_audit_logs', 'Rows' => count( WpMcp_Test_State::$audit_logs ), 'Data_length' => 8192, 'Index_length' => 2048 ],
			];
		}
		if ( false !== strpos( $sql, 'wp_mcp_tokens' ) ) {
			return array_reverse( array_values( WpMcp_Test_State::$tokens ) );
		}
		if ( false !== strpos( $sql, 'wp_mcp_audit_logs' ) ) {
			return array_values(
				array_map(
					static function ( array $r ): array {
						$r['has_snapshot'] = ! empty( $r['snapshot_json'] ) ? 1 : 0;
						return $r;
					},
					array_reverse( array_values( WpMcp_Test_State::$audit_logs ) )
				)
			);
		}
		return [];
	}
}

$GLOBALS['wpdb'] = new WpMcp_Stub_Wpdb();

// Core WordPress Stubs.
function __( string $text, string $domain = 'default' ): string { return $text; }
function esc_html__( string $text, string $domain = 'default' ): string { return $text; }
function esc_html_e( string $text, string $domain = 'default' ): void { echo $text; }
function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return 'https://example.com/wp-content/plugins/wp-mcp/'; }
function plugin_basename( string $file ): string { return 'rickmcp/rickmcp.php'; }
function register_activation_hook( string $file, callable $cb ): void {}
function register_deactivation_hook( string $file, callable $cb ): void {}
function load_plugin_textdomain( string $domain, bool $dep, string $path ): void {}
function is_admin(): bool { return false; }
function is_rtl(): bool { return false; }
function is_ssl(): bool { return true; }
function trailingslashit( string $s ): string { return rtrim( $s, '/\\' ) . '/'; }
function wp_unslash( $val ) { return is_string( $val ) ? stripslashes( $val ) : $val; }
function wp_slash( $val ) { return $val; }
function sanitize_text_field( string $str ): string { return trim( strip_tags( $str ) ); }
if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( string $str ): string { return trim( strip_tags( $str ) ); } }
function sanitize_key( string $key ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function sanitize_title( string $title ): string { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( $title ) ), '-' ); }
function sanitize_user( string $u ): string { return preg_replace( '/[^a-zA-Z0-9_\.\-@ ]/', '', $u ); }
function wp_kses_post( string $data ): string { return $data; }
function esc_url_raw( string $url ): string { return filter_var( $url, FILTER_SANITIZE_URL ) ?: ''; }
function esc_url( string $url ): string { return esc_url_raw( $url ); }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function admin_url( string $path = '' ): string { return 'https://example.com/wp-admin/' . ltrim( $path, '/' ); }
function absint( $n ): int { return abs( (int) $n ); }
function wp_json_encode( $data, int $options = 0 ) { return json_encode( $data, $options ); }
function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function wp_generate_uuid4(): string { return sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000, mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff) ); }
function wp_generate_password( int $len = 12 ): string { return bin2hex( random_bytes( max( 1, intdiv( $len, 2 ) ) ) ); }
function maybe_unserialize( $data ) { return ( is_string( $data ) && @unserialize( $data ) !== false ) ? unserialize( $data ) : $data; }
function dbDelta( string $sql ): array { return []; }

function add_action( string $tag, callable $cb, int $priority = 10 ): void {
	WpMcp_Test_State::$hooks['actions'][ $tag ][ $priority ][] = $cb;
}
function do_action( string $tag, ...$args ): void {
	if ( empty( WpMcp_Test_State::$hooks['actions'][ $tag ] ) ) return;
	ksort( WpMcp_Test_State::$hooks['actions'][ $tag ] );
	foreach ( WpMcp_Test_State::$hooks['actions'][ $tag ] as $list ) {
		foreach ( $list as $cb ) {
			$cb( ...$args );
		}
	}
}
function apply_filters( string $tag, $value, ...$args ) {
	if ( empty( WpMcp_Test_State::$hooks['filters'][ $tag ] ) ) return $value;
	foreach ( WpMcp_Test_State::$hooks['filters'][ $tag ] as $list ) {
		foreach ( $list as $cb ) {
			$value = $cb( $value, ...$args );
		}
	}
	return $value;
}
function add_filter( string $tag, callable $cb, int $priority = 10 ): void {
	WpMcp_Test_State::$hooks['filters'][ $tag ][ $priority ][] = $cb;
}

function get_option( string $opt, $default = false ) { return WpMcp_Test_State::$options[ $opt ] ?? $default; }
function add_option( string $opt, $val ): bool { WpMcp_Test_State::$options[ $opt ] = $val; return true; }
function update_option( string $opt, $val ): bool { WpMcp_Test_State::$options[ $opt ] = $val; return true; }
function delete_option( string $opt ): bool { unset( WpMcp_Test_State::$options[ $opt ] ); return true; }

function get_transient( string $k ) {
	if ( ! isset( WpMcp_Test_State::$transients[ $k ] ) ) return false;
	$entry = WpMcp_Test_State::$transients[ $k ];
	if ( $entry['exp'] > 0 && $entry['exp'] < time() ) {
		unset( WpMcp_Test_State::$transients[ $k ] );
		return false;
	}
	return $entry['val'];
}
function set_transient( string $k, $val, int $ttl = 0 ): bool {
	WpMcp_Test_State::$transients[ $k ] = [ 'val' => $val, 'exp' => $ttl > 0 ? time() + $ttl : 0 ];
	return true;
}
function delete_transient( string $k ): bool { unset( WpMcp_Test_State::$transients[ $k ] ); return true; }

function get_userdata( int $id ) { return WpMcp_Test_State::$users[ $id ] ?? false; }
function get_users( array $q = [] ): array { return array_values( WpMcp_Test_State::$users ); }
function wp_set_current_user( int $id ): void { WpMcp_Test_State::$current_user = $id; }
function get_current_user_id(): int { return WpMcp_Test_State::$current_user; }
function wp_get_current_user() { return WpMcp_Test_State::$users[ WpMcp_Test_State::$current_user ] ?? new WP_User( 0, 'guest', '', [] ); }
function current_user_can( string $cap, ...$args ): bool {
	$u = wp_get_current_user();
	return $u->ID > 0 && $u->has_cap( $cap );
}
function wp_authenticate_application_password( $user, string $username, string $password ) {
	if ( 'admin' === $username && 'valid-app-pass' === $password ) {
		return WpMcp_Test_State::$users[1];
	}
	return new WP_Error( 'invalid_application_password', 'Invalid app password' );
}

function get_bloginfo( string $show = '' ): string {
	return match ( $show ) {
		'name' => (string) get_option( 'blogname', 'Test Site' ),
		'description' => (string) get_option( 'blogdescription', '' ),
		'version' => '6.7',
		'language' => 'en-US',
		default => 'Test',
	};
}
function home_url( string $path = '' ): string { return 'https://example.com' . $path; }
function site_url( string $path = '' ): string { return 'https://example.com' . $path; }
function rest_url( string $path = '' ): string { return 'https://example.com/wp-json/' . ltrim( $path, '/' ); }
function add_query_arg( $k, $v = '', ?string $url = null ): string {
	if ( is_array( $k ) ) {
		$target = (string) $v;
		$sep    = false === strpos( $target, '?' ) ? '?' : '&';
		return $target . $sep . http_build_query( $k );
	}
	$target = (string) $url;
	$sep    = false === strpos( $target, '?' ) ? '?' : '&';
	return $target . $sep . urlencode( (string) $k ) . '=' . urlencode( (string) $v );
}
function register_rest_route( string $ns, string $route, array $args ): void {}

function get_post( $id, string $output = 'OBJECT' ) {
	$p = WpMcp_Test_State::$posts[ (int) $id ] ?? null;
	if ( ! $p ) return null;
	return ARRAY_A === $output ? get_object_vars( $p ) : $p;
}
function wp_insert_post( array $data, bool $wp_error = false ) {
	$id = WpMcp_Test_State::$next_post_id++;
	$data['ID'] = $id;
	$data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s' );
	$data['post_modified_gmt'] = $data['post_date_gmt'];
	$data['post_name'] = $data['post_name'] ?? sanitize_title( (string) ( $data['post_title'] ?? 'post-' . $id ) );
	WpMcp_Test_State::$posts[ $id ] = new WP_Post( $data );
	return $id;
}
function wp_update_post( array $data, bool $wp_error = false ) {
	$id = (int) ( $data['ID'] ?? 0 );
	if ( ! isset( WpMcp_Test_State::$posts[ $id ] ) ) return new WP_Error( 'missing', 'Not found' );
	foreach ( $data as $k => $v ) {
		if ( property_exists( WpMcp_Test_State::$posts[ $id ], $k ) ) {
			WpMcp_Test_State::$posts[ $id ]->$k = $v;
		}
	}
	return $id;
}
function wp_delete_post( int $id, bool $force = false ) {
	if ( ! isset( WpMcp_Test_State::$posts[ $id ] ) ) return false;
	if ( $force ) {
		unset( WpMcp_Test_State::$posts[ $id ] );
	} else {
		WpMcp_Test_State::$posts[ $id ]->post_status = 'trash';
	}
	return true;
}
function get_post_status( int $id ) { return WpMcp_Test_State::$posts[ $id ]->post_status ?? false; }
function get_permalink( int $id ): string { return 'https://example.com/?p=' . $id; }
function get_post_thumbnail_id( int $id ): int { return (int) get_post_meta( $id, '_thumbnail_id', true ); }
function set_post_thumbnail( int $id, int $thumb ): bool { return update_post_meta( $id, '_thumbnail_id', $thumb ); }
function delete_post_thumbnail( int $id ): bool { return delete_post_meta( $id, '_thumbnail_id' ); }
function wp_get_attachment_image_url( int $id, string $size = 'thumbnail' ): string { return 'https://example.com/wp-content/uploads/' . $id . '.jpg'; }
function get_comments( array $args = [] ): array {
	return [
		(object) [
			'comment_ID'      => 10,
			'comment_post_ID' => $args['post_id'] ?? 100,
			'comment_author'  => 'Customer',
			'comment_content' => 'Great product!',
			'comment_approved'=> '1',
			'comment_date'    => '2026-11-30 12:00:00',
		],
	];
}
function get_comment( int $id ) {
	return (object) [
		'comment_ID'      => $id,
		'comment_post_ID' => 100,
		'comment_author'  => 'Customer',
		'comment_content' => 'Great product!',
		'comment_approved'=> '1',
		'comment_date'    => '2026-11-30 12:00:00',
	];
}
function wp_set_comment_status( int $id, string $status ): bool { return true; }
function wp_insert_comment( array $args ): int { return 99; }
function get_comment_meta( int $id, string $key, bool $single = false ) {
	if ( 'rating' === $key ) { return 5; }
	return $single ? '' : [];
}
function wp_set_post_tags( int $id, array $tags ): void {}
function wp_set_post_categories( int $id, array $cats, bool $append = false ): void {}
function get_post_meta( int $id, string $key = '', bool $single = false ) {
	$all = WpMcp_Test_State::$post_meta[ $id ] ?? [];
	if ( '' === $key ) {
		$wrapped = [];
		foreach ( $all as $k => $v ) { $wrapped[ $k ] = [ $v ]; }
		return $wrapped;
	}
	return $all[ $key ] ?? ( $single ? '' : [] );
}
function update_post_meta( int $id, string $key, $val ): bool {
	WpMcp_Test_State::$post_meta[ $id ][ $key ] = $val;
	return true;
}
function delete_post_meta( int $id, string $key ): bool {
	unset( WpMcp_Test_State::$post_meta[ $id ][ $key ] );
	return true;
}
function taxonomy_exists( string $t ): bool { return in_array( $t, [ 'category', 'post_tag', 'product_cat' ], true ); }
function get_post_types( array $args = [], string $output = 'names' ): array { return [ 'post' => (object) [ 'label' => 'Posts', 'hierarchical' => false ] ]; }
function get_taxonomies( array $args = [], string $output = 'names' ): array { return [ 'category' => (object) [ 'label' => 'Categories', 'hierarchical' => true ] ]; }
function wp_http_validate_url( string $url ) { return $url; }
class WP_Theme {
	public function get_template(): string { return (string) get_option( 'template', 'astra' ); }
	public function get_stylesheet(): string { return (string) get_option( 'stylesheet', 'astra' ); }
	public function get( string $header ): string { return ''; }
}
function wp_get_theme( $stylesheet = null, $theme_root = null ): WP_Theme {
	return new WP_Theme();
}
function get_plugins(): array {
	return [
		'wp-mcp/wp-mcp.php'           => [ 'Name' => 'WP-MCP', 'Version' => '1.0.0' ],
		'woocommerce/woocommerce.php' => [ 'Name' => 'WooCommerce', 'Version' => '9.4.0' ],
	];
}
function activate_plugin( string $p ) { return null; }
function deactivate_plugins( string $p ): void {}

// WooCommerce Stubs.
class WooCommerce {}
function wc_clean( $var ) { return is_string( $var ) ? sanitize_text_field( $var ) : $var; }

class WC_Product_Simple {
	protected int $id = 0;
	protected string $name = '';
	protected string $type = 'simple';
	protected string $status = 'publish';
	protected string $regular_price = '0';
	protected string $sale_price = '';
	protected string $sku = '';
	protected string $description = '';
	protected string $short_desc = '';
	protected bool $manage_stock = false;
	protected ?int $stock_qty = null;
	protected string $stock_status = 'instock';
	protected array $attributes = [];
	protected array $children = [];

	public function get_id(): int { return $this->id; }
	public function get_name(): string { return $this->name; }
	public function get_type(): string { return $this->type; }
	public function is_type( string $t ): bool { return $this->type === $t; }
	public function get_status(): string { return $this->status; }
	public function get_price(): string { return '' !== $this->sale_price ? $this->sale_price : $this->regular_price; }
	public function get_regular_price(): string { return $this->regular_price; }
	public function get_sale_price(): string { return $this->sale_price; }
	public function get_sku(): string { return $this->sku; }
	public function get_description(): string { return $this->description; }
	public function get_short_description(): string { return $this->short_desc; }
	public function get_stock_status(): string { return $this->stock_status; }
	public function get_stock_quantity(): ?int { return $this->stock_qty; }
	public function get_children(): array { return $this->children; }
	public function add_child( int $cid ): void { $this->children[] = $cid; }

	public function set_name( string $v ): void { $this->name = $v; }
	public function set_status( string $v ): void { $this->status = $v; }
	public function set_regular_price( string $v ): void { $this->regular_price = $v; }
	public function set_sale_price( string $v ): void { $this->sale_price = $v; }
	public function set_sku( string $v ): void { $this->sku = $v; }
	public function set_description( string $v ): void { $this->description = $v; }
	public function set_short_description( string $v ): void { $this->short_desc = $v; }
	public function set_manage_stock( bool $v ): void { $this->manage_stock = $v; }
	public function set_stock_quantity( int $v ): void { $this->stock_qty = $v; }
	public function set_stock_status( string $v ): void { $this->stock_status = $v; }
	public function set_category_ids( array $v ): void {}
	public function set_image_id( int $v ): void {}
	public function set_attributes( array $v ): void { $this->attributes = $v; }
	public function get_attributes(): array { return $this->attributes; }

	public function save(): int {
		if ( 0 === $this->id ) {
			$this->id = wp_insert_post( [ 'post_title' => $this->name, 'post_type' => 'product', 'post_status' => $this->status ] );
		}
		WpMcp_Test_State::$products[ $this->id ] = $this;
		return $this->id;
	}
}

class WC_Product_Variable extends WC_Product_Simple {
	protected string $type = 'variable';
}

class WC_Product_Variation extends WC_Product_Simple {
	protected string $type = 'variation';
	protected int $parent_id = 0;
	public function set_parent_id( int $pid ): void { $this->parent_id = $pid; }
	public function save(): int {
		$id = parent::save();
		if ( $this->parent_id > 0 && isset( WpMcp_Test_State::$products[ $this->parent_id ] ) ) {
			WpMcp_Test_State::$products[ $this->parent_id ]->add_child( $id );
		}
		return $id;
	}
}

class WC_Product_Attribute {
	public function set_name( string $n ): void {}
	public function set_options( array $o ): void {}
	public function set_visible( bool $v ): void {}
	public function set_variation( bool $v ): void {}
}

class WC_Coupon {
	private int $id = 0;
	private string $code = '';
	private string $amount = '0';
	public function set_code( string $c ): void { $this->code = $c; }
	public function get_code(): string { return $this->code; }
	public function set_discount_type( string $t ): void {}
	public function set_amount( string $a ): void { $this->amount = $a; }
	public function get_amount(): string { return $this->amount; }
	public function set_minimum_amount( string $m ): void {}
	public function set_usage_limit( int $u ): void {}
	public function set_date_expires( string $d ): void {}
	public function set_free_shipping( bool $f ): void {}
	public function save(): int {
		$this->id = wp_insert_post( [ 'post_title' => $this->code, 'post_type' => 'shop_coupon' ] );
		WpMcp_Test_State::$coupons[ $this->id ] = $this;
		return $this->id;
	}
}

function wc_get_product( int $id ) { return WpMcp_Test_State::$products[ $id ] ?? null; }
function wc_get_products( array $q = [] ): array {
	$out = [];
	foreach ( WpMcp_Test_State::$products as $p ) {
		if ( $p->is_type( 'variation' ) ) continue;
		if ( ! empty( $q['include'] ) && ! in_array( $p->get_id(), $q['include'], true ) ) continue;
		if ( ! empty( $q['stock_status'] ) && $p->get_stock_status() !== $q['stock_status'] ) continue;
		$out[] = $p;
	}
	return $out;
}
function wc_get_orders( array $q = [] ): array { return array_values( WpMcp_Test_State::$orders ); }
function wc_get_order( int $id ) { return WpMcp_Test_State::$orders[ $id ] ?? null; }
function get_woocommerce_currency(): string { return 'USD'; }

// Upload dir & Famous Plugin Stubs for Modular Add-on Testing.
function wp_upload_dir(): array {
	return [ 'basedir' => WP_CONTENT_DIR . '/uploads', 'baseurl' => 'https://example.com/wp-content/uploads' ];
}
define( 'ELEMENTOR_VERSION', '3.24.0' );
define( 'WPCF7_VERSION', '5.9.8' );
define( 'WPFORMS_VERSION', '1.9.1' );
define( 'LSCWP_V', '6.5.1' );
define( 'POLYLANG_VERSION', '3.6.4' );

function acf_get_field_groups(): array {
	return [ [ 'key' => 'group_hero', 'title' => 'Hero Settings', 'active' => true ] ];
}
function acf_get_fields( string $key ): array {
	return [ [ 'key' => 'field_headline', 'name' => 'hero_headline', 'label' => 'Hero Headline', 'type' => 'text' ] ];
}
function update_field( string $sel, $val, $post_id ): bool {
	return is_numeric( $post_id ) ? update_post_meta( (int) $post_id, $sel, $val ) : update_option( 'options_' . $sel, $val );
}
function get_fields( $post_id ): array {
	return is_numeric( $post_id ) ? ( WpMcp_Test_State::$post_meta[ (int) $post_id ] ?? [] ) : [];
}

function pll_languages_list(): array { return [ 'en', 'fa' ]; }
function pll_default_language(): string { return 'en'; }
function pll_get_post_language( int $pid ): string { return (string) get_post_meta( $pid, '_pll_lang', true ); }
function pll_get_post_translations( int $pid ): array { return (array) get_post_meta( $pid, '_pll_map', true ); }
function pll_set_post_language( int $pid, string $lang ): void { update_post_meta( $pid, '_pll_lang', $lang ); }
function pll_save_post_translations( array $map ): void {
	foreach ( $map as $pid ) { update_post_meta( (int) $pid, '_pll_map', $map ); }
}

// New Add-ons, Media, Multisite, and WooCommerce Extended Stubs.
define( 'WP_ROCKET_VERSION', '3.17.1' );
function rocket_clean_domain(): void {}
function rocket_clean_post( int $pid ): void {}
function run_rocket_sitemap_preload(): void {}

class GFAPI {
	public static function get_forms(): array { return [ [ 'id' => 1, 'title' => 'Lead Form', 'is_active' => true ] ]; }
	public static function get_form( int $id ) { return 1 === $id ? [ 'id' => 1, 'title' => 'Lead Form', 'fields' => [] ] : false; }
	public static function get_entries( int $id ): array { return [ [ 'id' => 10, '1' => 'Alice' ] ]; }
}

define( 'ICL_SITEPRESS_VERSION', '4.6.13' );
define( 'TUTOR_VERSION', '2.7.5' );
define( 'WOODMART_CORE_VERSION', '1.0.44' );
define( 'ASTRA_THEME_VERSION', '4.8.0' );
define( 'TIELABS_JANNAH_VERSION', '6.2.0' );

class Astra_Minify {
	public static function refresh_assets(): void {}
}

class TIELABS_HELPER {
	public static function clear_transients(): void {}
}

function sanitize_hex_color( string $color ): ?string {
	if ( '' === $color ) {
		return '';
	}
	if ( preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $color ) ) {
		return $color;
	}
	return null;
}

function get_theme_mod( string $name, $default = false ) {
	$theme = get_option( 'stylesheet', 'astra' );
	$mods  = get_option( "theme_mods_{$theme}", [] );
	return is_array( $mods ) && array_key_exists( $name, $mods ) ? $mods[ $name ] : $default;
}

function set_theme_mod( string $name, $value ): bool {
	$theme = get_option( 'stylesheet', 'astra' );
	$mods  = get_option( "theme_mods_{$theme}", [] );
	if ( ! is_array( $mods ) ) {
		$mods = [];
	}
	$mods[ $name ] = $value;
	return update_option( "theme_mods_{$theme}", $mods );
}

function sanitize_file_name( string $name ): string { return preg_replace( '/[^a-zA-Z0-9\._\-]/', '', $name ); }
function wp_upload_bits( string $name, $dep, string $bits ): array {
	return [ 'file' => WP_CONTENT_DIR . '/uploads/' . $name, 'url' => 'https://example.com/wp-content/uploads/' . $name, 'error' => false ];
}
function wp_insert_attachment( array $args, string $file ): int {
	return (int) wp_insert_post( array_merge( $args, [ 'post_type' => 'attachment', 'post_status' => 'inherit' ] ) );
}
function wp_get_sidebars_widgets(): array { return [ 'sidebar-1' => [ 'search-2', 'recent-posts-2' ] ]; }
function is_multisite(): bool { return true; }
function get_sites( array $args = [] ): array { return [ (object) [ 'blog_id' => 1, 'domain' => 'example.com', 'path' => '/', 'public' => 1 ] ]; }
function get_blog_details( int $id ) { return 1 === $id ? (object) [ 'blog_id' => 1 ] : false; }
function switch_to_blog( int $id ): void {}
function restore_current_blog(): void {}
function wc_get_customer_order_count( int $uid ): int { return 3; }
function wc_get_customer_total_spent( int $uid ): string { return '249.50'; }
class WC_Shipping_Zones {
	public static function get_zones(): array {
		return [ [ 'id' => 1, 'zone_name' => 'Domestic', 'shipping_methods' => [ (object) [ 'id' => 'flat_rate', 'title' => 'Flat Rate', 'enabled' => 'yes' ] ] ] ];
	}
}
function WC() {
	return new class {
		public $payment_gateways;
		public function __construct() {
			$this->payment_gateways = new class {
				public function payment_gateways(): array {
					return [ (object) [ 'id' => 'bacs', 'title' => 'Bank Transfer', 'enabled' => 'yes' ] ];
				}
			};
		}
		public function payment_gateways() { return $this->payment_gateways; }
	};
}

require_once dirname( __DIR__ ) . '/rickmcp.php';
WpMcp_Test_State::reset();
