<?php
namespace SiteSkiff;

defined( 'ABSPATH' ) || exit;

/** Lightweight local status. Avoid enumerating themes, tables or remote files on overview. */
final class Dashboard {
	public static function read( JobController $jobs, Database\Controller $database, array $doctor ): array {
		$checks = HostChecks::inspect( $doctor );
		$job = null;
		$cloud = null;
		$events = array();
		$next = array();
		$issues = array();
		try {
			$job = $jobs->engine()->command( 'status' );
		} catch ( \Throwable ) {
			$issues[] = 'backup';
		}
		if ( Import\Controller::allowed() ) {
			try {
				$cloud = ( new Drive\Controller( $jobs ) )->overview();
			} catch ( \Throwable ) {
				$issues[] = 'drive';
			}
		}
		if ( Schedule\Runner::allowed() ) {
			$runner = new Schedule\Runner( $jobs, $database );
			foreach ( Schedule\Runner::KINDS as $kind ) {
				try {
					$state = $runner->status( $kind );
					if ( $state['enabled'] ) {
						$next[] = $state['next'];
						if ( $state['late'] || $state['missed'] || 'failed' === $state['result'] ) {
							$issues[] = 'schedules';
						}
					}
					foreach ( $state['history'] as $entry ) {
						$events[] = array( 'kind' => $kind, 'time' => $entry['at'], 'bytes' => $entry['bytes'] );
					}
				} catch ( \Throwable ) {
					$issues[] = 'schedules';
				}
			}
		}
		usort( $events, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
		$days = array();
		$today = current_datetime();
		for ( $i = 27; $i >= 0; $i-- ) {
			$days[ $today->modify( "-$i days" )->format( 'Y-m-d' ) ] = 0;
		}
		foreach ( $events as $event ) {
			$date = wp_date( 'Y-m-d', $event['time'] );
			if ( isset( $days[ $date ] ) ) {
				++$days[ $date ];
			}
		}
		return compact( 'job', 'cloud', 'events', 'next', 'issues', 'checks', 'days' );
	}
}
