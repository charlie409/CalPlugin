<?php
/**
 * Front-end calendar, shortcode, block, and public endpoints.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public calendar.
 */
class CalPlugin_Frontend {

	/**
	 * Whether assets were requested.
	 *
	 * @var bool
	 */
	private static $needs_assets = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_shortcode( 'calplugin', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_download_ics' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_late_assets' ), 5 );
	}

	/**
	 * Register scripts and styles without printing them yet.
	 */
	public static function register_assets() {
		wp_register_style( 'calplugin-calendar', CALPLUGIN_URL . 'public/css/calendar.css', array(), CALPLUGIN_VERSION );
		wp_register_script( 'calplugin-calendar', CALPLUGIN_URL . 'public/js/calendar.js', array(), CALPLUGIN_VERSION, true );
	}

	/**
	 * Block editor preview assets.
	 */
	public static function editor_assets() {
		wp_enqueue_style( 'calplugin-calendar', CALPLUGIN_URL . 'public/css/calendar.css', array(), CALPLUGIN_VERSION );
		wp_enqueue_script(
			'calplugin-block',
			CALPLUGIN_URL . 'blocks/calendar/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			CALPLUGIN_VERSION,
			true
		);
	}

	/**
	 * Register the dynamic block.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'calplugin-block',
			CALPLUGIN_URL . 'blocks/calendar/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			CALPLUGIN_VERSION,
			true
		);
		register_block_type(
			CALPLUGIN_DIR . 'blocks/calendar',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Block renderer.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		return self::render(
			array(
				'view'  => isset( $attributes['view'] ) ? $attributes['view'] : '',
				'title' => isset( $attributes['title'] ) ? $attributes['title'] : '',
			)
		);
	}

	/**
	 * Shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'view'  => '',
				'title' => '',
			),
			$atts,
			'calplugin'
		);
		return self::render( $atts );
	}

	/**
	 * Render a calendar mount point.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		self::$needs_assets = true;
		self::enqueue_assets();

		$settings = CalPlugin_Plugin::settings();
		$view     = isset( $atts['view'] ) ? sanitize_key( $atts['view'] ) : '';
		if ( ! in_array( $view, array( 'month', 'week', 'list', 'grid', 'masonry' ), true ) ) {
			$view = $settings['default_view'];
		}
		$title = isset( $atts['title'] ) && '' !== $atts['title'] ? sanitize_text_field( $atts['title'] ) : $settings['widget_title'];

		$config = self::public_config( $view, $title );
		$id     = 'calplugin-' . wp_unique_id();

		ob_start();
		echo '<div class="calplugin" id="' . esc_attr( $id ) . '" data-calplugin="' . esc_attr( wp_json_encode( $config ) ) . '">';
		echo '<div class="calplugin-fallback">';
		echo '<p class="calplugin-fallback-title">' . esc_html( $title ) . '</p>';
		echo self::noscript_list();
		echo '</div>';
		echo '</div>';

		if ( ! empty( $settings['enable_schema'] ) ) {
			echo self::schema_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return ob_get_clean();
	}

	/**
	 * Public configuration passed to the script.
	 *
	 * @param string $view View.
	 * @param string $title Title.
	 * @return array
	 */
	public static function public_config( $view, $title ) {
		$settings = CalPlugin_Plugin::settings();
		return array(
			'restUrl'     => esc_url_raw( rest_url( 'calplugin/v1/events' ) ),
			'view'        => $view,
			'title'       => $title,
			'showTitle'   => ! empty( $settings['show_title'] ),
			'accent'      => $settings['accent_color'],
			'weekStartsOn'=> (int) $settings['week_starts_on'],
			'timeFormat'  => $settings['time_format'],
			'weekStartHour' => (int) $settings['week_start_hour'],
			'weekEndHour' => (int) $settings['week_end_hour'],
			'showSwitcher'=> ! empty( $settings['show_view_switcher'] ),
			'showSearch'  => ! empty( $settings['show_search'] ),
			'showFilters' => ! empty( $settings['show_filters'] ),
			'showPast'    => ! empty( $settings['show_past'] ),
			'perPage'     => (int) $settings['events_per_page'],
			'emptyMessage'=> $settings['empty_message'],
			'addToCalendar' => ! empty( $settings['enable_add_to_cal'] ),
			'share'       => ! empty( $settings['enable_share'] ),
			'visitorLocalTime' => ! empty( $settings['visitor_local_time'] ),
			'timezone'    => wp_timezone_string(),
			'locale'      => str_replace( '_', '-', get_locale() ),
			'today'       => current_time( 'Y-m-d' ),
			'strings'     => array(
				'month'       => __( 'Month', 'calplugin' ),
				'week'        => __( 'Week', 'calplugin' ),
				'list'        => __( 'List', 'calplugin' ),
				'grid'        => __( 'Grid', 'calplugin' ),
				'masonry'     => __( 'Masonry', 'calplugin' ),
				'today'       => __( 'Today', 'calplugin' ),
				'search'      => __( 'Search events', 'calplugin' ),
				'date'        => __( 'Date', 'calplugin' ),
				'venue'       => __( 'Venue', 'calplugin' ),
				'showMore'    => __( 'Show More', 'calplugin' ),
				'showLess'    => __( 'Show Less', 'calplugin' ),
				'anyDate'     => __( 'Any date', 'calplugin' ),
				'todayFilter' => __( 'Today', 'calplugin' ),
				'tomorrow'    => __( 'Tomorrow', 'calplugin' ),
				'thisWeek'    => __( 'This week', 'calplugin' ),
				'thisMonth'   => __( 'This month', 'calplugin' ),
				'nextMonth'   => __( 'Next month', 'calplugin' ),
				'eventType'   => __( 'Event type', 'calplugin' ),
				'location'    => __( 'Location', 'calplugin' ),
				'host'        => __( 'Host', 'calplugin' ),
				'allTypes'    => __( 'All types', 'calplugin' ),
				'allLocations'=> __( 'All locations', 'calplugin' ),
				'allHosts'    => __( 'All hosts', 'calplugin' ),
				'allDay'      => __( 'All day', 'calplugin' ),
				'more'        => __( 'more', 'calplugin' ),
				'when'        => __( 'When', 'calplugin' ),
				'where'       => __( 'Where', 'calplugin' ),
				'directions'  => __( 'Get directions', 'calplugin' ),
				'addCalendar' => __( 'Add to calendar', 'calplugin' ),
				'google'      => __( 'Google Calendar', 'calplugin' ),
				'ics'         => __( 'Download .ics', 'calplugin' ),
				'shareLabel'  => __( 'Share', 'calplugin' ),
				'copyLink'    => __( 'Copy link', 'calplugin' ),
				'copied'      => __( 'Link copied', 'calplugin' ),
				'email'       => __( 'Invite via Email', 'calplugin' ),
				'close'       => __( 'Close', 'calplugin' ),
				'previous'    => __( 'Previous', 'calplugin' ),
				'next'        => __( 'Next', 'calplugin' ),
				'loading'     => __( 'Loading events…', 'calplugin' ),
				'noEvents'    => $settings['empty_message'],
				'print'       => __( 'Print', 'calplugin' ),
			),
		);
	}

	/**
	 * Enqueue front-end assets.
	 */
	public static function enqueue_assets() {
		wp_enqueue_style( 'calplugin-calendar' );
		wp_enqueue_script( 'calplugin-calendar' );
	}

	/**
	 * If the shortcode rendered after wp_enqueue_scripts, print assets in the footer.
	 */
	public static function print_late_assets() {
		if ( ! self::$needs_assets ) {
			return;
		}
		if ( ! wp_style_is( 'calplugin-calendar', 'done' ) ) {
			wp_print_styles( 'calplugin-calendar' );
		}
		if ( ! wp_script_is( 'calplugin-calendar', 'done' ) ) {
			wp_print_scripts( 'calplugin-calendar' );
		}
	}

	/**
	 * REST routes.
	 */
	public static function register_routes() {
		register_rest_route(
			'calplugin/v1',
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_events' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Public events.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_events( $request ) {
		$settings = CalPlugin_Plugin::settings();
		$args     = array(
			'include_past' => ! empty( $settings['show_past'] ) || rest_sanitize_boolean( $request->get_param( 'include_past' ) ),
		);
		$start = $request->get_param( 'start' );
		$end   = $request->get_param( 'end' );
		if ( is_string( $start ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
			$args['start'] = $start;
		}
		if ( is_string( $end ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
			$args['end'] = $end;
		}

		return rest_ensure_response(
			array(
				'events' => CalPlugin_Events::public_occurrences( $args ),
				'types'  => CalPlugin_Events::get_types(),
			)
		);
	}

	/**
	 * ICS download.
	 */
	public static function maybe_download_ics() {
		if ( empty( $_GET['calplugin_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$event_id = (int) $_GET['calplugin_ics']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$start    = isset( $_GET['start'] ) ? sanitize_text_field( wp_unslash( $_GET['start'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ics      = CalPlugin_Events::build_ics( $event_id, $start );
		if ( is_wp_error( $ics ) ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="event-' . $event_id . '.ics"' );
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Server-rendered list for visitors without JavaScript.
	 *
	 * @return string
	 */
	private static function noscript_list() {
		$events = CalPlugin_Events::public_occurrences();
		if ( ! $events ) {
			return '<p>' . esc_html( CalPlugin_Plugin::settings()['empty_message'] ) . '</p>';
		}
		$html = '<ul class="calplugin-noscript">';
		foreach ( array_slice( $events, 0, 20 ) as $event ) {
			$html .= '<li><strong>' . esc_html( $event['title'] ) . '</strong> — ' . esc_html( $event['start'] );
			if ( $event['location'] ) {
				$html .= ' — ' . esc_html( $event['location'] );
			}
			$html .= '</li>';
		}
		$html .= '</ul>';
		return $html;
	}

	/**
	 * Schema.org JSON-LD for upcoming events.
	 *
	 * @return string
	 */
	private static function schema_script() {
		$events = array_slice( CalPlugin_Events::public_occurrences(), 0, 30 );
		$graph  = array();
		foreach ( $events as $event ) {
			$item = array(
				'@type'     => 'Event',
				'name'      => $event['title'],
				'startDate' => $event['allDay'] ? substr( $event['start'], 0, 10 ) : $event['startUtc'],
				'endDate'   => $event['allDay'] ? substr( $event['end'], 0, 10 ) : $event['endUtc'],
			);
			if ( $event['description'] ) {
				$item['description'] = wp_strip_all_tags( $event['description'] );
			}
			if ( $event['location'] ) {
				$item['location'] = array(
					'@type' => 'Place',
					'name'  => $event['location'],
				);
			}
			if ( $event['image'] ) {
				$item['image'] = $event['image'];
			}
			if ( $event['link'] ) {
				$item['url'] = $event['link'];
			}
			$graph[] = $item;
		}
		if ( ! $graph ) {
			return '';
		}
		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
		return '<script type="application/ld+json">' . wp_json_encode( $payload ) . '</script>';
	}
}
