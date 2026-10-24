/*!
 * RichPlugins rpi library (public part), readable source as served on the upstream CDN for
 * Rich Showcase for Google Reviews 7.2, unchanged except where the regression suite and build note it.
 * Copyright RichPlugins (support@richplugins.com). GPL-2.0-or-later, as the rest of the plugin.
 */
/**
 * Utils & Helpers
 *
 */

var rpi = rpi || {};

rpi.Time = {

    /*getTime: function(time, lang, format) {
        if (format === 'chat') return this.getChatTime(time, lang);
        if (format)            return this.getFormatTime(time, format, lang);
        return this.getTimeAgo(time, lang);
    },

    getChatTime: function(time, lang) {
        var ms = this._ms(time), h = (Date.now() - ms) / 36e5;
        if (h < 24)       return this.getFormatTime(ms, 'HH:mm', lang);
        if (h < 24 * 365) return this.getFormatTime(ms, 'dd.MM HH:mm', lang);
        return this.getFormatTime(ms, 'yyyy.MM.dd HH:mm', lang);
    },*/

    getFormatTime: function(time, format, lang) {
        var ms = this._ms(time);
        if (!isFinite(ms)) return '';

        var d = new Date(ms), loc = lang || 'en',
            p = function(n) { return n < 10 ? '0' + n : '' + n; },
            H = d.getHours(),
            parts = new Intl.DateTimeFormat(loc, { day: 'numeric', month: 'short' })
                .formatToParts(d),
            mShort = (parts.find(function(x){ return x.type === 'month'; }) || {}).value,
            mLong  = new Intl.DateTimeFormat(loc, { day: 'numeric', month: 'long' })
                .formatToParts(d)
                .find(function(x){ return x.type === 'month'; }).value,
            yyyy = d.getFullYear(),
            yy = String(yyyy).slice(-2),
            f = {
                yyyy, Y: yyyy, yy, y: yy,
                MMMM: mLong,
                MMM:  mShort,
                M:    mShort,
                MM:   p(d.getMonth() + 1), m: p(d.getMonth() + 1),
                dd:   p(d.getDate()),      d: p(d.getDate()),
                HH:   p(H),                H: H,
                hh:   p((H % 12) || 12),   h: (H % 12) || 12,
                mm:   p(d.getMinutes()),   i: p(d.getMinutes()),
                ss:   p(d.getSeconds()),   s: p(d.getSeconds()),
                a:    H >= 12 ? 'pm' : 'am',
                A:    H >= 12 ? 'PM' : 'AM'
            };
        return format.replace(/(MMMM|MMM|yyyy|HH|hh|MM|mm|dd|ss|yy|H|h|M|m|d|Y|y|i|s|a|A)/g, (t) => f[t] != null ? f[t] : t );
    },

    // Intl throws on a non-finite value, and the exception aborts the render
    // around it: a review with no timestamp took the whole widget down.
    getTimeAgo: function(time, lang) {
        var ms = this._ms(time);
        if (!isFinite(ms)) return '';

        var now = Date.now(), sign = ms > now ? 1 : -1, secs = Math.abs(now - ms) / 1000,
            loc = lang || 'en', day = Math.floor(secs / 86400), mon;

        if (secs < 60)    return this._rel(sign, Math.max(1, Math.floor(secs)), 'second', loc);
        if (secs < 3600)  return this._rel(sign, Math.floor(secs / 60), 'minute', loc);
        if (secs < 86400) return this._rel(sign, Math.floor(secs / 3600), 'hour', loc);

        mon = this._months(new Date(Math.min(ms, now)), new Date(Math.max(ms, now)));
        if (mon >= 12) return this._rel(sign, Math.floor(mon / 12), 'year', loc);
        if (mon >= 1)  return this._rel(sign, mon, 'month', loc);
        if (day >= 7)  return this._rel(sign, Math.floor(day / 7), 'week', loc);
        return this._rel(sign, day, 'day', loc);
    },

    // Google writes the singular with an article ("a month ago", "vor einem Monat"); Intl
    // gives only "1 month ago" or the unrelated "last month", so swap just the numeral.
    _rel: function(sign, n, unit, lang) {
        var rtf = new Intl.RelativeTimeFormat(lang, { numeric: 'always' }),
            one = n === 1 && this.ONE[String(lang).split('-')[0].toLowerCase()];
        if (!one) return rtf.format(sign * n, unit);

        var art = unit in one ? one[unit] : one._;
        return rtf.formatToParts(sign * n, unit)
            .map(function(p) { return p.type === 'integer' ? art : p.value; })
            .join('').replace(/\s{2,}/g, ' ').replace(/'\s/g, "'").trim();
    },

    // 31 Jan plus a month is 28 Feb: the day is clamped, never overflowed into March.
    _months: function(f, n) {
        var m = (n.getFullYear() - f.getFullYear()) * 12 + n.getMonth() - f.getMonth(),
            a = new Date(f);
        a.setFullYear(f.getFullYear(), f.getMonth() + m,
            Math.min(f.getDate(), new Date(f.getFullYear(), f.getMonth() + m + 1, 0).getDate()));
        return a > n ? m - 1 : m;
    },

    // What replaces the numeral Intl prints for 1; '' drops it, per-unit keys cover gender.
    // A language absent here keeps "1 month ago" — right number, just not Google's wording.
    ONE: {
        en: {_: 'a', hour: 'an'},
        de: {_: 'einem', minute: 'einer', hour: 'einer', week: 'einer'},
        nl: {_: 'een'},
        es: {_: 'un', hour: 'una', week: 'una'},
        pt: {_: 'um', hour: 'uma', week: 'uma'},
        fr: {_: 'un', minute: 'une', hour: 'une', week: 'une'},
        it: {_: 'un', hour: "un'", week: 'una'},
        ru: {_: ''}, uk: {_: ''}, bg: {_: ''}, pl: {_: ''}, cs: {_: ''}, sk: {_: ''}
    },

    _ms: function(t) { var n = parseInt(t, 10); return n < 1e10 ? n * 1000 : n; }
};

/*rpi.Time = {

    getTime: function(time, lang, format) {
        if (format == 'chat') {
            return this.getChatTime(time, lang || 'en');
        } else if (format) {
            return this.getFormatTime(time, format, lang || 'en');
        } else {
            return this.getDefaultTime(time, lang || 'en');
        }
    },

    getChatTime: function(time, lang) {
        var now = new Date().getTime(),
            distanceMillis = now - time,
            s = distanceMillis / 1000, m = s / 60, h = m / 60, d = h / 24;

        if (h < 24) {
            return this.getFormatTime(time, 'HH:mm', lang);
        } else if (d < 365) {
            return this.getFormatTime(time, 'dd.MM HH:mm', lang);
        } else {
            return this.getFormatTime(time, 'yyyy.MM.dd HH:mm', lang);
        }
    },

    getDefaultTime: function(time, lang) {
        return this.getTimeAgo(time, lang);
    },

    getTimeAgo: function(t, lang) {
        var time = parseInt(t) * (t < 1e10 ? 1000 : 1),
            now = new Date().getTime(),
            distanceMillis = now - time,
            s = distanceMillis / 1000, m = s / 60, h = m / 60, d = h / 24, y = d / 365;

        lang = rpi.Time.Messages[lang] ? lang : 'en';
        if (s < 45) {
            return rpi.Time.Messages[lang].second;
        } else if (s < 90) {
            return rpi.Time.Messages[lang].minute;
        } else if (m < 45) {
            return rpi.Time.Messages[lang].minutes(m);
        } else if (m < 90) {
            return rpi.Time.Messages[lang].hour;
        } else if (h < 24) {
            return rpi.Time.Messages[lang].hours(h);
        } else if (h < 48) {
            return rpi.Time.Messages[lang].day;
        } else if (d < 30) {
            return rpi.Time.Messages[lang].days(d);
        } else if (d < 60) {
            return rpi.Time.Messages[lang].month;
        } else if (d < 365) {
            return rpi.Time.Messages[lang].months(d);
        } else if (y < 2) {
            return rpi.Time.Messages[lang].year;
        } else {
            return rpi.Time.Messages[lang].years(y);
        }
    },

    getTime12: function(time, lang) {
        var date = new Date(time);
        return ((date.getHours() % 12) ? date.getHours() % 12 : 12) + ':' + date.getMinutes() + (date.getHours() >= 12 ? ' PM' : ' AM');
    },

    getFormatTime: function(time, format, lang) {
        var date = new Date(time),
            flags = {
                SS: date.getMilliseconds(),
                ss: date.getSeconds(),
                mm: date.getMinutes(),
                HH: date.getHours(),
                hh: ((date.getHours() % 12) ? date.getHours() % 12 : 12) + (date.getHours() >= 12 ? 'PM' : 'AM'),
                dd: date.getDate(),
                MM: date.getMonth() + 1,
                yyyy: date.getFullYear(),
                yy: String(date.getFullYear()).toString().substr(2,2),
                ago: this.getTimeAgo(time, lang),
                '12': this.getTime12(time, lang)
            };

        return format.replace(/(SS|ss|mm|HH|hh|DD|dd|MM|yyyy|yy|ago|12)/g, function(i, code) {
            var val = flags[code];
            return val < 10 ? '0' + val : val;
        });
    },

    declineNum: function (n, m1, m2, m3) {
        return n + ' ' + this.declineMsg(n, m1, m2, m3);
    },

    declineMsg: function (n, m1, m2, m3, def) {
        var n10 = n % 10;
        if ((n10 == 1) && ((n == 1) || (n > 20))) {
            return m1;
        } else if ((n10 > 1) && (n10 < 5) && ((n > 20) || (n < 10))) {
            return m2;
        } else if (n) {
            return m3;
        } else {
            return def;
        }
    }
};

rpi.Time.Messages = {
    ru: {
        second:  'только что',
        minute:  'минуту назад',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'минута назад', 'минуты назад', 'минут назад'); },
        hour:    'час назад',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'час назад', 'часа назад', 'часов назад'); },
        day:     'день назад',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'день назад', 'дня назад', 'дней назад'); },
        month:   'месяц назад',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'месяц назад', 'месяца назад', 'месяцев назад'); },
        year:    'год назад',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'год назад', 'года назад', 'лет назад'); }
    },
    en: {
        second:  'just now',
        minute:  '1m ago',
        minutes: function(m) { return Math.round(m) + 'm ago'; },
        hour:    '1h ago',
        hours:   function(h) { return Math.round(h) + 'h ago'; },
        day:     'a day ago',
        days:    function(d) { return Math.round(d) + ' days ago'; },
        month:   'a month ago',
        months:  function(d) { return Math.floor(d / 30) + ' months ago'; },
        year:    'a year ago',
        years:   function(y) { return Math.round(y) + ' years ago'; }
    },
    uk: {
        second:  'тільки що',
        minute:  'хвилину тому',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'хвилину тому', 'хвилини тому', 'хвилин тому'); },
        hour:    'годину тому',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'годину тому', 'години тому', 'годин тому'); },
        day:     'день тому',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'день тому', 'дні тому', 'днів тому'); },
        month:   'місяць тому',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'місяць тому', 'місяці тому', 'місяців тому'); },
        year:    'рік тому',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'рік тому', 'роки тому', 'років тому'); }
    },
    ro: {
        second:  'chiar acum',
        minute:  'în urmă minut',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'o minuta in urma', 'minute in urma', 'de minute in urma'); },
        hour:    'acum o ora',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'acum o ora', 'ore in urma', 'de ore in urma'); },
        day:     'o zi in urma',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'o zi in urma', 'zile in urma', 'de zile in urma'); },
        month:   'o luna in urma',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'o luna in urma', 'luni in urma', 'de luni in urma'); },
        year:    'un an in urma',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'un an in urma', 'ani in urma', 'de ani in urma'); }
    },
    lv: {
        second:  'Mazāk par minūti',
        minute:  'Pirms minūtes',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'pirms minūtes', 'pirms minūtēm', 'pirms minūtēm'); },
        hour:    'pirms stundas',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'pirms stundas', 'pirms stundām', 'pirms stundām'); },
        day:     'pirms dienas',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'pirms dienas', 'pirms dienām', 'pirms dienām'); },
        month:   'pirms mēneša',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'pirms mēneša', 'pirms mēnešiem', 'pirms mēnešiem'); },
        year:    'pirms gada',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'pirms gada', 'pirms gadiem', 'pirms gadiem'); }
    },
    lt: {
        second:  'ką tik',
        minute:  'prieš minutę',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'minutė prieš', 'minutės prieš', 'minučių prieš'); },
        hour:    'prieš valandą',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'valanda prieš', 'valandos prieš', 'valandų prieš'); },
        day:     'prieš dieną',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'diena prieš', 'dienos prieš', 'dienų prieš'); },
        month:   'prieš mėnesį',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'mėnesį prieš', 'mėnesiai prieš', 'mėnesių prieš'); },
        year:    'prieš metus',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'metai prieš', 'metai prieš', 'metų prieš'); }
    },
    kk: {
        second:  'бір минуттан аз уақыт бұрын',
        minute:  'бір минут бұрын',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'минут бұрын', 'минут бұрын', 'минут бұрын'); },
        hour:    'бір сағат бұрын',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'сағат бұрын', 'сағат бұрын', 'сағат бұрын'); },
        day:     'бір күн бұрын',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'күн бұрын', 'күн бұрын', 'күн бұрын'); },
        month:   'бір ай бұрын',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'ай бұрын', 'ай бұрын', 'ай бұрын'); },
        year:    'бір жыл бұрын',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'жыл бұрын', 'жыл бұрын', 'жыл бұрын'); }
    },
    ka: {
        second:  'წამის წინ',
        minute:  'წუთის წინ',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'წუთის წინ', 'წუთის წინ', 'წუთის წინ'); },
        hour:    'საათის წინ',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'საათის წინ', 'საათის წინ', 'საათის წინ'); },
        day:     'დღის წინ',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'დღის წინ', 'დღის წინ', 'დღის წინ'); },
        month:   'თვის წინ',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'თვის წინ', 'თვის წინ', 'თვის წინ'); },
        year:    'წლის წინ',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'წლის წინ', 'წლის წინ', 'წლის წინ'); }
    },
    hy: {
        second:  'մի քնի վայրկյան առաջ',
        minute:  'մեկ րոպե առաջ',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'րոպե առաջ', 'րոպե առաջ', 'րոպե առաջ'); },
        hour:    'մեկ ժամ առաջ',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'ժամ առաջ', 'ժամ առաջ', 'ժամ առաջ'); },
        day:     'մեկ օր առաջ',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'օր առաջ', 'օր առաջ', 'օր առաջ'); },
        month:   'մեկ ամիս առաջ',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'ամիս առաջ', 'ամիս առաջ', 'ամիս առաջ'); },
        year:    'մեկ տարի առաջ',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'տարի առաջ', 'տարի առաջ', 'տարի առաջ'); }
    },
    fr: {
        second:  'tout à l\'heure',
        minute:  'environ une minute',
        minutes: function(m) { return Math.round(m) + ' minutes'; },
        hour:    'environ une heure',
        hours:   function(h) { return 'environ ' + Math.round(h) + ' heures'; },
        day:     'un jour',
        days:    function(d) { return Math.round(d) + ' jours'; },
        month:   'environ un mois',
        months:  function(d) { return Math.floor(d / 30) + ' mois'; },
        year:    'environ un an',
        years:   function(y) { return Math.round(y) + ' ans'; }
    },
    es: {
        second:  'ahora',
        minute:  'hace un minuto',
        minutes: function(m) { return 'hace ' + Math.round(m) + ' minuts'; },
        hour:    'hace una hora',
        hours:   function(h) { return 'hace ' +  Math.round(h) + ' horas'; },
        day:     'hace un dia',
        days:    function(d) { return 'hace ' + Math.round(d) + ' días'; },
        month:   'hace un mes',
        months:  function(d) { return 'hace ' + Math.floor(d / 30) + ' meses'; },
        year:    'hace años',
        years:   function(y) { return 'hace ' + Math.round(y) + ' años'; }
    },
    el: {
        second:  'λιγότερο από ένα λεπτό',
        minute:  'γύρω στο ένα λεπτό',
        minutes: function(m) { return Math.round(m) + ' minutes'; },
        hour:    'γύρω στην μια ώρα',
        hours:   function(h) { return 'about ' + Math.round(h) + ' hours'; },
        day:     'μια μέρα',
        days:    function(d) { return Math.round(d) + ' days'; },
        month:   'γύρω στον ένα μήνα',
        months:  function(d) { return Math.floor(d / 30) + ' months'; },
        year:    'γύρω στον ένα χρόνο',
        years:   function(y) { return Math.round(y) + ' years'; }
    },
    de: {
        second:  'soeben',
        minute:  'vor einer Minute',
        minutes: function(m) { return 'vor '+ Math.round(m) +' Minuten'; },
        hour:    'vor einer Stunde',
        hours:   function(h) { return 'vor ' + Math.round(h) + ' Stunden'; },
        day:     'vor einem Tag',
        days:    function(d) { return 'vor ' + Math.round(d) + ' Tagen'; },
        month:   'vor einem Monat',
        months:  function(d) { return 'vor ' + Math.floor(d / 30) + ' Monaten'; },
        year:    'vor einem Jahr',
        years:   function(y) { return 'vor ' + Math.round(y) + ' Jahren'; }
    },
    be: {
        second:  'менш за хвіліну таму',
        minute:  'хвіліну таму',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'хвіліна таму', 'хвіліны таму', 'хвілін таму'); },
        hour:    'гадзіну таму',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'гадзіну таму', 'гадзіны таму', 'гадзін таму'); },
        day:     'дзень таму',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'дзень таму', 'дні таму', 'дзён таму'); },
        month:   'месяц таму',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'месяц таму', 'месяца таму', 'месяцаў таму'); },
        year:    'год таму',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'год таму', 'гады таму', 'год таму'); }
    },
    it: {
        second:  'proprio ora',
        minute:  'un minuto fa',
        minutes: function(m) { return rpi.Time.declineNum(Math.round(m), 'un minuto fa', 'minuti fa', 'minuti fa'); },
        hour:    'un\'ora fa',
        hours:   function(h) { return rpi.Time.declineNum(Math.round(h), 'un\'ora fa', 'ore fa', 'ore fa'); },
        day:     'un giorno fa',
        days:    function(d) { return rpi.Time.declineNum(Math.round(d), 'un giorno fa', 'giorni fa', 'giorni fa'); },
        month:   'un mese fa',
        months:  function(d) { return rpi.Time.declineNum(Math.floor(d / 30), 'un mese fa', 'mesi fa', 'mesi fa'); },
        year:    'un anno fa',
        years:   function(y) { return rpi.Time.declineNum(Math.round(y), 'un anno fa', 'anni fa', 'anni fa'); }
    },
    tr: {
        second:  'az önce',
        minute:  'dakika önce',
        minutes: function(m) { return Math.round(m) + ' dakika önce'; },
        hour:    'saat önce',
        hours:   function(h) { return Math.round(h) + ' saat önce'; },
        day:     'gün önce',
        days:    function(d) { return Math.round(d) + ' gün önce'; },
        month:   'ay önce',
        months:  function(d) { return Math.floor(d / 30) + ' ay önce'; },
        year:    'yıl önce',
        years:   function(y) { return Math.round(y) + ' yıl önce'; }
    },
    nb: {
        second:  'nå nettopp',
        minute:  'ett minutt siden',
        minutes: function(m) { return Math.round(m) + ' minutter siden'; },
        hour:    'en time siden',
        hours:   function(h) { return Math.round(h) + ' timer siden'; },
        day:     'en dag siden',
        days:    function(d) { return Math.round(d) + ' dager siden'; },
        month:   'en måned siden',
        months:  function(d) { return Math.floor(d / 30) + ' måneder siden'; },
        year:    'ett år siden',
        years:   function(y) { return Math.round(y) + ' år siden'; }
    },
    da: {
        second:  'lige nu',
        minute:  'et minut siden',
        minutes: function(m) { return Math.round(m) + ' minutter siden'; },
        hour:    'en time siden',
        hours:   function(h) { return Math.round(h) + ' timer siden'; },
        day:     'en dag siden',
        days:    function(d) { return Math.round(d) + ' dage siden'; },
        month:   'en måned siden',
        months:  function(d) { return Math.floor(d / 30) + ' måneder siden'; },
        year:    'et år siden',
        years:   function(y) { return Math.round(y) + ' år siden'; }
    },
    nl: {
        second:  'zojuist',
        minute:  'minuten geleden',
        minutes: function(m) { return Math.round(m) + ' minuten geleden'; },
        hour:    'uur geleden',
        hours:   function(h) { return Math.round(h) + ' uur geleden'; },
        day:     '1 dag geleden',
        days:    function(d) { return Math.round(d) + ' dagen geleden'; },
        month:   'maand geleden',
        months:  function(d) { return Math.floor(d / 30) + ' maanden geleden'; },
        year:    'jaar geleden',
        years:   function(y) { return Math.round(y) + ' jaar geleden'; }
    },
    ca: {
        second:  'ara mateix',
        minute:  'fa un minut',
        minutes: function(m) { return 'fa ' + Math.round(m) + ' minuts'; },
        hour:    'fa una hora',
        hours:   function(h) { return 'fa ' +  Math.round(h) + ' hores'; },
        day:     'fa un dia',
        days:    function(d) { return 'fa ' + Math.round(d) + ' dies'; },
        month:   'fa un mes',
        months:  function(d) { return 'fa ' + Math.floor(d / 30) + ' mesos'; },
        year:    'fa un any',
        years:   function(y) { return 'fa ' + Math.round(y) + ' anys'; }
    },
    sv: {
        second:  'just nu',
        minute:  'en minut sedan',
        minutes: function(m) { return Math.round(m) + ' minuter sedan'; },
        hour:    'en timme sedan',
        hours:   function(h) { return Math.round(h) + ' timmar sedan'; },
        day:     'en dag sedan',
        days:    function(d) { return Math.round(d) + ' dagar sedan'; },
        month:   'en månad sedan',
        months:  function(d) { return Math.floor(d / 30) + ' månader sedan'; },
        year:    'ett år sedan',
        years:   function(y) { return Math.round(y) + ' år sedan'; }
    },
    pl: {
        second:  'właśnie teraz',
        minute:  'minutę temu',
        minutes: function(m) { return Math.round(m) + ' minut temu'; },
        hour:    'godzinę temu',
        hours:   function(h) { return Math.round(h) + ' godzin temu'; },
        day:     'wczoraj',
        days:    function(d) { return Math.round(d) + ' dni temu'; },
        month:   'miesiąc temu',
        months:  function(d) { return Math.floor(d / 30) + ' miesięcy temu'; },
        year:    'rok temu',
        years:   function(y) { return Math.round(y) + ' lat temu'; }
    },
    pt: {
        second:  'agora',
        minute:  '1 minuto atrás',
        minutes: function(m) { return Math.round(m) + ' minutos atrás'; },
        hour:    '1 hora atrás',
        hours:   function(h) { return Math.round(h) + ' horas atrás'; },
        day:     '1 dia atrás',
        days:    function(d) { return Math.round(d) + ' dias atrás'; },
        month:   '1 mês atrás',
        months:  function(d) { return Math.floor(d / 30) + ' meses atrás'; },
        year:    '1 ano atrás',
        years:   function(y) { return Math.round(y) + ' anos atrás'; }
    },
    hu: {
        second:  'épp az imént',
        minute:  '1 perccel ezelőtt',
        minutes: function(m) { return Math.round(m) + ' perccel ezelőtt'; },
        hour:    'órával ezelőtt',
        hours:   function(h) { return Math.round(h) + ' órával ezelőtt'; },
        day:     'nappal ezelőtt',
        days:    function(d) { return Math.round(d) + ' nappal ezelőtt'; },
        month:   'hónappal ezelőtt',
        months:  function(d) { return Math.floor(d / 30) + ' hónappal ezelőtt'; },
        year:    'évvel ezelőtt',
        years:   function(y) { return Math.round(y) + ' évvel ezelőtt'; }
    },
    fi: {
        second:  'juuri nyt',
        minute:  'minuutti sitten',
        minutes: function(m) { return Math.round(m) + ' minuuttia sitten'; },
        hour:    'tunti sitten',
        hours:   function(h) { return Math.round(h) + ' tuntia sitten'; },
        day:     'päivä sitten',
        days:    function(d) { return Math.round(d) + ' päivää sitten'; },
        month:   'kuukausi sitten',
        months:  function(d) { return Math.floor(d / 30) + ' kuukautta sitten'; },
        year:    'vuosi sitten',
        years:   function(y) { return Math.round(y) + ' vuotta sitten'; }
    },
    he: {
        second:  'הרגע',
        minute:  'לפני דקה',
        minutes: function(m) { return 'לפני ' + Math.round(m) + ' דקות'; },
        hour:    'לפני שעה',
        hours:   function(h) { return 'לפני ' + Math.round(h) + ' שעות'; },
        day:     'לפני יום',
        days:    function(d) { return 'לפני ' + Math.round(d) + ' ימים'; },
        month:   'לפני חודש',
        months:  function(d) { return Math.floor(d / 30) == 2 ? 'לפני חודשיים' : 'לפני ' + Math.floor(d / 30) + ' חודשים'; },
        year:    'לפני שנה',
        years:   function(y) { return 'לפני ' + Math.round(y) + ' שנים'; }
    },
    bg: {
        second:  'в момента',
        minute:  'преди 1 минута',
        minutes: function(m) { return 'преди ' + Math.round(m) + ' минути'; },
        hour:    'преди 1 час',
        hours:   function(h) { return 'преди ' +  Math.round(h) + ' часа'; },
        day:     'преди 1 ден',
        days:    function(d) { return 'преди ' + Math.round(d) + ' дни'; },
        month:   'преди 1 месец',
        months:  function(d) { return 'преди ' + Math.floor(d / 30) + ' месеца'; },
        year:    'преди 1 година',
        years:   function(y) { return 'преди ' + Math.round(y) + ' години'; }
    },
    sk: {
        second:  'práve teraz',
        minute:  'pred minútov',
        minutes: function(m) { return 'pred ' + Math.round(m) + ' minútami'; },
        hour:    'pred hodinou',
        hours:   function(h) { return 'pred ' +  Math.round(h) + ' hodinami'; },
        day:     'včera',
        days:    function(d) { return 'pred ' + Math.round(d) + ' dňami'; },
        month:   'pred mesiacom',
        months:  function(d) { return 'pred ' + Math.floor(d / 30) + ' mesiacmi'; },
        year:    'pred rokom',
        years:   function(y) { return 'pred ' + Math.round(y) + ' rokmi'; }
    },
    lo: {
        second:  'ວັ່ງກີ້ນີ້',
        minute:  'ໜຶ່ງນາທີກ່ອນ',
        minutes: function(m) { return Math.round(m) + ' ນາທີກ່ອນ'; },
        hour:    'ໜຶ່ງຊົ່ວໂມງກ່ອນ',
        hours:   function(h) { return Math.round(h) + ' ົ່ວໂມງກ່ອນ'; },
        day:     'ໜຶ່ງມື້ກ່ອນ',
        days:    function(d) { return Math.round(d) + ' ມື້ກ່ອນ'; },
        month:   'ໜຶ່ງເດືອນກ່ອນ',
        months:  function(d) { return Math.floor(d / 30) + ' ເດືອນກ່ອນ'; },
        year:    'ໜຶ່ງປີກ່ອນ',
        years:   function(y) { return Math.round(y) + ' ປີກ່ອນ'; }
    },
    sl: {
        second:  'pravkar',
        minute:  'pred eno minuto',
        minutes: function(m) { return 'pred ' + Math.round(m) + ' minutami'; },
        hour:    'pred eno uro',
        hours:   function(h) { return 'pred ' +  Math.round(h) + ' urami'; },
        day:     'pred enim dnem',
        days:    function(d) { return 'pred ' + Math.round(d) + ' dnevi'; },
        month:   'pred enim mesecem',
        months:  function(d) { return 'pred ' + Math.floor(d / 30) + ' meseci'; },
        year:    'pred enim letom',
        years:   function(y) { return 'pred ' + Math.round(y) + ' leti'; }
    },
    et: {
        second:  'just nüüd',
        minute:  'minut tagasi',
        minutes: function(m) { return Math.round(m) + ' minutit tagasi'; },
        hour:    'tund tagasi',
        hours:   function(h) { return Math.round(h) + ' tundi tagasi'; },
        day:     'päev tagasi',
        days:    function(d) { return Math.round(d) + ' päeva tagasi'; },
        month:   'kuu aega tagasi',
        months:  function(d) { return Math.floor(d / 30) + ' kuud tagasi'; },
        year:    'aasta tagasi',
        years:   function(y) { return Math.round(y) + ' aastat tagasi'; }
    },
    ja: {
        second:  'たった今',
        minute:  '1分前',
        minutes: function(m) { return Math.round(m) + '分前'; },
        hour:    '1時間前',
        hours:   function(h) { return Math.round(h) + '時間前'; },
        day:     '1日前',
        days:    function(d) { return Math.round(d) + '日前'; },
        month:   '1ヶ月前',
        months:  function(d) { return Math.floor(d / 30) + 'ヶ月前'; },
        year:    '1年前',
        years:   function(y) { return Math.round(y) + '年前'; }
    }
};*/
;
/**
 * Utils & Helpers
 *
 */

var rpi = rpi || {};

rpi.Utils = {

    __: function(text, trans) {
        return (trans && trans[text]) || text;
    },

    isVisible: function(el) {
        let cs = window.getComputedStyle(el);
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length) && cs.visibility !== 'hidden' && cs.display !== 'none';
    },

    isInViewport: function(el, t = 0) {
        const rect = el.getBoundingClientRect();
        return rect.top < window.innerHeight * (1 + t) && rect.bottom > -window.innerHeight * t &&
               rect.left < window.innerWidth * (1 + t) && rect.right > -window.innerWidth * t;
    },

    isRTL: function() {
        return 'rtl' == (
            window.getComputedStyle ?
                window.getComputedStyle(document.body, null).getPropertyValue('direction') :
                document.body.currentStyle.direction
            );
    },

    getParent: function(el, cl = 'rplg') {
        const cls = Array.isArray(cl) ? cl : [cl];
        return el ? el.closest('.' + cls.join(',.')) : null;
    },

    lang: function() {
        const n = navigator;
        const lang = (n.languages && n.languages.length ? n.languages[0] : null) || n.language || n.systemLanguage || n.userLanguage || 'en';
        return String(lang).replace('_', '-');
    },

    popup: function(url, width, height) {
        var dual_left = window.screenLeft != undefined ? window.screenLeft : window.screenX,
            dual_top = window.screenTop != undefined ? window.screenTop : window.screenY,

            doc_elem = document.documentElement,
            screen_width = window.innerWidth ? window.innerWidth : doc_elem.clientWidth ? doc_elem.clientWidth : screen.width,
            screen_height = window.innerHeight ? window.innerHeight : doc_elem.clientHeight ? doc_elem.clientHeight : screen.height,

            left = ((screen_width / 2) - (width / 2)) + dual_left,
            top = ((screen_height / 2) - (height / 2)) + dual_top,
            win = window.open(url, '', 'scrollbars=yes, width=' + width + ', height=' + height + ', top=' + top + ', left=' + left);

        if (window.focus) {
            win.focus();
        }

        return win;
    },

    ajax: function(url, method, body, cb) {
        const xhr = new XMLHttpRequest();
        xhr.open(method, url, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.onreadystatechange = function() {
            if ((xhr.readyState === XMLHttpRequest.DONE || xhr.readyState === xhr.DONE) && xhr.status === 200) {
                const res = JSON.parse(xhr.responseText);
                if (typeof cb === 'function') cb(res);
                else if (typeof body === 'function') body(res);
            }
        };
        xhr.send(body && typeof body !== 'function' ? JSON.stringify(body) : null);
    },

    anchor: function(url, text, opts, cls, ariaLabel) {
        const rel = [];
        if (opts.open_link) {
            rel.push('noopener');
        }
        if (opts.nofollow_link) {
            rel.push('nofollow');
        }
        return '<a href="' + url + '"' +
            (cls ? ' class="' + cls + '"' : '') +
            (opts.open_link ? ' target="_blank"' : '') +
            (rel.length ? ' rel="' + rel.join(' ') + '"' : '') +
            (ariaLabel ? ' aria-label="' + ariaLabel + '"' : '') + '>' + text + '</a>';
    },

    rm: function(el) {
        el && el.parentNode && el.parentNode.removeChild(el);
    },

    capit: function(s) {
        return s.charAt(0).toUpperCase() + s.slice(1);
    },

    /*
     * A count on its own, grouped: 3756931 is a wall of digits, 3,756,931 is a
     * number. Locale-aware, so a German reader gets 3.756.931.
     */
    count: function(n) {
        const num = Number(n);
        if (!isFinite(num)) return n == null ? '' : String(n);
        return num.toLocaleString();
    },

    /*
     * A count that has to sit next to others in a tight line: 3.1M, 556K.
     * Grouping does not help when three of them share a row -- the eye has to
     * count digits to compare them, which is the one thing a dashboard should
     * never ask. Below a thousand there is nothing to shorten.
     */
    compact: function(n) {
        const num = Number(n);
        if (!isFinite(num)) return n == null ? '' : String(n);
        if (Math.abs(num) < 1000) return String(num);
        try {
            return num.toLocaleString(undefined, {notation: 'compact', maximumFractionDigits: 1});
        } catch (e) {
            return this.count(Math.round(num));
        }
    },

    url: function(lnk) {
        try {
            const url = new URL(lnk, window.location.origin);
            return url.href;
        } catch (e) {
            // srcdoc frames (the builder preview) have origin "null", which is
            // not a valid base; their baseURI is inherited from the creator.
            try {
                return new URL(lnk, document.baseURI).href;
            } catch (e2) {
                return '';
            }
        }
    },

    clear: function() {
        this.rm(document.getElementById('rpi-style'));
        if (rpi.Instances) while (rpi.Instances.length) rpi.Instances.pop().clear();
    },

    // The instances inside el, and those whose root left the document: an editor calls it before it replaces a preview.
    clearIn: function(el) {
        if (!rpi.Instances) return;
        rpi.Instances = rpi.Instances.filter(function(inst) {
            const gone = !inst.root || !inst.root.isConnected || el.contains(inst.root);
            if (gone) inst.clear();
            return !gone;
        });
    }
};
;
/**
 * Grid lib
 *
 */

var rpi = rpi || {};

rpi.Column = function(rootEl, options, names) {

    const id = (rootEl.getAttribute('data-id') || '').replace(/[^\w-]/g, '');

    const classRegExp = new RegExp(names.col + '-[xsml]+');

    // Anchored at a rule boundary: an instance without an id must not match the tail of another widget's prefixed rule.
    const styleRegExp = new RegExp(
        '(^|\\})' + (id ? '\\[data-id="' + id + '"\\]\\s+' : '') +
        '\\.' + names.card + '\\{--col:\\d+!important;--gap:\\d+!important\\}'
    );

    const cntEl = rootEl.getElementsByClassName(names.cnt)[0];

    var This = null,
        initTimeout = null,
        wrote = false;

    // Roots with one key (one data-id twice, or none) share a rule: it stays in the sheet while any of them holds it.
    const owners = rpi.Column.owners || (rpi.Column.owners = {});
    const key = (id ? '[data-id="' + id + '"] ' : '') + '.' + names.card;

    return This = {

        // Registered before the visibility check — see slider.js. Here an
        // orphaned retry writes column widths into the shared #rpi-style, so it
        // lands on whatever widget replaced it.
        init: function(cbBefore, cbAfter) {
            rpi.Instances = rpi.Instances || [];
            if (rpi.Instances.indexOf(This) === -1) rpi.Instances.push(This);

            if (rpi.Utils.isVisible(cntEl)) {
                cbBefore && cbBefore();

                This.resize();
                window.addEventListener('resize', This.resize);

                cbAfter && cbAfter();
            } else {
                initTimeout = setTimeout(() => This.init(cbBefore, cbAfter), 300);
            }
        },

        resize: function() {
            let size = This.getSize();
            cntEl.className = cntEl.className.replace(classRegExp, names.col + '-' + size);

            let col = null;
            if (options.breakpoints) {
                let width = cntEl.offsetWidth,
                    brs = options.breakpoints.split(',');
                brs.sort(This.brsort);

                for (let i = 0; i < brs.length; i++) {
                    let vals = brs[i].split(':');
                    if (width < parseInt(vals[0])) {
                        col = vals[1];
                        break;
                    }
                }
            }
            // No breakpoint for this width: the rule written for a smaller one must not stay.
            if (col !== null) This.setCol(col); else This.clearCol();
            return size;
        },

        getSize: function() {
            let w = cntEl.offsetWidth;
            return w < 510 ? 'xs' :
                w < 750 ? 'x' :
                w < 1050 ? 's' :
                w < 1450 ? 'm' :
                w < 1800 ? 'l' : 'xl';
        },

        setCol: function(col) {
            if (!/^\d+$/.test(String(col).trim())) return;
            col = parseInt(col, 10);
            const el = this.getStyle();
            const style = (id ? '[data-id="' + id + '"] ' : '') + '.' + names.card + '{--col:' + col + '!important;--gap:' + (col - 1) + '!important}';
            const own = styleRegExp.exec(el.textContent);
            if (!wrote) { wrote = true; owners[key] = (owners[key] || 0) + 1; }
            if (!own) {
                el.textContent += style;
            } else if (own[0] !== own[1] + style) {
                el.textContent = el.textContent.replace(styleRegExp, '$1' + style);
            }
        },

        clearCol: function() {
            if (!wrote) return;
            wrote = false;
            if (--owners[key] > 0) return;
            const el = rpi.Column.style;
            if (el && el.isConnected && styleRegExp.test(el.textContent)) el.textContent = el.textContent.replace(styleRegExp, '$1');
        },

        getCol: function() {
            let el = this.getStyle(),
                match = el.textContent.match(/--col:\s*(\d+)/);
            return match && match.length > 1 ? match[1] : !1;
        },

        // Held by reference: page content can carry id="rpi-style" too.
        getStyle: function() {
            let el = rpi.Column.style;
            if (!el || !el.isConnected) {
                el = rpi.Column.style = document.createElement('style');
                el.id = 'rpi-style';
                document.head.appendChild(el);
            }
            return el;
        },

        setBreakpoints: function(breakpoints) {
            options.breakpoints = breakpoints;
        },

        brsort: function(a, b) {
            return parseInt(a.split(':')[0]) > parseInt(b.split(':')[0]) ? 1 : -1;
        },

        clear: function() {
            clearTimeout(initTimeout);
            window.removeEventListener('resize', This.resize);
            This.clearCol();
        },

        root: rootEl
    }
};
;
/**
 * Common methods
 *
 */

var rpi = rpi || {};

rpi.AVA = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

rpi.Common = function(root, options, names) {

    let self = null;
    const lang = rpi.Utils.lang();

    return self = {

        init() {
            let timeEls = root.getElementsByClassName(names.time),
                textEls = root.getElementsByClassName(names.text);

            for (const tm of timeEls) self.setTime(tm);
            for (const txt of textEls) self.setText(txt);
        },

        initOnce(el) {
            let timeEl = el.getElementsByClassName(names.time)[0],
                textEl = el.getElementsByClassName(names.text)[0];

            self.setTime(timeEl);
            self.setText(textEl);
        },

        setText(textEl) {
            if (!textEl || !textEl.textContent) return;

            const data = self.trimtext(textEl.textContent);
            textEl.textContent = data[0];
            if (data[1]) {
                textEl.appendChild(rpi.el({ tag: 'span', cl: 'rpi-s', text: '... ' }));
                const more = rpi.el({
                    tag: 'span',
                    cl: names.readmore,
                    text: rpi.Utils.__('read more', options.trans),
                    data: { hidden: data[1] }
                });
                textEl.appendChild(more);

                more.onclick = self.opentext;
                rpi.btn(more);
            }
        },

        trimtext(text) {
            const size = parseInt(options.text_size, 10);
            if (!text || !size || text.length <= size) {
                return [text || '', ''];
            }
            const chars = Array.from(text);
            const subtext = chars.slice(0, size).join('');
            let idx = subtext.lastIndexOf(' ');
            idx = idx === -1 ? size : idx;
            return [
                chars.slice(0, idx).join('').trimEnd(),
                chars.slice(idx).join('')
            ];
        },

        opentext() {
            let textEl = this.parentNode,
                dots = this.previousElementSibling,
                txt = this.dataset.hidden || '',
                byKeys = rpi.keyFocus() === this;

            rpi.Utils.rm(dots);
            rpi.Utils.rm(this);
            textEl.appendChild(document.createTextNode(txt));
            // The button is gone; keyboard focus continues from the text it opened instead of the top of the page.
            if (byKeys) rpi.focusOnce(textEl);
        },

        setTime(el) {
            if (!el) return;
            el.textContent = self.time(el.dataset.time, el.dataset.lang);
        },

        time(ts, lg) {
            return options.time_format ? rpi.Time.getFormatTime(ts, options.time_format, lg || lang) : rpi.Time.getTimeAgo(ts, lg || lang);
        }
    }
};

rpi.el = function(opts = {}, ...kids) {
    const tag = typeof opts === 'string' ? opts : (opts.tag || 'div');
    const el = document.createElement(tag);
    if (typeof opts !== 'string') {
        if (opts.id) el.id = opts.id;
        if (opts.cl) el.classList.add(...[].concat(opts.cl).join(' ').split(/\s+/).filter(Boolean));
        if (opts.text != null) el.textContent = opts.text;
        if (opts.data) {
            Object.assign(el.dataset, Object.fromEntries(
                Object.entries(opts.data).filter(([_, v]) => v !== undefined && v !== null)
            ));
        }
        if (opts.style) el.style.cssText = opts.style;
        if (opts.atts) {
            Object.keys(opts.atts).forEach(key => {
                const v = opts.atts[key];
                if (v !== null && v !== undefined && v !== false) {
                    el.setAttribute(key, v);
                }
            });
        }
        if (opts.html) {
            el.innerHTML = opts.html;
        }
        kids = opts.children ? [].concat(opts.children).concat(kids) : kids;
    }
    kids.flat().forEach(child => { if (child) el.appendChild(child instanceof Node ? child : document.createTextNode(String(child))) });
    return el;
};

rpi.btn = function(el, label) {
    if (el.classList.contains('rpi-btn')) return;
    el.classList.add('rpi-btn');
    el.setAttribute('role', 'button');
    el.tabIndex = 0;
    if (label) el.setAttribute('aria-label', label);
    el.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            el.click();
        }
    });
};

