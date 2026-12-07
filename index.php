<?php
require_once __DIR__ . '/config/config.php';

if(isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
    exit;
}

$error='';

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    $error = 'Invalid login credentials.';

    requireCsrfToken();

        if ($login === '' || $password === '') {
            
            // Log incomplete login attempt
            logActivity($pdo,
                null,
                $login,
                'login',
                'failed'    
            );

        } else {

            $result = loginUser($pdo, $login, $password);

            if ($result===true){
                // Log successful login attempt
                logActivity(
                $pdo,$_SESSION['user_id'],
                $_SESSION['user_email'],
                'login',
                'success'
                );

            header('Location: ' . BASE_URL . '/app/' . $_SESSION['user_role'] . '/index.php');
            exit;

            } elseif ($result==='active_session'){

                $error = 'This account is already logged in from another device.';

                } elseif ($result==='suspended') {

                $error = 'This account is suspended. Contact an administrator.';

                } else {
                $error = 'Invalid login credentials.';
            }
        }
        
}

?>
<!DOCTYPE html><html lang="en"><head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EwFactorrrr!</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
  <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
  <link href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" rel="stylesheet" integrity="sha384-pmjIAcz2bAn0xukfxADbZIb3t8oRT9Sv0rvO+BR5Csr6Dhqq+nZs59P0pPKQJkEV" crossorigin="anonymous">
  <link href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" rel="stylesheet" integrity="sha384-wgw+aLYNQ7dlhK47ZPK7FRACiq7ROZwgFNg0m04avm4CaXS+Z9Y7nMu8yNjBKYC+" crossorigin="anonymous">
  <link href="<?= BASE_URL ?>/assets/css/app.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600&amp;family=Outfit:wght@500;600;700&amp;family=Source+Code+Pro:wght@500&amp;display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block" rel="stylesheet">
  <style>.material-symbols-outlined, .material-symbols-rounded, .material-symbols-sharp, .material-icons { display: inline-block; width: 1em; height: 1em; line-height: 1 !important; box-sizing: content-box; overflow: hidden; white-space: nowrap; direction: ltr; vertical-align: middle; }</style>
  <style>
    /* ---- Theme tokens ---- */
    :root {
      --ew-primary: #004526;
      --ew-on-primary: #FFFFFF;
      --ew-primary-container: #1B5E3A;
      --ew-secondary-container: #CBE7D0;
      --ew-on-secondary-container: #506856;
      --ew-error: #BA1A1A;
      --ew-error-container: #FFDAD6;
      --ew-on-error-container: #93000A;
      --ew-surface: #F8FAF4;
      --ew-surface-lowest: #FFFFFF;
      --ew-surface-low: #F2F4EF;
      --ew-on-surface: #191C19;
      --ew-on-surface-variant: #404942;
      --ew-outline-variant: #C0C9BF;

      --bs-body-font-family: "Instrument Sans", sans-serif;
      --bs-body-bg: var(--ew-surface);
      --bs-body-color: var(--ew-on-surface);
      --bs-body-font-size: 14px;
      --bs-body-line-height: 1.43;
    }

    body { -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }

    /* Layout */
    .ew-map-frame {
      min-height: 380px;
      border: 1px solid var(--ew-outline-variant);
      border-radius: 12px;
      background: var(--ew-surface-low);
    }
    @media (min-width: 992px) {
      .ew-map-frame { min-height: 100%; }
    }
    .ew-login-col { background: var(--ew-surface); padding: 32px 24px; }
    @media (min-width: 992px) {
      .ew-login-col { padding: 48px; }
    }
    .ew-narrow { width: 100%; max-width: 28rem; margin-left: auto; margin-right: auto; }

    /* Brand */
    .ew-brand { color: var(--ew-on-surface); text-decoration: none; border-radius: 4px; }
    .ew-brand:focus-visible,
    .ew-link:focus-visible { outline: 2px solid var(--ew-primary); outline-offset: 2px; }
    .ew-brand-icon {
      width: 32px; height: 32px; border-radius: 6px;
      background: var(--ew-primary); color: var(--ew-on-primary);
    }
    .ew-brand-name {
      font-family: "Outfit", sans-serif; font-size: 16px; line-height: 24px;
      font-weight: 600; letter-spacing: -0.025em;
    }
    .ew-mono {
      font-family: "Source Code Pro", monospace; font-size: 12px; line-height: 16px;
      font-weight: 500; letter-spacing: 0.2px; color: var(--ew-on-surface-variant);
    }
    .icon-18 { font-size: 18px; }

    /* Typography */
    .ew-display {
      font-family: "Outfit", sans-serif; font-weight: 600; color: var(--ew-on-surface);
      font-size: 30px; line-height: 36px; letter-spacing: -0.25px; text-wrap: balance;
    }
    @media (min-width: 992px) {
      .ew-display { font-size: 40px; line-height: 46px; letter-spacing: -0.5px; }
    }
    .ew-lead { color: var(--ew-on-surface-variant); font-size: 14px; line-height: 20px; text-wrap: pretty; }
    .ew-label {
      font-size: 12px; line-height: 16px; font-weight: 500; letter-spacing: 0.2px;
      color: var(--ew-on-surface);
    }
    .ew-field-error {
      font-size: 12px; line-height: 16px; font-weight: 500; letter-spacing: 0.2px;
      color: var(--ew-error);
    }

    /* Inputs */
    .ew-input {
      padding: 10px 14px 10px 40px;
      border-radius: 6px;
      background: var(--ew-surface-lowest);
      border: 1px solid var(--ew-outline-variant);
      color: var(--ew-on-surface);
      font-size: 14px; line-height: 20px;
      transition: border-color 120ms ease-out, box-shadow 120ms ease-out;
    }
    .ew-input.has-toggle { padding-right: 40px; }
    .ew-input::placeholder { color: rgba(64, 73, 66, 0.6); }
    .ew-input:focus {
      background: var(--ew-surface-lowest);
      color: var(--ew-on-surface);
      border-color: var(--ew-primary);
      box-shadow: 0 0 0 1px var(--ew-primary);
    }
    .ew-input-icon {
      position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
      color: var(--ew-on-surface-variant); pointer-events: none;
    }
    .ew-toggle-btn {
      position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
      width: 28px; height: 28px; padding: 0; border: 0; border-radius: 4px;
      background: transparent; color: var(--ew-on-surface-variant);
      display: inline-flex; align-items: center; justify-content: center;
    }
    .ew-toggle-btn:hover { color: var(--ew-on-surface); }
    .ew-toggle-btn:focus-visible { outline: 2px solid var(--ew-primary); }

    /* Links + button */
    .ew-link {
      font-size: 12px; line-height: 16px; font-weight: 500; letter-spacing: 0.2px;
      color: var(--ew-primary); border-radius: 4px; text-decoration: none;
    }
    .ew-link:hover { color: var(--ew-primary); text-decoration: underline; }
    .btn-ew {
      --bs-btn-color: var(--ew-on-primary);
      --bs-btn-bg: var(--ew-primary);
      --bs-btn-border-color: var(--ew-primary);
      --bs-btn-hover-color: var(--ew-on-primary);
      --bs-btn-hover-bg: var(--ew-primary-container);
      --bs-btn-hover-border-color: var(--ew-primary-container);
      --bs-btn-active-color: var(--ew-on-primary);
      --bs-btn-active-bg: var(--ew-primary-container);
      --bs-btn-active-border-color: var(--ew-primary-container);
      --bs-btn-focus-shadow-rgb: 0, 69, 38;
      --bs-btn-border-radius: 6px;
      padding: 12px 24px;
      font-size: 14px; line-height: 20px; font-weight: 600; letter-spacing: 0.1px;
      transition: background-color 120ms ease-out, border-color 120ms ease-out;
    }

    /* Divider + social sign-in */
    .ew-divider {
      display: flex; align-items: center; gap: 12px;
      color: var(--ew-on-surface-variant);
      font-size: 12px; line-height: 16px; font-weight: 500; letter-spacing: 0.2px;
    }
    .ew-divider::before,
    .ew-divider::after {
      content: ""; flex: 1; height: 1px; background: var(--ew-outline-variant);
    }
    .btn-google {
      --bs-btn-color: var(--ew-on-surface);
      --bs-btn-bg: var(--ew-surface-lowest);
      --bs-btn-border-color: var(--ew-outline-variant);
      --bs-btn-hover-color: var(--ew-on-surface);
      --bs-btn-hover-bg: var(--ew-surface-low);
      --bs-btn-hover-border-color: var(--ew-outline-variant);
      --bs-btn-active-color: var(--ew-on-surface);
      --bs-btn-active-bg: var(--ew-surface-low);
      --bs-btn-active-border-color: var(--ew-outline-variant);
      --bs-btn-focus-shadow-rgb: 0, 69, 38;
      --bs-btn-border-radius: 6px;
      padding: 11px 24px;
      font-size: 14px; line-height: 20px; font-weight: 600; letter-spacing: 0.1px;
      transition: background-color 120ms ease-out, border-color 120ms ease-out;
    }
    .btn-google .ew-google-icon { width: 18px; height: 18px; flex: none; }

    /* Status alerts */
    .ew-alert { padding: 12px; border: 0; border-radius: 6px; margin-bottom: 0; font-size: 12px; font-weight: 500; letter-spacing: 0.2px; }
    .ew-alert-info  { background: var(--ew-secondary-container); color: var(--ew-on-secondary-container); }
    .ew-alert-error { background: var(--ew-error-container); color: var(--ew-on-error-container); }

    .ew-footer { border-top: 1px solid var(--ew-outline-variant); padding-top: 16px; }
  </style>
