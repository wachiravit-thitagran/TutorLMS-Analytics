<?php
/**
 * Sentiment analysis against a real WordPress, database and HTTP server.
 *
 * Run with: wp eval-file tests/wp-integration-sentiment.php --allow-root
 */

use TutorLMS_Analytics\Sentiment;
use TutorLMS_Analytics\Sentiment_Settings;
use TutorLMS_Analytics\Stats_Cache;

if ( ! defined( 'ABSPATH' ) ) {
	echo "This script must run inside WordPress.\n";
	exit( 1 );
}

$check = static function ( bool $ok, string $message ): void {
	echo ( $ok ? '✅ PASS: ' : '❌ FAIL: ' ) . $message . "\n";
	if ( ! $ok ) {
		exit( 1 ); // The shutdown function below stops the server.
	}
};

// --- Start the stand-in API on a free port ---------------------------------
$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
$port   = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
fclose( $socket );
$log    = tempnam( sys_get_temp_dir(), 'tla' );
$null   = array( 'file', '/dev/null', 'w' );
$pipes  = array();
$server = proc_open(
	array( PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/fixtures/sentiment-api.php' ),
	array( 1 => $null, 2 => $null ),
	$pipes,
	null,
	array( 'SENTIMENT_LOG' => $log ) + getenv()
);
register_shutdown_function(
	static function () use ( $server, $log ): void {
		proc_terminate( $server );
		@unlink( $log );
	}
);
for ( $i = 0; $i < 50 && ! @fsockopen( '127.0.0.1', $port ); $i++ ) {
	usleep( 100000 );
}
$sent = static function () use ( $log ): array {
	return array_values( array_filter( explode( "\n", (string) file_get_contents( $log ) ) ) );
};

// --- Settings ----------------------------------------------------------------
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $admin );
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
delete_option( Sentiment::OPTION );
$settings = new Sentiment_Settings();
$settings->register_setting();

update_option( Sentiment::OPTION, array( 'base_url' => "http://127.0.0.1:{$port}/sentiment/", 'api_key' => 'wrong-key' ) );
$check( Sentiment::is_configured(), 'Settings are saved through the Settings API.' );

// --- Reviews -----------------------------------------------------------------
$course = wp_insert_post( array( 'post_type' => 'courses', 'post_title' => 'Sentiment Test Course', 'post_status' => 'publish', 'post_author' => $admin ) );
$review = static function ( string $text, int $stars, string $approved = 'approved' ) use ( $course ): int {
	$id = wp_insert_comment( array( 'comment_post_ID' => $course, 'comment_type' => 'tutor_course_rating', 'comment_content' => $text, 'comment_approved' => $approved, 'comment_author' => 'Test Learner' ) );
	add_comment_meta( $id, 'tutor_rating', $stars );
	return (int) $id;
};
$good   = $review( 'เนื้อหาดีมาก 6510110001', 5 );
$slow   = $review( 'ระบบช้า test@example.com', 5 );
$review( '-', 5 );
$review( 'รอตรวจ', 5, 'hold' );

$sentiment = new Sentiment();

// --- Wrong key: nothing stored, error visible to the admin -------------------
$sentiment->run();
$check( '' !== get_option( Sentiment::STATUS )['error'], 'A rejected key is reported in the status.' );
$check( '' === get_comment_meta( $good, Sentiment::META_KEY, true ), 'A rejected key stores no result.' );

// --- Normal run ----------------------------------------------------------------
update_option( Sentiment::OPTION, array( 'base_url' => "http://127.0.0.1:{$port}/sentiment", 'api_key' => 'integration-test-key' ) );
if ( ! has_action( Sentiment::CRON_HOOK ) ) {
	// The plugin only boots its services when Tutor LMS is active.
	$sentiment->register();
	( new \TutorLMS_Analytics\REST_API() )->register();
}
do_action( Sentiment::CRON_HOOK );
$check( in_array( 'เนื้อหาดีมาก', $sent(), true ) && in_array( 'ระบบช้า', $sent(), true ), 'Student ID and email are removed before sending.' );
$check( ! in_array( 'รอตรวจ', $sent(), true ), 'Reviews that are not approved are not sent.' );
$summary = $sentiment->get_summary( $course );
$check( array( 'pos' => 1, 'neu' => 0, 'neg' => 1 ) === $summary['counts'] && 1 === $summary['no_text'] && 0 === $summary['pending'], 'Summary counts match.' );

$before = count( $sent() );
$sentiment->run();
$check( count( $sent() ) === $before, 'A second run sends nothing again.' );
wp_update_comment( array( 'comment_ID' => $slow, 'comment_content' => 'แก้แล้ว ใช้ได้ดี' ) );
$check( 1 === $sentiment->get_summary( $course )['pending'], 'An edited review waits for a new result.' );
$sentiment->run();
$check( count( $sent() ) === $before + 2 && 2 === $sentiment->get_summary( $course )['counts']['pos'], 'Only the edited review is sent, once for each question.' );
$review( 'ช้ามาก', 2 );
$sentiment->run();

