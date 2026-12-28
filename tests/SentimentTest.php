<?php
declare(strict_types=1);

namespace TutorLMS_Analytics\Tests;

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Sentiment;
use TutorLMS_Analytics\Sentiment_Settings;

final class SentimentTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['mock_options']         = array(
			Sentiment::OPTION => array( 'base_url' => 'https://api.example.test/sentiment', 'api_key' => 'test-key' ),
		);
		$GLOBALS['mock_http_requests']   = array();
		$GLOBALS['mock_comment_meta']    = array();
		$GLOBALS['mock_settings_errors'] = array();
		$this->respond( 200, '{"label":"pos","score":0.89}' );
	}

	protected function tearDown(): void {
		global $wpdb;
		unset( $wpdb->mock_results['tutor_course_rating'], $GLOBALS['mock_http_response'] );
		$GLOBALS['mock_options'] = array();
	}

	private function respond( int $code, string $body ): void {
		$GLOBALS['mock_http_response'] = array( 'response' => array( 'code' => $code ), 'body' => $body );
	}

	private function reviews( array ...$rows ): void {
		global $wpdb;
		$wpdb->mock_results['tutor_course_rating'] = array_map(
			static function ( array $row ): array {
				return array( 'id' => $row[0], 'course_id' => 249, 'date' => gmdate( 'Y-m-d H:i:s' ), 'content' => $row[1], 'rating' => $row[2], 'sentiment' => $row[3] ?? null );
			},
			$rows
		);
	}

	/** @dataProvider texts */
	public function test_clean_text_removes_identifiers_and_skips_text_without_letters( string $raw, string $expected ): void {
		$this->assertSame( $expected, Sentiment::clean_text( $raw ) );
	}

	public function texts(): array {
		return array(
			'plain'       => array( ' ดีมาก <br> ครับ ', 'ดีมาก ครับ' ),
			'student id'  => array( 'ดีมาก 6510110001', 'ดีมาก' ),
			'thai digits' => array( 'ดี ๖๕๑๐๑๑๐๐๐๑', 'ดี' ),
			'phone'       => array( 'โทร 081-234-5678 ค่ะ', 'โทร ค่ะ' ),
			'email, link' => array( 'ถาม a.b@example.com หรือ https://example.com/x?id=1', 'ถาม หรือ' ),
			'dotted'      => array( 'โทร 081.234.5678 ค่ะ', 'โทร ค่ะ' ),
			'brackets'    => array( 'โทร (081) 234 - 5678 ค่ะ', 'โทร ค่ะ' ),
			'en dash'     => array( 'โทร 081–234–5678 ค่ะ', 'โทร ค่ะ' ),
			'full width'  => array( 'รหัส ６５１０１１０００１ ค่ะ', 'รหัส ค่ะ' ),
			'zero width'  => array( "รหัส 651\u{200B}011\u{200B}0001 ค่ะ", 'รหัส ค่ะ' ),
			'bare links'  => array( 'ดู www.example.com และ example.com/me ครับ', 'ดู และ ครับ' ),
			'scores kept' => array( 'ให้ 4.5/5 จำเนื้อหาได้ 100%', 'ให้ 4.5/5 จำเนื้อหาได้ 100%' ),
			'short digit' => array( 'ให้ 10 คะแนน', 'ให้ 10 คะแนน' ),
			'dash'        => array( '-', '' ),
			'emoji'       => array( '👍', '' ),
			'only id'     => array( '6510110001', '' ),
		);
	}

	public function test_long_text_is_cut_to_what_the_api_accepts(): void {
		$this->assertSame( 5000, mb_strlen( Sentiment::clean_text( str_repeat( 'ก', 6000 ) ) ) );
	}

	public function test_predict_sends_only_the_text_and_the_key_header(): void {
		$this->assertSame( array( 'label' => 'pos', 'score' => 0.89 ), ( new Sentiment() )->predict( 'ดีมาก' ) );

		$request = $GLOBALS['mock_http_requests'][0];
		$this->assertSame( 'https://api.example.test/sentiment/v1/sentiment-analysis', $request['url'] );
		$this->assertSame( 'test-key', $request['args']['headers']['apikey'] );
		$this->assertSame( array( 'text' => 'ดีมาก' ), json_decode( $request['args']['body'], true ) );
		$this->assertSame( 0, $request['args']['redirection'] );
	}

	/** @dataProvider badResponses */
	public function test_predict_reports_bad_responses( int $code, string $body, string $error ): void {
		$this->respond( $code, $body );
		$this->assertSame( $error, ( new Sentiment() )->predict( 'ดี' )->get_error_code() );
	}

	public function badResponses(): array {
		return array(
			'wrong key'     => array( 401, '{"detail":"invalid api key"}', 'sentiment_denied' ),
			'server error'  => array( 500, 'oops', 'sentiment_bad_response' ),
			'html page'     => array( 200, '<html></html>', 'sentiment_bad_response' ),
			'unknown label' => array( 200, '{"label":"<b>x</b>","score":1}', 'sentiment_bad_response' ),
			'no score'      => array( 200, '{"label":"pos"}', 'sentiment_bad_response' ),
		);
	}

	public function test_run_analyses_only_new_and_edited_reviews(): void {
		$done = serialize( array( 'label' => 'pos', 'score' => 0.9, 'hash' => md5( 'ดีมาก' ) ) );
		$this->reviews( array( 1, 'ดีมาก', 5, $done ), array( 2, 'แก้ไขแล้ว', 5, $done ), array( 3, 'ใหม่', 4 ), array( 4, '-', 5 ) );

		( new Sentiment() )->run();

		$this->assertSame( array( 2, 3 ), array_keys( $GLOBALS['mock_comment_meta'] ) );
		$this->assertSame( 2, $GLOBALS['mock_options'][ Sentiment::STATUS ]['done'] );
	}

	public function test_run_stops_at_the_first_error_and_stores_nothing(): void {
		$this->respond( 503, '' );
		$this->reviews( array( 1, 'หนึ่ง', 5 ), array( 2, 'สอง', 5 ) );

		( new Sentiment() )->run();

		$this->assertCount( 1, $GLOBALS['mock_http_requests'] );
		$this->assertSame( array(), $GLOBALS['mock_comment_meta'] );
		$this->assertNotSame( '', $GLOBALS['mock_options'][ Sentiment::STATUS ]['error'] );
	}

	public function test_run_all_keeps_old_results_when_the_api_is_down(): void {
		$GLOBALS['mock_comment_meta'] = array( 1 => array( Sentiment::META_KEY => 'old' ) );
		$this->respond( 503, '' );
		$this->assertSame( 'sentiment_bad_response', ( new Sentiment() )->run_all()->get_error_code() );
		$this->assertCount( 1, $GLOBALS['mock_comment_meta'] );
	}

	public function test_run_sends_nothing_until_configured(): void {
		$GLOBALS['mock_options'] = array();
		$this->reviews( array( 1, 'ดี', 5 ) );
		( new Sentiment() )->run();
		$this->assertSame( array(), $GLOBALS['mock_http_requests'] );
	}

	public function test_summary_counts_and_lists_reviews_worth_reading(): void {
		$stored = static function ( string $text, string $label ): string {
			return serialize( array( 'label' => $label, 'score' => 0.9, 'hash' => md5( $text ) ) );
		};
		$this->reviews(
			array( 1, 'ดี', 5, $stored( 'ดี', 'pos' ) ),
			array( 2, 'ระบบช้า', 5, $stored( 'ระบบช้า', 'neg' ) ),
			array( 3, 'เฉยๆ', 2, $stored( 'เฉยๆ', 'neu' ) ),
			array( 4, 'ใหม่', 5 ),
			array( 5, '-', 5 )
		);

		$summary = ( new Sentiment() )->get_summary( 249 );

		$this->assertSame( array( 'pos' => 1, 'neu' => 1, 'neg' => 1 ), $summary['counts'] );
		$this->assertSame( 1, $summary['pending'] );
		$this->assertSame( 1, $summary['no_text'] );
		$this->assertSame( array( 'ระบบช้า', 'เฉยๆ' ), array_column( array_filter( $summary['reviews'], static function ( array $r ): bool { return $r['attention']; } ), 'text' ) );
		$this->assertCount( 4, $summary['reviews'] );
		$this->assertCount( 12, $summary['by_month'] );
		$this->assertSame( array( 'pos' => 1, 'neu' => 1, 'neg' => 1 ), $summary['by_month'][ gmdate( 'Y-m' ) ] );
		$this->assertSame( array( 'pos' => 1, 'neu' => 0, 'neg' => 1 ), $summary['by_star'][5] );
		$this->assertSame( 33.3, $summary['courses'][0]['neg_pct'] );
		$this->assertSame( 1, $summary['courses'][0]['pending'] );
	}

	public function test_summary_without_reviews_has_no_division_by_zero(): void {
		$this->reviews();
		$summary = ( new Sentiment() )->get_summary();
		$this->assertEquals( 0, $summary['kpis']['positive']['value'] );
		$this->assertSame( array(), $summary['courses'] );
	}

	/** @dataProvider urls */
	public function test_base_url_must_be_https( string $url, string $saved, bool $error ): void {
		$clean = ( new Sentiment_Settings() )->sanitize( array( 'base_url' => $url, 'api_key' => 'new-key' ) );
		$this->assertSame( $saved, $clean['base_url'] );
		$this->assertSame( $error, in_array( 'base_url', $GLOBALS['mock_settings_errors'], true ) );
	}

	public function urls(): array {
		$old = 'https://api.example.test/sentiment';
		return array(
			'https'           => array( 'https://other.example.test/s/', 'https://other.example.test/s', false ),
			'local http'      => array( 'http://127.0.0.1:10095', 'http://127.0.0.1:10095', false ),
			'cleared'         => array( '', '', false ),
			'remote http'     => array( 'http://api.example.test', $old, true ),
			'script'          => array( 'javascript:alert(1)', $old, true ),
			'credentials'     => array( 'https://user:pass@api.example.test', $old, true ),
			'query'           => array( 'https://api.example.test/?a=1', $old, true ),
		);
	}

	public function test_empty_key_field_keeps_the_saved_key(): void {
		$clean = ( new Sentiment_Settings() )->sanitize( array( 'base_url' => 'https://api.example.test/sentiment', 'api_key' => '' ) );
		$this->assertSame( 'test-key', $clean['api_key'] );
	}

	public function test_saved_key_is_never_sent_to_a_new_server(): void {
		$clean = ( new Sentiment_Settings() )->sanitize( array( 'base_url' => 'https://other.example.test', 'api_key' => '' ) );
		$this->assertSame( '', $clean['api_key'] );
	}

	public function test_url_change_drops_the_saved_key_whatever_else_is_sent(): void {
		$settings = new Sentiment_Settings();
		$this->assertSame( '', $settings->sanitize( array( 'base_url' => '', 'api_key' => '' ) )['api_key'], 'Clearing the URL first must not keep the key.' );
		$this->assertSame( '', $settings->sanitize( array( 'base_url' => 'https://other.example.test', 'api_key' => "a\r\nb" ) )['api_key'], 'An invalid new key must not fall back to the old one.' );
		$this->assertSame( 'new-key', $settings->sanitize( array( 'base_url' => 'https://other.example.test', 'api_key' => 'new-key' ) )['api_key'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_key_constant_is_not_used_with_a_url_from_the_database(): void {
		define( 'TUTORLMS_ANALYTICS_SENTIMENT_KEY', 'constant-key' );
		$this->assertSame( '', Sentiment::config()['api_key'] );
		$this->assertFalse( Sentiment::is_configured() );
		define( 'TUTORLMS_ANALYTICS_SENTIMENT_URL', 'https://api.example.test/sentiment' );
		$this->assertSame( 'constant-key', Sentiment::config()['api_key'] );
	}

	public function test_key_can_be_deleted_and_header_injection_is_refused(): void {
		$settings = new Sentiment_Settings();
		$url      = 'https://api.example.test/sentiment';
		$this->assertSame( '', $settings->sanitize( array( 'base_url' => $url, 'delete_key' => '1' ) )['api_key'] );
		$this->assertSame( 'test-key', $settings->sanitize( array( 'base_url' => $url, 'api_key' => "a\r\nX-Evil: 1" ) )['api_key'] );
	}
}
