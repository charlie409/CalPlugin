<?php
/**
 * Import events from CSV, an ICS file, or a public calendar URL.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event importer.
 */
class CalPlugin_Import {

	/**
	 * Import a CSV document.
	 *
	 * @param string $csv CSV text.
	 * @param bool   $replace Replace existing events.
	 * @return int|WP_Error Number imported.
	 */
	public static function import_csv( $csv, $replace = false, $calendar_id = '' ) {
		$csv = (string) $csv;
		if ( '' === trim( $csv ) ) {
			return new WP_Error( 'calplugin_csv', __( 'The CSV file is empty.', 'calplugin' ) );
		}
		if ( 0 === strpos( $csv, "\xEF\xBB\xBF" ) ) {
			$csv = substr( $csv, 3 );
		}

		$delimiter = self::csv_delimiter( $csv );
		$handle    = fopen( 'php://temp', 'r+' );
		fwrite( $handle, $csv );
		rewind( $handle );
		$header = fgetcsv( $handle, 0, $delimiter );
		if ( ! $header ) {
			fclose( $handle );
			return new WP_Error( 'calplugin_csv', __( 'The CSV file has no header row.', 'calplugin' ) );
		}
		$map = array();
		foreach ( $header as $index => $label ) {
			$map[ self::normalize_header( $label ) ] = $index;
		}

		$calendar_id = CalPlugin_Calendars::resolve( $calendar_id );
		if ( $replace ) {
			self::delete_all_events( $calendar_id );
		}

		$count = 0;
		while ( ( $row = fgetcsv( $handle, 0, $delimiter ) ) !== false ) {
			if ( ! is_array( $row ) || self::row_empty( $row ) ) {
				continue;
			}
			$input = self::csv_row_to_event( $row, $map );
			if ( is_wp_error( $input ) ) {
				continue;
			}
			$input['calendar_id'] = $calendar_id;
			$saved = CalPlugin_Events::save_event( $input, 0 );
			if ( ! is_wp_error( $saved ) ) {
				$count++;
			}
			if ( $count >= 1000 ) {
				break;
			}
		}
		fclose( $handle );

		if ( ! $count ) {
			return new WP_Error( 'calplugin_csv', __( 'No events could be read from that CSV file.', 'calplugin' ) );
		}
		return $count;
	}

	/**
	 * Import an ICS document.
	 *
	 * @param string $ics ICS text.
	 * @param bool   $replace Replace existing events.
	 * @return int|WP_Error
	 */
	public static function import_ics( $ics, $replace = false, $calendar_id = '' ) {
		$events = self::parse_ics( $ics );
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		$calendar_id = CalPlugin_Calendars::resolve( $calendar_id );
		if ( $replace ) {
			self::delete_all_events( $calendar_id );
		}
		$count = 0;
		foreach ( $events as $input ) {
			$input['calendar_id'] = $calendar_id;
			$saved = CalPlugin_Events::save_event( $input, 0 );
			if ( ! is_wp_error( $saved ) ) {
				$count++;
			}
			if ( $count >= 1000 ) {
				break;
			}
		}
		if ( ! $count ) {
			return new WP_Error( 'calplugin_ics', __( 'No events could be read from that calendar file.', 'calplugin' ) );
		}
		return $count;
	}

	/**
	 * Fetch a public ICS or Google Calendar URL and import it.
	 *
	 * @param string $url Calendar URL.
	 * @param bool   $replace Replace existing events.
	 * @return int|WP_Error
	 */
	public static function import_url( $url, $replace = false, $calendar_id = '' ) {
		$url = self::normalize_calendar_url( $url );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'headers'     => array(
					'Accept' => 'text/calendar, text/plain, */*',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 || '' === trim( $body ) ) {
			return new WP_Error( 'calplugin_url', __( 'That calendar URL could not be downloaded.', 'calplugin' ) );
		}
		return self::import_ics( $body, $replace, $calendar_id );
	}

