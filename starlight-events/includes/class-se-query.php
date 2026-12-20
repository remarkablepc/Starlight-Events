<?php
/**
 * Event Query, Local Events Merger, Smart Description & Powerfields Resolver for Starlight Events.
 *
 * @package Starlight_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SE_Query {

	/**
	 * Expand locally created WordPress events into occurrences.
	 *
	 * @return array<string, array<int, array<string, mixed>>> { occurrences, series }
	 */
	public static function get_local_expanded() {
		$locals      = se_get_local_events();
		$occurrences = array();
		$series      = array();

		if ( empty( $locals ) ) {
			return array(
				'occurrences' => array(),
				'series'      => array(),
			);
		}

		$tz           = se_get_display_timezone();
		$now_ts       = time();
		$window_start = $now_ts - ( 7 * DAY_IN_SECONDS );
		$horizon_ts   = $now_ts + ( 730 * DAY_IN_SECONDS );

		foreach ( $locals as $uid => $ev ) {
			$start_date = (string) ( $ev['start_date'] ?? '' );
			$end_date   = (string) ( $ev['end_date'] ?? $start_date );
			if ( '' === $start_date ) {
				continue;
			}

			$allday = ! empty( $ev['allday'] );
			$st_str = $allday ? '00:00:00' : ( (string) ( $ev['start_time'] ?? '09:00' ) . ':00' );
			$en_str = $allday ? '23:55:00' : ( (string) ( $ev['end_time'] ?? '17:00' ) . ':00' );

			$dt_s = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $start_date . ' ' . $st_str, $tz );
			$dt_e = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $end_date . ' ' . $en_str, $tz );
			if ( ! $dt_s || ! $dt_e ) {
				continue;
			}

			$duration = max( 0, $dt_e->getTimestamp() - $dt_s->getTimestamp() );
			$repeat   = (string) ( $ev['repeat'] ?? 'none' );
			$desc     = trim( (string) ( $ev['description'] ?? '' ) );
			$title    = (string) ( $ev['title'] ?? __( '(No Title)', 'starlight-events' ) );
			$location = (string) ( $ev['location'] ?? '' );

			$cur       = $dt_s;
			$orig_day  = (int) $dt_s->format( 'j' );
			$cur_month = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $dt_s->format( 'Y-m-01' ) . ' ' . $st_str, $tz );
			$limit     = ( 'none' === $repeat ) ? 1 : 60;

			for ( $i = 0; $i < $limit; $i++ ) {
				$tstart = $cur->getTimestamp();
				if ( $tstart > $horizon_ts ) {
					break;
				}
				$tend = $tstart + $duration;
				if ( $tend >= $window_start ) {
					$cur_end = ( new DateTimeImmutable( '@' . $tend ) )->setTimezone( $tz );
					$occ     = array(
						'uid'          => (string) $uid,
						'title'        => $title,
						'description'  => $desc,
						'excerpt'      => $desc ? wp_trim_words( wp_strip_all_tags( $desc ), 22, '…' ) : '',
						'location'     => $location,
						'dstart'       => $cur->format( 'Y-m-d' ),
						'dend'         => $cur_end->format( 'Y-m-d' ),
						'tstart'       => $tstart,
						'tend'         => $tend,
						'allday'       => $allday,
						'timezone'     => $tz->getName(),
						'repeat_label' => ( 'none' === $repeat ) ? '' : ucfirst( $repeat ),
						'rrule'        => ( 'weekly' === $repeat ) ? 'FREQ=WEEKLY' : ( ( 'monthly' === $repeat ) ? 'FREQ=MONTHLY' : '' ),
						'gcal_link'    => SE_ICS::build_gcal_add_link(
							array(
								'title'       => $title,
								'location'    => $location,
								'description' => $desc,
							),
							$cur,
							$cur_end,
							$allday
						),
						'source'       => 'local',
						'source_badge' => 'WP',
					);
					$occurrences[] = $occ;
					if ( $tend >= $now_ts && ! isset( $series[ $uid ] ) ) {
						$series[ $uid ] = $occ;
					}
				}

				if ( 'weekly' === $repeat ) {
					$cur = $cur->modify( '+7 days' );
				} elseif ( 'monthly' === $repeat ) {
					$cur_month = $cur_month->modify( '+1 month' );
					$max_day   = (int) $cur_month->format( 't' );
					$cur       = $cur_month->setDate( (int) $cur_month->format( 'Y' ), (int) $cur_month->format( 'n' ), min( $orig_day, $max_day ) );
				} else {
					break;
				}
			}
		}

		return array(
			'occurrences' => $occurrences,
			'series'      => array_values( $series ),
		);
	}

	/**
	 * Query upcoming events from feed + local events.
	 *
	 * @param array<string, mixed> $args Display & filter options.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_events( $args ) {
		$feed        = SE_ICS::get_feed_data( false );
		$local       = self::get_local_expanded();
		$occurrences = array_merge(
			isset( $feed['occurrences'] ) && is_array( $feed['occurrences'] ) ? $feed['occurrences'] : array(),
			$local['occurrences']
		);

		if ( empty( $occurrences ) ) {
			return array();
		}

		usort(
			$occurrences,
			function ( $a, $b ) {
				return $a['tstart'] <=> $b['tstart'];
			}
		);

		$meta          = se_get_event_meta();
		$now           = time();
		$starred_only  = ! empty( $args['starred_only'] );
		$window        = isset( $args['window'] ) ? (string) $args['window'] : 'rolling';
		$rolling_days  = max( 1, (int) ( $args['rolling_days'] ?? 30 ) );
		$window_extend = isset( $args['window_extend'] ) ? (string) $args['window_extend'] : 'end_of_month';
		$recurring     = isset( $args['recurring'] ) ? (string) $args['recurring'] : 'group';
		$limit         = isset( $args['limit'] ) ? (int) $args['limit'] : 0;
		$min_events    = isset( $args['min_events'] ) ? max( 0, (int) $args['min_events'] ) : 0;
		$search        = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
		$calendar_raw  = isset( $args['calendar'] ) ? strtolower( trim( (string) $args['calendar'] ) ) : '';
		$cal_filters   = ( '' !== $calendar_raw && 'all' !== $calendar_raw )
			? array_filter( array_map( 'trim', explode( ',', $calendar_raw ) ) )
			: array();

		$end_ts = self::compute_window_end( $now, $window, $rolling_days, $window_extend );

		$items = self::filter_and_group( $occurrences, $meta, $now, $end_ts, $starred_only, $search, $cal_filters, $recurring, $args );

		// If light month has fewer than min_events, look further ahead into upcoming future events.
		if ( $min_events > 0 && null !== $end_ts && count( $items ) < $min_events ) {
			$future_items = self::filter_and_group( $occurrences, $meta, $now, null, $starred_only, $search, $cal_filters, $recurring, $args );
			if ( count( $future_items ) > count( $items ) ) {
				$items = array_slice( $future_items, 0, max( $min_events, count( $items ) ) );
			}
		}

		if ( $limit > 0 && count( $items ) > $limit ) {
			if ( isset( $args['pagination'] ) && 'finish_month' === $args['pagination'] ) {
				$last_tz = se_get_display_timezone( $items[ $limit - 1 ]['timezone'] ?? '' );
				$last_ym = wp_date( 'Y-m', (int) $items[ $limit - 1 ]['tstart'], $last_tz );
				$cut     = $limit;
				$total_i = count( $items );
				while ( $cut < $total_i && wp_date( 'Y-m', (int) $items[ $cut ]['tstart'], se_get_display_timezone( $items[ $cut ]['timezone'] ?? '' ) ) === $last_ym ) {
					++$cut;
				}
				$items = array_slice( $items, 0, $cut );
			} else {
				$items = array_slice( $items, 0, $limit );
			}
		}

		return $items;
	}

	/**
	 * Apply any WordPress-side per-date override from se_event_meta['instances'] to an occurrence.
	 * Returns null if the single occurrence is marked cancelled/skipped.
	 *
	 * @param array<string, mixed> $occ        Occurrence payload.
	 * @param array<string, mixed> $meta_entry Event meta entry for this UID.
	 * @return array<string, mixed>|null
	 */
	public static function apply_instance_override( $occ, $meta_entry ) {
		$series_title = trim( (string) ( $meta_entry['title_override'] ?? '' ) );
		if ( '' !== $series_title ) {
			$occ['title']                     = $series_title;
			$occ['has_series_title_override'] = true;
		} else {
			$occ['has_series_title_override'] = false;
		}

		$dstart = (string) ( $occ['dstart'] ?? '' );
		$ov     = ( '' !== $dstart && isset( $meta_entry['instances'][ $dstart ] ) && is_array( $meta_entry['instances'][ $dstart ] ) )
			? $meta_entry['instances'][ $dstart ]
			: null;

		if ( null === $ov ) {
			$occ['instance_note']         = '';
			$occ['is_cancelled']          = false;
			$occ['has_instance_override'] = false;
			return $occ;
		}

		$raw_status = trim( (string) ( $ov['status'] ?? '' ) );
		$status     = in_array( $raw_status, array( 'cancelled_banner', 'hidden' ), true )
			? $raw_status
			: ( ! empty( $ov['cancelled'] ) ? 'hidden' : '' );

		if ( 'hidden' === $status ) {
			return null;
		}

		$changed             = ( 'cancelled_banner' === $status );
		$occ['is_cancelled'] = ( 'cancelled_banner' === $status );
		$title      = trim( (string) ( $ov['title'] ?? '' ) );
		$location   = trim( (string) ( $ov['location'] ?? '' ) );
		$note       = trim( (string) ( $ov['note'] ?? '' ) );
		$desc       = trim( (string) ( $ov['description'] ?? '' ) );
		$start_time = trim( (string) ( $ov['start_time'] ?? '' ) );
		$end_time   = trim( (string) ( $ov['end_time'] ?? '' ) );

		if ( '' !== $title ) {
			$occ['title'] = $title;
			$changed      = true;
		}
		if ( '' !== $location ) {
			$occ['location'] = $location;
			$changed         = true;
		}
		if ( '' !== $note ) {
			$occ['instance_note'] = $note;
			$changed              = true;
		} else {
			$occ['instance_note'] = '';
		}
		if ( '' !== $desc ) {
			$occ['instance_desc_override'] = $desc;
			$changed                       = true;
		}
		if ( '' !== $start_time || '' !== $end_time ) {
			$tz        = se_get_display_timezone( $occ['timezone'] ?? '' );
			$orig_dur  = max( 0, (int) $occ['tend'] - (int) $occ['tstart'] );
			$base_date = '' !== $dstart ? $dstart : wp_date( 'Y-m-d', (int) $occ['tstart'], $tz );

			if ( '' !== $start_time ) {
				$dt_s = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $base_date . ' ' . $start_time . ':00', $tz );
				if ( $dt_s ) {
					$occ['tstart'] = $dt_s->getTimestamp();
					$changed       = true;
				}
			}
			if ( '' !== $end_time ) {
				$dt_e = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $base_date . ' ' . $end_time . ':00', $tz );
				if ( $dt_e ) {
					if ( $dt_e->getTimestamp() < (int) $occ['tstart'] ) {
						$dt_e = $dt_e->modify( '+1 day' );
					}
					$occ['tend'] = $dt_e->getTimestamp();
					$occ['dend'] = $dt_e->format( 'Y-m-d' );
					$changed     = true;
				}
			} elseif ( '' !== $start_time ) {
				$occ['tend'] = (int) $occ['tstart'] + $orig_dur;
				$occ['dend'] = ( new DateTimeImmutable( '@' . $occ['tend'] ) )->setTimezone( $tz )->format( 'Y-m-d' );
			}
			$occ['allday'] = false;
		}

		$occ['has_instance_override'] = $changed;
		return $occ;
	}

	/**
	 * Filter occurrences by time/search/calendar/star and group them.
	 */
	private static function filter_and_group( $occurrences, $meta, $now, $end_ts, $starred_only, $search, $cal_filters, $recurring, $args ) {
		$cat_raw     = isset( $args['category'] ) ? strtolower( trim( (string) $args['category'] ) ) : '';
		$cat_filters = '' !== $cat_raw ? array_filter( array_map( 'trim', explode( ',', $cat_raw ) ) ) : array();
		$tag_raw     = isset( $args['tag'] ) ? strtolower( trim( (string) $args['tag'] ) ) : '';
		$tag_filters = '' !== $tag_raw ? array_filter( array_map( 'trim', explode( ',', $tag_raw ) ) ) : array();

		$settings    = se_get_settings();
		$include_hid = ! empty( $args['include_hidden'] );
		$filtered    = array();
		foreach ( $occurrences as $occ ) {
			$uid = $occ['uid'];
			$occ = self::apply_instance_override( $occ, $meta[ $uid ] ?? array() );
			if ( null === $occ ) {
				continue;
			}
			if ( ! $include_hid ) {
				$vis = se_resolve_event_visibility_state(
					$uid,
					(string) ( $occ['title'] ?? '' ),
					(string) ( $occ['location'] ?? '' ),
					(string) ( $occ['source_badge'] ?? '' ),
					$meta[ $uid ] ?? array(),
					$settings
				);
				if ( ! empty( $vis['hidden'] ) ) {
					continue;
				}
			}
			if ( $starred_only && empty( $meta[ $uid ]['starred'] ) ) {
				continue;
			}
			if ( ! empty( $cat_filters ) ) {
				$ev_cats = array_map( 'strtolower', (array) ( $meta[ $uid ]['categories'] ?? array() ) );
				if ( empty( array_intersect( $cat_filters, $ev_cats ) ) ) {
					continue;
				}
			}
			if ( ! empty( $tag_filters ) ) {
				$ev_tags = array_map( 'strtolower', (array) ( $meta[ $uid ]['tags'] ?? array() ) );
				if ( empty( array_intersect( $tag_filters, $ev_tags ) ) ) {
					continue;
				}
			}
			if ( ! empty( $cal_filters ) ) {
				$idx   = strtolower( (string) ( $occ['source_index'] ?? '' ) );
				$badge = strtolower( (string) ( $occ['source_badge'] ?? '' ) );
				$slug  = strtolower( (string) ( $occ['source_slug'] ?? '' ) );
				if ( ! in_array( $idx, $cal_filters, true ) && ! in_array( $badge, $cal_filters, true ) && ! in_array( $slug, $cal_filters, true ) ) {
					continue;
				}
			}
			if ( $occ['tend'] < $now ) {
				continue;
			}
			if ( null !== $end_ts && $occ['tstart'] > $end_ts ) {
				continue;
			}
			if ( '' !== $search ) {
				$haystack = strtolower( $occ['title'] . ' ' . $occ['location'] . ' ' . $occ['description'] );
				if ( false === strpos( $haystack, $search ) ) {
					continue;
				}
			}
			$filtered[] = $occ;
		}

		if ( empty( $filtered ) ) {
			return array();
		}

		return self::process_occurrences( $filtered, $recurring, $meta, $args );
	}

	/**
	 * Compute the upper timestamp bound for the configured date window.
	 */
	private static function compute_window_end( $now, $window, $rolling_days, $window_extend ) {
		$tz     = se_get_display_timezone();
		$now_dt = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );

		switch ( $window ) {
			case 'month':
				$end = (int) $now_dt->modify( 'last day of this month' )->setTime( 23, 59, 59 )->getTimestamp();
				break;

			case 'month_smart':
				$days_in_month = (int) $now_dt->format( 't' );
				$current_day   = (int) $now_dt->format( 'j' );
				if ( ( $days_in_month - $current_day ) < 7 ) {
					$end = (int) $now_dt->modify( 'first day of next month' )->modify( 'last day of this month' )->setTime( 23, 59, 59 )->getTimestamp();
				} else {
					$end = (int) $now_dt->modify( 'last day of this month' )->setTime( 23, 59, 59 )->getTimestamp();
				}
				break;

			case 'upcoming':
				return null;

			case 'rolling':
			default:
				$end = $now + ( $rolling_days * DAY_IN_SECONDS );
				break;
		}

		if ( 'end_of_month' === $window_extend ) {
			$end_dt = ( new DateTimeImmutable( '@' . $end ) )->setTimezone( $tz );
			return (int) $end_dt->modify( 'last day of this month' )->setTime( 23, 59, 59 )->getTimestamp();
		} elseif ( 'grace_7' === $window_extend ) {
			return $end + ( 7 * DAY_IN_SECONDS );
		} elseif ( 'grace_14' === $window_extend ) {
			return $end + ( 14 * DAY_IN_SECONDS );
		}

		return $end;
	}

	/**
	 * Group or deduplicate recurring occurrences by UID (or normalized title within window).
	 */
	private static function process_occurrences( $rows, $recurring, $meta, $args ) {
		$items = array();

		if ( 'all' === $recurring ) {
			foreach ( $rows as $row ) {
				$items[] = self::build_item( $row, array( $row ), $meta, $args );
			}
			return $items;
		}

		$merge_title = ! empty( $args['merge_same_title'] );
		$grouped     = array();
		foreach ( $rows as $row ) {
			$row_meta    = $meta[ $row['uid'] ] ?? array();
			$manual_gid  = trim( (string) ( $row_meta['group_id'] ?? '' ) );
			$no_autox    = ! empty( $row_meta['no_auto_group'] );
			if ( '' !== $manual_gid ) {
				$key = 'manual_' . $manual_gid;
			} elseif ( $no_autox ) {
				$key = (string) $row['uid'];
			} elseif ( $merge_title ) {
				$status_part = ! empty( $row['is_cancelled'] ) ? 'cancelled' : 'active';
				$key         = 'title_' . strtolower( trim( (string) $row['title'] ) ) . '|' . strtolower( trim( (string) ( $row['location'] ?? '' ) ) ) . '|' . $status_part;
			} else {
				$key = (string) $row['uid'];
			}
			if ( '' === $manual_gid && in_array( $recurring, array( 'group', 'smart' ), true ) && ! empty( $row['has_instance_override'] ) && ! empty( $row['dstart'] ) ) {
				$key .= '__inst_' . $row['dstart'];
			}
			$grouped[ $key ][] = $row;
		}

		foreach ( $grouped as $group_rows ) {
			$first = $group_rows[0];
			if ( 'next' === $recurring ) {
				$items[] = self::build_item( $first, array( $first ), $meta, $args );
			} else {
				$items[] = self::build_item( $first, $group_rows, $meta, $args );
			}
		}

		return $items;
	}

	/**
	 * Build normalized event payload with Media Library image, smart description & Powerfields.
	 */
	private static function build_item( $primary, $occurrences, $meta, $args ) {
		$uid       = $primary['uid'];
		$image_url = '';

		if ( ! empty( $meta[ $uid ]['image_id'] ) ) {
			$img = wp_get_attachment_image_url( (int) $meta[ $uid ]['image_id'], 'medium_large' );
			if ( $img ) {
				$image_url = $img;
			}
		}
		if ( '' === $image_url && ! empty( $meta[ $uid ]['image_url'] ) ) {
			$image_url = esc_url_raw( $meta[ $uid ]['image_url'] );
		}
		if ( '' === $image_url && ! empty( $args['fallback_image'] ) ) {
			$image_url = esc_url_raw( $args['fallback_image'] );
		}

		// Smart Description: supports {feed_description} & {series_description} tokens across series & instance overrides.
		$feed_desc = (string) $primary['description'];
		$wp_desc   = isset( $meta[ $uid ]['desc_override'] ) ? trim( (string) $meta[ $uid ]['desc_override'] ) : '';
		if ( '' !== $wp_desc ) {
			$series_desc = ( false !== strpos( $wp_desc, '{feed_description}' ) )
				? trim( str_replace( '{feed_description}', $feed_desc, $wp_desc ) )
				: $wp_desc;
		} else {
			$series_desc = $feed_desc;
		}

		$inst_desc = isset( $primary['instance_desc_override'] ) ? trim( (string) $primary['instance_desc_override'] ) : '';
		if ( '' !== $inst_desc ) {
			$final_desc = strtr(
				$inst_desc,
				array(
					'{series_description}' => $series_desc,
					'{feed_description}'   => $feed_desc,
				)
			);
			$final_desc = trim( $final_desc );
		} else {
			$final_desc = $series_desc;
		}

		$final_excerpt = $final_desc ? wp_trim_words( wp_strip_all_tags( $final_desc ), 22, '…' ) : '';
		$gcal_url      = (string) $primary['gcal_link'];
		if ( '' !== $gcal_url && ( ! empty( $primary['has_instance_override'] ) || ! empty( $primary['has_series_title_override'] ) ) ) {
			$utc = new DateTimeZone( 'UTC' );
			if ( ! empty( $primary['allday'] ) && ! empty( $primary['dstart'] ) ) {
				$ds_g  = DateTimeImmutable::createFromFormat( 'Y-m-d', (string) $primary['dstart'], $utc );
				$de_g  = DateTimeImmutable::createFromFormat( 'Y-m-d', ! empty( $primary['dend'] ) ? (string) $primary['dend'] : (string) $primary['dstart'], $utc );
				$dates = ( $ds_g && $de_g ) ? ( $ds_g->format( 'Ymd' ) . '/' . $de_g->modify( '+1 day' )->format( 'Ymd' ) ) : '';
			} else {
				$dt_gs = ( new DateTimeImmutable( '@' . (int) $primary['tstart'] ) )->setTimezone( $utc );
				$dt_ge = ( new DateTimeImmutable( '@' . max( (int) $primary['tstart'], (int) $primary['tend'] ) ) )->setTimezone( $utc );
				$dates = $dt_gs->format( 'Ymd\THis\Z' ) . '/' . $dt_ge->format( 'Ymd\THis\Z' );
			}
			if ( '' !== $dates ) {
				$gcal_url = add_query_arg(
					array(
						'action'   => 'TEMPLATE',
						'text'     => $primary['title'] ?? '',
						'dates'    => $dates,
						'location' => $primary['location'] ?? '',
						'details'  => wp_trim_words( wp_strip_all_tags( $final_desc ), 40, '…' ),
					),
					'https://calendar.google.com/calendar/render'
				);
			}
		}
		$more_url      = ! empty( $meta[ $uid ]['more_url'] ) ? esc_url_raw( $meta[ $uid ]['more_url'] ) : '';
		$more_label    = ! empty( $meta[ $uid ]['more_label'] ) ? sanitize_text_field( (string) $meta[ $uid ]['more_label'] ) : '';
		$direct_link   = ! empty( $meta[ $uid ]['direct_link'] ) && '' !== $more_url;
		$resolved_url  = '' !== $more_url ? $more_url : $gcal_url;

		$flyer_url = '';
		if ( ! empty( $meta[ $uid ]['flyer_id'] ) ) {
			$flyer_img = wp_get_attachment_image_url( (int) $meta[ $uid ]['flyer_id'], 'large' );
			if ( $flyer_img ) {
				$flyer_url = $flyer_img;
			}
		}
		if ( '' === $flyer_url && ! empty( $meta[ $uid ]['flyer_url'] ) ) {
			$flyer_url = esc_url_raw( $meta[ $uid ]['flyer_url'] );
		}

		$single_date        = self::format_single_date( $primary['dstart'], $primary['dend'], (int) $primary['tstart'], (int) $primary['tend'] );
		$recurring          = isset( $args['recurring'] ) ? (string) $args['recurring'] : 'smart';
		$grouped_dates      = self::format_grouped_dates( $occurrences, $recurring, (string) $primary['repeat_label'] );
		$grouped_dates_html = self::format_grouped_dates_html( $grouped_dates );
		$time_label         = self::format_time_label( $primary );

		$s_ts              = ! empty( $primary['dstart'] ) ? strtotime( $primary['dstart'] . ' 12:00:00 UTC' ) : (int) $primary['tstart'];
		$month_abbr        = gmdate( 'M', $s_ts );
		$day_num           = gmdate( 'j', $s_ts );
		$weekday_date_time = gmdate( 'l, M j', $s_ts ) . ( $time_label ? ' ' . $time_label : '' );

		return array(
			'uid'               => $uid,
			'title'             => $primary['title'],
			'url'               => $resolved_url,
			'gcal_url'          => $gcal_url,
			'more_url'          => $more_url,
			'more_label'        => $more_label,
			'direct_link'       => $direct_link,
			'image'             => $image_url,
			'flyer_url'         => $flyer_url,
			'hide_placeholder'  => ! empty( $meta[ $uid ]['hide_placeholder'] ),
			'date'               => $single_date,
			'dates_grouped'      => $grouped_dates,
			'dates_grouped_html' => $grouped_dates_html,
			'month_abbr'        => $month_abbr,
			'day_num'           => $day_num,
			'weekday_date_time' => $weekday_date_time,
			'time'              => $time_label,
			'location'          => $primary['location'],
			'excerpt'           => $final_excerpt,
			'description'       => $final_desc,
			'repeat_label'      => $primary['repeat_label'],
			'rrule'             => isset( $primary['rrule'] ) ? trim( (string) $primary['rrule'] ) : '',
			'source_badge'      => $primary['source_badge'] ?? 'ICS',
			'source_index'      => $primary['source_index'] ?? '',
			'ics_url'           => admin_url( 'admin-ajax.php?action=se_ics_file&uid=' . rawurlencode( $uid ) . ( ! empty( $primary['dstart'] ) ? '&date=' . rawurlencode( (string) $primary['dstart'] ) : '' ) ),
			'tstart'            => (int) $primary['tstart'],
			'tend'              => (int) $primary['tend'],
			'allday'            => ! empty( $primary['allday'] ),
			'timezone'          => (string) ( $primary['timezone'] ?? '' ),
			'dstart'            => (string) ( $primary['dstart'] ?? '' ),
			'dend'              => (string) ( $primary['dend'] ?? '' ),
			'occurrence_count'  => count( $occurrences ),
			'instance_note'     => (string) ( $primary['instance_note'] ?? '' ),
			'is_cancelled'      => ! empty( $primary['is_cancelled'] ),
			'has_instance_override' => ! empty( $primary['has_instance_override'] ),
		);
	}

	/**
	 * Format a single or multi-day date using exact calendar dstart/dend.
	 */
	private static function format_single_date( $dstart, $dend, $tstart, $tend ) {
		$s_ts = ! empty( $dstart ) ? strtotime( $dstart . ' 12:00:00 UTC' ) : $tstart;
		$e_ts = ! empty( $dend ) ? strtotime( $dend . ' 12:00:00 UTC' ) : $tend;

		if ( empty( $dstart ) || $dstart === $dend ) {
			return gmdate( 'M j', $s_ts );
		}

		if ( gmdate( 'M', $s_ts ) === gmdate( 'M', $e_ts ) ) {
			return gmdate( 'M j', $s_ts ) . '–' . gmdate( 'j', $e_ts );
		}

		return gmdate( 'M j', $s_ts ) . ' – ' . gmdate( 'M j', $e_ts );
	}

	/**
	 * Format multiple occurrences concisely, with Smart Summary for 5+ dates & Y-m grouping.
	 */
	private static function format_grouped_dates( $occurrences, $recurring = 'smart', $repeat_label = '' ) {
		if ( count( $occurrences ) <= 1 ) {
			$row = $occurrences[0];
			$lbl = self::format_single_date( $row['dstart'], $row['dend'], (int) $row['tstart'], (int) $row['tend'] );
			if ( 'next' === $recurring && '' !== $repeat_label ) {
				return $lbl . ' (' . $repeat_label . ')';
			}
			return $lbl;
		}

		if ( 'smart' === $recurring && count( $occurrences ) >= 5 ) {
			$first = $occurrences[0];
			$next  = self::format_single_date( $first['dstart'], $first['dend'], (int) $first['tstart'], (int) $first['tend'] );
			$freq  = '' !== $repeat_label ? $repeat_label : __( 'Recurring', 'starlight-events' );
			return $freq . ' • ' . __( 'Next:', 'starlight-events' ) . ' ' . $next;
		}

		$has_multiday = false;
		foreach ( $occurrences as $occ ) {
			if ( ! empty( $occ['dstart'] ) && ! empty( $occ['dend'] ) && $occ['dstart'] !== $occ['dend'] ) {
				$has_multiday = true;
				break;
			}
		}

		if ( $has_multiday ) {
			$ranges = array();
			$seen   = array();
			foreach ( $occurrences as $occ ) {
				$r = self::format_single_date( $occ['dstart'], $occ['dend'], (int) $occ['tstart'], (int) $occ['tend'] );
				if ( ! isset( $seen[ $r ] ) ) {
					$seen[ $r ] = true;
					$ranges[]   = $r;
				}
			}
			if ( count( $ranges ) <= 2 ) {
				return implode( ' & ', $ranges );
			}
			$last = array_pop( $ranges );
			return implode( ', ', $ranges ) . ' & ' . $last;
		}

		$by_ym = array();
		$seen  = array();
		foreach ( $occurrences as $occ ) {
			$key = (string) $occ['dstart'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$ts           = strtotime( $key . ' 12:00:00 UTC' );
			$ym           = gmdate( 'Y-m', $ts );
			if ( ! isset( $by_ym[ $ym ] ) ) {
				$by_ym[ $ym ] = array(
					'month' => gmdate( 'M', $ts ),
					'days'  => array(),
				);
			}
			$by_ym[ $ym ]['days'][] = gmdate( 'j', $ts );
		}

		$parts = array();
		foreach ( $by_ym as $info ) {
			$days  = $info['days'];
			$month = $info['month'];
			$c     = count( $days );
			if ( 1 === $c ) {
				$parts[] = $month . ' ' . $days[0];
			} elseif ( 2 === $c ) {
				$parts[] = $month . ' ' . $days[0] . ' & ' . $days[1];
			} else {
				$last    = array_pop( $days );
				$parts[] = $month . ' ' . implode( ', ', $days ) . ' & ' . $last;
			}
		}

		return implode( '; ', $parts );
	}

	/**
	 * Wrap each month/range chunk in a non-breaking span so dates wrap cleanly by month.
	 *
	 * @param string $grouped_dates Formatted date string.
	 * @return string
	 */
	private static function format_grouped_dates_html( $grouped_dates ) {
		// Recurring summary ("Weekly • Next: Dec 3"): label on the first line, next date below.
		if ( false !== strpos( $grouped_dates, ' • ' ) && false === strpos( $grouped_dates, ';' ) ) {
			$parts = explode( ' • ', $grouped_dates, 2 );
			return '<span class="se-date-chunk se-date-recur">' . esc_html( trim( $parts[0] ) ) . '</span>'
				. '<span class="se-date-chunk se-date-next">' . esc_html( trim( $parts[1] ) ) . '</span>';
		}

		if ( false !== strpos( $grouped_dates, ';' ) ) {
			$chunks = array_map( 'trim', explode( ';', $grouped_dates ) );
			$out    = array();
			foreach ( $chunks as $c ) {
				$out[] = '<span class="se-date-chunk">' . esc_html( $c ) . '</span>';
			}
			return implode( ' ', $out );
		}

		// Multi-day ranges joined by " & " (e.g. "Dec 21–25 & Dec 28 – Jan 1")
		if ( preg_match( '/\d\s+&\s+[A-Z][a-z]{2}\s+\d/', $grouped_dates ) ) {
			$chunks = array_map( 'trim', explode( ' & ', $grouped_dates ) );
			$out    = array();
			foreach ( $chunks as $c ) {
				$out[] = '<span class="se-date-chunk">' . esc_html( $c ) . '</span>';
			}
			return implode( ' ', $out );
		}

		return '<span class="se-date-chunk">' . esc_html( $grouped_dates ) . '</span>';
	}

	/**
	 * Format start/end time.
	 */
	private static function format_time_label( $occ ) {
		if ( ! empty( $occ['allday'] ) ) {
			return __( 'All Day', 'starlight-events' );
		}

		$tz = se_get_display_timezone( $occ['timezone'] ?? '' );
		$s  = wp_date( 'g:i A', (int) $occ['tstart'], $tz );
		$e  = wp_date( 'g:i A', (int) $occ['tend'], $tz );

		if ( $occ['tstart'] === $occ['tend'] ) {
			return $s;
		}

		return $s . ' – ' . $e;
	}

	/**
	 * Render Powerfields template tokens safely.
	 *
	 * @param string               $template Template markup.
	 * @param array<string, mixed> $item     Event item.
	 * @param array<string, mixed> $se_args  Optional shortcode args for drawer/actions.
	 */
	public static function render_powerfields( $template, $item, $se_args = array() ) {
		$image_html = '';
		if ( ! empty( $item['image'] ) ) {
			$image_html = sprintf(
				'<img src="%s" alt="%s" class="se-pf-img" loading="lazy" />',
				esc_url( $item['image'] ),
				esc_attr( $item['title'] )
			);
		}

		$replacements = array(
			'{title}'         => esc_html( $item['title'] ),
			'{url}'           => esc_url( $item['url'] ),
			'{date}'          => esc_html( $item['date'] ),
			'{dates_grouped}' => esc_html( $item['dates_grouped'] ),
			'{time}'          => esc_html( $item['time'] ),
			'{location}'      => esc_html( $item['location'] ),
			'{excerpt}'       => esc_html( $item['excerpt'] ),
			'{description}'   => esc_html( $item['description'] ),
			'{instance_note}' => esc_html( (string) ( $item['instance_note'] ?? '' ) ),
			'{image}'         => $image_html,
			'{image_url}'     => esc_url( $item['image'] ),
		);

		$safe_html = wp_kses_post( strtr( $template, $replacements ) );

		if ( false !== strpos( $template, '{calendar_actions}' ) || false !== strpos( $template, '{drawer}' ) || false !== strpos( $template, '{drawer_toggle}' ) ) {
			$click_mode  = isset( $se_args['click_mode'] ) ? (string) $se_args['click_mode'] : 'expand';
			$is_always   = ( 'always' === $click_mode );
			$is_expand   = ( 'expand' === $click_mode || $is_always );
			$cal_actions = class_exists( 'SE_Shortcode' ) ? SE_Shortcode::render_calendar_actions( $item, $se_args ) : '';
			$cta_action  = class_exists( 'SE_Shortcode' ) ? SE_Shortcode::render_cta_action( $item ) : '';
			$flyer_html  = class_exists( 'SE_Shortcode' ) ? SE_Shortcode::render_drawer_flyer( $item ) : '';
			$has_details = ! empty( trim( (string) $item['description'] ) ) || '' !== $flyer_html || '' !== $cta_action || '' !== $cal_actions;
			$drawer_html = '';
			$toggle_html = '';
			if ( $has_details ) {
				$drawer_html = $is_always ? '<div class="se-drawer se-drawer-open">' : '<div class="se-drawer" hidden>';
				if ( '' !== $flyer_html ) {
					$drawer_html .= $flyer_html;
				}
				if ( ! empty( trim( (string) $item['description'] ) ) ) {
					$desc_html    = class_exists( 'SE_Shortcode' ) ? SE_Shortcode::format_description( $item['description'] ) : nl2br( esc_html( $item['description'] ) );
					$drawer_html .= '<div class="se-drawer-desc">' . $desc_html . '</div>';
				}
				$drawer_html .= $cta_action . $cal_actions . '</div>';
				if ( $is_expand && ! $is_always ) {
					$toggle_html = '<button type="button" class="se-btn-accent se-expand-trigger" aria-expanded="false">'
						. esc_html__( 'Details', 'starlight-events' )
						. ' <svg class="se-chevron-svg" width="11" height="11" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
						. '</button>';
				}
			}
			$safe_html = strtr(
				$safe_html,
				array(
					'{calendar_actions}' => $cal_actions,
					'{drawer}'           => $drawer_html,
					'{drawer_toggle}'    => $toggle_html,
				)
			);
		}

		return $safe_html;
	}
}
