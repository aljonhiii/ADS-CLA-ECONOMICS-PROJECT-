/**
 * About the Developers — Interactive Editorial Team Showcase
 *
 * Handles:
 * - Accessible modal open/close choreography with focus restoration & focus trap
 * - Pointer-based horizontal drag & touch swipe with subtle editorial tilt
 * - Button, numbered tab, and keyboard (ArrowLeft/Right, Home/End, Escape) controls
 * - Live counter (01 / 06) and background watermark transitions
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const triggerBtn = document.getElementById('openDevShowcaseBtn');
        const overlay    = document.getElementById('devShowcaseOverlay');
        const stage      = document.getElementById('devShowcaseStage');
        const counterEl  = document.getElementById('devFolioCounter');
        const watermark  = document.getElementById('devBgWatermark');
        const prevBtn    = document.getElementById('devPrevBtn');
        const nextBtn    = document.getElementById('devNextBtn');
        const closeBtn   = document.getElementById('devShowcaseClose');

        if (!triggerBtn || !overlay || !stage) return;

        const slides = Array.from(overlay.querySelectorAll('[data-dev-slide]'));
        const pills  = Array.from(overlay.querySelectorAll('[data-dev-goto]'));
        const total  = slides.length;
        if (total === 0) return;

        let currentIndex = 0;
        let isOpen = false;
        let closeTimer = null;
        let previousOverflow = '';

        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

        function pad2(n) {
            return String(n).padStart(2, '0');
        }

        function getFocusableElements() {
            return Array.from(
                overlay.querySelectorAll(
                    'button:not([disabled]):not([inert]), a[href]:not([inert]), [tabindex]:not([tabindex="-1"]):not([inert])'
                )
            ).filter(function (el) {
                return !el.closest('[inert]') && el.offsetParent !== null;
            });
        }

        function updateSlides(index) {
            const wrapped = ((index % total) + total) % total;
            currentIndex = wrapped;

            const prevIdx = (wrapped - 1 + total) % total;
            const nextIdx = (wrapped + 1) % total;

            slides.forEach(function (slide, idx) {
                const active = idx === wrapped;
                slide.classList.toggle('is-active', active);
                slide.classList.toggle('is-prev', idx === prevIdx && !active);
                slide.classList.toggle('is-next', idx === nextIdx && !active);
                slide.style.transform = '';
                slide.style.opacity = '';
                slide.setAttribute('aria-hidden', active ? 'false' : 'true');
                slide.toggleAttribute('inert', !active);
            });

            pills.forEach(function (pill, idx) {
                const active = idx === wrapped;
                pill.classList.toggle('is-active', active);
                pill.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            if (counterEl) {
                counterEl.textContent = `${pad2(wrapped + 1)} / ${pad2(total)}`;
            }

            const activeSlide = slides[wrapped];
            if (watermark && activeSlide) {
                watermark.textContent = activeSlide.getAttribute('data-watermark') || 'ADS';
            }

            // Keep active slide scrolled to top on narrow viewports
            if (stage.scrollTop > 0) {
                stage.scrollTop = 0;
            }
        }

        function openShowcase() {
            if (isOpen) return;
            if (closeTimer) {
                clearTimeout(closeTimer);
                closeTimer = null;
            }

            isOpen = true;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';

            overlay.hidden = false;
            overlay.setAttribute('aria-hidden', 'false');
            triggerBtn.setAttribute('aria-expanded', 'true');

            updateSlides(currentIndex);

            // Trigger CSS transition on next animation frame
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    overlay.classList.add('is-open');
                    if (closeBtn) closeBtn.focus();
                });
            });
        }

        function closeShowcase() {
            if (!isOpen) return;
            isOpen = false;

            overlay.classList.remove('is-open');
            overlay.setAttribute('aria-hidden', 'true');
            triggerBtn.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = previousOverflow;

            const delay = prefersReducedMotion.matches ? 0 : 240;
            closeTimer = setTimeout(function () {
                overlay.hidden = true;
                closeTimer = null;
            }, delay);

            triggerBtn.focus();
        }

        // Open / Close bindings
        triggerBtn.addEventListener('click', openShowcase);

        overlay.querySelectorAll('[data-dev-close]').forEach(function (el) {
            el.addEventListener('click', closeShowcase);
        });

        // Navigation buttons & index tabs
        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                updateSlides(currentIndex - 1);
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                updateSlides(currentIndex + 1);
            });
        }

        pills.forEach(function (pill) {
            pill.addEventListener('click', function () {
                const target = parseInt(pill.getAttribute('data-dev-goto'), 10);
                if (!isNaN(target)) updateSlides(target);
            });
        });

        // Keyboard navigation + focus trap while open
        document.addEventListener('keydown', function (e) {
            if (!isOpen) return;

            if (e.key === 'Escape') {
                e.preventDefault();
                closeShowcase();
                return;
            }

            if (e.key === 'ArrowRight') {
                e.preventDefault();
                updateSlides(currentIndex + 1);
                return;
            }

            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                updateSlides(currentIndex - 1);
                return;
            }

            if (e.key === 'Home') {
                e.preventDefault();
                updateSlides(0);
                return;
            }

            if (e.key === 'End') {
                e.preventDefault();
                updateSlides(total - 1);
                return;
            }

            if (e.key === 'Tab') {
                const focusables = getFocusableElements();
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last  = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        // ─── Pointer Drag & Touch Swipe Controller ───────────
        let pointerActive = false;
        let pointerId = null;
        let startX = 0;
        let startY = 0;
        let startTime = 0;
        let deltaX = 0;
        let dragAxis = null; // 'x' | 'y' | null

        function onPointerDown(e) {
            if (!isOpen) return;
            // Ignore clicks on interactive controls
            if (e.target.closest('button, a, input')) return;
            // Only primary mouse button for mouse pointers
            if (e.pointerType === 'mouse' && e.button !== 0) return;

            pointerActive = true;
            pointerId = e.pointerId;
            startX = e.clientX;
            startY = e.clientY;
            startTime = Date.now();
            deltaX = 0;
            dragAxis = null;
        }

        function onPointerMove(e) {
            if (!pointerActive || e.pointerId !== pointerId) return;

            const dx = e.clientX - startX;
            const dy = e.clientY - startY;

            // Lock axis after 10px movement so mobile vertical scroll still works naturally
            if (dragAxis === null) {
                if (Math.abs(dx) < 10 && Math.abs(dy) < 10) return;
                dragAxis = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
                if (dragAxis === 'x') {
                    stage.classList.add('is-dragging');
                    if (stage.setPointerCapture) {
                        try { stage.setPointerCapture(pointerId); } catch (_) {}
                    }
                }
            }

            if (dragAxis !== 'x') return;

            deltaX = dx;
            const activeSlide = slides[currentIndex];
            if (!activeSlide || prefersReducedMotion.matches) return;

            // Gentle clamped drag translation + subtle editorial rotation
            const clampedX = Math.max(-220, Math.min(220, dx * 0.72));
            const tiltDeg  = clampedX * 0.015;
            const fade     = Math.max(0.55, 1 - Math.abs(clampedX) / 420);

            activeSlide.style.transform = `translate3d(${clampedX}px, 0, 0) rotate(${tiltDeg}deg)`;
            activeSlide.style.opacity   = String(fade);
        }

        function endPointerDrag(e) {
            if (!pointerActive || (e && e.pointerId !== pointerId)) return;

            const wasHorizontal = dragAxis === 'x';
            const elapsed = Math.max(1, Date.now() - startTime);
            const velocity = Math.abs(deltaX) / elapsed; // px/ms

            pointerActive = false;
            pointerId = null;
            dragAxis = null;
            stage.classList.remove('is-dragging');

            if (!wasHorizontal) return;

            const threshold = velocity > 0.45 ? 36 : 75;
            if (deltaX <= -threshold) {
                updateSlides(currentIndex + 1);
            } else if (deltaX >= threshold) {
                updateSlides(currentIndex - 1);
            } else {
                // Snap active slide cleanly back to rest
                const activeSlide = slides[currentIndex];
                if (activeSlide) {
                    activeSlide.style.transform = '';
                    activeSlide.style.opacity = '';
                }
            }

            deltaX = 0;
        }

        stage.addEventListener('pointerdown', onPointerDown);
        stage.addEventListener('pointermove', onPointerMove);
        stage.addEventListener('pointerup', endPointerDrag);
        stage.addEventListener('pointercancel', endPointerDrag);
    });
})();
