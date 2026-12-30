<?php
/**
 * Event storage, queries, and calendar export.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event repository.
 */
class CalPlugin_Events {

	const POST_TYPE = 'calplugin_event';
	const TAXONOMY  = 'calplugin_type';

	/**
	 * Register the event post type and event type taxonomy.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Events', 'calplugin' ),
					'singular_name' => __( 'Event', 'calplugin' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'supports'            => array( 'title', 'editor', 'thumbnail' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);

		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Event types', 'calplugin' ),
					'singular_name' => __( 'Event type', 'calplugin' ),
				),
				'public'            => false,
				'show_ui'           => false,
				'show_admin_column' => false,
				'hierarchical'      => false,
				'rewrite'           => false,
			)
		);
	}

	/**
	 * Meta keys used by an event.
	 *
	 * @return array
	 */
	public static function meta_keys() {
		return array(
			'start',
			'end',
			'all_day',
			'location',
			'location_url',
			'link',
			'button_text',
			'color',
			'host',
			'tags',
			'repeat',
			'repeat_until',
			'lat',
			'lon',
			'address',
			'timezone',
			'video_url',
			'calendar',
		);
	}

	/**
	 * Read one meta value.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key Short key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get_meta( $post_id, $key, $default = '' ) {
		$value = get_post_meta( $post_id, '_calplugin_' . $key, true );
		if ( '' === $value || null === $value ) {
			return $default;
		}
		return $value;
	}

	/**
	 * Load an event for editing or display.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get_event( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$terms = get_the_terms( $post_id, self::TAXONOMY );
		$type  = null;
		if ( $terms && ! is_wp_error( $terms ) ) {
			$term  = $terms[0];
			$type  = array(
				'id'    => (int) $term->term_id,
				'name'  => $term->name,
				'slug'  => $term->slug,
				'color' => self::type_color( $term->term_id ),
			);
		}

		$image_id  = (int) get_post_thumbnail_id( $post_id );
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';
		$thumb_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		$color = CalPlugin_Plugin::sanitize_color( (string) self::get_meta( $post_id, 'color', '' ), '' );
		if ( '' === $color && $type ) {
			$color = $type['color'];
		}
		$calendar_id = (string) self::get_meta( $post_id, 'calendar', '' );
		if ( '' === $calendar_id ) {
			$calendar_id = CalPlugin_Calendars::default_id();
		}
		if ( '' === $color ) {
			$color = CalPlugin_Plugin::settings( $calendar_id )['accent_color'];
		}

		return array(
			'id'           => (int) $post_id,
			'calendar_id'  => $calendar_id,
			'title'        => $post->post_title,
			'description'  => $post->post_content,
			'status'       => $post->post_status,
			'start'        => (string) self::get_meta( $post_id, 'start' ),
			'end'          => (string) self::get_meta( $post_id, 'end' ),
			'all_day'      => (bool) (int) self::get_meta( $post_id, 'all_day', 0 ),
			'location'     => (string) self::get_meta( $post_id, 'location' ),
			'address'      => (string) self::get_meta( $post_id, 'address' ),
			'timezone'     => (string) self::get_meta( $post_id, 'timezone' ),
			'video_url'    => (string) self::get_meta( $post_id, 'video_url' ),
			'location_url' => (string) self::get_meta( $post_id, 'location_url' ),
			'link'         => (string) self::get_meta( $post_id, 'link' ),
			'button_text'  => (string) self::get_meta( $post_id, 'button_text' ),
			'color'        => $color,
			'custom_color' => (string) self::get_meta( $post_id, 'color' ),
			'host'         => (string) self::get_meta( $post_id, 'host' ),
			'tags'         => self::split_tags( (string) self::get_meta( $post_id, 'tags' ) ),
			'repeat'       => (string) self::get_meta( $post_id, 'repeat', 'none' ),
			'repeat_until' => (string) self::get_meta( $post_id, 'repeat_until' ),
			'type'         => $type,
			'image_id'     => $image_id,
			'image'        => $image_url ? $image_url : '',
			'thumb'        => $thumb_url ? $thumb_url : '',
			'lat'          => (string) self::get_meta( $post_id, 'lat' ),
			'lon'          => (string) self::get_meta( $post_id, 'lon' ),
		);
	}

	/**
	 * Split a comma-separated tag string.
	 *
	 * @param string $raw Raw tags.
	 * @return array
	 */
	public static function split_tags( $raw ) {
		$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Color stored on an event type.
	 *
	 * @param int $term_id Term ID.
	 * @return string
	 */
	public static function type_color( $term_id ) {
		$color = get_term_meta( $term_id, 'calplugin_color', true );
		return CalPlugin_Plugin::sanitize_color( (string) $color, '#0f6e6b' );
	}

	/**
	 * All event types.
	 *
	 * @return array
	 */
	public static function get_types() {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			$out[] = array(
				'id'    => (int) $term->term_id,
				'name'  => $term->name,
				'slug'  => $term->slug,
				'color' => self::type_color( $term->term_id ),
				'count' => (int) $term->count,
			);
		}
		return $out;
	}

