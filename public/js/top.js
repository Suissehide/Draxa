/**
*   scroll top
*/

(function () {
    // Back to Top - by CodyHouse.co
    var backTop = document.getElementsByClassName('js-cd-top')[0],
        // browser window scroll (in pixels) after which the "back to top" link is shown
        offset = 300,
        //browser window scroll (in pixels) after which the "back to top" link opacity is reduced
        scrollDuration = 700
    scrolling = false;
    if (backTop) {
        //update back to top visibility on scrolling
        window.addEventListener("scroll", function (event) {
            if (!scrolling) {
                scrolling = true;
                (!window.requestAnimationFrame) ? setTimeout(checkBackToTop, 250) : window.requestAnimationFrame(checkBackToTop);
            }
        });
        //smooth scroll to top
        backTop.addEventListener('click', function (event) {
            event.preventDefault();
            (!window.requestAnimationFrame) ? window.scrollTo(0, 0) : scrollTop(scrollDuration);
        });
    }

    function checkBackToTop() {
        var windowTop = window.scrollY || document.documentElement.scrollTop;
        (windowTop > offset) ? addClass(backTop, 'cd-top--show') : removeClass(backTop, 'cd-top--show');
        scrolling = false;
    }

    function scrollTop(duration) {
        var start = window.scrollY || document.documentElement.scrollTop,
            currentTime = null;

        var animateScroll = function (timestamp) {
            if (!currentTime) currentTime = timestamp;
            var progress = timestamp - currentTime;
            var val = Math.max(Math.easeInOutQuad(progress, start, -start, duration), 0);
            window.scrollTo(0, val);
            if (progress < duration) {
                window.requestAnimationFrame(animateScroll);
            }
        };

        window.requestAnimationFrame(animateScroll);
    }

    Math.easeInOutQuad = function (t, b, c, d) {
        t /= d / 2;
        if (t < 1) return c / 2 * t * t + b;
        t--;
        return -c / 2 * (t * (t - 2) - 1) + b;
    };

    //class manipulations - needed if classList is not supported
    function hasClass(el, className) {
        if (el.classList) return el.classList.contains(className);
        else return !!el.className.match(new RegExp('(\\s|^)' + className + '(\\s|$)'));
    }
    function addClass(el, className) {
        var classList = className.split(' ');
        if (el.classList) el.classList.add(classList[0]);
        else if (!hasClass(el, classList[0])) el.className += " " + classList[0];
        if (classList.length > 1) addClass(el, classList.slice(1).join(' '));
    }
    function removeClass() {
        var classList = Array.from(arguments);
        el = classList[0]
        if (el.classList) el.classList.remove(classList[1]);
        else if (hasClass(el, classList[1])) {
            var reg = new RegExp('(\\s|^)' + classList[1] + '(\\s|$)');
            el.className = el.className.replace(reg, ' ');
        }
        if (classList.length > 2) removeClass(el, classList.slice(2).join(' '));
    }
})();

/*
* Nav Top
*/
window.onscroll = function () { navTop() };

function navTop() {
    var header = document.getElementById("navMenu");
    if (!header)
        return;
    var sticky = header.offsetTop;
    if (window.pageYOffset > sticky) {
        header.classList.add("sticky");
        $('.title').css("visibility", "hidden");
        $('.nav-container').css("display", "none");
    } else {
        header.classList.remove("sticky");
        $('.title').css("visibility", "visible");
        $('.nav-container').css("display", "flex");
    }
}

/*
 * Toasts (succès / erreur / info / avertissement) : composant partagé par toutes les pages.
 * toast({type, message, title?, duration?, action?: {label, onClick}, id?})
 *  - succès et infos s'effacent seuls (pause au survol ou au focus) ; erreurs et avertissements restent ;
 *  - un même message répété n'empile pas de nouveau toast : un compteur ×2, ×3… s'affiche ;
 *  - id : un seul toast par id (ex. bannière « session expirée »).
 * showAlert / errorAlert / successAlert restent disponibles (mêmes signatures qu'avant).
 */
