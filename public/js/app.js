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

    /**
     * Toutes les listes déroulantes passent en Select2 (recherche dans les options), sauf [data-natif] et celles des
     * fenêtres SweetAlert. Le libellé de l'option vide (« Tous », « — Choisir le type — ») sert d'invite.
     */
    // Iframes d'aperçu placées dans une modale (data-src) : chargées seulement quand la modale s'ouvre
    $(document).on('show.bs.modal', '.modal', function () {
        $(this).find('iframe[data-src]').each(function () {
            if (!this.getAttribute('src')) this.setAttribute('src', this.dataset.src);
        });
    });

    APP.select2 = function (contexte) {
        // <select data-recherche="url"> : options cherchées dans la base au fil de la saisie (réponse { results: [...] })
        $(contexte || document).find('select[data-recherche]').not('.select2-hidden-accessible').each(function () {
            const $s = $(this);
            $s.select2({
                width: '100%', allowClear: true, placeholder: $s.data('placeholder') || 'Tous', minimumInputLength: 0,
                dropdownParent: $(document.body),
                language: { noResults: () => 'Aucun résultat', searching: () => 'Recherche…', errorLoading: () => 'Recherche impossible' },
                ajax: { url: $s.data('recherche'), dataType: 'json', delay: 250, data: (p) => ({ q: p.term || '' }), cache: true },
            });
        });
        $(contexte || document).find('select.form-select, select.form-control').not('[data-natif], [data-recherche], .swal2-select, .select2-hidden-accessible, .dt-input').each(function () {
            const $s = $(this);
            const vide = $s.find('option[value=""]').first();
            if (!$s.attr('data-placeholder') && vide.length) $s.attr('data-placeholder', vide.text().trim());
            $s.addClass('select2');
        });
        DRF.selects(contexte);
    };

    /**
     * DataTables sur les tableaux de l'application (recherche instantanée et tri) :
     *  - liste paginée par le serveur (pagination Laravel sous le tableau) : recherche et tri dans la page affichée,
     *    les filtres au-dessus cherchent dans toute la base ;
     *  - autre tableau : recherche, tri et pagination de toutes ses lignes.
     * La colonne Actions n'est ni triée ni cherchée. Exclus : [data-sans-datatable] et les tableaux à cellules fusionnées.
     */
    APP.datatables = function (contexte) {
        if (!$.fn.DataTable) return;
        $(contexte || document).find('table.table-drf').not('[data-sans-datatable]').each(function () {
            const $t = $(this);
            if ($.fn.DataTable.isDataTable(this)) return;
            const colonnes = $t.find('> thead > tr:first > th').length;
            $t.find('> tbody > tr').filter((i, tr) => $(tr).find('td.drf-vide').length).remove();
            const lignes = $t.find('> tbody > tr');
            if (!colonnes || $t.find('> tbody td[colspan], > thead th[colspan]').length) return;
            if (lignes.filter((i, tr) => $(tr).children('td').length !== colonnes).length) return;
            const pagineServeur = $t.closest('.table-responsive').next().find('.pagination').length > 0 || $t.closest('[data-liste]').find('.pagination').length > 0;
            const actions = $t.hasClass('avec-actions') ? [{ targets: -1, orderable: false, searchable: false }] : [];
            $t.DataTable({
                language: { url: window.DRF_DATATABLES_LANGUE, search: pagineServeur ? 'Rechercher dans la page :' : 'Rechercher :' },
                paging: !pagineServeur && lignes.length > 25, pageLength: 25, lengthChange: !pagineServeur && lignes.length > 25,
                info: !pagineServeur && lignes.length > 25, searching: lignes.length > 1, order: [], autoWidth: false,
                columnDefs: actions,
            });
        });
    };

    APP.initialiser = function ($zone) {
        DRF.tableaux($zone);
        APP.datatables($zone);
        APP.select2($zone);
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

    /* Boutons d'action : data-action-url, data-methode, data-confirmer, data-motif (texte demandé ; data-champ : nom du champ envoyé, « motif » par défaut ; data-saisie : type de saisie, « textarea » par défaut) */
    $(document).on('click', '[data-action-url]', function (e) {
        e.preventDefault();
        const $b = $(this);
        const motif = $b.data('motif');
        const lancer = (valeur) => {
            $b.prop('disabled', true);
            $.ajax({ url: $b.data('action-url'), method: 'POST', data: { _method: $b.data('methode') || 'POST', [$b.data('champ') || 'motif']: valeur || '' } })
                .done((r) => {
                    if (r.data && r.data.redirect) { window.location.href = r.data.redirect; return; }
                    // Message à noter (mot de passe généré) : reste affiché jusqu'à fermeture
                    if (r.data && r.data.persistant) { Swal.fire({ text: r.message, icon: 'success', confirmButtonText: 'J’ai noté', allowOutsideClick: false }); return; }
                    DRF.toast(r.message, 'success');
                    if ($b.closest('[data-liste]').length) APP.recharger(); else setTimeout(() => window.location.reload(), 700);
                })
                .fail(APP.erreur)
                .always(() => $b.prop('disabled', false));
        };
        if (!motif && !$b.data('confirmer')) { lancer(); return; }
        Swal.fire({
            title: $b.data('confirmer') || motif,
            input: motif ? ($b.data('saisie') || 'textarea') : undefined,
            inputLabel: motif && $b.data('confirmer') ? motif : undefined,
            inputValidator: motif && !$b.data('motif-facultatif') ? (v) => (v && v.trim() ? undefined : 'Ce champ est obligatoire.') : undefined,
            showCancelButton: true, confirmButtonText: 'Confirmer', cancelButtonText: 'Annuler', confirmButtonColor: DRF.charte('--drf-green'),
        }).then((r) => { if (r.isConfirmed) lancer(motif ? r.value : ''); });
    });

    // Sur ordinateur, le survol ouvre déjà le sous-menu : le clic ne doit pas le refermer aussitôt
    $(document).on('mousedown', '.hnenv-groupe-titre', function () {
        const $groupe = $(this).parent();
        if (window.innerWidth <= 768) return;
        $(this).one('click', () => setTimeout(() => $groupe.addClass('ouvert').children('.hnenv-groupe-titre').attr('aria-expanded', 'true'), 0));
    });

    /**
     * Bandeau d'avancement de « Vérifier le Drive » : interroge l'état toutes les 5 secondes tant que la vérification
     * tourne ; à la fin, affiche le résultat et recharge la liste.
     */
    APP.verificationDrive = function () {
        const $b = $('[data-verification-drive]');
        if (!$b.length) return;
        const etapes = { en_attente: 'en attente de démarrage (moins d’une minute)', inventaire: 'recherche des fichiers dans le dossier DRF TRANSPORT', lecture: 'lecture des nouveaux fichiers', rangement: 'rangement des copies' };
        const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
        let suivi = null; let enCours = false;
        const afficher = (e) => {
            if (etapes[e.etat]) {
                let texte = '<strong>Vérification du Drive en cours</strong> : ' + etapes[e.etat];
                if (e.etat === 'lecture' && e.a_lire) texte += ' — ' + esc(e.lus || 0) + ' / ' + esc(e.a_lire) + ' fichier(s)';
                if (e.debut) texte += ' <span class="sous-texte">(lancée le ' + esc(e.debut) + ')</span>';
                $b.removeClass('d-none alert-success alert-danger').addClass('d-flex alert-info')
                    .html('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>' + texte + '. Vous pouvez continuer à travailler.</span>');
                enCours = true;
                return true;
            }
            if (enCours && e.etat === 'terminee') {
                $b.removeClass('d-none alert-info').addClass('d-flex alert-success')
                    .html('<i class="fas fa-circle-check"></i><span><strong>Vérification du Drive terminée</strong> : ' + esc(e.actes || 0) + ' nouvelle(s) autorisation(s) de transport.</span>');
                APP.recharger();
            } else if (enCours && e.etat === 'erreur') {
                $b.removeClass('d-none alert-info').addClass('d-flex alert-danger').html('<i class="fas fa-triangle-exclamation"></i><span><strong>La vérification du Drive a échoué</strong> : ' + esc(e.message) + '</span>');
            }
            enCours = false;
            return false;
        };
        const interroger = () => $.getJSON($b.data('verification-drive')).done((r) => {
            if (afficher(r.data || {})) { if (!suivi) suivi = setInterval(interroger, 5000); } else if (suivi) { clearInterval(suivi); suivi = null; }
        });
        interroger();
        $(document).on('click', '[data-verifier-drive]', () => setTimeout(interroger, 800));
    };

    $(function () {
        APP.dates();
        APP.select2();
        APP.datatables();
        APP.verificationDrive();
        // Listes à actualisation périodique (boîte de dépôt, suivi des lots)
        $('[data-liste][data-intervalle]').each(function () {
            const $l = $(this);
            setInterval(() => { if (!document.hidden && !$('.modal.show').length) APP.charger($l); }, parseInt($l.data('intervalle'), 10) * 1000);
        });
        $(document).on('click', '[data-actualiser]', () => APP.recharger());
        $(document).on('click', '[data-ajouter-ligne]', function () {
            const $rep = $(this).closest('[data-repeteur]');
            setTimeout(() => { APP.dates($rep); APP.select2($rep); }, 0);
        });
    });
})(jQuery);
