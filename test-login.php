<!DOCTYPE html><html lang="en"><head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EwFactorrrr!</title>
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script id="tailwind-config">/** @type {import('tailwindcss').Config} */
globalThis.tailwind = globalThis.tailwind || {};
globalThis.tailwind.config = {
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        'accent': '#D97706',
        'light-primary': '#004526',
        'light-on-primary': '#FFFFFF',
        'light-primary-container': '#1B5E3A',
        'light-on-primary-container': '#92D5A8',
        'light-secondary': '#4B6452',
        'light-on-secondary': '#FFFFFF',
        'light-secondary-container': '#CBE7D0',
        'light-on-secondary-container': '#506856',
        'light-tertiary': '#662731',
        'light-on-tertiary': '#FFFFFF',
        'light-tertiary-container': '#823D47',
        'light-on-tertiary-container': '#FFB2BA',
        'light-error': '#BA1A1A',
        'light-on-error': '#FFFFFF',
        'light-error-container': '#FFDAD6',
        'light-on-error-container': '#93000A',
        'light-background': '#F8FAF4',
        'light-on-background': '#191C19',
        'light-surface': '#F8FAF4',
        'light-surface-dim': '#D8DBD5',
        'light-surface-bright': '#F8FAF4',
        'light-surface-container-lowest': '#FFFFFF',
        'light-surface-container-low': '#F2F4EF',
        'light-surface-container': '#ECEFE9',
        'light-surface-container-high': '#E6E9E3',
        'light-surface-container-highest': '#E1E3DE',
        'light-on-surface': '#191C19',
        'light-surface-variant': '#DCE5DB',
        'light-on-surface-variant': '#404942',
        'light-outline': '#707971',
        'light-outline-variant': '#C0C9BF',
        'light-inverse-surface': '#2E312E',
        'light-inverse-on-surface': '#EFF2EC',
        'light-inverse-primary': '#92D5A8',
        'dark-primary': '#92D5A8',
        'dark-on-primary': '#00391E',
        'dark-primary-container': '#1B5E3A',
        'dark-on-primary-container': '#92D5A8',
        'dark-secondary': '#B2CDB7',
        'dark-on-secondary': '#1E3526',
        'dark-secondary-container': '#344C3B',
        'dark-on-secondary-container': '#A1BCA6',
        'dark-tertiary': '#FFB2BA',
        'dark-on-tertiary': '#571C26',
        'dark-tertiary-container': '#823D47',
        'dark-on-tertiary-container': '#FFB2BA',
        'dark-error': '#FFB4AB',
        'dark-on-error': '#690005',
        'dark-error-container': '#93000A',
        'dark-on-error-container': '#FFDAD6',
        'dark-background': '#111411',
        'dark-on-background': '#E1E3DE',
        'dark-surface': '#111411',
        'dark-surface-dim': '#111411',
        'dark-surface-bright': '#363A36',
        'dark-surface-container-lowest': '#0B0F0C',
        'dark-surface-container-low': '#191C19',
        'dark-surface-container': '#1D201D',
        'dark-surface-container-high': '#272B27',
        'dark-surface-container-highest': '#323632',
        'dark-on-surface': '#E1E3DE',
        'dark-surface-variant': '#404942',
        'dark-on-surface-variant': '#C0C9BF',
        'dark-outline': '#8A938A',
        'dark-outline-variant': '#404942',
        'dark-inverse-surface': '#E1E3DE',
        'dark-inverse-on-surface': '#2E312E',
        'dark-inverse-primary': '#296A45',
      },
      borderRadius: {
        'sm': '4px',
        'DEFAULT': '6px',
        'md': '12px',
        'lg': '16px',
        'xl': '24px',
        'full': '9999px',
      },
      spacing: {
        'gutter-xs': '4px',
        'gutter-sm': '8px',
        'gutter-md': '16px',
        'gutter-lg': '24px',
        'gutter-xl': '32px',
        'section': '48px',
        'page-margin': '24px',
      },
      fontFamily: {
        'display': ['"Outfit"', 'sans-serif'],
        'headline': ['"Outfit"', 'sans-serif'],
        'title': ['"Instrument Sans"', 'sans-serif'],
        'body': ['"Instrument Sans"', 'sans-serif'],
        'label': ['"Instrument Sans"', 'sans-serif'],
        'mono': ['"Source Code Pro"', 'monospace'],
      },
      fontSize: {
        'display-lg': ['40px', { lineHeight: '46px', letterSpacing: '-0.5px', fontWeight: '600' }],
        'display-lg-mobile': ['30px', { lineHeight: '36px', letterSpacing: '-0.25px', fontWeight: '600' }],
        'headline-lg': ['28px', { lineHeight: '34px', letterSpacing: '-0.25px', fontWeight: '600' }],
        'headline-md': ['22px', { lineHeight: '28px', letterSpacing: '-0.15px', fontWeight: '600' }],
        'title-md': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
        'body-lg': ['16px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '400' }],
        'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
        'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0.1px', fontWeight: '600' }],
        'label-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
        'mono-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
      },
      transitionDuration: {
        'state-change': '120ms',
        'surface-enter': '240ms',
      },
      transitionDelay: {
        'state-change': '0ms',
        'surface-enter': '0ms',
      },
      transitionTimingFunction: {
        'state-change': 'ease-out',
        'surface-enter': 'cubic-bezier(0.2, 0, 0, 1)',
      },
    },
  },
};
if (typeof module !== 'undefined') module.exports = globalThis.tailwind.config;
</script>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600&amp;family=Outfit:wght@500;600;700&amp;family=Source+Code+Pro:wght@500&amp;display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block" rel="stylesheet">
  <style>.material-symbols-outlined, .material-symbols-rounded, .material-symbols-sharp, .material-icons { display: inline-block; width: 1em; height: 1em; line-height: 1 !important; box-sizing: content-box; overflow: hidden; white-space: nowrap; direction: ltr; vertical-align: middle; }</style>