// Null after a mouse click: moving focus then would let themes paint their :focus rings on these widgets.
rpi.keyFocus = function() {
    const a = document.activeElement;
    try {
        return a && a !== document.body && a.matches(':focus-visible') ? a : null;
    } catch (e) {
        return null;
    }
};

// The tabindex leaves with the focus: kept, a later mouse click would focus the element and themes would ring it.
rpi.focusOnce = function(el) {
    if (!el.hasAttribute('tabindex')) {
        el.tabIndex = -1;
        el.addEventListener('blur', () => el.removeAttribute('tabindex'), {once: true});
    }
    el.focus({preventScroll: true});
};

rpi.dialogKeys = function(el, close) {
    const back = rpi.keyFocus();
    const onKey = e => {
        if (e.key === 'Escape') return close();
        if (e.key !== 'Tab' || !el.contains(document.activeElement)) return;
        const items = [...el.querySelectorAll('a[href],button,[tabindex]:not([tabindex="-1"])')].filter(n => n.getClientRects().length);
        if (!items.length) return;
        const edge = e.shiftKey ? items[0] : items[items.length - 1];
        if (document.activeElement === edge) {
            e.preventDefault();
            (e.shiftKey ? items[items.length - 1] : items[0]).focus();
        }
    };
    document.addEventListener('keydown', onKey);
    return () => {
        document.removeEventListener('keydown', onKey);
        if (back && back.isConnected) back.focus({preventScroll: true});
    };
};
;
/**
 * Lightbox module
 *
 */

