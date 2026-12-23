async function initStatsPage() {
    await loadParticipantsDropdown();
    await loadStats();
}

let allParticipants = [];

async function loadParticipantsDropdown() {
    try {
        const response = await fetch('/api/participants.php');
        const json = await response.json();
        if (json.ok && Array.isArray(json.participants)) {
            allParticipants = json.participants.filter(p => p.deleted !== 'Y');
        }
    } catch (e) {
        console.error('Error al cargar participantes:', e);
    }
}

function renderParticipantDropdown(query = '') {
    const dropdown = document.getElementById('participantDropdown');
    const input = document.getElementById('filterParticipantName');
    if (!dropdown || !input) return;

    dropdown.innerHTML = '';
    
    if (query.trim() === '') {
        dropdown.style.display = 'none';
        return;
    }

    const lowerQuery = query.toLowerCase();
    const filtered = allParticipants.filter(p => 
        p.name.toLowerCase().includes(lowerQuery) || 
        String(p.dni).toLowerCase().includes(lowerQuery)
    );

    if (filtered.length === 0) {
        dropdown.innerHTML = '<div style="padding: 0.6rem 0.75rem; color: var(--text-muted); font-size: 0.85rem;">No se encontraron resultados</div>';
    } else {
        filtered.forEach(p => {
            const div = document.createElement('div');
            div.style.padding = '0.6rem 0.75rem';
            div.style.cursor = 'pointer';
            div.style.fontSize = '0.85rem';
            div.style.borderBottom = '1px solid rgba(255,255,255,0.05)';
            div.innerHTML = `<b style="color: white;">${escapeHtml(p.name)}</b> <span style="color: var(--text-muted); font-size: 0.75rem; margin-left: 0.5rem;">DNI: ${escapeHtml(p.dni)}</span>`;
            
            div.onmouseover = () => div.style.background = 'rgba(59, 130, 246, 0.2)';
            div.onmouseout = () => div.style.background = 'transparent';
            
            div.onclick = () => {
                input.value = p.name;
                document.getElementById('filterParticipantId').value = p.id;
                dropdown.style.display = 'none';
                applyStatsFilters();
            };
            dropdown.appendChild(div);
        });
    }
    dropdown.style.display = 'block';
}

document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('filterParticipantName');
    if (input) {
        input.addEventListener('input', (e) => {
            document.getElementById('filterParticipantId').value = '';
            renderParticipantDropdown(e.target.value);
            if (e.target.value === '') {
                applyStatsFilters();
            }
        });

        input.addEventListener('focus', (e) => {
            if (e.target.value.trim() !== '') {
                renderParticipantDropdown(e.target.value);
            }
        });
    }

    document.addEventListener('click', (e) => {
        const input = document.getElementById('filterParticipantName');
        const dropdown = document.getElementById('participantDropdown');
        if (input && dropdown && !e.target.closest('#filterParticipantName') && !e.target.closest('#participantDropdown')) {
            dropdown.style.display = 'none';
        }
    });
});

async function loadStats() {
    const container = document.getElementById('stats-container');
    const participantId = document.getElementById('filterParticipantId')?.value || '';
    const fromDate = document.getElementById('filterFrom')?.value || '';
    const toDate = document.getElementById('filterTo')?.value || '';
    const deletedFilter = document.getElementById('filterDeleted')?.value || 'N';

    const params = new URLSearchParams();
    if (participantId) params.append('participant_id', participantId);
    if (fromDate) params.append('from', fromDate);
    if (toDate) params.append('to', toDate);
    if (deletedFilter) params.append('deleted', deletedFilter);

    const queryString = params.toString() ? `?${params.toString()}` : '';

    try {
        const response = await fetch(`/api/stats${queryString}`);
        if (response.redirected && response.url.includes('login')) {
            window.location.href = '/login';
            return;
        }

        const json = await response.json();
        if (!json.ok) {
            showToast(json.error || 'Error al cargar las estadísticas.', 'error', 5000);
            return;
        }

        renderDashboard(json);
    } catch (err) {
        console.error(err);
        showToast('No se pudo conectar con el servidor.', 'error', 5000);
    }
}

function applyStatsFilters() {
    loadStats();
}

function clearFilters() {
    const participantName = document.getElementById('filterParticipantName');
    const participantId = document.getElementById('filterParticipantId');
    const fromInput = document.getElementById('filterFrom');
    const toInput = document.getElementById('filterTo');
    const deletedSelect = document.getElementById('filterDeleted');

    if (participantName) participantName.value = '';
    if (participantId) participantId.value = '';
    if (fromInput) fromInput.value = '';
    if (toInput) toInput.value = '';
    if (deletedSelect) deletedSelect.value = 'N';

    loadStats();
}