	/**
	 * Turn a Google Calendar page or webcal link into an ICS URL.
	 *
	 * @param string $url Raw URL.
	 * @return string|WP_Error
	 */
	public static function normalize_calendar_url( $url ) {
		$url = trim( (string) $url );
		if ( 0 === strpos( $url, 'webcal://' ) ) {
			$url = 'https://' . substr( $url, 9 );
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return new WP_Error( 'calplugin_url', __( 'Enter a calendar URL that starts with https.', 'calplugin' ) );
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host || self::host_is_private( $host ) ) {
			return new WP_Error( 'calplugin_url', __( 'That calendar URL is not allowed.', 'calplugin' ) );
		}
		if ( preg_match( '#calendar\.google\.com/calendar/(?:u/\d+/)?embed\?.*src=([^&]+)#i', $url, $match ) ) {
			$calendar_id = rawurldecode( $match[1] );
			$url         = 'https://calendar.google.com/calendar/ical/' . rawurlencode( $calendar_id ) . '/public/basic.ics';
		} elseif ( preg_match( '#calendar\.google\.com/calendar/ical/([^/]+)/#i', $url, $match ) && false === strpos( $url, '.ics' ) ) {
			$url = 'https://calendar.google.com/calendar/ical/' . $match[1] . '/public/basic.ics';
		}
		return esc_url_raw( $url );
	}

	/**
	 * Parse VEVENT blocks.
	 *
	 * @param string $ics ICS text.
	 * @return array|WP_Error
	 */
	public static function parse_ics( $ics ) {
		$ics = str_replace( array( "\r\n", "\r" ), "\n", (string) $ics );
		$ics = preg_replace( "/\n[ \t]/", '', $ics );
		if ( false === stripos( $ics, 'BEGIN:VEVENT' ) ) {
			return new WP_Error( 'calplugin_ics', __( 'That file does not contain calendar events.', 'calplugin' ) );
		}
		$blocks = preg_split( '/BEGIN:VEVENT/i', $ics );
		array_shift( $blocks );
		$events = array();
		foreach ( $blocks as $block ) {
			$end = stripos( $block, 'END:VEVENT' );
			if ( false !== $end ) {
				$block = substr( $block, 0, $end );
			}
			$fields = array();
			foreach ( explode( "\n", $block ) as $line ) {
				$line = trim( $line );
				if ( '' === $line || false === strpos( $line, ':' ) ) {
					continue;
				}
				list( $raw_key, $value ) = explode( ':', $line, 2 );
				$key = strtoupper( preg_replace( '/;.*$/', '', $raw_key ) );
				$fields[ $key ] = array(
					'value' => self::ics_unescape( $value ),
					'raw'   => $raw_key,
				);
			}
			if ( empty( $fields['SUMMARY']['value'] ) || empty( $fields['DTSTART']['value'] ) ) {
				continue;
			}
			$start = self::ics_datetime( $fields['DTSTART'] );
			$end   = ! empty( $fields['DTEND'] ) ? self::ics_datetime( $fields['DTEND'] ) : $start;
			if ( ! $start ) {
				continue;
			}
			$all_day = ! empty( $fields['DTSTART']['raw'] ) && false !== stripos( $fields['DTSTART']['raw'], 'VALUE=DATE' );
			if ( $all_day && $end ) {
				$end_day = date_create_immutable( substr( $end['date'], 0, 10 ) );
				if ( $end_day ) {
					$end['date'] = $end_day->modify( '-1 day' )->format( 'Y-m-d' );
					$end['time'] = '23:59';
				}
			}
			$location = isset( $fields['LOCATION']['value'] ) ? $fields['LOCATION']['value'] : '';
			$events[] = array(
				'title'       => $fields['SUMMARY']['value'],
				'description' => isset( $fields['DESCRIPTION']['value'] ) ? $fields['DESCRIPTION']['value'] : '',
				'start_date'  => $start['date'],
				'start_time'  => $start['time'],
				'end_date'    => $end ? $end['date'] : $start['date'],
				'end_time'    => $end ? $end['time'] : $start['time'],
				'all_day'     => $all_day ? 1 : 0,
				'location'    => $location,
				'address'     => $location,
				'link'        => isset( $fields['URL']['value'] ) ? $fields['URL']['value'] : '',
				'status'      => 'publish',
			);
		}
		return $events;
	}

