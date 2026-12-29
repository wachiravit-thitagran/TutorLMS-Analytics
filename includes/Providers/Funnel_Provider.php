<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Providers;

class Funnel_Provider {

	public function get_progress_distribution( int $course_id = 0 ): array {
		global $wpdb;
		
		$where = "post_type = 'tutor_enrolled' AND post_status IN ('completed', 'processing', 'publish')";
		if ( $course_id > 0 ) {
			$where .= $wpdb->prepare( ' AND post_parent = %d', $course_id );
		}
		$enrolled = (array) $wpdb->get_results( "SELECT DISTINCT post_author AS user_id, post_parent AS course_id FROM {$wpdb->posts} WHERE {$where}", ARRAY_A );
		update_meta_cache( 'user', array_map( 'intval', array_column( $enrolled, 'user_id' ) ) );

		$bins = array(
			'0-20%'  => 0,
			'21-50%' => 0,
			'51-99%' => 0,
			'100%'   => 0,
		);

		foreach ( $enrolled as $row ) {
			$done = \TutorLMS_Analytics\Course_Data::progress( (int) $row['user_id'] )[ (int) $row['course_id'] ] ?? array();
			$pct  = ! empty( $done['total_lesson'] ) ? $done['completed_lesson'] / $done['total_lesson'] * 100 : 0;
			if ( $pct <= 20 ) {
				$bins['0-20%']++;
			} elseif ( $pct <= 50 ) {
				$bins['21-50%']++;
			} elseif ( $pct < 100 ) {
				$bins['51-99%']++;
			} else {
				$bins['100%']++;
			}
		}

		return $bins;
	}
}
