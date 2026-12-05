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
</script>