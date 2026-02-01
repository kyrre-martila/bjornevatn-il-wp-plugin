(function () {
    if (!window.bilWpScan) {
        return;
    }

    const video = document.getElementById('bil-wp-scan-video');
    const canvas = document.getElementById('bil-wp-scan-canvas');
    const statusEl = document.getElementById('bil-wp-scan-status');
    const detailsEl = document.getElementById('bil-wp-scan-details');
    const forceButton = document.getElementById('bil-wp-scan-force');

    if (!video || !canvas || !statusEl || !detailsEl || !forceButton) {
        return;
    }

    const ctx = canvas.getContext('2d');
    let scanning = false;
    let busy = false;
    let lastCode = '';
    let cooldownUntil = 0;

    function setStatus(status, title, details) {
        statusEl.className = 'bil-wp-scan-status ' + status;
        statusEl.textContent = title;
        detailsEl.innerHTML = details;
    }

    function formatDetails(response) {
        if (!response || !response.ticket) {
            return 'Ingen billettinformasjon.';
        }

        const scan = response.scan || {};
        const first = scan.first_scanned_at || '–';
        const last = scan.last_scanned_at || '–';
        const count = typeof scan.count !== 'undefined' ? scan.count : '–';

        return (
            '<strong>Navn:</strong> ' + (response.ticket.owner_name || '–') + '<br>' +
            '<strong>Type:</strong> ' + (response.ticket.ticket_type || '–') + '<br>' +
            '<strong>Kode:</strong> ' + (response.ticket.code || '–') + '<br>' +
            '<strong>Skanninger:</strong> ' + count + '<br>' +
            '<strong>Første skann:</strong> ' + first + '<br>' +
            '<strong>Siste skann:</strong> ' + last
        );
    }

    function handleResponse(response, forced) {
        forceButton.style.display = 'none';

        if (!response || !response.status) {
            setStatus('error', 'Feil ved skanning', 'Ukjent svar fra server.');
            return;
        }

        if (response.status === 'valid') {
            setStatus('valid', 'Billett godkjent', formatDetails(response));
            return;
        }

        if (response.status === 'already_scanned') {
            setStatus('already_scanned', 'Allerede skannet', formatDetails(response));
            forceButton.style.display = 'inline-block';
            forceButton.onclick = function () {
                validateCode(lastCode, true);
            };
            return;
        }

        if (response.status === 'not_found') {
            setStatus('not_found', 'Ikke funnet', 'Ingen billett med kode: ' + (response.code || lastCode));
            return;
        }

        setStatus('error', 'Feil ved skanning', response.message || 'Kunne ikke validere billetten.');
    }

    function validateCode(code, force) {
        if (!code || busy) {
            return;
        }
        busy = true;
        forceButton.style.display = 'none';

        const body = new URLSearchParams();
        body.append('action', 'bil_wp_validate_ticket_code');
        body.append('nonce', bilWpScan.nonce);
        body.append('code', code);
        if (force) {
            body.append('force', '1');
        }

        fetch(bilWpScan.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: body.toString()
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                handleResponse(data, force);
            })
            .catch(function () {
                setStatus('error', 'Feil ved skanning', 'Kunne ikke nå server.');
            })
            .finally(function () {
                busy = false;
                cooldownUntil = Date.now() + 3000;
            });
    }

    function tick() {
        if (!scanning) {
            return;
        }

        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(imageData.data, imageData.width, imageData.height, {
                inversionAttempts: 'dontInvert'
            });

            if (code && code.data) {
                const now = Date.now();
                if (now > cooldownUntil && code.data !== lastCode) {
                    lastCode = code.data;
                    validateCode(code.data, false);
                }
            }
        }

        requestAnimationFrame(tick);
    }

    function startCamera() {
        navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' }
            }
        })
            .then(function (stream) {
                video.srcObject = stream;
                video.setAttribute('playsinline', true);
                return video.play();
            })
            .then(function () {
                scanning = true;
                requestAnimationFrame(tick);
            })
            .catch(function () {
                setStatus('error', 'Ingen kamera', 'Kunne ikke åpne kameraet. Kontroller tillatelser.');
            });
    }

    setStatus('neutral', 'Klar til skanning', 'Venter på QR-kode.');
    startCamera();
})();