var Toast = (function () {
    var ICONS = {
        success: 'M20 6 9 17l-5-5',
        danger: 'M12 8v5M12 16.5h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
        warning: 'M12 9v4M12 17h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
        info: 'M12 11v5M12 7.5h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'
    };
    var TITLES = { success: null, danger: null, warning: null, info: null };
    var DURATION = { success: 4000, info: 5000 };
    var MAX = 4;
    var stack = null;

    function region() {
        if (!stack) {
            stack = document.getElementById('toasts');
            if (!stack) {
                stack = document.createElement('div');
                stack.id = 'toasts';
                stack.className = 'toasts';
                document.body.appendChild(stack);
            }
            stack.setAttribute('aria-live', 'polite');
        }
        return stack;
    }

    function svg(d) {
        return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>';
    }

    function close(el) {
        if (!el || el.classList.contains('is-leaving')) return;
        clearTimeout(el._timer);
        el.classList.add('is-leaving');
        el.addEventListener('transitionend', function () { el.remove(); }, { once: true });
        setTimeout(function () { el.remove(); }, 400);
    }

    function arm(el) {
        var duration = el._duration;
        if (!duration) return;
        var bar = el.querySelector('.toast__progress');
        el._remaining = duration;
        function start() {
            el._started = Date.now();
            el._timer = setTimeout(function () { close(el); }, el._remaining);
            if (bar) {
                bar.style.transition = 'none';
                bar.style.transform = 'scaleX(' + (el._remaining / duration) + ')';
                void bar.offsetWidth;
                bar.style.transition = 'transform ' + el._remaining + 'ms linear';
                bar.style.transform = 'scaleX(0)';
            }
        }
        function pause() {
            clearTimeout(el._timer);
            el._remaining = Math.max(800, el._remaining - (Date.now() - el._started));
            if (bar) {
                var scale = getComputedStyle(bar).transform;
                bar.style.transition = 'none';
                bar.style.transform = scale === 'none' ? '' : scale;
            }
        }
        el.addEventListener('mouseenter', pause);
        el.addEventListener('mouseleave', start);
        el.addEventListener('focusin', pause);
        el.addEventListener('focusout', function (e) { if (!el.contains(e.relatedTarget)) start(); });
        start();
    }

    function show(opts) {
        if (typeof opts === 'string') opts = { message: opts };
        var type = ICONS[opts.type] ? opts.type : 'info';
        var message = opts.message == null ? '' : String(opts.message);
        var title = opts.title !== undefined ? opts.title : TITLES[type];
        var duration = opts.duration !== undefined ? opts.duration : (DURATION[type] || 0);
        var root = region();
        var key = opts.id || (type + '|' + (title || '') + '|' + message);

        // Déjà affiché : on le remet en avant au lieu d'empiler.
        var existing = null;
        for (var i = 0; i < root.children.length; i++) {
            if (root.children[i]._key === key && !root.children[i].classList.contains('is-leaving')) existing = root.children[i];
        }
        if (existing) {
            if (!opts.id) {
                existing._count = (existing._count || 1) + 1;
                var count = existing.querySelector('.toast__count');
                count.textContent = '×' + existing._count;
                count.hidden = false;
            }
            existing.classList.remove('is-bump');
            void existing.offsetWidth;
            existing.classList.add('is-bump');
            if (existing._duration) { clearTimeout(existing._timer); arm(existing); }
            return existing;
        }

        var el = document.createElement('div');
        el.className = 'toast toast--' + type;
        el.setAttribute('role', type === 'danger' || type === 'warning' ? 'alert' : 'status');
        el._key = key;
        el._duration = duration;
        el.innerHTML =
            '<span class="toast__icon">' + svg(ICONS[type]) + '</span>' +
            '<div class="toast__body">' +
                (title ? '<p class="toast__title"></p>' : '') +
                '<p class="toast__message"></p>' +
                '<div class="toast__actions" hidden></div>' +
            '</div>' +
            '<span class="toast__count" hidden></span>' +
            '<button type="button" class="toast__close" aria-label="Fermer la notification">' + svg('M6 6l12 12M18 6 6 18') + '</button>' +
            (duration ? '<span class="toast__progress" aria-hidden="true"></span>' : '');
        if (title) el.querySelector('.toast__title').textContent = title;
        el.querySelector('.toast__message').textContent = message;
        if (opts.action) {
            var actions = el.querySelector('.toast__actions');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'toast__action';
            btn.textContent = opts.action.label;
            btn.addEventListener('click', function () { opts.action.onClick(); if (opts.action.close !== false) close(el); });
            actions.appendChild(btn);
            actions.hidden = false;
        }
        el.querySelector('.toast__close').addEventListener('click', function () { close(el); });

        root.appendChild(el);
        // Au-delà de MAX, on retire d'abord les plus anciens qui s'effacent d'eux-mêmes.
        var alive = Array.prototype.filter.call(root.children, function (t) { return !t.classList.contains('is-leaving'); });
        for (var j = 0; alive.length > MAX && j < alive.length; j++) {
            if (alive[j] !== el && alive[j]._duration) { close(alive[j]); alive.splice(j, 1); j--; }
        }
        requestAnimationFrame(function () { el.classList.add('is-visible'); });
        arm(el);
        return el;
    }

    // Échap ferme la notification la plus récente quand le focus est dans la pile.
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && stack && stack.contains(document.activeElement)) {
            close(document.activeElement.closest('.toast'));
        }
    });

    return { show: show, close: close };
})();

