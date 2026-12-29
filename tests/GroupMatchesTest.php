<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Group_Matches;
use TutorLMS_Analytics\Sentiment;

final class GroupMatchesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['mock_options']       = array( Sentiment::OPTION => array( 'base_url' => 'https://api.example.test/sentiment', 'api_key' => 'test-key' ) );
		$GLOBALS['mock_http_requests'] = array();
	}

	protected function tearDown(): void {
		$GLOBALS['mock_options'] = array();
		unset( $GLOBALS['mock_http_response'] );
	}

	private static function answer( int $code, string $body ) {
		$GLOBALS['mock_http_response'] = array( 'response' => array( 'code' => $code ), 'body' => $body );
		return ( new Group_Matches() )->ask( array( 'ปกปิด', 'อื่น' ), array( array( 'ค้าง' ), array( 'สนุก' ) ) );
	}

	public function test_ask_sends_texts_and_examples_only(): void {
		self::assertSame( array( array( 0, 1 ), array() ), self::answer( 200, '{"matches":[[0,1],[]]}' ) );
		$request = $GLOBALS['mock_http_requests'][0];
		self::assertSame( 'https://api.example.test/sentiment/v1/group-assignment', $request['url'] );
		self::assertSame( 'test-key', $request['args']['headers']['apikey'] );
		self::assertSame( 0, $request['args']['redirection'] );
		self::assertSame( array( 'texts' => array( 'ปกปิด', 'อื่น' ), 'groups' => array( array( 'ค้าง' ), array( 'สนุก' ) ) ), json_decode( $request['args']['body'], true ) );
	}

	public function test_unusable_answers_are_errors_without_the_text_or_the_key(): void {
		$bad = array( '', '{}', '{"matches":[[0]]}', '{"matches":[[0],[2]]}', '{"matches":[["0"],[]]}', '{"matches":[0,1]}', '{"matches":{"a":[],"b":[]}}' );
		foreach ( $bad as $body ) {
			self::assertInstanceOf( WP_Error::class, self::answer( 200, $body ), $body );
		}
		foreach ( array( 401, 404, 413, 500 ) as $code ) {
			$error = self::answer( $code, '{"detail":"ปกปิด test-key"}' );
			self::assertInstanceOf( WP_Error::class, $error );
			self::assertDoesNotMatchRegularExpression( '/ปกปิด|test-key/u', $error->get_error_message() );
		}
	}
}
