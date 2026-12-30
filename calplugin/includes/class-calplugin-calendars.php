<?php
/**
 * Multiple calendars, each with its own events and display settings.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calendar registry.
 */
class CalPlugin_Calendars {

	const OPTION         = 'calplugin_calendars';
	const DEFAULT_OPTION = 'calplugin_default_calendar';
	const NEXT_OPTION    = 'calplugin_next_calendar';

	/**
	 * Create the default calendar from the existing settings and events.
	 */
	public static function maybe_migrate() {
		$calendars = get_option( self::OPTION, null );
		if ( is_array( $calendars ) && $calendars ) {
			self::stamp_unassigned_events();
			return;
		}

		$settings = get_option( 'calplugin_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings = array_merge( CalPlugin_Plugin::default_settings(), $settings );
		$name     = $settings['widget_title'] ? $settings['widget_title'] : __( 'Main calendar', 'calplugin' );

		update_option(
			self::OPTION,
			array(
				'1' => array(
					'id'       => '1',
					'name'     => $name,
					'settings' => $settings,
				),
			)
		);
		update_option( self::DEFAULT_OPTION, '1' );
		update_option( self::NEXT_OPTION, 2 );
		self::stamp_unassigned_events();
	}

	/**
	 * Assign events that have no calendar to the default calendar.
	 */
	public static function stamp_unassigned_events() {
		$default = self::default_id();
		$ids     = get_posts(
			array(
				'post_type'      => CalPlugin_Events::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $post_id ) {
			$current = (string) get_post_meta( $post_id, '_calplugin_calendar', true );
			if ( '' === $current ) {
				update_post_meta( $post_id, '_calplugin_calendar', $default );
			}
		}
	}

	/**
	 * All calendars, keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		self::maybe_migrate();
		$calendars = get_option( self::OPTION, array() );
		return is_array( $calendars ) ? $calendars : array();
	}

	/**
	 * Default calendar id.
	 *
	 * @return string
	 */
	public static function default_id() {
		$id = (string) get_option( self::DEFAULT_OPTION, '1' );
		return '' !== $id ? $id : '1';
	}

	/**
	 * Resolve a requested id to an existing calendar.
	 *
	 * @param string $id Requested id.
	 * @return string
	 */
	public static function resolve( $id ) {
		$id        = preg_replace( '/\D+/', '', (string) $id );
		$calendars = self::all();
		if ( '' !== $id && isset( $calendars[ $id ] ) ) {
			return $id;
		}
		return self::default_id();
	}

	/**
	 * One calendar record.
	 *
	 * @param string $id Calendar id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$calendars = self::all();
		$id        = self::resolve( $id );
		return isset( $calendars[ $id ] ) ? $calendars[ $id ] : null;
	}

	/**
	 * Display settings for one calendar.
	 *
	 * @param string $id Calendar id.
	 * @return array
	 */
	public static function settings( $id = '' ) {
		$calendar = self::get( $id );
		$saved    = ( $calendar && isset( $calendar['settings'] ) && is_array( $calendar['settings'] ) ) ? $calendar['settings'] : array();
		return array_merge( CalPlugin_Plugin::default_settings(), $saved );
	}

	/**
	 * Save display settings for one calendar.
	 *
	 * @param string $id Calendar id.
	 * @param array  $settings Settings.
	 */
	public static function save_settings( $id, $settings ) {
		$id        = self::resolve( $id );
		$calendars = self::all();
		if ( ! isset( $calendars[ $id ] ) ) {
			return;
		}
		$calendars[ $id ]['settings'] = $settings;
		update_option( self::OPTION, $calendars );
		if ( $id === self::default_id() ) {
			update_option( 'calplugin_settings', $settings );
		}
	}

	/**
	 * Create a calendar.
	 *
	 * @param string $name Calendar name.
	 * @return string Calendar id.
	 */
	public static function create( $name ) {
		self::maybe_migrate();
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			$name = __( 'New calendar', 'calplugin' );
		}
		$next = max( 2, (int) get_option( self::NEXT_OPTION, 2 ) );
		$id   = (string) $next;
		$calendars = self::all();
		while ( isset( $calendars[ $id ] ) ) {
			$next++;
			$id = (string) $next;
		}

		$settings                 = self::settings( self::default_id() );
		$settings['widget_title'] = $name;
		$calendars[ $id ]         = array(
			'id'       => $id,
			'name'     => $name,
			'settings' => $settings,
		);
		update_option( self::OPTION, $calendars );
		update_option( self::NEXT_OPTION, $next + 1 );
		return $id;
	}

	/**
	 * Rename a calendar.
	 *
	 * @param string $id Calendar id.
	 * @param string $name New name.
	 */
	public static function rename( $id, $name ) {
		$id        = self::resolve( $id );
		$name      = sanitize_text_field( $name );
		$calendars = self::all();
		if ( '' === $name || ! isset( $calendars[ $id ] ) ) {
			return;
		}
		$calendars[ $id ]['name'] = $name;
		update_option( self::OPTION, $calendars );
	}

	/**
	 * Delete a calendar and move its events to the default calendar.
	 *
	 * @param string $id Calendar id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$id = preg_replace( '/\D+/', '', (string) $id );
		if ( '' === $id || $id === self::default_id() ) {
			return false;
		}
		$calendars = self::all();
		if ( ! isset( $calendars[ $id ] ) ) {
			return false;
		}

		$default = self::default_id();
		$events  = get_posts(
			array(
				'post_type'      => CalPlugin_Events::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_calplugin_calendar',
				'meta_value'     => $id,
			)
		);
		foreach ( $events as $post_id ) {
			update_post_meta( $post_id, '_calplugin_calendar', $default );
		}

		unset( $calendars[ $id ] );
		update_option( self::OPTION, $calendars );
		return true;
	}

	/**
	 * Shortcode for a calendar.
	 *
	 * @param string $id Calendar id.
	 * @return string
	 */
	public static function shortcode( $id ) {
		$id = self::resolve( $id );
		if ( $id === self::default_id() ) {
			return '[calplugin]';
		}
		return '[calplugin id="' . $id . '"]';
	}
}
