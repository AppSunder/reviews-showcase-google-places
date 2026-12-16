/*!
 * RichPlugins rpi library (admin part), readable source as served on the upstream CDN for
 * Rich Showcase for Google Reviews 7.2, unchanged except where the regression suite and build note it.
 * Copyright RichPlugins (support@richplugins.com). GPL-2.0-or-later, as the rest of the plugin.
 */
/**
 * Toast module
 *
 */

var rpi = rpi || {};

rpi.Toast = function(gopts) {

    gopts = gopts || {};

    const HTML =
        '<style>' +
            '.rpi-toast{' +
                'position:fixed;bottom:20px;right:20px;z-index:999999;' +
                'display:flex;flex-direction:column;gap:8px;' +
                'font-family:system-ui,-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;' +
            '}' +
            '.rpi-toast-msg{' +
                'min-width:220px;max-width:320px;padding:10px 14px;border-radius:8px;' +
                'background:#ffffff;color:#000000;box-shadow:0 10px 30px rgba(0,0,0,.15);' +
                'display:flex;align-items:center;gap:8px;font-size:13px;' +
                'opacity:0;transform:translateY(60px);' +
                'transition:transform .45s ease,opacity .45s ease;' +
            '}' +
            '.rpi-toast--success{background:#16a34a;color:#ffffff;}' +
            '.rpi-toast--error{background:#dc2626;color:#ffffff;}' +
            '.rpi-toast__close{background:none;border:0;font-size:18px;line-height:1;cursor:pointer;color:inherit;}' +
            '.rpi-toast__action{background:none;border:0;padding:0;font:inherit;font-weight:600;cursor:pointer;color:inherit;text-decoration:underline;}' +
        '</style>';

    let rootEl = document.querySelector('.rpi-toast');

    // In the page before the first message: a live region that arrives together with its text is often not read out.
    if (document.body) getRootEl(gopts.position);
    else document.addEventListener('DOMContentLoaded', function() { getRootEl(gopts.position); });

    function getRootEl(position) {
        if (!rootEl) {
            rootEl = document.createElement('div');
            rootEl.className = 'rpi-toast';
            // A live region from the start, so a message added later is read out without moving focus.
            rootEl.setAttribute('role', 'status');
            rootEl.setAttribute('aria-live', 'polite');
            rootEl.innerHTML = HTML;
            document.body.appendChild(rootEl);
            rootEl._timers = new Set();
            rootEl.addEventListener('mouseenter', function() {
                rootEl._hover = true;
                rootEl._timers.forEach(function(t) { clearTimeout(t.id); t.id = null; });
            });
            rootEl.addEventListener('mouseleave', function() {
                rootEl._hover = false;
                rootEl._timers.forEach(function(t) { t.id = setTimeout(t.fn, t.ms); });
            });
        }
        if (position === 'left') {
            rootEl.style.left = '20px';
            rootEl.style.right = '';
        } else {
            rootEl.style.right = '20px';
            rootEl.style.left = '';
        }
        return rootEl;
    }

    function show(opts) {
        opts = opts || {};
        if (!opts.msg) return;

        let position = opts.position || gopts.position || 'right';
        let timeout = (opts.timeout != null ? opts.timeout : gopts.timeout) || 30;
        let type = opts.type || 'default';

        let container = getRootEl(position);

        let el = document.createElement('div');
        el.className = 'rpi-toast-msg';
        if (type === 'success') el.className += ' rpi-toast--success';
        else if (type === 'error') el.className += ' rpi-toast--error';
        el.innerHTML = '<span style="flex:1;">' + opts.msg + '</span>' +
            (opts.action ? '<button type="button" class="rpi-toast__action">' + opts.action.label + '</button>' : '') +
            '<button type="button" class="rpi-toast__close">&times;</button>';
        container.appendChild(el);

        requestAnimationFrame(function() {
            el.style.opacity = '1';
            el.style.transform = 'translateY(0)';
        });

        function rm() {
            if (t) container._timers.delete(t);
            if (el.parentNode) el.parentNode.removeChild(el);
        }

        function hide() {
            el.style.pointerEvents = 'none';
            el.style.opacity = '0';
            el.style.transform = 'translateY(60px)';
            setTimeout(rm, 300);
        }

        var act = el.querySelector('.rpi-toast__action');
        if (act) {
            act.addEventListener('click', function(e) {
                e.stopPropagation();
                hide();
                opts.action.onClick();
            });
        }

        var btn = el.querySelector('.rpi-toast__close');
        if (btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                rm();
            });
        }

        if (timeout > 0) {
            var t = { ms: timeout * 1000, fn: hide, id: null };
            // Under the pointer the timer waits for mouseleave, like the toasts already showing.
            t.id = container._hover ? null : setTimeout(hide, t.ms);
            container._timers.add(t);
        }

        return el;
    }

    return {
        show: show
    };
};
;
var rpi = rpi || {};

