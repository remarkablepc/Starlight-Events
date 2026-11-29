<?php
/**
 * Image Card Grid template for Starlight Events.
 *
 * @var array $se_events
 * @var array $se_args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$is_expand = ( isset( $se_args['click_mode'] ) && 'expand' === $se_args['click_mode'] );
?>
<div class="se-wrap se-layout-grid <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-grid">
		<?php
		$se_last_ym = '';
		foreach ( $se_events as $event ) :
			echo SE_Shortcode::render_month_divider( $event, $se_args, $se_last_ym ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$cal_actions = $is_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
			$has_details = ! empty( trim( (string) $event['description'] ) ) || '' !== $cal_actions;
			$card_expand = ( $is_expand && $has_details );
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			?>
			<?php if ( $card_expand ) : ?>
				<div class="se-card se-is-expandable" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
			<?php else : ?>
				<a class="se-card" href="<?php echo esc_url( $event['url'] ); ?>" target="_blank" rel="noopener" data-se-item="1" data-se-search="<?php echo $search_attr; ?>" data-se-cal="<?php echo $cal_attr; ?>">
			<?php endif; ?>
				<?php
				$badge_html = $se_args['show_date'] ? '<span class="se-date-badge">' . wp_kses_post( $event['dates_grouped_html'] ?? esc_html( $event['dates_grouped'] ) ) . '</span>' : '';
				$media_html = SE_Shortcode::render_event_media( $event, $se_args, 'se-card-media', $badge_html );
				echo $media_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
				<div class="se-card-body">
					<?php if ( $se_args['show_date'] && '' === $media_html ) : ?>
						<div class="se-date-line"><?php echo esc_html( $event['dates_grouped'] ); ?></div>
					<?php endif; ?>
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
					<?php if ( $card_expand ) : ?>
						<div class="se-drawer" hidden>
							<?php if ( ! empty( trim( (string) $event['description'] ) ) ) : ?>
								<div class="se-drawer-desc"><?php echo nl2br( esc_html( $event['description'] ) ); ?></div>
							<?php endif; ?>
							<?php echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					<?php endif; ?>
				</div>
			<?php if ( $card_expand ) : ?>
				<div class="se-card-footer">
					<button type="button" class="se-btn-accent se-expand-trigger" aria-expanded="false">
						<?php esc_html_e( 'Details', 'starlight-events' ); ?>
						<svg class="se-chevron-svg" width="11" height="11" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				</div>
				</div>
			<?php else : ?>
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
