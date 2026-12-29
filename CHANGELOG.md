# Changelog

## Unreleased

- ตารางข้อความรีวิวแยกเป็นแท็บ ทั้งหมด / เชิงบวก / เชิงลบ / ทั่วไป / ควรดู พร้อมจำนวน (เริ่มที่ทั้งหมด) แท็บ "รอวิเคราะห์" แสดงเมื่อมีรีวิวค้าง และใช้คำว่า เชิงบวก เชิงลบ ทั่วไป ให้ตรงกันในกราฟและตาราง
- เปิดหน้าสถิติจากเมนูแล้วเริ่มที่แท็บแรกเสมอ (หน้ารวมคือ "ภาพรวม") เดิมเบราว์เซอร์จำแท็บล่าสุดไว้และเปิดแท็บนั้นทุกครั้ง ถ้าโหลดหน้าใหม่หรือเปลี่ยนช่วงวันที่ยังอยู่แท็บเดิม

### วิเคราะห์ความรู้สึก (sentiment) จากรีวิวคอร์ส

- **ตั้งค่าที่ Tutor LMS → ตั้งค่า Sentiment API** (เฉพาะผู้ดูแลระบบ): API Base URL และ API Key มีปุ่มทดสอบการเชื่อมต่อ ปุ่มวิเคราะห์ทันที และปุ่มวิเคราะห์ใหม่ทั้งหมดสำหรับตอนเปลี่ยนโมเดล หน้าเว็บไม่แสดง key ที่บันทึกไว้ และถ้าเปลี่ยน URL ต้องใส่ key ใหม่
- ตั้งค่าใน `wp-config.php` แทนได้ด้วย `TUTORLMS_ANALYTICS_SENTIMENT_URL` และ `TUTORLMS_ANALYTICS_SENTIMENT_KEY` ซึ่ง key จะไม่ถูกเก็บในฐานข้อมูล ถ้ากำหนด key ต้องกำหนด URL คู่กัน
- URL ต้องเป็น `https://` ยกเว้น `localhost` และ `127.0.0.1` ปลั๊กอินเรียก `POST <Base URL>/v1/sentiment-analysis` พร้อม header `apikey`
- วิเคราะห์อัตโนมัติเมื่อผู้เรียนส่งหรือแก้ไขรีวิว หรือเมื่อผู้ดูแลอนุมัติรีวิว โดยทำงานเบื้องหลังผ่าน WP-Cron ผู้เรียนไม่ต้องรอ และมีรอบตรวจซ้ำทุกชั่วโมง ถ้า API ล่ม หน้าเว็บยังใช้ผลเดิมได้ และระบบลองใหม่ในรอบถัดไป
- แท็บ **Sentiment Analysis** ในหน้ารวมทุกคอร์สและหน้ารายคอร์ส: สัดส่วนบวก/ลบ แนวโน้ม 12 เดือน เทียบกับจำนวนดาว ตารางเปรียบเทียบคอร์ส (หน้ารวม) และตารางข้อความรีวิวที่กรองและค้นหาได้
- **ข้อมูลส่วนบุคคล:** ส่งเฉพาะข้อความรีวิวที่อนุมัติแล้ว ไม่ส่งชื่อหรือรหัสผู้ใช้ และตัดอีเมล ลิงก์ และเลขตั้งแต่ 6 หลักออกก่อนส่ง ชื่อคนที่ผู้เรียนพิมพ์ในรีวิวเองยังติดไปได้ เครื่องมือ MCP ส่งเฉพาะตัวเลข ไม่ส่งข้อความรีวิว
- ลบปลั๊กอินแล้ว key และผลวิเคราะห์จะถูกลบด้วย (`uninstall.php`)
- CI: เพิ่ม unit test, integration test กับ HTTP server จริง และตรวจว่า `assets/dist` ตรงกับ `assets/src` (`bin/build-assets.sh`)

### อัปเดตอัตโนมัติจาก GitHub Releases

ก่อนหน้านี้ทุก release ถูก build เป็น `tutorlms-analytics.zip` แนบไว้ที่ GitHub Release แต่ปลั๊กอินไม่มีตัวตรวจอัปเดต — หน้า "อัปเดต" ของ WordPress จึงไม่เคยแจ้งอะไร และเว็บจริงค้างอยู่เวอร์ชันเก่าโดยไม่มีสัญญาณเตือน

