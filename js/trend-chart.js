document.querySelectorAll('canvas[data-trend-chart]').forEach(canvas => {
    const labels = JSON.parse(canvas.dataset.labels);
    const values = JSON.parse(canvas.dataset.values);
    const ctx = canvas.getContext('2d');
    if (!ctx || !labels.length) return;

    const formatNumber = new Intl.NumberFormat('en-MY', {maximumFractionDigits: 2}).format;
    let formatRevenue = value => 'RM ' + formatNumber(value);
    document.addEventListener('myhome:currency', event => {
        formatRevenue = event.detail.format;
        drawChart();
    });

    function drawChart() {
        canvas.setAttribute('aria-label', canvas.dataset.trendChart + '. ' +
            labels.map((label, index) => label + ' ' + formatRevenue(values[index])).join(', '));

        const rect = canvas.getBoundingClientRect();
        const w = rect.width;
        const h = rect.height;
        if (w === 0 || h === 0) return;
        const dpr = window.devicePixelRatio || 1;

        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);

        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);

        const left = 55;
        const right = 15;
        const top = 35;
        const bottom = 42;

        const plotW = w - left - right;
        const plotH = h - top - bottom;

        const highest = Math.max(1, ...values);
        const step = Math.pow(10, Math.floor(Math.log10(highest)) - 1);
        const max = Math.ceil(highest / (step * 4)) * step * 4;

        ctx.font = '11px Arial';

        for (let i = 0; i <= 4; i++) {
            const y = top + (plotH * i / 4);
            const value = max * (4 - i) / 4;

            ctx.beginPath();
            ctx.moveTo(left, y);
            ctx.lineTo(w - right, y);
            ctx.strokeStyle = '#e5e9ef';
            ctx.lineWidth = 1;
            ctx.stroke();

            ctx.fillStyle = '#748096';
            ctx.textAlign = 'right';
            ctx.fillText(formatNumber(value), left - 9, y + 4, left - 12);
        }

        const slot = plotW / Math.max(labels.length, 1);
        const barW = Math.min(50, slot * .55);
        const points = [];

        values.forEach(function(value, i) {
            const x = left + slot * (i + .5);
            const barH = value / max * plotH;
            const y = top + plotH - barH;

            const gradient = ctx.createLinearGradient(
                0, y, 0, top + plotH
            );

            gradient.addColorStop(0, '#263853');
            gradient.addColorStop(1, '#dce2e9');

            ctx.fillStyle = gradient;
            ctx.fillRect(x - barW / 2, y, barW, barH);

            ctx.fillStyle = '#172641';
            ctx.font = 'bold 10px Arial';
            ctx.textAlign = 'center';
            ctx.fillText(
                formatRevenue(value),
                x,
                Math.max(12, y - 11),
                slot - 4
            );

            ctx.fillStyle = '#718098';
            ctx.font = '10px Arial';
            ctx.fillText(labels[i], x, h - 15, slot - 4);

            points.push({x:x, y:y});
        });

        ctx.beginPath();

        points.forEach(function(p, i) {
            if (i === 0) ctx.moveTo(p.x, p.y);
            else ctx.lineTo(p.x, p.y);
        });

        ctx.strokeStyle = '#172641';
        ctx.lineWidth = 2.5;
        ctx.stroke();

        points.forEach(function(p) {
            ctx.beginPath();
            ctx.arc(p.x, p.y, 4, 0, Math.PI * 2);
            ctx.fillStyle = '#fff';
            ctx.fill();
            ctx.strokeStyle = '#172641';
            ctx.lineWidth = 2;
            ctx.stroke();
        });
    }

    new ResizeObserver(drawChart).observe(canvas);
    drawChart();
});
