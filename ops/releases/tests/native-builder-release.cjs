const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');
const { profiles, resolveAutoloadVerifier, assertReleaseManifest, main } = require('../start-button-release.cjs');

assert.equal(profiles.nativeBuilder.base, '015c45e2bb5f74d4a67ad4cbddb007002faa4a3c');
assert.equal(profiles.nativeBuilder.baseCount, 921);
assert.equal(profiles.nativeBuilder.autoload, true);
assert.equal(profiles.nativeBuilder.maintenance, true);
assert.deepEqual(profiles.nativeBuilder.healthPaths, ['market', 'mosaic', 'atelier', 'collections', 'story'].map(name => '/templates/demo/flowers--flower-' + name));
assert.ok(profiles.nativeBuilder.healthAssets.includes('/assets/layout-media-elements.css'));
assert.ok(profiles.nativeBuilder.healthAssets.includes('/assets/storefront-compositions.js'));
const controls=profiles.builderControls;
assert.equal(controls.baseCount,936);
assert.equal(controls.count,controls.baseCount);
assert.equal(controls.maintenance,true);
assert.equal(controls.autoload,undefined);
assert.equal(controls.files.length,11);
assert.ok(controls.files.every(file=>/^backend\/(?:public\/assets\/|templates\/tenant\/)/.test(file)));
assert.equal(controls.healthAssets.length,8);
const commerce = profiles.builderCommerce;
assert.equal(commerce.base, '74d66b8eac529d02ba6b746202716a13feda6c40');
assert.equal(commerce.maintenance, true);
assert.equal(commerce.autoload, undefined);
assert.deepEqual(commerce.newFiles, ['backend/templates/storefront/_embedded_catalog.html.twig']);
assert.equal(commerce.count, commerce.baseCount + commerce.newFiles.length);
assert.equal(commerce.healthPaths.length, 3);
const pages = profiles.builderPages;
assert.equal(pages.base, 'ea56d808e3e292941ccfa1dc31b94e8d77e5fafa');
assert.equal(pages.maintenance, true);
assert.equal(pages.autoload, undefined);
assert.equal(pages.count, pages.baseCount);
assert.equal(pages.healthAssets.length, 6);
const cart = profiles.builderCart;
assert.equal(cart.base, '4b4ae688cad9302325dd9a2f4f90ff1a98a9078e');
assert.equal(cart.maintenance, true);
assert.equal(cart.autoload, undefined);
assert.equal(cart.count, cart.baseCount);
assert.equal(cart.files.length, 10);
assert.equal(cart.healthAssets.length, 5);
assert.equal(profiles.templateLayout.base, 'b248b97b56cd98a321888e1f70d1cb7332f93cb1');
assert.equal(profiles.templateLayout.files.length, 20);
assert.equal(profiles.templateLayout.healthAssets.length, 6);
assert.equal(profiles.sharedPositions.base, '691727b8afe5f2e686a27eb0ff504cf23e6b4272');
assert.equal(profiles.sharedPositions.files.length, 13);
assert.equal(profiles.sharedPositions.healthAssets.length, 5);
assert.equal(profiles.footerTree.base, '1515df040ad29494a43f3a9229937ac4475ab7b7');
assert.equal(profiles.footerTree.files.length, 6);
assert.equal(profiles.footerTree.healthAssets.length, 3);
assert.equal(profiles.positionedHeader.base, '026ebf013e45ef7d3e9d253ad3048805e4b91212');
assert.equal(profiles.positionedHeader.files.length, 24);
assert.equal(profiles.positionedHeader.healthAssets.length, 10);
assert.equal(profiles.headerGrid.base, '58a778c964e6a076f71b70654e32594a20670dbb');
assert.equal(profiles.headerGrid.files.length, 17);
assert.equal(profiles.headerGrid.healthAssets.length, 10);
assert.equal(profiles.directHeader.base, '5cd0c01a495a0801e1167ae0110defe3d7e4acbd');
assert.equal(profiles.directHeader.files.length, 6);
assert.equal(profiles.directHeader.healthAssets.length, 4);
for (const value of ['https://evil.test/', '//evil.test/', '/path;bad', '/assets/../private', '/line\nbreak']) {
    profiles.button.healthPaths = [value];
    try { assert.throws(() => main(['node', 'release', 'prepare', 'button']), /Invalid internal health path/); }
    finally { delete profiles.button.healthPaths; }
}
assert.equal(resolveAutoloadVerifier(profiles.nativeBuilder), 'verify-native-builder-autoload.php');
assert.equal(resolveAutoloadVerifier(profiles.guidedLaunch), 'verify-guided-launch-autoload.php');
for (const [name, profile] of Object.entries(profiles)) {
    if (name === 'nativeBuilder') continue;
    assert.doesNotThrow(() => assertReleaseManifest(profile), name);
    assert.equal(resolveAutoloadVerifier(profile), 'verify-guided-launch-autoload.php', name);
    if (!['builderControls','builderCommerce','builderPages','builderCart','templateLayout','sharedPositions','footerTree','positionedHeader','headerGrid','directHeader'].includes(name)) {
        assert.equal(profile.maintenance, undefined, name);
        assert.equal(profile.healthPaths, undefined, name);
        assert.equal(profile.healthAssets, undefined, name);
    }
}
for (const file of ['../verify-other.php', 'verify-other.php;touch x', '/verify-other-autoload.php', 42]) assert.throws(() => resolveAutoloadVerifier({ autoloadVerifier: file }), /Invalid autoload verifier/);
const actualFinalized = profiles.nativeBuilder.manifestFinalized;
profiles.nativeBuilder.manifestFinalized = false;
try {
    assert.throws(() => main(['node', 'release', 'prepare', 'nativeBuilder']), /manifest is not finalized/);
    assert.throws(() => main(['node', 'release', 'apply', 'nativeBuilder']), /manifest is not finalized/);
} finally { profiles.nativeBuilder.manifestFinalized = actualFinalized; }
if (actualFinalized) assert.doesNotThrow(() => assertReleaseManifest(profiles.nativeBuilder));
else { assert.deepEqual(profiles.nativeBuilder.files, []); assert.deepEqual(profiles.nativeBuilder.newFiles, []); }
const finalized = { ...profiles.nativeBuilder, manifestFinalized: true, manifestCommit: 'a'.repeat(40), files: ['backend/src/Native.php'], newFiles: ['backend/src/Native.php'], count: 922 };
assert.doesNotThrow(() => assertReleaseManifest(finalized));
for (const changed of [{ count: 921 }, { manifestCommit: null }, { files: [] }, { files: ['backend/src/Native.php;bad'] }, { files: ['../bad'] }, { files: ['backend/../private.php'] }, { newFiles: ['backend/src/Other.php'] }, { files: ['backend/src/Native.php', 'backend/src/Native.php'] }]) assert.throws(() => assertReleaseManifest({ ...finalized, ...changed }), /Invalid finalized release manifest/);
console.log('PASS profile/default compatibility, verifier filename validation, draft prepare/apply guard, finalized manifest validation');

