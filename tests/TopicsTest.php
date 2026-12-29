<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Topics;

final class TopicsTest extends TestCase {

	protected function tearDown(): void {
		$GLOBALS['mock_options'] = array();
	}

	public function test_one_topic_per_line(): void {
		self::assertSame( array( 'เสียง', 'Quiz' ), Topics::parse( " เสียง \r\n\nQuiz\nquiz\n: คำ" ) );
		self::assertSame( array( 'ระบบมีปัญหา' ), Topics::parse( 'ระบบมีปัญหา: ค้าง, -ค้างคืน' ), 'words of older versions are dropped' );
		self::assertCount( 30, Topics::parse( implode( "\n", range( 1, 40 ) ) ) );
		self::assertSame( 60, mb_strlen( Topics::parse( str_repeat( 'ก', 80 ) )[0] ) );
	}

	public function test_an_empty_side_uses_the_built_in_topics(): void {
		$GLOBALS['mock_options'] = array( Topics::OPTION => array( 'praise' => " \n", 'improve' => 'ช้า' ) );
		self::assertSame( array( 'ช้า' ), Topics::all()['improve'] );
		self::assertContains( 'เข้าใจง่าย', Topics::all()['praise'] );
	}
}
