/**
 * AURUM Fine Jewellery — Stripe.js v3 Split Elements Checkout & Cart Sync Engine
 *
 * - Single-mount Stripe Elements (cardNumber, cardExpiry, cardCvc) with zero remount bugs
 * - Automatic card brand detection & inline real-time validation
 * - Authoritative backend Cart-to-PaymentIntent sync (never trusts client totals)
 * - 3D Secure (SCA) handling, idempotent finalization, double-charge prevention
 * - Graceful Stripe error recovery without wiping the cart
 * - Animated Step 3 Confirmation / Receipt transition with URL state persistence
 */
(function () {
    'use strict';

    const cfg = window.jlCheckoutConfig || {};
    const shell = document.getElementById('jlCheckoutShell');
    if (!shell) return;

    const form = document.getElementById('jlStripeCheckoutForm');
    const stageCheckout = document.getElementById('jlCheckoutStage');
    const stageReceipt = document.getElementById('jlReceiptStage');
    const stageEmpty = document.getElementById('jlCheckoutEmpty');
    const stepper = document.getElementById('jlCheckoutStepper');

    const alertBox = document.getElementById('jlCheckoutAlert');
    const alertTitle = document.getElementById('jlCheckoutAlertTitle');
    const alertMsg = document.getElementById('jlCheckoutAlertMsg');

    const submitBtn = document.getElementById('jlPaySubmitBtn');
    const submitLabel = document.getElementById('jlPaySubmitLabel');
    const stripePanel = document.getElementById('jlStripeCardPanel');
    const intentStatusEl = document.getElementById('jlStripeIntentStatus');

    const brandBadge = document.getElementById('jlCardBrandBadge');
    const cardNumberWrap = document.getElementById('jlCardNumberWrap');
    const cardExpiryWrap = document.getElementById('jlCardExpiryWrap');
    const cardCvcWrap = document.getElementById('jlCardCvcWrap');
    const cardNumberErr = document.getElementById('jlCardNumberErr');
    const cardExpiryErr = document.getElementById('jlCardExpiryErr');
    const cardCvcErr = document.getElementById('jlCardCvcErr');

    const summaryItems = document.getElementById('jlSummaryItems');
    const summaryCount = document.getElementById('jlSummaryCount');
    const sumSubtotal = document.getElementById('jlSumSubtotal');
    const sumDiscountRow = document.getElementById('jlSumDiscountRow');
    const sumDiscount = document.getElementById('jlSumDiscount');
    const sumShipping = document.getElementById('jlSumShipping');
    const sumTotal = document.getElementById('jlSumTotal');
    const couponInput = document.getElementById('jlCoCouponInput');
    const couponBtn = document.getElementById('jlCoCouponApplyBtn');
    const couponMsg = document.getElementById('jlCoCouponMsg');
    const couponChips = document.getElementById('jlCoCouponChips');

    const state = {
        cart: cfg.initialCart || null,
        receipt: cfg.initialReceipt || null,
        paymentMethod: cfg.stripeReady ? 'stripe' : 'cod',
        stripe: null,
        elements: null,
        cardNumber: null,
        cardExpiry: null,
        cardCvc: null,
        cardState: {
            number: { complete: false, empty: true, error: '' },
            expiry: { complete: false, empty: true, error: '' },
            cvc: { complete: false, empty: true, error: '' },
        },
        intent: null,
        isSubmitting: false,
        isUpdatingCart: false,
        intentSyncTimer: null,
        intentReqSeq: 0,
    };

    const BRAND_LABELS = {
        visa: 'VISA',
        mastercard: 'MASTERCARD',
        amex: 'AMEX',
        discover: 'DISCOVER',
        diners: 'DINERS',
        jcb: 'JCB',
        unionpay: 'UNIONPAY',
        unknown: 'CARD',
    };

    const STRIPE_ERROR_MAP = {
        card_declined: 'Your card was declined by your bank. Please try another card or contact your card issuer.',
        insufficient_funds: 'Your card has insufficient funds for this purchase. Please try a different card.',
        expired_card: 'This card has expired. Please check the expiration date or try another card.',
        incorrect_cvc: 'The security code (CVC) is incorrect. Please check the 3- or 4-digit code on your card.',
        incorrect_number: 'The card number is incorrect. Please double-check the digits.',
        incomplete_number: 'Please enter your complete card number.',
        incomplete_expiry: 'Please enter the card expiration date (MM/YY).',
        incomplete_cvc: 'Please enter your card security code (CVV/CVC).',
        processing_error: 'A temporary error occurred while processing your card. Please try again.',
        authentication_required: '3D Secure verification is required by your bank. Please complete authentication to continue.',
        payment_intent_authentication_failure: 'Bank 3D Secure authentication was cancelled or failed. Please try again or use another card.',
    };

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatMoney(val) {
        const num = Number(val || 0);
        return '$' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function restHeaders(isJson) {
        const headers = { Accept: 'application/json' };
        if (cfg.restNonce) {
            headers['X-WP-Nonce'] = cfg.restNonce;
        }
        if (isJson) {
            headers['Content-Type'] = 'application/json';
        }
        return headers;
    }

    async function apiRequest(method, path, payload) {
        const opts = {
            method: method,
            credentials: 'same-origin',
            headers: restHeaders(method !== 'GET'),
        };
        if (payload !== undefined && method !== 'GET') {
            opts.body = JSON.stringify(payload);
        }
        let res;
        try {
            res = await fetch(cfg.restUrl + path, opts);
        } catch (err) {
            throw new Error('Network error while connecting to the checkout server. Please check your internet connection and try again.');
        }
        let json = null;
        try {
            json = await res.json();
        } catch (e) {
            json = null;
        }
        if (!res.ok || !json || json.success === false) {
            const msg = (json && (json.message || (json.error && json.error.message))) || 'An unexpected checkout error occurred. Please try again.';
            const err = new Error(msg);
            err.code = (json && (json.code || (json.error && json.error.code))) || 'request_failed';
            err.fields = (json && (json.errors || (json.error && json.error.fields))) || null;
            err.status = res.status;
            throw err;
        }
        return json.data;
    }

    function showAlert(title, message) {
        if (!alertBox) return;
        if (alertTitle) alertTitle.textContent = title || 'Payment could not be completed';
        if (alertMsg) alertMsg.textContent = message || 'Please verify your details and try again.';
        alertBox.hidden = false;
        alertBox.classList.remove('is-shake');
        void alertBox.offsetWidth;
        alertBox.classList.add('is-shake');
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function hideAlert() {
        if (!alertBox) return;
        alertBox.hidden = true;
        alertBox.classList.remove('is-shake');
    }

    function setFieldError(fieldName, message) {
        const wrap = form ? form.querySelector('.jl-co-field[data-field="' + fieldName + '"]') : null;
        if (!wrap) return;
        const errEl = wrap.querySelector('.jl-co-field__err');
        if (message) {
            wrap.classList.add('has-error');
            wrap.classList.remove('is-valid');
            if (errEl) errEl.textContent = message;
        } else {
            wrap.classList.remove('has-error');
            if (errEl) errEl.textContent = '';
        }
    }

    function setStripeFieldUI(wrapEl, errEl, event, key) {
        const st = state.cardState[key];
        st.complete = Boolean(event.complete);
        st.empty = Boolean(event.empty);
        st.error = event.error ? friendlyStripeError(event.error) : '';

        if (wrapEl) {
            wrapEl.classList.toggle('is-invalid', Boolean(st.error));
            wrapEl.classList.toggle('is-complete', st.complete && !st.error);
        }
        if (errEl) {
            errEl.textContent = st.error || '';
        }
        const fieldWrap = wrapEl ? wrapEl.closest('.jl-co-field') : null;
        if (fieldWrap) {
            fieldWrap.classList.toggle('has-error', Boolean(st.error));
        }
    }

    function friendlyStripeError(err) {
        if (!err) return 'Payment could not be processed. Please try again.';
        const code = err.decline_code || err.code || '';
        if (code && STRIPE_ERROR_MAP[code]) {
            return STRIPE_ERROR_MAP[code];
        }
        return err.message || 'Your card could not be charged. Please check your card details and try again.';
    }

    function updateBrandBadge(brand) {
        if (!brandBadge) return;
        const key = (brand && BRAND_LABELS[brand]) ? brand : 'unknown';
        brandBadge.setAttribute('data-brand', key);
        const txt = brandBadge.querySelector('.jl-card-brand-text');
        if (txt) txt.textContent = BRAND_LABELS[key];
    }

    function updateSubmitButtonLabel() {
        if (!submitLabel || state.isSubmitting) return;
        const totalTxt = (state.cart && state.cart.total_formatted) ? state.cart.total_formatted : '$0.00';
        if (state.paymentMethod === 'stripe') {
            submitLabel.textContent = 'Pay ' + totalTxt;
        } else {
            submitLabel.textContent = 'Confirm Order · ' + totalTxt;
        }
    }

    function setSubmitting(busy, statusText) {
        state.isSubmitting = busy;
        if (!submitBtn) return;
        submitBtn.disabled = busy;
        submitBtn.classList.toggle('is-processing', busy);
        if (busy) {
            submitLabel.textContent = statusText || 'Processing payment...';
        } else {
            updateSubmitButtonLabel();
        }
    }

    function updateHeaderCartBadge(count) {
        const badge = document.getElementById('jlHeaderCartCount');
        if (!badge) return;
        const n = parseInt(count || 0, 10);
        if (n > 0) {
            badge.textContent = String(n);
            badge.style.display = '';
        } else {
            badge.textContent = '0';
            badge.style.display = 'none';
        }
        if (window.aurumCart && typeof window.aurumCart.syncFromSnapshot === 'function' && state.cart) {
            window.aurumCart.syncFromSnapshot(state.cart);
        }
    }

    function updateStepper(activeStep) {
        if (!stepper) return;
        stepper.setAttribute('data-active-step', String(activeStep));
        stepper.querySelectorAll('.jl-co-step').forEach(function (el) {
            const num = parseInt(el.getAttribute('data-step'), 10);
            el.classList.toggle('is-done', num < activeStep);
            el.classList.toggle('is-active', num === activeStep);
            if (num === activeStep) {
                el.setAttribute('aria-current', 'step');
            } else {
                el.removeAttribute('aria-current');
            }
        });
        stepper.querySelectorAll('.jl-co-step__connector').forEach(function (el) {
            const num = parseInt(el.getAttribute('data-connector'), 10);
            el.classList.toggle('is-filled', num < activeStep);
        });
    }

    function renderOrderSummary(cart) {
        state.cart = cart;
        updateHeaderCartBadge(cart ? cart.item_count : 0);

        if (!cart || !cart.items || cart.items.length === 0) {
            if (stageCheckout) {
                stageCheckout.hidden = true;
                stageCheckout.classList.remove('is-visible');
            }
            if (stageEmpty && !state.receipt) {
                stageEmpty.hidden = false;
                stageEmpty.classList.add('is-visible');
                shell.setAttribute('data-stage', 'empty');
            }
            return;
        }

        if (summaryCount) {
            summaryCount.textContent = cart.item_count + (cart.item_count === 1 ? ' item' : ' items');
        }

        if (summaryItems) {
            summaryItems.innerHTML = cart.items.map(function (it) {
                const metaHtml = it.proba ? '<span class="jl-co-item__meta">' + escapeHtml(it.proba) + ' Gold</span>' : '';
                return (
                    '<div class="jl-co-item" data-cart-key="' + escapeHtml(it.cart_item_key) + '">' +
                        '<a href="' + escapeHtml(it.url) + '" class="jl-co-item__thumb">' +
                            '<img src="' + escapeHtml(it.image) + '" alt="' + escapeHtml(it.name) + '" loading="lazy">' +
                            '<span class="jl-co-item__qty-pill">' + Number(it.quantity) + '</span>' +
                        '</a>' +
                        '<div class="jl-co-item__body">' +
                            '<a href="' + escapeHtml(it.url) + '" class="jl-co-item__name">' + escapeHtml(it.name) + '</a>' +
                            metaHtml +
                            '<div class="jl-co-item__controls">' +
                                '<div class="jl-mini-qty" aria-label="Quantity">' +
                                    '<button type="button" class="jl-mini-qty__btn" data-qty-delta="-1" aria-label="Decrease quantity">−</button>' +
                                    '<span class="jl-mini-qty__val">' + Number(it.quantity) + '</span>' +
                                    '<button type="button" class="jl-mini-qty__btn" data-qty-delta="1" aria-label="Increase quantity">+</button>' +
                                '</div>' +
                                '<button type="button" class="jl-co-item__remove" data-remove-item aria-label="Remove item">Remove</button>' +
                            '</div>' +
                        '</div>' +
                        '<div class="jl-co-item__price">' + formatMoney(it.line_total) + '</div>' +
                    '</div>'
                );
            }).join('');
        }

        if (couponChips) {
            const cps = Array.isArray(cart.coupons) ? cart.coupons : [];
            couponChips.innerHTML = cps.map(function (cp) {
                return (
                    '<span class="jl-coupon-chip">' +
                        '<span>' + escapeHtml(cp.code) + ' (−' + formatMoney(cp.discount) + ')</span>' +
                        '<button type="button" data-remove-coupon="' + escapeHtml(cp.code) + '" aria-label="Remove coupon">×</button>' +
                    '</span>'
                );
            }).join('');
        }

        if (sumSubtotal) sumSubtotal.textContent = formatMoney(cart.subtotal);
        if (sumDiscountRow && sumDiscount) {
            const hasDisc = Number(cart.discount_total || 0) > 0;
            sumDiscountRow.hidden = !hasDisc;
            sumDiscount.textContent = '−' + formatMoney(cart.discount_total);
        }
        if (sumShipping) {
            sumShipping.innerHTML = Number(cart.shipping_total || 0) > 0
                ? formatMoney(cart.shipping_total)
                : '<span class="jl-free-badge">FREE</span>';
        }
        if (sumTotal) sumTotal.textContent = cart.total_formatted || formatMoney(cart.total);
        updateSubmitButtonLabel();
    }

    function scheduleIntentSync() {
        if (!cfg.stripeReady || state.paymentMethod !== 'stripe') return;
        if (!state.cart || !state.cart.items || state.cart.items.length === 0) return;
        clearTimeout(state.intentSyncTimer);
        state.intentSyncTimer = setTimeout(function () {
            syncPaymentIntent(false).catch(function () {});
        }, 350);
    }

    async function syncPaymentIntent(forceNew) {
        if (!cfg.stripeReady) return null;
        const seq = ++state.intentReqSeq;
        if (intentStatusEl) intentStatusEl.textContent = 'Syncing secure session...';
        const emailVal = (document.getElementById('jlCoEmail') || {}).value || '';
        const nameVal = (document.getElementById('jlCardholderName') || {}).value || '';

        const data = await apiRequest('POST', '/checkout/payment-intent', {
            email: emailVal.trim(),
            customer_name: nameVal.trim(),
            force_new: Boolean(forceNew),
        });
        if (seq !== state.intentReqSeq) {
            return data;
        }
        state.intent = data;
        if (data && data.cart && (!state.cart || state.cart.cart_hash === data.cart.cart_hash)) {
            renderOrderSummary(data.cart);
        }
        if (intentStatusEl) {
            intentStatusEl.textContent = 'Ready · ' + (data.amount_formatted || '');
        }
        return data;
    }

    function initStripeElements() {
        if (!cfg.stripeReady || !cfg.publishableKey || typeof window.Stripe !== 'function') {
            return;
        }
        if (state.cardNumber) return; // Mount strictly once — prevents remount flicker & lost input

        const numContainer = document.getElementById('jlCardNumberEl');
        const expContainer = document.getElementById('jlCardExpiryEl');
        const cvcContainer = document.getElementById('jlCardCvcEl');
        if (!numContainer || !expContainer || !cvcContainer) return;

        state.stripe = window.Stripe(cfg.publishableKey);
        state.elements = state.stripe.elements({
            fonts: [
                { cssSrc: 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap' },
            ],
            appearance: {
                theme: 'stripe',
                variables: {
                    colorPrimary: '#7A1626',
                    colorBackground: '#FFFFFF',
                    colorText: '#1A1417',
                    colorDanger: '#B91C1C',
                    fontFamily: 'Inter, -apple-system, BlinkMacSystemFont, sans-serif',
                    borderRadius: '11px',
                },
            },
        });

        const elStyle = {
            base: {
                color: '#1A1417',
                fontFamily: 'Inter, -apple-system, BlinkMacSystemFont, sans-serif',
                fontSize: '15px',
                fontWeight: '500',
                fontSmoothing: 'antialiased',
                lineHeight: '24px',
                '::placeholder': {
                    color: '#94A3B8',
                    fontWeight: '400',
                },
            },
            invalid: {
                color: '#B91C1C',
                iconColor: '#B91C1C',
            },
            complete: {
                color: '#1A1417',
            },
        };

        state.cardNumber = state.elements.create('cardNumber', {
            style: elStyle,
            showIcon: false,
            placeholder: '1234 5678 9012 3456',
        });
        state.cardExpiry = state.elements.create('cardExpiry', {
            style: elStyle,
            placeholder: 'MM / YY',
        });
        state.cardCvc = state.elements.create('cardCvc', {
            style: elStyle,
            placeholder: 'CVC',
        });

        state.cardNumber.mount(numContainer);
        state.cardExpiry.mount(expContainer);
        state.cardCvc.mount(cvcContainer);

        const bindFocus = function (el, wrap) {
            el.on('focus', function () { if (wrap) wrap.classList.add('is-focused'); });
            el.on('blur', function () { if (wrap) wrap.classList.remove('is-focused'); });
        };
        bindFocus(state.cardNumber, cardNumberWrap);
        bindFocus(state.cardExpiry, cardExpiryWrap);
        bindFocus(state.cardCvc, cardCvcWrap);

        state.cardNumber.on('change', function (e) {
            updateBrandBadge(e.brand);
            setStripeFieldUI(cardNumberWrap, cardNumberErr, e, 'number');
            if (e.complete && !e.error && state.cardExpiry) {
                state.cardExpiry.focus();
            }
        });
        state.cardExpiry.on('change', function (e) {
            setStripeFieldUI(cardExpiryWrap, cardExpiryErr, e, 'expiry');
            if (e.complete && !e.error && state.cardCvc) {
                state.cardCvc.focus();
            }
        });
        state.cardCvc.on('change', function (e) {
            setStripeFieldUI(cardCvcWrap, cardCvcErr, e, 'cvc');
        });

        // Pre-warm the backend PaymentIntent once Elements are ready
        if (state.cart && state.cart.items && state.cart.items.length > 0 && !state.receipt) {
            syncPaymentIntent(false).catch(function (err) {
                if (intentStatusEl) intentStatusEl.textContent = '';
                showAlert('Stripe Session Notice', err.message);
            });
        }
    }

    function normalizeCheckoutPhone(raw) {
        const trimmed = String(raw || '').trim().replace(/\s+/g, ' ');
        if (!trimmed) return { valid: true, empty: true, display: '', e164: '', error: '' };
        if (!/^\+?[\d\s\-().]+$/.test(trimmed)) {
            return { valid: false, empty: false, display: '', e164: '', error: 'Please enter a valid phone number using digits only (e.g. +998 90 123 45 67).' };
        }
        const hasPlus = trimmed.charAt(0) === '+';
        let digits = trimmed.replace(/\D+/g, '');
        if (!hasPlus && digits.indexOf('00') === 0 && digits.length >= 9) {
            digits = digits.slice(2);
        } else if (!hasPlus && digits.length === 9 && /^[1-9]\d{8}$/.test(digits)) {
            digits = '998' + digits;
        } else if (!hasPlus && digits.length === 10 && /^0[1-9]\d{8}$/.test(digits)) {
            digits = '998' + digits.slice(1);
        }
        if (!/^[1-9]\d{6,14}$/.test(digits) || (digits.indexOf('998') === 0 && !/^998[1-9]\d{8}$/.test(digits)) || /^(\d)\1{6,}$/.test(digits) || /^998(\d)\1{8}$/.test(digits)) {
            return { valid: false, empty: false, display: '', e164: '', error: 'Please enter a valid phone number (e.g. +998 90 123 45 67).' };
        }
        const m = digits.match(/^998(\d{2})(\d{3})(\d{2})(\d{2})$/);
        return {
            valid: true,
            empty: false,
            e164: '+' + digits,
            display: m ? ('+998 ' + m[1] + ' ' + m[2] + ' ' + m[3] + ' ' + m[4]) : ('+' + digits),
            error: '',
        };
    }

    function collectBilling() {
        const rawPhone = ((document.getElementById('jlCoPhone') || {}).value || '').trim();
        const pNorm = normalizeCheckoutPhone(rawPhone);
        return {
            email: ((document.getElementById('jlCoEmail') || {}).value || '').trim().toLowerCase(),
            first_name: ((document.getElementById('jlCoFirstName') || {}).value || '').trim(),
            last_name: ((document.getElementById('jlCoLastName') || {}).value || '').trim(),
            phone: (!pNorm.empty && pNorm.valid) ? pNorm.display : rawPhone,
            address_1: ((document.getElementById('jlCoAddress1') || {}).value || '').trim(),
            city: ((document.getElementById('jlCoCity') || {}).value || '').trim(),
            postcode: ((document.getElementById('jlCoPostcode') || {}).value || '').trim(),
            country: ((document.getElementById('jlCoCountry') || {}).value || 'UZ').trim(),
        };
    }

    function validateClientForm() {
        const b = collectBilling();
        let firstBad = null;

        const check = function (name, ok, msg, focusEl) {
            setFieldError(name, ok ? '' : msg);
            if (!ok && !firstBad) {
                firstBad = focusEl || (form && form.querySelector('[name="' + name + '"]'));
            }
        };

        const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(b.email);
        check('email', emailOk, 'Please enter a valid email address for your receipt.');
        check('first_name', b.first_name.length >= 2, 'Please enter your first name.');
        check('last_name', b.last_name.length >= 2, 'Please enter your last name.');
        if (b.phone !== '') {
            const pNorm = normalizeCheckoutPhone(b.phone);
            check('phone', pNorm.valid, pNorm.error || 'Please enter a valid phone number.');
        } else {
            check('phone', true, '');
        }
        check('address_1', b.address_1.length >= 3, 'Please enter your delivery street address.');
        check('city', b.city.length >= 2, 'Please enter your city.');

        if (state.paymentMethod === 'stripe') {
            const chEl = document.getElementById('jlCardholderName');
            const chName = chEl ? chEl.value.trim() : '';
            check('cardholder_name', chName.length >= 2, 'Please enter the cardholder name.', chEl);

            if (!state.cardState.number.complete || state.cardState.number.error) {
                const msg = state.cardState.number.error || 'Please enter your complete card number.';
                if (cardNumberErr) cardNumberErr.textContent = msg;
                if (cardNumberWrap) cardNumberWrap.classList.add('is-invalid');
                setFieldError('card_number', msg);
                if (!firstBad) firstBad = state.cardNumber;
            }
            if (!state.cardState.expiry.complete || state.cardState.expiry.error) {
                const msg = state.cardState.expiry.error || 'Please enter the expiration date (MM/YY).';
                if (cardExpiryErr) cardExpiryErr.textContent = msg;
                if (cardExpiryWrap) cardExpiryWrap.classList.add('is-invalid');
                setFieldError('card_expiry', msg);
                if (!firstBad) firstBad = state.cardExpiry;
            }
            if (!state.cardState.cvc.complete || state.cardState.cvc.error) {
                const msg = state.cardState.cvc.error || 'Please enter your 3- or 4-digit security code.';
                if (cardCvcErr) cardCvcErr.textContent = msg;
                if (cardCvcWrap) cardCvcWrap.classList.add('is-invalid');
                setFieldError('card_cvc', msg);
                if (!firstBad) firstBad = state.cardCvc;
            }
        }

        if (firstBad) {
            if (typeof firstBad.focus === 'function') {
                firstBad.focus();
            }
            if (firstBad instanceof HTMLElement) {
                firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return false;
        }
        return true;
    }

    function showReceiptStage(receipt) {
        state.receipt = receipt;
        state.cart = { items: [], item_count: 0, subtotal: 0, discount_total: 0, total: 0, total_formatted: '$0.00' };
        updateHeaderCartBadge(0);
        updateStepper(3);
        shell.setAttribute('data-stage', 'receipt');

        const setTxt = function (id, val) {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };

        const subEl = document.getElementById('jlRecSub');
        if (subEl) {
            subEl.innerHTML = 'A verified receipt has been prepared for <strong>' + escapeHtml(receipt.billing_email || '') + '</strong>.';
        }
        setTxt('jlRecOrderId', '#' + (receipt.order_number || receipt.order_id));
        setTxt('jlRecAmount', (receipt.amount_formatted || '') + ' ' + (receipt.currency || 'USD'));
        setTxt('jlRecStatus', receipt.payment_status || 'Paid & Verified');
        if (receipt.card && receipt.card.last4) {
            setTxt('jlRecCard', receipt.card.brand + ' •••• ' + receipt.card.last4 + (receipt.card.exp ? ' · ' + receipt.card.exp : ''));
        } else {
            setTxt('jlRecCard', receipt.payment_method_title || 'Stripe');
        }
        setTxt('jlRecTime', receipt.timestamp || '');
        setTxt('jlRecTx', receipt.transaction_id || '—');
        setTxt('jlRecAddress', (receipt.billing_name ? receipt.billing_name + ' — ' : '') + (receipt.shipping_address || ''));

        const itemsBox = document.getElementById('jlRecItems');
        if (itemsBox && Array.isArray(receipt.items)) {
            itemsBox.innerHTML = receipt.items.map(function (ri) {
                return (
                    '<div class="jl-co-rec-item">' +
                        '<img src="' + escapeHtml(ri.image || '') + '" alt="">' +
                        '<div class="jl-co-rec-item__name">' +
                            '<strong>' + escapeHtml(ri.name) + '</strong>' +
                            '<span>Qty: ' + Number(ri.quantity) + '</span>' +
                        '</div>' +
                        '<div class="jl-co-rec-item__price">' + formatMoney(ri.total) + '</div>' +
                    '</div>'
                );
            }).join('');
        }

        if (receipt.receipt_url && window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState({ aurumReceipt: receipt.order_id }, '', receipt.receipt_url);
        }

        if (stageCheckout) {
            stageCheckout.hidden = true;
            stageCheckout.classList.remove('is-visible');
        }
        if (stageEmpty) {
            stageEmpty.hidden = true;
            stageEmpty.classList.remove('is-visible');
        }
        if (stageReceipt) {
            stageReceipt.hidden = false;
            stageReceipt.classList.remove('is-visible');
            void stageReceipt.offsetWidth;
            stageReceipt.classList.add('is-visible');
        }
        shell.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function handleCheckoutSubmit(e) {
        e.preventDefault();
        if (state.isSubmitting) return;
        hideAlert();

        if (!validateClientForm()) {
            showAlert('Please check your details', 'Fix the highlighted fields below before completing your payment.');
            return;
        }

        const billing = collectBilling();
        const chInput = document.getElementById('jlCardholderName');
        const cardholderName = (chInput ? chInput.value.trim() : '') || (billing.first_name + ' ' + billing.last_name).trim();
        const noteEl = document.getElementById('jlCoOrderNote');
        const orderNote = noteEl ? noteEl.value.trim() : '';

        if (state.paymentMethod === 'cod') {
            setSubmitting(true, 'Confirming order...');
            try {
                const res = await apiRequest('POST', '/checkout/finalize', {
                    payment_method: 'cod',
                    billing: billing,
                    order_note: orderNote,
                });
                showReceiptStage(res.receipt);
            } catch (err) {
                if (err.fields) {
                    Object.keys(err.fields).forEach(function (k) { setFieldError(k, err.fields[k]); });
                }
                showAlert('Could not place order', err.message);
            } finally {
                setSubmitting(false);
            }
            return;
        }

        // Stripe Card Payment Flow
        if (!state.stripe || !state.cardNumber) {
            showAlert('Stripe Not Ready', 'Secure card fields are still loading. Please wait a second and try again.');
            return;
        }

        setSubmitting(true, 'Processing payment...');
        try {
            // 1. Always sync/create PaymentIntent strictly from backend cart totals
            const intent = await syncPaymentIntent(false);
            if (!intent || !intent.client_secret) {
                throw new Error('Could not initialize secure Stripe payment session. Please try again.');
            }

            // 2. Confirm card payment via Stripe.js (handles 3D Secure / SCA automatically)
            setSubmitting(true, 'Authorizing card...');
            let confirmRes = await state.stripe.confirmCardPayment(intent.client_secret, {
                payment_method: {
                    card: state.cardNumber,
                    billing_details: {
                        name: cardholderName,
                        email: billing.email,
                        phone: billing.phone || undefined,
                        address: {
                            line1: billing.address_1,
                            city: billing.city,
                            postal_code: billing.postcode || undefined,
                            country: billing.country || 'UZ',
                        },
                    },
                },
            });

            // Auto-recover cleanly if previous intent expired or changed state
            if (confirmRes.error && confirmRes.error.code === 'payment_intent_unexpected_state') {
                const freshIntent = await syncPaymentIntent(true);
                confirmRes = await state.stripe.confirmCardPayment(freshIntent.client_secret, {
                    payment_method: {
                        card: state.cardNumber,
                        billing_details: {
                            name: cardholderName,
                            email: billing.email,
                            phone: billing.phone || undefined,
                            address: {
                                line1: billing.address_1,
                                city: billing.city,
                                postal_code: billing.postcode || undefined,
                                country: billing.country || 'UZ',
                            },
                        },
                    },
                });
            }

            if (confirmRes.error) {
                const friendly = friendlyStripeError(confirmRes.error);
                const code = confirmRes.error.decline_code || confirmRes.error.code || '';
                if (code === 'incorrect_cvc' || code === 'incomplete_cvc') {
                    if (cardCvcWrap) cardCvcWrap.classList.add('is-invalid');
                    if (cardCvcErr) cardCvcErr.textContent = friendly;
                    if (state.cardCvc) state.cardCvc.focus();
                } else if (code === 'expired_card' || code === 'incomplete_expiry') {
                    if (cardExpiryWrap) cardExpiryWrap.classList.add('is-invalid');
                    if (cardExpiryErr) cardExpiryErr.textContent = friendly;
                    if (state.cardExpiry) state.cardExpiry.focus();
                } else {
                    if (cardNumberWrap) cardNumberWrap.classList.add('is-invalid');
                    if (cardNumberErr) cardNumberErr.textContent = friendly;
                    if (state.cardNumber) state.cardNumber.focus();
                }
                showAlert('Card Payment Declined', friendly);
                setSubmitting(false);
                return;
            }

            const pi = confirmRes.paymentIntent;
            if (!pi || (pi.status !== 'succeeded' && pi.status !== 'requires_capture')) {
                showAlert('Payment Incomplete', 'Your payment has not been confirmed yet. Please try again.');
                setSubmitting(false);
                return;
            }

            // 3. Finalize & verify order on backend (indep. Stripe API verification + cart clear)
            setSubmitting(true, 'Finalizing verified order...');
            const finalRes = await apiRequest('POST', '/checkout/finalize', {
                payment_method: 'stripe',
                payment_intent_id: pi.id,
                billing: billing,
                cardholder_name: cardholderName,
                order_note: orderNote,
            });

            setSubmitting(false);
            showReceiptStage(finalRes.receipt);
        } catch (err) {
            if (err && err.fields) {
                Object.keys(err.fields).forEach(function (k) { setFieldError(k, err.fields[k]); });
            }
            showAlert('Payment Error', (err && err.message) || 'A network or payment error occurred. Your cart has been preserved so you can safely retry.');
            setSubmitting(false);
        }
    }

    // Bind inline clearing on billing input changes
    if (form) {
        form.addEventListener('submit', handleCheckoutSubmit);
        form.querySelectorAll('input[name], select[name]').forEach(function (inp) {
            inp.addEventListener('input', function () {
                const nm = inp.getAttribute('name');
                if (nm) setFieldError(nm, '');
            });
        });

        const coPhoneEl = document.getElementById('jlCoPhone');
        if (coPhoneEl) {
            coPhoneEl.addEventListener('blur', function () {
                const res = normalizeCheckoutPhone(coPhoneEl.value);
                if (!res.valid) {
                    setFieldError('phone', res.error);
                } else {
                    if (!res.empty) coPhoneEl.value = res.display;
                    setFieldError('phone', '');
                }
            });
        }

        // Auto-sync cardholder name from First + Last name while cardholder field hasn't been manually edited
        const fnEl = document.getElementById('jlCoFirstName');
        const lnEl = document.getElementById('jlCoLastName');
        const chEl = document.getElementById('jlCardholderName');
        let chTouched = Boolean(chEl && chEl.value.trim());
        if (chEl) {
            chEl.addEventListener('input', function () { chTouched = true; });
        }
        const syncName = function () {
            if (!chTouched && chEl) {
                chEl.value = (((fnEl && fnEl.value) || '') + ' ' + ((lnEl && lnEl.value) || '')).trim();
            }
        };
        if (fnEl) fnEl.addEventListener('input', syncName);
        if (lnEl) lnEl.addEventListener('input', syncName);

        // Payment method toggle
        form.querySelectorAll('input[name="jl_payment_method"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                state.paymentMethod = radio.value;
                hideAlert();
                form.querySelectorAll('.jl-co-method-opt').forEach(function (lbl) {
                    const r = lbl.querySelector('input[type="radio"]');
                    lbl.classList.toggle('is-selected', Boolean(r && r.checked));
                });
                if (stripePanel) {
                    stripePanel.classList.toggle('is-open', state.paymentMethod === 'stripe');
                    stripePanel.hidden = state.paymentMethod !== 'stripe';
                }
                updateSubmitButtonLabel();
                if (state.paymentMethod === 'stripe') {
                    scheduleIntentSync();
                }
            });
        });
    }

    // Optional gift / delivery note toggle
    const noteToggle = document.getElementById('jlCoNoteToggle');
    const noteWrap = document.getElementById('jlCoNoteWrap');
    if (noteToggle && noteWrap) {
        noteToggle.addEventListener('change', function () {
            noteWrap.hidden = !noteToggle.checked;
        });
    }

    // Order Summary quantity & removal controls (zero-reload + PaymentIntent sync)
    if (summaryItems) {
        summaryItems.addEventListener('click', async function (e) {
            const btn = e.target.closest('[data-qty-delta], [data-remove-item]');
            if (!btn || state.isUpdatingCart || state.isSubmitting) return;
            const row = btn.closest('.jl-co-item');
            if (!row) return;
            const key = row.getAttribute('data-cart-key');
            const valEl = row.querySelector('.jl-mini-qty__val');
            const curQty = valEl ? parseInt(valEl.textContent, 10) || 1 : 1;
            const nextQty = btn.hasAttribute('data-remove-item')
                ? 0
                : Math.max(0, curQty + parseInt(btn.getAttribute('data-qty-delta'), 10));

            state.isUpdatingCart = true;
            row.classList.add('is-updating');
            const rowButtons = row.querySelectorAll('button');
            rowButtons.forEach(function (b) { b.disabled = true; });
            try {
                const updatedCart = await apiRequest('POST', '/cart/update', {
                    cart_item_key: key,
                    quantity: nextQty,
                });
                renderOrderSummary(updatedCart);
                scheduleIntentSync();
            } catch (err) {
                showAlert('Cart Update Failed', err.message);
            } finally {
                state.isUpdatingCart = false;
                row.classList.remove('is-updating');
                rowButtons.forEach(function (b) { b.disabled = false; });
            }
        });
    }

    // Promo / Welcome Discount coupon handlers
    async function submitCoupon(action, code) {
        if (!code || state.isSubmitting) return;
        if (couponBtn) couponBtn.disabled = true;
        if (couponMsg) {
            couponMsg.textContent = '';
            couponMsg.className = 'jl-co-coupon__msg';
        }
        try {
            const res = await apiRequest('POST', '/cart/coupon', { action: action, code: code });
            renderOrderSummary(res);
            if (couponInput && action === 'apply') couponInput.value = '';
            if (couponMsg && res.message) {
                couponMsg.textContent = res.message;
                couponMsg.className = 'jl-co-coupon__msg is-ok';
            }
            scheduleIntentSync();
        } catch (err) {
            if (couponMsg) {
                couponMsg.textContent = err.message;
                couponMsg.className = 'jl-co-coupon__msg is-err';
            }
        } finally {
            if (couponBtn) couponBtn.disabled = false;
        }
    }

    if (couponBtn && couponInput) {
        couponBtn.addEventListener('click', function () {
            submitCoupon('apply', couponInput.value.trim());
        });
        couponInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                submitCoupon('apply', couponInput.value.trim());
            }
        });
    }
    if (couponChips) {
        couponChips.addEventListener('click', function (e) {
            const rm = e.target.closest('[data-remove-coupon]');
            if (rm) {
                submitCoupon('remove', rm.getAttribute('data-remove-coupon'));
            }
        });
    }

    // Copy Test Mode demo card chips
    shell.querySelectorAll('[data-copy-card]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const num = btn.getAttribute('data-copy-card') || '';
            if (!num) return;
            const orig = btn.innerHTML;
            const done = function () {
                btn.classList.add('is-copied');
                btn.textContent = '✓ Copied ' + num.replace(/(\d{4})(?=\d)/g, '$1 ');
                setTimeout(function () {
                    btn.classList.remove('is-copied');
                    btn.innerHTML = orig;
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(num).then(done).catch(done);
            } else {
                done();
            }
        });
    });

    // Receipt print button
    const printBtn = document.getElementById('jlRecPrintBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function () { window.print(); });
    }

    // Initialize!
    if (state.receipt) {
        updateStepper(3);
    } else {
        if (state.cart) {
            renderOrderSummary(state.cart);
        }
        initStripeElements();
    }
})();
