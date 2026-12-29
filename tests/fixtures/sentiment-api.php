<?php
/**
 * Stand-in for the Sentiment API, run with PHP's built-in server.
 * Same contract as POST /v1/sentiment-analysis; appends each accepted body to SENTIMENT_LOG.
 * Also answers POST /sentiment/v1/group-assignment: "หมุน" means group 0, unless the log file has a .down twin.
 * Also answers POST /llm/v1/chat/completions like an LLM that groups reviews.
 */
header( 'Content-Type: application/json' );
if ( '/llm/v1/chat/completions' === $_SERVER['REQUEST_URI'] ) {
	if ( 'Bearer integration-llm-key' !== ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) ) {
		http_response_code( 401 );
		exit( '{"error":{"code":"missing_api_key"}}' );
	}
	$request = json_decode( (string) file_get_contents( 'php://input' ), true );
	$input   = $request['messages'][1]['content'];
	file_put_contents( getenv( 'SENTIMENT_LOG' ), 'LLM ' . $input . "\n", FILE_APPEND );
	$sides = array( 'praise' => array(), 'improve' => array() );
	foreach ( json_decode( $input, true )['reviews'] as $number => $text ) {
		$sides[ false !== strpos( $text, 'ช้า' ) ? 'improve' : 'praise' ][] = (int) $number;
	}
	$groups = array( array( 'side' => 'praise', 'name' => 'ชมโดยรวม', 'reviews' => $sides['praise'] ), array( 'side' => 'improve', 'name' => 'ความเร็วของระบบ', 'reviews' => $sides['improve'] ) );
	$answer = 'broken/model' === $request['model'] ? 'ขออภัย' : json_encode( array( 'groups' => $groups ) );
	exit( json_encode( array( 'choices' => array( array( 'message' => array( 'role' => 'assistant', 'content' => $answer ) ) ) ) ) );
}
$grouping = '/sentiment/v1/group-assignment' === $_SERVER['REQUEST_URI'];
if ( ( ! $grouping && '/sentiment/v1/sentiment-analysis' !== $_SERVER['REQUEST_URI'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
	http_response_code( 404 );
	exit( '{"detail":"Not Found"}' );
}
if ( 'integration-test-key' !== ( $_SERVER['HTTP_APIKEY'] ?? '' ) ) {
	http_response_code( 401 );
	exit( '{"detail":"invalid api key"}' );
}
$body = (string) file_get_contents( 'php://input' );
$data = json_decode( $body, true );
if ( $grouping ) {
	file_put_contents( getenv( 'SENTIMENT_LOG' ), 'GROUP ' . json_encode( $data['texts'], JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND );
	if ( file_exists( getenv( 'SENTIMENT_LOG' ) . '.down' ) ) {
		http_response_code( 500 );
		exit( '{"detail":"error"}' );
	}
	exit( json_encode( array( 'matches' => array_map( static function ( string $text ): array { return false !== strpos( $text, 'หมุน' ) ? array( 0 ) : array(); }, $data['texts'] ) ) ) );
}
if ( ! is_array( $data ) || array( 'text' ) !== array_keys( $data ) || '' === trim( $data['text'] ) ) {
	http_response_code( 422 );
	exit( '{"detail":"invalid request"}' );
}
file_put_contents( getenv( 'SENTIMENT_LOG' ), $data['text'] . "\n", FILE_APPEND );
echo json_encode( array( 'label' => false !== strpos( $data['text'], 'ช้า' ) ? 'neg' : 'pos', 'score' => 0.9 ) );