$before = count( $sent() );
$check( null === $sentiment->run_all() && count( $sent() ) > $before + 2 && 0 === $sentiment->get_summary( $course )['pending'], 'Analyse-all sends every review again.' );

// --- REST: owner sees it, other people do not ----------------------------------
Stats_Cache::flush();
$request = new WP_REST_Request( 'GET', '/tutor-analytics/v1/section' );
$request->set_query_params( array( 'section' => 'sentiment', 'course_id' => $course ) );
$response = rest_do_request( $request );
$check( 200 === $response->get_status() && 'ช้ามาก' === $response->get_data()['data']['reviews'][0]['text'], 'REST returns the reviews worth reading.' );
$check( false === strpos( (string) wp_json_encode( $response->get_data()['data'] ), 'Test Learner' ), 'REST sentiment data has no learner name.' );
$mcp = \TutorLMS_Analytics\MCP::get_section( array( 'section' => 'sentiment', 'course_id' => $course ) );
// Topics: the built-in ones, then edited ones, saved the way the settings form does it.
( new TutorLMS_Analytics\Topics() )->register();
do_action( 'admin_init' );
$topics = static function () use ( $sentiment, $course ): array {
	return array_column( $sentiment->get_summary( $course )['keywords'], 'count', 'name' );
};
$check( isset( $topics()['สนุก น่าสนใจ'], $topics()['ระบบมีปัญหา'] ), 'The built-in topics are there.' );
$version = get_option( 'tla_stats_cache_version' );
update_option( TutorLMS_Analytics\Topics::OPTION, array( 'praise' => '', 'improve' => "ช้า <b>x</b>: ช้ามาก, -ไม่ช้า\n\nเสียง" ) );
$check( isset( $topics()['ช้า x'], $topics()['เสียง'], $topics()['สนุก น่าสนใจ'] ) && ! isset( $topics()['ระบบมีปัญหา'] ), 'Edited topics are used, without HTML and old words, and an empty side keeps the built-in ones.' );
$check( get_option( 'tla_stats_cache_version' ) !== $version, 'Saving the topics clears cached results.' );
// The same API sorts the reviews.
( new TutorLMS_Analytics\Group_Matches() )->register();
wp_clear_scheduled_hook( Sentiment::CRON_HOOK, array( 'review' ) );
update_option( TutorLMS_Analytics\Topics::OPTION, array( 'praise' => 'ชม', 'improve' => 'ช้า' ) );
$check( false !== wp_next_scheduled( Sentiment::CRON_HOOK, array( 'review' ) ), 'Saving the topics queues a run.' );
$spins   = $review( 'หน้าเว็บหมุนไม่หยุด 6510110003', 2 );
$unclear = $review( 'เรียนอยู่ที่บ้าน', 4 );
$grouped = static function () use ( $sent ): array {
	return array_values( array_filter( $sent(), static function ( string $line ): bool { return 0 === strpos( $line, 'GROUP ' ); } ) );
};
$before  = count( $grouped() );
$sentiment->run();
$summary = $sentiment->get_summary( $course );
$tags    = array_column( $summary['reviews'], 'tags', 'text' );
$check( array( 'praise-0' ) === $tags['หน้าเว็บหมุนไม่หยุด'] && array() === $tags['เรียนอยู่ที่บ้าน'], 'A review joins the topic the API names.' );
$request_line = $grouped()[ $before ];
$check( false !== strpos( $request_line, '[["ชม"],["ช้า"]]' ) && false === strpos( $request_line, '6510110003' ), 'The topic names are sent, and no student ID.' );
$asked = count( $grouped() );
$sentiment->run();
$check( count( $grouped() ) === $asked, 'A stored answer, also "no group", is not asked again.' );
$log_entry = get_option( TutorLMS_Analytics\Group_Matches::LOG )[0];
$check( $course === $log_entry['course'] && 1 === $log_entry['matched'] && '' === $log_entry['error'] && false === strpos( (string) wp_json_encode( $log_entry, JSON_UNESCAPED_UNICODE ), 'หมุน' ), 'The call log keeps counts, not text.' );
touch( $log . '.down' );
update_option( TutorLMS_Analytics\Topics::OPTION, array( 'praise' => 'ชม', 'improve' => 'อืด' ) );
$check( array() === array_column( $sentiment->get_summary( $course )['reviews'], 'tags', 'text' )['หน้าเว็บหมุนไม่หยุด'], 'Edited topics drop the old answers.' );
$sentiment->run();
unlink( $log . '.down' );
$check( '' !== get_option( TutorLMS_Analytics\Group_Matches::LOG )[0]['error'] && '' !== get_option( Sentiment::STATUS )['error'], 'A failing API is reported.' );
$sentiment->run();
$check( array( 'praise-0' ) === array_column( $sentiment->get_summary( $course )['reviews'], 'tags', 'text' )['หน้าเว็บหมุนไม่หยุด'], 'The next run catches up.' );
wp_delete_comment( $spins, true );
wp_delete_comment( $unclear, true );
delete_option( TutorLMS_Analytics\Topics::OPTION );

