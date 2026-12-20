<?php
/**
 * Plugin Name:       Starlight Events
 * Plugin URI:        https://github.com/remarkablepc/Starlight-Events
 * Description:       Lightweight Google Calendar (.ics) events plugin with 1-click Starred highlights, Media Library image attachments, smart recurring-date grouping, expandable inline details, gradient theming, and Live Preview.
 * Version:           1.9.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            RemarkablePC
 * Author URI:        https://remarkablepc.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.0.html
 * Text Domain:       starlight-events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SE_VERSION', '1.9.1' );
define( 'SE_PLUGIN_FILE', __FILE__ );
define( 'SE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SE_OPTION_SETTINGS', 'se_settings' );
define( 'SE_OPTION_META', 'se_event_meta' );
define( 'SE_OPTION_LOCAL', 'se_local_events' );
define( 'SE_CACHE_KEY', 'se_ics_parsed_cache_v6' );

/**
 * Default plugin settings.
 *
 * @return array<string, mixed>
 */
function se_get_default_settings() {
	return array(
		'calendar_url'    => '',
		'cache_minutes'   => 30,
		'display_timezone' => 'feed',
		'layout'          => 'list',
		'full_layout'     => 'showcase',
		'limit'           => 0,
		'full_limit'      => 25,
		'pagination'      => 'none',
		'full_pagination' => 'none',
		'window'          => 'rolling',
		'rolling_days'    => 30,
		'window_extend'   => 'end_of_month',
		'recurring'       => 'smart',
		'merge_same_title'=> 1,
		'show_image'      => 1,
		'show_date'       => 1,
		'show_time'       => 1,
		'show_location'   => 0,
		'show_excerpt'    => 0,
		'click_mode'      => 'expand',
		'more_text'       => 'Add to Google Calendar',
		'ical_text'       => 'Add to iCal Calendar',
		'calendar_links'  => 'none',
		'placeholder_image' => 1,
		'placeholder_theme' => 'match',
		'fallback_image'  => '',
		'empty_text'      => '',
		'view_all_url'       => '',
		'view_all_text'      => 'View Full Calendar',
		'full_view_all_url'  => '',
		'full_view_all_text' => 'View Google Calendar',
		'powerfield_tpl'  => '',
		'accent_color'    => '#8c2318',
		'bg_color'        => '#ffffff',
		'text_color'      => '#1e293b',
		'border_radius'   => '10px',
		'gap'             => '14px',
		'container_bg'            => 'none',
		'bg_preset'               => 'holiday',
		'container_bg_image'      => '',
		'container_bg_pos'        => 'center',
		'container_image_opacity' => 100,
		'container_overlay'       => 45,
		'card_opacity'            => 100,
		'card_shadow'             => 'soft',
		'grad_start'              => '#9b2c1a',
		'grad_end'                => '#182b24',
		'grad_angle'              => 155,
		'container_pad'           => '20px',
		'custom_css'              => '',
		'min_events'              => 4,
		'width'                   => '100%',
		'height'                  => '420px',
		'scroll'                  => 0,
		'show_search'             => 0,
		'show_calendar_filter'    => 0,
		'show_tax_filters'        => 0,
		'calendar'                => '',
		'header'                  => '',
		'subheader'               => '',
		'month_headers'           => 0,
		'month_header_tpl'        => '{month} {year}',
		'accent_override'         => '',
		'full_recurring'          => 'smart',
		'full_merge_same_title'   => 1,
		'full_show_image'         => 1,
		'full_show_date'          => 1,
		'full_show_time'          => 1,
		'full_show_location'      => 0,
		'full_show_excerpt'       => 0,
		'full_click_mode'         => 'expand',
		'full_container_bg'       => 'none',
		'full_calendar_links'     => 'both',
		'full_placeholder_image'  => 1,
		'full_width'              => '100%',
		'full_height'             => '420px',
		'full_scroll'             => 0,
		'full_show_search'        => 0,
		'full_show_calendar_filter' => 0,
		'full_show_tax_filters'   => 0,
		'full_calendar'           => '',
		'full_header'             => '',
		'full_subheader'          => '',
		'full_month_headers'      => 0,
		'full_month_header_tpl'   => '{month} {year}',
		'full_accent_override'    => '',
		'saved_categories'        => array(),
		'saved_tags'              => array(),
		'default_calendar_links'    => 1,
		'calendar_exclude_keywords' => '',
		'event_exclude_rules'       => '',
	);
}