function toast(opts) { return Toast.show(opts); }

function showAlert(type, message) {
    return Toast.show({ type: type, message: message });
}

function errorAlert(message) {
    return Toast.show({ type: 'danger', message: message || 'L\'action n\'a pas pu être effectuée. Rechargez la page et réessayez.' });
}

function successAlert(message) {
    return Toast.show({ type: 'success', message: message });
}

// Toast à afficher après un rechargement de page (ex. semaine ajoutée puis page rechargée).
function toastAfterReload(type, message) {
    try { sessionStorage.setItem('pendingToast', JSON.stringify({ type: type, message: message })); } catch (e) { /* stockage indisponible */ }
}
(function () {
    try {
        var pending = sessionStorage.getItem('pendingToast');
        if (pending) {
            sessionStorage.removeItem('pendingToast');
            Toast.show(JSON.parse(pending));
        }
    } catch (e) { /* stockage indisponible */ }
})();

// Messages flash du serveur (après une redirection) : rendus dans base.html.twig.
// Une page peut aussi en ajouter : <script type="application/json" class="js-toast-data">[{type, message}]</script>
document.querySelectorAll('script.js-toast-data').forEach(function (data) {
    try {
        JSON.parse(data.textContent).forEach(function (f) {
            Toast.show({ type: f.type === 'error' ? 'danger' : f.type, message: f.message, title: f.title });
        });
    } catch (e) { /* message mal formé : ignoré */ }
});

/*
 * Modale de confirmation commune (markup dans layout.html.twig) : jamais de confirm() natif.
 * confirmAction({message, onConfirm, title?, confirmLabel?})
 */
function confirmAction(options) {
    var modal = $('#confirmModal');
    modal.find('.js-confirm-title').text(options.title || 'Suppression');
    modal.find('.js-confirm-message').text(options.message);
    modal.find('.js-confirm-label').text(options.confirmLabel || 'Supprimer');
    modal.find('.js-confirm-ok').off('click').one('click', function () {
        modal.modal('hide');
        options.onConfirm();
    });
    modal.one('shown.bs.modal', function () {
        modal.find('.js-confirm-cancel').trigger('focus');
    });
    modal.modal('show');
}

// Empêche le double envoi d'un formulaire classique (ex. patient créé deux fois sur un double clic).
// Les formulaires gérés en AJAX (preventDefault) ne sont pas concernés ; on ne désactive pas le bouton
// pour que son nom reste envoyé (isClicked côté Symfony).
$(document).on('submit', 'form', function (e) {
    if (e.isDefaultPrevented()) {
        return;
    }
    if ($(this).data('submitting')) {
        e.preventDefault();
        return;
    }
    const form = $(this).data('submitting', true);
    // Réautorisé après quelques secondes : téléchargement (export CSV) ou retour arrière du navigateur
    setTimeout(function () {
        form.removeData('submitting');
    }, 3000);
});

