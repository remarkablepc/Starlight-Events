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

$is_expand = ( isset( $se_args['click_mode'] ) && 'expand' === $se_args['click_mode'] );
$meta      = se_get_event_meta();

// Group events by Y-m and day-of-month.
$months = array();
foreach ( $se_events as $ev ) {
	$ts = ! empty( $ev['tstart'] ) ? (int) $ev['tstart'] : time();
	$ym = wp_date( 'Y-m', $ts );
	$d  = (int) wp_date( 'j', $ts );
	if ( ! isset( $months[ $ym ] ) ) {
		$months[ $ym ] = array(
			'label' => wp_date( 'F Y', $ts ),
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
		$today_ymd  = wp_date( 'Y-m-d' );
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
							$cal_actions = $is_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
							$has_details = ! empty( trim( (string) $event['description'] ) )
								|| ( ! empty( $event['location'] ) && empty( $se_args['show_location'] ) )
								|| '' !== $cal_actions;
							?>
							<div class="se-month-ev<?php echo ( $is_expand && $has_details ) ? ' se-is-expandable' : ''; ?>"
								data-se-item="1"
								data-se-search="<?php echo $search_attr; ?>"
								data-se-cal="<?php echo $cal_attr; ?>"
								data-se-cats="<?php echo esc_attr( wp_json_encode( array_values( $ev_cats ) ) ); ?>"
								data-se-tags="<?php echo esc_attr( wp_json_encode( array_values( $ev_tags ) ) ); ?>">
								<?php if ( $is_expand && $has_details ) : ?>
									<div role="button" tabindex="0" class="se-expand-trigger se-month-ev-btn" aria-expanded="false">
										<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
											<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
										<?php endif; ?>
										<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
									</div>
									<div class="se-drawer" hidden>
										<?php if ( ! empty( $event['location'] ) && empty( $se_args['show_location'] ) ) : ?>
											<div class="se-drawer-loc">&#128205; <?php echo esc_html( $event['location'] ); ?></div>
										<?php endif; ?>
										<?php if ( ! empty( $event['description'] ) ) : ?>
											<div class="se-drawer-desc"><?php echo wp_kses_post( wpautop( make_clickable( $event['description'] ) ) ); ?></div>
										<?php endif; ?>
										<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
								<?php else : ?>
									<?php $ev_href = ! empty( $event['more_url'] ) ? $event['more_url'] : ( $event['url'] ?? '' ); ?>
									<?php if ( '' !== $ev_href ) : ?>
										<a class="se-month-ev-btn" href="<?php echo esc_url( $ev_href ); ?>" target="_blank" rel="noopener" style="display:block;text-decoration:none;">
											<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
												<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
											<?php endif; ?>
											<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
										</a>
									<?php else : ?>
										<div class="se-month-ev-btn">
											<?php if ( ! empty( $se_args['show_time'] ) && ! empty( $event['time'] ) ) : ?>
												<span class="se-month-ev-time"><?php echo esc_html( $event['time'] ); ?></span>
											<?php endif; ?>
											<span class="se-month-ev-title"><?php echo esc_html( $event['title'] ); ?></span>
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
</div>
