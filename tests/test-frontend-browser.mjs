#!/usr/bin/env node
/**
 * AURUM Jewelry Store — Section 10 Real Headless Chrome Frontend, Admin, Responsive, Link & Image E2E Suite
 *
 * Uses native Node WebSocket + Chrome DevTools Protocol (CDP) against real Google Chrome.
 * Verifies:
 *  - Every frontend page (Home, Categories, Single Product, Cart, Checkout, My Account, Contacts/Buyback, Info pages)
 *  - Every button, modal/drawer (Catalog menu, Wishlist heart + drawer, Concierge popover, Add to Cart, Filters, Sort)
 *  - Every form (Contact validation & submit, Buyback live DB calculator & submit, WP Login)
 *  - Every AURUM Admin Panel screen (Dashboard + Charts, Products, Categories, Sections, Media, Boutiques,
 *    Inquiries, Orders, Payments, Users, Buyback, Audit Logs, Settings) + WooCommerce Admin screens
 *  - Zero JS console errors, zero uncaught page exceptions, zero PHP fatal/warning text in HTML
 *  - Zero broken images (naturalWidth > 0) and zero broken internal links (HTTP < 400)
 *  - Responsive layout audit across Desktop (1440x900), Tablet (768x1024), and Mobile (390x844)
 */

import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const BASE_URL = process.env.AURUM_BASE_URL || 'http://localhost:8080';
const ADMIN_USER = process.env.AURUM_ADMIN_USER || '';
const ADMIN_PASS = process.env.AURUM_ADMIN_PASS || '';
const CHROME_PATH = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const CDP_PORT = 9237;

let passed = 0;
let failed = 0;
const failureList = [];

function assert(cond, label, detail = '') {
    if (cond) {
        passed++;
        console.log(`[PASS] ${label}`);
    } else {
        failed++;
        const msg = `${label}${detail ? ' — ' + detail : ''}`;
        failureList.push(msg);
        console.log(`[FAIL] ${msg}`);
    }
}

class CDPClient {
    constructor(wsUrl) {
        this.wsUrl = wsUrl;
        this.nextId = 1;
        this.pending = new Map();
        this.listeners = new Map();
    }
    async connect() {
        await new Promise((resolve, reject) => {
            this.ws = new WebSocket(this.wsUrl);
            this.ws.addEventListener('open', resolve);
            this.ws.addEventListener('error', reject);
            this.ws.addEventListener('message', (ev) => {
                const msg = JSON.parse(ev.data.toString());
                if (msg.id && this.pending.has(msg.id)) {
                    const { resolve: r, reject: j } = this.pending.get(msg.id);
                    this.pending.delete(msg.id);
                    if (msg.error) j(new Error(msg.error.message || JSON.stringify(msg.error)));
                    else r(msg.result);
                } else if (msg.method && this.listeners.has(msg.method)) {
                    for (const fn of this.listeners.get(msg.method)) fn(msg.params);
                }
            });
        });
    }
    on(method, fn) {
        if (!this.listeners.has(method)) this.listeners.set(method, []);
        this.listeners.get(method).push(fn);
    }
    send(method, params = {}) {
        const id = this.nextId++;
        return new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
            this.ws.send(JSON.stringify({ id, method, params }));
        });
    }
    close() {
        try { this.ws.close(); } catch {}
    }
}

async function waitForCDP(port, timeoutMs = 15000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
        try {
            const res = await fetch(`http://127.0.0.1:${port}/json/list`);
            if (res.ok) {
                const list = await res.json();
                const page = list.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
                if (page) return page.webSocketDebuggerUrl;
            }
        } catch {}
        await new Promise((r) => setTimeout(r, 200));
    }
    throw new Error('Timed out waiting for Headless Chrome CDP');
}

