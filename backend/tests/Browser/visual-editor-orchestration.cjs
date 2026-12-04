const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const tree = path.resolve(__dirname, '../../..');
const git = (...args) => execFileSync('git', ['-C', tree, ...args], { encoding: 'utf8' }).trim();
if (git('status', '--porcelain')) throw new Error('Commit release scripts before lifecycle verification');
const commit = git('rev-parse', 'HEAD'), prepared = JSON.parse(fs.readFileSync(path.join(tree, 'backend/var/editor-prepared-candidate.json'), 'utf8'));
const output = path.join(tree, 'backend/var/editor-orchestration-qa', crypto.randomBytes(4).toString('hex')); fs.mkdirSync(output, { recursive: true });
fs.writeFileSync(path.join(output, 'baseline.bundle'), execFileSync('C:/Windows/System32/tar.exe', ['-xOf', path.join(prepared.local, 'release-backup.tar.gz'), 'backup/production.bundle'], { maxBuffer: 32 * 1024 * 1024 }));
git('bundle', 'create', path.join(output, 'release.bundle'), 'firstAfterRuphp/visual-editor-navigation-20261203', '^eec6ebfe9904d7b11ac94d1f48c5264024f0376e');
for (const failure of ['none', 'reload-delay', 'migration', 'cache', 'verify', 'health', 'cache-and-rollback']) {
    const result = execFileSync('docker', ['run', '--rm', '--network', 'none', '--mount', 'type=bind,source=' + path.join(tree, 'ops/releases') + ',target=/release,readonly', '--mount', 'type=bind,source=' + output + ',target=/bundle,readonly', '-e', 'FAILURE=' + failure, '--entrypoint', 'bash', 'shopsbox-backend:latest', '/release/tests/visual-editor-orchestration.sh', commit], { encoding: 'utf8', timeout: 180000, maxBuffer: 8 * 1024 * 1024 });
    fs.writeFileSync(path.join(output, failure + '.log'), result); console.log(result.trim());
}
