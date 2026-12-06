let currentSessionData = null;

// Estilo de los botones de la cabecera: 'primary' (verde lleno) u 'outline' (borde)
function setHeaderButtonVariant(btn, variant) {
    const icon = btn.querySelector('img');
    if (variant === 'primary') {
        btn.style.background = 'var(--primary)';
        btn.style.color = '#031c37';
        btn.style.border = '1px solid var(--primary)';
        if (icon) icon.style.filter = 'brightness(0)';
    } else {
        btn.style.background = 'transparent';
        btn.style.color = 'var(--text-main)';
        btn.style.border = '1px solid var(--border)';
        if (icon) icon.style.filter = 'brightness(0) invert(1)';
    }
}

async function loadSession() {
    const status = document.getElementById('status');
    const container = document.getElementById('content');
    const params = new URLSearchParams(window.location.search);
    let sessionId = params.get('id');

    if (!sessionId) {
        const pathParts = window.location.pathname.split('/').filter(Boolean);
        sessionId = pathParts[pathParts.length - 1] || null;
    }

    if (!sessionId) {
        status.textContent = 'ID de sesión no encontrado.';
        container.innerHTML = '<div class="empty-state">No se pudo cargar la sesión sin un ID válido.</div>';
        return;
    }

    currentSessionId = sessionId;
    const deletedFilter = document.getElementById('sessionDeletedFilter')?.value || 'N';

    try {
        const response = await fetch(`/api/session_detail.php?id=${encodeURIComponent(sessionId)}&deleted=${deletedFilter}`);
        
        if (response.redirected && response.url.includes('login')) {
            window.location.href = '/login';
            return;
        }

        const json = await response.json();

        if (!json.ok) {
            showToast(json.error || 'Sesión no encontrada.', 'error', 5000);
            return;
        }

        currentSessionData = json.session;
        status.textContent = `Sesión #${escapeHtml(json.session.id || sessionId)}`;
        container.innerHTML = renderSession(json.session, deletedFilter);
        
        const canEdit = (window.CURRENT_USER_ROLE === 'instructor' || window.CURRENT_USER_ROLE === 'master');
        const editBtn = document.getElementById('btnEditSession');
        if (editBtn) {
            editBtn.style.display = canEdit ? 'inline-flex' : 'none';
        }
        
        // La acción principal depende del estado: sin scoring, lo primero es cargarlo;
        // con scoring, lo primero es ver el perfil del conductor.
        const hasScoring = currentSessionData.instructor_score !== null && currentSessionData.instructor_score !== undefined;
        const scoringBtn = document.getElementById('btnScoring');
        const profileBtn = document.getElementById('btnViewProfile');
        if (scoringBtn) {
            scoringBtn.style.display = canEdit ? 'inline-flex' : 'none';
            const label = scoringBtn.querySelector('span');
            if (label) label.textContent = hasScoring ? 'Editar scoring' : 'Cargar scoring';
            setHeaderButtonVariant(scoringBtn, canEdit && !hasScoring ? 'primary' : 'outline');
        }
        if (profileBtn) {
            setHeaderButtonVariant(profileBtn, canEdit && !hasScoring ? 'outline' : 'primary');
            profileBtn.title = hasScoring ? '' : 'El perfil se completa después de cargar el scoring';
            // La acción principal va primero
            if (canEdit && !hasScoring && scoringBtn) scoringBtn.parentNode.insertBefore(scoringBtn, profileBtn);
            else if (scoringBtn) profileBtn.parentNode.insertBefore(profileBtn, profileBtn.parentNode.firstChild);
        }
        
        const exportScoringBtn = document.getElementById('btnExportScoring');
        if (exportScoringBtn) {
            // Sin scoring no hay nada que exportar
            exportScoringBtn.style.display = canEdit && hasScoring ? 'inline-flex' : 'none';
            exportScoringBtn.href = `/export_scoring.php?id=${currentSessionData.id}`;
        }
    } catch (error) {
        showToast('No se pudo conectar con el servidor.', 'error', 5000);
        console.error(error);
    }
}

