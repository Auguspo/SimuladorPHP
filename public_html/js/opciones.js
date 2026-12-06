// Funciones de la pantalla de Opciones

function switchTab(tabId, btn) {
    document.querySelectorAll('.tab-content').forEach(el => {
        el.style.display = 'none';
    });
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    document.getElementById(tabId).style.display = 'block';
    btn.classList.add('active');
}

function switchProfileSubTab(tab) {
    document.getElementById('subtabPersonal').style.display = tab === 'personal' ? 'block' : 'none';
    document.getElementById('subtabSecurity').style.display = tab === 'security' ? 'block' : 'none';
    
    const btnP = document.getElementById('btnTabPersonal');
    const btnS = document.getElementById('btnTabSecurity');
    
    if(tab === 'personal') {
        btnP.style.background = 'rgba(113, 255, 0, 0.05)';
        btnP.style.borderColor = 'var(--primary)';
        btnP.style.color = 'var(--primary)';
        btnS.style.background = 'transparent';
        btnS.style.borderColor = 'transparent';
        btnS.style.color = 'var(--text-muted)';
    } else {
        btnS.style.background = 'rgba(113, 255, 0, 0.05)';
        btnS.style.borderColor = 'var(--primary)';
        btnS.style.color = 'var(--primary)';
        btnP.style.background = 'transparent';
        btnP.style.borderColor = 'transparent';
        btnP.style.color = 'var(--text-muted)';
    }
}

function toggleCreateUserForm() {
    const el = document.getElementById('createUserContainer');
    el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

// Reset de contraseña con modal propio: campo oculto, confirmación y opción de mostrar
function openResetPasswordModal(btn) {
    document.getElementById('reset_target_user_id').value = btn.dataset.userId;
    document.getElementById('resetPasswordUser').textContent = btn.dataset.username;
    ['resetPwd1', 'resetPwd2'].forEach(id => {
        const el = document.getElementById(id);
        el.value = '';
        el.type = 'password';
    });
    document.getElementById('resetPwdShow').checked = false;
    document.getElementById('resetPasswordModal').style.display = 'flex';
    document.getElementById('resetPwd1').focus();
}

function closeResetPasswordModal() {
    document.getElementById('resetPasswordModal').style.display = 'none';
}

function submitResetPassword() {
    const pwd1 = document.getElementById('resetPwd1').value.trim();
    const pwd2 = document.getElementById('resetPwd2').value.trim();
    if (pwd1.length < 6) {
        showToast('La contraseña debe tener al menos 6 caracteres.', 'error', 4000);
        return;
    }
    if (pwd1 !== pwd2) {
        showToast('Las contraseñas no coinciden.', 'error', 4000);
        return;
    }
    document.getElementById('reset_new_password').value = pwd1;
    document.getElementById('resetPasswordForm').submit();
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('resetPwdShow')?.addEventListener('change', (e) => {
        ['resetPwd1', 'resetPwd2'].forEach(id => {
            document.getElementById(id).type = e.target.checked ? 'text' : 'password';
        });
    });
    document.getElementById('resetPwd2')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') submitResetPassword();
    });
});

// Bloquear usuario: confirma con el modal propio y recién ahí envía el formulario
function confirmBlockUser(btn) {
    window.statusModal(
        'Bloquear usuario',
        `"${btn.dataset.username}" no va a poder ingresar hasta que lo desbloquees.`,
        false,
        true,
        (confirmed) => { if (confirmed) btn.form.submit(); }
    );
    return false;
}

function validatePasswordUpdate(form) {
    const current = form.current_password.value;
    const newPwd = form.new_password.value;
    const confirmPwd = form.confirm_password.value;
    const errorMsg = document.getElementById('passwordErrorMsg');

    if (!current || !newPwd || !confirmPwd) {
        errorMsg.style.display = 'block';
        errorMsg.innerHTML = '&#9888; Todos los campos son obligatorios para cambiar la contrase&ntilde;a.';
        return false;
    }
    
    if (newPwd.length < 6) {
        errorMsg.style.display = 'block';
        errorMsg.innerHTML = '&#9888; La nueva contrase&ntilde;a debe tener al menos 6 caracteres.';
        return false;
    }

    if (newPwd !== confirmPwd) {
        errorMsg.style.display = 'block';
        errorMsg.innerHTML = '&#9888; La nueva contrase&ntilde;a y su confirmaci&oacute;n no coinciden.';
        return false;
    }

    errorMsg.style.display = 'none';
    return true;
}

// =========================================
// Perfiles de Conductor (CRUD)
// =========================================

