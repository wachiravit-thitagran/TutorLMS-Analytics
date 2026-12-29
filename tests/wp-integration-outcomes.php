<?php
/**
 * Learning outcomes, survey, video, completion factors and weekly report against a real database.
 * Needs Tutor LMS active for its quiz tables. Run with: wp eval-file tests/wp-integration-outcomes.php
 */
use TutorLMS_Analytics\Analytics_Service;
use TutorLMS_Analytics\Database;
use TutorLMS_Analytics\Date_Range;
use TutorLMS_Analytics\Sentiment;
use TutorLMS_Analytics\Stats_Cache;
use TutorLMS_Analytics\Weekly_Report;

if ( ! defined( 'ABSPATH' ) ) {
	echo "This script must run inside WordPress.\n";
	exit( 1 );
}

global $wpdb;
$check = static function ( $expected, $actual, string $what ): void {
	if ( $expected !== $actual ) {
		echo "FAIL: {$what}\n  expected " . wp_json_encode( $expected ) . "\n  actual   " . wp_json_encode( $actual, JSON_UNESCAPED_UNICODE ) . "\n";
		exit( 1 );
	}
	echo "ok: {$what}\n";
};
$post = static function ( string $type, string $title, int $parent = 0, int $order = 0, array $more = array() ): int {
	return (int) wp_insert_post( array( 'post_type' => $type, 'post_title' => $title, 'post_parent' => $parent, 'menu_order' => $order, 'post_status' => 'publish' ) + $more );
};
$question = static function ( int $quiz, string $title, string $type, array $options = array() ) use ( $wpdb ): array {
	$wpdb->insert( $wpdb->prefix . 'tutor_quiz_questions', array( 'quiz_id' => $quiz, 'question_title' => $title, 'question_type' => $type, 'question_mark' => 1 ) );
	$id  = (int) $wpdb->insert_id;
	$ids = array();
	foreach ( $options as $option ) {
		$wpdb->insert( $wpdb->prefix . 'tutor_quiz_question_answers', array( 'belongs_question_id' => $id, 'belongs_question_type' => $type, 'answer_title' => $option ) );
		$ids[] = (int) $wpdb->insert_id;
	}
	return array( $id, $ids );
};
// $answers: question ID => array( given answer, mark ).
$attempt = static function ( int $quiz, int $user, int $course, array $answers ) use ( $wpdb ): int {
	$wpdb->insert( $wpdb->prefix . 'tutor_quiz_attempts', array( 'course_id' => $course, 'quiz_id' => $quiz, 'user_id' => $user, 'total_questions' => count( $answers ), 'total_marks' => count( $answers ), 'earned_marks' => array_sum( array_column( $answers, 1 ) ), 'attempt_info' => '', 'attempt_status' => 'attempt_ended', 'attempt_started_at' => current_time( 'mysql' ), 'attempt_ended_at' => current_time( 'mysql' ) ) );
	$id = (int) $wpdb->insert_id;
	foreach ( $answers as $question => $answer ) {
		$wpdb->insert( $wpdb->prefix . 'tutor_quiz_attempt_answers', array( 'user_id' => $user, 'quiz_id' => $quiz, 'question_id' => $question, 'quiz_attempt_id' => $id, 'given_answer' => $answer[0], 'question_mark' => 1, 'achieved_mark' => $answer[1], 'is_correct' => $answer[1] ) );
		$check_error = $wpdb->last_error;
		if ( '' !== $check_error ) {
			echo "FAIL: seed: {$check_error}\n";
			exit( 1 );
		}
	}
	return $id;
};

