const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const assert = require('assert');

(async () => {
  const browser = await chromium.launch({ headless: true, ...(process.env.WSM_CHROMIUM_PATH ? { executablePath: process.env.WSM_CHROMIUM_PATH } : {}) });
  const routes = ['overview','members','plans','attendance','staff','reports','directory','sms','users','settings','athlete_portal','raffles','hardware','lockers','pos'];
  for (const width of [1366, 1024, 800, 600]) {
    const page = await browser.newPage({ viewport: { width, height: 768 } });
    await page.goto('http://127.0.0.1:4173/?desktop=1#/club?club=overview');
    await page.setContent(`<!doctype html><html style="height:100%"><body style="margin:0;height:100%;overflow:hidden"><div class="wsm-club-host" style="display:block;height:100%"></div><script>
      const h=document.querySelector('.wsm-club-host');const s=h.attachShadow({mode:'open'});
      s.innerHTML='<style>.club-workspace.is-pos-view .club-view-host {overflow:hidden!important}</style><div class="club-workspace is-pos-view"><aside class="club-sidebar">bad duplicate sidebar</aside><main class="club-main"><header class="club-topbar">top</header><section class="club-view-host"><div class="shell"><div class="grid"><article class="card">A</article><article class="card">B</article><article class="card">C</article><article class="card">D</article></div><div style="height:1800px"></div><div class="tablewrap"><table style="width:1600px"><tr><td>wide table</td></tr></table></div></div></section></main><nav class="club-mobile-nav">bad mobile nav</nav><button class="wsm-locker-tab">duplicate locker shortcut</button></div>';
    </script></body></html>`);
    await page.evaluate(() => history.replaceState(null, '', '/?desktop=1#/club?club=overview'));
    await page.addScriptTag({ path: path.join(__dirname, 'personal_ui_runtime_repair.js') });
    for (const route of routes) {
      await page.evaluate(r => { location.hash = '#/club?club=' + r; }, route);
      await page.waitForTimeout(20);
      const result = await page.evaluate(() => {
        const h=document.querySelector('.wsm-club-host'),r=h.shadowRoot,w=r.querySelector('.club-workspace'),m=r.querySelector('.club-main'),v=r.querySelector('.club-view-host');
        const wr=w.getBoundingClientRect(),mr=m.getBoundingClientRect(),hr=h.getBoundingClientRect(),table=r.querySelector('.tablewrap');
        v.scrollTop=0;const before=v.scrollTop;v.scrollTop=300;const after=v.scrollTop;table.scrollLeft=-120;if (!table.scrollLeft) table.scrollLeft=120;const tableScroll=table.scrollLeft;
        return {tableOverflow:table.scrollWidth-table.clientWidth,tableScroll,host:hr.width,workspace:wr.width,main:mr.width,sidebar:getComputedStyle(r.querySelector('.club-sidebar')).display,mobile:getComputedStyle(r.querySelector('.club-mobile-nav')).display,locker:getComputedStyle(r.querySelector('.wsm-locker-tab')).display,topbar:getComputedStyle(r.querySelector('.club-topbar')).display,before,after,bodyOverflow:document.documentElement.scrollWidth-document.documentElement.clientWidth,style:!!r.getElementById('wsm-personal-desktop-layout-v1'),documentStyle:!!document.getElementById('wsm-personal-document-layout-v1')};
      });
      assert(result.style && result.documentStyle, `${route}: style missing`);
      assert(result.workspace >= result.host * .98, `${route}: workspace squeezed ${JSON.stringify(result)}`);
      assert(result.main >= result.host * .98, `${route}: main squeezed ${JSON.stringify(result)}`);
      assert.equal(result.sidebar, 'none', `${route}: duplicate sidebar visible`);
      assert.equal(result.mobile, 'none', `${route}: duplicate mobile nav visible`);
      assert.equal(result.locker, 'none', `${route}: duplicate locker shortcut covers content`);
      if (route !== 'pos') assert(result.after > result.before, `${route}: vertical scrolling failed`);
      if (!['pos','attendance'].includes(route)) assert.notEqual(result.topbar, 'none', `${route}: topbar unexpectedly hidden`);
      else assert.equal(result.topbar, 'none', `${route}: compact child topbar selector did not apply inside shadow root`);
      assert(result.bodyOverflow <= 1, `${route}: document horizontal overflow`);
      assert(result.tableOverflow > 0 && result.tableScroll !== 0, `${route}: table must scroll within its container`);
    }
    // The real club renderer may replace the shadow tree after mount.
    await page.evaluate(() => {
      const root=document.querySelector('.wsm-club-host').shadowRoot;
      root.innerHTML='<div class="club-workspace"><main class="club-main"><section class="club-view-host">redrawn</section></main></div>';
    });
    await page.waitForFunction(() => document.querySelector('.wsm-club-host').shadowRoot.querySelectorAll('#wsm-personal-desktop-layout-v1').length === 1);
    await page.close();
  }

  for (const route of ['/users','/security','/activity']) {
    const page = await browser.newPage({ viewport: { width: 1200, height: 760 } });
    await page.goto('http://127.0.0.1:4173/ui-repair-preview.html');
    await page.setContent('<!doctype html><html><head><style>main>div{max-width:420px}</style></head><body style="margin:0"><div id="root"><div class="w-full"><main class="pb-28"><div>desktop page</div></main></div></div></body></html>');
    await page.evaluate(r => history.replaceState(null, '', '/?desktop=1#' + r), route);
    await page.addScriptTag({ path: path.join(__dirname, 'personal_ui_runtime_repair.js') });
    const result = await page.evaluate(() => { const root=document.querySelector('#root'),main=document.querySelector('main'),content=main.firstElementChild;return {root:root.getBoundingClientRect().width,main:main.getBoundingClientRect().width,content:content.getBoundingClientRect().width,overflow:document.documentElement.scrollWidth-document.documentElement.clientWidth}; });
    assert(result.main >= result.root * .98 && result.content >= result.main * .98, `${route}: document page squeezed ${JSON.stringify(result)}`);
    assert(result.overflow <= 1, `${route}: document page overflow`);
    await page.close();
  }

  const child = await browser.newPage({ viewport: { width: 1200, height: 760 } });
  await child.goto('http://127.0.0.1:4173/?desktop=1&desktopChild=1#/club?club=pos');
  await child.setContent('<!doctype html><html><body><div class="wsm-club-host"></div></body></html>');
  await child.evaluate(() => { window.__closed = 0; window.__TAURI__ = { window: { getCurrentWindow: () => ({ label: 'wsm-pos-window', close: async () => { window.__closed++; await new Promise(r=>setTimeout(r,25)); } }) } }; const h=document.querySelector('.wsm-club-host');const s=h.attachShadow({mode:'open'});s.innerHTML='<div class="club-workspace"><main class="club-main"><div class="club-view-host"><div class="club-pos-page">POS</div></div></main></div>'; });
  await child.evaluate(() => history.replaceState(null, '', '/?desktop=1&desktopChild=1#/club?club=pos'));
  await child.addScriptTag({ path: path.join(__dirname, 'personal_ui_runtime_repair.js') });
  await child.locator('#wsm-personal-window-close').dblclick({ delay: 0 });
  await child.waitForTimeout(40);
  assert.equal(await child.evaluate(() => window.__closed), 1, 'native close was not invoked exactly once');
  await child.close();

  const spoof = await browser.newPage({ viewport: { width: 1200, height: 760 } });
  await spoof.goto('http://127.0.0.1:4173/ui-repair-preview.html');
  await spoof.setContent('<!doctype html><html><body><div class="wsm-club-host"></div></body></html>');
  await spoof.evaluate(() => { history.replaceState(null, '', '/?desktop=1&desktopChild=1#/club?club=pos'); window.__closed=0; window.__TAURI__={window:{getCurrentWindow:()=>({label:'main',close:async()=>{window.__closed++}})}}; const h=document.querySelector('.wsm-club-host');h.attachShadow({mode:'open'}).innerHTML='<div class="club-workspace"></div>'; });
  await spoof.addScriptTag({ path: path.join(__dirname, 'personal_ui_runtime_repair.js') });
  assert.equal(await spoof.locator('#wsm-personal-window-close').count(), 0, 'main window spoofed with desktopChild must not receive close control');
  assert.equal(await spoof.evaluate(() => window.__closed), 0, 'main window close must not be invoked');
  await spoof.close();
  await browser.close();
  console.log('PASS personal UI runtime repair: 15 club routes x 4 viewports + redraw + 3 document routes + exact-once trusted native close');
})().catch(error => { console.error(error); process.exit(1); });
