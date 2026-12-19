/*!
 * drf.js — comportements communs des vues de l'outil de pilotage DRF (jQuery).
 * Chaque comportement est déclenché par un attribut data-* posé par les composants Blade :
 *   data-modal-valeurs   : remplit le formulaire d'une modale (création / modification)
 *   data-confirmation    : demande confirmation avant l'envoi d'un formulaire
 *   data-repeteur        : lignes dynamiques (produits, essences, acteurs…)
 *   data-depend-de       : liste déroulante filtrée par une autre (région → préfecture)
 *   data-somme           : total calculé à partir de champs
 *   .select2 / textarea.editeur-riche / [data-carte] / [data-mots-cles]
 */
(function ($) {
    'use strict';

    const DRF = window.DRF = window.DRF || {};
    const nombreFr = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 });

    /** Valeur d'une variable de la charte (public/css/drf-brand.css), pour les graphiques et cartes : DRF.charte('--drf-green') */
    DRF.charte = (nom) => getComputedStyle(document.documentElement).getPropertyValue(nom).trim();

    /* ------------------------------------------------------------------
     * En-tête : menus déroulants, menu « Plus », hamburger, thème, avatar
     * ------------------------------------------------------------------ */
    DRF.entete = function () {
        const $nav = $('#henv-nav-items');
        const mobile = () => window.innerWidth <= 768;

        $nav.on('mouseenter', '.hnenv-item', function () {
            if (mobile()) return;
            $(this).siblings('.open').removeClass('open');
            $(this).addClass('open').children('.hnenv-trigger').attr('aria-expanded', 'true');
        }).on('mouseleave', '.hnenv-item', function () {
            if (mobile()) return;
            $(this).removeClass('open').children('.hnenv-trigger').attr('aria-expanded', 'false');
        }).on('click', '.hnenv-item > .hnenv-trigger[href="#"]', function (e) {
            e.preventDefault();
            if (!mobile()) return;
            const $item = $(this).parent();
            const ouvert = $item.hasClass('open');
            $item.siblings('.open').removeClass('open');
            $item.toggleClass('open', !ouvert);
        });

        // Sous-sous-menus (groupes) : volet latéral au survol sur bureau, dépliés au clic sur mobile
        $nav.on('mouseenter', '.hnenv-groupe', function () {
            if (mobile()) return;
            $(this).removeClass('vers-gauche').addClass('ouvert').children('.hnenv-groupe-titre').attr('aria-expanded', 'true');
            // Volet ouvert vers la gauche s'il sortirait de l'écran (pas de défilement horizontal)
            const volet = $(this).children('.hnenv-sous-drop')[0];
            if (volet && volet.getBoundingClientRect().right > document.documentElement.clientWidth) $(this).addClass('vers-gauche');
        }).on('mouseleave', '.hnenv-groupe', function () {
            if (mobile()) return;
            $(this).removeClass('ouvert').children('.hnenv-groupe-titre').attr('aria-expanded', 'false');
        }).on('click', '.hnenv-groupe-titre', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const $groupe = $(this).parent();
            const ouvert = ! $groupe.hasClass('ouvert');
            $groupe.siblings('.hnenv-groupe').removeClass('ouvert');
            $groupe.toggleClass('ouvert', ouvert);
            $(this).attr('aria-expanded', ouvert ? 'true' : 'false');
        });

        // Menus qui ne tiennent pas sur la ligne : regroupés dans « Plus »
        const reconstruirePlus = function () {
            $nav.children('.hnenv-more').remove();
            const $items = $nav.children('.hnenv-item').show();
            if (mobile()) return;
            const disponible = $('.henv-nav').innerWidth() - 110;
            let total = 0;
            const $caches = $items.filter(function () {
                total += $(this).outerWidth();
                return total > disponible;
            }).hide();
            if (!$caches.length) return;

            const $drop = $('<div class="hnenv-drop" role="menu"></div>');
            $caches.each(function () {
                const $declencheur = $(this).children('.hnenv-trigger');
                $('<div class="hnenv-more-title"></div>').html($declencheur.children('i:not(.caret)').prop('outerHTML') + ' ' + $.trim($declencheur.text())).appendTo($drop);
                const $sous = $(this).find('a.hnenv-drop-item');
                if ($sous.length) {
                    $sous.clone().appendTo($drop);
                } else {
                    $('<a class="hnenv-drop-item"></a>').attr('href', $declencheur.attr('href')).text($.trim($declencheur.text())).appendTo($drop);
                }
            });
            $('<div class="hnenv-item hnenv-more"><a href="#" class="hnenv-trigger"><i class="fas fa-ellipsis-h"></i>&nbsp;Plus&nbsp;<i class="fas fa-chevron-down caret"></i></a></div>')
                .append($drop).appendTo($nav);
        };
        let minuterie;
        $(window).on('resize', () => { clearTimeout(minuterie); minuterie = setTimeout(reconstruirePlus, 200); });
        reconstruirePlus();

        $('#henv-hamburger').on('click', function () {
            const ouvert = $('#henv-main-nav').toggleClass('mobile-open').hasClass('mobile-open');
            $(this).toggleClass('open', ouvert).attr('aria-expanded', ouvert);
        });

        // Avatar : survol = ouverture temporaire ; clic = épinglé
        const $avatar = $('#henv-avatar-wrap');
        let epingle = false;
        $avatar.on('mouseenter', () => $avatar.addClass('open'))
            .on('mouseleave', () => { if (!epingle) $avatar.removeClass('open'); });
        $('#henv-avatar-btn').on('click', function (e) {
            e.stopPropagation();
            epingle = !epingle;
            $avatar.toggleClass('open', epingle);
        });
        $(document).on('click', (e) => { if (!$avatar.is(e.target) && !$avatar.has(e.target).length) { epingle = false; $avatar.removeClass('open'); } });

        // Thème clair / sombre
        const appliquerTheme = (sombre) => {
            document.documentElement.setAttribute('data-theme', sombre ? 'dark' : 'light');
            $('#envThemeIcon').attr('class', sombre ? 'fas fa-sun' : 'fas fa-moon');
            try { localStorage.setItem('env-theme', sombre ? 'dark' : 'light'); } catch (_) { /* stockage indisponible */ }
        };
        try { if (localStorage.getItem('env-theme')) appliquerTheme(localStorage.getItem('env-theme') === 'dark'); } catch (_) { /* idem */ }
        $('#envThemeToggle').on('click', () => appliquerTheme(document.documentElement.getAttribute('data-theme') !== 'dark'));
    };

    /* ------------------------------------------------------------------
     * Notifications : fermeture automatique, champ invalide signalé
     * ------------------------------------------------------------------ */
    DRF.toast = function (message, type, titre) {
        const $zone = $('.env-toasts');
        const $t = $('<div class="alert alert-dismissible fade show shadow env-toast" role="alert"></div>')
            .addClass('alert-' + (type || 'info'))
            .append($('<strong class="d-block"></strong>').text(titre || ''))
            .append(document.createTextNode(message))
            .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>')
            .hide().appendTo($zone).fadeIn(200);
        if (type !== 'danger') setTimeout(() => $t.fadeOut(400, () => $t.remove()), 6000);
        return $t;
    };

    DRF.notifications = function () {
        $('[data-auto-fermeture]').each(function () {
            const $t = $(this);
            setTimeout(() => $t.fadeOut(400, () => $t.remove()), parseInt($t.data('auto-fermeture'), 10));
        });

        let dernier = 0;
        document.addEventListener('invalid', function (e) {
            if (Date.now() - dernier < 800) return;
            dernier = Date.now();
            const champ = e.target;
            const libelle = (champ.id && $('label[for="' + champ.id + '"]').text()) || champ.getAttribute('aria-label') || champ.name || 'Un champ';
            $('.env-toasts [data-flash="validation-navigateur"]').remove();
            DRF.toast(libelle.replace(/\*/g, '').trim() + ' : ' + champ.validationMessage, 'danger', 'Enregistrement impossible').attr('data-flash', 'validation-navigateur');
            // Champ dans un onglet ou une section repliée : on l'affiche
            const $volet = $(champ).closest('.tab-pane:not(.active)');
            if ($volet.length) bootstrap.Tab.getOrCreateInstance($('[data-bs-target="#' + $volet.attr('id') + '"]')[0]).show();
            champ.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }, true);
    };

    /* ------------------------------------------------------------------
     * Modales de saisie : un seul formulaire pour la création et la modification.
     * Bouton déclencheur : data-bs-target="#id" data-action="url" data-methode="PUT"
     *                      data-titre="…" data-modal-valeurs='{"champ":"valeur"}'
     * ------------------------------------------------------------------ */
    DRF.modales = function () {
        $(document).on('show.bs.modal', '.modal[data-modal-formulaire]', function (e) {
            const $modal = $(this);
            const $form = $modal.find('form').first();
            const $bouton = $(e.relatedTarget || []);
            if (!$form.length || !$bouton.length) return;

            $form[0].reset();
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('select.select2').val(null).trigger('change');
            $form.attr('action', $bouton.data('action') || $modal.data('action-defaut'));
            $form.find('input[name="_action"]').val($form.attr('action'));
            $form.find('input[name="_method"]').val($bouton.data('methode') || 'POST');
            $modal.find('.modal-title .texte').text($bouton.data('titre') || $modal.data('titre-defaut'));

            const valeurs = $bouton.data('modal-valeurs') || {};
            $.each(valeurs, function (nom, valeur) {
                const $champs = $form.find('[name="' + nom + '"], [name="' + nom + '[]"]');
                if ($champs.is(':checkbox')) {
                    $champs.prop('checked', valeur === true || valeur === 1 || valeur === '1');
                } else if ($champs.is(':radio')) {
                    $champs.filter('[value="' + valeur + '"]').prop('checked', true);
                } else {
                    $champs.val(valeur).trigger('change');
                }
            });
        });

        // Formulaire refusé par le serveur : la modale se rouvre avec les valeurs saisies
        const $aRouvrir = $('.modal[data-rouvrir="1"]');
        if ($aRouvrir.length) bootstrap.Modal.getOrCreateInstance($aRouvrir[0]).show();
    };

    /* ------------------------------------------------------------------
     * Confirmation avant envoi (désactivation, annulation…)
     * ------------------------------------------------------------------ */
    DRF.confirmations = function () {
        $(document).on('submit', 'form[data-confirmation]', function (e) {
            if (!window.confirm($(this).data('confirmation'))) e.preventDefault();
        });
        // Double envoi évité : le bouton est désactivé le temps de la requête
        $(document).on('submit', 'form:not([data-sans-verrou])', function (e) {
            if (e.isDefaultPrevented()) return;
            const $boutons = $(this).find('button[type="submit"], button:not([type])');
            setTimeout(() => $boutons.prop('disabled', true).addClass('disabled'), 0);
            setTimeout(() => $boutons.prop('disabled', false).removeClass('disabled'), 8000);
        });
    };

    /* ------------------------------------------------------------------
     * Listes déroulantes enrichies (recherche) et dépendantes
     * ------------------------------------------------------------------ */
    DRF.selects = function (contexte) {
        $(contexte || document).find('select.select2').each(function () {
            const $s = $(this);
            if ($s.hasClass('select2-hidden-accessible')) return;
            const $modal = $s.closest('.modal');
            $s.select2({
                width: '100%',
                language: { noResults: () => 'Aucun résultat', searching: () => 'Recherche…' },
                placeholder: $s.data('placeholder') || '— Choisir —',
                allowClear: !$s.prop('required'),
                dropdownParent: $modal.length ? $modal : $(document.body),
                tags: $s.data('tags') === true || $s.data('tags') === 1,
            });
        });

        // <select data-depend-de="#region"> : options avec data-parent="id"
        $(contexte || document).find('select[data-depend-de]').each(function () {
            const $enfant = $(this);
            const $parent = $($enfant.data('depend-de'));
            const $options = $enfant.find('option[data-parent]').clone();
            const filtrer = function () {
                const parent = $parent.val();
                const actuel = $enfant.val();
                $enfant.find('option[data-parent]').remove();
                $options.filter(function () { return !parent || String($(this).data('parent')) === String(parent); })
                    .clone().appendTo($enfant);
                $enfant.val($enfant.find('option[value="' + actuel + '"]').length ? actuel : '').trigger('change.select2');
            };
            $parent.on('change', filtrer);
            filtrer();
        });
    };

    /* ------------------------------------------------------------------
     * Lignes répétables : <div data-repeteur="produits"> contenant un <template> et des
     * boutons [data-ajouter-ligne] / [data-retirer-ligne]. Le marqueur __INDEX__ est renuméroté.
     * ------------------------------------------------------------------ */
    DRF.repeteurs = function () {
        const renumeroter = function ($rep) {
            $rep.find('[data-ligne]').each(function (i) {
                $(this).find('[name]').each(function () {
                    this.name = this.name.replace(/\[\d+\]/, '[' + i + ']');
                });
                $(this).find('[data-numero-ligne]').text(i + 1);
            });
            $rep.find('[data-retirer-ligne]').prop('disabled', $rep.find('[data-ligne]').length <= ($rep.data('minimum') || 0));
            $rep.trigger('repeteur:change');
        };

        $(document).on('click', '[data-ajouter-ligne]', function () {
            const $rep = $(this).closest('[data-repeteur]');
            const modele = $rep.children('template')[0].innerHTML;
            const index = $rep.find('[data-ligne]').length;
            const $ligne = $(modele.replace(/__INDEX__/g, index)).hide();
            $rep.find('[data-lignes]').append($ligne);
            $ligne.slideDown(150);
            DRF.selects($ligne);
            renumeroter($rep);
            $ligne.find('input, select').filter(':visible').first().trigger('focus');
        });

        $(document).on('click', '[data-retirer-ligne]', function () {
            const $rep = $(this).closest('[data-repeteur]');
            $(this).closest('[data-ligne]').slideUp(150, function () {
                $(this).remove();
                renumeroter($rep);
            });
        });

        $('[data-repeteur]').each(function () { renumeroter($(this)); });
    };

    /* ------------------------------------------------------------------
     * Totaux calculés : <span data-somme="input[name$='[quantite]']" data-dans="#form">
     * et contrôle de cohérence avec un champ cible (data-egal-a="#nombre_plants")
     * ------------------------------------------------------------------ */
    DRF.sommes = function () {
        const recalculer = function () {
            $('[data-somme]').each(function () {
                const $total = $(this);
                const $portee = $($total.data('dans') || document);
                let somme = 0;
                $portee.find($total.data('somme')).each(function () {
                    somme += parseFloat(String($(this).val()).replace(',', '.')) || 0;
                });
                $total.text(nombreFr.format(somme));
                const cible = $total.data('egal-a');
                if (cible) {
                    const attendu = parseFloat(String($(cible).val()).replace(',', '.')) || 0;
                    $total.toggleClass('text-danger fw-bold', Math.abs(attendu - somme) > 0.0005)
                        .toggleClass('text-success', Math.abs(attendu - somme) <= 0.0005);
                }
            });
        };
        $(document).on('input change repeteur:change', 'input, select, [data-repeteur]', recalculer);
        recalculer();
    };

    /* ------------------------------------------------------------------
     * Éditeur intégré (TinyMCE hébergé localement, correction orthographique du navigateur en français)
     * ------------------------------------------------------------------ */
    DRF.editeurs = function () {
        if (!$('textarea.editeur-riche').length || !window.tinymce) return;
        // Éditeurs « compacts » (sections d'un TDR) : hauteur ajustée au contenu
        const config = {
            base_url: $('meta[name="tinymce-base"]').attr('content'),
            suffix: '.min',
            language: 'fr_FR',
            language_url: $('meta[name="tinymce-base"]').attr('content') + '/fr_FR.js',
            height: 460,
            menubar: 'edit insert format table',
            plugins: 'lists table autolink link charmap searchreplace wordcount',
            toolbar: 'undo redo | blocks | bold italic underline | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | table | removeformat',
            browser_spellcheck: true,
            contextmenu: false,
            promotion: false,
            branding: false,
            content_style: 'body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; } table { border-collapse: collapse; } td, th { border: 1px solid #999; padding: 4px; }',
            setup: (ed) => ed.on('init', () => ed.getBody().setAttribute('lang', 'fr')),
        };
        window.tinymce.init($.extend({}, config, { selector: 'textarea.editeur-riche:not(.editeur-compact)' }));
        window.tinymce.init($.extend({}, config, { selector: 'textarea.editeur-riche.editeur-compact', height: undefined,
            plugins: config.plugins + ' autoresize', min_height: 200, max_height: 700, autoresize_bottom_margin: 10 }));
        // Le contenu de l'éditeur est recopié dans le textarea avant validation par le navigateur
        $(document).on('click', 'form button[type="submit"]', () => window.tinymce && window.tinymce.triggerSave());
    };

    /* ------------------------------------------------------------------
     * Mots-clés : saisie assistée sur le référentiel commun (select2 + création contrôlée, RG-16)
     * ------------------------------------------------------------------ */
    DRF.motsCles = function (contexte) {
        $(contexte || document).find('select[data-mots-cles]').each(function () {
            const $s = $(this);
            if ($s.hasClass('select2-hidden-accessible')) return;
            const $modal = $s.closest('.modal');
            $s.select2({
                width: '100%',
                tags: $s.data('creation') === 1,
                tokenSeparators: [','],
                dropdownParent: $modal.length ? $modal : $(document.body),
                placeholder: 'Mots-clés…',
                language: { noResults: () => 'Aucun mot-clé', inputTooShort: () => 'Saisir au moins 2 caractères' },
                minimumInputLength: 2,
                ajax: {
                    url: $s.data('mots-cles'),
                    delay: 250,
                    data: (p) => ({ q: p.term }),
                    processResults: (d) => ({ results: d.map((m) => ({ id: m.libelle, text: m.libelle })) }),
                },
            });
        });
        // Étiquettes libres (ex. institutions destinataires) : valeurs déjà utilisées proposées, saisie libre autorisée
        $(contexte || document).find('select[data-etiquettes]').each(function () {
            const $s = $(this);
            if ($s.hasClass('select2-hidden-accessible')) return;
            const $modal = $s.closest('.modal');
            $s.select2({ width: '100%', tags: true, tokenSeparators: [';'], placeholder: $s.data('placeholder') || '',
                dropdownParent: $modal.length ? $modal : $(document.body), language: { noResults: () => 'Saisissez une valeur' } });
        });
    };

    /* ------------------------------------------------------------------
     * Cartes des sites d'intervention (Leaflet chargé par la vue)
     * <div data-carte='[{"lat":..,"lng":..,"titre":"..","couleur":".."}]'>
     * ------------------------------------------------------------------ */
    DRF.cartes = function () {
        if (!window.L) return;
        $('[data-carte]').each(function () {
            const points = $(this).data('carte') || [];
            const carte = window.L.map(this).setView([8.6, 1.0], 7);
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 18 }).addTo(carte);
            const groupe = [];
            points.forEach((p) => {
                const m = window.L.circleMarker([p.lat, p.lng], { radius: 7, color: p.couleur || DRF.charte('--drf-green'), fillOpacity: 0.7 }).addTo(carte);
                if (p.titre) m.bindPopup($('<div>').text(p.titre).html());
                groupe.push([p.lat, p.lng]);
            });
            if (groupe.length) carte.fitBounds(groupe, { padding: [20, 20], maxZoom: 11 });
        });
    };

    /* ------------------------------------------------------------------
     * Divers : onglet mémorisé par l'ancre, filtres envoyés au changement, apparition douce
     * ------------------------------------------------------------------ */
    DRF.divers = function () {
        // Bouton « Max » : reporte le montant disponible dans le champ ciblé
        $(document).on('click', '[data-remplir-valeur]', function () {
            $($(this).data('cible')).val($(this).data('remplir-valeur')).trigger('input').trigger('change');
        });
        // Lignes de tableau cliquables : ouvrent la fiche (sauf clic sur un lien, un bouton ou un formulaire)
        $(document).on('click', 'tr[data-href]', function (e) {
            if ($(e.target).closest('a, button, form, input, select, label').length) return;
            window.location.href = $(this).data('href');
        });

        const ancre = window.location.hash;
        if (ancre) {
            const $onglet = $('[data-bs-toggle="tab"][data-bs-target="' + ancre + '"]');
            if ($onglet.length) bootstrap.Tab.getOrCreateInstance($onglet[0]).show();
            const $modal = $(ancre + '.modal');
            if ($modal.length) bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        }
        $(document).on('shown.bs.tab', '[data-bs-toggle="tab"]', function () {
            history.replaceState(null, '', $(this).data('bs-target'));
        });
        $(document).on('change', 'form[data-filtres-auto] select, form[data-filtres-auto] input[type="date"]', function () {
            $(this).closest('form').trigger('submit');
        });
        $('.drf-anime').fadeIn(250);
        $('[data-bs-toggle="tooltip"]').each(function () { bootstrap.Tooltip.getOrCreateInstance(this); });

        // Affiche / masque une section selon une valeur : data-afficher-si="#type=1"
        $('[data-afficher-si]').each(function () {
            const $bloc = $(this);
            const [selecteur, valeur] = String($bloc.data('afficher-si')).split('=');
            const maj = () => {
                const $c = $(selecteur);
                const v = $c.is(':radio') ? $c.filter(':checked').val() : $c.val();
                const visible = String(valeur).split('|').includes(String(v));
                visible ? $bloc.slideDown(150) : $bloc.slideUp(150);
                $bloc.find('input, select, textarea').prop('disabled', !visible);
            };
            $(document).on('change', selecteur, maj);
            maj();
        });
    };

    /* ------------------------------------------------------------------
     * Tableaux (lot 2 §1) : libellé de la colonne recopié sur chaque cellule (affichage en cartes sous 768 px)
     * ------------------------------------------------------------------ */
    DRF.tableaux = function (contexte) {
        $(contexte || document).find('table.table-drf').each(function () {
            const libelles = $(this).find('> thead > tr:first > th').map(function () { return $(this).text().trim(); }).get();
            $(this).find('> tbody > tr').each(function () {
                $(this).children('td').each(function (i) {
                    if (!this.hasAttribute('data-label')) this.setAttribute('data-label', libelles[i] || '');
                });
            });
        });
    };

    $(function () {
        DRF.tableaux();
        DRF.entete();
        DRF.notifications();
        DRF.modales();
        DRF.confirmations();
        DRF.selects();
        DRF.repeteurs();
        DRF.sommes();
        DRF.editeurs();
        DRF.motsCles();
        DRF.cartes();
        DRF.divers();
    });
})(jQuery);