const runnerSource = fs.readFileSync(path.resolve(__dirname, '../start-button-release.cjs'), 'utf8');
let nativeBuilderApply;
for (const name of Object.keys(profiles)) {
    const scripts = [], calls = [], writes = new Map(), backup = Buffer.from('mock-backup');
    const hash = crypto.createHash('sha256').update(backup).digest('hex');
    const mockFs = {
        mkdirSync() {},
        writeFileSync(file, value) { writes.set(file, value); },
        readFileSync(file) {
            if (file.endsWith('backup.tar.gz')) return backup;
            if (file.endsWith('backup.tar.gz.sha256')) return hash + '  backup.tar.gz';
            if (writes.has(file)) return writes.get(file);
            throw Error('Unexpected mocked read: ' + file);
        },
    };
    const mockExec = (command, args, options) => {
        calls.push(command);
        if (command === 'git') return args.includes('rev-parse') ? 'a'.repeat(40) + '\n' : '';
        if (command.endsWith('ssh.exe')) { scripts.push(options.input); return 'PASS mocked remote script'; }
        if (command.endsWith('scp.exe')) return '';
        throw Error('Unexpected mocked command: ' + command);
    };
    const mockRequire = id => {
        if (id === 'node:fs') return mockFs;
        if (id === 'node:child_process') return { execFileSync: mockExec };
        if (id === './guided-launch-files.json') return require('../guided-launch-files.json');
        if (id === './native-builder-files.json') return { status: 'ready', commit: 'a'.repeat(40), files: ['backend/public/asset.css', 'backend/src/Native.php'], newFiles: ['backend/src/Native.php'], count: 922 };
        return require(id);
    };
    const module = { exports: {} };
    vm.runInNewContext(runnerSource, { require: mockRequire, module, __dirname: path.resolve(__dirname, '..'), console: { log() {} }, process });
    module.exports.main(['node', 'release', 'prepare', name]);
    assert.equal(scripts.length, 2);
    assert.ok(calls.every(command => command === 'git' || command.endsWith('ssh.exe') || command.endsWith('scp.exe')));
    if (!profiles[name].autoload) assert.ok(!scripts[1].includes('g show "$commit:ops/releases/verify-'));
    else {
        const verifier = name === 'nativeBuilder' ? 'verify-native-builder-autoload.php' : 'verify-guided-launch-autoload.php';
        assert.ok(scripts[1].includes('g show "$commit:ops/releases/' + verifier + '"'));
        assert.ok(scripts[1].includes('--network none'));
        assert.ok(scripts[1].includes('/baseline/vendor,readonly'));
        assert.ok(scripts[1].includes('--classmap-authoritative --no-dev --no-scripts --no-plugins'));
    }
    module.exports.main(['node', 'release', 'apply', name]);
    assert.equal(scripts.length, 3);
    const apply = scripts[2];
    if (['builderCommerce','builderPages','builderCart','templateLayout','sharedPositions','footerTree','positionedHeader','headerGrid','directHeader'].includes(name)) assert.ok(apply.includes('console cache:clear;console lint:twig templates'));
    else assert.ok(apply.includes('console lint:twig templates;console cache:clear'));
    if (['nativeBuilder','builderControls','builderCommerce','builderPages','builderCart','templateLayout','sharedPositions','footerTree','positionedHeader','headerGrid','directHeader'].includes(name)) {
        if (name === 'nativeBuilder') nativeBuilderApply = apply;
        assert.ok(apply.includes('set -o noclobber'));
        assert.ok(apply.includes('Host: shopsbox.ru'));
        assert.ok(apply.includes('127.0.0.1:8082'));
        assert.ok(apply.includes('LIBXML_NONET'));
        assert.ok(apply.includes('cmp -s "$health_body" "$app/public$health_path"'));
        assert.ok(apply.indexOf('sha256sum -c "$stage/backup/protected.sha256"') < apply.indexOf('\nmaintenance_on\npublication_started=1\nfor path'));
        assert.ok(apply.indexOf('\nprofile_health\ng update-ref') > 0);
    } else {
        assert.ok(!apply.includes('maintenance_on'));
        assert.ok(!apply.includes('8082'));
        assert.ok(!apply.includes('health_paths='));
        assert.ok(!apply.includes('noclobber'));
        assert.ok(apply.includes("https://shopsbox.ru/register)\" = 200\ng update-ref"));
    }
}
console.log('PASS mocked prepare/apply for all profiles: old lifecycle unchanged, native verifier/maintenance/health selected; no real SSH/SCP');