/**
 * Get merged plugin settings.
 *
 * @return array<string, mixed>
 */
function se_get_settings() {
	$saved = get_option( SE_OPTION_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, se_get_default_settings() );
}

/**
 * Resolve the DateTimeZone used for displaying event dates and times.
 *
 * Defaults to the calendar feed's own timezone (X-WR-TIMEZONE) so feeds from
 * Google Calendar render in their native local time even if WordPress is left on UTC.
 *
 * @param string $preferred_tz Optional feed/occurrence timezone identifier.
 * @return DateTimeZone
 */
function se_get_display_timezone( $preferred_tz = '' ) {
	$settings = se_get_settings();
	$mode     = trim( (string) ( $settings['display_timezone'] ?? 'feed' ) );

	if ( 'wp' === $mode ) {
		return wp_timezone();
	}

	if ( '' === $mode || 'feed' === $mode ) {
		$candidate = trim( (string) $preferred_tz );
		if ( '' === $candidate && function_exists( 'get_transient' ) ) {
			$cached = get_transient( SE_CACHE_KEY );
			if ( is_array( $cached ) && ! empty( $cached['feed_timezone'] ) ) {
				$candidate = trim( (string) $cached['feed_timezone'] );
			}
		}
		if ( '' !== $candidate ) {
			try {
				return new DateTimeZone( $candidate );
			} catch ( Exception $e ) {
				// Fall back to WordPress site timezone below.
			}
		}
		return wp_timezone();
	}

	try {
		return new DateTimeZone( $mode );
	} catch ( Exception $e ) {
		return wp_timezone();
	}
}

/**
 * Sanitize and prune per-date instance overrides older than 30 days (or empty).
 *
 * @param mixed  $instances  Raw date-keyed instance overrides map.
 * @param string $cutoff_ymd Optional YYYY-MM-DD cutoff date; defaults to 30 days ago.
 * @return array<string, array<string, mixed>>
 */
function se_prune_instance_overrides( $instances, $cutoff_ymd = '' ) {
	if ( ! is_array( $instances ) ) {
		return array();
	}
	if ( '' === $cutoff_ymd ) {
		$cutoff_ymd = ( new DateTimeImmutable( 'now', se_get_display_timezone() ) )->modify( '-30 days' )->format( 'Y-m-d' );
	}

	$clean = array();
	foreach ( $instances as $date => $ov ) {
		$date_str = (string) $date;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_str ) || $date_str < $cutoff_ymd || ! is_array( $ov ) ) {
			continue;
		}
		$raw_status = trim( (string) ( $ov['status'] ?? '' ) );
		if ( in_array( $raw_status, array( 'cancelled_banner', 'hidden' ), true ) ) {
			$status = $raw_status;
		} else {
			$status = ! empty( $ov['cancelled'] ) ? 'hidden' : '';
		}
		$cancelled  = ( 'hidden' === $status ) ? 1 : 0;
		$title      = trim( (string) ( $ov['title'] ?? '' ) );
		$note       = trim( (string) ( $ov['note'] ?? '' ) );
		$desc       = trim( (string) ( $ov['description'] ?? '' ) );
		$location   = trim( (string) ( $ov['location'] ?? '' ) );
		$raw_st     = trim( (string) ( $ov['start_time'] ?? '' ) );
		$raw_et     = trim( (string) ( $ov['end_time'] ?? '' ) );
		$start_time = preg_match( '/^\d{2}:\d{2}$/', $raw_st ) ? $raw_st : '';
		$end_time   = preg_match( '/^\d{2}:\d{2}$/', $raw_et ) ? $raw_et : '';

		if ( '' === $status && '' === $title && '' === $note && '' === $desc && '' === $location && '' === $start_time && '' === $end_time ) {
			continue;
		}

		$clean[ $date_str ] = array(
			'status'      => $status,
			'cancelled'   => $cancelled,
			'title'       => $title,
			'note'        => $note,
			'description' => $desc,
			'location'    => $location,
			'start_time'  => $start_time,
			'end_time'    => $end_time,
		);
	}

	ksort( $clean );
	return $clean;
}

