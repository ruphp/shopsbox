const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const tree = path.resolve(__dirname, '../../..');
const ops = path.join(tree, 'ops/releases');
const output = path.join(tree, 'backend/var/editor-cutover-qa'); fs.mkdirSync(output, { recursive: true });
const flags = path.join(output, 'flags'); fs.mkdirSync(flags, { recursive: true });
const flag = path.join(flags, 'editor-maintenance.flag'); if (fs.existsSync(flag)) throw new Error('Previous QA flag requires inspection');
const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 120000 });
const name = 'shopsbox-editor-maintenance-qa-' + crypto.randomBytes(4).toString('hex');
async function run() {
    console.log(docker('run', '--rm', '--network', 'none', '--mount', 'type=bind,source=' + ops + ',target=/release,readonly', '--entrypoint', 'bash', 'shopsbox-backend:latest', '/release/tests/visual-editor-files.sh').trim());
    try {
        docker('run', '-d', '--name', name, '-p', '127.0.0.1::8083', '-p', '127.0.0.1::8084', '--mount', 'type=bind,source=' + ops + ',target=/release,readonly', '--mount', 'type=bind,source=' + flags + ',target=/srv/apps/shopsbox/backend/var', '--mount', 'type=bind,source=' + path.join(ops, 'tests/maintenance-nginx.conf') + ',target=/etc/nginx/nginx.conf,readonly', 'nginx:alpine');
        docker('exec', name, 'nginx', '-t');
        const base = 'http://' + docker('port', name, '8083/tcp').trim(), other = 'http://' + docker('port', name, '8084/tcp').trim();
        const get = async (url, options) => { const response = await fetch(url, options); return { status: response.status, headers: response.headers, body: await response.text() }; };
        assert.equal((await get(base)).status, 200); assert.equal((await get(other)).status, 200);
        fs.writeFileSync(flag, 'QA maintenance\n');
        for (const method of ['GET', 'HEAD', 'POST']) {
            const result = await get(base + '/owner/store/appearance', { method }); assert.equal(result.status, 503); assert.equal(result.headers.get('retry-after'), '120'); assert.equal(result.headers.get('cache-control'), 'no-store');
            if (method !== 'HEAD') assert.match(result.body, /Магазин обновляется/);
        }
        assert.equal((await get(base, { headers: { Host: 'shopsbox.test:8082', 'X-Forwarded-Port': '8082', 'X-Forwarded-For': '127.0.0.1' } })).status, 503);
        assert.match(docker('exec', name, 'wget', '-qO-', 'http://127.0.0.1:8082/'), /shop ready/);
        assert.equal((await get(other)).status, 200);
        const ports = JSON.parse(docker('inspect', name, '--format', '{{json .NetworkSettings.Ports}}')); assert.ok(!ports['8082/tcp']);
        fs.unlinkSync(flag); assert.equal((await get(base)).status, 200);
        fs.writeFileSync(path.join(output, 'maintenance.json'), JSON.stringify({ maintenanceStatus: 503, internalReadinessStatus: 200, otherProjectUnaffected: true, headerSpoofingRejected: true, privatePortUnpublished: true, reopenedStatus: 200 }, null, 2));
        console.log('PASS real Nginx maintenance GET/HEAD/POST, Retry-After/no-store, private-port readiness, spoofed-header rejection, unaffected other virtual host and reopening');
    } finally { docker('rm', '-f', name); if (fs.existsSync(flag)) fs.unlinkSync(flag); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
