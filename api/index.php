<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function body(): array
{
    $decoded = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($decoded) ? $decoded : [];
}

function env_value(string $name): string
{
    $value = getenv($name);
    if (!$value) respond(503, ['error' => 'The database is not configured yet. Add the Supabase environment variables to your deployment.']);
    return $value;
}

function db_request(string $method, string $table, array $query = [], ?array $payload = null): array
{
    $base = rtrim(env_value('SUPABASE_URL'), '/');
    $key = env_value('SUPABASE_SERVICE_ROLE_KEY');
    $url = $base . '/rest/v1/' . $table;
    if ($query) $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    $headers = [
        'apikey: ' . $key,
        'Authorization: Bearer ' . $key,
        'Accept: application/json',
        'Content-Type: application/json',
        'Prefer: return=representation',
    ];
    $options = ['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'ignore_errors' => true,
        'timeout' => 10,
    ]];
    if ($payload !== null) $options['http']['content'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $response = @file_get_contents($url, false, stream_context_create($options));
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) $status = (int)$match[1];
    }
    if ($response === false || $status >= 500 || $status === 0) respond(502, ['error' => 'Could not reach the database. Please try again.']);
    $decoded = json_decode($response, true);
    if ($status >= 400) {
        if ($status === 404) return [];
        if ($status === 409) respond(409, ['error' => 'That room code is already in use. Please try again.']);
        error_log('Supabase request failed: ' . substr($response, 0, 500));
        respond(502, ['error' => 'The database could not complete that request. Please try again.']);
    }
    return is_array($decoded) ? $decoded : [];
}

function clean_text(mixed $value, int $maxLength): string
{
    if (!is_string($value)) return '';
    $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
    return mb_substr($value, 0, $maxLength, 'UTF-8');
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === 'create-room' && $method === 'POST') {
    $prompt = clean_text(body()['prompt'] ?? '', 240);
    if ($prompt === '') respond(422, ['error' => 'Please enter a question first.']);
    for ($attempt = 0; $attempt < 4; $attempt++) {
        $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
        $created = db_request('POST', 'quiz_rooms', [], ['code' => $code, 'prompt' => $prompt]);
        if ($created) respond(201, ['room' => $created[0]]);
    }
    respond(503, ['error' => 'Could not create a room. Please try again.']);
}

if ($action === 'room' && $method === 'GET') {
    $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($_GET['code'] ?? '')));
    if (strlen($code) !== 5) respond(422, ['error' => 'Enter a valid five-character room code.']);
    $rooms = db_request('GET', 'quiz_rooms', ['select' => 'code,prompt,created_at,started_at', 'code' => 'eq.' . $code, 'limit' => '1']);
    if (!$rooms) respond(404, ['error' => 'Room not found. Check the code and try again.']);
    $submissions = db_request('GET', 'quiz_submissions', [
        'select' => 'id,participant_name,answer,submitted_at,elapsed_ms',
        'room_code' => 'eq.' . $code,
        'order' => 'elapsed_ms.asc,submitted_at.asc',
        'limit' => '100',
    ]);
    respond(200, ['room' => $rooms[0], 'submissions' => $submissions]);
}

if ($action === 'start-room' && $method === 'POST') {
    $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)(body()['code'] ?? '')));
    if (strlen($code) !== 5) respond(422, ['error' => 'Invalid room code.']);
    $rooms = db_request('PATCH', 'quiz_rooms', ['code' => 'eq.' . $code, 'started_at' => 'is.null'], ['started_at' => gmdate('c')]);
    if (!$rooms) {
        $existing = db_request('GET', 'quiz_rooms', ['select' => 'code,started_at', 'code' => 'eq.' . $code, 'limit' => '1']);
        if (!$existing) respond(404, ['error' => 'Room not found.']);
        respond(200, ['room' => $existing[0]]);
    }
    respond(200, ['room' => $rooms[0]]);
}

if ($action === 'submit' && $method === 'POST') {
    $input = body();
    $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($input['code'] ?? '')));
    $name = clean_text($input['participant_name'] ?? '', 40);
    $answer = clean_text($input['answer'] ?? '', 160);
    if (strlen($code) !== 5 || $name === '' || $answer === '') respond(422, ['error' => 'Please enter a room code, your name, and an answer.']);
    $rooms = db_request('GET', 'quiz_rooms', ['select' => 'code,started_at', 'code' => 'eq.' . $code, 'limit' => '1']);
    if (!$rooms) respond(404, ['error' => 'Room not found. Check the code and try again.']);
    if (empty($rooms[0]['started_at'])) respond(409, ['error' => 'The host has not started the quiz yet.']);
    $submittedAt = microtime(true);
    $startAt = strtotime($rooms[0]['started_at']);
    $elapsedMs = max(0, (int)round(($submittedAt - $startAt) * 1000));
    $created = db_request('POST', 'quiz_submissions', [], [
        'room_code' => $code,
        'participant_name' => $name,
        'answer' => $answer,
        'elapsed_ms' => $elapsedMs,
        'submitted_at' => gmdate('c', (int)$submittedAt),
    ]);
    respond(201, ['submission' => $created[0] ?? null]);
}

respond(404, ['error' => 'Unknown API action.']);
