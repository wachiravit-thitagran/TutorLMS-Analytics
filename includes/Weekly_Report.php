<?php
declare(strict_types=1);

namespace TutorLMS_Analytics;

/**
 * Weekly summary email for administrators. Off until someone turns it on; totals only, never a learner's name.
 */
class Weekly_Report {

	public const OPTION    = 'tutorlms_analytics_weekly';
	public const CRON_HOOK = 'tutorlms_analytics_weekly_report';

	private const PAGE           = 'tutorlms-analytics-weekly';
	private const GROUP          = 'tutorlms_analytics_weekly_group';
	private const ACTION         = 'tutorlms_analytics_weekly_test';
	private const MAX_RECIPIENTS = 10;

	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'send' ), 10, 0 ); // 0: WordPress would pass an empty string.
		add_action( 'admin_menu', array( $this, 'add_page' ), 21 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_test' ) );

		$enabled = self::settings()['enabled'];
		$next    = wp_next_scheduled( self::CRON_HOOK );
		if ( $enabled && ! $next ) {
			$monday = new \DateTimeImmutable( 'next monday 08:00', wp_timezone() );
			wp_schedule_event( $monday->getTimestamp(), 'weekly', self::CRON_HOOK );
		} elseif ( ! $enabled && $next ) {
			wp_unschedule_hook( self::CRON_HOOK );
		}
	}

	/**
	 * @return array{enabled:bool,recipients:string[]}
	 */
	public static function settings(): array {
		$saved = (array) get_option( self::OPTION, array() );
		return array( 'enabled' => ! empty( $saved['enabled'] ), 'recipients' => (array) ( $saved['recipients'] ?? array() ) );
	}

	public function add_page(): void {
		add_submenu_page( 'tutor', __( 'รายงานรายสัปดาห์', 'tutorlms-analytics' ), __( 'รายงานรายสัปดาห์', 'tutorlms-analytics' ), 'manage_options', self::PAGE, array( $this, 'render_page' ) );
	}

	public function register_setting(): void {
		register_setting( self::GROUP, self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize' ), 'show_in_rest' => false ) );
	}

	/**
	 * @param mixed $input Form values, or an already clean array when WordPress sanitizes a new option twice.
	 * @return array{enabled:bool,recipients:string[]}
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$lines = $input['recipients'] ?? '';
		$lines = is_array( $lines ) ? $lines : (array) preg_split( '/[\s,;]+/', (string) $lines, -1, PREG_SPLIT_NO_EMPTY );
		$valid = array_values( array_unique( array_filter( array_map( 'sanitize_email', $lines ), 'is_email' ) ) );
		if ( count( $valid ) < count( array_unique( $lines ) ) ) {
			add_settings_error( self::OPTION, 'recipients', __( 'มีอีเมลบางรายการไม่ถูกต้อง ระบบจึงไม่ได้บันทึกรายการนั้น', 'tutorlms-analytics' ) );
		}
		if ( count( $valid ) > self::MAX_RECIPIENTS ) {
			$valid = array_slice( $valid, 0, self::MAX_RECIPIENTS );
			/* translators: %d: number of addresses. */
			add_settings_error( self::OPTION, 'recipients_max', sprintf( __( 'บันทึกได้ไม่เกิน %d อีเมล', 'tutorlms-analytics' ), self::MAX_RECIPIENTS ) );
		}
		$enabled = ! empty( $input['enabled'] );
		if ( $enabled && empty( $valid ) ) {
			$enabled = false;
			add_settings_error( self::OPTION, 'enabled', __( 'กรุณาใส่อีเมลผู้รับอย่างน้อย 1 รายการก่อนเปิดใช้งาน', 'tutorlms-analytics' ) );
		}
		return array( 'enabled' => $enabled, 'recipients' => $valid );
	}

	/**
	 * Plain-text summary of the seven full days before today.
	 */
	public function build(): string {
		global $wpdb;

		$today = current_time( 'Y-m-d' );
		$range = new Date_Range( gmdate( 'Y-m-d', (int) strtotime( $today . ' -7 days' ) ), gmdate( 'Y-m-d', (int) strtotime( $today . ' -1 day' ) ) );
		$kpis  = ( new Analytics_Service() )->overview_kpis( 0, $range );
		$line  = static function ( string $label, array $kpi ): string {
			/* translators: 1: label, 2: this week, 3: the week before. */
			return sprintf( __( '- %1$s: %2$s (สัปดาห์ก่อนหน้า %3$s)', 'tutorlms-analytics' ), $label, number_format( (float) $kpi['value'] ), number_format( (float) $kpi['previous'] ) );
		};

		$reviews = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT c.comment_ID) AS total, AVG(r.meta_value) AS stars FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->commentmeta} r ON r.comment_id = c.comment_ID AND r.meta_key = 'tutor_rating'
				WHERE c.comment_type = 'tutor_course_rating' AND c.comment_approved IN ('approved', '1') AND c.comment_date BETWEEN %s AND %s",
				$range->start_sql(),
				$range->end_sql()
			),
			ARRAY_A
		);
		$sentiment = ( new Sentiment() )->get_summary();
		$total     = (int) ( $reviews['total'] ?? 0 );
		$lines     = array(
			/* translators: 1: first day, 2: last day. */
			sprintf( __( 'สรุปการเรียนระหว่างวันที่ %1$s ถึง %2$s', 'tutorlms-analytics' ), $range->from(), $range->to() ),
			'',
			$line( __( 'สมัครเรียนใหม่', 'tutorlms-analytics' ), $kpis['new_enrollments'] ),
			$line( __( 'เรียนจบ', 'tutorlms-analytics' ), $kpis['completions'] ),
			$total > 0
				/* translators: 1: number of reviews, 2: average stars. */
				? sprintf( __( '- รีวิวใหม่: %1$d รายการ เฉลี่ย %2$s ดาว', 'tutorlms-analytics' ), $total, number_format( (float) $reviews['stars'], 1 ) )
				: __( '- รีวิวใหม่: ไม่มี', 'tutorlms-analytics' ),
			/* translators: 1: percent, 2: percent, 3: number of reviews. */
			sprintf( __( '- ความรู้สึกจากรีวิวทั้งหมดที่ผ่านมา: เชิงบวก %1$s%% เชิงลบ %2$s%% (จาก %3$d รีวิว)', 'tutorlms-analytics' ), number_format( (float) $sentiment['kpis']['positive']['value'], 1 ), number_format( (float) $sentiment['kpis']['negative']['value'], 1 ), $sentiment['kpis']['analysed']['value'] ),
			'',
			__( 'ดูรายละเอียด (ต้องเข้าสู่ระบบ):', 'tutorlms-analytics' ),
			admin_url( 'admin.php?page=tutorlms-analytics' ),
			'',
			__( 'อีเมลนี้มีเฉพาะตัวเลขรวม ไม่มีข้อมูลรายบุคคล ปิดได้ที่ Tutor LMS → รายงานรายสัปดาห์', 'tutorlms-analytics' ),
		);
		return implode( "\n", $lines );
	}

	/**
	 * @param string[]|null $recipients Null for the saved list. Each gets a separate email, so nobody sees the others.
	 */
	public function send( ?array $recipients = null ): bool {
		$settings = self::settings();
		if ( null === $recipients ) {
			$recipients = $settings['enabled'] ? $settings['recipients'] : array();
		}
		if ( empty( $recipients ) ) {
			return false;
		}
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] สรุปการเรียนรายสัปดาห์', 'tutorlms-analytics' ), wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
		$body    = $this->build();
		$sent    = true;
		foreach ( $recipients as $recipient ) {
			$sent = wp_mail( $recipient, $subject, $body ) && $sent;
		}
		return $sent;
	}

	/** "Send me a test": only ever goes to the signed-in administrator. */
	public function handle_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'คุณไม่มีสิทธิ์ใช้งานหน้านี้', 'tutorlms-analytics' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$sent = $this->send( array( wp_get_current_user()->user_email ) );
		set_transient( self::ACTION . get_current_user_id(), $sent ? 'success' : 'error', 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$next     = wp_next_scheduled( self::CRON_HOOK );
		$result   = get_transient( self::ACTION . get_current_user_id() );
		delete_transient( self::ACTION . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'รายงานรายสัปดาห์', 'tutorlms-analytics' ); ?></h1>
			<p><?php esc_html_e( 'ส่งอีเมลสรุปตัวเลขรวมทุกวันจันทร์เวลาประมาณ 08:00 น. ไม่มีชื่อหรือข้อมูลรายบุคคลของผู้เรียน', 'tutorlms-analytics' ); ?></p>
			<?php settings_errors(); ?>
			<?php if ( $result ) : ?>
				<div class="notice notice-<?php echo 'success' === $result ? 'success' : 'error'; ?>"><p>
					<?php 'success' === $result ? esc_html_e( 'ส่งอีเมลทดสอบให้ระบบอีเมลแล้ว กรุณาตรวจกล่องจดหมายของคุณ', 'tutorlms-analytics' ) : esc_html_e( 'ส่งอีเมลไม่สำเร็จ กรุณาตรวจการตั้งค่าอีเมลของเว็บไซต์', 'tutorlms-analytics' ); ?>
				</p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'สถานะ', 'tutorlms-analytics' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'ส่งรายงานทุกสัปดาห์', 'tutorlms-analytics' ); ?></label>
							<?php if ( $next ) : ?>
								<p class="description"><?php echo esc_html( sprintf( /* translators: %s: date and time. */ __( 'ส่งครั้งถัดไป %s', 'tutorlms-analytics' ), wp_date( 'j M Y H:i', $next ) ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tla-weekly-recipients"><?php esc_html_e( 'อีเมลผู้รับ', 'tutorlms-analytics' ); ?></label></th>
						<td>
							<textarea class="regular-text" rows="4" id="tla-weekly-recipients" name="<?php echo esc_attr( self::OPTION ); ?>[recipients]" aria-describedby="tla-weekly-help"><?php echo esc_textarea( implode( "\n", $settings['recipients'] ) ); ?></textarea>
							<p class="description" id="tla-weekly-help"><?php echo esc_html( sprintf( /* translators: %d: number of addresses. */ __( 'บรรทัดละ 1 อีเมล ไม่เกิน %d รายการ', 'tutorlms-analytics' ), self::MAX_RECIPIENTS ) ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'ตัวอย่างเนื้อหา', 'tutorlms-analytics' ); ?></h2>
			<pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;white-space:pre-wrap;max-width:760px"><?php echo esc_html( $this->build() ); ?></pre>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php submit_button( __( 'ส่งทดสอบถึงฉัน', 'tutorlms-analytics' ), 'secondary', 'test', false ); ?>
			</form>
		</div>
		<?php
	}
}
