<?php
/**
 * Shortcodes ([starlight_events] & [starlight_starred]) and Template Loader.
 *
 * @package Starlight_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SE_Shortcode {

	/**
	 * Register shortcodes & assets.
	 */
	public static function init() {
		add_shortcode( 'starlight_events', array( __CLASS__, 'render_full' ) );
		add_shortcode( 'starlight_starred', array( __CLASS__, 'render_starred' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_ajax_se_ics_file', array( __CLASS__, 'ajax_download_ics' ) );
		add_action( 'wp_ajax_nopriv_se_ics_file', array( __CLASS__, 'ajax_download_ics' ) );
	}

	/**
	 * Serve a clean .ics file download for a single event UID (for Apple Calendar / Outlook).
	 */
	public static function ajax_download_ics() {
		$uid = isset( $_GET['uid'] ) ? sanitize_text_field( wp_unslash( $_GET['uid'] ) ) : '';
		if ( '' === $uid ) {
			status_header( 400 );
			exit;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target_date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$events      = SE_Query::get_events(
			array(
				'starred_only' => false,
				'window'       => 'upcoming',
				'recurring'    => '' !== $target_date ? 'all' : 'next',
				'limit'        => 0,
			)
		);
		$found = null;
		foreach ( $events as $ev ) {
			if ( $ev['uid'] === $uid ) {
				if ( '' === $target_date || ( $ev['dstart'] ?? '' ) === $target_date ) {
					$found = $ev;
					break;
				}
				if ( null === $found ) {
					$found = $ev;
				}
			}
		}
		if ( ! $found ) {
			status_header( 404 );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$include_series = isset( $_GET['series'] ) && '1' === (string) wp_unslash( $_GET['series'] );
		$ics_body       = self::build_ics_payload( $found, $include_series );

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="event.ics"' );
		echo $ics_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build an RFC 5545 VCALENDAR payload for a single event or recurring series.
	 *
	 * @param array<string, mixed> $found          Event item.
	 * @param bool                 $include_series Include RRULE when available.
	 * @return string
	 */
	public static function build_ics_payload( $found, $include_series = false ) {
		$utc       = new DateTimeZone( 'UTC' );
		$dt_s      = ( new DateTimeImmutable( '@' . $found['tstart'] ) )->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		$dt_e      = ( new DateTimeImmutable( '@' . max( $found['tstart'], $found['tend'] ) ) )->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		$is_allday = ! empty( $found['allday'] ) && ! empty( $found['dstart'] );
		if ( $is_allday ) {
			$ds_obj = DateTimeImmutable::createFromFormat( 'Y-m-d', (string) $found['dstart'], $utc );
			$de_raw = ! empty( $found['dend'] ) ? (string) $found['dend'] : (string) $found['dstart'];
			$de_obj = DateTimeImmutable::createFromFormat( 'Y-m-d', $de_raw, $utc );
			if ( $ds_obj && $de_obj ) {
				$dt_s_line = 'DTSTART;VALUE=DATE:' . $ds_obj->format( 'Ymd' );
				$dt_e_line = 'DTEND;VALUE=DATE:' . $de_obj->modify( '+1 day' )->format( 'Ymd' );
			} else {
				$is_allday = false;
			}
		}
		if ( ! $is_allday ) {
			$dt_s_line = 'DTSTART:' . $dt_s;
			$dt_e_line = 'DTEND:' . $dt_e;
		}
		$summary = str_replace( array( "\r", "\n", ',', ';' ), array( '', ' ', '\,', '\;' ), (string) ( $found['title'] ?? '' ) );
		$loc     = str_replace( array( "\r", "\n", ',', ';' ), array( '', ' ', '\,', '\;' ), (string) ( $found['location'] ?? '' ) );
		$desc    = str_replace( array( "\r\n", "\r", "\n" ), '\n', (string) ( $found['description'] ?? '' ) );
		$uid     = preg_replace( '/[\r\n]/', '', (string) ( $found['uid'] ?? '' ) );

		$out  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Starlight Events//WordPress//EN\r\nBEGIN:VEVENT\r\n";
		$out .= "UID:{$uid}\r\n";
		$out .= "DTSTAMP:{$dt_s}\r\n{$dt_s_line}\r\n{$dt_e_line}\r\n";
		$out .= "SUMMARY:{$summary}\r\n";
		if ( '' !== $loc ) {
			$out .= "LOCATION:{$loc}\r\n";
		}
		if ( '' !== $desc ) {
			$out .= "DESCRIPTION:{$desc}\r\n";
		}
		if ( $include_series && ! empty( $found['rrule'] ) ) {
			$rrule = preg_replace( '/[\r\n]/', '', (string) $found['rrule'] );
			if ( '' !== $rrule ) {
				$out .= "RRULE:{$rrule}\r\n";
			}
		}
		$out .= "END:VEVENT\r\nEND:VCALENDAR\r\n";
		return $out;
	}

	/**
	 * Register frontend CSS & JS.
	 */
	public static function register_assets() {
		$v_fcss = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/css/se-frontend.css' );
		$v_fjs  = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/js/se-frontend.js' );
		wp_register_style( 'se-frontend', SE_PLUGIN_URL . 'assets/css/se-frontend.css', array(), $v_fcss );
		wp_register_script( 'se-frontend', SE_PLUGIN_URL . 'assets/js/se-frontend.js', array(), $v_fjs, true );
		if ( isset( $_GET['et_fb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_enqueue_style( 'se-frontend' );
			wp_enqueue_script( 'se-frontend' );
		}
	}

	/**
	 * [starlight_events] — Full upcoming Google Calendar list (all events, grouped recurring by default).
	 */
	public static function render_full( $atts = array() ) {
		$d    = se_get_settings();
		$atts = is_array( $atts ) ? $atts : array();
		if ( isset( $atts['starred'] ) ) {
			$atts['starred_only'] = filter_var( $atts['starred'], FILTER_VALIDATE_BOOLEAN ) ? 'true' : 'false';
		}
		if ( ! isset( $atts['starred_only'] ) ) {
			$atts['starred_only'] = 'false';
		}
		$is_starred_mode = filter_var( $atts['starred_only'], FILTER_VALIDATE_BOOLEAN );
		if ( ! $is_starred_mode ) {
			if ( ! isset( $atts['limit'] ) ) {
				$atts['limit'] = $d['full_limit'];
			}
			if ( ! isset( $atts['layout'] ) ) {
				$atts['layout'] = $d['full_layout'];
			}
			if ( ! isset( $atts['window'] ) ) {
				$atts['window'] = 'upcoming';
			}
		}
		return self::render_common( $atts, $is_starred_mode ? 'starlight_starred' : 'starlight_events' );
	}

	/**
	 * [starlight_starred] — Homepage starred highlights.
	 */
	public static function render_starred( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		if ( ! isset( $atts['starred_only'] ) ) {
			$atts['starred_only'] = 'true';
		}
		return self::render_common( $atts, 'starlight_starred' );
	}

	/**
	 * Shared renderer for both shortcodes.
	 */
	private static function render_common( $atts, $tag ) {
		$defaults = se_get_settings();
		$is_starred = in_array( $tag, array( 'starlight_starred', 'starlight_starred' ), true );
		$is_full    = ! $is_starred;
		$atts     = shortcode_atts(
			array(
				'starred_only'         => 'true',
				'layout'               => $is_full ? $defaults['full_layout'] : $defaults['layout'],
				'limit'                => $is_full ? $defaults['full_limit'] : $defaults['limit'],
				'pagination'           => $is_full ? ( $defaults['full_pagination'] ?? 'more' ) : ( $defaults['pagination'] ?? 'none' ),
				'min_events'           => $is_full ? 0 : (int) $defaults['min_events'],
				'window'               => $is_full ? 'upcoming' : $defaults['window'],
				'days'                 => $defaults['rolling_days'],
				'extend'               => $defaults['window_extend'],
				'recurring'            => $is_full ? $defaults['full_recurring'] : $defaults['recurring'],
				'merge_same_title'     => ! empty( $defaults[ $is_full ? 'full_merge_same_title' : 'merge_same_title' ] ) ? 'true' : 'false',
				'show_image'           => ! empty( $defaults[ $is_full ? 'full_show_image' : 'show_image' ] ) ? 'true' : 'false',
				'show_date'            => ! empty( $defaults[ $is_full ? 'full_show_date' : 'show_date' ] ) ? 'true' : 'false',
				'show_time'            => ! empty( $defaults[ $is_full ? 'full_show_time' : 'show_time' ] ) ? 'true' : 'false',
				'show_location'        => ! empty( $defaults[ $is_full ? 'full_show_location' : 'show_location' ] ) ? 'true' : 'false',
				'show_excerpt'         => ! empty( $defaults[ $is_full ? 'full_show_excerpt' : 'show_excerpt' ] ) ? 'true' : 'false',
				'click_mode'           => $is_full ? $defaults['full_click_mode'] : $defaults['click_mode'],
				'calendar_links'       => $is_full ? $defaults['full_calendar_links'] : $defaults['calendar_links'],
				'image_placeholder'    => '',
				'placeholder_image'    => ! empty( $defaults[ $is_full ? 'full_placeholder_image' : 'placeholder_image' ] ) ? 'true' : 'false',
				'more_text'            => $defaults['more_text'],
				'ical_text'            => $defaults['ical_text'],
				'fallback_image'       => $defaults['fallback_image'],
				'empty_text'           => $defaults['empty_text'],
				'view_all_url'         => $is_full ? $defaults['full_view_all_url'] : $defaults['view_all_url'],
				'view_all_text'        => $is_full ? $defaults['full_view_all_text'] : $defaults['view_all_text'],
				'template'             => $defaults['powerfield_tpl'],
				'calendar'             => $defaults[ $is_full ? 'full_calendar' : 'calendar' ],
				'header'               => $defaults[ $is_full ? 'full_header' : 'header' ],
				'subheader'            => $defaults[ $is_full ? 'full_subheader' : 'subheader' ],
				'month_headers'        => ! empty( $defaults[ $is_full ? 'full_month_headers' : 'month_headers' ] ) ? 'true' : 'false',
				'month_header_tpl'     => $defaults[ $is_full ? 'full_month_header_tpl' : 'month_header_tpl' ],
				'accent'               => $defaults[ $is_full ? 'full_accent_override' : 'accent_override' ],
				'preset'               => '',
				'show_search'          => ! empty( $defaults[ $is_full ? 'full_show_search' : 'show_search' ] ) ? 'true' : 'false',
				'show_calendar_filter' => ! empty( $defaults[ $is_full ? 'full_show_calendar_filter' : 'show_calendar_filter' ] ) ? 'true' : 'false',
				'show_tax_filters'     => ! empty( $defaults[ $is_full ? 'full_show_tax_filters' : 'show_tax_filters' ] ) ? 'true' : 'false',
				'search'               => '',
				'category'             => '',
				'tag'                  => '',
				'width'                => $defaults[ $is_full ? 'full_width' : 'width' ],
				'max_width'            => '',
				'height'               => $defaults[ $is_full ? 'full_height' : 'height' ],
				'scroll'               => ! empty( $defaults[ $is_full ? 'full_scroll' : 'scroll' ] ) ? 'true' : 'false',
				'class'                => '',
			),
			$atts,
			$tag
		);

		$args = array(
			'starred_only'   => filter_var( $atts['starred_only'], FILTER_VALIDATE_BOOLEAN ),
			'layout'           => self::resolve_layout( $atts['layout'] ),
			'limit'            => absint( $atts['limit'] ),
			'pagination'       => in_array( sanitize_key( $atts['pagination'] ), array( 'none', 'finish_month', 'pages', 'more' ), true ) ? sanitize_key( $atts['pagination'] ) : 'none',
			'per_page'         => 0,
			'min_events'       => absint( $atts['min_events'] ),
			'window'           => sanitize_key( $atts['window'] ),
			'rolling_days'   => max( 1, absint( $atts['days'] ) ),
			'window_extend'    => sanitize_key( $atts['extend'] ),
			'recurring'        => sanitize_key( $atts['recurring'] ),
			'merge_same_title' => filter_var( $atts['merge_same_title'], FILTER_VALIDATE_BOOLEAN ),
			'show_image'     => filter_var( $atts['show_image'], FILTER_VALIDATE_BOOLEAN ),
			'show_date'      => filter_var( $atts['show_date'], FILTER_VALIDATE_BOOLEAN ),
			'show_time'      => filter_var( $atts['show_time'], FILTER_VALIDATE_BOOLEAN ),
			'show_location'  => filter_var( $atts['show_location'], FILTER_VALIDATE_BOOLEAN ),
			'show_excerpt'   => filter_var( $atts['show_excerpt'], FILTER_VALIDATE_BOOLEAN ),
			'click_mode'     => sanitize_key( $atts['click_mode'] ),
			'calendar_links' => in_array( sanitize_key( $atts['calendar_links'] ), array( 'both', 'google', 'ical', 'none' ), true ) ? sanitize_key( $atts['calendar_links'] ) : 'both',
			'placeholder_image' => filter_var( '' !== $atts['image_placeholder'] ? $atts['image_placeholder'] : $atts['placeholder_image'], FILTER_VALIDATE_BOOLEAN ),
			'placeholder_theme' => sanitize_key( $defaults['placeholder_theme'] ?? 'match' ),
			'more_text'      => sanitize_text_field( $atts['more_text'] ),
			'ical_text'      => sanitize_text_field( $atts['ical_text'] ),
			'fallback_image' => $atts['fallback_image'],
			'empty_text'     => $atts['empty_text'],
			'view_all_url'   => $atts['view_all_url'],
			'view_all_text'  => $atts['view_all_text'],
			'template'             => $atts['template'],
			'calendar'             => sanitize_text_field( $atts['calendar'] ),
			'header'               => wp_kses_post( $atts['header'] ),
			'subheader'            => wp_kses_post( $atts['subheader'] ),
			'month_headers'        => filter_var( $atts['month_headers'], FILTER_VALIDATE_BOOLEAN ),
			'month_header_tpl'     => sanitize_text_field( $atts['month_header_tpl'] ?: '{month} {year}' ),
			'accent'               => sanitize_hex_color( $atts['accent'] ) ?: '',
			'preset'               => sanitize_key( $atts['preset'] ),
			'show_search'          => filter_var( $atts['show_search'], FILTER_VALIDATE_BOOLEAN ),
			'show_calendar_filter' => filter_var( $atts['show_calendar_filter'], FILTER_VALIDATE_BOOLEAN ),
			'show_tax_filters'     => filter_var( $atts['show_tax_filters'], FILTER_VALIDATE_BOOLEAN ),
			'search'               => sanitize_text_field( $atts['search'] ),
			'category'             => sanitize_text_field( $atts['category'] ),
			'tag'                  => sanitize_text_field( $atts['tag'] ),
			'width'                => sanitize_text_field( '' !== $atts['max_width'] ? $atts['max_width'] : $atts['width'] ),
			'height'               => sanitize_text_field( $atts['height'] ),
			'scroll'               => filter_var( $atts['scroll'], FILTER_VALIDATE_BOOLEAN ),
			'extra_class'          => trim( ( $is_starred ? 'se-is-starred ' : 'se-is-full ' ) . sanitize_html_class( $atts['class'] ) ),
		);

		if ( in_array( $args['pagination'], array( 'pages', 'more' ), true ) && $args['limit'] > 0 ) {
			$args['per_page'] = $args['limit'];
			$args['limit']    = 0;
		}

		$events = SE_Query::get_events( $args );

		if ( empty( $events ) ) {
			if ( '' !== trim( (string) $args['empty_text'] ) ) {
				return '<div class="se-empty">' . esc_html( $args['empty_text'] ) . '</div>';
			}
			return '';
		}

		wp_enqueue_style( 'se-frontend' );
		if ( in_array( $args['click_mode'], array( 'expand', 'always' ), true ) || $args['show_search'] || $args['show_calendar_filter'] || $args['show_tax_filters'] || ( 'none' !== $args['pagination'] && $args['per_page'] > 0 ) ) {
			wp_enqueue_script( 'se-frontend' );
		}
		self::enqueue_inline_theme_css( $defaults, $tag );

		$output = self::wrap_box( self::render_layout( $events, $args ), $args, $events );

		// In page-builder AJAX renders (e.g. Divi Visual Builder), wp_head/wp_footer don't run, so inline the CSS directly.
		if ( wp_doing_ajax() || isset( $_GET['et_fb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$selector   = $is_starred ? '.se-outer.se-is-starred' : '.se-outer.se-is-full';
			$s_eff      = $defaults;
			if ( ! $is_starred ) {
				$s_eff['container_bg'] = $defaults['full_container_bg'] ?? 'none';
			}
			$v_fcss  = SE_VERSION . '.' . (string) @filemtime( SE_PLUGIN_DIR . 'assets/css/se-frontend.css' );
			$inline  = '<link rel="stylesheet" href="' . esc_url( SE_PLUGIN_URL . 'assets/css/se-frontend.css?ver=' . $v_fcss ) . '" />';
			$inline .= '<style>' . self::build_theme_css( $s_eff, $selector, true ) . '</style>';
			$output  = $inline . $output;
		}

		return $output;
	}

	/**
	 * Render an event's image slot or optional title-overlay placeholder.
	 */
	public static function render_event_media( $event, $se_args, $wrapper_class = 'se-thumb', $extra_inner_html = '' ) {
		if ( empty( $se_args['show_image'] ) ) {
			return '';
		}
		$has_img         = ! empty( $event['image'] );
		$ph_theme        = $se_args['placeholder_theme'] ?? 'match';
		$use_placeholder = ! $has_img && ! empty( $se_args['placeholder_image'] ) && 'none' !== $ph_theme && empty( $event['hide_placeholder'] );
		if ( ! $has_img && ! $use_placeholder ) {
			return '';
		}
		$cls               = esc_attr( $wrapper_class . ( $use_placeholder ? ' se-has-placeholder' : '' ) );
		$placeholder_title = trim( (string) preg_replace( '/\s*\([^)]*\)/', '', (string) $event['title'] ) );
		if ( '' === $placeholder_title ) {
			$placeholder_title = (string) $event['title'];
		}
		ob_start();
		?>
		<div class="<?php echo $cls; ?>">
			<?php if ( $has_img ) : ?>
				<img src="<?php echo esc_url( $event['image'] ); ?>" alt="<?php echo esc_attr( $event['title'] ); ?>" loading="lazy" />
			<?php else : ?>
				<div class="se-img-placeholder"><span class="se-img-placeholder-title"><?php echo esc_html( $placeholder_title ); ?></span></div>
			<?php endif; ?>
			<?php echo $extra_inner_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Format an event description cleanly while allowing safe HTML formatting.
	 *
	 * @param string $raw_desc Raw feed or override description.
	 * @return string
	 */
	public static function format_description( $raw_desc ) {
		$raw_desc = trim( (string) $raw_desc );
		if ( '' === $raw_desc ) {
			return '';
		}
		if ( preg_match( '/<(p|ul|ol|div|h[1-6])\b/i', $raw_desc ) ) {
			return wp_kses_post( $raw_desc );
		}
		return wp_kses_post( wpautop( make_clickable( $raw_desc ) ) );
	}

	/**
	 * Render an optional flyer or poster graphic inside an event drawer.
	 *
	 * @param array<string, mixed> $event Normalized event array.
	 * @return string
	 */
	public static function render_drawer_flyer( $event ) {
		if ( empty( $event['flyer_url'] ) ) {
			return '';
		}
		$flyer_url = (string) $event['flyer_url'];
		$title     = (string) ( $event['title'] ?? '' );
		return '<div class="se-drawer-flyer">'
			. '<a href="' . esc_url( $flyer_url ) . '" target="_blank" rel="noopener">'
			. '<img src="' . esc_url( $flyer_url ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />'
			. '</a>'
			. '</div>';
	}

	/**
	 * Render a dedicated Event Page / Registration CTA button when more_url is set.
	 *
	 * @param array<string, mixed> $event Normalized event array.
	 * @return string
	 */
	public static function render_cta_action( $event ) {
		if ( empty( $event['more_url'] ) ) {
			return '';
		}
		$cta_url   = (string) $event['more_url'];
		$cta_label = ! empty( $event['more_label'] ) ? (string) $event['more_label'] : __( 'Event Details', 'starlight-events' );
		$target    = self::is_external_url( $cta_url ) ? ' target="_blank" rel="noopener"' : '';
		return '<div class="se-drawer-cta">'
			. '<a class="se-btn-accent se-cta-link" href="' . esc_url( $cta_url ) . '"' . $target . '>'
			. esc_html( $cta_label ) . ' &rarr;'
			. '</a>'
			. '</div>';
	}

	/**
	 * Determine whether an individual event should bypass the drawer and link directly.
	 *
	 * @param array<string, mixed> $event   Normalized event array.
	 * @param array<string, mixed> $se_args Shortcode args.
	 * @return bool
	 */
	public static function is_event_direct_link( $event, $se_args = array() ) {
		return ! empty( $event['direct_link'] ) && ! empty( $event['more_url'] );
	}

	/**
	 * Check whether a URL points to an external host relative to the current WordPress site.
	 *
	 * @param string $url Target URL.
	 * @return bool
	 */
	public static function is_external_url( $url ) {
		$target_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $target_host ) {
			return false;
		}
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '' === $site_host || $target_host !== $site_host;
	}

	/**
	 * Render optional Add to Google Calendar / Add to iCal Calendar action links.
	 */
	public static function render_calendar_actions( $event, $se_args ) {
		if ( ! empty( $event['is_cancelled'] ) ) {
			return '';
		}
		$mode = $se_args['calendar_links'] ?? 'both';
		if ( 'none' === $mode ) {
			return '';
		}
		$cal_state = se_resolve_calendar_links_state( (string) ( $event['uid'] ?? '' ), (string) ( $event['title'] ?? '' ) );
		if ( empty( $cal_state['show'] ) ) {
			return '';
		}
		$gcal_url = ! empty( $event['gcal_url'] )
			? (string) $event['gcal_url']
			: ( ( ! empty( $event['url'] ) && false !== strpos( (string) $event['url'], 'calendar.google.com' ) ) ? (string) $event['url'] : '' );
		$show_google = in_array( $mode, array( 'both', 'google' ), true ) && '' !== $gcal_url;
		$show_ical   = in_array( $mode, array( 'both', 'ical' ), true ) && ! empty( $event['ics_url'] );
		if ( ! $show_google && ! $show_ical ) {
			return '';
		}
		$google_label = ! empty( $se_args['more_text'] ) ? $se_args['more_text'] : __( 'Add to Google Calendar', 'starlight-events' );
		$ical_label   = ! empty( $se_args['ical_text'] ) ? $se_args['ical_text'] : __( 'Add to iCal Calendar', 'starlight-events' );
		$rrule         = trim( (string) ( $event['rrule'] ?? '' ) );
		$is_recurring  = '' !== $rrule;
		$is_gcal_url   = $show_google && false !== strpos( $gcal_url, 'calendar.google.com/calendar/render' );
		$has_choice    = $is_recurring && ( $show_ical || $is_gcal_url );
		$google_series = $is_gcal_url ? add_query_arg( 'recur', 'RRULE:' . $rrule, $gcal_url ) : $gcal_url;
		$ical_series   = ( $show_ical && $is_recurring ) ? add_query_arg( 'series', '1', $event['ics_url'] ) : ( $event['ics_url'] ?? '' );
		ob_start();
		?>
		<div class="se-drawer-actions">
			<?php if ( $has_choice ) : ?>
				<div class="se-cal-scope" role="group" aria-label="<?php esc_attr_e( 'Calendar import scope', 'starlight-events' ); ?>">
					<button type="button" class="se-cal-scope-btn is-active" data-se-scope="single" aria-pressed="true"><?php esc_html_e( 'Next Date', 'starlight-events' ); ?></button>
					<button type="button" class="se-cal-scope-btn" data-se-scope="series" aria-pressed="false"><?php esc_html_e( 'Full Series', 'starlight-events' ); ?></button>
				</div>
			<?php endif; ?>
			<?php if ( $show_google ) : ?>
				<a class="se-more-link" href="<?php echo esc_url( $gcal_url ); ?>"<?php echo ( $has_choice && $is_gcal_url ) ? ' data-se-single="' . esc_url( $gcal_url ) . '" data-se-series="' . esc_url( $google_series ) . '"' : ''; ?> target="_blank" rel="noopener"><?php echo esc_html( $google_label ); ?> &rarr;</a>
			<?php endif; ?>
			<?php if ( $show_ical ) : ?>
				<a class="se-more-link" href="<?php echo esc_url( $event['ics_url'] ); ?>"<?php echo $has_choice ? ' data-se-single="' . esc_url( $event['ics_url'] ) . '" data-se-series="' . esc_url( $ical_series ) . '"' : ''; ?>><?php echo esc_html( $ical_label ); ?> &rarr;</a>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a per-instance notice pill when an occurrence has a date-specific note.
	 *
	 * @param array<string, mixed> $event Event payload.
	 * @return string
	 */
	public static function render_instance_note( $event ) {
		$is_cancelled = ! empty( $event['is_cancelled'] );
		$note         = isset( $event['instance_note'] ) ? trim( (string) $event['instance_note'] ) : '';
		if ( ! $is_cancelled && '' === $note ) {
			return '';
		}
		if ( ! $is_cancelled ) {
			return '<div class="se-instance-note">' . esc_html( $note ) . '</div>';
		}
		$html = '<div class="se-status-badges">'
			. '<span class="se-cancelled-badge">' . esc_html__( 'Cancelled', 'starlight-events' ) . '</span>';
		if ( '' !== $note ) {
			$html .= '<span class="se-instance-note">' . esc_html( $note ) . '</span>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Determine whether the card header excerpt should be shown (suppressed in Always Open mode to avoid duplication).
	 *
	 * @param array<string, mixed> $event     Event payload.
	 * @param array<string, mixed> $se_args   Shortcode render args.
	 * @param bool                 $ev_always Whether this event renders Always Open.
	 * @return bool
	 */
	public static function should_render_excerpt( $event, $se_args, $ev_always = false ) {
		if ( $ev_always || empty( $se_args['show_excerpt'] ) || empty( $event['excerpt'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Determine whether the drawer description should render, skipping verbatim plain-text duplicates of the excerpt.
	 *
	 * @param array<string, mixed> $event     Event payload.
	 * @param array<string, mixed> $se_args   Shortcode render args.
	 * @param bool                 $ev_always Whether this event renders Always Open.
	 * @return bool
	 */
	public static function should_render_drawer_desc( $event, $se_args, $ev_always = false ) {
		$raw_desc = trim( (string) ( $event['description'] ?? '' ) );
		if ( '' === $raw_desc ) {
			return false;
		}
		if ( $ev_always ) {
			return true;
		}
		if ( ! empty( $se_args['show_excerpt'] ) && ! empty( $event['excerpt'] ) ) {
			$plain_desc = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $raw_desc ) ) );
			$plain_ex   = trim( preg_replace( '/\s+/', ' ', (string) $event['excerpt'] ) );
			$has_rich   = ( false !== strpos( $raw_desc, '<' ) || false !== strpos( $raw_desc, "\n" ) );
			if ( ! $has_rich && $plain_desc === $plain_ex ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Render a month + year separator heading when the event's month changes.
	 */
	public static function render_month_divider( $event, $se_args, &$last_ym ) {
		if ( empty( $se_args['month_headers'] ) ) {
			return '';
		}
		$layout = $se_args['layout'] ?? 'list';
		if ( in_array( $layout, array( 'cards', 'scroll', 'masonry' ), true ) ) {
			return '';
		}
		$ts = ! empty( $event['tstart'] ) ? (int) $event['tstart'] : time();
		$tz = se_get_display_timezone( $event['timezone'] ?? '' );
		$ym = wp_date( 'Y-m', $ts, $tz );
		if ( $ym === $last_ym ) {
			return '';
		}
		$last_ym = $ym;
		$tpl     = ! empty( $se_args['month_header_tpl'] ) ? (string) $se_args['month_header_tpl'] : '{month} {year}';
		$label   = strtr(
			$tpl,
			array(
				'{month}'      => wp_date( 'F', $ts, $tz ),
				'{month_abbr}' => wp_date( 'M', $ts, $tz ),
				'{year}'       => wp_date( 'Y', $ts, $tz ),
			)
		);
		return '<div class="se-month-divider"><h3>' . esc_html( trim( $label ) ) . '</h3></div>';
	}

	/**
	 * Wrap rendered layout in an optional width/scroll/header/toolbar container.
	 */
	public static function wrap_box( $html, $args, $events = array() ) {
		if ( '' === $html ) {
			return '';
		}

		$width      = trim( (string) ( $args['width'] ?? '' ) );
		$height     = trim( (string) ( $args['height'] ?? '' ) );
		$scroll     = ! empty( $args['scroll'] );
		$header     = trim( (string) ( $args['header'] ?? '' ) );
		$subheader  = trim( (string) ( $args['subheader'] ?? '' ) );
		$accent     = trim( (string) ( $args['accent'] ?? '' ) );
		$preset     = trim( (string) ( $args['preset'] ?? '' ) );
		$has_search = ! empty( $args['show_search'] );
		$has_cal    = ! empty( $args['show_calendar_filter'] );
		$has_tax    = ! empty( $args['show_tax_filters'] );

		$styles  = array();
		$classes = array( 'se-outer', ! empty( $args['starred_only'] ) ? 'se-is-starred' : 'se-is-full' );
		$settings_bg_check = function_exists( 'se_get_settings' ) ? se_get_settings() : array();
		$bg_mode_check     = ! empty( $args['starred_only'] ) ? ( $settings_bg_check['container_bg'] ?? 'none' ) : ( $settings_bg_check['full_container_bg'] ?? 'none' );
		if ( 'none' !== $bg_mode_check ) {
			$classes[] = 'se-has-bg';
		}

		if ( '' !== $width && preg_match( '/^[0-9.]+(px|%|rem|em|vw)$/', $width ) ) {
			$styles[] = 'max-width:' . $width . ';width:100%;margin-left:auto;margin-right:auto;';
		}
		if ( '' !== $accent ) {
			$styles[] = '--se-accent:' . $accent . ';';
		}
		if ( '' !== $preset ) {
			$p_css = self::get_preset_bg_css( $preset );
			if ( '' !== $p_css['bg'] ) {
				$styles[]  = '--se-preset-bg:' . $p_css['bg'] . ';';
				$classes[] = 'se-has-preset';
				if ( $p_css['dark'] ) {
					$styles[] = '--se-header-color:#ffffff;';
				}
			}
		}
		if ( $scroll ) {
			$classes[] = 'se-scroll-box';
			$h_val     = ( '' !== $height && preg_match( '/^[0-9.]+(px|%|rem|em|vh)$/', $height ) ) ? $height : '420px';
			$styles[]  = '--se-max-h:' . $h_val . ';';
		}

		$prefix = '';
		if ( '' !== $header || '' !== $subheader ) {
			$header_txt    = self::resolve_header_tokens( $header, $events );
			$subheader_txt = self::resolve_header_tokens( $subheader, $events );
			$prefix       .= '<div class="se-header">';
			if ( '' !== $header_txt ) {
				$prefix .= '<h2 class="se-header-title">' . wp_kses_post( $header_txt ) . '</h2>';
			}
			if ( '' !== $subheader_txt ) {
				$prefix .= '<h3 class="se-header-sub">' . wp_kses_post( $subheader_txt ) . '</h3>';
			}
			$prefix .= '<div class="se-header-rule"></div></div>';
		}

		if ( $has_search || $has_cal ) {
			$prefix .= '<div class="se-toolbar">';
			if ( $has_search ) {
				$prefix .= '<input type="search" class="se-search-input" placeholder="' . esc_attr__( 'Search events…', 'starlight-events' ) . '" aria-label="' . esc_attr__( 'Search events', 'starlight-events' ) . '" />';
			}
			if ( $has_cal ) {
				$badges = array();
				foreach ( $events as $ev ) {
					$b = (string) ( $ev['source_badge'] ?? '' );
					if ( '' !== $b && ! in_array( $b, $badges, true ) ) {
						$badges[] = $b;
					}
				}
				if ( count( $badges ) > 1 ) {
					$prefix .= '<select class="se-cal-filter" aria-label="' . esc_attr__( 'Filter by calendar', 'starlight-events' ) . '">';
					$prefix .= '<option value="">' . esc_html__( 'All Calendars', 'starlight-events' ) . '</option>';
					foreach ( $badges as $b ) {
						$prefix .= '<option value="' . esc_attr( strtolower( $b ) ) . '">' . esc_html( $b ) . '</option>';
					}
					$prefix .= '</select>';
				}
			}
			$prefix .= '</div>';
		}

		$tax_attrs = '';
		if ( $has_tax && ! empty( $events ) ) {
			$meta       = se_get_event_meta();
			$uniq_cats  = array();
			$uniq_tags  = array();
			$tax_map    = array();
			foreach ( $events as $ev ) {
				$uid     = (string) ( $ev['uid'] ?? '' );
				$ev_cats = ( '' !== $uid && ! empty( $meta[ $uid ]['categories'] ) && is_array( $meta[ $uid ]['categories'] ) ) ? array_values( $meta[ $uid ]['categories'] ) : array();
				$ev_tags = ( '' !== $uid && ! empty( $meta[ $uid ]['tags'] ) && is_array( $meta[ $uid ]['tags'] ) ) ? array_values( $meta[ $uid ]['tags'] ) : array();
				foreach ( $ev_cats as $c ) {
					$uniq_cats[ strtolower( $c ) ] = $c;
				}
				foreach ( $ev_tags as $t ) {
					$uniq_tags[ strtolower( $t ) ] = $t;
				}
				$tax_map[] = array(
					'c' => array_map( 'strtolower', $ev_cats ),
					't' => array_map( 'strtolower', $ev_tags ),
				);
			}
			if ( ! empty( $uniq_cats ) || ! empty( $uniq_tags ) ) {
				$tax_attrs = ' data-se-tax-map="' . esc_attr( wp_json_encode( $tax_map ) ) . '"';
				$prefix   .= '<div class="se-tax-filter-bar" role="group" aria-label="' . esc_attr__( 'Filter events by category or tag', 'starlight-events' ) . '">';
				$prefix   .= '<button type="button" class="se-tax-filter-pill is-active" aria-pressed="true" data-se-tax-kind="all" data-se-tax-val="">' . esc_html__( 'All', 'starlight-events' ) . '</button>';
				foreach ( $uniq_cats as $ckey => $clabel ) {
					$prefix .= '<button type="button" class="se-tax-filter-pill is-cat" aria-pressed="false" data-se-tax-kind="c" data-se-tax-val="' . esc_attr( $ckey ) . '">' . esc_html( $clabel ) . '</button>';
				}
				foreach ( $uniq_tags as $tkey => $tlabel ) {
					$prefix .= '<button type="button" class="se-tax-filter-pill is-tag" aria-pressed="false" data-se-tax-kind="t" data-se-tax-val="' . esc_attr( $tkey ) . '">#' . esc_html( $tlabel ) . '</button>';
				}
				$prefix .= '</div>';
			}
		}

		if ( '' === $prefix && empty( $styles ) && count( $classes ) <= 1 ) {
			return $html;
		}

		$pg_mode  = $args['pagination'] ?? 'none';
		$pg_per   = (int) ( $args['per_page'] ?? 0 );
		$pg_attrs = ( 'none' !== $pg_mode && $pg_per > 0 ) ? sprintf( ' data-se-pagination="%s" data-se-per-page="%d"', esc_attr( $pg_mode ), $pg_per ) : '';
		$pg_html  = ( 'none' !== $pg_mode && $pg_per > 0 ) ? '<div class="se-pagination"></div>' : '';

		return sprintf(
			'<div class="%s" style="%s"%s%s>%s%s%s</div>',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( implode( '', $styles ) ),
			$pg_attrs,
			$tax_attrs,
			$prefix,
			$html,
			$pg_html
		);
	}

	/**
	 * Resolve numeric or named layout identifier (1-7 or slug).
	 *
	 * @param string $raw Raw layout attribute.
	 * @return string
	 */
	public static function resolve_layout( $raw ) {
		$map = array(
			'1'  => 'list',
			'2'  => 'pills',
			'3'  => 'cards',
			'4'  => 'showcase',
			'5'  => 'grid',
			'6'  => 'scroll',
			'7'  => 'custom',
			'8'  => 'month',
			'9'  => 'masonry',
			'10' => 'timeline',
			'11' => 'minimal',
		);
		$key = strtolower( trim( (string) $raw ) );
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		$valid = array_values( $map );
		return in_array( $key, $valid, true ) ? $key : 'list';
	}

	/**
	 * Render layout template.
	 */
	public static function render_layout( $events, $args ) {
		$layout        = self::resolve_layout( $args['layout'] ?? 'list' );
		$template_path = self::locate_template( $layout . '.php' );
		if ( ! $template_path ) {
			return '';
		}

		ob_start();
		$se_events = $events;
		$se_args   = $args;
		include $template_path;
		return (string) ob_get_clean();
	}

	/**
	 * Locate template in child/parent theme first, then plugin templates/.
	 */
	public static function locate_template( $filename ) {
		$theme_override = locate_template( array( 'starlight-events/' . $filename ) );
		if ( $theme_override && file_exists( $theme_override ) ) {
			return $theme_override;
		}
		$plugin_tpl = SE_PLUGIN_DIR . 'templates/' . $filename;
		return file_exists( $plugin_tpl ) ? $plugin_tpl : false;
	}

	/**
	 * Resolve dynamic Powerfield tokens in header/subheader text.
	 *
	 * @param string                           $text   Raw header or subheader.
	 * @param array<int, array<string, mixed>> $events Rendered events.
	 * @return string
	 */
	public static function resolve_header_tokens( $text, $events = array() ) {
		if ( '' === $text || false === strpos( $text, '{' ) ) {
			return $text;
		}

		$now           = time();
		$tz            = se_get_display_timezone();
		$now_dt        = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$current_month = $now_dt->format( 'F' );
		$next_month    = $now_dt->modify( 'first day of next month' )->format( 'F' );
		$year          = $now_dt->format( 'Y' );

		$months = array();
		foreach ( $events as $ev ) {
			if ( ! empty( $ev['tstart'] ) ) {
				$ev_tz = se_get_display_timezone( $ev['timezone'] ?? '' );
				$m     = wp_date( 'F', (int) $ev['tstart'], $ev_tz );
				if ( ! in_array( $m, $months, true ) ) {
					$months[] = $m;
				}
			}
		}

		if ( empty( $months ) ) {
			$month_range = $current_month;
		} elseif ( 1 === count( $months ) ) {
			$month_range = $months[0];
		} elseif ( 2 === count( $months ) ) {
			$month_range = $months[0] . ' & ' . $months[1];
		} else {
			$month_range = $months[0] . ' – ' . end( $months );
		}

		return strtr(
			$text,
			array(
				'{current_month}' => $current_month,
				'{next_month}'    => $next_month,
				'{month_range}'   => $month_range,
				'{year}'          => $year,
				'{count}'         => (string) count( $events ),
			)
		);
	}

	/**
	 * Resolve seasonal/abstract CSS background preset (including 'auto' by month).
	 *
	 * @param string $preset Preset key.
	 * @return array{bg: string, dark: bool}
	 */
	public static function get_preset_bg_css( $preset ) {
		if ( 'auto' === $preset ) {
			$m = (int) wp_date( 'n', time(), se_get_display_timezone() );
			if ( in_array( $m, array( 11, 12 ), true ) ) {
				$preset = 'holiday';
			} elseif ( in_array( $m, array( 1, 2 ), true ) ) {
				$preset = 'winter';
			} elseif ( in_array( $m, array( 3, 4, 5 ), true ) ) {
				$preset = 'spring';
			} elseif ( in_array( $m, array( 6, 7, 8 ), true ) ) {
				$preset = 'summer';
			} else {
				$preset = 'autumn';
			}
		}

		$dots_light = 'radial-gradient(rgba(255,255,255,0.12) 1.5px,transparent 1.5px) 0 0/14px 14px';
		$dots_dark  = 'radial-gradient(rgba(15,23,42,0.07) 1.5px,transparent 1.5px) 0 0/14px 14px';

		$presets = array(
			'holiday' => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#a93518 0%,#531622 52%,#162b24 100%)',
				'dark' => true,
			),
			'winter'  => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#1e3a5f 0%,#1e293b 55%,#0f172a 100%)',
				'dark' => true,
			),
			'spring'  => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#115e59 0%,#0f766e 48%,#1e3a3a 100%)',
				'dark' => true,
			),
			'summer'  => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#1d4ed8 0%,#312e81 55%,#92400e 100%)',
				'dark' => true,
			),
			'autumn'  => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#9a3412 0%,#451a03 60%,#1c1917 100%)',
				'dark' => true,
			),
			'dark'    => array(
				'bg'   => $dots_light . ',linear-gradient(155deg,#334155 0%,#1e293b 55%,#0f172a 100%)',
				'dark' => true,
			),
			'light'   => array(
				'bg'   => $dots_dark . ',linear-gradient(155deg,#fefce8 0%,#f8fafc 55%,#e2e8f0 100%)',
				'dark' => false,
			),
		);

		return $presets[ $preset ] ?? array( 'bg' => '', 'dark' => false );
	}

	/**
	 * Resolve placeholder background & text color from settings.
	 *
	 * @param array<string, mixed> $s Settings array.
	 * @return array{bg:string,color:string}
	 */
	public static function resolve_placeholder_style( $s ) {
		$pt     = $s['placeholder_theme'] ?? 'match';
		$accent = ! empty( $s['accent_color'] ) ? $s['accent_color'] : '#8c2318';
		$plain  = array(
			'bg'    => sprintf( 'radial-gradient(rgba(255,255,255,0.14) 1.2px,transparent 1.2px) 0 0/12px 12px,linear-gradient(145deg,%s 0%%,#1e293b 100%%)', esc_attr( $accent ) ),
			'color' => '#ffffff',
		);

		if ( 'none' === $pt ) {
			return array( 'bg' => 'none', 'color' => '#ffffff' );
		}
		if ( 'accent' === $pt ) {
			return $plain;
		}
		if ( 'match' === $pt ) {
			$cbg = $s['container_bg'] ?? 'none';
			if ( 'preset' === $cbg ) {
				$p = self::get_preset_bg_css( $s['bg_preset'] ?? 'holiday' );
				if ( '' !== $p['bg'] ) {
					return array( 'bg' => $p['bg'], 'color' => $p['dark'] ? '#ffffff' : '#1e293b' );
				}
			} elseif ( 'gradient' === $cbg ) {
				return array(
					'bg'    => sprintf( 'linear-gradient(%ddeg,%s 0%%,%s 100%%)', (int) ( $s['grad_angle'] ?? 155 ), esc_attr( $s['grad_start'] ), esc_attr( $s['grad_end'] ) ),
					'color' => '#ffffff',
				);
			} elseif ( 'solid' === $cbg ) {
				return array( 'bg' => esc_attr( $s['grad_start'] ), 'color' => '#ffffff' );
			}
			return $plain;
		}

		$p = self::get_preset_bg_css( $pt );
		if ( '' !== $p['bg'] ) {
			return array( 'bg' => $p['bg'], 'color' => $p['dark'] ? '#ffffff' : '#1e293b' );
		}
		return $plain;
	}

	/**
	 * Build inline CSS for theme variables, container background/gradient, and custom CSS.
	 *
	 * @param array<string, mixed> $s               Settings array.
	 * @param string               $selector        Target CSS selector.
	 * @param bool                 $apply_container Whether to apply container background (Starred view only by default).
	 */
	public static function build_theme_css( $s, $selector = '.se-wrap', $apply_container = true ) {
		$bg_rule      = '';
		$header_color = '';
		$mode         = $apply_container && isset( $s['container_bg'] ) ? $s['container_bg'] : 'none';

		if ( 'preset' === $mode ) {
			$p_css = self::get_preset_bg_css( $s['bg_preset'] ?? 'holiday' );
			if ( '' !== $p_css['bg'] ) {
				$bg_rule = sprintf(
					'background:%s;padding:%s;border-radius:%s;',
					$p_css['bg'],
					esc_attr( $s['container_pad'] ),
					esc_attr( $s['border_radius'] )
				);
				$header_color = $p_css['dark'] ? '--se-header-color:#ffffff;' : '';
			}
		} elseif ( 'solid' === $mode ) {
			$bg_rule      = sprintf(
				'background:%s;padding:%s;border-radius:%s;',
				esc_attr( $s['grad_start'] ),
				esc_attr( $s['container_pad'] ),
				esc_attr( $s['border_radius'] )
			);
			$header_color = '--se-header-color:#ffffff;';
		} elseif ( 'gradient' === $mode ) {
			$bg_rule      = sprintf(
				'background:linear-gradient(%ddeg,%s 0%%,%s 100%%);padding:%s;border-radius:%s;',
				(int) ( $s['grad_angle'] ?? 155 ),
				esc_attr( $s['grad_start'] ),
				esc_attr( $s['grad_end'] ),
				esc_attr( $s['container_pad'] ),
				esc_attr( $s['border_radius'] )
			);
			$header_color = '--se-header-color:#ffffff;';
		} elseif ( 'image' === $mode && ! empty( $s['container_bg_image'] ) ) {
			$op           = isset( $s['container_overlay'] ) ? max( 0, min( 95, (int) $s['container_overlay'] ) ) / 100 : 0.45;
			$img_op       = isset( $s['container_image_opacity'] ) ? max( 10, min( 100, (int) $s['container_image_opacity'] ) ) / 100 : 1.0;
			$base_bg      = esc_attr( $s['grad_start'] );
			$bg_rule      = sprintf(
				'position:relative;overflow:hidden;background:%s;padding:%s;border-radius:%s;',
				$base_bg,
				esc_attr( $s['container_pad'] ),
				esc_attr( $s['border_radius'] )
			);
			$header_color = '--se-header-color:#ffffff;';
			$pos          = in_array( $s['container_bg_pos'] ?? 'center', array( 'center', 'top', 'bottom', 'left', 'right' ), true ) ? $s['container_bg_pos'] : 'center';
			$bg_img_css   = sprintf(
				"\n%s::before{content:'';position:absolute;inset:0;background:linear-gradient(rgba(0,0,0,%.2f),rgba(0,0,0,%.2f)),url('%s') %s/cover no-repeat;opacity:%.2f;z-index:0;pointer-events:none;}\n%s>*{position:relative;z-index:1;}",
				$selector,
				$op,
				$op,
				esc_url( $s['container_bg_image'] ),
				esc_attr( $pos ),
				$img_op,
				$selector
			);
		}

		$card_bg = esc_attr( $s['bg_color'] );
		$card_op = isset( $s['card_opacity'] ) ? max( 20, min( 100, (int) $s['card_opacity'] ) ) : 100;
		if ( $card_op < 100 && preg_match( '/^#([a-f0-9]{6})$/i', $card_bg, $hm ) ) {
			$r       = hexdec( substr( $hm[1], 0, 2 ) );
			$g       = hexdec( substr( $hm[1], 2, 2 ) );
			$b       = hexdec( substr( $hm[1], 4, 2 ) );
			$card_bg = sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $card_op / 100 );
		}

		$ph_style = self::resolve_placeholder_style( $s );
		$css      = sprintf(
			'%s{--se-accent:%s;--se-bg:%s;--se-text:%s;--se-radius:%s;--se-gap:%s;--se-placeholder-bg:%s;--se-placeholder-color:%s;%s%s}',
			$selector,
			esc_attr( $s['accent_color'] ),
			$card_bg,
			esc_attr( $s['text_color'] ),
			esc_attr( $s['border_radius'] ),
			esc_attr( $s['gap'] ),
			$ph_style['bg'],
			esc_attr( $ph_style['color'] ),
			$header_color,
			$bg_rule
		);

		if ( ! empty( $bg_img_css ) ) {
			$css .= $bg_img_css;
		}

		if ( $card_op < 100 ) {
			$css .= "\n{$selector} .se-list-item,{$selector} .se-pill-date,{$selector} .se-pill-main,{$selector} .se-card,{$selector} .se-rcard,{$selector} .se-scard,{$selector} .se-tl-card,{$selector} .se-month-cell{backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);}";
		}

		$shadow_mode = $s['card_shadow'] ?? 'soft';
		if ( 'soft' === $shadow_mode ) {
			$css .= "\n{$selector}{--se-card-shadow:0 3px 12px rgba(15,23,42,0.10);}\n{$selector} .se-list-item,{$selector} .se-pill-date,{$selector} .se-pill-main,{$selector} .se-card,{$selector} .se-rcard,{$selector} .se-scard,{$selector} .se-tl-card,{$selector} .se-month-cell,{$selector} .se-custom-row{box-shadow:0 3px 12px rgba(15,23,42,0.10);}";
		} elseif ( 'elevated' === $shadow_mode ) {
			$css .= "\n{$selector}{--se-card-shadow:0 10px 26px rgba(15,23,42,0.18);}\n{$selector} .se-list-item,{$selector} .se-pill-date,{$selector} .se-pill-main,{$selector} .se-card,{$selector} .se-rcard,{$selector} .se-scard,{$selector} .se-tl-card,{$selector} .se-month-cell,{$selector} .se-custom-row{box-shadow:0 10px 26px rgba(15,23,42,0.18);}";
		} elseif ( 'none' === $shadow_mode ) {
			$css .= "\n{$selector}{--se-card-shadow:none;}\n{$selector} .se-list-item,{$selector} .se-pill-row,{$selector} .se-pill-date,{$selector} .se-pill-main,{$selector} .se-card,{$selector} .se-rcard,{$selector} .se-scard,{$selector} .se-tl-card,{$selector} .se-month-cell,{$selector} .se-custom-row{box-shadow:none;}";
		}

		if ( ! empty( $s['custom_css'] ) ) {
			$css .= "\n" . $s['custom_css'];
		}

		return $css;
	}

	/**
	 * Output inline CSS once per page (container background scoped to .se-is-starred).
	 */
	private static function enqueue_inline_theme_css( $s, $tag = 'starlight_starred' ) {
		static $printed = array();
		if ( ! empty( $printed[ $tag ] ) ) {
			return;
		}
		$printed[ $tag ] = true;
		$is_starred      = in_array( $tag, array( 'starlight_starred', 'starlight_starred' ), true );
		$selector        = $is_starred ? '.se-outer.se-is-starred' : '.se-outer.se-is-full';
		$s_eff           = $s;
		if ( ! $is_starred ) {
			$s_eff['container_bg'] = $s['full_container_bg'] ?? 'none';
		}
		wp_add_inline_style( 'se-frontend', self::build_theme_css( $s_eff, $selector, true ) );
	}
}