update_option( 'gmt_offset', 7 );
$course = $post( 'courses', 'Outcomes course' );
$topic  = $post( 'topics', 'บทที่ 1', $course, 1 );
$lesson = $post( 'lesson', 'บทเรียนที่ 1', $topic, 2 );
$pre    = $post( 'tutor_quiz', 'แบบทดสอบก่อนเรียน', $topic, 1 );
$after  = $post( 'tutor_quiz', 'แบบทดสอบหลังเรียน', $topic, 3 );
$survey = $post( 'tutor_quiz', 'แบบประเมินความพึงพอใจ', $topic, 4 );
list( $pre_a )  = $question( $pre, 'ก่อน 1', 'single_choice' );
list( $pre_b )  = $question( $pre, 'ก่อน 2', 'single_choice' );
list( $post_a ) = $question( $after, 'หลัง <b>1</b>', 'single_choice' );
list( $post_b ) = $question( $after, 'หลัง 2', 'single_choice' );
list( $scale, $options ) = $question( $survey, 'เนื้อหาเข้าใจง่าย', 'single_choice', array( '5 — มากที่สุด', '4 — มาก', '1 — น้อยที่สุด' ) );
list( $open ) = $question( $survey, 'จะทำอะไรต่างไปจากเดิม', 'open_ended' );

