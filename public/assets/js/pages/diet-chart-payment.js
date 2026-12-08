document.addEventListener('DOMContentLoaded', function () {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('success') === 'true') {
        document.getElementById('resultState')?.style && (document.getElementById('resultState').style.display = 'block');
        document.getElementById('lockBanner')?.style && (document.getElementById('lockBanner').style.display = 'none');
        document.getElementById('successBanner')?.style && (document.getElementById('successBanner').style.display = 'block');
        document.getElementById('panel3')?.classList.remove('active');
        document.getElementById('diet-chart')?.scrollIntoView({ behavior: 'smooth' });
        window.history.replaceState({}, document.title, window.location.pathname);
    }

    // Billing toggle logic
    const billingBtns = document.querySelectorAll('.billing-btn');
    billingBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            // Update active state
            billingBtns.forEach(b => {
                b.classList.remove('active');
                b.style.background = 'transparent';
                b.style.color = '#666';
                b.style.boxShadow = 'none';
            });
            this.classList.add('active');
            this.style.background = '#fff';
            this.style.color = 'var(--primary)';
            this.style.boxShadow = '0 2px 8px rgba(0,0,0,0.1)';

            const cycle = this.dataset.cycle;

            // Update prices
            document.querySelectorAll('.plan-price').forEach(priceEl => {
                const newPrice = priceEl.dataset[cycle];
                if (newPrice !== undefined && newPrice !== "") {
                    // Format number with commas
                    const formatted = parseFloat(newPrice).toLocaleString('en-IN');
                    priceEl.innerText = '₹' + formatted;
                } else {
                    priceEl.innerText = 'N/A';
                }
            });
            
            // Update periods
            document.querySelectorAll('.plan-period').forEach(periodEl => {
                if (cycle === 'monthly') periodEl.innerText = 'per month';
                if (cycle === 'quarterly') periodEl.innerText = 'every 3 months';
                if (cycle === 'annually') periodEl.innerText = 'per year';
            });
        });
    });
});

