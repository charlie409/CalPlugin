<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package CalPlugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$calplugin_events = get_posts(
	array(
		'post_type'      => 'calplugin_event',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);

foreach ( $calplugin_events as $calplugin_event_id ) {
	wp_delete_post( (int) $calplugin_event_id, true );
}

$calplugin_terms = get_terms(
	array(
		'taxonomy'   => 'calplugin_type',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);

if ( ! is_wp_error( $calplugin_terms ) ) {
	foreach ( $calplugin_terms as $calplugin_term_id ) {
		wp_delete_term( (int) $calplugin_term_id, 'calplugin_type' );
	}
}

delete_option( 'calplugin_settings' );
delete_option( 'calplugin_calendars' );
delete_option( 'calplugin_default_calendar' );
delete_option( 'calplugin_next_calendar' );
delete_option( 'calplugin_seeded' );
delete_option( 'calplugin_version' );
delete_option( 'calplugin_public_defaults' );
delete_option( 'calplugin_sample_art' );
delete_option( 'calplugin_sample_geo' );
delete_option( 'calplugin_sample_copy' );
delete_option( 'calplugin_sample_more' );
delete_option( 'calplugin_venues' );
delete_option( 'calplugin_hosts' );