- **`Github_Updater`** (`includes/Github_Updater.php`) — เทียบ tag ของ release ล่าสุดกับเวอร์ชันที่ติดตั้ง แล้วเสนออัปเดตผ่านหน้าปลั๊กอิน/หน้าอัปเดตตามปกติ พร้อมข้อมูลใน modal "ดูรายละเอียด" (release notes)
- เลือกไฟล์ `tutorlms-analytics.zip` ที่ build ไว้ก่อน source zipball ของ GitHub เพื่อให้ชื่อโฟลเดอร์ปลั๊กอินหลังอัปเดตยังถูกต้อง (zipball จะแตกเป็น `owner-repo-<sha>/`)
- cache คำตอบจาก GitHub API ไว้ใน transient 6 ชั่วโมง และ cache กรณีล้มเหลว 1 ชั่วโมง — request ที่ error/404 หรือ JSON เสียจะถือว่า "ไม่มี release" เงียบ ๆ ไม่มี notice หรือ fatal บนหน้าปลั๊กอิน
- ตั้ง repo ปลายทางด้วยค่าคงที่ `TUTORLMS_ANALYTICS_GITHUB_REPO` (override ได้ใน `wp-config.php`) และ filter `tutorlms_analytics_github_repo` ส่ง `''` เพื่อปิดฟีเจอร์ ส่วน filter `tutorlms_analytics_github_request_args` ใช้ใส่ token ได้
- แก้ header `Plugin URI` ให้ชี้ repo จริง และมี test ตรึงค่า slug ให้ตรงกับ `Plugin URI` เสมอ เพราะ owner ที่พิมพ์ผิดจะได้ 404 เหมือน repo ที่ไม่มี release คือพังแบบไม่มีใครรู้
- `tests/GithubUpdaterTest.php` — 26 tests ครอบคลุมการเทียบเวอร์ชัน, การเลือก asset, cache/negative cache และความสอดคล้องของ slug กับ `Plugin URI`

## 2.0.0 — Tutor LMS 4.0 support + dashboard overhaul

รอบนี้ทำครบทุกข้อเสนอแนะ ทั้งสถิติใหม่จาก Tutor LMS 4.0 และการปรับปรุง UI

### สถิติใหม่ (Tutor LMS 4.0)

เพิ่ม data provider ใหม่ 9 ตัว โดยทุกตัวตรวจสอบว่าตาราง/addon มีอยู่จริงก่อน และคืนค่าว่างอย่างปลอดภัยเมื่อไม่มีข้อมูล (ไม่ fatal):

- **Monetization_Provider** — รองรับ Native eCommerce (`tutor_orders`): รายได้รวม/สุทธิ, refund rate, แนวโน้มรายวัน, แยกตามประเภทคำสั่งซื้อ, การใช้คูปอง, ที่มาการลงทะเบียน (bundle/สมาชิก/ในระบบ/ภายนอก/เพิ่มเอง), และสัญญาณการซื้อเป็นของขวัญ
- **Subscription_Provider** — สมาชิกที่ใช้งาน, churn, สมัครใหม่/ต่ออายุ, MRR โดยประมาณ, รายได้ต่อแพลน (ตรวจ column ของ `tutor_subscriptions` ที่ runtime เพราะ schema Pro ไม่คงที่)
- **Bundle_Provider** — ยอดขาย/ผู้เรียนต่อ Course Bundle
- **QnA_Provider** — คำถามทั้งหมด, ค้างตอบ, อัตราการตอบ, เวลาตอบครั้งแรกเฉลี่ย, คำถามค้างตอบล่าสุด
- **Certificate_Provider** — ใบรับรองที่ออก, อัตราจบ→ได้ใบรับรอง, แนวโน้มรายเดือน
- **Quiz_Type_Provider** — สถิติแยกตามประเภทคำถาม + adoption ของ 5 ประเภทใหม่ใน 4.0 (draw_image, pin_image, coordinates, scale, puzzle)
- **Live_Lesson_Provider** — Zoom / Google Meet: จำนวน, ที่จัดไปแล้ว, ที่กำลังจะมาถึง
- **Gradebook_Provider** — การกระจายเกรด + ค่าเฉลี่ย (addon Gradebook)
- **Assignment_Provider** — งานที่มอบหมาย: ส่งแล้ว/รอตรวจ, คะแนนเฉลี่ย, pass rate, เวลาตรวจเฉลี่ย