window.startDietCheckout = async function (planSlug, btn, childId = null, selectedCycle = null) {
    const originalText = btn.innerText;
    btn.innerText = 'Processing...';
    btn.disabled = true;

    const gatewayEl = document.querySelector('input[name="diet_gateway"]:checked');
    const gateway = gatewayEl ? gatewayEl.value : (window.nutribuddyConfig.defaultPaymentGateway || 'razorpay');
    
    const activeCycleBtn = document.querySelector('.billing-btn.active');
    const cycle = selectedCycle || (activeCycleBtn ? activeCycleBtn.dataset.cycle : 'monthly');

    try {
        const consentEl = document.getElementById('homeDietParentalConsent') || document.getElementById('qzParentalConsent');
        const consentFields = (consentEl && consentEl.checked)
            ? { consent_form_rendered: 1, parental_consent: 1, consent_version: consentEl.dataset.consentVersion || '1.0' }
            : {};

        // 1. Create Order
        const createResponse = await fetch(window.nutribuddyConfig.paymentCreateRoute, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': window.nutribuddyConfig.csrfToken
            },
            body: JSON.stringify({ plan_slug: planSlug, gateway: gateway, cycle: cycle, ...(childId ? { child_id: childId } : {}), ...consentFields })
        });

        const createData = await createResponse.json();

        const showPayModal = (msg, type = 'error', title = '') => {
            if (typeof nbAlert === 'function') {
                nbAlert(msg, { type, title: title || (type === 'success' ? 'Success' : 'Payment Notice') });
            } else if (typeof nbToast === 'function') {
                nbToast(msg, type);
            }
        };

        if (!createResponse.ok || !createData.success) {
            showPayModal(createData.message || 'Failed to initialize payment.', 'error', 'Payment Failed');
            btn.innerText = originalText;
            btn.disabled = false;
            return;
        }

        if (createData.gateway === 'free') {
            showPayModal('Free plan activated successfully!', 'success', 'Plan Activated');
            if (childId && window.nutribuddyConfig.mealPlanRoute) {
                window.location.href = `${window.nutribuddyConfig.mealPlanRoute}?child_id=${encodeURIComponent(childId)}`;
                return;
            }
            document.getElementById('lockBanner')?.style && (document.getElementById('lockBanner').style.display = 'none');
            document.getElementById('successBanner')?.style && (document.getElementById('successBanner').style.display = 'block');
            btn.innerText = originalText;
            btn.disabled = false;
            return;
        }

        if (gateway === 'cashfree') {
            // Cashfree Checkout (Subscriptions or Orders)
            btn.innerText = 'Opening Cashfree...';
            try {
                const cashfree = Cashfree({
                    mode: createData.mode || window.nutribuddyConfig.cashfreeEnv || 'sandbox'
                });

                const sessionId = createData.subscription_session_id || createData.subs_session_id || createData.subsSessionId || createData.payment_session_id;

                if (createData.subscription_session_id || createData.subs_session_id || createData.subsSessionId) {
                    cashfree.subscriptionsCheckout({
                        subsSessionId: sessionId,
                        subscriptionSessionId: sessionId,
                        redirectTarget: '_self'
                    }).then(function (result) {
                        if (result && result.error) {
                            showPayModal(result.error.message || 'Payment initiation failed.', 'error', 'Payment Failed');
                            btn.innerText = originalText;
                            btn.disabled = false;
                        }
                    }).catch(function (err) {
                        console.error('Subscription checkout error:', err);
                        showPayModal('Checkout error: ' + (err.message || err), 'error', 'Checkout Error');
                        btn.innerText = originalText;
                        btn.disabled = false;
                    });
                } else {
                    cashfree.checkout({
                        paymentSessionId: createData.payment_session_id,
                        redirectTarget: '_self'
                    });
                }
            } catch (err) {
                console.error('Cashfree init error:', err);
                showPayModal('Unable to open payment gateway: ' + (err.message || err), 'error', 'Gateway Error');
                btn.innerText = originalText;
                btn.disabled = false;
            }

        } else {
            // Razorpay Checkout
            const options = {
                key: window.nutribuddyConfig.razorpayKey,
                amount: createData.amount,
                currency: createData.currency,
                name: 'NutriBuddy Diet Plan',
                description: 'Subscription for ' + planSlug,
                order_id: createData.razorpay_order_id,
                handler: async function (response) {
                    btn.innerText = 'Verifying...';

                    const verifyResponse = await fetch(window.nutribuddyConfig.paymentVerifyRoute, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': window.nutribuddyConfig.csrfToken
                        },
                        body: JSON.stringify({
                            subscription_id: createData.subscription_id,
                            razorpay_order_id: response.razorpay_order_id,
                            razorpay_payment_id: response.razorpay_payment_id,
                            razorpay_signature: response.razorpay_signature
                        })
                    });

                    const verifyData = await verifyResponse.json();

                    if (verifyResponse.ok && verifyData.success) {
                        showPayModal('Payment successful! Your subscription is active.', 'success', 'Subscription Active');
                        if (childId && window.nutribuddyConfig.mealPlanRoute) {
                            window.location.href = `${window.nutribuddyConfig.mealPlanRoute}?child_id=${encodeURIComponent(childId)}`;
                            return;
                        }
                        document.getElementById('lockBanner')?.style && (document.getElementById('lockBanner').style.display = 'none');
                        document.getElementById('successBanner')?.style && (document.getElementById('successBanner').style.display = 'block');
                    } else {
                        showPayModal('Payment verification failed: ' + (verifyData.message || 'Unknown error'), 'error', 'Verification Failed');
                    }

                    btn.innerText = originalText;
                    btn.disabled = false;
                },
                modal: {
                    ondismiss: function () {
                        btn.innerText = originalText;
                        btn.disabled = false;
                    }
                },
                theme: {
                    color: '#654da8'
                }
            };

            const rzp = new Razorpay(options);
            rzp.on('payment.failed', function (response) {
                showPayModal('Payment failed: ' + response.error.description, 'error', 'Payment Failed');
                btn.innerText = originalText;
                btn.disabled = false;
            });
            rzp.open();
        }

    } catch (err) {
        console.error(err);
        if (typeof nbAlert === 'function') {
            nbAlert('An error occurred while starting checkout.', { type: 'error', title: 'Checkout Error' });
        } else if (typeof nbToast === 'function') {
            nbToast('An error occurred while starting checkout.', 'error');
        }
        btn.disabled = false;
    }
}

window.websiteSelectedChildTarget = null;

document.addEventListener('DOMContentLoaded', function () {
    const grid = document.getElementById('sitePlansGrid');
    if (grid && grid.dataset.initialChildTarget) {
        window.websiteSelectedChildTarget = grid.dataset.initialChildTarget;
    }
});