/**
 * Get per-UID event metadata (starred status & Media Library image).
 *
 * @return array<string, array<string, mixed>>
 */
function se_get_event_meta() {
	$meta = get_option( SE_OPTION_META, array() );
	return is_array( $meta ) ? $meta : array();
}

/**
 * Get locally created (non-feed) WordPress events.
 *
 * @return array<string, array<string, mixed>>
 */
function se_get_local_events() {
	$local = get_option( SE_OPTION_LOCAL, array() );
	return is_array( $local ) ? $local : array();
}

/**
 * Resolve whether Add to Calendar buttons should be shown for an event.
 *
 * Precedence:
 * 1. Explicit per-event override in se_event_meta ('1' or '0')
 * 2. Auto-hide keyword match in event title
 * 3. Global default_calendar_links setting
 *
 * @param string                    $uid        Event UID.
 * @param string                    $title      Event title.
 * @param array<string, mixed>|null $meta_entry Optional event meta entry.
 * @param array<string, mixed>|null $settings   Optional plugin settings.
 * @return array{show: bool, reason: string, keyword: string}
 */
function se_resolve_calendar_links_state( $uid, $title = '', $meta_entry = null, $settings = null ) {
	if ( null === $settings ) {
		$settings = se_get_settings();
	}
	if ( null === $meta_entry ) {
		$all_meta   = se_get_event_meta();
		$meta_entry = ( '' !== $uid && isset( $all_meta[ $uid ] ) && is_array( $all_meta[ $uid ] ) ) ? $all_meta[ $uid ] : array();
	}

	if ( isset( $meta_entry['calendar_links_override'] ) && in_array( (string) $meta_entry['calendar_links_override'], array( '1', '0' ), true ) ) {
		$show = ( '1' === (string) $meta_entry['calendar_links_override'] );
		return array(
			'show'    => $show,
			'reason'  => $show ? 'manual_on' : 'manual_off',
			'keyword' => '',
		);
	}

	$raw_kw = (string) ( $settings['calendar_exclude_keywords'] ?? '' );
	if ( '' !== $raw_kw && '' !== $title ) {
		foreach ( explode( ',', $raw_kw ) as $kw ) {
			$kw = trim( $kw );
			if ( '' !== $kw && false !== stripos( $title, $kw ) ) {
				return array(
					'show'    => false,
					'reason'  => 'keyword',
					'keyword' => $kw,
				);
			}
		}
	}

	$def = ! empty( $settings['default_calendar_links'] );
	return array(
		'show'    => $def,
		'reason'  => $def ? 'default_on' : 'default_off',
		'keyword' => '',
	);
}

/**
 * Case-insensitive wildcard matcher supporting * and % (LIKE-style).
 * Patterns without * or % behave as substring matches (*pattern*).
 *
 * @param string $haystack Text to search.
 * @param string $pattern  Rule pattern.
 * @return bool
 */
function se_wildcard_match( $haystack, $pattern ) {
	$pattern = trim( (string) $pattern );
	if ( '' === $pattern || '' === (string) $haystack ) {
		return false;
	}
	if ( false === strpos( $pattern, '*' ) && false === strpos( $pattern, '%' ) ) {
		return false !== stripos( (string) $haystack, $pattern );
	}
	$quoted = preg_quote( $pattern, '/' );
	$regex  = '/^' . str_replace( array( '\*', '%' ), '.*', $quoted ) . '$/is';
	return 1 === preg_match( $regex, (string) $haystack );
}