rpi.Langs = {

    google: [
        { v: 'af', t: 'Afrikaans' },
        { v: 'sq', t: 'Albanian' },
        { v: 'am', t: 'Amharic' },
        { v: 'ar', t: 'Arabic' },
        { v: 'hy', t: 'Armenian' },
        { v: 'az', t: 'Azerbaijani' },
        { v: 'eu', t: 'Basque' },
        { v: 'be', t: 'Belarusian' },
        { v: 'bn', t: 'Bengali' },
        { v: 'bs', t: 'Bosnian' },
        { v: 'bg', t: 'Bulgarian' },
        { v: 'my', t: 'Burmese' },
        { v: 'ca', t: 'Catalan' },
        { v: 'zh', t: 'Chinese' },
        { v: 'zh-HK', t: 'Chinese (Hong Kong)' },
        { v: 'zh-CN', t: 'Chinese (Simplified)' },
        { v: 'zh-TW', t: 'Chinese (Traditional)' },
        { v: 'hr', t: 'Croatian' },
        { v: 'cs', t: 'Czech' },
        { v: 'da', t: 'Danish' },
        { v: 'nl', t: 'Dutch' },
        { v: 'en', t: 'English' },
        { v: 'et', t: 'Estonian' },
        { v: 'fa', t: 'Farsi' },
        { v: 'fil', t: 'Filipino' },
        { v: 'fi', t: 'Finnish' },
        { v: 'fr', t: 'French' },
        { v: 'fr-CA', t: 'French (Canada)' },
        { v: 'gl', t: 'Galician' },
        { v: 'ka', t: 'Georgian' },
        { v: 'de', t: 'German' },
        { v: 'el', t: 'Greek' },
        { v: 'gu', t: 'Gujarati' },
        { v: 'iw', t: 'Hebrew' },
        { v: 'hi', t: 'Hindi' },
        { v: 'hu', t: 'Hungarian' },
        { v: 'is', t: 'Icelandic' },
        { v: 'id', t: 'Indonesian' },
        { v: 'it', t: 'Italian' },
        { v: 'ja', t: 'Japanese' },
        { v: 'kn', t: 'Kannada' },
        { v: 'kk', t: 'Kazakh' },
        { v: 'km', t: 'Khmer' },
        { v: 'ko', t: 'Korean' },
        { v: 'ky', t: 'Kyrgyz' },
        { v: 'lo', t: 'Lao' },
        { v: 'lv', t: 'Latvian' },
        { v: 'lt', t: 'Lithuanian' },
        { v: 'mk', t: 'Macedonian' },
        { v: 'ms', t: 'Malay' },
        { v: 'ml', t: 'Malayalam' },
        { v: 'mr', t: 'Marathi' },
        { v: 'mn', t: 'Mongolian' },
        { v: 'ne', t: 'Nepali' },
        { v: 'no', t: 'Norwegian' },
        { v: 'pl', t: 'Polish' },
        { v: 'pt', t: 'Portuguese' },
        { v: 'pa', t: 'Punjabi' },
        { v: 'ro', t: 'Romanian' },
        { v: 'ru', t: 'Russian' },
        { v: 'sr', t: 'Serbian (Cyrillic)' },
        { v: 'sr-Latn', t: 'Serbian (Latin script)' },
        { v: 'si', t: 'Sinhalese' },
        { v: 'sk', t: 'Slovak' },
        { v: 'sl', t: 'Slovenian' },
        { v: 'es', t: 'Spanish' },
        { v: 'sw', t: 'Swahili' },
        { v: 'sv', t: 'Swedish' },
        { v: 'ta', t: 'Tamil' },
        { v: 'te', t: 'Telugu' },
        { v: 'th', t: 'Thai' },
        { v: 'tr', t: 'Turkish' },
        { v: 'uk', t: 'Ukrainian' },
        { v: 'ur', t: 'Urdu' },
        { v: 'uz', t: 'Uzbek' },
        { v: 'vi', t: 'Vietnamese' },
        { v: 'zu', t: 'Zulu' }
    ],

    tripadvisor: [
        { v: 'ar', t: 'Arabic' },
        { v: 'zh-CN', t: 'Chinese (Simplified)' },
        { v: 'zh-TW', t: 'Chinese (Traditional)' },
        { v: 'cs', t: 'Czech' },
        { v: 'da', t: 'Danish' },
        { v: 'nl', t: 'Dutch' },
        { v: 'en', t: 'English' },
        { v: 'fi', t: 'Finnish' },
        { v: 'fr', t: 'French' },
        { v: 'de', t: 'German' },
        { v: 'el', t: 'Greek' },
        { v: 'iw', t: 'Hebrew' },
        { v: 'hu', t: 'Hungarian' },
        { v: 'id', t: 'Indonesian' },
        { v: 'it', t: 'Italian' },
        { v: 'ja', t: 'Japanese' },
        { v: 'ko', t: 'Korean' },
        { v: 'no', t: 'Norwegian' },
        { v: 'pl', t: 'Polish' },
        { v: 'pt', t: 'Portuguese' },
        { v: 'ru', t: 'Russian' },
        { v: 'sr', t: 'Serbian' },
        { v: 'sk', t: 'Slovak' },
        { v: 'es', t: 'Spanish' },
        { v: 'sv', t: 'Swedish' },
        { v: 'th', t: 'Thai' },
        { v: 'tr', t: 'Turkish' },
        { v: 'vi', t: 'Vietnamese' }
    ],

    yelp: [
        { v: 'es_AR', t: 'Argentina: Spanish' },
        { v: 'en_AU', t: 'Australia: English' },
        { v: 'de_AT', t: 'Austria: German' },
        { v: 'fr_BE', t: 'Belgium: French' },
        { v: 'nl_BE', t: 'Belgium: Dutch' },
        { v: 'en_BE', t: 'Belgium: English' },
        { v: 'en_CA', t: 'Canada: English' },
        { v: 'fr_CA', t: 'Canada: French' },
        { v: 'zh_HK', t: 'Chinese (Hong Kong)' },
        { v: 'zh_TW', t: 'Chinese (Traditional)' },
        { v: 'es_CL', t: 'Chile: Spanish' },
        { v: 'cs_CZ', t: 'Czech' },
        { v: 'da_DK', t: 'Danish' },
        { v: 'nl_NL', t: 'Dutch' },
        { v: 'en_US', t: 'English' },
        { v: 'fil_PH', t: 'Filipino' },
        { v: 'fi_FI', t: 'Finnish' },
        { v: 'sv_FI', t: 'Finland: Swedish' },
        { v: 'fr_FR', t: 'French' },
        { v: 'de_DE', t: 'German' },
        { v: 'en_HK', t: 'Hong Kong: English' },
        { v: 'en_IE', t: 'Ireland: English' },
        { v: 'it_IT', t: 'Italian' },
        { v: 'ja_JP', t: 'Japanese' },
        { v: 'en_MY', t: 'Malaysia: English' },
        { v: 'ms_MY', t: 'Malay' },
        { v: 'es_MX', t: 'Mexico: Spanish' },
        { v: 'en_NZ', t: 'New Zealand: English' },
        { v: 'nb_NO', t: 'Norwegian' },
        { v: 'en_PH', t: 'Philippines: English' },
        { v: 'pl_PL', t: 'Polish' },
        { v: 'pt_PT', t: 'Portugal: Portuguese' },
        { v: 'pt_BR', t: 'Portuguese' },
        { v: 'en_SG', t: 'Singapore: English' },
        { v: 'es_ES', t: 'Spanish' },
        { v: 'de_CH', t: 'Switzerland: German' },
        { v: 'it_CH', t: 'Switzerland: Italian' },
        { v: 'fr_CH', t: 'Switzerland: French' },
        { v: 'en_CH', t: 'Switzerland: English' },
        { v: 'sv_SE', t: 'Swedish' },
        { v: 'tr_TR', t: 'Turkish' },
        { v: 'en_GB', t: 'United Kingdom: English' }
    ],

    /*
     * Country -> dominant review language, for defaulting a place's review
     * language from the place itself instead of the visitor/site locale.
     * Values must exist in `google` above (same set as GRW_LANGS and the
     * LOCALES allow-list in richplugins api/public/core.js) — consumers
     * verify before applying. Multilingual countries (CH, BE, CA, IN, ZA,
     * SG, LU, ...) are absent on purpose: no dominant review language means
     * the caller's fallback wins.
     */
    googleByCountry: {
        // Europe
        AL: 'sq', AM: 'hy', AT: 'de', AZ: 'az', BA: 'bs', BG: 'bg',
        CZ: 'cs', DE: 'de', DK: 'da', EE: 'et', ES: 'es', FI: 'fi',
        FR: 'fr', GB: 'en', GE: 'ka', GR: 'el', HR: 'hr', HU: 'hu',
        IE: 'en', IS: 'is', IT: 'it', LT: 'lt', LV: 'lv', MD: 'ro',
        MK: 'mk', NL: 'nl', NO: 'no', PL: 'pl', PT: 'pt', RO: 'ro',
        RS: 'sr', RU: 'ru', SE: 'sv', SI: 'sl', SK: 'sk', UA: 'uk',
        // Americas
        AR: 'es', BO: 'es', BR: 'pt', CL: 'es', CO: 'es', CR: 'es',
        CU: 'es', DO: 'es', EC: 'es', GT: 'es', HN: 'es', MX: 'es',
        NI: 'es', PA: 'es', PE: 'es', PY: 'es', SV: 'es', US: 'en',
        UY: 'es', VE: 'es',
        // Middle East / Africa
        AE: 'ar', BH: 'ar', DZ: 'ar', EG: 'ar', ET: 'am', GH: 'en',
        IL: 'iw', IQ: 'ar', IR: 'fa', JO: 'ar', KW: 'ar', LB: 'ar',
        LY: 'ar', MA: 'ar', NG: 'en', OM: 'ar', QA: 'ar', SA: 'ar',
        SY: 'ar', TN: 'ar', TR: 'tr', TZ: 'sw', YE: 'ar',
        // Asia / Oceania
        AU: 'en', BD: 'bn', CN: 'zh-CN', HK: 'zh-HK', ID: 'id',
        JP: 'ja', KH: 'km', KR: 'ko', LA: 'lo', LK: 'si', MM: 'my',
        MN: 'mn', MO: 'zh-HK', MY: 'ms', NP: 'ne', NZ: 'en', PH: 'fil',
        PK: 'ur', TH: 'th', TW: 'zh-TW', UZ: 'uz', VN: 'vi'
    },

    langForCountry: function(country) {
        if (!country) return null;
        return this.googleByCountry[String(country).trim().toUpperCase()] || null;
    }
};

if (typeof module !== 'undefined' && module.exports) {
    module.exports = rpi.Langs;
}
;
/*
 * Layout engine, format v1, for review cards and rating blocks (headers, badges, stickers).
 *
 *   layout  = section {"|" section} [";" "logo"]
 *   section = [attrs] column                     sections stacked top to bottom
 *   column  = row {"," row}                      "," — next line, below
 *   row     = item {"+" item | group}            "+" — to the right; "photo(name,time)" = "photo+(name,time)"
 *   item    = ["-"] (element | group | "~") [attrs]   "-" hides an element, "~" pushes what follows to the far edge
 *   group   = "(" column ")"
 *
 * Section attrs: center, band, sep, bubble, gap:N. Group attrs: center, band, sep, gap:N. Element attrs: band, sep, gap:N and the kind's own (KINDS).
 * A band is a plate behind what carries it, a sep a line before it: across the whole card on a section, a cell or a chip inside a row.
 * ";logo" puts the logo in the corner; a logo placed in the flow or on an element wins over it.
 * Unknown elements, overlays and repeats are dropped, unknown attrs are kept and ignored; a layout left without elements is an error.
 *
 * A kind names the elements, which element may carry which attr, the element that is always present and the root class.
 * The card kind keeps the review text always present; sections after it sit at the bottom of the card.
 * A product draws the elements it has (P); an element without a function renders nothing.
 *
 * The PHP twin is richplugins/plugins/shared/card-engine/class-card-engine.php: both must pass fixtures.json there.
 */
