<?php
/**
 * WordPress Admin AJAX handlers for Starlight Events.
 *
 * @package Starlight_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SE_Admin_Ajax {

	/**
	 * Register all wp_ajax_* hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_se_toggle_star', array( __CLASS__, 'ajax_toggle_star' ) );
		add_action( 'wp_ajax_se_toggle_calendar_links', array( __CLASS__, 'ajax_toggle_calendar_links' ) );
		add_action( 'wp_ajax_se_toggle_event_mute', array( __CLASS__, 'ajax_toggle_event_mute' ) );
		add_action( 'wp_ajax_se_toggle_event_cancel', array( __CLASS__, 'ajax_toggle_event_cancel' ) );
		add_action( 'wp_ajax_se_save_exclude_rules', array( __CLASS__, 'ajax_save_exclude_rules' ) );
		add_action( 'wp_ajax_se_bulk_star', array( __CLASS__, 'ajax_bulk_star' ) );
		add_action( 'wp_ajax_se_bulk_action', array( __CLASS__, 'ajax_bulk_action' ) );
		add_action( 'wp_ajax_se_group_events', array( __CLASS__, 'ajax_group_events' ) );
		add_action( 'wp_ajax_se_set_image', array( __CLASS__, 'ajax_set_image' ) );
		add_action( 'wp_ajax_se_set_placeholder_theme', array( __CLASS__, 'ajax_set_placeholder_theme' ) );
		add_action( 'wp_ajax_se_toggle_hide_placeholder', array( __CLASS__, 'ajax_toggle_hide_placeholder' ) );
		add_action( 'wp_ajax_se_save_details', array( __CLASS__, 'ajax_save_details' ) );
		add_action( 'wp_ajax_se_save_instance_override', array( __CLASS__, 'ajax_save_instance_override' ) );
		add_action( 'wp_ajax_se_manage_taxonomy', array( __CLASS__, 'ajax_manage_taxonomy' ) );
		add_action( 'wp_ajax_se_save_local_event', array( __CLASS__, 'ajax_save_local_event' ) );
		add_action( 'wp_ajax_se_delete_local_event', array( __CLASS__, 'ajax_delete_local_event' ) );
		add_action( 'wp_ajax_se_bulk_delete_local', array( __CLASS__, 'ajax_bulk_delete_local' ) );
		add_action( 'wp_ajax_se_sync_now', array( __CLASS__, 'ajax_sync_now' ) );
		add_action( 'wp_ajax_se_preview', array( __CLASS__, 'ajax_preview' ) );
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
	 * AJAX: 1-click toggle to mark an event's next date as Cancelled (red badge + hides Add to Calendar links).
	 */
	public static function ajax_toggle_event_cancel() {
		$uid    = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$dstart = isset( $_POST['dstart'] ) ? sanitize_text_field( wp_unslash( $_POST['dstart'] ) ) : '';
		$nonce  = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dstart ) || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta  = se_get_event_meta();
		$entry = isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ? $meta[ $uid ] : array();
		$insts = isset( $entry['instances'] ) && is_array( $entry['instances'] ) ? $entry['instances'] : array();
		$cur   = isset( $insts[ $dstart ] ) && is_array( $insts[ $dstart ] ) ? $insts[ $dstart ] : array();

		$was_cancelled = ( 'cancelled_banner' === ( $cur['status'] ?? '' ) );
		$next_status   = $was_cancelled ? '' : 'cancelled_banner';

		$cur['status']    = $next_status;
		$cur['cancelled'] = 0;
		$insts[ $dstart ] = $cur;

		$pruned = se_prune_instance_overrides( $insts );
		if ( empty( $pruned ) ) {
			unset( $entry['instances'] );
		} else {
			$entry['instances'] = $pruned;
		}
		$meta[ $uid ] = $entry;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success(
			array(
				'cancelled_banner' => ( 'cancelled_banner' === $next_status ),
				'dstart'           => $dstart,
				'instances'        => ! empty( $entry['instances'] ) ? $entry['instances'] : new stdClass(),
			)
		);
	}

	/**
	 * AJAX: Save or reset a single-occurrence override for a specific YYYY-MM-DD date.
	 */
	public static function ajax_save_instance_override() {
		$uid    = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$dstart = isset( $_POST['dstart'] ) ? sanitize_text_field( wp_unslash( $_POST['dstart'] ) ) : '';
		$nonce  = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( '' === $uid || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dstart ) || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta  = se_get_event_meta();
		$entry = isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ? $meta[ $uid ] : array();
		$insts = isset( $entry['instances'] ) && is_array( $entry['instances'] ) ? $entry['instances'] : array();

		if ( ! empty( $_POST['reset'] ) ) {
			unset( $insts[ $dstart ] );
		} else {
			$raw_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$status     = in_array( $raw_status, array( 'cancelled_banner', 'hidden' ), true ) ? $raw_status : '';
			$insts[ $dstart ] = array(
				'status'      => $status,
				'cancelled'   => ( 'hidden' === $status ) ? 1 : 0,
				'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'note'        => isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '',
				'location'    => isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '',
				'start_time'  => isset( $_POST['start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['start_time'] ) ) : '',
				'end_time'    => isset( $_POST['end_time'] ) ? sanitize_text_field( wp_unslash( $_POST['end_time'] ) ) : '',
			);
		}

		$pruned = se_prune_instance_overrides( $insts );
		if ( empty( $pruned ) ) {
			unset( $entry['instances'] );
		} else {
			$entry['instances'] = $pruned;
		}
		$meta[ $uid ] = $entry;
		update_option( SE_OPTION_META, $meta );

		wp_send_json_success(
			array(
				'dstart'    => $dstart,
				'instances' => ! empty( $entry['instances'] ) ? $entry['instances'] : new stdClass(),
			)
		);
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
	 * Remove any manual group_id that has fewer than 2 remaining members.
	 *
	 * @param array<string, mixed> $meta Event metadata map.
	 * @return array<string, mixed>
	 */
	public static function prune_singleton_groups( array $meta ) {
		$counts = array();
		foreach ( $meta as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$gid = trim( (string) ( $item['group_id'] ?? '' ) );
			if ( '' !== $gid ) {
				$counts[ $gid ] = ( $counts[ $gid ] ?? 0 ) + 1;
			}
		}
		foreach ( $meta as $uid => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$gid = trim( (string) ( $item['group_id'] ?? '' ) );
			if ( '' !== $gid && ( $counts[ $gid ] ?? 0 ) < 2 ) {
				unset( $meta[ $uid ]['group_id'] );
			}
		}
		return $meta;
	}

	/**
	 * AJAX: Unified bulk action for Events table (star, unstar, hide/show placeholder, group, ungroup, delete local).
	 */
	public static function ajax_bulk_action() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$do    = isset( $_POST['bulk_do'] ) ? sanitize_key( wp_unslash( $_POST['bulk_do'] ) ) : '';
		$uids  = isset( $_POST['uids'] ) && is_array( $_POST['uids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['uids'] ) ) : array();

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$valid_uids = array_values( array_unique( array_filter( $uids, function ( $u ) { return '' !== $u; } ) ) );
		$meta       = se_get_event_meta();
		$local      = se_get_local_events();

		if ( 'group' === $do ) {
			if ( count( $valid_uids ) < 2 ) {
				wp_send_json_error( array( 'message' => 'Select at least 2 events to group.' ), 400 );
			}
			$gid = '';
			foreach ( $valid_uids as $u ) {
				$existing = trim( (string) ( $meta[ $u ]['group_id'] ?? '' ) );
				if ( '' !== $existing ) {
					$gid = $existing;
					break;
				}
			}
			if ( '' === $gid ) {
				$gid = 'grp_' . substr( md5( uniqid( '', true ) ), 0, 8 );
			}
			foreach ( $valid_uids as $u ) {
				if ( ! isset( $meta[ $u ] ) || ! is_array( $meta[ $u ] ) ) {
					$meta[ $u ] = array();
				}
				$meta[ $u ]['group_id'] = $gid;
				unset( $meta[ $u ]['no_auto_group'] );
			}
			$meta = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'done' => $do, 'group_id' => $gid, 'count' => count( $valid_uids ) ) );
		}

		foreach ( $valid_uids as $uid ) {
			if ( 'delete_local' === $do ) {
				if ( isset( $local[ $uid ] ) ) {
					unset( $local[ $uid ] );
				}
				continue;
			}
			if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
				$meta[ $uid ] = array();
			}
			if ( 'ungroup' === $do ) {
				$had_manual = ( '' !== trim( (string) ( $meta[ $uid ]['group_id'] ?? '' ) ) );
				if ( $had_manual ) {
					unset( $meta[ $uid ]['group_id'], $meta[ $uid ]['no_auto_group'] );
				} else {
					$meta[ $uid ]['no_auto_group'] = 1;
				}
			} elseif ( 'star' === $do ) {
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
			if ( 'ungroup' === $do ) {
				$meta = self::prune_singleton_groups( $meta );
			}
			update_option( SE_OPTION_META, $meta );
		}

		wp_send_json_success( array( 'done' => $do, 'count' => count( $valid_uids ) ) );
	}

	/**
	 * AJAX: Group two events via drag-and-drop or ungroup a single event with 1 click.
	 */
	public static function ajax_group_events() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();

		if ( 'ungroup' === $op ) {
			$uid = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
			if ( '' === $uid ) {
				wp_send_json_error( array( 'message' => 'Missing UID.' ), 400 );
			}
			if ( isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ) {
				unset( $meta[ $uid ]['group_id'] );
			}
			$meta = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'ungrouped' => true ) );
		}

		if ( 'keep_separate' === $op ) {
			$uid = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
			if ( '' === $uid ) {
				wp_send_json_error( array( 'message' => 'Missing UID.' ), 400 );
			}
			if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
				$meta[ $uid ] = array();
			}
			unset( $meta[ $uid ]['group_id'] );
			$meta[ $uid ]['no_auto_group'] = 1;
			$meta                          = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'kept_separate' => true ) );
		}

		if ( 'ungroup_all' === $op || 'keep_separate_all' === $op ) {
			$raw_uids = isset( $_POST['uids'] ) && is_array( $_POST['uids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['uids'] ) ) : array();
			$uids     = array_values( array_unique( array_filter( $raw_uids, function ( $u ) { return '' !== $u; } ) ) );
			if ( empty( $uids ) ) {
				wp_send_json_error( array( 'message' => 'Missing UIDs.' ), 400 );
			}
			foreach ( $uids as $u ) {
				if ( ! isset( $meta[ $u ] ) || ! is_array( $meta[ $u ] ) ) {
					$meta[ $u ] = array();
				}
				unset( $meta[ $u ]['group_id'] );
				if ( 'keep_separate_all' === $op ) {
					$meta[ $u ]['no_auto_group'] = 1;
				} else {
					unset( $meta[ $u ]['no_auto_group'] );
				}
			}
			$meta = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'op' => $op, 'count' => count( $uids ) ) );
		}

		if ( 'reset_group' === $op ) {
			$uid = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
			if ( '' === $uid ) {
				wp_send_json_error( array( 'message' => 'Missing UID.' ), 400 );
			}
			if ( isset( $meta[ $uid ] ) && is_array( $meta[ $uid ] ) ) {
				unset( $meta[ $uid ]['group_id'], $meta[ $uid ]['no_auto_group'] );
			}
			$meta = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'reset' => true ) );
		}

		if ( 'group' === $op ) {
			$src = isset( $_POST['source_uid'] ) ? sanitize_text_field( wp_unslash( $_POST['source_uid'] ) ) : '';
			$tgt = isset( $_POST['target_uid'] ) ? sanitize_text_field( wp_unslash( $_POST['target_uid'] ) ) : '';
			if ( '' === $src || '' === $tgt || $src === $tgt ) {
				wp_send_json_error( array( 'message' => 'Two distinct events are required.' ), 400 );
			}
			$tgt_gid = trim( (string) ( $meta[ $tgt ]['group_id'] ?? '' ) );
			$src_gid = trim( (string) ( $meta[ $src ]['group_id'] ?? '' ) );
			$gid     = '' !== $tgt_gid ? $tgt_gid : ( '' !== $src_gid ? $src_gid : ( 'grp_' . substr( md5( uniqid( '', true ) ), 0, 8 ) ) );

			foreach ( array( $src, $tgt ) as $u ) {
				if ( ! isset( $meta[ $u ] ) || ! is_array( $meta[ $u ] ) ) {
					$meta[ $u ] = array();
				}
				$meta[ $u ]['group_id'] = $gid;
				unset( $meta[ $u ]['no_auto_group'] );
			}
			$meta = self::prune_singleton_groups( $meta );
			update_option( SE_OPTION_META, $meta );
			wp_send_json_success( array( 'group_id' => $gid ) );
		}

		wp_send_json_error( array( 'message' => 'Invalid grouping operation.' ), 400 );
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
		$uid         = isset( $_POST['uid'] ) ? sanitize_text_field( wp_unslash( $_POST['uid'] ) ) : '';
		$nonce       = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$title_ov    = isset( $_POST['title_override'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['title_override'] ) ) ) : '';
		$desc        = isset( $_POST['desc_override'] ) ? wp_kses_post( wp_unslash( $_POST['desc_override'] ) ) : '';
		$more_url    = isset( $_POST['more_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['more_url'] ) ) ) : '';
		$more_label  = isset( $_POST['more_label'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['more_label'] ) ) ) : '';
		$direct_link = ! empty( $_POST['direct_link'] ) ? 1 : 0;
		$flyer_id    = isset( $_POST['flyer_id'] ) ? absint( $_POST['flyer_id'] ) : 0;
		$flyer_url   = isset( $_POST['flyer_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['flyer_url'] ) ) ) : '';
		if ( $flyer_id > 0 && '' === $flyer_url ) {
			$resolved_flyer = wp_get_attachment_image_url( $flyer_id, 'large' );
			if ( $resolved_flyer ) {
				$flyer_url = esc_url_raw( $resolved_flyer );
			}
		}

		if ( '' === $uid || ! wp_verify_nonce( $nonce, 'se_admin_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$meta = se_get_event_meta();
		if ( ! isset( $meta[ $uid ] ) || ! is_array( $meta[ $uid ] ) ) {
			$meta[ $uid ] = array();
		}
		if ( '' === $title_ov ) {
			unset( $meta[ $uid ]['title_override'] );
		} else {
			$meta[ $uid ]['title_override'] = $title_ov;
		}
		$meta[ $uid ]['desc_override'] = $desc;
		$meta[ $uid ]['more_url']      = $more_url;
		$meta[ $uid ]['more_label']    = $more_label;
		$meta[ $uid ]['direct_link']   = $direct_link;
		$meta[ $uid ]['flyer_id']      = $flyer_id;
		$meta[ $uid ]['flyer_url']     = $flyer_url;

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

		if ( isset( $_POST['instances'] ) ) {
			$raw_inst = wp_unslash( $_POST['instances'] );
			$decoded  = json_decode( is_string( $raw_inst ) ? $raw_inst : '{}', true );
			$san_inst = array();
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $d_key => $ov ) {
					if ( ! is_array( $ov ) ) {
						continue;
					}
					$raw_st_val = sanitize_key( (string) ( $ov['status'] ?? '' ) );
					$status_val = in_array( $raw_st_val, array( 'cancelled_banner', 'hidden' ), true )
						? $raw_st_val
						: ( ! empty( $ov['cancelled'] ) ? 'hidden' : '' );
					$san_inst[ (string) $d_key ] = array(
						'status'      => $status_val,
						'cancelled'   => ( 'hidden' === $status_val ) ? 1 : 0,
						'title'       => sanitize_text_field( (string) ( $ov['title'] ?? '' ) ),
						'note'        => sanitize_text_field( (string) ( $ov['note'] ?? '' ) ),
						'description' => wp_kses_post( (string) ( $ov['description'] ?? '' ) ),
						'location'    => sanitize_text_field( (string) ( $ov['location'] ?? '' ) ),
						'start_time'  => sanitize_text_field( (string) ( $ov['start_time'] ?? '' ) ),
						'end_time'    => sanitize_text_field( (string) ( $ov['end_time'] ?? '' ) ),
					);
				}
			}
			$pruned = se_prune_instance_overrides( $san_inst );
			if ( empty( $pruned ) ) {
				unset( $meta[ $uid ]['instances'] );
			} else {
				$meta[ $uid ]['instances'] = $pruned;
			}
		}

		update_option( SE_OPTION_META, $meta );

		wp_send_json_success(
			array(
				'saved'     => true,
				'instances' => ! empty( $meta[ $uid ]['instances'] ) ? $meta[ $uid ]['instances'] : new stdClass(),
			)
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

		$counts = SE_Admin::get_taxonomy_counts();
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
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $start_time ) ) {
			$start_time = '09:00';
		}
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $end_time ) ) {
			$end_time = '17:00';
		}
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
		$s            = SE_Admin::sanitize_settings( $raw );
		$pv           = isset( $_POST['se_pv'] ) && is_array( $_POST['se_pv'] ) ? wp_unslash( $_POST['se_pv'] ) : array();
		$starred_only = ! empty( $pv['starred_only'] );

		$pg_mode = sanitize_key( $pv['pagination'] ?? ( $starred_only ? 'none' : 'more' ) );
		if ( ! in_array( $pg_mode, array( 'none', 'finish_month', 'pages', 'more' ), true ) ) {
			$pg_mode = $starred_only ? 'none' : 'more';
		}
		$raw_limit    = absint( $pv['limit'] ?? ( $starred_only ? 0 : 25 ) );
		$is_client_pg = in_array( $pg_mode, array( 'pages', 'more' ), true ) && $raw_limit > 0;

		$args = array(
			'starred_only'         => $starred_only,
			'layout'               => sanitize_key( $pv['layout'] ?? ( $starred_only ? 'pills' : 'showcase' ) ),
			'limit'                => $is_client_pg ? 0 : $raw_limit,
			'pagination'           => $pg_mode,
			'per_page'             => $is_client_pg ? $raw_limit : 0,
			'min_events'           => absint( $pv['min_events'] ?? 0 ),
			'window'               => sanitize_key( $pv['window'] ?? ( $starred_only ? 'rolling' : 'upcoming' ) ),
			'rolling_days'         => max( 1, absint( $pv['rolling_days'] ?? 30 ) ),
			'window_extend'        => sanitize_key( $pv['window_extend'] ?? ( $s['window_extend'] ?? 'end_of_month' ) ),
			'recurring'            => sanitize_key( $pv['recurring'] ?? 'smart' ),
			'merge_same_title'     => ! empty( $pv['merge_same_title'] ),
			'show_image'           => ! empty( $pv['show_image'] ),
			'placeholder_image'    => ! empty( $pv['placeholder_image'] ),
			'placeholder_theme'    => sanitize_key( $s['placeholder_theme'] ?? 'match' ),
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
			'template'             => $s['powerfield_tpl'],
			'extra_class'          => 'se-preview-instance',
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
}