function renderSession(session, deletedFilter) {
    const canEdit = (window.CURRENT_USER_ROLE && window.CURRENT_USER_ROLE !== 'visualizador');

    const eventsRows = session.events && session.events.length > 0 
        ? session.events.map(event => {
            const isDeleted = Boolean(event.is_deleted);
            const rowStyle = isDeleted ? 'style="opacity: 0.5; text-decoration: line-through; background: rgba(239,68,68,0.05);"' : '';

            let actionBtn = '';
            let tractionField = '';
            
            if (canEdit) {
                if (isDeleted) {
                    actionBtn = `<button class="btn btn-success btn-sm" onclick="toggleEventDeletion(${event.id}, false)">Restaurar</button>`;
                } else {
                    actionBtn = `<button class="btn btn-danger btn-sm" onclick="toggleEventDeletion(${event.id}, true)">Borrar</button>`;
                }
                
                tractionField = `
                    <select onchange="updateEventTraction(${event.id}, this.value)" style="padding: 2px 4px; border-radius: 4px; background: rgba(15,23,42,0.7); border: 1px solid var(--border); color: white; font-size: 0.85em;">
                        <option value="Indefinido" ${event.traction_mode === 'Indefinido' ? 'selected' : ''}>-</option>
                        <option value="2H" ${event.traction_mode === '2H' ? 'selected' : ''}>2H</option>
                        <option value="4H" ${event.traction_mode === '4H' ? 'selected' : ''}>4H</option>
                        <option value="4L" ${event.traction_mode === '4L' ? 'selected' : ''}>4L</option>
                    </select>
                `;
            } else {
                tractionField = `<span style="color: var(--text-muted);">${escapeHtml(event.traction_mode || 'Indefinido')}</span>`;
            }

            return `
                <tr ${rowStyle}>
                    <td data-label="#">#${escapeHtml(String(event.event_number))}</td>
                    <td data-label="Estímulo">${escapeHtml(event.stimulus)}</td>
                    <td data-label="Tracción">${tractionField}</td>
                    <td data-label="Resultado">
                        <span class="badge" style="background: ${event.result === 'ACIERTO' ? 'rgba(16, 185, 129, 0.1)' : (event.result === 'TIMEOUT' ? 'rgba(250, 204, 21, 0.1)' : 'rgba(239, 68, 68, 0.1)')}; color: ${event.result === 'ACIERTO' ? 'var(--success)' : (event.result === 'TIMEOUT' ? '#facc15' : 'var(--danger)')}; padding: 4px 8px; border-radius: 4px; font-size: 0.85em; font-weight: 600;">
                            ${escapeHtml(event.result)}
                        </span>
                        ${isDeleted ? '<span class="badge badge-blocked" style="margin-left: 0.5rem;">BORRADO</span>' : ''}
                    </td>
                    <td data-label="Tiempo">${formatNumberAR(event.time_ms / 1000, 2)} s</td>
                    ${canEdit ? `<td data-label="Acciones" style="text-align: right;">${actionBtn}</td>` : ''}
                </tr>
            `;
        }).join('')
        : `<tr><td colspan="${canEdit ? 6 : 5}" style="text-align: center; color: var(--text-muted);">No hay eventos para el filtro seleccionado.</td></tr>`;

    return `
        <!-- METRICAS DE SESION -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-top: 1rem;">
            
            <!-- Conductor -->
            <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/personaWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">Conductor</label>
                    <span style="font-size: 1.1rem; font-weight: 600; color: var(--text-main);">${escapeHtml(session.participant_name)}</span>
                    <span style="font-size: 0.85rem; color: var(--text-muted);">DNI: ${escapeHtml(session.participant_dni)}</span>
                </div>
            </div>
            
            <!-- Fecha -->
            <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/calendarioWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">Fecha de prueba</label>
                    <span style="font-size: 1.1rem; font-weight: 600; color: var(--text-main);">${formatDateAR(session.tested_at)}</span>
                </div>
            </div>
            
            <!-- Demografia -->
            <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/groupWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">Demograf&iacute;a</label>
                    <span style="font-size: 1.1rem; font-weight: 600; color: var(--text-main);">Edad: ${session.participant_age ?? '-'}</span>
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Peso: ${session.participant_weight_kg !== null ? formatNumberAR(session.participant_weight_kg, 2) + ' kg' : '-'}</span>
                </div>
            </div>
            
            <!-- Puntaje -->
            <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-right: 6px solid var(--primary); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem; position: relative;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/velocimetroWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">Puntaje Sesi&oacute;n</label>
                    <div style="display: flex; align-items: baseline; gap: 0.3rem;">
                        <span style="font-size: 2rem; font-weight: 700; color: ${session.instructor_score !== null ? 'var(--primary)' : 'var(--text-muted)'}; line-height: 1;">${session.instructor_score ?? '-'}</span>
                        <span style="font-size: 1rem; color: var(--text-main); font-weight: 500;">/ ${session.score_max ?? scoringScale.total_max}</span>
                    </div>
                </div>
            </div>
            
            <!-- Embrague -->
            <div style="background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/frenoWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">M&eacute;tricas de Embrague</label>
                    <span style="font-size: 1.1rem; font-weight: 600; color: var(--text-main);">${session.clutch_count ?? '-'} acciones</span>
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Tiempo total: <span style="color: var(--text-main); font-weight: 500;">${session.clutch_total_time_s !== null ? formatNumberAR(session.clutch_total_time_s, 2) + ' s' : '-'}</span></span>
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Tracción de la sesión: <span style="color: var(--text-main); font-weight: 500;">${escapeHtml(session.traction_mode || 'Indefinido')}</span></span>
                    ${session.clutch_by_mode && Object.keys(session.clutch_by_mode).length ? `<span style="font-size: 0.8rem; color: var(--text-muted);">${Object.entries(session.clutch_by_mode).map(([modo, d]) => `${escapeHtml(modo)}: ${d.count}x / ${formatNumberAR(d.total_time_s, 1)} s`).join(' · ')}</span>` : ''}
                </div>
            </div>
            
            <!-- Comentario -->
            <div style="grid-column: 1 / -1; background: rgba(15,23,42,0.5); border: 1px solid var(--border); border-radius: 12px; padding: 1.25rem; display: flex; align-items: center; gap: 1rem;">
                <div style="flex-shrink: 0; width: 40px; display: flex; justify-content: center;">
                    <img src="/assets/icons/chatWhite.svg" style="width: 32px; height: 32px; opacity: 0.9;" />
                </div>
                <div style="display: flex; flex-direction: column; width: 100%;">
                    <label style="font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; margin-bottom: 0.1rem;">Comentario</label>
                    <span style="font-size: 1rem; color: var(--text-main); line-height: 1.4;">${escapeHtml(session.participant_comment || 'Sin comentario')}</span>
                </div>
            </div>
            
        </div>
            <!-- BARRA DE EVENTOS & FILTRO Y/N/ALL -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 2rem; margin-bottom: 1rem; flex-wrap: wrap; gap: 1rem;">
                <h2 style="margin: 0; font-size: 1.25rem;">Eventos de Reacción</h2>
                
                <div style="display: flex; align-items: center; gap: 1rem;">
                    <label for="sessionDeletedFilter" style="font-size: 0.85rem; color: var(--text-muted);">Filtro de Borrados:</label>
                <select id="sessionDeletedFilter" onchange="loadSession()" style="padding: 0.35rem 0.75rem; font-size: 0.85rem; border-radius: 6px; width: auto; background: rgba(15,23,42,0.7);">
                    <option value="N" ${deletedFilter === 'N' ? 'selected' : ''}>N (Vigentes)</option>
                    <option value="Y" ${deletedFilter === 'Y' ? 'selected' : ''}>Y (Solo Borrados)</option>
                    <option value="ALL" ${deletedFilter === 'ALL' ? 'selected' : ''}>All (Todos los eventos)</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Estímulo</th>
                        <th>Tracción</th>
                        <th>Resultado</th>
                        <th>Tiempo (s)</th>
                        ${canEdit ? '<th style="text-align: right;">Acciones</th>' : ''}
                    </tr>
                </thead>
                <tbody>${eventsRows}</tbody>
            </table>
        </div>
    `;
}

