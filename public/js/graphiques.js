/* Graphiques ApexCharts : couleurs tirées de la charte. */
(function ($) {
    'use strict';
    /* Deux familles empilées par jour ou par mois : couleurs validées, liseré de 2 px entre les segments. */
    const empile = (zone, d) => {
        const sombre = document.documentElement.getAttribute('data-theme') === 'dark';
        new ApexCharts(zone, {
            chart: { type: 'bar', stacked: true, height: 300, fontFamily: DRF.charte('--drf-font'), foreColor: DRF.charte('--drf-ink-soft'), toolbar: { show: false }, zoom: { enabled: false } },
            colors: [sombre ? '#1f9d6f' : '#00805a', '#c77700'],
            series: d.series,
            xaxis: { categories: d.categories, tickAmount: d.categories.length > 16 ? 12 : undefined, labels: { rotate: 0, hideOverlappingLabels: true } },
            yaxis: { forceNiceScale: true, labels: { formatter: (v) => Math.round(v).toLocaleString('fr-FR') } },
            plotOptions: { bar: { columnWidth: '60%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            stroke: { show: true, width: 2, colors: [DRF.charte('--drf-surface')] },
            grid: { borderColor: DRF.charte('--drf-border') },
            dataLabels: { enabled: false }, legend: { position: 'top', horizontalAlign: 'left' },
            tooltip: { shared: true, intersect: false, theme: sombre ? 'dark' : 'light' },
        }).render();
    };
    const dessiner = () => {
        const couleurs = ['--drf-green', '--drf-leaf', '--drf-yellow', '--drf-red', '--drf-ink-soft'].map(DRF.charte);
        $('[data-graphique]').each(function () {
            if (this.dataset.dessine) return;
            const serie = $(this).data('serie') || [];
            this.dataset.dessine = '1';
            const type = $(this).data('graphique');
            if (!(serie.series || serie).length) { $(this).html('<p class="drf-vide">Aucune donnée.</p>'); return; }
            if (type === 'empile') { empile(this, serie); return; }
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
