<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Providers;

use TutorLMS_Analytics\Course_Data;
use TutorLMS_Analytics\Database;
use TutorLMS_Analytics\Tutor_Schema;

/**
 * Completion rate of learners grouped by device, time of day and first pre-test score.
 * Shows what goes together with finishing, not what causes it.
 */
class Completion_Factor_Provider {

	public const MIN_DAYS = 14; // Learners who enrolled later have not had a fair chance to finish.

	public function get_completion_factors( int $course_id ): array {
		global $wpdb;

		$enrolled  = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_author FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_status IN ('completed', 'processing', 'publish') AND post_parent = %d
					GROUP BY post_author HAVING MIN(post_date) <= %s",
					$course_id,
					gmdate( 'Y-m-d H:i:s', (int) strtotime( current_time( 'mysql' ) . ' -' . self::MIN_DAYS . ' days' ) )
				)
			)
		);
		$completed = array_flip(
			array_map(
				'intval',
				(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->comments} WHERE comment_type = 'course_completed' AND comment_approved IN ('approved', '1') AND comment_post_ID = %d", $course_id ) )
			)
		);

		$contents = Course_Data::contents( $course_id );
		$pre_quiz = 0;
		foreach ( $contents as $item ) {
			if ( 'tutor_quiz' === $item['type'] && 'pre' === Course_Data::quiz_kind( $item['title'] ) ) {
				$pre_quiz = $item['id'];
				break;
			}
		}

		$groups = array( 'device' => array(), 'time' => array(), 'pre' => array() ); // [factor][user ID] => group.
		$table  = Database::get_events_table_name();
		if ( Tutor_Schema::table_exists( $table ) ) {
			// Events recorded before 2.1 on a lesson or quiz page carry that page's ID as the course ID.
			$ids   = implode( ',', array_merge( array( $course_id ), array_column( $contents, 'id' ) ) );
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT user_id, device_type, HOUR(DATE_ADD(created_at, INTERVAL %d MINUTE)) AS hour, COUNT(*) AS events
					FROM {$table} WHERE user_id > 0 AND course_id IN ({$ids}) GROUP BY user_id, device_type, hour",
					(int) round( (float) get_option( 'gmt_offset', 0 ) * 60 )
				),
				ARRAY_A
			);
			$usage = array();
			foreach ( (array) $rows as $row ) {
				$user = (int) $row['user_id'];
				$hour = (int) $row['hour'];
				$time = $hour < 6 ? 'night' : ( $hour < 12 ? 'morning' : ( $hour < 18 ? 'afternoon' : 'evening' ) );

				$usage['device'][ $user ][ (string) $row['device_type'] ] = ( $usage['device'][ $user ][ (string) $row['device_type'] ] ?? 0 ) + (int) $row['events'];
				$usage['time'][ $user ][ $time ]                          = ( $usage['time'][ $user ][ $time ] ?? 0 ) + (int) $row['events'];
			}
			foreach ( $usage as $factor => $by_user ) {
				foreach ( $by_user as $user => $counts ) {
					arsort( $counts );
					$groups[ $factor ][ $user ] = (string) key( $counts ); // The one used most.
				}
			}
		}
		foreach ( Course_Data::first_attempts( $pre_quiz > 0 ? array( $pre_quiz ) : array() )[ $pre_quiz ] ?? array() as $user => $attempt ) {
			$groups['pre'][ $user ] = $attempt['pct'] >= 99.99 ? 'full' : ( $attempt['pct'] >= 80 ? 'high' : 'low' );
		}

		$labels = array(
			'device' => array( 'desktop' => __( 'คอมพิวเตอร์', 'tutorlms-analytics' ), 'mobile' => __( 'มือถือ', 'tutorlms-analytics' ), 'tablet' => __( 'แท็บเล็ต', 'tutorlms-analytics' ) ),
			'time'   => array( 'morning' => __( 'เช้า 06–12 น.', 'tutorlms-analytics' ), 'afternoon' => __( 'บ่าย 12–18 น.', 'tutorlms-analytics' ), 'evening' => __( 'ค่ำ 18–24 น.', 'tutorlms-analytics' ), 'night' => __( 'ดึก 00–06 น.', 'tutorlms-analytics' ) ),
			'pre'    => array( 'low' => __( 'ต่ำกว่า 80%', 'tutorlms-analytics' ), 'high' => __( '80–99%', 'tutorlms-analytics' ), 'full' => __( 'เต็ม 100%', 'tutorlms-analytics' ) ),
		);
		$titles = array( 'device' => __( 'อุปกรณ์ที่ใช้มากที่สุด', 'tutorlms-analytics' ), 'time' => __( 'ช่วงเวลาที่เรียนมากที่สุด', 'tutorlms-analytics' ), 'pre' => __( 'คะแนนก่อนเรียนบทแรก (ครั้งแรก)', 'tutorlms-analytics' ) );

		$factors = array();
		foreach ( $labels as $factor => $names ) {
			$rows  = array();
			$known = 0;
			foreach ( $names as $key => $name ) {
				$members = array_filter( $enrolled, static function ( int $user ) use ( $groups, $factor, $key ): bool { return ( $groups[ $factor ][ $user ] ?? '' ) === $key; } );
				$n       = count( $members );
				$known  += $n;
				if ( $n > 0 ) {
					$hidden = $n < Course_Data::MIN_GROUP;
					$rows[] = array( 'label' => $name, 'n' => $n, 'hidden' => $hidden, 'rate' => $hidden ? null : round( count( array_intersect_key( $completed, array_flip( $members ) ) ) / $n * 100, 1 ) );
				}
			}
			$factors[] = array( 'title' => $titles[ $factor ], 'groups' => $rows, 'unknown' => count( $enrolled ) - $known );
		}
		return array(
			'learners' => count( $enrolled ),
			'rate'     => count( $enrolled ) >= Course_Data::MIN_GROUP ? round( count( array_intersect_key( $completed, array_flip( $enrolled ) ) ) / count( $enrolled ) * 100, 1 ) : null,
			'min_days' => self::MIN_DAYS,
			'factors'  => $factors,
		);
	}
}
