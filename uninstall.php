<?php
/**
 * Uninstall handler for Starlight Events.
 *
 * Removes plugin options, cached transients, and scheduled cron hooks
 * when the plugin is deleted from WordPress.
 *
 * @package Starlight_Events
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'se_settings' );
delete_option( 'se_event_meta' );
delete_option( 'se_local_events' );
delete_transient( 'se_ics_parsed_cache_v3' );
wp_clear_scheduled_hook( 'se_cron_sync' );
