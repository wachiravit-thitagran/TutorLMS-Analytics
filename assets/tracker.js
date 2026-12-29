/**
 * TutorLMS Analytics Frontend Tracker
 */

(function() {
	if (typeof TutorLMSAnalyticsData === 'undefined') return;

	const API_URL = TutorLMSAnalyticsData.rest_url;
	const NONCE = TutorLMSAnalyticsData.nonce;
	
	const courseId = parseInt(TutorLMSAnalyticsData.course_id, 10) || 0;
	const lessonId = parseInt(TutorLMSAnalyticsData.lesson_id, 10) || 0;

	function sendEvent(eventType, eventValue = '', keepalive = false) {
		fetch(API_URL, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': NONCE
			},
			body: JSON.stringify({
				event_type: eventType,
				event_value: eventValue,
				course_id: courseId,
				lesson_id: lessonId
			})
		}).then(response => {
			if (!response.ok) throw new Error('Analytics tracking request was rejected.');
		}).catch(error => console.error('Analytics tracking failed:', error));
	}

	// 1. Track Page View
	sendEvent('page_view', window.location.href);

	// 2. Track which parts of the lesson video were really played.
	// The video is split into 20 equal parts (Video_Provider::SEGMENTS). A part counts when the
	// player's clock moves forward through it, so an open but paused page counts as nothing.
	const SEGMENTS = 20;
	const seen = new Set();   // Parts already sent.
	const unsent = new Set();
	let duration = 0;
	let lastTime = -1;

	function onVideoTime(time) {
		const step = time - lastTime;
		lastTime = time;
		// 5 seconds covers double speed and slow background timers. A longer jump is a seek.
		if (step <= 0 || step > 5 || duration <= 0) return;
		const part = Math.min(SEGMENTS - 1, Math.floor(time / duration * SEGMENTS));
		if (!seen.has(part)) unsent.add(part);
	}

	function flushVideo(keepalive = false) {
		if (unsent.size === 0) return;
		sendEvent('video_progress', Math.round(duration) + '|' + Array.from(unsent).join(','), keepalive);
		unsent.forEach(part => seen.add(part));
		unsent.clear();
	}

	let videoInterval = null;
	function startVideoTimer() {
		if (videoInterval || lessonId <= 0) return;
		videoInterval = setInterval(() => flushVideo(), 30000);
	}

	if (lessonId > 0) {
		// YouTube's player reports its clock to the page through postMessage.
		window.addEventListener('message', event => {
			if (event.origin !== 'https://www.youtube.com' && event.origin !== 'https://www.youtube-nocookie.com') return;
			let data = event.data;
			try { data = typeof data === 'string' ? JSON.parse(data) : data; } catch (e) { return; }
			const info = data && data.event === 'infoDelivery' ? data.info : null;
			if (!info) return;
			if (info.duration > 0 && info.duration < 99999) duration = info.duration;
			if (typeof info.currentTime === 'number') onVideoTime(info.currentTime);
		});
		// Uploaded videos. Media events do not bubble, so listen while they are captured.
		document.addEventListener('timeupdate', event => {
			const video = event.target;
			if (!video || !(video.duration > 0 && video.duration < 99999)) return;
			duration = video.duration;
			onVideoTime(video.currentTime);
		}, true);
		startVideoTimer();
	}

	// 3. Track Lesson Exit (Time spent)
	let entryTime = Date.now();
	let exitSent = false;
	window.addEventListener('pagehide', () => {
		if (exitSent) return;
		exitSent = true;
		flushVideo(true);
		if (videoInterval) clearInterval(videoInterval);
		videoInterval = null;
		const timeSpent = Math.max(0, Math.floor((Date.now() - entryTime) / 1000));
		sendEvent('page_exit', timeSpent.toString(), true);
	});
	window.addEventListener('pageshow', event => {
		if (event.persisted) {
			entryTime = Date.now();
			exitSent = false;
			startVideoTimer();
		}
	});
})();
