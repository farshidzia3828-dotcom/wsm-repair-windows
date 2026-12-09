#!/usr/bin/env python3
"""Fail-closed Gate 3 comparator for 125 Chromium/WebView2 interaction traces."""
from __future__ import annotations
import argparse, hashlib, json
from pathlib import Path

EXPECTED = 125
REQUIRED = ("scenario", "dom", "api", "console", "storage")

def sha(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()

def load(root: Path) -> dict[str, Path]:
    return {p.relative_to(root).with_suffix("").as_posix(): p for p in root.rglob("*.json") if p.is_file()}

def strict_json(text):
    def pairs(items):
        out={}
        for k,v in items:
            if k in out: raise ValueError(f"duplicate JSON key: {k}")
            out[k]=v
        return out
    def constant(value): raise ValueError(f"non-finite JSON constant: {value}")
    return json.loads(text, object_pairs_hook=pairs, parse_constant=constant)

def valid_sha(value): return len(str(value or ''))==64 and all(c in '0123456789abcdef' for c in str(value).lower())
def render_env_ok(env):
    if not (isinstance(env,dict) and all(isinstance(env.get(k),str) and env.get(k) for k in ('body_font_family','body_font_size','body_font_weight','direction','color_scheme'))): return False
    fonts=env.get('fonts');first=env['body_font_family'].split(',',1)[0].strip().strip("'\"").casefold()
    return isinstance(fonts,list) and bool(fonts) and all(isinstance(f,dict) and set(f)=={'family','style','weight','status'} and all(isinstance(f.get(k),str) and f.get(k) for k in ('family','style','weight')) and f.get('status')=='loaded' for f in fonts) and any(f['family'].strip().strip("'\"").casefold()==first for f in fonts)
def render_readiness_ok(value):
    return isinstance(value,dict) and set(value)=={'resource_wait_timed_out','storage_stable','motion_policy'} and value.get('resource_wait_timed_out') is False and value.get('storage_stable') is True and value.get('motion_policy')=='animations-and-transitions-disabled'
def render_stability_ok(value):
    keys={'body_width','body_height','scroll_width','scroll_height'}
    return isinstance(value,dict) and set(value)=={'stable','pending_images','first','second','repeat_screenshot_identical'} and value.get('stable') is True and value.get('repeat_screenshot_identical') is True and value.get('pending_images')==0 and isinstance(value.get('first'),dict) and isinstance(value.get('second'),dict) and set(value['first'])==set(value['second'])==keys and value['first']==value['second'] and all(isinstance(v,(int,float)) and not isinstance(v,bool) and v>=0 for v in value['first'].values())
def trace_shape(d,name,app,width,height):
    if not (isinstance(d,dict) and set(d)==set(REQUIRED) and d.get('scenario')==name): return False
    dom=d.get('dom');api=d.get('api');console=d.get('console');storage=d.get('storage')
    env=dom.get('render_environment',{}) if isinstance(dom,dict) else {};dom_ok=isinstance(dom,dict) and dom.get('active_app_id')==app and isinstance(dom.get('title'),str) and isinstance(dom.get('url_path'),str) and valid_sha(dom.get('html_sha256')) and dom.get('inner_width')==width and dom.get('inner_height')==height and isinstance(dom.get('device_pixel_ratio'),(int,float)) and dom.get('device_pixel_ratio')>0 and render_env_ok(env) and render_readiness_ok(dom.get('render_readiness')) and render_stability_ok(dom.get('render_stability'))
    api_ok=isinstance(api,list) and len(api)>0 and all(isinstance(x,dict) and set(x)=={'method','route','status'} and x.get('method') in {'GET','POST','PUT','PATCH','DELETE','OPTIONS','HEAD'} and isinstance(x.get('route'),str) and '://' not in x.get('route') and not any(secret in x.get('route').lower() for secret in ('token=','password=','secret=','key=')) and isinstance(x.get('status'),int) and 100<=x.get('status')<=599 for x in api)
    storage_ok=isinstance(storage,dict) and set(storage)=={'localStorage','indexedDB','serviceWorker'} and isinstance(storage.get('localStorage'),dict) and isinstance(storage.get('indexedDB'),(dict,list)) and isinstance(storage.get('serviceWorker'),dict)
    sensitive={'wsm_token','wsm_refresh','wsm_sign_key'};redacted=storage_ok and all(k not in storage['localStorage'] or storage['localStorage'][k]=='<redacted>' for k in sensitive)
    console_ok=isinstance(console,list) and all(isinstance(v,dict) and set(v)=={'type','text'} and isinstance(v.get('type'),str) and isinstance(v.get('text'),str) and v.get('type').lower() not in {'error','assert','pageerror','resourceerror'} for v in console)
    return dom_ok and api_ok and console_ok and storage_ok and redacted

def canonical(value):
    if isinstance(value, dict): return {k: canonical(value[k]) for k in sorted(value)}
    if isinstance(value, list): return [canonical(v) for v in value]
    return value

def main() -> int:
    ap=argparse.ArgumentParser()
    ap.add_argument("--chromium",type=Path,required=True)
    ap.add_argument("--webview2",type=Path,required=True)
    ap.add_argument("--output",type=Path,required=True)
    ap.add_argument("--scenario-manifest",type=Path,required=True)
    a=ap.parse_args(); left,right=load(a.chromium),load(a.webview2); manifest=strict_json(a.scenario_manifest.read_text(encoding='utf-8-sig'));expected_names=[x['key'] for x in manifest.get('scenarios',[])];expected_apps={x['key']:x['app_id'] for x in manifest.get('scenarios',[])};expected_sizes={x['key']:(x['width'],x['height']) for x in manifest.get('scenarios',[])};
    if len(expected_names)!=EXPECTED or len(set(expected_names))!=EXPECTED: raise SystemExit('scenario manifest must contain exactly 125 unique keys')
    names=sorted(set(left)|set(right)); rows=[]
    for name in names:
        row={"pair":name,"passed":False,"chromium":str(left.get(name,"")),"webview2":str(right.get(name,""))}
        if name not in left or name not in right: row["error"]="missing counterpart";rows.append(row);continue
        try: x=strict_json(left[name].read_text(encoding="utf-8")); y=strict_json(right[name].read_text(encoding="utf-8"))
        except Exception as e: row["error"]="invalid json: "+str(e);rows.append(row);continue
        missing={"chromium":[k for k in REQUIRED if k not in x],"webview2":[k for k in REQUIRED if k not in y]}
        width,height=expected_sizes.get(name,(None,None));types_ok={"chromium":trace_shape(x,name,expected_apps.get(name),width,height),"webview2":trace_shape(y,name,expected_apps.get(name),width,height)}
        row.update({"chromium_sha256":sha(left[name]),"webview2_sha256":sha(right[name]),"missing":missing,"types_and_scenario_valid":types_ok})
        if missing["chromium"] or missing["webview2"]: row["error"]="required trace fields missing";rows.append(row);continue
        if not all(types_ok.values()): row["error"]="trace types invalid or scenario does not match pair key";rows.append(row);continue
        fields={k:canonical(x[k])==canonical(y[k]) for k in REQUIRED}
        row.update({"fields":fields,"passed":all(fields.values())})
        if not row["passed"]: row["mismatched_fields"]=[k for k,v in fields.items() if not v]
        rows.append(row)
    report={"gate":3,"expected_pairs":EXPECTED,"actual_pair_names":len(names),"scenario_manifest":str(a.scenario_manifest),"scenario_manifest_sha256":sha(a.scenario_manifest),"scenario_keys_match":set(names)==set(expected_names),"required_fields":list(REQUIRED),"passed_pairs":sum(bool(r["passed"]) for r in rows),"failed_pairs":sum(not bool(r["passed"]) for r in rows),"pairs":rows}
    report["passed"]=len(names)==EXPECTED and report["scenario_keys_match"] and report["passed_pairs"]==EXPECTED
    a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
    print(json.dumps({k:report[k] for k in ("passed","expected_pairs","actual_pair_names","passed_pairs","failed_pairs")}))
    return 0 if report["passed"] else 1
if __name__=="__main__": raise SystemExit(main())
