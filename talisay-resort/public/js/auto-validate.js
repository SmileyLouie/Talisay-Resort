/*
 * Automatic form checks for every POST form on the website and the admin portal.
 * Shows a message under each field as people type, locks "confirm password" until the
 * password is filled, checks names, emails and phone numbers with the server, and stops
 * a submit on the first problem. Add data-auto-validate="off" to a form to leave it alone.
 */
(function () {
    'use strict';

    const cfg = window.AUTO_VALIDATE || {};
    const NAME_FIELDS = ['first_name', 'middle_name', 'last_name', 'full_name', 'guest_name', 'guest_first_name', 'guest_middle_name', 'guest_last_name', 'account_name'];
    const PHONE_FIELDS = ['phone', 'guest_phone', 'contact_number', 'contact_phone', 'mobile', 'mobile_number', 'gcash_number', 'public_hotline', 'guest_contact', 'settings[contact_phone]', 'settings[public_hotline]'];
    const CONFIRM_FIELDS = { password_confirmation: 'password', new_password_confirmation: 'new_password', confirm_password: 'password' };
    const DATE_PAIRS = [
        ['check_in', 'check_out', true], ['check_in_date', 'check_out_date', true],
        ['booking_date', 'check_out_date', true], ['reschedule_check_in', 'reschedule_check_out', true],
        ['start_date', 'end_date', false], ['date_from', 'date_to', false], ['from', 'to', false],
    ];
    const NUMBER_PAIRS = [
        ['settings[min_extension_nights]', 'settings[max_extension_nights]', false],
        ['settings[late_refund_hours]', 'settings[full_refund_hours]', true],
        ['max_guests', 'daily_limit', false],
        ['price_per_hour', 'price_per_night', true],
    ];
    const SKIP_TYPES = ['hidden', 'submit', 'button', 'reset', 'image', 'search'];
    const LOCK_NOTE = 'Fill in your password first (at least 8 characters with letters and numbers).';

    const state = new WeakMap();
    const cache = new Map();
    let seq = 0;

    function info(field) {
        let s = state.get(field);
        if (!s) {
            s = { timer: null, msg: null, touched: false };
            state.set(field, s);
        }
        return s;
    }

    function enabled(form) {
        return !!form && form.tagName === 'FORM'
            && (form.getAttribute('method') || 'get').toLowerCase() === 'post'
            && !form.closest('[data-auto-validate="off"]');
    }

    function visible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function hasConstraints(field) {
        return !!(field.name || field.required || field.min !== '' || field.max !== '' || field.pattern || (field.validity && field.validity.customError));
    }

    function checkable(field) {
        if (!field || !hasConstraints(field) || field.disabled || SKIP_TYPES.includes(field.type)) return false;
        if (field.hasAttribute('data-no-validate')) return false;
        if (!enabled(field.form) || field.closest('[data-auto-validate="off"]')) return false;
        if (field.readOnly) return false;
        return visible(field) || ((field.type === 'radio' || field.type === 'checkbox') && field.closest('label') && visible(field.closest('label')));
    }

    function fieldsOf(form) {
        const seen = new Set();
        return Array.from(form.querySelectorAll('input, select, textarea')).filter((field) => {
            if (!checkable(field)) return false;
            if (field.type === 'radio' && field.name) {
                if (seen.has(field.name)) return false;
                seen.add(field.name);
            }
            return true;
        });
    }

    function labelOf(field) {
        let text = field.getAttribute('aria-label') || '';
        if (!text && field.id) {
            const label = document.querySelector('label[for="' + CSS.escape(field.id) + '"]');
            if (label) {
                const clone = label.cloneNode(true);
                clone.querySelectorAll('.hint, small, .req-star').forEach((n) => n.remove());
                text = clone.textContent;
            }
        }
        if (!text && field.closest('label')) {
            const clone = field.closest('label').cloneNode(true);
            clone.querySelectorAll('.hint, small, .req-star').forEach((n) => n.remove());
            text = clone.textContent;
        }
        if (!text && field.parentElement) {
            const label = field.parentElement.querySelector('label') || (field.parentElement.parentElement && field.parentElement.parentElement.classList.contains('fm-row') ? field.parentElement.parentElement.querySelector('label') : null);
            if (label) {
                const clone = label.cloneNode(true);
                clone.querySelectorAll('.hint, small, .req-star').forEach((n) => n.remove());
                text = clone.textContent;
            }
        }
        if (!text) text = field.placeholder || field.name.replace(/[_\[\]]+/g, ' ');
        text = text.replace(/\*/g, '').replace(/\(optional\)/ig, '').replace(/\s+/g, ' ').trim().replace(/:$/, '');
        if (!text) return 'this field';
        return /^[A-Z][a-z]/.test(text) ? text.charAt(0).toLowerCase() + text.slice(1) : text;
    }

    function prettyDate(value) {
        const date = new Date(String(value).length <= 10 ? value + 'T00:00' : value);
        if (isNaN(date)) return value;
        return String(date.getMonth() + 1).padStart(2, '0') + '/' + String(date.getDate()).padStart(2, '0') + '/' + date.getFullYear();
    }

    function confirmTarget(field) {
        const source = CONFIRM_FIELDS[field.name];
        return source && field.form ? field.form.elements.namedItem(source) : null;
    }

    function confirmFor(field) {
        if (!field.form || field.type !== 'password') return null;
        for (const [confirm, source] of Object.entries(CONFIRM_FIELDS)) {
            if (source === field.name) {
                const found = field.form.elements.namedItem(confirm);
                if (found) return found;
            }
        }
        return null;
    }

    function isNewPassword(field) {
        return field.type === 'password' && ['password', 'new_password'].includes(field.name)
            && field.getAttribute('autocomplete') !== 'current-password'
            && (!!confirmFor(field) || field.getAttribute('autocomplete') === 'new-password');
    }

    function nativeMessage(field) {
        const v = field.validity;
        const label = labelOf(field);
        const other = whoFor(field) === 'other';
        if (v.customError && field.validationMessage) return field.validationMessage;
        if (v.valueMissing) {
            if (field.type === 'checkbox') return 'Select this option to continue.';
            if (field.type === 'radio') return 'Choose one of the options.';
            if (field.type === 'file') return 'Attach ' + label + '.';
            if (field.type === 'email') return other ? 'Enter the email address.' : 'Enter your email address.';
            if (field.type === 'password') return 'Enter your password.';
            if (field.tagName === 'SELECT' || /date|time|month|week/.test(field.type)) return 'Choose ' + label + '.';
            if (/phone|mobile|contact/i.test(field.name || '') || /phone|mobile/i.test(label)) {
                return other ? 'Enter the mobile number.' : 'Enter your mobile number.';
            }
            return 'Enter ' + label + '.';
        }
        if (v.typeMismatch) {
            if (field.type === 'email') return 'Enter a valid email address.';
            if (field.type === 'url') return 'Enter a valid web address starting with https://.';
            return 'Enter a valid ' + label + '.';
        }
        if (v.badInput) {
            if (field.type === 'number') return 'Enter numbers only.';
            return 'Enter a complete ' + label + '.';
        }
        if (v.tooShort) return 'Use at least ' + field.minLength + ' characters.';
        if (v.tooLong) return 'Use ' + field.maxLength + ' characters or fewer.';
        if (v.rangeUnderflow) {
            return /date|time|month|week/.test(field.type) ? 'Choose a date on or after ' + prettyDate(field.min) + '.' : 'Enter ' + field.min + ' or more.';
        }
        if (v.rangeOverflow) {
            return /date|time|month|week/.test(field.type) ? 'Choose a date on or before ' + prettyDate(field.max) + '.' : 'Enter ' + field.max + ' or less.';
        }
        if (v.stepMismatch) {
            const step = Number(field.step || 1);
            return Number.isInteger(step) && step === 1 ? 'Enter a whole number.' : 'Use steps of ' + field.step + '.';
        }
        if (v.patternMismatch) return field.title || 'Check the format of ' + label + '.';
        return null;
    }

    function isAmenityField(field) {
        if ((field.name || '') !== 'name') return false;
        const action = (field.form && field.form.getAttribute('action')) || '';
        return /file-maintenance\/amenities/i.test(action) || /amenity/i.test(field.getAttribute('aria-label') || field.placeholder || '');
    }

    const amenityWordSet = new Set(Array.isArray(cfg.amenityWords) ? cfg.amenityWords.map((w) => String(w).toLowerCase()) : []);

    const KEYBOARD_MASH = [
        'qwer', 'wert', 'erty', 'rtyu', 'tyui', 'yuio', 'uiop', 'poiu', 'oiuy', 'iuyt', 'uytr', 'ytre', 'trew', 'rewq',
        'asdf', 'sdfg', 'dfgh', 'fghj', 'ghjk', 'hjkl', 'lkjh', 'kjhg', 'jhgf', 'hgfd', 'gfds', 'fdsa',
        'zxcv', 'xcvb', 'cvbn', 'vbnm', 'mnbv', 'nbvc', 'bvcx', 'vcxz',
        'sdsd', 'dfdf', 'fgfg', 'ghgh', 'hjhj', 'jkjk', 'klkl', 'asas', 'dada', 'fafa', 'gaga',
    ];
    const GIBBERISH_CLUSTERS = [
        'hs', 'dg', 'gd', 'dv', 'vd', 'sd', 'ds', 'df', 'fd', 'fg', 'gf', 'hj', 'jh', 'jk', 'kj',
        'hg', 'gj', 'jg', 'dk', 'kd', 'fk', 'kf', 'dh', 'hd', 'fh', 'hf', 'sg', 'gs', 'zx', 'xz',
        'cv', 'vc', 'vb', 'bv', 'bn', 'nb', 'vx', 'xv', 'zj', 'jz', 'qj', 'jq', 'qk', 'kq', 'qx', 'xq',
        'wv', 'vw', 'wf', 'fw', 'wg', 'gw', 'wj', 'jw', 'wk', 'kw', 'wm', 'mw', 'wp', 'pw',
    ];
    const ALLOWED_CLUSTERS = new Set([
        'bl', 'br', 'ch', 'cl', 'cr', 'dr', 'fl', 'fr', 'gl', 'gr', 'kl', 'kr', 'ng', 'nk', 'nt', 'nd',
        'ph', 'pl', 'pr', 'qu', 'sc', 'sh', 'sk', 'sl', 'sm', 'sn', 'sp', 'st', 'sw', 'th', 'tr',
        'tw', 'wh', 'wr', 'ck', 'ct', 'ft', 'lt', 'lk', 'lp', 'mp', 'nc', 'ns', 'pt', 'rb', 'rc', 'rd',
        'rf', 'rg', 'rk', 'rl', 'rm', 'rn', 'rp', 'rs', 'rt', 'rv', 'rz', 'ts', 'xt',
    ]);

    function looksLikeGibberishWord(word) {
        const len = word.length;
        if (len < 2) return !['a', 'i'].includes(word);
        if (len > 18) return true;
        if (!/[aeiouy]/.test(word)) return true;
        if (/(.)\1\1/.test(word) || /(.{2,3})\1/.test(word)) return true;
        for (const mash of KEYBOARD_MASH) {
            if (word.includes(mash)) return true;
        }
        if (/[^aeiouy]{4,}/.test(word) || /[aeiouy]{3,}/.test(word)) return true;
        for (const cl of GIBBERISH_CLUSTERS) {
            if (word.includes(cl)) return true;
        }
        if (len >= 6) {
            const consonants = word.replace(/[aeiouy]/g, '');
            if (consonants.length >= 4) {
                const homeRow = consonants.replace(/[^sdfghjk]/g, '').length;
                if (homeRow / consonants.length >= 0.7) return true;
            }
        }
        let rare = 0;
        for (let i = 0; i < len - 1; i++) {
            const a = word[i];
            const b = word[i + 1];
            if ('aeiouy'.includes(a) || 'aeiouy'.includes(b) || a === b) continue;
            if (ALLOWED_CLUSTERS.has(a + b)) continue;
            rare++;
        }
        return rare >= 1;
    }

    function isKnownAmenityWord(lower) {
        if (amenityWordSet.has(lower)) return true;
        if (lower.endsWith('ies') && lower.length > 4 && amenityWordSet.has(lower.slice(0, -3) + 'y')) return true;
        if (lower.endsWith('es') && lower.length > 3 && (amenityWordSet.has(lower.slice(0, -2)) || amenityWordSet.has(lower.slice(0, -2) + 'e'))) return true;
        if (lower.endsWith('s') && lower.length > 3 && amenityWordSet.has(lower.slice(0, -1))) return true;
        if (lower.endsWith('ed') && lower.length > 4) {
            const stem = lower.slice(0, -2);
            if (amenityWordSet.has(stem) || amenityWordSet.has(stem + 'e')) return true;
            if (stem.length > 2 && stem[stem.length - 1] === stem[stem.length - 2] && amenityWordSet.has(stem.slice(0, -1))) return true;
        }
        if (lower.endsWith('ing') && lower.length > 5) {
            const stem = lower.slice(0, -3);
            if (amenityWordSet.has(stem) || amenityWordSet.has(stem + 'e')) return true;
            if (stem.length > 2 && stem[stem.length - 1] === stem[stem.length - 2] && amenityWordSet.has(stem.slice(0, -1))) return true;
        }
        if (lower.endsWith('er') && lower.length > 4) {
            const stem = lower.slice(0, -2);
            if (amenityWordSet.has(stem) || amenityWordSet.has(stem + 'e')) return true;
        }
        return !looksLikeGibberishWord(lower);
    }

    function checkAmenityValue(field, trimmed) {
        if (!trimmed) return null;
        const key = trimmed.toLowerCase().replace(/[^a-z0-9]+/g, '');
        if (!key) return 'Enter a valid amenity name.';
        const editingEl = field.form ? field.form.elements.namedItem('editing_id') : null;
        const editingId = editingEl && editingEl.value ? Number(editingEl.value) : 0;
        const existing = Array.isArray(cfg.amenities)
            ? cfg.amenities.find((a) => a && a.key === key && Number(a.id) !== editingId)
            : null;
        if (existing) {
            return 'This amenity already exists ("' + existing.name + '"). Duplicate entries are not allowed.';
        }
        const tokens = trimmed.split(/[\s\-\/,()&+]+/).filter(Boolean);
        let hasWord = false;
        for (const raw of tokens) {
            const clean = raw.replace(/^[.'\"°”’]+|[.'\"°”’]+$/g, '');
            if (!clean) continue;
            if (/^\d+(k|g|v|w|m|cm|ft|in|hp|hr|hrs|mbps|gbps|l|ml|kg)?$/i.test(clean)) continue;
            const lower = clean.toLowerCase();
            if (!/^[a-z]+$/.test(lower)) {
                return '"' + raw + '" is not a valid English dictionary word.';
            }
            hasWord = true;
            if (!isKnownAmenityWord(lower)) {
                return '"' + raw + '" is not a valid English dictionary word.';
            }
        }
        if (!hasWord) return 'Enter a valid amenity name using English words.';
        return null;
    }

    function isPersonNameField(field) {
        const name = field.name || '';
        if (NAME_FIELDS.includes(name)) return true;
        if (name === 'name' && field.form) {
            return !!(field.form.querySelector('input[type="email"], input[type="tel"], input[name="current_password"], input[name="role"], select[name="role"]')
                || /profile|user|account|staff/i.test(field.form.action || field.form.id || ''));
        }
        return false;
    }

    function isPhoneLikeField(field) {
        const name = field.name || '';
        return field.type === 'tel' || PHONE_FIELDS.includes(name) || /phone|mobile|hotline/i.test(name);
    }

    function localMessage(field) {
        const value = typeof field.value === 'string' ? field.value : '';
        const trimmed = value.trim();
        const name = field.name || '';
        const textLike = field.tagName === 'TEXTAREA' || (field.tagName === 'INPUT' && !['checkbox', 'radio', 'file', 'range', 'color'].includes(field.type));

        if (field.required && textLike && field.type !== 'password' && value !== '' && trimmed === '') {
            return 'Enter ' + labelOf(field) + '.';
        }

        const confirmSource = confirmTarget(field);
        if (confirmSource) {
            if (!confirmSource.value && value) return 'Fill in your password first.';
            if (confirmSource.value && !value) return 'Type the same password again.';
            if (value !== confirmSource.value) return 'The passwords do not match.';
            return null;
        }

        if (field.type === 'file' && field.files && field.files.length > 0) {
            const accept = (field.getAttribute('accept') || '').toLowerCase();
            const isVideo = /video|\.mp4|\.webm|\.mov/.test(accept);
            const maxMB = isVideo ? 200 : 8;
            for (const file of Array.from(field.files)) {
                if (file.size > maxMB * 1024 * 1024) {
                    return 'Each file must be ' + maxMB + ' MB or smaller.';
                }
                if (accept.includes('image/') && !isVideo && file.type && !file.type.startsWith('image/')) {
                    return 'Choose a valid image file (JPG, PNG, or WebP).';
                }
                if (isVideo && file.type && !file.type.startsWith('video/')) {
                    return 'Choose a valid video file (MP4, WebM, or MOV).';
                }
            }
        }

        const native = nativeMessage(field);
        if (native) return native;

        if ((field.type === 'email' || /email/i.test(name)) && trimmed && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed)) {
            return 'Enter a valid email address.';
        }

        if (isPersonNameField(field) && trimmed) {
            if (/\d/.test(trimmed)) return 'Names cannot contain numbers.';
            if (!/^[A-Za-zÀ-ÖØ-öø-ÿÑñ\s.'-]+$/.test(trimmed)) return 'Use letters, spaces, hyphens, or periods only.';
            const letters = (trimmed.match(/[A-Za-zÀ-ÖØ-öø-ÿÑñ]/g) || []).length;
            if (name !== 'middle_name' && name !== 'guest_middle_name' && letters < 2) {
                return 'Enter at least 2 letters for ' + labelOf(field) + '.';
            }
        }

        if (isPhoneLikeField(field) && trimmed) {
            if (/[^0-9+\s()-]/.test(trimmed)) return 'Use digits only for the phone number.';
            const digits = trimmed.replace(/\D/g, '');
            if (/^09/.test(digits) && digits.length !== 11) {
                return 'Enter an 11-digit mobile number starting with 09.';
            }
            if (/^639/.test(digits) && digits.length !== 12) {
                return 'Enter a 12-digit mobile number starting with +639.';
            }
            if (digits.length < 7 || digits.length > 13) {
                return 'Enter a valid phone or mobile number.';
            }
        }

        if (name === 'tin' && trimmed && !/^\d{3}-\d{3}-\d{3}(-\d{3,5})?$|^\d{9,14}$/.test(trimmed)) {
            return 'Enter a valid TIN (e.g. 000-000-000-000).';
        }

        if ((field.type === 'url' || name === 'api_endpoint') && trimmed && !/^https?:\/\/[^\s/$.?#].[^\s]*$/i.test(trimmed)) {
            return 'Enter a valid URL starting with http:// or https://.';
        }

        if (/reference_number|cash_reference|balance_reference|refund_reference/.test(name) && trimmed) {
            if (field.getAttribute('inputmode') === 'numeric') {
                const digits = trimmed.replace(/\D/g, '');
                if (!/^\d+$/.test(trimmed) || digits.length < 6) {
                    return 'Enter a valid numeric reference number (at least 6 digits).';
                }
            } else if (trimmed.length < 4) {
                return 'Enter at least 4 characters for the reference number.';
            }
        }

        if (name === 'card_number_ui' && trimmed) {
            const digits = trimmed.replace(/\D/g, '');
            if (digits.length < 13 || digits.length > 19) return 'Enter a valid 16-digit card number.';
        }
        if (name === 'card_expiry_ui' && trimmed) {
            const m = trimmed.match(/^(0[1-9]|1[0-2])\s*\/\s*(\d{2}|\d{4})$/);
            if (!m) return 'Enter expiry as MM/YY.';
        }
        if (name === 'card_cvc_ui' && trimmed && !/^\d{3,4}$/.test(trimmed)) {
            return 'Enter the 3 or 4-digit CVC.';
        }

        if (isNewPassword(field) && value) {
            if (value.length < 8) return 'Use at least 8 characters.';
            if (!/[A-Za-z]/.test(value) || !/\d/.test(value)) return 'Use both letters and numbers in your password.';
        }

        for (const [start, end, strict] of DATE_PAIRS) {
            if (name !== end || !value || !field.form) continue;
            const from = field.form.elements.namedItem(start);
            if (!from || !from.value) continue;
            if (strict ? value <= from.value : value < from.value) {
                return labelOf(field).replace(/^./, (c) => c.toUpperCase()) + ' must be ' + (strict ? 'after ' : 'on or after ') + labelOf(from) + '.';
            }
        }

        if (name === 'settings[closing_time]' && value && field.form) {
            const open = field.form.elements.namedItem('settings[opening_time]');
            if (open && open.value && value <= open.value) {
                return 'Closing time must be after opening time.';
            }
        }

        if (name === 'schedule' && trimmed) {
            const hasTime = /\b\d{1,2}(:\d{2})?\s*(am|pm|a\.m\.|p\.m\.)\b|\b\d{1,2}:\d{2}\b/i.test(trimmed);
            const hasWord = /\b(daily|every\s*day|everyday|morning|afternoon|evening|night|weekend|weekday|hourly|arrangement|request|anytime|open|flexible|mon|tue|wed|thu|fri|sat|sun)\b/i.test(trimmed);
            if (!hasTime && !hasWord) {
                return 'Enter a valid schedule (e.g. Daily, 8:00 AM - 4:00 PM).';
            }
        }

        if (name === 'duration' && trimmed) {
            if (!/^(\d+(\.\d+)?(\s*[-–to]+\s*\d+(\.\d+)?)?\s*(hour|hours|hr|hrs|minute|minutes|min|mins|day|days)\b|(half|full|whole)\s+day\b)/i.test(trimmed)) {
                return 'Enter a valid duration (e.g. 2 hours or 30 mins).';
            }
        }

        if (isAmenityField(field) && trimmed) {
            const amenityErr = checkAmenityValue(field, trimmed);
            if (amenityErr) return amenityErr;
        }

        if (['title', 'label', 'settings[exclusive_title]', 'settings[resort_name]'].includes(name) || (name === 'name' && !isPersonNameField(field))) {
            if (trimmed) {
                const letters = (trimmed.match(/[A-Za-zÀ-ÖØ-öø-ÿÑñ]/g) || []).length;
                if (letters < 2) return 'Enter at least 2 letters for ' + labelOf(field) + '.';
                if (!/[aeiouyAEIOUYÀ-ÖØ-öø-ÿ]/.test(trimmed) || /(.)\1{3,}/.test(trimmed)) {
                    return 'Enter a clear, valid ' + labelOf(field) + '.';
                }
            }
        }

        if (['description', 'response', 'instructions', 'comment', 'reason', 'rejection_reason', 'cancellation_reason', 'settings[exclusive_description]', 'settings[exclusive_information]', 'settings[exclusive_occasions]'].includes(name) && trimmed) {
            const letters = (trimmed.match(/[A-Za-zÀ-ÖØ-öø-ÿÑñ]/g) || []).length;
            if (letters < 3 || !/[aeiouyAEIOUYÀ-ÖØ-öø-ÿ]/.test(trimmed) || /(.)\1{4,}/.test(trimmed) || /^[bcdfghjklmnpqrstvwxzBCDFGHJKLMNPQRSTVWXZ0-9\s]+$/.test(trimmed)) {
                return 'Enter a clear, meaningful ' + labelOf(field) + '.';
            }
        }

        if (name === 'price_per_hour' && trimmed && field.form) {
            const nightEl = field.form.elements.namedItem('price_per_night');
            if (nightEl && String(nightEl.value || '').trim()) {
                const hourly = Number(trimmed);
                const nightly = Number(nightEl.value);
                if (Number.isFinite(hourly) && Number.isFinite(nightly) && hourly >= nightly) {
                    return 'Rate per hour must be less than rate per night.';
                }
            }
        }

        for (const [minName, maxName, strict] of NUMBER_PAIRS) {
            if (name !== maxName || !trimmed || !field.form) continue;
            const minEl = field.form.elements.namedItem(minName);
            if (!minEl || !String(minEl.value || '').trim()) continue;
            const a = Number(minEl.value);
            const b = Number(trimmed);
            if (Number.isFinite(a) && Number.isFinite(b) && (strict ? b <= a : b < a)) {
                return labelOf(field).replace(/^./, (c) => c.toUpperCase()) + ' must be ' + (strict ? 'greater than ' : 'at least ') + labelOf(minEl) + '.';
            }
        }

        return null;
    }

    function serverField(field) {
        const name = field.name;
        const form = field.form;
        if (field.type === 'password' || !field.value.trim()) return null;
        if (field.value.trim() === String(field.defaultValue || '').trim()) return null;
        if (NAME_FIELDS.includes(name)) return name;
        if (name === 'name' && form && (form.querySelector('input[type="email"]') || form.querySelector('input[type="tel"]'))) return 'name';
        if (field.type === 'email' || name === 'email' || name === 'guest_email') return 'email';
        if (PHONE_FIELDS.includes(name) || field.type === 'tel') return 'phone';
        return null;
    }

    function whoFor(field) {
        const form = field.form;
        const marked = field.closest('[data-av-who]') || (form && form.closest('[data-av-who]'));
        if (marked) return marked.getAttribute('data-av-who') || 'self';
        if (/^guest_/.test(field.name)) return 'other';
        if (form && /manualBookingForm|exclusiveBookingForm|createUserForm/.test(form.id || '')
            && ['first_name', 'middle_name', 'last_name', 'email', 'phone'].includes(field.name)) {
            return 'other';
        }
        return cfg.who || 'self';
    }

    function serverCheck(field) {
        const kind = serverField(field);
        if (!kind || !cfg.checkUrl) return Promise.resolve(null);
        const who = whoFor(field);
        const value = field.value.trim();
        const key = kind + '|' + who + '|' + value;
        if (cache.has(key)) return Promise.resolve(cache.get(key));

        const body = new FormData();
        body.append('field', kind);
        body.append('value', value);
        body.append('signup', '0');
        body.append('required', field.required ? '1' : '0');
        body.append('who', who);

        return fetch(cfg.checkUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': cfg.csrf || '', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                const message = data && data.ok === false ? data.message || 'Check this field.' : null;
                if (data) cache.set(key, message);
                return message;
            })
            .catch(() => null);
    }

    const CONTROL_WRAPPERS = '.unit-affix, .input-group, .staff-password, .lp-pw, .pw-wrap, .act-price, .lp-paysend-peso, .res-dates, .tour-order-field, .gal-drop';

    function controlTarget(field) {
        if (field.type === 'radio' || field.type === 'checkbox') {
            const group = field.closest('fieldset, [role="radiogroup"], .manual-choice');
            if (group) return group;
            return field.closest('label') || field;
        }
        const wrapper = field.closest(CONTROL_WRAPPERS);
        if (wrapper && (wrapper.classList.contains('js-duration-wrap') || wrapper.querySelectorAll('input:not([type="hidden"]), select, textarea').length === 1)) {
            return wrapper;
        }
        return field;
    }

    function needsVerticalShell(target) {
        const parent = target.parentElement;
        if (!parent || parent.tagName === 'FORM' || parent.tagName === 'LABEL') return false;
        if (parent.classList.contains('av-field')) return false;
        const style = getComputedStyle(parent);
        const display = style.display || '';
        const isGrid = /grid/.test(display);
        const isRowFlex = /flex/.test(display) && (style.flexDirection || 'row').startsWith('row');
        if (!isGrid && !isRowFlex) return false;
        return parent.children.length > 1 || isGrid || target.matches(CONTROL_WRAPPERS);
    }

    function fieldShell(field) {
        const target = controlTarget(field);
        const parent = target.parentElement;
        if (parent && parent.classList.contains('av-field')) return parent;

        if (needsVerticalShell(target)) {
            const shell = document.createElement('div');
            const isInlineBox = parent.classList.contains('unit-inline')
                || target.classList.contains('unit-narrow')
                || target.classList.contains('unit-number')
                || (!!target.style && !!target.style.maxWidth);
            shell.className = isInlineBox ? 'av-field av-field-inline' : 'av-field';
            parent.insertBefore(shell, target);
            shell.appendChild(target);
            return shell;
        }

        return target;
    }

    function show(field, message, good) {
        const s = info(field);
        if (!message) {
            if (s.msg) {
                s.msg.remove();
                s.msg = null;
            }
            field.classList.remove('av-bad');
            field.removeAttribute('aria-invalid');
            field.classList.toggle('av-good', !!good);
            return;
        }
        const shell = fieldShell(field);
        const isWrapped = !!(shell.classList && shell.classList.contains('av-field'));
        if (!s.msg) {
            s.msg = document.createElement('div');
            s.msg.className = 'av-msg';
            s.msg.id = 'av-msg-' + (++seq);
            s.msg.setAttribute('role', 'alert');
            if (isWrapped) {
                shell.appendChild(s.msg);
            } else {
                let after = shell;
                while (after.nextElementSibling && after.nextElementSibling.classList.contains('av-msg')) {
                    after = after.nextElementSibling;
                }
                after.insertAdjacentElement('afterend', s.msg);
            }
            const described = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            described.push(s.msg.id);
            field.setAttribute('aria-describedby', described.join(' '));
        } else {
            const expectedParent = isWrapped ? shell : shell.parentElement;
            if (expectedParent && s.msg.parentElement !== expectedParent) {
                if (isWrapped) shell.appendChild(s.msg);
                else shell.insertAdjacentElement('afterend', s.msg);
            }
        }
        s.msg.textContent = message;
        field.classList.add('av-bad');
        field.classList.remove('av-good');
        field.setAttribute('aria-invalid', 'true');
    }

    function clearScope(root) {
        if (!root || !root.querySelectorAll) return;
        root.querySelectorAll('input, select, textarea').forEach((field) => {
            const s = state.get(field);
            if (s) {
                clearTimeout(s.timer);
                if (s.msg) {
                    s.msg.remove();
                    s.msg = null;
                }
            }
            field.classList.remove('av-bad', 'av-good', 'av-checking');
            field.removeAttribute('aria-invalid');
        });
    }

    function deservesGood(field) {
        return !!field.value && (isNewPassword(field) || !!confirmTarget(field) || ['email', 'tel'].includes(field.type) || NAME_FIELDS.includes(field.name) || field.name === 'name');
    }

    function check(field) {
        const local = localMessage(field);
        if (local) {
            show(field, local);
            return Promise.resolve(false);
        }
        if (!serverField(field)) {
            show(field, null, deservesGood(field));
            return Promise.resolve(true);
        }
        const value = field.value;
        field.classList.add('av-checking');
        return serverCheck(field).then((message) => {
            field.classList.remove('av-checking');
            if (field.value !== value) return true;
            show(field, message, !message);
            return !message;
        });
    }

    function syncLock(password) {
        const confirm = confirmFor(password);
        if (!confirm || confirm.disabled) return;
        const locked = password.value.length < 8;
        if (locked && !confirm.dataset.avLocked) {
            confirm.dataset.avLocked = '1';
            confirm.dataset.avPlaceholder = confirm.placeholder || '';
            confirm.readOnly = true;
            confirm.value = '';
            confirm.placeholder = 'Fill in your password first';
            confirm.classList.add('av-locked');
            confirm.classList.remove('av-good', 'av-bad');
            show(confirm, null);
        } else if (!locked && confirm.dataset.avLocked) {
            delete confirm.dataset.avLocked;
            confirm.readOnly = false;
            confirm.placeholder = confirm.dataset.avPlaceholder || '';
            confirm.classList.remove('av-locked');
            show(confirm, null);
        } else if (locked) {
            confirm.value = '';
        }
    }

    function prepare(root) {
        const forms = root.tagName === 'FORM' ? [root] : Array.from(root.querySelectorAll('form'));
        forms.forEach((form) => {
            if (!enabled(form)) return;
            form.noValidate = true;
            Array.from(form.elements).forEach((field) => {
                if (field.type === 'password' && confirmFor(field) && isNewPassword(field)) syncLock(field);
            });
        });
    }

    function schedule(field, wait) {
        const s = info(field);
        clearTimeout(s.timer);
        s.timer = setTimeout(() => check(field), wait);
    }

    document.addEventListener('input', (event) => {
        const field = event.target;
        if (!field.form || !enabled(field.form)) return;
        info(field).touched = true;
        if (field.type === 'password' && isNewPassword(field)) {
            syncLock(field);
            const confirm = confirmFor(field);
            if (confirm && confirm.value) schedule(confirm, 200);
        }
        if (!checkable(field)) return;
        const pair = DATE_PAIRS.find(([start]) => start === field.name);
        if (pair && field.form.elements.namedItem(pair[1]) && field.form.elements.namedItem(pair[1]).value) {
            schedule(field.form.elements.namedItem(pair[1]), 200);
        }
        const numPair = NUMBER_PAIRS.find(([minName]) => minName === field.name);
        if (numPair && field.form.elements.namedItem(numPair[1]) && field.form.elements.namedItem(numPair[1]).value) {
            schedule(field.form.elements.namedItem(numPair[1]), 200);
        }
        if (field.name === 'settings[opening_time]' && field.form.elements.namedItem('settings[closing_time]')) {
            schedule(field.form.elements.namedItem('settings[closing_time]'), 200);
        }
        const isServer = serverField(field);
        const wait = localMessage(field) ? 150 : (isServer === 'email' ? 750 : (isServer ? 450 : 180));
        schedule(field, wait);
    }, true);

    document.addEventListener('change', (event) => {
        const field = event.target;
        if (!checkable(field)) return;
        info(field).touched = true;
        if (['checkbox', 'radio', 'file'].includes(field.type) || field.tagName === 'SELECT' || /date|time/.test(field.type)) {
            schedule(field, 0);
        }
    }, true);

    document.addEventListener('focusout', (event) => {
        const field = event.target;
        if (!checkable(field)) return;
        const s = info(field);
        if (!field.value && !s.msg && !s.touched && !field.required && !(field.validity && field.validity.customError)) return;
        schedule(field, 0);
    }, true);

    document.addEventListener('focusin', (event) => {
        const field = event.target;
        if (!field || !field.dataset || !field.dataset.avLocked) return;
        show(field, LOCK_NOTE);
        const password = confirmTarget(field);
        if (password) setTimeout(() => password.focus(), 0);
    }, true);

    function focusFirst(field) {
        field.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => field.focus({ preventScroll: true }), 250);
    }

    window.addEventListener('submit', (event) => {
        const form = event.target;
        if (!enabled(form)) return;
        if (form.dataset.avPassed) {
            delete form.dataset.avPassed;
            return;
        }

        let firstBad = null;
        const pending = [];
        fieldsOf(form).forEach((field) => {
            clearTimeout(info(field).timer);
            const local = localMessage(field);
            if (local) {
                show(field, local);
                firstBad = firstBad || field;
                return;
            }
            if (serverField(field)) {
                pending.push(field);
            } else {
                show(field, null, deservesGood(field));
            }
        });

        if (firstBad) {
            event.preventDefault();
            event.stopImmediatePropagation();
            focusFirst(firstBad);
            return;
        }
        if (!pending.length) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter && event.submitter.form === form ? event.submitter : null;
        if (submitter) submitter.classList.add('av-wait');
        Promise.all(pending.map((field) => check(field).then((ok) => (ok ? null : field)))).then((results) => {
            if (submitter) submitter.classList.remove('av-wait');
            const bad = results.find(Boolean);
            if (bad) {
                focusFirst(bad);
                return;
            }
            form.dataset.avPassed = '1';
            if (typeof form.requestSubmit === 'function') {
                submitter ? form.requestSubmit(submitter) : form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }, true);

    document.addEventListener('reset', (event) => {
        if (event.target && event.target.tagName === 'FORM') clearScope(event.target);
    }, true);

    document.addEventListener('hidden.bs.modal', (event) => {
        clearScope(event.target);
    });

    function start() {
        prepare(document);
        new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType === 1 && (node.tagName === 'FORM' || node.querySelector('form'))) prepare(node);
                });
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
