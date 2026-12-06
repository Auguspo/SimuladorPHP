async function loadConductorSessions() {
    const status = document.getElementById('status');
    const container = document.getElementById('content');
    const params = new URLSearchParams(window.location.search);
    let participantId = params.get('id');

    if (!participantId) {
        const pathParts = window.location.pathname.split('/').filter(Boolean);
        participantId = pathParts[pathParts.length - 1] || null;
    }

    if (!participantId) {
        status.textContent = 'No se encontró el conductor.';
        container.innerHTML = '<div class="empty-state">Falta el identificador del conductor.</div>';
        return;
    }

    try {
        const response = await fetch(`/api/conductor_sessions.php?id=${encodeURIComponent(participantId)}`);
        
        if (response.redirected && response.url.includes('login')) {
            window.location.href = '/login';
            return;
        }

        const json = await response.json();
        if (!json.ok) {
            showToast(json.error || 'No se pudo cargar las sesiones.', 'error', 5000);
            return;
        }

        const sessions = json.sessions || [];
        if (!sessions.length) {
            status.textContent = 'No hay sesiones para este conductor.';
            container.innerHTML = '<div class="empty-state">No hay sesiones registradas para este conductor.</div>';
            return;
        }

        document.getElementById('conductorTitle').textContent = json.participant_name || 'Conductor';
        document.title = `${json.participant_name || 'Conductor'} - Sesiones`;
        status.textContent = `${sessions.length} sesión(es) registradas.`;
        document.getElementById('conductor-summary').innerHTML = renderSummary(sessions);
        container.innerHTML = renderTable(sessions);
    } catch (error) {
        showToast('No se pudo conectar con el servidor.', 'error', 5000);
        console.error(error);
    }
}

const RISK_COLORS = { muy_bajo: '#34d399', bajo: '#34d399', medio: '#facc15', alto: '#f87171' };

// Ficha del conductor: datos, último resultado y evolución del scoring
function renderSummary(sessions) {
    const last = sessions[0]; // vienen ordenadas de la más nueva a la más vieja
    const scored = sessions.filter(s => s.instructor_score !== null);
    const lastScored = scored[0];
    // Mejor resultado en proporción al máximo de cada sesión (la escala puede cambiar)
    const bestSession = scored.length ? scored.reduce((a, b) => (b.instructor_score / (b.score_max || 55)) > (a.instructor_score / (a.score_max || 55)) ? b : a) : null;
    const riskColor = lastScored ? (RISK_COLORS[lastScored.nivel_riesgo] || '#94a3b8') : '#94a3b8';
    const age = sessions.find(s => s.participant_age !== null && s.participant_age !== undefined)?.participant_age;

    const tile = (label, value, sub = '') => `
        <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">${label}</div>
            <div style="font-size: 1.35rem; font-weight: 700; margin-top: 0.25rem;">${value}</div>
            ${sub ? `<div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.15rem;">${sub}</div>` : ''}
        </div>`;

    return `
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1rem 0 0.5rem 0;">
            ${tile('DNI', escapeHtml(last.participant_dni || '-'), age ? `${age} años` : '')}
            ${tile('Sesiones', sessions.length, `Última: ${formatDateAR(last.tested_at)}`)}
            ${tile('Último perfil',
                lastScored ? `<span style="color: ${riskColor};">${escapeHtml(lastScored.perfil_asignado || '-')}</span>` : '<span style="color: var(--text-muted);">Sin scoring</span>',
                lastScored ? `${lastScored.instructor_score} / ${lastScored.score_max || 55} · ${formatDateAR(lastScored.tested_at)}` : '')}
            ${tile('Mejor scoring', bestSession ? `${bestSession.instructor_score} / ${bestSession.score_max || 55}` : '-', scored.length ? `${scored.length} sesión(es) con scoring` : '')}
        </div>
        ${renderTrend(scored)}`;
}

// Mini gráfico de línea con el scoring de cada sesión, de la más vieja a la más nueva
function renderTrend(scored) {
    if (scored.length < 2) return '';
    const points = [...scored].reverse();
    const w = 600, h = 120, pad = 24;
    // Se grafica el porcentaje del máximo de cada sesión (la escala puede cambiar entre sesiones)
    const ratio = p => p.instructor_score / (p.score_max || 55);
    const x = i => pad + (i * (w - 2 * pad)) / (points.length - 1);
    const y = r => h - pad - r * (h - 2 * pad);
    const path = points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(ratio(p)).toFixed(1)}`).join(' ');
    const dots = points.map((p, i) => `
        <circle cx="${x(i).toFixed(1)}" cy="${y(ratio(p)).toFixed(1)}" r="4" fill="${RISK_COLORS[p.nivel_riesgo] || '#94a3b8'}">
            <title>${formatDateAR(p.tested_at)}: ${p.instructor_score} / ${p.score_max || 55}</title>
        </circle>
        <text x="${x(i).toFixed(1)}" y="${(y(ratio(p)) - 9).toFixed(1)}" text-anchor="middle" font-size="11" fill="#cbd5e1">${p.instructor_score}</text>`).join('');
    return `
        <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1rem 1.25rem; margin-top: 1rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">Evolución del scoring</div>
            <svg viewBox="0 0 ${w} ${h}" width="100%" role="img" aria-label="Evolución del scoring por sesión" style="display: block; margin-top: 0.5rem;">
                <line x1="${pad}" y1="${h - pad}" x2="${w - pad}" y2="${h - pad}" stroke="rgba(255,255,255,0.1)" />
                <path d="${path}" fill="none" stroke="var(--primary)" stroke-width="2" />
                ${dots}
            </svg>
        </div>`;
}