const RISK_LEVELS = [
    { key: 'muy_bajo', label: 'Muy bajo', color: '#34d399' },
    { key: 'bajo', label: 'Bajo', color: '#34d399' },
    { key: 'medio', label: 'Medio', color: '#facc15' },
    { key: 'alto', label: 'Alto', color: '#f87171' },
];

// Precisión en tres niveles: verde desde 80 %, ámbar entre 60 y 80 %, rojo debajo de 60 %
function precisionBadgeClass(pct) {
    if (pct >= 80) return 'badge-active';
    if (pct >= 60) return 'badge-warning';
    return 'badge-blocked';
}

function sectionBox(title, body, extra = '') {
    return `
        <div class="stats-box">
            <div class="stats-box-head">
                <h3>${title}</h3>
                ${extra}
            </div>
            ${body}
        </div>`;
}

function renderRiskSummary(risk) {
    if (!risk || !risk.drivers_scored) {
        return sectionBox('Resultado del programa', '<p class="stats-empty">Todavía no hay sesiones con scoring para este filtro.</p>');
    }
    const max = Math.max(...RISK_LEVELS.map(l => risk.levels[l.key] || 0), 1);
    const rows = RISK_LEVELS.map(l => {
        const n = risk.levels[l.key] || 0;
        const pct = Math.round((n / risk.drivers_scored) * 100);
        return `
            <div class="risk-row" title="${l.label}: ${n} conductor(es), ${pct}%">
                <span class="risk-label"><span class="risk-dot" style="background: ${l.color};"></span>${l.label}</span>
                <span class="risk-track"><span class="risk-fill" style="width: ${(n / max) * 100}%; background: ${l.color};"></span></span>
                <span class="risk-value"><b>${n}</b> (${pct}%)</span>
            </div>`;
    }).join('');
    const avg = risk.avg_score_pct !== null ? `${formatNumberAR(risk.avg_score_pct, 1)}%` : '-';
    const body = `
        <div class="risk-grid">
            <div>
                <div class="kpi-label">Scoring promedio</div>
                <div class="stats-big" style="color: var(--primary);">${avg}</div>
                <div class="stats-sub">del máximo, en ${risk.sessions_scored} sesión(es) con scoring</div>
            </div>
            <div>
                <div class="kpi-label" style="margin-bottom: 0.5rem;">Nivel de riesgo actual</div>
                ${rows}
                <div class="stats-sub" style="margin-top: 0.5rem;">${risk.drivers_scored} conductor(es), según su último scoring</div>
            </div>
        </div>`;
    return sectionBox('Resultado del programa', body);
}

function monthLabel(ym) {
    const [y, m] = ym.split('-');
    const names = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return `${names[parseInt(m, 10) - 1]} ${y.slice(2)}`;
}

// Gráfico de una sola serie por mes: barras (cantidades) o línea (tiempos)
function monthlyChart(points, valueOf, kind, color, formatValue) {
    const w = 460, h = 180, padL = 8, padR = 8, padT = 22, padB = 26;
    const vals = points.map(valueOf);
    const max = Math.max(...vals, 0) || 1;
    const n = points.length;
    const step = (w - padL - padR) / n;
    const y = v => padT + (1 - v / max) * (h - padT - padB);
    const xC = i => padL + step * i + step / 2;
    const base = h - padB;
    let marks = '';
    if (kind === 'bar') {
        const bw = Math.min(28, step * 0.6);
        marks = points.map((p, i) => {
            const top = y(vals[i]);
            const hh = Math.max(base - top, 1);
            const r = Math.min(4, hh / 2, bw / 2);
            const x0 = xC(i) - bw / 2;
            return `<g><title>${monthLabel(p.month)}: ${formatValue(vals[i])}</title>
                <path d="M${x0},${base} V${top + r} Q${x0},${top} ${x0 + r},${top} H${x0 + bw - r} Q${x0 + bw},${top} ${x0 + bw},${top + r} V${base} Z" fill="${color}"/>
                <rect x="${xC(i) - step / 2}" y="${padT}" width="${step}" height="${base - padT}" fill="transparent"/></g>`;
        }).join('');
    } else {
        const path = points.map((p, i) => `${i ? 'L' : 'M'}${xC(i).toFixed(1)},${y(vals[i]).toFixed(1)}`).join(' ');
        marks = `<path d="${path}" fill="none" stroke="${color}" stroke-width="2" stroke-linejoin="round"/>` +
            points.map((p, i) => `<g><title>${monthLabel(p.month)}: ${formatValue(vals[i])}</title>
                <circle cx="${xC(i).toFixed(1)}" cy="${y(vals[i]).toFixed(1)}" r="4" fill="${color}" stroke="var(--card-bg)" stroke-width="2"/>
                <rect x="${xC(i) - step / 2}" y="${padT}" width="${step}" height="${base - padT}" fill="transparent"/></g>`).join('');
    }
    // Etiqueta solo en el último valor y en el máximo, para no llenar de números
    const iMax = vals.indexOf(Math.max(...vals));
    const labelIdx = [...new Set([n - 1, iMax])];
    const labels = labelIdx.map(i => `<text x="${xC(i).toFixed(1)}" y="${(y(vals[i]) - 7).toFixed(1)}" text-anchor="middle" font-size="11" fill="#cbd5e1">${formatValue(vals[i])}</text>`).join('');
    const every = Math.ceil(n / 6);
    const xLabels = points.map((p, i) => (i % every === 0 || i === n - 1)
        ? `<text x="${xC(i).toFixed(1)}" y="${h - 8}" text-anchor="middle" font-size="11" fill="#94a3b8">${monthLabel(p.month)}</text>` : '').join('');
    return `<svg viewBox="0 0 ${w} ${h}" width="100%" role="img" style="display: block;">
        <line x1="${padL}" y1="${base}" x2="${w - padR}" y2="${base}" stroke="rgba(255,255,255,0.15)" stroke-width="1"/>
        ${marks}${labels}${xLabels}</svg>`;
}

