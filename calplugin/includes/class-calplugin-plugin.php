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
		add_action( 'init', array( 'CalPlugin_Events', 'maybe_sample_coordinates' ), 21 );
		add_action( 'init', array( 'CalPlugin_Events', 'maybe_lengthen_sample_copy' ), 22 );
		add_action( 'init', array( 'CalPlugin_Events', 'maybe_seed_more_samples' ), 23 );
		add_action( 'init', array( 'CalPlugin_Events', 'maybe_seed_venue_host_lists' ), 24 );
		add_action( 'init', array( $this, 'maybe_apply_public_defaults' ), 5 );
		add_action( 'init', array( 'CalPlugin_Calendars', 'maybe_migrate' ), 6 );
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
		CalPlugin_Calendars::maybe_migrate();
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
			'week_start_hour'    => 6,
			'week_end_hour'      => 23,
			'show_view_switcher' => 0,
			'show_search'        => 0,
			'show_filters'       => 1,
			'filter_type'        => 1,
			'filter_date'        => 0,
			'filter_venue'       => 0,
			'filter_host'        => 0,
			'filter_tags'        => 0,
			'filters_style'      => 'inline',
			'show_image'         => 1,
			'show_time'          => 1,
			'show_venue'         => 1,
			'show_type'          => 1,
			'show_excerpt'       => 1,
			'show_tags'          => 0,
			'show_date'          => 1,
			'show_weekday'       => 0,
			'show_button'        => 0,
			'description_mode'   => 'short',
			'excerpt_length'     => 'extended',
			'show_map'           => 1,
			'show_host'          => 1,
			'popup_type'         => 1,
			'popup_button'       => 1,
			'popup_image'        => 1,
			'popup_tags'         => 1,
			'popup_description'  => 1,
			'popup_when'         => 1,
			'popup_venue'        => 1,
			'popup_map'          => 1,
			'popup_host'         => 1,
			'popup_share'        => 1,
			'background_color'   => '#ffffff',
			'title_color'        => '#111111',
			'text_color'         => '#111111',
			'title_size'         => 28,
			'title_align'        => 'center',
			'event_spacing'      => 32,
			'calendar_width'     => 0,
			'theme_preset'       => 'light',
			'custom_css'         => '',
			'custom_js'          => '',
			'show_past'          => 0,
			'past_limit'         => 10,
			'events_per_page'    => 10,
			'events_per_page_mobile' => 10,
			'rows_per_page'      => 10,
			'rows_per_page_mobile' => 10,
			'masonry_per_page'   => 12,
			'masonry_per_page_mobile' => 12,
			'group_by'           => 'none',
			'widget_caption'     => '',
			'click_action'       => 'popup',
			'direct_linking'     => 1,
			'show_print'         => 0,
			'maps_api_key'       => '',
			'carousel_rows'      => 1,
			'carousel_rows_mobile' => 1,
			'carousel_spacing'   => 20,
			'carousel_arrows'    => 1,
			'carousel_pagination'=> 1,
			'carousel_swipe'     => 1,
			'carousel_autoplay'  => 0,
			'slider_count'       => 10,
			'slider_arrows'      => 1,
			'slider_swipe'       => 1,
			'slider_pagination'  => 'bullets',
			'slider_duration'    => 600,
			'slider_autoplay'    => 0,
			'slider_controls'    => '#111111',
			'empty_message'      => 'No events to show yet. Check back soon.',
			'button_text'        => 'Get tickets',
			'enable_schema'      => 1,
			'enable_add_to_cal'  => 1,
			'enable_share'       => 1,
			'visitor_local_time' => 0,
			'show_title'         => 1,
			'show_caption'       => 1,
			'show_nav'           => 1,
			'show_period'        => 1,
			'show_weekdays'      => 1,
			'show_pager'         => 1,
			'show_group_headings'=> 1,
			'calendar_language'  => '',
			'analytics_id'       => '',
			'text_overrides'     => array(),
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings( $calendar_id = '' ) {
		if ( class_exists( 'CalPlugin_Calendars' ) ) {
			return CalPlugin_Calendars::settings( $calendar_id );
		}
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
	 * Layouts an owner can choose.
	 *
	 * @return string[]
	 */
	public static function views() {
		return array( 'month', 'week', 'day', 'list', 'grid', 'masonry', 'carousel', 'slider' );
	}

	/**
	 * Hide the public switcher and search on sites that still have the old defaults.
	 */
	public function maybe_apply_public_defaults() {
		if ( '6' === (string) get_option( 'calplugin_public_defaults' ) ) {
			return;
		}
		$saved = get_option( 'calplugin_settings', array() );
		if ( is_array( $saved ) && $saved ) {
			$saved['show_view_switcher'] = 0;
			$saved['show_search']        = 0;
			$saved['filter_type']        = 1;
			$saved['filter_date']        = 0;
			$saved['filter_venue']       = 0;
			$saved['filter_host']        = 0;
			$saved['week_start_hour']    = 6;
			$saved['week_end_hour']      = 23;
			$saved['events_per_page']    = 10;
			$saved['event_spacing']      = 32;
			$saved['show_venue']         = 1;
			$saved['show_button']        = 0;
			$saved['events_per_page_mobile'] = 10;
			$saved['rows_per_page']      = 10;
			$saved['rows_per_page_mobile'] = 10;
			$saved['masonry_per_page']   = 12;
			$saved['title_size']         = 28;
			$saved['show_tags']          = 0;
			$merged = array_merge( self::default_settings(), $saved );
			update_option( 'calplugin_settings', $merged );
			if ( class_exists( 'CalPlugin_Calendars' ) && get_option( CalPlugin_Calendars::OPTION ) ) {
				CalPlugin_Calendars::save_settings( CalPlugin_Calendars::default_id(), $merged );
			}
		}
		update_option( 'calplugin_public_defaults', '6' );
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
