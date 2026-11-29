<?php
/**
 * Wide Media List template (rttn.church Style 2) for Starlight Events.
 *
 * @var array $se_events
 * @var array $se_args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$is_expand = ( isset( $se_args['click_mode'] ) && 'expand' === $se_args['click_mode'] );
?>
<div class="se-wrap se-layout-showcase <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-showcase-list">
		<?php
		$se_last_ym = '';
		foreach ( $se_events as $event ) :
			echo SE_Shortcode::render_month_divider( $event, $se_args, $se_last_ym ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<?php
			$cal_actions = $is_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
			$has_details = ! empty( trim( (string) $event['description'] ) ) || '' !== $cal_actions;
			$btn_label   = $se_args['more_text'] ?: __( 'Learn More', 'starlight-events' );
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			?>
			<div class="se-scard se-is-expandable" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
				<div class="se-scard-row">
					<?php echo SE_Shortcode::render_event_media( $event, $se_args, 'se-scard-media' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<div class="se-scard-body">
						<div class="se-scard-title"><?php echo esc_html( $event['title'] ); ?></div>
						<?php if ( $se_args['show_location'] && ! empty( $event['location'] ) ) : ?>
							<div class="se-scard-loc"><?php echo esc_html( $event['location'] ); ?></div>
						<?php endif; ?>
						<?php if ( $se_args['show_date'] || $se_args['show_time'] ) : ?>
							<div class="se-scard-datetime">
								<?php
								if ( $se_args['show_date'] && $se_args['show_time'] ) {
									echo esc_html( $event['occurrence_count'] > 1 ? $event['dates_grouped'] . ' • ' . $event['time'] : $event['weekday_date_time'] );
								} elseif ( $se_args['show_date'] ) {
									echo esc_html( $event['dates_grouped'] );
								} else {
									echo esc_html( $event['time'] );
								}
								?>
							</div>
						<?php endif; ?>
						<?php if ( $se_args['show_excerpt'] && ! empty( $event['excerpt'] ) ) : ?>
							<div class="se-excerpt"><?php echo esc_html( $event['excerpt'] ); ?></div>
						<?php endif; ?>
					</div>

					<?php if ( ( $is_expand && $has_details ) || ( ! $is_expand && ! empty( $event['url'] ) ) ) : ?>
						<div class="se-scard-action">
							<?php if ( $is_expand && $has_details ) : ?>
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

				<?php if ( $is_expand && $has_details ) : ?>
					<div class="se-drawer" hidden>
						<?php if ( ! empty( trim( (string) $event['description'] ) ) ) : ?>
							<div class="se-drawer-desc"><?php echo nl2br( esc_html( $event['description'] ) ); ?></div>
						<?php endif; ?>
						<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
