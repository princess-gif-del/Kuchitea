<?php
/*
 * First-time identity verification page for staff / admin / owner (HTML only; the server rules are in api/idv.php).
 * Valid ID upload -> ID scan (OCR) -> face registration -> face matching -> personal information -> final verification.
 */
require_once __DIR__ . '/face_login.php';

function idv_page(string $portal, string $loginUrl): void {
    face_login_ensure_column();
    idv_ensure_table();

    $acct = face_login_pending();
    if (!$acct) {
        legacy_redirect($loginUrl);
    }
    if (face_login_is_verified($acct)) {
        legacy_redirect($portal . '/face.php');  // already verified: face recognition only
    }

    $roleLabel = $acct['role'] === 'owner' ? 'Owner' : ($acct['role'] === 'admin' ? 'Administrator' : 'Staff');
    $home = ($_SESSION['face_pending']['next'] ?? '') !== '' ? $_SESSION['face_pending']['next'] : url(PORTAL_HOME[$portal]);
    $title = 'Identity verification';

    $steps = [
        1 => 'Upload ID',
        2 => 'Scan ID',
        3 => 'Face capture',
        4 => 'Face match',
        5 => 'Your details',
        6 => 'Result',
    ];

    include __DIR__ . '/header.php';
    ?>

<style>
    .idv-steps { display:flex; flex-wrap:wrap; gap:.5rem; margin:0 0 1.5rem; padding:0; list-style:none; }
    .idv-steps li { display:flex; align-items:center; gap:.45rem; padding:.35rem .8rem; border:1px solid var(--line, #4a3328);
                    border-radius:999px; font-size:.85rem; color:#b9a898; }
    .idv-steps li b { display:inline-grid; place-items:center; width:22px; height:22px; border-radius:50%; background:rgba(255,255,255,.08); font-size:.75rem; }
    .idv-steps li.on { color:#fff; border-color:var(--caramel, #d9a05b); }
    .idv-steps li.on b { background:var(--caramel, #d9a05b); color:#241510; }
    .idv-steps li.ok b { background:#2e9e6a; color:#fff; }
    .idv-pane { display:none; }
    .idv-pane.show { display:block; }
    .idv-type { cursor:pointer; border:1px solid var(--line, #4a3328); border-radius:12px; padding:.8rem 1rem; display:flex; gap:.7rem; align-items:flex-start; }
    .idv-type:has(input:checked) { border-color:var(--caramel, #d9a05b); background:rgba(217,160,91,.1); }
    .idv-cam { position:relative; width:100%; max-width:520px; margin:0 auto; border-radius:14px; overflow:hidden; background:#000; aspect-ratio:4/3; }
    .idv-cam video, .idv-cam canvas { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .idv-cam video, .idv-cam canvas { transform:scaleX(-1); }
    .idv-say { font-size:1.35rem; font-weight:700; text-align:center; margin:1rem 0 .25rem; min-height:2rem; }
    .idv-chip { display:inline-flex; align-items:center; gap:.35rem; padding:.2rem .65rem; border-radius:999px; font-size:.8rem; border:1px solid var(--line, #4a3328); color:#b9a898; }
    .idv-chip.ok { color:#7ee2a8; border-color:#2e9e6a; }
    .idv-chip.bad { color:#ffb4a8; border-color:#c0584a; }
    .idv-todo { list-style:none; padding:0; margin:0; display:grid; gap:.4rem; }
    .idv-todo li { display:flex; gap:.5rem; align-items:center; color:#b9a898; }
    .idv-todo li.cur { color:#fff; font-weight:600; }
    .idv-todo li.done { color:#7ee2a8; }
    .idv-prog { height:8px; border-radius:99px; background:rgba(255,255,255,.1); overflow:hidden; }
    .idv-prog > div { height:100%; width:0; background:var(--caramel, #d9a05b); transition:width .25s; }
    .idv-head { display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap; margin-bottom:1.25rem; }
    .idv-back { display:inline-flex; align-items:center; gap:.4rem; padding:.35rem .85rem; border:1px solid var(--line, #4a3328); border-radius:999px;
                font-size:.85rem; font-weight:600; color:var(--latte, #c9a98a); text-decoration:none; transition:.15s; }
    .idv-back:hover { color:var(--milk, #f2e8dc); border-color:var(--caramel, #d9a05b); background:rgba(217,160,91,.1); }
    .idv-label { font-size:.72rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--latte, #c9a98a); margin:1.25rem 0 .55rem; }
    .idv-type b { font-weight:600; }
    .idv-badge { display:inline-block; margin-top:.2rem; padding:.05rem .5rem; border-radius:999px; font-size:.72rem; color:#e0a84f; border:1px solid rgba(224,168,79,.45); }
    .idv-facts { list-style:none; margin:1.5rem 0 .75rem; padding:1rem 1.1rem; display:grid; gap:.7rem; border-radius:12px; background:rgba(255,255,255,.035); border:1px solid var(--line, #4a3328); }
    .idv-facts li { display:flex; gap:.75rem; align-items:flex-start; font-size:.9rem; line-height:1.4; color:var(--milk, #f2e8dc); }
    .idv-facts i { flex:0 0 auto; width:1.4rem; text-align:center; font-size:1.05rem; color:var(--caramel, #d9a05b); }
    .idv-facts li.warn i { color:#e0a84f; }
    .idv-more { margin-bottom:1.25rem; font-size:.85rem; color:var(--bs-secondary-color); }
    .idv-more summary { cursor:pointer; width:fit-content; color:var(--caramel, #d9a05b); }
    .idv-more summary:hover { text-decoration:underline; }
    .idv-more p { margin:.6rem 0 0; }
    #idPreview { max-width:100%; max-height:260px; border-radius:10px; display:none; margin-top:.8rem; }
</style>

<div class="container py-4" style="max-width:920px" id="idvApp"
     data-api="<?= e(url('api/idv.php?portal=' . $portal)) ?>"
     data-csrf="<?= e(csrf()) ?>"
     data-threshold="<?= e((string)IDV_FACE_THRESHOLD) ?>"
     data-login="<?= e(url($loginUrl)) ?>"
     data-home="<?= e($home) ?>">

    <div class="idv-head">
        <h1 class="h3 mb-0">Identity verification</h1>
        <a href="#" id="btnLeave" class="idv-back"><i class="bi bi-arrow-left"></i> Back to sign in</a>
    </div>

    <ol class="idv-steps" id="stepper">
        <?php foreach ($steps as $n => $label): ?>
            <li data-step="<?= $n ?>"><b><?= $n ?></b><?= e($label) ?></li>
        <?php endforeach; ?>
    </ol>

    <div id="notice"></div>

    <!-- ===== START: supported IDs + consent ===== -->
    <section class="idv-pane panel p-4" data-pane="start">
        <h2 class="h5 mb-1">Choose the ID you will use</h2>

        <div class="idv-label">Government-issued &middot; recommended</div>
        <div class="row g-2">
            <?php foreach (IDV_TYPES as $k => $label): if (!idv_is_government($k)) continue; ?>
                <div class="col-sm-6">
                    <label class="idv-type h-100">
                        <input class="form-check-input mt-1" type="radio" name="idtype" value="<?= e($k) ?>" <?= $k === 'philsys' ? 'checked' : '' ?>>
                        <span><b><?= e($label) ?></b></span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>

        <ul class="idv-facts">
            <li class="warn"><i class="bi bi-exclamation-triangle-fill"></i><span>This is a screening check. It cannot prove that an ID is genuine.</span></li>
        </ul>

        <details class="idv-more">
            <summary>Privacy details and limitations</summary>
            <p><b>Privacy.</b> Your camera photos stay on your device. Your ID photo is deleted once verification ends. We keep only your name,
            birth date, age, address, a masked ID number and the result. Please use your own ID or a sample ID.</p>
            <p><b>Limits.</b> This check cannot tell if an ID is fake or edited, and a very good spoof (like a video replay) may fool it.
            It is only a screening tool, not a replacement for checking the ID in person.</p>
        </details>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="consent">
            <label class="form-check-label" for="consent">
                I agree to the use of my ID and my camera for identity verification, as explained above.
            </label>
        </div>

        <button class="btn btn-primary" id="btnStart" type="button">Start verification</button>
    </section>

    <!-- ===== 1. UPLOAD ID ===== -->
    <section class="idv-pane panel p-4" data-pane="upload">
        <h2 class="h5">Step 1 · Upload your valid ID</h2>
        <p class="text-secondary small mb-2">Selected ID: <b id="typeLabel"></b>. Use a JPG, PNG or WEBP photo (up to 6 MB).</p>
        <ul class="small text-secondary">
            <li>Place the ID flat on a plain surface in good light.</li>
            <li>The whole ID must be visible, sharp and without glare.</li>
            <li>Passport: photograph the page with your photo and details.</li>
        </ul>
        <input class="form-control" type="file" id="idFile" accept="image/jpeg,image/png,image/webp">
        <img id="idPreview" alt="Preview of the selected ID">
        <div class="mt-3 d-flex gap-2 flex-wrap">
            <button class="btn btn-primary" id="btnScan" type="button" disabled>Upload and scan ID</button>
            <button class="btn btn-soft" type="button" data-reset>Change ID type</button>
        </div>
    </section>

    <!-- ===== 2. SCAN ID ===== -->
    <section class="idv-pane panel p-4" data-pane="scan">
        <h2 class="h5">Step 2 · Scanning your ID</h2>
        <p class="text-secondary small" id="scanMsg">Preparing…</p>
        <div class="idv-prog"><div id="scanBar"></div></div>
    </section>

    <!-- ===== 3 + 4. FACE CAPTURE + MATCH ===== -->
    <section class="idv-pane panel p-4" data-pane="face">
        <h2 class="h5">Step 3 · Face registration</h2>
        <p class="text-secondary small">Allow the camera. Follow the instructions on screen. Everything is captured automatically.</p>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="idv-cam">
                    <video id="cam" autoplay playsinline muted></video>
                    <canvas id="camOverlay"></canvas>
                </div>
                <div class="idv-say" id="camSay">Press “Start camera”.</div>
                <div class="text-center d-flex gap-2 justify-content-center flex-wrap mb-2">
                    <span class="idv-chip" id="chipFace">Face visible</span>
                    <span class="idv-chip" id="chipLight">Lighting</span>
                </div>
            </div>
            <div class="col-lg-5">
                <ul class="idv-todo mb-3" id="todo">
                    <li data-pose="straight"><i class="bi bi-circle"></i> Look straight at the camera</li>
                    <li data-pose="left"><i class="bi bi-circle"></i> Look to the left</li>
                    <li data-pose="right"><i class="bi bi-circle"></i> Look to the right</li>
                    <li data-pose="closer"><i class="bi bi-circle"></i> Move closer to the camera</li>
                    <li data-pose="farther"><i class="bi bi-circle"></i> Move slightly farther away</li>
                </ul>
                <div class="small text-secondary mb-3">Keep your whole face visible and in good light. Take off hats, masks and sunglasses.</div>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" id="btnCam" type="button">Start camera</button>
                    <button class="btn btn-soft" id="btnRetryFace" type="button" style="display:none">Repeat face capture</button>
                    <button class="btn btn-soft" type="button" data-reset>Cancel</button>
                </div>
                <div class="mt-3 small" id="matchMsg"></div>
            </div>
        </div>
    </section>

    <!-- ===== 5. PERSONAL INFORMATION ===== -->
    <section class="idv-pane panel p-4" data-pane="info">
        <h2 class="h5">Step 5 · Review your details</h2>
        <p class="small mb-3" style="color:#e0a84f;"><i class="bi bi-exclamation-triangle-fill me-1"></i>Read automatically from your ID. Errors can happen, so please review and correct.</p>

        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="fType">ID type</label>
                <input class="form-control" id="fType" readonly></div>
            <div class="col-md-6"><label class="form-label" for="fIdNo">ID number</label>
                <input class="form-control" id="fIdNo" readonly></div>
            <div class="col-12"><label class="form-label" for="fName">Full name <span class="text-secondary">(First name, Middle name, Last name)</span></label>
                <input class="form-control" id="fName" maxlength="120" placeholder="Maria Lopez Reyes"></div>
            <div class="col-md-4"><label class="form-label" for="fDob">Date of birth</label>
                <input class="form-control" type="date" id="fDob"></div>
            <div class="col-md-2"><label class="form-label" for="fAge">Age</label>
                <input class="form-control" id="fAge" readonly></div>
            <div class="col-12"><label class="form-label" for="fAddr">Address</label>
                <input class="form-control" id="fAddr" maxlength="250" placeholder="Not found on the ID? You can type it."></div>
        </div>

        <div class="form-check my-3">
            <input class="form-check-input" type="checkbox" id="fConfirm">
            <label class="form-check-label" for="fConfirm">I confirm that these details are correct.</label>
        </div>
        <button class="btn btn-primary" id="btnSubmit" type="button">Submit for final verification</button>
        <button class="btn btn-soft ms-2" type="button" data-reset>Cancel</button>
    </section>

    <!-- ===== 6. RESULT (success) ===== -->
    <section class="idv-pane panel p-4" data-pane="done">
        <div class="text-center">
            <div class="display-5 text-success"><i class="bi bi-patch-check-fill"></i></div>
            <h2 class="h4">Verification successful</h2>
            <p class="text-secondary">Your ID was read, your face matched the ID photo, your details were saved and your face is registered for your next sign-ins.</p>
        </div>
        <dl class="row mx-auto" style="max-width:480px" id="resultList"></dl>
        <div class="text-center d-flex gap-2 justify-content-center flex-wrap">
            <a class="btn btn-primary" id="btnOrder" href="#">Continue to my dashboard</a>
        </div>
        <p class="small text-secondary text-center mt-3 mb-0">
            Note: this result shows the ID text was readable and the face matched. It does not prove the ID itself is genuine.
        </p>
    </section>

    <!-- ===== RESULT (failed / locked) ===== -->
    <section class="idv-pane panel p-4" data-pane="failed">
        <div class="text-center">
            <div class="display-5 text-danger"><i class="bi bi-x-octagon-fill"></i></div>
            <h2 class="h4">Verification unsuccessful</h2>
            <p class="text-secondary" id="failMsg">The verification could not be completed.</p>
            <button class="btn btn-primary" type="button" data-reset>Start over</button>
            <button class="btn btn-soft" type="button" id="btnLeave2">Back to sign in</button>
        </div>
    </section>
</div>


    <script src="<?= e(legacy_asset('assets/js/idv.js')) ?>?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/idv.js') ?>"></script>
    <?php
    include __DIR__ . '/footer.php';
    exit;
}