var rpi = rpi || {};

rpi.Lightbox = function(contentEl) {

    let wrap = document.querySelector('.rpi-lightbox-wrap');

    // display:none drops the scroll position of everything inside, so a long review list reopened
    // at the top: what was scrolled is noted here and put back by show().
    const hide = function() {
        let xxx = wrap.querySelector('.rpi-lightbox-xxx');
        // The first child tells a pane whose content was swapped meanwhile (a photo's review) from one that was only hidden.
        wrap._rpiScrolled = Array.prototype.filter.call(xxx.querySelectorAll('*'), function(el) { return el.scrollTop > 0; })
            .map(function(el) { return [el, el.scrollTop, el.firstElementChild]; });
        wrap.style.display = 'none';
        if (wrap._rpiKeys) {
            wrap._rpiKeys();
            wrap._rpiKeys = null;
        }
    };

    if (!wrap) {
        wrap = document.createElement('div');
        wrap.className = 'rpi-lightbox-wrap';
        wrap.innerHTML = '' +
            '<div class="rpi-lightbox">' +
                '<div class="rpi-lightbox-inner">' +
                    '<div class="rpi-lightbox-xxx"></div>' +
                '</div>' +
            '</div>' +
            '<div class="rpi-x"></div>';

        let x = wrap.querySelector('.rpi-x');
        x.onclick = hide;

        // Admin bundles ship this module without common.js, where these helpers do not exist.
        if (rpi.btn) {
            rpi.btn(x, 'Close');
            wrap.setAttribute('role', 'dialog');
            wrap.setAttribute('aria-modal', 'true');
            wrap.setAttribute('aria-label', 'Reviews');
        }

        /*
         * Testing against the content node, not against `lightbox`: .rpi-lightbox-inner
         * covers most of the backdrop, so a target check left everything but the outer
         * strips dead to the click.
         */
        wrap.querySelector('.rpi-lightbox').onclick = function(e) {
            // Detached target = this same click swapped the content (a thumb opening a photo
            // from inside the lightbox), so it is not a click on the backdrop.
            if (!e.target.isConnected) {
                return;
            }
            let content = wrap.querySelector('.rpi-lightbox-xxx').firstElementChild;
            if (!content || !content.contains(e.target)) {
                hide();
            }
        }

        wrap.style.display = 'none';
        document.body.appendChild(wrap);
    }

    // Resolved on every call, not only when the wrap is built: reopening threw on `lightbox.style`.
    let lightbox = wrap.querySelector('.rpi-lightbox');

    // The node already on show (a popup opened again) stays where it is, scroll position included;
    // anything else replaces what is there.
    let xxx = wrap.querySelector('.rpi-lightbox-xxx');
    if (xxx.firstElementChild !== contentEl || xxx.children.length !== 1) {
        xxx.innerHTML = '';
        xxx.appendChild(contentEl);
    }

    return _this = {

        show: function(blur) {
            wrap.style.display = 'flex';
            (wrap._rpiScrolled || []).forEach(function(p) { if (p[0].isConnected && p[0].firstElementChild === p[2]) p[0].scrollTop = p[1]; });
            wrap._rpiScrolled = null;
            if (blur) {
                lightbox.style.backdropFilter = 'blur(2px)';
            } else {
                lightbox.style.backdropFilter = '';
            }
            if (rpi.dialogKeys && !wrap._rpiKeys) {
                const byKeys = rpi.keyFocus();
                wrap._rpiKeys = rpi.dialogKeys(wrap, hide);
                if (byKeys) wrap.querySelector('.rpi-x').focus({preventScroll: true});
            }
        },

        hide: hide
    }
};

