<?php
/**
 * Pruebas de QA del flujo ESP32 -> POST /api/telemetry.
 * Manda payloads con el mismo formato que arma ESP32/src/task_wifi.cpp
 * (subirDatosAlServidor) y verifica la respuesta.
 *
 * Uso (desde la carpeta php/, con Docker levantado):
 *   docker compose exec web php /database/qa_ingest.php
 * Opcional: URL y token
 *   docker compose exec web php /database/qa_ingest.php http://localhost/api/telemetry 123
 *
 * Los datos que crea usan DNI QA-xxxx (se limpian al volver a correr seed_qa.sql).
 */

$url = $argv[1] ?? 'http://localhost/api/telemetry';
$token = $argv[2] ?? (getenv('API_TOKEN') ?: '123');

function post(string $url, ?string $token, $body): array
{
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $raw, true) ?? ['raw' => $raw]];
}

/** Payload igual al del firmware actual. */
function payload(string $deviceId, string $dni, array $overrides = []): array
{
    $p = ['sesion' => [
        'id' => $deviceId,
        'fecha' => date('Y-m-d\TH:i:s'),
        'eventos' => ['evento' => [
            ['numero' => 1, 'estimulo' => 'Freno (LED)', 'resultado' => 'ACIERTO', 'tiempo_ms' => 430],
            ['numero' => 2, 'estimulo' => 'Acelerador (Bocina)', 'resultado' => 'ERROR', 'tiempo_ms' => 610],
            ['numero' => 3, 'estimulo' => 'Freno (Bocina)', 'resultado' => 'ERROR', 'tiempo_ms' => 8000],
            ['numero' => 4, 'estimulo' => 'Boton 2', 'resultado' => 'ACIERTO', 'tiempo_ms' => 520],
        ]],
        'embrague' => [
            'conteo' => 7, 'tiempo_total_s' => 4.2,
            'por_modo' => ['2H' => ['conteo' => 3, 'tiempo_s' => 1.5], '4H' => ['conteo' => 4, 'tiempo_s' => 2.7],
                           '4L' => ['conteo' => 0, 'tiempo_s' => 0], 'Indefinido' => ['conteo' => 0, 'tiempo_s' => 0]],
        ],
        'conductor' => ['nombre' => 'QA Ingesta ESP32', 'dni' => $dni, 'edad' => 41, 'peso' => 82.5,
                        'comentario' => 'Enviado por qa_ingest.php', 'modo_traccion' => '4H'],
    ]];
    return array_replace_recursive($p, $overrides);
}

$ok = 0;
$fail = 0;
function check(string $name, bool $cond, $detail = null): void
{
    global $ok, $fail;
    if ($cond) {
        $ok++;
        echo "  [OK]   $name\n";
    } else {
        $fail++;
        echo "  [FAIL] $name -> " . json_encode($detail, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

$device = 'QAING' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
echo "Probando $url (device id $device)\n";

[$c, $r] = post($url, $token, payload($device, 'QA-0101'));
check('1. Sesión nueva -> 201 created', $c === 201 && ($r['action'] ?? '') === 'created', [$c, $r]);
$sessionId = $r['session_id'] ?? null;

[$c, $r] = post($url, $token, payload($device, 'QA-0101'));
check('2. Reenvío de la misma sesión -> 200 duplicate (no duplica)', $c === 200 && !empty($r['duplicate']) && ($r['session_id'] ?? null) === $sessionId, [$c, $r]);

[$c, $r] = post($url, 'token-incorrecto', payload($device . 'X', 'QA-0101'));
check('3. Token inválido -> 401', $c === 401, [$c, $r]);

[$c, $r] = post($url, null, payload($device . 'Y', 'QA-0101'));
check('4. Sin header Authorization -> 401', $c === 401, [$c, $r]);

[$c, $r] = post($url, $token, '{json roto');
check('5. JSON inválido -> 400', $c === 400, [$c, $r]);

[$c, $r] = post($url, $token, payload($device . 'P', 'QA-0101', ['sesion' => ['conductor' => ['dni' => '(sin DNI)']]]));
check('6. DNI de relleno "(sin DNI)" -> 422', $c === 422, [$c, $r]);

$bad = payload($device . 'S', 'QA-0101');
$bad['sesion']['eventos']['evento'][0]['estimulo'] = 'Volante';
[$c, $r] = post($url, $token, $bad);
check('7. Estímulo desconocido -> 400', $c === 400, [$c, $r]);

$t = payload($device . 'T', 'QA-0102');
$t['sesion']['eventos']['evento'][2]['resultado'] = 'TIMEOUT';
$t['sesion']['eventos']['evento'][0]['modo_traccion'] = '4L';
[$c, $r] = post($url, $token, $t);
check('8. Resultado TIMEOUT y tracción por evento -> 201', $c === 201, [$c, $r]);

[$c, $r] = post($url, $token, payload($device . 'F', 'QA-0103', ['sesion' => ['fecha' => '1970-01-01T00:05:00']]));
check('9. Fecha 1970 (ESP32 sin NTP) -> 201 con date_adjusted', $c === 201 && !empty($r['date_adjusted']), [$c, $r]);

$noId = payload('x', 'QA-0104');
unset($noId['sesion']['id']);
[$c, $r] = post($url, $token, $noId);
check('10. Sin sesion.id (firmware viejo) -> 201', $c === 201, [$c, $r]);

$empty = payload($device . 'E', 'QA-0105');
$empty['sesion']['eventos']['evento'] = [];
[$c, $r] = post($url, $token, $empty);
check('11. Sesión sin eventos -> 201', $c === 201 && ($r['events_count'] ?? -1) === 0, [$c, $r]);

$dup = payload($device . 'D', 'QA-0106');
$dup['sesion']['eventos']['evento'][1]['numero'] = 1;
[$c, $r] = post($url, $token, $dup);
check('12. Eventos con número repetido -> 400', $c === 400, [$c, $r]);

[$c, $r] = post($url, $token, payload('QA0000000013', 'QA-0013'));
check('13. Participante eliminado vuelve a enviar -> 201 (se reactiva)', $c === 201, [$c, $r]);

echo "\nResultado: $ok OK, $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
