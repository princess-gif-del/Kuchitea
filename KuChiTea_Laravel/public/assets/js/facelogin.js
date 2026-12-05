/*
 * Face recognition step of the staff / admin / owner sign-in.
 *  - mode "enroll": first sign-in, 5 guided poses are captured and registered.
 *  - mode "verify": later sign-ins, 3 guided poses are captured and compared with the registered face.
 * face-api.js (open source) runs in the browser and turns each pose into 128 numbers (a descriptor).
 * Only those numbers are sent to api/face_login.php; the server decides.
 */
(function () {
    "use strict";

    var app = document.getElementById("faceApp");
    if (!app) return;

    var API = app.dataset.api, CSRF = app.dataset.csrf, MODE = app.dataset.mode;
    var POSES = JSON.parse(app.dataset.steps), SAY = JSON.parse(app.dataset.say);
    var LOGIN = app.dataset.login;

    var CDN = {
        face:  "https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.13/dist/face-api.js",
        model: "https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.13/model/"
    };

    var st = { libs: null, stream: null, running: false, busy: false, timer: null, idx: 0, hold: 0, caps: {}, stepStart: 0 };

    function $(id) { return document.getElementById(id); }
    var cam = $("cam"), overlay = $("camOverlay");
    var probe = document.createElement("canvas");
    probe.width = 64; probe.height = 48;

    function notice(type, msg) {
        var box = $("notice");
        box.innerHTML = "";
        if (!msg) return;
        var d = document.createElement("div");
        d.className = "alert alert-" + type;
        d.setAttribute("role", "alert");
        d.textContent = msg;
        box.appendChild(d);
    }

    function post(action, data) {
        var fd = new FormData();
        fd.append("csrf", CSRF);
        fd.append("action", action);
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(API, { method: "POST", body: fd, credentials: "same-origin" })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: "Unexpected answer from the server." }; }); })
            .catch(function () { return { ok: false, error: "Cannot reach the server. Is XAMPP running?" }; });
    }

    function loadScript(src) {
        return new Promise(function (res, rej) {
            var s = document.createElement("script");
            s.src = src; s.onload = res;
            s.onerror = function () { rej(new Error("Could not load " + src)); };
            document.head.appendChild(s);
        });
    }

    function ensureLibs() {
        if (st.libs) return st.libs;
        st.libs = (async function () {
            if (!window.faceapi) await loadScript(CDN.face);
            if (window.faceapi.tf && window.faceapi.tf.ready) await window.faceapi.tf.ready();
            var n = window.faceapi.nets;
            await n.tinyFaceDetector.loadFromUri(CDN.model);
            await n.faceLandmark68Net.loadFromUri(CDN.model);
            await n.faceRecognitionNet.loadFromUri(CDN.model);
        })().catch(function (e) { st.libs = null; throw e; });
        return st.libs;
    }

    function chip(id, cls, text) {
        var c = $(id);
        c.className = "fl-chip" + (cls ? " " + cls : "");
        c.textContent = text;
    }

    function resetUi() {
        st.idx = 0; st.hold = 0; st.caps = {};
        document.querySelectorAll("#todo li").forEach(function (li) {
            li.className = "";
            li.querySelector("i").className = "bi bi-circle";
        });
        markCurrent();
        $("camSay").textContent = "Press “Start camera”.";
        $("btnCam").style.display = "";
        $("btnRetry").style.display = "none";
        chip("chipFace", "", "Face visible");
        chip("chipLight", "", "Lighting");
    }

    function markCurrent() {
        document.querySelectorAll("#todo li").forEach(function (li) {
            if (li.dataset.pose === POSES[st.idx]) li.classList.add("cur");
        });
    }

    function stopCamera() {
        st.running = false;
        clearTimeout(st.timer);
        if (st.stream) { st.stream.getTracks().forEach(function (t) { t.stop(); }); st.stream = null; }
        cam.srcObject = null;
        overlay.getContext("2d").clearRect(0, 0, overlay.width, overlay.height);
    }

    async function startCamera() {
        notice("", "");
        if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            notice("danger", "The camera only works on https:// or on http://localhost. Open this page as http://localhost/… on the computer that runs XAMPP.");
            return;
        }
        $("btnCam").disabled = true;
        $("camSay").textContent = "Loading face tools…";

        try {
            await ensureLibs();
            st.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: "user", width: { ideal: 640 }, height: { ideal: 480 } }, audio: false
            });
            cam.srcObject = st.stream;
            await cam.play();
        } catch (e) {
            $("btnCam").disabled = false;
            $("camSay").textContent = "Press “Start camera”.";
            var denied = e && (e.name === "NotAllowedError" || e.name === "SecurityError");
            notice("danger", denied
                ? "Camera permission was blocked. Allow the camera for this page (lock icon in the address bar) and try again."
                : "The camera or the face tools could not start: " + (e && e.message ? e.message : e) + ". The tools load from the internet, so check your connection.");
            return;
        }

        $("btnCam").style.display = "none";
        $("btnCam").disabled = false;
        $("btnRetry").style.display = "none";

        overlay.width = cam.videoWidth || 640;
        overlay.height = cam.videoHeight || 480;

        st.idx = 0; st.hold = 0; st.caps = {};
        st.stepStart = Date.now();
        st.running = true; st.busy = false;
        markCurrent();
        $("camSay").textContent = SAY[POSES[0]];
        tick();
    }

    function brightness(box) {
        var W = cam.videoWidth, H = cam.videoHeight, ctx = probe.getContext("2d");
        ctx.drawImage(cam, Math.max(0, box.x), Math.max(0, box.y),
            Math.max(1, Math.min(W - box.x, box.width)), Math.max(1, Math.min(H - box.y, box.height)),
            0, 0, probe.width, probe.height);
        var d = ctx.getImageData(0, 0, probe.width, probe.height).data, s = 0;
        for (var i = 0; i < d.length; i += 4) s += 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
        return s / (d.length / 4);
    }

    function drawBox(box, good) {
        var ctx = overlay.getContext("2d");
        ctx.clearRect(0, 0, overlay.width, overlay.height);
        if (!box) return;
        ctx.lineWidth = 3;
        ctx.strokeStyle = good ? "#43d18a" : "#e9b44c";
        ctx.strokeRect(box.x, box.y, box.width, box.height);
    }

    async function tick() {
        if (!st.running) return;
        if (st.busy) { st.timer = setTimeout(tick, 80); return; }
        st.busy = true;
        try {
            var det = await window.faceapi
                .detectSingleFace(cam, new window.faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
                .withFaceLandmarks();
            await handleFrame(det);
        } catch (e) { /* skip this frame */ }
        st.busy = false;
        if (st.running) st.timer = setTimeout(tick, 90);
    }

    async function handleFrame(det) {
        var pose = POSES[st.idx], W = cam.videoWidth, H = cam.videoHeight;

        if (Date.now() - st.stepStart > 25000) {
            $("camSay").textContent = "Having trouble? Check the light and your position, then repeat the capture.";
            $("btnRetry").style.display = "";
        }

        if (!det) {
            st.hold = 0; drawBox(null);
            chip("chipFace", "bad", "No face found");
            chip("chipLight", "", "Lighting");
            $("camSay").textContent = "I cannot see your face. Look at the camera.";
            return;
        }

        var box = det.detection.box, size = box.width / W, pts = det.landmarks.positions;
        var ratio = (pts[30].x - pts[0].x) / (pts[16].x - pts[0].x);   // nose position across the face
        var inside = box.x >= 0 && box.y >= 0 && box.x + box.width <= W && box.y + box.height <= H;
        var fully = box.x >= W * 0.02 && box.y >= H * 0.02 && box.x + box.width <= W * 0.98 && box.y + box.height <= H * 0.98;
        var lum = brightness(box), lightOk = lum >= 55 && lum <= 215;

        chip("chipFace", fully ? "ok" : "bad", fully ? "Whole face visible" : "Face cut off");
        chip("chipLight", lightOk ? "ok" : "bad", lum < 55 ? "Too dark" : (lum > 215 ? "Too bright" : "Lighting OK"));

        var ok = false, hint = SAY[pose];
        if (!lightOk) {
            hint = lum < 55 ? "It is too dark. Move to a brighter place." : "Too much light or glare. Avoid a window behind you.";
        } else if (pose === "straight") {
            ok = fully && ratio > 0.43 && ratio < 0.57 && size > 0.24 && size < 0.44;
            if (!fully) hint = "Keep your whole face inside the frame.";
            else if (size <= 0.24) hint = "Move a little closer, then look straight.";
            else if (size >= 0.44) hint = "Move a little back, then look straight.";
        } else if (pose === "left") {
            ok = inside && ratio >= 0.62;
        } else if (pose === "right") {
            ok = inside && ratio <= 0.38;
        } else if (pose === "closer") {
            ok = inside && size >= 0.46 && ratio > 0.38 && ratio < 0.62;
            if (!inside) hint = "Too close: keep your face inside the frame.";
        } else if (pose === "farther") {
            ok = fully && size <= 0.22 && size >= 0.10 && ratio > 0.38 && ratio < 0.62;
            if (size < 0.10) hint = "A bit too far. Come back a little.";
        }

        drawBox(box, ok);
        $("camSay").textContent = hint;
        if (!ok) { st.hold = 0; return; }
        if (++st.hold < 5) return;   // hold the pose for a moment

        var full = await window.faceapi
            .detectSingleFace(cam, new window.faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
            .withFaceLandmarks().withFaceDescriptor();
        if (!full) { st.hold = 0; return; }

        st.caps[pose] = Array.from(full.descriptor);
        st.hold = 0;
        st.stepStart = Date.now();

        var li = document.querySelector('#todo li[data-pose="' + pose + '"]');
        li.className = "done";
        li.querySelector("i").className = "bi bi-check-circle-fill";

        if (++st.idx >= POSES.length) {
            st.running = false;
            await submit();
            return;
        }
        markCurrent();
        $("camSay").textContent = SAY[POSES[st.idx]];
    }

    async function submit() {
        drawBox(null);
        $("camSay").textContent = MODE === "enroll" ? "Registering your face…" : "Checking your face…";

        var res = await post(MODE, { caps: JSON.stringify(st.caps) });
        stopCamera();

        if (res.ok) {
            notice("success", "Face accepted. Signing you in…");
            window.location.href = res.redirect;
            return;
        }
        if (res.login) {
            notice("danger", res.error || "Please sign in again.");
            setTimeout(function () { window.location.href = LOGIN; }, 2200);
            return;
        }

        notice("danger", (res.error || "The face could not be verified.") +
            (res.tries_left !== undefined ? " (" + res.tries_left + " tries left)" : ""));
        resetUi();
        $("camSay").textContent = "Press “Start camera” to try again.";
    }

    $("btnCam").addEventListener("click", startCamera);
    $("btnRetry").addEventListener("click", function () { stopCamera(); resetUi(); startCamera(); });
    $("btnCancel").addEventListener("click", async function (e) {
        e.preventDefault();
        stopCamera();
        await post("cancel");
        window.location.href = LOGIN;
    });

    resetUi();
})();
