#!/usr/bin/env python3
"""Copy all dist/assets files into the packaged absolute-URL tree and emit fail-closed evidence."""
import argparse,hashlib,json,shutil
from pathlib import Path

def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--dist',type=Path,required=True);ap.add_argument('--output',type=Path,required=True);a=ap.parse_args()
 source=a.dist/'assets';target=a.dist/'wp-content/plugins/wp-store-manager/wsm-app/assets'
 if not source.is_dir():raise SystemExit('dist/assets is missing')
 rows=[]
 def copy(src,dst,source_name,packaged_name):
  dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(src,dst);s=sha(src);d=sha(dst);rows.append({'source':source_name,'packaged_path':packaged_name,'source_sha256':s,'packaged_sha256':d,'bytes':dst.stat().st_size,'identical':s==d})
 for src in sorted(p for p in source.rglob('*') if p.is_file() and not p.is_symlink()):
  rel=src.relative_to(source);copy(src,target/rel,(Path('wsm-app/dist/assets')/rel).as_posix(),(Path('wsm-app/dist/wp-content/plugins/wp-store-manager/wsm-app/assets')/rel).as_posix())
 icon=a.dist/'icon-192.png'
 if not icon.is_file():raise SystemExit('dist/icon-192.png is missing')
 copy(icon,a.dist/'favicon.ico','wsm-app/dist/icon-192.png','wsm-app/dist/favicon.ico')
 passed=bool(rows) and all(r['bytes']>0 and r['identical'] for r in rows)
 report={'passed':passed,'asset_count':len(rows),'assets':rows};a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
 print(json.dumps({'passed':passed,'asset_count':len(rows)}));return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
