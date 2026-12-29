<?php
use SiteSkiff\{Catalog, Database, JobController, Portable};
if ( 'local' !== wp_get_environment_type() || 'ssk_source' !== DB_NAME || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'fixture_context' );
}
update_option( 'ssk_fixture_url', array( 'url' => home_url( '/sample/' ) ) );
$uploads = wp_upload_dir();
file_put_contents( $uploads['path'] . '/fixture.dat', random_bytes( 1500000 ) );
$catalog = new Catalog();
$jobs = new JobController( $catalog );
$plan = ( new Portable\Planner( $catalog, new Database\Controller( $jobs ) ) )->build( array( 'uploads' ) );
$engine = $jobs->engine();
$state = $engine->start( $plan['items'], array(), $plan['scope'] );
for ( $i = 0; $i < 80 && 'ready' !== $state['phase']; ++$i ) {
	$state = $engine->command( $state['paused'] ? 'resume' : 'tick', $state['id'], $state['revision'] );
	if ( ! empty( $state['error'] ) ) {
		throw new RuntimeException( 'capture_failed' );
	}
}
$engine->download( $state['id'], static function ( $fp, $length ) {
	$hash = hash_init( 'sha256' );
	if ( $length < 1500000 || hash_update_stream( $hash, $fp ) !== $length ) {
		throw new RuntimeException( 'incomplete' );
	}
	echo "Portable capture completed ($length bytes)\n";
} );
