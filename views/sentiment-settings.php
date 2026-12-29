<?php
declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sentiment API settings. The saved key is never printed.
 *
 * @var array  $config
 * @var array  $summary
 * @var array  $status
 * @var mixed  $message
 * @var bool   $url_locked
 * @var bool   $key_locked
 * @var string $page_group
 * @var string $action
 */
$option = \TutorLMS_Analytics\Sentiment::OPTION;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'ตั้งค่า Sentiment API', 'tutorlms-analytics' ); ?></h1>
	<p><?php esc_html_e( 'ใช้วิเคราะห์ว่ารีวิวคอร์สเป็นเชิงบวก เชิงลบ หรือทั่วไป รวมถึงคำตอบแบบพิมพ์ในแบบประเมิน ระบบส่งเฉพาะข้อความ ไม่ส่งชื่อผู้เรียน และตัดอีเมล ลิงก์ และเลขยาวออกก่อนส่ง', 'tutorlms-analytics' ); ?></p>

	<?php settings_errors(); ?>
	<?php if ( is_array( $message ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $message[0] ); ?>"><p><?php echo esc_html( $message[1] ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="options.php">
		<?php settings_fields( $page_group ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tla-sentiment-url"><?php esc_html_e( 'API Base URL', 'tutorlms-analytics' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="tla-sentiment-url" name="<?php echo esc_attr( $option ); ?>[base_url]" value="<?php echo esc_attr( $config['base_url'] ); ?>" placeholder="https://example.psu.ac.th/sentiment" aria-describedby="tla-sentiment-url-help" <?php disabled( $url_locked ); ?>>
					<p class="description" id="tla-sentiment-url-help">
						<?php $url_locked ? esc_html_e( 'กำหนดไว้ใน wp-config.php', 'tutorlms-analytics' ) : esc_html_e( 'ไม่ต้องใส่ /v1/sentiment-analysis ระบบเติมให้เอง', 'tutorlms-analytics' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tla-sentiment-key"><?php esc_html_e( 'API Key', 'tutorlms-analytics' ); ?></label></th>
				<td>
					<input type="password" class="regular-text" id="tla-sentiment-key" name="<?php echo esc_attr( $option ); ?>[api_key]" value="" autocomplete="new-password" aria-describedby="tla-sentiment-key-help" <?php disabled( $key_locked ); ?>>
					<p class="description" id="tla-sentiment-key-help">
						<?php
						if ( $key_locked && ! $url_locked ) {
							esc_html_e( 'พบ API Key ใน wp-config.php แต่ไม่มี TUTORLMS_ANALYTICS_SENTIMENT_URL ต้องกำหนดทั้งสองค่าคู่กัน ระบบจึงยังไม่ใช้ key นี้', 'tutorlms-analytics' );
						} elseif ( $key_locked ) {
							esc_html_e( 'กำหนดไว้ใน wp-config.php', 'tutorlms-analytics' );
						} elseif ( '' !== $config['api_key'] ) {
							esc_html_e( 'บันทึก API Key ไว้แล้ว เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน', 'tutorlms-analytics' );
						} else {
							esc_html_e( 'ยังไม่ได้ตั้งค่า API Key', 'tutorlms-analytics' );
						}
						?>
					</p>
					<?php if ( ! $key_locked && '' !== $config['api_key'] ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[delete_key]" value="1"> <?php esc_html_e( 'ลบ API Key ที่บันทึกไว้', 'tutorlms-analytics' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'สถานะ', 'tutorlms-analytics' ); ?></h2>
	<p>
		<?php
		/* translators: 1: analysed, 2: waiting, 3: without text. */
		echo esc_html( sprintf( __( 'วิเคราะห์แล้ว %1$d รีวิว รอวิเคราะห์ %2$d รีวิว และไม่มีข้อความให้วิเคราะห์ %3$d รีวิว', 'tutorlms-analytics' ), array_sum( $summary['counts'] ), $summary['pending'], $summary['no_text'] ) );
		?>
	</p>
	<?php if ( ! empty( $status['time'] ) ) : ?>
		<p>
			<?php
			/* translators: %s: date and time. */
			echo esc_html( sprintf( __( 'ทำงานล่าสุด %s', 'tutorlms-analytics' ), wp_date( 'j M Y H:i', (int) $status['time'] ) ) );
			echo ! empty( $status['error'] ) ? ' — ' . esc_html( $status['error'] ) : '';
			?>
		</p>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'ระบบวิเคราะห์ให้เองหลังมีการส่ง แก้ไข หรืออนุมัติรีวิว และตรวจซ้ำทุกชั่วโมงเผื่อมีรีวิวตกค้าง', 'tutorlms-analytics' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<?php wp_nonce_field( $action ); ?>
		<?php submit_button( __( 'ทดสอบการเชื่อมต่อ', 'tutorlms-analytics' ), 'secondary', 'test', false ); ?>
		<?php submit_button( __( 'วิเคราะห์ตอนนี้', 'tutorlms-analytics' ), 'secondary', 'run', false ); ?>
		<?php submit_button( __( 'วิเคราะห์ใหม่ทั้งหมด', 'tutorlms-analytics' ), 'secondary', 'run_all', false ); ?>
		<p class="description"><?php esc_html_e( 'ใช้ "วิเคราะห์ใหม่ทั้งหมด" หลังเปลี่ยนโมเดลที่ API เพื่อไม่ให้ผลจากสองโมเดลปนกัน', 'tutorlms-analytics' ); ?></p>
	</form>
</div>
