/* Graphiques ApexCharts : couleurs tirées de la charte. */
(function ($) {
    'use strict';
    const dessiner = () => {
        const couleurs = ['--drf-green', '--drf-leaf', '--drf-yellow', '--drf-red', '--drf-ink-soft'].map(DRF.charte);
        $('[data-graphique]').each(function () {
            if (this.dataset.dessine) return;
            const serie = $(this).data('serie') || [];
            this.dataset.dessine = '1';
            if (!serie.length) { $(this).html('<p class="drf-vide">Aucune donnée.</p>'); return; }
            const type = $(this).data('graphique');
            const commun = { colors: couleurs, chart: { height: 300, fontFamily: DRF.charte('--drf-font'), toolbar: { show: false } } };
            const options = type === 'anneau'
                ? { ...commun, chart: { ...commun.chart, type: 'donut' }, series: serie.map((x) => x[1]), labels: serie.map((x) => x[0]), legend: { position: 'bottom' } }
                : { ...commun, chart: { ...commun.chart, type: 'bar' }, plotOptions: { bar: { horizontal: type === 'barres' } },
                    series: [{ name: $(this).data('nom'), data: serie.map((x) => x[1]) }], xaxis: { categories: serie.map((x) => x[0]) }, dataLabels: { enabled: false } };
            new ApexCharts(this, options).render();
        });
    };
    $(dessiner);
    $(document).ajaxComplete(() => setTimeout(dessiner, 50));
})(jQuery);
