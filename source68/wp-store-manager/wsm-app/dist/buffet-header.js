/* Shared buffet shortcut. No credential persistence, financial writes or permission grants. */
(()=>{'use strict';
 if(window.WSM_BuffetShortcut)return;
 const embedded=window.parent!==window,ID='wsm-buffet-shortcut',DOCK='wsm-buffet-shortcut-header';
 let scheduled=false,opener=null;const watched=new WeakSet();
 const style=document.createElement('style');style.id='wsm-buffet-shortcut-style';style.textContent=`
 /* Keep update/support notices away from shared header hit targets. Preserve the update button and its sale-in-flight guard. */
 #wsm-offline-support-warning,#wsm-sw-update-banner{top:auto!important;bottom:calc(70px + env(safe-area-inset-bottom,0px))!important}
 #root [data-testid="global-buffet"]{display:none!important}
 #${ID}{position:relative;display:inline-flex;align-items:center;justify-content:center;gap:7px;flex:none;min-width:44px;min-height:44px;padding:8px 11px;border:1px solid #637294;border-radius:11px;background:#202c44;color:#f1f5ff;cursor:pointer;font:13px/1.4 Tahoma,Arial,sans-serif;box-sizing:border-box}
 #${ID}[hidden],#${DOCK}[hidden]{display:none!important}#${ID}:focus-visible{outline:3px solid #a5b4fc;outline-offset:3px}#${ID}.is-pending{color:#fff;background:#922d42;border-color:#fb7185}#${ID} svg{width:20px;height:20px;flex:none}#${ID} .buffet-count{min-width:20px;padding:2px 4px;border-radius:99px;background:#ef3340;color:white;font-weight:bold;text-align:center}#${ID} .buffet-count[hidden]{display:none}#${ID}.is-stale{border-style:dashed}
 #${DOCK}{position:fixed;inset:0 0 auto 0;z-index:999991;min-height:56px;padding:6px 12px;box-sizing:border-box;display:flex;align-items:center;justify-content:flex-start;direction:rtl;background:#141a2cf5;border-bottom:1px solid #43516a}
 body.wsm-buffet-docked #wsm-athlete-portal-admin{top:56px!important}body.wsm-buffet-docked #root{padding-top:56px!important}body.wsm-buffet-docked .wsm-club-host{height:calc(100dvh - 56px)!important;min-height:0!important}
 #wsm-global-buffet-dialog{box-sizing:border-box}#wsm-global-buffet-dialog::backdrop{background:#0009}#wsm-global-buffet-dialog [data-buffet-close]{min-width:44px;min-height:44px}#wsm-global-buffet-dialog [data-buffet-close]:focus-visible{outline:3px solid #a5b4fc;outline-offset:2px}
 @media(max-width:600px){#${ID}{padding:8px;gap:4px}#${ID} .buffet-label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}#${DOCK} #${ID} .buffet-label{position:static;width:auto;height:auto;clip-path:none}#${DOCK}{padding-inline:10px}}
 @media(prefers-reduced-motion:reduce){#${ID}{transition:none}}
 @media print{#${DOCK},#${ID}{display:none!important}body.wsm-buffet-docked #root{padding-top:0!important}}
 `;document.head.appendChild(style);
 const button=document.createElement('button');button.id=ID;button.type='button';button.hidden=true;button.setAttribute('aria-haspopup','dialog');button.setAttribute('aria-expanded','false');button.setAttribute('data-testid','buffet-shortcut');
 button.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h2l2.5 12h11L21 6H6M8 20h.01M18 20h.01"/></svg><span class="buffet-label">سفارش‌های بوفه</span><span class="buffet-count" aria-hidden="true" hidden></span>';
 const dock=document.createElement('header');dock.id=DOCK;dock.hidden=true;dock.setAttribute('aria-label','دسترسی سریع سفارش‌های بوفه');
 function close(){document.getElementById('wsm-global-buffet-dialog')?.close();}
 function render(){
  scheduled=false;
  const state=window.WSM_BuffetHeaderState||{},authorized=!!localStorage.getItem('wsm_token')&&state.available===true,allowed=!embedded&&authorized;
  if(!allowed){button.hidden=true;dock.hidden=true;if(document.body.classList.contains('wsm-buffet-docked'))document.body.classList.remove('wsm-buffet-docked');if(!authorized)close();return;}
  const raw=Number(state.count),count=Number.isFinite(raw)?Math.max(0,Math.floor(raw)):0,stale=navigator.onLine===false||state.stale===true;
  button.hidden=false;button.classList.toggle('is-pending',count>0);button.classList.toggle('is-stale',stale);
  const label='سفارش‌های بوفه'+(count?'، '+count+' سفارش در انتظار':'')+(stale?'؛ آخرین وضعیت دریافت‌شده، آفلاین یا ارتباط نامطمئن':'');button.setAttribute('aria-label',label);button.title=label;
  const badge=button.querySelector('.buffet-count');badge.hidden=count===0;badge.textContent=count>99?'99+':String(count);
  let header=document.querySelector('#root .wsm-global-topbar');
  let visible=header&&header.getClientRects().length&&getComputedStyle(header).display!=='none';
  if(!visible){const host=document.querySelector('.wsm-club-host'),shadow=host?.shadowRoot;
   if(shadow){if(!watched.has(shadow)){watched.add(shadow);observer.observe(shadow,{subtree:true,childList:true,attributes:true,attributeFilter:['style','class']});}
    const candidate=shadow.querySelector('.club-topbar');
    if(candidate&&candidate.getClientRects().length&&getComputedStyle(candidate).display!=='none'){
     if(!shadow.getElementById('wsm-buffet-shortcut-style'))shadow.appendChild(style.cloneNode(true));
     header=candidate;visible=true;
    }
   }
  }
  const target=visible?(header.querySelector('.wsm-global-actions')||header):dock;
  if(button.parentNode!==target)target.prepend(button);
  if(!visible&&!dock.isConnected)document.body.appendChild(dock);
  dock.hidden=!!visible;if(document.body.classList.contains('wsm-buffet-docked')===!!visible)document.body.classList.toggle('wsm-buffet-docked',!visible);
 }
 function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(render);}}
 button.addEventListener('click',()=>{if(!button.hidden&&window.WSM_BuffetHeaderState?.available===true){opener=button;window.WSM_GlobalHeaderAction?.('buffet');button.setAttribute('aria-expanded',String(!!document.getElementById('wsm-global-buffet-dialog')));}});
 const SESSION_CACHE='wsm_buffet_header_session_v1';
 function scope(){const token=localStorage.getItem('wsm_token')||'';if(!token)return '';let hash=2166136261;for(let i=0;i<token.length;i++)hash=Math.imul(hash^token.charCodeAt(i),16777619);return location.origin+':'+(hash>>>0).toString(16);}
 function remember(){const state=window.WSM_BuffetHeaderState||{};try{if(state.available===false)sessionStorage.removeItem(SESSION_CACHE);else if(state.available===true&&state.stale!==true&&navigator.onLine)sessionStorage.setItem(SESSION_CACHE,JSON.stringify({scope:scope(),count:state.count,at:Date.now()}));}catch(_){}schedule();}
 function restore(){try{const cached=JSON.parse(sessionStorage.getItem(SESSION_CACHE)||'null');if(navigator.onLine||!cached||!scope()||cached.scope!==scope()||Date.now()-cached.at<0||Date.now()-cached.at>3600000)return false;window.WSM_BuffetHeaderState={available:true,count:cached.count,stale:true};window.dispatchEvent(new Event('wsm:buffet-status'));if(embedded)window.parent.postMessage({type:'WSM_BUFFET_HEADER_STATE',state:window.WSM_BuffetHeaderState},location.origin);return true;}catch(_){return false;}}
 window.WSM_BuffetShortcut={refresh:schedule,restore,dialogClosed(){button.setAttribute('aria-expanded','false');if(opener?.isConnected&&!opener.hidden)opener.focus();opener=null;}};
 window.addEventListener('wsm:buffet-status',remember);window.addEventListener('online',schedule);window.addEventListener('offline',schedule);window.addEventListener('hashchange',schedule);
 window.addEventListener('storage',e=>{if(e.key==='wsm_token'||e.key===null){window.WSM_BuffetHeaderState={available:false,count:0};try{sessionStorage.removeItem(SESSION_CACHE);}catch(_){}close();schedule();}});
 window.addEventListener('wsm:auth-lost',()=>{window.WSM_BuffetHeaderState={available:false,count:0};try{sessionStorage.removeItem(SESSION_CACHE);}catch(_){}close();schedule();});
 const observer=new MutationObserver(mutations=>{if(mutations.some(m=>!m.target.closest?.('#'+ID+',#'+DOCK+',#wsm-global-buffet-dialog')))schedule();});
 function start(){observer.observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:['style','class']});schedule();}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