function openProfileModal(profile = null) {
    const modal = document.getElementById('profileModal');
    const title = document.getElementById('profileModalTitle');
    const form = document.getElementById('profileForm');
    const idInput = document.getElementById('profileId');
    const methodInput = document.getElementById('profileMethod');

    form.reset();
    idInput.value = '';
    methodInput.value = '';

    if (profile) {
        title.textContent = 'Editar Perfil';
        idInput.value = profile.id;
        methodInput.value = 'PUT';
        document.getElementById('profileNombre').value = profile.nombre || '';
        document.getElementById('profileDescripcion').value = profile.descripcion || '';
        document.getElementById('profileIntro').value = profile.informe_intro || '';
        document.getElementById('profileCierre').value = profile.informe_cierre || '';
        document.getElementById('profilePlan').value = profile.plan_accion || '';
        document.getElementById('profileRangoMin').value = profile.rango_min || '';
        document.getElementById('profileRangoMax').value = profile.rango_max || '';
        document.getElementById('profileOrden').value = profile.orden || 0;
        document.getElementById('profileNivel').value = profile.nivel_riesgo || 'bajo';
        document.getElementById('profileEstado').value = profile.estado_certificacion || '';
        document.getElementById('profileReentrenamiento').checked = profile.requiere_reentrenamiento === true || profile.requiere_reentrenamiento === 1 || profile.requiere_reentrenamiento === '1';
        document.getElementById('profileActivo').checked = profile.activo !== false && profile.activo !== 0 && profile.activo !== '0';

        document.querySelectorAll('.profile-item-input').forEach((textarea) => {
            const criteriaId = textarea.getAttribute('data-criteria-id');
            textarea.value = (profile.items && profile.items[criteriaId] != null) ? profile.items[criteriaId] : '';
        });
    } else {
        title.textContent = 'Nuevo Perfil';
        document.getElementById('profileIntro').value = '';
        document.getElementById('profileCierre').value = '';
        document.getElementById('profilePlan').value = '';
        document.querySelectorAll('.profile-item-input').forEach((textarea) => {
            textarea.value = '';
        });
    }

    modal.style.display = 'flex';
}

function closeProfileModal() {
    document.getElementById('profileModal').style.display = 'none';
}

async function saveProfile(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Guardando...';

    const id = document.getElementById('profileId').value;
    const method = document.getElementById('profileMethod').value || (id ? 'PUT' : 'POST');
    const url = id ? `/api/driver_profiles.php?id=${id}` : '/api/driver_profiles.php';

    const data = new URLSearchParams();
    data.append('nombre', document.getElementById('profileNombre').value);
    data.append('descripcion', document.getElementById('profileDescripcion').value);
    data.append('informe_intro', document.getElementById('profileIntro').value);
    data.append('informe_cierre', document.getElementById('profileCierre').value);
    data.append('plan_accion', document.getElementById('profilePlan').value);
    data.append('rango_min', document.getElementById('profileRangoMin').value);
    data.append('rango_max', document.getElementById('profileRangoMax').value);
    data.append('orden', document.getElementById('profileOrden').value);
    data.append('nivel_riesgo', document.getElementById('profileNivel').value);
    data.append('estado_certificacion', document.getElementById('profileEstado').value);
    data.append('requiere_reentrenamiento', document.getElementById('profileReentrenamiento').checked ? '1' : '0');
    data.append('activo', document.getElementById('profileActivo').checked ? '1' : '0');
    data.append('_method', method);

    document.querySelectorAll('.profile-item-input').forEach((textarea) => {
        const criteriaId = textarea.getAttribute('data-criteria-id');
        data.append(`items[${criteriaId}]`, textarea.value);
    });

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data,
        });
        const json = await response.json();
        if (json.ok) {
            closeProfileModal();
            showToast('Perfil guardado correctamente.', 'success', 4000);
            if (json.warnings && json.warnings.length) showToast('Atención: ' + json.warnings.join('. '), 'warning', 8000);
            setTimeout(() => location.reload(), (json.warnings && json.warnings.length) ? 3000 : 600);
        } else {
            showToast(json.error || 'No se pudo guardar el perfil.', 'error', 5000);
        }
    } catch (err) {
        showToast('Error de red al guardar el perfil.', 'error', 5000);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
}

function editProfile(profile) {
    openProfileModal(profile);
}

function deleteProfile(id, name) {
    window.statusModal(
        'Eliminar perfil',
        `¿Eliminar el perfil "${name}"?`,
        false,
        true,
        (confirmed) => { if (confirmed) doDeleteProfile(id); }
    );
}

async function doDeleteProfile(id) {
    try {
        const response = await fetch(`/api/driver_profiles.php?id=${id}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ _method: 'DELETE' }),
        });
        const json = await response.json();
        if (json.ok) {
            showToast('Perfil eliminado correctamente.', 'success', 4000);
            if (json.warnings && json.warnings.length) showToast('Atención: ' + json.warnings.join('. '), 'warning', 8000);
            setTimeout(() => location.reload(), (json.warnings && json.warnings.length) ? 3000 : 600);
        } else {
            showToast(json.error || 'No se pudo eliminar el perfil.', 'error', 5000);
        }
    } catch (err) {
        showToast('Error de red al eliminar el perfil.', 'error', 5000);
    }
}

// Cerrar modal al hacer clic fuera
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('profileModal');
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeProfileModal();
        });
    }
});

// Checklist: selector de grupo con opción "+ Nuevo grupo…"
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.checklist-grupo-select').forEach((select) => {
        const input = select.parentElement.querySelector('.checklist-grupo-nuevo');
        if (!input) return;
        const sync = () => {
            const isNew = select.value === '__nuevo__';
            input.style.display = isNew ? 'block' : 'none';
            input.required = isNew;
            if (isNew) input.focus();
        };
        select.addEventListener('change', sync);
        sync();
    });
});
