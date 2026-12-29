<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Settings page for the Sentiment API and the LLM that groups reviews: base URL, API key, connection test and run-now.
 */
class Sentiment_Settings {

	private const PAGE   = 'tutorlms-analytics-sentiment';
	private const GROUP  = 'tutorlms_analytics_sentiment_group';
	private const ACTION = 'tutorlms_analytics_sentiment_action';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_action' ) );
	}

	public function add_page(): void {
		add_submenu_page(
			'tutor',
			__( 'ตั้งค่า Sentiment API', 'tutorlms-analytics' ),
			__( 'ตั้งค่า Sentiment API', 'tutorlms-analytics' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Sentiment::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * @param mixed $input Raw form values.
	 * @return array{base_url:string,api_key:string}
	 */
	public function sanitize( $input ): array {
		return self::clean_connection( is_array( $input ) ? $input : array(), Sentiment::OPTION );
	}

	/**
	 * Base URL and API key of either API, checked against what is saved in $option.
	 *
	 * @return array{base_url:string,api_key:string}
	 */
	public static function clean_connection( array $input, string $option ): array {
		$saved = (array) get_option( $option, array() );
		$clean = array(
			'base_url' => (string) ( $saved['base_url'] ?? '' ),
			'api_key'  => (string) ( $saved['api_key'] ?? '' ),
		);

		$url    = untrailingslashit( trim( (string) ( $input['base_url'] ?? '' ) ) );
		$parts  = (array) parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		// The key and review text travel in this request, so plain http is for local development only.
		$allowed = '' !== $host && ( 'https' === $scheme || ( 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) );
		if ( '' === $url ) {
			$clean['base_url'] = '';
		} elseif ( ! $allowed || isset( $parts['user'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			add_settings_error( $option, 'base_url', __( 'API Base URL ต้องขึ้นต้นด้วย https:// และไม่มี ? หรือ # ระบบยังใช้ค่าเดิม', 'tutorlms-analytics' ) );
		} else {
			$clean['base_url'] = esc_url_raw( $url );
		}

		// A saved key belongs to the server it was entered for: any URL change, clearing included, drops it.
		if ( '' !== $clean['api_key'] && (string) ( $saved['base_url'] ?? '' ) !== $clean['base_url'] ) {
			$clean['api_key'] = '';
			if ( '' === trim( (string) ( $input['api_key'] ?? '' ) ) ) {
				add_settings_error( $option, 'api_key', __( 'เปลี่ยน API Base URL แล้ว กรุณาใส่ API Key ใหม่', 'tutorlms-analytics' ), 'warning' );
			}
		}

		// The page never prints the key, so an empty field means "keep it".
		$key = trim( (string) ( $input['api_key'] ?? '' ) );
		if ( ! empty( $input['delete_key'] ) ) {
			$clean['api_key'] = '';
		} elseif ( '' !== $key ) {
			if ( preg_match( '/^[\x21-\x7E]{1,512}$/', $key ) ) {
				$clean['api_key'] = $key;
			} else {
				add_settings_error( $option, 'api_key', __( 'API Key มีอักขระที่ใช้ไม่ได้ จึงไม่ได้บันทึก', 'tutorlms-analytics' ) );
			}
		}
		return $clean;
	}

	/**
	 * "Test connection" and "Analyse now" buttons.
	 */
	public function handle_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'คุณไม่มีสิทธิ์ใช้งานหน้านี้', 'tutorlms-analytics' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$sentiment = new Sentiment();
		if ( isset( $_POST['llm_test'] ) || isset( $_POST['llm_run'] ) ) {
			if ( ! Review_Groups::is_configured() ) {
				$message = array( 'error', __( 'กรุณาบันทึก API Base URL และ API Key ของ LLM ก่อน', 'tutorlms-analytics' ) );
			} elseif ( isset( $_POST['llm_run'] ) ) {
				Review_Groups::queue( 'all' );
				spawn_cron();
				$message = array( 'success', __( 'กำลังจัดกลุ่มใหม่อยู่เบื้องหลัง ผลจะขึ้นในสถานะด้านล่างเมื่อเสร็จ', 'tutorlms-analytics' ) );
			} else {
				$started = microtime( true );
				$result  = ( new Review_Groups() )->ask( Review_Groups::SAMPLE, array(), 45 );
				$message = is_wp_error( $result )
					? array( 'error', $result->get_error_message() )
					/* translators: 1: seconds, 2: group names. */
					: array( 'success', sprintf( __( 'เชื่อมต่อ LLM สำเร็จ ใช้เวลา %1$s วินาที กลุ่มที่ได้จากข้อความตัวอย่าง: %2$s', 'tutorlms-analytics' ), number_format( microtime( true ) - $started, 1 ), implode( ', ', array_column( $result, 'name' ) ) ) );
			}
		} elseif ( ! Sentiment::is_configured() ) {
			$message = array( 'error', __( 'กรุณาบันทึก API Base URL และ API Key ก่อน', 'tutorlms-analytics' ) );
		} elseif ( isset( $_POST['run'] ) || isset( $_POST['run_all'] ) ) {
			$failed  = null;
			if ( isset( $_POST['run_all'] ) ) {
				$failed = $sentiment->run_all();
			} else {
				$sentiment->run();
			}
			$status  = is_wp_error( $failed ) ? array( 'error' => $failed->get_error_message() ) : (array) get_option( Sentiment::STATUS, array() );
			$message = '' !== ( $status['error'] ?? '' )
				? array( 'error', $status['error'] )
				/* translators: %d: number of reviews and survey answers. */
				: array( 'success', sprintf( __( 'วิเคราะห์แล้ว %d ข้อความ', 'tutorlms-analytics' ), (int) ( $status['done'] ?? 0 ) ) );
		} else {
			$result  = $sentiment->predict( Sentiment::SAMPLE );
			$message = is_wp_error( $result )
				? array( 'error', $result->get_error_message() )
				/* translators: 1: sentiment label, 2: score. */
				: array( 'success', sprintf( __( 'เชื่อมต่อสำเร็จ ผลทดสอบ: %1$s (%2$s)', 'tutorlms-analytics' ), $result['label'], number_format( $result['score'], 2 ) ) );
		}
		set_transient( self::ACTION . get_current_user_id(), $message, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$config  = Sentiment::config();
		$summary = ( new Sentiment() )->get_summary();
		$status  = (array) get_option( Sentiment::STATUS, array() );
		$message = get_transient( self::ACTION . get_current_user_id() );
		delete_transient( self::ACTION . get_current_user_id() );
		$url_locked = defined( 'TUTORLMS_ANALYTICS_SENTIMENT_URL' );
		$key_locked = defined( 'TUTORLMS_ANALYTICS_SENTIMENT_KEY' );
		$page_group = self::GROUP;
		$action     = self::ACTION;
		require TUTORLMS_ANALYTICS_DIR . 'views/sentiment-settings.php';
	}
}
