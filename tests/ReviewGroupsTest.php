<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Review_Groups;

final class ReviewGroupsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['mock_options']         = array( Review_Groups::OPTION => array( 'base_url' => 'https://llm.example.test/v1', 'api_key' => 'test-key', 'model' => 'psu/test' ) );
		$GLOBALS['mock_http_requests']   = array();
		$GLOBALS['mock_settings_errors'] = array();
	}

	protected function tearDown(): void {
		$GLOBALS['mock_options'] = array();
		unset( $GLOBALS['mock_http_response'] );
	}

	private static function answer( array $groups ): string {
		return (string) json_encode( array( 'groups' => $groups ) );
	}

	public function test_parse_keeps_only_what_the_model_could_know(): void {
		$groups = Review_Groups::parse(
			"<think>{\"groups\":[]}</think>```json\n" . self::answer(
				array(
					array( 'side' => 'praise', 'name' => 'สนุก', 'reviews' => array( 1, 2, 2, 99, '3', 0 ) ),
					array( 'side' => 'praise', 'name' => ' สนุก ', 'reviews' => array( 3 ) ),
					array( 'side' => 'improve', 'name' => '<b>เสียงเบา</b> 0812345678', 'reviews' => array( 4 ) ),
					array( 'side' => 'other', 'name' => 'x', 'reviews' => array( 1 ) ),
					array( 'side' => 'praise', 'name' => 'แต่งขึ้น', 'reviews' => array( 50 ) ),
					array( 'side' => 'praise', 'name' => str_repeat( 'ก', 61 ), 'reviews' => array( 1 ) ),
					'junk',
				)
			) . "\n```",
			4
		);
		self::assertSame(
			array(
				array( 'side' => 'praise', 'name' => 'สนุก', 'reviews' => array( 1, 2, 3 ) ),
				array( 'side' => 'improve', 'name' => 'เสียงเบา', 'reviews' => array( 4 ) ),
			),
			$groups
		);
	}

	public function test_parse_refuses_unusable_answers(): void {
		foreach ( array( '', 'ขออภัย', '{"groups":', '{"groups":[]}', '{"groups":"x"}', '}{' ) as $answer ) {
			self::assertNull( Review_Groups::parse( $answer, 3 ), $answer );
		}
		$one = self::answer( array( array( 'side' => 'praise', 'name' => 'สนุก', 'reviews' => array( 1 ) ) ) );
		self::assertNull( Review_Groups::parse( $one, 3 ), 'Most reviews were left out.' );
		self::assertNotNull( Review_Groups::parse( $one, 2 ) );
	}

	public function test_ask_sends_only_numbered_text_and_maps_the_answer_back(): void {
		$answer                        = self::answer( array( array( 'side' => 'praise', 'name' => 'สนุก', 'reviews' => array( 2, 1 ) ) ) );
		$GLOBALS['mock_http_response'] = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'choices' => array( array( 'message' => array( 'content' => $answer ) ) ) ) ) );
		$groups                        = ( new Review_Groups() )->ask( array( 'k1' => 'สนุก', 'k2' => 'Good' ), array( 'ชื่อเดิม' ) );
		self::assertSame( array( array( 'side' => 'praise', 'name' => 'สนุก', 'texts' => array( 'k2', 'k1' ) ) ), $groups );

		$request = $GLOBALS['mock_http_requests'][0];
		$body    = json_decode( $request['args']['body'], true );
		self::assertSame( 'https://llm.example.test/v1/chat/completions', $request['url'] );
		self::assertSame( 'Bearer test-key', $request['args']['headers']['Authorization'] );
		self::assertSame( 0, $request['args']['redirection'] );
		self::assertSame( 'psu/test', $body['model'] );
		self::assertSame( array( 'previous_groups' => array( 'ชื่อเดิม' ), 'reviews' => array( 1 => 'สนุก', 2 => 'Good' ) ), json_decode( $body['messages'][1]['content'], true ) );
	}

	public function test_errors_never_repeat_the_text_or_the_key(): void {
		foreach ( array( 401 => 'llm_denied', 500 => 'llm_bad_response', 200 => 'llm_bad_response' ) as $code => $expected ) {
			$GLOBALS['mock_http_response'] = array( 'response' => array( 'code' => $code ), 'body' => '{"error":"สนุก test-key"}' );
			$error                         = ( new Review_Groups() )->ask( array( 'k1' => 'สนุก' ) );
			self::assertInstanceOf( WP_Error::class, $error );
			self::assertSame( $expected, $error->get_error_code() );
			self::assertDoesNotMatchRegularExpression( '/สนุก|test-key/u', $error->get_error_message() );
		}
	}

	public function test_settings_keep_the_key_for_its_own_server_only(): void {
		$page = new Review_Groups();
		$same = $page->sanitize( array( 'base_url' => 'https://llm.example.test/v1/', 'api_key' => '', 'model' => 'PSU-LLM/psu-gemma' ) );
		self::assertSame( array( 'base_url' => 'https://llm.example.test/v1', 'api_key' => 'test-key', 'model' => 'PSU-LLM/psu-gemma' ), $same );
		self::assertSame( '', $page->sanitize( array( 'base_url' => 'https://other.example.test/v1' ) )['api_key'] );
		self::assertSame( 'https://llm.example.test/v1', $page->sanitize( array( 'base_url' => 'http://llm.example.test/v1' ) )['base_url'], 'Plain http is refused.' );
		self::assertSame( 'psu/test', $page->sanitize( array( 'base_url' => 'https://llm.example.test/v1', 'model' => 'bad model"' ) )['model'] );
	}
}
