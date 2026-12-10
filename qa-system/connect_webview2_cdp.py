#!/usr/bin/env python3
"""Attach Playwright to a debug WebView2 CDP endpoint and write runtime evidence."""
import argparse,json
from pathlib import Path
from playwright.sync_api import sync_playwright
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--endpoint',default='http://127.0.0.1:9222');ap.add_argument('--output',type=Path,required=True);a=ap.parse_args()
 with sync_playwright() as pw:
  browser=pw.chromium.connect_over_cdp(a.endpoint);pages=[p for c in browser.contexts for p in c.pages]
  if not pages:raise RuntimeError('No WebView2 page exposed over CDP')
  rows=[]
  for p in pages:
   rows.append({'url':p.url,'title':p.title(),'body_children':p.locator('body').evaluate('(e)=>e.children.length') if p.locator('body').count() else 0})
  evidence={'connected':True,'endpoint':a.endpoint,'contexts':len(browser.contexts),'pages':len(pages),'page_details':rows,'passed':all(r['body_children']>0 for r in rows)};browser.close()
 a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(evidence,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':evidence['passed'],'contexts':evidence['contexts'],'pages':evidence['pages']}));return 0 if evidence['passed'] else 1
if __name__=='__main__':raise SystemExit(main())
