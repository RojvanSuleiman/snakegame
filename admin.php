<?php
declare(strict_types=1);
require __DIR__ . '/guard.php';
if (empty($_SESSION['is_admin'])) { header('Location: home.php'); exit; }
require __DIR__ . '/api/db.php';

$users = $pdo->query('SELECT id, username FROM users ORDER BY username ASC')->fetchAll(PDO::FETCH_ASSOC);
$skins = [];
try {
  $skins = $pdo->query('SELECT cs.id, cs.name, u.username, cs.created_at FROM custom_skins cs JOIN users u ON u.id = cs.user_id WHERE cs.is_deleted = 0 ORDER BY cs.created_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  // Fallback if is_deleted column does not exist
  try {
    $skins = $pdo->query('SELECT cs.id, cs.name, u.username, cs.created_at FROM custom_skins cs JOIN users u ON u.id = cs.user_id ORDER BY cs.created_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e2) {
    $skins = [];
  }
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Admin Panel</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page bg-home">
  <a class="topLeft" href="home.php">Back</a>
  <a class="topRight" href="logout.php">Logout</a>

  <div class="card wide">
    <h2>Admin Panel</h2>
    <p style="opacity:0.9; margin-top:4px;">Ban users, remove custom skins, and change credits.</p>

    <div class="adminGrid">
      <div class="adminCard">
        <h3>Ban User</h3>
        <label>Choose user</label>
        <select id="banUser">
          <?php foreach ($users as $u): ?>
            <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['username']) ?></option>
          <?php endforeach; ?>
        </select>

        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:10px;">
          <div style="flex:1; min-width:160px;">
            <label>Temp ban (hours)</label>
            <input id="banHours" type="number" min="1" placeholder="e.g. 5">
          </div>
          <div style="flex:1; min-width:160px;">
            <label>Reason (optional)</label>
            <input id="banReason" type="text" maxlength="120" placeholder="Reason">
          </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:12px;">
          <button id="banTempBtn">Ban Temporarily</button>
          <button id="banPermBtn" class="danger">Ban Permanently</button>
          <button id="unbanBtn" class="secondary">Unban</button>
        </div>
        <div id="banMsg" class="hint"></div>
      </div>

      <div class="adminCard">
        <h3>Edit Credits</h3>
        <label>Choose user</label>
        <select id="creditUser">
          <?php foreach ($users as $u): ?>
            <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['username']) ?></option>
          <?php endforeach; ?>
        </select>
        <label style="margin-top:10px;">Credits</label>
        <input id="creditAmount" type="number" min="0" placeholder="0">
        <button id="creditSaveBtn" style="margin-top:12px;">Save Credits</button>
        <div id="creditMsg" class="hint"></div>
      </div>
    </div>

    <h3 style="margin-top:18px;">Custom Skins</h3>
    <div class="leaderTableWrap">
      <table class="leaderTable">
        <thead>
          <tr>
            <th>ID</th>
            <th>User</th>
            <th>Name</th>
            <th>Created</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$skins): ?>
            <tr><td colspan="5" style="text-align:center; opacity:0.8;">No custom skins</td></tr>
          <?php else: ?>
            <?php foreach ($skins as $s): ?>
              <tr>
                <td><?= (int)$s['id'] ?></td>
                <td><?= htmlspecialchars($s['username']) ?></td>
                <td><?= htmlspecialchars($s['name']) ?></td>
                <td><?= htmlspecialchars((string)$s['created_at']) ?></td>
                <td><button class="danger" onclick="removeSkin(<?= (int)$s['id'] ?>)">Remove</button></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<script>
async function post(url, body){
  const r = await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body: JSON.stringify(body)});
  const j = await r.json().catch(()=>({}));
  return {r,j};
}

// Ban
const banUser = document.getElementById('banUser');
const banHours = document.getElementById('banHours');
const banReason = document.getElementById('banReason');
const banMsg = document.getElementById('banMsg');

document.getElementById('banTempBtn').addEventListener('click', async ()=>{
  const hours = parseInt(banHours.value||'0',10);
  if(!hours || hours<1){ banMsg.textContent='Enter hours (min 1)'; return; }
  const {r,j} = await post('api/admin_ban.php',{user_id: parseInt(banUser.value,10), mode:'temp', hours, reason: banReason.value||''});
  banMsg.textContent = r.ok ? 'Temporary ban set' : (j.error||'Failed');
});

document.getElementById('banPermBtn').addEventListener('click', async ()=>{
  const {r,j} = await post('api/admin_ban.php',{user_id: parseInt(banUser.value,10), mode:'perm', reason: banReason.value||''});
  banMsg.textContent = r.ok ? 'Permanent ban set' : (j.error||'Failed');
});

document.getElementById('unbanBtn').addEventListener('click', async ()=>{
  const {r,j} = await post('api/admin_ban.php',{user_id: parseInt(banUser.value,10), mode:'unban'});
  banMsg.textContent = r.ok ? 'Unbanned' : (j.error||'Failed');
});

// Credits
const creditMsg = document.getElementById('creditMsg');
document.getElementById('creditSaveBtn').addEventListener('click', async ()=>{
  const amt = parseInt(document.getElementById('creditAmount').value||'0',10);
  const {r,j} = await post('api/admin_credits.php',{user_id: parseInt(document.getElementById('creditUser').value,10), credits: amt});
  creditMsg.textContent = r.ok ? 'Credits updated' : (j.error||'Failed');
});

async function removeSkin(id){
  if(!confirm('Remove this custom skin?')) return;
  const {r,j} = await post('api/admin_remove_skin.php',{skin_id:id});
  if(!r.ok){ alert(j.error||'Failed'); return; }
  location.reload();
}
</script>
</body>
</html>
