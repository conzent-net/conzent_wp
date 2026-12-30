<?php
/**
 * @link https://getconzent.com/
 *
 * @wordpress-plugin
 * Plugin Name: GetConzent CMP — Cookie Banner & Consent Management
 * Plugin URI: https://getconzent.com/
 * Description: GDPR, CCPA & ePrivacy compliant cookie banner. IAB TCF v2.4 (2.2 + 2.3) and Google CMP Certified. Supports self-hosted (OCI) and Conzent Cloud.
 * Version: 2.2.6
 * Requires at least: 5.8
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Author: Conzent ApS
 * Author URI: https://getconzent.com/about/
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: getconzent-cmp-cookie-banner-consent-management
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GETCONZENT_CMP_PLUGIN_VERSION', '2.2.6' );
define( 'GETCONZENT_CMP_PLUGIN_FILE', __FILE__ );
define( 'GETCONZENT_CMP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GETCONZENT_CMP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once GETCONZENT_CMP_PLUGIN_DIR . 'includes/request-guard.php';
require_once GETCONZENT_CMP_PLUGIN_DIR . 'includes/consent-default.php';

/**
 * True when wp-config.php pins the server with CONZENT_SERVER_URL. Automation
 * for self-hosted installs can set it before the plugin is ever activated.
 */
function getconzent_cmp_server_url_is_constant(): bool {
	return defined( 'CONZENT_SERVER_URL' ) && is_string( CONZENT_SERVER_URL ) && '' !== CONZENT_SERVER_URL;
}

/**
 * Get the configured Conzent server URL (trailing slash stripped).
 */
function getconzent_cmp_get_server_url(): string {
	if ( getconzent_cmp_server_url_is_constant() ) {
		return untrailingslashit( CONZENT_SERVER_URL );
	}
	$url = get_option( 'conzent_server_url', '' );
	if ( empty( $url ) ) {
		$url = 'https://app.getconzent.com';
	}
	return untrailingslashit( $url );
}

/**
 * Get the API base URL derived from the server URL.
 */
function getconzent_cmp_get_api_url(): string {
	return getconzent_cmp_get_server_url() . '/api/v1';
}

/* --- Hooks ------------------------------------------------------------ */

add_action( 'wp_enqueue_scripts', 'getconzent_cmp_enqueue_frontend', PHP_INT_MAX - 99 );
// Priority 0: the loader must be the first script in <head>. It registers the
// consent defaults itself, and a Google tag that initialises ahead of it would
// discard those defaults for arriving late.
add_action( 'wp_head', 'getconzent_cmp_print_loader', 0 );
add_action( 'init', 'getconzent_cmp_register_shortcodes' );
add_action( 'admin_menu', 'getconzent_cmp_register_admin_menu' );
add_action( 'plugins_loaded', 'getconzent_cmp_update_check' );
add_action( 'activated_plugin', 'getconzent_cmp_save_activation_error' );
add_action( 'admin_enqueue_scripts', 'getconzent_cmp_enqueue_admin' );

// Automatic setup: the responder answers before anything that could redirect
// or gate the front end (coming-soon and force-login plugins act on
// template_redirect); the bootstrap runs before wp_cron spawns at priority 10,
// so a visitor request kicks the claim off without waiting for it.
add_action( 'init', 'getconzent_cmp_claim_responder', 0 );
add_action( 'init', 'getconzent_cmp_claim_bootstrap', 5 );
add_action( 'admin_init', 'getconzent_cmp_claim_admin_watchdog' );
add_action( 'conzent_claim_attempt', 'getconzent_cmp_claim_cron' );
add_action( 'admin_post_conzent_claim_retry', 'getconzent_cmp_claim_retry_action' );
add_action( 'admin_post_conzent_claim_dismiss', 'getconzent_cmp_claim_dismiss_action' );
add_action( 'admin_notices', 'getconzent_cmp_claim_admin_notice' );

register_activation_hook( __FILE__, 'getconzent_cmp_activate' );
register_deactivation_hook( __FILE__, 'getconzent_cmp_deactivate' );

add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

/* --- Activation ------------------------------------------------------- */

/**
 * The options automatic setup keeps, all per blog.
 */
function getconzent_cmp_claim_option_defaults(): array {
	return array(
		'conzent_claim_state'      => '',
		'conzent_claim_token'      => '',
		'conzent_claim_attempts'   => 0,
		'conzent_claim_next'       => 0,
		'conzent_claim_domain'     => '',
		'conzent_claim_error_code' => '',
		'conzent_claim_error'      => '',
		'conzent_claim_at'         => 0,
	);
}

function getconzent_cmp_activate(): void {
	$defaults = array(
		'conzent_website_key'  => '',
		'conzent_server_url'   => '',
		'conzent_site_name'    => '',
		'conzent_site_domain'  => '',
		'conzent_site_status'  => '',
		'conzent_site_id'      => '',
		'conzent_verified'     => '',
		'conzent_error'        => '',
	);
	foreach ( $defaults + getconzent_cmp_claim_option_defaults() as $key => $value ) {
		add_option( $key, $value );
	}

	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$data = get_plugin_data( __FILE__ );
	update_option( 'conzent_db_version', $data['Version'] );

	// No key yet: ask Conzent for it. Not here and now, though: WordPress runs
	// this hook before it records the plugin as active, so a request from the
	// Conzent server arriving during it would find no responder. The first
	// request after activation (or the cron event below) does the work.
	if ( '' === (string) get_option( 'conzent_website_key', '' ) && getconzent_cmp_claim_enabled() ) {
		getconzent_cmp_claim_begin_cycle( 0 );
		getconzent_cmp_claim_schedule( time() + 5 );
	}
}

function getconzent_cmp_deactivate(): void {
	wp_clear_scheduled_hook( 'conzent_claim_attempt' );
	delete_option( 'conzent_claim_lock' );
}

/* --- Update / migration check ----------------------------------------- */

function getconzent_cmp_update_check(): void {
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$data    = get_plugin_data( __FILE__ );
	$version = $data['Version'];

	// Ensure options exist on older installs.
	if ( false === get_option( 'conzent_server_url' ) ) {
		add_option( 'conzent_server_url', '' );
	}
	if ( false === get_option( 'conzent_verified' ) ) {
		$has_key    = (bool) get_option( 'conzent_website_key' );
		$has_domain = (bool) get_option( 'conzent_site_domain' );
		add_option( 'conzent_verified', ( $has_key && $has_domain ) ? 'yes' : '' );
	}
	if ( false === get_option( 'conzent_error' ) ) {
		add_option( 'conzent_error', '' );
	}
	// An install that already holds a key was configured by hand and stays
	// that way; automatic setup never calls out for it.
	if ( false === get_option( 'conzent_claim_state' ) ) {
		add_option( 'conzent_claim_state', '' !== (string) get_option( 'conzent_website_key', '' ) ? 'manual' : '' );
	}
	foreach ( getconzent_cmp_claim_option_defaults() as $key => $value ) {
		if ( false === get_option( $key ) ) {
			add_option( $key, $value );
		}
	}
	if ( get_option( 'conzent_db_version' ) !== $version ) {
		update_option( 'conzent_db_version', $version );
	}
}

/**
 * Keep any output this plugin produced during activation instead of letting
 * WordPress fail the activation over it. Only for this plugin's own
 * activation: the hook fires for every plugin, and earlier versions consumed
 * core's output buffer on all of them.
 *
 * @param string $plugin The plugin basename WordPress just activated.
 */
function getconzent_cmp_save_activation_error( $plugin = '' ): void {
	if ( plugin_basename( __FILE__ ) !== $plugin ) {
		return;
	}
	if ( ob_get_level() > 0 ) {
		$error = ob_get_contents();
		ob_clean();
		if ( ! empty( $error ) ) {
			update_option( 'conzent_plugin_error', $error );
		}
	}

	// Under WP-CLI a blocking call is welcome: `wp plugin activate` returns
	// with the site configured, and the result is printed.
	if ( defined( 'WP_CLI' ) && WP_CLI && 'pending' === get_option( 'conzent_claim_state' ) ) {
		$result = getconzent_cmp_claim_run( true );
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::log( 'Conzent: ' . $result['message'] );
		}
	}
}

/* --- Helper: WP Consent API / Google Site Kit detection --------------- */

function getconzent_cmp_is_wp_consent_api(): bool {
	return class_exists( 'WP_CONSENT_API' );
}

function getconzent_cmp_is_google_site_kit(): bool {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( 'google-site-kit/google-site-kit.php' );
}

/* --- Frontend assets -------------------------------------------------- */

function getconzent_cmp_enqueue_frontend(): void {
	// Same rule as the loader tag: the public site, never an editor.
	if ( ! getconzent_cmp_is_public_request() ) {
		return;
	}
	wp_enqueue_style(
		'getconzent-cmp-banner-css',
		GETCONZENT_CMP_PLUGIN_URL . 'assets/css/conzent-banner.css',
		array(),
		GETCONZENT_CMP_PLUGIN_VERSION,
		'screen'
	);
	wp_enqueue_script(
		'getconzent-cmp-banner',
		GETCONZENT_CMP_PLUGIN_URL . 'assets/js/conzent-banner.js',
		array(),
		GETCONZENT_CMP_PLUGIN_VERSION,
		true
	);

	if ( getconzent_cmp_is_wp_consent_api() ) {
		wp_add_inline_script( 'getconzent-cmp-banner', 'const _gcWca = true;', 'before' );
		if ( getconzent_cmp_is_google_site_kit() ) {
			wp_add_inline_script( 'getconzent-cmp-banner', 'const _gcGsk = true;', 'before' );
		}
	}
}

/**
 * Print the consent loader at the very top of <head>.
 *
 * consent.js issues the Google Consent Mode `consent default` command itself, and
 * because the tag is parser-blocking that command runs before the browser reaches
 * any script below it. The same default is printed inline right before the tag,
 * for the page view where consent.js cannot be fetched: Google's tags would then
 * start with no consent state at all. See includes/consent-default.php.
 *
 * A site that renamed its GTM dataLayer (GTM's &l=) names it with a filter, which
 * sets both the inline default and the loader's data-dl:
 *
 *     add_filter( 'getconzent_cmp_data_layer', function () { return 'myLayer'; } );
 *
 * This is deliberately NOT enqueued, because position in <head> still decides
 * whether the defaults count. Google discards a `consent default` that arrives
 * after a Google tag (gtag.js or GTM) has initialised, and the tag then behaves
 * as if consent had been granted. The enqueue system offers no ordering guarantee
 * relative to tags printed by other plugins or the theme, so the loader is
 * printed inline from wp_head at priority 0 instead.
 *
 * The loader is deliberately not async either: it carries the IAB TCF stub, and
 * ad tags that probe for `__tcfapi` before it exists do not retry -- they drop
 * straight to non-personalised ads. See docs/embed-snippet.md in the Conzent
 * repository for the canonical snippet.
 *
 * Printed for visitors only. The tag holds scripts until the visitor has
 * chosen, and a page builder is a bundle of scripts that edits on the front
 * end, where is_admin() is false: see includes/request-guard.php.
 */
