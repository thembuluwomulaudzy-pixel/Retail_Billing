// =====================================================================
// TC LIMITED - Hardware Barcode & Mobile Camera QR/Barcode Scanner
// =====================================================================

const BarcodeScanner = {
    buffer: '',
    lastKeyTime: 0,
    callback: null,
    html5Qr: null,
    cameraRunning: false,
    facingMode: 'environment',
    lastScanCode: '',
    lastScanTime: 0,

    init() {
        console.log('[BarcodeScanner] Hardware & mobile camera QR scanner activated.');
        window.addEventListener('keydown', (e) => this.handleKeypress(e));
    },

    // Listen to physical USB barcode scanner keystrokes
    handleKeypress(e) {
        const activeTag = document.activeElement ? document.activeElement.tagName.toLowerCase() : '';
        const isScanningInput = document.activeElement && document.activeElement.classList.contains('scanner-input');

        if (activeTag === 'textarea' || (activeTag === 'input' && !isScanningInput)) {
            return;
        }

        const currentTime = Date.now();
        const diff = currentTime - this.lastKeyTime;
        this.lastKeyTime = currentTime;

        if (e.key === 'Enter') {
            if (this.buffer.length >= 4) {
                console.log('[BarcodeScanner] Scanned Barcode:', this.buffer);
                this.triggerScan(this.buffer.trim());
                this.buffer = '';
                e.preventDefault();
            }
            this.buffer = '';
            return;
        }

        if (e.key.length === 1) {
            if (diff > 250) {
                this.buffer = '';
            }
            this.buffer += e.key;
        }
    },

    setHandler(callback) {
        this.callback = callback;
    },

    parseScannedCode(rawText) {
        const text = String(rawText || '').trim();
        if (!text) return '';

        // Handle JSON QR payloads e.g. {"sku":"DAIR-MILK-1L"} or {"barcode":"8901001001"}
        if (text.startsWith('{') && text.endsWith('}')) {
            try {
                const obj = JSON.parse(text);
                if (obj.barcode) return String(obj.barcode).trim();
                if (obj.sku) return String(obj.sku).trim();
                if (obj.code) return String(obj.code).trim();
            } catch (e) { /* fallback to raw */ }
        }

        // Handle URL QR payloads e.g. https://.../lookup?code=8901001001
        if (/^https?:\/\//i.test(text)) {
            try {
                const u = new URL(text);
                const code = u.searchParams.get('code') || u.searchParams.get('sku') || u.searchParams.get('barcode');
                if (code) return code.trim();
            } catch (e) { /* fallback to raw */ }
        }

        return text;
    },

    triggerScan(rawCode) {
        const code = this.parseScannedCode(rawCode);
        if (!code) return;

        // Debounce duplicate camera frame reads within 1.5s
        const now = Date.now();
        if (code === this.lastScanCode && (now - this.lastScanTime) < 1500) {
            return;
        }
        this.lastScanCode = code;
        this.lastScanTime = now;

        if (this.callback) {
            this.callback(code);
        } else if (window.TC_POS && window.TC_App && window.TC_App.currentView === 'pos') {
            window.TC_POS.handleScan(code);
        } else if (window.TC_App) {
            window.TC_App.handleGlobalBarcodeScan(code);
        }
    },

    setStatus(msg, isError = false) {
        const el = document.getElementById('qr-cam-status');
        if (!el) return;
        if (!msg) {
            el.style.display = 'none';
            el.innerText = '';
            return;
        }
        el.style.display = 'block';
        el.style.background = isError ? '#fef2f2' : 'var(--primary-light)';
        el.style.color = isError ? '#b91c1c' : 'var(--primary-darker)';
        el.innerText = msg;
    },

    updateCamButtons(running) {
        const startBtn = document.getElementById('btn-start-qr-cam');
        const stopBtn = document.getElementById('btn-stop-qr-cam');
        const flipBtn = document.getElementById('btn-flip-qr-cam');
        const wrap = document.getElementById('qr-reader-wrap');

        if (startBtn) startBtn.style.display = running ? 'none' : 'inline-flex';
        if (stopBtn) stopBtn.style.display = running ? 'inline-flex' : 'none';
        if (flipBtn) flipBtn.style.display = running ? 'inline-flex' : 'none';
        if (wrap) wrap.style.display = running ? 'block' : 'none';
    },

    async startCamera() {
        if (typeof Html5Qrcode === 'undefined') {
            this.setStatus('Camera QR library did not load. Use "Scan Photo" or type the code below.', true);
            return;
        }

        if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            this.setStatus('Live camera requires HTTPS (e.g., your Vercel URL). You can still use "Scan Photo" or manual input.', true);
            return;
        }

        await this.stopCamera();
        this.updateCamButtons(true);
        this.setStatus('Starting camera...');

        try {
            this.html5Qr = new Html5Qrcode('qr-reader');
            const config = {
                fps: 10,
                qrbox: (viewfinderWidth, viewfinderHeight) => {
                    const size = Math.max(160, Math.min(250, Math.floor(Math.min(viewfinderWidth, viewfinderHeight) * 0.72)));
                    return { width: size, height: size };
                },
                aspectRatio: 1.333
            };

            await this.html5Qr.start(
                { facingMode: this.facingMode },
                config,
                async (decodedText) => {
                    const input = document.getElementById('sim-barcode-input');
                    if (input) input.value = decodedText;
                    if (navigator.vibrate) navigator.vibrate(80);
                    this.setStatus(`Scanned: ${decodedText}`);
                    await this.stopCamera();
                    this.triggerScan(decodedText);
                    this.closeSimModal();
                },
                () => { /* ignore per-frame miss */ }
            );

            this.cameraRunning = true;
            this.setStatus(`Camera active (${this.facingMode === 'environment' ? 'Rear' : 'Front'}). Point at a QR code or barcode.`);
        } catch (err) {
            console.warn('[BarcodeScanner] Camera error:', err);
            this.cameraRunning = false;
            this.updateCamButtons(false);
            this.setStatus('Could not access camera (' + (err?.message || err) + '). Allow camera permission or use "Scan Photo".', true);
        }
    },

    async stopCamera() {
        if (this.html5Qr) {
            try {
                if (this.cameraRunning) {
                    await this.html5Qr.stop();
                }
                this.html5Qr.clear();
            } catch (e) { /* ignore cleanup error */ }
            this.html5Qr = null;
        }
        this.cameraRunning = false;
        this.updateCamButtons(false);
    },

    async flipCamera() {
        this.facingMode = this.facingMode === 'environment' ? 'user' : 'environment';
        await this.startCamera();
    },

    async scanImageFile(inputEl) {
        const file = inputEl?.files?.[0];
        if (!file) return;
        if (typeof Html5Qrcode === 'undefined') {
            this.setStatus('QR scanner library unavailable.', true);
            return;
        }

        await this.stopCamera();
        this.setStatus('Reading QR / barcode from photo...');
        try {
            const scanner = new Html5Qrcode('qr-reader');
            const decodedText = await scanner.scanFile(file, false);
            scanner.clear();
            const input = document.getElementById('sim-barcode-input');
            if (input) input.value = decodedText;
            this.setStatus(`Scanned from photo: ${decodedText}`);
            this.triggerScan(decodedText);
            this.closeSimModal();
        } catch (err) {
            this.setStatus('No QR code or barcode detected in that photo. Try a clearer close-up.', true);
        } finally {
            inputEl.value = '';
        }
    },

    // Open Quick Scan / Mobile Camera Modal
    openSimModal(autoStartOnMobile = false) {
        const modal = document.getElementById('modal-scanner-sim');
        if (modal) modal.classList.add('active');
        this.setStatus('');
        const input = document.getElementById('sim-barcode-input');
        if (input) {
            input.value = '';
        }
        const isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '') || window.innerWidth <= 900;
        if (autoStartOnMobile && isMobile && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            this.startCamera();
        } else if (input) {
            input.focus();
        }
    },

    closeSimModal() {
        this.stopCamera();
        this.setStatus('');
        this.callback = null;
        const modal = document.getElementById('modal-scanner-sim');
        if (modal) modal.classList.remove('active');
    },

    submitSimScan() {
        const input = document.getElementById('sim-barcode-input');
        if (input && input.value.trim()) {
            const code = input.value.trim();
            this.triggerScan(code);
            this.closeSimModal();
        }
    }
};

window.BarcodeScanner = BarcodeScanner;
document.addEventListener('DOMContentLoaded', () => BarcodeScanner.init());