### การปรับปรุง UI/UX

1. **Lazy loading** — แต่ละแท็บดึงข้อมูลผ่าน REST เมื่อเปิดครั้งแรกเท่านั้น (เดิมรันทุก provider ทุกครั้งที่โหลดหน้า) + cache ด้วย transient
2. **ยุบแท็บ** — หน้าคอร์สจาก 10 เหลือ 7, หน้าภาพรวมเหลือ 4 กลุ่มที่ชัดเจน
3. **ตัวเลือกช่วงเวลากลาง** — date picker + ปุ่มลัด 7/30/90 วัน ใช้กับทุกกราฟ (เลิก hardcode)
4. **KPI cards มี context** — แสดง % เปลี่ยนแปลงเทียบช่วงก่อนหน้า (▲▼) + แก้บั๊กการ์ด "คะแนนรีวิวเฉลี่ย" ที่เคยแสดงคำว่า `Active`
5. **คำอธิบายใต้กราฟ** — ทุกกราฟมีคำอธิบายสั้น ๆ ว่าดูอะไรและควรทำอะไรต่อ
6. **Empty / loading / error states** — สม่ำเสมอทุกที่ (skeleton, ข้อความว่าง, ปุ่มลองใหม่)
7. **ตาราง** — ค้นหา + จัดเรียงทุกคอลัมน์ + แบ่งหน้า (เดิม render ทุกแถวใน DOM แล้วซ่อน)
8. **เลิกใช้ CDN** — Chart.js pin เวอร์ชันและ vendored ในปลั๊กอิน, CSS เขียนเองแบบ scoped (เลิก Tailwind Play CDN), แก้ปัญหา script โหลดซ้ำ
9. **i18n** — ทุกข้อความ wrap ด้วย `__()` + โหลด text domain + ไฟล์ `.pot` และคำแปลอังกฤษ (`en_US`)
10. **Accessibility** — แท็บใช้ ARIA + คีย์บอร์ด (ลูกศร/Home/End), สีกราฟ color-blind-safe (Okabe–Ito), รองรับ `prefers-reduced-motion`

### ความปลอดภัย

- REST `/track` เพิ่มการตรวจ nonce + rate limit (เดิมเปิดสาธารณะเต็มที่)
- ลิงก์ส่งออก CSV เพิ่ม nonce และ BOM UTF-8 (Excel อ่านภาษาไทยถูก)
- endpoint `/section` ใหม่จำกัดสิทธิ์ผู้ดูแล/ผู้สอนเท่านั้น

### สถาปัตยกรรม

- `Analytics_Service` เป็นตัวกลาง map "section" → providers + cache + date range
- `Date_Range`, `Stats_Cache`, `Tutor_Schema` เป็นชั้นโครงสร้างพื้นฐานใหม่
- Views เปลี่ยนเป็น shell ที่ให้ JS render จาก JSON — โค้ดสั้นลงและ maintain ง่ายขึ้น

### หมายเหตุ / ข้อจำกัด

- Tutor LMS **ไม่มี**ฟีเจอร์ Lesson Notes ในโค้ดฟรี 4.0.1 และไม่มี Jitsi — จึงไม่ได้ทำสถิติสองส่วนนี้
- Bundle expiry (4.0 Pro) ไม่มี meta key เปิดเผยใน source ฟรี — ยังไม่รองรับ
- ควรทดสอบกับเว็บ Tutor LMS 4.0 จริงก่อนใช้งานจริง เพราะ schema บางส่วน (โดยเฉพาะ subscription/gradebook ที่เป็น Pro) ตรวจที่ runtime แต่ค่าคอลัมน์บางตัวยังไม่ได้ยืนยันกับฐานข้อมูลจริง

### การทดสอบ

- `tests/smoke-runtime.php` — 34 assertions ครอบคลุม provider ใหม่ทั้งหมด (รันได้บน PHP CLI หรือ php-wasm โดยไม่ต้องมี WordPress)
- ชุดทดสอบเดิมทั้งหมดผ่าน (ปรับ test ที่เคยตรวจ HTML ฝั่ง server ให้ตรวจ shell + payload แบบใหม่)
