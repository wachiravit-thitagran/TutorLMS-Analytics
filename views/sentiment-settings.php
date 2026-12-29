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

	<h2 id="tla-groups"><?php esc_html_e( 'หัวข้อรีวิว', 'tutorlms-analytics' ); ?></h2>
	<p><?php esc_html_e( 'ตั้งแค่ชื่อหัวข้อ แล้วระบบอ่านความหมายของรีวิวและจัดเข้าหัวข้อให้ผ่าน API ด้านบน', 'tutorlms-analytics' ); ?></p>
	<form method="post" action="options.php">
		<?php
		settings_fields( \TutorLMS_Analytics\Topics::GROUP );
		$tla_topics = \TutorLMS_Analytics\Topics::all();
		?>
		<table class="form-table" role="presentation">
			<?php foreach ( array( 'praise' => __( 'ชื่นชม', 'tutorlms-analytics' ), 'improve' => __( 'ควรปรับปรุง', 'tutorlms-analytics' ) ) as $tla_side => $tla_label ) : ?>
				<tr>
					<th scope="row"><label for="tla-topics-<?php echo esc_attr( $tla_side ); ?>"><?php echo esc_html( $tla_label ); ?></label></th>
					<td><textarea class="large-text" rows="10" id="tla-topics-<?php echo esc_attr( $tla_side ); ?>" name="<?php echo esc_attr( \TutorLMS_Analytics\Topics::OPTION . '[' . $tla_side . ']' ); ?>" aria-describedby="tla-topics-help"><?php echo esc_textarea( implode( "\n", $tla_topics[ $tla_side ] ) ); ?></textarea></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<p class="description" id="tla-topics-help">
			<?php esc_html_e( 'บรรทัดละ 1 หัวข้อ เช่น "ระบบมีปัญหา" ไม่ต้องใส่คำตัวอย่าง ชื่อที่บอกความหมายชัดช่วยให้จัดได้แม่นขึ้น คำชมสั้น ๆ เช่น "Good" เข้าหัวข้อได้เมื่อมีหัวข้อชมรวม ๆ เช่น "ดีมาก"', 'tutorlms-analytics' ); ?><br>
			<?php esc_html_e( 'ลบข้อความทั้งช่องแล้วบันทึก เพื่อกลับไปใช้หัวข้อเริ่มต้น', 'tutorlms-analytics' ); ?>
		</p>
		<?php submit_button( __( 'บันทึกหัวข้อ', 'tutorlms-analytics' ) ); ?>
	</form>
	<?php $tla_group_log = array_filter( (array) get_option( \TutorLMS_Analytics\Group_Matches::LOG, array() ), 'is_array' ); ?>
	<details>
		<summary><?php esc_html_e( 'ประวัติการเรียกใช้ API จัดกลุ่ม', 'tutorlms-analytics' ); ?></summary>
		<p class="description"><?php esc_html_e( 'เก็บ 50 ครั้งล่าสุด เก็บเฉพาะจำนวน ไม่เก็บข้อความรีวิวและชื่อผู้เรียน', 'tutorlms-analytics' ); ?></p>
		<?php if ( empty( $tla_group_log ) ) : ?>
			<p><?php esc_html_e( 'ยังไม่มีการเรียกใช้', 'tutorlms-analytics' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<?php foreach ( array( __( 'เวลา', 'tutorlms-analytics' ), __( 'คอร์ส', 'tutorlms-analytics' ), __( 'ข้อความที่ส่ง', 'tutorlms-analytics' ), __( 'เข้ากลุ่มได้', 'tutorlms-analytics' ), __( 'วินาที', 'tutorlms-analytics' ), __( 'ผล', 'tutorlms-analytics' ) ) as $tla_head ) : ?>
							<th scope="col"><?php echo esc_html( $tla_head ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tla_group_log as $tla_call ) : ?>
						<tr>
							<td><?php echo esc_html( (string) wp_date( 'j M Y H:i', (int) $tla_call['time'] ) ); ?></td>
							<td><?php echo esc_html( html_entity_decode( get_the_title( (int) $tla_call['course'] ), ENT_QUOTES, 'UTF-8' ) ); ?></td>
							<td><?php echo (int) $tla_call['texts']; ?></td>
							<td><?php echo (int) $tla_call['matched']; ?></td>
							<td><?php echo esc_html( number_format( (float) $tla_call['seconds'], 1 ) ); ?></td>
							<td><?php echo esc_html( '' === $tla_call['error'] ? __( 'สำเร็จ', 'tutorlms-analytics' ) : $tla_call['error'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</details>

</div>
