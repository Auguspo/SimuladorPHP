<?php

namespace App\Controllers;

use App\Models\DriverProfileModel;
use App\Models\RetrainingChecklistModel;
use App\Models\ScoringModel;
use App\Models\SettingsModel;
use Throwable;

/**
 * Pestañas "Reglas y umbrales" y "Checklist de reevaluación" de /opciones.
 * Formularios server-side (POST a /opciones con action=...), igual que el
 * resto de la página de opciones.
 */
class SettingsController
{
    private const EDIT_ROLES = ['master', 'instructor'];

    private function canEdit(): bool
    {
        return in_array($_SESSION['role'] ?? '', self::EDIT_ROLES, true);
    }

    /** action=update_rules */
    public function handleUpdateRules(): array
    {
        if (!$this->canEdit()) {
            return ['ok' => false, 'error' => 'No tenés permisos para modificar las reglas'];
        }

        // ABM de aptitudes del Scoring (nombre, descripción, orden, activa, nuevas)
        $criteriaRows = is_array($_POST['criterios'] ?? null) ? array_values($_POST['criterios']) : [];
        if (!empty($criteriaRows)) {
            $criteriaErrors = (new DriverProfileModel())->saveCriteria($criteriaRows);
            if (!empty($criteriaErrors)) {
                return ['ok' => false, 'error' => implode(' ', $criteriaErrors)];
            }
        }

        // Reglas y umbrales (system_settings): desactivado hasta adaptar el
        // firmware del ESP32. El formulario ya no envía "settings".
        // $settings = new SettingsModel();
        // $errors = $settings->saveMany($_POST['settings'] ?? []);
        // if (!empty($errors)) {
        //     return ['ok' => false, 'error' => implode(' ', $errors)];
        // }

        $message = 'Aptitudes del Scoring actualizadas.';
        $gaps = $this->coverageGaps();
        if (!empty($gaps)) {
            $message .= ' Atención: ' . implode('; ', $gaps) . '. Revisá los rangos en "Perfiles de Conductor".';
        }
        return ['ok' => true, 'message' => $message];
    }

    /** action=save_checklist */
    public function handleSaveChecklist(): array
    {
        if (!$this->canEdit()) {
            return ['ok' => false, 'error' => 'No tenés permisos para modificar el checklist'];
        }
        $rows = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];
        $model = new RetrainingChecklistModel();
        $errors = $model->saveAll($rows);
        if (!empty($errors)) {
            return ['ok' => false, 'error' => implode(' ', $errors)];
        }
        if (empty($model->getCritical())) {
            return ['ok' => true, 'message' => 'Checklist guardado. Atención: no hay aptitudes críticas activas, cualquier dictamen "Aprobado" se acepta sin restricciones.'];
        }
        return ['ok' => true, 'message' => 'Checklist de reevaluación guardado.'];
    }

    /** Datos para renderizar las pestañas. */
    public function viewData(): array
    {
        $scoring = new ScoringModel();
        return [
            'settingsGroups' => (new SettingsModel())->grouped(),
            'allCriteria' => (new DriverProfileModel())->getCriteria(false),
            'checklistItems' => (new RetrainingChecklistModel())->getAll(false),
            'scoringScale' => $scoring->getScale(),
            'coverageGaps' => $this->coverageGaps(),
        ];
    }

    private function coverageGaps(): array
    {
        try {
            $scale = (new ScoringModel())->getScale();
            return array_map(
                fn($g) => $g[0] === $g[1] ? "el puntaje {$g[0]} no tiene perfil" : "los puntajes {$g[0]}–{$g[1]} no tienen perfil",
                (new DriverProfileModel())->findGaps($scale['total_min'], $scale['total_max'])
            );
        } catch (Throwable $e) {
            return [];
        }
    }
}
