/**
 * ISBN barcode scanner with the camera (book form: button data-isbn-scan="<input id>" – form_field() ids are f_<name> –,
 * dialog data-scan-dialog).
 *
 * Only on touch devices with a camera (phones, tablets) – needs HTTPS. Reads EAN-13 barcodes starting with 978/979
 * (the ISBN barcode on the back of a book), puts the number into the field and sends the form.
 * Decoding: the browser's own BarcodeDetector where it reads EAN-13 (Chrome on Android), otherwise ZXing (Apache-2.0,
 * public/assets/vendor/zxing/) – loaded only when the scanner is opened. Nothing leaves the device.
 */
(function () {
    'use strict';

    var button = document.querySelector('[data-isbn-scan]');
    var dialog = document.querySelector('[data-scan-dialog]');
    var input = button && document.getElementById(button.getAttribute('data-isbn-scan'));
    if (!button || !dialog || !input || !window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia
        || !window.matchMedia('(pointer: coarse)').matches || typeof dialog.showModal !== 'function') {
        return;
    }
    // Show the button if there is a camera at all (the list of devices is available before permission is asked)
    navigator.mediaDevices.enumerateDevices().then(function (devices) {
        if (devices.some(function (d) { return d.kind === 'videoinput'; })) button.hidden = false;
    }).catch(function () {});

    var video = dialog.querySelector('video');
    var status = dialog.querySelector('[data-scan-status]');
    var hint = status.textContent;
    var stream = null;
    var timer = null;
    var detector = null; // function () → Promise<list of codes>

    function stop() {
        clearTimeout(timer);
        timer = null;
        if (stream) {
            stream.getTracks().forEach(function (track) { track.stop(); });
            stream = null;
        }
        video.srcObject = null;
    }

    function found(code) {
        stop();
        dialog.close();
        input.value = code;
        if (navigator.vibrate) navigator.vibrate(60);
        if (input.form.requestSubmit) input.form.requestSubmit(); else input.form.submit();
    }

    // The browser's own detector, if it reads EAN-13
    function nativeDetector() {
        if (!('BarcodeDetector' in window)) return Promise.resolve(null);
        return window.BarcodeDetector.getSupportedFormats().then(function (formats) {
            if (formats.indexOf('ean_13') < 0) return null;
            var d = new window.BarcodeDetector({ formats: ['ean_13'] });
            return function () {
                return d.detect(video).then(function (codes) { return codes.map(function (c) { return c.rawValue; }); });
            };
        }).catch(function () { return null; });
    }

    function loadZxing() {
        if (window.ZXing) return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = dialog.getAttribute('data-zxing');
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    // ZXing: the middle band of the picture (where the frame is), in grey, decoded as EAN-13
    function zxingDetector() {
        return loadZxing().then(function () {
            var Z = window.ZXing;
            var hints = new Map();
            hints.set(Z.DecodeHintType.POSSIBLE_FORMATS, [Z.BarcodeFormat.EAN_13]);
            hints.set(Z.DecodeHintType.TRY_HARDER, true);
            var reader = new Z.MultiFormatReader();
            reader.setHints(hints);
            var canvas = document.createElement('canvas');
            var ctx = canvas.getContext('2d', { willReadFrequently: true });

            return function () {
                var vw = video.videoWidth, vh = video.videoHeight;
                if (!vw || !vh) return Promise.resolve([]);
                var sh = Math.round(vh * 0.5), sy = Math.round((vh - sh) / 2);
                var scale = Math.min(1, 800 / vw);
                canvas.width = Math.round(vw * scale);
                canvas.height = Math.round(sh * scale);
                ctx.drawImage(video, 0, sy, vw, sh, 0, 0, canvas.width, canvas.height);
                var rgba = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
                var grey = new Uint8ClampedArray(canvas.width * canvas.height);
                for (var i = 0, j = 0; j < grey.length; i += 4, j++) {
                    grey[j] = (rgba[i] * 299 + rgba[i + 1] * 587 + rgba[i + 2] * 114) / 1000;
                }
                try {
                    var source = new Z.RGBLuminanceSource(grey, canvas.width, canvas.height);
                    // decodeWithState keeps the hints – decode() resets them and tries every format (QR, PDF417 …) per picture
                    return Promise.resolve([reader.decodeWithState(new Z.BinaryBitmap(new Z.HybridBinarizer(source))).getText()]);
                } catch (e) {
                    return Promise.resolve([]); // nothing found in this picture
                }
            };
        });
    }

    function scan() {
        if (!stream) return;
        detector().then(function (codes) {
            for (var i = 0; i < codes.length; i++) {
                if (/^97[89]\d{10}$/.test(codes[i])) return found(codes[i]);
            }
            if (stream) timer = setTimeout(scan, 120);
        }).catch(function () {
            if (stream) timer = setTimeout(scan, 300);
        });
    }

    button.addEventListener('click', function () {
        status.textContent = hint;
        dialog.showModal();
        navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: false
        }).then(function (s) {
            if (!dialog.open) {
                s.getTracks().forEach(function (track) { track.stop(); });
                return;
            }
            stream = s;
            video.srcObject = s;
            return video.play().then(function () {
                return detector ? null : nativeDetector().then(function (d) { return d || zxingDetector(); }).then(function (d) { detector = d; });
            }).then(scan);
        }).catch(function (err) {
            if (window.console) console.warn('Scanner:', err && err.name, err && err.message);
            stop();
            var denied = err && (err.name === 'NotAllowedError' || err.name === 'SecurityError');
            status.textContent = dialog.getAttribute(denied ? 'data-msg-denied' : 'data-msg-error');
        });
    });

    dialog.querySelector('[data-scan-cancel]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () {
        stop();
        input.focus();
    });
})();
