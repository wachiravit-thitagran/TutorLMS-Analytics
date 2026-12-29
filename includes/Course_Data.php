<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Course structure and learner progress as Tutor LMS 4 stores them (checked against 4.2.5):
 * course -> topics -> lessons and quizzes, and one `_tutor_completed_lesson_id_{lesson}` user
 * meta row per completed lesson.
 */
class Course_Data {

	/** Groups smaller than this are not broken down, so a result cannot point at one learner. */
	public const MIN_GROUP = 5;

	private const COMPLETED_KEY = '_tutor_completed_lesson_id_';

	/**
	 * Published lessons and quizzes in curriculum order.
	 *
	 * @return array<int,array{id:int,title:string,type:string,topic_id:int,topic:string}>
	 */
	public static function contents( int $course_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.ID AS id, c.post_title AS title, c.post_type AS type, t.ID AS topic_id, t.post_title AS topic
				FROM {$wpdb->posts} c
				INNER JOIN {$wpdb->posts} t ON t.ID = c.post_parent AND t.post_type = 'topics' AND t.post_status = 'publish'
				WHERE t.post_parent = %d AND c.post_type IN ('lesson', 'tutor_quiz') AND c.post_status = 'publish'
				ORDER BY t.menu_order, t.ID, c.menu_order, c.ID",
				$course_id
			),
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				return array( 'id' => (int) $row['id'], 'topic_id' => (int) $row['topic_id'] ) + $row;
			},
			(array) $rows
		);
	}

	/**
	 * What a quiz is for, from its title: 'pre', 'post', 'survey' or '' for any other quiz.
	 */
	public static function quiz_kind( string $title ): string {
		$pre  = (bool) preg_match( '/ก่อนเรียน|\bpre[\s-]?test/iu', $title );
		$post = (bool) preg_match( '/หลังเรียน|\bpost[\s-]?test/iu', $title );
		if ( $pre || $post ) {
			return $pre && $post ? '' : ( $pre ? 'pre' : 'post' );
		}
		return preg_match( '/แบบประเมิน|แบบสอบถาม|ความพึงพอใจ|\bsurvey\b/iu', $title ) ? 'survey' : '';
	}

	/** @return int[] Published satisfaction surveys of every course. */
	public static function survey_ids(): array {
		global $wpdb;
		$ids = array();
		foreach ( (array) $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'tutor_quiz' AND post_status = 'publish'", ARRAY_A ) as $quiz ) {
			if ( 'survey' === self::quiz_kind( (string) ( $quiz['post_title'] ?? '' ) ) ) {
				$ids[] = (int) $quiz['ID'];
			}
		}
		return $ids;
	}

	/**
	 * SQL condition that leaves surveys out of quiz scores: they have no right answers, so each one counts as 0%.
	 *
	 * @param string $column Column holding the quiz ID. Never user input.
	 */
	public static function graded_sql( string $column ): string {
		$ids = self::survey_ids();
		return empty( $ids ) ? '' : " AND {$column} NOT IN (" . implode( ',', $ids ) . ')';
	}

	/** Learners who completed a lesson. */
	public static function completed_count( int $lesson_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''", self::COMPLETED_KEY . $lesson_id ) );
	}

	/**
	 * Lessons completed per course, for one learner.
	 *
	 * @return array<int,array{completed_lesson:int,total_lesson:int}> Keyed by course ID.
	 */
	public static function progress( int $user_id ): array {
		global $wpdb;
		static $lessons = null;

		// Written by nothing in Tutor LMS 4.2.5, but honoured where another plugin or an older version left it.
		$legacy = get_user_meta( $user_id, '_tutor_course_progress', true );
		if ( is_array( $legacy ) ) {
			return $legacy;
		}

		if ( null === $lessons ) {
			$lessons = array();
			$rows    = $wpdb->get_results(
				"SELECT l.ID AS id, t.post_parent AS course_id FROM {$wpdb->posts} l
				INNER JOIN {$wpdb->posts} t ON t.ID = l.post_parent AND t.post_type = 'topics' AND t.post_status = 'publish'
				WHERE l.post_type = 'lesson' AND l.post_status = 'publish'",
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$lessons[ (int) $row['course_id'] ][] = (int) $row['id'];
			}
		}

		$progress = array();
		foreach ( $lessons as $course_id => $ids ) {
			$done = 0;
			foreach ( $ids as $id ) {
				$done += get_user_meta( $user_id, self::COMPLETED_KEY . $id, true ) ? 1 : 0;
			}
			if ( $done > 0 ) {
				$progress[ $course_id ] = array( 'completed_lesson' => $done, 'total_lesson' => count( $ids ) );
			}
		}
		return $progress;
	}

	/**
	 * Each learner's first finished attempt per quiz.
	 *
	 * `current` is false when the attempt holds questions the quiz no longer has. Those scores
	 * come from an older question set and must not be compared with the present one.
	 *
	 * @param int[] $quiz_ids
	 * @return array<int,array<int,array{attempt_id:int,pct:float,earned:float,current:bool}>> [quiz ID][user ID].
	 */
	public static function first_attempts( array $quiz_ids ): array {
		global $wpdb;

		if ( empty( $quiz_ids ) || ! Tutor_Schema::has_quiz_tables() ) {
			return array();
		}
		$in   = implode( ',', array_map( 'intval', $quiz_ids ) );
		// Answers are counted first: Tutor LMS has no index on quiz_attempt_id, so joining them row by row takes seconds.
		$rows = $wpdb->get_results(
			"SELECT a.attempt_id, a.quiz_id, a.user_id, a.earned_marks, a.total_marks, given.answered, given.live
			FROM {$wpdb->prefix}tutor_quiz_attempts a
			LEFT JOIN (
				SELECT ans.quiz_attempt_id, COUNT(*) AS answered, COUNT(q.question_id) AS live
				FROM {$wpdb->prefix}tutor_quiz_attempt_answers ans
				LEFT JOIN {$wpdb->prefix}tutor_quiz_questions q ON q.question_id = ans.question_id AND q.quiz_id = ans.quiz_id
				WHERE ans.quiz_id IN ({$in})
				GROUP BY ans.quiz_attempt_id
			) given ON given.quiz_attempt_id = a.attempt_id
			WHERE a.quiz_id IN ({$in}) AND a.user_id > 0 AND a.total_marks > 0 AND a.attempt_status IN ('attempt_ended', 'review_required')
			ORDER BY a.attempt_id",
			ARRAY_A
		);

		$first = array();
		foreach ( (array) $rows as $row ) {
			$quiz = (int) $row['quiz_id'];
			$user = (int) $row['user_id'];
			if ( ! isset( $first[ $quiz ][ $user ] ) ) {
				$first[ $quiz ][ $user ] = array(
					'attempt_id' => (int) $row['attempt_id'],
					'pct'        => (float) $row['earned_marks'] / (float) $row['total_marks'] * 100,
					'earned'     => (float) $row['earned_marks'],
					'current'    => (int) $row['answered'] > 0 && $row['answered'] === $row['live'],
				);
			}
		}
		return $first;
	}
}
