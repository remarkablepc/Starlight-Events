<?php
/**
 * Flyer Pills template for Starlight Events.
 *
 * @var array $se_events
 * @var array $se_args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$is_expand = ( isset( $se_args['click_mode'] ) && 'expand' === $se_args['click_mode'] );
?>
<div class="se-wrap se-layout-pills <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-pills">
		<?php
		$se_last_ym = '';
		foreach ( $se_events as $event ) :
			echo SE_Shortcode::render_month_divider( $event, $se_args, $se_last_ym ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<?php
			$cal_actions = $is_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
			$has_details = ! empty( trim( (string) $event['description'] ) )
				|| ( ! empty( $event['location'] ) && empty( $se_args['show_location'] ) )
				|| '' !== $cal_actions;
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			?>
			<?php if ( $is_expand && $has_details ) : ?>
				<div class="se-pill-wrap se-is-expandable" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
					<div role="button" tabindex="0" class="se-pill-row se-expand-trigger" aria-expanded="false">
						<?php if ( $se_args['show_date'] ) : ?>
							<div class="se-pill-date"><span><?php echo wp_kses_post( $event['dates_grouped_html'] ?? esc_html( $event['dates_grouped'] ) ); ?></span></div>
						<?php endif; ?>
						<div class="se-pill-main">
							<?php echo SE_Shortcode::render_event_media( $event, $se_args, 'se-pill-thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<div class="se-pill-content">
								<div class="se-title"><?php echo esc_html( $event['title'] ); ?></div>
								<?php if ( $se_args['show_time'] || ( $se_args['show_location'] && ! empty( $event['location'] ) ) ) : ?>
									<div class="se-meta">
										<?php if ( $se_args['show_time'] && ! empty( $event['time'] ) ) : ?><span class="se-time"><?php echo esc_html( $event['time'] ); ?></span><?php endif; ?>
										<?php if ( $se_args['show_location'] && ! empty( $event['location'] ) ) : ?><span class="se-location"><?php echo esc_html( $event['location'] ); ?></span><?php endif; ?>
									</div>
								<?php endif; ?>
								<?php if ( $se_args['show_excerpt'] && ! empty( $event['excerpt'] ) ) : ?>
									<div class="se-excerpt"><?php echo esc_html( $event['excerpt'] ); ?></div>
								<?php endif; ?>
							</div>
							<span class="se-chevron" aria-hidden="true"><svg class="se-chevron-svg" width="12" height="12" viewBox="0 0 12 12"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
						</div>
					</div>
					<div class="se-drawer se-pill-drawer" hidden>
						<?php if ( ! empty( $event['location'] ) && ! $se_args['show_location'] ) : ?>
							<div class="se-drawer-loc"><strong><?php esc_html_e( 'Location:', 'starlight-events' ); ?></strong> <?php echo esc_html( $event['location'] ); ?></div>
						<?php endif; ?>
						<?php if ( ! empty( $event['description'] ) ) : ?>
							<div class="se-drawer-desc"><?php echo nl2br( esc_html( $event['description'] ) ); ?></div>
						<?php endif; ?>
						<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			<?php elseif ( $is_expand ) : ?>
				<div class="se-pill-row se-static-item" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
					<?php if ( $se_args['show_date'] ) : ?>
						<div class="se-pill-date"><span><?php echo wp_kses_post( $event['dates_grouped_html'] ?? esc_html( $event['dates_grouped'] ) ); ?></span></div>
					<?php endif; ?>
					<div class="se-pill-main">
						<?php echo SE_Shortcode::render_event_media( $event, $se_args, 'se-pill-thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="se-pill-content">
							<div class="se-title"><?php echo esc_html( $event['title'] ); ?></div>
							<?php if ( $se_args['show_time'] || ( $se_args['show_location'] && ! empty( $event['location'] ) ) ) : ?>
								<div class="se-meta">
									<?php if ( $se_args['show_time'] && ! empty( $event['time'] ) ) : ?><span class="se-time"><?php echo esc_html( $event['time'] ); ?></span><?php endif; ?>
									<?php if ( $se_args['show_location'] && ! empty( $event['location'] ) ) : ?><span class="se-location"><?php echo esc_html( $event['location'] ); ?></span><?php endif; ?>
								</div>
							<?php endif; ?>
							<?php if ( $se_args['show_excerpt'] && ! empty( $event['excerpt'] ) ) : ?>
								<div class="se-excerpt"><?php echo esc_html( $event['excerpt'] ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			<?php else : ?>
				<a class="se-pill-row" href="<?php echo esc_url( $event['url'] ); ?>" target="_blank" rel="noopener" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
					<?php if ( $se_args['show_date'] ) : ?>
						<div class="se-pill-date"><span><?php echo wp_kses_post( $event['dates_grouped_html'] ?? esc_html( $event['dates_grouped'] ) ); ?></span></div>
					<?php endif; ?>
					<div class="se-pill-main">
						<?php echo SE_Shortcode::render_event_media( $event, $se_args, 'se-pill-thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="se-pill-content">
							<div class="se-title"><?php echo esc_html( $event['title'] ); ?></div>
							<?php if ( $se_args['show_time'] || ( $se_args['show_location'] && ! empty( $event['location'] ) ) ) : ?>
								<div class="se-meta">
									<?php if ( $se_args['show_time'] && ! empty( $event['time'] ) ) : ?><span class="se-time"><?php echo esc_html( $event['time'] ); ?></span><?php endif; ?>
									<?php if ( $se_args['show_location'] && ! empty( $event['location'] ) ) : ?><span class="se-location"><?php echo esc_html( $event['location'] ); ?></span><?php endif; ?>
								</div>
							<?php endif; ?>
							<?php if ( $se_args['show_excerpt'] && ! empty( $event['excerpt'] ) ) : ?>
								<div class="se-excerpt"><?php echo esc_html( $event['excerpt'] ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				</a>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>

	<?php if ( ! empty( $se_args['view_all_url'] ) ) : ?>
		<div class="se-footer">
			<a class="se-view-all" href="<?php echo esc_url( $se_args['view_all_url'] ); ?>"><?php echo esc_html( $se_args['view_all_text'] ); ?> &rarr;</a>
		</div>
	<?php endif; ?>
</div>
