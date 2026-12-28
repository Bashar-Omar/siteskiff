<?php
use SiteSkiff\Schedule\Policy;
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/siteskiff/src/Schedule/Policy.php';
function verify_time( $ok ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Unexpected calendar result' );
	}
}
$zone = 'America/New_York';
$gap = Policy::next( strtotime( '2026-03-08 05:00 UTC' ), '02:30', $zone );
verify_time( $gap === strtotime( '2026-03-08 07:00 UTC' ) );
$fold = Policy::next( strtotime( '2026-11-01 04:00 UTC' ), '01:30', $zone );
verify_time( $fold === strtotime( '2026-11-01 05:30 UTC' ) );
verify_time( Policy::next( $fold, '01:30', $zone ) === strtotime( '2026-11-02 06:30 UTC' ) );
verify_time( Policy::next( strtotime( '2026-12-31 23:00 UTC' ), '02:00', 'Africa/Cairo', 5 ) === strtotime( '2027-01-01 00:00 UTC' ) );
$history = array();
for ( $i = 0; $i < 150; ++$i ) {
	$history[ $i ] = array( 'at' => strtotime( '2026-03-31 12:00 UTC' ) - 86400 * $i, 'pinned' => 145 === $i );
}
$kept = Policy::keep( $history, 'UTC' );
verify_time( count( $kept ) <= 15 && isset( $kept[0], $kept[6], $kept[31], $kept[59], $kept[145] ) && ! isset( $kept[120] ) );
echo "PASS DST gap, repeated hour, Friday rollover, protected daily/weekly/monthly copies\n";
