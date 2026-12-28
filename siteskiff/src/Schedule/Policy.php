<?php
namespace SiteSkiff\Schedule;
defined( 'ABSPATH' ) || exit;

final class Policy {
	/** First physical minute at or after a local slot. Deduplicate the repeated wall-clock hour. */
	public static function next( int $now, string $time, string $zone, int $weekday = 0, string $last = '' ): int {
		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time ) || $weekday < 0 || $weekday > 7 ) {
			throw new \InvalidArgumentException();
		}
		$tz = new \DateTimeZone( $zone );
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 12, 0 );
		for ( $i = 0; $i <= 8; ++$i ) {
			$day = $today->modify( "+$i days" );
			$date = $day->format( 'Y-m-d' );
			if ( $date === $last || ( $weekday && (int) $day->format( 'N' ) !== $weekday ) ) {
				continue;
			}
			$base = $day->getTimestamp();
			for ( $minute = -900; $minute <= 900; ++$minute ) {
				$stamp = $base + $minute * 60;
				$local = $day->setTimestamp( $stamp );
				if ( $local->format( 'Y-m-d' ) !== $date || $local->format( 'H:i' ) < $time ) {
					continue;
				}
				if ( $stamp > $now ) {
					return $stamp;
				}
				break;
			}
		}
		throw new \RuntimeException( 'schedule' );
	}

	/** Newest receipt in each recent calendar bucket, plus all pinned copies. */
	public static function keep( array $history, string $zone ): array {
		$tz = new \DateTimeZone( $zone );
		$keep = array();
		$buckets = array();
		foreach ( $history as $id => $record ) {
			$date = ( new \DateTimeImmutable( '@' . $record['at'] ) )->setTimezone( $tz );
			if ( $record['pinned'] ) {
				$keep[ $id ] = $record;
			}
			foreach ( array( 'Y-m-d' => 7, 'o-W' => 4, 'Y-m' => 3 ) as $format => $limit ) {
				$key = $date->format( $format );
				if ( ! isset( $buckets[ $format ][ $key ] ) && count( $buckets[ $format ] ?? array() ) < $limit ) {
					$buckets[ $format ][ $key ] = true;
					$keep[ $id ] = $record;
				}
			}
		}
		return $keep;
	}
}