// NUEVO: Funciones para Modal de Edición de Sesión
function openEditModal() {
    if (!currentSessionData) return;
    document.getElementById('editSessionId').value = currentSessionData.id;
    document.getElementById('editAge').value = currentSessionData.participant_age || '';
    document.getElementById('editWeight').value = currentSessionData.participant_weight_kg || '';
    // editScore removed
    document.getElementById('editComment').value = currentSessionData.participant_comment || '';
    document.getElementById('editSessionModal').style.display = 'flex';
}

function closeEditModal() {
    document.getElementById('editSessionModal').style.display = 'none';
}

async function submitEditSession(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.textContent = 'Guardando...';
    
    const payload = {
        id: document.getElementById('editSessionId').value,
        participant_age: document.getElementById('editAge').value,
        participant_weight_kg: document.getElementById('editWeight').value,
        // instructor_score removed
        participant_comment: document.getElementById('editComment').value
    };
    
    try {
        const response = await fetch('/api/update_session.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        
        const json = await response.json();
        if (json.ok) {
            closeEditModal();
            loadSession(); // reload data
        } else {
            showToast(json.error || 'No se pudo actualizar', 'error', 5000);
        }
    } catch (e) {
        showToast('Error de red', 'error', 5000);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Guardar Cambios';
    }
}

// NUEVO: Función para actualizar la tracción de un evento
async function updateEventTraction(eventId, newTraction) {
    try {
        const response = await fetch('/api/update_event_traction.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                event_id: eventId,
                traction_mode: newTraction
            })
        });
        const json = await response.json();
        if (!json.ok) {
            showToast(json.error || 'Error al actualizar tracción', 'error', 5000);
            loadSession(); // reset view
        }
    } catch (e) {
        showToast('Error de red', 'error', 5000);
        loadSession(); // reset view
    }
}

