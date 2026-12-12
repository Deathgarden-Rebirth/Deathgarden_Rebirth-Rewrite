import Chart from 'chart.js/auto';

const data = JSON.parse(document.getElementById('match-analytics-data').textContent);

const textColor = '#cbd5e1';
const gridColor = 'rgba(148, 163, 184, 0.15)';
const blue = '#60a5fa';
const red = '#f87171';
const amber = '#fbbf24';
const palette = ['#60a5fa', '#f87171', '#fbbf24', '#34d399', '#a78bfa', '#fb923c', '#f472b6', '#94a3b8'];

Chart.defaults.color = textColor;
Chart.defaults.borderColor = gridColor;
Chart.defaults.maintainAspectRatio = false;

const percentAxis = { min: 0, max: 100, ticks: { callback: (v) => `${v}%` } };
const percentTooltip = {
    callbacks: {
        label: (ctx) => {
            const value = ctx.parsed.x ?? ctx.parsed.y;
            const unit = ctx.dataset.unit ?? '';
            return `${ctx.dataset.label}: ${value === null ? '–' : value}${unit}`;
        },
    },
};

/** Draws a chart, or shows the "no data" note when there is nothing to draw. */
function draw(id, rows, config) {
    const canvas = document.getElementById(`chart-${id}`);
    if (!canvas) return;
    if (!rows || rows.length === 0) {
        canvas.nextElementSibling.classList.replace('hidden', 'flex');
        return;
    }
    new Chart(canvas, config);
}

draw('matches-per-day', data.matchesPerDay.labels, {
    data: {
        labels: data.matchesPerDay.labels,
        datasets: [
            { type: 'bar', label: 'Matches', data: data.matchesPerDay.matches, backgroundColor: blue, yAxisID: 'y' },
            {
                type: 'line', label: 'Hunter win rate', data: data.matchesPerDay.hunterWinRate, unit: '%',
                borderColor: red, backgroundColor: red, yAxisID: 'rate', cubicInterpolationMode: 'monotone', spanGaps: true, clip: false,
            },
        ],
    },
    options: {
        scales: { y: { beginAtZero: true }, rate: { ...percentAxis, position: 'right', grid: { drawOnChartArea: false } } },
        plugins: { tooltip: percentTooltip },
    },
});

/** Horizontal bars of a rate per name, with the number of games in the tooltip. */
function rateChart(id, rows, label, color) {
    draw(id, rows, {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.name),
            datasets: [{ label, data: rows.map((r) => r.winRate), backgroundColor: color, unit: '%', games: rows.map((r) => r.games) }],
        },
        options: {
            indexAxis: 'y',
            scales: { x: percentAxis },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${label}: ${ctx.parsed.x ?? '–'}% (${ctx.dataset.games[ctx.dataIndex]} games)`,
                    },
                },
            },
        },
    });
}

rateChart('hunters', data.hunters, 'Win rate', red);
rateChart('runners', data.runners, 'Escape rate', blue);

/** Pick rate and win rate side by side, for perks and powers. */
function loadoutChart(id, rows, winLabel) {
    draw(id, rows, {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.name),
            datasets: [
                { label: 'Pick rate', data: rows.map((r) => r.pickRate), backgroundColor: blue, unit: '%' },
                { label: winLabel, data: rows.map((r) => r.winRate), backgroundColor: amber, unit: '%' },
            ],
        },
        options: { indexAxis: 'y', scales: { x: percentAxis }, plugins: { tooltip: percentTooltip } },
    });
}

loadoutChart('hunter-perks', data.hunterPerks, 'Win rate');
loadoutChart('runner-perks', data.runnerPerks, 'Escape rate');
loadoutChart('hunter-powers', data.hunterPowers, 'Win rate');
loadoutChart('runner-powers', data.runnerPowers, 'Escape rate');

draw('weapons', data.weapons, {
    type: 'bar',
    data: {
        labels: data.weapons.map((w) => w.name),
        datasets: [
            { label: 'Hit rate', data: data.weapons.map((w) => w.hitRate), backgroundColor: blue, unit: '%' },
            { label: 'Headshots per hit', data: data.weapons.map((w) => w.headshotRate), backgroundColor: amber, unit: '%' },
        ],
    },
    options: {
        indexAxis: 'y',
        scales: { x: { min: 0, ticks: { callback: (v) => `${v}%` } } },
        plugins: { tooltip: percentTooltip },
    },
});

draw('vambrace', data.vambrace, {
    type: 'bar',
    data: {
        labels: data.vambrace.map((v) => v.name),
        datasets: [{
            label: 'Characters affected per bolt', data: data.vambrace.map((v) => v.hitRate), backgroundColor: blue, unit: '%',
        }],
    },
    options: {
        indexAxis: 'y',
        scales: { x: { min: 0, ticks: { callback: (v) => `${v}%` } } },
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const v = data.vambrace[ctx.dataIndex];
                        return `${v.hitRate ?? '–'}% (${v.effects} of ${v.bolts} bolts, ${v.boltsPerMatch} bolts per match)`;
                    },
                },
            },
        },
    },
});

draw('timeline', data.timeline.labels, {
    type: 'line',
    data: {
        labels: data.timeline.labels,
        datasets: [
            { label: 'Downs', data: data.timeline.downs, borderColor: red, backgroundColor: red },
            { label: 'Deaths', data: data.timeline.deaths, borderColor: amber, backgroundColor: amber },
            { label: 'Escaped chases', data: data.timeline.chaseEscapes, borderColor: blue, backgroundColor: blue },
        ].map((d) => ({ ...d, cubicInterpolationMode: 'monotone', pointRadius: 3 })),
    },
    options: {
        interaction: { mode: 'index', intersect: false },
        scales: { y: { beginAtZero: true, title: { display: true, text: 'Average per match' } } },
        plugins: {
            tooltip: { callbacks: { footer: () => `${data.timeline.matches} matches` } },
        },
    },
});

const minutes = (seconds) => (seconds > 0 ? `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}` : '–');

draw('match-averages', data.timeline.labels, {
    type: 'bar',
    data: {
        labels: ['Downs', 'Deaths', 'Escaped chases'],
        datasets: [{
            label: 'Average per match',
            data: [data.timeline.averages.downs, data.timeline.averages.deaths, data.timeline.averages.chaseEscapes],
            backgroundColor: [red, amber, blue],
        }],
    },
    options: {
        scales: { y: { beginAtZero: true } },
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { footer: () => `${data.timeline.matches} matches` } },
        },
    },
});

draw('maps', data.maps.filter((m) => m.games > 0), {
    type: 'bar',
    data: {
        labels: data.maps.map((m) => m.name),
        datasets: [
            { label: 'Share of matches', data: data.maps.map((m) => m.share ?? 0), backgroundColor: blue, unit: '%' },
            { label: 'Hunter win rate', data: data.maps.map((m) => m.winRate), backgroundColor: red, unit: '%' },
        ],
    },
    options: {
        indexAxis: 'y',
        scales: { x: percentAxis },
        plugins: {
            tooltip: {
                callbacks: {
                    label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.x ?? '–'}%`,
                    afterBody: (items) => {
                        const m = data.maps[items[0].dataIndex];
                        return `${m.games} matches, average length ${minutes(m.averageLength)}`;
                    },
                },
            },
        },
    },
});

draw('exit-reasons', data.exitReasons, {
    type: 'doughnut',
    data: {
        labels: data.exitReasons.map((r) => r.name),
        datasets: [{ data: data.exitReasons.map((r) => r.games), backgroundColor: palette, borderColor: '#1e293b' }],
    },
    options: { plugins: { legend: { position: 'right' } } },
});
