<?php

declare(strict_types=1);

function json_response(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean_text(mixed $value, int $maxLength): string
{
    if (!is_string($value)) return '';
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
    if (function_exists('mb_substr')) return mb_substr($text, 0, $maxLength, 'UTF-8');
    preg_match_all('/./us', $text, $characters);
    return implode('', array_slice($characters[0] ?? [], 0, $maxLength));
}

function database(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $directory = getenv('DATA_DIR') ?: (__DIR__ . '/data');
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create the database directory.');
    }
    $pdo = new PDO('sqlite:' . rtrim($directory, '/') . '/scoreboard.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE IF NOT EXISTS rooms (
        code TEXT PRIMARY KEY,
        question TEXT NOT NULL,
        created_at_ms INTEGER NOT NULL,
        started_at_ms INTEGER
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS submissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        room_code TEXT NOT NULL REFERENCES rooms(code) ON DELETE CASCADE,
        participant_name TEXT NOT NULL,
        answer TEXT NOT NULL,
        elapsed_ms INTEGER NOT NULL,
        submitted_at_ms INTEGER NOT NULL
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS submissions_leaderboard_idx ON submissions(room_code, elapsed_ms, submitted_at_ms)');
    return $pdo;
}

function request_body(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

function room_code(mixed $value): string
{
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)$value));
}