function escapeHtml(s) { return s == null ? '' : String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
// bootgrid renders unformatted string cells as raw HTML: escape them globally
if (window.jQuery && jQuery.fn.bootgrid) jQuery.fn.bootgrid.Constructor.defaults.converters.string.to = escapeHtml;
// Jeton CSRF envoyé avec chaque appel AJAX jQuery (vérifié par App\EventSubscriber\AjaxCsrfSubscriber)
$.ajaxSetup({ headers: { 'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content') } });

/*
 * Calendriers : jours à mettre en évidence ou à bloquer, précalculés au lieu d'être
 * recalculés pour chaque case (le calendrier appelle beforeShowDay ~42 fois par mois affiché).
 * ponytail: mémo de 500 ms (le temps d'un affichage) car les listes changent au fil des actions ;
 * passer à une invalidation explicite si ça devient gênant.
 */
var calendarDayCache = [];

function calendarDayKey(date) {
    var d = date.getDate(), m = date.getMonth() + 1;
    return (d < 10 ? '0' : '') + d + '/' + (m < 10 ? '0' : '') + m + '/' + date.getFullYear();
}

function calendarDays(list, kind, build) {
    var now = Date.now();
    for (var i = 0; i < calendarDayCache.length; i++) {
        var c = calendarDayCache[i];
        if (c.list === list && c.kind === kind) {
            if (now - c.time < 500 && c.length === list.length) {
                return c.days;
            }
            calendarDayCache.splice(i, 1);
            break;
        }
    }
    var days = build(list);
    calendarDayCache.push({list: list, kind: kind, length: list.length, time: now, days: days});
    return days;
}

// Jour avec au moins un créneau ayant encore des places ({date: 'jj/mm/aaaa', place, rendezVous}).
function isFreeSlotDay(list, date) {
    if (!list || !list.length) {
        return false;
    }
    return calendarDays(list, 'free', function (l) {
        var days = {};
        for (var i = 0; i < l.length; i++) {
            if (l[i].place - l[i].rendezVous > 0) {
                days[l[i].date] = true;
            }
        }
        return days;
    })[calendarDayKey(date)] === true;
}

// Jour couvert par une semaine existante (7 jours à partir de sa date de début 'jj/mm/aaaa').
function isInExistingWeek(list, date) {
    if (!list || !list.length) {
        return false;
    }
    return calendarDays(list, 'week', function (l) {
        var days = {};
        for (var i = 0; i < l.length; i++) {
            var p = String(l[i].date).split('/');
            for (var j = 0; j < 7; j++) {
                days[calendarDayKey(new Date(+p[2], +p[1] - 1, +p[0] + j))] = true;
            }
        }
        return days;
    })[calendarDayKey(date)] === true;
}

/*
 * Appel AJAX refusé parce que la session a expiré (401) ou que la page date d'avant une mise à jour
 * ou d'une ancienne session (403, jeton CSRF) : sans ce message, les listes restent vides sans explication.
 */
function showReloadBanner(message) {
    Toast.show({
        id: 'reload',
        type: 'warning',
        title: 'Page à recharger',
        message: message,
        action: { label: 'Recharger la page', onClick: function () { window.location.reload(); }, close: false }
    });
}

$(document).ajaxError(function (event, xhr, settings) {
    if (xhr.statusText === 'abort') {
        return;
    }
    if (xhr.status === 401) {
        showReloadBanner('Votre session a expiré. Rechargez la page pour vous reconnecter.');
    } else if (xhr.status === 403) {
        showReloadBanner('Action refusée : la page est restée ouverte trop longtemps ou date d\'avant une mise à jour. Rechargez la page pour continuer.');
    } else if (!settings.error) {
        // Appel sans gestion d'erreur propre : sans ce message, l'échec passerait inaperçu.
        errorAlert('L\'action n\'a pas été enregistrée (erreur serveur). Rechargez la page et réessayez ; si le problème persiste, contactez l\'assistance.');
    }
});
