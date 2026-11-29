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

		// Handle raw calendar ID (e.g. xxx@group.calendar.google.com or user@gmail.com)
		if ( false === strpos( $input, '://' ) && false !== strpos( $input, '@' ) ) {
			return 'https://calendar.google.com/calendar/ical/' . rawurlencode( $input ) . '/public/basic.ics';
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

		$cache_sig = md5( wp_json_encode( $sources ) );
		if ( ! $force_refresh ) {
			$cached = get_transient( SE_CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['sig'] ) && $cached['sig'] === $cache_sig ) {
				return $cached;
			}
		}

		$all_occ    = array();
		$all_series = array();
		$errors     = array();

		foreach ( $sources as $src ) {
			$response = wp_remote_get(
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
			'occurrences' => $all_occ,
			'series'      => $all_series,
			'sig'         => $cache_sig,
			'synced_at'   => (int) current_time( 'timestamp' ),
			'error'       => implode( ' ', $errors ),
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

		$raw_events = array();
		$current    = null;
		$in_vevent  = false;

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( 'BEGIN:VEVENT' === $line ) {
				$in_vevent = true;
				$current   = array(
					'exdates' => array(),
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
			if ( ! $in_vevent || '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $prop_part, $val ) = explode( ':', $line, 2 );
			$prop_segs               = explode( ';', $prop_part );
			$prop_name               = strtoupper( $prop_segs[0] );
			$params                  = array();
			for ( $i = 1; $i < count( $prop_segs ); $i++ ) {
				if ( false !== strpos( $prop_segs[ $i ], '=' ) ) {
					list( $pk, $pv )            = explode( '=', $prop_segs[ $i ], 2 );
					$params[ strtoupper( $pk ) ] = $pv;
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
						$parsed_ex = self::parse_ics_datetime( trim( $ex ), $params );
						if ( $parsed_ex ) {
							$current['exdates'][] = $parsed_ex['date'];
						}
					}
					break;
			}
		}

		// Index RECURRENCE-ID overrides so rescheduled/cancelled single instances override the master RRULE.
		$overrides = array();
		foreach ( $raw_events as $ev ) {
			if ( ! empty( $ev['recurrence_id'] ) ) {
				$rid = self::parse_ics_datetime( $ev['recurrence_id'], $ev['recurrence_id_params'] ?? array() );
				if ( $rid ) {
					$overrides[ $ev['uid'] ][ $rid['date'] ] = $ev;
				}
			}
		}

		$tz           = wp_timezone();
		$now_ts       = (int) current_time( 'timestamp' );
		$horizon_ts   = $now_ts + ( 365 * DAY_IN_SECONDS );
		$window_start = $now_ts - ( 7 * DAY_IN_SECONDS );
		$occurrences  = array();
		$series       = array();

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

			$start_info = self::parse_ics_datetime( $ev['dtstart'], $ev['dtstart_params'] ?? array(), $tz );
			if ( ! $start_info ) {
				continue;
			}

			$end_info = ! empty( $ev['dtend'] )
				? self::parse_ics_datetime( $ev['dtend'], $ev['dtend_params'] ?? array(), $tz )
				: $start_info;

			$allday   = $start_info['allday'];
			$duration = max( 0, $end_info['ts'] - $start_info['ts'] );
			if ( $allday && $duration >= DAY_IN_SECONDS ) {
				// ICS all-day DTEND is exclusive.
				$duration -= DAY_IN_SECONDS;
			}

			$uid         = $ev['uid'];
			$rrule_str   = $ev['rrule'] ?? '';
			$exdates     = $ev['exdates'] ?? array();
			$uid_ov      = $overrides[ $uid ] ?? array();
			$repeat_desc = self::describe_rrule( $rrule_str );

			if ( '' === $rrule_str ) {
				$occ = self::make_occurrence( $ev, $start_info['ts'], $start_info['ts'] + $duration, $allday, $tz, '' );
				if ( $occ['tend'] >= $window_start ) {
					$occurrences[] = $occ;
				}
				if ( $occ['tend'] >= $window_start && ! isset( $series[ $uid ] ) ) {
					$series[ $uid ] = $occ;
				}
			} else {
				$expanded = self::expand_rrule( $ev, $start_info, $duration, $rrule_str, $exdates, $uid_ov, $window_start, $horizon_ts, $tz, $repeat_desc );
				foreach ( $expanded as $occ ) {
					$occurrences[] = $occ;
					if ( $occ['tend'] >= $now_ts && ! isset( $series[ $uid ] ) ) {
						$series[ $uid ] = $occ;
					}
				}
			}
		}

		// Also include standalone RECURRENCE-ID overrides that had no master in feed.
		foreach ( $raw_events as $ev ) {
			if ( empty( $ev['recurrence_id'] ) || ( isset( $ev['status'] ) && 'CANCELLED' === $ev['status'] ) ) {
				continue;
			}
			$uid = $ev['uid'];
			if ( isset( $series[ $uid ] ) ) {
				continue;
			}
			$start_info = self::parse_ics_datetime( $ev['dtstart'], $ev['dtstart_params'] ?? array(), $tz );
			if ( ! $start_info ) {
				continue;
			}
			$end_info = ! empty( $ev['dtend'] ) ? self::parse_ics_datetime( $ev['dtend'], $ev['dtend_params'] ?? array(), $tz ) : $start_info;
			$duration = max( 0, $end_info['ts'] - $start_info['ts'] );
			if ( $start_info['allday'] && $duration >= DAY_IN_SECONDS ) {
				$duration -= DAY_IN_SECONDS;
			}
			$occ = self::make_occurrence( $ev, $start_info['ts'], $start_info['ts'] + $duration, $start_info['allday'], $tz, '' );
			if ( $occ['tend'] >= $window_start ) {
				$occurrences[] = $occ;
				if ( $occ['tend'] >= $now_ts ) {
					$series[ $uid ] = $occ;
				}
			}
		}

		usort(
			$occurrences,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		$series_list = array_values( $series );
		usort(
			$series_list,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		return array(
			'occurrences' => $occurrences,
			'series'      => $series_list,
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
			// Ensure all-day tend covers end of the last day.
			$tend = (int) strtotime( $dend . ' 23:55:00' );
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
			'repeat_label' => $repeat_label,
			'rrule'        => isset( $ev['rrule'] ) ? trim( (string) $ev['rrule'] ) : '',
			'gcal_link'    => self::build_gcal_add_link( $ev, $dt_s, $dt_e, $allday ),
		);
	}

	/**
	 * Build an "Add to Google Calendar" URL for the event.
	 */
	private static function build_gcal_add_link( $ev, $dt_s, $dt_e, $allday ) {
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
	private static function expand_rrule( $ev, $start_info, $duration, $rrule_str, $exdates, $overrides, $window_start, $horizon_ts, $tz, $repeat_desc ) {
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
			$u = self::parse_ics_datetime( $rules['UNTIL'], array(), $tz );
			if ( $u ) {
				$until_ts = min( $horizon_ts, $u['ts'] );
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

		$base_dt = new DateTimeImmutable( '@' . $start_info['ts'] );
		$base_dt = $base_dt->setTimezone( $tz );
		$time_h  = (int) $base_dt->format( 'H' );
		$time_i  = (int) $base_dt->format( 'i' );
		$time_s  = (int) $base_dt->format( 's' );

		$emit = function ( $ts ) use ( &$results, &$generated, $count, $until_ts, $window_start, $exdates, $overrides, $ev, $duration, $start_info, $tz, $repeat_desc ) {
			if ( $ts > $until_ts ) {
				return false;
			}
			if ( $count > 0 && $generated >= $count ) {
				return false;
			}
			$generated++;
			$dt       = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			$date_key = $dt->format( 'Y-m-d' );

			if ( in_array( $date_key, $exdates, true ) ) {
				return true;
			}

			if ( isset( $overrides[ $date_key ] ) ) {
				$ov = $overrides[ $date_key ];
				if ( isset( $ov['status'] ) && 'CANCELLED' === $ov['status'] ) {
					return true;
				}
				$ov_s = self::parse_ics_datetime( $ov['dtstart'], $ov['dtstart_params'] ?? array(), $tz );
				$ov_e = ! empty( $ov['dtend'] ) ? self::parse_ics_datetime( $ov['dtend'], $ov['dtend_params'] ?? array(), $tz ) : $ov_s;
				if ( $ov_s ) {
					$ov_dur = max( 0, $ov_e['ts'] - $ov_s['ts'] );
					if ( $ov_s['allday'] && $ov_dur >= DAY_IN_SECONDS ) {
						$ov_dur -= DAY_IN_SECONDS;
					}
					$occ = self::make_occurrence( $ov, $ov_s['ts'], $ov_s['ts'] + $ov_dur, $ov_s['allday'], $tz, $repeat_desc );
					if ( $occ['tend'] >= $window_start ) {
						$results[] = $occ;
					}
				}
				return true;
			}

			if ( ( $ts + $duration ) >= $window_start ) {
				$results[] = self::make_occurrence( $ev, $ts, $ts + $duration, $start_info['allday'], $tz, $repeat_desc );
			}
			return true;
		};

		if ( 'WEEKLY' === $freq && ! empty( $byday ) ) {
			// Start from Sunday of the base week.
			$dow        = (int) $base_dt->format( 'w' );
			$week_start = $base_dt->modify( "-{$dow} days" );
			while ( $iter < $max_iter ) {
				$iter++;
				foreach ( $byday as $code ) {
					$code = preg_replace( '/[^A-Z]/', '', $code );
					if ( ! isset( $day_map[ $code ] ) ) {
						continue;
					}
					$offset = $day_map[ $code ];
					$cand   = $week_start->modify( "+{$offset} days" )->setTime( $time_h, $time_i, $time_s );
					$ts     = $cand->getTimestamp();
					if ( $ts < $start_info['ts'] ) {
						continue;
					}
					if ( ! $emit( $ts ) ) {
						break 2;
					}
				}
				$week_start = $week_start->modify( '+' . ( 7 * $interval ) . ' days' );
				if ( $week_start->getTimestamp() > $until_ts ) {
					break;
				}
			}
		} elseif ( 'MONTHLY' === $freq && ! empty( $byday ) ) {
			$full_days = array(
				'SU' => 'Sunday',
				'MO' => 'Monday',
				'TU' => 'Tuesday',
				'WE' => 'Wednesday',
				'TH' => 'Thursday',
				'FR' => 'Friday',
				'SA' => 'Saturday',
			);
			$ordinals = array(
				1  => 'first',
				2  => 'second',
				3  => 'third',
				4  => 'fourth',
				5  => 'fifth',
				-1 => 'last',
			);
			$month_cur = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $base_dt->format( 'Y-m-01' ) . ' 00:00:00', $tz );
			while ( $iter < $max_iter ) {
				$iter++;
				$ym         = $month_cur->format( 'Y-m' );
				$month_name = $month_cur->format( 'F Y' );
				$cands      = array();
				foreach ( $byday as $code ) {
					if ( preg_match( '/^(-?\d+)?(SU|MO|TU|WE|TH|FR|SA)$/', $code, $dm ) ) {
						$ord  = ( '' !== $dm[1] ) ? (int) $dm[1] : 1;
						$dstr = $full_days[ $dm[2] ];
						if ( isset( $ordinals[ $ord ] ) ) {
							$dt = new DateTimeImmutable( $ordinals[ $ord ] . ' ' . $dstr . ' of ' . $month_name, $tz );
							if ( $dt->format( 'Y-m' ) === $ym ) {
								$cands[] = $dt->setTime( $time_h, $time_i, $time_s )->getTimestamp();
							}
						}
					}
				}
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
		} else {
			$cur = $base_dt;
			while ( $iter < $max_iter ) {
				$iter++;
				if ( ! $emit( $cur->getTimestamp() ) ) {
					break;
				}
				switch ( $freq ) {
					case 'DAILY':
						$cur = $cur->modify( "+{$interval} days" );
						break;
					case 'WEEKLY':
						$cur = $cur->modify( '+' . ( 7 * $interval ) . ' days' );
						break;
					case 'MONTHLY':
						$cur = $cur->modify( "+{$interval} months" );
						break;
					case 'YEARLY':
						$cur = $cur->modify( "+{$interval} years" );
						break;
					default:
						return $results;
				}
			}
		}

		return $results;
	}

	/**
	 * Parse an ICS DTSTART/DTEND value into a Unix timestamp and date string.
	 */
	private static function parse_ics_datetime( $val, $params = array(), $target_tz = null ) {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return null;
		}
		if ( null === $target_tz ) {
			$target_tz = wp_timezone();
		}

		// All-day YYYYMMDD
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $val, $m ) ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', "{$m[1]}-{$m[2]}-{$m[3]} 00:00:00", $target_tz );
			return $dt ? array(
				'ts'     => $dt->getTimestamp(),
				'date'   => $dt->format( 'Y-m-d' ),
				'allday' => true,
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
					$src_tz = $target_tz;
				}
			} else {
				$src_tz = $target_tz;
			}

			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $iso, $src_tz );
			if ( ! $dt ) {
				return null;
			}
			$local = $dt->setTimezone( $target_tz );
			return array(
				'ts'     => $local->getTimestamp(),
				'date'   => $local->format( 'Y-m-d' ),
				'allday' => false,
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