function getconzent_cmp_print_loader(): void {
	if ( ! getconzent_cmp_is_public_request() ) {
		return;
	}
	if ( 'yes' !== get_option( 'conzent_verified' ) ) {
		return;
	}
	$key = get_option( 'conzent_website_key' );
	if ( empty( $key ) ) {
		return;
	}

	$src        = getconzent_cmp_get_server_url() . '/c/consent.js';
	$data_layer = getconzent_cmp_clean_data_layer( apply_filters( 'getconzent_cmp_data_layer', 'dataLayer' ) );

	// WordPress's own printer, so a Content-Security-Policy plugin can add its
	// nonce through the wp_inline_script_attributes filter. The attributes are
	// the loader's, below: an optimizer must not delay this one either.
	wp_print_inline_script_tag(
		getconzent_cmp_consent_default_js( $data_layer ),
		array(
			'data-no-optimize' => '1',
			'data-no-defer'    => '1',
			'data-cfasync'     => 'false',
			'nowprocket'       => true,
		)
	);

	// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- must print inline at a guaranteed position; see docblock.
	// The extra attributes ask the common page optimizers to leave this tag
	// alone: LiteSpeed Cache reads data-no-optimize (no minify/combine) and
	// data-no-defer (no defer/delay), WP Rocket reads nowprocket, Cloudflare
	// Rocket Loader reads data-cfasync="false". A loader that is delayed until
	// the first interaction, deferred, or merged into a combined file sets the
	// consent defaults after the very tags it exists to gate, and Tag Assistant
	// reports "A tag read consent state before a default was set".
	// data-plugin names this plugin build, so Compliance → Diagnostics in the
	// Conzent app can tell whether the site runs the current release.
	$dl_attr = 'dataLayer' === $data_layer ? '' : ' data-dl="' . esc_attr( $data_layer ) . '"';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dl_attr is escaped on the line above.
	echo '<script src="' . esc_url( $src ) . '" data-key="' . esc_attr( $key ) . '"' . $dl_attr . ' data-plugin="wordpress/' . esc_attr( GETCONZENT_CMP_PLUGIN_VERSION ) . '" data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket></script>' . "\n";
	// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
}

function getconzent_cmp_enqueue_admin(): void {
	wp_enqueue_style(
		'getconzent-cmp-admin-css',
		GETCONZENT_CMP_PLUGIN_URL . 'assets/css/conzent-banner-admin.css',
		array(),
		GETCONZENT_CMP_PLUGIN_VERSION,
		'screen'
	);
}

/* --- Shortcodes ------------------------------------------------------- */

function getconzent_cmp_register_shortcodes(): void {
	add_shortcode( 'CONZENT_CONSENT_ID', 'getconzent_cmp_render_consent_id' );
	add_shortcode( 'conzent_consent_id', 'getconzent_cmp_render_consent_id' );
}

function getconzent_cmp_render_consent_id( $atts = array() ): string {
	return '<div class="gc-tracking-box"><div class="tracking-inner">'
		. '<div class="gc-label">' . esc_html__( 'Conzent Consent ID', 'getconzent-cmp-cookie-banner-consent-management' ) . '</div>'
		. '<div class="gc-val"><span id="conzentId"></span></div>'
		. '</div></div>';
}

/* --- Automatic setup: state --------------------------------------------- */

/**
 * Automatic setup is on unless wp-config.php defines CONZENT_AUTO_SETUP as false.
 */
function getconzent_cmp_claim_enabled(): bool {
	return ! ( defined( 'CONZENT_AUTO_SETUP' ) && false === CONZENT_AUTO_SETUP );
}

/**
 * The host visitors see, lowercase, without a port. home_url() rather than
 * site_url(): the latter is where WordPress lives, the former is the address
 * the banner runs on and the Conzent site record is keyed on.
 */
function getconzent_cmp_claim_domain(): string {
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	return is_string( $host ) ? strtolower( $host ) : '';
}

function getconzent_cmp_claim_challenge_url(): string {
	return add_query_arg( 'conzent_claim', '1', home_url( '/' ) );
}

function getconzent_cmp_claim_new_token(): string {
	return bin2hex( random_bytes( 32 ) );
}

function getconzent_cmp_claim_schedule( int $when ): void {
	wp_clear_scheduled_hook( 'conzent_claim_attempt' );
	wp_schedule_single_event( max( $when, time() ), 'conzent_claim_attempt' );
}

/**
 * Start a fresh claim cycle: new token, attempt counter at zero, first attempt
 * after $delay seconds.
 */
function getconzent_cmp_claim_begin_cycle( int $delay ): void {
	$next = time() + max( 0, $delay );
	update_option( 'conzent_claim_state', 'pending' );
	update_option( 'conzent_claim_token', getconzent_cmp_claim_new_token() );
	update_option( 'conzent_claim_attempts', 0 );
	update_option( 'conzent_claim_next', $next );
	update_option( 'conzent_claim_error_code', '' );
	update_option( 'conzent_claim_error', '' );
	getconzent_cmp_claim_schedule( $next );
}

/**
 * A key entered or cleared by hand ends automatic setup for this site.
 */
function getconzent_cmp_claim_set_manual(): void {
	update_option( 'conzent_claim_state', 'manual' );
	update_option( 'conzent_claim_token', '' );
	update_option( 'conzent_claim_attempts', 0 );
	update_option( 'conzent_claim_next', 0 );
	update_option( 'conzent_claim_error_code', '' );
	update_option( 'conzent_claim_error', '' );
	wp_clear_scheduled_hook( 'conzent_claim_attempt' );
}

function getconzent_cmp_claim_clean( string $text ): string {
	$text = sanitize_text_field( $text );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
}

/**
 * One attempt at a time. An option rather than a transient because add_option
 * is atomic on the options table (the pattern core's own upgrader uses) and a
 * transient without an object cache is an option anyway.
 */
function getconzent_cmp_claim_lock(): bool {
	if ( add_option( 'conzent_claim_lock', (string) time(), '', 'no' ) ) {
		return true;
	}
	$held = (int) get_option( 'conzent_claim_lock', 0 );
	if ( $held > 0 && time() - $held > 90 ) {
		delete_option( 'conzent_claim_lock' );
		return (bool) add_option( 'conzent_claim_lock', (string) time(), '', 'no' );
	}
	return false;
}

function getconzent_cmp_claim_unlock(): void {
	delete_option( 'conzent_claim_lock' );
}

/**
 * Cadence between attempts while the site has no key: every 5 minutes for the
 * first hour, every 30 minutes for the rest of the first day, then hourly for
 * as long as it takes, with up to ten percent of jitter so many sites on one
 * host do not fire together. Nothing ever gives up: create the site in
 * Conzent, or un-suspend it, and the next attempt picks it up. A Retry-After
 * from the server wins.
 */
function getconzent_cmp_claim_delay( int $attempts, int $retry_after = 0 ): int {
	if ( $retry_after > 0 ) {
		return min( max( $retry_after, 60 ), 86400 );
	}
	if ( $attempts <= 12 ) {
		$base = 300;
	} elseif ( $attempts <= 58 ) {
		$base = 1800;
	} else {
		$base = 3600;
	}
	$jitter = (int) round( $base * wp_rand( -10, 10 ) / 100 );
	return max( 60, $base + $jitter );
}

/**
 * Codes that wait for a person: something to do in the Conzent account, or a
 * configuration to fix. Everything else is transient and simply tried again.
 */
function getconzent_cmp_claim_needs_human( string $code ): bool {
	return in_array( $code, array( 'no_site', 'suspended', 'ambiguous', 'invalid_request', 'blocked', 'unsupported', 'redirect', 'unexpected' ), true );
}

/* --- Automatic setup: responder, bootstrap, runner ----------------------- */

/**
 * While a claim is pending the site answers `?conzent_claim=1` with the
 * pending token as plain text, so the Conzent server can confirm that the
 * plugin runs on this domain. Nothing from the request is read or used; the
 * token is random, published only while pending, and unlocks nothing but a
 * website key that is printed in this site's own page source once set.
 */
function getconzent_cmp_claim_responder(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only endpoint by design; the value is never used.
	if ( ! isset( $_GET['conzent_claim'] ) || is_admin() || wp_doing_cron() || wp_doing_ajax() ) {
		return;
	}
	if ( 'pending' !== get_option( 'conzent_claim_state' ) ) {
		return;
	}
	$token = (string) get_option( 'conzent_claim_token', '' );
	if ( ! preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Conzent-Claim: ' . $token );
	echo $token; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated hexadecimal string.
	exit;
}

/**
 * An empty key always means automatic setup: start a claim for any blog that
 * has no key and no claim pending (network activation only runs the
 * activation hook on the main site; an older install may never have had a
 * key), and make sure a due attempt has a cron event to run in.
 */
function getconzent_cmp_claim_bootstrap(): void {
	if ( wp_doing_cron() || wp_doing_ajax() ) {
		return;
	}
	$state = (string) get_option( 'conzent_claim_state', '' );
	if ( 'pending' !== $state ) {
		if ( '' === (string) get_option( 'conzent_website_key', '' ) && getconzent_cmp_claim_enabled() ) {
			// A network of hundreds of blogs spreads its claims over ten minutes.
			getconzent_cmp_claim_begin_cycle( is_multisite() ? wp_rand( 0, 600 ) : 0 );
		}
		return;
	}
	if ( time() >= (int) get_option( 'conzent_claim_next', 0 ) && ! wp_next_scheduled( 'conzent_claim_attempt' ) ) {
		wp_schedule_single_event( time(), 'conzent_claim_attempt' );
	}
}

/**
 * For hosts where cron does not fire: an administrator visiting the settings
 * page, or any admin page once the attempt is ten minutes overdue, runs it
 * inline. At most one wait per backoff step, only ever for an administrator.
 */
function getconzent_cmp_claim_admin_watchdog(): void {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( 'pending' !== get_option( 'conzent_claim_state' ) ) {
		return;
	}
	$next = (int) get_option( 'conzent_claim_next', 0 );
	if ( time() < $next ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which admin page is open, nothing is written from it.
	$on_settings = isset( $_GET['page'] ) && 'gc_banner_setting' === sanitize_key( wp_unslash( $_GET['page'] ) );
	if ( $on_settings || time() - $next > 600 ) {
		getconzent_cmp_claim_run();
	}
}

function getconzent_cmp_claim_cron(): void {
	getconzent_cmp_claim_run();
}

/**
 * One attempt. Returns outcome (`success`, `retry`, `waiting`, `busy`, `noop`),
 * the error code and a human message.
 *
 * @param bool $force Run now even if not pending or not due (Retry, WP-CLI).
 */
function getconzent_cmp_claim_run( bool $force = false ): array {
	$state = (string) get_option( 'conzent_claim_state', '' );
	if ( 'pending' !== $state && ! $force ) {
		return array( 'outcome' => 'noop', 'code' => '', 'message' => __( 'Automatic setup is not pending.', 'getconzent-cmp-cookie-banner-consent-management' ) );
	}
	if ( ! $force && time() < (int) get_option( 'conzent_claim_next', 0 ) ) {
		return array( 'outcome' => 'noop', 'code' => '', 'message' => __( 'The next attempt is not due yet.', 'getconzent-cmp-cookie-banner-consent-management' ) );
	}
	if ( ! getconzent_cmp_claim_lock() ) {
		return array( 'outcome' => 'busy', 'code' => 'busy', 'message' => __( 'Another attempt is running.', 'getconzent-cmp-cookie-banner-consent-management' ) );
	}

	try {
		if ( 'pending' !== $state ) {
			getconzent_cmp_claim_begin_cycle( 0 );
		}
		$token = (string) get_option( 'conzent_claim_token', '' );
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			$token = getconzent_cmp_claim_new_token();
			update_option( 'conzent_claim_token', $token );
		}

		$domain = getconzent_cmp_claim_domain();
		update_option( 'conzent_claim_domain', $domain );

		if ( '' === $domain ) {
			$result = array(
				'outcome' => 'waiting',
				'code'    => 'invalid_request',
				'message' => __( 'This site has no public hostname to claim. Enter the website key by hand.', 'getconzent-cmp-cookie-banner-consent-management' ),
			);
		} else {
			$response = wp_remote_post(
				getconzent_cmp_get_api_url() . '/plugin/claim',
				array(
					'timeout'     => 20,
					'redirection' => 0,
					'headers'     => array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
					),
					'user-agent'  => 'ConzentWP/' . GETCONZENT_CMP_PLUGIN_VERSION . ' (' . $domain . ')',
					'body'        => wp_json_encode(
						array(
							'domain'         => $domain,
							'challenge_url'  => getconzent_cmp_claim_challenge_url(),
							'token'          => $token,
							'plugin'         => 'wordpress',
							'plugin_version' => GETCONZENT_CMP_PLUGIN_VERSION,
						)
					),
				)
			);
			$result   = getconzent_cmp_claim_classify( $response );
		}

		return getconzent_cmp_claim_apply( $result );
	} finally {
		getconzent_cmp_claim_unlock();
	}
}

