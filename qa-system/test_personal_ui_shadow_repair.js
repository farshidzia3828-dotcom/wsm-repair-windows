/* Local regression: jsdom is a test-only dependency, never shipped with the app. */
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');
const source = fs.readFileSync(path.join(__dirname, 'personal_ui_runtime_repair.js'), 'utf8');
const tick = () => new Promise(resolve => setTimeout(resolve, 15));

async function main() {
  const dom = new JSDOM('<!doctype html><html><head></head><body><div class="wsm-club-host"></div></body></html>', {
    url: 'https://example.test/?desktop=1#/club?club=overview', runScripts: 'outside-only', pretendToBeVisual: true
  });
  const window = dom.window;
  const readable=window.document.createElement('style');readable.id='wsm-desktop-readable-ui';
  const originalReadable='#root h1{font-size:26px!important;line-height:1.35!important}\n#root button{font-size:15px!important;font-weight:600!important}\n#root .unchanged{color:red}';
  readable.textContent=originalReadable;window.document.head.appendChild(readable);
  const host = window.document.querySelector('.wsm-club-host');
  const root = host.attachShadow({mode: 'open'});
  const sourceBundle=fs.readFileSync(path.join(__dirname,'../source68/wp-store-manager/wsm-app/dist/assets/index-CGULLPG5.js'),'utf8');
  const start='\n.club-sidebar,.club-mobile-nav{display:none!important}\n.club-workspace{display:grid!important;grid-template-columns:minmax(0,1fr)!important;min-height:100dvh!important';
  const end='@media(max-width:760px){.club-view-host{padding:12px!important}.club-topbar{padding:10px 12px!important}}\n';
  const startAt=sourceBundle.indexOf(start),endAt=sourceBundle.indexOf(end,startAt);
  assert(startAt>=0 && endAt>startAt, 'canonical desktop sizing block must be identifiable');
  const enlargement=sourceBundle.slice(startAt,endAt+end.length);
  root.innerHTML = '<style>.before{color:red}'+enlargement+'.after{color:blue}</style><div class="club-workspace">initial</div>';

  // Emulate the existing calendar wrapper: installing the repair must preserve it.
  const previousAttach = window.Element.prototype.attachShadow;
  let priorCalls = 0;
  window.Element.prototype.attachShadow = function(options) {
    priorCalls++;
    return previousAttach.call(this, options);
  };
  window.eval(source);
  const installedAttach = window.Element.prototype.attachShadow;
  window.eval(source);
  assert.strictEqual(window.Element.prototype.attachShadow, installedAttach, 'duplicate script execution must not stack wrappers');
  await tick();
  assert.equal(root.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1);
  const originalStyle=root.querySelector('style:not(#wsm-personal-desktop-layout-v1)');
  assert.equal(originalStyle.textContent,'.before{color:red}.after{color:blue}', 'only the desktop sizing block is removed');
  for (let iteration = 0; iteration < 3; iteration++) {
    root.innerHTML = '<div class="club-workspace">redraw</div>';
    await tick();
    assert.equal(root.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1, 'style must return once after shadow redraw');
  }
  window.location.hash = '#/club?club=pos';
  await tick();
  assert(host.classList.contains('wsm-personal-ui-pos'));
  root.innerHTML = '<div class="club-workspace">pos redraw</div>';
  await tick();
  assert.equal(root.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1);
  assert(host.classList.contains('wsm-personal-ui-pos'));
  const documentStyle = window.document.getElementById('wsm-personal-document-layout-v1');
  window.location.hash = '#/products';
  await tick();
  assert.equal(documentStyle.textContent, '', 'store route must not receive document repair CSS');
  window.location.hash = '#/security';
  await tick();
  assert(documentStyle.textContent.includes('#root main.pb-28'), 'security route receives sizing CSS');
  assert(!readable.textContent.includes('font-size:26px') && readable.textContent.includes('.unchanged'), 'security removes desktop-only font sizing but retains unrelated rules');
  window.location.hash = '#/orders';
  await tick();
  assert.equal(documentStyle.textContent, '', 'document CSS removed when returning to store');
  assert.equal(readable.textContent, originalReadable, 'store typography restored byte-for-byte');
  window.location.hash = '#/club?club=lockers';
  await tick();
  assert(!readable.textContent.includes('font-size:26px'), 'lockers removes document desktop sizing');
  window.location.hash = '#/orders';
  await tick();
  assert.equal(readable.textContent, originalReadable, 'store typography restored after lockers');
  const second = window.document.createElement('div');
  second.className = 'wsm-club-host';
  const secondRoot = second.attachShadow({mode:'open'});
  window.document.body.appendChild(second);
  await tick();
  assert.equal(secondRoot.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1, 'new host receives style');
  secondRoot.innerHTML = '<div>redraw</div>';
  await tick();
  assert.equal(secondRoot.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1, 'new host redraw receives style');
  const late = window.document.createElement('div');
  late.className = 'wsm-club-host';
  window.document.body.appendChild(late);
  await tick();
  const lateRoot = late.attachShadow({mode:'open'});
  lateRoot.innerHTML = '<div>late attachment</div>';
  await tick();
  assert.equal(lateRoot.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 1, 'late open shadow root receives style');
  const unrelated = window.document.createElement('div');
  window.document.body.appendChild(unrelated);
  const unrelatedRoot = unrelated.attachShadow({mode:'open'});
  await tick();
  assert.equal(unrelatedRoot.querySelectorAll('#wsm-personal-desktop-layout-v1').length, 0, 'unrelated shadow roots unchanged');
  assert.equal(priorCalls, 3, 'existing attachShadow wrapper is preserved');
  console.log('PASS shadow style reinstalls once after redraws, host replacement and late attachment (DOM only)');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