// Run PHP probes inside the existing local QA container via Make. Only temporary
// files under /tmp are created; no server staging, database, or network is used.
const verifier = fs.readFileSync(path.resolve(__dirname, '../verify-native-builder-autoload.php')).toString('base64');
const tests = fs.readFileSync(path.resolve(__dirname, 'native-builder-autoload.php')).toString('base64');
const maintenanceTests = fs.readFileSync(path.resolve(__dirname, 'native-builder-maintenance.php')).toString('base64');
const bootstrap = '<?php $root=sys_get_temp_dir()."/native-builder-verifier-test-".bin2hex(random_bytes(8)); mkdir($root,0700); mkdir($root."/tests",0700); file_put_contents($root."/verify-native-builder-autoload.php",base64_decode("' + verifier + '")); file_put_contents($root."/tests/native-builder-autoload.php",base64_decode("' + tests + '")); file_put_contents($root."/tests/native-builder-maintenance.php",base64_decode("' + maintenanceTests + '")); $nativeBuilderApply=base64_decode("' + Buffer.from(nativeBuilderApply).toString('base64') + '"); try { require $root."/tests/native-builder-autoload.php"; require $root."/tests/native-builder-maintenance.php"; } finally { unlink($root."/tests/native-builder-autoload.php"); unlink($root."/tests/native-builder-maintenance.php"); rmdir($root."/tests"); unlink($root."/verify-native-builder-autoload.php"); rmdir($root); }';
console.log(execFileSync('make', ['backend-exec', 'COMPOSE=docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml', 'BACKEND_COMMAND=php'], { cwd: path.resolve(__dirname, '../../..'), encoding: 'utf8', input: bootstrap, maxBuffer: 1024 * 1024, timeout: 60000 }).trim());
