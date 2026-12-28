<?php
/**
 * Remove the stored API key and sentiment results when the plugin is deleted.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tutorlms_analytics_sentiment' );
delete_option( 'tutorlms_analytics_sentiment_status' );
delete_metadata( 'comment', 0, '_tla_sentiment', '', true );
