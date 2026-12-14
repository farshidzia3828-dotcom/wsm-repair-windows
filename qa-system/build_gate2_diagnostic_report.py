#!/usr/bin/env python3
"""Build a human-readable R22 diagnostic report from captured evidence."""
import argparse,json
from pathlib import Path

def load(p):
 try:return json.loads(p.read_text(encoding='utf-8-sig'))
 except Exception:return None

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--evidence',type=Path,required=True);a=ap.parse_args();e=a.evidence
 png=load(e/'diagnostic-png-analysis.json') or {};summary=png.get('summary',{});gate=load(e/'gate-2.json') or {}
 roots=e/'gate2-runtime-diagnostics';pairs=[]
 for cp in sorted((roots/'chromium').rglob('*.json')) if (roots/'chromium').exists() else []:
  rel=cp.relative_to(roots/'chromium');wp=roots/'webview2'/rel;c=load(cp);w=load(wp)
  if c and w:pairs.append((rel.with_suffix('').as_posix(),c,w))
 url_mismatch=sum(c.get('pathname')!=w.get('pathname') or c.get('hash')!=w.get('hash') for _,c,w in pairs)
 geometry_mismatch=sum((c.get('innerWidth'),c.get('innerHeight'),c.get('devicePixelRatio'))!=(w.get('innerWidth'),w.get('innerHeight'),w.get('devicePixelRatio')) for _,c,w in pairs)
 state_mismatch=sum((c.get('appButtons'),c.get('hasToken'))!=(w.get('appButtons'),w.get('hasToken')) for _,c,w in pairs)
 blank=summary.get('webview2_blank_count',0);size=summary.get('size_mismatch_count',0);globaldiff=summary.get('pairs_pct_gt10_over_90',0)
 if blank>50:classification='A — WebView2 blank/near-blank'
 elif size>50 or geometry_mismatch>len(pairs)/2:classification='B — dimensions/DPR mismatch'
 elif url_mismatch>len(pairs)/2 or state_mismatch>len(pairs)/2:classification='C — URL/state/init mismatch'
 elif globaldiff>50:classification='A/D unresolved — global pixel difference; inspect representative images before flags'
 else:classification='D/other — geometry/state mostly match; inspect font/raster diff concentration'
 lines=['# Gate 2 0/125 Diagnostic Report','', '## PNG Analysis',f"- Total Chromium PNGs: {summary.get('chromium_png_count','N/A')}",f"- Total WebView2 PNGs: {summary.get('webview2_png_count','N/A')}",f"- WebView2 blank count: {blank}",f"- Size mismatch count: {size}",f"- Mean of pair mean diff: {summary.get('mean_of_pair_mean_diff','N/A')}",f"- Pairs with >90% pixels over delta 10: {globaldiff}",'','## Runtime/DOM Analysis',f'- Diagnostic pairs: {len(pairs)}',f'- URL/hash mismatches: {url_mismatch}',f'- inner-size/DPR mismatches: {geometry_mismatch}',f'- appButtons/token-state mismatches: {state_mismatch}','',f'## Classification','',f'**{classification}**','','## Gate 2 comparator',f"- Passed pairs: {gate.get('passed_pairs','N/A')}",f"- Failed pairs: {gate.get('failed_pairs','N/A')}",'','## Evidence paths','- `diagnostic-png-analysis.json`','- `gate2-runtime-diagnostics/chromium/**/*.json`','- `gate2-runtime-diagnostics/webview2/**/*.json`','- `gate-2.json`','- `gate-2-screenshots/`','','## Safety confirmation','- This report does not change thresholds.','- No source68 file is modified.','- No production CSP or release CDP setting is changed.','- No fix is selected until this evidence is inspected.','']
 (e/'DIAGNOSTIC-REPORT.md').write_text('\n'.join(lines),encoding='utf-8');print(classification);return 0
if __name__=='__main__':raise SystemExit(main())
