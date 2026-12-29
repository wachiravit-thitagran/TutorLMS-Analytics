<?php
/**
 * Plugin Name: TutorLMS Analytics
 * Plugin URI: https://github.com/wachiravit-thitagran/TutorLMS-Analytics
 * Description: In-depth statistics and analytics dashboard for Tutor LMS 4.0 (revenue, subscriptions, bundles, Q&A, certificates, assignments, live lessons, quiz-type adoption and more).
 * Version: 2.0.0
 * Author: BIA
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Text Domain: tutorlms-analytics
 * Domain Path: /languages
 *
 * @package TutorLMS_Analytics
 */

declare(strict_types=1);

namespace TutorLMS_Analytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'TUTORLMS_ANALYTICS_VERSION' ) ) {
	define( 'TUTORLMS_ANALYTICS_VERSION', '2.0.0' );
}
if ( ! defined( 'TUTORLMS_ANALYTICS_DIR' ) ) {
	define( 'TUTORLMS_ANALYTICS_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'TUTORLMS_ANALYTICS_URL' ) ) {
	define( 'TUTORLMS_ANALYTICS_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'TUTORLMS_ANALYTICS_GITHUB_REPO' ) ) {
	// Repository whose releases are offered as updates. Must match the Plugin URI
	// above — the GitHub API answers a typo with the same 404 as a repo with no
	// releases, so a wrong slug disables updates without any error anywhere.
	// Override in wp-config.php to point an install at a fork.
	define( 'TUTORLMS_ANALYTICS_GITHUB_REPO', 'wachiravit-thitagran/TutorLMS-Analytics' );
}

/**
 * Autoloader for plugin classes.
 */
spl_autoload_register(
	function ( $class ) {
		$prefix   = 'TutorLMS_Analytics\\';
		$base_dir = TUTORLMS_ANALYTICS_DIR . 'includes/';
		$len      = strlen( $prefix );

		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class, $len );
		$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);

/**
 * Initialize the plugin.
 */
function init() {
	load_plugin_textdomain( 'tutorlms-analytics', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	// Before the Tutor LMS check: updates must keep flowing even while Tutor LMS is
	// missing or temporarily deactivated.
	init_updater();
	remove_llm_leftovers();

	if ( ! function_exists( 'tutor_utils' ) ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\missing_tutor_notice' );
		return;
	}

	( new Admin_Menu() )->register();
	( new REST_API() )->register();
	MCP::register();
	( new Export_Handler() )->register();
	( new Sentiment() )->register();
	( new Sentiment_Settings() )->register();
	( new Weekly_Report() )->register();
	( new Topics() )->register();
	( new Group_Matches() )->register();

	// Invalidate cached stats when the underlying data changes so the dashboard
	// stays fresh without waiting for the transient TTL.
	foreach ( array( 'save_post_tutor_enrolled', 'tutor_after_enrolled', 'tutor_course_complete_after' ) as $hook ) {
		add_action( $hook, array( 'TutorLMS_Analytics\\Stats_Cache', 'flush' ) );
	}

	// Enqueue tracker on frontend
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_tracker' );
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\init' );

/**
 * Register self-hosted updates from this repository's GitHub releases.
 *
 * The plugin is not on wordpress.org, so without this the Updates screen never
 * offers anything and sites drift behind the published releases.
 */
function init_updater() {
	/**
	 * Filters the GitHub "owner/repo" checked for releases. Return '' to switch
	 * self-hosted updates off entirely.
	 *
	 * @param string $repo GitHub "owner/repo".
	 */
	$repo = (string) apply_filters(
		'tutorlms_analytics_github_repo',
		defined( 'TUTORLMS_ANALYTICS_GITHUB_REPO' ) ? TUTORLMS_ANALYTICS_GITHUB_REPO : ''
	);

	if ( '' === $repo ) {
		return;
	}

	( new Github_Updater( __FILE__, 'tutorlms-analytics', $repo, TUTORLMS_ANALYTICS_VERSION, 'tutorlms-analytics.zip' ) )->register();
}

/**
 * Enqueue frontend tracker.
 */
function enqueue_tracker() {
	// Only run on course/lesson/quiz pages
	if ( is_singular( array( 'courses', 'lesson', 'tutor_quiz' ) ) ) {
		$tracker_path = TUTORLMS_ANALYTICS_DIR . 'assets/tracker.js';
		$version      = file_exists( $tracker_path ) ? filemtime( $tracker_path ) : TUTORLMS_ANALYTICS_VERSION;
		wp_enqueue_script( 'tutorlms-analytics-tracker', TUTORLMS_ANALYTICS_URL . 'assets/tracker.js', array(), $version, true );
		// Course -> topic -> lesson or quiz. The page markup differs between Tutor LMS versions, so the IDs come from here.
		$post_id   = (int) get_queried_object_id();
		$course_id = is_singular( 'courses' ) ? $post_id : (int) wp_get_post_parent_id( (int) wp_get_post_parent_id( $post_id ) );
		wp_localize_script( 'tutorlms-analytics-tracker', 'TutorLMSAnalyticsData', array(
			'rest_url'  => esc_url_raw( rest_url( 'tutor-analytics/v1/track' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'course_id' => $course_id > 0 ? $course_id : $post_id,
			'lesson_id' => is_singular( 'lesson' ) ? $post_id : 0,
		) );
	}
}

/**
 * Plugin activation hook.
 */
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate_plugin' );
function activate_plugin() {
	Database::create_tables();
	// Drop any stale cached payloads from a previous version on (re)activation.
	Stats_Cache::flush();
}

/**
 * Plugin deactivation hook.
 */
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate_plugin' );
function deactivate_plugin() {
	wp_unschedule_hook( Sentiment::CRON_HOOK ); // Every event, whatever its arguments.
	wp_unschedule_hook( Weekly_Report::CRON_HOOK );
	wp_unschedule_hook( 'tutorlms_analytics_llm_run' ); // Removed LLM grouping.
}

/**
 * Delete what the removed LLM grouping (2.0.27 and earlier) stored: its API key, status, groups and job.
 */
function remove_llm_leftovers() { // ponytail: drop once every site runs 2.0.28 or later.
	if ( false === get_option( 'tutorlms_analytics_llm' ) && false === get_option( 'tutorlms_analytics_llm_status' ) ) {
		return;
	}
	delete_option( 'tutorlms_analytics_llm' );
	delete_option( 'tutorlms_analytics_llm_status' );
	delete_metadata( 'post', 0, '_tla_review_groups', '', true );
	wp_unschedule_hook( 'tutorlms_analytics_llm_run' );
}

/**
 * Admin notice if Tutor LMS is missing.
 */
function missing_tutor_notice() {
	?>
	<div class="notice notice-error is-dismissible">
		<p><?php esc_html_e( 'TutorLMS Analytics requires Tutor LMS to be installed and activated.', 'tutorlms-analytics' ); ?></p>
	</div>
	<?php
}
