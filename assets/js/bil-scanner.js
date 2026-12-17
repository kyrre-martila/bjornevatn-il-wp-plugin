(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const main = document.querySelector('.bil-scan');
    if (!main) return;

    const login = $('bil-login');
    const panel = $('bil-camera-panel');
    const form = $('bil-login-form');
    const code = $('bil-code');
    const loginButton = $('bil-login-button');
    const message = $('bil-login-message');
    const video = $('bil-video');
    const canvas = $('bil-canvas');
    const startButton = $('bil-start-camera');
    const nextButton = $('bil-next');
    const logoutButton = $('bil-logout');
    const result = $('bil-result');
    const title = $('bil-result-title');
    const detail = $('bil-result-detail');
    const match = $('bil-match');

    let stream = null;
    let timer = null;
    let scanning = false;
    let busy = false;
    let cameraRequest = 0;

    function feedback(kind, heading, description = '') {
        result.dataset.kind = kind;
        title.textContent = heading;
        detail.textContent = description;
    }

    async function post(action, fields = {}) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(window.location.pathname, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { 'Content-Type': 'application/json', 'X-BIL-Scanner': '1' },
                body: JSON.stringify({ action, ...fields }),
                signal: controller.signal
            });
            const value = await response.json();
            return { status: response.status, ok: response.ok, value };
        } finally {
            clearTimeout(timeout);
        }
    }

    function pauseScan() {
        scanning = false;
        clearTimeout(timer);
        timer = null;
    }

    function stopCamera() {
        ++cameraRequest;
        pauseScan();
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
    }

    function showLogin(text = '') {
        stopCamera();
        panel.hidden = true;
        login.hidden = false;
        code.value = '';
        message.textContent = text;
        code.focus();
    }

    function showMatch(label) {
        login.hidden = true;
        panel.hidden = false;
        match.textContent = label;
        feedback('neutral', 'Klar til skanning', 'Trykk på Start kamera.');
        startButton.hidden = false;
        nextButton.hidden = true;
    }

    function nextFrame() {
        if (scanning && !document.hidden) timer = setTimeout(readFrame, 140);
    }

    async function readFrame() {
        if (!scanning || busy || document.hidden) return;
        if (!video.videoWidth || !video.videoHeight || video.readyState < 2) {
            nextFrame();
            return;
        }
        try {
            const crop = Math.floor(Math.min(video.videoWidth, video.videoHeight) * 0.86);
            const size = Math.min(crop, 640);
            canvas.width = size;
            canvas.height = size;
            const context = canvas.getContext('2d', { willReadFrequently: true });
            context.drawImage(video, (video.videoWidth - crop) / 2, (video.videoHeight - crop) / 2, crop, crop, 0, 0, size, size);
            const image = context.getImageData(0, 0, size, size);
            const found = window.jsQR(image.data, size, size, { inversionAttempts: 'dontInvert' });
            if (found && typeof found.data === 'string') {
                pauseScan();
                await verify(found.data);
                return;
            }
            nextFrame();
        } catch {
            stopCamera();
            feedback('error', 'Kamerafeil', 'Trykk på Start kamera for å prøve igjen.');
            startButton.hidden = false;
        }
    }

    async function verify(credential) {
        busy = true;
        feedback('neutral', 'Kontrollerer billetten …', 'Vent på resultatet.');
        nextButton.hidden = true;
        startButton.hidden = true;
        logoutButton.disabled = true;
        try {
            if (credential.length > 128) {
                feedback('invalid', 'UGYLDIG BILLETT', 'Billetten gir ikke adgang.');
                return;
            }
            const response = await post('scan', { credential });
            if (response.status === 401) {
                showLogin('Billettkontrollen er ikke åpen. Oppgi kampkoden på nytt.');
                return;
            }
            if (!response.ok) throw new Error('unavailable');
            const value = response.value;
            if (value.outcome === 'accepted' && typeof value.name === 'string') {
                const kind = value.type === 'season' ? 'Sesongkort' : 'Kampbillett';
                feedback('accepted', 'GYLDIG BILLETT', value.name + ' · ' + kind);
            } else if (value.outcome === 'duplicate' && typeof value.time === 'string') {
                feedback('duplicate', 'ALLEREDE SKANNET', 'Registrert kl. ' + value.time);
            } else if (value.outcome === 'invalid') {
                feedback('invalid', 'UGYLDIG BILLETT', 'Billetten gir ikke adgang.');
            } else {
                throw new Error('unexpected response');
            }
        } catch {
            feedback('error', 'IKKE BEKREFTET', 'Mangler svar fra systemet. Kontroller nettet og skann på nytt.');
        } finally {
            busy = false;
            logoutButton.disabled = false;
            if (!panel.hidden) nextButton.hidden = false;
        }
    }

    async function startCamera() {
        if (busy || panel.hidden || document.hidden) return;
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || typeof window.jsQR !== 'function') {
            feedback('error', 'Kamera ikke tilgjengelig', 'Åpne siden med HTTPS i telefonens nettleser.');
            return;
        }
        if (stream && stream.getVideoTracks().some((track) => track.readyState === 'live')) {
            startScanning();
            return;
        }
        stopCamera();
        const request = cameraRequest;
        startButton.disabled = true;
        nextButton.disabled = true;
        try {
            const camera = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            });
            if (request !== cameraRequest || panel.hidden || document.hidden) {
                camera.getTracks().forEach((track) => track.stop());
                return;
            }
            stream = camera;
            video.srcObject = camera;
            await video.play();
            if (request !== cameraRequest || panel.hidden || document.hidden) return;
            startScanning();
        } catch {
            if (request === cameraRequest) {
                stopCamera();
                feedback('error', 'Kamera ikke tilgjengelig', 'Tillat kamera i nettleseren og prøv igjen.');
                startButton.hidden = false;
                nextButton.hidden = true;
            }
        } finally {
            startButton.disabled = false;
            nextButton.disabled = false;
        }
    }

    function startScanning() {
        if (busy || panel.hidden || !stream) return;
        pauseScan();
        feedback('neutral', 'Hold QR-koden foran kameraet', 'Vent på grønt, oransje eller rødt resultat.');
        startButton.hidden = true;
        nextButton.hidden = true;
        scanning = true;
        nextFrame();
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        loginButton.disabled = true;
        message.textContent = 'Kontrollerer kampkoden …';
        let loggedIn = false;
        try {
            const response = await post('login', { code: code.value.trim().toUpperCase() });
            if (response.ok && typeof response.value.match === 'string') {
                code.value = '';
                message.textContent = '';
                showMatch(response.value.match);
                loggedIn = true;
            } else {
                message.textContent = response.status === 403
                    ? 'Feil kode eller billettkontrollen er ikke åpen. Prøv igjen.'
                    : 'Billettkontrollen er ikke tilgjengelig akkurat nå.';
            }
        } catch {
            message.textContent = 'Ingen kontakt med systemet. Kontroller nettet og prøv igjen.';
        } finally {
            busy = false;
            loginButton.disabled = false;
        }
        if (loggedIn) await startCamera();
    });

    startButton.addEventListener('click', startCamera);
    nextButton.addEventListener('click', startCamera);
    logoutButton.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        logoutButton.disabled = true;
        stopCamera();
        try {
            const response = await post('logout');
            if (!response.ok || response.value.ok !== true) throw new Error('logout failed');
            showLogin();
        } catch {
            feedback('error', 'Kunne ikke avslutte', 'Kontroller nettet og trykk Avslutt billettkontroll på nytt.');
            startButton.hidden = false;
            nextButton.hidden = true;
        } finally {
            busy = false;
            logoutButton.disabled = false;
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopCamera();
            if (!panel.hidden && !busy) {
                feedback('neutral', 'Kamera satt på pause', 'Trykk på Start kamera.');
                startButton.hidden = false;
                nextButton.hidden = true;
            }
        }
    });
    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('pageshow', () => {
        if (!panel.hidden && !stream && !busy) {
            feedback('neutral', 'Kamera satt på pause', 'Trykk på Start kamera.');
            startButton.hidden = false;
            nextButton.hidden = true;
        }
    });
})();
