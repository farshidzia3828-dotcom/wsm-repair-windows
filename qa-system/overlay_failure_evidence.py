"""Allowlisted, path-free failure evidence for the isolated connection overlay."""
from __future__ import annotations
import json
import platform
import re
import subprocess
import sys
import traceback
from pathlib import Path

STAGES = tuple(f'O{i:02}_{name}' for i, name in enumerate((
    'START','SOURCE_CANONICAL','DEPENDENCIES_VALIDATED','ESBUILD_VALIDATED','CARGO_PATCHED',
    'HTML_PATCHED','CONFIG_PATCHED','CAPABILITY_PATCHED','RUST_SOURCE_WRITTEN',
    'COMMANDS_REGISTERED','PERMISSIONS_WRITTEN','BUNDLE_CREATED','ASSET_AUDIT_PASS',
    'OVERLAY_VERIFY_PASS','COMPLETE')))
SAFE_CODES = frozenset((
    'NONCANONICAL_COPY','UNEXPECTED_DEPENDENCY_VERSIONS','ESBUILD_VERSION_MISMATCH',
    'ESBUILD_EXECUTABLE_MISSING','CARGO_ANCHOR_MISSING','CONNECTION_SCRIPT_MISSING',
    'CAPABILITY_BASELINE_MISMATCH','HTTP_SCOPE_MISMATCH','LIB_REGISTRATION_ANCHOR_MISSING',
    'ESBUILD_BUNDLE_FAILURE','ASSET_PREPARATION_FAILURE','CSP_HASH_MISSING',
    'CARGO_PLUGIN_CONFIG_MISMATCH','NATIVE_SOURCE_MISMATCH','NATIVE_PERMISSION_MISMATCH',
    'NATIVE_BUNDLE_MARKER_MISSING','SOURCE_ISOLATION_FAILURE','SYMLINK_FORBIDDEN',
    'OVERLAY_INPUT_OUTSIDE_COPY','ASSET_HYGIENE_FAILURE','AUDITED_HASH_MISMATCH',
    'UNSAFE_CSP','CONNECTION_PAGE_INCOMPLETE','CSP_CHANGED_UNEXPECTEDLY',
    'REDIRECT_SCOPE_DISABLED','NATIVE_CAPABILITY_MISMATCH','PLUGIN_REGISTRATION_MISSING',
    'CARGO_METADATA_INVALID','CARGO_METADATA_UNRESOLVED','HTTP_PLUGIN_VERSION_MISMATCH',
    'HTTP_PLUGIN_FEATURES_MISSING','HTTP_PLUGIN_FEATURES_INVALID','HTTP_PLUGIN_FEATURES_UNSAFE',
    'REQWEST_RESOLUTION_MISMATCH','REQWEST_FEATURES_UNSAFE',
    'BREADCRUMB_WRITE_FAILURE','SUBPROCESS_EVIDENCE_WRITE_FAILURE','OVERLAY_EVIDENCE_WRITE_FAILURE',
))
TYPES = frozenset(('ValueError','FileNotFoundError','PermissionError','OSError',
                   'CalledProcessError','TimeoutExpired','JSONDecodeError','UnicodeDecodeError',
                   'TypeError','KeyError','RuntimeError','IndexError','EvidenceWriteError'))
FILES = frozenset(('personal_connection_overlay.py','personal_build_engine.py',
                   'overlay_failure_evidence.py','prepare_packaged_assets.py'))
CATEGORIES = frozenset(('ESBUILD_VERSION','ESBUILD_BUNDLE','ASSET_AUDIT'))

class EvidenceWriteError(OSError):
    """An evidence file could not be persisted; carries only a fixed code."""
    def __init__(self, code):
        super().__init__(code)
        self.safe_code = code


def _write(path, value):
    if path is not None:
        name=Path(path).name
        code={'overlay-stage.json':'BREADCRUMB_WRITE_FAILURE',
              'overlay-subprocess-evidence.json':'SUBPROCESS_EVIDENCE_WRITE_FAILURE'}.get(name,'OVERLAY_EVIDENCE_WRITE_FAILURE')
        try:
            Path(path).write_text(json.dumps(value, ensure_ascii=True, indent=2)+'\n', encoding='utf-8')
        except (OSError,ValueError,TypeError):
            raise EvidenceWriteError(code) from None

def persist_failure(evidence, details, force_fallback=False):
    """Best-effort durable fallback, followed by a path-free stderr record.

    Both the primary evidence directory and its parent may be unwritable.  In
    that case stderr is the last available channel; never serialize the error
    raised by an evidence writer.  The caller must still stop the build.
    """
    minimal = {key: details[key] for key in
               ('exception_type','safe_exception_message','overlay_stage','source_file','source_line')}
    minimal['evidence_write_failure'] = True
    data = json.dumps(minimal,ensure_ascii=True,separators=(',',':'))+'\n'
    try:
        if force_fallback: raise EvidenceWriteError('OVERLAY_EVIDENCE_WRITE_FAILURE')
        _write(Path(evidence)/'connection-overlay-failure.json',details)
        return 'connection-overlay-failure.json'
    except (OSError, ValueError, TypeError):
        try:
            (Path(evidence).parent/'connection-overlay-failure-fallback.json').write_text(data,encoding='utf-8')
            location = 'sibling-fallback'
        except (OSError, ValueError, TypeError):
            location = 'stderr-only'
        try:
            sys.stderr.write('OVERLAY_FAILURE_EVIDENCE '+data)
            sys.stderr.flush()
        except (OSError, ValueError):
            pass
        return location

