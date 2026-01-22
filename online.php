<?php
declare(strict_types=1);
require __DIR__ . '/guard.php';
require __DIR__ . '/api/auth.php';
ensure_session_admin($pdo, (int)$_SESSION['user_id']);

$myRoom = null;
try {
  $rid = (int)($_SESSION['room_id'] ?? 0);
  if ($rid > 0) {
    $found = false;
    try {
      $st = $pdo->prepare('SELECT id, owner_id, allow_ai FROM rooms WHERE id = ? LIMIT 1');
      $st->execute([$rid]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if ($row) { $found = true; $myRoom = ['id'=>(int)$row['id'], 'owner_id'=>(int)$row['owner_id'], 'allow_ai'=>(int)($row['allow_ai'] ?? 1)]; }
    } catch (Throwable $e) {}
    if (!$found) {
      try {
        $st = $pdo->prepare('SELECT id, owner_user_id, ai_enabled FROM rooms WHERE id = ? LIMIT 1');
        $st->execute([$rid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) { $found = true; $myRoom = ['id'=>(int)$row['id'], 'owner_id'=>(int)$row['owner_user_id'], 'allow_ai'=>(int)($row['ai_enabled'] ?? 1)]; }
      } catch (Throwable $e) {}
    }
  }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Online Rooms</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page bg-home">
  <a class="topLeft" href="home.php">Back</a>
  <a class="topRight" href="logout.php">Logout</a>

  <div class="card wide">
    <h2>Online Rooms</h2>
    <p>Create a room with a numeric password (minimum 6 digits). Others can join using the same password.</p>

<?php if ($myRoom && ($myRoom['owner_id'] === (int)$_SESSION['user_id'] || !empty($_SESSION['is_admin']))): ?>
  <div class="subCard" style="margin-bottom:14px;">
    <h3>Your Room</h3>
    <div class="hint">Room ID: <b><?= (int)$myRoom['id'] ?></b></div>
    <label class="ai-toggle">
  <input type="checkbox" name="allow_ai" id="allow_ai">
  <span>Allow AI snakes</span>
</label>
    <button id="saveMyRoomAI">Save AI Setting</button>
    <button onclick="window.location.href='game.php?mode=online'">Rejoin Room</button>
    <div id="myRoomMsg" class="hint"></div>
  </div>
<?php endif; ?>

   <div class="grid2">
  <div class="subCard">
    <h3>Create Room</h3>

    <label class="lbl" for="createPass">Password (6+ digits)</label>
    <input
      id="createPass"
      inputmode="numeric"
      maxlength="20"
      placeholder="e.g. 123456"
    >

    <!-- AI toggle (fixed spacing & clarity) -->
    <label class="ai-toggle" for="createAI">
      <input id="createAI" type="checkbox" checked>
      <span>Allow AI snakes</span>
    </label>

    <button id="createBtn">Create</button>
    <p id="createMsg" class="hint"></p>
  </div>
</div>


      <div class="subCard">
        <h3>Join Room</h3>
        <label class="lbl">Password (6+ digits)</label>
        <input id="joinPass" inputmode="numeric" maxlength="20" placeholder="e.g. 123456">
        <button id="findBtn">Find Rooms</button>
        <div id="roomsList" class="roomsList"></div>
        <p id="joinMsg" class="hint"></p>
      </div>
    </div>
  </div>

<script>
window.ROOM_ID_FROM_SESSION = <?= ($myRoom ? (int)$myRoom['id'] : 0) ?>;
const el = {
  createPass: document.getElementById('createPass'),
  createAI: document.getElementById('createAI'),
  createBtn: document.getElementById('createBtn'),
  createMsg: document.getElementById('createMsg'),
  joinPass: document.getElementById('joinPass'),
  findBtn: document.getElementById('findBtn'),
  roomsList: document.getElementById('roomsList'),
  joinMsg: document.getElementById('joinMsg'),
};

function onlyDigits(v){ return (v||'').replace(/\D+/g,''); }

async function createRoom(){
  el.createMsg.textContent = '';
  const pass = onlyDigits(el.createPass.value);
  if (pass.length < 6) { el.createMsg.textContent = 'Password must be at least 6 digits.'; el.createMsg.className='err'; return; }
  el.createBtn.disabled = true;
  try{
    const r = await fetch('api/room_create.php',{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ password: pass, allow_ai: el.createAI.checked ? 1 : 0 })
    });
    const j = await r.json();
    if(!r.ok){ el.createMsg.textContent = j.error || 'Failed'; el.createMsg.className='err'; return; }
    window.location.href = 'game.php?mode=online';
  } finally {
    el.createBtn.disabled = false;
  }
}

async function findRooms(){
  el.joinMsg.textContent='';
  el.roomsList.innerHTML='';
  const pass = onlyDigits(el.joinPass.value);
  if (pass.length < 6) { el.joinMsg.textContent = 'Password must be at least 6 digits.'; el.joinMsg.className='err'; return; }
  el.findBtn.disabled = true;
  try{
    const r = await fetch('api/room_list.php',{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ password: pass })
    });
    const j = await r.json();
    if(!r.ok){ el.joinMsg.textContent = j.error || 'Failed'; el.joinMsg.className='err'; return; }
    const rooms = j.rooms || [];
    if(!rooms.length){ el.joinMsg.textContent = 'No active rooms found.'; el.joinMsg.className='hint'; return; }

    for(const room of rooms){
      const row = document.createElement('div');
      row.className = 'roomRow';
      const left = document.createElement('div');
      left.innerHTML = `<b>${room.owner || room.username || room.owner_username || ''}</b><div class="roomHint">AI: ${(room.allow_ai || room.ai_enabled) ? 'ON' : 'OFF'}</div>`;
      const btn = document.createElement('button');
      btn.textContent = 'Join';
      btn.addEventListener('click', ()=>joinRoom(room.id));
      row.appendChild(left);
      row.appendChild(btn);
      el.roomsList.appendChild(row);
    }
  } finally {
    el.findBtn.disabled = false;
  }
}

async function joinRoom(roomId){
  el.joinMsg.textContent='';
  try{
    const r = await fetch('api/room_join.php',{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ room_id: roomId })
    });
    const j = await r.json();
    if(!r.ok){ el.joinMsg.textContent = j.error || 'Failed'; el.joinMsg.className='err'; return; }
    window.location.href = 'game.php?mode=online';
  } catch(e){
    el.joinMsg.textContent = 'Network error';
    el.joinMsg.className='err';
  }
}

el.createBtn.addEventListener('click', createRoom);
el.findBtn.addEventListener('click', findRooms);
async function saveMyRoomAI(){
  const box = document.getElementById('myRoomAI');
  const msg = document.getElementById('myRoomMsg');
  if(!box || !msg) return;
  msg.textContent = '';
  try{
    const r = await fetch('api/room_update_ai.php',{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ room_id: window.ROOM_ID_FROM_SESSION || 0, allow_ai: box.checked ? 1 : 0 })
    });
    const j = await r.json();
    if(!r.ok){ msg.textContent = j.error || 'Failed'; msg.className='err'; return; }
    msg.textContent = 'Saved.';
    msg.className = 'hint';
  } catch(e){
    msg.textContent = 'Network error';
    msg.className = 'err';
  }
}
document.getElementById('saveMyRoomAI')?.addEventListener('click', (e)=>{ e.preventDefault(); saveMyRoomAI(); });
</script>
</body>
</html>