// Leftovers of the removed LLM grouping are deleted.
update_option( 'tutorlms_analytics_llm', array( 'base_url' => 'https://llm.example.test/v1', 'api_key' => 'old-llm-key' ) );
update_post_meta( $course, '_tla_review_groups', array( 'groups' => array() ) );
wp_schedule_single_event( time() + 60, 'tutorlms_analytics_llm_run', array( 'saved' ) );
\TutorLMS_Analytics\remove_llm_leftovers();
$check( false === get_option( 'tutorlms_analytics_llm' ) && '' === get_post_meta( $course, '_tla_review_groups', true ) && false === wp_next_scheduled( 'tutorlms_analytics_llm_run', array( 'saved' ) ), 'The old LLM key, groups and job are deleted.' );
Stats_Cache::flush();
$mcp = \TutorLMS_Analytics\MCP::get_section( array( 'section' => 'sentiment', 'course_id' => $course ) );
$check( isset( $mcp['data']['counts'] ) && ! isset( $mcp['data']['reviews'] ), 'The MCP tool returns counts without review text.' );
wp_set_current_user( 0 );
$check( rest_do_request( $request )->get_status() >= 401, 'Visitors are refused.' );
wp_set_current_user( $admin );

// --- Settings page never prints the key ------------------------------------------
ob_start();
$settings->render_page();
$html = (string) ob_get_clean();
$check( false !== strpos( $html, "127.0.0.1:{$port}/sentiment" ) && false === strpos( $html, 'integration-test-key' ), 'The settings page shows the URL and hides the key.' );
$check( false !== strpos( $html, 'tla-topics-praise' ) && false === strpos( $html, 'tla-llm' ), 'The settings page has the topics and no AI section.' );
$check( false !== strpos( $html, 'ประวัติการเรียกใช้ API จัดกลุ่ม' ) && false === strpos( $html, 'หมุน' ), 'The settings page has the call log without review text.' );

// --- Cron ------------------------------------------------------------------------
( new Sentiment() )->register();
$check( false !== wp_next_scheduled( Sentiment::CRON_HOOK ), 'The hourly job is scheduled once configured.' );
foreach ( array( 'tutor_before_rating_placed', 'tutor_after_rating_placed', 'tutor_course_review_approved' ) as $event ) {
	wp_clear_scheduled_hook( Sentiment::CRON_HOOK, array( 'review' ) );
	do_action( $event, $good );
	$check( false !== wp_next_scheduled( Sentiment::CRON_HOOK, array( 'review' ) ), "{$event} queues a background run." );
}
if ( class_exists( '\TUTOR\Ajax' ) ) {
	// The real Tutor LMS code path for an edited review, which writes to the database directly.
	wp_clear_scheduled_hook( Sentiment::CRON_HOOK, array( 'review' ) );
	$_GET['rest_route'] = '/'; // Makes Tutor LMS return instead of ending the request with JSON.
	( new \TUTOR\Ajax( false ) )->add_or_update_review( $admin, $course, 1, 'แก้ผ่าน Tutor ช้ามาก', $good );
	$check( false !== wp_next_scheduled( Sentiment::CRON_HOOK, array( 'review' ) ), 'Editing a review in Tutor LMS queues a background run.' );
	do_action( Sentiment::CRON_HOOK, 'review' );
	$check( in_array( 'แก้ผ่าน Tutor ช้ามาก', $sent(), true ), 'The queued run analyses the edited review.' );
}
\TutorLMS_Analytics\deactivate_plugin();
$check( false === wp_next_scheduled( Sentiment::CRON_HOOK ) && false === wp_next_scheduled( Sentiment::CRON_HOOK, array( 'review' ) ), 'Deactivation removes every job.' );

// --- Uninstall ---------------------------------------------------------------------
define( 'WP_UNINSTALL_PLUGIN', 'tutorlms-analytics/tutorlms-analytics.php' );
require dirname( __DIR__ ) . '/uninstall.php';
$check( false === get_option( Sentiment::OPTION ) && '' === get_comment_meta( $good, Sentiment::META_KEY, true ), 'Uninstall removes the key and the results.' );
$check( false === get_option( TutorLMS_Analytics\Group_Matches::LOG ) && '' === get_post_meta( $course, TutorLMS_Analytics\Group_Matches::META_KEY, true ), 'Uninstall removes the group answers and the call log.' );

wp_delete_post( $course, true );
echo "\n🎉 Sentiment integration tests passed!\n";