	/**
	 * Query stored events.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function query_events( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'status'  => 'publish',
				'search'  => '',
				'order'   => 'ASC',
				'per_page'=> -1,
				'calendar'=> '',
			)
		);

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => $args['status'],
				'posts_per_page' => (int) $args['per_page'],
				's'              => $args['search'],
				'orderby'        => 'meta_value',
				'meta_key'       => '_calplugin_start',
				'order'          => 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC',
				'no_found_rows'  => true,
			)
		);

		$calendar = '' !== (string) $args['calendar'] ? CalPlugin_Calendars::resolve( $args['calendar'] ) : '';
		$events   = array();
		foreach ( $query->posts as $post ) {
			$event = self::get_event( $post->ID );
			if ( $event && $event['start'] ) {
				if ( '' !== $calendar && (string) $event['calendar_id'] !== (string) $calendar ) {
					continue;
				}
				$events[] = $event;
			}
		}
		return $events;
	}

	/**
	 * Public occurrences for the calendar, including simple repeats.
	 *
	 * @param array $args Optional range.
	 * @return array
	 */
	public static function public_occurrences( $args = array() ) {
		$calendar_id = isset( $args['calendar'] ) ? CalPlugin_Calendars::resolve( $args['calendar'] ) : CalPlugin_Calendars::default_id();
		$settings    = CalPlugin_Plugin::settings( $calendar_id );
		$events      = self::query_events(
			array(
				'status'   => 'publish',
				'calendar' => $calendar_id,
			)
		);
		$now      = current_time( 'timestamp' );
		$range_start = isset( $args['start'] ) ? strtotime( $args['start'] . ' 00:00:00' ) : strtotime( '-2 years', $now );
		$range_end   = isset( $args['end'] ) ? strtotime( $args['end'] . ' 23:59:59' ) : strtotime( '+3 years', $now );

		$out = array();
		foreach ( $events as $event ) {
			foreach ( self::expand_event( $event, $range_start, $range_end ) as $occurrence ) {
				$end_ts = strtotime( $occurrence['end'] ? $occurrence['end'] : $occurrence['start'] );
				if ( empty( $settings['show_past'] ) && $end_ts < $now && empty( $args['include_past'] ) ) {
					continue;
				}
				$out[] = self::public_payload( $occurrence );
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $a['start'], $b['start'] );
			}
		);

		if ( ! empty( $settings['show_past'] ) ) {
			$limit = max( 1, (int) $settings['past_limit'] );
			$past  = array();
			$future = array();
			foreach ( $out as $occurrence ) {
				$end_ts = strtotime( $occurrence['end'] ? $occurrence['end'] : $occurrence['start'] );
				if ( $end_ts < $now ) {
					$past[] = $occurrence;
				} else {
					$future[] = $occurrence;
				}
			}
			if ( count( $past ) > $limit ) {
				$past = array_slice( $past, -$limit );
			}
			$out = array_merge( $past, $future );
		}

