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
delete_transient( 'se_ics_parsed_cache_v4' );
delete_transient( 'se_ics_parsed_cache_v5' );
delete_transient( 'se_ics_parsed_cache_v6' );
delete_site_transient( 'se_github_latest_release' );
wp_clear_scheduled_hook( 'se_cron_sync' );
wp_clear_scheduled_hook( 'se_cron_refresh_event' );