var rpi = rpi || {};

rpi.Card = (function () {
    'use strict';

    const KINDS = {
        card: {
            root: 'rpi-card',
            required: 'text',
            elements: ['photo', 'name', 'time', 'stars', 'text', 'logo', 'platform'],
            attrs: {top: ['photo'], logo: ['photo', 'name', 'stars']}
        },
        rating: {
            root: 'rpi-rate',
            required: null,
            elements: ['photo', 'name', 'title', 'scale', 'grade', 'stars', 'based', 'count', 'powered', 'logo', 'label', 'phrase', 'avatars', 'write', 'seeall'],
            attrs: {top: ['photo'], logo: ['photo', 'name', 'stars'], nonum: ['stars'], one: ['stars'], first: ['stars'], outof: ['grade'],
                    short: ['based', 'powered'], bold: ['based', 'count'], dot: ['count', 'based', 'label'], noauthor: ['phrase'], icon: ['label'], n: ['avatars']}
        }
    };
    const SECTION_ATTRS = ['center', 'band', 'sep', 'bubble', 'gap'];
    const GROUP_ATTRS = ['center', 'band', 'sep', 'gap'];
    // Every element takes these, after the kind's own.
    const ITEM_ATTRS = ['band', 'sep', 'gap'];
    const MAX_DEPTH = 16;

    const kindOf = kind => KINDS[kind] || KINDS.card;
    const itemAttrs = K => Object.keys(K.attrs).concat(ITEM_ATTRS);
    // Attribute names are any lowercase word, prototype names included.
    const ownAttr = (K, k) => Object.prototype.hasOwnProperty.call(K.attrs, k);

    /* ------------------------------------------------------------ format */

    function parse(src, kind) {
        const s = String(src == null ? '' : src).replace(/\s+/g, '');
        let i = 0, depth = 0;
        // Positions count characters, as PHP does, not UTF-16 units.
        const fail = msg => { throw new Error(msg + ' (position ' + (Array.from(s.slice(0, i)).length + 1) + ')'); };
        const unexpected = () => fail(i < s.length ? 'unexpected "' + String.fromCodePoint(s.codePointAt(i)) + '"' : 'unexpected end');

        function attrs() {
            if (s[i] !== '{') return null;
            const end = s.indexOf('}', i);
            if (end < 0) fail('missing }');
            // ";" starts the overlays, so it cannot appear inside braces.
            const semi = s.slice(i, end).indexOf(';');
            if (semi >= 0) {
                i += semi;
                unexpected();
            }
            const out = Object.create(null);
            s.slice(i + 1, end).split(',').filter(Boolean).forEach(a => {
                const [k, v] = a.split(':');
                if (!/^[a-z_]+$/.test(k)) fail('bad attribute "' + a + '"');
                // Longer digit runs stay text: PHP must read the same value, 32-bit builds included.
                out[k] = v === undefined ? true : (/^\d{1,9}$/.test(v) ? +v : v);
            });
            i = end + 1;
            return out;
        }

        function column() {
            const items = [row()];
            while (s[i] === ',') {
                i++;
                items.push(row());
            }
            return items.length === 1 ? items[0] : {dir: 'col', items};
        }

        function row() {
            const items = [item()];
            while (s[i] === '+' || s[i] === '(') {
                if (s[i] === '+') i++;
                items.push(item());
            }
            return items.length === 1 ? items[0] : {dir: 'row', items};
        }

        function item() {
            const hidden = s[i] === '-';
            if (hidden) i++;
            let node, a;
            if (s[i] === '(') {
                if (++depth > MAX_DEPTH) fail('groups nested too deep');
                i++;
                const inner = column();
                if (s[i] !== ')') fail('missing )');
                i++;
                depth--;
                a = attrs();
                // A group holding only a group opens into it, unless both carry attributes: then both stay. As Card_Engine does.
                const nested = inner.group && inner.attrs && a;
                node = !nested && inner.dir === 'col' ? Object.assign({}, inner) : {dir: 'col', items: [inner]};
                node.group = true;
            } else if (s[i] === '~') {
                i++;
                node = {spacer: true};
            } else {
                const m = /^[a-z_]+/.exec(s.slice(i));
                if (!m) unexpected();
                i += m[0].length;
                node = {el: m[0]};
            }
            if (a === undefined) a = attrs();
            if (a) node.attrs = a;
            if (hidden) node.hidden = true;
            return node;
        }

        const cut = s.indexOf(';');
        const flow = cut < 0 ? s.length : cut;
        const sections = [];
        do {
            if (sections.length) i++;
            const a = attrs() || {};
            const body = column();
            sections.push({attrs: a, items: body.dir === 'col' && !body.group ? body.items : [body]});
        } while (s[i] === '|' && i < flow);
        if (i !== flow) unexpected();

        let corner = false;
        if (cut >= 0) {
            i = cut + 1;
            s.slice(cut + 1).split(';').forEach(p => {
                if (!/^[a-z_]+(\{[a-z_0-9:,]*\})?$/.test(p)) fail('bad overlay "' + p + '"');
                if (p === 'logo') corner = true;
                i += p.length + 1;
            });
        }
        return normalize({kind: KINDS[kind] ? kind : 'card', sections, corner});
    }

    // Known attrs in a fixed order, so one layout has one spelling; attrs from a newer format are kept as they are.
    function tidy(a, known, K) {
        if (!a) return undefined;
        const out = Object.create(null);
        known.forEach(k => { if (a[k] !== undefined && (k !== 'gap' || typeof a[k] === 'number')) out[k] = a[k]; });
        Object.keys(a).forEach(k => {
            if (!SECTION_ATTRS.includes(k) && !ITEM_ATTRS.includes(k) && !ownAttr(K, k)) out[k] = a[k];
        });
        return Object.keys(out).length ? out : undefined;
    }

    function normalize(model) {
        const K = kindOf(model.kind);
        const known = itemAttrs(K);
        const seen = new Set();
        const clean = n => {
            if (n.el) {
                if (!K.elements.includes(n.el) || seen.has(n.el)) return null;
                seen.add(n.el);
                if (n.el === K.required) delete n.hidden;
                const a = n.attrs || {};
                Object.keys(K.attrs).forEach(k => { if (a[k] !== undefined && !K.attrs[k].includes(n.el)) delete a[k]; });
                if (a.logo) {
                    if (seen.has('logo')) delete a.logo;
                    else seen.add('logo');
                }
                n.attrs = tidy(a, known, K);
                if (!n.attrs) delete n.attrs;
                return n;
            }
            // The grammar accepts "-" on groups and spacers, but only elements can be hidden.
            delete n.hidden;
            n.attrs = tidy(n.attrs, n.spacer ? [] : GROUP_ATTRS, K);
            if (!n.attrs) delete n.attrs;
            if (n.spacer) return n;
            n.items = n.items.map(clean).filter(Boolean);
            if (!n.items.some(x => !x.spacer)) return null;
            // Serialize writes a one-item row as a group, and parse merges a group that holds only a group: undo both here.
            const only = n.items.length === 1 && n.items[0];
            if (only && !n.group) return only;
            if (only && only.group && !(n.attrs && only.attrs)) return Object.assign(only, n.attrs && {attrs: n.attrs});
            return n;
        };
        model.sections = model.sections
            .map(c => Object.assign(c, {attrs: tidy(c.attrs, SECTION_ATTRS, K) || {}, items: c.items.map(clean).filter(Boolean)}))
            .filter(c => c.items.some(x => !x.spacer));
        if (K.required && !seen.has(K.required)) {
            if (!model.sections.length) model.sections.push({attrs: {}, items: []});
            model.sections[model.sections.length - 1].items.push({el: K.required});
        }
        if (!model.sections.length) throw new Error('no elements');
        model.corner = !!model.corner && !seen.has('logo');
        return model;
    }

    function serialize(model) {
        const attrs = a => {
            const keys = a ? Object.keys(a) : [];
            return keys.length ? '{' + keys.map(k => a[k] === true ? k : k + ':' + a[k]).join(',') + '}' : '';
        };
        function out(n, parentDir) {
            let text;
            if (n.el) text = n.el;
            else if (n.spacer) text = '~';
            else {
                const parts = n.items.map(c => out(c, n.dir));
                const inner = n.dir === 'row'
                    ? parts.reduce((acc, p, k) => k === 0 ? p : acc + (n.items[k].group ? '' : '+') + p, '')
                    : parts.join(',');
                const bare = !n.group && !n.attrs && n.items.length > 1 && n.dir === 'row' && parentDir === 'col';
                text = bare ? inner : '(' + inner + ')';
            }
            return (n.hidden ? '-' : '') + text + attrs(n.attrs);
        }
        const flow = model.sections.map(c => attrs(c.attrs) + c.items.map(n => out(n, 'col')).join(',')).join('|');
        return flow + (model.corner ? ';logo' : '');
    }

    /* ------------------------------------------------------------ render */

    const visible = n => n.el ? !n.hidden : n.spacer ? false : n.items.some(visible);
    const leaves = n => n.el ? [n] : n.items ? n.items.reduce((all, c) => all.concat(leaves(c)), []) : [];
    const join = (...cls) => [...new Set(cls.filter(Boolean).join(' ').split(' ').filter(Boolean))].join(' ');
    const gapStyle = a => a && a.gap !== undefined ? ' style="--gap:' + (+a.gap) + 'px"' : '';

    // n without the leaf x; a row left with one item becomes that item.
    const without = (n, x) => {
        if (!n.items) return n === x ? null : n;
        const items = n.items.map(c => without(c, x)).filter(Boolean);
        if (!items.some(visible)) return null;
        return items.length === 1 && !n.group ? items[0] : Object.assign({}, n, {items});
    };
    // x moves out of the line that holds it onto a line of its own, just before the rest of that line.
    const alone = (items, x) => {
        const k = items.findIndex(n => leaves(n).includes(x));
        return items[k] === x ? items : [...items.slice(0, k), x, ...[without(items[k], x)].filter(Boolean), ...items.slice(k + 1)];
    };

    // "~" is a flexible gap before the next visible item, which is marked rpi-push: at the far end of its row when the row holds it,
    // at the start of the next line when it does not; at the bottom of a column.
    const FILL = '<i class="rpi-fill"></i>';
    function lines(items) {
        const out = [];
        let push = false;
        items.forEach(n => {
            if (n.spacer) push = true;
            else if (visible(n)) {
                out.push({n, push});
                push = false;
            }
        });
        return out;
    }

    /*
     * P is the product: its classes for the slot and the frame and one function per element it draws.
     * Each element function gets the data (a review or a business) and {cls, logo, attrs}, and returns a single root that carries cls.
     */
    function render(data, model, P) {
        const K = kindOf(model.kind);
        const shown = model.sections.filter(c => c.items.some(visible));
        const all = model.sections.reduce((acc, c) => acc.concat(leaves({items: c.items})), []);
        const anchorAt = K.required ? shown.findIndex(c => leaves({items: c.items}).some(l => l.el === K.required)) : -1;
        const bubbleAt = shown.findIndex(c => c.attrs.bubble);
        const bubble = bubbleAt >= 0;

        const host = all.find(l => l.attrs && l.attrs.logo);
        const logoOn = host && !host.hidden ? host.el : null;
        // The logo of a hidden element moves to the corner rather than disappearing with it.
        const corner = model.corner || !!host && host.hidden;

        const first = shown.length ? leaves({items: shown[0].items}).find(l => !l.hidden) : null;
        const avatop = !bubble && !!first && first.el === 'photo' && !!first.attrs && !!first.attrs.top;
        // The border lifts the photo's whole line, so nothing may share that line with it.
        if (avatop) shown[0] = Object.assign({}, shown[0], {items: alone(shown[0].items, first)});

        const own = a => join(a && a.center && 'rpi-center', a && a.band && 'rpi-band', a && a.sep && 'rpi-sep');
        const element = (n, cls) => P[n.el] ? P[n.el](data, {cls: join(cls, own(n.attrs)), logo: n.el === logoOn, attrs: n.attrs || {}}) : '';

        function node(n, cls) {
            if (n.el) return n.hidden ? '' : element(n, cls);
            if (!visible(n)) return '';
            return '<div class="' + join(n.dir === 'row' ? 'rpi-row12-center' : 'rpi-col6', cls, own(n.attrs)) + '"' + gapStyle(n.attrs) + '>' +
                lines(n.items).map(l => (l.push ? FILL : '') + node(l.n, l.push && 'rpi-push')).join('') + '</div>';
        }

        // A section is a box only when it needs one: several lines kept tight that are not the anchor's, or a band behind several lines.
        function section(c, k, outside) {
            const a = c.attrs, ls = lines(c.items);
            const center = a.center && 'rpi-center';
            const band = !bubble && !(avatop && k === 0) && a.band && 'rpi-band';
            const sep = !bubble && a.sep && k > 0 && 'rpi-sep';
            const bottom = !bubble && anchorAt >= 0 && k === anchorAt + 1 && 'rpi-push';
            if (ls.length > 1 && (k !== anchorAt || band || a.gap !== undefined)) {
                return (bottom ? FILL : '') + '<div class="' + join('rpi-col8', center, band, sep, bottom) + '"' + gapStyle(a) + '>' +
                    ls.map(l => (l.push ? FILL : '') + node(l.n, join(center, l.push && 'rpi-push'))).join('') + '</div>';
            }
            return ls.map((l, j) => {
                const n = l.n.el && (band || outside || j === 0 && sep) ? {dir: 'row', items: [l.n]} : l.n;
                const push = j === 0 && bottom || l.push;
                return (push ? FILL : '') + node(n, join(center, j === 0 && band, j === 0 && sep, push && 'rpi-push'));
            }).join('');
        }

        const before = [], inside = [], after = [];
        shown.forEach((c, k) => {
            if (!bubble || k === bubbleAt) inside.push(section(c, k, false));
            else (k < bubbleAt ? before : after).push(section(c, k, true));
        });

        const frame = join('rpi-col12', P.frame, bubble && 'rpi-bubble', avatop && 'rpi-avatop',
            corner && 'rpi-logo rpi-logo-' + (data.provider || 'google'));
        return '<div class="' + join(P.slot, K.root) + '"' + (P.slotAttrs ? P.slotAttrs(data) : '') + '>' +
            before.join('') + '<div class="' + frame + '">' + inside.join('') + '</div>' + after.join('') + '</div>';
    }

    return {parse, serialize, normalize, render, KINDS};
})();