function renderMonthly(monthly) {
    if (!monthly || monthly.length < 2) {
        return sectionBox('Evolución por mes', '<p class="stats-empty">Hace falta al menos dos meses con sesiones para ver la evolución.</p>');
    }
    const body = `
        <div class="monthly-grid">
            <div>
                <div class="kpi-label">Sesiones por mes</div>
                ${monthlyChart(monthly, p => p.sessions, 'bar', 'var(--accent)', v => String(v))}
            </div>
            <div>
                <div class="kpi-label">Reacción promedio por mes (s)</div>
                ${monthlyChart(monthly, p => p.avg_reaction_ms / 1000, 'line', 'var(--primary)', v => `${formatNumberAR(v, 2)} s`)}
            </div>
        </div>`;
    return sectionBox('Evolución por mes', body, `<span class="stats-sub">Últimos ${monthly.length} meses con datos</span>`);
}

function renderDashboard(data) {
    const container = document.getElementById('stats-container');
    const k = data.kpis;
    const t = data.thresholds || { fast_threshold_ms: 300, slow_threshold_ms: 450, max_timeout_ms: 8000 };
    const ranges = data.speed_ranges;
    const totalSpeed = (ranges.fast + ranges.normal + ranges.slow) || 1;
    const fastPct = Math.round((ranges.fast / totalSpeed) * 100);
    const normalPct = Math.round((ranges.normal / totalSpeed) * 100);
    const slowPct = ranges.slow ? 100 - fastPct - normalPct : 0;
    const hasFilters = Boolean(data.filters?.participant_id || data.filters?.from || data.filters?.to || (data.filters?.deleted && data.filters.deleted !== 'N'));
    const fast = formatNumberAR(t.fast_threshold_ms / 1000, 2);
    const slow = formatNumberAR(t.slow_threshold_ms / 1000, 2);

    const html = `
        ${hasFilters ? `
            <div class="stats-filter-note">
                Mostrando estadísticas filtradas (eventos: <b>${escapeHtml(({N: 'vigentes', Y: 'solo borrados', ALL: 'todos'})[data.filters.deleted || 'N'] || data.filters.deleted)}</b>). <a href="#" onclick="clearFilters(); return false;">Limpiar filtros</a>
            </div>
        ` : ''}

        <div class="stats-kpis">
            <div class="kpi-card">
                <div class="kpi-label">Total de sesiones</div>
                <div class="stats-big" style="color: var(--accent);">${k.total_sessions}</div>
                <div class="stats-sub">${k.total_participants} conductor(es) evaluado(s)</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Precisión global</div>
                <div class="stats-big" style="color: var(--primary);">${formatNumberAR(k.accuracy_rate, 1)}%</div>
                <div class="stats-sub">${k.total_events} eventos evaluados</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Reacción promedio</div>
                <div class="stats-big nowrap">${k.avg_reaction_ms ? `${formatNumberAR(k.avg_reaction_ms / 1000, 2)} <span class="stats-unit">s</span>` : '-'}</div>
                <div class="stats-sub nowrap">Récord: <b style="color: var(--primary);">${secondsOrDash(k.min_reaction_ms)}</b></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Uso de embrague por sesión</div>
                <div class="stats-big nowrap">${formatNumberAR(k.avg_clutch_count, 1)} <span class="stats-unit">acciones</span></div>
                <div class="stats-sub nowrap">Tiempo medio: <b>${formatNumberAR(k.avg_clutch_time_s, 2)} s</b></div>
            </div>
        </div>

        ${renderRiskSummary(data.risk)}

        ${sectionBox('Distribución de velocidad de reacción', `
            <div class="speed-bar">
                <div style="width: ${fastPct}%; background: #34d399;" title="Rápido (<${fast} s): ${ranges.fast}"></div>
                <div style="width: ${normalPct}%; background: var(--accent);" title="Normal (${fast}-${slow} s): ${ranges.normal}"></div>
                <div style="width: ${slowPct}%; background: #f87171;" title="Lento (>${slow} s): ${ranges.slow}"></div>
            </div>
            <div class="speed-legend">
                <span><i style="background: #34d399;"></i>Rápido (&lt;${fast} s): <b>${ranges.fast}</b> (${fastPct}%)</span>
                <span><i style="background: var(--accent);"></i>Normal (${fast} - ${slow} s): <b>${ranges.normal}</b> (${normalPct}%)</span>
                <span><i style="background: #f87171;"></i>Lento (&gt;${slow} s): <b>${ranges.slow}</b> (${slowPct}%)</span>
            </div>`, `<span class="stats-sub">${ranges.fast + ranges.normal + ranges.slow} eventos con tiempo medido</span>`)}

        ${renderMonthly(data.monthly)}

        <div class="stats-two-col">
            ${sectionBox('Ranking de conductores', `
                <p class="stats-sub" style="margin: -0.5rem 0 0.5rem;">Ordenado por tiempo promedio ajustado por precisión: los errores suman tiempo.</p>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Conductor</th>
                                <th>Pruebas</th>
                                <th>Promedio (s)</th>
                                <th>Mejor (s)</th>
                                <th>Precisión</th>
                            </tr>
                        </thead>
                        <tbody>${renderLeaderboard(data.driver_leaderboard)}</tbody>
                    </table>
                </div>`)}

            ${sectionBox('Desglose por tipo de estímulo', `
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Estímulo</th>
                                <th>Evaluaciones</th>
                                <th>Promedio (s)</th>
                                <th>Aciertos</th>
                            </tr>
                        </thead>
                        <tbody>${renderStimulusBreakdown(data.stimulus_breakdown)}</tbody>
                    </table>
                </div>`)}
        </div>
    `;

    container.innerHTML = html;
}

