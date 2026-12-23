<?php
/**
 * Automated test runner for Starlight Events.
 * Executed by build.ps1 before packaging dist/starlight-events.zip.
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../starlight-events/starlight-events.php';

$passed = 0;
$failed = 0;

function se_assert( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
}

// 1. Wildcard matching (* and % LIKE-style + plain substring).
se_assert( se_wildcard_match( 'Staff Meeting', 'Staff*' ), 'Wildcard prefix * matches' );
se_assert( ! se_wildcard_match( 'Youth Staff Meeting', 'Staff*' ), 'Wildcard prefix * is anchored' );
se_assert( se_wildcard_match( 'Choir Rehearsal', '*Rehearsal' ), 'Wildcard suffix * matches' );
se_assert( se_wildcard_match( 'Office Closed Today', '%Closed%' ), 'Wildcard % matches' );
se_assert( se_wildcard_match( 'Board Meeting', 'board' ), 'Plain keyword acts as substring match' );

// 2. Event visibility state & precedence (manual override > wildcard rule > default).
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ] = array(
	'event_exclude_rules'       => 'Staff*, *Rehearsal*, G:Private*',
	'default_calendar_links'    => 1,
	'calendar_exclude_keywords' => 'closed, canceled',
);
$GLOBALS['se_test_options'][ SE_OPTION_META ] = array(
	'uid_force_show' => array( 'hidden_override' => '0' ),
	'uid_muted'      => array( 'hidden_override' => '1' ),
);

$v1 = se_resolve_event_visibility_state( 'uid_1', 'Staff Meeting', '', 'G' );
se_assert( true === $v1['hidden'] && 'rule' === $v1['reason'], 'Rule hides matching event' );

$v2 = se_resolve_event_visibility_state( 'uid_2', 'Private Lunch', '', 'WP' );
se_assert( false === $v2['hidden'], 'Source-prefixed rule ignores other source' );

$v3 = se_resolve_event_visibility_state( 'uid_3', 'Private Lunch', '', 'G' );
se_assert( true === $v3['hidden'], 'Source-prefixed rule matches target source' );

$v4 = se_resolve_event_visibility_state( 'uid_force_show', 'Staff Meeting', '', 'G' );
se_assert( false === $v4['hidden'] && 'manual_on' === $v4['reason'], 'Manual override beats exclude rule' );

$v5 = se_resolve_event_visibility_state( 'uid_muted', 'Sunday Worship', '', 'G' );
se_assert( true === $v5['hidden'] && 'manual_off' === $v5['reason'], 'Manual mute hides normal event' );

// 3. Calendar links state.
$c1 = se_resolve_calendar_links_state( 'uid_1', 'Office Closed' );
se_assert( false === $c1['show'] && 'keyword' === $c1['reason'], 'Calendar keyword hides buttons' );

// 4. ICS parser & RRULE expansion.
$ics_sample = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:test-weekly-1',
		'DTSTART:' . gmdate( 'Ymd\THis\Z', strtotime( '+1 day' ) ),
		'DTEND:' . gmdate( 'Ymd\THis\Z', strtotime( '+1 day +1 hour' ) ),
		'RRULE:FREQ=WEEKLY;COUNT=6',
		'SUMMARY:Weekly Prayer',
		'LOCATION:Chapel',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$ref_parse = new ReflectionMethod( 'SE_ICS', 'parse_ics' );
$ref_parse->setAccessible( true );
$parsed = $ref_parse->invoke( null, $ics_sample, 'G', '0', 'default' );
se_assert( ! empty( $parsed['occurrences'] ) && count( $parsed['occurrences'] ) >= 5, 'ICS RRULE expands occurrences' );
se_assert( 'FREQ=WEEKLY;COUNT=6' === ( $parsed['occurrences'][0]['rrule'] ?? '' ), 'ICS occurrence preserves RRULE' );

// 5. Grouped dates HTML (stacked recurring).
$ref_html = new ReflectionMethod( 'SE_Query', 'format_grouped_dates_html' );
$ref_html->setAccessible( true );
$stacked = $ref_html->invoke( null, 'Weekly • Next: Dec 3' );
se_assert( false !== strpos( $stacked, 'se-date-recur' ) && false !== strpos( $stacked, 'se-date-next' ), 'Recurring date stacks into two spans' );

// 6. All templates render drawer for empty-description recurring event with calendar links.
$mock_event = array(
	'uid'                => 'mock-uid-1',
	'title'              => 'Test Prayer',
	'url'                => 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=Test',
	'ics_url'            => 'http://localhost/wp-admin/admin-ajax.php?action=se_ics_file&uid=mock-uid-1',
	'image'              => '',
	'hide_placeholder'   => false,
	'date'               => 'Dec 3',
	'dates_grouped'      => 'Weekly • Next: Dec 3',
	'dates_grouped_html' => $stacked,
	'month_abbr'         => 'Dec',
	'day_num'            => '3',
	'weekday_date_time'  => 'Thursday, Dec 3 7:00 PM',
	'time'               => '7:00 PM',
	'location'           => 'Sanctuary',
	'excerpt'            => '',
	'description'        => '',
	'repeat_label'       => 'Weekly',
	'rrule'              => 'FREQ=WEEKLY',
	'source_badge'       => 'G',
	'tstart'             => strtotime( '+1 day' ),
	'tend'               => strtotime( '+1 day +1 hour' ),
	'occurrence_count'   => 6,
);

$mock_args = array(
	'layout'            => 'list',
	'click_mode'        => 'expand',
	'calendar_links'    => 'both',
	'show_date'         => true,
	'show_time'         => true,
	'show_image'        => false,
	'show_location'     => true,
	'show_excerpt'      => false,
	'month_headers'     => false,
	'extra_class'       => '',
	'view_all_url'      => '',
	'view_all_text'     => 'View All',
	'more_text'         => '',
	'ical_text'         => '',
	'template'          => '',
	'placeholder_image' => false,
	'placeholder_theme' => 'none',
);

foreach ( array( 'list', 'pills', 'cards', 'showcase', 'month', 'grid', 'scroll', 'custom', 'masonry', 'timeline', 'minimal' ) as $layout ) {
	$args           = $mock_args;
	$args['layout'] = $layout;
	$html           = SE_Shortcode::render_layout( array( $mock_event ), $args );
	se_assert( false !== strpos( $html, 'se-drawer' ), "Layout '{$layout}' renders drawer with no description" );
	se_assert( false !== strpos( $html, 'se-cal-scope-btn' ), "Layout '{$layout}' renders Next Date / Full Series toggle" );
}

// 7. Custom Powerfields {drawer_toggle} + {drawer} tokens.
$custom_args             = $mock_args;
$custom_args['layout']   = 'custom';
$custom_args['template'] = '<div class="my-ev">{title}{drawer_toggle}{drawer}</div>';
$custom_html             = SE_Shortcode::render_layout( array( $mock_event ), $custom_args );
se_assert( false !== strpos( $custom_html, 'se-expand-trigger' ) && false !== strpos( $custom_html, 'se-drawer' ), 'Custom template supports {drawer_toggle} and {drawer}' );

// 8. ICS payload builder: single vs series + all-day VALUE=DATE.
$ics_single = SE_Shortcode::build_ics_payload( $mock_event, false );
se_assert( false === strpos( $ics_single, 'RRULE:' ), 'Single-instance ICS omits RRULE' );

$ics_series = SE_Shortcode::build_ics_payload( $mock_event, true );
se_assert( false !== strpos( $ics_series, "RRULE:FREQ=WEEKLY\r\n" ), 'Series ICS includes RRULE' );

$allday_event           = $mock_event;
$allday_event['allday'] = true;
$allday_event['dstart'] = '2026-12-25';
$allday_event['dend']   = '2026-12-25';
$ics_allday             = SE_Shortcode::build_ics_payload( $allday_event, false );
se_assert( false !== strpos( $ics_allday, "DTSTART;VALUE=DATE:20261225\r\n" ), 'All-day ICS uses VALUE=DATE start' );
se_assert( false !== strpos( $ics_allday, "DTEND;VALUE=DATE:20261226\r\n" ), 'All-day ICS uses exclusive +1 day VALUE=DATE end' );

// 9. SE_ICS EXDATE & RECURRENCE-ID override handling.
$d1      = gmdate( 'Ymd', strtotime( '+2 days' ) );
$d2      = gmdate( 'Ymd', strtotime( '+9 days' ) );
$ics_ov  = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:ov-uid-1',
		"DTSTART:{$d1}T100000Z",
		"DTEND:{$d1}T110000Z",
		'RRULE:FREQ=WEEKLY;COUNT=3',
		"EXDATE:{$d2}T100000Z",
		'SUMMARY:Original Series',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:ov-uid-1',
		"RECURRENCE-ID:{$d1}T100000Z",
		"DTSTART:{$d1}T140000Z",
		"DTEND:{$d1}T150000Z",
		'SUMMARY:Rescheduled Series',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_ov = $ref_parse->invoke( null, $ics_ov, 'G', '0', 'default' );
$titles_ov = array_column( $parsed_ov['occurrences'], 'title' );
se_assert( in_array( 'Rescheduled Series', $titles_ov, true ), 'RECURRENCE-ID overrides master occurrence' );
se_assert( 2 === count( $parsed_ov['occurrences'] ), 'EXDATE excludes cancelled occurrence' );

// 7. GitHub updater & standardized plugin row meta (Sponsor, Donate, conditional Check for updates).
set_site_transient(
	SE_Updater::TRANSIENT_KEY,
	array(
		'tag_name'     => 'v9.9.9',
		'version'      => '9.9.9',
		'name'         => 'v9.9.9',
		'body'         => 'Test release notes',
		'download_url' => 'https://github.com/remarkablepc/Starlight-Events/releases/download/v9.9.9/starlight-events.zip',
		'published_at' => '2026-11-28',
		'html_url'     => 'https://github.com/remarkablepc/Starlight-Events/releases/tag/v9.9.9',
	)
);
$updater = SE_Updater::instance();
$avail   = $updater->is_update_available();
se_assert( is_array( $avail ) && '9.9.9' === $avail['version'], 'SE_Updater detects newer GitHub release' );
$tr = $updater->filter_update_plugins( new stdClass() );
se_assert( isset( $tr->response[ plugin_basename( SE_PLUGIN_FILE ) ] ), 'SE_Updater injects update transient response' );
$api = $updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'starlight-events' ) );
se_assert( is_object( $api ) && 'Starlight Events' === $api->name && '9.9.9' === $api->version, 'SE_Updater serves plugins_api details' );
$row_meta = se_add_plugin_row_meta( array(), plugin_basename( SE_PLUGIN_FILE ) );
$joined   = implode( ' ', $row_meta );
se_assert( false !== strpos( $joined, 'Sponsor on GitHub' ) && false !== strpos( $joined, 'utm_source=starlight-events' ), 'Row meta includes Sponsor on GitHub link' );
se_assert( false !== strpos( $joined, 'Donate via PayPal / Venmo' ), 'Row meta includes PayPal/Venmo donate link' );
se_assert( false === strpos( $joined, 'v9.9.9 Available' ) && false === strpos( $joined, 'View Notes' ), 'Row meta omits redundant inline update pill' );
se_assert( false === strpos( $joined, 'Check for updates' ), 'Row meta hides Check for updates when an update is available' );
set_site_transient( SE_Updater::TRANSIENT_KEY, 'no_update' );
$row_meta_current = se_add_plugin_row_meta( array(), plugin_basename( SE_PLUGIN_FILE ) );
$joined_current   = implode( ' ', $row_meta_current );
se_assert( false !== strpos( $joined_current, 'Check for updates' ), 'Row meta shows Check for updates when up to date' );
delete_site_transient( SE_Updater::TRANSIENT_KEY );

// 8. Dedicated CTA URL/label, direct_link bypass, lightweight formatted description & flyer media.
$cta_event                = $mock_event;
$cta_event['gcal_url']    = 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=MTI';
$cta_event['more_url']    = 'https://crossnet.com/mti/';
$cta_event['more_label']  = 'Register Now';
$cta_event['url']         = 'https://crossnet.com/mti/';
$cta_event['flyer_url']   = 'https://crossnet.com/wp-content/uploads/mti-flyer.jpg';
$cta_event['description'] = '<p><strong>Exploring the Psalms</strong> — First 10 NEW students get a scholarship.</p><script>alert(1)</script><ul><li>Jan 12 – Mar 2</li></ul>';

$cta_list_html = SE_Shortcode::render_layout( array( $cta_event ), $mock_args );
se_assert( false !== strpos( $cta_list_html, 'se-cta-link' ) && false !== strpos( $cta_list_html, 'Register Now' ), 'Drawer renders dedicated CTA button with custom label' );
se_assert( false !== strpos( $cta_list_html, 'https://calendar.google.com/calendar/render' ), 'Add to Google Calendar preserves gcal_url even when more_url is set' );
se_assert( false !== strpos( $cta_list_html, 'se-drawer-flyer' ) && false !== strpos( $cta_list_html, 'mti-flyer.jpg' ), 'Drawer renders attached flyer graphic' );
se_assert( false !== strpos( $cta_list_html, '<strong>Exploring the Psalms</strong>' ) && false !== strpos( $cta_list_html, '<ul><li>Jan 12' ) && false === strpos( $cta_list_html, '<script>' ), 'format_description keeps safe formatting and strips script tags' );

$direct_event                = $cta_event;
$direct_event['direct_link'] = true;
$direct_list_html            = SE_Shortcode::render_layout( array( $direct_event ), $mock_args );
se_assert( false === strpos( $direct_list_html, 'se-drawer' ) && false !== strpos( $direct_list_html, 'href="https://crossnet.com/mti/"' ), 'direct_link bypasses drawer and links list item directly to more_url' );

$direct_cards_args           = $mock_args;
$direct_cards_args['layout'] = 'cards';
$direct_cards_html           = SE_Shortcode::render_layout( array( $direct_event ), $direct_cards_args );
se_assert( false === strpos( $direct_cards_html, 'se-drawer' ) && false !== strpos( $direct_cards_html, 'Register Now' ) && false !== strpos( $direct_cards_html, 'href="https://crossnet.com/mti/"' ), 'direct_link on cards renders direct CTA button with custom label' );

// 9b. Timezone & DST RRULE expansion regression tests.
$ref_fmt_time = new ReflectionMethod( 'SE_Query', 'format_time_label' );
$ref_fmt_time->setAccessible( true );

$cur_year      = (int) gmdate( 'Y' );
$cur_month     = (int) gmdate( 'n' );
$summer_year   = ( $cur_month >= 8 ) ? $cur_year : ( $cur_year - 1 );
$summer_2nd_su = ( new DateTimeImmutable( "second sunday of july {$summer_year}", new DateTimeZone( 'America/New_York' ) ) )->format( 'Ymd' );
$winter_1st_fr = ( new DateTimeImmutable( "first friday of january {$cur_year}", new DateTimeZone( 'America/New_York' ) ) )->format( 'Ymd' );

$ics_dst = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'X-WR-TIMEZONE:America/New_York',
		'BEGIN:VEVENT',
		'UID:dst-summer-monthly',
		"DTSTART;TZID=America/New_York:{$summer_2nd_su}T183000",
		"DTEND;TZID=America/New_York:{$summer_2nd_su}T193000",
		'RRULE:FREQ=MONTHLY;BYDAY=2SU',
		'SUMMARY:Gemelli Pizza Night',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:dst-winter-monthly',
		"DTSTART;TZID=America/New_York:{$winter_1st_fr}T100000",
		"DTEND;TZID=America/New_York:{$winter_1st_fr}T110000",
		'RRULE:FREQ=MONTHLY;BYDAY=1FR',
		'SUMMARY:Panera Morning',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);

// Test A: WP site on UTC with default display_timezone='feed' uses X-WR-TIMEZONE (America/New_York) and preserves wall-clock time across DST.
$GLOBALS['se_test_wp_timezone']                             = 'UTC';
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'feed';
$parsed_feed_tz = $ref_parse->invoke( null, $ics_dst );
se_assert( 'America/New_York' === ( $parsed_feed_tz['feed_timezone'] ?? '' ), 'ICS parser extracts X-WR-TIMEZONE' );

$gemelli_occs = array_values(
	array_filter(
		$parsed_feed_tz['occurrences'],
		function ( $o ) {
			return 'dst-summer-monthly' === $o['uid'];
		}
	)
);
$panera_occs  = array_values(
	array_filter(
		$parsed_feed_tz['occurrences'],
		function ( $o ) {
			return 'dst-winter-monthly' === $o['uid'];
		}
	)
);
se_assert( count( $gemelli_occs ) >= 10, 'Summer-created monthly series expands across full year' );
se_assert( count( $panera_occs ) >= 10, 'Winter-created monthly series expands across full year' );

$all_gemelli_exact = true;
foreach ( $gemelli_occs as $occ ) {
	if ( '6:30 PM – 7:30 PM' !== $ref_fmt_time->invoke( null, $occ ) ) {
		$all_gemelli_exact = false;
		break;
	}
}
se_assert( $all_gemelli_exact, 'Summer-created monthly event stays 6:30 PM - 7:30 PM in both summer and winter when WP is UTC' );

$all_panera_exact = true;
foreach ( $panera_occs as $occ ) {
	if ( '10:00 AM – 11:00 AM' !== $ref_fmt_time->invoke( null, $occ ) ) {
		$all_panera_exact = false;
		break;
	}
}
se_assert( $all_panera_exact, 'Winter-created monthly event stays 10:00 AM - 11:00 AM in both winter and summer when WP is UTC' );

// Test B: Fixed manual WP offset (-05:00) with display_timezone='wp' still expands RRULE in DTSTART TZID (America/New_York), keeping winter Jan/Feb occurrences at 6:30 PM.
$GLOBALS['se_test_wp_timezone']                             = '-05:00';
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'wp';
$parsed_fixed_wp = $ref_parse->invoke( null, $ics_dst );
$jan_gemelli     = array_values(
	array_filter(
		$parsed_fixed_wp['occurrences'],
		function ( $o ) {
			return 'dst-summer-monthly' === $o['uid'] && '-01-' === substr( $o['dstart'], 4, 4 );
		}
	)
);
se_assert( ! empty( $jan_gemelli ) && '6:30 PM – 7:30 PM' === $ref_fmt_time->invoke( null, $jan_gemelli[0] ), 'RRULE expands in DTSTART TZID so winter occurrence is 6:30 PM even under fixed -05:00 WP offset' );

// Test C: se_get_display_timezone() precedence (feed, wp, custom).
$GLOBALS['se_test_wp_timezone'] = 'UTC';
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'feed';
se_assert( 'America/New_York' === se_get_display_timezone( 'America/New_York' )->getName(), 'display_timezone=feed uses preferred feed timezone' );
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'wp';
se_assert( 'UTC' === se_get_display_timezone( 'America/New_York' )->getName(), 'display_timezone=wp uses WordPress timezone' );
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'America/Chicago';
se_assert( 'America/Chicago' === se_get_display_timezone( 'America/New_York' )->getName(), 'display_timezone=custom overrides feed and WP timezone' );

// Test D: UTC-Z encoded recurring DTSTART inside X-WR-TIMEZONE:America/New_York expands in X-WR-TIMEZONE across DST (fixing 5:30 PM winter drift).
$summer_4th_mo = ( new DateTimeImmutable( "fourth monday of july {$summer_year}", new DateTimeZone( 'America/New_York' ) ) )->setTime( 18, 30, 0 );
$summer_4th_mo_end = $summer_4th_mo->modify( '+90 minutes' );
$utc_tz            = new DateTimeZone( 'UTC' );
$z_dtstart         = $summer_4th_mo->setTimezone( $utc_tz )->format( 'Ymd\THis\Z' );
$z_dtend           = $summer_4th_mo_end->setTimezone( $utc_tz )->format( 'Ymd\THis\Z' );
$ics_z_rrule       = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'X-WR-TIMEZONE:America/New_York',
		'BEGIN:VEVENT',
		'UID:dst-z-culvers',
		"DTSTART:{$z_dtstart}",
		"DTEND:{$z_dtend}",
		'RRULE:FREQ=MONTHLY;BYDAY=4MO',
		"SUMMARY:Culver's",
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$GLOBALS['se_test_wp_timezone']                             = 'UTC';
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'feed';
$parsed_z_rrule = $ref_parse->invoke( null, $ics_z_rrule );
se_assert( count( $parsed_z_rrule['occurrences'] ) >= 10, 'Z-encoded monthly series expands across full year' );
$all_z_exact = true;
foreach ( $parsed_z_rrule['occurrences'] as $occ ) {
	if ( '6:30 PM – 8:00 PM' !== $ref_fmt_time->invoke( null, $occ ) ) {
		$all_z_exact = false;
		break;
	}
}
se_assert( $all_z_exact, 'Z-encoded monthly event inside X-WR-TIMEZONE stays 6:30 PM - 8:00 PM across DST' );

// Restore default test globals.
$GLOBALS['se_test_wp_timezone']                             = 'America/New_York';
$GLOBALS['se_test_options'][ SE_OPTION_SETTINGS ]['display_timezone'] = 'feed';

// 10. click_mode='always' renders open drawers without hidden or expand triggers across all 11 layouts.
foreach ( array( 'list', 'pills', 'cards', 'showcase', 'month', 'grid', 'scroll', 'custom', 'masonry', 'timeline', 'minimal' ) as $layout ) {
	$always_args               = $mock_args;
	$always_args['layout']     = $layout;
	$always_args['click_mode'] = 'always';
	$always_html               = SE_Shortcode::render_layout( array( $mock_event ), $always_args );
	se_assert( false !== strpos( $always_html, 'se-drawer-open' ), "Layout '{$layout}' with click_mode=always renders open drawer" );
	se_assert( false === strpos( $always_html, 'hidden>' ) && false === strpos( $always_html, 'se-expand-trigger' ), "Layout '{$layout}' with click_mode=always omits hidden attribute and expand trigger" );
}
$custom_always_args               = $custom_args;
$custom_always_args['click_mode'] = 'always';
$custom_always_html               = SE_Shortcode::render_layout( array( $mock_event ), $custom_always_args );
se_assert( false !== strpos( $custom_always_html, 'se-drawer-open' ) && false === strpos( $custom_always_html, 'se-expand-trigger' ), 'Custom Powerfields template supports click_mode=always' );

// 11. Single-instance overrides: pruning, apply_instance_override, group auto-split, and .se-instance-note pill.
$old_date    = gmdate( 'Y-m-d', strtotime( '-45 days' ) );
$keep_date_1 = gmdate( 'Y-m-d', strtotime( '+10 days' ) );
$keep_date_2 = gmdate( 'Y-m-d', strtotime( '+40 days' ) );
$keep_date_3 = gmdate( 'Y-m-d', strtotime( '+70 days' ) );

$pruned = se_prune_instance_overrides(
	array(
		$old_date    => array( 'note' => 'Too old' ),
		$keep_date_1 => array( 'note' => '', 'title' => '' ),
		$keep_date_2 => array( 'note' => 'No mini tournament this month', 'title' => 'Monthly Meeting (No Tournament)' ),
		'bad-date'   => array( 'cancelled' => 1 ),
	)
);
se_assert( ! isset( $pruned[ $old_date ] ) && ! isset( $pruned[ $keep_date_1 ] ) && ! isset( $pruned['bad-date'] ) && isset( $pruned[ $keep_date_2 ] ), 'se_prune_instance_overrides prunes stale/empty/invalid entries and keeps valid overrides' );

$inst_meta = array(
	'desc_override' => 'Series base description.',
	'instances'     => array(
		$keep_date_2 => array(
			'cancelled'   => 0,
			'title'       => 'Monthly Meeting (No Mini Tournament)',
			'note'        => 'No mini tournament this month',
			'description' => "Special note for this month.\n{series_description}",
			'location'    => 'Room B',
			'start_time'  => '19:00',
			'end_time'    => '20:30',
		),
		$keep_date_3 => array(
			'cancelled' => 1,
		),
	),
);

$mk_occ = function ( $ymd ) {
	$tz = new DateTimeZone( 'America/New_York' );
	$s  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', "{$ymd} 18:30:00", $tz );
	$e  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', "{$ymd} 20:00:00", $tz );
	return array(
		'uid'          => 'inst-test-uid',
		'title'        => 'Monthly Meeting & Mini Tournament',
		'description'  => 'Feed text.',
		'excerpt'      => 'Feed text.',
		'location'     => 'Main Hall',
		'dstart'       => $ymd,
		'dend'         => $ymd,
		'tstart'       => $s->getTimestamp(),
		'tend'         => $e->getTimestamp(),
		'allday'       => false,
		'timezone'     => 'America/New_York',
		'repeat_label' => 'Monthly',
		'rrule'        => 'FREQ=MONTHLY',
		'gcal_link'    => 'https://calendar.google.com/calendar/render?action=TEMPLATE&text=Test',
	);
};

$occ_1 = SE_Query::apply_instance_override( $mk_occ( $keep_date_1 ), $inst_meta );
$occ_2 = SE_Query::apply_instance_override( $mk_occ( $keep_date_2 ), $inst_meta );
$occ_3 = SE_Query::apply_instance_override( $mk_occ( $keep_date_3 ), $inst_meta );

se_assert( is_array( $occ_1 ) && 'Monthly Meeting & Mini Tournament' === $occ_1['title'] && false === $occ_1['has_instance_override'], 'Unmodified date preserves series defaults' );
se_assert( is_array( $occ_2 ) && 'Monthly Meeting (No Mini Tournament)' === $occ_2['title'] && 'No mini tournament this month' === $occ_2['instance_note'] && 'Room B' === $occ_2['location'] && true === $occ_2['has_instance_override'], 'Overridden date applies title, note, and location' );
se_assert( '7:00 PM – 8:30 PM' === $ref_fmt_time->invoke( null, $occ_2 ), 'Overridden start_time/end_time updates formatted time' );
se_assert( null === $occ_3, 'Cancelled instance override skips occurrence' );

$ref_proc = new ReflectionMethod( 'SE_Query', 'process_occurrences' );
$ref_proc->setAccessible( true );
$grouped_items = $ref_proc->invoke( null, array( $occ_1, $occ_2 ), 'group', array( 'inst-test-uid' => $inst_meta ), array( 'recurring' => 'group', 'merge_same_title' => 1 ) );
se_assert( 2 === count( $grouped_items ), 'Group mode auto-splits overridden date into its own card' );
se_assert( false !== strpos( $grouped_items[1]['description'], 'Special note for this month.' ) && false !== strpos( $grouped_items[1]['description'], 'Series base description.' ), 'Instance description resolves {series_description} token' );
se_assert( false !== strpos( $grouped_items[1]['ics_url'], 'date=' . $keep_date_2 ), 'Overridden item ICS URL includes target date parameter' );

$note_event = $grouped_items[1];
foreach ( array( 'list', 'pills', 'cards', 'showcase', 'month', 'grid', 'scroll', 'custom', 'masonry', 'timeline', 'minimal' ) as $layout ) {
	$n_args           = $mock_args;
	$n_args['layout'] = $layout;
	$n_html           = SE_Shortcode::render_layout( array( $note_event ), $n_args );
	se_assert( false !== strpos( $n_html, 'se-instance-note' ) && false !== strpos( $n_html, 'No mini tournament this month' ), "Layout '{$layout}' renders instance notice pill" );
}

// 12. Default calendar_exclude_keywords is empty.
$def_settings = se_get_default_settings();
se_assert( '' === $def_settings['calendar_exclude_keywords'], 'Default calendar_exclude_keywords is empty' );

// 13. Past single events (within 7 days) do not leak into $series.
$past_s_dt = gmdate( 'Ymd\THis\Z', strtotime( '-3 days' ) );
$past_e_dt = gmdate( 'Ymd\THis\Z', strtotime( '-3 days +1 hour' ) );
$fut_s_dt  = gmdate( 'Ymd\THis\Z', strtotime( '+3 days' ) );
$fut_e_dt  = gmdate( 'Ymd\THis\Z', strtotime( '+3 days +1 hour' ) );
$ics_past_single = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:past-single-1',
		"DTSTART:{$past_s_dt}",
		"DTEND:{$past_e_dt}",
		'SUMMARY:Old Single Event',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:future-single-1',
		"DTSTART:{$fut_s_dt}",
		"DTEND:{$fut_e_dt}",
		'SUMMARY:Upcoming Single Event',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_single = $ref_parse->invoke( null, $ics_past_single );
$series_uids   = array_column( $parsed_single['series'], 'uid' );
se_assert( ! in_array( 'past-single-1', $series_uids, true ) && in_array( 'future-single-1', $series_uids, true ), 'Past single event is excluded from series while upcoming single event is kept' );

// 14. Series-level title_override + per-date precedence + Google Calendar URL update.
$series_title_meta = array(
	'title_override' => 'Chess Club (Renamed)',
	'instances'      => array(
		$keep_date_2 => array(
			'title' => 'Chess Club Special',
		),
	),
);
$st_occ_1 = SE_Query::apply_instance_override( $mk_occ( $keep_date_1 ), $series_title_meta );
$st_occ_2 = SE_Query::apply_instance_override( $mk_occ( $keep_date_2 ), $series_title_meta );
se_assert( 'Chess Club (Renamed)' === $st_occ_1['title'] && true === $st_occ_1['has_series_title_override'], 'Series title_override renames unmodified occurrences' );
se_assert( 'Chess Club Special' === $st_occ_2['title'], 'Per-date instance title takes precedence over series title_override' );
$st_items = $ref_proc->invoke( null, array( $st_occ_1 ), 'next', array( 'inst-test-uid' => $series_title_meta ), array( 'recurring' => 'next' ) );
se_assert( false !== strpos( $st_items[0]['gcal_url'], rawurlencode( 'Chess Club (Renamed)' ) ) || false !== strpos( $st_items[0]['gcal_url'], urlencode( 'Chess Club (Renamed)' ) ), 'Series title_override updates Google Calendar link' );

// 15. Smart description deduplication between card excerpt and drawer description.
$short_ev                = $mock_event;
$short_ev['description'] = 'Join us for our monthly mini-Tournament!';
$short_ev['excerpt']     = 'Join us for our monthly mini-Tournament!';

$dedupe_expand_args                 = $mock_args;
$dedupe_expand_args['layout']       = 'showcase';
$dedupe_expand_args['show_excerpt'] = true;
$dedupe_expand_args['click_mode']   = 'expand';
$dedupe_expand_html                 = SE_Shortcode::render_layout( array( $short_ev ), $dedupe_expand_args );
se_assert( false !== strpos( $dedupe_expand_html, 'se-excerpt' ) && false === strpos( $dedupe_expand_html, 'se-drawer-desc' ), 'Expand mode with short plain excerpt omits duplicate drawer description' );

$long_ev                = $mock_event;
$long_ev['description'] = '<p><strong>Join us</strong> for our monthly mini-Tournament with snacks and prizes!</p>';
$long_ev['excerpt']     = 'Join us for our monthly mini-Tournament with snacks and prizes!';
$long_expand_html       = SE_Shortcode::render_layout( array( $long_ev ), $dedupe_expand_args );
se_assert( false !== strpos( $long_expand_html, 'se-excerpt' ) && false !== strpos( $long_expand_html, 'se-drawer-desc' ), 'Expand mode preserves drawer description when description has rich formatting or truncation' );

$dedupe_always_args                 = $dedupe_expand_args;
$dedupe_always_args['click_mode']   = 'always';
$dedupe_always_html                 = SE_Shortcode::render_layout( array( $short_ev ), $dedupe_always_args );
se_assert( false === strpos( $dedupe_always_html, 'se-excerpt' ) && false !== strpos( $dedupe_always_html, 'se-drawer-desc' ), 'Always Open mode hides excerpt and renders description once in open drawer' );

// 16. Google Calendar _R split-series UIDs merge into one series with latest split title.
$ny_tz       = new DateTimeZone( 'America/New_York' );
$base_m      = ( new DateTimeImmutable( 'first day of next month', $ny_tz ) )->modify( 'fourth monday of this month' )->setTime( 18, 30, 0 );
$next_m      = $base_m->modify( '+1 month' )->modify( 'fourth monday of this month' )->setTime( 18, 30, 0 );
$until_utc   = $base_m->modify( '+1 day' )->setTimezone( $utc_tz )->format( 'Ymd\THis\Z' );
$split_stamp = $next_m->setTimezone( $utc_tz )->format( 'Ymd\THis' );
$ics_split   = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'X-WR-TIMEZONE:America/New_York',
		'BEGIN:VEVENT',
		'UID:culvers-1@google.com',
		'DTSTART;TZID=America/New_York:' . $base_m->format( 'Ymd\THis' ),
		'DTEND;TZID=America/New_York:' . $base_m->modify( '+90 minutes' )->format( 'Ymd\THis' ),
		"RRULE:FREQ=MONTHLY;BYDAY=4MO;UNTIL={$until_utc}",
		"SUMMARY:Culver's",
		'END:VEVENT',
		'BEGIN:VEVENT',
		"UID:culvers-1_R{$split_stamp}@google.com",
		'DTSTART;TZID=America/New_York:' . $next_m->format( 'Ymd\THis' ),
		'DTEND;TZID=America/New_York:' . $next_m->modify( '+90 minutes' )->format( 'Ymd\THis' ),
		'RRULE:FREQ=MONTHLY;BYDAY=4MO;COUNT=3',
		'SUMMARY:Chess Club',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_split = $ref_parse->invoke( null, $ics_split );
se_assert( 1 === count( $parsed_split['series'] ), 'Google _R split-series merges into a single series entry' );
se_assert( 'culvers-1@google.com' === ( $parsed_split['series'][0]['uid'] ?? '' ), 'Merged series keeps canonical base UID' );
se_assert( 'Chess Club' === ( $parsed_split['series'][0]['title'] ?? '' ), 'Merged series adopts latest split title' );
$split_occ_dates  = array_column( $parsed_split['occurrences'], 'dstart' );
$split_occ_titles = array_unique( array_column( $parsed_split['occurrences'], 'title' ) );
$split_occ_uids   = array_unique( array_column( $parsed_split['occurrences'], 'uid' ) );
se_assert(
	4 === count( $parsed_split['occurrences'] )
	&& in_array( $base_m->format( 'Y-m-d' ), $split_occ_dates, true )
	&& in_array( $next_m->format( 'Y-m-d' ), $split_occ_dates, true )
	&& array( 'Chess Club' ) === $split_occ_titles
	&& array( 'culvers-1@google.com' ) === $split_occ_uids,
	'Merged occurrences preserve pre-split & post-split dates under canonical UID with updated title'
);

// 17. merge_same_title keys by title + location so same-title venues stay separate.
$cc_culvers            = $mk_occ( $keep_date_1 );
$cc_culvers['uid']     = 'cc-culvers';
$cc_culvers['title']   = 'Chess Club';
$cc_culvers['location'] = "Culver's, 1020 Paul Huff Pkwy";
$cc_panera             = $mk_occ( $keep_date_2 );
$cc_panera['uid']      = 'cc-panera';
$cc_panera['title']    = 'Chess Club';
$cc_panera['location'] = 'Panera Bread, 375 Paul Huff Pkwy';
$canc_1                = $mk_occ( $keep_date_1 );
$canc_1['uid']         = 'canc-1';
$canc_1['title']       = 'Cancelled';
$canc_1['location']    = '';
$canc_2                = $mk_occ( $keep_date_2 );
$canc_2['uid']         = 'canc-2';
$canc_2['title']       = 'Cancelled';
$canc_2['location']    = '';

$merged_res = $ref_proc->invoke( null, array( $cc_culvers, $cc_panera, $canc_1, $canc_2 ), 'smart', array(), array( 'recurring' => 'smart', 'merge_same_title' => 1 ) );
se_assert( 3 === count( $merged_res ), 'merge_same_title keeps Chess Club at two venues separate while merging duplicate Cancelled rows' );

// 18. 3-state cancelled_banner status: pruning, SE_Query, .se-cancelled-badge rendering, and auto-hidden calendar actions.
$pruned_cb = se_prune_instance_overrides(
	array(
		$keep_date_1 => array( 'status' => 'cancelled_banner' ),
	)
);
se_assert( isset( $pruned_cb[ $keep_date_1 ] ) && 'cancelled_banner' === $pruned_cb[ $keep_date_1 ]['status'] && 0 === $pruned_cb[ $keep_date_1 ]['cancelled'], 'se_prune_instance_overrides keeps status=cancelled_banner' );

$cb_meta = array(
	'instances' => $pruned_cb,
);
$cb_occ = SE_Query::apply_instance_override( $mk_occ( $keep_date_1 ), $cb_meta );
se_assert( is_array( $cb_occ ) && true === $cb_occ['is_cancelled'] && true === $cb_occ['has_instance_override'], 'apply_instance_override sets is_cancelled for cancelled_banner' );
$cb_items = $ref_proc->invoke( null, array( $cb_occ ), 'group', array( 'inst-test-uid' => $cb_meta ), array( 'recurring' => 'group' ) );
$cb_event = $cb_items[0];
se_assert( true === $cb_event['is_cancelled'], 'build_item exposes is_cancelled=true' );
se_assert( '' === SE_Shortcode::render_calendar_actions( $cb_event, array( 'calendar_links' => 'both' ) ), 'Cancelled event suppresses Add to Google/iCal calendar buttons' );
foreach ( array( 'list', 'pills', 'cards', 'showcase', 'month', 'grid', 'scroll', 'custom', 'masonry', 'timeline', 'minimal' ) as $layout ) {
	$cb_args           = $mock_args;
	$cb_args['layout'] = $layout;
	$cb_html           = SE_Shortcode::render_layout( array( $cb_event ), $cb_args );
	se_assert( false !== strpos( $cb_html, 'se-cancelled-badge' ) && false === strpos( $cb_html, 'Add to Google Calendar' ), "Layout '{$layout}' renders CANCELLED badge and hides calendar links" );
}

// 19. SE_Admin_Ajax modular class & 24-month RRULE expansion horizon.
se_assert( class_exists( 'SE_Admin_Ajax' ) && method_exists( 'SE_Admin_Ajax', 'ajax_save_instance_override' ), 'SE_Admin_Ajax extracted cleanly with instance override handler' );

$start_dt_24 = gmdate( 'Ymd', strtotime( '+2 days' ) );
$ics_24_mo   = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'X-WR-TIMEZONE:America/New_York',
		'BEGIN:VEVENT',
		'UID:horizon-24-test@example.com',
		'DTSTART;TZID=America/New_York:' . $start_dt_24 . 'T183000',
		'DTEND;TZID=America/New_York:' . $start_dt_24 . 'T200000',
		'RRULE:FREQ=MONTHLY',
		'SUMMARY:Monthly Horizon Test',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_24 = $ref_parse->invoke( null, $ics_24_mo, 'G', '0', 'default' );
se_assert( count( $parsed_24['occurrences'] ) >= 20, 'Monthly RRULE expands across full 24-month horizon' );

// 20. Status-aware auto-grouping, manual group_id override, and singleton group pruning.
$act_same                 = $mk_occ( $keep_date_1 );
$act_same['uid']          = 'act-same';
$act_same['title']        = 'Chess Club';
$act_same['location']     = '';
$act_same['is_cancelled'] = false;

$canc_same                 = $mk_occ( $keep_date_2 );
$canc_same['uid']          = 'canc-same';
$canc_same['title']        = 'Chess Club';
$canc_same['location']     = '';
$canc_same['is_cancelled'] = true;

$canc_same_2                 = $mk_occ( $keep_date_3 );
$canc_same_2['uid']          = 'canc-same-2';
$canc_same_2['title']        = 'Chess Club';
$canc_same_2['location']     = '';
$canc_same_2['is_cancelled'] = true;

$status_res = $ref_proc->invoke( null, array( $act_same, $canc_same, $canc_same_2 ), 'smart', array(), array( 'recurring' => 'smart', 'merge_same_title' => 1 ) );
se_assert( 2 === count( $status_res ), 'Auto-group separates active vs cancelled with identical title/location while merging cancelled duplicates' );

$man_1             = $mk_occ( $keep_date_1 );
$man_1['uid']      = 'man-1';
$man_1['title']    = 'Friday Casual Night';
$man_1['location'] = 'Venue A';
$man_2             = $mk_occ( $keep_date_2 );
$man_2['uid']      = 'man-2';
$man_2['title']    = 'Saturday Rapid';
$man_2['location'] = 'Venue B';
$man_meta          = array(
	'man-1' => array( 'group_id' => 'grp_manual1' ),
	'man-2' => array( 'group_id' => 'grp_manual1' ),
);
$man_res           = $ref_proc->invoke( null, array( $man_1, $man_2 ), 'smart', $man_meta, array( 'recurring' => 'smart', 'merge_same_title' => 0 ) );
se_assert( 1 === count( $man_res ) && 2 === (int) ( $man_res[0]['occurrence_count'] ?? 0 ), 'Manual group_id merges distinct events even when merge_same_title is disabled' );

$pruned_groups = SE_Admin_Ajax::prune_singleton_groups(
	array(
		'u1' => array( 'group_id' => 'grp_a' ),
		'u2' => array( 'group_id' => 'grp_b' ),
		'u3' => array( 'group_id' => 'grp_b' ),
	)
);
se_assert( ! isset( $pruned_groups['u1']['group_id'] ) && 'grp_b' === ( $pruned_groups['u2']['group_id'] ?? '' ) && 'grp_b' === ( $pruned_groups['u3']['group_id'] ?? '' ), 'prune_singleton_groups drops 1-member groups and keeps 2+ member groups' );

// 21. 3-state precedence: Keep Separate (no_auto_group) blocks auto-merge, Manual Group overrides Keep Separate.
$sep_meta = array(
	'canc-same' => array( 'no_auto_group' => 1 ),
);
$sep_res  = $ref_proc->invoke( null, array( $canc_same, $canc_same_2 ), 'smart', $sep_meta, array( 'recurring' => 'smart', 'merge_same_title' => 1 ) );
se_assert( 2 === count( $sep_res ), 'no_auto_group keeps identical cancelled events separate even when Auto-Group is enabled' );

$both_meta = array(
	'man-1' => array( 'group_id' => 'grp_win', 'no_auto_group' => 1 ),
	'man-2' => array( 'group_id' => 'grp_win' ),
);
$both_res  = $ref_proc->invoke( null, array( $man_1, $man_2 ), 'smart', $both_meta, array( 'recurring' => 'smart', 'merge_same_title' => 0 ) );
se_assert( 1 === count( $both_res ) && 2 === (int) ( $both_res[0]['occurrence_count'] ?? 0 ), 'Manual group_id overrides no_auto_group' );

// 22. recurring='smart' ungroups per-date instance overrides.
$smart_inst_items = $ref_proc->invoke( null, array( $occ_1, $occ_2 ), 'smart', array( 'inst-test-uid' => $inst_meta ), array( 'recurring' => 'smart', 'merge_same_title' => 1 ) );
se_assert( 2 === count( $smart_inst_items ), 'Smart mode auto-splits overridden date into its own card' );

// 23. ICS DST Spring Forward 1-day all-day event, quoted TZID, and malformed DTEND safety.
$next_spring_yr = (int) gmdate( 'Y' ) + 1;
$dst_sun        = ( new DateTimeImmutable( "second sunday of march {$next_spring_yr}", new DateTimeZone( 'America/New_York' ) ) );
$dst_start      = $dst_sun->format( 'Ymd' );
$dst_end        = $dst_sun->modify( '+1 day' )->format( 'Ymd' );
$ics_edges      = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'X-WR-TIMEZONE:America/New_York',
		'BEGIN:VEVENT',
		'UID:dst-allday-1',
		"DTSTART;VALUE=DATE:{$dst_start}",
		"DTEND;VALUE=DATE:{$dst_end}",
		'SUMMARY:Spring Forward All-Day',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:quoted-tz-1',
		"DTSTART;TZID=\"America/New_York\":{$dst_sun->format( 'Ymd' )}T140000",
		'DTEND:BAD_VALUE',
		'SUMMARY:Quoted TZID Event',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_edges = $ref_parse->invoke( null, $ics_edges );
$edges_by_uid = array();
foreach ( $parsed_edges['occurrences'] as $oe ) {
	$edges_by_uid[ $oe['uid'] ] = $oe;
}
se_assert(
	isset( $edges_by_uid['dst-allday-1'] ) && $edges_by_uid['dst-allday-1']['dstart'] === $edges_by_uid['dst-allday-1']['dend'],
	'Single-day all-day event on DST Spring Forward stays 1 day'
);
se_assert(
	isset( $edges_by_uid['quoted-tz-1'] ) && '14:00' === wp_date( 'H:i', $edges_by_uid['quoted-tz-1']['tstart'], new DateTimeZone( 'America/New_York' ) ),
	'Quoted TZID is parsed properly and malformed DTEND falls back safely'
);

// 24. expand_rrule() fast-forwards long-running DAILY event older than 500 days into window.
$old_daily_start = gmdate( 'Ymd', strtotime( '-800 days' ) );
$ics_old_daily   = implode(
	"\r\n",
	array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:old-daily-1',
		"DTSTART;VALUE=DATE:{$old_daily_start}",
		'RRULE:FREQ=DAILY;INTERVAL=1',
		'SUMMARY:Long-Running Daily Event',
		'END:VEVENT',
		'END:VCALENDAR',
	)
);
$parsed_old_daily = $ref_parse->invoke( null, $ics_old_daily );
se_assert( count( $parsed_old_daily['occurrences'] ) > 10, 'DAILY recurring event older than 500 days fast-forwards into active window' );

// 25. SE_Updater::filter_upgrader_post_install() returns $true for non-matching plugins.
if ( ! class_exists( 'SE_Updater' ) ) {
	require_once __DIR__ . '/../starlight-events/includes/class-se-updater.php';
}
$updater_test = new SE_Updater();
$fake_result  = array( 'destination' => '/wp-content/plugins/other-plugin' );
se_assert( true === $updater_test->filter_upgrader_post_install( true, array( 'plugin' => 'other-plugin/other-plugin.php' ), $fake_result ), 'Updater returns $true unchanged for other plugins' );
se_assert( false === $updater_test->filter_upgrader_post_install( false, array( 'plugin' => 'other-plugin/other-plugin.php' ), $fake_result ), 'Updater preserves false/WP_Error response for other plugins' );

// 26. SE_Admin::sanitize_settings() persists saved_categories and saved_tags when supplied.
if ( ! class_exists( 'SE_Admin' ) ) {
	require_once __DIR__ . '/../starlight-events/includes/class-se-admin.php';
}
$san_out = SE_Admin::sanitize_settings(
	array(
		'saved_categories' => array( 'Youth', '<b>Chess</b>', 'Youth', '' ),
		'saved_tags'       => array( 'free', 'tournament', 'free' ),
	)
);
se_assert( array( 'Youth', 'Chess' ) === $san_out['saved_categories'] && array( 'free', 'tournament' ) === $san_out['saved_tags'], 'sanitize_settings preserves and sanitizes saved_categories and saved_tags' );

// 27. Default settings prevent silent Full List cutoff while preserving Starred rolling window & min_events.
$defaults_check = se_get_default_settings();
se_assert( 'more' === $defaults_check['full_pagination'], 'Default full_pagination is more (Load More)' );
se_assert( 25 === $defaults_check['full_limit'], 'Default full_limit is 25' );
se_assert( 'rolling' === $defaults_check['window'], 'Default starred window is rolling' );
se_assert( 4 === $defaults_check['min_events'], 'Default min_events is 4' );

// 28. Calendar URL sanitization and normalization preserve %40 and encode literal @ / #.
$raw_multi_feeds = implode(
	"\r\n",
	array(
		'https://calendar.google.com/calendar/ical/hiwasseefree%40gmail.com/public/basic.ics',
		'G | https://calendar.google.com/calendar/ical/hiwasseefree@gmail.com/public/basic.ics',
		'hiwasseefree%40gmail.com',
		'Main | hiwasseefree@gmail.com',
	)
);
$san_cal = SE_Admin::sanitize_settings( array( 'calendar_url' => $raw_multi_feeds ) );
$expected_san_cal = implode(
	"\n",
	array(
		'https://calendar.google.com/calendar/ical/hiwasseefree%40gmail.com/public/basic.ics',
		'G | https://calendar.google.com/calendar/ical/hiwasseefree@gmail.com/public/basic.ics',
		'hiwasseefree%40gmail.com',
		'Main | hiwasseefree@gmail.com',
	)
);
se_assert( $expected_san_cal === $san_cal['calendar_url'], 'sanitize_settings preserves %40 and @ in calendar_url across URLs, badges, and raw IDs' );

$expected_norm_url = 'https://calendar.google.com/calendar/ical/hiwasseefree%40gmail.com/public/basic.ics';
se_assert( $expected_norm_url === SE_ICS::normalize_calendar_url( 'https://calendar.google.com/calendar/ical/hiwasseefree%40gmail.com/public/basic.ics' ), 'normalize_calendar_url preserves %40 without double-encoding' );
se_assert( $expected_norm_url === SE_ICS::normalize_calendar_url( 'https://calendar.google.com/calendar/ical/hiwasseefree@gmail.com/public/basic.ics' ), 'normalize_calendar_url encodes literal @ to %40 in Google iCal URL' );
se_assert( 'https://calendar.google.com/calendar/ical/en.usa%23holiday%40group.v.calendar.google.com/public/basic.ics' === SE_ICS::normalize_calendar_url( 'https://calendar.google.com/calendar/ical/en.usa#holiday@group.v.calendar.google.com/public/basic.ics' ), 'normalize_calendar_url encodes # and @ in Google iCal URL' );
se_assert( $expected_norm_url === SE_ICS::normalize_calendar_url( 'hiwasseefree@gmail.com' ), 'normalize_calendar_url converts raw email ID with @' );
se_assert( $expected_norm_url === SE_ICS::normalize_calendar_url( 'hiwasseefree%40gmail.com' ), 'normalize_calendar_url converts raw email ID with %40 without double-encoding' );

$parsed_sources = SE_ICS::parse_feed_sources( $san_cal['calendar_url'] );
se_assert(
	4 === count( $parsed_sources )
	&& $expected_norm_url === $parsed_sources[0]['url']
	&& $expected_norm_url === $parsed_sources[1]['url']
	&& $expected_norm_url === $parsed_sources[2]['url']
	&& $expected_norm_url === $parsed_sources[3]['url']
	&& 'G' === $parsed_sources[1]['badge']
	&& 'Main' === $parsed_sources[3]['badge'],
	'parse_feed_sources produces normalized %40 URLs for all sanitized multi-line entries'
);

if ( $failed > 0 ) {
	fwrite( STDERR, "Tests failed: {$failed} failed, {$passed} passed.\n" );
	exit( 1 );
}

echo "[PASS] Unit & template tests passed ({$passed} assertions)\n";
exit( 0 );
