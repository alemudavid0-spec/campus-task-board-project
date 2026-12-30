/* ==========================================================================
   Campus Task Board — app.js
   Page behaviour: live task search & category filters, accessible client-side
   validation, character counters and the star-rating input. Vanilla JS only.
   ========================================================================== */
(function () {
    'use strict';

    var doc = document;

    /* ----------------------------------------------------------------------
     * Task board: live search + category filter pills
     * ------------------------------------------------------------------- */
    (function initTaskBoard() {
        var grid = doc.getElementById('task-grid');
        if (!grid) { return; }

        var searchInput = doc.getElementById('task-search');
        var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-task-card]'));
        var filterButtons = Array.prototype.slice.call(doc.querySelectorAll('[data-filter]'));
        var resultCount = doc.getElementById('task-result-count');
        var emptyState = doc.getElementById('filter-empty');
        var clearButton = doc.querySelector('[data-clear-filters]');
        if (!cards.length && !searchInput && !filterButtons.length) { return; }

        var state = {
            query: searchInput ? searchInput.value.trim().toLowerCase() : '',
            category: 'All'
        };

        var params = new URLSearchParams(window.location.search);
        var initialQuery = params.get('q');
        var initialCategory = params.get('category');
        if (initialQuery && searchInput) {
            searchInput.value = initialQuery;
            state.query = initialQuery.trim().toLowerCase();
        }
        if (initialCategory && filterButtons.some(function (button) { return button.getAttribute('data-filter') === initialCategory; })) {
            state.category = initialCategory;
        }

        function syncFilterButtons() {
            filterButtons.forEach(function (button) {
                var active = button.getAttribute('data-filter') === state.category;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        function applyFilters() {
            var visible = 0;
            cards.forEach(function (card) {
                var category = card.getAttribute('data-category') || '';
                var haystack = (card.getAttribute('data-search') || '').toLowerCase();
                var matchesCategory = state.category === 'All' || category === state.category;
                var matchesQuery = state.query === '' || haystack.indexOf(state.query) !== -1;
                var show = matchesCategory && matchesQuery;
                card.hidden = !show;
                if (show) {
                    card.style.setProperty('--i', String(Math.min(visible, 8)));
                    visible++;
                }
            });

            if (resultCount) {
                resultCount.textContent = 'Showing ' + visible + ' of ' + cards.length + ' task' + (cards.length === 1 ? '' : 's');
            }
            if (emptyState) { emptyState.hidden = !(cards.length > 0 && visible === 0); }
            grid.hidden = cards.length === 0;
        }

        var debounceTimer = null;
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                window.clearTimeout(debounceTimer);
                debounceTimer = window.setTimeout(function () {
                    state.query = searchInput.value.trim().toLowerCase();
                    applyFilters();
                }, 110);
            });
        }

        filterButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                state.category = button.getAttribute('data-filter') || 'All';
                syncFilterButtons();
                applyFilters();
            });
        });

        if (clearButton) {
            clearButton.addEventListener('click', function () {
                state.query = '';
                state.category = 'All';
                if (searchInput) { searchInput.value = ''; }
                syncFilterButtons();
                applyFilters();
                if (searchInput) { searchInput.focus(); }
            });
        }

        // If the page is opened with a query from the top search bar, mirror it in the URL.
        if (state.query !== '' || state.category !== 'All') {
            var nextParams = new URLSearchParams(window.location.search);
            if (state.query !== '') { nextParams.set('q', state.query); } else { nextParams.delete('q'); }
            if (state.category !== 'All') { nextParams.set('category', state.category); } else { nextParams.delete('category'); }
            var newUrl = window.location.pathname + (nextParams.toString() ? '?' + nextParams.toString() : '') + window.location.hash;
            try { window.history.replaceState(null, '', newUrl); } catch (error) { /* file:// or old browsers */ }
        }

        syncFilterButtons();
        applyFilters();
    })();

    /* ----------------------------------------------------------------------
     * Client-side form validation (progressive enhancement — PHP validates too)
     * ------------------------------------------------------------------- */
    function choice(list) { return Array.prototype.slice.call(list); }

    function fieldLabel(form, field) {
        var label = null;
        if (field.id) {
            try {
                label = form.querySelector('label[for="' + field.id.replace(/"/g, '\\"') + '"]');
            } catch (error) { label = null; }
        }
        if (!label && field.closest('.form-group')) {
            label = field.closest('.form-group').querySelector('.form-label');
        }
        if (!label) { return ''; }
        return label.textContent.replace(/\*/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function setFieldError(form, name, message, fields) {
        var errorElement = form.querySelector('[data-error-for="' + name + '"]');
        if (errorElement) {
            errorElement.textContent = message || '';
            errorElement.hidden = !message;
        }
        (fields || []).forEach(function (field) {
            field.classList.toggle('is-invalid', Boolean(message));
            field.setAttribute('aria-invalid', message ? 'true' : 'false');
        });
    }

    function validateRadioGroup(form, name) {
        var radios = choice(form.querySelectorAll('input[type="radio"][name="' + name + '"]'));
        if (!radios.length) { return true; }
        var required = radios.some(function (radio) { return radio.required; });
        var checked = radios.some(function (radio) { return radio.checked; });
        var message = '';
        if (required && !checked) {
            message = 'Please choose an option to continue.';
        }
        setFieldError(form, name, message, []);
        radios.forEach(function (radio) {
            radio.setAttribute('aria-invalid', message ? 'true' : 'false');
        });
        return message === '';
    }

    function validateField(form, field) {
        if (!field.name || field.disabled || field.type === 'hidden' || field.type === 'submit' || field.type === 'button') { return true; }
        var value = field.value == null ? '' : String(field.value);
        var trimmed = value.trim();
        var message = '';
        var length = value.length;
        var group = field.closest('.form-group');
        var label = fieldLabel(form, field);

        if (field.required && trimmed === '') {
            if (field.tagName === 'SELECT') { message = 'Please choose an option.'; }
            else if (field.type === 'file') { message = 'Choose a file to upload.'; }
            else if (field.type === 'date') { message = 'Please choose a date.'; }
            else { message = label ? 'Please fill in "' + label + '".' : 'Please fill in this field.'; }
            if (label.length > 42) { message = message === 'Choose a file to upload.' ? message : 'Please fill in this field.'; }
        } else if (trimmed !== '') {
            if (field.type === 'file') {
                var files = field.files;
                if (files && files.length > 0) {
                    var file = files[0];
                    var allowedExt = (field.getAttribute('data-allowed-ext') || '').split(',').filter(function (item) { return item !== ''; });
                    var fileName = file.name || '';
                    var fileExt = fileName.indexOf('.') !== -1 ? fileName.split('.').pop().toLowerCase() : '';
                    var maxFileSize = parseInt(field.getAttribute('data-max-size') || '0', 10);
                    if (allowedExt.length && allowedExt.indexOf(fileExt) === -1) {
                        message = 'Choose a PDF, PNG, JPG, JPEG, WEBP, ZIP, or DOCX file.';
                    } else if (maxFileSize > 0 && file.size > maxFileSize) {
                        message = 'That file is larger than 5 MB. Choose a smaller file.';
                    }
                }
            } else if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed)) {
                message = 'Enter a valid email address, for example name@wcu.edu.et.';
            } else if (field.type === 'url') {
                var urlOk = /^https?:\/\/[^\s]+$/i.test(trimmed);
                if (urlOk) {
                    try { new URL(trimmed); } catch (error) { urlOk = false; }
                }
                if (!urlOk) { message = 'Enter a full link starting with http:// or https://.'; }
            } else if (field.type === 'date') {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) {
                    message = 'Enter a valid date.';
                } else if (field.min && trimmed < field.min) {
                    message = field.getAttribute('data-min-message') || 'Choose a date on or after ' + field.min + '.';
                }
            } else if (field.type === 'number') {
                var numberValue = Number(trimmed);
                if (!isFinite(numberValue)) {
                    message = 'Enter a valid number.';
                } else if (field.min !== '' && numberValue < Number(field.min)) {
                    message = field.getAttribute('data-min-message') || 'Enter a value of at least ' + field.min + '.';
                } else if (field.max !== '' && numberValue > Number(field.max)) {
                    message = field.getAttribute('data-max-message') || 'Enter a value no greater than ' + field.max + '.';
                }
            }

            if (!message && field.minLength > 0 && length < field.minLength) {
                message = label ? label + ': use at least ' + field.minLength + ' characters (' + length + ' used).' : 'Use at least ' + field.minLength + ' characters (' + length + ' used).';
                if (label.length > 34) { message = 'Use at least ' + field.minLength + ' characters (' + length + ' used).'; }
            }
            if (!message && field.maxLength > 0 && length > field.maxLength) {
                message = 'Use ' + field.maxLength + ' characters or fewer.';
            }
            if (!message && field.pattern) {
                var patternOk = true;
                try { patternOk = new RegExp('^(?:' + field.pattern + ')$').test(trimmed); } catch (error) { patternOk = true; }
                if (!patternOk) { message = field.getAttribute('title') || 'Use the requested format.'; }
            }
            if (!message && field.hasAttribute('data-match')) {
                var selector = field.getAttribute('data-match');
                var other = null;
                try { other = form.querySelector(selector); } catch (error) { other = null; }
                if (other && other.value !== value) { message = 'The two values do not match.'; }
            }
        }

        setFieldError(form, field.name, message, [field]);
        return message === '';
    }

    function validateForm(form) {
        var valid = true;
        var firstInvalid = null;
        var seenRadioGroups = {};

        choice(form.querySelectorAll('input, select, textarea')).forEach(function (field) {
            if (!field.name || field.disabled || field.hasAttribute('data-no-validate')) { return; }
            if (field.type === 'hidden' || field.type === 'submit' || field.type === 'button' || field.type === 'reset') { return; }
            var ok;
            if (field.type === 'radio') {
                if (seenRadioGroups[field.name]) { return; }
                seenRadioGroups[field.name] = true;
                ok = validateRadioGroup(form, field.name);
            } else {
                ok = validateField(form, field);
            }
            if (!ok) {
                valid = false;
                if (!firstInvalid) { firstInvalid = field; }
            }
        });

        var formAlert = form.querySelector('[data-form-alert]');
        if (formAlert) { formAlert.hidden = valid; }
        if (!valid && firstInvalid) {
            try { firstInvalid.focus({ preventScroll: true }); } catch (error) { firstInvalid.focus(); }
            if (firstInvalid.type === 'radio' || firstInvalid.type === 'hidden') {
                var errorElement = form.querySelector('[data-error-for="' + firstInvalid.name + '"]');
                if (errorElement && errorElement.scrollIntoView) { errorElement.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            }
        }
        return valid;
    }

    choice(doc.querySelectorAll('form[data-validate]')).forEach(function (form) {
        form.setAttribute('novalidate', '');

        form.addEventListener('submit', function (event) {
            if (!validateForm(form)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });

        function liveValidate(field) {
            if (!field || !field.name || field.disabled || field.hasAttribute('data-no-validate')) { return; }
            if (field.type === 'radio') {
                validateRadioGroup(form, field.name);
            } else {
                validateField(form, field);
            }
            // Keep "confirm password" style fields in sync when their source changes.
            choice(form.querySelectorAll('[data-match]')).forEach(function (matchField) {
                if (matchField === field) { return; }
                try {
                    if (field.matches(matchField.getAttribute('data-match'))) { validateField(form, matchField); }
                } catch (error) { /* invalid selector */ }
            });
            var formAlert = form.querySelector('[data-form-alert]');
            if (formAlert && !formAlert.hidden) {
                var hasVisibleError = choice(form.querySelectorAll('.is-invalid')).length > 0 ||
                    choice(form.querySelectorAll('.field-error')).some(function (el) { return !el.hidden && el.textContent.trim() !== ''; });
                if (!hasVisibleError) { formAlert.hidden = true; }
            }
        }

        form.addEventListener('input', function (event) { liveValidate(event.target); });
        form.addEventListener('change', function (event) { liveValidate(event.target); });
    });

    /* ----------------------------------------------------------------------
     * Role toggle on the registration form (student / provider fields)
     * ------------------------------------------------------------------- */
    (function initRoleToggle() {
        var radios = choice(doc.querySelectorAll('[data-role-choice]'));
        if (!radios.length) { return; }
        var groups = choice(doc.querySelectorAll('[data-role-fields]'));

        function syncRole() {
            var checked = radios.filter(function (radio) { return radio.checked; })[0];
            var role = checked ? checked.value : '';
            groups.forEach(function (group) {
                var active = group.getAttribute('data-role-fields') === role;
                group.hidden = !active;
                choice(group.querySelectorAll('input, select, textarea')).forEach(function (field) {
                    if (!field.hasAttribute('data-required')) { return; }
                    if (active) {
                        field.setAttribute('required', '');
                    } else {
                        field.removeAttribute('required');
                        field.classList.remove('is-invalid');
                        field.setAttribute('aria-invalid', 'false');
                    }
                });
                if (!active) {
                    choice(group.querySelectorAll('[data-error-for]')).forEach(function (error) {
                        error.textContent = '';
                        error.hidden = true;
                    });
                }
            });
        }

        radios.forEach(function (radio) { radio.addEventListener('change', syncRole); });
        syncRole();
    })();

    /* ----------------------------------------------------------------------
     * Multi-format submission: switch between link and file upload panels
     * ------------------------------------------------------------------- */
    (function initSubmitModes() {
        choice(doc.querySelectorAll('[data-submit-form]')).forEach(function (form) {
            var radios = choice(form.querySelectorAll('[data-submit-mode]'));
            var panels = choice(form.querySelectorAll('[data-submit-panel]'));
            if (!radios.length || !panels.length) { return; }

            function syncSubmitMode() {
                var checked = radios.filter(function (radio) { return radio.checked; })[0];
                var mode = checked ? checked.value : 'link';
                panels.forEach(function (panel) {
                    var active = panel.getAttribute('data-submit-panel') === mode;
                    panel.hidden = !active;
                    choice(panel.querySelectorAll('[data-mode-required]')).forEach(function (field) {
                        field.disabled = !active;
                        if (active) {
                            field.setAttribute('required', '');
                        } else {
                            field.removeAttribute('required');
                            field.classList.remove('is-invalid');
                            field.setAttribute('aria-invalid', 'false');
                        }
                    });
                    if (!active) {
                        choice(panel.querySelectorAll('[data-error-for]')).forEach(function (error) {
                            error.textContent = '';
                            error.hidden = true;
                        });
                    }
                });
                var formAlert = form.querySelector('[data-form-alert]');
                if (formAlert) { formAlert.hidden = true; }
            }

            radios.forEach(function (radio) { radio.addEventListener('change', syncSubmitMode); });
            syncSubmitMode();
        });
    })();

    /* ----------------------------------------------------------------------
     * Character counters
     * ------------------------------------------------------------------- */
    choice(doc.querySelectorAll('[data-counter-for]')).forEach(function (field) {
        var target = doc.getElementById(field.getAttribute('data-counter-for'));
        if (!target) { return; }
        var max = parseInt(field.getAttribute('maxlength') || '0', 10);
        var update = function () {
            var length = field.value.length;
            target.textContent = max > 0 ? length + ' / ' + max : String(length);
            target.classList.toggle('is-near', max > 0 && length > max * 0.9 && length <= max);
            target.classList.toggle('is-over', max > 0 && length > max);
        };
        field.addEventListener('input', update);
        update();
    });

    /* ----------------------------------------------------------------------
     * Star rating input (1–5)
     * ------------------------------------------------------------------- */
    choice(doc.querySelectorAll('.rating-input')).forEach(function (group) {
        var output = group.querySelector('[data-rating-output]') || group.parentNode.querySelector('[data-rating-output]');
        var update = function () {
            var checked = group.querySelector('input[type="radio"]:checked');
            if (output) { output.textContent = (checked ? checked.value : '0') + ' / 5'; }
        };
        group.addEventListener('change', update);
        update();
    });
})();
