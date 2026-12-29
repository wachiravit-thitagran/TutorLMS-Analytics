<?php
/**
 * Remove the stored API keys, sentiment results, survey marks, word groups and report settings when the plugin is deleted.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tutorlms_analytics_sentiment' );
delete_option( 'tutorlms_analytics_sentiment_status' );
delete_option( 'tutorlms_analytics_weekly' );
delete_option( 'tutorlms_analytics_keywords' );
delete_option( 'tutorlms_analytics_group_log' );
delete_metadata( 'post', 0, '_tla_group_matches', '', true );
delete_option( 'tutorlms_analytics_llm' ); // Removed LLM grouping, in case the site never loaded 2.0.28.
delete_option( 'tutorlms_analytics_llm_status' );
delete_metadata( 'post', 0, '_tla_review_groups', '', true );
delete_metadata( 'comment', 0, '_tla_sentiment', '', true );

global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_tla_answer_' ) . '%' ) );