// Tiempo en segundos, o "-" si no hay ningún tiempo medido
function secondsOrDash(ms) {
    const value = parseFloat(ms) || 0;
    return value > 0 ? `${formatNumberAR(value / 1000, 2)} s` : '-';
}

function renderLeaderboard(drivers) {
    if (!drivers || !drivers.length) {
        return '<tr><td colspan="5" style="text-align: center; color: var(--text-muted);">Sin datos suficientes para este filtro</td></tr>';
    }

    return drivers.map((d, index) => {
        const avg = secondsOrDash(d.avg_reaction_ms);
        const best = secondsOrDash(d.best_reaction_ms);
        const accVal = parseFloat(d.accuracy_pct) || 0;
        const pos = index < 3 ? `<span class="rank-pos rank-top">${index + 1}</span>` : `<span class="rank-pos">${index + 1}</span>`;

        return `
            <tr>
                <td data-label="Conductor">${pos} ${escapeHtml(d.name)}</td>
                <td data-label="Pruebas">${d.sessions_count}</td>
                <td data-label="Promedio (s)"><b>${avg}</b></td>
                <td data-label="Mejor (s)">${best}</td>
                <td data-label="Precisión"><span class="badge ${precisionBadgeClass(accVal)}">${formatNumberAR(accVal, 1)}%</span></td>
            </tr>
        `;
    }).join('');
}

function renderStimulusBreakdown(list) {
    if (!list || !list.length) {
        return '<tr><td colspan="4" style="text-align: center; color: var(--text-muted);">Sin datos de estímulos para este filtro</td></tr>';
    }

    return list.map(s => {
        const count = parseInt(s.count) || 0;
        const aciertos = parseInt(s.aciertos) || 0;
        const pctVal = count > 0 ? (aciertos / count) * 100 : 0;
        const avg = secondsOrDash(s.avg_ms);

        return `
            <tr>
                <td data-label="Estímulo"><b>${escapeHtml(s.stimulus)}</b></td>
                <td data-label="Evaluaciones">${count}</td>
                <td data-label="Promedio (s)"><b>${avg}</b></td>
                <td data-label="Aciertos"><span class="badge ${precisionBadgeClass(pctVal)}">${aciertos}/${count} (${formatNumberAR(pctVal, 1)}%)</span></td>
            </tr>
        `;
    }).join('');
}

function escapeHtml(val) {
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

initStatsPage();
