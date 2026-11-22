const $ = (selector) => document.querySelector(selector);
const views = [$('#welcome'), $('#host-setup'), $('#room')];
let roomCode = null;
let isHost = false;
let roomData = null;
let refreshTimer = null;
let toastTimer = null;

function showView(view) {
  views.forEach((element) => element.classList.add('hidden'));
  view.classList.remove('hidden');
}
function showToast(message) {
  const toast = $('#toast');
  toast.textContent = message;
  toast.classList.add('visible');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove('visible'), 2800);
}
async function api(action, options = {}) {
  const response = await fetch(`/api/index.php?action=${encodeURIComponent(action)}`, {
    ...options,
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.error || 'Something went wrong. Please try again.');
  return data;
}
function home() {
  clearInterval(refreshTimer);
  roomCode = null;
  roomData = null;
  isHost = false;
  history.replaceState({}, '', '/');
  showView($('#welcome'));
}
function setRoomStatus(started) {
  const status = $('#room-status');
  status.innerHTML = started ? '<span class="live-dot"></span> Live now' : '<span class="live-dot waiting"></span> Waiting to start';
  $('#host-actions').classList.toggle('hidden', !isHost || started);
  $('#join-link-hint').classList.toggle('hidden', isHost || started);
  $('#submit-button').disabled = !started;
  $('#submit-description').textContent = started
    ? 'Enter your name and your best guess. Only your submission speed affects the leaderboard.'
    : 'The host will start the clock shortly. Get your name and answer ready!';
  if (started && !$('#submit-form').dataset.submitted) $('#answer').focus();
}
function renderLeaderboard(entries) {
  const container = $('#leaderboard');
  $('#entry-count').textContent = `${entries.length} ${entries.length === 1 ? 'entry' : 'entries'}`;
  if (!entries.length) {
    container.innerHTML = '<div class="empty-state"><span>⌁</span><strong>It’s quiet in here</strong><small>Submissions appear as soon as someone answers.</small></div>';
    return;
  }
  container.replaceChildren(...entries.map((entry, index) => {
    const row = document.createElement('article');
    row.className = `leader-row${index < 3 ? ` rank-${index + 1}` : ''}`;
    const rank = document.createElement('span');
    rank.className = 'rank'; rank.textContent = String(index + 1).padStart(2, '0');
    const identity = document.createElement('div'); identity.className = 'leader-identity';
    const name = document.createElement('strong'); name.textContent = entry.participant_name;
    const answer = document.createElement('span'); answer.textContent = entry.answer;
    identity.append(name, answer);
    const time = document.createElement('span'); time.className = 'elapsed'; time.textContent = `${Number(entry.elapsed_ms / 1000).toFixed(2)}s`;
    row.append(rank, identity, time);
    return row;
  }));
}
async function refreshRoom() {
  if (!roomCode) return;
  try {
    const data = await api(`room&code=${encodeURIComponent(roomCode)}`);
    roomData = data.room;
    $('#question-text').textContent = roomData.prompt;
    setRoomStatus(Boolean(roomData.started_at));
    renderLeaderboard(data.submissions || []);
  } catch (error) {
    showToast(error.message);
    clearInterval(refreshTimer);
  }
}
async function enterRoom(code, host = false) {
  roomCode = code.toUpperCase();
  isHost = host;
  $('#room-code').textContent = `ROOM ${roomCode}`;
  $('#host-actions').classList.toggle('hidden', !host);
  $('#join-link-hint').textContent = `Share this code with participants: ${roomCode}`;
  $('#join-link-hint').classList.toggle('hidden', host);
  $('#submit-message').textContent = '';
  $('#submit-form').dataset.submitted = '';
  showView($('#room'));
  history.replaceState({}, '', `/?room=${encodeURIComponent(roomCode)}`);
  await refreshRoom();
  clearInterval(refreshTimer);
  refreshTimer = setInterval(refreshRoom, 2500);
}

$('#show-host').addEventListener('click', () => showView($('#host-setup')));
document.querySelectorAll('[data-home]').forEach((button) => button.addEventListener('click', home));
$('#join-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const code = $('#join-code').value.trim().toUpperCase();
  try { await enterRoom(code); } catch (error) { showToast(error.message); }
});
$('#create-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.currentTarget.querySelector('button');
  button.disabled = true;
  try {
    const data = await api('create-room', { method: 'POST', body: JSON.stringify({ prompt: $('#prompt').value.trim() }) });
    await enterRoom(data.room.code, true);
  } catch (error) { showToast(error.message); }
  finally { button.disabled = false; }
});
$('#start-button').addEventListener('click', async () => {
  try {
    await api('start-room', { method: 'POST', body: JSON.stringify({ code: roomCode }) });
    await refreshRoom();
  } catch (error) { showToast(error.message); }
});
$('#copy-link').addEventListener('click', async () => {
  const url = `${location.origin}/?room=${encodeURIComponent(roomCode)}`;
  try {
    await navigator.clipboard.writeText(url);
    showToast('Join link copied!');
  } catch { showToast(`Share room code ${roomCode}`); }
});
$('#submit-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = $('#submit-button');
  button.disabled = true;
  $('#submit-message').textContent = 'Sending your answer…';
  try {
    await api('submit', { method: 'POST', body: JSON.stringify({
      code: roomCode,
      participant_name: $('#participant').value.trim(),
      answer: $('#answer').value.trim(),
    }) });
    $('#submit-form').dataset.submitted = 'true';
    $('#submit-message').textContent = 'Submitted! Your spot is on the board.';
    $('#answer').value = '';
    await refreshRoom();
  } catch (error) {
    $('#submit-message').textContent = error.message;
    button.disabled = false;
  }
});

const initialCode = new URLSearchParams(location.search).get('room');
if (initialCode) enterRoom(initialCode.toUpperCase()).catch((error) => showToast(error.message));