</head>
<body>

  <main class="container-fluid p-0">
    <div class="row g-0 min-vh-100">

      <!-- Left Side: Framed Cartographic Map -->
      <section aria-label="Interactive regional map preview" class="col-12 col-lg-7 d-flex flex-column p-3 p-lg-4">
        <div class="ew-map-frame position-relative flex-grow-1 overflow-hidden">
          <!-- Real map (view-only on this page); drawn by assets/js/map.js -->
          <div id="map" role="region" aria-label="Map of comfort room locations"></div>

          <div class="map-toolbar card shadow-sm p-2">
            <div class="d-flex flex-wrap gap-2 align-items-center">
              <select id="filterRoomType" class="form-select form-select-sm w-auto" aria-label="Filter by room type">
                <option value="all">All rooms</option>
                <option value="mens">Men's</option>
                <option value="womens">Women's</option>
                <option value="all_gender">All-gender</option>
                <option value="family">Family</option>
              </select>
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="filterHideUnrated">
                <label class="form-check-label small" for="filterHideUnrated">Hide unrated</label>
              </div>
              <button type="button" class="btn btn-sm btn-outline-dark" id="locateBtn">Locate me</button>
            </div>
          </div>

          <div class="map-status badge text-bg-dark" id="mapStatus" aria-live="polite">Loading pins…</div>

          <div class="map-legend card shadow-sm" aria-hidden="true">
            <div class="d-flex flex-wrap gap-2 align-items-center small">
              <span><span class="legend-dot" style="background:#2e7d32"></span>1–2</span>
              <span><span class="legend-dot" style="background:#7cb342"></span>3–4</span>
              <span><span class="legend-dot" style="background:#f9a825"></span>5–6</span>
              <span><span class="legend-dot" style="background:#ef6c00"></span>7–8</span>
              <span><span class="legend-dot" style="background:#c62828"></span>9–10</span>
              <span><span class="legend-dot" style="background:#6c757d"></span>Unrated</span>
            </div>
          </div>

          <aside class="location-panel shadow" id="locationPanel" aria-hidden="true" aria-label="Location details">
            <div class="panel-header d-flex justify-content-between align-items-start gap-2 p-3 border-bottom">
              <div>
                <h2 class="h5 mb-0" id="panelTitle">Location</h2>
                <div class="small text-muted" id="panelSubtitle"></div>
              </div>
              <button type="button" class="btn-close" id="panelClose" aria-label="Close details"></button>
            </div>
            <div class="p-3" id="panelContent"></div>
          </aside>
        </div>
      </section>

      <!-- Right Side: Login Form Column -->
      <section aria-label="Account sign in" class="col-12 col-lg-5 ew-login-col d-flex flex-column justify-content-between">
        <!-- Top Brand Header -->
        <header class="ew-narrow d-flex align-items-center justify-content-between">
          <a href="#" class="ew-brand d-inline-flex align-items-center gap-2">
            <span class="ew-brand-icon d-inline-flex align-items-center justify-content-center" aria-hidden="true">
              <span class="material-symbols-outlined icon-18">explore</span>
            </span>
            <span class="ew-brand-name">Ew Factor</span>
          </a>
          <span class="ew-mono">BaiCoders</span>
        </header>

        <!-- Centered Form Content -->
        <div class="ew-narrow my-auto py-4 d-flex flex-column gap-4">
          <div class="d-flex flex-column gap-2">
            <h1 class="ew-display mb-0">Sign in</h1>
            <p class="ew-lead mb-0">Enter username and password to access the locations of the legends.</p>
          </div>

          <form id="login-form" method="POST" class="d-flex flex-column gap-3" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

            <!-- Username Field -->
            <label class="d-flex flex-column gap-1 w-100">
              <span class="ew-label">Username</span>
              <div class="position-relative">
                <span class="material-symbols-outlined icon-18 ew-input-icon" aria-hidden="true">person</span>
                <input id="username-input" name="login" type="text" autocomplete="username" placeholder="Username" required class="form-control ew-input">
              </div>
              <span id="username-error" role="alert" class="d-none ew-field-error">Enter your username or email</span>
            </label>

            <!-- Password Field -->
            <label class="d-flex flex-column gap-1 w-100">
              <span class="ew-label">Password</span>
              <div class="position-relative">
                <span class="material-symbols-outlined icon-18 ew-input-icon" aria-hidden="true">lock</span>
                <input id="password-input" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required class="form-control ew-input has-toggle">
                <button id="toggle-password-btn" type="button" aria-label="Show password" aria-pressed="false" class="ew-toggle-btn">
                  <span id="toggle-password-icon" class="material-symbols-outlined icon-18" aria-hidden="true">visibility</span>
                </button>
              </div>
              <span id="password-error" role="alert" class="d-none ew-field-error">Enter your password</span>
            </label>

            <!-- Primary Submit Button -->
            <div class="pt-2">
              <button id="submit-btn" type="submit" class="btn btn-ew w-100 d-inline-flex align-items-center justify-content-center gap-2">
                <span>Login!</span>
              </button>
            </div>

            <!-- Social Sign-In -->
            <div class="ew-divider">or continue with</div>
            <a href="<?= BASE_URL ?>/auth/google-redirect.php"
              class="btn btn-google w-100 d-inline-flex align-items-center justify-content-center gap-2">
              <svg class="ew-google-icon" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
              </svg>
              <span>Sign in with Google</span>
            </a>

            <!-- Inline Status Feedback -->
            <?php if (isset($_GET['timeout'])): ?>
            <div role="status" class="alert ew-alert ew-alert-info d-flex align-items-center gap-2">
              <span class="material-symbols-outlined icon-18" aria-hidden="true">schedule</span>
              <span>Your session has expired due to inactivity. Please log in again.</span>
            </div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
            <div role="alert" class="alert ew-alert ew-alert-error d-flex align-items-center gap-2">
              <span class="material-symbols-outlined icon-18" aria-hidden="true">error</span>
              <span><?= htmlspecialchars($error) ?></span>
            </div>
            <?php endif; ?>
          </form>
        </div>

        <!-- Footer -->
        <footer class="ew-narrow ew-footer"></footer>
      </section>

    </div>
  </main>

  <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer"></div>

  <!-- map.js initializes this modal at startup. Guests see the sign-in prompt instead. -->
