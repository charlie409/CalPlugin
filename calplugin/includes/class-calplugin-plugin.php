<?php
/**
 * Plugin bootstrap.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin controller.
 */
class CalPlugin_Plugin {

	/**
	 * Singleton.
	 *
	 * @var CalPlugin_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the shared instance.
	 *
	 * @return CalPlugin_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire hooks.
	 */
	public function boot() {
		add_action( 'init', array( 'CalPlugin_Events', 'register' ) );
		add_action( 'init', array( 'CalPlugin_Events', 'maybe_refresh_sample_images' ), 20 );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( 'CalPlugin_Frontend', 'register_routes' ) );

		CalPlugin_Admin::init();
		CalPlugin_Frontend::init();
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'calplugin', false, dirname( CALPLUGIN_BASENAME ) . '/languages' );
	}

	/**
	 * Activation: register content types, defaults, and sample events.
	 */
	public static function activate() {
		CalPlugin_Events::register();
		self::ensure_defaults();
		CalPlugin_Events::maybe_seed();
		update_option( 'calplugin_version', CALPLUGIN_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Default display settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'widget_title'       => 'Upcoming events',
			'default_view'       => 'month',
			'accent_color'       => '#0f6e6b',
			'week_starts_on'     => (string) (int) get_option( 'start_of_week', 1 ),
			'time_format'        => '12',
			'week_start_hour'    => 8,
			'week_end_hour'      => 22,
			'show_view_switcher' => 1,
			'show_search'        => 1,
			'show_filters'       => 1,
			'show_past'          => 0,
			'events_per_page'    => 8,
			'empty_message'      => 'No events to show yet. Check back soon.',
			'button_text'        => 'Get tickets',
			'enable_schema'      => 1,
			'enable_add_to_cal'  => 1,
			'enable_share'       => 1,
			'visitor_local_time' => 0,
			'show_title'         => 1,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( 'calplugin_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::default_settings(), $saved );
	}

	/**
	 * Store defaults when the option is missing.
	 */
	public static function ensure_defaults() {
		if ( false === get_option( 'calplugin_settings', false ) ) {
			add_option( 'calplugin_settings', self::default_settings() );
		}
	}

	/**
	 * Sanitize a hex color.
	 *
	 * @param string $color Raw color.
	 * @param string $fallback Fallback color.
	 * @return string
	 */
	public static function sanitize_color( $color, $fallback = '#0f6e6b' ) {
		$color = is_string( $color ) ? trim( $color ) : '';
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ) {
			return strtolower( $color );
		}
		return $fallback;
	}
}