/**
 * Turn the server's answer into success, retry or stop.
 *
 * @param array|WP_Error $response The wp_remote_post() result.
 */
function getconzent_cmp_claim_classify( $response ): array {
	$server = getconzent_cmp_get_server_url();

	if ( is_wp_error( $response ) ) {
		if ( 'http_request_not_executed' === $response->get_error_code() ) {
			$host = (string) wp_parse_url( $server, PHP_URL_HOST );
			return array(
				'outcome' => 'waiting',
				'code'    => 'blocked',
				/* translators: %s: the Conzent server hostname */
				'message' => sprintf( __( 'Outbound HTTP is blocked on this site (WP_HTTP_BLOCK_EXTERNAL). Add %s to WP_ACCESSIBLE_HOSTS or enter the website key by hand.', 'getconzent-cmp-cookie-banner-consent-management' ), $host ),
			);
		}
		return array(
			'outcome' => 'retry',
			'code'    => 'network',
			/* translators: 1: the Conzent server URL, 2: the error text */
			'message' => sprintf( __( 'Automatic setup could not reach %1$s: %2$s', 'getconzent-cmp-cookie-banner-consent-management' ), $server, $response->get_error_message() ),
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = (string) wp_remote_retrieve_body( $response );
	$data   = json_decode( $body, true );

	if ( $status >= 300 && $status < 400 ) {
		$location = (string) wp_remote_retrieve_header( $response, 'location' );
		return array(
			'outcome' => 'waiting',
			'code'    => 'redirect',
			/* translators: %s: the address the server redirects to */
			'message' => sprintf( __( 'The Server URL redirects to %s. Set the Server URL to that address.', 'getconzent-cmp-cookie-banner-consent-management' ), $location ),
		);
	}

	if ( ! is_array( $data ) ) {
		if ( 404 === $status ) {
			return array(
				'outcome' => 'waiting',
				'code'    => 'unsupported',
				/* translators: %s: the Conzent server URL */
				'message' => sprintf( __( 'The Conzent server at %s does not support automatic setup. Enter the website key by hand.', 'getconzent-cmp-cookie-banner-consent-management' ), $server ),
			);
		}
		if ( $status >= 500 ) {
			return array(
				'outcome' => 'retry',
				'code'    => 'server_error',
				/* translators: %d: the HTTP status */
				'message' => sprintf( __( 'The Conzent server answered HTTP %d.', 'getconzent-cmp-cookie-banner-consent-management' ), $status ),
			);
		}
		return array(
			'outcome' => 'waiting',
			'code'    => 'unexpected',
			/* translators: %d: the HTTP status */
			'message' => sprintf( __( 'The Conzent server answered HTTP %d with an unexpected body.', 'getconzent-cmp-cookie-banner-consent-management' ), $status ),
		);
	}

	if ( ! empty( $data['success'] ) && ! empty( $data['data']['website_key'] ) && is_array( $data['data'] ) ) {
		return array(
			'outcome' => 'success',
			'code'    => 'claimed',
			'message' => '',
			'site'    => $data['data'],
		);
	}

	$error   = isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
	$code    = isset( $error['code'] ) ? (string) $error['code'] : '';
	$message = isset( $error['message'] ) ? (string) $error['message'] : sprintf( 'HTTP %d', $status );
	if ( ! empty( $error['reason'] ) ) {
		$message .= ' (' . (string) $error['reason'] . ')';
	}

	switch ( $code ) {
		case 'invalid_request':
		case 'no_site':
		case 'ambiguous':
		case 'suspended':
			return array( 'outcome' => 'waiting', 'code' => $code, 'message' => $message );

		case 'challenge_unreachable':
		case 'challenge_mismatch':
			return array( 'outcome' => 'retry', 'code' => $code, 'message' => $message );

		case 'rate_limited':
			$retry_after = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			if ( $retry_after <= 0 && isset( $error['retry_after'] ) ) {
				$retry_after = (int) $error['retry_after'];
			}
			return array( 'outcome' => 'retry', 'code' => $code, 'message' => $message, 'retry_after' => $retry_after );
	}

	if ( $status >= 500 ) {
		return array( 'outcome' => 'retry', 'code' => 'server_error', 'message' => $message );
	}
	return array( 'outcome' => 'waiting', 'code' => '' === $code ? 'unexpected' : $code, 'message' => $message );
}

/**
 * Record an attempt's result and move the state machine.
 */
function getconzent_cmp_claim_apply( array $result ): array {
	$message = getconzent_cmp_claim_clean( (string) ( $result['message'] ?? '' ) );

	if ( 'success' === $result['outcome'] ) {
		$site = $result['site'];
		update_option( 'conzent_website_key', sanitize_text_field( (string) $site['website_key'] ) );
		update_option( 'conzent_site_name', sanitize_text_field( (string) ( $site['site_name'] ?? '' ) ) );
		update_option( 'conzent_site_domain', sanitize_text_field( (string) ( $site['domain'] ?? '' ) ) );
		update_option( 'conzent_site_status', sanitize_text_field( (string) ( $site['status'] ?? '' ) ) );
		update_option( 'conzent_site_id', sanitize_text_field( (string) ( $site['site_id'] ?? '' ) ) );
		update_option( 'conzent_verified', 'yes' );
		update_option( 'conzent_error', '' );
		update_option( 'conzent_claim_state', 'claimed' );
		update_option( 'conzent_claim_at', time() );
		update_option( 'conzent_claim_token', '' );
		update_option( 'conzent_claim_attempts', 0 );
		update_option( 'conzent_claim_next', 0 );
		update_option( 'conzent_claim_error_code', '' );
		update_option( 'conzent_claim_error', '' );
		wp_clear_scheduled_hook( 'conzent_claim_attempt' );

		return array(
			'outcome' => 'success',
			'code'    => 'claimed',
			/* translators: %s: the site's domain */
			'message' => sprintf( __( 'Configured automatically for %s.', 'getconzent-cmp-cookie-banner-consent-management' ), get_option( 'conzent_claim_domain', '' ) ),
		);
	}

	// Anything but success is tried again, on the slow cadence, for as long
	// as the site has no key. Whether it waits for a person or for the network
	// only changes what the notice says.
	$code     = sanitize_key( (string) ( $result['code'] ?? 'unexpected' ) );
	$attempts = (int) get_option( 'conzent_claim_attempts', 0 ) + 1;
	$next     = time() + getconzent_cmp_claim_delay( $attempts, (int) ( $result['retry_after'] ?? 0 ) );
	update_option( 'conzent_claim_state', 'pending' );
	update_option( 'conzent_claim_error_code', $code );
	update_option( 'conzent_claim_error', $message );
	update_option( 'conzent_claim_attempts', $attempts );
	update_option( 'conzent_claim_next', $next );
	getconzent_cmp_claim_schedule( $next );

	return array(
		'outcome' => getconzent_cmp_claim_needs_human( $code ) ? 'waiting' : 'retry',
		'code'    => $code,
		'message' => $message,
	);
}

/* --- Automatic setup: admin ------------------------------------------- */

function getconzent_cmp_claim_notice_tuple(): string {
	return get_option( 'conzent_claim_state', '' ) . '|' . get_option( 'conzent_claim_error_code', '' ) . '|' . get_option( 'conzent_claim_token', '' );
}

function getconzent_cmp_claim_retry_action(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'getconzent-cmp-cookie-banner-consent-management' ), 403 );
	}
	check_admin_referer( 'conzent_claim_retry' );
	getconzent_cmp_claim_begin_cycle( 0 );
	getconzent_cmp_claim_run( true );
	wp_safe_redirect( admin_url( 'admin.php?page=gc_banner_setting' ) );
	exit;
}

function getconzent_cmp_claim_dismiss_action(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'getconzent-cmp-cookie-banner-consent-management' ), 403 );
	}
	check_admin_referer( 'conzent_claim_dismiss' );
	update_user_meta( get_current_user_id(), 'conzent_claim_dismissed', getconzent_cmp_claim_notice_tuple() );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}

/**
 * The Retry button: its own form, because the settings page already wraps its
 * fields in one and forms do not nest.
 */