<div class="modal fade" id="ratingModal" tabindex="-1" aria-labelledby="ratingModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="ratingForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5" id="ratingModalTitle">Rate this restroom</h2>
                        <div class="small text-muted" id="ratingModalSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="ratingError" role="alert"></div>

                    <input type="hidden" id="ratingRoomId">

                    <label for="ewScore" class="form-label d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">How ew is it? <span class="text-muted fw-normal">(1 = fine, 10 = flee)</span></span>
                        <span><span class="badge text-bg-dark" id="ewScoreValue">5</span> / 10</span>
                    </label>
                    <input type="range" class="form-range" id="ewScore" min="1" max="10" step="1" value="5">
                    <div class="form-text mb-3" id="ewScoreHint"></div>

                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 fw-semibold">Practical checks</legend>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hasSoap">
                            <label class="form-check-label" for="hasSoap">Soap was present</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hasTissue">
                            <label class="form-check-label" for="hasTissue">Tissue was present</label>
                        </div>

                        <div class="row g-2 mt-2">
                            <div class="col-6">
                                <label class="form-label small" for="odorLevel">Odor</label>
                                <select class="form-select form-select-sm" id="odorLevel">
                                    <option value="">Not sure</option>
                                    <option value="1">1 — barely there</option>
                                    <option value="2">2 — noticeable</option>
                                    <option value="3">3 — unpleasant</option>
                                    <option value="4">4 — aggressive</option>
                                    <option value="5">5 — weaponized</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small" for="cleanlinessLevel">Cleanliness</label>
                                <select class="form-select form-select-sm" id="cleanlinessLevel">
                                    <option value="">Not sure</option>
                                    <option value="1">1 — spotless</option>
                                    <option value="2">2 — acceptable</option>
                                    <option value="3">3 — questionable</option>
                                    <option value="4">4 — regrettable</option>
                                    <option value="5">5 — biohazard</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <label for="ratingNote" class="form-label">
                        Sarcastic note
                        <span class="text-muted fw-normal">(optional)</span>
                    </label>
                    <textarea class="form-control" id="ratingNote" rows="3" maxlength="560" placeholder="Deadpan observations welcome. Slurs and abuse are not."></textarea>
                    <div class="form-text d-flex justify-content-between">
                        <span>Keep it sharp, not cruel.</span>
                        <span id="noteCount">0 / 560</span>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark" id="ratingSubmitBtn">Submit rating</button>
                </div>
            </form>
        </div>
    </div>
