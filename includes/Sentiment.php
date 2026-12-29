<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Sentiment of course reviews, from our own inference API.
 *
 * A review being sent, edited or approved queues a background run, and an hourly run
 * catches whatever that missed. WP-Cron sends text that has no stored result yet; the dashboard only
 * reads stored results, so it stays fast and keeps working when the API is down.
 * Only the text is sent: no name, user ID or course.
 */
class Sentiment {

	public const OPTION    = 'tutorlms_analytics_sentiment';
	public const STATUS    = 'tutorlms_analytics_sentiment_status';
	public const CRON_HOOK = 'tutorlms_analytics_sentiment_run';
	public const META_KEY  = '_tla_sentiment';

	public const SAMPLE    = 'อาหารอร่อยมาก บริการดีเยี่ยม'; // Synthetic text for the connection test.

	private const LABELS      = array( 'pos', 'neu', 'neg' );
	private const MAX_CHARS   = 5000; // The API rejects longer text.
	private const MAX_LISTED  = 500;  // Newest reviews sent to the dashboard table.
	private const MAX_SECONDS = 20;   // Per run; the next run continues where this one stopped.

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
		if ( self::is_configured() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'hourly', self::CRON_HOOK );
		}
		// Tutor LMS 4.2.5 fires "before" for new and edited reviews, but "after" only for new ones.
		foreach ( array( 'tutor_before_rating_placed', 'tutor_after_rating_placed', 'tutor_course_review_approved' ) as $event ) {
			add_action( $event, array( $this, 'queue' ) );
		}
	}

	/**
	 * Run in the background a few seconds from now, so the learner never waits for the API.
	 * The argument keeps this apart from the hourly event: WordPress drops a single event
	 * that duplicates one due within 10 minutes.
	 */
	public function queue(): void {
		if ( self::is_configured() ) {
			wp_schedule_single_event( time() + 5, self::CRON_HOOK, array( 'review' ) );
		}
	}

	/**
	 * Connection settings. Constants in wp-config.php win over the settings page,
	 * so the key can be kept out of the database.
	 *
	 * @return array{base_url:string,api_key:string}
	 */
	public static function config(): array {
		$saved = (array) get_option( self::OPTION, array() );
		return array(
			'base_url' => untrailingslashit( defined( 'TUTORLMS_ANALYTICS_SENTIMENT_URL' ) ? (string) TUTORLMS_ANALYTICS_SENTIMENT_URL : (string) ( $saved['base_url'] ?? '' ) ),
			// A key from wp-config.php is only used with a URL from wp-config.php, never with one typed in wp-admin.
			'api_key'  => defined( 'TUTORLMS_ANALYTICS_SENTIMENT_KEY' )
				? ( defined( 'TUTORLMS_ANALYTICS_SENTIMENT_URL' ) ? (string) TUTORLMS_ANALYTICS_SENTIMENT_KEY : '' )
				: (string) ( $saved['api_key'] ?? '' ),
		);
	}

	public static function is_configured(): bool {
		$config = self::config();
		return '' !== $config['base_url'] && '' !== $config['api_key'];
	}

	/**
	 * What may leave the site: plain text without emails, links and long numbers
	 * (student ID, citizen ID, phone). Returns '' when no letters are left, e.g. "-".
	 */
	public static function clean_text( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		// Invisible characters could split a number. No NFKC here: it rewrites the Thai vowel "ำ" and changes what the model reads.
		$text = (string) preg_replace( '/\p{Cf}/u', '', $text );
		$text = (string) preg_replace(
			array( '/\S+[@＠]\S+/u', '#(?:https?://|www\.)\S+#iu', '#(?:[a-z0-9-]+\.)+[a-z]{2,}/\S*#iu', '#[(+]?\p{Nd}(?:[\s\p{Pd}.()/]{0,3}\p{Nd}){5,}#u' ),
			' ',
			$text
		);
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return preg_match( '/\p{L}/u', $text ) ? mb_substr( $text, 0, self::MAX_CHARS ) : '';
	}

	/**
	 * Label saved for this exact text, or null when it was never analysed or was edited since.
	 *
	 * @param mixed $stored Raw meta value.
	 */
	public static function stored_label( $stored, string $text ): ?string {
		$stored = maybe_unserialize( $stored );
		return is_array( $stored ) && md5( $text ) === ( $stored['hash'] ?? '' ) && in_array( $stored['label'] ?? null, self::LABELS, true ) ? $stored['label'] : null;
	}

	/**
	 * Ask the API about one text.
	 *
	 * @return array{label:string,score:float}|\WP_Error Error messages never contain the text or the key.
	 */
	public function predict( string $text ) {
		$config   = self::config();
		$response = wp_remote_post(
			$config['base_url'] . '/v1/sentiment-analysis',
			array(
				'timeout'     => 10,
				'redirection' => 0, // Never forward the key to another address.
				'headers'     => array(
					'apikey'       => $config['api_key'],
					'Content-Type' => 'application/json',
				),
				'body'        => (string) wp_json_encode( array( 'text' => $text ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'sentiment_unreachable', __( 'เชื่อมต่อ Sentiment API ไม่ได้', 'tutorlms-analytics' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new \WP_Error( 'sentiment_denied', __( 'Sentiment API ปฏิเสธการเข้าถึง ตรวจสอบ API Key และ IP ที่อนุญาต', 'tutorlms-analytics' ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! in_array( $body['label'] ?? null, self::LABELS, true ) || ! is_numeric( $body['score'] ?? null ) ) {
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'sentiment_bad_response', sprintf( __( 'Sentiment API ตอบกลับไม่ถูกต้อง (HTTP %d) ตรวจสอบ API Base URL', 'tutorlms-analytics' ), $code ) );
		}
		return array( 'label' => $body['label'], 'score' => (float) $body['score'] );
	}

	/**
	 * Analyse reviews and written survey answers that are new or were edited since the last run.
	 */
	public function run(): void {
		if ( ! self::is_configured() ) {
			return;
		}
		$started = time();
		$done    = 0;
		$error   = '';
		$reviews = $this->reviews();
		foreach ( $reviews as $review ) {
			if ( '' === $review['text'] || null !== $review['label'] ) {
				continue;
			}
			if ( time() - $started >= self::MAX_SECONDS ) {
				break;
			}
			$result = $this->predict( $review['text'] );
			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
				break; // Down or misconfigured: the rest would fail too. The next run retries.
			}
			update_comment_meta( $review['id'], self::META_KEY, $result + array( 'hash' => md5( $review['text'] ) ) );
			++$done;
		}
		foreach ( '' === $error ? ( new Providers\Survey_Provider() )->open_answers() : array() as $answer ) {
			if ( null !== $answer['label'] ) {
				continue;
			}
			if ( time() - $started >= self::MAX_SECONDS ) {
				break;
			}
			$result = $this->predict( $answer['text'] );
			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
				break;
			}
			update_user_meta( $answer['user_id'], Providers\Survey_Provider::SENTIMENT_KEY . $answer['id'], $result + array( 'hash' => md5( $answer['text'] ) ) );
			++$done;
		}
		$grouped = 0;
		if ( '' === $error && ! Review_Groups::is_configured() ) { // The LLM, when set up, makes the groups instead.
			list( 'done' => $grouped, 'error' => $error ) = ( new Group_Matches() )->run( $reviews );
		}
		update_option( self::STATUS, array( 'time' => time(), 'done' => $done, 'error' => $error ), false );
		if ( $done + $grouped > 0 ) {
			Stats_Cache::flush();
		}
	}

	/**
	 * Analyse every review again, for use after the API changed its model.
	 *
	 * @return \WP_Error|null Error when the API does not answer; the old results are then kept.
	 */
	public function run_all() {
		$test = $this->predict( self::SAMPLE );
		if ( is_wp_error( $test ) ) {
			return $test;
		}
		delete_metadata( 'comment', 0, self::META_KEY, '', true );
		delete_metadata( 'post', 0, Group_Matches::META_KEY, '', true );
		foreach ( ( new Providers\Survey_Provider() )->open_answers() as $answer ) {
			delete_user_meta( $answer['user_id'], Providers\Survey_Provider::SENTIMENT_KEY . $answer['id'] );
		}
		$this->run();
		return null;
	}

	/**
	 * Everything the dashboard shows, for one course or (0) for all of them.
	 * Covers all reviews, not the selected date range.
	 */
	public function get_summary( int $course_id = 0 ): array {
		$empty   = array( 'pos' => 0, 'neu' => 0, 'neg' => 0 );
		$counts  = $empty;
		$pending = 0;
		$no_text = 0;
		$stars   = array_fill( 1, 5, $empty );
		$months  = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$months[ gmdate( 'Y-m', (int) strtotime( gmdate( 'Y-m-01' ) . " -{$i} months" ) ) ] = $empty;
		}
		$courses = array();
		$list    = array();
		$reviews = $this->reviews( $course_id );

		// Each course has its own groups from the LLM, or the shared dictionary until it has any.
		// Groups of the same name count together when several courses are shown.
		$texts = array();
		foreach ( $reviews as $review ) {
			if ( '' !== $review['text'] ) {
				$texts[ $review['course_id'] ][ Review_Groups::text_key( $review['text'] ) ] = true;
			}
		}
		$groups     = array(); // By key, e.g. "praise-0": side, name and number of reviews.
		$dictionary = array(); // By the same key: the words to look for.
		$by_text    = array(); // Course => text key => group keys.
		$by_meaning = array(); // Course => text key => side and name of each group, for texts without any of the words.
		$sources    = array();
		$key_of     = static function ( string $side, string $name ) use ( &$groups ): string {
			$next = 0;
			foreach ( $groups as $key => $group ) {
				if ( $side === $group['side'] ) {
					if ( mb_strtolower( $name ) === mb_strtolower( $group['name'] ) ) {
						return $key;
					}
					++$next;
				}
			}
			$groups[ "{$side}-{$next}" ] = array( 'key' => "{$side}-{$next}", 'side' => $side, 'name' => $name, 'count' => 0 );
			return "{$side}-{$next}";
		};
		foreach ( $texts as $id => $keys ) {
			$by_text[ $id ] = array();
			$stored         = Review_Groups::stored( $id );
			if ( Review_Groups::is_configured() && count( $keys ) < Review_Groups::MIN_TEXTS ) {
				$sources['few'] = true;
			} elseif ( null !== $stored ) {
				$sources['llm'] = true;
				foreach ( $stored['groups'] as $group ) {
					$key = $key_of( $group['side'], $group['name'] );
					foreach ( $group['texts'] as $text_key ) {
						$by_text[ $id ][ $text_key ][] = $key;
					}
				}
			} else {
				unset( $by_text[ $id ] );
				$by_meaning[ $id ] = Group_Matches::stored( $id );
				if ( ! isset( $sources['words'] ) ) {
					$sources['words'] = true;
					foreach ( Keywords::text() as $side => $lines ) {
						foreach ( Keywords::parse( $lines ) as $group ) {
							$dictionary[ $key_of( $side, $group['name'] ) ] = $group;
						}
					}
				}
			}
		}

		foreach ( $reviews as $review ) {
			$id = $review['course_id'];
			if ( ! isset( $courses[ $id ] ) ) {
				$courses[ $id ] = array( 'id' => $id, 'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), 'pending' => 0 ) + $empty;
			}
			if ( '' === $review['text'] ) {
				++$no_text;
				continue;
			}
			if ( isset( $by_text[ $id ] ) ) {
				$tags = $by_text[ $id ][ Review_Groups::text_key( $review['text'] ) ] ?? array();
			} else {
				$tags = array_keys( array_filter( $dictionary, static function ( array $group ) use ( $review ): bool { return Keywords::matches( $review['text'], $group ); } ) );
				if ( empty( $tags ) ) {
					foreach ( $by_meaning[ $id ][ Review_Groups::text_key( $review['text'] ) ] ?? array() as $group ) {
						$tags[]             = $key_of( $group[0], $group[1] );
						$sources['meaning'] = true;
					}
				}
			}
			foreach ( $tags as $key ) {
				++$groups[ $key ]['count'];
			}
			$label = $review['label'];
			if ( null === $label ) {
				++$pending;
				++$courses[ $id ]['pending'];
			} else {
				++$counts[ $label ];
				++$courses[ $id ][ $label ];
				++$stars[ max( 1, min( 5, (int) round( $review['rating'] ) ) ) ][ $label ];
				$month = substr( $review['date'], 0, 7 );
				if ( isset( $months[ $month ] ) ) {
					++$months[ $month ][ $label ];
				}
			}
			if ( count( $list ) < self::MAX_LISTED ) {
				$list[] = array(
					'text'   => mb_strlen( $review['text'] ) > 300 ? mb_substr( $review['text'], 0, 300 ) . '…' : $review['text'],
					'course' => $courses[ $id ]['title'],
					'rating' => $review['rating'],
					'label'  => $label,
					'tags'   => $tags,
					'date'   => substr( $review['date'], 0, 10 ),
				);
			}
		}

		$analysed = array_sum( $counts );
		foreach ( $courses as $id => $course ) {
			$total                      = $course['pos'] + $course['neu'] + $course['neg'];
			$courses[ $id ]['analysed'] = $total;
			$courses[ $id ]['pos_pct']  = $total > 0 ? round( $course['pos'] / $total * 100, 1 ) : 0.0;
			$courses[ $id ]['neg_pct']  = $total > 0 ? round( $course['neg'] / $total * 100, 1 ) : 0.0;
		}

		return array(
			'configured' => self::is_configured(),
			'counts'     => $counts,
			'pending'    => $pending,
			'no_text'    => $no_text,
			'kpis'       => array(
				'positive' => array( 'value' => $analysed > 0 ? $counts['pos'] / $analysed * 100 : 0, 'format' => 'pct' ),
				'negative' => array( 'value' => $analysed > 0 ? $counts['neg'] / $analysed * 100 : 0, 'format' => 'pct' ),
				'analysed' => array( 'value' => $analysed, 'format' => 'number' ),
				'pending'  => array( 'value' => $pending, 'format' => 'number' ),
			),
			'by_star'    => $stars,
			'by_month'   => $months,
			'courses'    => array_values( $courses ),
			'keywords'   => array_values( $groups ),
			'group_from' => array_keys( $sources ), // "llm", "words", "meaning" (compared by the API) and "few" (too few reviews to group).
			'reviews'    => $list,
		);
	}

	/**
	 * Approved reviews, newest first, with the stored label (null = not analysed, or edited since).
	 *
	 * ponytail: reads every review in one query; add a LIMIT and paging past a few thousand reviews.
	 *
	 * @return array<int,array{id:int,course_id:int,date:string,text:string,rating:float,label:?string}>
	 */
	public function reviews( int $course_id = 0 ): array {
		global $wpdb;

		$where = "c.comment_type = 'tutor_course_rating' AND c.comment_approved IN ('approved', '1')";
		if ( $course_id > 0 ) {
			$where .= $wpdb->prepare( ' AND c.comment_post_ID = %d', $course_id );
		}
		$rows = $wpdb->get_results(
			"SELECT c.comment_ID AS id, c.comment_post_ID AS course_id, c.comment_date AS date, c.comment_content AS content, MAX(r.meta_value) AS rating, MAX(s.meta_value) AS sentiment
			FROM {$wpdb->comments} c
			INNER JOIN {$wpdb->commentmeta} r ON r.comment_id = c.comment_ID AND r.meta_key = 'tutor_rating'
			LEFT JOIN {$wpdb->commentmeta} s ON s.comment_id = c.comment_ID AND s.meta_key = '" . self::META_KEY . "'
			WHERE {$where}
			GROUP BY c.comment_ID, c.comment_post_ID, c.comment_date, c.comment_content
			ORDER BY c.comment_ID DESC",
			ARRAY_A
		);

		$reviews = array();
		foreach ( (array) $rows as $row ) {
			$text      = self::clean_text( (string) $row['content'] );
			$reviews[] = array(
				'id'        => (int) $row['id'],
				'course_id' => (int) $row['course_id'],
				'date'      => (string) $row['date'],
				'text'      => $text,
				'rating'    => (float) $row['rating'],
				'label'     => self::stored_label( $row['sentiment'], $text ),
			);
		}
		return $reviews;
	}
}
