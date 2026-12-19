/* Comportements AJAX de l'application (complète drf.js, sans le modifier). */
(function ($) {
    'use strict';

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), Accept: 'application/json' } });

    const APP = window.APP = {};

    const messageErreur = (xhr) => (xhr.responseJSON && xhr.responseJSON.message) || 'Le serveur ne répond pas.';
    const tous = (xhr) => {
        const regles = xhr.responseJSON && xhr.responseJSON.errors && xhr.responseJSON.errors.regles;
        return regles ? regles.join(' • ') : messageErreur(xhr);
    };
    APP.erreur = (xhr) => DRF.toast(tous(xhr), 'danger', 'Opération impossible');

    /* Dates : saisie jj/mm/aaaa, envoi aaaa-mm-jj */
    const francais = {
        firstDayOfWeek: 1,
        weekdays: { shorthand: ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'], longhand: ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'] },
        months: {
            shorthand: ['janv', 'févr', 'mars', 'avr', 'mai', 'juin', 'juil', 'août', 'sept', 'oct', 'nov', 'déc'],
            longhand: ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        },
    };
    APP.dates = function (contexte) {
        if (!window.flatpickr) return;
        $(contexte || document).find('input[data-date]').each(function () {
            if (this._flatpickr) return;
            window.flatpickr(this, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, locale: francais });
        });
    };

    APP.initialiser = function ($zone) {
        DRF.tableaux($zone);
        DRF.selects($zone);
        APP.dates($zone);
    };

    /* Listes : pagination, tri et filtres rechargés en AJAX */
    APP.charger = function ($liste, url) {
        url = url || $liste.data('url') || window.location.href;
        $liste.data('url', url).addClass('chargement');
        $.get(url).done((r) => {
            $liste.html(r.data.html);
            APP.initialiser($liste);
        }).fail(APP.erreur).always(() => $liste.removeClass('chargement'));
    };
    APP.recharger = function () {
        $('[data-liste]').each(function () { APP.charger($(this)); });
    };

    $(document).on('click', '[data-liste] .pagination a, [data-liste] a[data-tri]', function (e) {
        e.preventDefault();
        const $l = $(this).closest('[data-liste]');
        APP.charger($l, this.href);
        history.replaceState(null, '', this.href);
    });
    let minuterie;
    const filtrer = ($form) => {
        const url = window.location.pathname + '?' + $form.serialize();
        history.replaceState(null, '', url);
        APP.charger($($form.data('filtres')), url);
        $form.find('[data-export]').each(function () {
            this.href = this.href.split('?')[0] + '?' + $form.serialize();
        });
    };
    $(document).on('submit', 'form[data-filtres]', function (e) { e.preventDefault(); filtrer($(this)); });
    $(document).on('change', 'form[data-filtres] select, form[data-filtres] input[data-date]', function () { filtrer($(this).closest('form')); });
    $(document).on('input', 'form[data-filtres] input[type="text"]:not([data-date]), form[data-filtres] input[type="search"]', function () {
        clearTimeout(minuterie);
        const $f = $(this).closest('form');
        minuterie = setTimeout(() => filtrer($f), 400);
    });

    /* Erreurs de validation affichées dans les champs */
    APP.afficherErreurs = function ($form, erreurs) {
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback[data-ajout]').remove();
        const restantes = [];
        $.each(erreurs || {}, function (cle, messages) {
            const nom = cle.replace(/\.(\w+)/g, '[$1]');
            let $c = $form.find('[name="' + nom + '"], [name="' + nom + '[]"]').filter(':not([type="hidden"])').first();
            if (!$c.length) $c = $form.find('[name="' + nom + '"]').first();
            if (!$c.length) { restantes.push(messages[0]); return; }
            $c.addClass('is-invalid');
            $('<div class="invalid-feedback d-block" data-ajout></div>').text(messages[0]).appendTo($c.closest('.mb-3, td, [data-ligne], div'));
        });
        const $premier = $form.find('.is-invalid').first();
        if ($premier.length) $premier[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
        return restantes;
    };

    APP.envoyer = function ($form, supplement, action) {
        const donnees = new FormData($form[0]);
        $.each(supplement || {}, (k, v) => donnees.set(k, v));
        const $boutons = $form.find('[type="submit"]').prop('disabled', true);
        return $.ajax({ url: action || $form.attr('action'), method: 'POST', data: donnees, processData: false, contentType: false })
            .done((r) => {
                APP.afficherErreurs($form, {});
                if (r.data && r.data.redirect) { window.location.href = r.data.redirect; return; }
                DRF.toast(r.message, 'success');
                const modale = $form.closest('.modal')[0];
                if (modale) bootstrap.Modal.getOrCreateInstance(modale).hide();
                if ($form.is('[data-reinitialiser]')) $form[0].reset();
                if ($form.is('[data-recharger-page]')) setTimeout(() => window.location.reload(), 700);
                else APP.recharger();
                $form.trigger('ajax:succes', [r]);
            })
            .fail((xhr) => {
                const erreurs = xhr.responseJSON && xhr.responseJSON.errors;
                const restantes = xhr.status === 422 && erreurs && !erreurs.regles ? APP.afficherErreurs($form, erreurs) : [];
                DRF.toast(restantes.length ? restantes.join(' • ') : tous(xhr), 'danger', 'Enregistrement impossible');
            })
            .always(() => $boutons.prop('disabled', false).removeClass('disabled'));
    };

    $(document).on('submit', 'form[data-ajax]', function (e) {
        e.preventDefault();
        if (window.tinymce) window.tinymce.triggerSave();
        const bouton = e.originalEvent && e.originalEvent.submitter;
        const $form = $(this);
        const supplement = bouton && bouton.name ? { [bouton.name]: bouton.value } : {};
        const action = bouton && bouton.getAttribute('formaction');
        const confirmer = (bouton && $(bouton).data('confirmer')) || $form.data('confirmer');
        if (!confirmer) { APP.envoyer($form, supplement, action); return; }
        Swal.fire({ text: confirmer, icon: 'question', showCancelButton: true, confirmButtonText: 'Confirmer', cancelButtonText: 'Annuler', confirmButtonColor: DRF.charte('--drf-green') })
            .then((r) => { if (r.isConfirmed) APP.envoyer($form, supplement, action); });
    });

    /* Boutons d'action : data-action-url, data-methode, data-confirmer, data-motif */
    $(document).on('click', '[data-action-url]', function (e) {
        e.preventDefault();
        const $b = $(this);
        const motif = $b.data('motif');
        const lancer = (valeur) => {
            $b.prop('disabled', true);
            $.ajax({ url: $b.data('action-url'), method: 'POST', data: { _method: $b.data('methode') || 'POST', motif: valeur || '' } })
                .done((r) => {
                    if (r.data && r.data.redirect) { window.location.href = r.data.redirect; return; }
                    DRF.toast(r.message, 'success');
                    if ($b.closest('[data-liste]').length) APP.recharger(); else setTimeout(() => window.location.reload(), 700);
                })
                .fail(APP.erreur)
                .always(() => $b.prop('disabled', false));
        };
        if (!motif && !$b.data('confirmer')) { lancer(); return; }
        Swal.fire({
            title: $b.data('confirmer') || motif,
            input: motif ? 'textarea' : undefined,
            inputLabel: motif && $b.data('confirmer') ? motif : undefined,
            inputValidator: motif && !$b.data('motif-facultatif') ? (v) => (v && v.trim() ? undefined : 'Ce champ est obligatoire.') : undefined,
            showCancelButton: true, confirmButtonText: 'Confirmer', cancelButtonText: 'Annuler', confirmButtonColor: DRF.charte('--drf-green'),
        }).then((r) => { if (r.isConfirmed) lancer(motif ? r.value : ''); });
    });

    $(function () {
        APP.dates();
        // Listes à actualisation périodique (boîte de dépôt, suivi des lots)
        $('[data-liste][data-intervalle]').each(function () {
            const $l = $(this);
            setInterval(() => { if (!document.hidden && !$('.modal.show').length) APP.charger($l); }, parseInt($l.data('intervalle'), 10) * 1000);
        });
        $(document).on('click', '[data-actualiser]', () => APP.recharger());
        $(document).on('click', '[data-ajouter-ligne]', function () {
            const $rep = $(this).closest('[data-repeteur]');
            setTimeout(() => APP.dates($rep), 0);
        });
    });
})(jQuery);
