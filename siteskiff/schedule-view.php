<?php
defined( 'ABSPATH' ) || exit;
$siteskiff_alerts = array_filter( $schedules, static fn( $siteskiff_s ) => $siteskiff_s['late'] || $siteskiff_s['missed'] || 'failed' === ( $siteskiff_s['result'] ?? '' ) );
?>
<details class="ss-portable" id="ss-schedules" <?php echo $siteskiff_alerts || 'schedule' === \SiteSkiff\AdminRequest::queryKey( 'updated' ) ? 'open' : ''; ?>>
	<summary><?php echo esc_html( \SiteSkiff\Language::text( 'Local schedules' ) ); ?> <small><?php echo esc_html( \SiteSkiff\Language::text( $siteskiff_alerts ? 'Needs attention' : 'WP-Cron' ) ); ?></small></summary>
	<p><?php echo esc_html( \SiteSkiff\Language::text( 'Keep the newest copy from each of 7 daily, 4 weekly and 3 monthly periods, plus pinned copies. Pruning runs after a verified replacement. Disabling a schedule keeps existing copies. Store private exports outside the served tree. System temp storage may be cleared by the host.' ) ); ?></p>
	<div class="ss-columns">
	<?php foreach ( $schedules as $siteskiff_kind => $siteskiff_s ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="siteskiff_schedule">
			<input type="hidden" name="kind" value="<?php echo esc_attr( $siteskiff_kind ); ?>">
			<?php wp_nonce_field( 'siteskiff_schedule', '_wpnonce', false ); ?>
			<b><?php echo esc_html( \SiteSkiff\Language::text( 'files' === $siteskiff_kind ? 'Plugins, themes and monthly uploads' : 'All eligible InnoDB tables' ) ); ?></b>
			<p><?php echo esc_html( \SiteSkiff\Language::text( ucfirst( $siteskiff_s['result'] ?? 'disabled' ) ) ); ?>
			<?php if ( $siteskiff_s['enabled'] ) : ?>
				· Next <?php echo esc_html( wp_date( 'Y-m-d H:i', $siteskiff_s['next'], new DateTimeZone( $siteskiff_s['zone'] ) ) . ' ' . $siteskiff_s['zone'] ); ?>
			<?php endif; ?></p>
			<?php if ( $siteskiff_s['late'] || $siteskiff_s['missed'] ) : ?>
				<p role="alert"><?php echo $siteskiff_s['missed'] ? 'Two or more slots have elapsed. Check WP-Cron.' : 'Late or missing cron event. Check the host and save again.'; ?></p>
			<?php endif; ?>
			<label><input type="checkbox" name="enabled" <?php checked( $siteskiff_s['enabled'] ); ?>><?php echo esc_html( \SiteSkiff\Language::text( 'Enable recurring backups' ) ); ?></label>
			<label><?php echo esc_html( \SiteSkiff\Language::text( 'Run' ) ); ?>
				<select name="day">
				<?php foreach ( array( 'Every day', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $siteskiff_i => $siteskiff_day ) : ?>
					<option value="<?php echo (int) $siteskiff_i; ?>" <?php selected( $siteskiff_s['day'], $siteskiff_i ); ?>><?php echo esc_html( \SiteSkiff\Language::text( $siteskiff_day ) ); ?></option>
				<?php endforeach; ?>
				</select>
				<input type="time" name="time" required value="<?php echo esc_attr( $siteskiff_s['time'] ); ?>">
			</label>
			<small><?php echo esc_html( wp_timezone_string() . ' · ' . wp_date( 'H:i' ) ); ?> <?php echo esc_html( \SiteSkiff\Language::text( 'site time' ) ); ?></small>
			<label><input type="checkbox" name="consent" value="1"> <?php echo esc_html( \SiteSkiff\Language::text( 'I approve unencrypted recurring copies in private local storage.' ) ); ?></label>
			<button type="submit" name="save"><?php echo esc_html( \SiteSkiff\Language::text( 'Save schedule' ) ); ?></button>
			<?php foreach ( $siteskiff_s['history'] as $siteskiff_id => $siteskiff_receipt ) : ?>
				<p><?php echo esc_html( wp_date( 'M j, Y H:i', $siteskiff_receipt['at'] ) . ' · ' . size_format( $siteskiff_receipt['bytes'] ) ); ?></p>
				<button type="submit" name="download" value="<?php echo esc_attr( $siteskiff_id ); ?>"><?php echo esc_html( \SiteSkiff\Language::text( 'Download' ) ); ?></button>
				<button type="submit" class="ss-secondary" name="pin" value="<?php echo esc_attr( $siteskiff_id ); ?>"><?php echo esc_html( \SiteSkiff\Language::text( $siteskiff_receipt['pinned'] ? 'Unpin' : 'Pin' ) ); ?></button>
			<?php endforeach; ?>
		</form>
	<?php endforeach; ?>
	</div>
</details>