async function toggleEventDeletion(eventId, isDeleted) {
    if (!eventId) return;

    try {
        const response = await fetch('/api/toggle_event_deletion.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                event_id: eventId,
                is_deleted: isDeleted
            })
        });

        const json = await response.json();
        if (!json.ok) {
            showToast(json.error || 'No se pudo actualizar el estado del evento.', 'error', 5000);
            return;
        }

        // Recargar el detalle de sesión
        loadSession();

        // Al borrar, ofrecer deshacer en el mismo aviso (en vez de buscar el botón Restaurar)
        if (isDeleted) {
            showToast('Evento borrado.', 'info', 6000, {
                label: 'Deshacer',
                onClick: () => toggleEventDeletion(eventId, false),
            });
        }
    } catch (e) {
        console.error('Error al cambiar borrado del evento:', e);
        showToast('Error de conexión al actualizar el evento.', 'error', 5000);
    }
}

function escapeHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

loadSession();

// Aptitudes y escala por defecto. Al abrir el modal se reemplazan por las
// configuradas en el servidor (/api/scoring.php devuelve criteria y scale).
let scoringQuestions = [
    { id: 'tiempoReaccionFrenadas', label: 'Tiempo de reacción ante frenadas' },
    { id: 'usoSistemaActivoPasivo', label: 'Uso de sistema activo y pasivo' },
    { id: 'frenadoAceleracionProgresiva', label: 'Frenado y aceleración progresiva' },
    { id: 'respetoSenalesViales', label: 'Respeto de señales viales' },
    { id: 'usoSenalizacionLuminaria', label: 'Uso de señalización luminaria' },
    { id: 'tomaDecisionesSeguras', label: 'Toma de decisiones seguras' },
    { id: 'evitacionManiobrasPeligrosas', label: 'Evitación de maniobras peligrosas o temerarias' },
    { id: 'velocidadAdecuadaContexto', label: 'Velocidad adecuada al contexto' },
    { id: 'conduccionSuavePredecible', label: 'Conducción suave y predecible' },
    { id: 'maniobrasEvasivasSeguras', label: 'Maniobras evasivas seguras' },
    { id: 'evaluacionCorrectaSalidasRiesgo', label: 'Evaluación correcta de salidas de riesgo' }
];
let scoringScale = { valor_min: 1, valor_max: 5, total_min: 11, total_max: 55 };
const SCORE_LABELS = { 1: 'Muy malo', 2: 'Malo', 3: 'Regular', 4: 'Bueno', 5: 'Muy bueno' };

