<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Topics the administrator wants reviews sorted into, one per line. Group_Matches does the sorting.
 */
class Topics {

	public const OPTION = 'tutorlms_analytics_keywords'; // Up to 2.0.26 each line was "topic: word, word".
	public const GROUP  = 'tutorlms_analytics_keywords_group';
	public const SIDES  = array( 'praise', 'improve' );

	private const MAX_TOPICS = 30; // Per side; the API takes 60.
	private const MAX_LENGTH = 60; // The API's limit.

	public const DEFAULTS = array(
		'praise'  => "ดีมาก ประทับใจ\nสนุก น่าสนใจ\nเข้าใจง่าย\nได้ความรู้ ใช้ได้จริง\nภาพและสื่อดี\nชอบ แนะนำต่อ\nใช้งานง่าย",
		'improve' => "ระบบมีปัญหา\nยาก สับสน\nง่ายเกินไป\nน่าเบื่อ ยาวเกินไป\nภาพหรือเสียงไม่ชัด\nเนื้อหาผิดหรือไม่ครบ\nข้อเสนอแนะ",
	);

	public function register(): void {
		add_action(
			'admin_init',
			function (): void {
				register_setting( self::GROUP, self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize' ), 'show_in_rest' => false ) );
			}
		);
		add_action( 'add_option_' . self::OPTION, array( Stats_Cache::class, 'flush' ), 10, 0 );
		add_action( 'update_option_' . self::OPTION, array( Stats_Cache::class, 'flush' ), 10, 0 );
	}

	/**
	 * @return array{praise:string[],improve:string[]} The saved topics, or the built-in ones for a side left empty.
	 */
	public static function all(): array {
		$saved  = (array) get_option( self::OPTION, array() );
		$topics = array();
		foreach ( self::SIDES as $side ) {
			$topics[ $side ] = self::parse( (string) ( $saved[ $side ] ?? '' ) ) ?: self::parse( self::DEFAULTS[ $side ] );
		}
		return $topics;
	}

	/**
	 * @param mixed $input Form values.
	 * @return array<string,string>
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		foreach ( self::SIDES as $side ) {
			$text           = sanitize_textarea_field( (string) ( $input[ $side ] ?? '' ) );
			$topics         = self::parse( $text );
			$clean[ $side ] = implode( "\n", $topics );
			if ( count( $topics ) < count( array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' ) ) ) {
				add_settings_error( self::OPTION, 'lines_' . $side, __( 'บางหัวข้อไม่ได้บันทึก ชื่อหัวข้อต้องไม่ซ้ำกัน และไม่เกิน 30 หัวข้อต่อช่อง', 'tutorlms-analytics' ) );
			}
		}
		return $clean;
	}

	/**
	 * @return string[] Everything after ":" is dropped: those were the words of older versions.
	 */
	public static function parse( string $text ): array {
		$topics = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$topic = trim( mb_substr( trim( explode( ':', $line, 2 )[0] ), 0, self::MAX_LENGTH ) );
			if ( '' !== $topic ) {
				$topics[ mb_strtolower( $topic ) ] = $topics[ mb_strtolower( $topic ) ] ?? $topic;
			}
		}
		return array_slice( array_values( $topics ), 0, self::MAX_TOPICS );
	}
}