/**
 * Resolve whether an event should be hidden/muted on the frontend.
 *
 * Precedence:
 * 1. Explicit per-event override in se_event_meta['hidden_override'] ('1' = muted, '0' = force show)
 * 2. Wildcard exclude rules in se_settings['event_exclude_rules'] (comma/newline separated, optional BADGE:pattern)
 * 3. Default visible
 *
 * @param string                    $uid          Event UID.
 * @param string                    $title        Event title.
 * @param string                    $location     Event location.
 * @param string                    $source_badge Calendar source badge (e.g. G, WP).
 * @param array<string, mixed>|null $meta_entry   Optional event meta entry.
 * @param array<string, mixed>|null $settings     Optional plugin settings.
 * @return array{hidden: bool, reason: string, rule: string}
 */
function se_resolve_event_visibility_state( $uid, $title = '', $location = '', $source_badge = '', $meta_entry = null, $settings = null ) {
	if ( null === $settings ) {
		$settings = se_get_settings();
	}
	if ( null === $meta_entry ) {
		$all_meta   = se_get_event_meta();
		$meta_entry = ( '' !== $uid && isset( $all_meta[ $uid ] ) && is_array( $all_meta[ $uid ] ) ) ? $all_meta[ $uid ] : array();
	}

	if ( isset( $meta_entry['hidden_override'] ) && in_array( (string) $meta_entry['hidden_override'], array( '1', '0' ), true ) ) {
		$hidden = ( '1' === (string) $meta_entry['hidden_override'] );
		return array(
			'hidden' => $hidden,
			'reason' => $hidden ? 'manual_off' : 'manual_on',
			'rule'   => '',
		);
	}

	$raw_rules = (string) ( $settings['event_exclude_rules'] ?? '' );
	if ( '' !== trim( $raw_rules ) ) {
		$rules = preg_split( '/[\r\n,]+/', $raw_rules );
		if ( is_array( $rules ) ) {
			foreach ( $rules as $rule ) {
				$rule = trim( $rule );
				if ( '' === $rule ) {
					continue;
				}
				$pat = $rule;
				if ( preg_match( '/^([a-z0-9_-]+):(.+)$/i', $rule, $m ) ) {
					if ( 0 !== strcasecmp( trim( $m[1] ), trim( (string) $source_badge ) ) ) {
						continue;
					}
					$pat = trim( $m[2] );
				}
				if ( se_wildcard_match( $title, $pat ) || se_wildcard_match( $location, $pat ) ) {
					return array(
						'hidden' => true,
						'reason' => 'rule',
						'rule'   => $rule,
					);
				}
			}
		}
	}

	return array(
		'hidden' => false,
		'reason' => 'default_on',
		'rule'   => '',
	);
}

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( SE_OPTION_SETTINGS, false ) ) {
			add_option( SE_OPTION_SETTINGS, se_get_default_settings() );
		}
		if ( false === get_option( SE_OPTION_META, false ) ) {
			add_option( SE_OPTION_META, array() );
		}
		if ( false === get_option( SE_OPTION_LOCAL, false ) ) {
			add_option( SE_OPTION_LOCAL, array() );
		}
		if ( ! wp_next_scheduled( 'se_cron_refresh_event' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'se_cron_refresh_event' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'se_cron_refresh_event' );
	}
);

require_once SE_PLUGIN_DIR . 'includes/class-se-ics.php';
require_once SE_PLUGIN_DIR . 'includes/class-se-query.php';
require_once SE_PLUGIN_DIR . 'includes/class-se-admin.php';
require_once SE_PLUGIN_DIR . 'includes/class-se-admin-ajax.php';
require_once SE_PLUGIN_DIR . 'includes/class-se-shortcode.php';
require_once SE_PLUGIN_DIR . 'includes/class-se-updater.php';

