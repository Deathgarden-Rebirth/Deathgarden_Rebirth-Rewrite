import Chart from 'chart.js/auto';

const data = JSON.parse(document.getElementById('match-analytics-data').textContent);

// The From / To fields only belong to the custom period
const periodSelect = document.getElementById('analytics-period');
periodSelect?.addEventListener('change', () => {
    document.querySelectorAll('[data-custom-range]').forEach((field) => {
        field.style.display = periodSelect.value === 'custom' ? '' : 'none';
    });
});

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

/** Pick rate and win rate per character, with the number of games in the tooltip. */
function rateChart(id, rows, label, color) {
    draw(id, rows, {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.name),
            datasets: [
                { label: 'Pick rate', data: rows.map((r) => r.pickRate), backgroundColor: palette[7], unit: '%' },
                { label, data: rows.map((r) => r.winRate), backgroundColor: color, unit: '%' },
            ],
        },
        options: {
            indexAxis: 'y',
            scales: { x: percentAxis },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.x ?? '–'}%`,
                        afterBody: (items) => `${rows[items[0].dataIndex].games} games`,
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

/** Share of matches and Hunter win rate per entry (maps, game modes), with every entry listed. */
function shareChart(id, rows) {
    draw(id, rows.filter((r) => r.games > 0), {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.name),
            datasets: [
                { label: 'Share of matches', data: rows.map((r) => r.share ?? 0), backgroundColor: blue, unit: '%' },
                { label: 'Hunter win rate', data: rows.map((r) => r.winRate), backgroundColor: red, unit: '%' },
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
                            const r = rows[items[0].dataIndex];
                            return `${r.games} matches, average length ${minutes(r.averageLength)}`;
                        },
                    },
                },
            },
        },
    });
}

shareChart('maps', data.maps);
shareChart('game-modes', data.gameModes);

draw('durations', data.durations, {
    type: 'bar',
    data: {
        labels: data.durations.map((d) => d.name),
        datasets: [
            { label: 'Average', data: data.durations.map((d) => +(d.average / 60).toFixed(2)), backgroundColor: blue },
            { label: 'Median', data: data.durations.map((d) => +(d.median / 60).toFixed(2)), backgroundColor: amber },
        ],
    },
    options: {
        scales: { y: { beginAtZero: true, title: { display: true, text: 'Minutes' } } },
        plugins: {
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const d = data.durations[ctx.dataIndex];
                        return `${ctx.dataset.label}: ${minutes(ctx.datasetIndex === 0 ? d.average : d.median)}`;
                    },
                    afterBody: (items) => {
                        const d = data.durations[items[0].dataIndex];
                        return `${d.games} matches, shortest ${minutes(d.shortest)}, longest ${minutes(d.longest)}`;
                    },
                },
            },
        },
    },
});

draw('disconnects', data.disconnects.labels, {
    data: {
        labels: data.disconnects.labels,
        datasets: [
            { type: 'bar', label: 'Players that left', data: data.disconnects.quits, backgroundColor: palette[7], yAxisID: 'y' },
            {
                type: 'line', label: 'Hunters that left', data: data.disconnects.hunterRate, unit: '%',
                borderColor: red, backgroundColor: red, yAxisID: 'rate', spanGaps: true, clip: false,
            },
            {
                type: 'line', label: 'Scavengers that left', data: data.disconnects.runnerRate, unit: '%',
                borderColor: blue, backgroundColor: blue, yAxisID: 'rate', spanGaps: true, clip: false,
            },
        ],
    },
    options: {
        scales: { y: { beginAtZero: true }, rate: { ...percentAxis, position: 'right', grid: { drawOnChartArea: false } } },
        plugins: { tooltip: percentTooltip },
    },
});

draw('blood', data.blood, {
    type: 'bar',
    data: {
        labels: data.blood.map((b) => b.name),
        datasets: [
            { label: 'Collected', data: data.blood.map((b) => b.collected), backgroundColor: red },
            { label: 'Delivered', data: data.blood.map((b) => b.delivered), backgroundColor: amber },
        ],
    },
    options: {
        indexAxis: 'y',
        scales: { x: { beginAtZero: true } },
        plugins: {
            tooltip: {
                callbacks: {
                    afterBody: (items) => {
                        const b = data.blood[items[0].dataIndex];
                        return `${b.deliveryRate ?? '–'}% delivered, ${b.players} Scavengers`;
                    },
                },
            },
        },
    },
});

const factionColor = (name) => (name === 'Hunter' ? red : blue);

draw('gains-xp', data.gains, {
    type: 'bar',
    data: {
        labels: data.gains.map((g) => g.name),
        datasets: [{ label: 'Experience without bonuses', data: data.gains.map((g) => g.experience), backgroundColor: data.gains.map((g) => factionColor(g.name)) }],
    },
    options: {
        scales: { y: { beginAtZero: true } },
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    afterBody: (items) => {
                        const g = data.gains[items[0].dataIndex];
                        return `Paid out with bonuses: ${g.paidExperience.toLocaleString()} (${g.players} players)`;
                    },
                },
            },
        },
    },
});

const currencies = [['Iron', 'iron', 'paidIron'], ['Blood Cells', 'bloodCells', 'paidBloodCells'], ['Ink', 'ink', 'paidInk']];
draw('gains-currency', data.gains, {
    type: 'bar',
    data: {
        labels: currencies.map((c) => c[0]),
        datasets: data.gains.map((g) => ({
            label: g.name, data: currencies.map((c) => g[c[1]]), backgroundColor: factionColor(g.name), paid: currencies.map((c) => g[c[2]]),
        })),
    },
    options: {
        scales: { y: { beginAtZero: true } },
        plugins: {
            tooltip: {
                callbacks: {
                    label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y.toLocaleString()} (paid out with bonuses: ${ctx.dataset.paid[ctx.dataIndex].toLocaleString()})`,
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
