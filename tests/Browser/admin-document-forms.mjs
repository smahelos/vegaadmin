import {spawn} from 'node:child_process';
import {mkdir,mkdtemp,rm,writeFile} from 'node:fs/promises';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
// Read-only browser regression against the DevelopmentDataSeeder fixtures.
// Run: node tests/Browser/admin-document-forms.mjs
const base=process.env.BILLEX_BROWSER_URL || 'http://billex-dev.local';
// Screenshots stay for review; the browser profile is thrown away after the run.
const screenshots=fileURLToPath(new URL('../../dev_docs/ai/tmp/browser-scripts/',import.meta.url));
await mkdir(screenshots,{recursive:true});
const profile=await mkdtemp(join(screenshots,'billex-document-forms-chrome-'));
const chrome=spawn('/usr/bin/google-chrome',['--headless=new','--no-sandbox','--disable-dev-shm-usage','--no-proxy-server','--remote-debugging-port=9225','--user-data-dir='+profile,'about:blank'],{stdio:'ignore'});
const chromeExit=new Promise(resolve=>chrome.once('exit',resolve));
let ws;let id=0;const pending=new Map();
const pause=ms=>new Promise(r=>setTimeout(r,ms));
try {
 let tabs;
 for(let i=0;i<80;i++){try{tabs=await(await fetch('http://127.0.0.1:9225/json')).json();if(tabs.length)break;}catch{} await pause(100);}
 ws=new WebSocket(tabs.find(t=>t.type==='page').webSocketDebuggerUrl);
 await new Promise(r=>ws.addEventListener('open',r,{once:true}));
 ws.addEventListener('message',e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(m.error):p.resolve(m.result);}});
 const send=(method,params={})=>new Promise((resolve,reject)=>{pending.set(++id,{resolve,reject});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
 const waitFor=async expr=>{for(let i=0;i<120;i++){if(await evaluate(expr))return;await pause(100);}throw Error('Timed out: '+expr);};
 const go=async path=>{await send('Page.navigate',{url:base+path});await waitFor('document.readyState === "complete"');await pause(300);};

 await send('Page.enable');
 await send('Runtime.enable');
 const exceptions=[];
 ws.addEventListener('message',event=>{
   const message=JSON.parse(event.data);
   if(message.method==='Runtime.exceptionThrown') {const detail=message.params.exceptionDetails;exceptions.push(detail.exception?.description || detail.text);console.log('browser exception',JSON.stringify(detail));}
 });
 await go('/admin/login');
 if(await evaluate('!!document.querySelector("[name=email]")')) await evaluate(`document.querySelector('[name=email]').value=${JSON.stringify(process.env.BILLEX_BROWSER_EMAIL || 'admin@billex.test')};document.querySelector('[name=password]').value=${JSON.stringify(process.env.BILLEX_BROWSER_PASSWORD || 'backpack')};document.querySelector('form').requestSubmit();true`);
 await waitFor('!location.pathname.includes("login") && document.readyState === "complete"');
 const assert=(condition,message)=>{if(!condition)throw Error(message);};
 const assertNoOverflow=async label=>{
   for(const width of [1280,430]) {
     await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
     await pause(150);
     assert(!await evaluate('document.documentElement.scrollWidth>innerWidth'),`${label} ${width}: horizontal overflow`);
     await writeFile(`${screenshots}billex-document-${label}-${width}.png`,Buffer.from((await send('Page.captureScreenshot',{captureBeyondViewport:true})).data,'base64'));
   }
 };
 // Received documents are entered on the frontend; the admin only lists, shows and deletes them (D-051)
 await go('/admin/received-document');
 await waitFor('document.querySelector("a[href$=\'/show\']")');
 assert(await evaluate('!document.querySelector("a[href$=\'/received-document/create\']") && !document.querySelector("a[href$=\'/edit\']")'),'Admin received documents must be read-only');
 const receivedShow=await evaluate('new URL(document.querySelector("a[href$=\'/show\']").href).pathname');
 await go(receivedShow);
 await waitFor('!!document.querySelector("main table")');
 await assertNoOverflow('received-document-show');
 await send('Emulation.clearDeviceMetricsOverride');
 await go('/admin/invoice');
 await waitFor('document.readyState === "complete" && !!document.querySelector("table")');
 assert(await evaluate('!document.querySelector("a[href$=\'/invoice/create\']") && !document.querySelector("a[href$=\'/edit\']")'),'Admin invoices must be read-only');
 await go('/admin/product/create');await waitFor('!!document.querySelector("[name=name]")');
 assert(await evaluate('!document.querySelector("[name=supplier_id]")'),'Product create must have no supplier selector');
 await go('/admin/product');await waitFor('document.querySelector("a[href$=\'/edit\']")');
 const productEdit=await evaluate('new URL(document.querySelector("a[href$=\'/edit\']").href).pathname');
 await go(productEdit);await waitFor('!!document.querySelector("[name=name]")');
 assert(await evaluate('!document.querySelector("[name=supplier_id]")'),'Product edit must have no supplier selector');
 assert(exceptions.length===0,'Browser JavaScript errors: '+exceptions.join(', '));
 console.log('All document form browser checks passed; no documents were saved.');
} finally {ws?.close();chrome.kill();await chromeExit;await rm(profile,{recursive:true,force:true});}
