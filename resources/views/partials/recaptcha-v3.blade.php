@php
    $recaptchaSiteKey = (string) config('services.recaptcha.site_key', '');
    $recaptchaEnabled = app(\App\Services\Security\RecaptchaService::class)->isEnabled();
@endphp
@if ($recaptchaEnabled && $recaptchaSiteKey !== '')
    <style>
        /* Google permits hiding the badge when displaying the required Privacy/Terms notice text. */
        .grecaptcha-badge {
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }
    </style>
    <script>
        (function () {
            if (window.nbRecaptcha && window.nbRecaptcha.__initialized) return;

            const siteKey = @json($recaptchaSiteKey);
            const scriptUrl = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
            let scriptLoadPromise = null;

            function loadRecaptchaScript() {
                if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.ready === 'function') {
                    return Promise.resolve(window.grecaptcha);
                }
                if (scriptLoadPromise) {
                    return scriptLoadPromise;
                }

                scriptLoadPromise = new Promise((resolve, reject) => {
                    const existing = document.querySelector('script[data-nb-recaptcha-loader="1"]');
                    const waitReady = () => {
                        const started = Date.now();
                        const timer = setInterval(() => {
                            if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.ready === 'function') {
                                clearInterval(timer);
                                resolve(window.grecaptcha);
                            } else if (Date.now() - started >= 8000) {
                                clearInterval(timer);
                                scriptLoadPromise = null;
                                reject(new Error('reCAPTCHA failed to initialize.'));
                            }
                        }, 50);
                    };

                    if (existing) {
                        waitReady();
                        return;
                    }

                    const script = document.createElement('script');
                    script.src = scriptUrl;
                    script.async = true;
                    script.defer = true;
                    script.dataset.nbRecaptchaLoader = '1';
                    script.onload = waitReady;
                    script.onerror = () => {
                        scriptLoadPromise = null;
                        reject(new Error('reCAPTCHA failed to load.'));
                    };
                    document.head.appendChild(script);
                });

                return scriptLoadPromise;
            }

            window.nbRecaptcha = {
                __initialized: true,
                enabled: true,
                siteKey,
                preload() {
                    loadRecaptchaScript().catch(() => {});
                },
                async getToken(action) {
                    const grecaptcha = await loadRecaptchaScript();
                    return new Promise((resolve, reject) => {
                        grecaptcha.ready(() => {
                            grecaptcha.execute(siteKey, { action }).then(resolve).catch(reject);
                        });
                    });
                },
                attachTokenInput(form, token) {
                    let input = form.querySelector('input[name="recaptcha_token"]');
                    if (!input) {
                        input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'recaptcha_token';
                        form.appendChild(input);
                    }
                    input.value = token;
                }
            };

            // Lazy-load reCAPTCHA only when the visitor interacts with a protected form.
            function maybePreloadForEvent(event) {
                const target = event.target;
                if (target instanceof Element && target.closest('form[data-recaptcha-action], #loginModal')) {
                    window.nbRecaptcha.preload();
                }
            }
            document.addEventListener('focusin', maybePreloadForEvent, { passive: true });
            document.addEventListener('pointerdown', maybePreloadForEvent, { passive: true });

            document.addEventListener('submit', async function (event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement)) return;

                const action = form.getAttribute('data-recaptcha-action');
                if (!action || form.getAttribute('data-recaptcha-ajax') === '1' || form.dataset.recaptchaSubmitted === '1') {
                    return;
                }

                event.preventDefault();
                const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const token = await window.nbRecaptcha.getToken(action);
                    window.nbRecaptcha.attachTokenInput(form, token);
                    form.dataset.recaptchaSubmitted = '1';
                    form.submit();
                } catch (err) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (typeof window.nbToast === 'function') {
                        window.nbToast('Security verification failed. Please refresh and try again.', 'error');
                    } else {
                        alert('Security verification failed. Please refresh and try again.');
                    }
                }
            });
        })();
    </script>
@endif
