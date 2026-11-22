const $ = (selector) => document.querySelector(selector);
const views = [$('#home'), $('#host-view'), $('#room-view')];
let code = '';
let hostMode = false;
let pollTimer;
let toastTimer;
const api = async (action, options = {}) => {
  const response = await fetch(`/index.php?action=${encodeURIComponent(action)}`, {
    ...options,
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.error || 'Something went wrong. Try again.');
  return data;
};
const show = (view) => {
  views.forEach((element) => element.classList.add('hidden'));
  view.classList.remove('hidden');
};
function toast(message) {
  const element = $('#toast');
  element.textContent = message;
  element.classList.add('visible');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => element.classList.remove('visible'), 3000);
}
function goHome() {
  clearInterval(pollTimer);
  code = '';
  hostMode = false;
  history.replaceState({}, '', '/');
  show($('#home'));
}
document.querySelectorAll('[data-home]').forEach((button) => button.addEventListener('click', goHome));
$('#host-open').addEventListener('click', () => show($('#host-view')));
async function openRoom(roomCode, asHost = false) {
  code = roomCode.toUpperCase();
  hostMode = asHost;
  $('#room-code').textContent = `ROOM ${code}`;
  $('#host-actions').classList.toggle('hidden', !hostMode);
  $('#waiting-hint').textContent = `Room ${code} is ready. Ask the host to start the clock!`;
  $('#answer-message').textContent = '';
  $('#answer-form').dataset.submitted = '';
  show($('#room-view'));
  history.replaceState({}, '', `/?room=${encodeURIComponent(code)}`);
  await refreshRoom();
  clearInterval(pollTimer);
  pollTimer = setInterval(refreshRoom, 1800);
}
function renderBoard(entries) {
  $('#entry-count').textContent = `${entries.length} ${entries.length === 1 ? 'player' : 'players'}`;
  const board = $('#leaderboard');
  if (!entries.length) {
    board.innerHTML = '<div class="empty-board"><span>⌁</span><strong>Waiting for the first answer</strong><small>Submissions appear here in real time.</small></div>';
    return;
  }
  board.replaceChildren(...entries.map((entry, index) => {
    const row = document.createElement('article');
    row.className = `leader-row${index < 3 ? ` rank-${index + 1}` : ''}`;
    const rank = document.createElement('span'); rank.className = 'rank'; rank.textContent = String(index + 1).padStart(2, '0');
    const person = document.createElement('div'); person.className = 'person';
    const name = document.createElement('strong'); name.textContent = entry.participant_name;
    const answer = document.createElement('span'); answer.textContent = entry.answer;
    person.append(name, answer);
    const time = document.createElement('span'); time.className = 'answer-time'; time.textContent = `${(Number(entry.elapsed_ms) / 1000).toFixed(2)}s`;
    row.append(rank, person, time);
    return row;
  }));
}
async function refreshRoom() {
  if (!code) return;
  try {
    const data = await api(`room&code=${encodeURIComponent(code)}`);
    $('#question-text').textContent = data.room.question;
    const started = data.room.started_at_ms !== null;
    $('#room-status').innerHTML = started ? '<i class="pulse"></i> Clock is live' : '<i class="pulse waiting"></i> Waiting to start';
    $('#host-actions').classList.toggle('hidden', !hostMode || started);
    $('#waiting-hint').classList.toggle('hidden', hostMode || started);
    $('#submit-button').disabled = !started || $('#answer-form').dataset.submitted === 'true';
    $('#answer-help').textContent = started ? 'Add your name and your best guess. Only speed matters here.' : 'The host is about to start the clock. Get ready!';
    renderBoard(data.submissions || []);
  } catch (error) {
    toast(error.message);
    clearInterval(pollTimer);
  }
}
$('#join-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const joinCode = $('#join-code').value.trim().toUpperCase();
  try { await openRoom(joinCode); } catch (error) { toast(error.message); }
});
$('#create-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.currentTarget.querySelector('button'); button.disabled = true;
  try {
    const result = await api('create', { method: 'POST', body: JSON.stringify({ question: $('#question').value.trim() }) });
    await openRoom(result.code, true);
  } catch (error) { toast(error.message); }
  finally { button.disabled = false; }
});
$('#start-button').addEventListener('click', async () => {
  try { await api('start', { method: 'POST', body: JSON.stringify({ code }) }); await refreshRoom(); }
  catch (error) { toast(error.message); }
});
$('#copy-button').addEventListener('click', async () => {
  const link = `${location.origin}/?room=${encodeURIComponent(code)}`;
  try { await navigator.clipboard.writeText(link); toast('Invite link copied!'); }
  catch { toast(`Share room code ${code}`); }
});
$('#answer-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = $('#submit-button'); button.disabled = true;
  $('#answer-message').textContent = 'Sending your answer…';
  try {
    await api('submit', { method: 'POST', body: JSON.stringify({ code, name: $('#player-name').value.trim(), answer: $('#answer').value.trim() }) });
    $('#answer-form').dataset.submitted = 'true';
    $('#answer-message').textContent = 'You’re on the board. Nice one!';
    $('#answer').value = '';
    await refreshRoom();
  } catch (error) {
    $('#answer-message').textContent = error.message;
    button.disabled = false;
  }
});
const initialRoom = new URLSearchParams(location.search).get('room');
if (initialRoom) openRoom(initialRoom.toUpperCase()).catch((error) => toast(error.message));