;
/**
 * Media module
 *
 */

var rpi = rpi || {};

rpi.Media = function(rootEl, options = {}, {root = 'rpi', card = 'rpi-card'} = {}) {

    let content,
        thumbEls = null,
        This = null;

    return This = {

        init: function() {
            thumbEls = rootEl.getElementsByClassName('rpi-thumb');
            for (let i = 0; i < thumbEls.length; i++) {
                thumbEls[i].setAttribute('data-idx', i);
                (function(thumbEl, i) {
                    thumbEl.onclick = function() {
                        This.show(thumbEl, i);
                        return false;
                    }
                })(thumbEls[i], i);
            }
        },

        thumbs: function(media) {
            if (!Array.isArray(media)) return;
            const list = [];
            for (const item of media) {
                const img = document.createElement('img');
                img.className = 'rpi-thumb rpi-clickable';
                img.src = item.thumbnailUrl;
                img.alt = rpi.Utils.__('Photo from customer review', options.trans);
                img.loading = 'lazy';
                list.push(img);
            }
            return list;
        },

        clicks: function(el) {
            let thumbs = el.getElementsByClassName('rpi-thumb');
            for (let i = 0; i < thumbs.length; i++) {
                (function(thumb, i) {
                    thumb.onclick = function() {
                        let i = parseInt(thumb.getAttribute('data-idx'));
                        This.show(thumbEls[i], i);
                        return false;
                    }
                })(thumbs[i], i);
            }
        },

        show: function(el, i) {
            if (i < 0 || i >= thumbEls.length) return;
            // A bundle built without lightbox.js leaves the thumbs inert instead of throwing.
            if (!rpi.Lightbox) return;
            const src = el.src.replace(/=s[0-9]{1,3}/g, '=s500');
            const cardParent = rpi.Utils.getParent(el, [card, 'rpi-review']);
            const cardHTML = cardParent ? cardParent.outerHTML : '';
            if (!content) {
                content = document.createElement('div');
                content.className = 'rpi-lightbox-content';
                content.innerHTML = '' +
                    '<div class="rpi-lightbox-media">' +
                        '<div class="rpi-lightbox-btn rpi-lightbox-prev"></div>' +
                        '<img src="' + src + '" alt="">' +
                        '<div class="rpi-lightbox-btn rpi-lightbox-next"></div>' +
                    '</div>' +
                    '<div class="' + root + ' rpi-lightbox-review">' + cardHTML + '</div>';
                This.clicks(content);
                // An engine card takes its look from the widget root: the variables set on it and the .rpi scope of card.css.
                // Old grw frames are .rpi-col12 too and old brb slots .rpi-card too; only the engine's card has both.
                if (cardParent && cardParent.classList.contains('rpi-card') && cardParent.querySelector(':scope > .rpi-col12')) {
                    const box = content.querySelector('.rpi-lightbox-review');
                    box.classList.add('rpi');
                    for (const p of rootEl.style) {
                        if (p.startsWith('--')) box.style.setProperty(p, rootEl.style.getPropertyValue(p));
                    }
                }
            }

            let img = content.querySelector('.rpi-lightbox-media img'),
                rev = content.querySelector('.rpi-lightbox-review'),
                prev = content.querySelector('.rpi-lightbox-prev'),
                next = content.querySelector('.rpi-lightbox-next');

            img.src = src;
            if (rev.innerHTML !== cardHTML) {
                rev.innerHTML = cardHTML;
                // The lightbox keeps the same node in place, so the pane would open at the previous review's offset.
                rev.scrollTop = 0;
                This.clicks(rev);
            }
            prev.onclick = function(e) {
                This.show(thumbEls[i - 1], i - 1);
            }
            next.onclick = function(e) {
                This.show(thumbEls[i + 1], i + 1);
            }

            // Mounted once: the module keeps a node it already shows, hence the pane reset above.
            rpi.Lightbox(content).show();
        }
    }
};
;
/**
 * Slider lib. Same contract as slider_origin.js, the previous implementation kept for reference:
 *
 * rpi.Slider(rootEl, options, names, libs) -> { init(cbBefore, cbAfter), resize(), setBreakpoints(bp), clear() }
 *
 * options: autoplay, speed (seconds), mousestop, clickstop, wheelscroll, hide_dots, pagination,
 *          swipe_step, swipe_per_btn, swipe_per_dot, trans
 * names:   cnt, content, cards, card, btnPrev, btnNext, dotsWrap, dots, dot
 * libs:    column (required), view (optional: loadNextReviews(size) fetches more cards)
 *
 * The track scrolls natively (CSS scroll-snap); this module issues the scrolls by card index and
 * drives the dots, the autoplay and the lookahead for the ajax loader.
 */

