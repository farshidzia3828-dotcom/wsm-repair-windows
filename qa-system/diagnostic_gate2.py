#!/usr/bin/env python3
"""R26 Gate 2 read-only runtime, native-window, and geometry diagnostics."""
from __future__ import annotations
import json,time
from pathlib import Path

DIAGNOSTIC_JS="""async()=>{
 const rect=selector=>{const e=document.querySelector(selector);if(!e)return null;const r=e.getBoundingClientRect();return{x:r.x,y:r.y,width:r.width,height:r.height,top:r.top,right:r.right,bottom:r.bottom,left:r.left}};
 const box=el=>{if(!el)return null;const r=el.getBoundingClientRect();return{x:r.x,y:r.y,width:r.width,height:r.height,top:r.top,right:r.right,bottom:r.bottom,left:r.left,offsetTop:el.offsetTop,offsetLeft:el.offsetLeft,offsetWidth:el.offsetWidth,offsetHeight:el.offsetHeight,scrollWidth:el.scrollWidth,scrollHeight:el.scrollHeight,clientWidth:el.clientWidth,clientHeight:el.clientHeight}};
 const METRIC_PROPS=['height','min-height','max-height','line-height','padding-top','padding-bottom','padding-left','padding-right','border-top-width','border-bottom-width','border-left-width','border-right-width','margin-top','margin-bottom','margin-left','margin-right','box-sizing','display','position','align-items','align-self','font-size','font-family','font-weight','overflow-x','overflow-y','white-space','text-align'];
 const pick=(el,props)=>{if(!el)return null;const s=getComputedStyle(el);const out={};for(const p of props){const v=s.getPropertyValue(p);if(v!=='')out[p]=v;}return out};
 const simplePath=(el)=>{if(!el)return null;let p=el.tagName.toLowerCase();if(el.id)p+='#'+el.id;else if(el.classList&&el.classList.length){const names=[];for(let i=0;i<el.classList.length&&names.length<2;i++)names.push(el.classList[i]);p+='.'+names.join('.')}return p};
 const matchesSafe=(el,sel)=>{try{return !!(el&&el.matches&&el.matches(sel));}catch(e){return false;}};
 const relevantRuleDecls=(style)=>{const out={};for(const p of METRIC_PROPS){const v=style.getPropertyValue(p);if(v!=='')out[p]=v;}return out;};
 const mediaMatches=(q)=>{try{return matchMedia(q).matches;}catch(e){return null;}};
 let topbar=null;
 try{topbar=document.querySelector('.topbar');}catch(e){topbar=null;}
 const ancestors=[];
 let node=topbar,depth=0;
 while(node&&node!==document.body&&depth<14){
   ancestors.push({depth:depth,tag:node.tagName.toLowerCase(),id:node.id||null,cls:(typeof node.className==='string')?node.className:null,path:simplePath(node),rect:box(node),offsetHeight:node.offsetHeight,scrollHeight:node.scrollHeight,clientHeight:node.clientHeight,computed:pick(node,METRIC_PROPS)});
   node=node.parentElement;depth++;
 }
 const children=[];
 if(topbar){for(const child of topbar.children){
   const s=getComputedStyle(child);
   children.push({tag:child.tagName.toLowerCase(),cls:(typeof child.className==='string')?child.className:null,path:simplePath(child),rect:box(child),textLength:(child.innerText||'').length,lineHeight:s.lineHeight,fontSize:s.fontSize,display:s.display,position:s.position,whiteSpace:s.whiteSpace,overflowX:s.overflowX,overflowY:s.overflowY});
 }}
 const stylesheets=[];
 try{
  for(const sheet of document.styleSheets){
   const entry={href:sheet.href||'inline',disabled:!!sheet.disabled,ruleCount:0,relevant:[]};
   let rules=[];
   try{rules=sheet.cssRules||[];}catch(e){entry.unreadable=true;stylesheets.push(entry);continue;}
   const walk=(list,mediaText)=>{for(const rule of list){
     if(rule.type===4){if(rule.media&&rule.media.mediaText)walk(rule.cssRules||[],rule.media.mediaText);continue;}
     if(rule.type===1&&topbar){entry.ruleCount++;if(matchesSafe(topbar,rule.selectorText)){const decls=relevantRuleDecls(rule.style);if(Object.keys(decls).length)entry.relevant.push({selector:rule.selectorText,decls:decls,media:mediaText||null});}}
   }};
   walk(rules,null);
   if(entry.relevant.length>24)entry.relevant=entry.relevant.slice(0,24);
   stylesheets.push(entry);
  }
 }catch(e){stylesheets.push({href:'unavailable',unreadable:true});}
 const mediaQueries=[];
 for(const q of ['(max-width: 760px)','(max-width: 900px)','(max-width: 1024px)','(max-width: 1200px)','(max-width: 1440px)','(max-width: 1920px)','(prefers-reduced-motion: reduce)','(prefers-color-scheme: dark)']){
   mediaQueries.push({query:q,matches:mediaMatches(q)});
 }
 const fonts=[];
 try{for(const face of document.fonts){fonts.push({family:face.family,style:face.style,weight:face.weight,status:face.status});}}catch(e){}
 const POSITION_PROPS=['position','top','left','right','bottom','border-top-width','border-left-width','border-right-width','border-bottom-width','margin-top','margin-bottom','margin-left','margin-right','padding-top','padding-bottom','padding-left','padding-right','transform','display','flex-direction','flex-wrap','align-items','justify-content','grid-template-columns','contain','isolation','overflow-x','overflow-y','height','min-height','max-height','width'];
 const desktopRules=()=>{const out=[];const adopted=[];const sheets=[];for(const sheet of document.styleSheets){sheets.push({sheet:sheet,href:sheet.href||'inline'});}for(const sheet of document.adoptedStyleSheets||[]){sheets.push({sheet:sheet,href:'adopted'});}for(const item of sheets){let rules;try{rules=item.sheet.cssRules}catch(e){continue}for(const r of rules||[]){try{const t=r.cssText||'';if(t.indexOf('grid-template-rows')>=0){const entry={selector:r.selectorText,text:t.slice(0,500),href:item.href};out.push(entry);if(item.href==='adopted')adopted.push(entry);}}catch(e){}}}return {rules:out.slice(0,50),adoptedRules:adopted.slice(0,20),stylesheets:sheets.length,adopted:document.adoptedStyleSheets?document.adoptedStyleSheets.length:0};};
 const shellInsets=()=>{const d=document.querySelector('.desktop');if(!d)return null;const kids=[];for(const c of d.children){const cs=getComputedStyle(c);kids.push({tag:c.tagName.toLowerCase(),path:simplePath(c),display:cs.display,position:cs.position,rect:box(c),marginTop:cs.marginTop,marginBottom:cs.marginBottom,paddingTop:cs.paddingTop,borderTopWidth:cs.borderTopWidth,height:cs.height,minHeight:cs.minHeight,flexGrow:cs.flexGrow,flexShrink:cs.flexShrink,flexBasis:cs.flexBasis,gridRow:cs.gridRow,gridColumn:cs.gridColumn});}const ds=getComputedStyle(d);return {rect:box(d),inlineStyle:d.getAttribute('style')||null,cssText:d.style&&d.style.cssText||null,desktopRules:desktopRules(),display:ds.display,position:ds.position,paddingTop:ds.paddingTop,borderTopWidth:ds.borderTopWidth,height:ds.height,minHeight:ds.minHeight,flexDirection:ds.flexDirection,gap:ds.gap,gridTemplateRows:ds.gridTemplateRows,alignContent:ds.alignContent,globalTopbar:rect('.wsm-global-topbar'),globalTopbarHeight:(document.querySelector('.wsm-global-topbar')||{}).offsetHeight||null,topbarMarginBottom:(function(){const t=document.querySelector('.topbar');if(!t)return null;const s=getComputedStyle(t);return s.marginBottom||null})(),topbarPosition:(function(){const t=document.querySelector('.topbar');if(!t)return null;return getComputedStyle(t).position||null})(),mq:{w900:matchMedia('(max-width: 900px)').matches,w1024:matchMedia('(max-width: 1024px)').matches,w760:matchMedia('(max-width: 760px)').matches,min761:matchMedia('(min-width: 761px)').matches},workspaceColumns:(function(){const w=document.querySelector('.workspace');return w?getComputedStyle(w).gridTemplateColumns:null})(),children:kids};};
 const chainFor=(sel)=>{const start=document.querySelector(sel);if(!start)return null;const steps=[];let el=start,depth=0;while(el&&depth<12){const parent=el.offsetParent;steps.push({depth:depth,path:simplePath(el),tag:el.tagName.toLowerCase(),id:el.id||null,cls:(typeof el.className==='string')?el.className:null,rect:box(el),offsetTop:el.offsetTop,offsetParent:parent?simplePath(parent):null,computed:pick(el,POSITION_PROPS)});el=el.parentElement;depth++;}return steps;};
 const positionChains={};
 for(const sel of ['.sidebar','.frame-shell','#app-frame','.main-panel']){positionChains[sel]=chainFor(sel);}
 const html=document.documentElement;
 const bodyEl=document.body;
 let rootEl=null;
 try{rootEl=document.querySelector('#root');}catch(e){rootEl=null;}
 let nativeWindow=null,nativeError='';
 try{const w=window.__TAURI__?.webviewWindow?.getCurrentWebviewWindow?.();if(w){const parts=await Promise.all([w.innerSize(),w.outerSize(),w.scaleFactor()]);nativeWindow={label:w.label,inner:parts[0],outer:parts[1],scaleFactor:parts[2]}}}catch(e){nativeError=String((e&&e.message)||e)}
 return {url:location.href,title:document.title,pathname:location.pathname,hash:location.hash,innerWidth,innerHeight,outerWidth,outerHeight,devicePixelRatio,screen:{w:screen.width,h:screen.height,aw:screen.availWidth,ah:screen.availHeight},visualViewport:visualViewport?{w:visualViewport.width,h:visualViewport.height,scale:visualViewport.scale,offsetTop:visualViewport.offsetTop,offsetLeft:visualViewport.offsetLeft}:null,docEl:{clientW:document.documentElement.clientWidth,clientH:document.documentElement.clientHeight,scrollW:document.documentElement.scrollWidth,scrollH:document.documentElement.scrollHeight},body:bodyEl?{clientW:bodyEl.clientWidth,clientH:bodyEl.clientHeight,rect:rect('body'),textLength:(bodyEl.innerText||'').length}:null,rects:{topbar:rect('.topbar'),workspace:rect('.workspace'),mainPanel:rect('.main-panel'),frameShell:rect('.frame-shell'),appFrame:rect('#app-frame'),sidebar:rect('.sidebar')},nativeWindow,nativeError,fontsStatus:document.fonts?document.fonts.status:null,readyState:document.readyState,appButtons:document.querySelectorAll('[data-app-id]').length,hasTauri:!!window.__TAURI__,hasTauriInternals:!!window.__TAURI_INTERNALS__,currentLabel:window.__TAURI__?.webviewWindow?.getCurrentWebviewWindow?.().label||null,storageKeys:Object.keys(localStorage).sort().slice(0,30),hasToken:!!localStorage.getItem('wsm_token'),hasCaptureToken:localStorage.getItem('wsm_token')==='capture-token',frameCount:document.querySelectorAll('iframe').length,frameSources:[...document.querySelectorAll('iframe')].map(f=>f.src),background:bodyEl?getComputedStyle(bodyEl).backgroundColor:null,shell:{topbarExists:!!topbar,topbarRect:box(topbar),topbarOffsetHeight:topbar?topbar.offsetHeight:null,topbarScrollHeight:topbar?topbar.scrollHeight:null,topbarClientHeight:topbar?topbar.clientHeight:null,topbarComputed:topbar?pick(topbar,METRIC_PROPS):null,ancestors:ancestors,children:children,stylesheets:stylesheets,mediaQueries:mediaQueries,rootClasses:{html:html?String(html.className||''):null,body:bodyEl?String(bodyEl.className||''):null,root:rootEl&&typeof rootEl.className==='string'?rootEl.className:null},fonts:fonts,fontsStatus:document.fonts?document.fonts.status:null,htmlComputed:html?pick(html,METRIC_PROPS):null,bodyComputed:bodyEl?pick(bodyEl,METRIC_PROPS):null,documentScrollHeight:html?html.scrollHeight:null,documentClientHeight:html?html.clientHeight:null,htmlRectHeight:html?html.getBoundingClientRect().height:null,visualViewportOffset:{top:window.visualViewport?window.visualViewport.offsetTop:null,left:window.visualViewport?window.visualViewport.offsetLeft:null},positionChains:positionChains,shellInsets:shellInsets()}}}
"""

def capture_runtime_diagnostic(engine:str,page,scenario_key:str,out_root:Path)->dict:
 data=page.evaluate(DIAGNOSTIC_JS);data.update({'engine':engine,'scenario':scenario_key,'captured_at_unix':time.time()});path=out_root/engine/f'{scenario_key}.json';path.parent.mkdir(parents=True,exist_ok=True);path.write_text(json.dumps(data,indent=2,ensure_ascii=False)+'\n',encoding='utf-8');return data
