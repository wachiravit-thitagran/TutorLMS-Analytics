<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Providers;

use TutorLMS_Analytics\Course_Data;
use TutorLMS_Analytics\Sentiment;
use TutorLMS_Analytics\Tutor_Schema;

/**
 * Satisfaction survey built as a Tutor LMS quiz: average of each rating question, and the written answers.
 * Results are never tied to a learner's name.
 */
class Survey_Provider {

	/** User meta per written answer, so it goes away with the learner's account. The answer ID is appended. */
	public const SENTIMENT_KEY = '_tla_answer_sentiment_';
	public const ACTION_KEY    = '_tla_answer_action_';

	public const ACTION_TARGET = 75; // Percent of learners who state a concrete action.

	public function get_survey( int $course_id ): array {
		global $wpdb;

		$quiz_ids = array();
		foreach ( Course_Data::contents( $course_id ) as $item ) {
			if ( 'tutor_quiz' === $item['type'] && 'survey' === Course_Data::quiz_kind( $item['title'] ) ) {
				$quiz_ids[] = $item['id'];
			}
		}
		$attempts = array();
		$users    = array();
		foreach ( Course_Data::first_attempts( $quiz_ids ) as $by_user ) {
			$users += $by_user;
			if ( count( $by_user ) >= Course_Data::MIN_GROUP ) { // Each survey has to be large enough on its own.
				$attempts = array_merge( $attempts, array_column( $by_user, 'attempt_id' ) );
			}
		}
		$responses = count( $users );
		$base      = array( 'available' => ! empty( $quiz_ids ), 'responses' => $responses, 'min_group' => Course_Data::MIN_GROUP, 'target' => self::ACTION_TARGET );
		if ( empty( $attempts ) ) {
			return $base + array( 'hidden' => true, 'scales' => array(), 'open' => array(), 'answers' => array() );
		}

		$in_quizzes = implode( ',', $quiz_ids );
		$options    = array();
		foreach ( (array) $wpdb->get_results( "SELECT o.answer_id, o.answer_title FROM {$wpdb->prefix}tutor_quiz_question_answers o INNER JOIN {$wpdb->prefix}tutor_quiz_questions q ON q.question_id = o.belongs_question_id WHERE q.quiz_id IN ({$in_quizzes})", ARRAY_A ) as $row ) {
			$options[ (int) $row['answer_id'] ] = self::rating( (string) $row['answer_title'] );
		}
		$rows = $wpdb->get_results(
			"SELECT q.question_id, q.question_title, ans.given_answer
			FROM {$wpdb->prefix}tutor_quiz_questions q
			INNER JOIN {$wpdb->prefix}tutor_quiz_attempt_answers ans ON ans.question_id = q.question_id
			WHERE q.quiz_id IN ({$in_quizzes}) AND q.question_type IN ('single_choice', 'multiple_choice')
			AND ans.quiz_attempt_id IN (" . implode( ',', $attempts ) . ')
			ORDER BY q.quiz_id, q.question_order, q.question_id',
			ARRAY_A
		);
		$scales = array();
		foreach ( (array) $rows as $row ) {
			// Tutor LMS stores the chosen option's ID, serialized for multiple choice.
			$given  = trim( (string) $row['given_answer'] );
			$given  = is_serialized( $given ) ? @unserialize( $given, array( 'allowed_classes' => false ) ) : $given;
			$given  = is_array( $given ) ? reset( $given ) : $given;
			$rating = is_numeric( $given ) ? ( $options[ (int) $given ] ?? 0 ) : 0;
			if ( $rating > 0 ) {
				$scales[ (int) $row['question_id'] ]['title']     = wp_strip_all_tags( html_entity_decode( (string) $row['question_title'], ENT_QUOTES, 'UTF-8' ) );
				$scales[ (int) $row['question_id'] ]['ratings'][] = $rating;
			}
		}
		$everything = array();
		$questions  = array();
		foreach ( $scales as $scale ) {
			if ( count( $scale['ratings'] ) < Course_Data::MIN_GROUP ) {
				continue;
			}
			$questions[] = array( 'title' => $scale['title'] ) + self::summarise( $scale['ratings'] );
			$everything  = array_merge( $everything, $scale['ratings'] );
		}

		$answers = array_values( array_filter( $this->open_answers( $quiz_ids ), static function ( array $a ) use ( $attempts ): bool { return in_array( $a['attempt_id'], $attempts, true ); } ) );
		$written = array_count_values( array_column( $answers, 'question_id' ) ); // One answer per learner: first attempts only.
		$answers = array_values( array_filter( $answers, static function ( array $a ) use ( $written ): bool { return $written[ $a['question_id'] ] >= Course_Data::MIN_GROUP; } ) );
		$open    = array();
		foreach ( $answers as $answer ) {
			$id = $answer['question_id'];
			if ( ! isset( $open[ $id ] ) ) {
				$open[ $id ] = array( 'id' => $id, 'title' => $answer['question'], 'counts' => array( 'pos' => 0, 'neu' => 0, 'neg' => 0 ), 'pending' => 0, 'answered' => 0, 'coded' => 0, 'action' => 0 );
			}
			++$open[ $id ]['answered'];
			null === $answer['label'] ? ++$open[ $id ]['pending'] : ++$open[ $id ]['counts'][ $answer['label'] ];
			if ( null !== $answer['action'] ) {
				++$open[ $id ]['coded'];
				$open[ $id ]['action'] += $answer['action'];
			}
		}
		return $base + array(
			'hidden'  => false,
			'scales'  => $questions,
			'overall' => empty( $everything ) ? null : self::summarise( $everything ),
			'open'    => array_values( $open ),
			'answers' => array_map(
				static function ( array $a ): array {
					return array( 'id' => $a['id'], 'question_id' => $a['question_id'], 'text' => $a['text'], 'label' => $a['label'], 'action' => $a['action'] );
				},
				$answers
			),
		);
	}

	/** Leading 1-5 of an option such as "5 — มากที่สุด", or 0 when it is not a rating. */
	public static function rating( string $option ): int {
		$option = strtr( trim( wp_strip_all_tags( $option ) ), array( '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5' ) );
		return preg_match( '/^([1-5])(?![\d.])/', $option, $match ) ? (int) $match[1] : 0;
	}

	/**
	 * @param int[] $ratings
	 */
	public static function summarise( array $ratings ): array {
		$n        = count( $ratings );
		$mean     = array_sum( $ratings ) / $n;
		$variance = 0.0;
		$dist     = array_fill( 1, 5, 0 );
		foreach ( $ratings as $rating ) {
			$variance += ( $rating - $mean ) ** 2;
			++$dist[ $rating ];
		}
		$mean  = round( $mean, 2 );
		// Common Thai reading of a 5-point average: 4.51 and up is "highest", 3.51 and up is "high", and so on.
		$level = $mean > 4.5 ? 5 : ( $mean > 3.5 ? 4 : ( $mean > 2.5 ? 3 : ( $mean > 1.5 ? 2 : 1 ) ) );
		return array(
			'n'     => $n,
			'mean'  => $mean,
			'sd'    => $n > 1 ? round( sqrt( $variance / ( $n - 1 ) ), 2 ) : 0.0,
			'level' => $level,
			'top'   => round( ( $dist[4] + $dist[5] ) / $n * 100, 1 ),
			'dist'  => $dist,
		);
	}

	/**
	 * Written survey answers, cleaned of emails, links and long numbers, newest first.
	 *
	 * @param int[]|null $quiz_ids Null for the surveys of every course.
	 */
	public function open_answers( ?array $quiz_ids = null ): array {
		global $wpdb;

		if ( ! Tutor_Schema::has_quiz_tables() ) {
			return array();
		}
		if ( null === $quiz_ids ) {
			$quiz_ids = Course_Data::survey_ids();
		}
		if ( empty( $quiz_ids ) ) {
			return array();
		}

		$rows    = $wpdb->get_results(
			"SELECT ans.attempt_answer_id AS id, ans.quiz_attempt_id, ans.user_id, ans.question_id, ans.given_answer, q.question_title, s.meta_value AS sentiment, c.meta_value AS action
			FROM {$wpdb->prefix}tutor_quiz_attempt_answers ans
			INNER JOIN {$wpdb->prefix}tutor_quiz_questions q ON q.question_id = ans.question_id AND q.question_type IN ('open_ended', 'short_answer')
			LEFT JOIN {$wpdb->usermeta} s ON s.user_id = ans.user_id AND s.meta_key = CONCAT('" . self::SENTIMENT_KEY . "', ans.attempt_answer_id)
			LEFT JOIN {$wpdb->usermeta} c ON c.user_id = ans.user_id AND c.meta_key = CONCAT('" . self::ACTION_KEY . "', ans.attempt_answer_id)
			WHERE q.quiz_id IN (" . implode( ',', array_map( 'intval', $quiz_ids ) ) . ')
			ORDER BY q.quiz_id, q.question_order, q.question_id, ans.attempt_answer_id DESC',
			ARRAY_A
		);
		$answers = array();
		foreach ( (array) $rows as $row ) {
			$text = Sentiment::clean_text( (string) $row['given_answer'] );
			if ( '' !== $text ) {
				$answers[] = array(
					'id'          => (int) $row['id'],
					'attempt_id'  => (int) $row['quiz_attempt_id'],
					'user_id'     => (int) $row['user_id'],
					'question_id' => (int) $row['question_id'],
					'question'    => wp_strip_all_tags( html_entity_decode( (string) $row['question_title'], ENT_QUOTES, 'UTF-8' ) ),
					'text'        => $text,
					'label'       => Sentiment::stored_label( $row['sentiment'], $text ),
					'action'      => null === $row['action'] ? null : (int) $row['action'],
				);
			}
		}
		return $answers;
	}
}
