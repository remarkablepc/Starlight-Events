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
$click_mode = isset( $se_args['click_mode'] ) ? (string) $se_args['click_mode'] : 'expand';
$is_always  = ( 'always' === $click_mode );
$is_expand  = ( 'expand' === $click_mode || $is_always );
?>
<div class="se-wrap se-layout-pills <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-pills">
		<?php
		$se_last_ym = '';
		foreach ( $se_events as $event ) :
			echo SE_Shortcode::render_month_divider( $event, $se_args, $se_last_ym ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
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
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			?>
			<?php if ( $ev_expand && $has_details ) : ?>
				<div class="se-pill-wrap se-is-expandable" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
					<?php if ( $ev_always ) : ?>
						<div class="se-pill-row">
					<?php else : ?>
						<div role="button" tabindex="0" class="se-pill-row se-expand-trigger" aria-expanded="false">
					<?php endif; ?>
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
								<?php if ( SE_Shortcode::should_render_excerpt( $event, $se_args, $ev_always ) ) : ?>
									<div class="se-excerpt"><?php echo esc_html( $event['excerpt'] ); ?></div>
								<?php endif; ?>
								<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
							<?php if ( ! $ev_always ) : ?>
								<span class="se-chevron" aria-hidden="true"><svg class="se-chevron-svg" width="12" height="12" viewBox="0 0 12 12"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
							<?php endif; ?>
						</div>
					</div>
					<div class="se-drawer se-pill-drawer<?php echo $ev_always ? ' se-drawer-open' : ''; ?>"<?php echo $ev_always ? '' : ' hidden'; ?>>
						<?php echo $flyer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php if ( ! empty( $event['location'] ) && ! $se_args['show_location'] ) : ?>
							<div class="se-drawer-loc"><strong><?php esc_html_e( 'Location:', 'starlight-events' ); ?></strong> <?php echo esc_html( $event['location'] ); ?></div>
						<?php endif; ?>
						<?php if ( $show_drawer_desc ) : ?>
							<div class="se-drawer-desc"><?php echo SE_Shortcode::format_description( $event['description'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<?php endif; ?>
						<?php echo $cta_action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			<?php elseif ( $ev_expand ) : ?>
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
							<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
							<?php echo SE_Shortcode::render_instance_note( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
