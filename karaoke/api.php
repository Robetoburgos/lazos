<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$dataFile = __DIR__ . '/sala_karaoke.json';

// Inicializar archivo JSON si no existe
if (!file_exists($dataFile)) {
    $initial = [
        'queue' => [],
        'rankings' => [],
        'updatedAt' => time()
    ];
    file_put_contents($dataFile, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $content = file_get_contents($dataFile);
    echo $content ?: json_encode(['queue' => [], 'rankings' => [], 'updatedAt' => time()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'JSON inválido']);
        exit;
    }

    // Lectura y escritura segura con bloqueo de archivo
    $fp = fopen($dataFile, 'c+');
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $current = json_decode($raw, true) ?: ['queue' => [], 'rankings' => []];

        $action = $input['action'] ?? 'sync';

        if ($action === 'add_queue' && isset($input['item'])) {
            $current['queue'][] = $input['item'];
        } elseif ($action === 'shift_queue') {
            array_shift($current['queue']);
        } elseif ($action === 'remove_queue' && isset($input['index'])) {
            array_splice($current['queue'], (int)$input['index'], 1);
        } elseif ($action === 'add_score' && isset($input['entry'])) {
            $current['rankings'][] = $input['entry'];
            usort($current['rankings'], function ($a, $b) {
                return ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
            });
        } elseif ($action === 'clear_rankings') {
            $current['rankings'] = [];
        }

        $current['updatedAt'] = time();

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);

        echo json_encode($current, JSON_UNESCAPED_UNICODE);
    } else {
        fclose($fp);
        http_response_code(503);
        echo json_encode(['error' => 'Servidor ocupado, reintenta']);
    }
    exit;
}