var rpi = rpi || {};

rpi.Slider = function(rootEl, options, names, libs) {

    const cntEl      = rootEl.getElementsByClassName(names.cnt)[0];
    const contentEl  = rootEl.getElementsByClassName(names.content)[0];
    const trackEl    = contentEl && contentEl.getElementsByClassName(names.cards)[0];
    const dotsWrapEl = contentEl && contentEl.getElementsByClassName(names.dotsWrap)[0];
    const dotsEl     = contentEl && contentEl.getElementsByClassName(names.dots)[0];
    const cards      = trackEl ? trackEl.getElementsByClassName(names.card) : [];
    const btnPrev    = cntEl.getElementsByClassName(names.btnPrev)[0];
    const btnNext    = cntEl.getElementsByClassName(names.btnNext)[0];

    const {autoplay = true, mousestop = true} = options;
    const speed = (parseFloat(options.speed) || 5) * 1000;
    const __ = text => rpi.Utils.__(text, options.trans);
    const num = (v, d) => parseInt(v, 10) > 0 ? parseInt(v, 10) : d;
    const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

    let This, cb = [], started = false, size = '',
        rtl = false, pitch = 0, perView = 1,
        anchor = 0,        // the card that leads the view, or will once the scroll in flight ends
        target = -1,       // index of a scroll in flight, -1 at rest
        want = 0,          // scrollLeft the last goTo asked for
        forced = false,    // that goTo was instant: the browser must land exactly there
        guard = 0,         // until then a drift away from `want` is put back (browsers re-snap late after a layout change)
        active = -1,       // index of the active dot
        dotsReady = false,
        resizing = false, wheelAcc = 0, pending = -1, pendingAt = 0,
        timer, resizeTimer, scrollTimer, wheelTimer, mutTimer, waitTimer,
        ro, mo, io;
    const pause = new Set();
    const off = [];

    const on = (el, ev, fn, opts) => {
        el.addEventListener(ev, fn, opts);
        off.push(() => el.removeEventListener(ev, fn, opts));
    };

    // ---- geometry: card 0 is the origin, offsetLeft ignores transforms ---------------------

    // scrollLeft that puts card i at the start edge (negative in RTL).
    function pos(i) {
        const c = cards[i], f = cards[0];
        return rtl ? (c.offsetLeft + c.offsetWidth) - (f.offsetLeft + f.offsetWidth) : c.offsetLeft - f.offsetLeft;
    }

    function measure() {
        const n = cards.length;
        rtl = getComputedStyle(trackEl).direction === 'rtl';
        pitch = n > 1 ? Math.abs(pos(1)) : n ? cards[0].offsetWidth : 0;
        perView = pitch ? Math.max(1, Math.round(trackEl.clientWidth / pitch)) : 1;
    }

    // The card nearest to the start edge at scrollLeft x.
    function index(x = trackEl.scrollLeft) {
        const n = cards.length;
        if (n < 2) return 0;
        const d = k => Math.abs(pos(k) - x);
        let i = pitch ? clamp(Math.round(Math.abs(x) / pitch), 0, n - 1) : 0;
        while (i < n - 1 && d(i + 1) < d(i)) i++;
        while (i > 0 && d(i - 1) < d(i)) i--;
        return i;
    }

    const key      = () => cntEl.clientWidth + ':' + trackEl.clientWidth + ':' + (cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : 0);
    const limit    = () => trackEl.scrollWidth - trackEl.clientWidth;
    const overflow = () => limit() > Math.max(1, pitch / 2);   // a step must show something new
    const atEnd    = () => Math.abs(trackEl.scrollLeft) >= limit() - 1;
    const step     = () => num(options.swipe_step, perView);
    const perDot   = () => num(options.swipe_per_dot, perView);
    const count    = () => parseInt(trackEl.getAttribute('data-count'), 10) || cards.length;
    const loaded   = () => parseInt(trackEl.getAttribute('data-offset'), 10) || cards.length;
    const hasDots  = () => !!dotsEl && !options.hide_dots;

    // 'auto' is instant: start() pins the track to it, and the dots strip has no smooth scroll-behavior.
    const scrollTo = (el, left, instant) => el.scrollTo({left, behavior: instant ? 'auto' : 'smooth'});

    // ---- moving ---------------------------------------------------------------------------

    function goTo(i, instant) {
        if (!cards.length) return;
        const max = limit();
        i = clamp(i, 0, cards.length - 1);
        want = rtl ? clamp(pos(i), -max, 0) : clamp(pos(i), 0, max);
        anchor = index(want);
        if (hasDots()) dot(anchor, instant);
        forced = !!instant;
        if (instant) guard = Date.now() + 1500;
        if (Math.abs(want - trackEl.scrollLeft) < 1) {
            target = -1;
            settle();
            return;
        }
        target = anchor;
        scrollTo(trackEl, want, instant);
        // No event follows a scroll the browser cannot make (the target rounds to where it is); 500 ms outlasts a slow start.
        settleLater(500);
    }

    function settle() {
        if (resizing || !cntEl.clientWidth) return;
        const max = limit();
        want = rtl ? Math.max(want, -max) : Math.min(want, max);
        // A re-snap the browser started on its own can still move an instant reposition: ask once more.
        if ((forced && target > -1 || target < 0 && guard > Date.now()) && Math.abs(trackEl.scrollLeft - want) >= 1) {
            forced = false;
            scrollTo(trackEl, want, true);
            settleLater();
            return;
        }
        target = -1;
        anchor = index();
        if (hasDots()) dot(anchor, false);
        lookahead(anchor);
        arm();
    }

    // Both channels: WebKit 26 has the event but did not fire it after a wheel scroll; settle() is idempotent.
    function onScroll() {
        disarm();
        settleLater();
    }

    function settleLater(ms) {
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(settle, ms || 150);
    }

    function manual(i) {
        if (options.clickstop) hold('manual', true);
        disarm();
        lookahead(i);
        goTo(i, false);
    }

    function onBtn(dir) {
        return function(e) {
            e.preventDefault();
            e.stopPropagation();
            measure();
            manual(anchor + dir * num(options.swipe_per_btn, perView));
        };
    }

    function onWheel(e) {
        // A box that scrolls on its own (an opened review text) keeps the wheel.
        for (let el = e.target; el && el !== contentEl; el = el.parentElement) {
            if (el.scrollHeight > el.clientHeight + 1 && /auto|scroll/.test(getComputedStyle(el).overflowY)) return;
        }
        e.preventDefault();
        wheelAcc += Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
        clearTimeout(wheelTimer);
        wheelTimer = setTimeout(wheelEnd, 150);
    }

    function wheelEnd() {
        const d = Math.sign(wheelAcc);
        wheelAcc = 0;
        if (!d) return;
        measure();
        manual(anchor + d * step());
    }

    // ---- autoplay: runs only while no reason to pause is held ------------------------------

    function hold(reason, yes) {
        if (yes) {
            pause.add(reason);
            disarm();
        } else {
            pause.delete(reason);
            arm();
        }
    }

    function arm() {
        if (timer || !autoplay || pause.size || !overflow()) return;
        timer = setTimeout(tick, speed);
    }

    function disarm() {
        clearTimeout(timer);
        timer = 0;
    }

    function tick() {
        timer = 0;
        if (pause.size || !cntEl.clientWidth) return;
        // A theme or another widget's breakpoint can change the card width by CSS alone, which no observer reports.
        const pv = perView;
        measure();
        if (pv !== perView && hasDots()) dotsBuild();
        const next = atEnd() ? 0 : anchor + step();
        // Cards still on their way (blurred placeholders at the end of the track): wait for them rather than show them.
        if (loaded() < cards.length && inFlight() && (next ? next + perView > loaded() : loaded() < count())) return arm();
        goTo(next, false);
    }

    function onFocusIn() {
        guard = 0;   // the focus scrolls its card into view; that move is wanted
        hold('focus', !!rpi.keyFocus());
    }

    function onFocusOut(e) {
        if (!e.relatedTarget || !cntEl.contains(e.relatedTarget)) hold('focus', false);
    }

    // ---- ajax lookahead: keep two steps of cards ahead of the view ---------------------------

    const inFlight = () => pending === loaded() && Date.now() - pendingAt < 10000;

    function lookahead(i) {
        const view = libs.view;
        if (!view || !view.loadNextReviews) return;
        const total = count(), have = loaded(), page = num(options.pagination, 0);
        if (!page || have >= total || inFlight()) return;
        const need = Math.min(total, i + 2 * step() + perView);
        if (have >= need) return;
        const size = Math.min(total, Math.ceil(need / page) * page) - have;
        if (size <= 0) return;
        pending = have;
        pendingAt = Date.now();
        view.loadNextReviews(size);
    }

    // ---- dots -----------------------------------------------------------------------------

    function dotsBuild() {
        const n = Math.ceil(count() / perDot()), ds = dotsEl.children;
        if (ds.length === n && dotsReady) {
            if (dotsWrapEl) cntEl.style.paddingBottom = dotsWrapEl.getBoundingClientRect().height + 'px';
            return;
        }
        const focused = dotsEl.contains(document.activeElement);
        if (!dotsReady) {
            dotsReady = true;
            dotsEl.setAttribute('role', 'toolbar');
            dotsEl.setAttribute('aria-label', __('Pages'));
            on(dotsEl, 'keydown', onDotKey);
            on(dotsEl, 'click', onDot);
        }
        while (ds.length > n) dotsEl.lastElementChild.remove();
        for (let i = ds.length; i < n; i++) {
            const d = document.createElement('button');
            d.className = names.dot;
            d.tabIndex = -1;
            d.setAttribute('data-index', i);
            d.setAttribute('aria-label', __('Go to page %s').replace('%s', i + 1));
            dotsEl.appendChild(d);
        }
        // A count change can take the active dot away: the state starts over.
        for (const d of ds) {
            d.classList.remove('active', 's1', 's2', 's3');
            d.tabIndex = -1;
            d.removeAttribute('aria-current');
        }
        active = -1;
        if (dotsWrapEl) cntEl.style.paddingBottom = dotsWrapEl.getBoundingClientRect().height + 'px';
        dot(anchor, true);
        if (focused && ds[active]) ds[active].focus({preventScroll: true});
    }

    const NEAR = [[0, 's1'], [1, 's2'], [-1, 's2'], [2, 's3'], [-2, 's3']];

    function dot(i, instant) {
        const ds = dotsEl.children, n = ds.length;
        if (!n) return;
        // count % perDot can round the end of the track to the dot before the last one.
        const d = overflow() && loaded() >= count() && i >= index(rtl ? -limit() : limit()) ? n - 1 : clamp(Math.round(i / perDot()), 0, n - 1);
        if (d !== active) {
            if (active > -1) {
                NEAR.forEach(([o, cl]) => ds[active + o] && ds[active + o].classList.remove(cl));
                ds[active].classList.remove('active');
                ds[active].tabIndex = -1;
                ds[active].removeAttribute('aria-current');
            }
            active = d;
            NEAR.forEach(([o, cl]) => ds[d + o] && ds[d + o].classList.add(cl));
            ds[d].classList.add('active');
            ds[d].tabIndex = 0;
            ds[d].setAttribute('aria-current', 'true');
        }
        const r = ds[d].getBoundingClientRect(), s = dotsEl.getBoundingClientRect();
        scrollTo(dotsEl, dotsEl.scrollLeft + (r.left + r.width / 2) - (s.left + s.width / 2), instant);
    }

    function onDot(e) {
        const d = e.target.closest('.' + names.dot);
        if (!d) return;
        e.preventDefault();
        e.stopPropagation();
        manual(parseInt(d.getAttribute('data-index'), 10) * perDot());
    }

    function onDotKey(e) {
        if (e.altKey || e.ctrlKey || e.metaKey) return;
        const ds = dotsEl.children, i = Array.prototype.indexOf.call(ds, e.target);
        let to;
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') to = i + ((e.key === 'ArrowRight') !== rtl ? 1 : -1);
        else if (e.key === 'Home') to = 0;
        else if (e.key === 'End') to = ds.length - 1;
        else return;
        e.preventDefault();
        if (i > -1 && ds[to]) ds[to].focus();
    }

    // ---- layout changes -------------------------------------------------------------------

    function onResize() {
        // A widget replaced by a page builder still gets observed: its zero size would write the narrowest
        // columns into the shared #rpi-style of the widget that took its place.
        if (!cntEl.isConnected) return;
        if (!started) {
            // A frame later: DOM changes inside the observer's own callback are a "ResizeObserver loop" error.
            if (rpi.Utils.isVisible(cntEl)) {
                started = true;
                requestAnimationFrame(() => started && start());
            }
            return;
        }
        const now = key();
        if (now === size) return;
        size = now;
        resizing = true;
        disarm();
        requestAnimationFrame(align);
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(relayout, 100);
    }

    // Every frame of a drag: the breakpoints apply and the leading card stays at the start edge.
    function align() {
        if (!started || !cntEl.clientWidth) return;
        libs.column.resize();
        measure();
        if (!cards.length) return;
        const i = clamp(target > -1 ? target : anchor, 0, cards.length - 1), max = limit();
        want = rtl ? clamp(pos(i), -max, 0) : clamp(pos(i), 0, max);
        if (Math.abs(want - trackEl.scrollLeft) >= 1) scrollTo(trackEl, want, true);
    }

    function relayout() {
        resizing = false;
        // Hidden or detached: zero widths would put the anchor on card 0 and the narrowest columns into #rpi-style.
        if (!cntEl.clientWidth) return;
        align();
        if (hasDots()) dotsBuild();
        if (cards.length) goTo(target > -1 ? target : anchor, true);
        else arm();
    }

    function onMutate() {
        clearTimeout(mutTimer);
        mutTimer = setTimeout(() => {
            measure();
            if (hasDots()) dotsBuild();
            lookahead(anchor);
            arm();
        }, 50);
    }

    function start() {
        started = true;
        size = key();
        clearInterval(waitTimer);
        cb[0] && cb[0]();

        // Inline: scroll anchoring and the stylesheet's smooth scroll-behavior both fight an instant reposition
        // (Firefox glides for half a second); wheel, key and touch scrolling are not affected.
        trackEl.style.overflowAnchor = 'none';
        trackEl.style.setProperty('scroll-behavior', 'auto', 'important');
        on(trackEl, 'scroll', onScroll, {passive: true});
        ['pointerdown', 'wheel', 'keydown'].forEach(ev => on(cntEl, ev, () => { guard = 0; }, {passive: true, capture: true}));
        if ('onscrollend' in window) on(trackEl, 'scrollend', settle);
        if (options.wheelscroll) on(contentEl, 'wheel', onWheel, {passive: false});
        if (mousestop) {
            on(cntEl, 'mouseenter', () => hold('hover', true));
            on(cntEl, 'mouseleave', () => hold('hover', false));
            // A pointer already inside gets no mouseenter (scripts started late); a touch leaves :hover behind with no mouseleave to come.
            if (matchMedia('(hover: hover)').matches && cntEl.matches(':hover')) pause.add('hover');
        }
        on(cntEl, 'focusin', onFocusIn);
        on(cntEl, 'focusout', onFocusOut);
        on(document, 'visibilitychange', () => hold('hidden', document.visibilityState === 'hidden'));
        if (document.visibilityState === 'hidden') pause.add('hidden');
        if (btnPrev) on(btnPrev, 'click', onBtn(-1));
        if (btnNext) on(btnNext, 'click', onBtn(1));
        if (window.IntersectionObserver) {
            io = new IntersectionObserver(es => hold('off', !es[es.length - 1].isIntersecting));
            io.observe(cntEl);
        }
        mo = new MutationObserver(onMutate);
        mo.observe(trackEl, {childList: true, attributes: true, attributeFilter: ['data-count', 'data-offset']});

        relayout();
        cb[1] && cb[1]();
    }

    return This = {

        root: rootEl,

        // Registered before the visibility check: a slider built while its container is hidden
        // waits until it is visible, and rpi.Utils.clear() can only cancel that wait if the instance is on the list.
        init(cbBefore, cbAfter) {
            if (cb.length) return;
            rpi.Instances = rpi.Instances || [];
            if (rpi.Instances.indexOf(This) === -1) rpi.Instances.push(This);
            cb = [cbBefore, cbAfter];
            if (!trackEl) return libs.column.init(cbBefore, cbAfter);
            if (window.ResizeObserver) {
                ro = new ResizeObserver(onResize);
                ro.observe(cntEl);
                ro.observe(trackEl);
            } else on(window, 'resize', onResize);
            // Visibility alone (an entrance animation ending) is no size change for the observer.
            if (rpi.Utils.isVisible(cntEl)) start();
            else waitTimer = setInterval(onResize, 300);
        },

        resize() {
            if (started) relayout();
        },

        setBreakpoints(breakpoints) {
            libs.column.setBreakpoints(breakpoints);
            This.resize();
        },

        clear() {
            started = false;
            disarm();
            [resizeTimer, scrollTimer, wheelTimer, mutTimer, waitTimer].forEach(clearTimeout);
            while (off.length) off.pop()();
            ro && ro.disconnect();
            mo && mo.disconnect();
            io && io.disconnect();
            // The column is the slider's own, not on the instance list: it goes with the slider, its rule too.
            libs.column.clear();
        }
    };
};

