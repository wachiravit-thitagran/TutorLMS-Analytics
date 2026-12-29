<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Providers;

use TutorLMS_Analytics\Course_Data;
use TutorLMS_Analytics\Database;
use TutorLMS_Analytics\Tutor_Schema;

/**
 * Which parts of each lesson video were really played. The tracker splits a video into
 * SEGMENTS equal parts and reports the ones that were playing, as "duration|0,1,2".
 */
class Video_Provider {

	public const EVENT    = 'video_progress';
	public const SEGMENTS = 20;

	/**
	 * @return array{duration:int,segments:int[]}|null Null when the value is not in the expected form.
	 */
	public static function parse( string $value ): ?array {
		if ( ! preg_match( '/^(\d{1,5})\|(\d{1,2}(?:,\d{1,2}){0,' . ( self::SEGMENTS - 1 ) . '})$/', $value, $match ) ) {
			return null;
		}
		$segments = array_values( array_unique( array_map( 'intval', explode( ',', $match[2] ) ) ) );
		return (int) $match[1] > 0 && max( $segments ) < self::SEGMENTS ? array( 'duration' => (int) $match[1], 'segments' => $segments ) : null;
	}

	public function get_video_stats( int $course_id ): array {
		global $wpdb;

		$table   = Database::get_events_table_name();
		$lessons = array();
		foreach ( Course_Data::contents( $course_id ) as $item ) {
			if ( 'lesson' === $item['type'] ) {
				$lessons[ $item['id'] ] = $item['title'];
			}
		}
		if ( empty( $lessons ) || ! Tutor_Schema::table_exists( $table ) ) {
			return array();
		}

		// ponytail: merges segments in PHP; store one row per learner and lesson past a few hundred thousand events.
		$rows    = $wpdb->get_results(
			"SELECT DISTINCT lesson_id, user_id, event_value FROM {$table} WHERE event_type = '" . self::EVENT . "' AND user_id > 0 AND lesson_id IN (" . implode( ',', array_keys( $lessons ) ) . ')',
			ARRAY_A
		);
		$watched = array();
		$length  = array();
		foreach ( (array) $rows as $row ) {
			$event = self::parse( (string) $row['event_value'] );
			if ( null !== $event ) {
				$lesson = (int) $row['lesson_id'];
				$user   = (int) $row['user_id'];

				$length[ $lesson ]           = $event['duration'];
				$watched[ $lesson ][ $user ] = ( $watched[ $lesson ][ $user ] ?? array() ) + array_flip( $event['segments'] );
			}
		}

		$stats = array();
		foreach ( $lessons as $id => $title ) {
			$viewers = count( $watched[ $id ] ?? array() );
			$row     = array( 'title' => $title, 'viewers' => $viewers, 'hidden' => $viewers < Course_Data::MIN_GROUP );
			if ( ! $row['hidden'] ) {
				$curve    = array_fill( 0, self::SEGMENTS, 0 );
				$total    = 0;
				$finished = 0;
				foreach ( $watched[ $id ] as $segments ) {
					$total    += count( $segments );
					$finished += count( $segments ) >= self::SEGMENTS * 0.9 ? 1 : 0;
					foreach ( array_keys( $segments ) as $segment ) {
						++$curve[ $segment ];
					}
				}
				$drop_at = 0;
				$drop    = 0;
				for ( $i = 1; $i < self::SEGMENTS; $i++ ) {
					if ( $curve[ $i - 1 ] - $curve[ $i ] > $drop ) {
						$drop    = $curve[ $i - 1 ] - $curve[ $i ];
						$drop_at = $i;
					}
				}
				$row += array(
					'duration'     => $length[ $id ],
					'avg_watched'  => round( $total / $viewers / self::SEGMENTS * 100, 1 ),
					'finished_pct' => round( $finished / $viewers * 100, 1 ),
					'curve'        => array_map( static function ( int $count ) use ( $viewers ): float { return round( $count / $viewers * 100, 1 ); }, $curve ),
					'drop_at'      => $drop > 0 ? (int) round( $length[ $id ] * $drop_at / self::SEGMENTS ) : null,
					'drop_pct'     => round( $drop / $viewers * 100, 1 ),
				);
			}
			$stats[] = $row;
		}
		return $stats;
	}
}
