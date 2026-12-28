<?php
declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sentiment Analysis tab, shared by the store-wide and single-course dashboards.
 *
 * @var int $course_id 0 on the store-wide dashboard.
 */
$tla_sentiment_status = (array) get_option( \TutorLMS_Analytics\Sentiment::STATUS, array() );
?>
	<section id="panel-sentiment" role="tabpanel" aria-labelledby="tab-sentiment" tabindex="0" hidden>
		<?php if ( current_user_can( 'manage_options' ) && ( ! \TutorLMS_Analytics\Sentiment::is_configured() || ! empty( $tla_sentiment_status['error'] ) ) ) : ?>
			<p class="tla-note">
				<?php echo esc_html( ! empty( $tla_sentiment_status['error'] ) ? $tla_sentiment_status['error'] : __( 'ยังไม่ได้ตั้งค่า Sentiment API', 'tutorlms-analytics' ) ); ?>
				<a class="tla-link" href="<?php echo esc_url( admin_url( 'admin.php?page=tutorlms-analytics-sentiment' ) ); ?>"><?php esc_html_e( 'ไปหน้าตั้งค่า', 'tutorlms-analytics' ); ?></a>
			</p>
		<?php endif; ?>
		<div data-section-body>
			<p class="tla-card-desc"><?php esc_html_e( 'โมเดลอ่านจากข้อความรีวิวและอาจผิดได้ ตัวเลขในแท็บนี้นับรีวิวทั้งหมด ไม่ขึ้นกับช่วงวันที่ที่เลือก', 'tutorlms-analytics' ); ?></p>
			<div class="tla-grid cols-4" id="tla-sentiment-kpis"></div>
			<div class="tla-grid cols-3">
				<?php
				tla_chart_card( 'chart-sentiment', __( 'ความรู้สึกจากข้อความรีวิว', 'tutorlms-analytics' ), __( 'จำนวนรีวิวที่มีข้อความ', 'tutorlms-analytics' ) );
				tla_chart_card( 'chart-sentiment-month', __( 'แนวโน้มรายเดือน', 'tutorlms-analytics' ), __( 'ย้อนหลัง 12 เดือน', 'tutorlms-analytics' ) );
				tla_chart_card( 'chart-sentiment-star', __( 'เทียบกับจำนวนดาว', 'tutorlms-analytics' ), __( 'ช่วยหารีวิวที่ให้ดาวสูงแต่ข้อความเป็นลบ', 'tutorlms-analytics' ) );
				?>
			</div>
			<?php
			if ( empty( $course_id ) ) {
				tla_panel_card( 'tla-sentiment-courses', __( 'เปรียบเทียบแต่ละคอร์ส', 'tutorlms-analytics' ), __( 'คลิกหัวคอลัมน์เพื่อจัดเรียง', 'tutorlms-analytics' ) );
			}
			?>
			<div class="tla-card">
				<div class="tla-card-head">
					<div>
						<h3 class="tla-card-title"><?php esc_html_e( 'ข้อความรีวิว', 'tutorlms-analytics' ); ?></h3>
						<p class="tla-card-desc"><?php esc_html_e( '"ควรดู" คือข้อความเป็นลบ หรือให้ไม่เกิน 3 ดาว', 'tutorlms-analytics' ); ?></p>
					</div>
					<select id="tla-sentiment-filter" aria-label="<?php esc_attr_e( 'กรองรีวิว', 'tutorlms-analytics' ); ?>">
						<option value="attention"><?php esc_html_e( 'ควรดู', 'tutorlms-analytics' ); ?></option>
						<option value="all"><?php esc_html_e( 'ทั้งหมด', 'tutorlms-analytics' ); ?></option>
						<option value="pos"><?php esc_html_e( 'บวก', 'tutorlms-analytics' ); ?></option>
						<option value="neu"><?php esc_html_e( 'กลาง', 'tutorlms-analytics' ); ?></option>
						<option value="neg"><?php esc_html_e( 'ลบ', 'tutorlms-analytics' ); ?></option>
						<option value="pending"><?php esc_html_e( 'รอวิเคราะห์', 'tutorlms-analytics' ); ?></option>
					</select>
				</div>
				<div id="tla-sentiment-reviews"></div>
			</div>
		</div>
	</section>
