const {execFile, execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const docker = 'C:/Program Files/Docker/Docker/resources/bin/docker.exe';
const compose = ['compose', '-p', 'shopsbox-catalog-verify', '-f', 'C:/Users/perms/.codex/worktrees/orders-checkout/shopsbox/backend/var/catalog-preview.compose.yaml', 'exec', '-T', 'backend', 'php'];
const php = args => execFileSync(docker, [...compose, ...args], {encoding: 'utf8'});
const worker = args => new Promise((resolve, reject) => execFile(docker, [...compose, 'tests/Support/publication-worker.php', ...args], {encoding: 'utf8'}, (error, out) => error ? reject(error) : resolve(out.trim())));
(async () => {
    const fixture = JSON.parse(php(['tests/Support/publication-check.php']));
    const results = await Promise.all([1, 2].map(n => worker([fixture.email, 'Owner ' + n, fixture.slug + '-' + n])));
    assert.deepEqual(results.slice().sort(), ['pending_conflict', 'submitted']);
    const state = JSON.parse(php(['tests/Support/publication-result.php', fixture.store]));
    assert.equal(state.notifications, 1);
    const winner = results.indexOf('submitted') + 1;
    assert.equal(state.request.publication_owner_name, 'Owner ' + winner);
    assert.equal(state.request.public_subdomain, fixture.slug + '-' + winner);
    assert.equal(await worker([fixture.email, 'Replacement', fixture.slug + '-3']), 'pending_conflict');
    assert.deepEqual(JSON.parse(php(['tests/Support/publication-result.php', fixture.store])), state);
    console.log('PASS concurrent submissions: one accepted, one conflict; repeated request cannot overwrite pending data or duplicate notifications; local database only');
})().catch(error => {console.error(error); process.exitCode = 1;});
