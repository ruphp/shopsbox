const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync, spawnSync } = require('node:child_process');
const tree = path.resolve(__dirname, '../../..');
const base = 'eec6ebfe9904d7b11ac94d1f48c5264024f0376e';
const git = (...args) => execFileSync('git', ['-C', tree, ...args], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
git('merge-base', '--is-ancestor', base, 'HEAD');
const files = fs.readFileSync(path.join(tree, 'ops/releases/visual-editor-files.txt'), 'utf8').trim().split(/\r?\n/);
const changed = git('diff', '--name-only', '-z', base, 'HEAD').split('\0').filter(Boolean);
const runtime = changed.filter(file => !file.startsWith('backend/tests/') && !file.startsWith('docs/') && !file.startsWith('ops/'));
assert.equal(files.length, 140); assert.equal(new Set(files).size, 140); assert.deepEqual([...files].sort(), runtime.sort());
for (const file of files) {
    assert.match(file, /^backend\/[a-zA-Z0-9_./-]+$/); assert.ok(!file.includes('..'));
    assert.ok(!['backend/src/Sales/', 'backend/templates/site/', 'backend/public/assets/site/', 'backend/public/assets/brand/'].some(prefix => file.startsWith(prefix)));
    assert.match(git('ls-tree', 'HEAD', '--', file), /^100644 blob /);
}
assert.deepEqual(files.filter(file => file.startsWith('backend/migrations/')), ['backend/migrations/Version20261203030000.php', 'backend/migrations/Version20261203040000.php', 'backend/migrations/Version20261203050000.php']);
const script = path.join(tree, 'ops/releases/prepare-visual-editor.sh').replace(/\\/g, '/').replace(/^C:/, '/mnt/c');
assert.equal(spawnSync('wsl.exe', ['-d', 'Ubuntu', '--', 'bash', '-n', script]).status, 0);
for (const args of [['/invalid', base, '--check'], ['/root/shopsbox-editor-' + base.slice(0, 12), base, '--deploy'], ['/invalid', 'not-a-commit', '--backup']]) {
    const result = spawnSync('wsl.exe', ['-d', 'Ubuntu', '--', 'bash', script, ...args], { encoding: 'utf8' }); assert.equal(result.status, 1);
}
console.log('PASS exact 140-file runtime inventory, protected paths, canonical migration list, syntax and fail-closed preparation arguments');