		return $out;
	}

	/**
	 * Expand a repeating event inside a time range.
	 *
	 * @param array $event Event.
	 * @param int   $range_start Range start timestamp.
	 * @param int   $range_end Range end timestamp.
	 * @return array
	 */
	public static function expand_event( $event, $range_start, $range_end ) {
		$start_ts = strtotime( $event['start'] );
		$end_ts   = $event['end'] ? strtotime( $event['end'] ) : $start_ts;
		if ( ! $start_ts ) {
			return array();
		}
		$duration = max( 0, $end_ts - $start_ts );
		$repeat   = in_array( $event['repeat'], array( 'daily', 'weekly', 'monthly', 'yearly' ), true ) ? $event['repeat'] : 'none';

		if ( 'none' === $repeat ) {
			if ( $end_ts < $range_start || $start_ts > $range_end ) {
				return array();
			}
			$event['occurrence_id'] = (string) $event['id'];
			return array( $event );
		}

		$until = $event['repeat_until'] ? strtotime( $event['repeat_until'] . ' 23:59:59' ) : $range_end;
		$until = min( $until, $range_end );
		$cursor = $start_ts;
		$items  = array();
		$guard  = 0;

		while ( $cursor <= $until && $guard < 400 ) {
			$occ_end = $cursor + $duration;
			if ( $occ_end >= $range_start && $cursor <= $range_end ) {
				$copy                  = $event;
				$copy['start']         = wp_date( 'Y-m-d H:i:s', $cursor, wp_timezone() );
				$copy['end']           = wp_date( 'Y-m-d H:i:s', $occ_end, wp_timezone() );
				$copy['occurrence_id'] = $event['id'] . '-' . wp_date( 'Ymd', $cursor, wp_timezone() );
				$items[]               = $copy;
			}
			$guard++;
			if ( 'daily' === $repeat ) {
				$cursor = strtotime( '+1 day', $cursor );
			} elseif ( 'weekly' === $repeat ) {
				$cursor = strtotime( '+1 week', $cursor );
			} elseif ( 'yearly' === $repeat ) {
				$cursor = strtotime( '+1 year', $cursor );
			} else {
				$cursor = strtotime( '+1 month', $cursor );
			}
			if ( ! $cursor ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Shape an event for the public calendar.
	 *
	 * @param array $event Event.
	 * @return array
	 */
	public static function public_payload( $event ) {
		$calendar_id = isset( $event['calendar_id'] ) ? $event['calendar_id'] : CalPlugin_Calendars::default_id();
		$settings    = CalPlugin_Plugin::settings( $calendar_id );
		$button_text = $event['button_text'] ? $event['button_text'] : $settings['button_text'];
		$description = wp_kses_post( wpautop( $event['description'] ) );
		$words       = ( isset( $settings['excerpt_length'] ) && 'brief' === $settings['excerpt_length'] ) ? 16 : 36;
		$address     = isset( $event['address'] ) ? (string) $event['address'] : '';
		$place       = $event['location'];
		if ( $address && $place && false === stripos( $place, $address ) ) {
			$place_full = $place . ', ' . $address;
		} else {
			$place_full = $address ? $address : $place;
		}

		return array(
			'id'            => (int) $event['id'],
			'occurrenceId'  => isset( $event['occurrence_id'] ) ? $event['occurrence_id'] : (string) $event['id'],
			'title'         => $event['title'],
			'description'   => $description,
			'excerpt'       => wp_trim_words( wp_strip_all_tags( $event['description'] ), $words ),
			'start'         => $event['start'],
			'end'           => $event['end'],
			'startUtc'      => self::to_utc( $event['start'] ),
			'endUtc'        => self::to_utc( $event['end'] ? $event['end'] : $event['start'] ),
			'allDay'        => (bool) $event['all_day'],
			'location'      => $event['location'],
			'address'       => $address,
			'place'         => $place_full,
			'videoUrl'      => isset( $event['video_url'] ) ? $event['video_url'] : '',
			'timezone'      => isset( $event['timezone'] ) ? $event['timezone'] : '',
			'locationUrl'   => $event['location_url'],
			'link'          => $event['link'],
			'buttonText'    => $button_text,
			'color'         => $event['color'],
			'host'          => $event['host'],
			'tags'          => $event['tags'],
			'type'          => $event['type'],
			'image'         => $event['image'],
			'thumb'         => $event['thumb'],
			'lat'           => isset( $event['lat'] ) && '' !== $event['lat'] ? (float) $event['lat'] : null,
			'lon'           => isset( $event['lon'] ) && '' !== $event['lon'] ? (float) $event['lon'] : null,
			'icsUrl'        => self::ics_url( $event['id'], $event['start'] ),
		);
	}

	/**
	 * Convert a site-local datetime to UTC ISO-8601.
	 *
	 * @param string $local Local datetime.
	 * @return string
	 */
	public static function to_utc( $local ) {
		if ( ! $local ) {
			return '';
		}
		try {
			$dt = new DateTimeImmutable( $local, wp_timezone() );
			return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * ICS download URL for one occurrence.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start Occurrence start.
	 * @return string
	 */
	public static function ics_url( $event_id, $start ) {
		return add_query_arg(
			array(
				'calplugin_ics' => (int) $event_id,
				'start'         => $start,
			),
			home_url( '/' )
		);
	}

	/**
	 * Calendar id to store on an event.
	 *
	 * @param array $input Input.
	 * @param int   $post_id Existing ID or 0.
	 * @return string
	 */
	private static function calendar_for_save( $input, $post_id ) {
		if ( isset( $input['calendar_id'] ) && '' !== (string) $input['calendar_id'] ) {
			return CalPlugin_Calendars::resolve( $input['calendar_id'] );
		}
		if ( $post_id ) {
			$current = (string) self::get_meta( $post_id, 'calendar', '' );
			if ( '' !== $current ) {
				return CalPlugin_Calendars::resolve( $current );
			}
		}
		return CalPlugin_Calendars::default_id();
	}

	/**
	 * Save an event from sanitized input.
	 *
	 * @param array $input Input.
	 * @param int   $post_id Existing ID or 0.
	 * @return int|WP_Error
	 */
	public static function save_event( $input, $post_id = 0 ) {
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( '' === $title ) {
			return new WP_Error( 'calplugin_title', __( 'Enter an event title.', 'calplugin' ) );
		}

		$start_date = isset( $input['start_date'] ) ? sanitize_text_field( $input['start_date'] ) : '';
		$end_date   = isset( $input['end_date'] ) ? sanitize_text_field( $input['end_date'] ) : '';
		$start_time = isset( $input['start_time'] ) ? sanitize_text_field( $input['start_time'] ) : '';
		$end_time   = isset( $input['end_time'] ) ? sanitize_text_field( $input['end_time'] ) : '';
		$all_day    = ! empty( $input['all_day'] );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
			return new WP_Error( 'calplugin_start', __( 'Choose a start date.', 'calplugin' ) );
		}
		if ( '' === $end_date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
			$end_date = $start_date;
		}

		if ( $all_day ) {
			$start = $start_date . ' 00:00:00';
			$end   = $end_date . ' 23:59:59';
		} else {
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $start_time ) ) {
				$start_time = '09:00';
			}
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $end_time ) ) {
				$end_time = '10:00';
			}
			$start = $start_date . ' ' . $start_time . ':00';
			$end   = $end_date . ' ' . $end_time . ':00';
		}

		if ( strtotime( $end ) < strtotime( $start ) ) {
			return new WP_Error( 'calplugin_end', __( 'The end must be after the start.', 'calplugin' ) );
		}

		$status = ( isset( $input['status'] ) && 'draft' === $input['status'] ) ? 'draft' : 'publish';
		$postarr = array(
			'post_type'    => self::POST_TYPE,
			'post_title'   => $title,
			'post_content' => isset( $input['description'] ) ? wp_kses_post( $input['description'] ) : '',
			'post_status'  => $status,
		);

		if ( $post_id ) {
			$existing = get_post( $post_id );
			if ( ! $existing || self::POST_TYPE !== $existing->post_type ) {
				return new WP_Error( 'calplugin_missing', __( 'That event could not be found.', 'calplugin' ) );
			}
			$postarr['ID'] = $post_id;
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$post_id = (int) $result;
		$repeat  = isset( $input['repeat'] ) ? sanitize_key( $input['repeat'] ) : 'none';
		if ( ! in_array( $repeat, array( 'none', 'daily', 'weekly', 'monthly', 'yearly' ), true ) ) {
			$repeat = 'none';
		}
		$repeat_until = isset( $input['repeat_until'] ) ? sanitize_text_field( $input['repeat_until'] ) : '';
		if ( $repeat_until && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $repeat_until ) ) {
			$repeat_until = '';
		}

		$meta = array(
			'start'        => $start,
			'end'          => $end,
			'all_day'      => $all_day ? 1 : 0,
			'location'     => isset( $input['location'] ) ? sanitize_text_field( $input['location'] ) : '',
			'address'      => isset( $input['address'] ) ? sanitize_text_field( $input['address'] ) : '',
			'timezone'     => isset( $input['timezone'] ) ? sanitize_text_field( $input['timezone'] ) : '',
			'video_url'    => isset( $input['video_url'] ) ? esc_url_raw( $input['video_url'] ) : '',
			'location_url' => isset( $input['location_url'] ) ? esc_url_raw( $input['location_url'] ) : '',
			'link'         => isset( $input['link'] ) ? esc_url_raw( $input['link'] ) : '',
			'button_text'  => isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : '',
			'color'        => ( ! empty( $input['custom_color'] ) && isset( $input['color'] ) ) ? CalPlugin_Plugin::sanitize_color( $input['color'], '' ) : '',
			'host'         => isset( $input['host'] ) ? sanitize_text_field( $input['host'] ) : '',
			'tags'         => isset( $input['tags'] ) ? sanitize_text_field( $input['tags'] ) : '',
			'repeat'       => $repeat,
			'repeat_until' => $repeat_until,
			'calendar'     => self::calendar_for_save( $input, $post_id ),
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, '_calplugin_' . $key, $value );
		}

		$type_id = isset( $input['type_id'] ) ? (int) $input['type_id'] : 0;
		if ( $type_id ) {
			wp_set_object_terms( $post_id, array( $type_id ), self::TAXONOMY, false );
		} else {
			wp_set_object_terms( $post_id, array(), self::TAXONOMY, false );
		}

		$image_id = isset( $input['image_id'] ) ? (int) $input['image_id'] : 0;
		if ( $image_id && wp_attachment_is_image( $image_id ) ) {
			set_post_thumbnail( $post_id, $image_id );
		} else {
			delete_post_thumbnail( $post_id );
		}

		if ( ! empty( $meta['location'] ) ) {
			$venues = self::venues();
			$venue_id = sanitize_title( $meta['location'] );
			if ( ! isset( $venues[ $venue_id ] ) ) {
				$venues[ $venue_id ] = array(
					'name'    => $meta['location'],
					'address' => isset( $meta['address'] ) ? $meta['address'] : '',
				);
				update_option( 'calplugin_venues', $venues );
			}
		}
		if ( ! empty( $meta['host'] ) ) {
			$hosts = self::hosts();
			if ( ! in_array( $meta['host'], $hosts, true ) ) {
				$hosts[] = $meta['host'];
				update_option( 'calplugin_hosts', $hosts );
			}
		}

		return $post_id;
	}

	/**
	 * Duplicate an event as a draft copy.
	 *
	 * @param int $post_id Source ID.
	 * @return int|WP_Error
	 */
	public static function duplicate_event( $post_id ) {
		$event = self::get_event( $post_id );
		if ( ! $event ) {
			return new WP_Error( 'calplugin_missing', __( 'That event could not be found.', 'calplugin' ) );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_title'   => $event['title'] . ' ' . __( '(copy)', 'calplugin' ),
				'post_content' => $event['description'],
				'post_status'  => 'draft',
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		foreach ( self::meta_keys() as $key ) {
			update_post_meta( $new_id, '_calplugin_' . $key, self::get_meta( $post_id, $key, '' ) );
		}
		if ( $event['type'] ) {
			wp_set_object_terms( $new_id, array( (int) $event['type']['id'] ), self::TAXONOMY, false );
		}
		if ( $event['image_id'] ) {
			set_post_thumbnail( $new_id, $event['image_id'] );
		}
		return (int) $new_id;
	}

	/**
	 * Build an ICS document for one occurrence.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start Optional occurrence start.
	 * @return string|WP_Error
	 */
	public static function build_ics( $event_id, $start = '' ) {
		$event = self::get_event( $event_id );
		if ( ! $event || 'publish' !== $event['status'] ) {
			return new WP_Error( 'calplugin_missing', __( 'That event could not be found.', 'calplugin' ) );
		}

		$occ_start = $event['start'];
		$occ_end   = $event['end'];
		if ( $start ) {
			$start = sanitize_text_field( rawurldecode( $start ) );
			$range_start = strtotime( $start ) - DAY_IN_SECONDS;
			$range_end   = strtotime( $start ) + DAY_IN_SECONDS;
			foreach ( self::expand_event( $event, $range_start, $range_end ) as $occurrence ) {
				if ( $occurrence['start'] === $start || substr( $occurrence['start'], 0, 16 ) === substr( $start, 0, 16 ) ) {
					$occ_start = $occurrence['start'];
					$occ_end   = $occurrence['end'];
					break;
				}
			}
		}

		$stamp = gmdate( 'Ymd\THis\Z' );
		$uid   = 'calplugin-' . $event_id . '-' . preg_replace( '/[^0-9]/', '', $occ_start ) . '@' . wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//CalPlugin//Event Calendar//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:' . $uid,
			'DTSTAMP:' . $stamp,
		);

		if ( $event['all_day'] ) {
			$lines[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $occ_start ) );
			$end_day = strtotime( $occ_end . ' +1 day' );
			$lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( substr( $occ_end, 0, 10 ) . ' +1 day' ) );
			unset( $end_day );
		} else {
			$lines[] = 'DTSTART:' . self::ics_datetime( $occ_start );
			$lines[] = 'DTEND:' . self::ics_datetime( $occ_end ? $occ_end : $occ_start );
		}

		$lines[] = 'SUMMARY:' . self::ics_escape( $event['title'] );
		if ( $event['description'] ) {
			$lines[] = 'DESCRIPTION:' . self::ics_escape( wp_strip_all_tags( $event['description'] ) );
		}
		if ( $event['location'] ) {
			$lines[] = 'LOCATION:' . self::ics_escape( $event['location'] );
		}
		if ( $event['link'] ) {
			$lines[] = 'URL:' . self::ics_escape( $event['link'] );
		}
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Format a local datetime as UTC for ICS.
	 *
	 * @param string $local Local datetime.
	 * @return string
	 */
	private static function ics_datetime( $local ) {
		try {
			$dt = new DateTimeImmutable( $local, wp_timezone() );
			return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
		} catch ( Exception $e ) {
			return gmdate( 'Ymd\THis\Z' );
		}
	}

	/**
	 * Escape ICS text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function ics_escape( $text ) {
		$text = str_replace( array( '\\', ';', ',', "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '' ), $text );
		return $text;
	}

	/**
	 * Create sample types and events once.
	 */
	public static function maybe_seed() {
		if ( get_option( 'calplugin_seeded' ) ) {
			return;
		}

		$existing = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			update_option( 'calplugin_seeded', 1 );
			return;
		}

		$types = array(
			'Workshop' => '#0f6e6b',
			'Concert'  => '#b45309',
			'Class'    => '#1d4ed8',
			'Meetup'   => '#7c3aed',
			'Festival' => '#be123c',
		);
		$type_ids = array();
		foreach ( $types as $name => $color ) {
			$created = wp_insert_term( $name, self::TAXONOMY );
			if ( is_wp_error( $created ) ) {
				$term = get_term_by( 'name', $name, self::TAXONOMY );
				$term_id = $term ? (int) $term->term_id : 0;
			} else {
				$term_id = (int) $created['term_id'];
			}
			if ( $term_id ) {
				update_term_meta( $term_id, 'calplugin_color', $color );
				$type_ids[ $name ] = $term_id;
			}
		}

		$today = current_time( 'Y-m-d' );
		$day   = static function ( $offset ) use ( $today ) {
			$date = date_create_immutable( $today, wp_timezone() );
			if ( ! $date ) {
				return $today;
			}
			return $date->modify( ( $offset >= 0 ? '+' : '' ) . (int) $offset . ' days' )->format( 'Y-m-d' );
		};
		$samples = array(
			array(
				'title'       => 'Morning studio class',
				'description' => 'A small-group session covering the week’s practice. Bring a notebook; materials are provided.',
				'start_date'  => $today,
				'end_date'    => $today,
				'start_time'  => '09:30',
				'end_time'    => '10:30',
				'location'    => 'Studio 2, 18 Market Street',
				'host'        => 'CalPlugin Studio',
				'tags'        => 'beginner, studio',
				'type'        => 'Class',
				'link'        => 'https://example.com/register',
				'button_text' => 'Register',
				'repeat'      => 'none',
				'repeat_until'=> '',
			),
			array(
				'title'       => 'Neighborhood meetup',
				'description' => 'An informal evening for neighbors to share plans for the new year. Doors open fifteen minutes early. Bring a neighbor, a dish to share, and any ideas for the months ahead.',
				'start_date'  => $day( 1 ),
				'end_date'    => $day( 1 ),
				'start_time'  => '18:30',
				'end_time'    => '20:30',
				'location'    => 'Community hall, 4 River Road',
				'host'        => 'River Road Association',
				'tags'        => 'community',
				'type'        => 'Meetup',
				'link'        => 'https://example.com/meetup',
				'button_text' => 'Join',
			),
			array(
				'title'       => 'Winter lights concert',
				'description' => 'An evening program of seasonal music. Seating is unreserved.',
				'start_date'  => $day( 4 ),
				'end_date'    => $day( 4 ),
				'start_time'  => '19:00',
				'end_time'    => '21:00',
				'location'    => 'Assembly Rooms, 12 King Street',
				'host'        => 'City Ensemble',
				'tags'        => 'music, evening',
				'type'        => 'Concert',
				'link'        => 'https://example.com/tickets',
				'button_text' => 'Get tickets',
			),
			array(
				'title'       => 'Weekend poster workshop',
				'description' => 'Learn a simple print process and leave with a finished poster. All levels are welcome.',
				'start_date'  => $day( 6 ),
				'end_date'    => $day( 6 ),
				'start_time'  => '11:00',
				'end_time'    => '15:00',
				'location'    => 'Print room, 9 Chapel Lane',
				'host'        => 'Chapel Lane Press',
				'tags'        => 'workshop, print',
				'type'        => 'Workshop',
				'link'        => 'https://example.com/workshop',
				'button_text' => 'Book a place',
			),
			array(
				'title'       => 'Open studios weekend',
				'description' => 'Artists open their studios across the quarter. Drop in at any time during the weekend.',
				'start_date'  => $day( 10 ),
				'end_date'    => $day( 11 ),
				'all_day'     => 1,
				'location'    => 'Arts Quarter',
				'host'        => 'Arts Quarter',
				'tags'        => 'open studios',
				'type'        => 'Festival',
				'link'        => 'https://example.com/studios',
				'button_text' => 'See the map',
			),
			array(
				'title'       => 'Lunchtime talk: local history',
				'description' => 'A short talk on the streets around the market, followed by questions.',
				'start_date'  => $day( 13 ),
				'end_date'    => $day( 13 ),
				'start_time'  => '12:15',
				'end_time'    => '13:00',
				'location'    => 'Library gallery',
				'host'        => 'City Library',
				'tags'        => 'talk',
				'type'        => 'Meetup',
				'link'        => '',
				'button_text' => '',
			),
			array(
				'title'       => 'Evening choir rehearsal',
				'description' => 'Open rehearsal for returning singers. New members can watch from the gallery.',
				'start_date'  => $day( 3 ),
				'end_date'    => $day( 3 ),
				'start_time'  => '19:30',
				'end_time'    => '21:00',
				'location'    => 'St Anne’s Hall',
				'host'        => 'City Choir',
				'tags'        => 'music',
				'type'        => 'Class',
				'link'        => 'https://example.com/choir',
				'button_text' => 'Find out more',
			),
			array(
				'title'       => 'Year-end open house',
				'description' => 'A look back at the season, with light refreshments.',
				'start_date'  => $day( -8 ),
				'end_date'    => $day( -8 ),
				'start_time'  => '16:00',
				'end_time'    => '18:00',
				'location'    => 'Studio 2, 18 Market Street',
				'host'        => 'CalPlugin Studio',
				'tags'        => 'open house',
				'type'        => 'Meetup',
				'link'        => '',
			),
		);

		foreach ( $samples as $sample ) {
			$sample['type_id'] = isset( $type_ids[ $sample['type'] ] ) ? $type_ids[ $sample['type'] ] : 0;
			$sample['status']  = 'publish';
			$image_id          = self::attach_sample_image( $sample['title'] );
			if ( $image_id ) {
				$sample['image_id'] = $image_id;
			}
			self::save_event( $sample, 0 );
		}

		update_option( 'calplugin_seeded', 1 );
		update_option( 'calplugin_sample_art', 2 );
	}

	/**
	 * Replace old solid-color sample covers with the bundled illustrations.
	 */
	public static function maybe_refresh_sample_images() {
		if ( '6' === (string) get_option( 'calplugin_sample_art' ) ) {
			return;
		}
		if ( ! get_option( 'calplugin_seeded' ) ) {
			return;
		}

		$titles = array(
			'Morning studio class',
			'Neighborhood meetup',
			'Winter lights concert',
			'Weekend poster workshop',
			'Open studios weekend',
			'Lunchtime talk: local history',
			'Evening choir rehearsal',
			'Year-end open house',
			'Harbor lantern walk',
			'Spring makers fair',
			'Riverside sketch walk',
			'Late night jazz',
			'Family craft morning',
			'Poetry open mic',
			'Garden volunteer day',
		);

		foreach ( $titles as $title ) {
			$posts = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'title'          => $title,
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$image_id = self::attach_sample_image( $title );
			if ( $image_id ) {
				set_post_thumbnail( (int) $posts[0], $image_id );
			}
		}

		self::maybe_seed_more_samples();
		self::maybe_unrepeat_sample_class();
		update_option( 'calplugin_sample_art', 6 );
	}

	/**
	 * Give bundled sample venues map coordinates so the popup can show a map.
	 */
	public static function maybe_sample_coordinates() {
		if ( '2' === (string) get_option( 'calplugin_sample_geo' ) ) {
			return;
		}
		if ( ! get_option( 'calplugin_seeded' ) ) {
			return;
		}

		$places = array(
			'Community hall, 4 River Road'   => array( 51.4545, -2.5879 ),
			'St Anne’s Hall'                 => array( 51.4612, -2.6021 ),
			'Assembly Rooms, 12 King Street' => array( 51.4568, -2.5964 ),
			'Print room, 9 Chapel Lane'      => array( 51.4491, -2.5912 ),
			'Arts Quarter'                   => array( 51.4520, -2.5988 ),
			'Library gallery'                => array( 51.4584, -2.6045 ),
			'Studio 2, 18 Market Street'     => array( 51.4533, -2.5926 ),
			'Harbor steps'                   => array( 51.4476, -2.5991 ),
			'Market hall'                    => array( 51.4540, -2.5935 ),
			'Riverside path'                 => array( 51.4502, -2.6010 ),
			'Jazz cellar'                    => array( 51.4555, -2.5902 ),
			'Garden gate'                    => array( 51.4488, -2.6055 ),
		);

		$addresses = array(
			'Community hall, 4 River Road'   => '4 River Road, Bristol BS1 4TR',
			'St Anne’s Hall'                 => 'St Anne’s Hall, 22 Park Street, Bristol BS1 5JA',
			'Assembly Rooms, 12 King Street' => '12 King Street, Bristol BS1 4EF',
			'Print room, 9 Chapel Lane'      => '9 Chapel Lane, Bristol BS2 8AA',
			'Arts Quarter'                   => 'Arts Quarter, Bristol BS1 6QH',
			'Library gallery'                => 'Central Library, College Green, Bristol BS1 5TL',
			'Studio 2, 18 Market Street'     => '18 Market Street, Bristol BS1 3JX',
			'Harbor steps'                   => 'Harbor steps, Bristol BS1 4SB',
			'Market hall'                    => 'Market hall, Bristol BS1 3XD',
			'Riverside path'                 => 'Riverside path, Bristol BS1 5DB',
			'Jazz cellar'                    => 'Jazz cellar, Bristol BS1 4RW',
			'Garden gate'                    => 'Garden gate, Bristol BS8 1TH',
		);

		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $posts as $post_id ) {
			$location = (string) self::get_meta( (int) $post_id, 'location' );
			if ( isset( $places[ $location ] ) && '' === (string) self::get_meta( (int) $post_id, 'lat' ) ) {
				update_post_meta( (int) $post_id, '_calplugin_lat', (string) $places[ $location ][0] );
				update_post_meta( (int) $post_id, '_calplugin_lon', (string) $places[ $location ][1] );
			}
			if ( isset( $addresses[ $location ] ) && '' === (string) self::get_meta( (int) $post_id, 'address' ) ) {
				update_post_meta( (int) $post_id, '_calplugin_address', $addresses[ $location ] );
			}
		}

		update_option( 'calplugin_sample_geo', '2' );
	}

	/**
	 * Add extra sample events so list and grid pagination can be previewed.
	 */
	public static function maybe_seed_more_samples() {
		if ( '1' === (string) get_option( 'calplugin_sample_more' ) ) {
			return;
		}
		$today = current_time( 'Y-m-d' );
		$day   = static function ( $offset ) use ( $today ) {
			$date = date_create_immutable( $today, wp_timezone() );
			return $date ? $date->modify( ( $offset >= 0 ? '+' : '' ) . (int) $offset . ' days' )->format( 'Y-m-d' ) : $today;
		};
		$extra = array(
			array( 'Spring makers fair', 'Market hall', 'Festival', 15, '10:00', '16:00', 'spring-makers-fair' ),
			array( 'Riverside sketch walk', 'Riverside path', 'Workshop', 17, '14:00', '16:00', 'riverside-sketch-walk' ),
			array( 'Late night jazz', 'Jazz cellar', 'Concert', 18, '21:00', '23:00', 'late-night-jazz' ),
			array( 'Family craft morning', 'Studio 2, 18 Market Street', 'Class', 20, '10:00', '12:00', 'family-craft-morning' ),
			array( 'Poetry open mic', 'Library gallery', 'Meetup', 22, '19:00', '21:00', 'poetry-open-mic' ),
			array( 'Garden volunteer day', 'Garden gate', 'Meetup', 24, '09:00', '13:00', 'garden-volunteer-day' ),
			array( 'Harbor lantern walk', 'Harbor steps', 'Festival', 8, '18:00', '20:00', 'harbor-lantern-walk' ),
		);
		foreach ( $extra as $row ) {
			$existing = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'title'          => $row[0],
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( $existing ) {
				continue;
			}
			$term = get_term_by( 'name', $row[2], self::TAXONOMY );
			$input = array(
				'title'       => $row[0],
				'description' => 'A sample event with a longer note so the list can show two or three lines of the description before the visitor opens the event.',
				'start_date'  => $day( $row[3] ),
				'end_date'    => $day( $row[3] ),
				'start_time'  => $row[4],
				'end_time'    => $row[5],
				'location'    => $row[1],
				'host'        => 'CalPlugin Studio',
				'tags'        => 'sample',
				'type_id'     => $term ? (int) $term->term_id : 0,
				'status'      => 'publish',
				'link'        => 'https://example.com/events',
				'button_text' => 'Find out more',
			);
			$image_id = self::attach_sample_image( $row[0] );
			if ( $image_id ) {
				$input['image_id'] = $image_id;
			}
			self::save_event( $input, 0 );
		}
		update_option( 'calplugin_sample_more', '1' );
		delete_option( 'calplugin_sample_geo' );
	}

	/**
	 * Lengthen short sample descriptions so cards can show an excerpt and Show More.
	 */
	public static function maybe_lengthen_sample_copy() {
		if ( '2' === (string) get_option( 'calplugin_sample_copy' ) ) {
			return;
		}

		$copy = array(
			'Neighborhood meetup'            => 'An informal evening for neighbors to share plans for the new year. Doors open fifteen minutes early. Bring a neighbor, a dish to share, and any ideas for the months ahead.',
			'Evening choir rehearsal'        => 'Open rehearsal for returning singers. New members can watch from the gallery. Scores are provided, and the evening ends with tea in the hall.',
			'Winter lights concert'          => 'An evening program of seasonal music. Seating is unreserved. Arrive a little early if you would like a seat near the front of the hall.',
			'Weekend poster workshop'        => 'Learn a simple print process and leave with a finished poster. All levels are welcome. Aprons and ink are provided, and finished prints can dry overnight.',
			'Morning studio class'           => 'A small-group session covering the week’s practice. Bring a notebook; materials are provided. The class starts with a short warm-up and ends with questions.',
			'Harbor lantern walk'            => 'An evening walk to see the winter lanterns. Meet at the harbor steps, wear warm layers, and stay with the group until the walk returns to the start.',
			'Open studios weekend'           => 'Artists open their studios across the quarter. Drop in at any time during the weekend. A printed map is available at the first studio on the route.',
			'Lunchtime talk: local history'  => 'A short talk on the streets around the market, followed by questions. Seats are limited, so arrive a few minutes before the talk begins.',
			'Year-end open house'            => 'A look back at the season, with light refreshments. Visitors can see recent work and speak with the people who made it.',
			'Riverside sketch walk'          => 'A slow walk along the river with a sketchbook. Meet at the riverside steps, bring a pencil, and stay for the short drawing session at the end.',
			'Late night jazz'                => 'A late set in the small room behind the bar. Doors open at nine, seats are first come, and the last number ends before midnight.',
			'Family craft morning'           => 'A morning of simple crafts for children and the adults with them. Materials are on the tables, and finished pieces can dry until the afternoon.',
			'Poetry open mic'                => 'An open microphone for poems, short readings, and songs. Sign up at the door, and each reader has a few minutes on the small stage.',
			'Garden volunteer day'           => 'A morning of weeding, watering, and planting in the community beds. Gloves are provided, and the morning ends with tea by the shed.',
			'Spring makers fair'             => 'Local makers set out tables in the market hall. Visitors can watch demonstrations, ask questions, and take home a small piece.',
		);

		foreach ( $copy as $title => $description ) {
			$posts = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'title'          => $title,
					'posts_per_page' => 1,
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$current = wp_strip_all_tags( $posts[0]->post_content );
			if ( strlen( $current ) < 120 || false !== strpos( $current, 'A sample event for the public calendar' ) ) {
				wp_update_post(
					array(
						'ID'           => (int) $posts[0]->ID,
						'post_content' => $description,
					)
				);
			}
		}

		update_option( 'calplugin_sample_copy', '2' );
	}

	/**
	 * Copy a bundled sample illustration into the media library.
	 *
	 * @param string $title Event title.
	 * @return int Attachment ID or 0.
	 */
	public static function attach_sample_image( $title ) {
		$slug = sanitize_title( $title );
		$src  = CALPLUGIN_DIR . 'assets/samples/' . $slug . '.jpg';
		if ( ! file_exists( $src ) ) {
			$src = CALPLUGIN_DIR . 'assets/samples/' . $slug . '.png';
		}
		if ( ! file_exists( $src ) ) {
			$src = CALPLUGIN_DIR . 'assets/samples/default-cover.jpg';
		}
		if ( ! file_exists( $src ) ) {
			$src = CALPLUGIN_DIR . 'assets/samples/default-cover.png';
		}
		if ( ! file_exists( $src ) ) {
			return 0;
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return 0;
		}

		$ext      = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
		$filename = 'calplugin-sample-' . $slug . '-photo.' . ( $ext ? $ext : 'jpg' );
		$path     = trailingslashit( $upload['path'] ) . $filename;
		if ( ! copy( $src, $path ) ) {
			return 0;
		}

		$filetype   = wp_check_filetype( $filename, null );
		$attachment = array(
			'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/png',
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		$attach_id = wp_insert_attachment( $attachment, $path );
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attach_id, $path );
		wp_update_attachment_metadata( $attach_id, $metadata );

		return (int) $attach_id;
	}

	/**
	 * Stop the bundled studio class from repeating across the sample calendar.
	 */
	public static function maybe_unrepeat_sample_class() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'title'          => 'Morning studio class',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! $posts ) {
			return;
		}
		update_post_meta( (int) $posts[0], '_calplugin_repeat', 'none' );
		update_post_meta( (int) $posts[0], '_calplugin_repeat_until', '' );
	}

	/**
	 * Fill venue and host lists from events already stored.
	 */
	public static function maybe_seed_venue_host_lists() {
		if ( get_option( 'calplugin_venues' ) && get_option( 'calplugin_hosts' ) ) {
			return;
		}
		$venues = self::venues();
		$hosts  = self::hosts();
		$posts  = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $posts as $post_id ) {
			$location = (string) self::get_meta( (int) $post_id, 'location' );
			$address  = (string) self::get_meta( (int) $post_id, 'address' );
			$host     = (string) self::get_meta( (int) $post_id, 'host' );
			if ( $location ) {
				$id = sanitize_title( $location );
				if ( ! isset( $venues[ $id ] ) ) {
					$venues[ $id ] = array(
						'name'    => $location,
						'address' => $address,
					);
				}
			}
			if ( $host && ! in_array( $host, $hosts, true ) ) {
				$hosts[] = $host;
			}
		}
		update_option( 'calplugin_venues', $venues );
		update_option( 'calplugin_hosts', $hosts );
	}

	/**
	 * Saved venues.
	 *
	 * @return array
	 */
	public static function venues() {
		$saved = get_option( 'calplugin_venues', array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Saved host names.
	 *
	 * @return array
	 */
	public static function hosts() {
		$saved = get_option( 'calplugin_hosts', array() );
		return is_array( $saved ) ? array_values( $saved ) : array();
	}
}
