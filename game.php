<?php
declare(strict_types=1);
require __DIR__ . '/guard.php';

$mode = (string)($_GET['mode'] ?? 'single');
if ($mode !== 'online') $mode = 'single';

$roomId = 0;
if ($mode === 'online') {
  $roomId = (int)($_SESSION['room_id'] ?? 0);
  if ($roomId <= 0) {
    header('Location: online.php');
    exit;
  }

  // Always refresh AI setting from DB (prevents NPCs showing when AI is OFF)
  try {
    $allowAI = null;

    // schema: allow_ai
    try {
      $st = $pdo->prepare('SELECT allow_ai FROM rooms WHERE id = ? LIMIT 1');
      $st->execute([$roomId]);
      $val = $st->fetchColumn();
      if ($val !== false) $allowAI = (int)$val;
    } catch (Throwable $e) {}

    // schema: ai_enabled
    if ($allowAI === null) {
      try {
        $st = $pdo->prepare('SELECT ai_enabled FROM rooms WHERE id = ? LIMIT 1');
        $st->execute([$roomId]);
        $val = $st->fetchColumn();
        if ($val !== false) $allowAI = (int)$val;
      } catch (Throwable $e) {}
    }

    if ($allowAI !== null) {
      $_SESSION['room_allow_ai'] = ((int)$allowAI === 1) ? 1 : 0;
    }
  } catch (Throwable $e) {}
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Snake Arena - Game</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>

<!-- HUD -->
<div id="hudPanel">
  <div><b>YOU</b></div>
  <div>Length: <span id="hudLength">10</span> ft</div>
  <div>Kills: <span id="hudKills">0</span></div>
  <div>Time: <span id="hudTime">0s</span></div>
  <div>Credits: <span id="hudCredits">0</span></div>
</div>

<div id="gameContainer">
  <canvas id="gameCanvas"></canvas>
</div>
<!-- Mobile joystick (shows only on phones via CSS) -->
<div id="mobileControls" aria-hidden="true">
  <div id="joystickBase">
    <div id="joystickKnob"></div>
  </div>
</div>


<!-- ONLY TWO BUTTONS -->
<button id="pauseBtn">Pause</button>
<button id="boostBtn">Boost</button>

<!-- PAUSE MENU OVERLAY -->
<div id="pauseOverlay">
  <div class="pauseCard">
    <h2>Paused</h2>

    <div class="pauseActions">
      <button class="pauseResume" id="resumeBtn">Resume</button>
      <button class="pauseQuit" id="quitBtn">Quit to Home</button>
      <button class="pauseStore" id="storeBtn">Store</button>
    </div>

    <div id="storeConfirm" class="confirmRow">
      <button class="confirmYes" id="confirmStoreYes">Yes, save & go</button>
      <button class="confirmNo" id="confirmStoreNo">No</button>
    </div>

   
  </div>
</div>

<script>
  window.GAME_MODE = <?= json_encode($mode) ?>;
  window.ROOM_ID = <?= (int)$roomId ?>;
  window.ROOM_ALLOW_AI = <?= (int)($_SESSION['room_allow_ai'] ?? 1) ?>;
</script>
<script src="game.js"></script>
</body>
</html>