function getconzent_cmp_claim_retry_button( string $label ): string {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:6px;">'
		. wp_nonce_field( 'conzent_claim_retry', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="conzent_claim_retry" />'
		. '<button type="submit" class="button button-primary">' . esc_html( $label ) . '</button>'
		. '</form>';
}

function getconzent_cmp_claim_admin_notice(): void {
	if ( ! current_user_can( 'manage_options' ) || is_network_admin() ) {
		return;
	}
	$state    = (string) get_option( 'conzent_claim_state', '' );
	$attempts = (int) get_option( 'conzent_claim_attempts', 0 );
	if ( 'pending' !== $state || $attempts < 1 ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'conzent_claim_dismissed', true ) === getconzent_cmp_claim_notice_tuple() ) {
		return;
	}

	$domain  = (string) get_option( 'conzent_claim_domain', '' );
	$domain  = '' !== $domain ? $domain : getconzent_cmp_claim_domain();
	$message = (string) get_option( 'conzent_claim_error', '' );
	$code    = (string) get_option( 'conzent_claim_error_code', '' );
	$next    = (int) get_option( 'conzent_claim_next', 0 );
	$in      = human_time_diff( time(), max( time() + 60, $next ) );

	if ( getconzent_cmp_claim_needs_human( $code ) ) {
		$class = 'notice-warning';
		/* translators: 1: the site's domain, 2: a human time difference */
		$lead = sprintf( __( 'Conzent automatic setup for %1$s is waiting for you. The plugin checks again in %2$s and keeps checking until the site is set up.', 'getconzent-cmp-cookie-banner-consent-management' ), $domain, $in );
	} else {
		$class = 'notice-info';
		/* translators: 1: the site's domain, 2: a human time difference */
		$lead = sprintf( __( 'Conzent automatic setup for %1$s is still trying. Next attempt in %2$s.', 'getconzent-cmp-cookie-banner-consent-management' ), $domain, $in );
	}

	echo '<div class="notice ' . esc_attr( $class ) . '"><p><strong>' . esc_html( $lead ) . '</strong>';
	if ( '' !== $message ) {
		echo ' ' . esc_html( $message );
	}
	echo '</p><p>';
	echo getconzent_cmp_claim_retry_button( __( 'Retry now', 'getconzent-cmp-cookie-banner-consent-management' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	if ( in_array( $code, array( 'no_site', 'suspended', 'ambiguous' ), true ) ) {
		echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( getconzent_cmp_get_server_url() . '/sites' ) . '" style="margin-right:6px;">' . esc_html__( 'Open Conzent', 'getconzent-cmp-cookie-banner-consent-management' ) . '</a>';
	}
	echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=gc_banner_setting' ) ) . '" style="margin-right:6px;">' . esc_html__( 'Settings', 'getconzent-cmp-cookie-banner-consent-management' ) . '</a>';
	echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=conzent_claim_dismiss' ), 'conzent_claim_dismiss' ) ) . '">' . esc_html__( 'Dismiss', 'getconzent-cmp-cookie-banner-consent-management' ) . '</a>';
	echo '</p></div>';
}

/**
 * One line describing the setup state, for the overview and settings pages.
 */
function getconzent_cmp_claim_status_text(): string {
	$state = (string) get_option( 'conzent_claim_state', '' );
	$key   = (string) get_option( 'conzent_website_key', '' );
	switch ( $state ) {
		case 'claimed':
			/* translators: 1: the site's domain, 2: a date */
			return sprintf( __( 'Configured automatically for %1$s on %2$s.', 'getconzent-cmp-cookie-banner-consent-management' ), get_option( 'conzent_site_domain', '' ) ? get_option( 'conzent_site_domain', '' ) : get_option( 'conzent_claim_domain', '' ), date_i18n( get_option( 'date_format' ), (int) get_option( 'conzent_claim_at', 0 ) ) );
		case 'pending':
			$next     = (int) get_option( 'conzent_claim_next', 0 );
			$attempts = (int) get_option( 'conzent_claim_attempts', 0 );
			$in       = human_time_diff( time(), max( time() + 60, $next ) );
			if ( $attempts < 1 ) {
				/* translators: %s: a human time difference */
				return sprintf( __( 'Automatic setup runs in %s.', 'getconzent-cmp-cookie-banner-consent-management' ), $in );
			}
			/* translators: 1: the last message from the server, 2: a human time difference */
			return sprintf( __( '%1$s The plugin checks again in %2$s and keeps checking until the site is set up.', 'getconzent-cmp-cookie-banner-consent-management' ), (string) get_option( 'conzent_claim_error', '' ), $in );
		case 'manual':
			return '' !== $key
				? __( 'Configured manually.', 'getconzent-cmp-cookie-banner-consent-management' )
				: __( 'No website key yet.', 'getconzent-cmp-cookie-banner-consent-management' );
	}
	return getconzent_cmp_claim_enabled()
		? __( 'Automatic setup has not run yet.', 'getconzent-cmp-cookie-banner-consent-management' )
		: __( 'Automatic setup is switched off in wp-config.php.', 'getconzent-cmp-cookie-banner-consent-management' );
}

/* --- Admin pages ------------------------------------------------------ */

function getconzent_cmp_register_admin_menu(): void {
	add_menu_page(
		__( 'GetConzent CMP', 'getconzent-cmp-cookie-banner-consent-management' ),
		__( 'GetConzent CMP', 'getconzent-cmp-cookie-banner-consent-management' ),
		'manage_options',
		'getconzent',
		'getconzent_cmp_render_overview_page',
		'data:image/svg+xml;base64,PHN2ZyB2ZXJzaW9uPSIxLjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyIKIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iMCAwIDExNTUuMDAwMDAwIDEzMTEuMDAwMDAwIgogcHJlc2VydmVBc3BlY3RSYXRpbz0ieE1pZFlNaWQgbWVldCI+Cgo8ZyB0cmFuc2Zvcm09InRyYW5zbGF0ZSgwLjAwMDAwMCwxMzExLjAwMDAwMCkgc2NhbGUoMC4xMDAwMDAsLTAuMTAwMDAwKSIKZmlsbD0iY3VycmVudENvbG9yIiBzdHJva2U9Im5vbmUiPgo8cGF0aCBkPSJNNTY0NSAxMzA4OSBjLTE2IC01IC00NiAtMTQgLTY1IC0yMCAtMzAgLTkgLTE0NCAtNjMgLTM2NCAtMTcwIC0zMgotMTYgLTY1IC0yOSAtNzIgLTI5IC04IDAgLTE0IC00IC0xNCAtMTAgMCAtNSAtNyAtMTAgLTE1IC0xMCAtOCAwIC0zMCAtOSAtNTAKLTIwIC0yMCAtMTEgLTQyIC0yMCAtNTAgLTIwIC04IDAgLTE1IC0zIC0xNSAtOCAwIC00IC0xNSAtMTMgLTMyIC0yMCAtMTggLTgKLTYwIC0yNyAtOTIgLTQzIC0zMiAtMTYgLTY1IC0yOSAtNzIgLTI5IC04IDAgLTE0IC00IC0xNCAtMTAgMCAtNSAtNiAtMTAgLTE0Ci0xMCAtNyAwIC00OSAtMTggLTkyIC0zOSAtNzQgLTM2IC0xMjggLTYxIC0yMTQgLTk4IC0xOSAtOCAtNTUgLTI0IC04MCAtMzUKLTI1IC0xMSAtNTQgLTI0IC02NSAtMjggLTI0IC05IC0xMTMgLTQ4IC0xMzcgLTYxIC0xMCAtNSAtMjUgLTkgLTMzIC05IC04IDAKLTE1IC00IC0xNSAtMTAgMCAtNSAtMTEgLTEwIC0yNSAtMTAgLTE0IDAgLTI1IC00IC0yNSAtMTAgMCAtNSAtMTEgLTEwIC0yNQotMTAgLTE0IDAgLTI1IC00IC0yNSAtMTAgMCAtNSAtOSAtMTAgLTE5IC0xMCAtMTEgMCAtMjMgLTQgLTI2IC0xMCAtMyAtNSAtMTcKLTEwIC0zMSAtMTAgLTEzIDAgLTI0IC00IC0yNCAtMTAgMCAtNSAtNyAtMTAgLTE1IC0xMCAtOCAwIC0yMyAtNCAtMzMgLTkgLTQwCi0yMSAtMTEzIC01MSAtMTI1IC01MSAtNyAwIC0xNyAtNCAtMjMgLTggLTUgLTUgLTM4IC0xOSAtNzQgLTMxIC03MSAtMjQgLTc3Ci0yNyAtMTYyIC02NSAtMzEgLTE0IC02NCAtMjYgLTcyIC0yNiAtOCAwIC0xNyAtNCAtMjAgLTggLTMgLTQgLTI4IC0xNCAtNTYKLTIyIC0yOCAtOCAtNTMgLTE4IC01NiAtMjIgLTMgLTQgLTE2IC04IC0zMCAtOCAtMTMgMCAtMjQgLTQgLTI0IC0xMCAwIC01Ci0xMSAtMTAgLTI0IC0xMCAtMTQgMCAtMjggLTQgLTMxIC0xMCAtMyAtNSAtMTcgLTEwIC0zMCAtMTAgLTEzIDAgLTI3IC00IC0zMAotMTAgLTMgLTUgLTE3IC0xMCAtMzAgLTEwIC0xMyAwIC0yNyAtNCAtMzAgLTEwIC0zIC01IC0xNyAtMTAgLTMxIC0xMCAtMTMgMAotMjQgLTQgLTI0IC0xMCAwIC01IC0xMyAtMTAgLTI5IC0xMCAtMTcgMCAtMzMgLTQgLTM2IC0xMCAtMyAtNSAtMTcgLTEwIC0zMAotMTAgLTEzIDAgLTI3IC00IC0zMCAtMTAgLTMgLTUgLTE3IC0xMCAtMzAgLTEwIC0xMyAwIC0yNyAtNCAtMzAgLTEwIC0zIC01Ci0xNyAtMTAgLTMwIC0xMCAtMTMgMCAtMjcgLTQgLTMwIC0xMCAtMyAtNSAtMTcgLTEwIC0zMCAtMTAgLTEzIDAgLTI3IC00IC0zMAotMTAgLTMgLTUgLTE5IC0xMCAtMzUgLTEwIC0xNiAwIC0zMiAtNCAtMzUgLTEwIC0zIC01IC0xOSAtMTAgLTM2IC0xMCAtMTYgMAotMjkgLTQgLTI5IC0xMCAwIC01IC0xMSAtMTAgLTI1IC0xMCAtMTQgMCAtMzMgLTQgLTQzIC05IC0xOSAtMTEgLTE0MSAtNTEKLTIxMiAtNzEgLTI1IC03IC01NSAtMTYgLTY4IC0yMSAtMTMgLTUgLTM0IC05IC00NyAtOSAtMTMgMCAtMjcgLTQgLTMwIC0xMAotMyAtNSAtMTkgLTEwIC0zNSAtMTAgLTE2IDAgLTMyIC00IC0zNSAtMTAgLTMgLTUgLTIxIC0xMCAtNDAgLTEwIC0xOSAwIC0zNwotNCAtNDAgLTEwIC0zIC01IC0xOSAtMTAgLTM1IC0xMCAtMTYgMCAtMzIgLTQgLTM1IC0xMCAtMyAtNSAtMjEgLTEwIC00MCAtMTAKLTE5IDAgLTM3IC00IC00MCAtMTAgLTMgLTUgLTIxIC0xMCAtNDAgLTEwIC0xOSAwIC0zNyAtNCAtNDAgLTEwIC0zIC01IC0yMQotMTAgLTQwIC0xMCAtMTkgMCAtMzcgLTQgLTQwIC0xMCAtMyAtNSAtMjEgLTEwIC00MCAtMTAgLTE5IDAgLTM3IC00IC00MCAtMTAKLTMgLTUgLTIxIC0xMCAtNDAgLTEwIC0xOSAwIC0zNyAtNCAtNDAgLTEwIC0zIC01IC0yMSAtMTAgLTQwIC0xMCAtMTkgMCAtMzcKLTQgLTQwIC0xMCAtMyAtNSAtMjQgLTEwIC00NSAtMTAgLTIxIDAgLTQyIC00IC00NSAtMTAgLTMgLTUgLTI0IC0xMCAtNDUgLTEwCi0yMSAwIC00MiAtNCAtNDUgLTEwIC0zIC01IC0yMSAtMTAgLTQwIC0xMCAtMTkgMCAtMzcgLTQgLTQwIC0xMCAtMyAtNSAtMjYKLTEwIC01MSAtMTAgLTI0IDAgLTQ0IC00IC00NCAtOSAwIC01IC0xNyAtMTEgLTM3IC0xNCAtNDAgLTUgLTE4MiAtMzYgLTI5MwotNjMgLTU4IC0xNCAtOTkgLTIyIC0yODAgLTUyIC0yNSAtNSAtNTUgLTE0IC02NyAtMjAgLTEyIC03IC0zNyAtMTIgLTU3IC0xMgotMTkgMCAtMzggLTQgLTQxIC0xMCAtMyAtNSAtMTUgLTEwIC0yNiAtMTAgLTEwIDAgLTI3IC00IC0zNyAtOSAtOSAtNSAtMzgKLTE5IC02NCAtMzEgLTY1IC0zMSAtMTU4IC0xMjUgLTE1OCAtMTU5IDAgLTUgLTggLTE3IC0xNyAtMjcgLTE3IC0xNiAtMTggLTUzCi0yMSAtNDQ4IC00IC03NDggMTYgLTE1NTYgNTQgLTIxNzEgOSAtMTQ4IDIxIC0zMzcgMjUgLTQyMCAyNSAtNDA2IDY1IC04ODEKOTkgLTExNzAgNiAtNDkgMTMgLTEyNSAxNiAtMTY3IDMgLTQzIDEwIC03OCAxNSAtNzggNSAwIDkgLTMzIDkgLTc0IDAgLTQxIDUKLTc4IDEwIC04MSA2IC0zIDEwIC0zMyAxMCAtNjUgMCAtMzIgNSAtNjIgMTAgLTY1IDYgLTMgMTAgLTMzIDEwIC02NSAwIC0zMiA0Ci02MiAxMCAtNjUgNSAtMyAxMCAtMzAgMTAgLTYwIDAgLTMwIDUgLTU3IDEwIC02MCA2IC0zIDEwIC0yOCAxMCAtNTUgMCAtMjcgNQotNTIgMTAgLTU1IDYgLTMgMTAgLTI4IDEwIC01NSAwIC0yNyA1IC01MiAxMCAtNTUgNiAtMyAxMCAtMjYgMTAgLTUwIDAgLTI0IDUKLTQ3IDEwIC01MCA2IC0zIDEwIC0yNiAxMCAtNTEgMCAtMjQgNSAtNDQgMTAgLTQ0IDYgMCAxMCAtMjAgMTAgLTQ1IDAgLTI1IDUKLTQ1IDEwIC00NSA2IDAgMTAgLTggMTAgLTE5IDAgLTE3IDIyIC0xMDUgNzIgLTI5MSAxMSAtNDEgMjIgLTg3IDI1IC0xMDMgMwotMTUgOSAtMzAgMTQgLTMzIDUgLTMgOSAtMTQgOSAtMjQgMCAtMTAgOCAtMzMgMTcgLTUyIDMxIC02MSAzMyAtNjggMzMgLTg3IDAKLTExIDQgLTIzIDEwIC0yNiA1IC0zIDEwIC0xNyAxMCAtMzEgMCAtMTMgNSAtMjQgMTAgLTI0IDYgMCAxMCAtOSAxMCAtMTkgMAotMTEgNCAtMjMgMTAgLTI2IDUgLTMgMTAgLTE1IDEwIC0yNSAwIC0xMSA5IC0zNSAyMCAtNTUgMTEgLTIwIDIwIC00NCAyMCAtNTUKMCAtMTEgNSAtMjAgMTAgLTIwIDYgMCAxMCAtMTEgMTAgLTI1IDAgLTE0IDUgLTI1IDEwIC0yNSA2IDAgMTAgLTkgMTAgLTIwIDAKLTExIDUgLTIwIDEwIC0yMCA2IDAgMTAgLTcgMTAgLTE1IDAgLTggNCAtMjMgOSAtMzMgMzcgLTc0IDUxIC0xMDYgNTEgLTExOCAwCi04IDUgLTE0IDEwIC0xNCA2IDAgMTAgLTkgMTAgLTIwIDAgLTExIDUgLTIwIDEwIC0yMCA2IDAgMTAgLTkgMTAgLTE5IDAgLTExCjQgLTIyIDkgLTI1IDUgLTMgMzUgLTU5IDY3IC0xMjMgMzIgLTY1IDY5IC0xMzYgODQgLTE1OCAxNCAtMjIgMzcgLTYyIDUwIC05MAoxNCAtMjcgMjggLTUyIDMzIC01MyA0IC0yIDcgLTEwIDcgLTE4IDAgLTggNCAtMTQgOSAtMTQgNSAwIDExIC04IDE0IC0xNyA2Ci0xOCAzNyAtNzMgNDcgLTgzIDMgLTMgMTEgLTE3IDE5IC0zMiA4IC0xNiAxOCAtMjggMjMgLTI4IDQgMCA4IC01IDggLTEwIDAKLTYgMjkgLTUzIDY1IC0xMDUgMzYgLTUxIDY1IC05NiA2NSAtMTAwIDAgLTMgMTMgLTIwIDMwIC0zOCAxNiAtMTggMzAgLTM4IDMwCi00NCAwIC03IDQgLTEzIDggLTEzIDQgMCAxNSAtMTMgMjUgLTI5IDkgLTE1IDMyIC00NiA1MiAtNjcgMTkgLTIxIDM1IC00MyAzNQotNDcgMCAtNCAxNyAtMjYgMzcgLTQ4IDIxIC0yMyA0MyAtNDkgNDggLTU4IDkgLTE3IDI3IC0zOCAxNTAgLTE4MCAxODIgLTIxMQozMDUgLTM0MiA1NzMgLTYxMiAxNjcgLTE2OCAzMTQgLTMxMiAzMjcgLTMyMCAxMyAtOCA2MSAtNTAgMTA3IC05NSA0NiAtNDQgOTIKLTg3IDEwNCAtOTUgMTEgLTggNDcgLTM3IDgwIC02NiA3NyAtNjggMTQ1IC0xMjUgMjI5IC0xOTMgMzcgLTMwIDg3IC03MSAxMTAKLTkwIDIzIC0xOSA1NiAtNDYgNzUgLTYwIDE4IC0xNCAzOCAtMzAgNDQgLTM1IDYgLTYgMjcgLTIyIDQ2IC0zNSAxOSAtMTMgMzcKLTI3IDQwIC0zMCAzIC0zIDIxIC0xNyA0MCAtMzAgMTkgLTEzIDM3IC0yNyA0MCAtMzAgNiAtNyAyMjIgLTE2NyAyNzAgLTIwMAoxOSAtMTQgNDQgLTMyIDU0IC00MiAxMSAtMTAgMjUgLTE4IDMyIC0xOCA3IDAgMTQgLTQgMTYgLTggMSAtNSAzMiAtMjggNjgKLTUyIDM2IC0yNCA2NyAtNDYgNzAgLTQ5IDMgLTMgMTcgLTEyIDMyIC0yMCAxNSAtOCAzNyAtMjIgNDcgLTMzIDExIC0xMCAyMgotMTggMjUgLTE4IDMgMCA2OCAtNDMgMTQ1IC05NSA3NyAtNTIgMTQzIC05NSAxNDYgLTk1IDMgMCAzOSAtMjMgODAgLTUwIDQxCi0yOCA3OSAtNTAgODUgLTUwIDUgMCAxMCAtNCAxMCAtMTAgMCAtNSA3IC0xMCAxNSAtMTAgOCAwIDE1IC00IDE1IC05IDAgLTUgOAotMTEgMTggLTE0IDE3IC02IDcyIC0zNyA4MiAtNDcgMyAtMyAxNCAtMTAgMjUgLTE2IDQ4IC0yNiA3MCAtMzkgNzUgLTQ0IDMgLTMKMTYgLTExIDI5IC0xOCA2MSAtMzUgOTAgLTUxIDEzOSAtODEgMjkgLTE3IDU1IC0zMSA1OCAtMzEgMyAwIDIwIC0xMSAzOCAtMjUKMTggLTE0IDM4IC0yNSA0NCAtMjUgNiAwIDEyIC0zIDE0IC04IDMgLTcgMTk0IC0xMDMgMjQ4IC0xMjQgMTQgLTYgMzMgLTE0IDQyCi0xOSAxMCAtNSAzMSAtOSA0OCAtOSAxNiAwIDMwIC00IDMwIC05IDAgLTEwIDU5IC0xOCAxOTUgLTI3IDg4IC02IDIxMCA3IDI0NwoyNyAxMCA1IDI5IDkgNDMgOSAxNCAwIDI1IDUgMjUgMTAgMCA2IDkgMTAgMjAgMTAgMTEgMCAyOCA0IDM4IDkgOSA1IDU4IDI4CjEwNyA1MiA1MCAyNCA5MiA0NyA5MyA1MSAyIDUgOCA4IDEzIDggNSAwIDM3IDE3IDcxIDM4IDM1IDIxIDcwIDQxIDc4IDQ1IDggNAozOCAyMSA2NSAzNyAyOCAxNyA1OSAzNSA3MCA0MCAxMSA2IDM2IDIwIDU2IDMzIDE5IDEyIDU3IDM1IDg1IDUyIDI3IDE2IDUxCjMyIDU0IDM1IDkgOSA2NCA0MSA4MyA0NyA5IDMgMTcgOSAxNyAxNCAwIDUgNSA5IDExIDkgNSAwIDM3IDE4IDY5IDQwIDMyIDIyCjY0IDQwIDY5IDQwIDYgMCAxMSA1IDExIDEwIDAgNiA1IDEwIDExIDEwIDYgMCA1MyAyOSAxMDUgNjUgNTIgMzYgOTggNjUgMTAzCjY1IDQgMCAxNiA5IDI2IDIwIDEwIDExIDIzIDIwIDMwIDIwIDcgMCAyMCA5IDMwIDIwIDEwIDExIDIzIDIwIDI4IDIwIDYgMCAxOQo3IDI5IDE3IDEwIDkgMjcgMjEgMzcgMjcgMjMgMTQgMjEzIDE0NiAyNjYgMTg3IDIyIDE2IDUxIDM3IDY1IDQ3IDMyIDIxIDExMAo3OSAxMzMgOTggOSA4IDIxIDE0IDI1IDE0IDQgMCAyNSAxNiA0NiAzNSAyMSAyMCA1MiA0MyA2NyA1MiAxNiAxMCAyOSAyMSAyOQoyNSAwIDQgNSA4IDExIDggNiAwIDE2IDYgMjMgMTMgNyA2IDMxIDI2IDUyIDQyIDcwIDU0IDI5OSAyMzkgMzEyIDI1MiA4IDcgMzAKMjYgNTAgNDEgMjEgMTUgNDQgMzQgNTIgNDIgOCA5IDUxIDQ3IDk1IDg1IDQ0IDM3IDEyMyAxMDcgMTc1IDE1NCAxMTYgMTA1CjY0MCA2MjYgNjQwIDYzNyAwIDQgMjggMzcgNjMgNzMgMzQgMzYgODUgOTMgMTEyIDEyNSAyOCAzMyA2NSA3NCA4MyA5MiAxNyAxOQozMiAzNyAzMiA0MSAwIDQgMTkgMjkgNDMgNTUgMjMgMjYgNjkgODEgMTAyIDEyMyAzMyA0MiA3MiA5MSA4NyAxMDggMTUgMTggMjgKMzUgMjggMzggMCAzIDggMTUgMTggMjcgNDUgNTQgNTIgNjMgNTIgNzAgMCA0IDkgMTQgMjAgMjIgMTEgOCAyMCAxOSAyMCAyNSAwCjYgMTMgMjYgMzAgNDUgMTYgMTkgMjkgNDAgMzAgNDcgMCA2IDQgMTMgOSAxNSAxMCA0IDE1MSAyMTYgMTUxIDIyNyAwIDUgNyAxNQoxNiAyMiA5IDcgMjAgMjIgMjUgMzQgMTIgMjcgNTAgODkgNTggOTUgNSA0IDQ5IDg1IDg1IDE1NyA2IDEzIDE0IDIzIDE5IDIzIDQKMCA3IDkgNyAyMCAwIDExIDUgMjAgMTAgMjAgNiAwIDEwIDkgMTAgMjAgMCAxMSA1IDIwIDEwIDIwIDYgMCAxMCA5IDEwIDIwIDAKMTEgNSAyMCAxMCAyMCA2IDAgMTAgOSAxMCAyMCAwIDExIDUgMjAgMTAgMjAgNiAwIDEwIDkgMTAgMjAgMCAxMSA1IDIwIDEwIDIwCjYgMCAxMCA2IDEwIDEyIDAgMTEgNjkgMTU5IDEzMSAyODEgMTAgMjIgMTkgNDcgMTkgNTggMCAxMCA1IDE5IDEwIDE5IDYgMCAxMAo3IDEwIDE1IDAgOCA0IDIzIDkgMzMgNSA5IDE0IDMxIDIxIDQ3IDcgMTcgMTYgMzggMjEgNDcgNSAxMCA5IDI3IDkgMzcgMCAxMQo1IDIzIDEwIDI2IDUgMyAxMCAxNyAxMCAzMSAwIDEzIDUgMjQgMTAgMjQgNiAwIDEwIDExIDEwIDI1IDAgMTQgNSAyNSAxMCAyNQo2IDAgMTAgMTMgMTAgMjkgMCAxNyA1IDMzIDEwIDM2IDYgMyAxMCAxNyAxMCAzMCAwIDEzIDUgMjcgMTAgMzAgNiAzIDEwIDE5CjEwIDM1IDAgMTYgNSAzMiAxMCAzNSA2IDMgMTAgMTcgMTAgMzAgMCAxMyA1IDI3IDEwIDMwIDYgMyAxMCAxOSAxMCAzNSAwIDE2CjQgMzEgOSAzNCA1IDMgMTEgMjAgMTQgMzggMTQgODAgMjAgMTA0IDMwIDExNiA1IDcgMTQgMzEgMTkgNTUgMjEgOTcgNzYgMzcxCjg5IDQ0MiA2IDMzIDE1IDc5IDIwIDEwMiA1IDIzIDkgNTggOSA3NyAwIDIwIDUgMzYgMTAgMzYgNiAwIDEwIDI4IDEwIDY1IDAKMzcgNCA2NSAxMCA2NSA2IDAgMTAgMjggMTAgNjUgMCAzNyA0IDY1IDEwIDY1IDYgMCAxMCAzMyAxMCA3OSAwIDQ0IDUgODMgMTAKODYgNiAzIDEwIDM5IDEwIDgwIDAgNDEgNSA3NyAxMCA4MCA2IDMgMTAgNDEgMTAgODQgMCA0MiA0IDgxIDkgODcgNSA1IDEyIDUyCjE1IDEwNCAzIDUyIDggMTM4IDExIDE5MCAzIDUyIDEwIDEwNCAxNSAxMTUgNSAxMSAxMiA2NyAxNSAxMjUgMiA1OCA5IDE2NAoyMzUgMzUgNDU4IDYwIDkzMCA4MCAxNTQ1IDE3IDQ4MiAyNSAxNzcwIDEyIDE3ODMgLTYgNiAtMTEgMTkgLTExIDI4IDAgMjkKLTQxIDkxIC05MiAxMzkgLTY1IDYyIC0xODYgMTIwIC0yNDkgMTIwIC0xMyAwIC0zMyA2IC00NCAxNCAtMTEgNyAtMzggMTYgLTYwCjE5IC03NyAxMSAtMjgxIDUyIC00OTAgOTggLTIyIDUgLTU3IDEyIC03NyAxNiAtMjEgMyAtMzggMTAgLTM4IDE0IDAgNSAtMjAgOQotNDQgOSAtMjUgMCAtNDggNSAtNTEgMTAgLTMgNiAtMjYgMTAgLTUxIDEwIC0yNCAwIC00NCA1IC00NCAxMCAwIDYgLTIwIDEwCi00NSAxMCAtMjUgMCAtNDUgNSAtNDUgMTAgMCA2IC0xOCAxMCAtMzkgMTAgLTIyIDAgLTQzIDUgLTQ2IDEwIC0zIDYgLTI0IDEwCi00NSAxMCAtMjEgMCAtNDIgNSAtNDUgMTAgLTMgNiAtMjEgMTAgLTQwIDEwIC0xOSAwIC0zNyA1IC00MCAxMCAtMyA2IC0yNCAxMAotNDYgMTAgLTIxIDAgLTM5IDUgLTM5IDEwIDAgNiAtMTUgMTAgLTM0IDEwIC0xOSAwIC0zOCA1IC00MSAxMCAtMyA2IC0yMSAxMAotNDAgMTAgLTE5IDAgLTM3IDUgLTQwIDEwIC0zIDYgLTIxIDEwIC00MCAxMCAtMTkgMCAtMzcgNSAtNDAgMTAgLTMgNiAtMjEgMTAKLTQwIDEwIC0xOSAwIC0zNyA1IC00MCAxMCAtMyA2IC0yMSAxMCAtNDAgMTAgLTE5IDAgLTM3IDUgLTQwIDEwIC0zIDYgLTE5IDEwCi0zNSAxMCAtMTYgMCAtMzIgNSAtMzUgMTAgLTMgNiAtMTkgMTAgLTM1IDEwIC0xNiAwIC0zMiA1IC0zNSAxMCAtMyA2IC0xNyAxMAotMzAgMTAgLTEzIDAgLTM0IDQgLTQ3IDkgLTEzIDUgLTQzIDE0IC02OCAyMSAtNDkgMTMgLTExNSAzNyAtMTQyIDUxIC0xMCA1Ci0yOSA5IC00MiA5IC0xNCAwIC0yOCA1IC0zMSAxMCAtMyA2IC0xOSAxMCAtMzYgMTAgLTE2IDAgLTI5IDUgLTI5IDEwIDAgNgotMTMgMTAgLTI5IDEwIC0xNyAwIC0zMyA1IC0zNiAxMCAtMyA2IC0xNyAxMCAtMzAgMTAgLTEzIDAgLTI3IDUgLTMwIDEwIC0zIDYKLTE5IDEwIC0zNSAxMCAtMTYgMCAtMzIgNSAtMzUgMTAgLTMgNiAtMTcgMTAgLTMwIDEwIC0xMyAwIC0yNyA1IC0zMCAxMCAtMyA2Ci0xNyAxMCAtMzAgMTAgLTEzIDAgLTI3IDUgLTMwIDEwIC0zIDYgLTE3IDEwIC0zMCAxMCAtMTMgMCAtMjcgNSAtMzAgMTAgLTMgNgotMTcgMTAgLTMwIDEwIC0xMyAwIC0yNyA1IC0zMCAxMCAtMyA2IC0xNyAxMCAtMzEgMTAgLTEzIDAgLTI0IDUgLTI0IDEwIDAgNgotMTEgMTAgLTI1IDEwIC0xNCAwIC0zNCA1IC00NSAxMCAtMTEgNiAtMjkgMTUgLTQwIDIwIC0xMSA2IC0yOSAxMCAtMzkgMTAKLTExIDAgLTIzIDUgLTI2IDEwIC0zIDYgLTE1IDEwIC0yNiAxMCAtMTAgMCAtMjggNSAtMzkgMTAgLTExIDYgLTI5IDE1IC00MAoyMCAtMTEgNiAtMjYgMTAgLTM0IDEwIC04IDAgLTM2IDExIC02MyAyNCAtMjYgMTQgLTY4IDMxIC05MyAzOSAtNTYgMTkgLTE3MQo2MyAtMjI3IDg4IC0yNCAxMCAtNTAgMTkgLTU4IDE5IC04IDAgLTE1IDUgLTE1IDEwIDAgNiAtMTEgMTAgLTI1IDEwIC0xNCAwCi0yNSA1IC0yNSAxMCAwIDYgLTExIDEwIC0yNSAxMCAtMTQgMCAtMjUgNSAtMjUgMTAgMCA2IC0xMSAxMCAtMjUgMTAgLTE0IDAKLTI1IDUgLTI1IDEwIDAgNiAtMTEgMTAgLTI1IDEwIC0xNCAwIC0yNSA1IC0yNSAxMCAwIDYgLTcgMTAgLTE1IDEwIC04IDAgLTIzCjQgLTMzIDkgLTkgNSAtMzAgMTQgLTQ3IDIxIC0xNiA3IC0zOCAxNiAtNDcgMjEgLTEwIDUgLTI1IDkgLTMzIDkgLTggMCAtMTUgNQotMTUgMTAgMCA2IC03IDEwIC0xNSAxMCAtOCAwIC0yMyA0IC0zMyA5IC05IDUgLTI4IDEzIC00MiAxOSAtMTQgNSAtNDcgMjAKLTc1IDMyIC0yNyAxMiAtNTkgMjYgLTcwIDMxIC0xMSA0IC02NCAyOCAtMTE4IDU0IC01NCAyNSAtMTAyIDQ1IC0xMDcgNDUgLTYKMCAtMTAgNSAtMTAgMTAgMCA2IC02IDEwIC0xNCAxMCAtOCAwIC0zMSA4IC01MyAxOSAtMTUxIDc1IC0yMTAgMTAxIC0yMjAgMTAxCi03IDAgLTEzIDUgLTEzIDEwIDAgNiAtNiAxMCAtMTQgMTAgLTEyIDAgLTc2IDMyIC0yOTEgMTQ0IC0yMiAxMiAtNTQgMzAgLTcwCjQyIC0zNyAyNSAtOTggNTQgLTE0NSA2NyAtNDcgMTQgLTI3OCAxOCAtMzE1IDZ6IG00NTUgLTIyODggYzIzNyAtMjAgNTMzIC03NQo1NTEgLTEwMiAxMSAtMTYgMiAtNzkgLTEyIC05MyAtNSAtNiAtOSAtMjAgLTkgLTMyIDAgLTEzIC00IC0yNiAtMTAgLTI5IC01Ci0zIC0xMCAtMTkgLTEwIC0zNSAwIC0xNiAtNCAtMzIgLTEwIC0zNSAtNSAtMyAtMTAgLTE5IC0xMCAtMzUgMCAtMTYgLTQgLTMxCi05IC0zNCAtNSAtMyAtMTEgLTIzIC0xNCAtNDMgLTQgLTIxIC0xMiAtNjcgLTE4IC0xMDMgLTE1IC03OSAtMTYgLTM5MSAtMQotNDc1IDEwIC01OCAyMCAtOTkgNDAgLTE3NSA4MCAtMjkzIDI5NiAtNjM0IDUyOCAtODMxIDkxIC03NyAyMjggLTE3OSAyNDEKLTE3OSAzIDAgMTQgLTYgMjIgLTE0IDI0IC0yMSAxNDQgLTg1IDIzNiAtMTI2IDEzMyAtNjAgMjA1IC04MSA0MDAgLTEyMSAxMjcKLTI2IDQ0OCAtMjYgNTcwIDAgMjggNSA2NiAxMyA4NSAxNiAxOSA0IDQ0IDEwIDU1IDE0IDExIDUgMzggMTQgNjAgMjAgMjIgNwo0OSAxNiA2MCAyMCA1OCAyNCA3NCAzMCAxMjAgNTEgMjggMTIgNjEgMjggNzQgMzQgMTMgNiA0OSAxMSA4MSAxMSA2MyAwIDkzCi0xOCAxMTIgLTY1IDE3IC00MSAxMDAgLTI4MyAxMDkgLTMxNSA0IC0xNiAxMyAtNDggMTkgLTcwIDYgLTIyIDE2IC01OCAyMQotODAgNiAtMjIgMTQgLTU4IDIwIC04MCA2MyAtMjQ5IDkzIC01MzAgOTIgLTg4MCAtMSAtMzU5IC0zMSAtNjUwIC05MiAtODkwCi02IC0yMiAtMTQgLTU4IC0yMCAtODAgLTM3IC0xNTkgLTExNyAtNDAwIC0xNzIgLTUyMiAtMTAgLTI0IC0xOSAtNDcgLTE5IC01MwowIC02IC00IC0xOCAtMTAgLTI4IC01IC05IC0zNCAtNjkgLTY1IC0xMzIgLTYxIC0xMjggLTExNiAtMjI5IC0xNDUgLTI3MCAtMTEKLTE2IC0yMCAtMzEgLTIwIC0zNCAwIC0xMSAtMTU0IC0yMzMgLTIyMiAtMzE5IC0yNTggLTMyOSAtNTg5IC02MzYgLTkyMyAtODUzCi0zOCAtMjUgLTgyIC01NSAtOTcgLTY1IC0xNSAtMTAgLTI5IC0xOSAtMzIgLTE5IC0yIDAgLTMzIC0xNyAtNjcgLTM4IC01OQotMzUgLTI2NSAtMTM4IC0zNDkgLTE3NSAtMTIwIC01MyAtMzk5IC0xNTIgLTUwMCAtMTc5IC0yODkgLTc2IC00NzggLTEwNAotNzg1IC0xMTcgLTM0NCAtMTQgLTY2MSA2IC05MjIgNTkgLTI5IDUgLTc0IDE0IC0xMDAgMTkgLTI3IDUgLTY0IDE0IC04MyAxOQotMTkgNiAtNjIgMTggLTk1IDI3IC0yMjUgNjEgLTU2MSAxOTggLTc2MCAzMDkgLTQ4MyAyNjggLTg0NiA1NzYgLTExODQgMTAwMQotNjggODUgLTI0MCAzMzMgLTI1NCAzNjUgLTQgOCAtMjAgMzggLTM3IDY1IC01MCA4MyAtMTg0IDM1NSAtMjE5IDQ0NSAtMTggNDcKLTM3IDk0IC00MSAxMDUgLTUgMTEgLTE0IDM4IC0yMSA2MCAtNyAyMiAtMTcgNDQgLTIxIDUwIC00IDUgLTggMTkgLTggMzEgMAoxMyAtNCAyNiAtMTAgMjkgLTUgMyAtMTAgMTkgLTEwIDM1IDAgMTYgLTQgMzIgLTEwIDM1IC01IDMgLTEwIDE5IC0xMCAzNSAwCjE2IC00IDMxIC05IDM0IC01IDMgLTExIDIwIC0xNCAzOCAtMyAxOCAtMTEgNTMgLTE3IDc4IC0xMzQgNTM2IC0xNTAgMTIwNwotNDAgMTcyMyAyNSAxMTYgNDEgMTg0IDYwIDI1MiA2IDIyIDE1IDU0IDE5IDcwIDEzIDQ2IDgwIDI0NyA5MyAyNzUgNiAxNCAxNAozNCAxOCA0NSA1NCAxNDEgMTcwIDM3NSAyNjggNTQwIDIzMCAzODcgNTgxIDc3NSA5NzkgMTA3OSA2NCA0OSAzMDkgMjE2IDMxNwoyMTYgMiAwIDQzIDI0IDkyIDUzIDE0MSA4NCAzODggMjAwIDUyNCAyNDcgMTkgNyA0NCAxNiA1NSAyMCA1OSAyNSAyNTAgODMKMzU1IDEwOSA0MDkgOTggNzg1IDEyNyAxMjEwIDkyeiIvPgo8cGF0aCBkPSJNNDc1MCA5MzMzIGMtMjY4IC0yMyAtNTEyIC0yMzAgLTU4OSAtNDk4IC0yOCAtOTggLTI2IC0yNTggNCAtMzUwCjI2IC04MCA4NiAtMTc1IDE1MSAtMjQxIDk0IC05MyAxODggLTE0MiAzNTUgLTE4NCA0OSAtMTIgMTU2IC05IDIyNSA3IDE5MCA0NAozNzQgMjI2IDQ1MiA0NDYgMjIgNjIgMjUgODkgMjYgMjAyIDAgMTM2IC03IDE3MyAtNTUgMjY4IC0xMTYgMjI3IC0zNDcgMzcwCi01NjkgMzUweiIvPgo8cGF0aCBkPSJNNzI1OCA3NjUwIGMtMTUgLTQgLTQyIC0xNyAtNjAgLTI5IC0zMCAtMTggLTI0NSAtMjM3IC00MDkgLTQxNiAtMzUKLTM4IC0xMTggLTEyNiAtMTg1IC0xOTUgLTY2IC02OSAtMTQ3IC0xNTQgLTE3OSAtMTkwIC0zMyAtMzYgLTExMSAtMTE5IC0xNzUKLTE4NSAtMTE2IC0xMjEgLTM5OSAtNDIwIC01MjAgLTU1MCAtMTU4IC0xNjkgLTE5NyAtMjA1IC0yMjAgLTIwNSAtMjYgMCAtMTE0Cjg1IC00MjYgNDEzIC0xNjggMTc3IC0yMDcgMjExIC0yNzQgMjM0IC0xMDQgMzcgLTE3MCAwIC0zODcgLTIxOSAtMTM5IC0xNDEKLTE2MyAtMTc5IC0xNjMgLTI1NyAwIC03OCAyNyAtMTI2IDEzNCAtMjM5IDUwIC01MyAxMjUgLTEzMyAxNjYgLTE3OCA5NSAtMTAzCjYxNiAtNjIzIDczNyAtNzM2IDEzNCAtMTI2IDIyMSAtMTUzIDMyNyAtMTAzIDIzIDExIDExNyAxMDEgMjQ0IDIzMyAxMTQgMTE5CjI3OSAyOTAgMzY4IDM4MSA4OCA5MSAxODcgMTk1IDIxOSAyMzEgMzMgMzYgMTIwIDEyOCAxOTUgMjA1IDc0IDc3IDE1NyAxNjUKMTg0IDE5NSAyNyAzMCA5NyAxMDUgMTU1IDE2NSAxMjIgMTI3IDM2NSAzODUgNDY3IDQ5NSAzOCA0MSAxMjEgMTI5IDE4NCAxOTUKNjMgNjcgMTI2IDE0MSAxMzggMTY3IDMxIDYwIDMyIDE1OSAyIDIxMiAtMzUgNjMgLTMwNyAzMzMgLTM2NCAzNjEgLTUxIDI2Ci0xMDYgMzEgLTE1OCAxNXoiLz4KPHBhdGggZD0iTTM0NTAgNzIwNiBjLTE0NyAtNTUgLTI0NiAtMTUzIC0zMDkgLTMwOSAtMTQgLTM2IC0xNCAtMjI4IDAgLTI2NAozOSAtOTQgNjQgLTEzOSAxMDEgLTE3OSA5NSAtMTAzIDE5MiAtMTQ0IDM0MSAtMTQ0IDUzIDAgOTkgNCAxMDIgMTAgMyA2IDE0CjEwIDIzIDEwIDM1IDAgMTI2IDU3IDE4MyAxMTQgMTY3IDE2OCAxODMgNDA4IDQwIDYwNCAtNDMgNTggLTEzOCAxMjYgLTIxMwoxNTEgLTcyIDI0IC0yMTEgMjggLTI2OCA3eiIvPgo8cGF0aCBkPSJNNzU4NSA1ODUwIGMtMTEgLTUgLTMwIC05IC00MiAtOSAtNDAgLTIgLTEyNyAtNDggLTE3NSAtOTQgLTI2IC0yNQotNTkgLTcyIC03NCAtMTA0IC0yNCAtNTAgLTI4IC03MCAtMjggLTE1MyAwIC04MiA0IC0xMDMgMjcgLTE1MCAzMiAtNjggMTA0Ci0xNDAgMTc3IC0xNzYgNDggLTI1IDY3IC0yOCAxNDYgLTI4IDU3IDAgMTAzIDUgMTIwIDEzIDE2IDggNDAgMTkgNTQgMjUgNDIKMTggMTM0IDExOCAxNjAgMTcxIDIwIDQxIDI0IDY2IDI0IDE0NiAxIDgyIC0yIDEwMiAtMjMgMTQ1IC00OSA5OSAtMTUzIDE4NAotMjUxIDIwNSAtODEgMTcgLTk2IDE4IC0xMTUgOXoiLz4KPC9nPgo8L3N2Zz4K',
		90
	);
	add_submenu_page(
		'getconzent',
		__( 'Settings', 'getconzent-cmp-cookie-banner-consent-management' ),
		__( 'Settings', 'getconzent-cmp-cookie-banner-consent-management' ),
		'manage_options',
		'gc_banner_setting',
		'getconzent_cmp_render_settings_page',
		1
	);
}

function getconzent_cmp_render_overview_page(): void {
	$setting_url = esc_url( admin_url( 'admin.php?page=gc_banner_setting' ) );
	$web_url     = esc_url( getconzent_cmp_get_server_url() );
	$logo_url    = esc_url( GETCONZENT_CMP_PLUGIN_URL . 'conzent-logo.png' );
	$verified    = get_option( 'conzent_verified', '' );
	$key         = get_option( 'conzent_website_key', '' );
	?>
	<div class="opt_welcome">
		<h2><img src="<?php echo esc_attr( $logo_url ); ?>" height="35" alt="" />&nbsp;<?php esc_html_e( 'Welcome to GetConzent CMP', 'getconzent-cmp-cookie-banner-consent-management' ); ?></h2>
	</div>
	<div class="opt_box_welcome">
		<div class="opt_item">
			<div class="opt_key"><?php esc_html_e( 'Website Key:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
			<div class="opt_val"><?php echo esc_html( $key ); ?></div>
		</div>
		<div class="opt_item">
			<div class="opt_key"><?php esc_html_e( 'Verified:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
			<div class="opt_val"><?php echo esc_html( $verified ); ?></div>
		</div>
		<div class="opt_item">
			<div class="opt_key"><?php esc_html_e( 'Setup:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
			<div class="opt_val"><?php echo esc_html( getconzent_cmp_claim_status_text() ); ?></div>
		</div>
		<div style="margin:10px 0;">
			<a href="<?php echo esc_url( $setting_url ); ?>" class="gc-btn"><?php esc_html_e( 'Settings', 'getconzent-cmp-cookie-banner-consent-management' ); ?></a>
		</div>
		<div style="margin-top:20px;">
			<a href="<?php echo esc_url( $web_url ); ?>" class="gc-btn-normal" target="_blank"><?php esc_html_e( 'Open Conzent Dashboard', 'getconzent-cmp-cookie-banner-consent-management' ); ?></a>
		</div>
	</div>
	<?php
}

function getconzent_cmp_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'getconzent-cmp-cookie-banner-consent-management' ) );
	}

	$msg       = '';
	$css_class = '';

	// Handle form submission.
	if ( isset( $_POST['gc_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gc_settings_nonce'] ) ), 'gc_save_settings' ) ) {

		$website_key = sanitize_text_field( wp_unslash( $_POST['conzent_website_key'] ?? '' ) );
		$server_url  = esc_url_raw( wp_unslash( $_POST['conzent_server_url'] ?? '' ) );

		if ( ! getconzent_cmp_server_url_is_constant() ) {
			update_option( 'conzent_server_url', $server_url );
		}

		// Verify website key against the API.
		if ( ! empty( $website_key ) ) {
			$site_info = getconzent_cmp_verify_website( $website_key );

			if ( ! empty( $site_info ) && isset( $site_info['domain'] ) ) {
				update_option( 'conzent_website_key', sanitize_text_field( $site_info['website_key'] ?? $website_key ) );
				update_option( 'conzent_site_name', sanitize_text_field( $site_info['site_name'] ?? '' ) );
				update_option( 'conzent_site_domain', sanitize_text_field( $site_info['domain'] ?? '' ) );
				update_option( 'conzent_site_status', sanitize_text_field( (string) ( $site_info['status'] ?? '' ) ) );
				update_option( 'conzent_site_id', sanitize_text_field( (string) ( $site_info['id'] ?? '' ) ) );
				update_option( 'conzent_verified', 'yes' );
				$msg       = __( 'Settings saved and website verified.', 'getconzent-cmp-cookie-banner-consent-management' );
				$css_class = 'success';
			} else {
				// API unreachable or key not found -- still save the key.
				update_option( 'conzent_website_key', $website_key );
				update_option( 'conzent_site_name', '' );
				update_option( 'conzent_site_domain', '' );
				update_option( 'conzent_site_status', '' );
				update_option( 'conzent_site_id', '' );
				update_option( 'conzent_verified', 'yes' );
				update_option( 'conzent_error', '' );
				$msg       = __( 'Settings saved. Could not verify website key — the banner will still load.', 'getconzent-cmp-cookie-banner-consent-management' );
				$css_class = 'success';
			}
		} else {
			update_option( 'conzent_website_key', '' );
			update_option( 'conzent_verified', '' );
			$msg       = __( 'Settings saved.', 'getconzent-cmp-cookie-banner-consent-management' );
			$css_class = 'success';
		}

		// A key typed in by hand is the administrator's decision and is kept.
		// An empty key always means automatic setup, so clearing it starts a claim.
		if ( ! empty( $website_key ) ) {
			getconzent_cmp_claim_set_manual();
		} elseif ( getconzent_cmp_claim_enabled() ) {
			getconzent_cmp_claim_begin_cycle( 0 );
		}
	}

	$website_key  = get_option( 'conzent_website_key', '' );
	$server_url   = getconzent_cmp_server_url_is_constant() ? getconzent_cmp_get_server_url() : get_option( 'conzent_server_url', '' );
	$verified     = get_option( 'conzent_verified', '' );
	$logo_url     = esc_url( GETCONZENT_CMP_PLUGIN_URL . 'conzent-logo.png' );
	$claim_state  = (string) get_option( 'conzent_claim_state', '' );
	$claim_code   = (string) get_option( 'conzent_claim_error_code', '' );
	?>
	<div class="opt_welcome">
		<h2><img src="<?php echo esc_attr( $logo_url ); ?>" height="35" alt="" />&nbsp;<?php esc_html_e( 'GetConzent CMP Settings', 'getconzent-cmp-cookie-banner-consent-management' ); ?></h2>
	</div>
	<div class="opt_box_setting">
		<?php if ( $msg ) : ?>
			<div class="gc-<?php echo esc_attr( $css_class ); ?>"><?php echo esc_html( $msg ); ?></div>
		<?php endif; ?>

		<form method="post" action="">
			<?php wp_nonce_field( 'gc_save_settings', 'gc_settings_nonce' ); ?>

			<div class="opt_item">
				<div class="opt_key">
					<label for="gc_website_key"><?php esc_html_e( 'Website Key:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></label>
				</div>
				<div class="opt_val">
					<input type="text" name="conzent_website_key" id="gc_website_key"
						   value="<?php echo esc_attr( $website_key ); ?>" style="min-width:300px;" />
					<p class="description"><?php esc_html_e( 'Find this in your Conzent dashboard under Site Settings.', 'getconzent-cmp-cookie-banner-consent-management' ); ?></p>
				</div>
			</div>

			<div class="opt_item">
				<div class="opt_key">
					<label for="gc_server_url"><?php esc_html_e( 'Server URL:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></label>
				</div>
				<div class="opt_val">
					<input type="url" name="conzent_server_url" id="gc_server_url"
						   value="<?php echo esc_attr( $server_url ); ?>"
						   placeholder="https://app.getconzent.com" style="min-width:300px;"<?php echo getconzent_cmp_server_url_is_constant() ? ' readonly' : ''; ?> />
					<?php if ( getconzent_cmp_server_url_is_constant() ) : ?>
						<p class="description"><?php esc_html_e( 'Set by CONZENT_SERVER_URL in wp-config.php.', 'getconzent-cmp-cookie-banner-consent-management' ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Leave empty for Conzent Cloud. For self-hosted (OCI), enter your server URL.', 'getconzent-cmp-cookie-banner-consent-management' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! empty( $verified ) ) : ?>
			<div class="opt_item">
				<div class="opt_key"><?php esc_html_e( 'Status:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
				<div class="opt_val" style="color:#22b573;font-weight:600;">&#10003; <?php esc_html_e( 'Verified', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
			</div>
			<?php endif; ?>

			<div class="action_box">
				<input type="submit" name="gc_save" value="<?php esc_attr_e( 'Save Settings', 'getconzent-cmp-cookie-banner-consent-management' ); ?>" class="gc-btn" />
			</div>
		</form>

		<div class="opt_item" style="margin-top:20px;">
			<div class="opt_key"><?php esc_html_e( 'Automatic setup:', 'getconzent-cmp-cookie-banner-consent-management' ); ?></div>
			<div class="opt_val">
				<p style="margin-top:0;"><?php echo esc_html( getconzent_cmp_claim_status_text() ); ?></p>
				<?php if ( getconzent_cmp_claim_enabled() ) : ?>
					<?php
					$label = 'pending' === $claim_state
						? __( 'Retry now', 'getconzent-cmp-cookie-banner-consent-management' )
						: __( 'Configure automatically', 'getconzent-cmp-cookie-banner-consent-management' );
					echo getconzent_cmp_claim_retry_button( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
					if ( in_array( $claim_code, array( 'no_site', 'suspended', 'ambiguous' ), true ) ) {
						echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( getconzent_cmp_get_server_url() . '/sites' ) . '">' . esc_html__( 'Create site in Conzent', 'getconzent-cmp-cookie-banner-consent-management' ) . '</a>';
					}
					?>
					<p class="description"><?php esc_html_e( 'Automatic setup asks Conzent for the website key of this domain and keeps asking until it gets one. The site must exist in your Conzent account; nothing is created from here.', 'getconzent-cmp-cookie-banner-consent-management' ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<div style="margin-top:20px;">
			<a href="<?php echo esc_url( getconzent_cmp_get_server_url() ); ?>" class="gc-btn-normal" target="_blank">
				<?php esc_html_e( 'Open Conzent Dashboard', 'getconzent-cmp-cookie-banner-consent-management' ); ?>
			</a>
		</div>
	</div>
	<?php
}

/* --- API verification ------------------------------------------------- */

function getconzent_cmp_verify_website( string $website_key ): array {
	$api_url  = getconzent_cmp_get_api_url() . '/verify?website_id=' . rawurlencode( $website_key );
	$response = wp_remote_get( esc_url_raw( $api_url ), array( 'timeout' => 10 ) );

	if ( is_wp_error( $response ) ) {
		return array();
	}

	$code = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return array();
	}

	$body = wp_remote_retrieve_body( $response );
	$data = json_decode( $body, true );

	if ( ! is_array( $data ) ) {
		return array();
	}

	return $data;
}

/* --- WP-CLI ------------------------------------------------------------ */

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command(
		'conzent claim',
		function ( $args, $assoc_args ) {
			$result = getconzent_cmp_claim_run( isset( $assoc_args['force'] ) );
			switch ( $result['outcome'] ) {
				case 'success':
					WP_CLI::success( $result['message'] );
					return;
				case 'noop':
				case 'busy':
					WP_CLI::log( $result['message'] );
					return;
				case 'retry':
				case 'waiting':
					WP_CLI::warning( $result['code'] . ': ' . $result['message'] );
					WP_CLI::halt( 1 );
					return;
				default:
					WP_CLI::error( $result['code'] . ': ' . $result['message'] );
			}
		},
		array(
			'shortdesc' => 'Ask Conzent for this site\'s website key by proving control of the domain.',
			'synopsis'  => array(
				array(
					'type'     => 'flag',
					'name'     => 'force',
					'optional' => true,
					'description' => 'Start a new attempt now, whatever the current state.',
				),
			),
		)
	);
	WP_CLI::add_command(
		'conzent status',
		function () {
			$next = (int) get_option( 'conzent_claim_next', 0 );
			$rows = array(
				array( 'field' => 'state', 'value' => (string) get_option( 'conzent_claim_state', '' ) ),
				array( 'field' => 'domain', 'value' => (string) get_option( 'conzent_claim_domain', '' ) ),
				array( 'field' => 'attempts', 'value' => (string) (int) get_option( 'conzent_claim_attempts', 0 ) ),
				array( 'field' => 'next', 'value' => $next > 0 ? gmdate( 'c', $next ) : '' ),
				array( 'field' => 'error_code', 'value' => (string) get_option( 'conzent_claim_error_code', '' ) ),
				array( 'field' => 'error', 'value' => (string) get_option( 'conzent_claim_error', '' ) ),
				array( 'field' => 'website_key', 'value' => '' !== (string) get_option( 'conzent_website_key', '' ) ? 'set' : 'empty' ),
				array( 'field' => 'server', 'value' => getconzent_cmp_get_server_url() ),
			);
			WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
		},
		array( 'shortdesc' => 'Show the automatic setup state of this site.' )
	);
}
