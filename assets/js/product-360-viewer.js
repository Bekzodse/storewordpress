/**
 * AURUM <Product360Viewer /> Interactive Controller
 * - Supports both looping MP4/WebM 360° video assets and built-in studio turntable demo mode.
 * - Provides smooth continuous rotation, pointer drag-to-scrub, and play/pause toggle.
 * - Handles lightweight hover-to-spin preview on WooCommerce product listing cards.
 */
(function () {
    'use strict';

    function initViewer(el) {
        if (!el || el.dataset.p360Init === '1') return;
        el.dataset.p360Init = '1';

        var video = el.querySelector('.aurum-p360__video');
        var img   = el.querySelector('.aurum-p360__media');
        var toggleBtn = el.querySelector('[data-p360-toggle]');
        var playing = el.dataset.autoplay !== '0';
        var dragging = false;
        var startX = 0;
        var angle = 0;
        var rafId = null;
        var lastTs = null;

        function updateToggleLabel() {
            if (!toggleBtn) return;
            toggleBtn.textContent = playing ? 'Pause' : 'Play 360°';
            toggleBtn.setAttribute('aria-pressed', playing ? 'true' : 'false');
        }

        function renderTurntable() {
            if (!img) return;
            img.style.transformOrigin = 'center center';
            img.style.transform = 'rotateY(' + angle.toFixed(2) + 'deg)';
        }

        function tick(now) {
            if (!el.isConnected) {
                rafId = null;
                return;
            }
            if (lastTs === null) {
                lastTs = now;
            }
            var dt = Math.min(Math.max((now - lastTs) / 1000, 0), 0.1);
            lastTs = now;
            if (playing && !dragging && img) {
                angle = (angle + dt * 85) % 360;
                renderTurntable();
            }
            rafId = window.requestAnimationFrame(tick);
        }

        if (video) {
            if (playing) {
                video.play().catch(function () {});
            }
            if (toggleBtn) {
                toggleBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    playing = !playing;
                    if (playing) {
                        video.play().catch(function () {});
                    } else {
                        video.pause();
                    }
                    updateToggleLabel();
                });
            }
            el.addEventListener('pointerdown', function (e) {
                if (e.target.closest('button')) return;
                dragging = true;
                startX = e.clientX;
                video.pause();
                el.setPointerCapture(e.pointerId);
            });
            el.addEventListener('pointermove', function (e) {
                if (!dragging || !video.duration) return;
                var dx = e.clientX - startX;
                startX = e.clientX;
                var next = (video.currentTime + (dx / 240) * video.duration) % video.duration;
                if (next < 0) next += video.duration;
                video.currentTime = next;
            });
            el.addEventListener('pointerup', function () {
                if (!dragging) return;
                dragging = false;
                if (playing) video.play().catch(function () {});
            });
        } else if (img) {
            renderTurntable();
            rafId = window.requestAnimationFrame(tick);

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    playing = !playing;
                    lastTs = null;
                    updateToggleLabel();
                });
            }

            el.addEventListener('pointerdown', function (e) {
                if (e.target.closest('button')) return;
                dragging = true;
                startX = e.clientX;
                if (el.setPointerCapture) {
                    try { el.setPointerCapture(e.pointerId); } catch (err) {}
                }
            });
            el.addEventListener('pointermove', function (e) {
                if (!dragging) return;
                var dx = e.clientX - startX;
                startX = e.clientX;
                angle = ((angle + dx * 0.9) % 360 + 360) % 360;
                renderTurntable();
            });
            function endDrag() {
                dragging = false;
                lastTs = null;
            }
            el.addEventListener('pointerup', endDrag);
            el.addEventListener('pointercancel', endDrag);
        }

        updateToggleLabel();
    }

    function initAll() {
        document.querySelectorAll('.aurum-p360').forEach(initViewer);

        // Smooth scroll for "See how it works" / showcase secondary anchor CTA
        document.querySelectorAll('.aurum-saas-btn-secondary[href^="#"]').forEach(function (link) {
            if (link.dataset.p360ScrollBound === '1') return;
            link.dataset.p360ScrollBound = '1';
            link.addEventListener('click', function (e) {
                var href = link.getAttribute('href');
                var target = (href && href.length > 1) ? document.querySelector(href) : null;
                if (!target) {
                    var heroSec = link.closest('.aurum-saas-hero');
                    target = document.getElementById('aurum-360-table') || (heroSec ? heroSec.nextElementSibling : null);
                }
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // Lightweight hover 360° preview on product listing cards
        document.querySelectorAll('[data-aurum-card-360="1"]').forEach(function (badge) {
            var card = badge.closest('li.product, .astra-shop-thumbnail-wrap') || badge;
            if (card.dataset.p360HoverBound === '1') return;
            card.dataset.p360HoverBound = '1';
            card.addEventListener('mouseenter', function () {
                card.classList.add('aurum-card-360-hovering');
            });
            card.addEventListener('mouseleave', function () {
                card.classList.remove('aurum-card-360-hovering');
            });
        });
    }

    window.AurumProduct360 = {
        initAll: initAll,
        initViewer: initViewer
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
