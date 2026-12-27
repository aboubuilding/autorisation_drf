/* Assistants de saisie en cinq étapes. */
(function ($) {
    'use strict';
    const A = window.ASSISTANT = {};
    let etape = 1;

    function aller(n, recap) {
        etape = Math.min(5, Math.max(1, n));
        $('.etape-panneau').removeClass('active').filter('[data-etape="' + etape + '"]').addClass('active');
        $('#etapes li').removeClass('courant fait').each(function (i) {
            $(this).toggleClass('fait', i + 1 < etape).toggleClass('courant', i + 1 === etape);
        });
        $('#precedent').prop('disabled', etape === 1);
        $('#suivant').toggle(etape < 5);
        boutons();
        if (etape === 5) recap();
    }

    function boutons() {
        $('.final').toggle(etape === 5);
    }

    function base(urlRecap) {
        const recap = () => {
            const donnees = new FormData($('#assistant')[0]);
            donnees.delete('_method');
            donnees.delete('suite');
            $('#recap').html('<p class="drf-vide">Calcul en cours…</p>');
            $.ajax({ url: urlRecap, method: 'POST', data: donnees, processData: false, contentType: false })
                .done((r) => $('#recap').html(r.data.html))
                .fail((xhr) => {
                    APP.erreur(xhr);
                    const erreurs = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    const $l = $('<ul class="alert alert-danger"></ul>');
                    Object.values(erreurs).flat().forEach((m) => $l.append($('<li></li>').text(m)));
                    $('#recap').empty().append($l);
                });
        };
        $('#suivant').on('click', () => aller(etape + 1, recap));
        $('#precedent').on('click', () => aller(etape - 1, recap));
        $('#etapes').on('click', '[data-aller]', function () { aller($(this).data('aller'), recap); });
        aller(1, recap);
    }

    A.transport = function (o) {
        const $source = $('#source');
        const $options = $source.find('option[data-parent]').clone();
        const $itineraires = $('#itineraire option[data-type]').clone();
        let initial = true;

        const total = () => {
            let t = 0;
            $('#lignes input').each(function () {
                const v = parseInt(this.value, 10) || 0;
                const restant = $(this).data('restant');
                t += v;
                $(this).toggleClass('is-invalid', v > restant || v < 0);
                $(this).closest('tr').find('.apres').text(restant - v).toggleClass('text-danger fw-bold', v > restant);
            });
            $('#total-saisi').text(t);
        };
        $('#lignes').on('input', 'input', total);

        const chargerSource = () => {
            const id = $source.val();
            const $q = $('#quittance');
            const choix = String(initial ? $q.data('choix') || '' : $q.val());
            $('#jauges').empty();
            $q.find('option:not(:first)').remove();
            const saisies = initial ? o.quantites : {};
            $('#lignes').empty();
            total();
            if (!id) return;
            $.get(o.urlSource.replace('__ID__', id), { transport: o.transport }).done((r) => {
                $('#jauges').html(r.data.jauges);
                DRF.tableaux('#jauges');
                r.data.quittances.forEach((x) => $q.append(new Option(x.libelle, x.id, false, String(x.id) === choix)));
                $q.trigger('change');
                r.data.lignes.forEach((l) => {
                    const $tr = $('<tr></tr>');
                    $tr.append($('<td></td>').text(l.produit), $('<td class="text-end"></td>').text(l.total),
                        $('<td class="text-end"></td>').text(l.deja), $('<td class="text-end"></td>').text(l.restant));
                    $('<input type="number" min="0" step="1" class="form-control">')
                        .attr({ name: 'quantites[' + l.id + ']', max: l.restant, 'aria-label': l.produit })
                        .data('restant', l.restant).val(saisies[l.id] || '').appendTo($('<td></td>').appendTo($tr));
                    $tr.append('<td class="text-end apres"></td>');
                    $('#lignes').append($tr);
                });
                total();
            }).fail(APP.erreur).always(() => { initial = false; });
        };

        const changerType = () => {
            const type = String($('#type').val());
            const actuel = $source.val();
            $source.find('option[data-parent]').remove();
            $options.filter((_, x) => !type || String($(x).data('parent')) === type).clone().appendTo($source);
            $source.val($source.find('option[value="' + actuel + '"]').length ? actuel : '');
            const vide = !!type && !$source.find('option[data-parent]').length;
            $('#sans-importation').toggleClass('d-none', !vide);
            const $lien = $('[data-lien-importation]');
            if ($lien.length) $lien.attr('href', $lien.attr('href').split('?')[0] + (type ? '?type=' + encodeURIComponent(type) : ''));
            const $o = $('#type option:selected');
            $('#bloc-references').toggle($o.data('references') === 1);
            if (!$('#prefecture').val() && $o.data('defaut')) $('#prefecture').val($o.data('defaut')).trigger('change');
            const choisi = $('#itineraire').val();
            $('#itineraire option[data-type]').remove();
            $itineraires.filter((_, x) => !type || !$(x).data('type') || String($(x).data('type')) === type).clone().appendTo('#itineraire');
            $('#itineraire').val(choisi);
            boutons();
        };

        $('#type').on('change', () => { changerType(); chargerSource(); });
        $source.on('change', function () {
            const t = $(this).find('option:selected').data('parent');
            if (t && !$('#type').val()) { $('#type').val(t); changerType(); }
            chargerSource();
        });
        $('#quittance').on('change', function () {
            $('#quittance-nouvelle').toggle(!this.value).find('input').prop('disabled', !!this.value);
        }).trigger('change');
        $('#itineraire').on('change', function () {
            const texte = $(this).find('option:selected').data('texte');
            if (texte) $('textarea[name="itineraire_texte"]').val(texte);
        });
        changerType();
        chargerSource();
        base(o.urlRecap);
    };

    A.coupe = function (o) {
        const changer = () => {
            const $o = $('#type option:selected');
            $('#bloc-origine').toggle($o.data('renouvellement') === 1);
            if (!$('#classement').val() && $o.data('classement')) $('#classement').val($o.data('classement')).trigger('change');
            $('.champ-type').each(function () {
                const visible = String($(this).data('type')) === String($('#type').val());
                $(this).toggle(visible).find('input').prop('disabled', !visible);
            });
            boutons();
        };
        $('#type').on('change', changer);
        $('#operateur-rapide form').on('ajax:succes', function (e, r) {
            $('#beneficiaire').append(new Option(r.data.libelle, r.data.id, true, true)).trigger('change');
            this.reset();
        });
        changer();
        base(o.urlRecap);
    };
})(jQuery);