function renderTable(sessions) {
    const rows = sessions.map(session => {
        const hasScoring = session.instructor_score !== null;
        const profileColor = session.nivel_riesgo === 'muy_bajo' || session.nivel_riesgo === 'bajo' ? '#34d399' :
                             session.nivel_riesgo === 'medio' ? '#facc15' :
                             session.nivel_riesgo === 'alto' ? '#f87171' : '#94a3b8';

        return `
        <tr class="row-link" data-href="/sesion/${session.id}" tabindex="0">
            <td data-label="#">#${session.id}</td>
            <td data-label="Fecha">${formatDateAR(session.tested_at)}</td>
            <td data-label="Eventos">${session.events_count}${session.events_count ? ` <span style="color: var(--text-muted); font-size: 0.8rem;">(${Math.round((session.aciertos_count / session.events_count) * 100)}% aciertos)</span>` : ''}</td>
            <td data-label="Scoring" style="font-weight: bold; color: ${hasScoring ? 'var(--primary)' : 'var(--text-muted)'};">${hasScoring ? session.instructor_score + ' / ' + (session.score_max ?? 55) : '<span style="color:var(--text-muted);">Sin scoring</span>'}</td>
            <td data-label="Perfil" style="${hasScoring ? 'color:' + profileColor + '; font-weight: 700;' : 'color:var(--text-muted);'}">${hasScoring ? (session.perfil_asignado || '-') : '<span style="color:var(--text-muted);">Sin perfil</span>'}</td>
            <td data-label="Detalle"><a href="/sesion/${session.id}" class="btn" style="padding: 0.25rem 0.75rem; font-size: 0.875rem;">Ver</a></td>
        </tr>
        `;
    }).join('');

    return `
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Fecha</th>
                        <th>Eventos</th>
                        <th>Scoring</th>
                        <th>Perfil</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>`;
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// Toda la fila abre la sesión
['click', 'keydown'].forEach(type => document.getElementById('content').addEventListener(type, (e) => {
    if (type === 'keydown' && e.key !== 'Enter') return;
    if (e.target.closest('a, button')) return;
    const row = e.target.closest('tr[data-href]');
    if (row) window.location.href = row.dataset.href;
}));

loadConductorSessions();
