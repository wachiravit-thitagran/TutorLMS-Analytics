const {test}=require('node:test'); const assert=require('node:assert/strict'); const vm=require('node:vm'); const fs=require('node:fs');
test('exit event is JSON authenticated and sent once per pagehide lifecycle',async()=>{
 const events={};const calls=[];const context={TutorLMSAnalyticsData:{rest_url:'/track',nonce:'test-nonce',course_id:12},window:{location:{href:'http://example.test'},addEventListener:(k,f)=>events[k]=f},document:{querySelector:()=>null,querySelectorAll:()=>[]},navigator:{sendBeacon:()=>{throw Error('unexpected beacon')}},fetch:(...args)=>{calls.push(args);return Promise.resolve({ok:true})},console,Date,setInterval,clearInterval};
 vm.runInNewContext(fs.readFileSync('assets/tracker.js','utf8'),context);assert.equal(typeof events.pagehide,'function');events.pagehide();events.pagehide();await Promise.resolve();
 assert.equal(calls.length,2);const opts=calls[1][1];assert.equal(opts.keepalive,true);assert.equal(opts.headers['X-WP-Nonce'],'test-nonce');assert.equal(opts.headers['Content-Type'],'application/json');const data=JSON.parse(opts.body);assert.equal(data.event_type,'page_exit');assert.equal(data.course_id,12);
});

test('BFCache restore restarts exactly one video timer',()=>{
 const events={},intervals=new Set();let serial=0;const ctx={TutorLMSAnalyticsData:{rest_url:'/track',nonce:'n',course_id:1,lesson_id:2},window:{location:{href:'/lesson'},addEventListener:(k,f)=>events[k]=f},document:{addEventListener:()=>{}},fetch:()=>Promise.resolve({ok:true}),console,Date,setInterval:()=>{intervals.add(++serial);return serial},clearInterval:id=>intervals.delete(id)};
 vm.runInNewContext(fs.readFileSync('assets/tracker.js','utf8'),ctx);assert.equal(intervals.size,1);events.pagehide();assert.equal(intervals.size,0);events.pageshow({persisted:true});assert.equal(intervals.size,1);events.pageshow({persisted:true});assert.equal(intervals.size,1);
});

test('only the parts of a YouTube video that really played are reported, once',()=>{
 const events={},sent=[];let tick;const ctx={TutorLMSAnalyticsData:{rest_url:'/track',nonce:'n',course_id:1,lesson_id:2},window:{location:{href:'/lesson'},addEventListener:(k,f)=>events[k]=f},document:{addEventListener:()=>{}},fetch:(u,o)=>{sent.push(JSON.parse(o.body));return Promise.resolve({ok:true})},console,Date,setInterval:f=>{tick=f;return 1},clearInterval:()=>{}};
 vm.runInNewContext(fs.readFileSync('assets/tracker.js','utf8'),ctx);
 const say=(info,origin='https://www.youtube.com')=>events.message({origin,data:JSON.stringify({event:'infoDelivery',info})});
 const video=()=>sent.filter(e=>e.event_type==='video_progress').map(e=>e.event_value);
 say({currentTime:50,duration:100},'https://evil.example');events.message({origin:'https://www.youtube.com',data:'not json'});
 say({duration:100});for(let t=0;t<=6;t++)say({currentTime:t});say({currentTime:6});
 say({currentTime:80});say({currentTime:81}); // The jump itself is a seek; playing on from there counts.
 tick();tick();assert.deepEqual(video(),['100|0,1,16']);
 say({currentTime:82});say({currentTime:86});events.pagehide();assert.deepEqual(video(),['100|0,1,16','100|17']);
 assert.equal(sent.at(-1).event_type,'page_exit');assert.equal(sent.at(-1).lesson_id,2);
});
