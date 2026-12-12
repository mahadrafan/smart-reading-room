</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    Chart.defaults.color = '#6f6657';
    Chart.defaults.borderColor = '#f1eadd';
    Chart.defaults.plugins.legend.labels.boxWidth = 12;
    const PAL = ['#c9a35c', '#e3cc9c', '#2f5d43', '#b9775a', '#8c8579', '#a8833f', '#efe0bd', '#c2b49a', '#6f6657'];
    function ds(label, data, i, extra) {
        return Object.assign({ label: label, data: data, backgroundColor: PAL[i % PAL.length], borderColor: PAL[i % PAL.length] }, extra || {});
    }

    function angkaDalamBatang(format, warnaDiDalam = () => '#2b2118') {
        return {
            id: 'angkaDalamBatang',
            afterDatasetsDraw(chart) {
                const { ctx } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';

                chart.getDatasetMeta(0).data.forEach((batang, i) => {
                    const nilai = chart.data.datasets[0].data[i];
                    const { x, y, base, width, height } = batang;
                    if (!nilai || !Number.isFinite(x) || !Number.isFinite(y)) return;

                    const angka = format.format(nilai);
                    const horizontal = chart.options.indexAxis === 'y';
                    const lebar = horizontal ? Math.abs(x - base) : width;
                    const tinggi = horizontal ? height : Math.abs(y - base);
                    const ukuran = Math.max(8, Math.min(13, Math.floor(tinggi) - 1));
                    ctx.font = `600 ${ukuran}px sans-serif`;
                    const cukupRuang = lebar >= ctx.measureText(angka).width + 6 && tinggi >= ukuran + 1;
                    const posisiX = horizontal ? (cukupRuang ? (x + base) / 2 : x + 18) : x;
                    const posisiY = horizontal ? y : (cukupRuang ? (y + base) / 2 : y - 8);
                    ctx.fillStyle = cukupRuang ? warnaDiDalam(i) : '#2b2118';
                    ctx.fillText(angka, posisiX, posisiY);
                });

                ctx.restore();
            }
        };
    }
</script>