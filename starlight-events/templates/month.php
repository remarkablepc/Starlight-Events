<?php
/**
 * Month Grid template (Layout 8) for Starlight Events.
 *
 * @var array $se_events
 * @var array $se_args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$click_mode = isset( $se_args['click_mode'] ) ? (string) $se_args['click_mode'] : 'expand';
$is_always  = ( 'always' === $click_mode );
$is_expand  = ( 'expand' === $click_mode || $is_always );
$meta      = se_get_event_meta();

// Group events by Y-m and day-of-month.
$months = array();
foreach ( $se_events as $ev ) {
	$ts = ! empty( $ev['tstart'] ) ? (int) $ev['tstart'] : time();
	$tz = se_get_display_timezone( $ev['timezone'] ?? '' );
	$ym = wp_date( 'Y-m', $ts, $tz );
	$d  = (int) wp_date( 'j', $ts, $tz );
	if ( ! isset( $months[ $ym ] ) ) {
		$months[ $ym ] = array(
			'label' => wp_date( 'F Y', $ts, $tz ),
			'ts'    => $ts,
			'days'  => array(),
		);
	}
	$months[ $ym ]['days'][ $d ][] = $ev;
}
$weekdays = array(
	__( 'Sun', 'starlight-events' ),
	__( 'Mon', 'starlight-events' ),
	__( 'Tue', 'starlight-events' ),
	__( 'Wed', 'starlight-events' ),
	__( 'Thu', 'starlight-events' ),
	__( 'Fri', 'starlight-events' ),
	__( 'Sat', 'starlight-events' ),
);
?>
<div class="se-wrap se-layout-month <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<?php foreach ( $months as $ym => $mdata ) : ?>
		<?php
		$first_ts   = strtotime( $ym . '-01 12:00:00 UTC' );
		$days_in_mo = (int) gmdate( 't', $first_ts );
		$start_dow  = (int) gmdate( 'w', $first_ts );
		$today_ymd  = wp_date( 'Y-m-d', null, se_get_display_timezone() );
		?>
		<div class="se-month-block">
			<div class="se-month-grid-head"><h3><?php echo esc_html( $mdata['label'] ); ?></h3></div>
			<div class="se-month-grid">
				<?php foreach ( $weekdays as $wd ) : ?>
					<div class="se-month-dow"><?php echo esc_html( $wd ); ?></div>
				<?php endforeach; ?>
				<?php for ( $b = 0; $b < $start_dow; $b++ ) : ?>
					<div class="se-month-cell se-is-blank"></div>
				<?php endfor; ?>
				<?php for ( $day = 1; $day <= $days_in_mo; $day++ ) : ?>
					<?php
					$cell_ymd = sprintf( '%s-%02d', $ym, $day );
					$is_today = ( $cell_ymd === $today_ymd );
					$day_evs  = $mdata['days'][ $day ] ?? array();
					?>
					<div class="se-month-cell<?php echo $is_today ? ' se-is-today' : ''; ?>">
						<div class="se-month-daynum"><?php echo esc_html( (string) $day ); ?></div>
						<?php foreach ( $day_evs as $event ) : ?>
							<?php
							$uid         = (string) ( $event['uid'] ?? '' );
							$ev_cats     = ( '' !== $uid && ! empty( $meta[ $uid ]['categories'] ) ) ? array_map( 'strtolower', (array) $meta[ $uid ]['categories'] ) : array();
							$ev_tags     = ( '' !== $uid && ! empty( $meta[ $uid ]['tags'] ) ) ? array_map( 'strtolower', (array) $meta[ $uid ]['tags'] ) : array();
							$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
							$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
							$ev_expand        = $is_expand && ! SE_Shortcode::is_event_direct_link( $event, $se_args );
							$ev_always        = $is_always && $ev_expand;
							$cal_actions      = $ev_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
							$cta_action       = $ev_expand ? SE_Shortcode::render_cta_action( $event ) : '';
							$flyer_html       = $ev_expand ? SE_Shortcode::render_drawer_flyer( $event ) : '';
							$show_drawer_desc = SE_Shortcode::should_render_drawer_desc( $event, $se_args, $ev_always );
							$has_details      = $show_drawer_desc
								|| ! empty( $event['location'] )
								|| '' !== $flyer_html
								|| '' !== $cta_action
								|| '' !== $cal_actions;
							?>
							<div class="se-month-ev<?php echo ( $ev_expand && $has_details ) ? ' se-is-expandable' : ''; ?>"
								data-se-item="1"
								data-se-search="<?php echo $search_attr; ?>"
								data-se-cal="<?php echo $cal_attr; ?>"
								data-se-cats="<?php echo esc_attr( wp_json_encode( array_values( $ev_cats ) ) ); ?>"
								data-se-tags="<?php echo esc_attr( wp_json_encode( array_values( $ev_tags ) ) ); ?>">
								<?php if ( $ev_expand && $has_details ) : ?>
									<?php if ( $ev_always ) : ?>
										<div class="se-month-ev-btn">
									<?php else : ?>
										<div role="button" tabindex="0" class="se-expand-trigger se-month-ev-btn" aria-expanded="false">
									<?php endif; ?>
										<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
											<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
										<?php endif; ?>
										<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
										<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
									<div class="se-drawer<?php echo $ev_always ? ' se-drawer-open' : ''; ?>"<?php echo $ev_always ? '' : ' hidden'; ?>>
										<?php echo $flyer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php if ( ! empty( $event['location'] ) ) : ?>
											<div class="se-drawer-loc">&#128205; <?php echo esc_html( $event['location'] ); ?></div>
										<?php endif; ?>
										<?php if ( $show_drawer_desc ) : ?>
											<div class="se-drawer-desc"><?php echo SE_Shortcode::format_description( $event['description'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
										<?php endif; ?>
										<?php echo $cta_action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
								<?php elseif ( $ev_expand ) : ?>
									<div class="se-month-ev-btn se-static-item">
										<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
											<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
										<?php endif; ?>
										<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
										<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
								<?php else : ?>
									<?php $ev_href = ! empty( $event['more_url'] ) ? $event['more_url'] : ( $event['url'] ?? '' ); ?>
									<?php if ( '' !== $ev_href ) : ?>
										<a class="se-month-ev-btn" href="<?php echo esc_url( $ev_href ); ?>" target="_blank" rel="noopener" style="display:block;text-decoration:none;">
											<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
												<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
											<?php endif; ?>
											<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
											<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</a>
									<?php else : ?>
										<div class="se-month-ev-btn">
											<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
												<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
											<?php endif; ?>
											<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
											<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</div>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endfor; ?>
			</div>
		</div>
	<?php endforeach; ?>

	<?php if ( ! empty( $se_args['view_all_url'] ) ) : ?>
		<div class="se-footer">
			<a class="se-view-all" href="<?php echo esc_url( $se_args['view_all_url'] ); ?>"><?php echo esc_html( $se_args['view_all_text'] ); ?> &rarr;</a>
		</div>
	<?php endif; ?>
</div>
