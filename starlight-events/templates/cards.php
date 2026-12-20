<?php
/**
 * Event Cards Carousel template (rttn.church Style 1) for Starlight Events.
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
?>
<div class="se-wrap se-layout-cards <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-cards-track">
		<?php foreach ( $se_events as $event ) : ?>
			<?php
			$ev_expand        = $is_expand && ! SE_Shortcode::is_event_direct_link( $event, $se_args );
			$ev_always        = $is_always && $ev_expand;
			$cal_actions      = $ev_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
			$cta_action       = $ev_expand ? SE_Shortcode::render_cta_action( $event ) : '';
			$flyer_html       = $ev_expand ? SE_Shortcode::render_drawer_flyer( $event ) : '';
			$show_drawer_desc = SE_Shortcode::should_render_drawer_desc( $event, $se_args, $ev_always );
			$has_details      = $show_drawer_desc
				|| ( ! empty( $event['location'] ) && empty( $se_args['show_location'] ) )
				|| '' !== $flyer_html
				|| '' !== $cta_action
				|| '' !== $cal_actions;
			$btn_label   = ! empty( $event['more_label'] ) ? $event['more_label'] : ( $se_args['more_text'] ?: __( 'Learn More', 'starlight-events' ) );
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			?>
			<div class="se-rcard se-is-expandable" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
				<?php
				$date_badge = '';
				if ( $se_args['show_date'] ) {
					if ( ! empty( $event['occurrence_count'] ) && (int) $event['occurrence_count'] > 1 ) {
						$date_badge = '<div class="se-rcard-date-sq se-rcard-date-multi">' . esc_html( $event['dates_grouped'] ) . '</div>';
					} else {
						$date_badge = '<div class="se-rcard-date-sq"><span class="se-rcard-m">' . esc_html( $event['month_abbr'] ) . '</span><span class="se-rcard-d">' . esc_html( $event['day_num'] ) . '</span></div>';
					}
				}
				$media_html = SE_Shortcode::render_event_media( $event, $se_args, 'se-rcard-media', $date_badge );
				echo $media_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>

				<div class="se-rcard-body">
					<?php if ( $se_args['show_date'] && '' === $media_html ) : ?>
						<div class="se-date-line"><?php echo esc_html( $event['dates_grouped'] ); ?></div>
					<?php endif; ?>

					<div class="se-rcard-title"><?php echo esc_html( $event['title'] ); ?></div>

					<?php if ( $se_args['show_location'] && ! empty( $event['location'] ) ) : ?>
						<div class="se-rcard-pill-wrap">
							<span class="se-rcard-pill"><?php echo esc_html( $event['location'] ); ?></span>
						</div>
					<?php endif; ?>

					<?php if ( SE_Shortcode::should_render_excerpt( $event, $se_args, $ev_always ) ) : ?>
						<div class="se-rcard-desc"><?php echo esc_html( $event['excerpt'] ); ?></div>
					<?php endif; ?>

					<?php if ( $se_args['show_time'] && ! empty( $event['time'] ) ) : ?>
						<div class="se-rcard-time">
							<span class="se-clock-ico" aria-hidden="true">&#128339;</span>
							<span><?php echo esc_html( $event['time'] ); ?></span>
						</div>
					<?php endif; ?>
					<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<?php if ( $ev_expand && $has_details ) : ?>
						<div class="se-drawer se-rcard-drawer<?php echo $ev_always ? ' se-drawer-open' : ''; ?>"<?php echo $ev_always ? '' : ' hidden'; ?>>
							<?php echo $flyer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php if ( ! empty( $event['location'] ) && empty( $se_args['show_location'] ) ) : ?>
								<div class="se-drawer-loc"><strong><?php esc_html_e( 'Location:', 'starlight-events' ); ?></strong> <?php echo esc_html( $event['location'] ); ?></div>
							<?php endif; ?>
							<?php if ( $show_drawer_desc ) : ?>
								<div class="se-drawer-desc"><?php echo SE_Shortcode::format_description( $event['description'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<?php endif; ?>
							<?php echo $cta_action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( ( $ev_expand && ! $ev_always && $has_details ) || ( ! $ev_expand && ! empty( $event['url'] ) ) ) : ?>
					<div class="se-rcard-footer">
						<?php if ( $ev_expand && ! $ev_always && $has_details ) : ?>
							<button type="button" class="se-btn-accent se-expand-trigger" aria-expanded="false">
								<?php esc_html_e( 'Details', 'starlight-events' ); ?>
								<svg class="se-chevron-svg" width="11" height="11" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
						<?php elseif ( ! empty( $event['url'] ) ) : ?>
							<a class="se-btn-accent" href="<?php echo esc_url( $event['url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $btn_label ); ?>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( ! empty( $se_args['view_all_url'] ) ) : ?>
		<div class="se-footer">
			<a class="se-view-all" href="<?php echo esc_url( $se_args['view_all_url'] ); ?>"><?php echo esc_html( $se_args['view_all_text'] ); ?> &rarr;</a>
		</div>
	<?php endif; ?>
</div>