add_action(
	'se_cron_refresh_event',
	function () {
		SE_ICS::get_feed_data( true );
	}
);

add_action(
	'plugins_loaded',
	function () {
		SE_Admin::init();
		SE_Shortcode::init();
		SE_Updater::instance();
	}
);

/**
 * Add inline update status, Sponsor, and Donate links to the Plugins list row meta.
 *
 * @param string[] $links Existing plugin row meta links.
 * @param string   $file  Plugin file relative to the plugins directory.
 * @return string[]
 */
function se_add_plugin_row_meta( $links, $file ) {
	$links    = is_array( $links ) ? $links : (array) $links;
	$basename = plugin_basename( SE_PLUGIN_FILE );
	if ( $basename === $file ) {
		if ( class_exists( 'SE_Updater' ) ) {
			$update = SE_Updater::instance()->is_update_available();
			if ( $update && is_array( $update ) && ! empty( $update['version'] ) ) {
				$details_url = add_query_arg(
					array(
						'tab'       => 'plugin-information',
						'plugin'    => 'starlight-events',
						'TB_iframe' => 'true',
						'width'     => '600',
						'height'    => '500',
					),
					self_admin_url( 'plugin-install.php' )
				);

				$update_url = wp_nonce_url(
					self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $basename ) ),
					'upgrade-plugin_' . $basename
				);

				$update_html = '<span style="display:inline-flex;align-items:center;gap:4px;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:4px;font-weight:600;font-size:12px;border:1px solid #bae6fd;">' .
					'<span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;line-height:14px;"></span> ' .
					sprintf( esc_html__( 'v%s Available', 'starlight-events' ), esc_html( $update['version'] ) ) .
					'</span> ' .
					'<a href="' . esc_url( $details_url ) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__( 'View release notes', 'starlight-events' ) . '" style="font-weight:600;color:#0284c7;">' . esc_html__( 'View Notes', 'starlight-events' ) . '</a> | ' .
					'<a href="' . esc_url( $update_url ) . '" class="update-link" aria-label="' . esc_attr__( 'Update Starlight Events now', 'starlight-events' ) . '" style="font-weight:700;color:#059669;">' . esc_html__( 'Update Now', 'starlight-events' ) . '</a>';

				array_unshift( $links, $update_html );
			}
		}

		$sponsor_link = '<a href="' . esc_url( 'https://github.com/sponsors/remarkablepc?utm_source=starlight-events&utm_medium=plugin-row-meta&utm_campaign=sponsor' ) . '" target="_blank" rel="noopener noreferrer" style="color: #ea4aaa; font-weight: 600;"><span class="dashicons dashicons-heart" style="font-size: 14px; width: 14px; height: 14px; vertical-align: -2px; margin-right: 2px;"></span>' . esc_html__( 'Sponsor on GitHub', 'starlight-events' ) . '</a>';
		$paypal_link  = '<a href="' . esc_url( 'https://www.paypal.com/ncp/payment/EKH76RTYHH24S?utm_source=starlight-events&utm_medium=plugin-row-meta&utm_campaign=donate' ) . '" target="_blank" rel="noopener noreferrer" style="color: #0070ba; font-weight: 600;"><span class="dashicons dashicons-money-alt" style="font-size: 14px; width: 14px; height: 14px; vertical-align: -2px; margin-right: 2px;"></span>' . esc_html__( 'Donate via PayPal / Venmo', 'starlight-events' ) . '</a>';

		$links[] = $sponsor_link;
		$links[] = $paypal_link;
		if ( class_exists( 'SE_Updater' ) ) {
			$links[] = '<a href="' . esc_url( SE_Updater::instance()->get_check_url() ) . '">' . esc_html__( 'Check for updates', 'starlight-events' ) . '</a>';
		}
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'se_add_plugin_row_meta', 10, 2 );