function scoringValues() {
    const values = [];
    for (let v = scoringScale.valor_min; v <= scoringScale.valor_max; v++) values.push(v);
    return values;
}

function initScoringModal() {
    const tbody = document.getElementById('scoringTableBody');
    if (!tbody) return;
    const values = scoringValues();
    const cell = 'border-left: 1px solid rgba(255,255,255,0.1); text-align: center; vertical-align: middle;';

    const thead = document.getElementById('scoringTableHead');
    if (thead) {
        thead.innerHTML = `<tr style="border-bottom: 2px solid var(--border);">
            <th style="padding: 0.5rem; text-align: left; width: 40%;">Preguntas</th>
            ${values.map(v => `<th style="padding: 0.5rem; border-left: 1px solid rgba(255,255,255,0.1);">${SCORE_LABELS[v] || v}<br><small style="color: var(--text-muted);">${v}</small></th>`).join('')}
            <th style="padding: 0.5rem; border-left: 1px solid rgba(255,255,255,0.1);">Puntaje</th>
        </tr>`;
    }
    const totalLabel = document.getElementById('scoringTotalLabel');
    if (totalLabel) totalLabel.colSpan = values.length + 1;

    tbody.innerHTML = scoringQuestions.map((q, index) => `
        <tr style="background: ${index % 2 === 0 ? 'rgba(255,255,255,0.02)' : 'transparent'}; border-bottom: 1px solid var(--border);">
            <td style="padding: 0.75rem; text-align: left; font-weight: 500;">${escapeHtml(q.label)}${q.descripcion ? `<div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 400;">${escapeHtml(q.descripcion)}</div>` : ''}<div id="sug_${q.id}" style="font-size: 0.75rem; color: #60a5fa;"></div></td>
            ${values.map((v, i) => `<td style="${cell}"><input type="radio" style="transform: scale(1.5); cursor: pointer; margin: 0 auto; display: block;" name="${q.id}" value="${v}" onchange="updateScoringTotal()" ${i === 0 ? 'required' : ''}></td>`).join('')}
            <td style="${cell} font-weight: bold; color: var(--primary);" id="val_${q.id}">0</td>
        </tr>`).join('');
}

function updateScoringTotal() {
    let total = 0;
    scoringQuestions.forEach(q => {
        const selected = document.querySelector(`input[name="${q.id}"]:checked`);
        const val = selected ? parseInt(selected.value) : 0;
        const cell = document.getElementById(`val_${q.id}`);
        if (cell) cell.textContent = val;
        total += val;
    });
    document.getElementById('scoringTotal').textContent = `${total} / ${scoringScale.total_max}`;
    document.getElementById('scoringTotal').dataset.total = total;
}

function renderSuggestion(suggestion, hasSavedScoring) {
    const box = document.getElementById('scoringSuggestion');
    if (!box) return;
    if (!suggestion) { box.style.display = 'none'; return; }
    const avg = suggestion.promedio_ms !== null ? `${formatNumberAR(suggestion.promedio_ms / 1000, 2)} s` : 'sin aciertos';
    const sugQ = scoringQuestions.find(q => q.id === suggestion.criterio);
    box.innerHTML = `<strong>Sugerencia desde el simulador:</strong> "${escapeHtml(sugQ ? sugQ.label : suggestion.criterio)}" = <strong>${suggestion.valor}</strong>
        (promedio ${avg} en ${suggestion.eventos} estímulos de ${escapeHtml(suggestion.estimulos.join(', '))}; ${suggestion.error_pct}% error/timeout).
        ${hasSavedScoring ? '' : 'Ya quedó preseleccionada; el instructor puede cambiarla.'}`;
    box.style.display = 'block';
    const hint = document.getElementById(`sug_${suggestion.criterio}`);
    if (hint) hint.textContent = `Sugerido por telemetría: ${suggestion.valor}`;
    if (!hasSavedScoring) {
        const radio = document.querySelector(`input[name="${suggestion.criterio}"][value="${suggestion.valor}"]`);
        if (radio) radio.checked = true;
    }
}

async function openScoringModal() {
    if (!currentSessionData) return;
    document.getElementById('scoringSessionId').value = currentSessionData.id;

    const canEdit = (window.CURRENT_USER_ROLE === 'instructor' || window.CURRENT_USER_ROLE === 'admin' || window.CURRENT_USER_ROLE === 'master');
    document.getElementById('btnSaveScoring').style.display = canEdit ? 'inline-flex' : 'none';

    let json = null;
    try {
        const res = await fetch(`/api/scoring.php?session_id=${currentSessionData.id}`);
        json = await res.json();
    } catch (e) {
        console.error(e);
    }

    if (json && json.ok) {
        if (Array.isArray(json.criteria) && json.criteria.length) scoringQuestions = json.criteria;
        if (json.scale) scoringScale = json.scale;
    }

    initScoringModal();
    document.getElementById('scoringForm').reset();

    if (json && json.ok && json.scoring) {
        scoringQuestions.forEach(q => {
            const value = json.scoring[q.id];
            if (value) {
                const radio = document.querySelector(`input[name="${q.id}"][value="${value}"]`);
                if (radio) radio.checked = true;
            }
        });
    }
    renderSuggestion(json ? json.suggestion : null, !!(json && json.scoring));
    updateScoringTotal();

    document.querySelectorAll('#scoringTableBody input[type="radio"]').forEach(el => {
        el.disabled = !canEdit;
    });

    document.getElementById('scoringModal').style.display = 'flex';
}

function closeScoringModal() {
    document.getElementById('scoringModal').style.display = 'none';
}

function submitScoring(e) {
    e.preventDefault();

    // Avisar qué aptitudes faltan antes de pedir confirmación
    const missing = scoringQuestions.filter(q => !document.querySelector(`input[name="${q.id}"]:checked`));
    if (missing.length) {
        showToast(`Faltan puntuar ${missing.length} aptitud(es): ${missing.map(q => q.label).join(', ')}.`, 'warning', 6000);
        const firstRow = document.querySelector(`input[name="${missing[0].id}"]`)?.closest('tr');
        if (firstRow) firstRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }

    const total = document.getElementById('scoringTotal').dataset.total || 0;
    window.statusModal(
        'Guardar scoring',
        `Total: ${total} / ${scoringScale.total_max}. El perfil del conductor se recalcula con este puntaje.`,
        false,
        true,
        (confirmed) => { if (confirmed) saveScoring(); }
    );
}

async function saveScoring() {
    const btn = document.getElementById('btnSaveScoring');
    btn.disabled = true;
    btn.textContent = 'Guardando...';
    
    const payload = {
        session_id: document.getElementById('scoringSessionId').value,
        totalScore: document.getElementById('scoringTotal').dataset.total || 0
    };

    scoringQuestions.forEach(q => {
        const selected = document.querySelector(`input[name="${q.id}"]:checked`);
        payload[q.id] = selected ? parseInt(selected.value) : 0;
    });
    
    try {
        const res = await fetch('/api/scoring.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        if (json.ok) {
            closeScoringModal();
            showToast('El scoring se guardó correctamente.', 'success', 4000);
            loadSession(); // refrescar puntaje, perfil y botones de la cabecera
        } else {
            showToast(json.error || 'Error al guardar el scoring', 'error', 5000);
        }
    } catch (e) {
        showToast('Error de conexión', 'error', 5000);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<img src="/assets/icons/star.svg" style="width: 14px; height: 14px; filter: brightness(0) invert(1); display: block;" /><span>Guardar Scoring</span>';
    }
}

// Call init on load
initScoringModal();