</head>
<body class="bg-light-surface text-light-on-surface font-body antialiased">

  <main class="min-h-[1024px] grid grid-cols-1 lg:grid-cols-12" data-stitch-vh="min-h-[1024px]===min-h-screen">

    <!-- Left Side: Framed Cartographic Map -->
    <section aria-label="Interactive regional map preview" class="lg:col-span-7 p-gutter-md lg:p-gutter-lg flex flex-col">
      <div class="relative flex-1 min-h-[380px] lg:min-h-full rounded-md border border-light-outline-variant bg-light-surface-container-low overflow-hidden">
        <!-- Map Layer -->
        <img id="map-canvas" src="https://lh3.googleusercontent.com/aida/ALJJyrDQ0K-o6ZCsmd6kkTI0gDDe2GtKlPk3s2zZKJTp55wm0hSGMRfznZjknXavaTQolCVi5lR2YNY9PtIeuj_4MYETbb8_8Qrdvus9F8UHiWPbUKiHj236xqx2YD7ojLvhOjWxteKaUxPIipMweWmI0_N0eHL0NqwZ1tsXlEWxQMPfh7D16tAwqBckrvpwBUhcgJb-qC_gpZ1cPOTIDGofUNkBxSUvgolBtcTc_cLP-XCIFvZObmBE2WSUd1Y" alt="Regional cartographic map showing harbor basin, river contours, and urban street grid" class="absolute inset-0 w-full h-full object-cover transition-transform duration-surface-enter ease-surface-enter origin-center" style="transform: scale(1);">

        <!-- Top-Left: Active Sector Badge -->
        <div class="absolute top-gutter-md left-gutter-md z-10 flex items-center gap-gutter-sm">
          <span data-component-id="badge-numeric" data-component-type="badge" data-component-variant="numeric" role="status" class="inline-flex items-center gap-gutter-sm px-3 py-1.5 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface">
            <span data-component-id="badge-dot" data-component-type="badge" data-component-variant="dot" aria-hidden="true" class="inline-block w-2 h-2 rounded-full bg-light-primary"></span>
            <span data-design-text-token="label-sm" class="font-label text-label-sm">Sector 04 · Harbor Basin</span>
          </span>
        </div>

        <!-- Map Survey Pin Marker -->
        <div class="absolute top-[47%] left-[53%] -translate-x-1/2 -translate-y-1/2 z-10 flex flex-col items-center gap-gutter-xs pointer-events-none">
          <div class="px-2.5 py-1 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface whitespace-nowrap">
            <span data-design-text-token="mono-sm" class="font-mono text-mono-sm tabular-nums">Parcel #418-B</span>
          </div>
          <div class="w-5 h-5 rounded-full bg-light-surface-container-lowest border-2 border-light-primary flex items-center justify-center">
            <span class="w-2.5 h-2.5 rounded-full bg-accent"></span>
          </div>
        </div>

        <!-- Bottom-Left: Coordinate & Scale Readout -->
        <div class="absolute bottom-gutter-md left-gutter-md z-10 flex flex-wrap items-center gap-gutter-sm">
          <div class="inline-flex items-center gap-gutter-md px-3 py-1.5 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface">
            <span id="coord-readout" data-design-text-token="mono-sm" class="font-mono text-mono-sm tabular-nums">37.7749° N, 122.4194° W</span>
            <span class="h-3.5 w-px bg-light-outline-variant" aria-hidden="true"></span>
            <div class="flex items-center gap-gutter-xs">
              <span class="w-8 h-0.5 bg-light-on-surface block" aria-hidden="true"></span>
              <span id="scale-readout" data-design-text-token="mono-sm" class="font-mono text-mono-sm tabular-nums text-light-on-surface-variant">2 km</span>
            </div>
          </div>
        </div>

        <!-- Bottom-Right: Map Zoom & Recenter Controls -->
        <div class="absolute bottom-gutter-md right-gutter-md z-10 flex flex-col gap-gutter-xs" role="group" aria-label="Map zoom controls">
          <!-- COMPONENT: button-icon -->
          <button id="zoom-in-btn" data-component-id="button-icon" data-component-type="button" data-component-variant="icon" type="button" aria-label="Zoom in" class="inline-flex items-center justify-center w-9 h-9 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface transition-colors duration-state-change ease-state-change hover:bg-light-surface-container focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">add</span>
          </button>

          <!-- COMPONENT: button-icon -->
          <button id="zoom-out-btn" data-component-id="button-icon" data-component-type="button" data-component-variant="icon" type="button" aria-label="Zoom out" class="inline-flex items-center justify-center w-9 h-9 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface transition-colors duration-state-change ease-state-change hover:bg-light-surface-container focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">remove</span>
          </button>

          <!-- COMPONENT: button-icon -->
          <button id="recenter-btn" data-component-id="button-icon" data-component-type="button" data-component-variant="icon" type="button" aria-label="Reset map zoom" class="inline-flex items-center justify-center w-9 h-9 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface transition-colors duration-state-change ease-state-change hover:bg-light-surface-container focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">my_location</span>
          </button>
        </div>
      </div>
    </section>

    <!-- Right Side: Login Form Column -->
    <section aria-label="Account sign in" class="lg:col-span-5 flex flex-col justify-between px-gutter-lg py-gutter-xl lg:px-section lg:py-section bg-light-surface">
      <!-- Top Brand Header -->
      <header class="w-full max-w-md mx-auto flex items-center justify-between">
        <a href="#" class="inline-flex items-center gap-gutter-sm text-light-on-surface focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary rounded-sm">
          <span class="inline-flex items-center justify-center w-8 h-8 rounded bg-light-primary text-light-on-primary" aria-hidden="true">
            <span class="material-symbols-outlined text-[18px]">explore</span>
          </span>
          <span data-design-text-token="title-md" class="font-headline text-title-md text-light-on-surface tracking-tight">Ew Factor</span>
        </a>
        <span data-design-text-token="mono-sm" class="font-mono text-mono-sm text-light-on-surface-variant">BaiCoders</span>
      </header>

      <!-- Centered Form Content -->
      <div class="w-full max-w-md mx-auto my-auto py-gutter-xl flex flex-col gap-gutter-lg">
        <div class="flex flex-col gap-gutter-sm">
          <!-- COMPONENT: typography-display -->
          <h1 data-component-id="typography-display" data-component-type="typography" data-component-variant="display" data-design-text-token="display-lg" class="font-display text-display-lg-mobile lg:text-display-lg text-light-on-surface text-balance">Sign in</h1>

          <!-- COMPONENT: typography-body -->
          <p data-component-id="typography-body" data-component-type="typography" data-component-variant="body" data-design-text-token="body-md" class="font-body text-body-md text-light-on-surface-variant text-pretty">Enter username and password to access the locations of the legends.</p>
        </div>

        <form id="login-form" class="flex flex-col gap-gutter-md" novalidate>
          <!-- Username Field -->
          <!-- COMPONENT: input-field-icon -->
          <label data-component-id="input-field-icon" data-component-type="input-field" data-component-variant="with-icon" class="flex flex-col gap-gutter-xs w-full">
            <span data-design-text-token="label-sm" class="font-label text-label-sm text-light-on-surface">Username</span>
            <div class="relative flex items-center">
              <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant absolute left-3 pointer-events-none" aria-hidden="true">person</span>
              <input id="username-input" name="username" type="text" autocomplete="username" placeholder="Username" required class="w-full pl-10 pr-3.5 py-2.5 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface font-body text-body-md placeholder:text-light-on-surface-variant/60 transition-colors duration-state-change ease-state-change focus:border-light-primary focus:ring-1 focus:ring-light-primary focus:outline-none">
            </div>
          </label>

          <!-- Password Field -->
          <!-- COMPONENT: input-field-icon -->
          <label data-component-id="input-field-icon" data-component-type="input-field" data-component-variant="with-icon" class="flex flex-col gap-gutter-xs w-full">
            <span data-design-text-token="label-sm" class="font-label text-label-sm text-light-on-surface">Password</span>
            <div class="relative flex items-center">
              <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant absolute left-3 pointer-events-none" aria-hidden="true">lock</span>
              <input id="password-input" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required class="w-full pl-10 pr-10 py-2.5 rounded bg-light-surface-container-lowest border border-light-outline-variant text-light-on-surface font-body text-body-md placeholder:text-light-on-surface-variant/60 transition-colors duration-state-change ease-state-change focus:border-light-primary focus:ring-1 focus:ring-light-primary focus:outline-none">
              <button id="toggle-password-btn" type="button" aria-label="Show password" aria-pressed="false" class="absolute right-2.5 inline-flex items-center justify-center w-7 h-7 rounded-sm text-light-on-surface-variant hover:text-light-on-surface focus-visible:outline focus-visible:outline-2 focus-visible:outline-light-primary">
                <span id="toggle-password-icon" class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility</span>
              </button>
            </div>
            <span id="password-error" role="alert" data-design-text-token="label-sm" class="hidden font-label text-label-sm text-light-error">Enter your password</span>
          </label>

          <!-- Utility Row -->
          <div class="flex items-center justify-between gap-gutter-md pt-gutter-xs">
            <label class="inline-flex items-center gap-gutter-sm cursor-pointer">
            </label>
            <a href="#" data-design-text-token="label-sm" class="font-label text-label-sm text-light-primary hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary rounded-sm">Forgot password?</a>
          </div>

          <!-- Primary Submit Button -->
          <div class="pt-gutter-sm">
            <!-- COMPONENT: button-primary -->
            <button id="submit-btn" data-component-id="button-primary" data-component-type="button" data-component-variant="primary" type="submit" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-lg py-3 rounded bg-light-primary text-light-on-primary font-label text-label-lg transition-colors duration-state-change ease-state-change hover:bg-light-primary-container focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-light-primary">
              <span data-design-text-token="label-lg">Login!</span>
            </button>
          </div>

          <!-- Inline Status Feedback -->
          <div id="form-status" role="status" class="hidden p-3 rounded bg-light-secondary-container text-light-on-secondary-container flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">check_circle</span>
          </div>
        </form>
      </div>

      <!-- Footer -->
      <footer class="w-full max-w-md mx-auto pt-gutter-md border-t border-light-outline-variant flex items-center justify-between gap-gutter-md"></footer>
    </section>

  </main>

  <script>
    (function () {
      // Map zoom controls
      var mapCanvas = document.getElementById('map-canvas');
      var scaleReadout = document.getElementById('scale-readout');
      var zoomInBtn = document.getElementById('zoom-in-btn');
      var zoomOutBtn = document.getElementById('zoom-out-btn');
      var recenterBtn = document.getElementById('recenter-btn');

      var zoomLevels = [
        { scale: 1, label: '2 km' },
        { scale: 1.18, label: '1 km' },
        { scale: 1.38, label: '500 m' }
      ];
      var zoomIndex = 0;

      function applyZoom() {
        var current = zoomLevels[zoomIndex];
        mapCanvas.style.transform = 'scale(' + current.scale + ')';
        scaleReadout.textContent = current.label;
      }

      if (zoomInBtn) {
        zoomInBtn.addEventListener('click', function () {
          if (zoomIndex < zoomLevels.length - 1) {
            zoomIndex += 1;
            applyZoom();
          }
        });
      }
      if (zoomOutBtn) {
        zoomOutBtn.addEventListener('click', function () {
          if (zoomIndex > 0) {
            zoomIndex -= 1;
            applyZoom();
          }
        });
      }
      if (recenterBtn) {
        recenterBtn.addEventListener('click', function () {
          zoomIndex = 0;
          applyZoom();
        });
      }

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
      var formStatus = document.getElementById('form-status');

      if (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          var valid = true;

          if (!usernameInput.value.trim()) {
            usernameError.classList.remove('hidden');
            usernameInput.setAttribute('aria-invalid', 'true');
            valid = false;
          } else {
            usernameError.classList.add('hidden');
            usernameInput.removeAttribute('aria-invalid');
          }

          if (!passwordInput.value.trim()) {
            passwordError.classList.remove('hidden');
            passwordInput.setAttribute('aria-invalid', 'true');
            valid = false;
          } else {
            passwordError.classList.add('hidden');
            passwordInput.removeAttribute('aria-invalid');
          }

          if (valid) {
            formStatus.classList.remove('hidden');
          } else {
            formStatus.classList.add('hidden');
          }
        });
      }
    })();
  </script>


</body></html>