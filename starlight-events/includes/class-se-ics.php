<?php
/**
 * Google Calendar (.ics) fetcher & RFC 5545 RRULE parser for Starlight Events.
 *
 * @package Starlight_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SE_ICS {

	/**
	 * Sanitize multi-line calendar_url setting while preserving percent-encoded octets (e.g. %40, %23) and @.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string
	 */
	public static function sanitize_calendar_urls( $raw ) {
		$lines       = preg_split( "/\r\n|\n|\r/", (string) $raw );
		$clean_lines = array();

		foreach ( $lines as $line ) {
			$line = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $line );
			$line = trim( wp_strip_all_tags( $line ) );
			if ( '' === $line ) {
				continue;
			}

			if ( false !== strpos( $line, '|' ) ) {
				list( $left, $right ) = explode( '|', $line, 2 );
				$badge                = sanitize_text_field( trim( $left ) );
				$url                  = self::sanitize_single_calendar_entry( trim( $right ) );
				if ( '' !== $url ) {
					$clean_lines[] = ( '' !== $badge ? $badge . ' | ' : '' ) . $url;
				}
			} else {
				$url = self::sanitize_single_calendar_entry( $line );
				if ( '' !== $url ) {
					$clean_lines[] = $url;
				}
			}
		}

		return implode( "\n", $clean_lines );
	}

	/**
	 * Sanitize a single calendar URL or raw Calendar ID without stripping %40 or @.
	 *
	 * @param string $entry Raw URL or Calendar ID.
	 * @return string
	 */
	private static function sanitize_single_calendar_entry( $entry ) {
		$entry = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $entry );
		$entry = trim( wp_strip_all_tags( $entry ) );
		if ( '' === $entry ) {
			return '';
		}
		if ( false !== strpos( $entry, '://' ) ) {
			return esc_url_raw( $entry );
		}
		return preg_replace( '/\s+/', '', $entry );
	}

	/**
	 * Convert a Google Calendar share URL (cid=...), Calendar ID, or .ics URL into a fetchable .ics URL.
	 *
	 * @param string $input User-provided URL or ID.
	 * @return string
	 */
	public static function normalize_calendar_url( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return '';
		}

		if ( false !== stripos( $input, '.ics' ) ) {
			$input = preg_replace_callback(
				'#(https?://calendar\.google\.com/calendar/ical/)([^/]+)(/.*)#i',
				function ( $m ) {
					return $m[1] . rawurlencode( rawurldecode( $m[2] ) ) . $m[3];
				},
				$input
			);
			return esc_url_raw( $input );
		}

		// Handle https://calendar.google.com/calendar/u/0?cid=BASE64_ID
		$parts = wp_parse_url( $input );
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $qs );
			if ( ! empty( $qs['cid'] ) ) {
				$cid     = str_replace( array( '-', '_' ), array( '+', '/' ), $qs['cid'] );
				$decoded = base64_decode( $cid, true );
				if ( false === $decoded ) {
					$decoded = base64_decode( $cid . '==' );
				}
				if ( $decoded && false !== strpos( $decoded, '@' ) ) {
					return 'https://calendar.google.com/calendar/ical/' . rawurlencode( trim( $decoded ) ) . '/public/basic.ics';
				}
			}
		}

		// Handle raw calendar ID (e.g. xxx@group.calendar.google.com, user@gmail.com, or user%40gmail.com)
		$decoded_id = rawurldecode( $input );
		if ( false === strpos( $input, '://' ) && false !== strpos( $decoded_id, '@' ) ) {
			return 'https://calendar.google.com/calendar/ical/' . rawurlencode( $decoded_id ) . '/public/basic.ics';
		}

		return esc_url_raw( $input );
	}

	/**
	 * Parse multi-line calendar_url setting into feed entries: [ ['badge' => 'G', 'url' => '...'], ... ].
	 *
	 * @param string $raw Raw textarea value.
	 * @return array<int, array<string, string>>
	 */
	public static function parse_feed_sources( $raw ) {
		$lines   = preg_split( "/\r\n|\n|\r/", (string) $raw );
		$sources = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$badge = '';
			$url   = $line;
			if ( false !== strpos( $line, '|' ) ) {
				list( $left, $right ) = explode( '|', $line, 2 );
				$badge                = sanitize_text_field( trim( $left ) );
				$url                  = trim( $right );
			}

			$norm = self::normalize_calendar_url( $url );
			if ( '' === $norm ) {
				continue;
			}

			if ( '' === $badge ) {
				$badge = ( false !== stripos( $norm, 'calendar.google.com' ) ) ? 'G' : 'ICS';
			}

			$sources[] = array(
				'index' => (string) ( count( $sources ) + 1 ),
				'badge' => substr( $badge, 0, 16 ),
				'slug'  => sanitize_title( $badge ),
				'url'   => $norm,
			);
		}

		return $sources;
	}

	/**
	 * Fetch & parse occurrences across one or more .ics feeds (cached via transient).
	 *
	 * @param bool $force_refresh Bypass transient cache.
	 * @return array<string, mixed> { occurrences: array, series: array, synced_at: int, error: string }
	 */
	public static function get_feed_data( $force_refresh = false ) {
		$settings = se_get_settings();
		$sources  = self::parse_feed_sources( (string) $settings['calendar_url'] );

		if ( empty( $sources ) ) {
			return array(
				'occurrences' => array(),
				'series'      => array(),
				'synced_at'   => 0,
				'error'       => '',
			);
		}

		$cache_sig = md5(
			wp_json_encode(
				array(
					'sources' => $sources,
					'tz'      => (string) ( $settings['display_timezone'] ?? 'feed' ),
				)
			)
		);
		if ( ! $force_refresh ) {
			$cached = get_transient( SE_CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['sig'] ) && $cached['sig'] === $cache_sig ) {
				return $cached;
			}
		}

		$all_occ       = array();
		$all_series    = array();
		$errors        = array();
		$feed_timezone = '';

		foreach ( $sources as $src ) {
			$scheme = strtolower( (string) wp_parse_url( $src['url'], PHP_URL_SCHEME ) );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				$errors[] = sprintf( __( 'Feed (%s) must use http:// or https://.', 'starlight-events' ), $src['badge'] );
				continue;
			}
			$response = wp_safe_remote_get(
				$src['url'],
				array(
					'timeout'    => 15,
					'user-agent' => 'StarlightEvents-WordPress/' . SE_VERSION,
				)
			);

			if ( is_wp_error( $response ) ) {
				$errors[] = $response->get_error_message();
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = (string) wp_remote_retrieve_body( $response );

			if ( 200 !== $code || false === strpos( $body, 'BEGIN:VCALENDAR' ) ) {
				$errors[] = sprintf( __( 'Feed (%1$s) returned HTTP %2$d. Ensure the calendar is public or use its secret .ics URL.', 'starlight-events' ), $src['badge'], $code );
				continue;
			}

			$parsed = self::parse_ics( $body );
			if ( '' === $feed_timezone && ! empty( $parsed['feed_timezone'] ) ) {
				$feed_timezone = (string) $parsed['feed_timezone'];
			}
			foreach ( $parsed['occurrences'] as $occ ) {
				$occ['source']       = 'feed';
				$occ['source_index'] = $src['index'];
				$occ['source_badge'] = $src['badge'];
				$occ['source_slug']  = $src['slug'];
				$all_occ[]           = $occ;
			}
			foreach ( $parsed['series'] as $ser ) {
				$ser['source']       = 'feed';
				$ser['source_index'] = $src['index'];
				$ser['source_badge'] = $src['badge'];
				$ser['source_slug']  = $src['slug'];
				$all_series[]        = $ser;
			}
		}

		usort(
			$all_occ,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);
		usort(
			$all_series,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		$result = array(
			'occurrences'   => $all_occ,
			'series'        => $all_series,
			'sig'           => $cache_sig,
			'synced_at'     => time(),
			'feed_timezone' => $feed_timezone,
			'error'         => implode( ' ', $errors ),
		);

		if ( empty( $errors ) || ! empty( $all_occ ) ) {
			$ttl = max( 5, (int) ( $settings['cache_minutes'] ?? 30 ) ) * MINUTE_IN_SECONDS;
			set_transient( SE_CACHE_KEY, $result, $ttl );
		}

		return $result;
	}

	/**
	 * Parse an ICS string into expanded upcoming occurrences and unique series list.
	 *
	 * @param string $ics Raw ICS text.
	 * @return array<string, mixed>
	 */
	public static function parse_ics( $ics ) {
		$unfolded = preg_replace( "/\r\n[ \t]|\n[ \t]/", '', $ics );
		$lines    = preg_split( "/\r\n|\n|\r/", (string) $unfolded );

		$raw_events   = array();
		$current      = null;
		$in_vevent    = false;
		$in_vtimezone = false;
		$cal_tz_name  = '';
		$vtz_tzid     = '';

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( 'BEGIN:VTIMEZONE' === $line ) {
				$in_vtimezone = true;
				continue;
			}
			if ( 'END:VTIMEZONE' === $line ) {
				$in_vtimezone = false;
				continue;
			}
			if ( 'BEGIN:VEVENT' === $line ) {
				$in_vevent = true;
				$current   = array(
					'exdates_raw' => array(),
				);
				continue;
			}
			if ( 'END:VEVENT' === $line ) {
				if ( $in_vevent && is_array( $current ) && ! empty( $current['uid'] ) ) {
					$raw_events[] = $current;
				}
				$in_vevent = false;
				$current   = null;
				continue;
			}
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $prop_part, $val ) = explode( ':', $line, 2 );
			$prop_segs               = explode( ';', $prop_part );
			$prop_name               = strtoupper( $prop_segs[0] );

			if ( ! $in_vevent ) {
				if ( ! $in_vtimezone && 'X-WR-TIMEZONE' === $prop_name && '' === $cal_tz_name ) {
					$cal_tz_name = trim( $val, " \t\r\n\"" );
				} elseif ( $in_vtimezone && 'TZID' === $prop_name && '' === $vtz_tzid ) {
					$vtz_tzid = trim( $val, " \t\r\n\"" );
				}
				continue;
			}

			$params = array();
			for ( $i = 1; $i < count( $prop_segs ); $i++ ) {
				if ( false !== strpos( $prop_segs[ $i ], '=' ) ) {
					list( $pk, $pv )            = explode( '=', $prop_segs[ $i ], 2 );
					$params[ strtoupper( $pk ) ] = trim( $pv, " \t\r\n\"" );
				}
			}

			switch ( $prop_name ) {
				case 'UID':
					$current['uid'] = trim( $val );
					break;
				case 'SUMMARY':
					$current['title'] = self::unescape_ics_text( $val );
					break;
				case 'DESCRIPTION':
					$current['description'] = self::unescape_ics_text( $val );
					break;
				case 'LOCATION':
					$current['location'] = self::unescape_ics_text( $val );
					break;
				case 'STATUS':
					$current['status'] = strtoupper( trim( $val ) );
					break;
				case 'RRULE':
					$current['rrule'] = trim( $val );
					break;
				case 'DTSTART':
					$current['dtstart']        = trim( $val );
					$current['dtstart_params'] = $params;
					break;
				case 'DTEND':
					$current['dtend']        = trim( $val );
					$current['dtend_params'] = $params;
					break;
				case 'RECURRENCE-ID':
					$current['recurrence_id']        = trim( $val );
					$current['recurrence_id_params'] = $params;
					break;
				case 'EXDATE':
					foreach ( explode( ',', $val ) as $ex ) {
						$ex = trim( $ex );
						if ( '' !== $ex ) {
							$current['exdates_raw'][] = array(
								'val'    => $ex,
								'params' => $params,
							);
						}
					}
					break;
			}
		}

		$feed_tz_name = '' !== $cal_tz_name ? $cal_tz_name : $vtz_tzid;
		$cal_tz       = null;
		if ( '' !== $feed_tz_name ) {
			try {
				$cal_tz = new DateTimeZone( $feed_tz_name );
			} catch ( Exception $e ) {
				$feed_tz_name = '';
				$cal_tz       = null;
			}
		}

		$tz           = se_get_display_timezone( $feed_tz_name );
		$now_ts       = time();
		$horizon_ts   = $now_ts + ( 730 * DAY_IN_SECONDS );
		$window_start = $now_ts - ( 7 * DAY_IN_SECONDS );

		// Scan non-cancelled master events to detect Google Calendar _R<timestamp> split-series renames and expansion TZs.
		$latest_split_title = array();
		$master_tz_by_uid   = array();
		$master_tz_split    = array();
		foreach ( $raw_events as $ev ) {
			if ( ! empty( $ev['recurrence_id'] ) || ( isset( $ev['status'] ) && 'CANCELLED' === $ev['status'] ) ) {
				continue;
			}
			$canon_uid = self::canonical_uid( $ev['uid'] );
			$split_ts  = self::split_timestamp( $ev['uid'] );
			if ( '' !== $split_ts && ! empty( $ev['title'] ) ) {
				if ( ! isset( $latest_split_title[ $canon_uid ] ) || $split_ts > $latest_split_title[ $canon_uid ]['split_ts'] ) {
					$latest_split_title[ $canon_uid ] = array(
						'split_ts' => $split_ts,
						'title'    => (string) $ev['title'],
					);
				}
			}
			if ( ! empty( $ev['dtstart'] ) ) {
				$si = self::parse_ics_datetime( $ev['dtstart'], $ev['dtstart_params'] ?? array(), $tz, $cal_tz );
				if ( $si ) {
					if ( ! isset( $master_tz_by_uid[ $canon_uid ] ) || ( '' !== $split_ts && $split_ts > ( $master_tz_split[ $canon_uid ] ?? '' ) ) ) {
						$master_tz_by_uid[ $canon_uid ] = self::resolve_rrule_tz( $si, $cal_tz, $tz );
						$master_tz_split[ $canon_uid ]  = $split_ts;
					}
				}
			}
		}

		// Index RECURRENCE-ID overrides so rescheduled/cancelled single instances override the master RRULE.
		$overrides = array();
		foreach ( $raw_events as $ev ) {
			if ( ! empty( $ev['recurrence_id'] ) ) {
				$canon_uid = self::canonical_uid( $ev['uid'] );
				$ev['uid'] = $canon_uid;
				$rid       = self::parse_ics_datetime( $ev['recurrence_id'], $ev['recurrence_id_params'] ?? array(), $tz, $cal_tz );
				if ( $rid ) {
					$ov_tz  = $master_tz_by_uid[ $canon_uid ] ?? $rid['src_tz'];
					$ov_key = $rid['allday']
						? $rid['src_date']
						: ( new DateTimeImmutable( '@' . $rid['ts'] ) )->setTimezone( $ov_tz )->format( 'Y-m-d' );
					$overrides[ $canon_uid ][ $ov_key ] = $ev;
				}
			}
		}

		$occ_map      = array();
		$occ_split    = array();
		$master_uids  = array();

		foreach ( $raw_events as $ev ) {
			if ( ! empty( $ev['recurrence_id'] ) ) {
				continue; // Handled via $overrides or added if active.
			}
			if ( isset( $ev['status'] ) && 'CANCELLED' === $ev['status'] ) {
				continue;
			}
			if ( empty( $ev['dtstart'] ) ) {
				continue;
			}

			$start_info = self::parse_ics_datetime( $ev['dtstart'], $ev['dtstart_params'] ?? array(), $tz, $cal_tz );
			if ( ! $start_info ) {
				continue;
			}

			$end_info = ! empty( $ev['dtend'] )
				? ( self::parse_ics_datetime( $ev['dtend'], $ev['dtend_params'] ?? array(), $tz, $cal_tz ) ?: $start_info )
				: $start_info;

			$allday      = $start_info['allday'];
			$allday_days = 0;
			if ( $allday ) {
				$allday_days = self::compute_allday_extra_days( $start_info['date'], $end_info['date'] );
				$duration    = $allday_days * DAY_IN_SECONDS;
			} else {
				$duration = max( 0, $end_info['ts'] - $start_info['ts'] );
			}

			$raw_uid             = $ev['uid'];
			$uid                 = self::canonical_uid( $raw_uid );
			$split_ts            = self::split_timestamp( $raw_uid );
			$ev['uid']           = $uid;
			$master_uids[ $uid ] = true;
			if ( ! empty( $latest_split_title[ $uid ]['title'] ) ) {
				$ev['title'] = $latest_split_title[ $uid ]['title'];
			}

			$rrule_str   = $ev['rrule'] ?? '';
			$exdates     = array();
			$ev_rrule_tz = self::resolve_rrule_tz( $start_info, $cal_tz, $tz );
			foreach ( ( $ev['exdates_raw'] ?? array() ) as $ex_item ) {
				$parsed_ex = self::parse_ics_datetime( $ex_item['val'], $ex_item['params'], $tz, $cal_tz );
				if ( $parsed_ex ) {
					$exdates[] = $parsed_ex['allday']
						? $parsed_ex['src_date']
						: ( new DateTimeImmutable( '@' . $parsed_ex['ts'] ) )->setTimezone( $ev_rrule_tz )->format( 'Y-m-d' );
				}
			}
			$uid_ov      = $overrides[ $uid ] ?? array();
			$repeat_desc = self::describe_rrule( $rrule_str );

			if ( '' === $rrule_str ) {
				$occ_end_ts = $allday
					? ( ( new DateTimeImmutable( '@' . $start_info['ts'] ) )->setTimezone( $tz )->modify( "+{$allday_days} days" )->getTimestamp() )
					: ( $start_info['ts'] + $duration );
				$occ = self::make_occurrence( $ev, $start_info['ts'], $occ_end_ts, $allday, $tz, '' );
				if ( $occ['tend'] >= $window_start ) {
					$occ_key = $uid . '|' . $occ['dstart'];
					if ( ! isset( $occ_map[ $occ_key ] ) || $split_ts >= ( $occ_split[ $occ_key ] ?? '' ) ) {
						$occ_map[ $occ_key ]   = $occ;
						$occ_split[ $occ_key ] = $split_ts;
					}
				}
			} else {
				$expanded = self::expand_rrule( $ev, $start_info, $duration, $rrule_str, $exdates, $uid_ov, $window_start, $horizon_ts, $tz, $repeat_desc, $cal_tz, $allday_days );
				foreach ( $expanded as $occ ) {
					$occ_key = $uid . '|' . $occ['dstart'];
					if ( ! isset( $occ_map[ $occ_key ] ) || $split_ts >= ( $occ_split[ $occ_key ] ?? '' ) ) {
						$occ_map[ $occ_key ]   = $occ;
						$occ_split[ $occ_key ] = $split_ts;
					}
				}
			}
		}

		// Also include standalone RECURRENCE-ID overrides that had no master in feed.
		foreach ( $raw_events as $ev ) {
			if ( empty( $ev['recurrence_id'] ) || ( isset( $ev['status'] ) && 'CANCELLED' === $ev['status'] ) ) {
				continue;
			}
			$uid       = self::canonical_uid( $ev['uid'] );
			$ev['uid'] = $uid;
			if ( isset( $master_uids[ $uid ] ) ) {
				continue;
			}
			$start_info = self::parse_ics_datetime( $ev['dtstart'], $ev['dtstart_params'] ?? array(), $tz, $cal_tz );
			if ( ! $start_info ) {
				continue;
			}
			$end_info = ! empty( $ev['dtend'] )
				? ( self::parse_ics_datetime( $ev['dtend'], $ev['dtend_params'] ?? array(), $tz, $cal_tz ) ?: $start_info )
				: $start_info;
			if ( $start_info['allday'] ) {
				$ov_extra   = self::compute_allday_extra_days( $start_info['date'], $end_info['date'] );
				$occ_end_ts = ( new DateTimeImmutable( '@' . $start_info['ts'] ) )->setTimezone( $tz )->modify( "+{$ov_extra} days" )->getTimestamp();
			} else {
				$duration   = max( 0, $end_info['ts'] - $start_info['ts'] );
				$occ_end_ts = $start_info['ts'] + $duration;
			}
			$occ = self::make_occurrence( $ev, $start_info['ts'], $occ_end_ts, $start_info['allday'], $tz, '' );
			if ( $occ['tend'] >= $window_start ) {
				$occ_key = $uid . '|' . $occ['dstart'];
				if ( ! isset( $occ_map[ $occ_key ] ) ) {
					$occ_map[ $occ_key ] = $occ;
				}
			}
		}

		$occurrences = array_values( $occ_map );
		usort(
			$occurrences,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		$series = array();
		foreach ( $occurrences as $occ ) {
			$o_uid = $occ['uid'];
			if ( $occ['tend'] >= $now_ts && ! isset( $series[ $o_uid ] ) ) {
				$series[ $o_uid ] = $occ;
			}
		}
		$series_list = array_values( $series );

		return array(
			'occurrences'   => $occurrences,
			'series'        => $series_list,
			'feed_timezone' => $feed_tz_name,
		);
	}

	/**
	 * Build a normalized occurrence array.
	 */
	private static function make_occurrence( $ev, $tstart, $tend, $allday, $tz, $repeat_label ) {
		$dt_s = new DateTimeImmutable( '@' . $tstart );
		$dt_s = $dt_s->setTimezone( $tz );
		$dt_e = new DateTimeImmutable( '@' . $tend );
		$dt_e = $dt_e->setTimezone( $tz );

		$dstart = $dt_s->format( 'Y-m-d' );
		$dend   = $dt_e->format( 'Y-m-d' );

		if ( $allday ) {
			// Ensure all-day tend covers end of the last day in the display timezone.
			$end_day_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $dend . ' 23:55:00', $tz );
			if ( $end_day_dt ) {
				$tend = $end_day_dt->getTimestamp();
			}
		}

		$raw_desc = isset( $ev['description'] ) ? (string) $ev['description'] : '';
		$raw_desc = preg_replace( '#<br\s*/?>#i', "\n", $raw_desc );
		$raw_desc = preg_replace( '#</(p|div|li)>#i', "\n", $raw_desc );
		$desc     = trim( html_entity_decode( wp_strip_all_tags( $raw_desc ), ENT_QUOTES, 'UTF-8' ) );

		return array(
			'uid'          => (string) $ev['uid'],
			'title'        => isset( $ev['title'] ) ? (string) $ev['title'] : __( '(No Title)', 'starlight-events' ),
			'description'  => $desc,
			'excerpt'      => $desc ? wp_trim_words( $desc, 22, '…' ) : '',
			'location'     => isset( $ev['location'] ) ? trim( (string) $ev['location'] ) : '',
			'dstart'       => $dstart,
			'dend'         => $dend,
			'tstart'       => $tstart,
			'tend'         => $tend,
			'allday'       => (bool) $allday,
			'timezone'     => $tz->getName(),
			'repeat_label' => $repeat_label,
			'rrule'        => isset( $ev['rrule'] ) ? trim( (string) $ev['rrule'] ) : '',
			'gcal_link'    => self::build_gcal_add_link( $ev, $dt_s, $dt_e, $allday ),
		);
	}

	/**
	 * Compute inclusive extra days for an ICS all-day event (where DTEND is exclusive)
	 * using pure calendar math so DST Spring Forward / Fall Back cannot skew the span.
	 */
	private static function compute_allday_extra_days( $start_date, $end_date ) {
		$utc = new DateTimeZone( 'UTC' );
		$ds  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $start_date . ' 00:00:00', $utc );
		$de  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $end_date . ' 00:00:00', $utc );
		if ( ! $ds || ! $de || $de <= $ds ) {
			return 0;
		}
		$days = (int) $ds->diff( $de )->days;
		return $days >= 1 ? ( $days - 1 ) : 0;
	}

	/**
	 * Build an "Add to Google Calendar" URL for the event.
	 */
	public static function build_gcal_add_link( $ev, $dt_s, $dt_e, $allday ) {
		if ( $allday ) {
			$dates = $dt_s->format( 'Ymd' ) . '/' . $dt_e->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$utc   = new DateTimeZone( 'UTC' );
			$dates = $dt_s->setTimezone( $utc )->format( 'Ymd\THis\Z' ) . '/' . $dt_e->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		}

		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => $ev['title'] ?? '',
				'dates'    => $dates,
				'location' => $ev['location'] ?? '',
				'details'  => isset( $ev['description'] ) ? wp_trim_words( wp_strip_all_tags( $ev['description'] ), 40, '…' ) : '',
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Expand an RRULE into occurrences between $window_start and $horizon_ts.
	 */
	private static function expand_rrule( $ev, $start_info, $duration, $rrule_str, $exdates, $overrides, $window_start, $horizon_ts, $tz, $repeat_desc, $cal_tz = null, $allday_days = 0 ) {
		$rules = array();
		foreach ( explode( ';', $rrule_str ) as $pair ) {
			if ( false !== strpos( $pair, '=' ) ) {
				list( $k, $v )          = explode( '=', $pair, 2 );
				$rules[ strtoupper( $k ) ] = strtoupper( $v );
			}
		}

		$freq     = $rules['FREQ'] ?? '';
		$interval = max( 1, (int) ( $rules['INTERVAL'] ?? 1 ) );
		$count    = isset( $rules['COUNT'] ) ? (int) $rules['COUNT'] : 0;
		$until_ts = $horizon_ts;
		if ( ! empty( $rules['UNTIL'] ) ) {
			$u = self::parse_ics_datetime( $rules['UNTIL'], array(), $tz, $cal_tz );
			if ( $u ) {
				$u_ts     = ! empty( $u['allday'] ) ? ( $u['ts'] + DAY_IN_SECONDS - 1 ) : $u['ts'];
				$until_ts = min( $horizon_ts, $u_ts );
			}
		}

		$byday = ! empty( $rules['BYDAY'] ) ? explode( ',', $rules['BYDAY'] ) : array();
		$day_map = array(
			'SU' => 0,
			'MO' => 1,
			'TU' => 2,
			'WE' => 3,
			'TH' => 4,
			'FR' => 5,
			'SA' => 6,
		);

		$results   = array();
		$generated = 0;
		$max_iter  = 500;
		$iter      = 0;

		// Expand recurring instances in the event's own source TZID (or X-WR-TIMEZONE for Z-encoded DTSTARTs) so wall-clock time stays consistent across DST.
		$rrule_tz = self::resolve_rrule_tz( $start_info, $cal_tz, $tz );

		$base_dt = new DateTimeImmutable( '@' . $start_info['ts'] );
		$base_dt = $base_dt->setTimezone( $rrule_tz );
		$time_h  = (int) $base_dt->format( 'H' );
		$time_i  = (int) $base_dt->format( 'i' );
		$time_s  = (int) $base_dt->format( 's' );

		$emit = function ( $ts ) use ( &$results, &$generated, $count, $until_ts, $window_start, $exdates, $overrides, $ev, $duration, $allday_days, $start_info, $rrule_tz, $tz, $cal_tz, $repeat_desc ) {
			if ( $ts > $until_ts ) {
				return false;
			}
			if ( $count > 0 && $generated >= $count ) {
				return false;
			}
			$generated++;
			$dt       = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $rrule_tz );
			$date_key = $dt->format( 'Y-m-d' );

			if ( in_array( $date_key, $exdates, true ) ) {
				return true;
			}

			if ( isset( $overrides[ $date_key ] ) ) {
				$ov = $overrides[ $date_key ];
				if ( isset( $ov['status'] ) && 'CANCELLED' === $ov['status'] ) {
					return true;
				}
				$ov_s = self::parse_ics_datetime( $ov['dtstart'], $ov['dtstart_params'] ?? array(), $tz, $cal_tz );
				if ( $ov_s ) {
					$ov_e = ! empty( $ov['dtend'] )
						? ( self::parse_ics_datetime( $ov['dtend'], $ov['dtend_params'] ?? array(), $tz, $cal_tz ) ?: $ov_s )
						: $ov_s;
					if ( $ov_s['allday'] ) {
						$ov_extra  = self::compute_allday_extra_days( $ov_s['date'], $ov_e['date'] );
						$ov_end_ts = ( new DateTimeImmutable( '@' . $ov_s['ts'] ) )->setTimezone( $tz )->modify( "+{$ov_extra} days" )->getTimestamp();
					} else {
						$ov_dur    = max( 0, $ov_e['ts'] - $ov_s['ts'] );
						$ov_end_ts = $ov_s['ts'] + $ov_dur;
					}
					$occ = self::make_occurrence( $ov, $ov_s['ts'], $ov_end_ts, $ov_s['allday'], $tz, $repeat_desc );
					if ( $occ['tend'] >= $window_start ) {
						$results[] = $occ;
					}
				}
				return true;
			}

			$occ_end_ts = $start_info['allday']
				? ( ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->modify( "+{$allday_days} days" )->getTimestamp() )
				: ( $ts + $duration );
			if ( $occ_end_ts >= $window_start ) {
				$results[] = self::make_occurrence( $ev, $ts, $occ_end_ts, $start_info['allday'], $tz, $repeat_desc );
			}
			return true;
		};

		$win_dt = ( new DateTimeImmutable( '@' . $window_start ) )->setTimezone( $rrule_tz );

		if ( 'WEEKLY' === $freq && ! empty( $byday ) ) {
			$wkst_code  = ( ! empty( $rules['WKST'] ) && isset( $day_map[ $rules['WKST'] ] ) ) ? $rules['WKST'] : 'MO';
			$wkst_num   = $day_map[ $wkst_code ];
			$dow        = (int) $base_dt->format( 'w' );
			$back       = ( $dow - $wkst_num + 7 ) % 7;
			$week_start = $base_dt->modify( "-{$back} days" )->setTime( $time_h, $time_i, $time_s );

			$week_offsets = array();
			foreach ( $byday as $code ) {
				$code = preg_replace( '/[^A-Z]/', '', $code );
				if ( isset( $day_map[ $code ] ) ) {
					$week_offsets[] = ( $day_map[ $code ] - $wkst_num + 7 ) % 7;
				}
			}
			$week_offsets = array_values( array_unique( $week_offsets ) );
			sort( $week_offsets );

			// Fast-forward cursor when COUNT is unset so long-running weekly series do not hit $max_iter before $window_start.
			if ( $count <= 0 && $week_start->getTimestamp() < $window_start ) {
				$days_diff = (int) $week_start->diff( $win_dt )->days;
				$step_days = 7 * $interval;
				$jumps     = max( 0, (int) floor( $days_diff / $step_days ) - 1 );
				if ( $jumps > 0 ) {
					$week_start = $week_start->modify( '+' . ( $jumps * $step_days ) . ' days' )->setTime( $time_h, $time_i, $time_s );
				}
			}

			while ( $iter < $max_iter ) {
				$iter++;
				foreach ( $week_offsets as $offset ) {
					$cand = $week_start->modify( "+{$offset} days" )->setTime( $time_h, $time_i, $time_s );
					$ts   = $cand->getTimestamp();
					if ( $ts < $start_info['ts'] ) {
						continue;
					}
					if ( ! $emit( $ts ) ) {
						break 2;
					}
				}
				$week_start = $week_start->modify( '+' . ( 7 * $interval ) . ' days' )->setTime( $time_h, $time_i, $time_s );
				if ( $week_start->getTimestamp() > $until_ts ) {
					break;
				}
			}
		} elseif ( 'MONTHLY' === $freq && ! empty( $byday ) ) {
			$month_cur = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $base_dt->format( 'Y-m-01' ) . ' 00:00:00', $rrule_tz );

			if ( $count <= 0 && $month_cur->getTimestamp() < $window_start ) {
				$months_diff = ( (int) $win_dt->format( 'Y' ) - (int) $month_cur->format( 'Y' ) ) * 12 + ( (int) $win_dt->format( 'n' ) - (int) $month_cur->format( 'n' ) );
				$jumps       = max( 0, (int) floor( $months_diff / $interval ) - 1 );
				if ( $jumps > 0 ) {
					$month_cur = $month_cur->modify( '+' . ( $jumps * $interval ) . ' months' );
				}
			}

			while ( $iter < $max_iter ) {
				$iter++;
				$days_in_mo = (int) $month_cur->format( 't' );
				$cands      = array();
				foreach ( $byday as $code ) {
					if ( preg_match( '/^(-?\d+)?(SU|MO|TU|WE|TH|FR|SA)$/', $code, $dm ) ) {
						$target_dow = $day_map[ $dm[2] ];
						$matches    = array();
						for ( $d = 1; $d <= $days_in_mo; $d++ ) {
							$cand_dt = $month_cur->setDate( (int) $month_cur->format( 'Y' ), (int) $month_cur->format( 'n' ), $d );
							if ( (int) $cand_dt->format( 'w' ) === $target_dow ) {
								$matches[] = $cand_dt->setTime( $time_h, $time_i, $time_s )->getTimestamp();
							}
						}
						if ( '' === $dm[1] ) {
							// Un-prefixed BYDAY (e.g. BYDAY=MO) matches every occurrence in the month.
							foreach ( $matches as $mts ) {
								$cands[] = $mts;
							}
						} else {
							$ord = (int) $dm[1];
							$idx = ( $ord > 0 ) ? ( $ord - 1 ) : ( count( $matches ) + $ord );
							if ( isset( $matches[ $idx ] ) ) {
								$cands[] = $matches[ $idx ];
							}
						}
					}
				}
				$cands = array_values( array_unique( $cands ) );
				sort( $cands );
				foreach ( $cands as $ts ) {
					if ( $ts < $start_info['ts'] ) {
						continue;
					}
					if ( ! $emit( $ts ) ) {
						break 2;
					}
				}
				$month_cur = $month_cur->modify( "+{$interval} months" );
				if ( $month_cur->getTimestamp() > $until_ts ) {
					break;
				}
			}
		} elseif ( 'MONTHLY' === $freq ) {
			$orig_day  = (int) $base_dt->format( 'j' );
			$month_cur = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $base_dt->format( 'Y-m-01' ) . ' 00:00:00', $rrule_tz );

			if ( $count <= 0 && $month_cur->getTimestamp() < $window_start ) {
				$months_diff = ( (int) $win_dt->format( 'Y' ) - (int) $month_cur->format( 'Y' ) ) * 12 + ( (int) $win_dt->format( 'n' ) - (int) $month_cur->format( 'n' ) );
				$jumps       = max( 0, (int) floor( $months_diff / $interval ) - 1 );
				if ( $jumps > 0 ) {
					$month_cur = $month_cur->modify( '+' . ( $jumps * $interval ) . ' months' );
				}
			}

			while ( $iter < $max_iter ) {
				$iter++;
				if ( $orig_day <= (int) $month_cur->format( 't' ) ) {
					$cur = $month_cur->setDate( (int) $month_cur->format( 'Y' ), (int) $month_cur->format( 'n' ), $orig_day )->setTime( $time_h, $time_i, $time_s );
					if ( $cur->getTimestamp() >= $start_info['ts'] && ! $emit( $cur->getTimestamp() ) ) {
						break;
					}
				}
				$month_cur = $month_cur->modify( "+{$interval} months" );
				if ( $month_cur->getTimestamp() > $until_ts ) {
					break;
				}
			}
		} else {
			$cur = $base_dt;
			if ( $count <= 0 && $cur->getTimestamp() < $window_start ) {
				if ( 'DAILY' === $freq ) {
					$days_diff = (int) $cur->diff( $win_dt )->days;
					$jumps     = max( 0, (int) floor( $days_diff / $interval ) - 1 );
					if ( $jumps > 0 ) {
						$cur = $cur->modify( '+' . ( $jumps * $interval ) . ' days' )->setTime( $time_h, $time_i, $time_s );
					}
				} elseif ( 'WEEKLY' === $freq ) {
					$days_diff = (int) $cur->diff( $win_dt )->days;
					$step_days = 7 * $interval;
					$jumps     = max( 0, (int) floor( $days_diff / $step_days ) - 1 );
					if ( $jumps > 0 ) {
						$cur = $cur->modify( '+' . ( $jumps * $step_days ) . ' days' )->setTime( $time_h, $time_i, $time_s );
					}
				} elseif ( 'YEARLY' === $freq ) {
					$years_diff = (int) $win_dt->format( 'Y' ) - (int) $cur->format( 'Y' );
					$jumps      = max( 0, (int) floor( $years_diff / $interval ) - 1 );
					if ( $jumps > 0 ) {
						$cur = $cur->modify( '+' . ( $jumps * $interval ) . ' years' )->setTime( $time_h, $time_i, $time_s );
					}
				}
			}

			$orig_month = (int) $base_dt->format( 'n' );
			$orig_day   = (int) $base_dt->format( 'j' );
			while ( $iter < $max_iter ) {
				$iter++;
				if ( 'YEARLY' === $freq ) {
					$cand_y = (int) $cur->format( 'Y' );
					if ( checkdate( $orig_month, $orig_day, $cand_y ) ) {
						$cand_dt = $cur->setDate( $cand_y, $orig_month, $orig_day )->setTime( $time_h, $time_i, $time_s );
						if ( ! $emit( $cand_dt->getTimestamp() ) ) {
							break;
						}
					}
					$cur = $cur->setDate( $cand_y + $interval, 1, 1 )->setTime( $time_h, $time_i, $time_s );
					if ( $cur->getTimestamp() > $until_ts ) {
						break;
					}
					continue;
				}
				if ( ! $emit( $cur->getTimestamp() ) ) {
					break;
				}
				switch ( $freq ) {
					case 'DAILY':
						$cur = $cur->modify( "+{$interval} days" )->setTime( $time_h, $time_i, $time_s );
						break;
					case 'WEEKLY':
						$cur = $cur->modify( '+' . ( 7 * $interval ) . ' days' )->setTime( $time_h, $time_i, $time_s );
						break;
					default:
						return $results;
				}
			}
		}

		return $results;
	}

	/**
	 * Strip Google Calendar split-series suffix (_RYYYYMMDDTHHMMSS) to resolve canonical base UID.
	 */
	private static function canonical_uid( $uid ) {
		return (string) preg_replace( '/_R\d{8}T\d{6}(?=@|$)/i', '', trim( (string) $uid ) );
	}

	/**
	 * Extract the _RYYYYMMDDTHHMMSS split timestamp from a Google Calendar split UID, or ''.
	 */
	private static function split_timestamp( $uid ) {
		if ( preg_match( '/_R(\d{8}T\d{6})(?=@|$)/i', trim( (string) $uid ), $m ) ) {
			return strtoupper( $m[1] );
		}
		return '';
	}

	/**
	 * Resolve the timezone in which an RRULE series should be expanded across DST boundaries.
	 * If a recurring DTSTART was exported in UTC ('Z') without a TZID, prefer the calendar's
	 * X-WR-TIMEZONE when available so local wall-clock times do not shift by 1 hour across DST.
	 */
	private static function resolve_rrule_tz( $start_info, $cal_tz, $display_tz ) {
		if ( ! empty( $start_info['allday'] ) ) {
			return $display_tz;
		}
		if ( ! empty( $start_info['is_utc_z'] ) && $cal_tz instanceof DateTimeZone ) {
			return $cal_tz;
		}
		if ( isset( $start_info['src_tz'] ) && $start_info['src_tz'] instanceof DateTimeZone ) {
			return $start_info['src_tz'];
		}
		return $cal_tz ?: $display_tz;
	}

	/**
	 * Parse an ICS DTSTART/DTEND value into a Unix timestamp and date string.
	 */
	private static function parse_ics_datetime( $val, $params = array(), $target_tz = null, $cal_tz = null ) {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return null;
		}
		if ( null === $target_tz ) {
			$target_tz = se_get_display_timezone();
		}

		// All-day YYYYMMDD
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $val, $m ) ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', "{$m[1]}-{$m[2]}-{$m[3]} 00:00:00", $target_tz );
			return $dt ? array(
				'ts'       => $dt->getTimestamp(),
				'date'     => $dt->format( 'Y-m-d' ),
				'src_date' => $dt->format( 'Y-m-d' ),
				'src_tz'   => $target_tz,
				'is_utc_z' => false,
				'allday'   => true,
			) : null;
		}

		// Datetime YYYYMMDDTHHMMSS(Z?)
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $val, $m ) ) {
			$iso = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
			if ( 'Z' === $m[7] ) {
				$src_tz = new DateTimeZone( 'UTC' );
			} elseif ( ! empty( $params['TZID'] ) ) {
				try {
					$src_tz = new DateTimeZone( $params['TZID'] );
				} catch ( Exception $e ) {
					$src_tz = $cal_tz ?: $target_tz;
				}
			} else {
				$src_tz = $cal_tz ?: $target_tz;
			}

			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $iso, $src_tz );
			if ( ! $dt ) {
				return null;
			}
			$local = $dt->setTimezone( $target_tz );
			return array(
				'ts'       => $local->getTimestamp(),
				'date'     => $local->format( 'Y-m-d' ),
				'src_date' => $dt->format( 'Y-m-d' ),
				'src_tz'   => $src_tz,
				'is_utc_z' => ( 'Z' === $m[7] ),
				'allday'   => false,
			);
		}

		return null;
	}

	/**
	 * Produce a short human-readable repeat badge (e.g. "Weekly", "Monthly").
	 */
	private static function describe_rrule( $rrule ) {
		if ( '' === $rrule ) {
			return '';
		}
		if ( preg_match( '/FREQ=(DAILY|WEEKLY|MONTHLY|YEARLY)/i', $rrule, $m ) ) {
			return ucfirst( strtolower( $m[1] ) );
		}
		return 'Recurring';
	}

	/**
	 * Unescape RFC 5545 text escapes (\n, \,, \;).
	 */
	private static function unescape_ics_text( $text ) {
		return strtr(
			(string) $text,
			array(
				'\n'  => "\n",
				'\N'  => "\n",
				'\,'  => ',',
				'\;'  => ';',
				'\\\\' => '\\',
			)
		);
	}
}
