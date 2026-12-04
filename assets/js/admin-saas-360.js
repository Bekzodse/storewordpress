/**
 * AURUM Admin Panel — 360° Rotation Studio & Modern SaaS Controls
 */
(function () {
    'use strict';

    var cfg = window.aurumAdmin360 || {};
    var restBase = (cfg.restUrl || '/wp-json/aurum/v1').replace(/\/$/, '');
    var nonce = cfg.nonce || '';

    function escHtml(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    function toast(msg, isError) {
        var stack = document.getElementById('aurum-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'aurum-toast-stack';
            stack.className = 'aurum-toast-stack';
            document.body.appendChild(stack);
        }
        var el = document.createElement('div');
        el.className = 'aurum-toast' + (isError ? ' aurum-toast--error' : '');
        el.textContent = msg;
        stack.appendChild(el);
        setTimeout(function () {
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 250);
        }, 3600);
    }

    function api(path, method, body) {
        return fetch(restBase + path, {
            method: method || 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) {
            return r.json().then(function (j) {
                if (!r.ok) throw new Error((j && j.message) || 'Request failed');
                return j;
            });
        });
    }

    function updateSummaryUI(summary) {
        if (!summary) return;
        var map = {
            'kpi-total': summary.total || 0,
            'kpi-ready': summary.ready || 0,
            'kpi-processing': (summary.processing || 0) + (summary.queued || 0),
            'kpi-failed': summary.failed || 0
        };
        Object.keys(map).forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.textContent = map[id];
        });
        var pct = summary.total > 0 ? Math.round((summary.ready / summary.total) * 100) : 0;
        var fill = document.getElementById('aurum-360-progress-fill');
        var label = document.getElementById('aurum-360-progress-label');
        if (fill) fill.style.width = pct + '%';
        if (label) label.textContent = summary.ready + ' / ' + summary.total + ' ready (' + pct + '%)';
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Collapsible Desktop Sidebar & Mobile Drawer
        var shell = document.getElementById('aurum-saas-shell');
        var sidebar = document.getElementById('aurum-saas-sidebar');
        var backdrop = document.getElementById('aurum-sidebar-backdrop');
        var collapseBtn = document.getElementById('aurum-sidebar-toggle');
        var mobileOpenBtn = document.getElementById('aurum-mobile-nav-btn');
        var mobileCloseBtn = document.getElementById('aurum-mobile-nav-close');

        if (shell && collapseBtn) {
            collapseBtn.addEventListener('click', function () {
                shell.classList.toggle('is-collapsed');
            });
        }

        function setMobileSidebar(open) {
            if (!sidebar) return;
            sidebar.classList.toggle('is-mobile-open', !!open);
            if (backdrop) {
                backdrop.classList.toggle('is-open', !!open);
                backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
            }
            if (mobileOpenBtn) {
                mobileOpenBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        }

        if (mobileOpenBtn) {
            mobileOpenBtn.addEventListener('click', function () {
                setMobileSidebar(sidebar ? !sidebar.classList.contains('is-mobile-open') : true);
            });
        }
        if (mobileCloseBtn) {
            mobileCloseBtn.addEventListener('click', function () {
                setMobileSidebar(false);
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function () {
                setMobileSidebar(false);
            });
        }
        if (sidebar) {
            sidebar.querySelectorAll('a[href]').forEach(function (link) {
                link.addEventListener('click', function () {
                    setMobileSidebar(false);
                });
            });
        }
        // Kill preview modal video/RAF cleanly on close
        var modal = document.getElementById('aurum-360-preview-modal');
        var modalTitle = document.getElementById('aurum-360-modal-title');
        var modalStage = document.getElementById('aurum-360-modal-stage');

        function closePreviewModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            if (modalStage) modalStage.innerHTML = '';
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                if (sidebar && sidebar.classList.contains('is-mobile-open')) {
                    setMobileSidebar(false);
                }
                if (modal && modal.classList.contains('is-open')) {
                    closePreviewModal();
                }
            }
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth > 1024 && sidebar && sidebar.classList.contains('is-mobile-open')) {
                setMobileSidebar(false);
            }
        });

        // Client-side quick search & 360° status filter
        var searchInput = document.getElementById('aurum-360-search');
        var statusFilter = document.getElementById('aurum-360-status-filter');
        var catFilter = document.getElementById('aurum-360-cat-filter');

        function applyFilters() {
            var q = (searchInput && searchInput.value || '').toLowerCase().trim();
            var st = (statusFilter && statusFilter.value || '').toUpperCase();
            var cat = (catFilter && catFilter.value || '').toLowerCase();
            document.querySelectorAll('#aurum-360-table tbody tr[data-pid]').forEach(function (tr) {
                var hay = (tr.dataset.search || '').toLowerCase();
                var rowSt = (tr.dataset.status || 'IDLE').toUpperCase();
                var rowCat = (tr.dataset.cat || '').toLowerCase();
                var ok = (!q || hay.indexOf(q) !== -1) && (!st || rowSt === st) && (!cat || rowCat === cat);
                tr.style.display = ok ? '' : 'none';
            });
        }
        [searchInput, statusFilter, catFilter].forEach(function (el) {
            if (el) el.addEventListener('input', applyFilters);
            if (el) el.addEventListener('change', applyFilters);
        });

        // Bulk Generate 360° for All Products
        var bulkBtn = document.getElementById('aurum-generate-all-360');
        if (bulkBtn) {
            bulkBtn.addEventListener('click', function () {
                bulkBtn.disabled = true;
                bulkBtn.textContent = 'Generating 360° spins...';
                api('/admin/products/generate-360-all', 'POST', { immediate: true })
                    .then(function (res) {
                        var d = res.data || res;
                        updateSummaryUI(d.summary);
                        toast('360° pipeline completed: ' + (d.completed || 0) + ' ready, ' + (d.queued || 0) + ' queued.');
                        setTimeout(function () { window.location.reload(); }, 900);
                    })
                    .catch(function (err) {
                        toast('Bulk generation failed: ' + err.message, true);
                        bulkBtn.disabled = false;
                        bulkBtn.textContent = 'Generate 360° for All Products';
                    });
            });
        }

        // Single-product Generate / Regenerate / Retry
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-action="generate-360"]');
            if (!btn || btn.disabled) return;
            var pid = btn.dataset.pid;
            var origLabel = btn.dataset.origLabel || btn.textContent.trim();
            btn.dataset.origLabel = origLabel;
            btn.disabled = true;
            btn.textContent = 'Processing...';
            api('/admin/products/' + pid + '/generate-360', 'POST', { force: true, immediate: true })
                .then(function () {
                    toast('360° rotation generated for product #' + pid);
                    setTimeout(function () { window.location.reload(); }, 600);
                })
                .catch(function (err) {
                    toast('Failed for #' + pid + ': ' + err.message, true);
                    btn.disabled = false;
                    btn.textContent = origLabel === 'Retry' ? 'Retry' : origLabel;
                });
        });

        // Enable/Disable 360° Toggle Switch (Optimistic UI)
        document.addEventListener('change', function (e) {
            var cb = e.target.closest('[data-action="toggle-360"]');
            if (!cb) return;
            var pid = cb.dataset.pid;
            var enabled = cb.checked;
            api('/admin/products/' + pid + '/rotation-360', 'PATCH', { rotation360Enabled: enabled })
                .then(function () {
                    toast('Product #' + pid + ' 360° view ' + (enabled ? 'enabled' : 'disabled') + '.');
                })
                .catch(function (err) {
                    cb.checked = !enabled;
                    toast('Toggle failed: ' + err.message, true);
                });
        });

        // Preview 360° Modal
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-action="preview-360"]');
            if (btn && modal && modalStage) {
                var title = btn.dataset.title || '360° Preview';
                var img = btn.dataset.img || '';
                var url = btn.dataset.url || '';
                var isVideo = /\.(mp4|webm|mov)(\?.*)?$/i.test(url);

                if (modalTitle) modalTitle.textContent = title + ' — 360° Preview';
                var safeSrc = escHtml(isVideo ? url : img);
                modalStage.innerHTML =
                    '<div class="aurum-p360 aurum-p360--detail" data-autoplay="1" style="margin:0;">' +
                        '<span class="aurum-p360__badge">360°</span>' +
                        '<div class="aurum-p360__stage">' +
                            (isVideo
                                ? '<video class="aurum-p360__video" src="' + safeSrc + '" autoplay loop muted playsinline></video>'
                                : '<img class="aurum-p360__media" src="' + safeSrc + '" alt="" />') +
                        '</div>' +
                        '<span class="aurum-p360__hint">Drag to rotate</span>' +
                        '<div class="aurum-p360__controls"><button type="button" class="aurum-p360__btn" data-p360-toggle>Pause</button></div>' +
                    '</div>';
                modal.classList.add('is-open');
                if (window.AurumProduct360) window.AurumProduct360.initAll();
                return;
            }
            if (e.target.closest('[data-close-modal]') || e.target === modal) {
                closePreviewModal();
            }
        });
    });
})();