;
/*
 * The simple layout editor: a view of the engine string as sections of element rows, for every kind the engine knows.
 * project() turns a parsed layout into that view, compile() turns the view back into a layout.
 * Themes are kept inside what this view can show, so every theme stays fully editable here.
 */
var rpi = rpi || {};

rpi.CardEditor = (function () {
    'use strict';

    const E = rpi.Card;
    const STYLES = ['plain', 'band', 'sep', 'bubble'];
    const LABELS = {
        card: {photo: 'Photo', name: 'Name', time: 'Date', stars: 'Stars', text: 'Review text', logo: 'Logo', platform: 'Platform name'},
        rating: {photo: 'Business photo', name: 'Business name', title: 'Title', scale: 'Rating word', grade: 'Rating number',
                 stars: 'Stars', based: 'Based on N reviews', count: 'Review count', powered: 'Powered by', logo: 'Logo', label: 'Top rated label',
                 phrase: 'Review phrases', avatars: 'Reviewer photos', write: 'Review us button', seeall: 'See all reviews link'}
    };
    const kindOf = kind => E.KINDS[kind] || E.KINDS.card;

    /* ------------------------------------------------------------ string ⇄ view */

    // A photo followed by a group, directly or after "~", is a photo beside the rows below it.
    const besideLine = n => n.dir === 'row' && n.items[0].el === 'photo' &&
        (!!n.items[1].group || !!n.items[1].spacer && n.items.length === 3 && !!n.items[2].group);

    // view.photo: beside (the rows below it sit to its right) | above (a row like any other) | top (on the top border)
    // view.logo: corner | photo | name | stars (on that element) | layout (a row of its own) | hidden
    // A token keeps the element's other attrs (nonum, short, band...) as they are: the rows move them, the product's controls edit them.
    function project(model) {
        const K = kindOf(model.kind);
        const view = {kind: model.kind, sections: [], photo: 'above', logo: model.corner ? 'corner' : 'hidden'};
        const tok = (n, end) => {
            if (n.el === 'photo' && n.attrs && n.attrs.top) view.photo = 'top';
            if (n.attrs && n.attrs.logo) view.logo = n.el;
            if (n.el === 'logo') view.logo = 'layout';
            const t = {key: n.el, hidden: !!n.hidden, end: !!end};
            const a = Object.assign({}, n.attrs);
            delete a.top;
            delete a.logo;
            if (Object.keys(a).length) t.attrs = a;
            return t;
        };
        // One row of the view: the elements in reading order; in a row, those after a "~" are at the right edge.
        const row = (n, end) => {
            if (n.el) return [tok(n, end)];
            let push = end;
            return n.items.reduce((all, c) => {
                if (c.spacer) push = push || n.dir === 'row';
                else all.push(...row(c, push));
                return all;
            }, []);
        };
        // The items of a row after its group are side by side with the group's lines: one line, flagged on its first token.
        const sideRow = items => { const r = row({dir: 'row', items}); if (r.length) r[0].side = true; return r.length ? [r] : []; };
        // The lines of a node: a group's items each; a row that starts with a group is the group's lines, then its side line.
        const lines = (n, end) => n.group ? n.items.filter(c => !c.spacer).flatMap(c => lines(c, end))
            : n.dir === 'row' && n.items[0].group ? lines(n.items[0], end).concat(sideRow(n.items.slice(1))) : [row(n, end)];

        model.sections.forEach(c => {
            const a = c.attrs || {};
            const sec = {style: STYLES.find(st => st !== 'plain' && a[st]) || 'plain', center: !!a.center, rows: []};
            c.items.forEach(line => {
                if (line.spacer) return;
                if (!besideLine(line)) {
                    sec.rows.push(...lines(line));
                    return;
                }
                const [photo, ...rest] = line.items;
                sec.rows.push([tok(photo)]);
                if (view.photo !== 'top') view.photo = 'beside';
                let end = false;
                rest.forEach(n => {
                    if (n.spacer) end = true;
                    else sec.rows.push(...lines(n, end));
                });
            });
            view.sections.push(sec);
        });

        // Elements the layout leaves out wait as unticked rows at the end; compile() does not write them back, so the layout keeps its form.
        const present = new Set();
        view.sections.forEach(s => s.rows.forEach(r => r.forEach(t => present.add(t.key))));
        K.elements.forEach(key => {
            if (present.has(key) || key === 'logo' && view.logo !== 'layout') return;
            const row = [{key, hidden: true, end: false, spare: true}];
            // A card's missing platform name waits under the text, where it belongs once ticked.
            const sec = key === 'platform' && K.required === 'text' ? view.sections.find(s => s.rows.some(textRow)) : null;
            if (sec) sec.rows.splice(sec.rows.findIndex(textRow) + 1, 0, row);
            else view.sections[view.sections.length - 1].rows.push(row);
        });
        return view;
    }

    const textRow = r => r.some(t => t.key === 'text');
    // A row project() added for an element the layout leaves out: not written until it is ticked, wherever it stands.
    const spare = r => r.length === 1 && r[0].hidden && !!r[0].spare;

    // The rows compile() writes, per section: the spare rows are left out (the logo row too, unless the logo is in the rows).
    function keptRows(view) {
        return view.sections.map(sec => sec.rows.filter(r => !spare(r) || r[0].key === 'logo' && view.logo === 'layout').map(r => r.filter(t => t.key !== 'logo' || view.logo === 'layout')).filter(r => r.length));
    }

    function compile(view) {
        const node = t => {
            const n = {el: t.key};
            if (t.hidden) n.hidden = true;
            const a = Object.assign({}, t.attrs);
            if (t.key === 'photo' && view.photo === 'top') a.top = true;
            if (t.key === view.logo) a.logo = true;
            if (Object.keys(a).length) n.attrs = a;
            return n;
        };
        const line = r => {
            const main = r.filter(t => !t.end).map(node), end = r.filter(t => t.end).map(node);
            const items = end.length ? main.concat([{spacer: true}], end) : main;
            return items.length > 1 ? {dir: 'row', items} : items[0];
        };
        const group = items => ({dir: 'col', items, group: true});
        const parts = n => n.dir === 'row' ? n.items : [n];
        // A side line sits beside the lines above it, back to the previous side line: they fold into a group at the start of its row.
        const fold = rows => {
            const out = [];
            let from = 0;
            rows.forEach(r => {
                const n = line(r);
                if (r[0].side && out.length > from) { out.splice(from, out.length, {dir: 'row', items: [group(out.slice(from))].concat(parts(n))}); from = out.length; }
                else out.push(n);
            });
            return out;
        };
        const sections = [];
        const kept = keptRows(view);
        view.sections.forEach((sec, i) => {
            const rows = kept[i];
            if (!rows.length) return;
            const pi = view.photo === 'beside' ? rows.findIndex(r => r[0].key === 'photo') : -1;
            const lines = fold(pi < 0 ? rows : rows.slice(0, pi));
            if (pi >= 0) {
                // Beside the photo the rows keep their places; the right-edge rows that end the section form a pushed column.
                const body = [rows[pi].slice(1)].concat(rows.slice(pi + 1)).filter(r => r.length);
                let t = body.length;
                while (t && body[t - 1].every(x => x.end)) t--;
                const near = fold(body.slice(0, t)), far = body.slice(t).map(r => line(r.map(x => Object.assign({}, x, {end: false}))));
                const items = [node(rows[pi][0])];
                if (near.length) items.push(group(near));
                if (far.length) items.push({spacer: true}, near.length && far.length === 1 && far[0].el ? far[0] : group(far));
                lines.push(items.length > 1 ? {dir: 'row', items} : items[0]);
            }
            const attrs = {};
            if (sec.center) attrs.center = true;
            if (sec.style !== 'plain') attrs[sec.style] = true;
            sections.push({attrs, items: lines});
        });
        return E.normalize({kind: view.kind, sections, corner: view.logo === 'corner'});
    }

    // The string this view would save: themes are stored in this form.
    const canonical = (layout, kind) => E.serialize(compile(project(E.parse(layout, kind))));

    // After a save the rows show the saved layout read back. Sections still empty stay, and so does the picked photo mode
    // where the layout cannot tell it apart (a photo "beside" with nothing below it).
    function reread(str, prev) {
        const next = project(E.parse(str, prev.kind));
        if (next.photo !== prev.photo && E.serialize(compile(Object.assign({}, next, {photo: prev.photo}))) === str) next.photo = prev.photo;
        // A section whose rows are all spare is not in the string: it stays, empty; project() has placed its spare rows anew.
        const kept = keptRows(prev);
        let k = 0;
        next.sections = prev.sections.map((sec, i) => kept[i].length ? next.sections[k++] : {style: sec.style, center: sec.center, rows: []});
        return next;
    }

    // Beside the rows below it or on the top border, the photo has its line to itself.
    function photoMode(view, mode) {
        view.photo = mode;
        if (mode !== 'above') view.sections.forEach(sec => {
            sec.rows = sec.rows.reduce((out, r) => {
                const k = r.findIndex(t => t.key === 'photo');
                return out.concat(k < 0 || r.length === 1 ? [r] : [r.slice(0, k), [r[k]], r.slice(k + 1)].filter(x => x.length));
            }, []);
        });
        return view;
    }

    /* ------------------------------------------------------------ Card lines with sections (rpi.Order rows) */

    // Rows for the elements of a kind (card unless given); labels may rename them for the product.
    function Lines(host, onChange, labels, kind) {
        const K = kindOf(kind);
        const LABEL = Object.assign({}, LABELS[kind] || LABELS.card, labels);
        const STYLE_LABEL = [['plain', 'Plain'], ['band', 'Colored band'], ['sep', 'Line above'], ['bubble', 'Speech bubble']];
        const SAME = '<svg width="17" height="12" viewBox="0 0 20 14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">' +
            '<rect x="1.3" y="3" width="7.4" height="8" rx=".8"/><rect x="11.3" y="3" width="7.4" height="8" rx=".8"/></svg>';
        const EDGE = '<svg width="16" height="12" viewBox="0 0 16 12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            '<path d="M1.5 6h9M7.5 3l3 3-3 3M14.2 1.5v9"/></svg>';
        const CENTER = '<svg width="16" height="12" viewBox="0 0 16 12" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true">' +
            '<path d="M2 2h12M4.5 6h7M2 10h12"/></svg>';
        const SIDE = '<svg width="17" height="12" viewBox="0 0 20 14" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true">' +
            '<path d="M1.5 4.5h7M1.5 9.5h7M11.5 7h7"/></svg>';
        const BTN = 'flex:none;width:auto;height:26px;min-height:26px;line-height:1;padding:0 4px;display:inline-flex;align-items:center';

        const list = document.createElement('div');
        list.className = 'rpi-order rpi-lines';
        list.style.cssText = 'display:flex;flex-direction:column;gap:4px';
        const add = document.createElement('button');
        add.type = 'button';
        add.className = 'button button-secondary button-small rpi-lines-add';
        add.textContent = '+ Add section';
        const live = document.createElement('div');
        live.setAttribute('aria-live', 'polite');
        live.className = 'rpi-lines-live';
        host.append(list, add, live);

        let view = null;
        const rows = {};
        const isSec = el => !!el && el.classList.contains('rpi-lines-sec');

        const button = (html, name, target, fn) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'button button-secondary';
            b.style.cssText = BTN;
            b.innerHTML = html;
            b.title = name;
            b.setAttribute('aria-label', name + (target ? ': ' + target : ''));
            b.addEventListener('click', () => fn(b));
            return b;
        };

        K.elements.forEach(key => {
            const row = document.createElement('div');
            row.className = 'rpi-order-row';
            row.dataset.key = key;
            row.style.cssText = 'display:flex;align-items:center;gap:6px;padding:2px 4px';
            const handle = document.createElement('button');
            handle.type = 'button';
            handle.className = 'rpi-lines-handle';
            handle.title = 'Drag to move';
            handle.setAttribute('aria-label', 'Move ' + LABEL[key] + ': drag, or use the arrow keys');
            handle.innerHTML = '<svg width="10" height="16" viewBox="0 0 10 16" fill="currentColor" aria-hidden="true">' +
                '<circle cx="2.5" cy="3" r="1.5"/><circle cx="7.5" cy="3" r="1.5"/><circle cx="2.5" cy="8" r="1.5"/>' +
                '<circle cx="7.5" cy="8" r="1.5"/><circle cx="2.5" cy="13" r="1.5"/><circle cx="7.5" cy="13" r="1.5"/></svg>';
            handle.addEventListener('pointerdown', ev => drag(row, ev));
            handle.addEventListener('keydown', ev => {
                if (ev.key === 'ArrowUp' || ev.key === 'ArrowDown') {
                    ev.preventDefault();
                    move(row, ev.key === 'ArrowUp' ? -1 : 1, handle);
                }
            });
            row.append(handle);
            const label = document.createElement('label');
            label.style.cssText = 'flex:1;min-width:0;display:flex;align-items:center;flex-wrap:wrap;gap:0 4px';
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.id = 'rpi_line_' + (kind || 'card') + '_' + key;
            if (key === K.required) {
                box.checked = true;
                box.disabled = true;
            }
            box.addEventListener('change', () => {
                if (box.checked) {
                    Object.assign(row.dataset, {hidden: '', ownSpare: row.dataset.spare, spare: '', join: '', end: row.dataset.ownEnd, side: row.dataset.ownSide || ''});
                    const above = step(row, -1);
                    if (row.dataset.ownJoin === '1' && above && !isSec(above) && !alone(row) && !alone(above)) row.dataset.join = '1';
                    if (row.dataset.took === '1') { const n = step(row, 1); if (n && !isSec(n)) n.dataset.join = '1'; }
                    row.dataset.took = '';
                } else {
                    Object.assign(row.dataset, {hidden: '1', spare: row.dataset.ownSpare, ownJoin: row.dataset.join, ownEnd: row.dataset.end, ownSide: row.dataset.side});
                    row.dataset.took = row.dataset.join !== '1' && handOn(row) ? '1' : '';
                }
                settle();
                commit(row);
            });
            const text = document.createElement('span');
            text.textContent = LABEL[key];
            const hint = document.createElement('span');
            hint.className = 'rpi-lines-hint';
            label.append(box, text, hint);
            row.append(label);
            row._join = button(SAME, 'Same line as above', LABEL[key], () => {
                const line = members(row), i = line.indexOf(row);
                if (row.dataset.join !== '1') {
                    const upper = members(step(row, -1)), tail = upper[upper.length - 1];
                    let prev = tail;
                    line.forEach(r => {
                        place(r, after(prev));
                        r.dataset.join = '1';
                        if (tail.dataset.end === '1' && r.dataset.end !== '1') { r.dataset.end = '1'; r.dataset.edgeWas = '0'; }
                        prev = r;
                    });
                } else if (i < 1 || i === line.length - 1) {
                    leave(row);
                } else {
                    const mine = line.slice(i);
                    mine.forEach(r => { if (r.dataset.edgeWas) { r.dataset.end = r.dataset.edgeWas === '1' ? '1' : ''; r.dataset.edgeWas = ''; } });
                    lay(mine.filter(r => r.dataset.end !== '1').concat(mine.filter(r => r.dataset.end === '1')), after(line[i - 1]));
                }
                settle();
                commit(row);
            });
            row._end = button(EDGE, 'Right edge', LABEL[key], () => {
                const line = members(row), on = row.dataset.end !== '1';
                if (on) row.dataset.edgeFrom = String(line.indexOf(row));
                row.dataset.end = on ? '1' : '';
                row.dataset.edgeWas = '';
                if (line.length > 1) {
                    const rest = line.filter(r => r !== row), k = on ? rest.filter(r => r.dataset.end !== '1').length : Math.min(+row.dataset.edgeFrom || 0, rest.filter(r => r.dataset.end !== '1').length);
                    rest.splice(k, 0, row);
                    lay(rest);
                }
                if (!on) row.dataset.edgeFrom = '';
                settle();
                commit(row);
            });
            row._side = button(SIDE, 'Side by side with the lines above', LABEL[key], () => {
                const start = lineStart(row);
                start.dataset.side = start.dataset.side === '1' ? '' : '1';
                settle();
                commit(row);
            });
            row._up = button('↑', 'Move up', LABEL[key], b => move(row, -1, b));
            row._down = button('↓', 'Move down', LABEL[key], b => move(row, 1, b));
            row._up.classList.add('rpi-lines-move');
            row._down.classList.add('rpi-lines-move');
            const toggles = document.createElement('span');
            toggles.className = 'rpi-lines-toggles';
            toggles.append(row._join, row._end, row._side);
            row.append(toggles, row._up, row._down);
            row._box = box;
            row._hint = hint;
            rows[key] = row;
        });

        function section(sec) {
            const el = document.createElement('div');
            el.className = 'rpi-lines-sec';
            const name = document.createElement('span');
            name.className = 'rpi-lines-name';
            const where = document.createElement('span');
            where.className = 'rpi-lines-hint';
            const style = document.createElement('select');
            style.className = 'rpi-lines-style';
            style.setAttribute('aria-label', 'Section style');
            style.innerHTML = STYLE_LABEL.map(([v, t]) => '<option value="' + v + '">' + t + '</option>').join('');
            style.value = sec.style;
            style.addEventListener('change', () => commit());
            const center = button(CENTER, 'Center this section', '', () => {
                center.setAttribute('aria-pressed', center.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
                commit();
            });
            center.setAttribute('aria-pressed', sec.center ? 'true' : 'false');
            const remove = button('×', 'Remove section, its rows join the one above', '', () => {
                const k = [...list.children].filter(isSec).indexOf(el);
                el.remove();
                commit();
                list.querySelectorAll('.rpi-lines-sec')[k - 1]._style.focus();
            });
            el.append(name, where, style, center, remove);
            Object.assign(el, {_name: name, _where: where, _style: style, _center: center, _remove: remove});
            return el;
        }

        add.addEventListener('click', () => {
            list.append(section({style: 'plain', center: false}));
            commit();
        });

        // Unticked rows draw nothing: the arrows of a ticked row pass over them, and it carries the unticked rows under it when
        // it moves, so a move and its inverse leave every row where it was. An unticked row's own arrows step one row at a time.
        const hidden = el => !!el && !isSec(el) && el.dataset.hidden === '1';
        const isSpare = el => hidden(el) && el.dataset.spare === '1';
        function step(el, dir) {
            let n = dir < 0 ? el.previousElementSibling : el.nextElementSibling;
            while (hidden(el) ? isSpare(n) : hidden(n)) n = dir < 0 ? n.previousElementSibling : n.nextElementSibling;
            return n;
        }
        // The ticked row with the unticked rows under it, short of the spare rows that end its section: those stay at the end.
        const run = el => {
            const out = [el];
            for (let n = el.nextElementSibling; hidden(n); n = n.nextElementSibling) out.push(n);
            let k = out.length;
            const past = out[k - 1].nextElementSibling;
            if (!past || isSec(past)) while (k > 1 && isSpare(out[k - 1])) k--;
            return out.slice(0, k);
        };
        // Where a row entering a section lands: before its first ticked row, else before the spare rows that end it.
        function landing(sec) {
            let end = sec.nextElementSibling;
            while (end && !isSec(end)) end = end.nextElementSibling;
            let tail = end;
            for (let p = tail ? tail.previousElementSibling : list.lastElementChild; p !== sec && isSpare(p); p = p.previousElementSibling) tail = p;
            let n = sec.nextElementSibling;
            while (n !== tail && hidden(n)) n = n.nextElementSibling;
            return n;
        }
        const lineStart = el => { while (el.dataset.join === '1') el = el.previousElementSibling; return el; };
        const lineEnd = el => { while (el.nextElementSibling && !isSec(el.nextElementSibling) && el.nextElementSibling.dataset.join === '1') el = el.nextElementSibling; return el; };
        // The ticked rows of a line in reading order: the ones before the right edge, then the ones at it.
        const members = el => { const all = []; for (let n = lineStart(el); n && !isSec(n) && (n === lineStart(el) || n.dataset.join === '1'); n = n.nextElementSibling) if (!hidden(n)) all.push(n); return all.filter(n => n.dataset.end !== '1').concat(all.filter(n => n.dataset.end === '1')); };
        // The text has its line to itself under the arrows, and so does the photo beside the rows below it or on the top border.
        const alone = r => view.photo !== 'above' && r.dataset.key === 'photo';
        const apart = (a, b) => [a, b].some(r => r.dataset.key === K.required || alone(r));
        const place = (row, before) => { const r = run(row); if (!r.includes(before)) r.forEach(el => list.insertBefore(el, before)); };
        // Into the line that ends with last, at the end of its reading order: at the edge when that line ends there, which the
        // row gives back when it leaves.
        function join(row, last) {
            last = last || step(row, -1);
            if (!last || isSec(last)) return;
            const line = members(last), tail = line[line.length - 1];
            place(row, after(tail));
            row.dataset.join = '1';
            if (tail.dataset.end === '1' && row.dataset.end !== '1') { row.dataset.end = '1'; row.dataset.edgeWas = '0'; }
        }
        // Out of its line, to a line of its own, with the edge it had before it joined.
        function leave(row) {
            const next = step(row, 1);
            if (row.dataset.join !== '1') { if (next && !isSec(next) && next.dataset.join === '1') next.dataset.join = ''; }
            else row.dataset.join = '';
            if (row.dataset.edgeWas) { row.dataset.end = row.dataset.edgeWas === '1' ? '1' : ''; row.dataset.edgeWas = ''; }
            row.dataset.edgeFrom = '';
        }
        // After the ticked row S and the unticked rows under it.
        const after = S => { const r = run(S); return r[r.length - 1].nextElementSibling; };
        // The rows of a line stand in reading order, the first one starting the line (where it is, or before at).
        function lay(line, at) {
            place(line[0], at || lineStart(line[0]));
            line[0].dataset.join = '';
            for (let k = 1; k < line.length; k++) { place(line[k], after(line[k - 1])); line[k].dataset.join = '1'; }
        }
        // Unticked rows take their line flags from the ticked row above (spare rows are in no line), so the layout says what the eye sees after any move.
        function settle() {
            let x = null;
            for (const el of list.children) {
                if (isSec(el)) x = null;
                else if (!hidden(el)) x = el;
                else if (isSpare(el)) el.dataset.join = el.dataset.end = '';
                else {
                    const n = nextShown(el), on = !!n && !isSec(n) && n.dataset.join === '1';
                    const join = x ? on ? '1' : x.dataset.join : '';
                    el.dataset.join = join;
                    el.dataset.end = join === '1' ? x.dataset.end : el.dataset.ownEnd || '';
                    el.dataset.side = join === '1' ? '' : el.dataset.ownSide || '';
                }
            }
        }
        function nextShown(el) { let n = el.nextElementSibling; while (hidden(n)) n = n.nextElementSibling; return n; }
        // A line that an unticked row starts begins, for the eye, at its first ticked row.
        function handOn(h) {
            const n = nextShown(h);
            if (!n || isSec(n) || n.dataset.join !== '1') return false;
            n.dataset.join = '';
            return true;
        }

        // One step in reading order with an exact inverse: swap with the neighbour (sides change across the edge), the first or last of a line leaves it, a lone row joins the line above or below, past a header it changes section.
        function move(row, dir, btn) {
            if (isSpare(row)) return;
            if (hidden(row)) {
                const sib = step(row, dir);
                if (!sib || dir < 0 && sib === list.firstElementChild) return;
                list.insertBefore(row, dir < 0 ? sib : sib.nextElementSibling);
                return done();
            }
            const line = members(row), i = line.indexOf(row), j = i + dir;
            if (line.length > 1 && j >= 0 && j < line.length) {
                const other = line[j];
                if (other.dataset.end !== row.dataset.end) { const e = row.dataset.end; row.dataset.end = other.dataset.end; other.dataset.end = e; }
                row.dataset.edgeWas = other.dataset.edgeWas = row.dataset.edgeFrom = other.dataset.edgeFrom = '';
                line[i] = other;
                line[j] = row;
                lay(line);
            } else if (line.length > 1) {
                leave(row);
            } else {
                const sib = step(row, dir);
                if (!sib || dir < 0 && sib === list.firstElementChild) return;
                if (isSec(sib)) {
                    if (dir > 0) place(row, landing(sib));
                    else { const S = step(sib, -1); place(row, isSec(S) ? landing(S) : after(lineEnd(S))); }
                    row.dataset.join = '';
                } else if (apart(row, sib)) {
                    place(row, dir < 0 ? lineStart(sib) : after(lineEnd(sib)));
                } else if (dir < 0) {
                    join(row, sib);
                } else {
                    const start = lineStart(sib);
                    place(row, start);
                    start.dataset.join = '1';
                    row.dataset.join = '';
                    if (row.dataset.end === '1' && members(sib).some(n => n.dataset.end !== '1')) { row.dataset.end = ''; row.dataset.edgeWas = '1'; }
                }
            }
            return done();
            function done() {
                settle();
                commit(row);
                (btn.disabled ? (btn === row._up ? row._down : row._up) : btn).focus();
            }
        }

        // Pointer drag (mouse and touch).
        // Listens on the document: moving the row in the DOM releases any pointer capture on its handle.
        function drag(row, ev) {
            // One drag at a time: a second finger on another row must not rebuild the list under the first.
            if (ev.button !== 0 || isSpare(row) || list._dragging) return;
            list._dragging = true;
            ev.preventDefault();
            // The row leaves its line when its group first moves: a press that lets go in place, or jitters, keeps its memories.
            let left = false;
            const group = run(row);
            const from = row.previousElementSibling;
            group.forEach(r => r.classList.add('rpi-lines-drag'));
            // Only the pointer that started the drag moves or ends it: a second finger lifting must not drop the row.
            const mine = e => e.pointerId === ev.pointerId;
            const onMove = e => {
                if (!mine(e)) return;
                const rest = [...list.children].filter(el => !group.includes(el));
                let before = rest.find(el => {
                    const r = el.getBoundingClientRect();
                    return e.clientY < r.top + r.height / 2;
                }) || null;
                if (before === list.firstElementChild) before = rest[1] || null;
                if (before === group[group.length - 1].nextElementSibling) return;
                if (!left) { left = true; leave(row); }
                group.forEach(r => list.insertBefore(r, before));
                refresh();
            };
            const onUp = e => {
                if (e && !mine(e)) return;
                list._dragging = false;
                document.removeEventListener('pointermove', onMove);
                document.removeEventListener('pointerup', onUp);
                document.removeEventListener('pointercancel', onUp);
                group.forEach(r => r.classList.remove('rpi-lines-drag'));
                if (row.previousElementSibling !== from) {
                    settle();
                    commit(row);
                } else {
                    set(view, true);
                }
                row.querySelector('.rpi-lines-handle').focus({preventScroll: true});
            };
            document.addEventListener('pointermove', onMove);
            document.addEventListener('pointerup', onUp);
            document.addEventListener('pointercancel', onUp);
        }

        function read() {
            const out = Object.assign({}, view, {sections: []});
            let sec = null, cur = null;
            [...list.children].forEach(el => {
                if (isSec(el)) {
                    cur = null;
                    sec = {style: el._style.value, center: el._center.getAttribute('aria-pressed') === 'true', rows: []};
                    out.sections.push(sec);
                    return;
                }
                if (!el.dataset.key) return;
                const t = {key: el.dataset.key, hidden: el.dataset.hidden === '1', end: el.dataset.end === '1'};
                if (el.dataset.side === '1' && el.dataset.join !== '1') t.side = true;
                if (t.hidden && el.dataset.spare === '1') t.spare = true;
                if (el._attrs) t.attrs = el._attrs;
                if (t.spare) sec.rows.push([t]);
                else if (el.dataset.join === '1' && cur) cur.push(t);
                else sec.rows.push(cur = [t]);
            });
            return out;
        }

        function refresh() {
            const children = [...list.children];
            const secs = children.filter(isSec);
            let textSec = -1, s = -1;
            children.forEach(el => {
                if (isSec(el)) s++;
                else if (el.dataset.key === K.required) textSec = s;
            });
            // Styles the card would not draw are not offered; the option's title says why.
            const styles = secs.map(el => el._style.value);
            const top = view.photo === 'top' && 'Not shown with the photo on the top border';
            secs.forEach((el, k) => {
                const empty = !el.nextElementSibling || isSec(el.nextElementSibling);
                const name = 'Section ' + (k + 1);
                el._name.textContent = name;
                el._style.setAttribute('aria-label', name + ' style');
                el._center.setAttribute('aria-label', 'Center ' + name);
                el._remove.setAttribute('aria-label', 'Remove ' + name + ', its rows join the one above');
                el._where.textContent = el._where.title = empty ? '· empty, drag rows here' : textSec >= 0 && k > textSec ? '· at the bottom' : '';
                el._remove.disabled = k === 0;
                const others = styles.filter((st, j) => j !== k);
                const bubble = others.includes('bubble') && 'Not shown with a speech bubble in the card';
                const why = {
                    sep: k === 0 ? 'Section 1 has nothing above it' : bubble,
                    band: bubble || k === 0 && top,
                    bubble: others.includes('bubble') ? 'Only one speech bubble per card'
                        : others.some(st => st === 'band' || st === 'sep') ? 'Not shown with a band or a line in the card' : top
                };
                [...el._style.options].forEach(o => {
                    o.disabled = !!why[o.value];
                    o.title = why[o.value] || '';
                });
            });
            // Beside the rows below it or on the top border, the photo has its line to itself: nothing joins it.
            const solo = view.photo !== 'above';
            children.forEach(el => {
                if (isSec(el) || !el.dataset.key) return;
                const prev = el.previousElementSibling, next = el.nextElementSibling, above = step(el, -1);
                const first = !above || isSec(above);
                if (first) el.dataset.join = '';
                const joined = el.dataset.join === '1';
                const nextJoined = !!next && !isSec(next) && next.dataset.join === '1';
                el.style.background = joined || nextJoined ? 'rgba(0,0,0,.05)' : '';
                el.style.marginTop = joined ? '-4px' : '';
                el.style.borderRadius = (joined ? '0 0 ' : '4px 4px ') + (nextJoined ? '0 0' : '4px 4px');
                const key = el.dataset.key, end = el.dataset.end === '1', unticked = el.dataset.hidden === '1';
                el._join.disabled = unticked || first || !joined && (key === K.required || solo && (key === 'photo' || prev === rows.photo));
                el._end.disabled = unticked || !end && (key === K.required || key === 'photo');
                // Side by side needs lines above in its block: not the section's first line, not one under a side line or the photo.
                const start = lineStart(el), over = step(start, -1);
                el._side.disabled = unticked || !over || isSec(over) || lineStart(over).dataset.side === '1' || solo && (start.dataset.key === 'photo' || over === rows.photo);
                el._join.setAttribute('aria-pressed', joined ? 'true' : 'false');
                el._end.setAttribute('aria-pressed', end ? 'true' : 'false');
                el._side.setAttribute('aria-pressed', start.dataset.side === '1' && !el._side.disabled ? 'true' : 'false');
                const up = step(el, -1), down = step(el, 1), alone = hidden(el) || members(el).length < 2;
                el._up.disabled = isSpare(el) || alone && (!up || up === list.firstElementChild);
                el._down.disabled = isSpare(el) || alone && !down;
            });
            if (rows.photo) rows.photo._hint.textContent = view.photo === 'beside' ? '· beside the rows below' : view.photo === 'top' ? '· on the top border' : '';
        }

        const viewKey = v => JSON.stringify([v.photo, v.logo, v.sections.map(sec => [sec.style, sec.center, sec.rows])]);

        // The rows then show what was saved, read back from the layout.
        function commit(row) {
            refresh();
            const now = read();
            const str = E.serialize(compile(now));
            const next = reread(str, now);
            if (viewKey(next) !== viewKey(now)) set(next, true);
            else view = now;
            if (row) {
                const secs = [...list.children].filter(isSec);
                let k = -1;
                for (const el of list.children) {
                    if (isSec(el)) k++;
                    if (el === row) break;
                }
                live.textContent = row.querySelector('span').textContent + ', section ' + (k + 1) + ' of ' + secs.length +
                    (row.dataset.join === '1' ? ', same line as above' : '') + (row.dataset.end === '1' ? ', right edge' : '') +
                    (row.dataset.hidden === '1' ? ', hidden' : '');
            }
            onChange(str, view);
        }

        // Where the logo row stood when the logo left the rows for the corner or an element: it comes back there.
        let logoSpot = null;
        const spotOf = row => {
            let sec = -1, at = 0;
            for (const el of list.children) {
                if (el === row) break;
                if (isSec(el)) { sec++; at = 0; } else at++;
            }
            return {sec, at, join: row.dataset.join, end: row.dataset.end};
        };
        const atSpot = s => {
            const secs = [...list.children].filter(isSec);
            let el = (secs[s.sec] || secs[secs.length - 1]).nextElementSibling;
            for (let k = 0; k < s.at && el && !isSec(el); k++) el = el.nextElementSibling;
            return el;
        };
        // keep: the same rows laid out again after an edit (their memories stay); without it a layout from outside.
        function set(v, keep) {
            const active = document.activeElement;
            if (rows.logo.isConnected && v.logo !== 'layout') logoSpot = spotOf(rows.logo);
            else if (!keep && v.logo !== 'layout') logoSpot = null;
            view = v;
            list.textContent = '';
            v.sections.forEach(sec => {
                list.append(section(sec));
                sec.rows.forEach(r => r.filter(t => t.key !== 'logo' || v.logo === 'layout').forEach((t, i) => {
                    const row = rows[t.key];
                    row.dataset.join = i ? '1' : '';
                    row.dataset.end = t.end ? '1' : '';
                    // The layout cannot say side by side where no line is above: the row remembers it until it is turned off.
                    row.dataset.side = t.side || keep && !i && row.dataset.side === '1' ? '1' : '';
                    row.dataset.hidden = t.hidden ? '1' : '';
                    row.dataset.spare = t.spare ? '1' : '';
                    if (!keep) Object.assign(row.dataset, {edgeWas: '', edgeFrom: '', took: '', ownJoin: row.dataset.join, ownEnd: row.dataset.end, ownSide: row.dataset.side, ownSpare: ''});
                    row._attrs = t.attrs || null;
                    row._box.checked = !t.hidden;
                    list.append(row);
                }));
            });
            if (!keep) [...list.children].forEach(el => { if (hidden(el) && el.dataset.join !== '1' && handOn(el)) el.dataset.took = '1'; });
            settle();
            if (v.logo === 'layout' && !rows.logo.isConnected) {
                Object.assign(rows.logo.dataset, {join: logoSpot ? logoSpot.join : '', end: logoSpot ? logoSpot.end : '1', hidden: '', spare: ''});
                rows.logo._attrs = null;
                rows.logo._box.checked = true;
                list.insertBefore(rows.logo, logoSpot ? atSpot(logoSpot) : list.children[1] ? list.children[1].nextSibling : null);
            }
            refresh();
            if (active !== document.activeElement && list.contains(active)) active.focus({preventScroll: true});
        }

        return {
            set,
            get: () => read(),
            // A change made outside the rows (the photo and logo selects), saved like any row edit.
            edit(fn) {
                const v = read();
                fn(v);
                set(v, true);
                commit();
            }
        };
    }

    return {project, compile, canonical, photoMode, Lines};
})();