	/**
	 * Delete stored events before a replacing import.
	 */
	public static function delete_all_events( $calendar_id = '' ) {
		$ids = get_posts(
			array(
				'post_type'      => CalPlugin_Events::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$calendar_id = '' !== (string) $calendar_id ? CalPlugin_Calendars::resolve( $calendar_id ) : '';
		$default     = CalPlugin_Calendars::default_id();
		foreach ( $ids as $id ) {
			if ( '' !== $calendar_id ) {
				$assigned = (string) get_post_meta( $id, '_calplugin_calendar', true );
				if ( '' === $assigned ) {
					$assigned = $default;
				}
				if ( $assigned !== $calendar_id ) {
					continue;
				}
			}
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * Guess the CSV delimiter.
	 *
	 * @param string $csv CSV text.
	 * @return string
	 */
	private static function csv_delimiter( $csv ) {
		$line = strtok( $csv, "\n" );
		$counts = array(
			','  => substr_count( (string) $line, ',' ),
			';'  => substr_count( (string) $line, ';' ),
			"\t" => substr_count( (string) $line, "\t" ),
		);
		arsort( $counts );
		$best = key( $counts );
		return $counts[ $best ] > 0 ? $best : ',';
	}

	/**
	 * Normalize a header label.
	 *
	 * @param string $label Header.
	 * @return string
	 */
	private static function normalize_header( $label ) {
		$label = strtolower( trim( (string) $label ) );
		$label = preg_replace( '/[^a-z0-9]+/', ' ', $label );
		return trim( $label );
	}

	/**
	 * Read a mapped CSV value.
	 *
	 * @param array  $row Row.
	 * @param array  $map Header map.
	 * @param array  $keys Possible headers.
	 * @return string
	 */
	private static function csv_value( $row, $map, $keys ) {
		foreach ( $keys as $key ) {
			$key = self::normalize_header( $key );
			if ( isset( $map[ $key ] ) && isset( $row[ $map[ $key ] ] ) ) {
				return trim( (string) $row[ $map[ $key ] ] );
			}
		}
		return '';
	}

	/**
	 * Convert one CSV row into save_event input.
	 *
	 * @param array $row Row.
	 * @param array $map Header map.
	 * @return array|WP_Error
	 */
	private static function csv_row_to_event( $row, $map ) {
		$title = self::csv_value( $row, $map, array( 'title', 'event name', 'event', 'name', 'summary' ) );
		if ( '' === $title ) {
			return new WP_Error( 'calplugin_csv', 'missing title' );
		}
		$start = self::split_datetime( self::csv_value( $row, $map, array( 'start', 'start date and time', 'start date', 'dtstart' ) ) );
		$end   = self::split_datetime( self::csv_value( $row, $map, array( 'end', 'end date and time', 'end date', 'dtend' ) ) );
		if ( ! $start ) {
			$start_date = self::csv_value( $row, $map, array( 'start date' ) );
			$start_time = self::csv_value( $row, $map, array( 'start time' ) );
			$start      = self::split_datetime( trim( $start_date . ' ' . $start_time ) );
		}
		if ( ! $end ) {
			$end_date = self::csv_value( $row, $map, array( 'end date' ) );
			$end_time = self::csv_value( $row, $map, array( 'end time' ) );
			$end      = self::split_datetime( trim( $end_date . ' ' . $end_time ) );
		}
		if ( ! $start ) {
			return new WP_Error( 'calplugin_csv', 'missing start' );
		}
		if ( ! $end ) {
			$end = $start;
		}
		$all_day_raw = strtolower( self::csv_value( $row, $map, array( 'all day', 'all day event yes no', 'all_day' ) ) );
		$all_day     = in_array( $all_day_raw, array( '1', 'yes', 'true', 'y' ), true );
		$venue       = self::csv_value( $row, $map, array( 'venue', 'venue name', 'location' ) );
		$address     = self::csv_value( $row, $map, array( 'address', 'venue address', 'full address' ) );
		$type_name   = self::csv_value( $row, $map, array( 'type', 'event type', 'event type name', 'category' ) );
		$type_id     = 0;
		if ( $type_name ) {
			$term = get_term_by( 'name', $type_name, CalPlugin_Events::TAXONOMY );
			if ( $term && ! is_wp_error( $term ) ) {
				$type_id = (int) $term->term_id;
			} else {
				$created = wp_insert_term( $type_name, CalPlugin_Events::TAXONOMY );
				if ( ! is_wp_error( $created ) ) {
					$type_id = (int) $created['term_id'];
					$color   = self::csv_value( $row, $map, array( 'event type color', 'type color' ) );
					if ( $color ) {
						update_term_meta( $type_id, 'calplugin_color', CalPlugin_Plugin::sanitize_color( $color ) );
					}
				}
			}
		}
		$repeat_raw = strtolower( self::csv_value( $row, $map, array( 'repeat', 'repeat period' ) ) );
		$repeat     = 'none';
		if ( false !== strpos( $repeat_raw, 'day' ) || 'daily' === $repeat_raw ) {
			$repeat = 'daily';
		} elseif ( false !== strpos( $repeat_raw, 'week' ) || 'weekly' === $repeat_raw || 'weeklyon' === $repeat_raw ) {
			$repeat = 'weekly';
		} elseif ( false !== strpos( $repeat_raw, 'month' ) || 'monthly' === $repeat_raw ) {
			$repeat = 'monthly';
		} elseif ( false !== strpos( $repeat_raw, 'year' ) || false !== strpos( $repeat_raw, 'annual' ) ) {
			$repeat = 'yearly';
		}
		$hidden = strtolower( self::csv_value( $row, $map, array( 'hidden', 'is hidden yes no', 'status' ) ) );

		return array(
			'title'        => $title,
			'description'  => self::csv_value( $row, $map, array( 'description', 'details' ) ),
			'start_date'   => $start['date'],
			'start_time'   => $start['time'],
			'end_date'     => $end['date'],
			'end_time'     => $end['time'],
			'all_day'      => $all_day ? 1 : 0,
			'location'     => $venue,
			'address'      => $address,
			'location_url' => self::csv_value( $row, $map, array( 'venue website', 'location url', 'location_url' ) ),
			'host'         => self::csv_value( $row, $map, array( 'host', 'host name', 'organizer' ) ),
			'tags'         => str_replace( ';', ',', self::csv_value( $row, $map, array( 'tags' ) ) ),
			'type_id'      => $type_id,
			'link'         => self::csv_value( $row, $map, array( 'link', 'url', 'button link' ) ),
			'button_text'  => self::csv_value( $row, $map, array( 'button', 'button text' ) ),
			'timezone'     => self::csv_value( $row, $map, array( 'timezone', 'time zone' ) ),
			'video_url'    => self::csv_value( $row, $map, array( 'video', 'video url' ) ),
			'repeat'       => $repeat,
			'repeat_until' => self::csv_value( $row, $map, array( 'repeat until', 'repeat ends date' ) ),
			'status'       => in_array( $hidden, array( '1', 'yes', 'draft', 'hidden' ), true ) ? 'draft' : 'publish',
			'custom_color' => self::csv_value( $row, $map, array( 'color', 'custom event color' ) ) ? 1 : 0,
			'color'        => self::csv_value( $row, $map, array( 'color', 'custom event color' ) ),
		);
	}

	/**
	 * Split a date or datetime string.
	 *
	 * @param string $value Raw value.
	 * @return array|null
	 */
	private static function split_datetime( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$ts = strtotime( $value );
		if ( ! $ts ) {
			return null;
		}
		return array(
			'date' => wp_date( 'Y-m-d', $ts ),
			'time' => wp_date( 'H:i', $ts ),
		);
	}

	/**
	 * Parse an ICS date value.
	 *
	 * @param array $field Field.
	 * @return array|null
	 */
	private static function ics_datetime( $field ) {
		$value = preg_replace( '/[^0-9TZ]/', '', (string) $field['value'] );
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $match ) ) {
			return array(
				'date' => $match[1] . '-' . $match[2] . '-' . $match[3],
				'time' => '00:00',
			);
		}
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z)?$/', $value, $match ) ) {
			$stamp = $match[1] . '-' . $match[2] . '-' . $match[3] . ' ' . $match[4] . ':' . $match[5] . ':00';
			try {
				$zone = ! empty( $match[7] ) ? new DateTimeZone( 'UTC' ) : wp_timezone();
				$dt   = new DateTimeImmutable( $stamp, $zone );
				$dt   = $dt->setTimezone( wp_timezone() );
				return array(
					'date' => $dt->format( 'Y-m-d' ),
					'time' => $dt->format( 'H:i' ),
				);
			} catch ( Exception $e ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Unescape ICS text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function ics_unescape( $text ) {
		return str_replace( array( '\n', '\N', '\,', '\;', '\\\\' ), array( "\n", "\n", ',', ';', '\\' ), $text );
	}

	/**
	 * Whether a CSV row is empty.
	 *
	 * @param array $row Row.
	 * @return bool
	 */
	private static function row_empty( $row ) {
		foreach ( $row as $cell ) {
			if ( '' !== trim( (string) $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Block local and private hosts.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function host_is_private( $host ) {
		$host = strtolower( $host );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		return ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}
}
