<?php
defined( 'ABSPATH' ) || exit;
$fields = static function ( string $id = '' ) {
	echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'siteskiff_history' ) ) . '">';
	?>
	<input type="hidden" name="action" value="siteskiff_history">
	<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
	<?php
};
$url = admin_url( 'admin-post.php' );
?>
<details class="ss-portable" id="ss-history" <?php echo isset( $_GET['history'] ) ? 'open' : ''; ?>>
	<summary>Recovery history <small><?php echo (int) count( $history['points'] ); ?> file points</small></summary>
	<p>Save a ready file snapshot. Each point keeps its original selection. Missing files stay absent when rebuilding. Private history is unencrypted and kept until you remove it.</p>
	<?php if ( 'ready' === $job['phase'] && empty( $job['portable'] ) ) : ?>
		<form method="post" action="<?php echo esc_url( $url ); ?>">
			<?php $fields( $job['id'] ); ?>
			<input type="hidden" name="head" value="<?php echo esc_attr( $history['points'][0]['id'] ?? '' ); ?>">
			<label><input type="checkbox" name="base"> Start an independent base</label>
			<button name="op" value="add">Save point</button>
		</form>
	<?php else : ?>
		<p>Complete a File snapshot below and reload this page to add it manually.</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( $url ); ?>">
		<?php $fields(); ?>
		<label><input type="checkbox" name="auto" <?php checked( get_user_meta( $owner, 'siteskiff_history_auto', true ) ); ?>> Save each scheduled file export as a point</label>
		<?php if ( $isolated ) : ?>
			<label><input type="checkbox" name="drill" <?php checked( get_user_meta( $owner, 'siteskiff_drill', true ) ); ?>> Rebuild and verify latest point weekly</label>
			<label><input type="checkbox" name="guard" <?php checked( get_user_meta( $owner, 'siteskiff_update_guard', true ) ); ?>> Protect my plugin and theme updates. Stop updates if a complete component ZIP cannot be saved.</label>
		<?php endif; ?>
		<button name="op" value="settings">Save protection settings</button>
	</form>
	<?php if ( get_user_meta( $owner, 'siteskiff_history_failed', true ) ) : ?>
		<p role="alert">A scheduled point could not be saved. Check the separate local export.</p>
	<?php endif; ?>
	<?php if ( $history['drill'] ) : $drill = $history['drill']; ?>
		<p role="status"><?php echo esc_html( sprintf( 'Last drill · %s · %s · %d files · %d ms', wp_date( 'Y-m-d H:i', $drill['at'] ), $drill['ok'] ? 'Verified' : 'Failed', $drill['files'], $drill['ms'] ) ); ?></p>
	<?php endif; ?>
	<?php foreach ( $history['points'] as $point ) : ?>
		<form method="post" action="<?php echo esc_url( $url ); ?>">
			<?php $fields( $point['id'] ); ?>
			<strong><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $point['at'] ) . ' · ' . ( $point['parent'] ? 'Delta' : 'Base' ) . ' · ' . substr( $point['id'], 0, 8 ) ); ?></strong>
			<span><?php echo esc_html( size_format( $point['stored'] ) . ' stored · ' . size_format( $point['size'] ) . ' rebuilt · ' . $point['count'] . ' files' ); ?></span>
			<button name="op" value="download">Rebuild .ssk</button>
			<?php if ( $isolated ) : ?><button name="op" value="drill">Run drill</button><?php endif; ?>
			<?php if ( $point['protected'] ) : ?>
				<span>Required by another point</span>
			<?php else : ?>
				<label><input type="checkbox" name="confirm"> Confirm removal</label><button name="op" value="prune" class="ss-secondary">Remove</button>
			<?php endif; ?>
		</form>
	<?php endforeach; ?>
	<?php foreach ( $copies as $id => $copy ) : ?>
		<form method="post" action="<?php echo esc_url( $url ); ?>">
			<?php $fields( $id ); ?>
			<strong><?php echo esc_html( $copy['key'] . ' · ' . wp_date( 'Y-m-d H:i', $copy['at'] ) . ' · ' . $copy['phase'] ); ?></strong>
			<button name="op" value="component">Download previous version</button>
			<?php if ( 'installed' === $copy['phase'] && $isolated ) : ?>
				<button name="op" value="probe">Check home, REST and login</button>
			<?php elseif ( 'passed' === $copy['phase'] ) : ?>
				<label><input type="checkbox" name="confirm"> Confirm removal</label><button name="op" value="release">Remove</button>
			<?php endif; ?>
		</form>
	<?php endforeach; ?>
</details>
