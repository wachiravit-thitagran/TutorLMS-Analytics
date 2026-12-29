<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Providers;

use TutorLMS_Analytics\Course_Data;

/**
 * Did learners know more after the lesson, and do the questions tell strong learners from weak ones?
 * Both use each learner's first attempt, because later attempts are made after seeing the answers.
 */
class Learning_Gain_Provider {

	private const MIN_ITEM_SAMPLE = 30; // Below this a correlation is mostly noise.

	/**
	 * Pre-test against post-test, topic by topic, for learners who took the pre-test first and then the post-test.
	 */
	public function get_learning_gain( int $course_id ): array {
		$topics = array();
		foreach ( Course_Data::contents( $course_id ) as $item ) {
			$kind = 'tutor_quiz' === $item['type'] ? Course_Data::quiz_kind( $item['title'] ) : '';
			if ( 'pre' === $kind || 'post' === $kind ) {
				$topics[ $item['topic_id'] ]['title']         = $item['topic'];
				$topics[ $item['topic_id'] ]['quiz'][ $kind ] = $item['id'];
			}
		}

		$rows = array();
		$all  = array();
		foreach ( $topics as $topic ) {
			if ( ! isset( $topic['quiz']['pre'], $topic['quiz']['post'] ) ) {
				continue;
			}
			$first = Course_Data::first_attempts( array_values( $topic['quiz'] ) );
			$pre   = $first[ $topic['quiz']['pre'] ] ?? array();
			$post  = $first[ $topic['quiz']['post'] ] ?? array();
			$pairs = array();
			$old   = 0;
			foreach ( array_intersect_key( $pre, $post ) as $user => $before ) {
				$after = $post[ $user ];
				if ( ! $before['current'] || ! $after['current'] ) {
					++$old;
				} elseif ( $after['attempt_id'] > $before['attempt_id'] ) {
					$pairs[] = array( $before['pct'], $after['pct'] );
				}
			}
			$all    = array_merge( $all, $pairs );
			$rows[] = array(
				'topic'       => $topic['title'],
				'old_version' => $old,
				'only_pre'    => count( array_diff_key( $pre, $post ) ),
			) + self::compare( $pairs );
		}
		return array( 'topics' => $rows, 'overall' => self::compare( $all ), 'min_group' => Course_Data::MIN_GROUP );
	}

	/**
	 * @param array<int,array{0:float,1:float}> $pairs Pre and post score of one learner, in percent.
	 */
	public static function compare( array $pairs ): array {
		$n = count( $pairs );
		if ( $n < Course_Data::MIN_GROUP ) {
			return array( 'n' => $n, 'hidden' => true );
		}
		$gains = array_map(
			static function ( array $pair ): float {
				return $pair[1] - $pair[0];
			},
			$pairs
		);
		$mean     = array_sum( $gains ) / $n;
		$variance = 0.0;
		$counts   = array( 'improved' => 0, 'same' => 0, 'declined' => 0 );
		foreach ( $gains as $gain ) {
			$variance += ( $gain - $mean ) ** 2;
			++$counts[ abs( $gain ) < 0.01 ? 'same' : ( $gain > 0 ? 'improved' : 'declined' ) ];
		}
		$margin = 1.96 * sqrt( $variance / ( $n - 1 ) / $n ); // Normal approximation of the 95% interval.
		return array(
			'n'        => $n,
			'hidden'   => false,
			'pre'      => round( array_sum( array_column( $pairs, 0 ) ) / $n, 1 ),
			'post'     => round( array_sum( array_column( $pairs, 1 ) ) / $n, 1 ),
			'gain'     => round( $mean, 1 ),
			'low'      => round( $mean - $margin, 1 ),
			'high'     => round( $mean + $margin, 1 ),
			// Learners with full marks before the lesson have no room to improve.
			'pre_full' => count( array_filter( $pairs, static function ( array $pair ): bool { return $pair[0] >= 99.99; } ) ),
		) + $counts;
	}

	/**
	 * Difficulty and discrimination of every question in the course's present tests.
	 */
	public function get_item_analysis( int $course_id ): array {
		global $wpdb;

		$quizzes = array();
		foreach ( Course_Data::contents( $course_id ) as $item ) {
			if ( 'tutor_quiz' === $item['type'] && 'survey' !== Course_Data::quiz_kind( $item['title'] ) ) {
				$quizzes[ $item['id'] ] = $item['title'];
			}
		}
		$attempts = array(); // attempt ID => marks earned.
		foreach ( Course_Data::first_attempts( array_keys( $quizzes ) ) as $by_user ) {
			foreach ( $by_user as $attempt ) {
				if ( $attempt['current'] ) {
					$attempts[ $attempt['attempt_id'] ] = $attempt['earned'];
				}
			}
		}
		if ( empty( $attempts ) ) {
			return array();
		}

		$rows  = $wpdb->get_results(
			"SELECT ans.quiz_attempt_id, ans.question_id, ans.quiz_id, ans.achieved_mark, q.question_title
			FROM {$wpdb->prefix}tutor_quiz_attempt_answers ans
			INNER JOIN {$wpdb->prefix}tutor_quiz_questions q ON q.question_id = ans.question_id
			WHERE ans.quiz_attempt_id IN (" . implode( ',', array_keys( $attempts ) ) . ')
			ORDER BY ans.quiz_id, q.question_order, q.question_id',
			ARRAY_A
		);
		$items = array();
		foreach ( (array) $rows as $row ) {
			$mark = (float) $row['achieved_mark'];
			$id   = (int) $row['question_id'];

			$items[ $id ]['title']    = wp_strip_all_tags( html_entity_decode( (string) $row['question_title'], ENT_QUOTES, 'UTF-8' ) );
			$items[ $id ]['quiz']     = $quizzes[ (int) $row['quiz_id'] ] ?? '';
			$items[ $id ]['item'][]   = $mark;
			$items[ $id ]['others'][] = $attempts[ (int) $row['quiz_attempt_id'] ] - $mark;
		}

		$result = array();
		foreach ( $items as $id => $item ) {
			$n        = count( $item['item'] );
			$correct  = count( array_filter( $item['item'], static function ( float $mark ): bool { return $mark > 0; } ) );
			$result[] = array(
				'question_id'  => $id,
				'title'        => $item['title'],
				'quiz_title'   => $item['quiz'],
				'n'            => $n,
				'correct_rate' => round( $correct / $n * 100, 1 ),
				'r'            => $n >= self::MIN_ITEM_SAMPLE ? self::correlation( $item['item'], $item['others'] ) : null,
				'enough'       => $n >= self::MIN_ITEM_SAMPLE,
			);
		}
		return $result;
	}

	/**
	 * Pearson correlation, or null when one side never varies (for example everybody was right).
	 *
	 * @param float[] $a
	 * @param float[] $b
	 */
	public static function correlation( array $a, array $b ): ?float {
		$mean_a = array_sum( $a ) / count( $a );
		$mean_b = array_sum( $b ) / count( $b );
		$cross  = 0.0;
		$sq_a   = 0.0;
		$sq_b   = 0.0;
		foreach ( $a as $i => $value ) {
			$cross += ( $value - $mean_a ) * ( $b[ $i ] - $mean_b );
			$sq_a  += ( $value - $mean_a ) ** 2;
			$sq_b  += ( $b[ $i ] - $mean_b ) ** 2;
		}
		return $sq_a > 1e-9 && $sq_b > 1e-9 ? round( $cross / sqrt( $sq_a * $sq_b ), 2 ) : null;
	}
}
