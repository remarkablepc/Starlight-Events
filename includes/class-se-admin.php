<?php
/**
 * WordPress Admin UI for Starlight Events:
 * - Events table (1-click ★ Star, Media Library Image Picker, Sync Now)
 * - Settings & Live Preview
 *
 * @package Starlight_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SE_Admin {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SE_PLUGIN_FILE ), array( __CLASS__, 'plugin_links' ) );

		add_action( 'wp_ajax_se_toggle_star', array( __CLASS__, 'ajax_toggle_star' ) );
		add_action( 'wp_ajax_se_toggle_calendar_links', array( __CLASS__, 'ajax_toggle_calendar_links' ) );
		add_action( 'wp_ajax_se_toggle_event_mute', array( __CLASS__, 'ajax_toggle_event_mute' ) );
		add_action( 'wp_ajax_se_save_exclude_rules', array( __CLASS__, 'ajax_save_exclude_rules' ) );
		add_action( 'wp_ajax_se_bulk_star', array( __CLASS__, 'ajax_bulk_star' ) );
		add_action( 'wp_ajax_se_bulk_action', array( __CLASS__, 'ajax_bulk_action' ) );
		add_action( 'wp_ajax_se_set_image', array( __CLASS__, 'ajax_set_image' ) );
		add_action( 'wp_ajax_se_set_placeholder_theme', array( __CLASS__, 'ajax_set_placeholder_theme' ) );
		add_action( 'wp_ajax_se_toggle_hide_placeholder', array( __CLASS__, 'ajax_toggle_hide_placeholder' ) );
		add_action( 'wp_ajax_se_save_details', array( __CLASS__, 'ajax_save_details' ) );
		add_action( 'wp_ajax_se_manage_taxonomy', array( __CLASS__, 'ajax_manage_taxonomy' ) );
		add_action( 'wp_ajax_se_save_local_event', array( __CLASS__, 'ajax_save_local_event' ) );
		add_action( 'wp_ajax_se_delete_local_event', array( __CLASS__, 'ajax_delete_local_event' ) );
		add_action( 'wp_ajax_se_bulk_delete_local', array( __CLASS__, 'ajax_bulk_delete_local' ) );
		add_action( 'wp_ajax_se_sync_now', array( __CLASS__, 'ajax_sync_now' ) );
		add_action( 'wp_ajax_se_preview', array( __CLASS__, 'ajax_preview' ) );
	}

	/**
	 * Add top-level Starlight Events menu.
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Starlight Events', 'starlight-events' ),
			__( 'Starlight Events', 'starlight-events' ),
			'manage_options',
			'starlight-events',
			array( __CLASS__, 'render_events_page' ),
			'dashicons-star-filled',
			26
		);

		add_submenu_page(
			'starlight-events',
			__( 'All Events (Star & Images)', 'starlight-events' ),
			__( 'Events (★ & Images)', 'starlight-events' ),
			'manage_options',
			'starlight-events',
			array( __CLASS__, 'render_events_page' )
		);

		add_submenu_page(
			'starlight-events',
			__( 'Settings & Live Preview', 'starlight-events' ),
			__( 'Settings & Preview', 'starlight-events' ),
			'manage_options',
			'starlight-events-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Add quick link on Plugins page.
	 */
	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=starlight-events-settings' ) ) . '">' . esc_html__( 'Settings', 'starlight-events' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue admin scripts/styles on Starlight Events pages only.
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'starlight-events' ) ) {
			return;
		}
		wp_enqueue_media();
		$v_acss = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/css/se-admin.css' );
		$v_fcss = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/css/se-frontend.css' );
		$v_fjs  = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/js/se-frontend.js' );
		$v_ajs  = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/js/se-admin.js' );
		wp_enqueue_style( 'se-admin', SE_PLUGIN_URL . 'assets/css/se-admin.css', array(), $v_acss );
		wp_enqueue_style( 'se-frontend', SE_PLUGIN_URL . 'assets/css/se-frontend.css', array(), $v_fcss );
		wp_enqueue_script( 'se-frontend', SE_PLUGIN_URL . 'assets/js/se-frontend.js', array(), $v_fjs, true );
		wp_enqueue_script( 'se-admin', SE_PLUGIN_URL . 'assets/js/se-admin.js', array( 'jquery' ), $v_ajs, true );
	}

	/**
	 * Register settings.
	 */
	public static function register_settings() {
		register_setting(
			'se_settings_group',
			SE_OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => se_get_default_settings(),
			)
		);
	}

	/**
	 * Sanitize settings array.
	 */
	public static function sanitize_settings( $input ) {
		$d     = se_get_default_settings();
		$prev  = se_get_settings();
		$input = is_array( $input ) ? $input : array();

		$valid_layouts   = array( 'list', 'grid', 'pills', 'scroll', 'cards', 'showcase', 'custom', 'month', 'masonry', 'timeline', 'minimal' );
		$valid_windows   = array( 'rolling', 'month', 'month_smart', 'upcoming' );
		$valid_extends   = array( 'end_of_month', 'grace_7', 'grace_14', 'none' );
		$valid_recurring = array( 'smart', 'group', 'next', 'all' );
		$valid_clicks    = array( 'expand', 'link' );
		$valid_cal_links = array( 'both', 'google', 'ical', 'none' );
		$valid_cbg       = array( 'none', 'preset', 'solid', 'gradient', 'image' );
		$valid_presets   = array( 'auto', 'holiday', 'winter', 'spring', 'summer', 'autumn', 'dark', 'light' );
		$valid_ph_themes = array( 'match', 'auto', 'accent', 'holiday', 'winter', 'spring', 'summer', 'autumn', 'dark', 'light', 'none' );

		if ( isset( $_POST['option_page'] ) && 'se_settings_group' === $_POST['option_page'] ) {
			delete_transient( SE_CACHE_KEY );
		}

		return array(
			'calendar_url'            => sanitize_textarea_field( trim( (string) ( $input['calendar_url'] ?? $prev['calendar_url'] ) ) ),
			'cache_minutes'           => max( 5, min( 1440, absint( $input['cache_minutes'] ?? $prev['cache_minutes'] ) ) ),
			'layout'                  => in_array( $input['layout'] ?? '', $valid_layouts, true ) ? $input['layout'] : $prev['layout'],
			'full_layout'             => in_array( $input['full_layout'] ?? '', $valid_layouts, true ) ? $input['full_layout'] : $prev['full_layout'],
			'limit'                   => max( 0, min( 50, absint( $input['limit'] ?? $prev['limit'] ) ) ),
			'full_limit'              => max( 0, min( 100, absint( $input['full_limit'] ?? $prev['full_limit'] ) ) ),
			'pagination'              => in_array( $input['pagination'] ?? '', array( 'none', 'finish_month', 'pages', 'more' ), true ) ? $input['pagination'] : ( $prev['pagination'] ?? 'none' ),
			'full_pagination'         => in_array( $input['full_pagination'] ?? '', array( 'none', 'finish_month', 'pages', 'more' ), true ) ? $input['full_pagination'] : ( $prev['full_pagination'] ?? 'none' ),
			'window'                  => in_array( $input['window'] ?? '', $valid_windows, true ) ? $input['window'] : $prev['window'],
			'rolling_days'            => max( 1, min( 365, absint( $input['rolling_days'] ?? $prev['rolling_days'] ) ) ),
			'window_extend'           => in_array( $input['window_extend'] ?? '', $valid_extends, true ) ? $input['window_extend'] : $prev['window_extend'],
			'recurring'               => in_array( $input['recurring'] ?? '', $valid_recurring, true ) ? $input['recurring'] : $prev['recurring'],
			'merge_same_title'        => array_key_exists( 'merge_same_title', $input ) ? ( ! empty( $input['merge_same_title'] ) ? 1 : 0 ) : (int) $prev['merge_same_title'],
			'show_image'              => array_key_exists( 'show_image', $input ) ? ( ! empty( $input['show_image'] ) ? 1 : 0 ) : (int) $prev['show_image'],
			'placeholder_image'       => array_key_exists( 'placeholder_image', $input ) ? ( ! empty( $input['placeholder_image'] ) ? 1 : 0 ) : (int) $prev['placeholder_image'],
			'placeholder_theme'       => in_array( $input['placeholder_theme'] ?? '', $valid_ph_themes, true ) ? $input['placeholder_theme'] : ( $prev['placeholder_theme'] ?? 'match' ),
			'show_date'               => array_key_exists( 'show_date', $input ) ? ( ! empty( $input['show_date'] ) ? 1 : 0 ) : (int) $prev['show_date'],
			'show_time'               => array_key_exists( 'show_time', $input ) ? ( ! empty( $input['show_time'] ) ? 1 : 0 ) : (int) $prev['show_time'],
			'show_location'           => array_key_exists( 'show_location', $input ) ? ( ! empty( $input['show_location'] ) ? 1 : 0 ) : (int) $prev['show_location'],
			'show_excerpt'            => array_key_exists( 'show_excerpt', $input ) ? ( ! empty( $input['show_excerpt'] ) ? 1 : 0 ) : (int) $prev['show_excerpt'],
			'click_mode'              => in_array( $input['click_mode'] ?? '', $valid_clicks, true ) ? $input['click_mode'] : $prev['click_mode'],
			'calendar_links'          => in_array( $input['calendar_links'] ?? '', $valid_cal_links, true ) ? $input['calendar_links'] : $prev['calendar_links'],
			'more_text'               => sanitize_text_field( $input['more_text'] ?? $prev['more_text'] ),
			'ical_text'               => sanitize_text_field( $input['ical_text'] ?? $prev['ical_text'] ),
			'fallback_image'          => esc_url_raw( $input['fallback_image'] ?? $prev['fallback_image'] ),
			'empty_text'              => sanitize_text_field( $input['empty_text'] ?? $prev['empty_text'] ),
			'view_all_url'            => esc_url_raw( $input['view_all_url'] ?? $prev['view_all_url'] ),
			'view_all_text'           => sanitize_text_field( $input['view_all_text'] ?? $prev['view_all_text'] ),
			'full_view_all_url'       => esc_url_raw( $input['full_view_all_url'] ?? $prev['full_view_all_url'] ),
			'full_view_all_text'      => sanitize_text_field( $input['full_view_all_text'] ?? $prev['full_view_all_text'] ),
			'powerfield_tpl'          => wp_kses_post( $input['powerfield_tpl'] ?? '' ),
			'accent_color'            => sanitize_hex_color( $input['accent_color'] ?? $d['accent_color'] ) ?: $d['accent_color'],
			'bg_color'                => sanitize_hex_color( $input['bg_color'] ?? $d['bg_color'] ) ?: $d['bg_color'],
			'text_color'              => sanitize_hex_color( $input['text_color'] ?? $d['text_color'] ) ?: $d['text_color'],
			'border_radius'           => sanitize_text_field( $input['border_radius'] ?? $d['border_radius'] ),
			'gap'                     => sanitize_text_field( $input['gap'] ?? $d['gap'] ),
			'container_bg'            => in_array( $input['container_bg'] ?? '', $valid_cbg, true ) ? $input['container_bg'] : $prev['container_bg'],
			'full_container_bg'       => in_array( $input['full_container_bg'] ?? '', $valid_cbg, true ) ? $input['full_container_bg'] : $prev['full_container_bg'],
			'bg_preset'               => in_array( $input['bg_preset'] ?? '', $valid_presets, true ) ? $input['bg_preset'] : $d['bg_preset'],
			'container_bg_image'      => esc_url_raw( $input['container_bg_image'] ?? '' ),
			'container_bg_pos'        => in_array( $input['container_bg_pos'] ?? '', array( 'center', 'top', 'bottom', 'left', 'right' ), true ) ? $input['container_bg_pos'] : 'center',
			'container_image_opacity' => max( 10, min( 100, absint( $input['container_image_opacity'] ?? $d['container_image_opacity'] ) ) ),
			'container_overlay'       => max( 0, min( 95, absint( $input['container_overlay'] ?? $d['container_overlay'] ) ) ),
			'card_opacity'            => max( 20, min( 100, absint( $input['card_opacity'] ?? $d['card_opacity'] ) ) ),
			'card_shadow'             => in_array( $input['card_shadow'] ?? '', array( 'none', 'soft', 'elevated' ), true ) ? $input['card_shadow'] : ( $prev['card_shadow'] ?? 'soft' ),
			'grad_start'              => sanitize_hex_color( $input['grad_start'] ?? $d['grad_start'] ) ?: $d['grad_start'],
			'grad_end'                => sanitize_hex_color( $input['grad_end'] ?? $d['grad_end'] ) ?: $d['grad_end'],
			'grad_angle'              => max( 0, min( 360, absint( $input['grad_angle'] ?? $d['grad_angle'] ) ) ),
			'container_pad'           => sanitize_text_field( $input['container_pad'] ?? $d['container_pad'] ),
			'custom_css'              => wp_strip_all_tags( $input['custom_css'] ?? '' ),
			'min_events'              => max( 0, min( 20, absint( $input['min_events'] ?? $prev['min_events'] ) ) ),
			'width'                   => sanitize_text_field( $input['width'] ?? $prev['width'] ),
			'height'                  => sanitize_text_field( $input['height'] ?? $prev['height'] ),
			'scroll'                  => array_key_exists( 'scroll', $input ) ? ( ! empty( $input['scroll'] ) ? 1 : 0 ) : (int) $prev['scroll'],
			'show_search'             => array_key_exists( 'show_search', $input ) ? ( ! empty( $input['show_search'] ) ? 1 : 0 ) : (int) $prev['show_search'],
			'show_calendar_filter'    => array_key_exists( 'show_calendar_filter', $input ) ? ( ! empty( $input['show_calendar_filter'] ) ? 1 : 0 ) : (int) $prev['show_calendar_filter'],
			'show_tax_filters'        => array_key_exists( 'show_tax_filters', $input ) ? ( ! empty( $input['show_tax_filters'] ) ? 1 : 0 ) : (int) ( $prev['show_tax_filters'] ?? 0 ),
			'calendar'                => sanitize_text_field( $input['calendar'] ?? $prev['calendar'] ),
			'header'                  => wp_kses_post( $input['header'] ?? $prev['header'] ),
			'subheader'               => wp_kses_post( $input['subheader'] ?? $prev['subheader'] ),
			'month_headers'           => array_key_exists( 'month_headers', $input ) ? ( ! empty( $input['month_headers'] ) ? 1 : 0 ) : (int) ( $prev['month_headers'] ?? 0 ),
			'month_header_tpl'        => sanitize_text_field( $input['month_header_tpl'] ?? ( $prev['month_header_tpl'] ?? '{month} {year}' ) ),
			'accent_override'         => sanitize_text_field( $input['accent_override'] ?? $prev['accent_override'] ),
			'full_recurring'          => in_array( $input['full_recurring'] ?? '', $valid_recurring, true ) ? $input['full_recurring'] : $prev['full_recurring'],
			'full_merge_same_title'   => array_key_exists( 'full_merge_same_title', $input ) ? ( ! empty( $input['full_merge_same_title'] ) ? 1 : 0 ) : (int) $prev['full_merge_same_title'],
			'full_show_image'         => array_key_exists( 'full_show_image', $input ) ? ( ! empty( $input['full_show_image'] ) ? 1 : 0 ) : (int) $prev['full_show_image'],
			'full_placeholder_image'  => array_key_exists( 'full_placeholder_image', $input ) ? ( ! empty( $input['full_placeholder_image'] ) ? 1 : 0 ) : (int) $prev['full_placeholder_image'],
			'full_show_date'          => array_key_exists( 'full_show_date', $input ) ? ( ! empty( $input['full_show_date'] ) ? 1 : 0 ) : (int) $prev['full_show_date'],
			'full_show_time'          => array_key_exists( 'full_show_time', $input ) ? ( ! empty( $input['full_show_time'] ) ? 1 : 0 ) : (int) $prev['full_show_time'],
			'full_show_location'      => array_key_exists( 'full_show_location', $input ) ? ( ! empty( $input['full_show_location'] ) ? 1 : 0 ) : (int) $prev['full_show_location'],
			'full_show_excerpt'       => array_key_exists( 'full_show_excerpt', $input ) ? ( ! empty( $input['full_show_excerpt'] ) ? 1 : 0 ) : (int) $prev['full_show_excerpt'],
			'full_click_mode'         => in_array( $input['full_click_mode'] ?? '', $valid_clicks, true ) ? $input['full_click_mode'] : $prev['full_click_mode'],
			'full_calendar_links'     => in_array( $input['full_calendar_links'] ?? '', $valid_cal_links, true ) ? $input['full_calendar_links'] : $prev['full_calendar_links'],
			'full_width'              => sanitize_text_field( $input['full_width'] ?? $prev['full_width'] ),
			'full_height'             => sanitize_text_field( $input['full_height'] ?? $prev['full_height'] ),
			'full_scroll'             => array_key_exists( 'full_scroll', $input ) ? ( ! empty( $input['full_scroll'] ) ? 1 : 0 ) : (int) $prev['full_scroll'],
			'full_show_search'        => array_key_exists( 'full_show_search', $input ) ? ( ! empty( $input['full_show_search'] ) ? 1 : 0 ) : (int) $prev['full_show_search'],
			'full_show_calendar_filter' => array_key_exists( 'full_show_calendar_filter', $input ) ? ( ! empty( $input['full_show_calendar_filter'] ) ? 1 : 0 ) : (int) $prev['full_show_calendar_filter'],
			'full_show_tax_filters'   => array_key_exists( 'full_show_tax_filters', $input ) ? ( ! empty( $input['full_show_tax_filters'] ) ? 1 : 0 ) : (int) ( $prev['full_show_tax_filters'] ?? 0 ),
			'full_calendar'           => sanitize_text_field( $input['full_calendar'] ?? $prev['full_calendar'] ),
			'full_header'             => wp_kses_post( $input['full_header'] ?? $prev['full_header'] ),
			'full_subheader'          => wp_kses_post( $input['full_subheader'] ?? $prev['full_subheader'] ),
			'saved_categories'          => isset( $prev['saved_categories'] ) && is_array( $prev['saved_categories'] ) ? $prev['saved_categories'] : array(),
			'saved_tags'                => isset( $prev['saved_tags'] ) && is_array( $prev['saved_tags'] ) ? $prev['saved_tags'] : array(),
			'default_calendar_links'    => ! empty( $input['default_calendar_links'] ) ? 1 : 0,
			'calendar_exclude_keywords' => sanitize_text_field( $input['calendar_exclude_keywords'] ?? '' ),
			'event_exclude_rules'       => array_key_exists( 'event_exclude_rules', $input ) ? sanitize_textarea_field( $input['event_exclude_rules'] ) : (string) ( $prev['event_exclude_rules'] ?? '' ),
			'full_month_headers'      => array_key_exists( 'full_month_headers', $input ) ? ( ! empty( $input['full_month_headers'] ) ? 1 : 0 ) : (int) ( $prev['full_month_headers'] ?? 0 ),
			'full_month_header_tpl'   => sanitize_text_field( $input['full_month_header_tpl'] ?? ( $prev['full_month_header_tpl'] ?? '{month} {year}' ) ),
			'full_accent_override'    => sanitize_text_field( $input['full_accent_override'] ?? $prev['full_accent_override'] ),
		);
	}

	/**
	 * AJAX: 1-click Star toggle by Google Event UID.
	 */
	public static function ajax_toggle_star() {
		$uid   = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta    = se_get_event_meta();
		$current = ! empty( $meta[ $uid ]['starred'] );
		$next    = ! $current;

		if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
			$meta[ $uid ] = array();
		}
		$meta[ $uid ]['starred'] = $next ? 1 : 0;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( array( 'starred' => $next ) );
	}

	/**
	 * AJAX: 1-click toggle for per-event Add to Calendar buttons.
	 */
	public static function ajax_toggle_calendar_links() {
		$uid   = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta  = se_get_event_meta();
		$entry = isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ? $meta[ $uid ] : array();
		$cur   = se_resolve_calendar_links_state( $uid, $title, $entry );
		$next  = ! $cur['show'];

		$entry['calendar_links_override'] = $next ? '1' : '0';
		$meta[ $uid ]                     = $entry;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( se_resolve_calendar_links_state( $uid, $title, $entry ) );
	}

	/**
	 * AJAX: 1-click Mute / Unmute toggle for per-event frontend visibility.
	 */
	public static function ajax_toggle_event_mute() {
		$uid      = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$location = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$badge    = isset( $_POST['badge'] ) ? sanitize_text_field( wp_unslash( $_POST['badge'] ) ) : '';
		$nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta  = se_get_event_meta();
		$entry = isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ? $meta[ $uid ] : array();
		$cur   = se_resolve_event_visibility_state( $uid, $title, $location, $badge, $entry );
		$next  = ! $cur['hidden'];

		$entry['hidden_override'] = $next ? '1' : '0';
		$meta[ $uid ]             = $entry;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( se_resolve_event_visibility_state( $uid, $title, $location, $badge, $entry ) );
	}

	/**
	 * AJAX: Save wildcard exclude rules from the Events list toolbar.
	 */
	public static function ajax_save_exclude_rules() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$rules = isset( $_POST['rules'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rules'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$settings                        = se_get_settings();
		$settings['event_exclude_rules'] = $rules;
		update_option( SE_OPTION_SETTINGS, $settings );

		wp_send_json_success( array( 'rules' => $rules ) );
	}

	/**
	 * AJAX: Bulk Star or Unstar visible event UIDs.
	 */
	public static function ajax_bulk_star() {
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$starred = ! empty( $_POST['starred'] ) ? 1 : 0;
		$uids    = isset( $_POST['uids'] ) && is_array( $_POST['uids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['uids'] ) ) : array();

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();
		foreach ( $uids as $uid ) {
			if ( '' === $uid ) {
				continue;
			}
			if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
				$meta[ $uid ] = array();
			}
			$meta[ $uid ]['starred'] = $starred;
		}
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( array( 'starred' => (bool) $starred, 'count' => count( $uids ) ) );
	}

	/**
	 * AJAX: Bulk delete selected Local WordPress events.
	 */
	public static function ajax_bulk_delete_local() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$uids  = isset( $_POST['uids'] ) && is_array( $_POST['uids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['uids'] ) ) : array();

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$local = se_get_local_events();
		foreach ( $uids as $uid ) {
			unset( $local[ $uid ] );
		}
		update_option( SE_OPTION_LOCAL, $local );

		wp_send_json_success( array( 'deleted' => count( $uids ) ) );
	}

	/**
	 * AJAX: Save global placeholder theme from the Events listing toolbar.
	 */
	public static function ajax_set_placeholder_theme() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$theme = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : 'match';
		$valid = array( 'match', 'auto', 'accent', 'holiday', 'winter', 'spring', 'summer', 'autumn', 'dark', 'light', 'none' );

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		if ( ! in_array( $theme, $valid, true ) ) {
			$theme = 'match';
		}

		$s                      = se_get_settings();
		$s['placeholder_theme'] = $theme;
		update_option( SE_OPTION_SETTINGS, $s );
		$style = SE_Shortcode::resolve_placeholder_style( $s );

		wp_send_json_success(
			array(
				'theme' => $theme,
				'bg'    => $style['bg'],
				'color' => $style['color'],
			)
		);
	}

	/**
	 * AJAX: Toggle per-event hide_placeholder flag.
	 */
	public static function ajax_toggle_hide_placeholder() {
		$uid   = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();
		if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
			$meta[ $uid ] = array();
		}
		$next                             = empty( $meta[ $uid ]['hide_placeholder'] ) ? 1 : 0;
		$meta[ $uid ]['hide_placeholder'] = $next;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( array( 'hidden' => (bool) $next ) );
	}

	/**
	 * AJAX: Unified bulk action for Events table (star, unstar, hide/show placeholder, delete local).
	 */
	public static function ajax_bulk_action() {
		$nonce  = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$do     = isset( $_POST['bulk_do'] ) ? sanitize_key( wp_unslash( $_POST['bulk_do'] ) ) : '';
		$uids   = isset( $_POST['uids'] ) && is_array( $_POST['uids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['uids'] ) ) : array();

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta  = se_get_event_meta();
		$local = se_get_local_events();

		foreach ( $uids as $uid ) {
			if ( '' === $uid ) {
				continue;
			}
			if ( 'delete_local' === $do ) {
				if ( isset( $local[ $uid ] ) ) {
					unset( $local[ $uid ] );
				}
				continue;
			}
			if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
				$meta[ $uid ] = array();
			}
			if ( 'star' === $do ) {
				$meta[ $uid ]['starred'] = 1;
			} elseif ( 'unstar' === $do ) {
				$meta[ $uid ]['starred'] = 0;
			} elseif ( 'hide_placeholder' === $do ) {
				$meta[ $uid ]['hide_placeholder'] = 1;
			} elseif ( 'show_placeholder' === $do ) {
				$meta[ $uid ]['hide_placeholder'] = 0;
			} elseif ( 'cal_show' === $do ) {
				$meta[ $uid ]['calendar_links_override'] = '1';
			} elseif ( 'cal_hide' === $do ) {
				$meta[ $uid ]['calendar_links_override'] = '0';
			} elseif ( 'mute' === $do ) {
				$meta[ $uid ]['hidden_override'] = '1';
			} elseif ( 'unmute' === $do ) {
				$meta[ $uid ]['hidden_override'] = '0';
			}
		}

		if ( 'delete_local' === $do ) {
			update_option( SE_OPTION_LOCAL, $local );
		} else {
			update_option( SE_OPTION_META, $meta );
		}

		wp_send_json_success( array( 'done' => $do, 'count' => count( $uids ) ) );
	}

	/**
	 * AJAX: Attach or clear Media Library image for a Google Event UID.
	 */
	public static function ajax_set_image() {
		$uid      = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$image_id = isset( $_POST['image_id'] ) ? absint( $_POST['image_id'] ) : 0;
		$nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();
		if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
			$meta[ $uid ] = array();
		}

		if ( $image_id > 0 ) {
			$url                       = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			$meta[ $uid ]['image_id']  = $image_id;
			$meta[ $uid ]['image_url'] = $url ? $url : '';
		} else {
			unset( $meta[ $uid ]['image_id'], $meta[ $uid ]['image_url'] );
		}

		update_option( SE_OPTION_META, $meta );

		wp_send_json_success(
			array(
				'image_url' => $meta[ $uid ]['image_url'] ?? '',
			)
		);
	}

	/**
	 * AJAX: Save WordPress-side description override & More URL for any event UID.
	 */
	public static function ajax_save_details() {
		$uid      = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$desc     = isset( $_POST['desc_override'] ) ? sanitize_textarea_field( wp_unslash( $_POST['desc_override'] ) ) : '';
		$more_url = isset( $_POST['more_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['more_url'] ) ) ) : '';

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();
		if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
			$meta[ $uid ] = array();
		}
		$meta[ $uid ]['desc_override'] = $desc;
		$meta[ $uid ]['more_url']      = $more_url;

		$raw_cats = isset( $_POST['categories'] ) ? wp_unslash( $_POST['categories'] ) : '[]';
		$cats     = json_decode( is_string( $raw_cats ) ? $raw_cats : '[]', true );
		if ( is_array( $cats ) ) {
			$meta[ $uid ]['categories'] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $cats ) ) ) );
		}

		$raw_tags = isset( $_POST['tags'] ) ? wp_unslash( $_POST['tags'] ) : '[]';
		$tags     = json_decode( is_string( $raw_tags ) ? $raw_tags : '[]', true );
		if ( is_array( $tags ) ) {
			$meta[ $uid ]['tags'] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $tags ) ) ) );
		}

		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( array( 'saved' => true ) );
	}

	/**
	 * Collect all Categories and Tags from saved settings + event metadata, with usage counts.
	 *
	 * @return array{categories: array<string, int>, tags: array<string, int>}
	 */
	public static function get_taxonomy_counts() {
		$settings = se_get_settings();
		$meta     = se_get_event_meta();

		$cats = array();
		$tags = array();

		foreach ( (array) ( $settings['saved_categories'] ?? array() ) as $c ) {
			$c = sanitize_text_field( (string) $c );
			if ( '' !== $c ) {
				$cats[ $c ] = 0;
			}
		}
		foreach ( (array) ( $settings['saved_tags'] ?? array() ) as $t ) {
			$t = sanitize_text_field( (string) $t );
			if ( '' !== $t ) {
				$tags[ $t ] = 0;
			}
		}

		foreach ( $meta as $m_item ) {
			if ( ! empty( $m_item['categories'] ) && is_array( $m_item['categories'] ) ) {
				foreach ( $m_item['categories'] as $c ) {
					$c = sanitize_text_field( (string) $c );
					if ( '' !== $c ) {
						$cats[ $c ] = ( $cats[ $c ] ?? 0 ) + 1;
					}
				}
			}
			if ( ! empty( $m_item['tags'] ) && is_array( $m_item['tags'] ) ) {
				foreach ( $m_item['tags'] as $t ) {
					$t = sanitize_text_field( (string) $t );
					if ( '' !== $t ) {
						$tags[ $t ] = ( $tags[ $t ] ?? 0 ) + 1;
					}
				}
			}
		}

		ksort( $cats, SORT_NATURAL | SORT_FLAG_CASE );
		ksort( $tags, SORT_NATURAL | SORT_FLAG_CASE );

		return array(
			'categories' => $cats,
			'tags'       => $tags,
		);
	}

	/**
	 * AJAX: Add, rename, or delete Categories and Tags globally.
	 */
	public static function ajax_manage_taxonomy() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$op        = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$kind      = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'cat';
		$value     = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
		$new_value = isset( $_POST['new_value'] ) ? sanitize_text_field( wp_unslash( $_POST['new_value'] ) ) : '';

		$set_key  = ( 'tag' === $kind ) ? 'saved_tags' : 'saved_categories';
		$meta_key = ( 'tag' === $kind ) ? 'tags' : 'categories';

		$settings = se_get_settings();
		$saved    = isset( $settings[ $set_key ] ) && is_array( $settings[ $set_key ] ) ? $settings[ $set_key ] : array();
		$meta     = se_get_event_meta();

		if ( 'add' === $op && '' !== $value ) {
			foreach ( explode( ',', $value ) as $part ) {
				$term = sanitize_text_field( trim( $part ) );
				if ( '' !== $term && ! in_array( $term, $saved, true ) ) {
					$saved[] = $term;
				}
			}
			$settings[ $set_key ] = array_values( $saved );
			update_option( SE_OPTION_SETTINGS, $settings );
		} elseif ( 'delete' === $op && '' !== $value ) {
			$saved                = array_values( array_diff( $saved, array( $value ) ) );
			$settings[ $set_key ] = $saved;
			update_option( SE_OPTION_SETTINGS, $settings );

			foreach ( $meta as $uid => $m_item ) {
				if ( ! empty( $m_item[ $meta_key ] ) && is_array( $m_item[ $meta_key ] ) ) {
					$meta[ $uid ][ $meta_key ] = array_values( array_diff( $m_item[ $meta_key ], array( $value ) ) );
				}
			}
			update_option( SE_OPTION_META, $meta );
		} elseif ( 'rename' === $op && '' !== $value && '' !== $new_value && $value !== $new_value ) {
			$saved = array_map(
				function ( $item ) use ( $value, $new_value ) {
					return ( $item === $value ) ? $new_value : $item;
				},
				$saved
			);
			if ( ! in_array( $new_value, $saved, true ) ) {
				$saved[] = $new_value;
			}
			$settings[ $set_key ] = array_values( array_unique( $saved ) );
			update_option( SE_OPTION_SETTINGS, $settings );

			foreach ( $meta as $uid => $m_item ) {
				if ( ! empty( $m_item[ $meta_key ] ) && is_array( $m_item[ $meta_key ] ) && in_array( $value, $m_item[ $meta_key ], true ) ) {
					$updated = array_map(
						function ( $item ) use ( $value, $new_value ) {
							return ( $item === $value ) ? $new_value : $item;
						},
						$m_item[ $meta_key ]
					);
					$meta[ $uid ][ $meta_key ] = array_values( array_unique( $updated ) );
				}
			}
			update_option( SE_OPTION_META, $meta );
		}

		$counts = self::get_taxonomy_counts();
		wp_send_json_success( $counts );
	}

	/**
	 * AJAX: Create or update a native local (non-feed) WordPress event.
	 */
	public static function ajax_save_local_event() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$uid        = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$start_time = isset( $_POST['start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['start_time'] ) ) : '09:00';
		$end_time   = isset( $_POST['end_time'] ) ? sanitize_text_field( wp_unslash( $_POST['end_time'] ) ) : '17:00';
		$allday     = ! empty( $_POST['allday'] ) ? 1 : 0;
		$location   = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$repeat     = isset( $_POST['repeat'] ) ? sanitize_key( wp_unslash( $_POST['repeat'] ) ) : 'none';
		$desc       = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( '' === $title || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
			wp_send_json_error( array( 'message' => 'Title and valid Start Date are required.' ), 400 );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
			$end_date = $start_date;
		}
		if ( ! in_array( $repeat, array( 'none', 'weekly', 'monthly' ), true ) ) {
			$repeat = 'none';
		}

		$locals = se_get_local_events();
		if ( '' === $uid || 0 !== strpos( $uid, 'local_' ) ) {
			$uid = 'local_' . wp_generate_password( 10, false, false );
		}

		$locals[ $uid ] = array(
			'title'       => $title,
			'start_date'  => $start_date,
			'end_date'    => $end_date,
			'start_time'  => $start_time,
			'end_time'    => $end_time,
			'allday'      => $allday,
			'location'    => $location,
			'repeat'      => $repeat,
			'description' => $desc,
		);

		update_option( SE_OPTION_LOCAL, $locals );
		wp_send_json_success( array( 'uid' => $uid ) );
	}

	/**
	 * AJAX: Delete a native local event.
	 */
	public static function ajax_delete_local_event() {
		$uid   = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$locals = se_get_local_events();
		unset( $locals[ $uid ] );
		update_option( SE_OPTION_LOCAL, $locals );

		$meta = se_get_event_meta();
		unset( $meta[ $uid ] );
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success( array( 'deleted' => true ) );
	}

	/**
	 * AJAX: Force refresh Google Calendar .ics feed.
	 */
	public static function ajax_sync_now() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$feed = SE_ICS::get_feed_data( true );
		if ( ! empty( $feed['error'] ) ) {
			wp_send_json_error( array( 'message' => $feed['error'] ), 400 );
		}

		wp_send_json_success(
			array(
				'series_count' => count( $feed['series'] ?? array() ),
				'occ_count'    => count( $feed['occurrences'] ?? array() ),
			)
		);
	}

	/**
	 * AJAX: Live Preview on Settings page.
	 */
	public static function ajax_preview() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$raw          = isset( $_POST['se_settings'] ) && is_array( $_POST['se_settings'] ) ? wp_unslash( $_POST['se_settings'] ) : array();
		$s            = self::sanitize_settings( $raw );
		$pv           = isset( $_POST['se_pv'] ) && is_array( $_POST['se_pv'] ) ? wp_unslash( $_POST['se_pv'] ) : array();
		$starred_only = ! empty( $pv['starred_only'] );

		$pg_mode = sanitize_key( $pv['pagination'] ?? 'none' );
		if ( ! in_array( $pg_mode, array( 'none', 'finish_month', 'pages', 'more' ), true ) ) {
			$pg_mode = 'none';
		}
		$raw_limit = absint( $pv['limit'] ?? ( $starred_only ? 0 : 25 ) );
		$is_client_pg = in_array( $pg_mode, array( 'pages', 'more' ), true ) && $raw_limit > 0;

		$args = array(
			'starred_only'         => $starred_only,
			'layout'               => sanitize_key( $pv['layout'] ?? ( $starred_only ? 'pills' : 'showcase' ) ),
			'limit'                => $is_client_pg ? 0 : $raw_limit,
			'pagination'           => $pg_mode,
			'per_page'             => $is_client_pg ? $raw_limit : 0,
			'min_events'           => absint( $pv['min_events'] ?? 0 ),
			'window'               => sanitize_key( $pv['window'] ?? 'rolling' ),
			'rolling_days'         => max( 1, absint( $pv['rolling_days'] ?? 30 ) ),
			'window_extend'        => 'end_of_month',
			'recurring'            => sanitize_key( $pv['recurring'] ?? 'smart' ),
			'merge_same_title'     => ! empty( $pv['merge_same_title'] ),
			'show_image'           => ! empty( $pv['show_image'] ),
			'placeholder_image'    => ! empty( $pv['placeholder_image'] ),
			'show_date'            => ! empty( $pv['show_date'] ),
			'show_time'            => ! empty( $pv['show_time'] ),
			'show_location'        => ! empty( $pv['show_location'] ),
			'show_excerpt'         => ! empty( $pv['show_excerpt'] ),
			'click_mode'           => sanitize_key( $pv['click_mode'] ?? 'expand' ),
			'calendar_links'       => sanitize_key( $pv['calendar_links'] ?? 'both' ),
			'calendar'             => sanitize_text_field( $pv['calendar'] ?? '' ),
			'header'               => wp_kses_post( $pv['header'] ?? '' ),
			'subheader'            => wp_kses_post( $pv['subheader'] ?? '' ),
			'month_headers'        => ! empty( $pv['month_headers'] ),
			'month_header_tpl'     => sanitize_text_field( $pv['month_header_tpl'] ?? '{month} {year}' ),
			'accent'               => sanitize_hex_color( $pv['accent'] ?? '' ) ?: '',
			'preset'               => sanitize_key( $pv['preset'] ?? '' ),
			'show_search'          => ! empty( $pv['show_search'] ),
			'show_calendar_filter' => ! empty( $pv['show_calendar_filter'] ),
			'show_tax_filters'     => ! empty( $pv['show_tax_filters'] ),
			'width'                => sanitize_text_field( $pv['width'] ?? '' ),
			'height'               => sanitize_text_field( $pv['height'] ?? '' ),
			'scroll'               => ! empty( $pv['scroll'] ),
			'more_text'            => $s['more_text'],
			'ical_text'            => $s['ical_text'],
			'fallback_image'       => $s['fallback_image'],
			'empty_text'           => $s['empty_text'],
			'view_all_url'         => esc_url_raw( $pv['view_all_url'] ?? ( $starred_only ? $s['view_all_url'] : $s['full_view_all_url'] ) ),
			'view_all_text'        => sanitize_text_field( $pv['view_all_text'] ?? ( $starred_only ? $s['view_all_text'] : $s['full_view_all_text'] ) ),
			'template'         => $s['powerfield_tpl'],
			'extra_class'      => 'se-preview-instance',
		);

		$events = SE_Query::get_events( $args );
		$html   = empty( $events )
			? '<p class="description">' . esc_html__( 'No matching events found. Paste your calendar feed URL above, click Save All Settings, or star some events under Starlight → Events.', 'starlight-events' ) . '</p>'
			: SE_Shortcode::wrap_box( SE_Shortcode::render_layout( $events, $args ), $args, $events );

		$s_pv = $s;
		if ( isset( $pv['container_bg'] ) && '' !== $pv['container_bg'] ) {
			$s_pv['container_bg'] = sanitize_key( $pv['container_bg'] );
		} elseif ( ! $starred_only ) {
			$s_pv['container_bg'] = $s['full_container_bg'];
		}
		$css = SE_Shortcode::build_theme_css( $s_pv, '#se-preview-stage .se-outer', true );

		wp_send_json_success(
			array(
				'html'  => $html,
				'css'   => $css,
				'count' => count( $events ),
			)
		);
	}

	/**
	 * Render Events (Star & Images) admin table.
	 */
	public static function render_events_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = se_get_settings();
		$feed     = SE_ICS::get_feed_data( false );
		$local    = SE_Query::get_local_expanded();
		$series   = array_merge( $feed['series'] ?? array(), $local['series'] ?? array() );
		usort(
			$series,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		$meta       = se_get_event_meta();
		$local_defs = se_get_local_events();
		$nonce      = wp_create_nonce( 'se_admin_nonce' );
		$filter     = isset( $_GET['se_filter'] ) ? sanitize_key( $_GET['se_filter'] ) : '';
		$src_filter = isset( $_GET['se_src'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['se_src'] ) ) ) : '';

		$available_sources = array();
		$has_local_events  = false;
		foreach ( $series as $ev ) {
			$is_loc = ( isset( $ev['source'] ) && 'local' === $ev['source'] );
			if ( $is_loc ) {
				$has_local_events = true;
			}
			$b = $ev['source_badge'] ?? ( $is_loc ? 'WP' : 'ICS' );
			if ( '' !== $b ) {
				$available_sources[ strtolower( $b ) ] = $b;
			}
		}
		?>
		<div class="wrap se-admin-wrap">
			<h1 class="wp-heading-inline">&#9733; <?php esc_html_e( 'Starlight — Events', 'starlight-events' ); ?></h1>
			<button type="button" id="se-add-local-btn" class="page-title-action" data-nonce="<?php echo esc_attr( $nonce ); ?>">
				+ <?php esc_html_e( 'Add Local Event', 'starlight-events' ); ?>
			</button>
			<button type="button" id="se-sync-now" class="page-title-action" data-nonce="<?php echo esc_attr( $nonce ); ?>">
				<?php esc_html_e( 'Sync Calendar Feeds', 'starlight-events' ); ?>
			</button>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=starlight-events-settings' ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Settings & Live Preview', 'starlight-events' ); ?>
			</a>
			<span id="se-sync-status" class="description" style="margin-left:10px;">
				<?php
				if ( ! empty( $feed['synced_at'] ) ) {
					printf(
						esc_html__( 'Last synced: %s (%d events)', 'starlight-events' ),
						esc_html( wp_date( 'M j, g:i A', (int) $feed['synced_at'] ) ),
						count( $series )
					);
				}
				?>
			</span>
			<hr class="wp-header-end" />

			<?php if ( '' === trim( (string) $settings['calendar_url'] ) ) : ?>
				<div class="notice notice-info">
					<p>
						<?php esc_html_e( 'Paste your Google Calendar URL in', 'starlight-events' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=starlight-events-settings' ) ); ?>"><?php esc_html_e( 'Settings & Preview', 'starlight-events' ); ?></a>
						<?php esc_html_e( 'to pull your events automatically.', 'starlight-events' ); ?>
					</p>
				</div>
			<?php elseif ( ! empty( $feed['error'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $feed['error'] ); ?></p></div>
			<?php endif; ?>

			<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin:8px 0;">
				<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
					<ul class="subsubsub" style="margin:0;">
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=starlight-events' ) ); ?>" class="<?php echo '' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'All Upcoming', 'starlight-events' ); ?></a> |</li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=starlight-events&se_filter=starred' ) ); ?>" class="<?php echo 'starred' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'Starred Only (★)', 'starlight-events' ); ?></a> |</li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=starlight-events&se_filter=muted' ) ); ?>" class="<?php echo 'muted' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'Muted', 'starlight-events' ); ?></a></li>
					</ul>
					<div style="display:inline-flex;align-items:center;gap:6px;">
						<select id="se-bulk-action" aria-label="<?php esc_attr_e( 'Bulk Actions', 'starlight-events' ); ?>">
							<option value=""><?php esc_html_e( 'Bulk Actions', 'starlight-events' ); ?></option>
							<option value="star">&#9733; <?php esc_html_e( 'Star Selected', 'starlight-events' ); ?></option>
							<option value="unstar">&#9734; <?php esc_html_e( 'Unstar Selected', 'starlight-events' ); ?></option>
							<option value="mute"><?php esc_html_e( 'Mute (Hide) Selected', 'starlight-events' ); ?></option>
							<option value="unmute"><?php esc_html_e( 'Unmute (Show) Selected', 'starlight-events' ); ?></option>
							<option value="hide_placeholder"><?php esc_html_e( 'Hide Placeholders', 'starlight-events' ); ?></option>
							<option value="show_placeholder"><?php esc_html_e( 'Show Placeholders', 'starlight-events' ); ?></option>
							<option value="cal_show"><?php esc_html_e( 'Show Add to Calendar Buttons', 'starlight-events' ); ?></option>
							<option value="cal_hide"><?php esc_html_e( 'Hide Add to Calendar Buttons', 'starlight-events' ); ?></option>
							<?php if ( $has_local_events ) : ?>
								<option value="delete_local"><?php esc_html_e( 'Delete Selected (Local WP)', 'starlight-events' ); ?></option>
							<?php endif; ?>
						</select>
						<button type="button" id="se-bulk-apply" class="button button-small" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Apply', 'starlight-events' ); ?></button>
					</div>
				</div>
				<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
					<label style="display:inline-flex;align-items:center;gap:4px;font-size:12px;">
						<span><?php esc_html_e( 'Image Placeholder:', 'starlight-events' ); ?></span>
						<select id="se-events-placeholder-theme" data-nonce="<?php echo esc_attr( $nonce ); ?>">
							<?php $ph_cur = $settings['placeholder_theme'] ?? 'match'; ?>
							<option value="match" <?php selected( $ph_cur, 'match' ); ?>><?php esc_html_e( 'Match Starred Theme', 'starlight-events' ); ?></option>
							<option value="auto" <?php selected( $ph_cur, 'auto' ); ?>><?php esc_html_e( 'Auto by Season', 'starlight-events' ); ?></option>
							<option value="accent" <?php selected( $ph_cur, 'accent' ); ?>><?php esc_html_e( 'Plain (Accent Color)', 'starlight-events' ); ?></option>
							<option value="holiday" <?php selected( $ph_cur, 'holiday' ); ?>><?php esc_html_e( 'Holiday', 'starlight-events' ); ?></option>
							<option value="winter" <?php selected( $ph_cur, 'winter' ); ?>><?php esc_html_e( 'Winter', 'starlight-events' ); ?></option>
							<option value="spring" <?php selected( $ph_cur, 'spring' ); ?>><?php esc_html_e( 'Spring', 'starlight-events' ); ?></option>
							<option value="summer" <?php selected( $ph_cur, 'summer' ); ?>><?php esc_html_e( 'Summer', 'starlight-events' ); ?></option>
							<option value="autumn" <?php selected( $ph_cur, 'autumn' ); ?>><?php esc_html_e( 'Autumn', 'starlight-events' ); ?></option>
							<option value="dark" <?php selected( $ph_cur, 'dark' ); ?>><?php esc_html_e( 'Classic Dark', 'starlight-events' ); ?></option>
							<option value="light" <?php selected( $ph_cur, 'light' ); ?>><?php esc_html_e( 'Soft Light', 'starlight-events' ); ?></option>
							<option value="none" <?php selected( $ph_cur, 'none' ); ?>><?php esc_html_e( 'None (Off)', 'starlight-events' ); ?></option>
						</select>
					</label>
					<?php if ( count( $available_sources ) > 1 ) : ?>
						<select id="se-events-source-filter" aria-label="<?php esc_attr_e( 'Filter by calendar source', 'starlight-events' ); ?>">
							<option value=""><?php esc_html_e( 'All Calendars (Combined)', 'starlight-events' ); ?></option>
							<?php foreach ( $available_sources as $s_key => $s_label ) : ?>
								<?php $s_name = ( 'wp' === $s_key ) ? __( 'Local WP', 'starlight-events' ) : $s_label; ?>
								<option value="<?php echo esc_attr( $s_key ); ?>" <?php selected( $src_filter, $s_key ); ?>><?php echo esc_html( $s_name ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
					<input type="search" id="se-events-search" class="regular-text" style="width:200px;" placeholder="<?php esc_attr_e( 'Search events…', 'starlight-events' ); ?>" />
				</div>
			</div>

			<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:6px 0 10px;padding:8px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">
				<label for="se-exclude-rules" style="font-weight:600;font-size:12px;"><?php esc_html_e( 'Exclude Rules:', 'starlight-events' ); ?></label>
				<input type="text" id="se-exclude-rules" class="regular-text" style="flex:1 1 320px;max-width:560px;" value="<?php echo esc_attr( (string) ( $settings['event_exclude_rules'] ?? '' ) ); ?>" placeholder="Staff*, *Rehearsal*, %Private%, G:Board Meeting" />
				<button type="button" id="se-save-rules-btn" class="button button-small" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Save Rules', 'starlight-events' ); ?></button>
				<span id="se-rules-status" class="description" style="font-size:11px;"></span>
				<span class="description" style="font-size:11px;"><?php esc_html_e( 'Comma-separated. Supports * or % wildcards (LIKE-style) and optional source prefix (e.g. G:*Rehearsal*).', 'starlight-events' ); ?></span>
			</div>

			<table class="wp-list-table widefat fixed striped table-view-list">
				<thead>
					<tr>
						<th style="width:36px;text-align:center;vertical-align:middle;padding:8px 4px;"><input type="checkbox" id="se-select-all" style="margin:0;" aria-label="<?php esc_attr_e( 'Select all visible events', 'starlight-events' ); ?>" /></th>
						<th style="width:44px;text-align:center;">
							<button type="button" id="se-bulk-star-btn" class="se-star-btn se-bulk-star-btn" data-nonce="<?php echo esc_attr( $nonce ); ?>" title="<?php esc_attr_e( 'Star or unstar all visible events', 'starlight-events' ); ?>">&#9734;</button>
						</th>
						<th style="width:36px;text-align:center;" title="<?php esc_attr_e( 'Show Add to Calendar buttons', 'starlight-events' ); ?>">
							<span class="dashicons dashicons-calendar-alt" style="font-size:16px;width:16px;height:16px;color:#64748b;vertical-align:middle;"></span>
						</th>
						<th style="width:36px;text-align:center;" title="<?php esc_attr_e( 'Show or Mute event on frontend', 'starlight-events' ); ?>">
							<span class="dashicons dashicons-visibility" style="font-size:16px;width:16px;height:16px;color:#64748b;vertical-align:middle;"></span>
						</th>
						<th style="width:76px;"><?php esc_html_e( 'Source', 'starlight-events' ); ?></th>
						<th><?php esc_html_e( 'Event Title', 'starlight-events' ); ?></th>
						<th style="width:185px;"><?php esc_html_e( 'Categories / Tags', 'starlight-events' ); ?></th>
						<th style="width:165px;"><?php esc_html_e( 'Next Date & Time', 'starlight-events' ); ?></th>
						<th style="width:90px;"><?php esc_html_e( 'Repeat', 'starlight-events' ); ?></th>
						<th style="width:175px;"><?php esc_html_e( 'Event Image', 'starlight-events' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $series ) ) : ?>
						<tr><td colspan="10"><?php esc_html_e( 'No upcoming events found. Add a calendar feed in Settings or click + Add Local Event.', 'starlight-events' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $series as $ev ) : ?>
							<?php
							$uid        = $ev['uid'];
							$is_starred = ! empty( $meta[ $uid ]['starred'] );
							$is_local   = ( isset( $ev['source'] ) && 'local' === $ev['source'] );
							$badge      = $ev['source_badge'] ?? ( $is_local ? 'WP' : 'ICS' );
							$vis_state  = se_resolve_event_visibility_state( $uid, (string) $ev['title'], (string) $ev['location'], (string) $badge, $meta[ $uid ] ?? array(), $settings );
							$is_muted   = ! empty( $vis_state['hidden'] );
							if ( 'starred' === $filter && ! $is_starred ) {
								continue;
							}
							if ( 'muted' === $filter && ! $is_muted ) {
								continue;
							}
							if ( '' !== $src_filter && strtolower( $badge ) !== $src_filter ) {
								continue;
							}
							$img_url = $meta[ $uid ]['image_url'] ?? '';
							if ( '' === $img_url && ! empty( $meta[ $uid ]['image_id'] ) ) {
								$img_url = (string) wp_get_attachment_image_url( (int) $meta[ $uid ]['image_id'], 'thumbnail' );
							}
							$desc_ov           = $meta[ $uid ]['desc_override'] ?? '';
							$more_url          = $meta[ $uid ]['more_url'] ?? '';
							$ev_cats           = isset( $meta[ $uid ]['categories'] ) && is_array( $meta[ $uid ]['categories'] ) ? $meta[ $uid ]['categories'] : array();
							$ev_tags           = isset( $meta[ $uid ]['tags'] ) && is_array( $meta[ $uid ]['tags'] ) ? $meta[ $uid ]['tags'] : array();
							$local_ev          = $is_local && isset( $local_defs[ $uid ] ) ? $local_defs[ $uid ] : array();
							$placeholder_title = trim( (string) preg_replace( '/\s*\([^)]*\)/', '', (string) $ev['title'] ) ) ?: (string) $ev['title'];
							$accent_hex        = ! empty( $settings['accent_color'] ) ? $settings['accent_color'] : '#8c2318';
							$tax_search        = implode( ' ', array_merge( $ev_cats, $ev_tags ) );
							?>
							<tr data-se-admin-search="<?php echo esc_attr( strtolower( $ev['title'] . ' ' . $ev['location'] . ' ' . $badge . ' ' . $ev['repeat_label'] . ' ' . $tax_search ) ); ?>" data-se-admin-src="<?php echo esc_attr( strtolower( $badge ) ); ?>" style="<?php echo $is_muted ? 'opacity:0.55;' : ''; ?>">
								<td style="text-align:center;vertical-align:middle;padding:8px 4px;">
									<input type="checkbox" class="se-row-chk" style="margin:0;" value="<?php echo esc_attr( $uid ); ?>" data-is-local="<?php echo $is_local ? '1' : '0'; ?>" aria-label="<?php esc_attr_e( 'Select event', 'starlight-events' ); ?>" />
								</td>
								<td style="text-align:center;">
									<button type="button" class="se-star-btn <?php echo $is_starred ? 'is-starred' : ''; ?>" data-uid="<?php echo esc_attr( $uid ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" aria-pressed="<?php echo $is_starred ? 'true' : 'false'; ?>">
										<?php echo $is_starred ? '&#9733;' : '&#9734;'; ?>
									</button>
								</td>
								<?php
								$cal_state = se_resolve_calendar_links_state( $uid, (string) $ev['title'], $meta[ $uid ] ?? array(), $settings );
								$cal_tip   = __( 'Show Add to Calendar buttons', 'starlight-events' );
								if ( 'keyword' === $cal_state['reason'] ) {
									/* translators: %s: matched keyword */
									$cal_tip = sprintf( __( 'Add to Calendar buttons: Hidden (matched "%s") — click to override', 'starlight-events' ), $cal_state['keyword'] );
								} elseif ( 'manual_off' === $cal_state['reason'] ) {
									$cal_tip = __( 'Add to Calendar buttons: Off (manual) — click to enable', 'starlight-events' );
								} elseif ( 'default_off' === $cal_state['reason'] ) {
									$cal_tip = __( 'Add to Calendar buttons: Off (default) — click to enable', 'starlight-events' );
								} else {
									$cal_tip = __( 'Show Add to Calendar buttons: On — click to hide', 'starlight-events' );
								}
								?>
								<td style="text-align:center;">
									<button type="button" class="se-cal-toggle-btn <?php echo $cal_state['show'] ? 'is-active' : ''; ?>" data-uid="<?php echo esc_attr( $uid ); ?>" data-title="<?php echo esc_attr( $ev['title'] ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" aria-pressed="<?php echo $cal_state['show'] ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $cal_tip ); ?>" style="background:none;border:none;cursor:pointer;padding:2px;color:<?php echo $cal_state['show'] ? '#2271b1' : '#cbd5e1'; ?>;">
										<span class="dashicons dashicons-calendar-alt" style="font-size:17px;width:17px;height:17px;"></span>
									</button>
								</td>
								<?php
								$mute_tip = __( 'Visible on site — click to mute', 'starlight-events' );
								if ( 'rule' === $vis_state['reason'] ) {
									/* translators: %s: matched rule */
									$mute_tip = sprintf( __( 'Muted by rule "%s" — click to force show', 'starlight-events' ), $vis_state['rule'] );
								} elseif ( 'manual_off' === $vis_state['reason'] ) {
									$mute_tip = __( 'Muted (manual) — click to unmute', 'starlight-events' );
								} elseif ( 'manual_on' === $vis_state['reason'] ) {
									$mute_tip = __( 'Visible (manual override) — click to mute', 'starlight-events' );
								}
								?>
								<td style="text-align:center;">
									<button type="button" class="se-mute-btn <?php echo $is_muted ? 'is-muted' : ''; ?>" data-uid="<?php echo esc_attr( $uid ); ?>" data-title="<?php echo esc_attr( $ev['title'] ); ?>" data-location="<?php echo esc_attr( $ev['location'] ); ?>" data-badge="<?php echo esc_attr( $badge ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" aria-pressed="<?php echo $is_muted ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $mute_tip ); ?>" style="background:none;border:none;cursor:pointer;padding:2px;color:<?php echo $is_muted ? '#dc2626' : '#64748b'; ?>;">
										<span class="dashicons <?php echo $is_muted ? 'dashicons-hidden' : 'dashicons-visibility'; ?>" style="font-size:17px;width:17px;height:17px;"></span>
									</button>
								</td>
								<td>
									<div style="display:inline-flex;align-items:center;gap:4px;">
										<span class="se-source-badge <?php echo $is_local ? 'is-local' : 'is-feed'; ?>" title="<?php echo $is_local ? esc_attr__( 'Local WordPress Event (Editable)', 'starlight-events' ) : esc_attr__( 'Synced from external calendar (Title/Dates locked)', 'starlight-events' ); ?>">
											<?php echo esc_html( $badge ); ?>
										</span>
										<?php if ( ! $is_local ) : ?>
											<span class="dashicons dashicons-lock" style="font-size:14px;width:14px;height:14px;color:#94a3b8;" title="<?php esc_attr_e( 'Title & schedule locked to source calendar', 'starlight-events' ); ?>"></span>
										<?php endif; ?>
									</div>
								</td>
								<td>
									<div style="display:flex;flex-direction:column;gap:3px;">
										<button type="button" class="button-link se-edit-details-btn"
											style="font-weight:600;text-align:left;text-decoration:none;color:#1d2327;padding:0;"
											data-uid="<?php echo esc_attr( $uid ); ?>"
											data-title="<?php echo esc_attr( $ev['title'] ); ?>"
											data-is-local="<?php echo $is_local ? '1' : '0'; ?>"
											data-local-event="<?php echo $is_local ? esc_attr( wp_json_encode( $local_ev ) ) : ''; ?>"
											data-feed-desc="<?php echo esc_attr( $ev['description'] ); ?>"
											data-desc-override="<?php echo esc_attr( $desc_ov ); ?>"
											data-more-url="<?php echo esc_attr( $more_url ); ?>"
											data-categories="<?php echo esc_attr( wp_json_encode( array_values( $ev_cats ) ) ); ?>"
											data-tags="<?php echo esc_attr( wp_json_encode( array_values( $ev_tags ) ) ); ?>"
											data-nonce="<?php echo esc_attr( $nonce ); ?>">
											<?php echo esc_html( $ev['title'] ); ?> <span aria-hidden="true" style="color:#2271b1;">&#9998;</span>
										</button>
										<?php if ( ! empty( $ev['location'] ) ) : ?>
											<div style="font-size:12px;color:#64748b;font-weight:400;line-height:1.35;word-break:break-word;">
												<?php echo esc_html( $ev['location'] ); ?>
											</div>
										<?php endif; ?>
									</div>
								</td>
								<td>
									<?php if ( empty( $ev_cats ) && empty( $ev_tags ) ) : ?>
										&mdash;
									<?php else : ?>
										<?php if ( ! empty( $ev_cats ) ) : ?>
											<div class="se-tax-row">
												<?php foreach ( $ev_cats as $cat_name ) : ?>
													<button type="button" class="se-tax-cat-pill"><?php echo esc_html( $cat_name ); ?></button>
												<?php endforeach; ?>
											</div>
										<?php endif; ?>
										<?php if ( ! empty( $ev_tags ) ) : ?>
											<div class="se-tax-row" style="margin-top:3px;">
												<?php foreach ( $ev_tags as $tag_name ) : ?>
													<button type="button" class="se-tax-tag-pill">#<?php echo esc_html( $tag_name ); ?></button>
												<?php endforeach; ?>
											</div>
										<?php endif; ?>
									<?php endif; ?>
								</td>
								<td>
									<div><?php echo esc_html( wp_date( 'M j, Y', (int) $ev['tstart'] ) ); ?></div>
									<div class="description"><?php echo $ev['allday'] ? esc_html__( 'All Day', 'starlight-events' ) : esc_html( wp_date( 'g:i A', (int) $ev['tstart'] ) ); ?></div>
								</td>
								<td><?php echo $ev['repeat_label'] ? esc_html( $ev['repeat_label'] ) : '&mdash;'; ?></td>
								<td>
									<?php
									$ph_style  = SE_Shortcode::resolve_placeholder_style( $settings );
									$ph_hidden = ! empty( $meta[ $uid ]['hide_placeholder'] );
									?>
									<div class="se-img-cell" data-uid="<?php echo esc_attr( $uid ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-placeholder-title="<?php echo esc_attr( $placeholder_title ); ?>" data-accent="<?php echo esc_attr( $accent_hex ); ?>" data-ph-bg="<?php echo esc_attr( $ph_style['bg'] ); ?>" data-ph-color="<?php echo esc_attr( $ph_style['color'] ); ?>">
										<?php if ( '' !== $img_url ) : ?>
											<img src="<?php echo esc_url( $img_url ); ?>" alt="" class="se-admin-thumb" />
										<?php elseif ( ! $ph_hidden && 'none' !== ( $settings['placeholder_theme'] ?? 'match' ) ) : ?>
											<div class="se-admin-thumb-placeholder" style="background:<?php echo esc_attr( $ph_style['bg'] ); ?>;color:<?php echo esc_attr( $ph_style['color'] ); ?>;" title="<?php esc_attr_e( 'Title Placeholder', 'starlight-events' ); ?>">
												<span><?php echo esc_html( $placeholder_title ); ?></span>
											</div>
										<?php endif; ?>
										<button type="button" class="button button-small se-icon-btn se-pick-img" title="<?php echo $img_url ? esc_attr__( 'Change Image', 'starlight-events' ) : esc_attr__( 'Set Image', 'starlight-events' ); ?>" aria-label="<?php echo $img_url ? esc_attr__( 'Change Image', 'starlight-events' ) : esc_attr__( 'Set Image', 'starlight-events' ); ?>">
											<span class="dashicons <?php echo $img_url ? 'dashicons-edit' : 'dashicons-format-image'; ?>"></span>
										</button>
										<?php if ( '' !== $img_url ) : ?>
											<button type="button" class="button button-small se-icon-btn se-clear-img" style="color:#b91c1c;" title="<?php esc_attr_e( 'Remove Image', 'starlight-events' ); ?>" aria-label="<?php esc_attr_e( 'Remove Image', 'starlight-events' ); ?>">
												<span class="dashicons dashicons-no-alt"></span>
											</button>
										<?php else : ?>
											<button type="button" class="button button-small se-icon-btn se-hide-placeholder-btn" style="color:#64748b;" title="<?php echo $ph_hidden ? esc_attr__( 'Show Placeholder', 'starlight-events' ) : esc_attr__( 'Hide Placeholder', 'starlight-events' ); ?>" aria-label="<?php echo $ph_hidden ? esc_attr__( 'Show Placeholder', 'starlight-events' ) : esc_attr__( 'Hide Placeholder', 'starlight-events' ); ?>">
												<span class="dashicons <?php echo $ph_hidden ? 'dashicons-visibility' : 'dashicons-hidden'; ?>"></span>
											</button>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<?php
			$tax_counts  = self::get_taxonomy_counts();
			$all_ev_cats = $tax_counts['categories'];
			$all_ev_tags = $tax_counts['tags'];
			?>
			<datalist id="se-cat-datalist">
				<?php foreach ( array_keys( $all_ev_cats ) as $cn ) : ?>
					<option value="<?php echo esc_attr( $cn ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<datalist id="se-tag-datalist">
				<?php foreach ( array_keys( $all_ev_tags ) as $tn ) : ?>
					<option value="<?php echo esc_attr( $tn ); ?>"></option>
				<?php endforeach; ?>
			</datalist>

			<!-- Modal: Add / Edit Local Event -->
			<div id="se-local-modal" class="se-modal" hidden>
				<div class="se-modal-box">
					<h2 id="se-local-modal-title" style="margin-top:0;"><?php esc_html_e( 'Add Local Event', 'starlight-events' ); ?></h2>
					<input type="hidden" id="se-local-uid" value="" />
					<p><label><strong><?php esc_html_e( 'Title *', 'starlight-events' ); ?></strong><br /><input type="text" id="se-local-title" class="large-text" /></label></p>
					<div style="display:grid;grid-template-columns:1fr 110px 1fr 110px;gap:8px;">
						<label><strong><?php esc_html_e( 'Start Date *', 'starlight-events' ); ?></strong><input type="date" id="se-local-start-date" style="width:100%;" /></label>
						<label><strong><?php esc_html_e( 'Start Time', 'starlight-events' ); ?></strong><input type="time" id="se-local-start-time" value="09:00" style="width:100%;" /></label>
						<label><strong><?php esc_html_e( 'End Date', 'starlight-events' ); ?></strong><input type="date" id="se-local-end-date" style="width:100%;" /></label>
						<label><strong><?php esc_html_e( 'End Time', 'starlight-events' ); ?></strong><input type="time" id="se-local-end-time" value="17:00" style="width:100%;" /></label>
					</div>
					<p style="display:flex;gap:16px;align-items:center;">
						<label><input type="checkbox" id="se-local-allday" /> <?php esc_html_e( 'All Day Event', 'starlight-events' ); ?></label>
						<label><?php esc_html_e( 'Repeat:', 'starlight-events' ); ?>
							<select id="se-local-repeat">
								<option value="none"><?php esc_html_e( 'None', 'starlight-events' ); ?></option>
								<option value="weekly"><?php esc_html_e( 'Weekly', 'starlight-events' ); ?></option>
								<option value="monthly"><?php esc_html_e( 'Monthly', 'starlight-events' ); ?></option>
							</select>
						</label>
					</p>
					<p><label><strong><?php esc_html_e( 'Location', 'starlight-events' ); ?></strong><br /><input type="text" id="se-local-location" class="large-text" /></label></p>
					<p><label><strong><?php esc_html_e( 'Description', 'starlight-events' ); ?></strong><br /><textarea id="se-local-desc" rows="3" class="large-text"></textarea></label></p>
					<div style="display:flex;gap:8px;justify-content:flex-end;">
						<button type="button" class="button se-modal-close"><?php esc_html_e( 'Cancel', 'starlight-events' ); ?></button>
						<button type="button" id="se-local-save" class="button button-primary"><?php esc_html_e( 'Save Event', 'starlight-events' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Settings & Live Preview page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = se_get_settings();
		$nonce = wp_create_nonce( 'se_admin_nonce' );
		?>
		<div class="wrap se-settings-wrap">
			<h1>&#9733; <?php esc_html_e( 'Starlight — Settings & Live Preview', 'starlight-events' ); ?></h1>
			<?php settings_errors(); ?>
			<p class="description">
				<?php esc_html_e( 'Shortcodes:', 'starlight-events' ); ?>
				<code>[starlight_events]</code> <?php esc_html_e( '(Full Events List)', 'starlight-events' ); ?> &bull;
				<code>[starlight_events starred="true"]</code> <?php esc_html_e( '(Starred Highlights)', 'starlight-events' ); ?>
			</p>

			<form method="post" action="options.php" id="se-settings-form">
				<?php settings_fields( 'se_settings_group' ); ?>
				<?php
				$pv_keys = array(
					'layout', 'limit', 'pagination', 'min_events', 'window', 'rolling_days', 'recurring',
					'merge_same_title', 'show_date', 'show_time', 'show_image', 'placeholder_image', 'show_location', 'show_excerpt',
					'click_mode', 'calendar_links', 'container_bg', 'width', 'scroll', 'height', 'show_search', 'show_calendar_filter', 'show_tax_filters',
					'calendar', 'header', 'subheader', 'month_headers', 'month_header_tpl', 'accent_override', 'view_all_url', 'view_all_text',
					'full_layout', 'full_limit', 'full_pagination', 'full_recurring',
					'full_merge_same_title', 'full_show_date', 'full_show_time', 'full_show_image', 'full_placeholder_image', 'full_show_location', 'full_show_excerpt',
					'full_click_mode', 'full_calendar_links', 'full_container_bg', 'full_width', 'full_scroll', 'full_height', 'full_show_search', 'full_show_calendar_filter', 'full_show_tax_filters',
					'full_calendar', 'full_header', 'full_subheader', 'full_month_headers', 'full_month_header_tpl', 'full_accent_override', 'full_view_all_url', 'full_view_all_text',
				);
				foreach ( $pv_keys as $pk ) :
					?>
					<input type="hidden" id="se_save_<?php echo esc_attr( $pk ); ?>" name="se_settings[<?php echo esc_attr( $pk ); ?>]" value="<?php echo esc_attr( (string) ( $s[ $pk ] ?? '' ) ); ?>" />
				<?php endforeach; ?>

			<div class="se-settings-grid">
			<div class="se-settings-col">

				<h2 class="title"><?php esc_html_e( '1. Calendar Feeds (.ics / Google / Outlook / iCal)', 'starlight-events' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="se_calendar_url"><?php esc_html_e( 'Calendar Feed URLs', 'starlight-events' ); ?></label></th>
						<td>
							<textarea id="se_calendar_url" name="se_settings[calendar_url]" rows="3" class="large-text code" placeholder="https://calendar.google.com/calendar/u/0?cid=...&#10;O | https://outlook.office365.com/.../calendar.ics"><?php echo esc_textarea( $s['calendar_url'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One feed per line (Google cid=, .ics URL, or Calendar ID). Optional badge prefix: "G | https://..." or "ICS | https://...".', 'starlight-events' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="se_cache_minutes"><?php esc_html_e( 'Auto-Refresh Interval', 'starlight-events' ); ?></label></th>
						<td><input type="number" id="se_cache_minutes" name="se_settings[cache_minutes]" value="<?php echo esc_attr( $s['cache_minutes'] ); ?>" min="5" max="1440" class="small-text" /> <?php esc_html_e( 'minutes', 'starlight-events' ); ?></td>
					</tr>
				</table>
				<?php $tax_counts = self::get_taxonomy_counts(); ?>
				<details class="se-rollup" id="se-tax-manager-rollup" style="margin-top:10px;margin-bottom:0;" data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<summary><?php esc_html_e( '2. Categories & Tags Manager (Pre-fill, Rename, or Delete)', 'starlight-events' ); ?></summary>
					<div class="se-rollup-body">
						<p class="description" style="margin-top:0;"><?php esc_html_e( 'Pre-define Categories and Tags for event autocomplete, or rename/delete existing ones across all events.', 'starlight-events' ); ?></p>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;align-items:start;">
							<div>
								<strong style="display:block;margin-bottom:6px;"><?php esc_html_e( 'Categories', 'starlight-events' ); ?></strong>
								<div style="display:flex;gap:6px;margin-bottom:8px;">
									<input type="text" id="se-mgr-cat-input" placeholder="<?php esc_attr_e( 'Add category + Enter…', 'starlight-events' ); ?>" style="flex:1;min-width:0;" />
									<button type="button" class="button se-mgr-add-btn" data-kind="cat"><?php esc_html_e( 'Add', 'starlight-events' ); ?></button>
								</div>
								<div id="se-mgr-cat-list" style="display:flex;flex-wrap:wrap;gap:6px;">
									<?php foreach ( $tax_counts['categories'] as $cname => $ccount ) : ?>
										<span class="se-mgr-pill se-tax-cat-pill" data-kind="cat" data-val="<?php echo esc_attr( $cname ); ?>" data-count="<?php echo esc_attr( (string) $ccount ); ?>" style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;cursor:default;">
											<span><?php echo esc_html( $cname ); ?> <small style="opacity:.7;">(<?php echo esc_html( (string) $ccount ); ?>)</small></span>
											<button type="button" class="se-mgr-rename" title="<?php esc_attr_e( 'Rename', 'starlight-events' ); ?>" style="background:none;border:none;cursor:pointer;padding:0;color:inherit;font-size:12px;">&#9998;</button>
											<button type="button" class="se-mgr-del" title="<?php esc_attr_e( 'Delete', 'starlight-events' ); ?>" style="background:none;border:none;cursor:pointer;padding:0;color:inherit;font-weight:700;font-size:13px;">&times;</button>
										</span>
									<?php endforeach; ?>
								</div>
							</div>
							<div>
								<strong style="display:block;margin-bottom:6px;"><?php esc_html_e( 'Tags', 'starlight-events' ); ?></strong>
								<div style="display:flex;gap:6px;margin-bottom:8px;">
									<input type="text" id="se-mgr-tag-input" placeholder="<?php esc_attr_e( 'Add tag + Enter…', 'starlight-events' ); ?>" style="flex:1;min-width:0;" />
									<button type="button" class="button se-mgr-add-btn" data-kind="tag"><?php esc_html_e( 'Add', 'starlight-events' ); ?></button>
								</div>
								<div id="se-mgr-tag-list" style="display:flex;flex-wrap:wrap;gap:6px;">
									<?php foreach ( $tax_counts['tags'] as $tname => $tcount ) : ?>
										<span class="se-mgr-pill se-tax-tag-pill" data-kind="tag" data-val="<?php echo esc_attr( $tname ); ?>" data-count="<?php echo esc_attr( (string) $tcount ); ?>" style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;cursor:default;">
											<span>#<?php echo esc_html( $tname ); ?> <small style="opacity:.7;">(<?php echo esc_html( (string) $tcount ); ?>)</small></span>
											<button type="button" class="se-mgr-rename" title="<?php esc_attr_e( 'Rename', 'starlight-events' ); ?>" style="background:none;border:none;cursor:pointer;padding:0;color:inherit;font-size:12px;">&#9998;</button>
											<button type="button" class="se-mgr-del" title="<?php esc_attr_e( 'Delete', 'starlight-events' ); ?>" style="background:none;border:none;cursor:pointer;padding:0;color:inherit;font-weight:700;font-size:13px;">&times;</button>
										</span>
									<?php endforeach; ?>
								</div>
							</div>
						</div>
					</div>
				</details>

				<details class="se-rollup" id="se-advanced-left-rollup" style="margin-top:10px;margin-bottom:0;">
					<summary><?php esc_html_e( '3. Global Card Colors, Custom CSS & Link Labels (Applies to Both Views)', 'starlight-events' ); ?></summary>
					<div class="se-rollup-body">
						<div class="se-field-row">
							<label><?php esc_html_e( 'Accent:', 'starlight-events' ); ?> <input type="color" name="se_settings[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" /></label>
							<label><?php esc_html_e( 'Card BG:', 'starlight-events' ); ?> <input type="color" name="se_settings[bg_color]" value="<?php echo esc_attr( $s['bg_color'] ); ?>" /></label>
							<label><?php esc_html_e( 'Text:', 'starlight-events' ); ?> <input type="color" name="se_settings[text_color]" value="<?php echo esc_attr( $s['text_color'] ); ?>" /></label>
							<label><?php esc_html_e( 'Radius:', 'starlight-events' ); ?> <input type="text" name="se_settings[border_radius]" value="<?php echo esc_attr( $s['border_radius'] ); ?>" class="small-text" style="width:58px;" /></label>
							<label><?php esc_html_e( 'Gap:', 'starlight-events' ); ?> <input type="text" name="se_settings[gap]" value="<?php echo esc_attr( $s['gap'] ); ?>" class="small-text" style="width:54px;" /></label>
							<label><?php esc_html_e( 'Card Opacity:', 'starlight-events' ); ?>
								<input type="range" name="se_settings[card_opacity]" value="<?php echo esc_attr( $s['card_opacity'] ); ?>" min="20" max="100" step="1" class="se-range-slider" data-readout="se_card_op_val" style="width:80px;" />
								<span id="se_card_op_val"><?php echo esc_html( $s['card_opacity'] ); ?>%</span>
							</label>
							<label><?php esc_html_e( 'Box Shadow:', 'starlight-events' ); ?>
								<select name="se_settings[card_shadow]">
									<option value="none" <?php selected( $s['card_shadow'] ?? 'soft', 'none' ); ?>><?php esc_html_e( 'None', 'starlight-events' ); ?></option>
									<option value="soft" <?php selected( $s['card_shadow'] ?? 'soft', 'soft' ); ?>><?php esc_html_e( 'Soft', 'starlight-events' ); ?></option>
									<option value="elevated" <?php selected( $s['card_shadow'] ?? 'soft', 'elevated' ); ?>><?php esc_html_e( 'Elevated', 'starlight-events' ); ?></option>
								</select>
							</label>
						</div>
						<table class="form-table" role="presentation" style="margin:0;">
							<tr>
								<th scope="row"><?php esc_html_e( 'Add to Calendar Default', 'starlight-events' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="se_settings[default_calendar_links]" value="1" <?php checked( ! empty( $s['default_calendar_links'] ) ); ?> />
										<?php esc_html_e( 'Show "Add to Google / iCal Calendar" buttons by default (can still be toggled per event in the Events list)', 'starlight-events' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="se_cal_exclude_kw"><?php esc_html_e( 'Auto-Hide Keywords', 'starlight-events' ); ?></label></th>
								<td>
									<input type="text" id="se_cal_exclude_kw" name="se_settings[calendar_exclude_keywords]" value="<?php echo esc_attr( $s['calendar_exclude_keywords'] ?? 'closed, canceled, cancelled, postponed, no service, no meeting, office closed, tbd' ); ?>" class="regular-text" placeholder="closed, canceled, cancelled, postponed, no service, no meeting, office closed, tbd" />
									<p class="description"><?php esc_html_e( 'Comma-separated title keywords that automatically hide Add to Calendar buttons unless manually overridden per event.', 'starlight-events' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="se_event_exclude_rules"><?php esc_html_e( 'Event Exclude Rules', 'starlight-events' ); ?></label></th>
								<td>
									<input type="text" id="se_event_exclude_rules" name="se_settings[event_exclude_rules]" value="<?php echo esc_attr( $s['event_exclude_rules'] ?? '' ); ?>" class="regular-text" placeholder="Staff*, *Rehearsal*, %Private%, G:Board Meeting" />
									<p class="description"><?php esc_html_e( 'Comma-separated rules to mute matching events on the site. Supports * or % wildcards (LIKE-style) and optional source prefix (e.g. G:*Rehearsal*).', 'starlight-events' ); ?></p>
								</td>
							</tr>
							<tr id="se-row-google-label">
								<th scope="row"><?php esc_html_e( 'Google Label', 'starlight-events' ); ?></th>
								<td><input type="text" name="se_settings[more_text]" value="<?php echo esc_attr( $s['more_text'] ); ?>" class="regular-text" placeholder="Add to Google Calendar" /></td>
							</tr>
							<tr id="se-row-ical-label">
								<th scope="row"><?php esc_html_e( 'iCal Label', 'starlight-events' ); ?></th>
								<td><input type="text" name="se_settings[ical_text]" value="<?php echo esc_attr( $s['ical_text'] ); ?>" class="regular-text" placeholder="Add to iCal Calendar" /></td>
							</tr>
							<tr id="se-row-layout7-html">
								<th scope="row"><label for="se_powerfield_tpl"><?php esc_html_e( 'Layout 7 HTML', 'starlight-events' ); ?></label></th>
								<td>
									<textarea id="se_powerfield_tpl" name="se_settings[powerfield_tpl]" rows="2" class="large-text code" placeholder='<div class="se-custom-row"><strong>{dates_grouped}</strong> — {title} <span>{time}</span></div>'><?php echo esc_textarea( $s['powerfield_tpl'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Used only when Layout 7 is selected. Tokens:', 'starlight-events' ); ?> <code>{title}</code>, <code>{dates_grouped}</code>, <code>{time}</code>, <code>{location}</code>, <code>{excerpt}</code>, <code>{image}</code></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="se_custom_css"><?php esc_html_e( 'Custom CSS', 'starlight-events' ); ?></label></th>
								<td><textarea id="se_custom_css" name="se_settings[custom_css]" rows="3" class="large-text code"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea></td>
							</tr>
						</table>
					</div>
				</details>
			</div>

			<div class="se-preview-panel">
				<div class="se-preview-tabs">
					<button type="button" class="se-pv-tab is-active" data-mode="starred">&#9733; <?php esc_html_e( 'Starred Highlights', 'starlight-events' ); ?></button>
					<button type="button" class="se-pv-tab" data-mode="full">&#128197; <?php esc_html_e( 'Full Events Page', 'starlight-events' ); ?></button>
				</div>

				<div class="se-pv-builder">
					<details class="se-rollup" open>
						<summary><?php esc_html_e( 'Layout & Fields', 'starlight-events' ); ?></summary>
						<div class="se-rollup-body">
							<div class="se-field-row">
								<label>
									<?php esc_html_e( 'Layout:', 'starlight-events' ); ?>
									<select id="se_pv_layout">
										<option value="list"><?php esc_html_e( '1. Compact List', 'starlight-events' ); ?></option>
										<option value="pills"><?php esc_html_e( '2. Chevron Pills', 'starlight-events' ); ?></option>
										<option value="cards"><?php esc_html_e( '3. Event Cards Carousel', 'starlight-events' ); ?></option>
										<option value="showcase"><?php esc_html_e( '4. Wide Media List', 'starlight-events' ); ?></option>
										<option value="grid"><?php esc_html_e( '5. Image Card Grid', 'starlight-events' ); ?></option>
										<option value="scroll"><?php esc_html_e( '6. Horizontal Scroll Strip', 'starlight-events' ); ?></option>
										<option value="custom"><?php esc_html_e( '7. Custom Powerfield', 'starlight-events' ); ?></option>
										<option value="month"><?php esc_html_e( '8. Month Grid', 'starlight-events' ); ?></option>
										<option value="masonry"><?php esc_html_e( '9. Masonry Grid', 'starlight-events' ); ?></option>
										<option value="timeline"><?php esc_html_e( '10. Vertical Timeline', 'starlight-events' ); ?></option>
										<option value="minimal"><?php esc_html_e( '11. Minimal Hairline', 'starlight-events' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'Max Width:', 'starlight-events' ); ?> <input type="text" id="se_pv_width" value="100%" placeholder="100% or 600px" class="small-text" style="width:76px;" /></label>
								<label><input type="checkbox" id="se_pv_scroll" /> <?php esc_html_e( 'Scrollbar', 'starlight-events' ); ?></label>
								<label><?php esc_html_e( 'Max Height:', 'starlight-events' ); ?> <input type="text" id="se_pv_height" value="420px" placeholder="420px" class="small-text" style="width:68px;" /></label>
							</div>
							<div class="se-field-row se-pv-fields">
								<label><input type="checkbox" id="se_pv_date" /> <?php esc_html_e( 'Date', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_time" /> <?php esc_html_e( 'Time', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_image" /> <?php esc_html_e( 'Image', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_location" /> <?php esc_html_e( 'Location', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_excerpt" /> <?php esc_html_e( 'Excerpt', 'starlight-events' ); ?></label>
							</div>
						</div>
					</details>

					<details class="se-rollup">
						<summary><?php esc_html_e( 'Schedule, Filters & Links', 'starlight-events' ); ?></summary>
						<div class="se-rollup-body">
							<div class="se-field-row se-pv-starred-only">
								<label><?php esc_html_e( 'Window:', 'starlight-events' ); ?>
									<select id="se_pv_window">
										<option value="rolling"><?php esc_html_e( 'Rolling', 'starlight-events' ); ?></option>
										<option value="month_smart"><?php esc_html_e( 'Month + Next', 'starlight-events' ); ?></option>
										<option value="month"><?php esc_html_e( 'Strict Month', 'starlight-events' ); ?></option>
										<option value="upcoming"><?php esc_html_e( 'All Upcoming', 'starlight-events' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'Days:', 'starlight-events' ); ?> <input type="number" id="se_pv_days" value="30" min="1" max="365" class="small-text" /></label>
								<label><?php esc_html_e( 'Min Events:', 'starlight-events' ); ?> <input type="number" id="se_pv_min" value="4" min="0" max="20" class="small-text" title="<?php esc_attr_e( 'Look further ahead automatically if window has fewer than this many events (0 = off)', 'starlight-events' ); ?>" /></label>
								<label><?php esc_html_e( 'Max Events (0 = all):', 'starlight-events' ); ?> <input type="number" id="se_pv_limit" value="0" min="0" max="50" class="small-text" title="<?php esc_attr_e( 'Maximum events to show (0 = unlimited / disabled)', 'starlight-events' ); ?>" /></label>
								<label><?php esc_html_e( 'When Over Max:', 'starlight-events' ); ?>
									<select id="se_pv_pagination">
										<option value="none"><?php esc_html_e( 'Strict Cap (Stop at Max)', 'starlight-events' ); ?></option>
										<option value="finish_month"><?php esc_html_e( 'Finish Current Month', 'starlight-events' ); ?></option>
										<option value="more"><?php esc_html_e( 'Load More Button', 'starlight-events' ); ?></option>
										<option value="pages"><?php esc_html_e( 'Page Numbers (Prev / Next)', 'starlight-events' ); ?></option>
									</select>
								</label>
							</div>
							<div class="se-field-row">
								<label><?php esc_html_e( 'Recurring:', 'starlight-events' ); ?>
									<select id="se_pv_recurring">
										<option value="smart"><?php esc_html_e( 'Smart Summary (Next + Repeat if 5+)', 'starlight-events' ); ?></option>
										<option value="group"><?php esc_html_e( 'Group All Dates in Window', 'starlight-events' ); ?></option>
										<option value="next"><?php esc_html_e( 'Next Occurrence Only', 'starlight-events' ); ?></option>
										<option value="all"><?php esc_html_e( 'Every Occurrence', 'starlight-events' ); ?></option>
									</select>
								</label>
								<label><input type="checkbox" id="se_pv_merge" /> <?php esc_html_e( 'Merge Same-Title', 'starlight-events' ); ?></label>
								<label><?php esc_html_e( 'Click:', 'starlight-events' ); ?>
									<select id="se_pv_click">
										<option value="expand"><?php esc_html_e( 'Expand (▾)', 'starlight-events' ); ?></option>
										<option value="link"><?php esc_html_e( 'Direct Link', 'starlight-events' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'Calendar Links:', 'starlight-events' ); ?>
									<select id="se_pv_cal_links">
										<option value="both"><?php esc_html_e( 'Google + iCal', 'starlight-events' ); ?></option>
										<option value="google"><?php esc_html_e( 'Google Only', 'starlight-events' ); ?></option>
										<option value="ical"><?php esc_html_e( 'iCal Only', 'starlight-events' ); ?></option>
										<option value="none"><?php esc_html_e( 'None', 'starlight-events' ); ?></option>
									</select>
								</label>
							<label title="<?php esc_attr_e( 'Shows an expandable drawer with Add to Google / iCal buttons on each event.', 'starlight-events' ); ?>"><input type="checkbox" id="se_pv_cal_dropdown" /> <?php esc_html_e( 'Add to Calendar dropdown', 'starlight-events' ); ?></label>
							</div>
							<div class="se-field-row">
								<?php $feed_sources = SE_ICS::parse_feed_sources( (string) $s['calendar_url'] ); ?>
								<label><?php esc_html_e( 'Calendar:', 'starlight-events' ); ?>
									<select id="se_pv_calendar">
										<option value=""><?php esc_html_e( 'All Calendars', 'starlight-events' ); ?></option>
										<?php foreach ( $feed_sources as $fs ) : ?>
											<option value="<?php echo esc_attr( $fs['badge'] ); ?>"><?php echo esc_html( $fs['index'] . ': ' . $fs['badge'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><input type="checkbox" id="se_pv_search" /> <?php esc_html_e( 'Search Box', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_cal_filter" /> <?php esc_html_e( 'Calendar Dropdown', 'starlight-events' ); ?></label>
								<label><input type="checkbox" id="se_pv_tax_filters" /> <?php esc_html_e( 'Category / Tag Pills', 'starlight-events' ); ?></label>
							</div>
						</div>
					</details>

					<details class="se-rollup">
						<summary><?php esc_html_e( 'Header, Footer & Background', 'starlight-events' ); ?></summary>
						<div class="se-rollup-body">
							<div class="se-field-row">
								<label><?php esc_html_e( 'Header:', 'starlight-events' ); ?> <input type="text" id="se_pv_header" value="" placeholder="{month_range} HIGHLIGHTS" class="regular-text" style="width:200px;" /></label>
								<label><?php esc_html_e( 'Subheader:', 'starlight-events' ); ?> <input type="text" id="se_pv_subheader" value="" placeholder="Events and Important Dates" class="regular-text" style="width:185px;" /></label>
								<label><?php esc_html_e( 'Accent Override:', 'starlight-events' ); ?> <input type="text" id="se_pv_accent" value="" placeholder="#8c2318" class="small-text" style="width:74px;" /></label>
								<span class="description" style="font-size:11px;"><code>{month_range}</code> <code>{current_month}</code> <code>{next_month}</code> <code>{year}</code> <code>{count}</code></span>
							</div>
							<div class="se-field-row">
								<label><?php esc_html_e( 'Footer Link:', 'starlight-events' ); ?> <input type="url" id="se_pv_view_all_url" value="" placeholder="https://... (leave blank to hide)" class="regular-text" style="width:240px;" /></label>
								<label><?php esc_html_e( 'Link Text:', 'starlight-events' ); ?> <input type="text" id="se_pv_view_all_text" value="" placeholder="View Full Calendar" class="regular-text" style="width:170px;" /></label>
							</div>
							<div class="se-field-row">
								<label><input type="checkbox" id="se_pv_month_headers" /> <?php esc_html_e( 'Month Separators', 'starlight-events' ); ?></label>
								<label><?php esc_html_e( 'Format:', 'starlight-events' ); ?> <input type="text" id="se_pv_month_tpl" value="{month} {year}" placeholder="{month} {year}" class="regular-text" style="width:155px;" /></label>
								<span class="description" style="font-size:11px;"><code>{month}</code> <code>{month_abbr}</code> <code>{year}</code></span>
							</div>
							<div class="se-field-row">
								<label><strong><?php esc_html_e( 'Background Mode:', 'starlight-events' ); ?></strong>
									<select id="se_container_bg">
										<option value="none" <?php selected( $s['container_bg'], 'none' ); ?>><?php esc_html_e( 'Transparent (Inherit Site BG)', 'starlight-events' ); ?></option>
										<option value="preset" <?php selected( $s['container_bg'], 'preset' ); ?>><?php esc_html_e( 'Seasonal / Theme Preset', 'starlight-events' ); ?></option>
										<option value="gradient" <?php selected( $s['container_bg'], 'gradient' ); ?>><?php esc_html_e( 'Custom Gradient', 'starlight-events' ); ?></option>
										<option value="solid" <?php selected( $s['container_bg'], 'solid' ); ?>><?php esc_html_e( 'Solid Color', 'starlight-events' ); ?></option>
										<option value="image" <?php selected( $s['container_bg'], 'image' ); ?>><?php esc_html_e( 'Media Library Image + Overlay', 'starlight-events' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'Pad:', 'starlight-events' ); ?> <input type="text" name="se_settings[container_pad]" value="<?php echo esc_attr( $s['container_pad'] ); ?>" class="small-text" style="width:58px;" /></label>
							</div>
							<div class="se-field-row se-bg-group" data-se-bg-group="preset">
								<label><strong><?php esc_html_e( 'Theme Preset:', 'starlight-events' ); ?></strong>
									<select name="se_settings[bg_preset]" id="se_bg_preset">
										<option value="auto" <?php selected( $s['bg_preset'], 'auto' ); ?>><?php esc_html_e( 'Auto by Season (Current Month)', 'starlight-events' ); ?></option>
										<option value="holiday" <?php selected( $s['bg_preset'], 'holiday' ); ?>><?php esc_html_e( 'Holiday (Crimson & Forest)', 'starlight-events' ); ?></option>
										<option value="winter" <?php selected( $s['bg_preset'], 'winter' ); ?>><?php esc_html_e( 'Winter (Midnight Slate)', 'starlight-events' ); ?></option>
										<option value="spring" <?php selected( $s['bg_preset'], 'spring' ); ?>><?php esc_html_e( 'Spring (Sage & Teal)', 'starlight-events' ); ?></option>
										<option value="summer" <?php selected( $s['bg_preset'], 'summer' ); ?>><?php esc_html_e( 'Summer (Cobalt & Amber)', 'starlight-events' ); ?></option>
										<option value="autumn" <?php selected( $s['bg_preset'], 'autumn' ); ?>><?php esc_html_e( 'Autumn (Sienna & Espresso)', 'starlight-events' ); ?></option>
										<option value="dark" <?php selected( $s['bg_preset'], 'dark' ); ?>><?php esc_html_e( 'Classic Dark', 'starlight-events' ); ?></option>
										<option value="light" <?php selected( $s['bg_preset'], 'light' ); ?>><?php esc_html_e( 'Soft Light', 'starlight-events' ); ?></option>
									</select>
								</label>
							</div>
							<div class="se-field-row se-bg-group" data-se-bg-group="gradient">
								<label><?php esc_html_e( 'Grad Start:', 'starlight-events' ); ?> <input type="color" name="se_settings[grad_start]" value="<?php echo esc_attr( $s['grad_start'] ); ?>" /></label>
								<label><?php esc_html_e( 'End:', 'starlight-events' ); ?> <input type="color" name="se_settings[grad_end]" value="<?php echo esc_attr( $s['grad_end'] ); ?>" /></label>
								<label><?php esc_html_e( 'Angle:', 'starlight-events' ); ?> <input type="number" name="se_settings[grad_angle]" value="<?php echo esc_attr( $s['grad_angle'] ); ?>" min="0" max="360" class="small-text" />&deg;</label>
							</div>
							<div class="se-field-row se-bg-group" data-se-bg-group="image">
								<input type="hidden" id="se_container_bg_image" name="se_settings[container_bg_image]" value="<?php echo esc_attr( $s['container_bg_image'] ); ?>" />
								<img id="se_bg_thumb_preview" src="<?php echo esc_url( $s['container_bg_image'] ); ?>" alt="" class="se-bg-thumb" <?php echo empty( $s['container_bg_image'] ) ? 'hidden' : ''; ?> />
								<button type="button" id="se-pick-bg-img" class="button button-small"><?php echo ! empty( $s['container_bg_image'] ) ? esc_html__( 'Change Background Image', 'starlight-events' ) : esc_html__( 'Select Background Image', 'starlight-events' ); ?></button>
								<button type="button" id="se-clear-bg-img" class="button-link" style="color:#b91c1c;" <?php echo empty( $s['container_bg_image'] ) ? 'hidden' : ''; ?>><?php esc_html_e( 'Remove', 'starlight-events' ); ?></button>
								<label><?php esc_html_e( 'Img Opacity:', 'starlight-events' ); ?>
									<input type="range" name="se_settings[container_image_opacity]" value="<?php echo esc_attr( $s['container_image_opacity'] ); ?>" min="10" max="100" step="1" class="se-range-slider" data-readout="se_img_op_val" style="width:70px;" />
									<span id="se_img_op_val"><?php echo esc_html( $s['container_image_opacity'] ); ?>%</span>
								</label>
								<label><?php esc_html_e( 'Overlay:', 'starlight-events' ); ?>
									<input type="range" name="se_settings[container_overlay]" value="<?php echo esc_attr( $s['container_overlay'] ); ?>" min="0" max="95" step="1" class="se-range-slider" data-readout="se_ov_val" style="width:70px;" />
									<span id="se_ov_val"><?php echo esc_html( $s['container_overlay'] ); ?>%</span>
								</label>
								<label><?php esc_html_e( 'Focal Point:', 'starlight-events' ); ?>
									<select name="se_settings[container_bg_pos]">
										<option value="center" <?php selected( $s['container_bg_pos'], 'center' ); ?>><?php esc_html_e( 'Center', 'starlight-events' ); ?></option>
										<option value="top" <?php selected( $s['container_bg_pos'], 'top' ); ?>><?php esc_html_e( 'Top', 'starlight-events' ); ?></option>
										<option value="bottom" <?php selected( $s['container_bg_pos'], 'bottom' ); ?>><?php esc_html_e( 'Bottom', 'starlight-events' ); ?></option>
										<option value="left" <?php selected( $s['container_bg_pos'], 'left' ); ?>><?php esc_html_e( 'Left', 'starlight-events' ); ?></option>
										<option value="right" <?php selected( $s['container_bg_pos'], 'right' ); ?>><?php esc_html_e( 'Right', 'starlight-events' ); ?></option>
									</select>
								</label>
							</div>
						</div>
					</details>

					<div class="se-shortcode-box" id="se-copy-shortcode" title="<?php esc_attr_e( 'Click anywhere to copy shortcode', 'starlight-events' ); ?>">
						<div style="display:flex;justify-content:space-between;align-items:center;">
							<strong><?php esc_html_e( 'Click to Copy Shortcode:', 'starlight-events' ); ?></strong>
							<span id="se-copy-badge" class="se-copy-badge"><?php esc_html_e( 'Copy', 'starlight-events' ); ?></span>
						</div>
						<code id="se-live-shortcode">[starlight_events starred="true" layout="2"]</code>
					</div>
					<div class="se-field-row" style="margin-top:8px;">
						<button type="button" id="se-preview-refresh" class="button button-secondary button-small" data-nonce="<?php echo esc_attr( $nonce ); ?>">&#x21BB; <?php esc_html_e( 'Refresh Preview', 'starlight-events' ); ?></button>
						<span id="se-preview-status" class="description"></span>
					</div>
				</div>

				<style id="se-preview-dynamic-css"></style>
				<div id="se-preview-stage" class="se-preview-stage is-light">
					<p class="description"><?php esc_html_e( 'Loading preview…', 'starlight-events' ); ?></p>
				</div>
			</div>
			</div>
			<button type="submit" class="button button-primary se-floating-save">&#10003; <?php esc_html_e( 'Save All Settings', 'starlight-events' ); ?></button>
			</form>
			<script>
			window.seSavedPreview = <?php
				echo wp_json_encode(
					array(
						'starred' => array(
							'layout'               => (string) $s['layout'],
							'limit'                => (string) $s['limit'],
							'pagination'           => (string) ( $s['pagination'] ?? 'none' ),
							'min_events'           => (string) $s['min_events'],
							'window'               => (string) $s['window'],
							'rolling_days'         => (string) $s['rolling_days'],
							'recurring'            => (string) $s['recurring'],
							'merge_same_title'     => ! empty( $s['merge_same_title'] ),
							'show_date'            => ! empty( $s['show_date'] ),
							'show_time'            => ! empty( $s['show_time'] ),
							'show_image'           => ! empty( $s['show_image'] ),
							'placeholder_image'    => ! empty( $s['placeholder_image'] ),
							'show_location'        => ! empty( $s['show_location'] ),
							'show_excerpt'         => ! empty( $s['show_excerpt'] ),
							'click_mode'           => (string) $s['click_mode'],
							'calendar_links'       => (string) $s['calendar_links'],
							'container_bg'         => (string) $s['container_bg'],
							'width'                => (string) $s['width'],
							'scroll'               => ! empty( $s['scroll'] ),
							'height'               => (string) $s['height'],
							'show_search'          => ! empty( $s['show_search'] ),
							'show_calendar_filter' => ! empty( $s['show_calendar_filter'] ),
							'show_tax_filters'     => ! empty( $s['show_tax_filters'] ),
							'calendar'             => (string) $s['calendar'],
							'header'               => (string) $s['header'],
							'subheader'            => (string) $s['subheader'],
							'month_headers'        => ! empty( $s['month_headers'] ),
							'month_header_tpl'     => (string) ( $s['month_header_tpl'] ?? '{month} {year}' ),
							'accent_override'      => (string) $s['accent_override'],
							'view_all_url'         => (string) $s['view_all_url'],
							'view_all_text'        => (string) $s['view_all_text'],
						),
						'full'    => array(
							'layout'               => (string) $s['full_layout'],
							'limit'                => (string) $s['full_limit'],
							'pagination'           => (string) ( $s['full_pagination'] ?? 'none' ),
							'recurring'            => (string) $s['full_recurring'],
							'merge_same_title'     => ! empty( $s['full_merge_same_title'] ),
							'show_date'            => ! empty( $s['full_show_date'] ),
							'show_time'            => ! empty( $s['full_show_time'] ),
							'show_image'           => ! empty( $s['full_show_image'] ),
							'placeholder_image'    => ! empty( $s['full_placeholder_image'] ),
							'show_location'        => ! empty( $s['full_show_location'] ),
							'show_excerpt'         => ! empty( $s['full_show_excerpt'] ),
							'click_mode'           => (string) $s['full_click_mode'],
							'calendar_links'       => (string) $s['full_calendar_links'],
							'container_bg'         => (string) $s['full_container_bg'],
							'width'                => (string) $s['full_width'],
							'scroll'               => ! empty( $s['full_scroll'] ),
							'height'               => (string) $s['full_height'],
							'show_search'          => ! empty( $s['full_show_search'] ),
							'show_calendar_filter' => ! empty( $s['full_show_calendar_filter'] ),
							'show_tax_filters'     => ! empty( $s['full_show_tax_filters'] ),
							'calendar'             => (string) $s['full_calendar'],
							'header'               => (string) $s['full_header'],
							'subheader'            => (string) $s['full_subheader'],
							'month_headers'        => ! empty( $s['full_month_headers'] ),
							'month_header_tpl'     => (string) ( $s['full_month_header_tpl'] ?? '{month} {year}' ),
							'accent_override'      => (string) $s['full_accent_override'],
							'view_all_url'         => (string) $s['full_view_all_url'],
							'view_all_text'        => (string) $s['full_view_all_text'],
						),
					)
				);
			?>;
			</script>
		</div>
		<?php
	}
}