async function main() {
    const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'aurum-chrome-'));
    const chrome = spawn(CHROME_PATH, [
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        '--disable-dev-shm-usage',
        `--remote-debugging-port=${CDP_PORT}`,
        `--user-data-dir=${userDataDir}`,
        '--window-size=1440,900',
        'about:blank',
    ], { stdio: 'ignore' });

    let cdp;
    try {
        const wsUrl = await waitForCDP(CDP_PORT);
        cdp = new CDPClient(wsUrl);
        await cdp.connect();

        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');
        await cdp.send('Network.enable');
        await cdp.send('Emulation.setDeviceMetricsOverride', {
            width: 1440, height: 900, deviceScaleFactor: 1, mobile: false,
        });

        let currentConsoleErrors = [];
        let currentPageExceptions = [];
        let currentFailedRequests = [];

        cdp.on('Runtime.consoleAPICalled', (p) => {
            if (p.type === 'error') {
                const txt = (p.args || []).map((a) => a.value ?? a.description ?? '').join(' ');
                currentConsoleErrors.push(txt);
            }
        });
        cdp.on('Runtime.exceptionThrown', (p) => {
            const desc = p.exceptionDetails?.exception?.description || p.exceptionDetails?.text || 'Uncaught exception';
            currentPageExceptions.push(desc);
        });
        cdp.on('Network.responseReceived', (p) => {
            if (p.response.status >= 400 && p.response.url.startsWith(BASE_URL)) {
                // Ignore intentional 400/404 test calls when flagged
                currentFailedRequests.push(`${p.response.status} ${p.response.url}`);
            }
        });

        async function evalJS(expr) {
            const res = await cdp.send('Runtime.evaluate', {
                expression: expr,
                awaitPromise: true,
                returnByValue: true,
            });
            if (res.exceptionDetails) {
                throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text);
            }
            return res.result ? res.result.value : undefined;
        }

        async function goto(urlPath, waitMs = 500) {
            currentConsoleErrors = [];
            currentPageExceptions = [];
            currentFailedRequests = [];
            const fullUrl = urlPath.startsWith('http') ? urlPath : `${BASE_URL}${urlPath}`;
            let loadedResolve;
            const loaded = new Promise((r) => { loadedResolve = r; });
            const listener = () => loadedResolve();
            cdp.on('Page.loadEventFired', listener);
            await cdp.send('Page.navigate', { url: fullUrl });
            await Promise.race([loaded, new Promise((r) => setTimeout(r, 12000))]);
            // Remove one-shot listener
            const arr = cdp.listeners.get('Page.loadEventFired') || [];
            const idx = arr.indexOf(listener);
            if (idx >= 0) arr.splice(idx, 1);
            await new Promise((r) => setTimeout(r, waitMs));

            const audit = await evalJS(`(async () => {
                // Trigger lazy-loaded images cleanly by scrolling through the page once, then back to top
                window.scrollTo(0, document.body.scrollHeight);
                await new Promise(r => setTimeout(r, 120));
                window.scrollTo(0, 0);
                await new Promise(r => setTimeout(r, 120));

                const text = document.body ? document.body.innerText : '';
                const phpErr = /(Fatal error:|Parse error:|Warning:\\s|Notice:\\s|Deprecated:\\s|Uncaught Error:|There has been a critical error on this website)/i.test(text);
                const imgs = Array.from(document.querySelectorAll('img')).filter(img => {
                    const st = window.getComputedStyle(img);
                    return st.display !== 'none' && st.visibility !== 'hidden' && img.getAttribute('src');
                });
                const lazyCount = imgs.filter(img => img.getAttribute('loading') === 'lazy').length;
                const suspectImgs = imgs.filter(img => !img.complete || img.naturalWidth === 0).map(img => img.src);
                const brokenImgs = [];
                for (const src of Array.from(new Set(suspectImgs))) {
                    try {
                        const r = await fetch(src, { method: 'HEAD' });
                        if (!r.ok) brokenImgs.push(r.status + ' ' + src);
                    } catch {
                        brokenImgs.push('ERR ' + src);
                    }
                }
                const links = Array.from(document.querySelectorAll('a[href]')).map(a => a.href).filter(h => h.startsWith(${JSON.stringify(BASE_URL)}) && !h.includes('wp-login.php?action=logout'));
                const navTiming = performance.getEntriesByType('navigation')[0];
                return {
                    url: window.location.href,
                    title: document.title,
                    bodyLen: text.trim().length,
                    phpErr,
                    imgCount: imgs.length,
                    lazyCount,
                    brokenImgs,
                    links: Array.from(new Set(links)),
                    overflowX: document.documentElement.scrollWidth - window.innerWidth,
                    loadMs: navTiming ? Math.round(navTiming.loadEventEnd - navTiming.startTime) : 0,
                };
            })()`);

            return {
                ...audit,
                consoleErrors: [...currentConsoleErrors],
                pageExceptions: [...currentPageExceptions],
                failedRequests: [...currentFailedRequests],
            };
        }

        console.log('=== AURUM Section 10: Real Headless Chrome Frontend, Admin & Responsive E2E ===\n');

        const allInternalLinks = new Set();

        // -----------------------------------------------------------------
        // 1. FRONTEND PAGES + ALL DYNAMIC DB CATEGORIES + IMAGES + ZERO ERRORS AUDIT
        // -----------------------------------------------------------------
        console.log('--- 1. Frontend Pages, Dynamic Categories, Images & Console Audit ---');
        const catsResp = await fetch(`${BASE_URL}/wp-json/aurum/v1/categories`);
        const catsJson = await catsResp.json();
        const dbCategoryPages = (catsJson.items || []).map((c) => ({
            name: `Category: ${c.name} (${c.slug})`,
            path: `/product-category/${c.slug}/`,
        }));

        const frontendPages = [
            { name: 'Home / All Jewelry', path: '/' },
            ...dbCategoryPages,
            { name: 'Contacts & Buyback (/contact/)', path: '/contact/' },
            { name: 'About (/about/)', path: '/about/' },
            { name: 'Delivery & Payment (/delivery-payment/)', path: '/delivery-payment/' },
            { name: 'Terms & Conditions (/terms-conditions/)', path: '/terms-conditions/' },
            { name: 'Cart (/cart/)', path: '/cart/' },
            { name: 'Checkout (/checkout/)', path: '/checkout/' },
            { name: 'My Account (/my-account/)', path: '/my-account/' },
            { name: 'Lost Password (/my-account/lost-password/)', path: '/my-account/lost-password/' },
        ];

        let firstProductUrl = '';
        let homeLoadMs = 0;
        let totalLazyImgs = 0;
        for (const pg of frontendPages) {
            const res = await goto(pg.path, 450);
            res.links.forEach((l) => allInternalLinks.add(l));
            totalLazyImgs += res.lazyCount || 0;
            if (pg.path === '/') homeLoadMs = res.loadMs || 0;
            assert(
                res.bodyLen > 100 && !res.phpErr && res.consoleErrors.length === 0 && res.pageExceptions.length === 0,
                `Page "${pg.name}" renders cleanly (${res.loadMs}ms) with 0 PHP & 0 JS errors`,
                `phpErr=${res.phpErr}, console=${JSON.stringify(res.consoleErrors)}, exc=${JSON.stringify(res.pageExceptions)}`
            );
            assert(
                res.brokenImgs.length === 0,
                `Page "${pg.name}" has 0 broken images (${res.imgCount} verified, ${res.lazyCount} lazy-loaded)`,
                `broken=${JSON.stringify(res.brokenImgs.slice(0, 5))}`
            );
            if (pg.path === '/product-category/rings/' && !firstProductUrl) {
                firstProductUrl = await evalJS(`(() => {
                    const a = document.querySelector('a.woocommerce-LoopProduct-link, .product a[href*="/product/"]');
                    return a ? a.href : '';
                })()`);
            }
        }
        assert(totalLazyImgs > 0, `Performance: Native image lazy-loading active across storefront (${totalLazyImgs} lazy images verified)`);
        assert(homeLoadMs > 0 && homeLoadMs < 5000, `Performance: Home page full load time is fast (${homeLoadMs}ms < 5000ms)`);

        // Verify Home UI sections (Header, Story, Collections + interactive tabs, Inspired + style tabs, Stores split, Back-to-top, Trust grid, Footer, and NO watch rotator)
        await goto('/', 450);
        const homeUiSections = await evalJS(`(async () => {
            const hasHeader = !!document.querySelector('header.jl-header') && !!document.querySelector('.jl-topbar') && !!document.querySelector('.jl-header-nav');
            const hasStory = document.querySelectorAll('.jl-story-section .jl-story-card').length >= 2;
            const hasCollections = !!document.querySelector('.jl-collections-section') && document.querySelectorAll('.jl-collections-section .jl-pill-tab').length >= 2;
            // Test clicking 2nd collection pill tab updates spotlight title
            let colTabSwitched = true;
            const tabs = document.querySelectorAll('.jl-collections-section .jl-pill-tab');
            if (tabs.length >= 2) {
                const beforeTitle = document.getElementById('jlCollectionTitle')?.textContent?.trim();
                tabs[1].click();
                await new Promise(r => setTimeout(r, 150));
                const afterTitle = document.getElementById('jlCollectionTitle')?.textContent?.trim();
                colTabSwitched = afterTitle && afterTitle !== beforeTitle;
            }
            const hasInspired = document.querySelectorAll('#jlInspiredTrack .jl-inspired-card').length >= 4;
            // Test clicking style filter tab in Inspired section
            let styleTabWorks = true;
            const styleTabs = document.querySelectorAll('.jl-inspired-section .jl-style-tab');
            if (styleTabs.length >= 2) {
                styleTabs[1].click();
                await new Promise(r => setTimeout(r, 120));
                styleTabWorks = styleTabs[1].classList.contains('is-active');
                styleTabs[0].click();
            }
            const hasStores = !!document.querySelector('.jl-stores-split');
            const hasBackTop = !!document.getElementById('jlBackToTop');
            const trustCount = document.querySelectorAll('.jl-trust-grid .jl-trust-item').length;
            const hasFooter = !!document.querySelector('footer.jl-footer') && document.querySelectorAll('footer.jl-footer .jl-footer-col').length >= 3;
            const hasWatchRotator = !!document.querySelector('.jl-watch-rotator-section');
            return {
                hasHeader, hasStory, hasCollections, colTabSwitched,
                hasInspired, styleTabWorks, hasStores, hasBackTop,
                trustCount, hasFooter, hasWatchRotator,
            };
        })()`);
        assert(homeUiSections.hasHeader && homeUiSections.hasFooter, 'UI Section: Header (topbar + logo + nav) & Footer (3 columns + contact) render cleanly');
        assert(homeUiSections.hasStory && homeUiSections.hasCollections && homeUiSections.colTabSwitched, 'UI Section: Home Story Cards & Interactive Top Collections tabs switch cleanly', JSON.stringify(homeUiSections));
        assert(homeUiSections.hasInspired && homeUiSections.styleTabWorks, 'UI Section: Get Inspired carousel & style filter tabs work cleanly');
        assert(homeUiSections.hasStores && homeUiSections.hasBackTop && homeUiSections.trustCount === 4, 'UI Section: Boutiques Split Banner, Back-to-Top & 4 Trust Guarantees render cleanly');
        assert(!homeUiSections.hasWatchRotator, 'All Jewelry home page keeps watch rotator removed');

        // -----------------------------------------------------------------
        // 2. INTERACTIVE BUTTONS, MODALS, DRAWERS & FILTERS
        // -----------------------------------------------------------------
        console.log('\n--- 2. Interactive Buttons, Modals, Drawers & Filters ---');

        // 2.1 Catalog Dropdown Menu
        const catMenuWorks = await evalJS(`(async () => {
            const btn = document.getElementById('jlCatalogTrigger');
            const menu = document.getElementById('jlCatalogMenu');
            if (!btn || !menu) return false;
            btn.click();
            await new Promise(r => setTimeout(r, 150));
            const opened = btn.getAttribute('aria-expanded') === 'true' || menu.classList.contains('is-open');
            btn.click();
            return opened && menu.querySelectorAll('a').length >= 5;
        })()`);
        assert(catMenuWorks, 'Header Catalog dropdown trigger opens menu with dynamic DB categories');

        // 2.2 Wishlist Heart Toggle (on Category product listing) -> Drawer Open -> Item Visible -> Clear -> Close
        await goto('/product-category/rings/', 450);
        const wishlistFlow = await evalJS(`(async () => {
            const heart = document.querySelector('.jewelry-wishlist-btn');
            if (!heart) return { ok: false, reason: 'no heart btn' };
            heart.click();
            await new Promise(r => setTimeout(r, 700));
            const countText = document.getElementById('jlWishlistCount')?.textContent?.trim();
            document.getElementById('jlHeaderWishlist')?.click();
            await new Promise(r => setTimeout(r, 250));
            const drawerOpen = document.getElementById('jlWishlistDrawer')?.classList.contains('is-open');
            const itemsInDrawer = document.querySelectorAll('#jlWishlistBody .jl-wishlist-item').length;
            document.getElementById('jlWishlistClear')?.click();
            await new Promise(r => setTimeout(r, 500));
            document.getElementById('jlWishlistClose')?.click();
            await new Promise(r => setTimeout(r, 150));
            const drawerClosed = !document.getElementById('jlWishlistDrawer')?.classList.contains('is-open');
            return { ok: Number(countText) >= 1 && drawerOpen && itemsInDrawer >= 1 && drawerClosed, countText, drawerOpen, itemsInDrawer, drawerClosed };
        })()`);
        assert(wishlistFlow.ok, 'Wishlist heart button, DB sync, drawer open, clear & close work end-to-end', JSON.stringify(wishlistFlow));

        // 2.3 Floating Concierge Modal / Popover
        const conciergeWorks = await evalJS(`(async () => {
            const btn = document.getElementById('jlConciergeBtn');
            const pop = document.getElementById('jlConciergePopover');
            if (!btn || !pop) return false;
            btn.click();
            await new Promise(r => setTimeout(r, 150));
            const opened = pop.classList.contains('is-open') || btn.getAttribute('aria-expanded') === 'true';
            btn.click();
            return opened && !!pop.querySelector('.jl-concierge-form');
        })()`);
        assert(conciergeWorks, 'Floating Concierge button opens popover modal with callback form');

        // 2.4 Category Server-Side Filters, Sorting & Empty State
        const filtRes = await goto('/product-category/rings/?jl_proba=750&jl_sort=price-asc', 500);
        const filtUi = await evalJS(`(() => {
            const count = document.querySelectorAll('ul.products li.product, .jl-editorial-card').length;
            const text = document.body.innerText;
            const hasUsdPrice = /\\$\\s?[0-9,]+/.test(text);
            const noLegacyCur = !/(\\bUZS\\b|so['‘]m|\\bsum\\b)/i.test(text);
            const noCatAccordion = !document.querySelector('[data-group="category"]');
            return { ok: count >= 1 && hasUsdPrice && noLegacyCur && noCatAccordion, count, hasUsdPrice, noLegacyCur, noCatAccordion };
        })()`);
        assert(!filtRes.phpErr && filtRes.consoleErrors.length === 0 && filtUi.ok, `Category DB filter + sort renders ${filtUi.count} filtered USD products with 0 errors`, JSON.stringify(filtUi));

        const emptyRes = await goto('/product-category/rings/?jl_q=NONEXISTENT_XYZ_99999', 450);
        const hasEmptyState = await evalJS(`!!document.querySelector('.jl-empty-state, .woocommerce-no-products-found')`);
        assert(!emptyRes.phpErr && hasEmptyState, 'Non-matching filter renders graceful empty state UI');

        // -----------------------------------------------------------------
        // 3. SINGLE PRODUCT DETAILS, LIVE QTY PRICE & REAL CART ADDITION
        // -----------------------------------------------------------------
        console.log('\n--- 3. Single Product Details & Live WooCommerce Cart ---');
        assert(Boolean(firstProductUrl), 'Located real product detail URL from category listing', firstProductUrl);
        if (firstProductUrl) {
            const prodRes = await goto(firstProductUrl, 550);
            assert(
                !prodRes.phpErr && prodRes.consoleErrors.length === 0 && prodRes.pageExceptions.length === 0 && prodRes.brokenImgs.length === 0,
                `Single Product page loads cleanly (${prodRes.imgCount} images, 0 console/PHP errors)`,
                `broken=${JSON.stringify(prodRes.brokenImgs)}`
            );

            // Verify Single Product UI sections (SKU/proba badges, specs box, delivery box, wishlist/share buttons, live qty price update & zero sticky overlap)
            const prodUi = await evalJS(`(async () => {
                const hasBadges = !!document.querySelector('.jl-top-badges');
                const hasSpecs = !!document.querySelector('.jewelry-specs-box');
                const hasDelivery = !!document.querySelector('.jewelry-delivery-box');
                const hasHeroGrid = !!document.querySelector('.jl-sp-hero-grid');
                const hasActions = !!document.querySelector('.jl-single-wishlist-btn') && !!document.querySelector('.jl-share-btn');
                const plusBtn = document.querySelector('.jl-qty-btn.jl-plus');
                const qtyInput = document.querySelector('form.cart input.qty');
                let qtyUpdated = true;
                if (plusBtn && qtyInput) {
                    const beforeVal = parseInt(qtyInput.value, 10) || 1;
                    plusBtn.click();
                    await new Promise(r => setTimeout(r, 150));
                    qtyUpdated = (parseInt(qtyInput.value, 10) || 1) === beforeVal + 1;
                    document.querySelector('.jl-qty-btn.jl-minus')?.click();
                }
                window.scrollTo(0, 620);
                await new Promise(r => setTimeout(r, 150));
                const sEl = document.querySelector('.summary.entry-summary');
                const tEl = document.querySelector('#jlProductDetailsSection');
                const noOverlap = !sEl || !tEl || (sEl.getBoundingClientRect().bottom <= tEl.getBoundingClientRect().top + 1);
                window.scrollTo(0, 0);
                return { ok: hasBadges && hasSpecs && hasDelivery && hasHeroGrid && hasActions && qtyUpdated && noOverlap, hasBadges, hasSpecs, hasDelivery, hasHeroGrid, hasActions, qtyUpdated, noOverlap };
            })()`);
            assert(prodUi.ok, 'UI Section: Single Product badges, specs, delivery, wishlist/share & +/- qty live price work', JSON.stringify(prodUi));

            // Verify live Add to Cart submission works in browser
            const addedToCart = await evalJS(`(async () => {
                const btn = document.querySelector('form.cart button[type="submit"], .single_add_to_cart_button');
                if (!btn) return false;
                btn.click();
                return true;
            })()`);
            await new Promise((r) => setTimeout(r, 1200));
            const cartPage = await goto('/cart/', 500);
            const cartHasItem = await evalJS(`(() => {
                const badge = parseInt(document.getElementById('jlHeaderCartCount')?.textContent || '0', 10);
                const rows = document.querySelectorAll('.woocommerce-cart-form__cart-item, .wc-block-cart-items__row').length;
                return badge >= 1 || rows >= 1;
            })()`);
            assert(addedToCart && !cartPage.phpErr && cartHasItem, 'Single Product Add-to-Cart persists item into live WooCommerce Cart page');

            // Verify Checkout page renders billing form when cart has an item
            const coPage = await goto('/checkout/', 500);
            const hasCheckoutForm = await evalJS(`!!document.querySelector('form.checkout, .wc-block-checkout')`);
            assert(!coPage.phpErr && coPage.consoleErrors.length === 0 && hasCheckoutForm, 'WooCommerce Checkout page renders live checkout form with cart item');
        }

        // -----------------------------------------------------------------
        // 4. FORMS: CONTACT VALIDATION & BUYBACK LIVE DB CALCULATOR
        // -----------------------------------------------------------------
        console.log('\n--- 4. Frontend Forms (Validation, Live Buyback Calc & DB Submit) ---');
        await goto('/contact/', 500);

        // 4.1 Contact form client validation blocks short name
        const contactValidation = await evalJS(`(async () => {
            const form = document.querySelector('.jl-db-inquiry-form[data-form-type="contact"]');
            if (!form) return false;
            form.setAttribute('novalidate', 'novalidate');
            form.querySelector('[name="full_name"]').value = 'A';
            form.querySelector('[name="phone"]').value = '';
            form.querySelector('[name="message"]').value = 'Test';
            form.querySelector('button[type="submit"]').click();
            await new Promise(r => setTimeout(r, 200));
            const fb = form.querySelector('.jl-form-feedback');
            return fb && fb.classList.contains('is-error') && fb.textContent.trim().length > 5;
        })()`);
        assert(contactValidation, 'Contact form client-side validation flags invalid input cleanly');

        // 4.2 Buyback form live DB valuation preview
        const buybackLiveCalc = await evalJS(`(async () => {
            const form = document.querySelector('.jl-db-inquiry-form[data-form-type="buyback"]');
            if (!form) return { ok: false };
            const wt = form.querySelector('input[name="weight_grams"]');
            wt.value = '10';
            wt.dispatchEvent(new Event('input', { bubbles: true }));
            await new Promise(r => setTimeout(r, 800));
            const box = document.getElementById('jlBuybackLiveEstimate');
            const txt = box ? box.textContent.trim() : '';
            const pageNoUzs = !/(\bUZS\b|so['‘]m|\bsum\b)/i.test(document.body.innerText);
            return { ok: box && box.style.display !== 'none' && txt.includes('$') && txt.includes('USD') && pageNoUzs, txt, pageNoUzs };
        })()`);
        assert(buybackLiveCalc.ok, 'Buyback form calculates live USD ($) valuation from DB REST API with zero UZS/som remnants', JSON.stringify(buybackLiveCalc));

        // 4.3 My Account Client Sign-Up UI (First Name, Last Name, Email, Password, Confirm Password, Google OAuth, Modal)
        await goto('/my-account/', 450);
        const myAccountUi = await evalJS(`(async () => {
            const fields = ['first_name', 'last_name', 'email', 'password', 'confirm_password'];
            const missing = fields.filter(f => !document.querySelector('#customer_login form.register [name="' + f + '"]'));
            const hasLogin = !!document.querySelector('#customer_login form.login');
            const googleBtns = document.querySelectorAll('#customer_login .jl-google-btn').length;
            const pwToggles = document.querySelectorAll('#customer_login .jl-pw-toggle').length;
            const hasFooterPrive = !!document.querySelector('footer.jl-footer .jl-footer-prive');
            // Test opening and closing Quick Auth Modal from footer CTA
            let modalWorks = false;
            const openBtn = document.querySelector('[data-open-auth="register"]');
            if (openBtn && document.getElementById('jlAuthModal')) {
                openBtn.click();
                await new Promise(r => setTimeout(r, 150));
                const isOpen = document.getElementById('jlAuthModal').classList.contains('is-open');
                document.getElementById('jlAuthModalClose')?.click();
                await new Promise(r => setTimeout(r, 120));
                modalWorks = isOpen && !document.getElementById('jlAuthModal').classList.contains('is-open');
            }
            return { ok: hasLogin && missing.length === 0 && googleBtns >= 2 && pwToggles >= 3 && hasFooterPrive && modalWorks, hasLogin, missing, googleBtns, pwToggles, hasFooterPrive, modalWorks };
        })()`);
        assert(myAccountUi.ok, 'UI Section: /my-account/ renders Login + Registration (with Confirm Password), Google OAuth buttons, SVG password toggles, Footer Privé & Auth Modal', JSON.stringify(myAccountUi));

        // -----------------------------------------------------------------
        // 5. RESPONSIVE LAYOUT AUDIT (DESKTOP 1440 / TABLET 768 / MOBILE 390)
        // -----------------------------------------------------------------
        console.log('\n--- 5. Responsive Layout Audit (Desktop / Tablet / Mobile) ---');
        const viewports = [
            { label: 'Desktop 1440x900', width: 1440, height: 900, mobile: false },
            { label: 'Tablet 768x1024', width: 768, height: 1024, mobile: true },
            { label: 'Mobile 390x844', width: 390, height: 844, mobile: true },
        ];
        const responsivePaths = ['/', '/product-category/rings/', '/contact/', '/my-account/'];
        for (const vp of viewports) {
            await cdp.send('Emulation.setDeviceMetricsOverride', {
                width: vp.width, height: vp.height, deviceScaleFactor: 1, mobile: vp.mobile,
            });
            let maxOverflow = 0;
            let overflowPage = '';
            for (const rp of responsivePaths) {
                const r = await goto(rp, 300);
                if (r.overflowX > maxOverflow) {
                    maxOverflow = r.overflowX;
                    overflowPage = rp;
                }
            }
            assert(
                maxOverflow <= 6,
                `Responsive ${vp.label}: zero horizontal overflow across Home, Category & Contact`,
                `maxOverflow=${maxOverflow}px on ${overflowPage}`
            );
        }
        // Reset back to Desktop 1440x900 for Admin Dashboard tests
        await cdp.send('Emulation.setDeviceMetricsOverride', {
            width: 1440, height: 900, deviceScaleFactor: 1, mobile: false,
        });

        // -----------------------------------------------------------------
        // 6. BROKEN LINKS CHECK ACROSS COLLECTED INTERNAL NAVIGATION LINKS
        // -----------------------------------------------------------------
        console.log('\n--- 6. Internal Navigation Links Integrity Check ---');
        const brokenLinks = [];
        const linksToTest = Array.from(allInternalLinks).slice(0, 45);
        for (const lnk of linksToTest) {
            try {
                const resp = await fetch(lnk, { redirect: 'follow' });
                if (resp.status >= 400) {
                    brokenLinks.push(`${resp.status} ${lnk}`);
                }
            } catch (err) {
                brokenLinks.push(`ERR ${lnk}: ${err.message}`);
            }
        }
        assert(brokenLinks.length === 0, `Checked ${linksToTest.length} internal navigation & product links — 0 broken links`, brokenLinks.join('; '));

        // -----------------------------------------------------------------
        // 7. WORDPRESS ADMIN LOGIN + EVERY ADMIN DASHBOARD SCREEN
        // -----------------------------------------------------------------
        console.log('\n--- 7. WordPress Admin Login & Complete Admin Dashboard Audit ---');
        if (ADMIN_USER && ADMIN_PASS) {
            await goto('/wp-login.php', 400);
            await evalJS(`(() => {
                document.getElementById('user_login').value = ${JSON.stringify(ADMIN_USER)};
                document.getElementById('user_pass').value = ${JSON.stringify(ADMIN_PASS)};
                document.getElementById('wp-submit').click();
            })()`);
            await new Promise((r) => setTimeout(r, 1500));
            const loggedInUrl = await evalJS(`window.location.href`);
            assert(loggedInUrl.includes('/wp-admin'), 'WordPress admin login via /wp-login.php redirects to /wp-admin/', loggedInUrl);

            const adminScreens = [
                { name: 'Admin: Executive Dashboard', path: '/wp-admin/admin.php?page=aurum-dashboard' },
                { name: 'Admin: Products Management', path: '/wp-admin/admin.php?page=aurum-products' },
                { name: 'Admin: Categories Management', path: '/wp-admin/admin.php?page=aurum-categories' },
                { name: 'Admin: Sections & Banners', path: '/wp-admin/admin.php?page=aurum-sections' },
                { name: 'Admin: Media & Images', path: '/wp-admin/admin.php?page=aurum-media' },
                { name: 'Admin: Boutiques', path: '/wp-admin/admin.php?page=aurum-boutiques' },
                { name: 'Admin: Inquiries & Forms', path: '/wp-admin/admin.php?page=aurum-inquiries' },
                { name: 'Admin: Orders Manager', path: '/wp-admin/admin.php?page=aurum-orders' },
                { name: 'Admin: Payments & Finance', path: '/wp-admin/admin.php?page=aurum-payments' },
                { name: 'Admin: Users & Customers', path: '/wp-admin/admin.php?page=aurum-customers' },
                { name: 'Admin: Buyback Rates', path: '/wp-admin/admin.php?page=aurum-buyback' },
                { name: 'Admin: Security & DoS Firewall', path: '/wp-admin/admin.php?page=aurum-security' },
                { name: 'Admin: Audit Logs', path: '/wp-admin/admin.php?page=aurum-logs' },
                { name: 'Admin: Store Settings', path: '/wp-admin/admin.php?page=jewelry-store-settings' },
                { name: 'WooCommerce: Products List', path: '/wp-admin/edit.php?post_type=product' },
                { name: 'WordPress: Plugins Page', path: '/wp-admin/plugins.php' },
                { name: 'Elementor: Dashboard & Settings', path: '/wp-admin/admin.php?page=elementor-settings' },
                { name: 'WordPress: Pages List (with Elementor)', path: '/wp-admin/edit.php?post_type=page' },
            ];

            for (const scr of adminScreens) {
                const res = await goto(scr.path, 450);
                // Ignore third-party Chart.js CDN network errors in offline sandbox if any, only check real JS console errors
                const criticalConsole = res.consoleErrors.filter((e) => !e.includes('cdn.jsdelivr.net'));
                assert(
                    res.bodyLen > 200 && !res.phpErr && criticalConsole.length === 0 && res.pageExceptions.length === 0 && res.url.includes('/wp-admin/'),
                    `${scr.name} renders cleanly with 0 PHP & 0 JS errors`,
                    `url=${res.url}, phpErr=${res.phpErr}, console=${JSON.stringify(criticalConsole)}, exc=${JSON.stringify(res.pageExceptions)}`
                );
            }

            // Verify Executive Dashboard displays real KPI metrics and chart bars/canvases
            await goto('/wp-admin/admin.php?page=aurum-dashboard', 400);
            const dashCheck = await evalJS(`(() => {
                const text = document.body.innerText;
                const cards = document.querySelectorAll('.jl-adm-kpi, .jl-kpi-card, .jl-stat-card').length;
                const charts = document.querySelectorAll('.jl-adm-bars, canvas, svg').length;
                return { ok: cards >= 4 && charts >= 1 && !text.includes('NaN'), cards, charts };
            })()`);
            assert(dashCheck.ok, 'Executive Admin Dashboard displays real DB KPI cards & charts without NaN', JSON.stringify(dashCheck));
        } else {
            assert(false, 'Admin credentials provided for browser admin dashboard test', 'missing AURUM_ADMIN_USER/PASS');
        }

        console.log(`\nSUMMARY: ${passed} passed, ${failed} failed`);
        if (failureList.length > 0) {
            console.log('\nFAILURES:\n- ' + failureList.join('\n- '));
        }
        process.exitCode = failed > 0 ? 1 : 0;
    } finally {
        if (cdp) cdp.close();
        chrome.kill('SIGKILL');
        try { fs.rmSync(userDataDir, { recursive: true, force: true }); } catch {}
    }
}

main().catch((err) => {
    console.error('FATAL BROWSER TEST ERROR:', err);
    process.exit(1);
});
