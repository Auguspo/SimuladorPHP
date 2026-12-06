<?php

namespace App\Controllers;

use App\Models\ParticipantModel;
use App\Models\SessionModel;
use App\Models\EventModel;
use App\Models\ClutchModel;
use App\Models\SettingsModel;
use PDO;
use DateTimeImmutable;
use Throwable;

class TelemetryController extends ApiController
{
    private function authorizationHeader(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header !== '' || !function_exists('apache_request_headers')) {
            return $header;
        }

        // Apache + PHP-FPM no siempre expone Authorization en $_SERVER.
        foreach (apache_request_headers() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * ¿Los eventos recibidos son los mismos que ya tiene guardados la sesión?
     * Sirve para distinguir un reenvío de una sesión nueva cuyo id se repitió
     * (el mismo conductor evaluado otra vez tras un reinicio del ESP32 sin hora).
     */
    private function sameEvents(int $sessionId, array $events): bool
    {
        $stmt = db()->prepare('SELECT event_number, time_ms FROM session_events WHERE session_id = :id ORDER BY event_number');
        $stmt->execute([':id' => $sessionId]);
        $stored = array_map(fn($r) => (int) $r['event_number'] . ':' . (int) $r['time_ms'], $stmt->fetchAll(\PDO::FETCH_ASSOC));
        $incoming = array_map(fn($e) => (int) $e['number'] . ':' . (int) $e['time_ms'], $events);
        sort($incoming);
        sort($stored);
        return $stored === $incoming;
    }

    private function authorized(string $header): bool
    {
        if ($header === '') return false;
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $matches) === 1) {
            return hash_equals(API_TOKEN, trim($matches[1]));
        }
        return hash_equals(API_TOKEN, trim($header));
    }

    private function required_array(array $data, string $key): array
    {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            $this->jsonResponse(400, ['ok' => false, 'error' => "$key es requerido"]);
        }
        return $data[$key];
    }

    private function required_string(array $data, string $key, int $maxLength): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) $this->jsonResponse(400, ['ok' => false, 'error' => "$key debe ser texto"]);
        $value = trim($value);
        if ($value === '' || strlen($value) > $maxLength) $this->jsonResponse(400, ['ok' => false, 'error' => "$key es invalido"]);
        return $value;
    }

    private function optional_string(array $data, string $key, int $maxLength): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) return null;
        if (!is_string($data[$key])) $this->jsonResponse(400, ['ok' => false, 'error' => "$key debe ser texto o null"]);
        $value = trim($data[$key]);
        return $value === '' ? null : substr($value, 0, $maxLength);
    }

    private function optional_uint(array $data, string $key, int $max): ?int
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') return null;
        $value = filter_var($data[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
        if ($value === false) $this->jsonResponse(400, ['ok' => false, 'error' => "$key debe ser un entero entre 0 y $max"]);
        return (int) $value;
    }

    private function required_uint(array $data, string $key, int $max): int
    {
        $value = $this->optional_uint($data, $key, $max);
        if ($value === null) $this->jsonResponse(400, ['ok' => false, 'error' => "$key es requerido"]);
        return $value;
    }

    private function optional_decimal(array $data, string $key, float $max): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') return null;
        if (!is_numeric($data[$key])) $this->jsonResponse(400, ['ok' => false, 'error' => "$key debe ser numerico"]);
        $value = (float) $data[$key];
        if ($value < 0 || $value > $max) $this->jsonResponse(400, ['ok' => false, 'error' => "$key esta fuera de rango"]);
        return number_format($value, 3, '.', '');
    }

    private function generate_external_session_id(int $length = 16): string
    {
        $bytes = random_bytes((int) ceil($length / 2));
        return strtoupper(substr(bin2hex($bytes), 0, $length));
    }

    private function parse_datetime(string $value): string
    {
        $dateTime = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$dateTime instanceof DateTimeImmutable || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'sesion.fecha debe usar formato YYYY-MM-DDTHH:MM:SS']);
        }
        return $dateTime->format('Y-m-d H:i:s');
    }

    /** Valores de relleno que la web del ESP32 manda cuando el campo está vacío. */
    private const PLACEHOLDERS = ['(sin nombre)', '(sin dni)', '(sin edad)', '(sin peso)', '(sin comentario)'];
    private const TRACTION_MODES = ['2H', '4H', '4L', 'Indefinido'];
    private const VALID_RESULTS = ['ACIERTO', 'ERROR', 'TIMEOUT'];
    private const VALID_STIMULI = ['Freno (LED)', 'Acelerador (LED)', 'Freno (Bocina)', 'Acelerador (Bocina)', 'Boton 1', 'Boton 2', 'Boton 3', 'Boton 4', '-'];

    private function isPlaceholder(?string $value): bool
    {
        return $value === null || in_array(mb_strtolower(trim($value)), self::PLACEHOLDERS, true);
    }

    /**
     * Ingesta de una sesión del ESP32 (POST /api/telemetry).
     *
     * Contrato (lo que arma subirDatosAlServidor() en ESP32/src/task_wifi.cpp):
     * {
     *   "sesion": {
     *     "id": "6750A1B2C3D4",             // opcional: id del ESP32, evita duplicados
     *     "fecha": "2026-12-01T10:30:00",
     *     "fecha_sincronizada": true,        // opcional
     *     "eventos": { "evento": [ { "numero": 1, "estimulo": "Freno (LED)",
     *                   "resultado": "ACIERTO|ERROR|TIMEOUT", "tiempo_ms": 420,
     *                   "modo_traccion": "2H" } ] },   // modo_traccion por evento: opcional
     *     "embrague": { "conteo": 12, "tiempo_total_s": 8.4,
     *                   "por_modo": { "2H": {"conteo": 4, "tiempo_s": 2.1}, ... } },  // por_modo opcional
     *     "conductor": { "nombre": "...", "dni": "...", "edad": 30, "peso": 80.5,
     *                    "comentario": "...", "modo_traccion": "4H" }
     *   }
     * }
     */
    public function ingest(): void
    {
        $this->requireMethod('POST');

        $authHeader = $this->authorizationHeader();
        if (!$this->authorized($authHeader)) {
            $this->jsonResponse(401, ['ok' => false, 'error' => 'Unauthorized']);
        }

        $rawBody = file_get_contents('php://input');
        if ($rawBody === false || trim($rawBody) === '') {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'JSON requerido']);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'JSON invalido']);
        }

        $session = $this->required_array($data, 'sesion');
        $participant = $this->required_array($session, 'conductor');
        $eventsWrapper = $this->required_array($session, 'eventos');
        $events = $eventsWrapper['evento'] ?? null;
        if (!is_array($events)) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'eventos.evento debe ser un array']);
        }

        $settings = new SettingsModel();
        $externalSessionId = $this->generate_external_session_id(20);

        // Id propio del ESP32 (sesion.id). Con él, reenviar la misma sesión no la duplica.
        $deviceSessionId = $this->optional_string($session, 'id', 64);
        if ($deviceSessionId !== null && !preg_match('/^[A-Za-z0-9_-]{1,32}$/', $deviceSessionId)) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'sesion.id invalido (solo letras, numeros, _ y -, max 32)']);
        }

        // Fecha: si el ESP32 no sincronizó NTP manda una fecha de 1970; en ese caso
        // se usa la hora del servidor para no romper los filtros por fecha.
        $testedAt = $this->parse_datetime($this->required_string($session, 'fecha', 19));
        $dateAdjusted = false;
        $minYear = (int) $settings->get('ingest_anio_minimo');
        if ((int) substr($testedAt, 0, 4) < $minYear || (array_key_exists('fecha_sincronizada', $session) && $session['fecha_sincronizada'] === false)) {
            error_log("Ingesta: fecha {$testedAt} no confiable (ESP32 sin NTP), se usa la hora del servidor");
            $testedAt = date('Y-m-d H:i:s');
            $dateAdjusted = true;
        }

        $participantName = $this->required_string($participant, 'nombre', 120);
        $participantDni = $this->required_string($participant, 'dni', 30);
        if ($this->isPlaceholder($participantName) || $this->isPlaceholder($participantDni)) {
            $this->jsonResponse(422, ['ok' => false, 'error' => 'Faltan nombre y DNI reales del conductor']);
        }
        $participantDni = preg_replace('/[\s.]/', '', $participantDni);
        $participantAge = $this->optional_uint($participant, 'edad', 120);
        $participantWeight = $this->optional_decimal($participant, 'peso', 300);
        $participantComment = $this->optional_string($participant, 'comentario', 65535);
        if ($this->isPlaceholder($participantComment)) {
            $participantComment = null;
        }
        $tractionModeSession = $this->optional_string($participant, 'modo_traccion', 20)
            ?? $this->optional_string($session, 'modo_traccion', 20)
            ?? 'Indefinido';
        if (!in_array($tractionModeSession, self::TRACTION_MODES, true)) {
            $tractionModeSession = 'Indefinido';
        }

        $clutch = $this->required_array($session, 'embrague');
        $clutchCount = $this->required_uint($clutch, 'conteo', 1000000);
        $clutchTotalTime = $this->optional_decimal($clutch, 'tiempo_total_s', 86400);
        if ($clutchTotalTime === null) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'embrague.tiempo_total_s es requerido']);
        }

        $clutchByMode = [];
        if (isset($clutch['por_modo']) && is_array($clutch['por_modo'])) {
            foreach ($clutch['por_modo'] as $mode => $values) {
                if (!in_array($mode, self::TRACTION_MODES, true) || !is_array($values)) {
                    continue;
                }
                $clutchByMode[$mode] = [
                    'count' => $this->optional_uint($values, 'conteo', 1000000) ?? 0,
                    'total_time_s' => (float) ($this->optional_decimal($values, 'tiempo_s', 86400) ?? 0),
                ];
            }
        }

        $normalizedEvents = [];
        foreach ($events as $event) {
            if (!is_array($event)) $this->jsonResponse(400, ['ok' => false, 'error' => 'Cada evento debe ser un objeto']);
            $result = $this->required_string($event, 'resultado', 20);
            if (!in_array($result, self::VALID_RESULTS, true)) $this->jsonResponse(400, ['ok' => false, 'error' => 'resultado debe ser ACIERTO, ERROR o TIMEOUT']);
            $stimulus = $this->required_string($event, 'estimulo', 80);
            if (!in_array($stimulus, self::VALID_STIMULI, true)) $this->jsonResponse(400, ['ok' => false, 'error' => "estimulo invalido: $stimulus"]);

            $eventTraction = $this->optional_string($event, 'modo_traccion', 20);
            if (!in_array($eventTraction, self::TRACTION_MODES, true)) $eventTraction = $tractionModeSession;

            $normalizedEvents[] = [
                'number' => $this->required_uint($event, 'numero', 1000000),
                'stimulus' => $stimulus,
                'result' => $result,
                'time_ms' => $this->required_uint($event, 'tiempo_ms', 600000),
                'traction_mode' => $eventTraction
            ];
        }

        $numbers = array_column($normalizedEvents, 'number');
        if (count($numbers) !== count(array_unique($numbers))) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'Hay eventos con numero repetido']);
        }

        $policy = (string) $settings->get('ingest_politica_duplicados');

        $pdo = db(); // Use raw PDO for transaction control across multiple models
        $pdo->beginTransaction();

        try {
            $sessionModel = new SessionModel();
            $eventModel = new EventModel();
            $clutchModel = new ClutchModel();

            $existing = $deviceSessionId !== null ? $sessionModel->findByDeviceSessionId($deviceSessionId, true) : null;

            // El ESP32 sin hora de internet arma el id con el tiempo desde que arrancó, así que
            // puede repetirse entre reinicios. Si el id coincide pero cambia la fecha y además
            // cambia el conductor o los eventos, no es un reenvío: es una sesión nueva con id repetido. Se guarda con un id
            // derivado (id + hash del DNI) para no descartarla y para que su propio reenvío
            // siga detectándose como duplicado.
            if ($existing !== null
                && (string) $existing['tested_at'] !== $testedAt
                && ((string) $existing['participant_dni'] !== $participantDni
                    || !$this->sameEvents((int) $existing['id'], $normalizedEvents))
            ) {
                $deviceSessionId = substr($deviceSessionId, 0, 21) . '-' . substr(md5($participantDni), 0, 10);
                $existing = $sessionModel->findByDeviceSessionId($deviceSessionId, true);
            }

            if ($existing !== null && $policy !== 'reemplazar') {
                // Reenvío de una sesión ya cargada: no se duplica.
                $pdo->commit();
                $this->jsonResponse(200, [
                    'ok' => true,
                    'duplicate' => true,
                    'action' => 'ignored',
                    'session_id' => (int) $existing['id'],
                    'external_session_id' => $existing['external_id'],
                    'participant_id' => (int) $existing['participant_id'],
                    'events_count' => (int) $existing['events_count'],
                ]);
            }

            $participantModel = new ParticipantModel();
            $participantId = $participantModel->getOrCreate($participantName, $participantDni);

            if ($existing !== null) {
                // Política "reemplazar": se actualizan datos, eventos y embrague.
                // El scoring y el perfil del instructor se conservan.
                $sessionId = (int) $existing['id'];
                $externalSessionId = $existing['external_id'];
                $sessionModel->replaceFromDevice($sessionId, $participantId, $testedAt, $participantAge, $participantWeight !== null ? (float) $participantWeight : null, $participantComment, $tractionModeSession);
                $eventModel->deleteBySession($sessionId);
                $clutchModel->deleteBySession($sessionId);
            } else {
                $sessionId = $sessionModel->create($externalSessionId, $participantId, $testedAt, $participantAge, $participantWeight !== null ? (float) $participantWeight : null, $participantComment, $tractionModeSession, $deviceSessionId);
            }

            foreach ($normalizedEvents as $ev) {
                $eventModel->create($sessionId, $ev['number'], $ev['stimulus'], $ev['result'], $ev['time_ms'], $ev['traction_mode']);
            }

            $clutchModel->create($sessionId, $clutchCount, (float) $clutchTotalTime);
            foreach ($clutchByMode as $mode => $values) {
                $clutchModel->createByMode($sessionId, $mode, $values['count'], $values['total_time_s']);
            }

            $pdo->commit();

            $this->jsonResponse($existing !== null ? 200 : 201, [
                'ok' => true,
                'duplicate' => $existing !== null,
                'action' => $existing !== null ? 'replaced' : 'created',
                'session_id' => $sessionId,
                'external_session_id' => $externalSessionId,
                'participant_id' => $participantId,
                'events_count' => count($normalizedEvents),
                'date_adjusted' => $dateAdjusted,
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Dos envíos simultáneos de la misma sesión: el índice único frena el segundo.
            if ($deviceSessionId !== null && (string) $e->getCode() === '23000') {
                $dup = (new SessionModel())->findByDeviceSessionId($deviceSessionId);
                if ($dup !== null) {
                    $this->jsonResponse(200, ['ok' => true, 'duplicate' => true, 'action' => 'ignored', 'session_id' => (int) $dup['id']]);
                }
            }
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal Server Error']);
        }
    }
}