;
var rpi = rpi || {};

rpi.Badge = function(root, options) {

    if (options.data) {
        root.appendChild(rpi.Badge.render(options));
    } else {
        const cnt = root.getElementsByClassName('rpi-badge-cnt')[0];
        if (cnt && cnt.dataset.opts) {
            options = {...options, ...JSON.parse(cnt.dataset.opts)};
        }
    }

    const main = rpi.Badge.main(root, options);
    main.init();
    return main;
};

Object.assign(rpi.Badge, {

    render(opts) {
        if (opts.badge_style === 'live') return rpi.Badge.Live.render(opts);
        return rpi.el({
            cl: [
                'rpi-badge-cnt',
                'rpi-badge-' + (opts.badge_pos || 'right'),
                opts.badge_display_block ? 'rpi-badge-block' : '',
                opts.hide_float_badge ? 'rpi-badge-hide' : ''
            ],
            children: opts.data.bizs.map((biz) => this.badge(biz, opts))
        });
    },

    badge(biz, opts) {
        const tmpl = rpi.Temp.optTemp(opts.badge_temp);
        return rpi.el({
            cl: 'rpi-badge',
            style: 'display:none',
            data: biz.provider !== 'summary' ? {
                id: biz.id,
                provider: biz.provider
            } : null,
            children: [
                !tmpl && !opts.badge_line_hide && rpi.el({cl: 'rpi-badge-line'}),
                opts.badge_close && rpi.el({cl: 'rpi-x'}),
                this.body(biz, opts, tmpl)
            ]
        });
    },

    body(biz, opts, tmpl) {
        return rpi.el({
            cl: [
                'rpi-badge-body',
                'rpi-flex',
                opts.badge_click !== 'disable' && 'rpi-badge-clickable'
            ],
            html: tmpl && rpi.Temp.ratings(tmpl, biz, rpi.View(document.createElement('div'), opts), opts),
            children: tmpl ? null : [
                !opts.badge_logo_hide && this.img(biz, opts),
                this.info(biz, opts)
            ]
        });
    },

    img(biz, opts) {
        if (biz.provider === 'summary' || opts.badge_use_photo) {
            const char = () => {
                const el = rpi.View.charAvatar(biz.name);
                el.classList.add('rpi-logo');
                el.setAttribute('aria-hidden', 'true');
                return el;
            };
            if (!biz.photo) return char();
            const img = rpi.el({
                tag: 'img',
                cl: 'rpi-logo',
                atts: {
                    src: biz.photo,
                    alt: biz.name || '',
                    width: '44',
                    height: '44',
                    loading: opts.lazy_load_img ? 'lazy' : 'eager'
                }
            });
            img.addEventListener('error', function() {
                this.replaceWith(char());
            });
            return img;
        } else {
            return rpi.el({cl: 'rpi-logo rpi-logo-' + biz.provider});
        }
    },

    info(biz, opts) {
        return rpi.el({
            cl: 'rpi-info',
            children: [
                !opts.badge_name_hide && rpi.el({
                    cl: 'rpi-name',
                    text: this.title(biz, opts)
                }),
                !opts.badge_stars_hide && rpi.View.stars(biz.rating, biz.provider, true, opts),
                !opts.badge_based_hide && !opts.header_hide_count && rpi.el({
                    cl: 'rpi-based',
                    text: rpi.Utils.__('Based on %s reviews', opts.trans).replace('%s', biz.total)
                })
            ]
        });
    },

    title(biz, opts) {
        if (biz.provider === 'summary') return opts.summary_name || 'Social Rating';
        if (opts.badge_use_name) return biz.name || '';
        return rpi.Utils.capit(biz.provider) + ' Rating';
    },

    main: function(root, options) {

        const id = root.dataset.id;

        return {

            init() {
                [...root.getElementsByClassName('rpi-badge')].forEach(b => this.initBadge(b));
            },

            initBadge(badgeEl) {
                const xkey = `rpi_badge_${[id, badgeEl.dataset.provider, badgeEl.dataset.id].join('_')}`;
                const hidden = sessionStorage.getItem(xkey);

                // The live badge is a flex box in its stylesheet; forcing inline-block would kill its centring.
                badgeEl.style.display = hidden ? 'none' : (options.badge_style === 'live' ? '' : 'inline-block');
                if (hidden) return;

                const x = badgeEl.querySelector('.rpi-x');
                if (x) {
                    x.onclick = () => {
                        sessionStorage.setItem(xkey, 1);
                        badgeEl.style.display = 'none';
                        if (badgeEl.rpiLiveStop) badgeEl.rpiLiveStop();
                    };
                    rpi.btn(x, 'Close');
                }

                const body = badgeEl.querySelector('.rpi-badge-body');

                // Absent means the schema default: builders store only what differs from it.
                const click = options.badge_click ?? 'sidebar';
                if ('onclick' in options) {
                    // The host owns the click (the free WordPress plugin opens its own popup); null means it has nothing to open.
                    if (typeof options.onclick === 'function' && body && click !== 'disable') body.onclick = () => options.onclick(badgeEl);
                } else if (click === 'sidebar') {
                    if (body) body.onclick = () => {
                        const { dataset } = body.parentNode;
                        const sb = rpi.View.ajaxsb(document.body, {query: {act: 'reviews', id, bid: dataset.id, provider: dataset.provider}, options});
                        setTimeout(sb.toggle, 5);
                        body.onclick = sb.toggle;
                    };
                } else if (options.data) {
                    // Only when client-rendered: WordPress wires these same
                    // actions server-side (class-view.php badge_body_atts),
                    // and a second handler there would double the popup.
                    const target = options.open_link !== false ? '_blank' : '_self';
                    const biz = () => {
                        const {id: bid, provider} = badgeEl.dataset;
                        const bizs = options.data.bizs;
                        // The summary badge carries no dataset (render() writes
                        // none for it) — resolve it by provider, not position.
                        if (!bid && !provider) {
                            return bizs.find(d => d.provider === 'summary') || bizs[0] || {};
                        }
                        return bizs.find(d =>
                            (!bid || String(d.id) === bid) && (!provider || d.provider === provider)) || {};
                    };
                    const open = url => { if (url) window.open(url, target); };
                    if (body) switch (click) {
                        case 'reviews':
                            body.onclick = () => open(rpi.View.allReviewsUrl(biz()));
                            break;
                        case 'writereview': {
                            body.onclick = () => {
                                const url = rpi.View.writeReviewUrl(biz());
                                if (url) rpi.Utils.popup(url, 800, 600);
                            };
                            break;
                        }
                        case 'link':
                            body.onclick = () => open(options.badge_link);
                            break;
                    }
                }
                if (body && body.onclick) rpi.btn(body);

                if (options.badge_style === 'live') rpi.Badge.Live.init(badgeEl, options);
            }
        };
    }
});