try {
    $db = database();
    $action = (string)($_GET['action'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'health') json_response(200, ['ok' => true]);

    if ($action === 'create' && $method === 'POST') {
        $question = clean_text(request_body()['question'] ?? '', 240);
        if ($question === '') json_response(422, ['error' => 'Add a question before creating your room.']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
            try {
                $statement = $db->prepare('INSERT INTO rooms (code, question, created_at_ms) VALUES (?, ?, ?)');
                $statement->execute([$code, $question, (int)round(microtime(true) * 1000)]);
                json_response(201, ['code' => $code]);
            } catch (PDOException $error) {
                if ($error->getCode() !== '23000' && !str_contains($error->getMessage(), 'UNIQUE')) throw $error;
            }
        }
        json_response(503, ['error' => 'Could not create a room. Please try again.']);
    }

    if ($action === 'room' && $method === 'GET') {
        $code = room_code($_GET['code'] ?? '');
        if (strlen($code) !== 5) json_response(422, ['error' => 'Enter a valid five-character room code.']);
        $statement = $db->prepare('SELECT code, question, created_at_ms, started_at_ms FROM rooms WHERE code = ?');
        $statement->execute([$code]);
        $room = $statement->fetch();
        if (!$room) json_response(404, ['error' => 'Room not found. Check the code and try again.']);
        $statement = $db->prepare('SELECT participant_name, answer, elapsed_ms FROM submissions WHERE room_code = ? ORDER BY elapsed_ms ASC, submitted_at_ms ASC LIMIT 100');
        $statement->execute([$code]);
        json_response(200, ['room' => $room, 'submissions' => $statement->fetchAll()]);
    }

    if ($action === 'start' && $method === 'POST') {
        $code = room_code(request_body()['code'] ?? '');
        if (strlen($code) !== 5) json_response(422, ['error' => 'Invalid room code.']);
        $statement = $db->prepare('UPDATE rooms SET started_at_ms = ? WHERE code = ? AND started_at_ms IS NULL');
        $statement->execute([(int)round(microtime(true) * 1000), $code]);
        $statement = $db->prepare('SELECT started_at_ms FROM rooms WHERE code = ?');
        $statement->execute([$code]);
        $room = $statement->fetch();
        if (!$room) json_response(404, ['error' => 'Room not found.']);
        json_response(200, ['started_at_ms' => (int)$room['started_at_ms']]);
    }

    if ($action === 'submit' && $method === 'POST') {
        $input = request_body();
        $code = room_code($input['code'] ?? '');
        $name = clean_text($input['name'] ?? '', 40);
        $answer = clean_text($input['answer'] ?? '', 160);
        if (strlen($code) !== 5 || $name === '' || $answer === '') json_response(422, ['error' => 'Enter your name and answer first.']);
        $statement = $db->prepare('SELECT started_at_ms FROM rooms WHERE code = ?');
        $statement->execute([$code]);
        $room = $statement->fetch();
        if (!$room) json_response(404, ['error' => 'Room not found. Check the code and try again.']);
        if ($room['started_at_ms'] === null) json_response(409, ['error' => 'The host has not started the clock yet.']);
        $now = (int)round(microtime(true) * 1000);
        $statement = $db->prepare('INSERT INTO submissions (room_code, participant_name, answer, elapsed_ms, submitted_at_ms) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([$code, $name, $answer, max(0, $now - (int)$room['started_at_ms']), $now]);
        json_response(201, ['ok' => true]);
    }

    if ($action !== '') json_response(404, ['error' => 'Unknown action.']);
} catch (Throwable $error) {
    error_log('Scoreboard error: ' . $error->getMessage());
    if (isset($_GET['action']) && $_GET['action'] !== '') json_response(500, ['error' => 'Something went wrong. Please try again.']);
    http_response_code(500);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#10192c">
  <title>Scoreboard — Play it fast</title>
  <meta name="description" content="A bright, simple live quiz scoreboard for workshops and small groups.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/styles.css">
</head>
<body>
  <header class="topbar"><a class="brand" href="/"><span class="brand-mark">S</span>scoreboard<span class="brand-period">.</span></a><span class="top-note"><i class="pulse"></i> WORKSHOP QUIZ</span></header>
  <main class="page">
    <section id="home" class="home-view">
      <div class="hero"><div class="hero-copy"><span class="eyebrow"><i class="tiny-star">✳</i> MADE FOR YOUR NEXT WORKSHOP</span><h1>Ready.<br>Set.<br><em>Answer!</em></h1><p>Ask a question, share the room, and see who answers first. No accounts, no fuss — just a little friendly competition.</p><div class="hero-foot"><span class="avatars"><i>✦</i><i>↗</i><i>☺</i></span><span>Great with small groups<br><strong>Fast, fun, and easy to run.</strong></span></div></div><div class="hero-art" aria-hidden="true"><div class="sun-disc"></div><div class="art-card card-back"><span>YOUR TEAM</span><b>Beatles</b><i>♪</i></div><div class="art-card card-front"><span>TIME TO ANSWER</span><b>0.84<span>s</span></b><small>Nice and quick!</small></div><span class="art-star star-one">✳</span><span class="art-star star-two">✦</span><div class="art-dots"></div></div></div>
      <div class="action-grid"><button id="host-open" class="action-card host-card" type="button"><span class="action-icon">✎</span><span class="action-copy"><small>FOR THE HOST</small><strong>Start a new quiz</strong><span>Write a question and start the clock.</span></span><span class="action-arrow">↗</span></button><form id="join-form" class="action-card join-card"><span class="action-icon join-icon">⌁</span><span class="action-copy"><label for="join-code"><small>FOR PARTICIPANTS</small><strong>Join a quiz</strong><span>Enter the room code from your host.</span></label></span><span class="join-input-wrap"><input id="join-code" placeholder="ROOM CODE" maxlength="5" autocomplete="off" required><button aria-label="Join room" type="submit">→</button></span></form></div>
      <p class="home-note"><span>✦</span> The answer doesn't have to be right. The fastest wins!</p>
    </section>

    <section id="host-view" class="panel hidden"><button class="back-button" data-home type="button">← Back</button><div class="panel-icon">✎</div><span class="eyebrow">LET'S SET THE SCENE</span><h2>What’s the question?</h2><p class="panel-intro">Keep it short, say it out loud, and let the race begin.</p><form id="create-form"><label for="question">Your quiz question</label><textarea id="question" maxlength="240" rows="3" placeholder="What is the English word for gunung?" required></textarea><button class="primary-button" type="submit">Create my room <span>↗</span></button></form></section>

    <section id="room-view" class="room-layout hidden"><div class="room-main"><div class="room-bar"><button class="back-button" data-home type="button">← Home</button><span id="room-status" class="status-pill"><i class="pulse waiting"></i> Waiting to start</span></div><div class="question-card"><div class="question-card-top"><span>THE QUESTION</span><span id="room-code" class="room-code"></span></div><h2 id="question-text"></h2><div id="host-actions" class="host-actions hidden"><button id="start-button" class="primary-button" type="button">Start the clock <span>↗</span></button><button id="copy-button" class="secondary-button" type="button">Copy invite link</button></div><p id="waiting-hint" class="waiting-hint hidden"></p></div><div class="board-heading"><div><span class="eyebrow">FASTEST FINGERS FIRST</span><h2>Leaderboard <span>✳</span></h2></div><span id="entry-count" class="entry-count">0 players</span></div><div id="leaderboard" class="leaderboard"><div class="empty-board"><span>⌁</span><strong>Waiting for the first answer</strong><small>Submissions appear here in real time.</small></div></div></div><aside class="answer-card"><div class="answer-card-top"><span class="eyebrow">YOUR MOMENT</span><span>✦</span></div><div class="answer-heading"><span>✍</span><h3>Jump in!</h3></div><p id="answer-help">Add your name and your best guess. Only speed matters here.</p><form id="answer-form"><label for="player-name">Name or team</label><input id="player-name" maxlength="40" placeholder="e.g. Beatles" autocomplete="name" required><label for="answer">Your answer</label><input id="answer" maxlength="160" placeholder="Type whatever comes to mind…" required><button id="submit-button" class="primary-button" type="submit" disabled>Send it! <span>→</span></button></form><p id="answer-message" class="answer-message" role="status" aria-live="polite"></p><div class="answer-foot"><span>◷</span> Wrong answers welcome. Slow answers… less so.</div></aside></section>
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
  </main>
  <footer><span>Made for curious minds <b>✳</b></span><span>Answer fast. Have fun.</span></footer>
  <script src="/app.js" defer></script>
</body>
</html>
