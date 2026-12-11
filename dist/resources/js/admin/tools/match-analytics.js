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
        labels: data.weapons.map((w) => `${w.name} (${w.faction === 'Hunter' ? 'Hunter' : 'Scavenger'})`),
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

draw('maps', data.maps, {
    data: {
        labels: data.maps.map((m) => m.name),
        datasets: [
            { type: 'bar', label: 'Matches', data: data.maps.map((m) => m.games), backgroundColor: blue, yAxisID: 'y' },
            {
                type: 'line', label: 'Hunter win rate', data: data.maps.map((m) => m.winRate), unit: '%',
                borderColor: red, backgroundColor: red, yAxisID: 'rate', showLine: false, pointRadius: 6, clip: false,
            },
        ],
    },
    options: {
        scales: { y: { beginAtZero: true }, rate: { ...percentAxis, position: 'right', grid: { drawOnChartArea: false } } },
        plugins: { tooltip: percentTooltip },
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

/* Heatmap: the points are binned into a grid, then each cell is drawn with a colour by its count. */
const heatmap = document.getElementById('heatmap');
const biomeSelect = document.getElementById('heatmap-biome');
const layerSelect = document.getElementById('heatmap-layer');
const info = document.getElementById('heatmap-info');

function heatColor(t) {
    // dark blue -> red -> yellow -> white
    const stops = [[15, 23, 42], [220, 38, 38], [250, 204, 21], [255, 255, 255]];
    const scaled = Math.min(t, 0.999) * (stops.length - 1);
    const i = Math.floor(scaled);
    const f = scaled - i;
    const c = stops[i].map((v, k) => Math.round(v + (stops[i + 1][k] - v) * f));
    return `rgb(${c[0]}, ${c[1]}, ${c[2]})`;
}

function drawHeatmap(points) {
    const ctx = heatmap.getContext('2d');
    const size = heatmap.width;
    ctx.fillStyle = '#020617';
    ctx.fillRect(0, 0, size, size);
    if (points.length === 0) {
        info.textContent = 'No events of this kind on this map yet.';
        return;
    }

    let minX = Infinity; let maxX = -Infinity; let minY = Infinity; let maxY = -Infinity;
    for (const [x, y] of points) {
        minX = Math.min(minX, x); maxX = Math.max(maxX, x);
        minY = Math.min(minY, y); maxY = Math.max(maxY, y);
    }
    // Square extent with a margin, so the map is not stretched
    const span = Math.max(maxX - minX, maxY - minY, 1) * 1.08;
    const cx = (minX + maxX) / 2;
    const cy = (minY + maxY) / 2;
    const cells = 64;
    const grid = new Array(cells * cells).fill(0);
    for (const [x, y] of points) {
        const gx = Math.min(cells - 1, Math.floor(((x - cx) / span + 0.5) * cells));
        const gy = Math.min(cells - 1, Math.floor(((y - cy) / span + 0.5) * cells));
        grid[gy * cells + gx]++;
    }
    const max = Math.max(...grid);
    const cell = size / cells;
    grid.forEach((count, index) => {
        if (count === 0) return;
        ctx.fillStyle = heatColor(Math.sqrt(count / max));
        ctx.fillRect((index % cells) * cell, Math.floor(index / cells) * cell, Math.ceil(cell), Math.ceil(cell));
    });
    info.textContent = `${points.length.toLocaleString()} events. Area shown: ${Math.round(span / 100)} m across.`;
}

async function loadHeatmap() {
    if (!biomeSelect.value) {
        drawHeatmap([]);
        return;
    }
    info.textContent = 'Loading…';
    const params = new URLSearchParams({ biome: biomeSelect.value, layer: layerSelect.value });
    try {
        const response = await fetch(`${heatmap.dataset.url}?${params}`, { headers: { Accept: 'application/json' } });
        const json = await response.json();
        drawHeatmap(json.points ?? []);
    } catch {
        info.textContent = 'The heatmap could not be loaded.';
    }
}

biomeSelect.addEventListener('change', loadHeatmap);
layerSelect.addEventListener('change', loadHeatmap);
loadHeatmap();
