<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Keywords;

final class KeywordsTest extends TestCase {

	/** @return string[] Names of the built-in groups the text falls into. */
	private static function groups( string $text ): array {
		$names = array();
		foreach ( Keywords::DEFAULTS as $dictionary ) {
			foreach ( Keywords::parse( $dictionary ) as $group ) {
				if ( Keywords::matches( $text, $group ) ) {
					$names[] = $group['name'];
				}
			}
		}
		return $names;
	}

	public function test_built_in_groups(): void {
		self::assertSame( array( 'ดีมาก ประทับใจ' ), self::groups( 'Goodddd' ) );
		self::assertSame( array( 'ดีมาก ประทับใจ', 'ระบบมีปัญหา' ), self::groups( 'ดีแต่ระบบรวนนิดหน่อย' ) );
		self::assertSame( array( 'สนุก น่าสนใจ', 'เข้าใจง่าย' ), self::groups( 'เนื้อหาน่าสนใจ เข้าใจง่าย' ) );
		self::assertSame( array( 'ยาก สับสน' ), self::groups( 'ดูวิดีโอแล้วทำข้อสอบยาก' ), '"ดี" inside "วิดีโอ" is not praise' );
		self::assertSame( array( 'น่าเบื่อ ยาวเกินไป' ), self::groups( 'ไม่สนุก' ) );
		self::assertSame( array( 'สนุก น่าสนใจ' ), self::groups( 'ไม่น่าเบื่อ' ) );
		self::assertSame( array( 'เข้าใจง่าย' ), self::groups( 'ไม่ยาก' ) );
		self::assertSame( array(), self::groups( 'อยากเรียนอีก' ), '"ยาก" inside "อยาก"' );
		self::assertSame( array(), self::groups( 'not good' ) );
		self::assertSame( array(), self::groups( 'uncomplicated debugging' ) );
	}

	public function test_parse_skips_broken_lines(): void {
		$groups = Keywords::parse( "ไม่มีเครื่องหมาย\n: คำ\nว่าง:\nเสียง: ดัง, -ดังนั้น , ดัง,,\nเสียง: ซ้ำ\r\nพิเศษ: c++ (a|b)" );
		self::assertSame( array( 'name' => 'เสียง', 'words' => array( 'ดัง' ), 'except' => array( 'ดังนั้น' ) ), $groups[0] );
		self::assertCount( 2, $groups );
		self::assertTrue( Keywords::matches( 'ชอบ C++ (a|b) มาก', $groups[1] ), 'regex characters are literal' );
		self::assertFalse( Keywords::matches( 'a', $groups[1] ) );
	}
}
