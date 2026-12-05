# Integrated Identity Verification (Valid ID + Face Recognition) — staff, admin and owner

Only **Staff, Admin and Owner** accounts use it. Customers order without an account and pay at the cashier.
It runs automatically after the email + password step of `staff/login.php` / `admin/login.php`.

* **First sign-in** (`staff/verify.php`, `admin/verify.php`): the 6-step workflow below, then the person is signed in.
* **Next sign-ins** (`staff/face.php`, `admin/face.php`): email + password → face recognition only (3 poses compared with the registered face; `FACE_LOGIN_THRESHOLD`, 5 tries).
* Results: **Admin → Identity checks** (`admin/identity.php`): branch admin = own branch, owner = all.
* Re-verification: **Admin → Branch users → Re-verify** (staff), or the SQL in `database/upgrade_face_login.sql`.

## Workflow (enforced by the server)

`Email + password → ID type + consent → ID Upload → ID Scanning (OCR) → Face Registration → Face Matching → Personal Information → Final Verification → Dashboard`

| Step | What happens | Where |
|------|--------------|-------|
| 0 | The user sees the supported IDs (PhilSys National ID, Driver's License, Passport, UMID, and School ID), reads the privacy/limitations notice and ticks consent. | `identity.php`, `api/idv.php?action=start` |
| 1 | Upload a JPG/PNG/WEBP photo of the ID (type, size and content checked; metadata removed). | `action=upload` |
| 2 | **Tesseract.js** reads the text. The server parses name, date of birth, address, ID number and expiration date, and checks that the required ones are readable and the ID is not expired. Failure → notification + the ID must be uploaded again. The photo on the ID is also found and turned into a face descriptor. | `assets/js/idv.js`, `includes/idv.php`, `action=scan` |
| 3 | Camera opens with on-screen instructions: look straight, left, right, move closer, move slightly farther; the page also checks that the whole face is visible and the lighting is good. | `assets/js/idv.js` (face-api.js) |
| 4 | The server compares the live face descriptors with the ID photo descriptor (`IDV_FACE_THRESHOLD`). Match / no match notification; unclear capture → **Repeat face capture**. | `action=face` |
| 5 | **Only now** the personal information form opens, filled in automatically (name, date of birth, age calculated, address, ID number). The user reviews/corrects it. | `action=info` |
| 6 | Final result is shown; the record is saved in `identity_verifications` (linked to the account by `user_id`), the account is marked verified (`users.id_verified`, `id_type`, `id_verified_at`), the live face is kept as the registered face (`users.face_data`) and the person is signed in. One ID number can only belong to one account. | `action=submit` |

The personal information step is unreachable unless steps 1–4 succeeded: every API action checks the session stage and answers `409` otherwise.
**School ID:** an extra choice, clearly marked *not government-issued / lower assurance*. Schools use many layouts and often print no date of birth or address, so those can be typed in the review step. If it cannot be read, use a government ID.

Retry options exist for the ID scan and the face capture (max 5 tries each, then the session locks and the user starts over).

## Open-source tools used (no paid APIs)

* **Tesseract.js 5** – OCR (runs in the browser)
* **face-api.js (@vladmandic fork)** – face detection, landmarks and face descriptors (runs in the browser)
* PHP + MySQL for the workflow, validation, decision and records

They are loaded from the jsDelivr CDN, so the computer needs internet access (the site already needs it for Bootstrap and reCAPTCHA).
The camera only works on `https://` or `http://localhost`.

## Settings (`config.php`)

| Setting | Meaning |
|---------|---------|
| `FACE_LOGIN_THRESHOLD` | Next sign-ins: max distance to the registered face (default 0.50) |
| `FACE_LOGIN_MAX_TRIES` | Failed face tries at sign-in before the password step is asked again |
| `IDV_FACE_THRESHOLD` | Max face distance that counts as a match (default 0.60; lower = stricter) |
| `IDV_MIN_OCR_CONF` | Minimum OCR confidence (0–100) to call the image readable |
| `IDV_MAX_SCAN_TRIES`, `IDV_MAX_FACE_TRIES` | Tries before the session locks |

The table `identity_verifications` and the new `users` columns are created/added automatically (`database/schema.sql` and `database/upgrade_face_login.sql` contain them too).

## Data privacy and security

* Consent is required before anything starts. Use your own ID, or sample/synthetic IDs for testing and demos.
* Camera images never leave the browser. Only 128 numbers per pose (face descriptors) are sent to the server. They are saved only as the account's registered face template (`users.face_data`, not exposed on any page).
* The uploaded ID photo is stored in `storage/idv/` (blocked from web access) only until the verification ends, then deleted. Leftovers older than a day are removed.
* The database keeps: name, birth date, age, address, **masked** ID number (last 4 digits), a salted hash of the ID number, face score, attempts and result. No photos.
* Uploads are re-encoded as plain JPEG, CSRF-protected, and limited to 10 new attempts per hour per device.

## Limitations (please state these in the presentation)

1. **Readable text + matching face ≠ genuine ID.** The system cannot tell a real government ID from a good fake, an edited image, or a photo of someone else's ID.
2. There is no check against the issuing agency's database (PSA, LTO, DFA, SSS) and no hologram/security-feature or MRZ checksum validation.
3. OCR depends on image quality; some IDs need a re-upload. Text parsing is based on common layouts of the supported IDs and may miss unusual ones. That is why the user can review and correct the details.
4. Face matching is probabilistic. ID photos are small and old, so false rejections happen; very similar faces (relatives) may false-match.
5. The pose checks (left/right/closer/farther) give only basic liveness. A high-quality video replay or mask could still pass.
6. The OCR and face computations run in the user's browser, so a technically skilled user could tamper with what is sent. The server re-parses the text and re-computes the face distance, but it cannot verify that the inputs came from a real scan.
7. For a real deployment you would add authenticity checks, stronger liveness detection, server-side processing, encryption at rest and a retention policy.
