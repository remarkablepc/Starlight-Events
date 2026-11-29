<?php
/**
 * Custom Powerfields template for Starlight Events.
 *
 * @var array $se_events
 * @var array $se_args
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_expand = ( isset( $se_args['click_mode'] ) && 'expand' === $se_args['click_mode'] );
$tpl       = trim( (string) $se_args['template'] );
$is_def    = ( '' === $tpl );
if ( $is_def ) {
	$tpl = '<div class="se-list-item"><div class="se-body"><div class="se-date-line">{dates_grouped}</div><div class="se-title">{title}</div><div class="se-meta">{time}</div></div></div>';
}
?>
<div class="se-wrap se-layout-custom <?php echo esc_attr( $se_args['extra_class'] ); ?>">
	<div class="se-custom-list">
		<?php
		$se_last_ym = '';
		foreach ( $se_events as $event ) {
			echo SE_Shortcode::render_month_divider( $event, $se_args, $se_last_ym ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$cal_actions = $is_expand ? SE_Shortcode::render_calendar_actions( $event, $se_args ) : '';
			$has_details = ! empty( trim( (string) $event['description'] ) ) || '' !== $cal_actions;
			$can_expand  = ( $is_expand && $has_details );
			$search_attr = esc_attr( $event['title'] . ' ' . $event['location'] . ' ' . $event['dates_grouped'] );
			$cal_attr    = esc_attr( strtolower( (string) ( $event['source_badge'] ?? '' ) ) );
			echo '<div class="se-custom-item' . ( $can_expand ? ' se-is-expandable' : '' ) . '" data-se-item="1" data-se-search="' . $search_attr . '" data-se-cal="' . $cal_attr . '">';
			if ( $is_def && $can_expand ) {
				echo '<div role="button" tabindex="0" class="se-expand-trigger se-list-trigger" aria-expanded="false">';
				echo '<div class="se-body"><div class="se-date-line">' . esc_html( $event['dates_grouped'] ) . '</div><div class="se-title">' . esc_html( $event['title'] ) . '</div><div class="se-meta">' . esc_html( $event['time'] ) . '</div></div>';
				echo '<span class="se-chevron" aria-hidden="true"><svg class="se-chevron-svg" width="12" height="12" viewBox="0 0 12 12"><path d="M2.5 4.2L6 7.8L9.5 4.2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
				echo '</div>';
				echo '<div class="se-drawer" hidden>';
				if ( ! empty( trim( (string) $event['description'] ) ) ) {
					echo '<div class="se-drawer-desc">' . nl2br( esc_html( $event['description'] ) ) . '</div>';
				}
				echo $cal_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</div>';
			} else {
				echo SE_Query::render_powerfields( $tpl, $event, $se_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
		}
		?>
	</div>

	<?php if ( ! empty( $se_args['view_all_url'] ) ) : ?>
		<div class="se-footer">
			<a class="se-view-all" href="<?php echo esc_url( $se_args['view_all_url'] ); ?>"><?php echo esc_html( $se_args['view_all_text'] ); ?> &rarr;</a>
		</div>
	<?php endif; ?>
</div>