$users = array();
$table = Database::get_events_table_name();
for ( $i = 0; $i < 7; $i++ ) {
	$user    = (int) wp_insert_user( array( 'user_login' => 'outcome_' . $i . '_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'user_email' => 'outcome' . $i . '_' . wp_generate_password( 6, false ) . '@example.test', 'display_name' => 'SECRET LEARNER ' . $i ) );
	$users[] = $user;
	$post( 'tutor_enrolled', 'Enrolment', $course, 0, array( 'post_author' => $user, 'post_status' => 'completed', 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	// 0-5 take the present tests, 6 took an older pre-test whose question is gone.
	$attempt( $pre, $user, $course, 6 === $i ? array( 999999 => array( '1', 1 ) ) : array( $pre_a => array( '1', 1 ), $pre_b => array( '1', 0 ) ) );
	$attempt( $after, $user, $course, array( $post_a => array( '1', 1 ), $post_b => array( '1', $i < 3 ? 1 : 0 ) ) );
	if ( 0 === $i ) {
		$attempt( $after, $user, $course, array( $post_a => array( '1', 0 ), $post_b => array( '1', 0 ) ) ); // A later attempt never counts.
	}
	$attempt( $survey, $user, $course, array( $scale => array( (string) $options[ $i < 5 ? 0 : 1 ], 0 ), $open => array( "จะตั้งใจเรียน <script>x</script> outcome@example.test {$i}", 0 ) ) );
	$wpdb->insert( $table, array( 'user_id' => $user, 'course_id' => $course, 'lesson_id' => $lesson, 'event_type' => 'video_progress', 'event_value' => $i < 5 ? '100|' . implode( ',', range( 0, 19 ) ) : '100|0,1,2', 'device_type' => $i < 5 ? 'mobile' : 'desktop', 'created_at' => '2026-01-05 18:00:00' ) );
	if ( $i < 4 ) {
		update_user_meta( $user, '_tutor_completed_lesson_id_' . $lesson, time() );
		wp_insert_comment( array( 'comment_post_ID' => $course, 'user_id' => $user, 'comment_type' => 'course_completed', 'comment_approved' => 'approved' ) );
	}
}
Stats_Cache::flush();
$service = new Analytics_Service();
$range   = Date_Range::last_days( 30 );
$wpdb->last_error = '';

$outcomes = $service->get_section( 'outcomes', $course, $range );
$gain     = $outcomes['gain']['topics'][0];
$check( array( 6, 50.0, 75.0, 25.0, 1 ), array( $gain['n'], $gain['pre'], $gain['post'], $gain['gain'], $gain['old_version'] ), 'learning gain uses first attempts of the present tests' );
$factors = $outcomes['factors'];
$check( array( 7, 57.1 ), array( $factors['learners'], $factors['rate'] ), 'completion rate' );
$check( array( array( 'label' => 'คอมพิวเตอร์', 'n' => 2, 'hidden' => true, 'rate' => null ), array( 'label' => 'มือถือ', 'n' => 5, 'hidden' => false, 'rate' => 80.0 ) ), $factors['factors'][0]['groups'], 'device groups, small one hidden' );
$check( 'ดึก 00–06 น.', $factors['factors'][1]['groups'][0]['label'], '18:00 GMT is 01:00 in Thailand' );

$content = $service->get_section( 'content', $course, $range );
$check( array( 7, 75.7, 71.4, 15 ), array( $content['videos'][0]['viewers'], $content['videos'][0]['avg_watched'], $content['videos'][0]['finished_pct'], $content['videos'][0]['drop_at'] ), 'video retention' );
$check( 42.9, (float) $content['content_gaps']['highest_dropoff_lessons'][0]['drop_pct'], 'lesson drop-off reads completed lessons' );

$assessment = $service->get_section( 'assessment', $course, $range );
$titles     = array_column( $assessment['items'], 'title' );
sort( $titles );
$check( array( 'ก่อน 1', 'ก่อน 2', 'หลัง 1', 'หลัง 2' ), $titles, 'item analysis leaves the survey out' );
$check( false, $assessment['items'][0]['enough'], 'discrimination needs 30 learners' );
$diagnostics = wp_json_encode( $assessment, JSON_UNESCAPED_UNICODE );
$check( false, strpos( $diagnostics, 'จะตั้งใจเรียน' ) || strpos( $diagnostics, 'เนื้อหาเข้าใจง่าย' ), 'survey questions and what learners typed stay out of the test results' );
// 15 graded attempts: seven pre (six at 50%, one at 100%), eight post (three at 100%, four at 50%, one at 0%).
$performance = ( new TutorLMS_Analytics\Providers\Quiz_Provider() )->get_quiz_performance( $course );
$check( 60.0, $performance['avg_score'], 'average score leaves the survey out' );
$check( true, count( $service->get_section( 'learners', $course, $range ) ) > 0, 'learners section builds' );

$data = $service->get_section( 'survey', $course, $range );
$check( array( 7, 4.71, 5 ), array( $data['responses'], $data['scales'][0]['mean'], $data['scales'][0]['level'] ), 'survey ratings' );
$check( array( 7, 7 ), array( count( $data['answers'] ), $data['open'][0]['pending'] ), 'survey answers' );
$json = wp_json_encode( array( $data, $outcomes ), JSON_UNESCAPED_UNICODE );
$check( false, strpos( $json, 'SECRET LEARNER' ) || strpos( $json, '@example.test' ) || strpos( $json, '<script' ), 'no names, emails or markup in the results' );

// A second survey with too few learners stays hidden, and a stored object is never created.
$small = $post( 'tutor_quiz', 'แบบสอบถามเพิ่มเติม', $topic, 5 );
list( $small_open ) = $question( $small, 'คำถามกลุ่มเล็ก', 'open_ended' );
$attempt( $small, $users[0], $course, array( $small_open => array( 'คำตอบกลุ่มเล็ก', 0 ) ) );
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}tutor_quiz_attempt_answers SET given_answer = %s WHERE question_id = %d AND user_id = %d", 'O:8:"stdClass":0:{}', $scale, $users[6] ) );
Stats_Cache::flush();
$data = $service->get_section( 'survey', $course, $range );
$check( array( 7, 6, false ), array( $data['responses'], $data['scales'][0]['n'], strpos( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ), 'กลุ่มเล็ก' ) ), 'small survey hidden, broken answer skipped' );

// Marking an answer.
do_action( 'rest_api_init', rest_get_server() );
$answer = $data['answers'][0]['id'];
$mark   = static function ( int $id, string $value ): int {
	$request = new WP_REST_Request( 'POST', '/tutor-analytics/v1/survey-action' );
	$request->set_body_params( array( 'answer_id' => $id, 'value' => $value ) );
	return rest_do_request( $request )->get_status();
};
wp_set_current_user( $users[0] );
$check( 403, $mark( $answer, '1' ), 'a learner cannot mark answers' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$check( 200, $mark( $answer, '1' ), 'an administrator can' );
$check( 400, $mark( $answer, '2' ), 'only 0, 1 or empty' );
$scale_answer = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attempt_answer_id FROM {$wpdb->prefix}tutor_quiz_attempt_answers WHERE question_id = %d LIMIT 1", $scale ) );
$check( 403, $mark( $scale_answer, '1' ), 'a rating is not a written answer' );
$data = $service->get_section( 'survey', $course, $range );
$check( array( 1, 1 ), array( $data['open'][0]['coded'], $data['open'][0]['action'] ), 'the mark shows up' );

// Written answers go through the sentiment API as cleaned text only.
$sent = array();
$api  = static function ( $value, array $args ) use ( &$sent ) {
	$sent[] = $args['body'];
	return array( 'headers' => array(), 'body' => '{"label":"pos","score":0.9}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $api, 10, 2 );
update_option( Sentiment::OPTION, array( 'base_url' => 'https://sentiment.example.test', 'api_key' => 'test-key' ) );
( new Sentiment() )->run();
$open_result = $service->get_section( 'survey', $course, $range )['open'][0];
$check( array( true, 0 ), array( $open_result['counts']['pos'] >= 7, $open_result['pending'] ), 'written answers are analysed' );
$check( false, strpos( implode( '', $sent ), 'example.test' ), 'no email address is sent to the API' );
$before = count( $sent );
( new Sentiment() )->run();
$check( $before, count( $sent ), 'an analysed answer is not sent again' );
delete_option( Sentiment::OPTION );
remove_filter( 'pre_http_request', $api, 10 );

// Video events are validated.
$track = static function ( string $value ) use ( $course, $lesson ): int {
	$request = new WP_REST_Request( 'POST', '/tutor-analytics/v1/track' );
	$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( array( 'event_type' => 'video_progress', 'event_value' => $value, 'course_id' => $course, 'lesson_id' => $lesson ) ) );
	return rest_do_request( $request )->get_status();
};
$check( 400, $track( '100|99' ), 'a malformed video event is refused' );
$check( true, $track( '100|1,2' ) < 300, 'a valid video event is stored' );

// Weekly report: nothing goes out until it is turned on.
$mails = array();
add_filter( 'pre_wp_mail', static function ( $value, array $mail ) use ( &$mails ) { $mails[] = $mail; return true; }, 10, 2 );
remove_all_actions( Weekly_Report::CRON_HOOK ); // The plugin already registered its own instance.
$report = new Weekly_Report();
delete_option( Weekly_Report::OPTION );
$report->register();
$report->send();
$check( array( 0, false ), array( count( $mails ), wp_next_scheduled( Weekly_Report::CRON_HOOK ) ), 'weekly report is off by default' );
$check( array( 'enabled' => false, 'recipients' => array() ), $report->sanitize( array( 'enabled' => '1', 'recipients' => 'not-an-email' ) ), 'cannot be enabled without a valid address' );
update_option( Weekly_Report::OPTION, array( 'enabled' => true, 'recipients' => array( 'a@example.test', 'b@example.test' ) ) );
$report->register();
$next = wp_next_scheduled( Weekly_Report::CRON_HOOK );
$check( 'Mon 08:00', wp_date( 'D H:i', $next ), 'scheduled for Monday 08:00 site time' );
do_action( Weekly_Report::CRON_HOOK );
$check( 2, count( $mails ), 'one email per recipient' );
$check( false, strpos( $mails[0]['message'], 'SECRET LEARNER' ), 'no learner names in the email' );
echo $mails[0]['message'] . "\n";
update_option( Weekly_Report::OPTION, array( 'enabled' => false, 'recipients' => array() ) );
$report->register();
$check( false, wp_next_scheduled( Weekly_Report::CRON_HOOK ), 'turning it off removes the schedule' );
delete_option( Weekly_Report::OPTION );
$check( '', $wpdb->last_error, 'no database error' );
echo "All outcome tests passed.\n";
