/* ==========================================================================
   Campus Task Board — site.js
   Global interface behaviour: theme, sidebar, dropdowns, alerts, demo fill
   and the accessible confirmation modal. Vanilla JavaScript only.
   ========================================================================== */
(function () {
    'use strict';

    var doc = document;
    var root = doc.documentElement;

    function closest(target, selector) {
        return target && target.closest ? target.closest(selector) : null;
    }

    /* ----------------------------------------------------------------------
     * Light / dark theme (persisted in localStorage, applied before paint in <head>)
     * ------------------------------------------------------------------- */
    function applyTheme(theme) {
        var next = theme === 'dark' ? 'dark' : 'light';
        root.setAttribute('data-theme', next);
        try { localStorage.setItem('ctb-theme', next); } catch (error) { /* storage unavailable */ }
        var meta = doc.querySelector('meta[name="theme-color"]');
        if (meta) { meta.setAttribute('content', next === 'dark' ? '#0B0C0F' : '#F4F5F7'); }
    }

    /* ----------------------------------------------------------------------
     * Workspace sidebar
     * Desktop: permanent header-bar + icon-rail toggles collapse the sidebar
     * with the `sidebar-collapsed` class, remembered in localStorage.
     * Mobile: the same permanent top-bar toggle opens the off-canvas drawer.
     * ------------------------------------------------------------------- */
    var shell = doc.querySelector('[data-app-shell]');
    if (shell) {
        var desktop = window.matchMedia('(min-width: 1081px)');
        var COLLAPSED_CLASS = 'sidebar-collapsed';
        var SIDEBAR_KEY = 'ctb-sidebar';
        var sidebarToggles = Array.prototype.slice.call(doc.querySelectorAll('[data-sidebar-toggle]'));

        function sidebarIsCollapsed() {
            return shell.classList.contains(COLLAPSED_CLASS);
        }

        function syncSidebarToggles() {
            var mobile = !desktop.matches;
            var mobileOpen = shell.classList.contains('is-mobile-open');
            var collapsed = sidebarIsCollapsed();
            var expanded = mobile ? mobileOpen : !collapsed;
            var label = mobile
                ? (mobileOpen ? 'Close navigation' : 'Open navigation')
                : (collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            sidebarToggles.forEach(function (button) {
                button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                button.setAttribute('aria-label', label);
                button.setAttribute('title', label);
                button.setAttribute('data-tip', label);
                button.classList.toggle('is-collapsed-state', !mobile && collapsed);
            });
        }

        function setSidebarCollapsed(collapsed, persist) {
            shell.classList.toggle(COLLAPSED_CLASS, collapsed);
            // Keep the legacy class in sync for any older styles or scripts.
            shell.classList.toggle('is-collapsed', collapsed);
            if (persist) {
                try { localStorage.setItem(SIDEBAR_KEY, collapsed ? 'collapsed' : 'open'); } catch (error) { /* ignore */ }
            }
            syncSidebarToggles();
        }

        function setMobileSidebar(open) {
            shell.classList.toggle('is-mobile-open', open);
            syncSidebarToggles();
        }

        function readSidebarPreference() {
            try { return localStorage.getItem(SIDEBAR_KEY) === 'collapsed'; } catch (error) { return false; }
        }

        if (readSidebarPreference()) {
            shell.classList.add(COLLAPSED_CLASS, 'is-collapsed');
        }
        syncSidebarToggles();

        doc.addEventListener('click', function (event) {
            if (closest(event.target, '[data-sidebar-toggle]')) {
                if (desktop.matches) {
                    setSidebarCollapsed(!sidebarIsCollapsed(), true);
                } else {
                    setMobileSidebar(!shell.classList.contains('is-mobile-open'));
                }
                return;
            }
            if (closest(event.target, '[data-mobile-nav]')) {
                setMobileSidebar(true);
                return;
            }
            if (closest(event.target, '[data-sidebar-close]') || closest(event.target, '.sidebar .side-link')) {
                setMobileSidebar(false);
            }
        });

        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && shell.classList.contains('is-mobile-open')) {
                setMobileSidebar(false);
            }
        });

        function handleBreakpointChange() {
            if (desktop.matches) {
                shell.classList.remove('is-mobile-open');
                // Re-apply the saved desktop preference when returning to desktop widths.
                setSidebarCollapsed(readSidebarPreference(), false);
            } else {
                syncSidebarToggles();
            }
        }
        if (desktop.addEventListener) {
            desktop.addEventListener('change', handleBreakpointChange);
        } else if (desktop.addListener) {
            desktop.addListener(handleBreakpointChange);
        }
    }

    /* ----------------------------------------------------------------------
     * Public mobile navigation
     * ------------------------------------------------------------------- */
    var navToggle = doc.querySelector('[data-nav-toggle]');
    var publicNav = doc.getElementById('public-nav');
    if (navToggle && publicNav) {
        var setPublicNav = function (open) {
            publicNav.classList.toggle('is-open', open);
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        navToggle.addEventListener('click', function () {
            setPublicNav(!publicNav.classList.contains('is-open'));
        });
        doc.addEventListener('click', function (event) {
            if (!publicNav.contains(event.target) && !navToggle.contains(event.target)) { setPublicNav(false); }
        });
        publicNav.addEventListener('click', function (event) {
            if (closest(event.target, 'a')) { setPublicNav(false); }
        });
        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { setPublicNav(false); }
        });
    }

    /* ----------------------------------------------------------------------
     * Role-specific swipeable photo carousel banners
     * Touch swipe + mouse drag + prev/next arrows + clickable dots + gentle
     * auto-slide that pauses on hover, touch, drag, focus and hidden tabs.
     * ------------------------------------------------------------------- */
    Array.prototype.forEach.call(doc.querySelectorAll('[data-carousel]'), function (carousel) {
        var viewport = carousel.querySelector('[data-carousel-viewport]');
        var track = carousel.querySelector('[data-carousel-track]');
        if (!viewport || !track) { return; }
        var slides = Array.prototype.slice.call(carousel.querySelectorAll('[data-carousel-slide]'));
        var dots = Array.prototype.slice.call(carousel.querySelectorAll('[data-carousel-dot]'));
        var prevBtn = carousel.querySelector('[data-carousel-prev]');
        var nextBtn = carousel.querySelector('[data-carousel-next]');
        var count = slides.length;
        if (count === 0) { return; }

        var index = 0;
        var timer = null;
        var interval = parseInt(carousel.getAttribute('data-carousel-interval'), 10);
        if (!interval || interval < 2000) { interval = 5200; }
        var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        var hovering = false;
        var touching = false;
        var dragging = false;
        var focused = false;

        // Keep the inline SVG gradient fallback visible until the local photo loads (or if a file is missing).
        slides.forEach(function (slide) {
            var img = slide.querySelector('.carousel-slide__img');
            if (!img) { return; }
            var markReady = function () {
                if (img.naturalWidth > 0) {
                    img.classList.add('is-ready');
                    slide.classList.remove('is-missing');
                }
            };
            var markMissing = function () {
                img.classList.remove('is-ready');
                slide.classList.add('is-missing');
            };
            img.addEventListener('load', markReady);
            img.addEventListener('error', markMissing);
            if (img.complete) {
                if (img.naturalWidth > 0) { markReady(); } else { markMissing(); }
            }
        });

        function update() {
            track.style.transform = 'translate3d(' + (-index * 100) + '%, 0, 0)';
            slides.forEach(function (slide, i) {
                var active = i === index;
                slide.classList.toggle('is-active', active);
                if (active) { slide.removeAttribute('aria-hidden'); } else { slide.setAttribute('aria-hidden', 'true'); }
            });
            dots.forEach(function (dot, i) {
                var active = i === index;
                dot.classList.toggle('is-active', active);
                if (active) { dot.setAttribute('aria-current', 'true'); } else { dot.removeAttribute('aria-current'); }
            });
        }

        function goTo(target) {
            index = ((target % count) + count) % count;
            update();
        }
        function next() { goTo(index + 1); }
        function prev() { goTo(index - 1); }

        function pause() {
            if (timer) { window.clearInterval(timer); timer = null; }
        }
        function isPaused() {
            return hovering || touching || dragging || focused || doc.hidden;
        }
        function schedule() {
            pause();
            if (reduceMotion || count < 2 || isPaused()) { return; }
            timer = window.setInterval(function () {
                if (!isPaused()) { next(); }
            }, interval);
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function () { prev(); schedule(); });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () { next(); schedule(); });
        }

        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                var target = parseInt(dot.getAttribute('data-carousel-dot'), 10);
                if (!isNaN(target)) { goTo(target); schedule(); }
            });
        });

        carousel.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                prev();
                schedule();
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                next();
                schedule();
            }
        });

        // Gentle auto-slide pauses on hover, focus, touch/drag, and hidden tabs.
        carousel.addEventListener('mouseenter', function () { hovering = true; pause(); });
        carousel.addEventListener('mouseleave', function () { hovering = false; schedule(); });
        carousel.addEventListener('focusin', function () { focused = true; pause(); });
        carousel.addEventListener('focusout', function (event) {
            if (event.relatedTarget && carousel.contains(event.relatedTarget)) { return; }
            focused = false;
            schedule();
        });
        doc.addEventListener('visibilitychange', function () {
            if (doc.hidden) { pause(); } else { schedule(); }
        });

        // Touch swipe (touchstart / touchend)
        var touchStartX = 0;
        var touchStartY = 0;
        var touchActive = false;
        viewport.addEventListener('touchstart', function (event) {
            if (!event.touches || event.touches.length !== 1) { return; }
            touchStartX = event.touches[0].clientX;
            touchStartY = event.touches[0].clientY;
            touchActive = true;
            touching = true;
            pause();
        }, { passive: true });
        viewport.addEventListener('touchend', function (event) {
            if (!touchActive) { return; }
            touchActive = false;
            touching = false;
            var touch = event.changedTouches && event.changedTouches[0];
            if (touch) {
                var dx = touch.clientX - touchStartX;
                var dy = touch.clientY - touchStartY;
                if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
                    if (dx < 0) { next(); } else { prev(); }
                }
            }
            schedule();
        }, { passive: true });
        viewport.addEventListener('touchcancel', function () {
            touchActive = false;
            touching = false;
            schedule();
        }, { passive: true });

        // Mouse drag with live follow
        var dragStartX = 0;
        var dragActive = false;
        viewport.addEventListener('mousedown', function (event) {
            if (event.button !== 0 || closest(event.target, 'button, a')) { return; }
            dragActive = true;
            dragStartX = event.clientX;
            dragging = true;
            pause();
            carousel.classList.add('is-dragging');
            event.preventDefault();
        });
        doc.addEventListener('mousemove', function (event) {
            if (!dragActive) { return; }
            var dx = event.clientX - dragStartX;
            track.style.transform = 'translate3d(calc(' + (-index * 100) + '% + ' + dx + 'px), 0, 0)';
        });
        function endDrag(event) {
            if (!dragActive) { return; }
            dragActive = false;
            dragging = false;
            carousel.classList.remove('is-dragging');
            if (event && typeof event.clientX === 'number') {
                var dx = event.clientX - dragStartX;
                if (Math.abs(dx) > 48) {
                    if (dx < 0) { next(); } else { prev(); }
                }
            }
            update();
            schedule();
        }
        doc.addEventListener('mouseup', endDrag);
        window.addEventListener('blur', function () { endDrag(null); });

        update();
        schedule();
    });

    /* ----------------------------------------------------------------------
     * Dropdown menus (profile pill)
     * ------------------------------------------------------------------- */
    function closeDropdowns(except) {
        Array.prototype.forEach.call(doc.querySelectorAll('[data-dropdown]'), function (dropdown) {
            if (dropdown === except) { return; }
            var menu = dropdown.querySelector('[data-dropdown-menu]');
            var button = dropdown.querySelector('[data-dropdown-toggle]');
            if (menu) { menu.hidden = true; }
            if (button) { button.setAttribute('aria-expanded', 'false'); }
        });
    }

    doc.addEventListener('click', function (event) {
        var toggle = closest(event.target, '[data-dropdown-toggle]');
        if (toggle) {
            var dropdown = toggle.closest('[data-dropdown]');
            var menu = dropdown ? dropdown.querySelector('[data-dropdown-menu]') : null;
            if (!menu) { return; }
            var willOpen = menu.hidden;
            closeDropdowns(dropdown);
            menu.hidden = !willOpen;
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            return;
        }
        if (!closest(event.target, '[data-dropdown-menu]')) { closeDropdowns(null); }
    });

    doc.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { closeDropdowns(null); }
    });

    /* ----------------------------------------------------------------------
     * Flash alerts: manual dismiss + gentle auto-dismiss
     * ------------------------------------------------------------------- */
    function dismissAlert(alert) {
        if (!alert || alert.classList.contains('is-leaving')) { return; }
        alert.classList.add('is-leaving');
        window.setTimeout(function () { if (alert.parentNode) { alert.parentNode.removeChild(alert); } }, 260);
    }

    doc.addEventListener('click', function (event) {
        var dismiss = closest(event.target, '[data-dismiss-alert]');
        if (dismiss) { dismissAlert(dismiss.closest('.alert')); }
    });

    Array.prototype.forEach.call(doc.querySelectorAll('[data-auto-dismiss]'), function (alert) {
        var delay = parseInt(alert.getAttribute('data-auto-dismiss'), 10);
        if (!delay || delay < 1500) { return; }
        window.setTimeout(function () { if (doc.body.contains(alert)) { dismissAlert(alert); } }, delay);
    });

    /* ----------------------------------------------------------------------
     * Demo account autofill on the login page
     * ------------------------------------------------------------------- */
    Array.prototype.forEach.call(doc.querySelectorAll('[data-demo-email]'), function (button) {
        button.addEventListener('click', function () {
            var email = doc.getElementById('email');
            var password = doc.getElementById('password');
            if (!email || !password) { return; }
            email.value = button.getAttribute('data-demo-email') || '';
            password.value = button.getAttribute('data-demo-password') || '';
            [email, password].forEach(function (field) {
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });
            var original = button.textContent;
            button.textContent = 'Filled';
            window.setTimeout(function () { button.textContent = original; }, 1400);
            var submit = button.closest('form') ? button.closest('form').querySelector('[type="submit"]') : doc.querySelector('form [type="submit"]');
            if (submit && !password.value) { submit.focus(); } else { password.focus(); password.select(); }
        });
    });

    /* ----------------------------------------------------------------------
     * Accessible confirmation modal for forms with data-confirm="..."
     * ------------------------------------------------------------------- */
    var activeModal = null;
    var pendingForm = null;
    var pendingSubmitter = null;

    function closeConfirmModal() {
        if (activeModal && activeModal.parentNode) { activeModal.parentNode.removeChild(activeModal); }
        activeModal = null;
        pendingForm = null;
        pendingSubmitter = null;
        doc.body.classList.remove('modal-open');
    }

    function openConfirmModal(form, message, submitter) {
        closeConfirmModal();
        pendingForm = form;
        pendingSubmitter = submitter || null;

        var backdrop = doc.createElement('div');
        backdrop.className = 'modal-backdrop';
        backdrop.setAttribute('role', 'presentation');

        var modal = doc.createElement('div');
        modal.className = 'modal';
        modal.setAttribute('role', 'alertdialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'confirm-modal-title');
        modal.setAttribute('aria-describedby', 'confirm-modal-text');
        modal.innerHTML =
            '<div class="modal__icon" aria-hidden="true">' +
                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
                    '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>' +
                '</svg>' +
            '</div>' +
            '<h2 id="confirm-modal-title">Please confirm this action</h2>' +
            '<p id="confirm-modal-text"></p>' +
            '<div class="modal__actions">' +
                '<button type="button" class="btn btn--ghost" data-modal-cancel>Cancel</button>' +
                '<button type="button" class="btn btn--primary" data-modal-confirm>Yes, continue</button>' +
            '</div>';
        modal.querySelector('#confirm-modal-text').textContent = message;
        backdrop.appendChild(modal);
        doc.body.appendChild(backdrop);
        doc.body.classList.add('modal-open');
        activeModal = backdrop;

        var cancel = modal.querySelector('[data-modal-cancel]');
        var confirm = modal.querySelector('[data-modal-confirm]');
        cancel.addEventListener('click', function () {
            var submitter = pendingSubmitter;
            closeConfirmModal();
            if (submitter && typeof submitter.focus === 'function') { submitter.focus(); }
        });
        confirm.addEventListener('click', function () {
            var form = pendingForm;
            var submitter = pendingSubmitter;
            if (!form) { closeConfirmModal(); return; }
            // Native submit() does not send the clicked submit button, so carry its name/value across.
            if (submitter && submitter.name) {
                var carrier = doc.createElement('input');
                carrier.type = 'hidden';
                carrier.name = submitter.name;
                carrier.value = submitter.value || '';
                form.appendChild(carrier);
            }
            form.dataset.confirmed = '1';
            closeConfirmModal();
            // Use the native submit method so the confirmation request is not intercepted again.
            HTMLFormElement.prototype.submit.call(form);
        });
        backdrop.addEventListener('click', function (event) {
            if (event.target === backdrop) {
                var submitter = pendingSubmitter;
                closeConfirmModal();
                if (submitter && typeof submitter.focus === 'function') { submitter.focus(); }
            }
        });
        modal.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                cancel.click();
            }
            if (event.key === 'Tab') {
                var focusable = [cancel, confirm];
                var index = focusable.indexOf(doc.activeElement);
                if (event.shiftKey && index <= 0) { event.preventDefault(); confirm.focus(); }
                else if (!event.shiftKey && index === focusable.length - 1) { event.preventDefault(); cancel.focus(); }
            }
        });
        cancel.focus();
    }

    doc.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') { return; }
        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }
        var message = form.getAttribute('data-confirm');
        if (!message) { return; }
        event.preventDefault();
        openConfirmModal(form, message, event.submitter || null);
    });

    // Allow pages to open the same modal programmatically if ever needed.
    window.ctbConfirm = function (message, onConfirm) {
        var fake = doc.createElement('form');
        fake.addEventListener('submit', function (event) { event.preventDefault(); });
        pendingForm = null;
        openConfirmModal(fake, message, null);
        if (activeModal) {
            var confirm = activeModal.querySelector('[data-modal-confirm]');
            confirm.addEventListener('click', function () { if (typeof onConfirm === 'function') { onConfirm(); } });
        }
    };

    doc.addEventListener('click', function (event) {
        var toggle = closest(event.target, '[data-theme-toggle]');
        if (toggle) {
            applyTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
        }
    });
})();
