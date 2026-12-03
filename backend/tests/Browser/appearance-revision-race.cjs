const assert = require('node:assert/strict');
const { execFile, execFileSync } = require('node:child_process');
const args = ['compose', '-p', 'shopsbox-history-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/history-preview.compose.yaml', 'exec', '-T', 'backend', 'php', 'tests/Support/appearance-revision-race.php'];
const seed = JSON.parse(execFileSync('docker', [...args, 'seed'], { encoding: 'utf8' }));
const save = title => new Promise((resolve, reject) => execFile('docker', [...args, seed.store, seed.tenant, seed.version, title], { encoding: 'utf8' }, (error, stdout) => error ? reject(error) : resolve(stdout.trim())));
Promise.all([save('Concurrent A'), save('Concurrent B')]).then(results => { assert.deepEqual(results.sort(), ['conflict', 'saved']); console.log('PASS two concurrent writers: exactly one saved, one conflict'); }).catch(error => { console.error(error); process.exitCode = 1; });
