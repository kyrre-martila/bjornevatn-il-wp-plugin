import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const fixture = JSON.parse(await readFile(new URL('../tests/fixtures/scanner-qr.json', import.meta.url), 'utf8'));
assert.equal(fixture.synthetic, true);
assert.match(fixture.credential, /^[A-Za-z0-9_-]{43}$/);
const decoder = await readFile(new URL('../assets/vendor/jsqr/jsQR.js', import.meta.url), 'utf8');
const scope = { self: {} };
vm.runInNewContext(decoder, scope);
assert.equal(typeof scope.self.jsQR, 'function');
const scale = 8;
const quiet = 4;
const size = (fixture.modules.length + 2 * quiet) * scale;
const pixels = new Uint8ClampedArray(size * size * 4).fill(255);
for (let y = 0; y < size; y++) {
  for (let x = 0; x < size; x++) {
    const moduleY = Math.floor(y / scale) - quiet;
    const moduleX = Math.floor(x / scale) - quiet;
    if (fixture.modules[moduleY]?.[moduleX]) {
      const offset = (y * size + x) * 4;
      pixels[offset] = pixels[offset + 1] = pixels[offset + 2] = 0;
    }
  }
}
assert.equal(scope.self.jsQR(pixels, size, size, { inversionAttempts: 'dontInvert' })?.data, fixture.credential);
assert.equal(scope.self.jsQR(new Uint8ClampedArray(size * size * 4).fill(255), size, size, { inversionAttempts: 'dontInvert' }), null);
console.log('Validated synthetic QR and blank frame with the packaged decoder.');

const scannerSource = await readFile(new URL('../assets/js/bil-scanner.js', import.meta.url), 'utf8');
const controls = new Map();
for (const id of ['bil-login', 'bil-camera-panel', 'bil-login-form', 'bil-code', 'bil-login-button',
  'bil-login-message', 'bil-video', 'bil-canvas', 'bil-start-camera', 'bil-next', 'bil-logout',
  'bil-result', 'bil-result-title', 'bil-result-detail', 'bil-match']) {
  controls.set(id, {
    handlers: {}, dataset: {}, hidden: false, disabled: false, value: '', textContent: '',
    addEventListener(type, handler) { this.handlers[type] = handler; },
    focus() {},
  });
}
const control = (id) => controls.get(id);
control('bil-camera-panel').hidden = true;
Object.assign(control('bil-video'), { videoWidth: 640, videoHeight: 480, readyState: 4, async play() {} });
control('bil-canvas').getContext = () => ({ drawImage() {}, getImageData: () => ({ data: pixels }) });
let trackStopped = false;
const track = { readyState: 'live', stop() { trackStopped = true; this.readyState = 'ended'; } };
const queue = [];
const frames = [];
const requests = [];
const browser = {
  document: { hidden: false, querySelector: () => ({}), getElementById: control, addEventListener() {} },
  navigator: { mediaDevices: { async getUserMedia() { return { getTracks: () => [track], getVideoTracks: () => [track] }; } } },
  window: { location: { pathname: '/skann/' }, isSecureContext: true, jsQR: () => ({ data: fixture.credential }), addEventListener() {} },
  AbortController: globalThis.AbortController,
  setTimeout(callback, delay) { if (delay === 140) { frames.push(callback); } return frames.length; },
  clearTimeout() {},
  async fetch(path, options) {
    requests.push({ path, options });
    const reply = queue.shift();
    if (reply instanceof Error) { throw reply; }
    return { status: reply.status, ok: reply.status >= 200 && reply.status < 300, async json() { return reply.value; } };
  },
};
vm.runInNewContext(scannerSource, browser);
control('bil-code').value = 'a2bc34';
queue.push({ status: 200, value: { match: 'Home – Away' } });
await control('bil-login-form').handlers.submit({ preventDefault() {} });
assert.equal(control('bil-camera-panel').hidden, false);
assert.equal(control('bil-result').dataset.kind, 'neutral');
assert.equal(requests[0].options.credentials, 'same-origin');
assert.equal(requests[0].options.headers['X-BIL-Scanner'], '1');
assert.deepEqual(JSON.parse(requests[0].options.body), { action: 'login', code: 'A2BC34' });
queue.push({ status: 200, value: { outcome: 'accepted', name: 'Synthetic holder', type: 'season' } });
await frames.shift()();
assert.equal(control('bil-result').dataset.kind, 'accepted');
assert.equal(control('bil-result-detail').textContent, 'Synthetic holder · Sesongkort');
assert.equal(control('bil-next').hidden, false);
assert.deepEqual(JSON.parse(requests[1].options.body), { action: 'scan', credential: fixture.credential });
await control('bil-next').handlers.click();
queue.push(new Error('offline'));
await frames.shift()();
assert.equal(control('bil-result').dataset.kind, 'error');
assert.equal(control('bil-result-title').textContent, 'IKKE BEKREFTET');
await control('bil-next').handlers.click();
queue.push({ status: 200, value: { outcome: 'duplicate', time: '15:42' } });
await frames.shift()();
assert.equal(control('bil-result').dataset.kind, 'duplicate');
await control('bil-next').handlers.click();
queue.push({ status: 200, value: { outcome: 'invalid' } });
await frames.shift()();
assert.equal(control('bil-result').dataset.kind, 'invalid');
await control('bil-next').handlers.click();
queue.push({ status: 401, value: { error: 'session_ended' } });
await frames.shift()();
assert.equal(control('bil-login').hidden, false);
assert.equal(trackStopped, true);
console.log('Validated scanner client accepted, offline, duplicate, invalid and expired-session states with a mocked camera.');