/*
 * Live style: one compact pill — logo, rating lock-up, review count — and a
 * second line that rotates review phrases and facts. Depends only on
 * rpi.el / rpi.Utils / rpi.Time (the free plugin bundles no rpi.View).
 * Markup must stay identical to the PHP renderers that print the first frame.
 *
 * Feed data contract (client: opts.data.live, WordPress: data-opts.live):
 *   {phrases: [{t: 'whole sentence', a: 'Author Name'}],   sentence-split and filtered server-side
 *    recent:  [{r: 5, a: 'Author Name', t: 1783355349}]}   newest first, unix seconds
 */
rpi.Badge.Live = {

    TOP_RATED_MIN_RATING: 4.5,
    TOP_RATED_MIN_TOTAL: 10,

    render(opts) {
        return rpi.el({
            cl: [
                'rpi-badge-cnt',
                'rpi-badge-live',
                'rpi-badge-' + this.edge(opts),
                this.isBar(opts) ? 'rpi-badge-cnt-bar' : '',
                opts.hide_float_badge ? 'rpi-badge-hide' : ''
            ],
            children: [this.badge(this.biz(opts), opts)]
        });
    },

    biz(opts) {
        const bizs = (opts.data && opts.data.bizs) || [];
        return bizs.find(b => b.provider === 'summary') || bizs[0] || {};
    },

    live(opts) {
        return opts.live || (opts.data && opts.data.live) || {phrases: [], recent: []};
    },

    pos(opts) {
        return opts.badge_pos || 'right';
    },

    // badge_pos is the place, badge_bar the shape: a bar only knows top, bottom and embed,
    // so a corner position collapses to its edge.
    isBar(opts) {
        return !!opts.badge_bar;
    },

    edge(opts) {
        const pos = this.pos(opts);
        if (!this.isBar(opts) || pos === 'embed') return pos;
        return /^top/.test(pos) ? 'top' : 'bottom';
    },

    // A bar always keeps the logo on the rating row; the corner badge follows the option.
    compact(opts) {
        return !!opts.badge_compact || this.isBar(opts);
    },

    badge(biz, opts) {
        const style = [];
        if (opts.badge_size) style.push('--badge-fs:' + parseFloat(opts.badge_size) + 'px');
        if (opts.badge_width && opts.badge_width !== 'auto') style.push('--badge-width:' + parseInt(opts.badge_width, 10) + 'px');
        style.push('display:none');
        return rpi.el({
            cl: [
                'rpi-badge',
                'rpi-badge-' + (opts.badge_tone || 'light'),
                this.compact(opts) ? 'rpi-badge-compact' : '',
                opts.badge_onestar ? 'rpi-badge-onestar' : '',
                opts.badge_order === 'stars' ? 'rpi-badge-starsfirst' : '',
                opts.badge_width === 'auto' ? 'rpi-badge-fit' : '',
                this.isBar(opts) ? 'rpi-badge-bar' : ''
            ],
            style: style.join(';'),
            data: biz.provider !== 'summary' ? {id: biz.id, provider: biz.provider} : null,
            children: [
                opts.badge_close && rpi.el({cl: 'rpi-x'}),
                this.body(biz, opts)
            ]
        });
    },

    body(biz, opts) {
        const compact = this.compact(opts);
        return rpi.el({
            cl: ['rpi-badge-body', opts.badge_click !== 'disable' ? 'rpi-badge-clickable' : ''],
            children: [
                !compact && !opts.badge_logo_hide && this.logo(biz),
                rpi.el({
                    cl: 'rpi-badge-main',
                    children: [
                        this.head(biz, opts),
                        rpi.el({cl: 'rpi-badge-feed', children: [rpi.el({tag: 'span', html: this.first(opts)})]})
                    ]
                })
            ]
        });
    },

    logo(biz, kids) {
        const provider = biz.provider === 'summary' ? 'google' : biz.provider;
        return rpi.el({tag: 'span', cl: 'rpi-logo rpi-logo-' + provider, atts: {'aria-hidden': 'true'}, children: kids});
    },

    stars(rating) {
        const r = Number(rating) || 0;
        return rpi.el({tag: 'span', cl: 'rpi-stars', style: '--rating:' + r, text: r.toFixed(1)});
    },

    head(biz, opts) {
        const compact = this.compact(opts);
        const stars = this.stars(biz.rating);
        const count = rpi.Utils.count(biz.total || 0);
        return rpi.el({
            cl: 'rpi-badge-head',
            children: [
                compact && !opts.badge_logo_hide ? this.logo(biz, [stars]) : stars,
                !opts.badge_based_hide && rpi.el({
                    tag: 'span',
                    cl: 'rpi-badge-count',
                    text: opts.badge_dot ? '· ' + count : '(' + count + ')'
                }),
                this.topRated(biz, opts) && rpi.el({
                    tag: 'span',
                    cl: 'rpi-badge-label' + (opts.badge_icon ? ' rpi-badge-ico-' + opts.badge_icon : ''),
                    html: '· <i>' + this.esc(rpi.Utils.__('Top rated', opts.trans)) + '</i>'
                })
            ]
        });
    },

    topRated(biz, opts) {
        if (!opts.badge_toprated) return false;
        // A wizard preview shows the label a below-threshold place would earn; never set from saved options.
        if (opts.preview_toprated) return true;
        return Number(biz.rating) >= this.TOP_RATED_MIN_RATING && Number(biz.total) >= this.TOP_RATED_MIN_TOTAL;
    },

    esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    },

    shortName(name) {
        return String(name || '').trim().split(/\s+/)[0];
    },

    // The static first frame: the newest phrase, or the first fact when there is none.
    first(opts) {
        const live = this.live(opts);
        const p = live.phrases && live.phrases[0];
        if (p) return this.phrase(p.t, p.a, opts);
        const facts = this.facts(this.biz(opts), opts);
        return facts[0] || '';
    },

    phrase(text, author, opts) {
        const a = opts.badge_author_hide ? '' : this.shortName(author);
        return '<q>' + this.esc(text) + '…</q>' + (a ? ' <b>' + this.esc(a) + '</b>' : '');
    },

    facts(biz, opts) {
        const live = this.live(opts);
        const recent = live.recent || [];
        const out = [];
        const tr = k => rpi.Utils.__(k, opts.trans);
        const b = s => '<b>' + this.esc(s) + '</b>';
        if (recent[0] && recent[0].t) {
            out.push(this.esc(tr('Latest review %s')).replace('%s', b(rpi.Time.getTimeAgo(recent[0].t, opts.lang || rpi.Utils.lang()))));
        }
        const five = recent.filter(r => Number(r.r) === 5).length;
        if (recent.length >= 3 && five >= recent.length / 2) {
            out.push(this.esc(tr('%1 of the last %2 reviews are 5 stars')).replace('%1', b(five)).replace('%2', b(recent.length)));
        }
        if (biz.total) {
            const provider = biz.provider === 'summary' ? '' : rpi.Utils.capit(biz.provider);
            out.push(this.esc(tr(provider ? '%1 reviews on %2' : '%1 reviews')).replace('%1', b(rpi.Utils.count(biz.total))).replace('%2', provider));
        }
        return out;
    },

    // Who rated what, newest first; only 4-5 stars. One small star next to the number, not five.
    rated(opts) {
        const recent = (this.live(opts).recent || []).filter(r => Number(r.r) >= 4);
        return recent.map(r => this.esc(rpi.Utils.__('%1 left %2 review', opts.trans))
            .replace('%1', '<b>' + this.esc(this.shortName(r.a)) + '</b>')
            .replace('%2', '<span class="rpi-stars" style="--rating:' + Number(r.r) + '">' + Number(r.r) + '</span>'));
    },

    strip(html) {
        return html.replace(/<[^>]+>/g, '');
    },

    // Shuffled per view, as a page cache freezes the server order; CSS cuts long phrases, but facts carry numbers, so only whole ones go in.
    items(biz, opts, fits) {
        const out = (this.live(opts).phrases || []).map(p => this.phrase(p.t, p.a, opts))
            .concat(this.rated(opts).filter(x => fits(this.strip(x) + ' ★')), this.facts(biz, opts).filter(x => fits(this.strip(x))));
        for (let i = out.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [out[i], out[j]] = [out[j], out[i]];
        }
        return out;
    },

    init(badgeEl, opts) {
        const feed = badgeEl.querySelector('.rpi-badge-feed');
        if (!feed) return;
        const span = feed.firstElementChild;
        const biz = this.biz(opts);
        const ctx = document.createElement('canvas').getContext('2d');
        // The server frame differs in entities and in spaces between tags, so the shown item is found by its bare text.
        const text = html => { const d = document.createElement('div'); d.innerHTML = html; return d.textContent.replace(/\s+/g, ''); };
        let items = [], i = 0, lastWidth = -1;

        const layout = force => {
            ctx.font = getComputedStyle(feed).font;
            let width = feed.clientWidth;
            // Detached or hidden: nothing to measure, keep the stylesheet widths.
            if (this.isBar(opts) && badgeEl.clientWidth > 0) {
                // A fixed line width keeps the group centred; flex-wrap moves the line under the rating when both don't fit.
                const cs = getComputedStyle(badgeEl);
                // Drawn by the layout engine the line's neighbours are the rest of its row; the older markup has the logo beside the head.
                const engine = badgeEl.querySelector('.rpi-rate');
                const others = engine ? [...feed.parentElement.children].filter(el => el !== feed) : [];
                const logo = engine ? null : badgeEl.querySelector('.rpi-badge-body > .rpi-logo');
                const head = engine ? null : badgeEl.querySelector('.rpi-badge-head');
                // The container, not the bar: a bar already stretched by a one-row guess would confirm that guess.
                const box = badgeEl.parentElement ? badgeEl.parentElement.clientWidth : badgeEl.clientWidth;
                const full = box - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - (logo ? logo.offsetWidth + 16 : 0) - 8;
                const want = opts.badge_width && opts.badge_width !== 'auto' ? parseInt(opts.badge_width, 10) : 320;
                const oneRow = full - (head ? head.offsetWidth : others.reduce((w, el) => w + el.offsetWidth + 16, 0)) - 20;
                width = want <= oneRow ? want : (oneRow >= 140 ? oneRow : Math.max(120, Math.min(full, want)));
                feed.style.flex = '0 0 ' + width + 'px';
            }
            // Mobile browsers fire resize while the address bar hides on scroll; the same width keeps the running order.
            if (!force && width === lastWidth) return;
            lastWidth = width;
            items = this.items(biz, opts, s => ctx.measureText(s).width <= width - 2);
            const shown = text(span.innerHTML);
            i = items.findIndex(h => text(h) === shown);
            if (i < 0 && items.length) { i = 0; span.innerHTML = items[0]; }
        };
        layout();

        // A web font that is still loading gives the first measure the fallback font's widths.
        if (document.fonts) document.fonts.ready.then(() => { if (badgeEl.isConnected) layout(true); });
        let frame = 0;
        const onResize = () => {
            if (!badgeEl.isConnected) return window.removeEventListener('resize', onResize);
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => layout());
        };
        window.addEventListener('resize', onResize);

        const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduced) return;

        const interval = Math.max(2, parseInt(opts.badge_interval, 10) || 6) * 1000;
        let timer = null, hover = false;

        // A relayout can shrink the list below two or grow it from there, so the check runs on every tick.
        const show = () => {
            if (items.length < 2) return;
            span.classList.add('rpi-badge-out');
            setTimeout(() => {
                i = (i + 1) % items.length;
                span.innerHTML = items[i];
                span.style.transition = 'none';
                span.classList.remove('rpi-badge-out');
                requestAnimationFrame(() => { span.style.transition = ''; });
            }, 400);
        };
        const tick = () => {
            timer = setTimeout(() => {
                // A badge redrawn or removed by its host leaves the chain here.
                if (!badgeEl.isConnected) return;
                if (!hover && !document.hidden && badgeEl.style.display !== 'none') show();
                tick();
            }, interval);
        };
        badgeEl.addEventListener('mouseenter', () => { hover = true; });
        badgeEl.addEventListener('mouseleave', () => { hover = false; });
        tick();
        badgeEl.rpiLiveStop = () => clearTimeout(timer);
        badgeEl.addEventListener('focusin', badgeEl.rpiLiveStop);
    }
};
