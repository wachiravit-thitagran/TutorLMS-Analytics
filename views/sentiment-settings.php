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

	<?php
	$tla_llm        = \TutorLMS_Analytics\Review_Groups::config();
	$tla_llm_option = \TutorLMS_Analytics\Review_Groups::OPTION;
	$tla_llm_status = (array) get_option( \TutorLMS_Analytics\Review_Groups::STATUS, array() );
	$tla_llm_url    = defined( 'TUTORLMS_ANALYTICS_LLM_URL' );
	$tla_llm_key    = defined( 'TUTORLMS_ANALYTICS_LLM_KEY' );
	?>
	<h2 id="tla-llm"><?php esc_html_e( 'จัดกลุ่มรีวิวรายคอร์สด้วย AI', 'tutorlms-analytics' ); ?></h2>
	<p><?php esc_html_e( 'AI อ่านรีวิวของแต่ละคอร์ส ตั้งกลุ่ม "ชื่นชม" และ "ควรปรับปรุง" ให้เอง แล้วแสดงเป็นป้ายในหน้าสถิติ ระบบส่งเฉพาะข้อความรีวิวที่ตัดอีเมล ลิงก์ และเลขยาวออกแล้ว ไม่ส่งชื่อผู้เรียนและชื่อคอร์ส', 'tutorlms-analytics' ); ?></p>
	<form method="post" action="options.php">
		<?php settings_fields( \TutorLMS_Analytics\Review_Groups::GROUP ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tla-llm-url"><?php esc_html_e( 'API Base URL', 'tutorlms-analytics' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="tla-llm-url" name="<?php echo esc_attr( $tla_llm_option ); ?>[base_url]" value="<?php echo esc_attr( '' !== $tla_llm['base_url'] ? $tla_llm['base_url'] : \TutorLMS_Analytics\Review_Groups::DEFAULT_URL ); ?>" aria-describedby="tla-llm-url-help" <?php disabled( $tla_llm_url ); ?>>
					<p class="description" id="tla-llm-url-help"><?php $tla_llm_url ? esc_html_e( 'กำหนดไว้ใน wp-config.php', 'tutorlms-analytics' ) : esc_html_e( 'ค่าเริ่มต้นคือ PSU dotBlue ไม่ต้องใส่ /chat/completions', 'tutorlms-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tla-llm-model"><?php esc_html_e( 'โมเดล', 'tutorlms-analytics' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="tla-llm-model" name="<?php echo esc_attr( $tla_llm_option ); ?>[model]" value="<?php echo esc_attr( $tla_llm['model'] ); ?>" list="tla-llm-models" aria-describedby="tla-llm-model-help">
					<datalist id="tla-llm-models"><option value="PSU-LLM/psu-gemma"></option><option value="PSU-LLM2/psu-qwen"></option></datalist>
					<p class="description" id="tla-llm-model-help"><?php esc_html_e( 'โมเดลอื่นบน dotBlue เช่น openai หรือ deepseek อาจส่งข้อความรีวิวออกนอกมหาวิทยาลัย ควรตรวจกับผู้ดูแลก่อนใช้', 'tutorlms-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tla-llm-key"><?php esc_html_e( 'API Key', 'tutorlms-analytics' ); ?></label></th>
				<td>
					<input type="password" class="regular-text" id="tla-llm-key" name="<?php echo esc_attr( $tla_llm_option ); ?>[api_key]" value="" autocomplete="new-password" aria-describedby="tla-llm-key-help" <?php disabled( $tla_llm_key ); ?>>
					<p class="description" id="tla-llm-key-help">
						<?php
						if ( $tla_llm_key && ! $tla_llm_url ) {
							esc_html_e( 'พบ API Key ใน wp-config.php แต่ไม่มี TUTORLMS_ANALYTICS_LLM_URL ต้องกำหนดทั้งสองค่าคู่กัน ระบบจึงยังไม่ใช้ key นี้', 'tutorlms-analytics' );
						} elseif ( $tla_llm_key ) {
							esc_html_e( 'กำหนดไว้ใน wp-config.php', 'tutorlms-analytics' );
						} elseif ( '' !== $tla_llm['api_key'] ) {
							esc_html_e( 'บันทึก API Key ไว้แล้ว เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน', 'tutorlms-analytics' );
						} else {
							esc_html_e( 'ยังไม่ได้ตั้งค่า API Key ระหว่างนี้ป้ายใช้คลังคำด้านล่าง', 'tutorlms-analytics' );
						}
						?>
					</p>
					<?php if ( ! $tla_llm_key && '' !== $tla_llm['api_key'] ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $tla_llm_option ); ?>[delete_key]" value="1"> <?php esc_html_e( 'ลบ API Key ที่บันทึกไว้', 'tutorlms-analytics' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'บันทึกการตั้งค่า AI', 'tutorlms-analytics' ) ); ?>
	</form>
	<?php if ( ! empty( $tla_llm_status['time'] ) ) : ?>
		<p>
			<?php
			/* translators: 1: date and time, 2: number of courses, 3: seconds. */
			echo esc_html( sprintf( __( 'ทำงานล่าสุด %1$s จัดกลุ่ม %2$d คอร์ส ใช้เวลา %3$d วินาที', 'tutorlms-analytics' ), wp_date( 'j M Y H:i', (int) $tla_llm_status['time'] ), (int) ( $tla_llm_status['done'] ?? 0 ), (int) ( $tla_llm_status['seconds'] ?? 0 ) ) );
			echo ! empty( $tla_llm_status['error'] ) ? ' — ' . esc_html( $tla_llm_status['error'] ) : '';
			?>
		</p>
	<?php endif; ?>
	<p class="description">
		<?php
		/* translators: %d: number of reviews. */
		echo esc_html( sprintf( __( 'ระบบตรวจทุกชั่วโมง และเรียก AI เฉพาะคอร์สที่ข้อความรีวิวเปลี่ยน คอร์สที่มีข้อความต่างกันไม่ถึง %d ข้อความจะยังไม่จัดกลุ่ม', 'tutorlms-analytics' ), \TutorLMS_Analytics\Review_Groups::MIN_TEXTS ) );
		?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<?php wp_nonce_field( $action ); ?>
		<?php submit_button( __( 'ทดสอบ AI', 'tutorlms-analytics' ), 'secondary', 'llm_test', false ); ?>
		<?php submit_button( __( 'ตั้งกลุ่มใหม่ทั้งหมด', 'tutorlms-analytics' ), 'secondary', 'llm_run', false ); ?>
		<p class="description"><?php esc_html_e( '"ตั้งกลุ่มใหม่ทั้งหมด" ไม่ใช้ชื่อกลุ่มเดิม ชื่อกลุ่มจึงอาจเปลี่ยน', 'tutorlms-analytics' ); ?></p>
	</form>

	<h2><?php esc_html_e( 'คลังคำสำรอง', 'tutorlms-analytics' ); ?></h2>
	<p><?php esc_html_e( 'ใช้จัดกลุ่มรีวิวเมื่อยังไม่ได้ตั้งค่า AI หรือ AI ยังไม่มีผลของคอร์สนั้น คำที่ความหมายเดียวกันให้อยู่กลุ่มเดียวกัน', 'tutorlms-analytics' ); ?></p>
	<form method="post" action="options.php">
		<?php
		settings_fields( \TutorLMS_Analytics\Keywords::GROUP );
		$tla_words = \TutorLMS_Analytics\Keywords::text();
		?>
		<table class="form-table" role="presentation">
			<?php foreach ( array( 'praise' => __( 'ชื่นชม', 'tutorlms-analytics' ), 'improve' => __( 'ควรปรับปรุง', 'tutorlms-analytics' ) ) as $tla_side => $tla_label ) : ?>
				<tr>
					<th scope="row"><label for="tla-words-<?php echo esc_attr( $tla_side ); ?>"><?php echo esc_html( $tla_label ); ?></label></th>
					<td><textarea class="large-text" rows="10" id="tla-words-<?php echo esc_attr( $tla_side ); ?>" name="<?php echo esc_attr( \TutorLMS_Analytics\Keywords::OPTION . '[' . $tla_side . ']' ); ?>" aria-describedby="tla-words-help"><?php echo esc_textarea( $tla_words[ $tla_side ] ); ?></textarea></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<p class="description" id="tla-words-help">
			<?php esc_html_e( 'บรรทัดละ 1 กลุ่ม เขียนเป็น "ชื่อกลุ่ม: คำ, คำ, คำ"', 'tutorlms-analytics' ); ?><br>
			<?php esc_html_e( 'ใส่ - หน้าคำที่ไม่ต้องการให้นับ เช่น กลุ่มที่มีคำว่า "ยาก" ใส่ -อยาก เพราะ "อยาก" มีคำว่า "ยาก" อยู่ข้างใน', 'tutorlms-analytics' ); ?><br>
			<?php esc_html_e( 'คำที่มี "ไม่" นำหน้าจะไม่นับ เช่น "ไม่สนุก" ไม่เข้ากลุ่ม "สนุก" ถ้าต้องการนับให้ใส่ "ไม่สนุก" เป็นอีกคำหนึ่ง', 'tutorlms-analytics' ); ?><br>
			<?php esc_html_e( 'ลบข้อความทั้งช่องแล้วบันทึก เพื่อกลับไปใช้คลังคำเริ่มต้น', 'tutorlms-analytics' ); ?>
		</p>
		<?php submit_button( __( 'บันทึกคลังคำ', 'tutorlms-analytics' ) ); ?>
	</form>
</div>
