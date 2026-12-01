let currentPage = 1;
let itemsPerPage = 50;
let searchQuery = '';
let totalPages = 1;
let totalSessions = 0;

async function loadSessions(page = 1) {
    const status = document.getElementById('status');
    const container = document.getElementById('table-container');

    try {
        const params = new URLSearchParams();
        params.append('page', page);
        params.append('limit', itemsPerPage);
        if (searchQuery) params.append('search', searchQuery);

        const response = await fetch(`/api/latest_sessions.php?${params.toString()}`);
        if (response.redirected && response.url.includes('login')) {
            window.location.href = '/login';
            return;
        }

        const json = await response.json();
        if (!json.ok) {
            showToast(json.error || 'Error al cargar sesiones.', 'error', 5000);
            return;
        }

        const sessions = json.sessions || [];
        totalSessions = json.total || 0;
        totalPages = json.totalPages || 1;
        currentPage = json.page || 1;

        if (!sessions.length) {
            status.textContent = 'No hay sesiones registradas aún.';
            container.innerHTML = '<div class="empty-state">Aún no hay datos para mostrar.</div>';
            renderPagination();
            return;
        }

        renderTable(sessions);
        renderPagination();
    } catch (error) {
        showToast('Error de red al obtener sesiones.', 'error', 5000);
        console.error(error);
    }
}

function renderTable(sessions) {
    const container = document.getElementById('table-container');
    const status = document.getElementById('status');

    const startItem = totalSessions > 0 ? (currentPage - 1) * itemsPerPage + 1 : 0;
    const endItem = Math.min(currentPage * itemsPerPage, totalSessions);

    let sortText = '';
    if (searchQuery) {
        sortText = ` • Búsqueda: "<b>${escapeHtml(searchQuery)}</b>"`;
    }

    status.innerHTML = `Mostrando <b>${startItem}–${endItem}</b> de <b>${totalSessions}</b> sesión(es).${sortText}`;

    const rows = sessions.map(session => {
        const hasScoring = session.instructor_score !== null;
        const profileColor = session.nivel_riesgo === 'muy_bajo' || session.nivel_riesgo === 'bajo' ? '#34d399' :
                             session.nivel_riesgo === 'medio' ? '#facc15' :
                             session.nivel_riesgo === 'alto' ? '#f87171' : '#94a3b8';
        const profileLabel = session.nivel_riesgo === 'muy_bajo' ? 'Muy Bajo' :
                             session.nivel_riesgo === 'bajo' ? 'Bajo' :
                             session.nivel_riesgo === 'medio' ? 'Medio' :
                             session.nivel_riesgo === 'alto' ? 'Alto' : '-';

        return `
        <tr>
            <td data-label="#">#${session.id}</td>
            <td data-label="Fecha">${formatDateAR(session.tested_at)}</td>
            <td data-label="Conductor" style="font-weight: 500;">
                ${escapeHtml(session.participant_name)}
                <div style="font-size: 0.75rem; color: var(--text-muted);">${escapeHtml(session.participant_dni)}</div>
            </td>
            <td data-label="Edad">${session.participant_age ?? '-'}</td>
            <td data-label="Puntaje" style="font-weight: bold; color: ${hasScoring ? 'var(--primary)' : 'var(--text-muted)'};">${hasScoring ? session.instructor_score : '-'}</td>
            <td data-label="Scoring" style="font-weight: bold; color: ${hasScoring ? 'var(--primary)' : 'var(--text-muted)'};">${hasScoring ? session.instructor_score + ' / 55' : '<span style="color:var(--text-muted);">Sin scoring</span>'}</td>
            <td data-label="Perfil" style="${hasScoring ? 'color:' + profileColor + '; font-weight: 600;' : 'color:var(--text-muted);'}">${hasScoring ? (session.perfil_asignado || '-') : '<span style="color:var(--text-muted);">Sin perfil</span>'}</td>
            <td data-label="Comentario">${escapeHtml(session.participant_comment || '-')}</td>
            <td data-label="Eventos">${session.events_count}</td>
            <td data-label="Detalle"><a href="/sesion/${session.id}" class="btn" style="padding: 0.25rem 0.75rem; font-size: 0.875rem;">Ver</a></td>
        </tr>
        `;
    }).join('');

    container.innerHTML = `
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Fecha</th>
                        <th>Conductor</th>
                        <th>Edad</th>
                        <th>Puntaje</th>
                        <th>Scoring</th>
                        <th>Perfil</th>
                        <th>Comentario</th>
                        <th>Eventos</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>
    `;
}

function renderPagination() {
    const container = document.getElementById('pagination-container');
    if (!container) return;

    if (totalPages <= 1) {
        container.innerHTML = '';
        return;
    }

    let html = `<div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; flex-wrap: wrap; gap: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">`;

    html += `<div style="font-size: 0.875rem; color: var(--text-muted);">
        Página <b>${currentPage}</b> de <b>${totalPages}</b>
    </div>`;

    html += `<div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">`;

    html += `<button class="btn btn-secondary btn-sm" onclick="goToPage(${currentPage - 1})" ${currentPage <= 1 ? 'disabled' : ''} style="${currentPage <= 1 ? 'opacity:0.4; cursor:not-allowed;' : ''}">« Anterior</button>`;

    // Mostrar páginas cercanas
    let start = Math.max(1, currentPage - 2);
    let end = Math.min(totalPages, currentPage + 2);
    if (start > 1) {
        html += `<button class="btn btn-secondary btn-sm" onclick="goToPage(1)">1</button>`;
        if (start > 2) html += `<span style="color: var(--text-muted); padding: 0 0.25rem;">…</span>`;
    }
    for (let i = start; i <= end; i++) {
        html += `<button class="btn btn-secondary btn-sm" onclick="goToPage(${i})" ${i === currentPage ? 'style="background:var(--primary); color:#031c37;"' : ''}>${i}</button>`;
    }
    if (end < totalPages) {
        if (end < totalPages - 1) html += `<span style="color: var(--text-muted); padding: 0 0.25rem;">…</span>`;
        html += `<button class="btn btn-secondary btn-sm" onclick="goToPage(${totalPages})">${totalPages}</button>`;
    }

    html += `<button class="btn btn-secondary btn-sm" onclick="goToPage(${currentPage + 1})" ${currentPage >= totalPages ? 'disabled' : ''} style="${currentPage >= totalPages ? 'opacity:0.4; cursor:not-allowed;' : ''}">Siguiente »</button>`;

    html += `</div></div>`;
    container.innerHTML = html;
}

function goToPage(page) {
    if (page < 1 || page > totalPages) return;
    currentPage = page;
    loadSessions(page);
}

function changeItemsPerPage(newLimit) {
    itemsPerPage = parseInt(newLimit, 10) || 50;
    currentPage = 1;
    loadSessions(1);
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

document.getElementById('searchInput').addEventListener('input', (e) => {
    searchQuery = e.target.value || '';
    currentPage = 1;
    loadSessions(1);
});

document.addEventListener('DOMContentLoaded', () => {
    const select = document.querySelector('select[onchange]');
    if (select) {
        select.onchange = (e) => changeItemsPerPage(e.target.value);
    }
    loadSessions(1);
});