window.selectWebsiteChildTarget = function (btn) {
    document.querySelectorAll('.site-child-pill').forEach(p => {
        p.classList.remove('active');
        p.style.background = '#fff';
        if (!p.classList.contains('is-new')) {
            p.style.borderColor = '#dbe3ec';
            p.style.color = '#334155';
        }
    });

    if (btn) {
        btn.classList.add('active');
        btn.style.background = '#f3effc';
        btn.style.borderColor = '#654da8';
        btn.style.color = '#4c358f';
    }

    window.websiteSelectedChildTarget = btn?.dataset.childTarget || 'new';
    const activeSlug = (btn?.dataset.activeSlug || '').toLowerCase();
    const activeRank = parseInt(btn?.dataset.activeRank || '0', 10) || 0;
    const activeName = btn?.dataset.activeName || '';

    document.querySelectorAll('#sitePlansGrid .plan-card[data-plan-slug]').forEach(card => {
        const slug = (card.dataset.planSlug || '').toLowerCase();
        const name = card.dataset.planName || slug;
        const rank = parseInt(card.dataset.planRank || '0', 10) || 0;
        const cta = card.querySelector('[data-site-plan-cta]');
        if (!cta) return;

        const isCurrent = activeSlug !== '' && activeSlug === slug;
        const isIncluded = !isCurrent && activeRank > 0 && rank > 0 && rank <= activeRank;

        if (isCurrent) {
            cta.disabled = true;
            cta.style.opacity = '0.6';
            cta.style.cursor = 'not-allowed';
            cta.removeAttribute('onclick');
            cta.textContent = '✓ Active Plan';
        } else if (isIncluded) {
            cta.disabled = true;
            cta.style.opacity = '0.6';
            cta.style.cursor = 'not-allowed';
            cta.removeAttribute('onclick');
            cta.textContent = '✓ Included in ' + (activeName || 'Current Plan');
        } else {
            cta.disabled = false;
            cta.style.opacity = '';
            cta.style.cursor = '';
            cta.onclick = () => window.startQuestionnaire(card.dataset.planSlug);
            cta.textContent = (activeRank > 0 ? 'Upgrade to ' : 'Start ') + name;
        }
    });
};

window.startQuestionnaire = function(planSlug) {
    const activeCycleBtn = document.querySelector('.billing-btn.active');
    const cycle = activeCycleBtn ? activeCycleBtn.dataset.cycle : 'monthly';
    let raw = `plan=${planSlug}&cycle=${cycle}`;
    const targetChild = window.websiteSelectedChildTarget || document.getElementById('sitePlansGrid')?.dataset.initialChildTarget;
    if (targetChild === 'new') {
        raw += '&new_child=1';
    } else if (targetChild) {
        raw += `&child_id=${encodeURIComponent(targetChild)}`;
    }
    const payload = btoa(raw);
    const targetUrl = `/nutrition/questionnaire?payload=${encodeURIComponent(payload)}`;

    const go = () => {
        if (window.nutribuddyConfig && window.nutribuddyConfig.isLoggedIn === false && typeof window.openLoginModal === 'function') {
            const titleEl = document.getElementById('loginModalTitle');
            const subEl = document.getElementById('loginModalSub');
            if (titleEl) titleEl.textContent = 'Account Required';
            if (subEl) subEl.textContent = 'Please log in or sign up before filling out the diet chart form.';
            window.openLoginModal(function () {
                window.nutribuddyConfig.isLoggedIn = true;
                window.location.href = targetUrl;
            }, { googleRedirect: window.location.origin + targetUrl });
            return;
        }

        window.location.href = targetUrl;
    };

    const grid = document.getElementById('sitePlansGrid');
    const activePill = document.querySelector('.site-child-pill.active');
    const activeRank = parseInt(activePill?.dataset.activeRank ?? grid?.dataset.initialActiveRank ?? '0', 10) || 0;
    const activeSlug = (activePill?.dataset.activeSlug ?? grid?.dataset.initialActiveSlug ?? '').toLowerCase();
    const activeName = activePill?.dataset.activeName ?? grid?.dataset.initialActiveName ?? '';

    if (targetChild && targetChild !== 'new' && activeRank > 0 && activeSlug !== 'basic') {
        const card = document.querySelector(`#sitePlansGrid .plan-card[data-plan-slug="${planSlug}"]`);
        const newPlanName = card?.dataset.planName || planSlug;
        const curPlanName = activeName || 'Current Plan';
        const msg = `Upgrading from ${curPlanName} to ${newPlanName} will immediately cancel your existing ${curPlanName} subscription and AutoPay once the new payment succeeds (no refund or carry-over for remaining days). Continue?`;

        if (typeof nbConfirm === 'function') {
            nbConfirm(msg, go, {
                title: 'Confirm Plan Upgrade',
                tone: 'primary',
                okText: 'Continue to Upgrade',
            });
        } else if (window.confirm(msg)) {
            go();
        }
        return;
    }

    go();
}
