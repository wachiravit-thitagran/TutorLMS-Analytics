<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Puts reviews that use none of the dictionary's words into the administrator's groups by meaning.
 *
 * The words of each group (see Keywords) are also its examples: our own inference API compares a review
 * with them and returns the groups that mean the same. Results are stored per course; the dashboard only
 * reads them. Only cleaned text is sent, and the call log keeps counts, never text.
 */
class Group_Matches {

	public const META_KEY = '_tla_group_matches'; // On the course.
	public const LOG      = 'tutorlms_analytics_group_log';

	private const BATCH       = 20;  // The API's limit per request.
	private const MAX_CHARS   = 500; // The API's limit per text.
	private const MAX_LOG     = 50;
	private const MAX_SECONDS = 20;  // No new request is started after this; the next run continues.

	public function register(): void {
		// New groups or words change every answer.
		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $event ) {
			add_action( $event . Keywords::OPTION, array( new Sentiment(), 'queue' ), 10, 0 );
		}
	}

	/**
	 * Stored answers belong to one version of the dictionary.
	 */
	private static function signature(): string {
		return md5( implode( '|', Keywords::text() ) );
	}

	/**
	 * @return array<string,array<int,array{0:string,1:string}>> Side and name of each group, by Review_Groups::text_key(). An empty list: asked, no group fits.
	 */
	public static function stored( int $course_id ): array {
		$stored = get_post_meta( $course_id, self::META_KEY, true );
		return is_array( $stored ) && self::signature() === ( $stored['signature'] ?? '' ) && is_array( $stored['texts'] ?? null ) ? $stored['texts'] : array();
	}

	/**
	 * Ask about every review text that no dictionary word matches and that has no stored answer.
	 *
	 * @param array<int,array{course_id:int,text:string}> $reviews From Sentiment::reviews().
	 * @return array{done:int,error:string}
	 */
	public function run( array $reviews ): array {
		$groups = array();
		foreach ( Keywords::text() as $side => $lines ) {
			foreach ( Keywords::parse( $lines ) as $group ) {
				$groups[] = $group + array( 'side' => $side );
			}
		}
		$courses = array();
		foreach ( $reviews as $review ) {
			if ( '' === $review['text'] ) {
				continue;
			}
			foreach ( $groups as $group ) {
				if ( Keywords::matches( $review['text'], $group ) ) {
					continue 2;
				}
			}
			$courses[ $review['course_id'] ][ Review_Groups::text_key( $review['text'] ) ] = mb_substr( $review['text'], 0, self::MAX_CHARS );
		}

		$started = time();
		$done    = 0;
		$log     = array();
		$error   = '';
		foreach ( $courses as $course_id => $texts ) {
			$answers = array_intersect_key( self::stored( $course_id ), $texts ); // Drops reviews that are gone.
			foreach ( array_chunk( array_diff_key( $texts, $answers ), self::BATCH, true ) as $batch ) {
				if ( time() - $started >= self::MAX_SECONDS ) {
					break 2;
				}
				$asked   = microtime( true );
				$matches = $this->ask( array_values( $batch ), array_column( $groups, 'words' ) );
				$error   = is_wp_error( $matches ) ? $matches->get_error_message() : '';
				$log[]   = array(
					'time'    => time(),
					'course'  => $course_id,
					'texts'   => count( $batch ),
					'matched' => '' === $error ? count( array_filter( $matches ) ) : 0,
					'seconds' => round( microtime( true ) - $asked, 1 ),
					'error'   => $error,
				);
				if ( '' !== $error ) {
					break 2; // Down or misconfigured: the rest would fail too. The next run retries.
				}
				foreach ( array_keys( $batch ) as $i => $key ) {
					$answers[ $key ] = array_map( static function ( int $index ) use ( $groups ): array { return array( $groups[ $index ]['side'], $groups[ $index ]['name'] ); }, $matches[ $i ] );
				}
				update_post_meta( $course_id, self::META_KEY, wp_slash( array( 'signature' => self::signature(), 'texts' => $answers ) ) );
				$done += count( $batch );
			}
		}
		if ( ! empty( $log ) ) {
			update_option( self::LOG, array_slice( array_merge( array_reverse( $log ), (array) get_option( self::LOG, array() ) ), 0, self::MAX_LOG ), false );
		}
		return array( 'done' => $done, 'error' => $error );
	}

	/**
	 * @param string[]   $texts  Cleaned review texts.
	 * @param string[][] $groups Example words of each group.
	 * @return int[][]|\WP_Error Group indexes for each text. Error messages never contain the text or the key.
	 */
	public function ask( array $texts, array $groups ) {
		$config   = Sentiment::config();
		$response = wp_remote_post(
			$config['base_url'] . '/v1/group-assignment',
			array(
				'timeout'     => 30,
				'redirection' => 0, // Never forward the key to another address.
				'headers'     => array(
					'apikey'       => $config['api_key'],
					'Content-Type' => 'application/json',
				),
				'body'        => (string) wp_json_encode( array( 'texts' => $texts, 'groups' => $groups ), JSON_UNESCAPED_UNICODE ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'groups_unreachable', __( 'จัดรีวิวเข้ากลุ่มไม่ได้: เชื่อมต่อ API ไม่ได้ หรือใช้เวลานานเกินไป', 'tutorlms-analytics' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 413 === $code ) {
			return new \WP_Error( 'groups_too_large', __( 'จัดรีวิวเข้ากลุ่มไม่ได้: คลังคำยาวเกินที่ API รับได้ กรุณาลดจำนวนคำ', 'tutorlms-analytics' ) );
		}
		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$matches = is_array( $body ) ? ( $body['matches'] ?? null ) : null;
		$valid   = 200 === $code && is_array( $matches ) && array_keys( $matches ) === array_keys( $texts );
		foreach ( $valid ? $matches : array() as $indexes ) {
			$valid = $valid && is_array( $indexes ) && array() === array_filter( $indexes, static function ( $index ) use ( $groups ): bool { return ! is_int( $index ) || ! isset( $groups[ $index ] ); } );
		}
		if ( ! $valid ) {
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'groups_bad_response', sprintf( __( 'จัดรีวิวเข้ากลุ่มไม่ได้: API ตอบกลับไม่ถูกต้อง (HTTP %d) ตรวจสอบว่า API เป็นรุ่น 0.2.0 ขึ้นไป', 'tutorlms-analytics' ), $code ) );
		}
		return $matches;
	}
}
