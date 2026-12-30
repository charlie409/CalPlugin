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
		if ( ! in_array( $view, CalPlugin_Plugin::views(), true ) ) {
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

		if ( ! empty( $settings['custom_css'] ) ) {
			echo '<style id="calplugin-custom-css">' . wp_strip_all_tags( $settings['custom_css'] ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $settings['custom_js'] ) ) {
			echo '<script id="calplugin-custom-js">' . wp_strip_all_tags( $settings['custom_js'] ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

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
			'caption'     => $settings['widget_caption'],
			'groupBy'     => $settings['group_by'],
			'width'       => (int) $settings['calendar_width'],
			'theme'       => $settings['theme_preset'],
			'titleAlign'  => $settings['title_align'],
			'mapsKey'     => $settings['maps_api_key'],
			'clickAction' => $settings['click_action'],
			'directLink'  => ! empty( $settings['direct_linking'] ),
			'showPrint'   => ! empty( $settings['show_print'] ),
			'showTags'    => ! empty( $settings['show_tags'] ),
			'showDate'    => ! empty( $settings['show_date'] ),
			'showWeekday' => ! empty( $settings['show_weekday'] ),
			'showButton'  => ! empty( $settings['show_button'] ),
			'descriptionMode' => $settings['description_mode'],
			'filtersStyle'=> $settings['filters_style'],
			'filterTags'  => ! empty( $settings['filter_tags'] ),
			'perPageMobile' => (int) $settings['events_per_page_mobile'],
			'rowsPerPage' => (int) $settings['rows_per_page'],
			'rowsPerPageMobile' => (int) $settings['rows_per_page_mobile'],
			'masonryPerPage' => (int) $settings['masonry_per_page'],
			'masonryPerPageMobile' => (int) $settings['masonry_per_page_mobile'],
			'carouselRows' => (int) $settings['carousel_rows'],
			'carouselRowsMobile' => (int) $settings['carousel_rows_mobile'],
			'carouselSpacing' => (int) $settings['carousel_spacing'],
			'carouselArrows' => ! empty( $settings['carousel_arrows'] ),
			'carouselPagination' => ! empty( $settings['carousel_pagination'] ),
			'carouselSwipe' => ! empty( $settings['carousel_swipe'] ),
			'carouselAutoplay' => ! empty( $settings['carousel_autoplay'] ),
			'sliderCount' => (int) $settings['slider_count'],
			'sliderArrows' => ! empty( $settings['slider_arrows'] ),
			'sliderSwipe' => ! empty( $settings['slider_swipe'] ),
			'sliderPagination' => $settings['slider_pagination'],
			'sliderDuration' => (int) $settings['slider_duration'],
			'sliderAutoplay' => ! empty( $settings['slider_autoplay'] ),
			'sliderControls' => $settings['slider_controls'],
			'popupType' => ! empty( $settings['popup_type'] ),
			'popupButton' => ! empty( $settings['popup_button'] ),
			'popupImage' => ! empty( $settings['popup_image'] ),
			'popupTags' => ! empty( $settings['popup_tags'] ),
			'popupDescription' => ! empty( $settings['popup_description'] ),
			'popupWhen' => ! empty( $settings['popup_when'] ),
			'popupVenue' => ! empty( $settings['popup_venue'] ),
			'popupMap' => ! empty( $settings['popup_map'] ),
			'popupHost' => ! empty( $settings['popup_host'] ),
			'popupShare' => ! empty( $settings['popup_share'] ),
			'showHost' => ! empty( $settings['show_host'] ),
			'customJs' => $settings['custom_js'],
			'accent'      => $settings['accent_color'],
			'weekStartsOn'=> (int) $settings['week_starts_on'],
			'timeFormat'  => $settings['time_format'],
			'weekStartHour' => (int) $settings['week_start_hour'],
			'weekEndHour' => (int) $settings['week_end_hour'],
			'showSwitcher'=> ! empty( $settings['show_view_switcher'] ),
			'showSearch'  => ! empty( $settings['show_search'] ),
			'showFilters' => ! empty( $settings['show_filters'] ),
			'filterType'  => ! empty( $settings['filter_type'] ),
			'filterDate'  => ! empty( $settings['filter_date'] ),
			'filterVenue' => ! empty( $settings['filter_venue'] ),
			'filterHost'  => ! empty( $settings['filter_host'] ),
			'showImage'   => ! empty( $settings['show_image'] ),
			'showTime'    => ! empty( $settings['show_time'] ),
			'showVenue'   => ! empty( $settings['show_venue'] ),
			'showEventType' => ! empty( $settings['show_type'] ),
			'showExcerpt' => ! empty( $settings['show_excerpt'] ),
			'showMap'     => ! empty( $settings['show_map'] ),
			'background'  => $settings['background_color'],
			'titleColor'  => $settings['title_color'],
			'textColor'   => $settings['text_color'],
			'titleSize'   => (int) $settings['title_size'],
			'spacing'     => (int) $settings['event_spacing'],
			'customCss'   => $settings['custom_css'],
			'geocodeUrl'  => esc_url_raw( rest_url( 'calplugin/v1/geocode' ) ),
			'showPast'    => ! empty( $settings['show_past'] ),
			'perPage'     => (int) $settings['events_per_page'],
			'buttonText'  => $settings['button_text'],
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
				'carousel'    => __( 'Carousel', 'calplugin' ),
				'slider'      => __( 'Slider', 'calplugin' ),
				'day'         => __( 'Day', 'calplugin' ),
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
				'eventType'   => __( 'Event Type', 'calplugin' ),
				'location'    => __( 'Location', 'calplugin' ),
				'host'        => __( 'Host', 'calplugin' ),
				'allTypes'    => __( 'All types', 'calplugin' ),
				'allLocations'=> __( 'All locations', 'calplugin' ),
				'allHosts'    => __( 'All hosts', 'calplugin' ),
				'allDay'      => __( 'All day', 'calplugin' ),
				'more'        => __( 'more', 'calplugin' ),
				'when'        => __( 'When', 'calplugin' ),
				'where'       => __( 'Where', 'calplugin' ),
				'directions'  => __( 'Get Directions', 'calplugin' ),
				'addCalendar' => __( 'Add to Calendar', 'calplugin' ),
				'google'      => __( 'Google Calendar', 'calplugin' ),
				'ics'         => __( 'Download .ics', 'calplugin' ),
				'shareLabel'  => __( 'Share', 'calplugin' ),
				'copyLink'    => __( 'Copy Link', 'calplugin' ),
				'copied'      => __( 'Link copied', 'calplugin' ),
				'email'       => __( 'Invite via Email', 'calplugin' ),
				'close'       => __( 'Close', 'calplugin' ),
				'previous'    => __( 'Previous', 'calplugin' ),
				'next'        => __( 'Next', 'calplugin' ),
				'loading'     => __( 'Loading events…', 'calplugin' ),
				'noEvents'    => $settings['empty_message'],
				'print'       => __( 'Print', 'calplugin' ),
				'filters'     => __( 'Filters', 'calplugin' ),
				'tags'        => __( 'Tags', 'calplugin' ),
				'previousEvents' => __( 'Previous Events', 'calplugin' ),
				'nextEvents'  => __( 'Next Events', 'calplugin' ),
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
		register_rest_route(
			'calplugin/v1',
			'/geocode',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_geocode' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Look up a venue with OpenStreetMap so the popup can show a map.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_geocode( $request ) {
		$query = sanitize_text_field( (string) $request->get_param( 'q' ) );
		if ( '' === $query ) {
			return new WP_Error( 'calplugin_geocode', 'Missing location.', array( 'status' => 400 ) );
		}

		$cache_key = 'calplugin_geo_' . md5( strtolower( $query ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return rest_ensure_response( $cached );
		}

		$candidates = array( $query );
		if ( false !== strpos( $query, ',' ) ) {
			$parts = array_map( 'trim', explode( ',', $query ) );
			if ( count( $parts ) > 1 ) {
				$candidates[] = implode( ', ', array_slice( $parts, 1 ) );
				$candidates[] = end( $parts );
			}
		}

		$rows = array();
		foreach ( array_unique( $candidates ) as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}
			$url      = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . rawurlencode( $candidate );
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 8,
					'headers' => array(
						'User-Agent' => 'CalPlugin/' . CALPLUGIN_VERSION . ' (' . home_url( '/' ) . ')',
					),
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$found = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $found ) && ! empty( $found[0]['lat'] ) && ! empty( $found[0]['lon'] ) ) {
				$rows = $found;
				break;
			}
		}
		if ( empty( $rows[0]['lat'] ) || empty( $rows[0]['lon'] ) ) {
			return new WP_Error( 'calplugin_geocode', 'Location not found.', array( 'status' => 404 ) );
		}

		$result = array(
			'lat' => (float) $rows[0]['lat'],
			'lon' => (float) $rows[0]['lon'],
		);
		set_transient( $cache_key, $result, WEEK_IN_SECONDS );
		return rest_ensure_response( $result );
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
			'include_past' => ! empty( $settings['show_past'] ),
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
