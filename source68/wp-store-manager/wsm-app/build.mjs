import { cp, mkdtemp, readFile, rm } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';

const appRoot = dirname(fileURLToPath(import.meta.url));
const stage = await mkdtemp(join(appRoot, '.wsm-vite-input-'));
try {
  // The deploy destination also contains the current app. Build from a private
  // staging root so output cannot overwrite input or delete runtime files.
  const files = ['connect.html','desktop.html','club.html','manifest.json',
    'dexie-4.4.6.min.js','icon-192.png','icon-512.png','ui-unified.css',
    'ui-unified-charts.js','settings-workspace.js','buffet-header.js','variable-products.js','attendance-live-search.js','locker-management.js','staff-payroll.js','order-cancel-controls.js','diagnostics.js','fonts'];
  for (const file of files) await cp(join(appRoot, file), join(stage, file), { recursive: true });
  await cp(join(appRoot, 'build-source/index.html'), join(stage, 'index.html'));
  // The recovered UI entry imports the checked-in active bundle from assets/.
  // Stage it too, or clean builds fail to resolve the module entry.
  await cp(join(appRoot, 'assets'), join(stage, 'assets'), { recursive: true });
  const vite = resolve(appRoot, 'node_modules/vite/bin/vite.js');
  await readFile(vite); // Fail clearly if npm ci has not been run.
  const result = await new Promise((resolvePromise, reject) => {
    const child = spawn(process.execPath, [vite, 'build', '--config', join(appRoot,'vite.config.mjs')], {
      cwd: appRoot, env: { ...process.env, WSM_VITE_INPUT: stage }, stdio: 'inherit',
    });
    child.on('error', reject);
    child.on('exit', (code, signal) => resolvePromise({code, signal}));
  });
  if (result.code !== 0) throw new Error(`Vite failed (${result.signal || result.code})`);
} finally {
  await rm(stage, { recursive: true, force: true });
}