</div>

  <!-- Shown by map.js in read-only mode when a guest tries to rate a room. -->
  <div class="modal fade" id="signInPrompt" tabindex="-1" aria-labelledby="signInPromptTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title h5" id="signInPromptTitle">Sign in to rate</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="mb-0">Reviews and scores are visible to everyone. Sign in to rate a restroom and add your own note.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Not now</button>
          <a href="#login-form" class="btn btn-dark" id="signInPromptAction">Sign in to rate</a>
        </div>
      </div>
    </div>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
  <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" integrity="sha384-eXVCORTRlv4FUUgS/xmOyr66XBVraen8ATNLMESp92FKXLAMiKkerixTiBvXriZr" crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
  <script>
    window.EW_CONFIG = {
      apiBase: <?= json_encode(BASE_URL . '/app/api', JSON_UNESCAPED_SLASHES) ?>,
      appBase: <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>,
      readOnly: true
    };
  </script>
  <script src="<?= BASE_URL ?>/assets/js/map.js"></script>

  <script>
    (function () {
      var signInPrompt = document.getElementById('signInPrompt');
      var signInAction = document.getElementById('signInPromptAction');

      if (signInPrompt && signInAction) {
        signInAction.addEventListener('click', function () {
          bootstrap.Modal.getOrCreateInstance(signInPrompt).hide();

          window.setTimeout(function () {
            var username = document.getElementById('username-input');

            if (username) {
              username.focus({ preventScroll: true });
            }
          }, 300);
        });
      }
    })();
  </script>

  <script>
    (function () {
      // Password visibility toggle
      var passwordInput = document.getElementById('password-input');
      var togglePasswordBtn = document.getElementById('toggle-password-btn');
      var togglePasswordIcon = document.getElementById('toggle-password-icon');

      if (togglePasswordBtn && passwordInput) {
        togglePasswordBtn.addEventListener('click', function () {
          var isPassword = passwordInput.type === 'password';
          passwordInput.type = isPassword ? 'text' : 'password';
          togglePasswordBtn.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
          togglePasswordBtn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
          togglePasswordIcon.textContent = isPassword ? 'visibility_off' : 'visibility';
        });
      }

      // Form validation
      var form = document.getElementById('login-form');
      var usernameInput = document.getElementById('username-input');
      var usernameError = document.getElementById('username-error');
      var passwordError = document.getElementById('password-error');

      if (form) {
        form.addEventListener('submit', function (e) {
          var valid = true;

          if (!usernameInput.value.trim()) {
            usernameError.classList.remove('d-none');
            usernameInput.setAttribute('aria-invalid', 'true');
            valid = false;
          } else {
            usernameError.classList.add('d-none');
            usernameInput.removeAttribute('aria-invalid');
          }

          if (!passwordInput.value.trim()) {
            passwordError.classList.remove('d-none');
            passwordInput.setAttribute('aria-invalid', 'true');
            valid = false;
          } else {
            passwordError.classList.add('d-none');
            passwordInput.removeAttribute('aria-invalid');
          }

          if (!valid) {
            e.preventDefault();   // only stop the submit when a field is empty
          }
        });
      }
    })();
  </script>
  <?php if (($_GET['error'] ?? '') === 'oauth'): ?>
        <p style="color:red;">Google sign-in failed. Please try again.</p>
    <?php endif; ?>
</body>
</html>