def _output(value, category):
    if value is None or value == '' or value == b'': return 'EMPTY'
    if isinstance(value, bytes):
        try: value=value.decode('utf-8')
        except UnicodeDecodeError: return 'REDACTED'
    value=value.strip()
    if category == 'ESBUILD_VERSION' and re.fullmatch(r'\d{1,3}\.\d{1,3}\.\d{1,3}',value):
        return value
    return 'REDACTED'

class OverlayObserver:
    def __init__(self, evidence=None):
        self.evidence = Path(evidence) if evidence is not None else None
        self.stage = STAGES[0]
        self.subprocesses = []
        self.history = []
        self.set_stage(self.stage)

    def set_stage(self, stage):
        if stage not in STAGES: raise ValueError('INVALID_OVERLAY_STAGE')
        self.stage = stage
        if not self.history or self.history[-1] != stage: self.history.append(stage)
        _write(self.evidence/'overlay-stage.json' if self.evidence else None, {'overlay_stage':stage,'history':self.history})

    def record_process(self, category, executable_exists, entry_exists, exit_code, stdout, stderr):
        if category not in CATEGORIES: raise ValueError('INVALID_PROCESS_CATEGORY')
        self.subprocesses.append({'command_category':category,'stage':self.stage,
            'exit_code':exit_code if isinstance(exit_code,int) and not isinstance(exit_code,bool) else None,
            'executable_exists':bool(executable_exists),'package_entry_exists':bool(entry_exists),
            'executable_path':'<redacted>', 'package_entry_path':'<redacted>',
            'stdout_sanitized':_output(stdout,category),'stderr_sanitized':_output(stderr,'OTHER')})
        _write(self.evidence/'overlay-subprocess-evidence.json' if self.evidence else None,
               {'subprocesses':self.subprocesses})

def _safe_type(error):
    name=type(error).__name__
    return name if name in TYPES else 'Exception'

def _message(error, observer):
    if isinstance(error, EvidenceWriteError):
        return error.safe_code if error.safe_code in SAFE_CODES else observer.stage + '_FAILURE'
    if isinstance(error,ValueError) and error.args and isinstance(error.args[0],str) and error.args[0] in SAFE_CODES:
        return error.args[0]
    if isinstance(error,subprocess.CalledProcessError) and observer.subprocesses:
        return {'ESBUILD_VERSION':'ESBUILD_VERSION_MISMATCH','ESBUILD_BUNDLE':'ESBUILD_BUNDLE_FAILURE',
                'ASSET_AUDIT':'ASSET_PREPARATION_FAILURE'}[observer.subprocesses[-1]['command_category']]
    return observer.stage + '_FAILURE'

def _trace(error):
    frames=[]
    for frame in traceback.extract_tb(error.__traceback__):
        name=frame.filename.replace('\\','/').rsplit('/',1)[-1]
        if name in FILES:
            frames.append({'source_file':'qa-system/'+name,'source_line':frame.lineno,'function':'<redacted>'})
    return frames[-32:]

def _versions(modules):
    result={}
    for label,relative in (('plugin_http','@tauri-apps/plugin-http'),('tauri_api','@tauri-apps/api'),('esbuild','esbuild')):
        try:
            value=json.loads((Path(modules)/relative/'package.json').read_text(encoding='utf-8-sig')).get('version')
            result[label]=value if isinstance(value,str) and re.fullmatch(r'\d{1,3}\.\d{1,3}\.\d{1,3}',value) else 'UNKNOWN'
        except (OSError,ValueError,TypeError): result[label]='UNKNOWN'
    return result

def failure_evidence(error, observer, copy, source, modules, manifest, aggregate):
    frames=_trace(error)
    try: copy_exists=Path(copy).is_dir()
    except OSError: copy_exists=False
    try: count=len(manifest(Path(copy))) if copy_exists else None
    except (OSError,ValueError,TypeError): count=None
    try:
        source_hash=aggregate(manifest(Path(source)))
        if not isinstance(source_hash,str) or not re.fullmatch(r'[a-f0-9]{64}',source_hash): source_hash=None
    except (OSError,ValueError,TypeError): source_hash=None
    system=platform.system()
    return {'exception_type':_safe_type(error),'safe_exception_message':_message(error,observer),
        'overlay_stage':observer.stage,'source_file':frames[-1]['source_file'] if frames else '<external>',
        'source_line':frames[-1]['source_line'] if frames else None,'traceback_sanitized':frames,
        'build_copy_exists':copy_exists,'build_copy_file_count':count,'source_hash':source_hash,
        'node_dependency_versions':_versions(modules),
        'platform':system if system in ('Windows','Linux','Darwin') else 'Other',
        'python_version':'.'.join(str(x) for x in sys.version_info[:3]),
        'subprocess':observer.subprocesses[-1] if observer.subprocesses else None}
