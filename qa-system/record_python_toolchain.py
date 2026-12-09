#!/usr/bin/env python3
"""Record and enforce the exact Python evidence-toolchain versions."""
import argparse,hashlib,importlib.metadata as md,json,platform,subprocess,sys
from pathlib import Path
EXPECTED={'playwright':'1.57.0','Pillow':'11.3.0','scikit-image':'0.25.2','PyYAML':'6.0.3'}
def main():
 ap=argparse.ArgumentParser();ap.add_argument('--output',type=Path,required=True);ap.add_argument('--freeze-output',type=Path,required=True);a=ap.parse_args();actual={k:md.version(k) for k in EXPECTED};check=subprocess.run([sys.executable,'-m','pip','check'],text=True,capture_output=True);freeze=subprocess.run([sys.executable,'-m','pip','freeze','--all'],text=True,capture_output=True);lines=sorted(x.strip() for x in freeze.stdout.splitlines() if x.strip());freeze_text='\n'.join(lines)+'\n';a.freeze_output.parent.mkdir(parents=True,exist_ok=True);a.freeze_output.write_text(freeze_text,encoding='utf-8');passed=actual==EXPECTED and check.returncode==0 and freeze.returncode==0 and len(lines)>0
 payload={'passed':passed,'python':platform.python_version(),'implementation':platform.python_implementation(),'pip':md.version('pip'),'packages':actual,'expected_packages':EXPECTED,'pip_check_passed':check.returncode==0,'pip_check_sha256':hashlib.sha256((check.stdout+check.stderr).encode()).hexdigest(),'freeze_sha256':hashlib.sha256(freeze_text.encode()).hexdigest(),'freeze_packages':len(lines)};a.output.parent.mkdir(parents=True,exist_ok=True);a.output.write_text(json.dumps(payload,indent=2)+'\n',encoding='utf-8');print(json.dumps({'passed':passed,'python':payload['python'],'packages':actual,'pip_check_passed':payload['pip_check_passed'],'freeze_packages':len(lines)}));return 0 if passed else 1
if __name__=='__main__':raise SystemExit(main())
