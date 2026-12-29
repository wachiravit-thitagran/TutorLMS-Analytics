<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Word groups for reviews, like the tags on Shopee: words with the same meaning count as one group.
 * Administrators edit the dictionary as text, one group per line: "name: word, word, -exception".
 */
class Keywords {

	public const OPTION = 'tutorlms_analytics_keywords';
	public const GROUP  = 'tutorlms_analytics_keywords_group';
	public const SIDES  = array( 'praise', 'improve' );

	private const MAX_GROUPS = 30;
	private const MAX_WORDS  = 100;
	private const MAX_LENGTH = 60;

	// "-word" is taken out before matching, because Thai has no spaces: "ยาก" is also inside "อยาก".
	public const DEFAULTS = array(
		'praise'  => "ดีมาก ประทับใจ: ดี, เยี่ยม, เลิศ, เริศ, เริ่ด, ประทับใจ, สุดยอด, good, great, excellent, amazing, perfect, well, -วิดีโอ, -วีดีโอ, -วิดีทัศน์, -ยินดี, -พอดี, -คดี, -อดีต, -ดีกว่านี้, -ดีขึ้น
สนุก น่าสนใจ: สนุก, น่าสนใจ, น่าติดตาม, เพลิดเพลิน, ไม่น่าเบื่อ, interesting, fun, enjoy, enjoyed
เข้าใจง่าย: เข้าใจง่าย, เข้าใจได้ง่าย, เข้าใจเนื้อหาได้ง่าย, ไม่ยาก, ไม่ซับซ้อน, easy to follow, easy to understand
ได้ความรู้ ใช้ได้จริง: ได้ความรู้, มีประโยชน์, เป็นประโยชน์, มีสาระ, สาระดี, นำไปใช้, ปรับใช้, ชีวิตประจำวัน, ตอบโจทย์, เหมาะแก่การเรียนรู้, useful, helpful, helped, practical
ภาพและสื่อดี: ภาพสวย, สวยงาม, สื่อการสอนน่าสนใจ, สื่อการสอนดี, ทันสมัย, beautiful
ชอบ แนะนำต่อ: ชอบ, แนะนำให้, บอกต่อ, like it, liked it, love, recommend, -รับผิดชอบ, -ชอบธรรม
ใช้งานง่าย: ใช้งานง่าย, ใช้ง่าย, สะดวก, user-friendly, intuitive, easy to use",
		'improve' => "ระบบมีปัญหา: รวน, ร่วน, ค้าง, กระตุก, โหลดช้า, โหลดนาน, บัค, บั๊ก, ขัดข้อง, เข้าไม่ได้, กดไม่ได้, เปิดไม่ได้, bug, error, slow, lag, crash
ยาก สับสน: ยาก, งง, สับสน, ซับซ้อน, ไม่เข้าใจ, difficult, confusing, complicated, -อยาก, -ยากจน, -ยากลำบาก
ง่ายเกินไป: ง่ายเกิน, ง่ายไป, too easy
น่าเบื่อ ยาวเกินไป: น่าเบื่อ, ไม่สนุก, ไม่น่าสนใจ, ยาวไป, ยาวเกิน, นานไป, นานเกิน, ช้าไป, boring, too long
ภาพหรือเสียงไม่ชัด: ไม่ได้ยิน, เสียงเบา, เสียงดังเกิน, เสียงไม่ชัด, ภาพไม่ชัด, ภาพแตก, ภาพเบลอ
เนื้อหาผิดหรือไม่ครบ: สะกดผิด, พิมพ์ผิด, เนื้อหาผิด, เฉลยผิด, เนื้อหาน้อย, ไม่ครบ
ข้อเสนอแนะ: ควรปรับ, ควรเพิ่ม, ควรมี, อยากให้มี, อยากให้เพิ่ม, อยากให้ปรับ, น่าจะมี, ปรับปรุง, ดีกว่านี้, can be better, could be better",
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
	 * @return array{praise:string,improve:string} The saved dictionary, or the built-in one for a side left empty.
	 */
	public static function text(): array {
		$saved = (array) get_option( self::OPTION, array() );
		$text  = array();
		foreach ( self::SIDES as $side ) {
			$text[ $side ] = '' !== trim( (string) ( $saved[ $side ] ?? '' ) ) ? (string) $saved[ $side ] : self::DEFAULTS[ $side ];
		}
		return $text;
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
			$groups         = self::parse( $text );
			$lines          = count( array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' ) );
			$clean[ $side ] = implode(
				"\n",
				array_map(
					static function ( array $group ): string {
						return $group['name'] . ': ' . implode( ', ', array_merge( $group['words'], array_map( static function ( string $word ): string { return '-' . $word; }, $group['except'] ) ) );
					},
					$groups
				)
			);
			if ( count( $groups ) < $lines ) {
				add_settings_error( self::OPTION, 'lines_' . $side, __( 'คลังคำบางบรรทัดไม่ได้บันทึก แต่ละบรรทัดต้องเป็น "ชื่อกลุ่ม: คำ, คำ" ชื่อไม่ซ้ำกัน และไม่เกิน 30 กลุ่ม', 'tutorlms-analytics' ) );
			}
		}
		return $clean;
	}

	/**
	 * @return array<int,array{name:string,words:string[],except:string[]}>
	 */
	public static function parse( string $text ): array {
		$groups = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$parts = explode( ':', $line, 2 );
			$name  = mb_substr( trim( $parts[0] ), 0, self::MAX_LENGTH );
			if ( '' === $name || ! isset( $parts[1] ) || isset( $groups[ $name ] ) || count( $groups ) >= self::MAX_GROUPS ) {
				continue;
			}
			$words  = array();
			$except = array();
			foreach ( array_slice( explode( ',', $parts[1] ), 0, self::MAX_WORDS ) as $word ) {
				$word = trim( $word );
				$skip = 0 === strpos( $word, '-' );
				$word = mb_strtolower( mb_substr( $skip ? ltrim( $word, '- ' ) : $word, 0, self::MAX_LENGTH ) );
				if ( '' !== $word ) {
					$skip ? $except[] = $word : $words[] = $word;
				}
			}
			if ( ! empty( $words ) ) {
				$groups[ $name ] = array( 'name' => $name, 'words' => array_values( array_unique( $words ) ), 'except' => array_values( array_unique( $except ) ) );
			}
		}
		return array_values( $groups );
	}

	/**
	 * Does the text use one of the group's words, other than right after "not"?
	 *
	 * @param array{name:string,words:string[],except:string[]} $group
	 */
	public static function matches( string $text, array $group ): bool {
		$text  = str_replace( $group['except'], ' ', mb_strtolower( $text ) );
		$words = array_map(
			static function ( string $word ): string {
				$quoted = preg_quote( $word, '/' );
				// English is matched as whole words, with a stretched last letter allowed ("goodddd"). Thai has no word gaps.
				return preg_match( '/^[\x20-\x7E]+$/', $word ) ? '(?<![a-z])' . $quoted . ( ctype_alpha( substr( $word, -1 ) ) ? '+' : '' ) . '(?![a-z])' : $quoted;
			},
			$group['words']
		);
		return 1 === preg_match( '/(?<!ไม่)(?<!ไม่ )(?<!ไม่ค่อย)(?<!ไม่ได้)(?<!ไม่เคย)(?<!not )(?<!not very )(?<!not so )(?<!n\'t )(?:' . implode( '|', $words ) . ')/u', $text );
	}
}
