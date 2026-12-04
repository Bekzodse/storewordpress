jQuery(document).ready(function($) {
    // 0. Toast notification helper
    let toastTimer = null;
    function showToast(message, withWishlistAction) {
        const $toast = $('#jlToast');
        if (!$toast.length) return;
        if (withWishlistAction) {
            $toast.html('<span>' + escapeHtml(message) + '</span><button type="button" class="jl-toast-action" id="jlToastOpenWish">View Wishlist</button>');
        } else {
            $toast.text(message);
        }
        $toast.addClass('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function() {
            $toast.removeClass('is-visible');
        }, 2800);
    }

    // 1. Sevimlilar (Wishlist) — 100% Database-Backed via REST API (/wp-json/aurum/v1/wishlist)
    const HEART_SVG = '<svg class="jl-heart-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>';
    const storeCfg = window.jlStoreConfig || {};
    const REST_BASE = (storeCfg.restUrl || '/wp-json/aurum/v1').replace(/\/+$/, '');
    const REST_NONCE = storeCfg.restNonce || '';

    let wishlist = [];
    let wishlistItems = {};

    function hydrateWishlistFromServerItems(items) {
        wishlist = [];
        wishlistItems = {};
        (Array.isArray(items) ? items : []).forEach(function(item) {
            const id = String(item.product_id || item.id);
            if (!id) return;
            wishlist.push(id);
            wishlistItems[id] = {
                id: id,
                title: item.title || ('Jewelry Piece #' + id),
                price: item.price !== undefined ? String(item.price) : '',
                url: item.url || ('/?p=' + id),
                img: item.img || ''
            };
        });
    }

    function normalizePhoneClient(raw) {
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

    function apiRequest(path, method, body) {
        const headers = { 'Accept': 'application/json' };
        if (storeCfg.restNonce || REST_NONCE) headers['X-WP-Nonce'] = storeCfg.restNonce || REST_NONCE;
        const opts = { method: method || 'GET', credentials: 'same-origin', headers: headers };
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(REST_BASE + path, opts).then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(json) {
                if (!res.ok) {
                    const code = (json && (json.code || (json.error && json.error.code))) || '';
                    if ((res.status === 401 || code === 'rest_cookie_invalid_nonce') && storeCfg.isLoggedIn && path.indexOf('/auth/') !== 0) {
                        storeCfg.isLoggedIn = false;
                        showToast('Your session expired. Please sign in again.');
                    }
                    const err = new Error(json.message || ('Request failed (' + res.status + ')'));
                    err.status = res.status;
                    err.code = code;
                    err.payload = json;
                    throw err;
                }
                return json;
            });
        });
    }

    if (Array.isArray(storeCfg.initialWishlist)) {
        hydrateWishlistFromServerItems(storeCfg.initialWishlist);
    }

    // One-time migration of any legacy localStorage wishlist entries into the database
    try {
        const legacyIds = JSON.parse(localStorage.getItem('jl_wishlist') || '[]');
        if (Array.isArray(legacyIds) && legacyIds.length > 0) {
            const numericIds = legacyIds.map(function(v) { return parseInt(v, 10); }).filter(function(n) { return n > 0; });
            if (numericIds.length > 0) {
                apiRequest('/wishlist', 'POST', { product_ids: numericIds }).then(function(res) {
                    if (res && Array.isArray(res.items)) {
                        hydrateWishlistFromServerItems(res.items);
                        updateWishlistUI();
                    }
                    localStorage.removeItem('jl_wishlist');
                    localStorage.removeItem('jl_wishlist_items');
                }).catch(function() {});
            } else {
                localStorage.removeItem('jl_wishlist');
                localStorage.removeItem('jl_wishlist_items');
            }
        }
    } catch (e) {}

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function(ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function formatUsdAmount(num) {
        const rounded = Math.round((parseFloat(num) || 0) * 100) / 100;
        const decimals = (Math.round(rounded * 100) % 100 === 0) ? 0 : 2;
        return rounded.toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function formatWishlistPrice(rawPrice) {
        const raw = String(rawPrice || '').trim();
        if (!raw) return '';
        const num = /^\d+(\.\d+)?$/.test(raw) ? parseFloat(raw) : parseFloat(raw.replace(/[^\d.]/g, ''));
        if (!num || isNaN(num)) return raw;
        return '$' + formatUsdAmount(num);
    }

    function extractItemMeta($btn, id) {
        const $card = $btn.closest('.product, li.product, .jl-editorial-card');
        const title = $btn.attr('data-title') || $card.find('.woocommerce-loop-product__title, .jl-editorial-card-title').first().text().trim() || ('Jewelry Piece #' + id);
        const price = $btn.attr('data-price') || $card.find('.price').first().text().trim() || '';
        const url = $btn.attr('data-url') || $card.find('a.woocommerce-LoopProduct-link, a.jl-editorial-card-img').first().attr('href') || window.location.href;
        const img = $btn.attr('data-img') || $card.find('img').first().attr('src') || '';
        return { id: id, title: title, price: price, url: url, img: img };
    }

    function renderWishlistDrawer() {
        const $body = $('#jlWishlistBody');
        if (!$body.length) return;

        if (!wishlist.length) {
            $body.html('<div class="jl-wishlist-empty"><span class="jl-wishlist-empty-icon">' + HEART_SVG + '</span><p>Your wishlist is currently empty.</p><p class="jl-wishlist-empty-sub">Tap the heart icon on any piece to save your favorites here.</p></div>');
            return;
        }

        let html = '<div class="jl-wishlist-list">';
        wishlist.forEach(function(id) {
            const item = wishlistItems[id] || { id: id, title: 'Jewelry Piece #' + id, price: '', url: '/?p=' + id, img: '' };
            const thumb = item.img ? '<img src="' + escapeHtml(item.img) + '" alt="' + escapeHtml(item.title) + '">' : '<span class="jl-wishlist-noimg">◇</span>';
            const nicePrice = formatWishlistPrice(item.price);
            html += '<div class="jl-wishlist-item" data-product-id="' + escapeHtml(id) + '">' +
                '<a href="' + escapeHtml(item.url) + '" class="jl-wishlist-thumb">' + thumb + '</a>' +
                '<div class="jl-wishlist-info">' +
                    '<a href="' + escapeHtml(item.url) + '" class="jl-wishlist-item-title">' + escapeHtml(item.title) + '</a>' +
                    (nicePrice ? '<div class="jl-wishlist-item-price">' + escapeHtml(nicePrice) + '</div>' : '') +
                    '<div class="jl-wishlist-item-actions">' +
                        '<a href="' + escapeHtml(item.url) + '" class="jl-wishlist-view-btn">View Piece</a>' +
                        '<button type="button" class="jl-wishlist-remove" data-product-id="' + escapeHtml(id) + '">Remove</button>' +
                    '</div>' +
                '</div>' +
            '</div>';
        });
        html += '</div>';
        $body.html(html);
    }

    function updateWishlistUI() {
        $('.jewelry-wishlist-btn').each(function() {
            const $b = $(this);
            const id = String($b.data('product-id'));
            const active = wishlist.includes(id);
            if (!$b.find('.jl-heart-svg').length) {
                $b.html(HEART_SVG);
            }
            $b.toggleClass('is-active', active).attr('aria-pressed', active ? 'true' : 'false');
            if (active && !wishlistItems[id]) {
                wishlistItems[id] = extractItemMeta($b, id);
            }
        });

        $('.jl-single-wishlist-btn').each(function() {
            const $b = $(this);
            const id = String($b.data('product-id'));
            const active = wishlist.includes(id);
            $b.toggleClass('is-active', active).attr('aria-pressed', active ? 'true' : 'false');
            $b.find('.jl-heart-glyph').html(HEART_SVG);
            $b.find('.jl-wish-label').text(active ? 'Saved' : 'Wishlist');
        });

        const badge = $('#jlWishlistCount');
        $('#jlHeaderWishlist').toggleClass('has-items', wishlist.length > 0);
        if (wishlist.length > 0) {
            badge.text(wishlist.length).show();
        } else {
            badge.hide();
        }
        renderWishlistDrawer();
    }

    function toggleWishlistItem($btn) {
        const id = String($btn.data('product-id'));
        if (!id || id === 'undefined') return;
        const idx = wishlist.indexOf(id);

        $btn.removeClass('jl-heart-pop');
        if ($btn[0]) void $btn[0].offsetWidth;
        $btn.addClass('jl-heart-pop');

        if (idx === -1) {
            wishlist.push(id);
            wishlistItems[id] = extractItemMeta($btn, id);
            updateWishlistUI();
            showToast('Saved to Wishlist', true);
            apiRequest('/wishlist', 'POST', { product_id: parseInt(id, 10) }).then(function(res) {
                if (res && Array.isArray(res.items)) {
                    hydrateWishlistFromServerItems(res.items);
                    updateWishlistUI();
                }
            }).catch(function() {
                showToast('Could not save wishlist item');
            });
        } else {
            wishlist.splice(idx, 1);
            delete wishlistItems[id];
            updateWishlistUI();
            showToast('Removed from Wishlist');
            apiRequest('/wishlist/' + encodeURIComponent(id), 'DELETE').then(function(res) {
                if (res && Array.isArray(res.items)) {
                    hydrateWishlistFromServerItems(res.items);
                    updateWishlistUI();
                }
            }).catch(function() {});
        }
    }

    $(document).on('click', '.jewelry-wishlist-btn, .jl-single-wishlist-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        toggleWishlistItem($(this));
    });

    $(document).on('click', '#jlToastOpenWish', function(e) {
        e.preventDefault();
        $('#jlToast').removeClass('is-visible');
        openWishlistDrawer();
    });

    function openWishlistDrawer() {
        closeCartDrawer();
        closeMobileNavDrawer();
        renderWishlistDrawer();
        $('#jlWishlistBackdrop, #jlWishlistDrawer').addClass('is-open');
        $('body').addClass('jl-drawer-open');
    }

    function closeWishlistDrawer() {
        $('#jlWishlistBackdrop, #jlWishlistDrawer').removeClass('is-open');
        $('body').removeClass('jl-drawer-open');
    }

    $(document).on('click', '#jlHeaderWishlist, #jlMyAccWishStat', function(e) {
        e.preventDefault();
        openWishlistDrawer();
    });

    $(document).on('click', '#jlWishlistClose, #jlWishlistBackdrop', function(e) {
        e.preventDefault();
        closeWishlistDrawer();
    });

    $(document).on('click', '.jl-wishlist-remove', function(e) {
        e.preventDefault();
        const id = String($(this).data('product-id'));
        wishlist = wishlist.filter(function(item) { return item !== id; });
        delete wishlistItems[id];
        updateWishlistUI();
        showToast('Removed from Wishlist');
        apiRequest('/wishlist/' + encodeURIComponent(id), 'DELETE').then(function(res) {
            if (res && Array.isArray(res.items)) {
                hydrateWishlistFromServerItems(res.items);
                updateWishlistUI();
            }
        }).catch(function() {});
    });

    $(document).on('click', '#jlWishlistClear', function(e) {
        e.preventDefault();
        if (!wishlist.length) {
            showToast('Wishlist is already empty');
            return;
        }
        wishlist = [];
        wishlistItems = {};
        updateWishlistUI();
        showToast('Wishlist cleared');
        apiRequest('/wishlist', 'DELETE').catch(function() {});
    });

    updateWishlistUI();

    // 1.5 Database-Persisted Customer Forms (Validation + Loading + Error/Success + Live Buyback Rate Preview)
    let cachedBuybackRates = null;
    function prefetchBuybackRates() {
        if (cachedBuybackRates || !$('.jl-db-inquiry-form[data-form-type="buyback"]').length) return;
        apiRequest('/buyback-rates', 'GET').then(function(res) {
            cachedBuybackRates = (res && res.data) || res;
            $('.jl-db-inquiry-form[data-form-type="buyback"]').each(function() {
                const $f = $(this);
                if (parseFloat($f.find('input[name="weight_grams"]').val()) > 0) {
                    updateBuybackLiveEstimate($f);
                }
            });
        }).catch(function() {});
    }

    function updateBuybackLiveEstimate($form) {
        const $box = $form.find('#jlBuybackLiveEstimate');
        if (!$box.length) return;
        const $probaSel = $form.find('select[name="proba"]');
        const proba = $probaSel.val();
        const grams = parseFloat($form.find('input[name="weight_grams"]').val()) || 0;
        if (!proba || grams <= 0) {
            $box.hide();
            return;
        }
        const render = function(ratesData) {
            const list = (ratesData && ratesData.items) || [];
            const match = list.find(function(r) { return String(r.proba) === String(proba); });
            if (!match) return;
            const perGramUsd = parseFloat(match.price_per_gram_usd !== undefined ? match.price_per_gram_usd : match.price_per_gram_uzs) || 0;
            const estUsd = grams * perGramUsd;
            $box.html('Live DB Estimate: <strong>$' + formatUsdAmount(estUsd) + ' USD</strong>').show();
        };
        if (cachedBuybackRates) {
            render(cachedBuybackRates);
        } else {
            const optRate = parseFloat($probaSel.find('option:selected').attr('data-rate') || '0');
            if (optRate > 0) {
                $box.html('Live DB Estimate: <strong>$' + formatUsdAmount(grams * optRate) + ' USD</strong>').show();
            }
            apiRequest('/buyback-rates', 'GET').then(function(res) {
                cachedBuybackRates = (res && res.data) || res;
                render(cachedBuybackRates);
            }).catch(function() {});
        }
    }

    $(document).on('input change', '.jl-db-inquiry-form[data-form-type="buyback"] select[name="proba"], .jl-db-inquiry-form[data-form-type="buyback"] input[name="weight_grams"]', function() {
        updateBuybackLiveEstimate($(this).closest('form'));
    });

    $(document).on('blur', '.jl-db-inquiry-form input[name="phone"]', function() {
        const $inp = $(this);
        const $fb = $inp.closest('form').find('.jl-form-feedback').first();
        const res = normalizePhoneClient($inp.val());
        if (!res.valid) {
            $inp.addClass('jl-input-invalid');
            $fb.removeClass('is-success').addClass('is-error').text(res.error);
        } else {
            $inp.removeClass('jl-input-invalid');
            if (!res.empty) $inp.val(res.display);
            if ($fb.hasClass('is-error')) $fb.removeClass('is-error').text('');
        }
    });

    $(document).on('submit', '.jl-db-inquiry-form', function(e) {
        e.preventDefault();
        const $form = $(this);
        const $btn = $form.find('button[type="submit"]').first();
        const $fb = $form.find('.jl-form-feedback').first();
        if ($btn.prop('disabled')) return;

        $form.find('.jl-input-invalid').removeClass('jl-input-invalid');
        const payload = { form_type: $form.attr('data-form-type') || 'contact' };
        $form.serializeArray().forEach(function(field) {
            payload[field.name] = (field.value || '').trim();
        });

        // Client-side validation before sending to REST API
        if (!payload.full_name || payload.full_name.length < 2) {
            $form.find('[name="full_name"]').addClass('jl-input-invalid').focus();
            $fb.removeClass('is-success').addClass('is-error').text('Please enter your full name (at least 2 characters).');
            return;
        }
        if (!payload.phone && !payload.email) {
            $form.find('[name="phone"]').addClass('jl-input-invalid').focus();
            $fb.removeClass('is-success').addClass('is-error').text('Please provide a phone number or email.');
            return;
        }
        if (payload.phone) {
            const pNorm = normalizePhoneClient(payload.phone);
            if (!pNorm.valid) {
                $form.find('[name="phone"]').addClass('jl-input-invalid').focus();
                $fb.removeClass('is-success').addClass('is-error').text(pNorm.error);
                return;
            }
            payload.phone = pNorm.display;
            $form.find('[name="phone"]').val(pNorm.display);
        }
        if (payload.form_type === 'buyback' && (!payload.weight_grams || parseFloat(payload.weight_grams) <= 0)) {
            $form.find('[name="weight_grams"]').addClass('jl-input-invalid').focus();
            $fb.removeClass('is-success').addClass('is-error').text('Please enter a valid gold weight in grams.');
            return;
        }

        const origText = $btn.text();
        $btn.prop('disabled', true).addClass('is-loading').text('Submitting...');
        $fb.removeClass('is-error is-success').text('');

        apiRequest('/inquiries', 'POST', payload)
            .then(function(res) {
                const rec = (res && res.data) || {};
                let msg = 'Thank you! Your request #' + (rec.id || '') + ' has been saved.';
                if (payload.form_type === 'buyback' && rec.estimated_uzs > 0) {
                    msg = 'Request #' + rec.id + ' saved! Estimated valuation: $' + formatUsdAmount(rec.estimated_uzs) + ' USD.';
                }
                $fb.addClass('is-success').text(msg);
                showToast('Request saved successfully!');
                $form[0].reset();
                $form.find('#jlBuybackLiveEstimate').hide();
            })
            .catch(function(err) {
                let msg = err.message || 'Please check the required fields.';
                const fields = (err.payload && (err.payload.errors || (err.payload.error && err.payload.error.fields))) || null;
                if (fields) {
                    const firstKey = Object.keys(fields)[0];
                    if (firstKey) {
                        msg = fields[firstKey];
                        $form.find('[name="' + firstKey + '"]').addClass('jl-input-invalid').focus();
                    }
                }
                $fb.addClass('is-error').text(msg);
                showToast(msg);
            })
            .finally(function() {
                $btn.prop('disabled', false).removeClass('is-loading').text(origText);
            });
    });

    // 2. Mahsulot ichki sahifasida "- 1 +" tugmalari va narxni jonli hisoblash
    function formatSpaceNumber(num) {
        return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }

    function updateSingleProductLivePrice() {
        const qtyInput = $('.single-product form.cart input.qty').first();
        const priceStack = $('.single-product .summary p.price .jl-price-stack').first();
        if (!qtyInput.length || !priceStack.length) {
            return;
        }

        const unitPrice = parseFloat(priceStack.attr('data-unit-price'));
        const qty = Math.max(1, parseInt(qtyInput.val(), 10) || 1);
        if (!unitPrice || isNaN(unitPrice)) {
            return;
        }

        const totalUsd = unitPrice * qty;
        const pcsLabel = (window.jlStoreConfig && window.jlStoreConfig.qtyPcs) || 'pcs';

        const bdi = priceStack.find('.jl-price-main bdi').last();
        if (bdi.length) {
            bdi.html('<span class="woocommerce-Price-currencySymbol">$</span>' + formatUsdAmount(totalUsd));
        }
        const noteEl = priceStack.find('.jl-price-qty-note');
        if (noteEl.length) {
            noteEl.text(qty > 1 ? ' (' + qty + ' ' + pcsLabel + ')' : '');
        }
    }

    $(document).on('click', '.jl-plus, .jl-minus', function() {
        const input = $(this).siblings('input.qty');
        let val = parseFloat(input.val()) || 1;
        const maxAttr = parseFloat(input.attr('max'));
        const max = isNaN(maxAttr) ? 999 : maxAttr;
        const minAttr = parseFloat(input.attr('min'));
        const min = isNaN(minAttr) ? 1 : minAttr;
        const step = parseFloat(input.attr('step')) || 1;

        if ($(this).hasClass('jl-plus')) {
            if (val + step <= max) input.val(val + step).trigger('change');
        } else {
            if (val - step >= min) input.val(val - step).trigger('change');
        }
    });

    $(document).on('input change', '.single-product form.cart input.qty', updateSingleProductLivePrice);

    // 3. "Xususiyatlari" akkordeon ochilib-yopilishi (delegated)
    $(document).on('click', '#jlSpecsToggle', function() {
        const $btn = $(this);
        const $box = $btn.closest('.jewelry-specs-box');
        const nextOpen = !$box.hasClass('is-open');
        $box.toggleClass('is-open', nextOpen);
        $btn.attr('aria-expanded', nextOpen ? 'true' : 'false');
        $('#jlSpecsList').stop(true, true).slideToggle(180);
    });

    // 4. Mahsulotni bosganda 360° aylantirish (katalog va ichki sahifada, delegated)
    $(document).on('click', '.jl-card-img-wrap, .jl-360-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();

        const card = $(this).closest('.astra-shop-thumbnail-wrap, li.product');
        const wrap = card.find('.jl-card-img-wrap').first();
        const btn = card.find('.jl-360-btn').first();

        wrap.toggleClass('is-spinning-360');
        btn.toggleClass('is-active', wrap.hasClass('is-spinning-360'));
    });

    // 360° Rotate button ONLY toggles turntable spin
    $(document).on('click', '.single-product .jl-single-360-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();

        const gallery = $(this).closest('.woocommerce-product-gallery');
        const wrapper = gallery.find('.woocommerce-product-gallery__wrapper');
        wrapper.toggleClass('is-spinning-360');
        const spinning = wrapper.hasClass('is-spinning-360');
        if (spinning) {
            wrapper.find('img').css('transform-origin', 'center center');
        }
        $(this).toggleClass('is-active', spinning);
    });

    // Desktop Hover-Zoom Origin Tracking
    $(document).on('mousemove', '.single-product .woocommerce-product-gallery__image', function(e) {
        if ($(this).closest('.woocommerce-product-gallery__wrapper').hasClass('is-spinning-360')) {
            return;
        }
        const rect = this.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        const x = ((e.clientX - rect.left) / rect.width) * 100;
        const y = ((e.clientY - rect.top) / rect.height) * 100;
        $(this).find('img').css('transform-origin', x.toFixed(1) + '% ' + y.toFixed(1) + '%');
    }).on('mouseleave', '.single-product .woocommerce-product-gallery__image', function() {
        $(this).find('img').css('transform-origin', 'center center');
    });

    // Click-to-open Fullscreen Gallery Lightbox & Touch Swipe
    let spLbImages = [];
    let spLbIndex = 0;

    function collectGalleryImages() {
        const urls = [];
        $('.single-product .woocommerce-product-gallery__image').each(function() {
            const $link = $(this).find('a').first();
            const $img = $(this).find('img').first();
            const src = $link.attr('href') || $img.attr('data-large_image') || $img.attr('src') || '';
            if (src && urls.indexOf(src) === -1) urls.push(src);
        });
        return urls;
    }

    function renderLightboxFrame() {
        const $lb = $('#jlSpLightbox');
        if (!$lb.length || !spLbImages.length) return;
        spLbIndex = (spLbIndex + spLbImages.length) % spLbImages.length;
        $('#jlSpLbImg').attr('src', spLbImages[spLbIndex]);
        $('#jlSpLbCounter').text((spLbIndex + 1) + ' / ' + spLbImages.length);
        $lb.find('.jl-sp-lb-nav').toggle(spLbImages.length > 1);
    }

    function openProductLightbox(startIdx) {
        const $lb = $('#jlSpLightbox');
        if (!$lb.length) return;
        spLbImages = collectGalleryImages();
        if (!spLbImages.length) return;
        spLbIndex = startIdx || 0;
        renderLightboxFrame();
        $lb.addClass('is-open').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
    }

    function closeProductLightbox() {
        const $lb = $('#jlSpLightbox');
        if (!$lb.length) return;
        $lb.removeClass('is-open').attr('aria-hidden', 'true');
        $('body').css('overflow', '');
    }

    $(document).on('click', '.single-product .woocommerce-product-gallery__image, .single-product .woocommerce-product-gallery__image a', function(e) {
        if ($(e.target).closest('.jl-single-360-btn, .jl-single-zoom-btn').length) return;
        e.preventDefault();
        const $slide = $(this).closest('.woocommerce-product-gallery__image');
        const idx = $('.single-product .woocommerce-product-gallery__image').index($slide);
        openProductLightbox(idx >= 0 ? idx : 0);
    });
    $(document).on('click', '.single-product .jl-single-zoom-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $activeThumb = $('.single-product .flex-control-thumbs li img.flex-active').first();
        const idx = $activeThumb.length ? $('.single-product .flex-control-thumbs li img').index($activeThumb) : 0;
        openProductLightbox(idx >= 0 ? idx : 0);
    });
    $(document).on('click', '#jlSpLbClose', closeProductLightbox);
    $(document).on('click', '#jlSpLightbox', function(e) {
        if (e.target === this) closeProductLightbox();
    });
    $(document).on('click', '#jlSpLbPrev', function() { spLbIndex--; renderLightboxFrame(); });
    $(document).on('click', '#jlSpLbNext', function() { spLbIndex++; renderLightboxFrame(); });
    $(document).on('keydown', function(e) {
        if (!$('#jlSpLightbox').hasClass('is-open')) return;
        if (e.key === 'Escape') closeProductLightbox();
        if (e.key === 'ArrowLeft') { spLbIndex--; renderLightboxFrame(); }
        if (e.key === 'ArrowRight') { spLbIndex++; renderLightboxFrame(); }
    });

    // Touch-Swipe on Mobile Product Gallery & Lightbox
    let touchStartX = 0;
    $(document).on('touchstart', '.single-product .woocommerce-product-gallery__wrapper, #jlSpLightbox', function(e) {
        const t = e.originalEvent.touches && e.originalEvent.touches[0];
        if (t) touchStartX = t.clientX;
    }).on('touchend', '.single-product .woocommerce-product-gallery__wrapper, #jlSpLightbox', function(e) {
        const t = e.originalEvent.changedTouches && e.originalEvent.changedTouches[0];
        if (!t || !touchStartX) return;
        const diff = t.clientX - touchStartX;
        touchStartX = 0;
        if (Math.abs(diff) < 42) return;
        if ($(this).is('#jlSpLightbox')) {
            spLbIndex += (diff < 0 ? 1 : -1);
            renderLightboxFrame();
        } else {
            const $thumbs = $('.single-product .flex-control-thumbs li img');
            if ($thumbs.length > 1) {
                const cur = Math.max(0, $thumbs.index($thumbs.filter('.flex-active').first()));
                const next = (cur + (diff < 0 ? 1 : -1) + $thumbs.length) % $thumbs.length;
                $thumbs.eq(next).trigger('click');
            }
        }
    });

    // Interactive Variation Pills / Color Swatches synced with WC <select>
    const COLOR_SWATCH_MAP = {
        gold: '#D4AF37', 'yellow gold': '#D4AF37', 'rose gold': '#D99B8C',
        'white gold': '#E5E7EB', silver: '#D1D5DB', platinum: '#CBD5E1',
        burgundy: '#7A1626', ruby: '#9B1B30', emerald: '#059669', sapphire: '#1D4ED8',
        black: '#1F2937', onyx: '#111827', white: '#F8FAFC'
    };

    function initVariationSwatches() {
        $('.single-product form.variations_form').each(function() {
            const $form = $(this);
            $form.find('table.variations select').each(function() {
                const $sel = $(this);
                if ($sel.data('jlSwatched')) return;
                $sel.data('jlSwatched', true).addClass('jl-swatch-hidden-select');
                const attrName = String($sel.attr('name') || '').toLowerCase();
                const isColor = attrName.includes('color') || attrName.includes('rang') || attrName.includes('metal');
                const $wrap = $('<div class="jl-var-swatches" role="radiogroup"></div>');

                function rebuildSwatches() {
                    $wrap.empty();
                    const curVal = String($sel.val() || '');
                    $sel.find('option').each(function() {
                        const val = String($(this).attr('value') || '');
                        if (!val) return;
                        const label = $(this).text().trim();
                        const disabled = $(this).is(':disabled');
                        const $pill = $('<button type="button" class="jl-var-pill"></button>')
                            .attr('data-value', val)
                            .toggleClass('is-active', curVal === val)
                            .toggleClass('is-unavailable', disabled)
                            .prop('disabled', disabled);
                        if (isColor) {
                            const hex = COLOR_SWATCH_MAP[label.toLowerCase()] || '';
                            if (hex) {
                                $pill.append($('<span class="jl-var-swatch-dot"></span>').css('background-color', hex));
                            }
                        }
                        $pill.append($('<span></span>').text(label));
                        $pill.on('click', function() {
                            if (disabled) return;
                            $sel.val(curVal === val ? '' : val).trigger('change');
                        });
                        $wrap.append($pill);
                    });
                }

                $sel.after($wrap);
                rebuildSwatches();
                $sel.on('change', rebuildSwatches);
                $form.on('woocommerce_update_variation_values reset_data', function() {
                    setTimeout(rebuildSwatches, 20);
                });
            });
        });
    }

    // Mobile Sticky Purchase Bar Scroll Listener
    function updateMobileStickyBar() {
        const $bar = $('#jlMobileStickyBar');
        const $cartForm = $('.single-product form.cart').first();
        if (!$bar.length || !$cartForm.length) {
            $('body').removeClass('jl-sticky-bar-active');
            return;
        }
        const rect = $cartForm.get(0).getBoundingClientRect();
        const show = window.innerWidth <= 767 && rect.bottom < 20;
        $bar.toggleClass('is-visible', show).attr('aria-hidden', show ? 'false' : 'true');
        $('body').toggleClass('jl-sticky-bar-active', show);
    }
    $(window).on('scroll resize', updateMobileStickyBar);
    $(document).on('click', '#jlMobileStickyAddBtn', function() {
        const $form = $('.single-product form.cart').first();
        if (!$form.length) return;
        if ($form.hasClass('variations_form') && !$form.find('input[name="variation_id"]').val()) {
            $form.get(0).scrollIntoView({ behavior: 'smooth', block: 'center' });
            showToast('Please choose product options first.');
            return;
        }
        const $submit = $form.find('button[type="submit"], .single_add_to_cart_button').first();
        if ($submit.prop('disabled')) return;
        $submit.trigger('click');
    });

    // Modern Product Details: Desktop Tabs, Mobile Accordions & Read More Toggle
    $(document).on('click', '.jl-pd-tab', function() {
        const $btn = $(this);
        const key = $btn.attr('data-pd-target');
        const $section = $btn.closest('.jl-product-details-section');
        if (!key || !$section.length) return;

        $section.find('.jl-pd-tab').removeClass('is-active').attr('aria-selected', 'false');
        $btn.addClass('is-active').attr('aria-selected', 'true');

        $section.find('.jl-pd-item').each(function() {
            const match = $(this).attr('data-pd-key') === key;
            $(this).toggleClass('is-open', match);
            $(this).find('.jl-pd-accordion-trigger').attr('aria-expanded', match ? 'true' : 'false');
        });
    });

    $(document).on('click', '.jl-pd-accordion-trigger', function() {
        const $trigger = $(this);
        const $item = $trigger.closest('.jl-pd-item');
        const $section = $item.closest('.jl-product-details-section');
        const key = $item.attr('data-pd-key');
        const nextOpen = !$item.hasClass('is-open');

        $item.toggleClass('is-open', nextOpen);
        $trigger.attr('aria-expanded', nextOpen ? 'true' : 'false');

        if (nextOpen && key) {
            $section.find('.jl-pd-tab').each(function() {
                const match = $(this).attr('data-pd-target') === key;
                $(this).toggleClass('is-active', match).attr('aria-selected', match ? 'true' : 'false');
            });
        }
    });

    $(document).on('click', '#jlPdReadMoreBtn', function() {
        const $btn = $(this);
        const $wrap = $('#jlPdRichWrap');
        if (!$wrap.length) return;
        const expanded = $btn.attr('aria-expanded') === 'true';
        const nextExpanded = !expanded;
        $wrap.attr('data-collapsed', nextExpanded ? 'false' : 'true');
        $btn.attr('aria-expanded', nextExpanded ? 'true' : 'false');
        $btn.find('span').text(nextExpanded ? 'Show less' : 'Read more');
    });

    function initModernProductDescription() {
        const $wrap = $('#jlPdRichWrap');
        const $btn = $('#jlPdReadMoreBtn');
        if (!$wrap.length || !$btn.length) return;
        const contentEl = $wrap.find('.jl-pd-rich-content').get(0);
        if (!contentEl) return;
        const isLong = contentEl.scrollHeight > 235;
        $wrap.toggleClass('is-collapsible', isLong);
        if (isLong) {
            $btn.removeAttr('hidden');
        } else {
            $btn.attr('hidden', 'hidden');
        }
    }

    // WooCommerce Product Tabs fallback (PJAX nav dan keyin ham ishlashi uchun)
    $(document).on('click', '.single-product .woocommerce-tabs ul.tabs li a', function(e) {
        e.preventDefault();
        const $link = $(this);
        const $li = $link.closest('li');
        const $tabsWrap = $link.closest('.wc-tabs-wrapper, .woocommerce-tabs');
        const targetId = $link.attr('href');
        $li.addClass('active').siblings('li').removeClass('active');
        $tabsWrap.find('.woocommerce-Tabs-panel, .panel').hide();
        if (targetId && $(targetId).length) {
            $(targetId).show();
        }
    });

    // 4.5 Live Zero-Reload Shopping Bag Drawer & Authoritative Cart State Sync
    const cartState = {
        snapshot: null,
        busy: false
    };

    function cartEsc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function cartMoney(val) {
        const n = Number(val || 0);
        return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function cartApi(method, path, payload) {
        const cfg = window.jlStoreConfig || {};
        const restBase = (cfg.restUrl || '/wp-json/aurum/v1').replace(/\/$/, '');
        const headers = { Accept: 'application/json' };
        if (cfg.restNonce) headers['X-WP-Nonce'] = cfg.restNonce;
        if (method !== 'GET') headers['Content-Type'] = 'application/json';
        const opts = { method: method, credentials: 'same-origin', headers: headers };
        if (method !== 'GET' && payload !== undefined) {
            opts.body = JSON.stringify(payload);
        }
        return fetch(restBase + path, opts).then(function(res) {
            return res.json().then(function(json) {
                if (!res.ok || !json || json.success === false) {
                    throw new Error((json && json.message) || 'Could not update cart.');
                }
                return json.data;
            });
        });
    }

    function updateCartBadge(count, pulse) {
        const $badge = $('#jlHeaderCartCount');
        const n = parseInt(count || 0, 10);
        if (n > 0) {
            $badge.text(String(n)).show();
            if (pulse) {
                $badge.removeClass('is-pop');
                void ($badge[0] && $badge[0].offsetWidth);
                $badge.addClass('is-pop');
            }
        } else {
            $badge.text('0').hide();
        }
    }

    function renderCartDrawer(snap) {
        cartState.snapshot = snap;
        const count = snap ? parseInt(snap.item_count || 0, 10) : 0;
        updateCartBadge(count, false);

        const $body = $('#jlCartDrawerBody');
        const $foot = $('#jlCartDrawerFoot');
        const $count = $('#jlCartDrawerCount');
        if (!$body.length) return;

        $count.text(String(count));

        if (!snap || !Array.isArray(snap.items) || snap.items.length === 0) {
            const shopUrl = (window.jlStoreConfig && window.jlStoreConfig.shopUrl) || '/shop/';
            $body.html(
                '<div class="jl-cart-drawer__empty">' +
                    '<svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>' +
                    '<p>Your shopping bag is currently empty.</p>' +
                    '<a href="' + cartEsc(shopUrl) + '" class="jl-wishlist-browse">Explore Collection</a>' +
                '</div>'
            );
            $foot.prop('hidden', true);
            return;
        }

        const html = snap.items.map(function(it) {
            const meta = it.proba ? '<span class="jl-cd-item__meta">' + cartEsc(it.proba) + ' Gold</span>' : '';
            return (
                '<div class="jl-cd-item" data-cart-key="' + cartEsc(it.cart_item_key) + '">' +
                    '<a href="' + cartEsc(it.url) + '" class="jl-cd-item__img"><img src="' + cartEsc(it.image) + '" alt="' + cartEsc(it.name) + '" loading="lazy"></a>' +
                    '<div class="jl-cd-item__info">' +
                        '<a href="' + cartEsc(it.url) + '" class="jl-cd-item__name">' + cartEsc(it.name) + '</a>' +
                        meta +
                        '<div class="jl-cd-item__bottom">' +
                            '<div class="jl-mini-qty">' +
                                '<button type="button" class="jl-mini-qty__btn" data-cd-delta="-1" aria-label="Decrease quantity">−</button>' +
                                '<span class="jl-mini-qty__val">' + Number(it.quantity) + '</span>' +
                                '<button type="button" class="jl-mini-qty__btn" data-cd-delta="1" aria-label="Increase quantity">+</button>' +
                            '</div>' +
                            '<strong class="jl-cd-item__price">' + cartMoney(it.line_total) + '</strong>' +
                        '</div>' +
                    '</div>' +
                    '<button type="button" class="jl-cd-item__del" data-cd-remove aria-label="Remove item">×</button>' +
                '</div>'
            );
        }).join('');

        $body.html(html);
        $('#jlCartDrawerSubtotal').text(cartMoney(snap.subtotal));
        const hasDisc = Number(snap.discount_total || 0) > 0;
        $('#jlCartDrawerDiscRow').prop('hidden', !hasDisc);
        $('#jlCartDrawerDiscount').text('−' + cartMoney(snap.discount_total));
        const totalTxt = snap.total_formatted || cartMoney(snap.total);
        $('#jlCartDrawerTotal').text(totalTxt);
        $('#jlCartDrawerCheckoutBtn').text('Proceed to Checkout · ' + totalTxt + ' →');
        $foot.prop('hidden', false);
    }

    function openCartDrawer(skipFetch) {
        const $drawer = $('#jlCartDrawer');
        const $backdrop = $('#jlCartBackdrop');
        if (!$drawer.length) return;
        // Close wishlist drawer if open
        $('#jlWishlistDrawer').removeClass('is-open').attr('aria-hidden', 'true');
        $('#jlWishlistBackdrop').removeClass('is-open');

        $drawer.addClass('is-open').attr('aria-hidden', 'false');
        $backdrop.addClass('is-open');
        $('#jlHeaderCartTrigger').attr('aria-expanded', 'true');

        if (!skipFetch) {
            if (!cartState.snapshot) {
                $('#jlCartDrawerBody').html('<div class="jl-cart-drawer__loading">Loading your bag...</div>');
            }
            cartApi('GET', '/cart').then(function(snap) {
                renderCartDrawer(snap);
            }).catch(function() {});
        }
    }

    function closeCartDrawer() {
        $('#jlCartDrawer').removeClass('is-open').attr('aria-hidden', 'true');
        $('#jlCartBackdrop').removeClass('is-open');
        $('#jlHeaderCartTrigger').attr('aria-expanded', 'false');
    }

    window.aurumCart = {
        openDrawer: openCartDrawer,
        closeDrawer: closeCartDrawer,
        syncFromSnapshot: renderCartDrawer,
        refresh: function() {
            return cartApi('GET', '/cart').then(function(snap) {
                renderCartDrawer(snap);
                return snap;
            });
        }
    };

    $('#jlHeaderCartTrigger').on('click', function(e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey) return;
        if (document.body.classList.contains('woocommerce-cart') || document.body.classList.contains('woocommerce-checkout')) {
            return;
        }
        e.preventDefault();
        openCartDrawer(false);
    });
    $('#jlCartDrawerClose, #jlCartBackdrop').on('click', closeCartDrawer);
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $('#jlCartDrawer').hasClass('is-open')) {
            closeCartDrawer();
        }
    });

    // Clear entire shopping bag sequentially to avoid WooCommerce session lock races
    $(document).on('click', '#jlCartDrawerClear', function(e) {
        e.preventDefault();
        if (cartState.busy) return;
        const $btn = $(this);
        const origLabel = $btn.text();
        cartState.busy = true;
        $btn.prop('disabled', true).text('Clearing...');

        const getSnap = cartState.snapshot && Array.isArray(cartState.snapshot.items)
            ? Promise.resolve(cartState.snapshot)
            : cartApi('GET', '/cart');

        getSnap
            .then(function(snap) {
                const items = (snap && Array.isArray(snap.items)) ? snap.items.slice() : [];
                if (!items.length) {
                    renderCartDrawer({ items: [], item_count: 0, subtotal: 0, discount_total: 0, total: 0, total_formatted: '$0.00' });
                    return null;
                }
                return items.reduce(function(chain, item) {
                    return chain.then(function() {
                        return cartApi('POST', '/cart/update', { cart_item_key: item.cart_item_key, quantity: 0 });
                    });
                }, Promise.resolve(snap));
            })
            .then(function(finalSnap) {
                if (finalSnap) {
                    renderCartDrawer(finalSnap);
                }
                updateCartBadge(0, false);
                showToast('Shopping bag cleared');
            })
            .catch(function(err) {
                showToast((err && err.message) || 'Could not clear bag.');
            })
            .finally(function() {
                cartState.busy = false;
                $btn.prop('disabled', false).text(origLabel);
            });
    });

    // Keep header cart count & drawer fresh on back/forward cache restore
    window.addEventListener('pageshow', function(e) {
        if (e.persisted && $('#jlHeaderCartTrigger').length) {
            window.aurumCart.refresh().catch(function() {});
        }
    });

    // Live quantity & remove inside Slide-Out Shopping Bag Drawer
    $(document).on('click', '#jlCartDrawerBody [data-cd-delta], #jlCartDrawerBody [data-cd-remove]', function() {
        if (cartState.busy) return;
        const $btn = $(this);
        const $row = $btn.closest('.jl-cd-item');
        const key = $row.attr('data-cart-key');
        const curQty = parseInt($row.find('.jl-mini-qty__val').text(), 10) || 1;
        const nextQty = $btn.is('[data-cd-remove]') ? 0 : Math.max(0, curQty + parseInt($btn.attr('data-cd-delta'), 10));

        cartState.busy = true;
        $row.addClass('is-updating');
        cartApi('POST', '/cart/update', { cart_item_key: key, quantity: nextQty })
            .then(function(snap) {
                renderCartDrawer(snap);
                updateCartBadge(snap.item_count, true);
            })
            .catch(function(err) {
                showToast(err.message || 'Could not update quantity.');
            })
            .finally(function() {
                cartState.busy = false;
                $row.removeClass('is-updating');
            });
    });

    // Single Product Zero-Reload Add to Cart (updates badge, drawer & WooCommerce session cleanly)
    $(document).on('submit', '.single-product form.cart', function(e) {
        const $form = $(this);
        const $btn = $form.find('button[type="submit"], button.single_add_to_cart_button').first();
        if (!$btn.length || ($form.hasClass('variations_form') && !$form.find('input[name="variation_id"]').val())) {
            return;
        }
        e.preventDefault();
        if ($btn.prop('disabled')) return;

        const origHtml = $btn.html();
        $btn.prop('disabled', true).addClass('is-loading');

        const formData = new FormData(this);
        const productId = parseInt(formData.get('add-to-cart') || $btn.val() || formData.get('product_id') || '0', 10);
        const variationId = parseInt(formData.get('variation_id') || '0', 10);
        const quantity = Math.max(1, parseInt(formData.get('quantity') || '1', 10));
        const variation = {};
        formData.forEach(function(val, key) {
            if (key.indexOf('attribute_') === 0) variation[key] = val;
        });

        cartApi('POST', '/cart/add', {
            product_id: productId,
            variation_id: variationId,
            quantity: quantity,
            variation: variation
        })
        .then(function(snap) {
            renderCartDrawer(snap);
            updateCartBadge(snap.item_count, true);
            showToast('Added to bag · ' + (snap.total_formatted || ''));
            $btn.addClass('is-added').text('✓ Added to bag');
            setTimeout(function() { $btn.removeClass('is-added').html(origHtml); }, 1800);
            openCartDrawer(true);
        })
        .catch(function(err) {
            showToast((err && err.message) || 'Could not add item to bag.');
        })
        .finally(function() {
            $btn.prop('disabled', false).removeClass('is-loading');
        });
    });

    // Archive / Card Quick Add-to-Cart buttons (capture phase prevents WooCommerce's legacy double-request & icon wipe)
    const CART_LOADING_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';
    const CART_CHECK_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

    document.addEventListener('click', function(e) {
        const targetEl = e.target && e.target.closest
            ? e.target.closest('a.add_to_cart_button[data-product_id], button.add_to_cart_button[data-product_id]')
            : null;
        if (!targetEl) return;
        const $btn = $(targetEl);
        if ($btn.hasClass('product_type_variable') || $btn.hasClass('product_type_external')) return;
        const pid = parseInt($btn.attr('data-product_id') || '0', 10);
        if (!pid) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        if ($btn.hasClass('is-loading')) return;

        const isCircle = $btn.hasClass('jl-circle-cart-btn');
        if (!targetEl.dataset.jlOrigHtml) {
            targetEl.dataset.jlOrigHtml = targetEl.innerHTML;
        }
        const origHtml = targetEl.dataset.jlOrigHtml;

        $btn.addClass('is-loading').removeClass('added is-added');
        if (isCircle) {
            targetEl.innerHTML = CART_LOADING_SVG;
        } else {
            $btn.text('Adding...');
        }

        cartApi('POST', '/cart/add', { product_id: pid, quantity: parseInt($btn.attr('data-quantity') || '1', 10) || 1 })
            .then(function(snap) {
                renderCartDrawer(snap);
                updateCartBadge(snap.item_count, true);
                showToast('Added to bag · ' + (snap.total_formatted || ''));
                $btn.addClass('is-added').removeClass('added');
                if (isCircle) {
                    targetEl.innerHTML = CART_CHECK_SVG;
                } else {
                    $btn.text('✓ Added');
                }
                setTimeout(function() {
                    $btn.removeClass('is-added added');
                    targetEl.innerHTML = origHtml;
                }, 1600);
                if (document.body.classList.contains('woocommerce-cart')) {
                    window.location.reload();
                } else {
                    openCartDrawer(true);
                }
            })
            .catch(function(err) {
                showToast((err && err.message) || 'Could not add item.');
                targetEl.innerHTML = origHtml;
            })
            .finally(function() {
                $btn.removeClass('is-loading');
            });
    }, true);

    // 5. Savatcha va Checkout (WooCommerce Blocks) tarjimasi, USD ekvivalenti va UI yaxshilash
    let isUpdatingCartUI = false;

    function syncCartAndCheckoutUI() {
        if (isUpdatingCartUI) return;
        isUpdatingCartUI = true;

        try {
            const cfg = window.jlStoreConfig || {};
            const cartI18n = cfg.cartI18n || {};
            const strings = cartI18n.strings || {};
            const products = cartI18n.products || [];

            // A) Savatcha sarlavhasi yoniga "Katalogga qaytish" tugmasi
            const $entryHeader = $('.woocommerce-cart .entry-header, .woocommerce-checkout .entry-header').first();
            if ($entryHeader.length && !$entryHeader.find('.jl-cart-back-link').length && cartI18n.shopUrl) {
                $entryHeader.addClass('jl-cart-page-head');
                $entryHeader.append('<a href="' + cartI18n.shopUrl + '" class="jl-cart-back-link">' + (cartI18n.backLabel || '←') + '</a>');
            }

            // B) WooCommerce Block UI yozuvlarini tarjima qilish
            const textSelectors = [
                '.wc-block-cart-items__header th span',
                '.wc-block-cart__totals-title',
                '.wc-block-components-totals-coupon-link',
                '.wc-block-components-panel__button > span',
                '.wc-block-components-totals-item__label',
                '.wc-block-cart__submit-button .wc-block-components-button__text',
                '.wc-block-components-checkout-place-order-button .wc-block-components-button__text',
                '.wc-block-cart__empty-cart__title',
                '.wc-block-components-checkout-return-to-cart-button',
                '.wc-block-components-checkout-step__heading h2',
                '.wc-block-components-totals-coupon__button .wc-block-components-button__text',
                '.wp-block-woocommerce-empty-cart-block h2'
            ].join(', ');

            $(textSelectors).each(function() {
                const $el = $(this);
                const txt = $el.text().trim();
                if (strings[txt] && strings[txt] !== txt) {
                    $el.text(strings[txt]);
                }
            });

            // Coupon label/placeholder
            $('.wc-block-components-totals-coupon__input label').each(function() {
                const txt = $(this).text().trim();
                if (strings[txt]) $(this).text(strings[txt]);
            });
            $('.wc-block-components-totals-coupon__input input').each(function() {
                const ph = $(this).attr('placeholder');
                if (ph && strings[ph]) $(this).attr('placeholder', strings[ph]);
            });

            // Remove item tugmasini tarjima qilish
            $('.wc-block-cart-item__remove-link').each(function() {
                const label = strings['Remove item'] || 'Remove';
                $(this).attr('aria-label', label).attr('title', label);
            });

            // C) Mahsulot nomlari va qisqa tavsiflarini tanlangan tilga o'tkazish
            if (products.length) {
                $('.wc-block-cart-items__row, .wc-block-components-order-summary-item').each(function() {
                    const $row = $(this);
                    const $nameEl = $row.find('.wc-block-components-product-name');
                    const href = $nameEl.attr('href') || '';
                    const curName = $nameEl.text().trim();

                    const matched = products.find(function(p) {
                        return (href && p.url && href.indexOf(p.url.replace(/^https?:\/\/[^/]+/, '')) !== -1) ||
                               curName === p.uzName || curName === p.name;
                    });
                    if (matched) {
                        if ($nameEl.text().trim() !== matched.name) {
                            $nameEl.text(matched.name);
                        }
                        const $descEl = $row.find('.wc-block-components-product-metadata__description p, .wc-block-components-product-metadata__description');
                        if ($descEl.length && matched.short && $descEl.first().text().trim() !== matched.short) {
                            $descEl.first().text(matched.short);
                        }
                    }
                });
            }

            // D) Ensure any legacy dual-currency notes are cleared now that WooCommerce is natively USD
            $('.jl-cart-usd-note').remove();

            // E) Footer / Sidebar trust guarantee note
            const $sidebar = $('.wp-block-woocommerce-cart .wc-block-cart__sidebar, .wp-block-woocommerce-checkout .wc-block-checkout__sidebar').first();
            if ($sidebar.length && !$sidebar.find('.jl-cart-trust-bar').length && cartI18n.trustNote) {
                $sidebar.append('<div class="jl-cart-trust-bar">' + cartI18n.trustNote + '</div>');
            }
        } finally {
            isUpdatingCartUI = false;
        }
    }

    const cartRoot = document.querySelector('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout, .woocommerce-cart, .woocommerce-checkout');
    if (cartRoot) {
        syncCartAndCheckoutUI();
        setTimeout(syncCartAndCheckoutUI, 350);
        setTimeout(syncCartAndCheckoutUI, 900);
        let cartSyncTimer = null;
        const cartObserver = new MutationObserver(function() {
            clearTimeout(cartSyncTimer);
            cartSyncTimer = setTimeout(syncCartAndCheckoutUI, 70);
        });
        cartObserver.observe(cartRoot, { childList: true, subtree: true });
    }

    // 6. Top kolleksiyalar tablari (Metropolitan / Victorian / Midnight / Scarlet, delegated)
    let collectionSwitchTimer = null;
    $(document).on('click', '.jl-collections-section .jl-pill-tab', function() {
        const key = $(this).data('collection');
        const banner = $('.jl-collection-banner');
        const data = banner.data('collections');
        if (!data || !data[key]) {
            return;
        }
        const item = data[key];
        $(this).siblings('.jl-pill-tab').removeClass('is-active').attr('aria-selected', 'false');
        $(this).addClass('is-active').attr('aria-selected', 'true');

        banner.addClass('is-switching');
        clearTimeout(collectionSwitchTimer);

        $('#jlCollectionTitle').text(item.label || '');
        if (item.index !== undefined) {
            $('#jlCollectionIndex').text(item.index);
        }
        if (item.subtitle !== undefined) {
            $('#jlCollectionSubtitle').text(item.subtitle);
        }
        if (item.meta !== undefined) {
            $('#jlSpotMeta').text(item.meta);
        }
        if (item.banner_img) {
            $('#jlCollectionBannerImg').attr('src', item.banner_img).attr('alt', item.label || '');
        }
        $('#jlSpotImg').attr('src', item.img || '').attr('alt', item.title || '');
        $('#jlSpotTitle').text(item.title || '');
        $('#jlSpotUzs').text(item.uzs || '');
        $('#jlSpotUsd').text(item.usd || '');
        $('#jlSpotLink').attr('href', item.url || '#');
        if (item.cta) {
            $('#jlSpotLink').text(item.cta);
        }

        collectionSwitchTimer = setTimeout(function() {
            banner.removeClass('is-switching');
        }, 140);
    });

    // 7. "Ilhomlaning" uslub filtri va gorizontal karusel (delegated)
    $(document).on('click', '.jl-inspired-section .jl-style-tab', function() {
        const style = $(this).data('style');
        $(this).siblings('.jl-style-tab').removeClass('is-active');
        $(this).addClass('is-active');

        const cards = $('#jlInspiredTrack .jl-inspired-card');
        let shown = 0;
        if (style === 'all') {
            cards.show();
            shown = cards.length;
        } else {
            cards.each(function() {
                const match = $(this).data('style') === style;
                $(this).toggle(match);
                if (match) shown++;
            });
        }
        $('#jlInspiredEmpty').toggle(shown === 0);
        $('#jlInspiredTrack').scrollLeft(0);
    });

    $(document).on('click', '.jl-carousel-next', function() {
        const track = document.getElementById('jlInspiredTrack');
        if (track) track.scrollBy({ left: 320, behavior: 'smooth' });
    });
    $(document).on('click', '.jl-carousel-prev', function() {
        const track = document.getElementById('jlInspiredTrack');
        if (track) track.scrollBy({ left: -320, behavior: 'smooth' });
    });

    // 8. "Yuqoriga qaytish" tugmasi va Til cookie sinxronizatsiyasi (delegated)
    $(document).on('click', '#jlBackToTop', function() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    $(document).on('click', '.jl-lang-pill, .jl-footer-langs a', function() {
        const href = $(this).attr('href') || '';
        const m = href.match(/[?&]lang=(uz|ru|en)\b/);
        if (m) {
            document.cookie = 'jl_lang=' + m[1] + '; path=/; max-age=2592000';
        }
    });

    // 9. Header "Catalog" tugmasi + Mobile Navigation Slide-Over Drawer
    function openMobileNavDrawer() {
        const $drawer = $('#jlMobileNavDrawer');
        const $backdrop = $('#jlMobileNavBackdrop');
        if (!$drawer.length) return;
        closeWishlistDrawer();
        closeCartDrawer();
        $drawer.addClass('is-open').attr('aria-hidden', 'false');
        $backdrop.addClass('is-open').attr('aria-hidden', 'false');
        $('#jlMobileMenuTrigger').attr('aria-expanded', 'true');
        $('body').addClass('jl-mobile-nav-open');
    }

    function closeMobileNavDrawer() {
        $('#jlMobileNavDrawer').removeClass('is-open').attr('aria-hidden', 'true');
        $('#jlMobileNavBackdrop').removeClass('is-open').attr('aria-hidden', 'true');
        $('#jlMobileMenuTrigger').attr('aria-expanded', 'false');
        $('body').removeClass('jl-mobile-nav-open');
    }

    $(document).on('click', '#jlMobileMenuTrigger', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if ($('#jlMobileNavDrawer').hasClass('is-open')) {
            closeMobileNavDrawer();
        } else {
            openMobileNavDrawer();
        }
    });

    $(document).on('click', '#jlMobileNavClose, #jlMobileNavBackdrop', function(e) {
        e.preventDefault();
        closeMobileNavDrawer();
    });

    $(document).on('click', '#jlMobileNavDrawer a[href]', function() {
        closeMobileNavDrawer();
    });

    $(window).on('resize', function() {
        if (window.innerWidth > 991 && $('#jlMobileNavDrawer').hasClass('is-open')) {
            closeMobileNavDrawer();
        }
    });

    $(document).on('click', '#jlCatalogTrigger', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $dropdown = $(this).closest('.jl-catalog-dropdown');
        const isOpen = $dropdown.toggleClass('is-open').hasClass('is-open');
        $(this).attr('aria-expanded', isOpen ? 'true' : 'false');
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.jl-catalog-dropdown').length) {
            $('.jl-catalog-dropdown.is-open').removeClass('is-open').find('#jlCatalogTrigger').attr('aria-expanded', 'false');
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            $('.jl-catalog-dropdown.is-open').removeClass('is-open').find('#jlCatalogTrigger').attr('aria-expanded', 'false');
            closeMobileNavDrawer();
        }
    });

    // 10. Server-Side Database Filter / Search / Sort / Pagination (URL-synced via PJAX)
    function buildServerFilterUrl() {
        const $sidebar = $('#jlFilterSidebar');
        const baseUrl = ($sidebar.attr('data-base-url') || window.location.pathname).replace(/\/page\/\d+\/?$/, '/');
        const url = new URL(baseUrl, window.location.origin);
        const $form = $('#jlServerFilterForm');
        if (!$form.length) return url.href;

        const q = ($form.find('input[name="jl_q"]').val() || '').trim();
        if (q) url.searchParams.set('jl_q', q);

        const sort = $form.find('input[name="jl_sort"]:checked').val() || 'recommended';
        if (sort && sort !== 'recommended') url.searchParams.set('jl_sort', sort);

        const minP = ($form.find('input[name="jl_min_price"]').val() || '').trim();
        const maxP = ($form.find('input[name="jl_max_price"]').val() || '').trim();
        if (minP) url.searchParams.set('jl_min_price', minP);
        if (maxP) url.searchParams.set('jl_max_price', maxP);

        const groups = {};
        $form.find('.jl-filter-input:checked').each(function() {
            const grp = $(this).data('group');
            if (!groups[grp]) groups[grp] = [];
            groups[grp].push(String($(this).val()));
        });
        Object.keys(groups).forEach(function(grp) {
            url.searchParams.set('jl_' + grp, groups[grp].join(','));
        });

        return url.href;
    }

    function applyServerFilters() {
        const targetUrl = buildServerFilterUrl();
        navigatePjax(targetUrl, true);
    }

    function initDynamicPageComponents() {
        $('.jl-shop-main ul.products').first().children('li.product').each(function(idx) {
            $(this).attr('data-orig-index', idx);
        });

        const $gallery = $('.single-product .woocommerce-product-gallery').first();
        if ($gallery.length) {
            $gallery.css('opacity', '1');
            const rotateLabel = (window.jlStoreConfig && window.jlStoreConfig.rotate360) || '360° Rotate';
            if (!$gallery.find('.jl-single-360-btn').length) {
                const spinSvg = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><polyline points="21 3 21 9 15 9"/></svg>';
                $gallery.append('<button type="button" class="jl-single-360-btn">' + spinSvg + '<span>' + escapeHtml(rotateLabel) + '</span></button>');
            }
            if (!$gallery.find('.jl-single-zoom-btn').length) {
                const zoomSvg = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>';
                $gallery.append('<button type="button" class="jl-single-zoom-btn" aria-label="Expand full screen view">' + zoomSvg + '<span>Inspect</span></button>');
            }
            if (!$gallery.find('.jl-gallery-hint').length) {
                $gallery.append('<div class="jl-gallery-hint" aria-hidden="true">Hover to magnify · Click to view fullscreen</div>');
            }
        }

        const $tabs = $('.single-product .woocommerce-tabs').first();
        if ($tabs.length) {
            const $activeLi = $tabs.find('ul.tabs li.active').first();
            const activeHref = ($activeLi.length ? $activeLi : $tabs.find('ul.tabs li').first().addClass('active')).find('a').attr('href');
            $tabs.find('.woocommerce-Tabs-panel, .panel').hide();
            if (activeHref && $(activeHref).length) {
                $(activeHref).show();
            }
        }

        updateWishlistUI();
        initModernProductDescription();
        initVariationSwatches();
        updateMobileStickyBar();
        prefetchBuybackRates();
        if (window.AurumProduct360 && typeof window.AurumProduct360.initAll === 'function') {
            window.AurumProduct360.initAll();
        }
    }

    initDynamicPageComponents();

    $(document).on('change', '#jlServerFilterForm .jl-filter-input, #jlServerFilterForm input[name="jl_sort"]', applyServerFilters);

    $(document).on('submit', '#jlServerFilterForm', function(e) {
        e.preventDefault();
        applyServerFilters();
    });

    $(document).on('click', '#jlFilterReset, #jlFilterEmptyReset', function() {
        const $sidebar = $('#jlFilterSidebar');
        const baseUrl = ($sidebar.attr('data-base-url') || window.location.pathname).replace(/\/page\/\d+\/?$/, '/');
        navigatePjax(new URL(baseUrl, window.location.origin).href, true);
    });

    $(document).on('click', '.jl-filter-head', function() {
        const $grp = $(this).closest('.jl-filter-group');
        const isOpen = $grp.toggleClass('is-open').hasClass('is-open');
        $(this).attr('aria-expanded', isOpen ? 'true' : 'false');
        $grp.find('.jl-filter-body').slideToggle(120);
    });

    $(document).on('click', '#jlMobileFilterToggle', function() {
        $('#jlFilterSidebar').toggleClass('is-mobile-open');
    });

    // 7. Single Product Share Button
    $(document).on('click', '.jl-share-btn', function(e) {
        e.preventDefault();
        const url = $(this).attr('data-share-url') || window.location.href;
        const title = $(this).attr('data-share-title') || document.title;

        if (navigator.share) {
            navigator.share({ title: title, url: url }).catch(function() {});
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(function() {
                showToast('Link copied to clipboard!');
            }).catch(function() {
                showToast('Share link ready: ' + url);
            });
            return;
        }
        const $temp = $('<input>').val(url).appendTo('body').select();
        try {
            document.execCommand('copy');
            showToast('Link copied to clipboard!');
        } catch (err) {
            showToast('Copy link: ' + url);
        }
        $temp.remove();
    });

    // 7.5 Ask Jeweler (Opens Concierge Popover pre-filled with piece details)
    $(document).on('click', '.jl-ask-jeweler-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const name = $(this).attr('data-product-name') || '';
        const sku = $(this).attr('data-product-sku') || '';
        const $pop = $('#jlConciergePopover');
        const $btn = $('#jlConciergeBtn');
        if ($pop.length) {
            $pop.addClass('is-open').attr('aria-hidden', 'false');
            $btn.attr('aria-expanded', 'true');
            const $msg = $pop.find('textarea[name="message"]');
            if ($msg.length && !$msg.val().trim() && name) {
                const ref = sku ? ' (SKU: ' + sku + ')' : '';
                $msg.val('Hello, I would like to inquire about ' + name + ref + '.');
            }
            const $nameField = $pop.find('input[name="full_name"]');
            if ($nameField.length) {
                setTimeout(function() { $nameField.trigger('focus'); }, 120);
            }
        } else {
            window.location.href = '/contact/';
        }
    });

    // 8. Floating Concierge Popover
    $(document).on('click', '#jlConciergeBtn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $pop = $('#jlConciergePopover');
        const opening = !$pop.hasClass('is-open');
        $pop.toggleClass('is-open', opening).attr('aria-hidden', opening ? 'false' : 'true');
        $(this).attr('aria-expanded', opening ? 'true' : 'false');
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.jl-concierge-wrap, .jl-ask-jeweler-btn').length) {
            $('#jlConciergePopover').removeClass('is-open').attr('aria-hidden', 'true');
            $('#jlConciergeBtn').attr('aria-expanded', 'false');
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            $('#jlConciergePopover').removeClass('is-open');
            $('#jlConciergeBtn').attr('aria-expanded', 'false');
            closeWishlistDrawer();
        }
    });

    // 9. WooCommerce AJAX Add to Cart feedback
    $(document.body).on('added_to_cart', function() {
        showToast('Added to bag!');
    });

    // 10. Sync WooCommerce top ordering select with Sidebar Sort Radios (delegated)
    $(document).on('submit', '.jl-shop-main .woocommerce-ordering', function(e) {
        if ($('#jlFilterSidebar').length) {
            e.preventDefault();
        }
    });
    $(document).on('change', '.jl-shop-main .woocommerce-ordering select', function(e) {
        if (!$('#jlFilterSidebar').length) return;
        e.preventDefault();
        const val = $(this).val();
        let mapped = 'recommended';
        if (val === 'price') mapped = 'price-asc';
        else if (val === 'price-desc') mapped = 'price-desc';
        const $radio = $('#jlFilterSidebar input[name="jl_sort"][value="' + mapped + '"]');
        if ($radio.length) {
            $radio.prop('checked', true).trigger('change');
        }
    });

    // 11. Hover Prefetch + Instant Smooth SPA/PJAX Router (sahifa yangilanmasdan tez o'tish)
    const prefetchedPages = new Map();
    const inflightFetches = new Map();
    const CACHE_TTL_MS = 5 * 60 * 1000;
    const EXCLUDED_PATH_RE = /^\/(wp-admin|wp-login|cart|checkout|my-account|wp-json|feed)/i;

    function normalizePath(p) {
        return (p || '/').replace(/\/+$/, '') || '/';
    }

    function isPjaxEligibleUrl(rawHref) {
        if (!rawHref) return false;
        const trimmed = rawHref.trim();
        if (!trimmed || trimmed.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(trimmed)) return false;

        let url;
        try {
            url = new URL(trimmed, window.location.origin);
        } catch (err) {
            return false;
        }
        if (url.origin !== window.location.origin) return false;
        if (EXCLUDED_PATH_RE.test(url.pathname) || EXCLUDED_PATH_RE.test(window.location.pathname)) return false;
        if (url.search.indexOf('add-to-cart=') !== -1 || url.search.indexOf('action=logout') !== -1) return false;
        if (/\.(pdf|zip|png|jpe?g|webp|svg|css|js)$/i.test(url.pathname)) return false;
        return true;
    }

    function fetchPageHtml(urlStr) {
        const cached = prefetchedPages.get(urlStr);
        if (cached && (Date.now() - cached.ts) < CACHE_TTL_MS) {
            return Promise.resolve(cached.html);
        }
        if (inflightFetches.has(urlStr)) {
            return inflightFetches.get(urlStr);
        }
        const promise = fetch(urlStr, { credentials: 'same-origin' })
            .then(function(res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.text();
            })
            .then(function(html) {
                if (prefetchedPages.size >= 30) {
                    const oldestKey = prefetchedPages.keys().next().value;
                    prefetchedPages.delete(oldestKey);
                }
                prefetchedPages.set(urlStr, { html: html, ts: Date.now() });
                inflightFetches.delete(urlStr);
                return html;
            })
            .catch(function(err) {
                inflightFetches.delete(urlStr);
                throw err;
            });
        inflightFetches.set(urlStr, promise);
        return promise;
    }

    function syncActiveHeaderLinks(targetUrlStr) {
        let targetPath = '/';
        try {
            targetPath = normalizePath(new URL(targetUrlStr, window.location.origin).pathname);
        } catch (e) {}

        $('.jl-nav-list li').each(function() {
            const href = $(this).find('a').attr('href') || '';
            let linkPath = '';
            try { linkPath = normalizePath(new URL(href, window.location.origin).pathname); } catch (e) {}
            $(this).toggleClass('current-menu-item', linkPath === targetPath);
        });

        $('.jl-catalog-menu-item, .jl-mobile-nav-link').each(function() {
            const href = $(this).attr('href') || '';
            let linkPath = '';
            try { linkPath = normalizePath(new URL(href, window.location.origin).pathname); } catch (e) {}
            $(this).toggleClass('is-active', linkPath === targetPath);
        });
    }

    let navToken = 0;
    function navigatePjax(targetUrlStr, pushHistory) {
        const token = ++navToken;
        const $bar = $('#jlTopProgress');
        const $content = $('#content');

        $('.jl-catalog-dropdown.is-open').removeClass('is-open').find('#jlCatalogTrigger').attr('aria-expanded', 'false');
        $('#jlConciergePopover').removeClass('is-open');
        $('#jlConciergeBtn').attr('aria-expanded', 'false');
        closeWishlistDrawer();
        closeCartDrawer();
        closeMobileNavDrawer();

        $bar.removeClass('is-done').addClass('is-loading');
        $content.addClass('jl-content-loading');

        fetchPageHtml(targetUrlStr)
            .then(function(html) {
                if (token !== navToken) return;
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const newContent = doc.getElementById('content');
                const curContent = document.getElementById('content');

                if (!newContent || !curContent) {
                    window.location.href = targetUrlStr;
                    return;
                }

                if (doc.title) {
                    document.title = doc.title;
                }
                if (doc.body && doc.body.className) {
                    document.body.className = doc.body.className;
                }

                // Sync Flagship / Category Hero Banner right after header.jl-header
                const newHero = doc.querySelector('.jl-cat-hero, .jl-home-hero');
                const curHero = document.querySelector('.jl-cat-hero, .jl-home-hero');
                const headerEl = document.querySelector('header.jl-header');
                if (newHero) {
                    const importedHero = document.importNode(newHero, true);
                    if (curHero) {
                        curHero.replaceWith(importedHero);
                    } else if (headerEl && headerEl.parentNode) {
                        headerEl.parentNode.insertBefore(importedHero, headerEl.nextSibling);
                    }
                } else if (curHero) {
                    curHero.remove();
                }

                // Swap main content without full reload
                curContent.innerHTML = newContent.innerHTML;
                curContent.className = newContent.className;

                if (pushHistory) {
                    history.pushState({ jlPjax: true, url: targetUrlStr }, '', targetUrlStr);
                }

                syncActiveHeaderLinks(targetUrlStr);
                initDynamicPageComponents();

                const targetObj = new URL(targetUrlStr, window.location.origin);
                if (targetObj.hash && document.querySelector(targetObj.hash)) {
                    document.querySelector(targetObj.hash).scrollIntoView({ behavior: 'auto' });
                } else {
                    window.scrollTo(0, 0);
                }

                $content.removeClass('jl-content-loading').addClass('jl-content-entered');
                setTimeout(function() { $content.removeClass('jl-content-entered'); }, 220);
            })
            .catch(function() {
                if (token === navToken) {
                    window.location.href = targetUrlStr;
                }
            })
            .finally(function() {
                if (token === navToken) {
                    $bar.removeClass('is-loading').addClass('is-done');
                    setTimeout(function() { $bar.removeClass('is-done'); }, 250);
                }
            });
    }

    // Hover / Touch prefetch (bitta so'rov navbatda, serverni qiynamaydi)
    let hoverPrefetchTimer = null;
    $(document).on('mouseenter', 'a[href]', function() {
        const href = $(this).attr('href');
        if (!isPjaxEligibleUrl(href)) return;
        const fullUrl = new URL(href, window.location.origin).href;
        if (fullUrl === window.location.href || prefetchedPages.has(fullUrl) || inflightFetches.size >= 1) return;

        clearTimeout(hoverPrefetchTimer);
        hoverPrefetchTimer = setTimeout(function() {
            fetchPageHtml(fullUrl).catch(function() {});
        }, 65);
    });

    $(document).on('mouseleave', 'a[href]', function() {
        clearTimeout(hoverPrefetchTimer);
    });

    $(document).on('touchstart', 'a[href]', function() {
        const href = $(this).attr('href');
        if (!isPjaxEligibleUrl(href)) return;
        const fullUrl = new URL(href, window.location.origin).href;
        if (!prefetchedPages.has(fullUrl) && inflightFetches.size < 2) {
            fetchPageHtml(fullUrl).catch(function() {});
        }
    });

    // Click intercept (Ctrl/Meta/Shift yoki _blank emas)
    $(document).on('click', 'a[href]', function(e) {
        if (e.isDefaultPrevented()) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.which === 2 || e.which === 3) return;
        const target = $(this).attr('target');
        if (target && target !== '_self') return;
        if ($(this).is('[download], .ajax_add_to_cart, .add_to_cart_button')) return;

        const href = $(this).attr('href');
        if (href && href.charAt(0) === '#' && href.length > 1 && !$(this).is('#jlHeaderWishlist, #jlMyAccWishStat')) {
            let $anchorTarget = $(href);
            if (!$anchorTarget.length && href === '#jlCollectionsSection') {
                $anchorTarget = $('#jlInspiredSection, #main').first();
            }
            if ($anchorTarget.length) {
                e.preventDefault();
                $anchorTarget.get(0).scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            return;
        }
        if (!isPjaxEligibleUrl(href)) return;

        const fullUrl = new URL(href, window.location.origin).href;
        if (fullUrl === window.location.href) {
            e.preventDefault();
            $('.jl-catalog-dropdown.is-open').removeClass('is-open').find('#jlCatalogTrigger').attr('aria-expanded', 'false');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        e.preventDefault();
        navigatePjax(fullUrl, true);
    });

    window.addEventListener('popstate', function() {
        if (EXCLUDED_PATH_RE.test(window.location.pathname)) {
            window.location.reload();
            return;
        }
        navigatePjax(window.location.href, false);
    });

    // 12. Watches Showcase Rotator (har 4 sekundda rasm almashadi)
    function setWatchSlide($rotator, nextIdx) {
        const $slides = $rotator.find('.jl-watch-slide');
        const $dots = $rotator.find('.jl-watch-dot');
        if (!$slides.length) return;
        const count = $slides.length;
        const idx = ((nextIdx % count) + count) % count;
        $slides.removeClass('is-active').eq(idx).addClass('is-active');
        $dots.removeClass('is-active').eq(idx).addClass('is-active');
        $rotator.data('currentSlide', idx);

        const metaSlides = $rotator.data('slides');
        if (Array.isArray(metaSlides) && metaSlides[idx]) {
            $rotator.find('.jl-watch-caption-title').text(metaSlides[idx].title || '');
            $rotator.find('.jl-watch-caption-sub').text(metaSlides[idx].sub || '');
        }
    }

    function startWatchRotators() {
        if (window._jlWatchRotatorTimer) {
            clearInterval(window._jlWatchRotatorTimer);
        }
        if (!$('.jl-watch-rotator').length) return;
        window._jlWatchRotatorTimer = setInterval(function() {
            $('.jl-watch-rotator').each(function() {
                const $rot = $(this);
                const cur = parseInt($rot.data('currentSlide'), 10) || 0;
                setWatchSlide($rot, cur + 1);
            });
        }, 4000);
    }

    startWatchRotators();

    $(document).on('click', '.jl-watch-dot', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $rot = $(this).closest('.jl-watch-rotator');
        setWatchSlide($rot, parseInt($(this).attr('data-slide-index'), 10) || 0);
        startWatchRotators();
    });

    $(document).on('click', '.jl-watch-prev, .jl-watch-next', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $rot = $(this).closest('.jl-watch-rotator');
        const cur = parseInt($rot.data('currentSlide'), 10) || 0;
        const delta = $(this).hasClass('jl-watch-next') ? 1 : -1;
        setWatchSlide($rot, cur + delta);
        startWatchRotators();
    });

    // Ensure PJAX swaps restart rotator cleanly
    $(window).on('popstate', startWatchRotators);
    const origNavObserver = new MutationObserver(function() {
        if ($('.jl-watch-rotator').length && !window._jlWatchRotatorTimer) {
            startWatchRotators();
        }
    });
    const contentNode = document.getElementById('content');
    if (contentNode) {
        origNavObserver.observe(contentNode, { childList: true });
    }

    // 13. Modern Auth UX: SVG Password Show/Hide, Inline Validation, Strength Meter,
    //     Mobile Tabs, Storefront Auth Modal, Google OAuth Loading & 10% Welcome Coupon Actions
    const EYE_OPEN_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
    const EYE_OFF_SVG  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/></svg>';

    function enhancePasswordInputs(scope) {
        $(scope || document).find('#customer_login input[type="password"], .jl-modal-auth-form input[type="password"], .woocommerce-EditAccountForm input[type="password"], .woocommerce-ResetPassword input[type="password"], .lost_reset_password input[type="password"]').each(function() {
            const $inp = $(this);
            let $wrap = $inp.closest('.password-input');
            if (!$wrap.length) {
                $inp.wrap('<span class="password-input"></span>');
                $wrap = $inp.parent();
            }
            if ($wrap.hasClass('has-jl-toggle')) return;
            $wrap.addClass('has-jl-toggle');
            const $btn = $('<button type="button" class="jl-pw-toggle" aria-label="Show password" aria-pressed="false">' + EYE_OPEN_SVG + '</button>');
            $wrap.append($btn);
        });
    }
    enhancePasswordInputs(document);
    // Re-run briefly after WooCommerce's own password script finishes mounting
    setTimeout(function() { enhancePasswordInputs(document); }, 250);

    // Mount live requirements checklist dynamically on My Account Edit Account New Password input
    if ($('.woocommerce-EditAccountForm input[name="password_1"]').length && !$('#jlEditPwStrength').length) {
        $('.woocommerce-EditAccountForm input[name="password_1"]').closest('.password-input').after(
            '<div class="jl-pw-strength" id="jlEditPwStrength" aria-live="polite" style="margin-top:8px;">' +
                '<div class="jl-pw-strength__bars"><span></span><span></span><span></span><span></span></div>' +
                '<span class="jl-pw-strength__text">Use at least 8 characters with uppercase, lowercase, and numbers</span>' +
                '<ul class="jl-pw-reqs" aria-label="Password requirements">' +
                    '<li data-req="len">At least 8 characters</li>' +
                    '<li data-req="upper">One uppercase (A-Z)</li>' +
                    '<li data-req="lower">One lowercase (a-z)</li>' +
                    '<li data-req="num">One number (0-9)</li>' +
                '</ul>' +
            '</div>'
        );
    }

    $(document).on('click', '.jl-pw-toggle', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const $inp = $btn.closest('.password-input').find('input').first();
        if (!$inp.length) return;
        const showing = $inp.attr('type') === 'text';
        $inp.attr('type', showing ? 'password' : 'text');
        $btn.html(showing ? EYE_OPEN_SVG : EYE_OFF_SVG)
            .attr('aria-label', showing ? 'Show password' : 'Hide password')
            .attr('aria-pressed', showing ? 'false' : 'true');
    });

    // Password Strength Evaluator
    function evalPasswordStrength(pw) {
        const val = String(pw || '');
        const reqs = {
            len: val.length >= 8 && val.length <= 128,
            upper: /[A-Z]/.test(val),
            lower: /[a-z]/.test(val),
            num: /\d/.test(val),
        };
        if (!val) return { score: 0, reqs: reqs, text: 'Use at least 8 characters with uppercase, lowercase, and numbers' };
        let score = 0;
        if (reqs.len) score++;
        if (reqs.upper && reqs.lower) score++;
        if (reqs.num) score++;
        if (/[^A-Za-z0-9]/.test(val) || val.length >= 12) score++;
        if (!reqs.len) score = 1;
        const labels = {
            1: 'Weak — complete all requirements below',
            2: 'Fair — add uppercase, lowercase & numbers',
            3: 'Good — strong password',
            4: 'Strong — excellent account security',
        };
        return { score: Math.max(1, score), reqs: reqs, text: labels[Math.max(1, score)] };
    }

    function updateStrengthMeter($input, $meter) {
        if (!$meter.length) return;
        const res = evalPasswordStrength($input.val());
        $meter.attr('data-score', res.score);
        $meter.find('.jl-pw-strength__text').text(res.text);
        if (res.reqs) {
            Object.keys(res.reqs).forEach(function(key) {
                $meter.find('.jl-pw-reqs li[data-req="' + key + '"]').toggleClass('is-met', Boolean(res.reqs[key]));
            });
        }
    }

    $(document).on('input', '#reg_password', function() {
        updateStrengthMeter($(this), $('#jlRegPwStrength'));
        const $confirm = $('#reg_confirm_password');
        if ($confirm.val()) validateAuthField($confirm);
    });
    $(document).on('input', '#jlModalRegPass', function() {
        updateStrengthMeter($(this), $('#jlModalPwStrength'));
        const $confirm = $('#jlModalRegConfirm');
        if ($confirm.val()) validateAuthField($confirm);
    });
    $(document).on('input', '.woocommerce-EditAccountForm input[name="password_1"]', function() {
        updateStrengthMeter($(this), $('#jlEditPwStrength'));
    });

    // Inline Field Validation Helper
    function setFieldValidity($inp, errorMsg) {
        const $grp = $inp.closest('.jl-field-group, .form-row');
        if (!$grp.length) return !errorMsg;
        let $err = $grp.find('.jl-field-error');
        if (!$err.length) {
            $err = $('<span class="jl-field-error" role="alert" aria-live="polite"></span>');
            $grp.append($err);
        }
        if (errorMsg) {
            $grp.addClass('is-invalid').removeClass('is-valid');
            $inp.attr('aria-invalid', 'true');
            $err.text(errorMsg);
            return false;
        }
        $grp.removeClass('is-invalid');
        if (String($inp.val() || '').trim() !== '') {
            $grp.addClass('is-valid');
        } else {
            $grp.removeClass('is-valid');
        }
        $inp.removeAttr('aria-invalid');
        $err.text('');
        return true;
    }

    function validateAuthField($inp) {
        const name = $inp.attr('name') || '';
        const val = String($inp.val() || '').trim();
        const rawVal = String($inp.val() || '');
        const $form = $inp.closest('form');

        if (name === 'first_name' || name === 'billing_first_name' || name === 'account_first_name') {
            return setFieldValidity($inp, val.length < 2 ? 'Please enter your first name (at least 2 characters).' : '');
        }
        if (name === 'last_name' || name === 'billing_last_name' || name === 'account_last_name') {
            return setFieldValidity($inp, val.length < 2 ? 'Please enter your last name (at least 2 characters).' : '');
        }
        if (name === 'email' || name === 'account_email') {
            const ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
            return setFieldValidity($inp, !ok ? 'Please enter a valid email address.' : '');
        }
        if (name === 'billing_phone') {
            const pNorm = normalizePhoneClient(val);
            if (!pNorm.valid) return setFieldValidity($inp, pNorm.error);
            if (!pNorm.empty) $inp.val(pNorm.display);
            return setFieldValidity($inp, '');
        }
        if (name === 'identifier' || name === 'username') {
            $inp.val(val);
            return setFieldValidity($inp, val.length < 2 ? 'Please enter your email, phone number, or username.' : '');
        }
        if (name === 'password' || name === 'password_1') {
            const isReg = $form.hasClass('register') || $form.attr('id') === 'jlModalRegisterForm' || name === 'password_1';
            if (name === 'password_1' && rawVal === '') return setFieldValidity($inp, '');
            if (isReg) {
                if (rawVal.length < 8) return setFieldValidity($inp, 'Password must be at least 8 characters long.');
                if (!/[A-Z]/.test(rawVal)) return setFieldValidity($inp, 'Password must include at least one uppercase letter (A-Z).');
                if (!/[a-z]/.test(rawVal)) return setFieldValidity($inp, 'Password must include at least one lowercase letter (a-z).');
                if (!/\d/.test(rawVal)) return setFieldValidity($inp, 'Password must include at least one number (0-9).');
            } else if (rawVal.length < 1) {
                return setFieldValidity($inp, 'Please enter your password.');
            }
            return setFieldValidity($inp, '');
        }
        if (name === 'confirm_password' || name === 'password_2') {
            const targetPwName = name === 'password_2' ? 'password_1' : 'password';
            const pwVal = String($form.find('input[name="' + targetPwName + '"]').val() || '');
            if (name === 'password_2' && pwVal === '' && rawVal === '') return setFieldValidity($inp, '');
            if (!rawVal) {
                return setFieldValidity($inp, 'Please confirm your password.');
            }
            if (rawVal !== pwVal) {
                return setFieldValidity($inp, 'Passwords do not match.');
            }
            return setFieldValidity($inp, '');
        }
        return true;
    }

    $(document).on('blur', '#customer_login form input.input-text, .jl-modal-auth-form input, .woocommerce-EditAccountForm input.input-text', function() {
        if ($(this).attr('type') === 'checkbox') return;
        validateAuthField($(this));
    });
    $(document).on('input', '#reg_confirm_password, #jlModalRegConfirm', function() {
        validateAuthField($(this));
    });

    // Native /my-account/ Registration & Login Submit Validation + Loading State
    $(document).on('submit', '#customer_login form.register', function(e) {
        const $form = $(this);
        let allValid = true;
        $form.find('input[name="first_name"], input[name="last_name"], input[name="email"], input[name="billing_phone"], input[name="password"], input[name="confirm_password"]').each(function() {
            if (!validateAuthField($(this))) {
                allValid = false;
            }
        });
        if (!allValid) {
            e.preventDefault();
            const $firstBad = $form.find('.is-invalid input').first();
            if ($firstBad.length) $firstBad.trigger('focus');
            return;
        }
        const $btn = $form.find('button[type="submit"]');
        $btn.addClass('is-loading').text('Creating account...');
    });

    $(document).on('submit', '#customer_login form.login', function(e) {
        const $form = $(this);
        const $user = $form.find('input[name="username"]');
        const $pass = $form.find('input[name="password"]');
        $user.val(String($user.val() || '').trim());
        const ok1 = validateAuthField($user);
        const ok2 = validateAuthField($pass);
        if (!ok1 || !ok2) {
            e.preventDefault();
            return;
        }
        const $btn = $form.find('button[type="submit"]');
        $btn.addClass('is-loading').text('Signing in...');
    });

    $(document).on('submit', '.woocommerce-EditAccountForm', function(e) {
        const $form = $(this);
        let allValid = true;
        $form.find('input[name="account_first_name"], input[name="account_last_name"], input[name="account_email"], input[name="billing_phone"], input[name="password_1"], input[name="password_2"]').each(function() {
            if (!validateAuthField($(this))) allValid = false;
        });
        const newPw = String($form.find('input[name="password_1"]').val() || '');
        const curPw = $form.find('input[name="password_current"]');
        if (newPw !== '' && curPw.length && String(curPw.val() || '') === '') {
            setFieldValidity(curPw, 'Please enter your current password to set a new password.');
            allValid = false;
        }
        if (!allValid) {
            e.preventDefault();
            const $firstBad = $form.find('.is-invalid input').first();
            if ($firstBad.length) $firstBad.trigger('focus');
        }
    });

    // Mobile Segmented Tabs on /my-account/
    function switchAccountMobileTab(mode) {
        const target = mode === 'register' ? 'register' : 'login';
        $('.jl-auth-tab').each(function() {
            const active = $(this).data('auth-tab') === target;
            $(this).toggleClass('is-active', active).attr('aria-selected', active ? 'true' : 'false');
        });
        const $col1 = $('#customer_login > .u-column1');
        const $col2 = $('#customer_login > .u-column2');
        if ($col1.length && $col2.length) {
            $col1.toggleClass('is-mobile-hidden', target !== 'login');
            $col2.toggleClass('is-mobile-hidden', target !== 'register');
        }
    }
    if ($('#customer_login').length) {
        const urlParams = new URLSearchParams(window.location.search);
        const initialMode = (window.location.hash === '#register' || urlParams.get('mode') === 'register') ? 'register' : 'login';
        switchAccountMobileTab(initialMode);
    }
    $(document).on('click', '.jl-auth-tab', function() {
        switchAccountMobileTab($(this).data('auth-tab'));
    });

    // Google OAuth Button Loading State
    $(document).on('click', '.jl-google-btn, .jl-footer-prive__google', function() {
        $(this).addClass('is-loading');
    });

    // Storefront Quick Auth Modal (Open / Close / Switch Tabs / AJAX Submit / Forgot Password)
    function setAuthModalTab(mode, prefillEmail) {
        const target = mode === 'register' ? 'register' : (mode === 'forgot' ? 'forgot' : 'login');
        $('#jlAuthModal .jl-auth-modal__tab').each(function() {
            const tabTarget = target === 'forgot' ? 'login' : target;
            const active = $(this).data('modal-tab') === tabTarget;
            $(this).toggleClass('is-active', active).attr('aria-selected', active ? 'true' : 'false');
        });
        $('#jlAuthModal .jl-auth-modal__pane').each(function() {
            $(this).toggleClass('is-active', $(this).data('modal-pane') === target);
        });
        if (prefillEmail && target === 'login') {
            $('#jlModalLoginEmail').val(prefillEmail).trigger('focus');
        } else if (prefillEmail && target === 'register') {
            $('#jlModalRegEmail').val(prefillEmail);
            $('#jlModalRegFirst').trigger('focus');
        } else if (target === 'forgot') {
            const curLoginId = String($('#jlModalLoginEmail').val() || '').trim();
            if (curLoginId && !$('#jlModalForgotId').val()) {
                $('#jlModalForgotId').val(curLoginId);
            }
            $('#jlModalForgotId').trigger('focus');
        }
    }

    function openAuthModal(mode, prefillEmail) {
        const $modal = $('#jlAuthModal');
        const $bg = $('#jlAuthModalBackdrop');
        if (!$modal.length) {
            let url = (storeCfg.myAccountUrl || '/my-account/') + (mode === 'register' ? '?mode=register' : '');
            if (prefillEmail) {
                url += (url.includes('?') ? '&' : '?') + 'email=' + encodeURIComponent(prefillEmail);
            }
            window.location.href = url;
            return;
        }
        setAuthModalTab(mode || 'login', prefillEmail);
        enhancePasswordInputs($modal);
        $bg.addClass('is-open').attr('aria-hidden', 'false');
        $modal.addClass('is-open').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
    }

    // Pre-fill /my-account/ registration email if routed from footer newsletter
    if ($('#reg_email').length && !$('#reg_email').val()) {
        const qpEmail = new URLSearchParams(window.location.search).get('email');
        if (qpEmail) $('#reg_email').val(qpEmail);
    }

    function closeAuthModal() {
        $('#jlAuthModalBackdrop').removeClass('is-open').attr('aria-hidden', 'true');
        $('#jlAuthModal').removeClass('is-open').attr('aria-hidden', 'true');
        $('body').css('overflow', '');
    }

    $(document).on('click', '[data-open-auth]', function(e) {
        if (!$('#jlAuthModal').length) return;
        e.preventDefault();
        openAuthModal($(this).attr('data-open-auth') || 'login');
    });
    $(document).on('click', '#jlAuthModalClose, #jlAuthModalBackdrop', closeAuthModal);
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $('#jlAuthModal').hasClass('is-open')) {
            closeAuthModal();
        }
    });
    $(document).on('click', '#jlAuthModal .jl-auth-modal__tab, #jlAuthModal [data-modal-tab]', function() {
        setAuthModalTab($(this).data('modal-tab'));
    });
    $(document).on('click', '[data-open-forgot-pane]', function(e) {
        if ($('#jlModalForgotForm').length) {
            e.preventDefault();
            setAuthModalTab('forgot');
        }
    });

    function setButtonLoading($btn, loading, loadingLabel) {
        const def = $btn.attr('data-default-label') || $btn.find('.jl-btn-text').text();
        $btn.toggleClass('is-loading', loading).prop('disabled', loading);
        $btn.find('.jl-btn-text').text(loading ? loadingLabel : def);
    }

    // AJAX Modal Login
    $(document).on('submit', '#jlModalLoginForm', function(e) {
        e.preventDefault();
        const $form = $(this);
        const $alert = $form.find('.jl-modal-alert').removeClass('is-error is-success').empty();
        const $id = $form.find('[name="identifier"]');
        const $pw = $form.find('[name="password"]');
        if (!validateAuthField($id) || !validateAuthField($pw)) return;

        const $btn = $form.find('.jl-auth-submit-btn');
        setButtonLoading($btn, true, 'Signing in...');

        apiRequest('/auth/login', 'POST', {
            identifier: $id.val().trim(),
            password: $pw.val(),
            remember: $form.find('[name="remember"]').is(':checked'),
        }).then(function(res) {
            $alert.addClass('is-success').text('Signed in successfully! Redirecting...');
            window.location.href = (res && res.data && res.data.redirect_url) || storeCfg.myAccountUrl || '/my-account/';
        }).catch(function(err) {
            setButtonLoading($btn, false);
            $alert.addClass('is-error').text((err && err.message) || 'Sign in failed. Please check your email and password.');
        });
    });

    // AJAX Modal Forgot Password
    $(document).on('submit', '#jlModalForgotForm', function(e) {
        e.preventDefault();
        const $form = $(this);
        const $alert = $form.find('.jl-modal-alert').removeClass('is-error is-success').empty();
        const $id = $form.find('[name="identifier"]');
        if (!validateAuthField($id)) return;

        const $btn = $form.find('.jl-auth-submit-btn');
        setButtonLoading($btn, true, 'Sending...');

        apiRequest('/auth/forgot-password', 'POST', {
            identifier: $id.val().trim(),
        }).then(function(res) {
            setButtonLoading($btn, false);
            const msg = (res && res.data && res.data.message) || 'Password reset instructions have been sent if the account exists.';
            $alert.addClass('is-success').text(msg);
            showToast('Password reset link dispatched');
        }).catch(function(err) {
            setButtonLoading($btn, false);
            $alert.addClass('is-error').text((err && err.message) || 'Could not process password reset.');
        });
    });

    // Clean Client-Side + Server-Side Sign Out
    $(document).on('click', '.jl-logout-trigger', function(e) {
        e.preventDefault();
        const href = $(this).attr('href') || storeCfg.myAccountUrl || '/my-account/';
        apiRequest('/auth/logout', 'POST', {}).then(function(res) {
            storeCfg.isLoggedIn = false;
            if (res && res.data && res.data.rest_nonce) storeCfg.restNonce = res.data.rest_nonce;
            try { localStorage.removeItem('jl_wishlist'); localStorage.removeItem('jl_wishlist_items'); } catch (ex) {}
            showToast('Signed out safely');
            window.location.href = storeCfg.myAccountUrl || '/my-account/';
        }).catch(function() {
            window.location.href = href;
        });
    });

    // AJAX Modal Registration (with Strict Duplicate Email/Phone Detection -> Switch to Sign In CTA)
    $(document).on('submit', '#jlModalRegisterForm', function(e) {
        e.preventDefault();
        const $form = $(this);
        const $alert = $form.find('.jl-modal-alert').removeClass('is-error is-success').empty();
        let valid = true;
        $form.find('input[name="first_name"], input[name="last_name"], input[name="email"], input[name="billing_phone"], input[name="password"], input[name="confirm_password"]').each(function() {
            if (!validateAuthField($(this))) valid = false;
        });
        if (!valid) return;

        const emailVal = $form.find('[name="email"]').val().trim();
        const rawPhone = String($form.find('[name="billing_phone"]').val() || '').trim();
        const phoneNorm = normalizePhoneClient(rawPhone);
        const $btn = $form.find('.jl-auth-submit-btn');
        setButtonLoading($btn, true, 'Creating account...');

        apiRequest('/auth/register', 'POST', {
            first_name: $form.find('[name="first_name"]').val().trim(),
            last_name: $form.find('[name="last_name"]').val().trim(),
            email: emailVal,
            billing_phone: (!phoneNorm.empty && phoneNorm.valid) ? phoneNorm.display : rawPhone,
            password: $form.find('[name="password"]').val(),
            confirm_password: $form.find('[name="confirm_password"]').val(),
        }).then(function(res) {
            const code = res && res.data && res.data.welcome_discount && res.data.welcome_discount.code;
            const shopUrl = storeCfg.shopUrl || (document.getElementById('jlRegSuccessModal') && document.getElementById('jlRegSuccessModal').getAttribute('data-shop-url')) || '/shop/';
            setButtonLoading($btn, false);
            $('#jlAuthModal, #jlAuthModalBackdrop').removeClass('is-open').attr('aria-hidden', 'true');
            if (typeof window.jlOpenRegistrationSuccessModal === 'function') {
                window.jlOpenRegistrationSuccessModal(code || '', shopUrl);
            } else {
                $alert.addClass('is-success').text("Registration successful! Your 10% welcome discount is now active.");
                setTimeout(function() {
                    window.location.href = (res && res.data && res.data.redirect_url) || storeCfg.myAccountUrl || '/my-account/';
                }, 550);
            }
        }).catch(function(err) {
            setButtonLoading($btn, false);
            const payload = (err && err.payload) || {};
            if (payload.field_errors) {
                Object.keys(payload.field_errors).forEach(function(k) {
                    const $f = $form.find('[name="' + k + '"]');
                    if ($f.length) setFieldValidity($f, payload.field_errors[k]);
                });
            }
            if (payload.existing_email) {
                $alert.addClass('is-error').html(
                    '<div>' + escapeHtml(err.message) + '</div>' +
                    '<button type="button" class="jl-modal-switch-cta" id="jlModalSwitchToLogin">Sign in with ' + escapeHtml(emailVal) + ' →</button>'
                );
                $alert.find('#jlModalSwitchToLogin').on('click', function() {
                    setAuthModalTab('login', emailVal);
                });
            } else {
                $alert.addClass('is-error').text((err && err.message) || 'Registration could not be completed. Please review the form.');
            }
        });
    });

    // 1-Click Copy 10% Welcome Discount Code & 1-Click Apply in Cart
    $(document).on('click', '.jl-welcome-copy-btn', function(e) {
        e.preventDefault();
        const code = $(this).attr('data-copy-code') || '';
        if (!code) return;
        const $btn = $(this);
        const orig = $btn.text();
        const done = function() {
            $btn.text('Copied!');
            showToast('10% Welcome code ' + code + ' copied!');
            setTimeout(function() { $btn.text(orig); }, 1800);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(done).catch(done);
        } else {
            const $t = $('<input>').val(code).appendTo('body').select();
            try { document.execCommand('copy'); } catch (err) {}
            $t.remove();
            done();
        }
    });

    $(document).on('click', '.jl-apply-welcome-btn', function(e) {
        e.preventDefault();
        const $btn = $(this).prop('disabled', true).text('Applying...');
        apiRequest('/auth/welcome-discount/apply', 'POST', {}).then(function(res) {
            showToast((res && res.data && res.data.message) || '10% Welcome Discount applied!');
            window.location.reload();
        }).catch(function(err) {
            $btn.prop('disabled', false).text('Apply 10% Off');
            showToast((err && err.message) || 'Could not apply welcome coupon.');
        });
    });

    // Footer Newsletter -> 10% Welcome Discount & Registration Flow
    $(document).on('submit', '#jlFooterNewsletterForm', function(e) {
        e.preventDefault();
        const $form = $(this);
        const $email = $form.find('input[name="email"]');
        const $feedback = $form.find('.jl-footer-newsletter-feedback').removeClass('is-error is-success').empty();
        const emailVal = String($email.val() || '').trim();
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
            $feedback.addClass('is-error').text('Please enter a valid email address.');
            $email.trigger('focus');
            return;
        }

        const $btn = $form.find('.jl-footer-newsletter-btn');
        setButtonLoading($btn, true, 'Subscribing...');

        apiRequest('/newsletter/subscribe', 'POST', { email: emailVal }).then(function(res) {
            setButtonLoading($btn, false);
            const data = (res && res.data) || {};
            $feedback.addClass('is-success').text(data.message || 'Subscribed!');
            showToast(data.message || 'Subscribed to newsletter!');

            if (data.existing_account) {
                if (!storeCfg.isLoggedIn && $('#jlAuthModal').length) {
                    setTimeout(function() { openAuthModal('login', emailVal); }, 350);
                }
            } else if (data.open_register && !storeCfg.isLoggedIn) {
                if ($('#jlAuthModal').length) {
                    setTimeout(function() { openAuthModal('register', emailVal); }, 350);
                } else if (data.redirect_url) {
                    window.location.href = data.redirect_url;
                }
            }
        }).catch(function(err) {
            setButtonLoading($btn, false);
            $feedback.addClass('is-error').text((err && err.message) || 'Could not complete newsletter signup.');
        });
    });
});
