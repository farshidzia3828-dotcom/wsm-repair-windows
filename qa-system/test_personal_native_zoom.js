'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM} = require('jsdom');
const source = fs.readFileSync(path.join(__dirname,'personal_native_zoom.js'),'utf8');
async function check(label, failure = false) {
  const dom = new JSDOM('<!doctype html><html><body></body></html>', {url:'https://tauri.localhost/', runScripts:'outside-only'});
  const calls=[]; const w=dom.window;
  w.__TAURI_INTERNALS__={};w.__TAURI__={webview:{getCurrentWebview:()=>({label,setZoom:(value)=>{calls.push(value);return failure?Promise.reject(new Error('stub')):Promise.resolve()}})}};
  w.eval(source); await new Promise(resolve=>setTimeout(resolve,0));
  assert.deepEqual(calls,['main','wsm-pos-window','wsm-attendance-window'].includes(label)?[1]:[]);
  if(calls.length) assert.equal(w.document.documentElement.dataset.wsmNativeZoom,failure?'failed':'applied');
  w.close();
}
(async()=>{for(const label of ['main','wsm-pos-window','wsm-attendance-window','unknown'])await check(label);await check('main',true);
const dom=new JSDOM('<!doctype html><html><body></body></html>',{url:'https://example.test/',runScripts:'outside-only'});dom.window.eval(source);assert.equal(dom.window.document.documentElement.dataset.wsmNativeZoom,undefined);dom.window.close();console.log('PASS native zoom dispatch stubs (not a WebView2 runtime test)');})().catch(e=>{console.error(e);process.exitCode=1});
