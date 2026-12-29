<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use TutorLMS_Analytics\Course_Data;
use TutorLMS_Analytics\Providers\Learning_Gain_Provider;
use TutorLMS_Analytics\Providers\Survey_Provider;
use TutorLMS_Analytics\Providers\Video_Provider;

final class LearningOutcomesTest extends TestCase {

	public function test_quiz_kind_comes_from_the_title(): void {
		self::assertSame( 'pre', Course_Data::quiz_kind( 'แบบทดสอบก่อนเรียน บทที่ 1' ) );
		self::assertSame( 'post', Course_Data::quiz_kind( 'Post-test: Chapter 1' ) );
		self::assertSame( 'survey', Course_Data::quiz_kind( 'แบบประเมินความพึงพอใจ' ) );
		self::assertSame( '', Course_Data::quiz_kind( 'แบบทดสอบก่อนเรียนและหลังเรียน' ) );
		self::assertSame( '', Course_Data::quiz_kind( 'Quiz 1' ) );
	}

	public function test_compare_reports_gain_and_hides_small_groups(): void {
		self::assertSame( array( 'n' => 4, 'hidden' => true ), Learning_Gain_Provider::compare( array_fill( 0, 4, array( 50.0, 60.0 ) ) ) );

		$result = Learning_Gain_Provider::compare( array( array( 50.0, 60.0 ), array( 50.0, 70.0 ), array( 60.0, 60.0 ), array( 100.0, 90.0 ), array( 40.0, 70.0 ) ) );
		self::assertSame( 60.0, $result['pre'] );
		self::assertSame( 70.0, $result['post'] );
		self::assertSame( 10.0, $result['gain'] );
		// Gains 10, 20, 0, -10, 30: SD 15.811, 95% margin 1.96 * 15.811 / sqrt(5) = 13.859.
		self::assertSame( -3.9, $result['low'] );
		self::assertSame( 23.9, $result['high'] );
		self::assertSame( array( 3, 1, 1, 1 ), array( $result['improved'], $result['same'], $result['declined'], $result['pre_full'] ) );
	}

	public function test_correlation(): void {
		self::assertSame( 1.0, Learning_Gain_Provider::correlation( array( 0.0, 1.0, 1.0 ), array( 1.0, 5.0, 5.0 ) ) );
		self::assertSame( -1.0, Learning_Gain_Provider::correlation( array( 0.0, 1.0 ), array( 5.0, 1.0 ) ) );
		self::assertNull( Learning_Gain_Provider::correlation( array( 1.0, 1.0 ), array( 5.0, 1.0 ) ) );
	}

	public function test_survey_ratings(): void {
		self::assertSame( 5, Survey_Provider::rating( '5 — มากที่สุด' ) );
		self::assertSame( 3, Survey_Provider::rating( '๓ ปานกลาง' ) );
		self::assertSame( 0, Survey_Provider::rating( '10 ครั้ง' ) );
		self::assertSame( 0, Survey_Provider::rating( 'มาก' ) );

		$result = Survey_Provider::summarise( array( 5, 5, 4, 4, 2 ) );
		self::assertSame( 4.0, $result['mean'] );
		self::assertSame( 1.22, $result['sd'] );
		self::assertSame( 80.0, $result['top'] );
		self::assertSame( 4, $result['level'] );
	}

	public function test_video_value_is_strictly_checked(): void {
		self::assertSame( array( 'duration' => 120, 'segments' => array( 0, 19 ) ), Video_Provider::parse( '120|0,19,0' ) );
		foreach ( array( '', '120', '120|', '120|20', '0|1', '120|-1', '120|1,', '120|1;2', "120|1' OR 1", '<b>' ) as $bad ) {
			self::assertNull( Video_Provider::parse( $bad ), $bad );
		}
	}
}
