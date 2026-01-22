// Helpful during development; comment out if you don't want alerts.
window.addEventListener("error", (e) => console.error(e));

// ==========================
// Snake Arena Battle - FULL
// ==========================

const IS_STATIC_SITE = location.hostname.includes("onrender.com");

const ONLINE = !IS_STATIC_SITE && navigator.onLine;

const API_BASE = ONLINE
  ? "https://snakegame-ta46.onrender.com"
  : null;

// Optional: log once (you can remove later)
console.log("Game mode:", ONLINE ? "ONLINE" : "OFFLINE");

// 🔴 ADD THIS FUNCTION (GLOBAL HELPER)
function countRealPlayers(players) {
  return players.filter(p => !p.is_npc).length;
}

const canvas = document.getElementById("gameCanvas");
const ctx = canvas.getContext("2d");

// --- UI Elements (must exist in game.php) ---
const overlay = document.getElementById("overlay");       // optional
const startBtn = document.getElementById("startBtn");     // optional

const joystickBase = document.getElementById("joystickBase");
const joystickKnob = document.getElementById("joystickKnob");

const pauseBtn = document.getElementById("pauseBtn");
const boostBtn = document.getElementById("boostBtn");

// HUD
const hudLength  = document.getElementById("hudLength");
const hudKills   = document.getElementById("hudKills");
const hudTime    = document.getElementById("hudTime");
const hudCredits = document.getElementById("hudCredits");

// --- Pause UI Overlay (must exist in game.php) ---
const pauseOverlay     = document.getElementById("pauseOverlay");
const resumeBtn        = document.getElementById("resumeBtn");
const quitBtn          = document.getElementById("quitBtn");
const storeBtn         = document.getElementById("storeBtn");
const storeConfirm     = document.getElementById("storeConfirm");
const confirmStoreYes  = document.getElementById("confirmStoreYes");
const confirmStoreNo   = document.getElementById("confirmStoreNo");

// Canvas resetTransform fallback (prevents rare "black" bugs)
function resetCanvasTransform() {
  if (typeof ctx.resetTransform === "function") ctx.resetTransform();
  else ctx.setTransform(1, 0, 0, 1, 0, 0);
}
function requestRoomDeleteIfEmpty() {
  if (!ONLINE) return;
  if (!currentRoomId) return;

  fetch("api/room_delete_if_empty.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ room_id: currentRoomId })
  });
}
window.addEventListener("beforeunload", () => requestRoomDeleteIfEmpty());
// --- Resize ---
function fitCanvas() {
  canvas.width = window.innerWidth;
  canvas.height = window.innerHeight;
}
fitCanvas();
window.addEventListener("resize", fitCanvas);

// ==========================
// Settings
// ==========================
const ARENA_SIZE = 1400;
const WALL_LINE = 10;

const BODY_RADIUS = 5;
const HIT_RADIUS = 10;

const SEG_SPACING = 6;
const MAX_PELLETS_PER_DROP = 22;

const NPC_COUNT = 6;
const EFFECTIVE_NPC_COUNT =
  (window.GAME_MODE === 'online' && Number(window.ROOM_ALLOW_AI || 0) === 0)
    ? 0
    : NPC_COUNT;

const NPC_SPEED = 0.72;
const NPC_WALL_AVOID = 140;
const NPC_AGGRESSION = 0.05;

const SAFE_SPAWN_DIST = 60;
const WALL_SPAWN_MARGIN = 120;

// boost
const BOOST_MULT = 1.15;
const BOOST_DRAIN_DISTANCE = 20;
const BOOST_DRAIN_PERCENT = 0.01;

// background (optional)
canvas.style.backgroundImage = "url('arena.jpg')";
canvas.style.backgroundSize = "cover";
canvas.style.backgroundPosition = "center";
canvas.style.backgroundRepeat = "no-repeat";

// ==========================
// Runtime state
// ==========================
let paused = false;
let boostHeld = false;
let started = false;

let timeAlive = 0;
let kills = 0;
let baseCredits = 0;
let username = "";

// Mode
const GAME_MODE = (window.GAME_MODE === 'online') ? 'online' : 'single';
const ROOM_ID = Number(window.ROOM_ID || 0);
const ROOM_ALLOW_AI = Number(window.ROOM_ALLOW_AI || 1);

// Online multiplayer state
const remotePlayers = new Map(); // user_id -> snake-like object
let lastSyncAt = 0;

// Skins
const ownedSkins = new Set();
const customSkinDefs = new Map();
let equippedSkinKey = localStorage.getItem("equippedSkin") || "kurdistan";

function isCustomKey(k) { return typeof k === 'string' && k.startsWith('custom_'); }

// ==========================
// Helpers
// ==========================
function dist(x1, y1, x2, y2) { return Math.hypot(x1 - x2, y1 - y2); }
function rand(min, max) { return Math.random() * (max - min) + min; }
function randInt(min, max) { return Math.floor(Math.random() * (max - min + 1)) + min; }
function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

function randomNiceColor(){
  const r = randInt(50, 230);
  const g = randInt(50, 230);
  const b = randInt(50, 230);
  return `rgb(${r},${g},${b})`;
}

function formatTime(totalSeconds) {
  let s = Math.max(0, Math.floor(totalSeconds));
  const d = Math.floor(s / 86400); s %= 86400;
  const h = Math.floor(s / 3600);  s %= 3600;
  const m = Math.floor(s / 60);    s %= 60;

  const parts = [];
  if (d) parts.push(`${d}d`);
  if (h || d) parts.push(`${h}h`);
  if (m || h || d) parts.push(`${m}m`);
  parts.push(`${s}s`);
  return parts.join(" ");
}

// camera: ALWAYS show the full arena and all 4 walls
function applyArenaTransform() {
  const scale = Math.min(canvas.width / ARENA_SIZE, canvas.height / ARENA_SIZE);
  const ox = (canvas.width - ARENA_SIZE * scale) / 2;
  const oy = (canvas.height - ARENA_SIZE * scale) / 2;
  ctx.setTransform(scale, 0, 0, scale, ox, oy);
}

// convert screen coords to arena coords (for mouse/touch steering)
function screenToArena(px, py) {
  const scale = Math.min(canvas.width / ARENA_SIZE, canvas.height / ARENA_SIZE);
  const ox = (canvas.width - ARENA_SIZE * scale) / 2;
  const oy = (canvas.height - ARENA_SIZE * scale) / 2;
  return { x: (px - ox) / scale, y: (py - oy) / scale };
}

// ==========================
// Pause + Boost
// ==========================
function openPauseMenu(){
  paused = true;
  if (pauseBtn) pauseBtn.textContent = "Resume";
  if (pauseOverlay) pauseOverlay.classList.add("show");
  if (storeConfirm) storeConfirm.style.display = "none";
}
function closePauseMenu(){
  paused = false;
  if (pauseBtn) pauseBtn.textContent = "Pause";
  if (pauseOverlay) pauseOverlay.classList.remove("show");
}

pauseBtn?.addEventListener("click", () => (paused ? closePauseMenu() : openPauseMenu()));
resumeBtn?.addEventListener("click", () => closePauseMenu());

quitBtn?.addEventListener("click", async () => {
  requestRoomDeleteIfEmpty();
  if (typeof saveRun === "function") await saveRun();
  window.location.href = "home.php";
});


storeBtn?.addEventListener("click", () => { if (storeConfirm) storeConfirm.style.display = "flex"; });
confirmStoreNo?.addEventListener("click", () => { if (storeConfirm) storeConfirm.style.display = "none"; });

confirmStoreYes?.addEventListener("click", async () => {
  if (typeof saveRun === "function") await saveRun();
  window.location.href = "store.php";
});

boostBtn?.addEventListener("mousedown", () => boostHeld = true);
boostBtn?.addEventListener("mouseup", () => boostHeld = false);
boostBtn?.addEventListener("mouseleave", () => boostHeld = false);
boostBtn?.addEventListener("touchstart", (e) => { e.preventDefault(); boostHeld = true; }, { passive:false });
boostBtn?.addEventListener("touchend", () => boostHeld = false);

// ==========================
// Game Objects
// ==========================
function makeSnake(isPlayer) {
  const len = isPlayer ? 10 : randInt(8, 17);
  const skinKey = isPlayer ? equippedSkinKey : "npc_" + Math.random().toString(16).slice(2);

  const s = {
    isPlayer,
    isRemote: false,       // for remote human players
    username: "",
    name: isPlayer ? "YOU" : "NPC",
    x: ARENA_SIZE / 2,
    y: ARENA_SIZE / 2,
    dirX: 1,
    dirY: 0,
    speed: isPlayer ? 1.0 : NPC_SPEED,
    lengthFt: len,
    alive: true,
    body: [],
    sprintTravel: 0,
    aiTimer: randInt(60, 160),
    skinKey,
    npcColors: isPlayer ? null : {
      a: randomNiceColor(),
      b: randomNiceColor(),
      c: randomNiceColor(),
      d: randomNiceColor(),
    },
    lastSeen: performance.now(),
  };
  s.body = [{ x: s.x, y: s.y }];
  return s;
}

const player = makeSnake(true);
let npcs = [];
let pellets = [];

// ==========================
// ONLINE: shared pellets (food) via server
// ==========================
const IS_ONLINE = (GAME_MODE === 'online' && ROOM_ID > 0);
const sharedPellets = new Map(); // id -> {id,x,y,value}
let pendingDrops = []; // [{x,y,value}] queued to send to server

function rebuildPelletsFromShared(){
  if (!IS_ONLINE) return;
  pellets = Array.from(sharedPellets.values()).map(p => ({
    id: p.id,
    x: p.x,
    y: p.y,
    valueFt: p.value,
    unreachable: false,
    shared: true
  }));
}

let lastPelletSync = 0;
const PELLET_SYNC_INTERVAL = 150; // ms

async function eatSharedPellet(pelletId){
  if (!ONLINE) return; // 🔴 FIX (was IS_ONLINE)

  // optimistic: remove locally now
  sharedPellets.delete(pelletId);
  rebuildPelletsFromShared();

  const now = Date.now();
  if (now - lastPelletSync < PELLET_SYNC_INTERVAL) return;
  lastPelletSync = now;

  try{
    await fetch("api/pellet_eat.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ pellet_id: pelletId })
    });
  }catch(e){
    // ignore network hiccups; next sync will re-add if it still exists
  }
}

function queueDrops(drops){
  if (!ONLINE) return; // 🔴 FIX (was IS_ONLINE)
  if (!Array.isArray(drops)) return;

  for (const d of drops){
    if (!d) continue;
    pendingDrops.push({ x: d.x, y: d.y, value: d.value });
  }
}

// ==========================
// Account + Owned Skins
// ==========================
async function loadMe() {
  if (!ONLINE) return;

  try {
    const r = await fetch("api/me.php", { cache: "no-store" });
    if (!r.ok) return;
    const j = await r.json();
    username = j.user.username || "";
    baseCredits = parseInt(j.user.credits || 0, 10);

    ownedSkins.clear?.();
    if (Array.isArray(j.owned_skins)) for (const k of j.owned_skins) ownedSkins.add(k);

    customSkinDefs.clear();
    if (Array.isArray(j.custom_skins)) {
      for (const cs of j.custom_skins) {
        const key = `custom_${cs.id}`;
        customSkinDefs.set(key, cs.data || {});
      }
    }
  } catch (e) {}
}
loadMe();

// ==========================
// Start
// ==========================
function markStarted() {
  if (!started) {
    started = true;
    if (overlay) overlay.style.display = "none";
  }
}
startBtn?.addEventListener("click", () => markStarted());

// time only counts after started
setInterval(() => {
  if (started && !paused && player.alive) timeAlive++;
}, 1000);

// ==========================
// Controls
// ==========================
let joyActive = false;
let joyDX = 0;
let joyDY = 0;

function resetKnob() {
  joyActive = false;
  joyDX = 0;
  joyDY = 0;
  if (joystickKnob) joystickKnob.style.transform = "translate(-50%,-50%)";
}
function joystickCenter() {
  const r = joystickBase.getBoundingClientRect();
  return { cx: r.left + r.width/2, cy: r.top + r.height/2, radius: r.width*0.35 };
}
function setKnob(dx, dy, radius) {
  const len = Math.hypot(dx, dy);
  let cx = dx, cy = dy;
  if (len > radius) { cx = (dx/len)*radius; cy = (dy/len)*radius; }

  joystickKnob.style.transform = `translate(calc(-50% + ${cx}px), calc(-50% + ${cy}px))`;
  const n = Math.hypot(cx, cy);
  if (n > 6) { joyDX = cx/n; joyDY = cy/n; }
  else { joyDX = 0; joyDY = 0; }
}

if (joystickBase && joystickKnob) {
  joystickBase.addEventListener("touchstart", (e) => {
    e.preventDefault();
    joyActive = true;
    markStarted();
    const t = e.touches[0];
    const { cx, cy, radius } = joystickCenter();
    setKnob(t.clientX - cx, t.clientY - cy, radius);
  }, { passive:false });

  joystickBase.addEventListener("touchmove", (e) => {
    e.preventDefault();
    if (!joyActive) return;
    const t = e.touches[0];
    const { cx, cy, radius } = joystickCenter();
    setKnob(t.clientX - cx, t.clientY - cy, radius);
  }, { passive:false });

  joystickBase.addEventListener("touchend", (e) => { e.preventDefault(); resetKnob(); }, { passive:false });
  joystickBase.addEventListener("touchcancel", (e) => { e.preventDefault(); resetKnob(); }, { passive:false });
}

const keys = {};
document.addEventListener("keydown", (e) => {
  keys[e.key.toLowerCase()] = true;
  const k = e.key.toLowerCase();
  if (["w","a","s","d","arrowup","arrowdown","arrowleft","arrowright"].includes(k)) markStarted();
});
document.addEventListener("keyup", (e) => keys[e.key.toLowerCase()] = false);

let pointerDown = false;
let pointerX = 0, pointerY = 0;

canvas.addEventListener("mousedown", (e) => { pointerDown = true; setPointer(e); markStarted(); });
canvas.addEventListener("mousemove", (e) => { if (pointerDown) setPointer(e); });
document.addEventListener("mouseup", () => pointerDown = false);

canvas.addEventListener("touchstart", (e) => { pointerDown = true; setPointerTouch(e); markStarted(); }, { passive:false });
canvas.addEventListener("touchmove", (e) => { if (pointerDown) setPointerTouch(e); }, { passive:false });
canvas.addEventListener("touchend", () => pointerDown = false);

function setPointer(e) {
  const r = canvas.getBoundingClientRect();
  pointerX = e.clientX - r.left;
  pointerY = e.clientY - r.top;
}
function setPointerTouch(e) {
  e.preventDefault();
  const r = canvas.getBoundingClientRect();
  pointerX = e.touches[0].clientX - r.left;
  pointerY = e.touches[0].clientY - r.top;
}

function updatePlayerDirection() {
  if (joyActive && (Math.abs(joyDX) + Math.abs(joyDY) > 0.05)) {
    player.dirX = joyDX;
    player.dirY = joyDY;
    return;
  }

  let dx = 0, dy = 0;
  if (keys["arrowup"] || keys["w"]) dy -= 1;
  if (keys["arrowdown"] || keys["s"]) dy += 1;
  if (keys["arrowleft"] || keys["a"]) dx -= 1;
  if (keys["arrowright"] || keys["d"]) dx += 1;

  if (dx || dy) {
    const d = Math.hypot(dx, dy);
    player.dirX = dx / d;
    player.dirY = dy / d;
    return;
  }

  if (pointerDown) {
    const p = screenToArena(pointerX, pointerY);
    const vx = p.x - player.x;
    const vy = p.y - player.y;
    const d = Math.hypot(vx, vy);
    if (d > 0.01) {
      player.dirX = vx / d;
      player.dirY = vy / d;
    }
  }
}

// ==========================
// Safe spawn + empty space
// ==========================
function getPlayerLoopPolygon() {
  if (player.body.length < 140) return null;
  const head = player.body[0];
  const tail = player.body[player.body.length - 1];
  if (dist(head.x, head.y, tail.x, tail.y) > 24) return null;

  const step = Math.max(1, Math.floor(player.body.length / 120));
  const poly = [];
  for (let i = 0; i < player.body.length; i += step) poly.push(player.body[i]);
  return poly.length >= 10 ? poly : null;
}

function pointInPolygon(x, y, poly) {
  let inside = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const xi = poly[i].x, yi = poly[i].y;
    const xj = poly[j].x, yj = poly[j].y;
    const intersect = ((yi > y) !== (yj > y)) &&
      (x < (xj - xi) * (y - yi) / ((yj - yi) || 1e-9) + xi);
    if (intersect) inside = !inside;
  }
  return inside;
}

function isPointNearBodies(x, y, extra = 0) {
  for (let i = 0; i < player.body.length; i += 2) {
    const p = player.body[i];
    if (dist(x, y, p.x, p.y) < SAFE_SPAWN_DIST + extra) return true;
  }
  for (const bot of npcs) {
    for (let i = 0; i < bot.body.length; i += 2) {
      const p = bot.body[i];
      if (dist(x, y, p.x, p.y) < SAFE_SPAWN_DIST + extra) return true;
    }
  }
  if (dist(x, y, player.x, player.y) < SAFE_SPAWN_DIST + extra) return true;
  for (const bot of npcs) {
    if (dist(x, y, bot.x, bot.y) < SAFE_SPAWN_DIST + extra) return true;
  }
  return false;
}

function findEmptySpawn() {
  const loopPoly = getPlayerLoopPolygon();
  for (let attempt = 0; attempt < 260; attempt++) {
    const x = rand(WALL_SPAWN_MARGIN, ARENA_SIZE - WALL_SPAWN_MARGIN);
    const y = rand(WALL_SPAWN_MARGIN, ARENA_SIZE - WALL_SPAWN_MARGIN);

    if (isPointNearBodies(x, y, 0)) continue;
    if (loopPoly && pointInPolygon(x, y, loopPoly)) continue;
    return { x, y };
  }
  return { x: ARENA_SIZE / 2 + rand(-150, 150), y: ARENA_SIZE / 2 + rand(-150, 150) };
}

function spawnNPC() {
  const bot = makeSnake(false);
  const pos = findEmptySpawn();
  bot.x = pos.x;
  bot.y = pos.y;

  const a = Math.random() * Math.PI * 2;
  bot.dirX = Math.cos(a);
  bot.dirY = Math.sin(a);
  bot.body = [{ x: bot.x, y: bot.y }];
  npcs.push(bot);
}

// initial NPCs
while (npcs.length < EFFECTIVE_NPC_COUNT) spawnNPC();

// ==========================
// Death + pellets + growth
// ==========================
function respawnPlayer(){
  const pos = findEmptySpawn();
  player.alive = true;
  player.lengthFt = 10;
  player.x = pos.x;
  player.y = pos.y;
  const a = Math.random() * Math.PI * 2;
  player.dirX = Math.cos(a);
  player.dirY = Math.sin(a);
  player.body = [{ x: player.x, y: player.y }];
  player.sprintTravel = 0;
  boostHeld = false;
}

let respawning = false;

function dieSnake(s) {
  if (!s.alive) return;
  s.alive = false;

  const value = Math.max(1, Math.floor(s.lengthFt));
  dropPelletsSafe(s.x, s.y, value);

  // NPCs just disappear after death (their food stays as pellets)
  if (s !== player) return;

  // PLAYER death
  if (!ONLINE) { // 🔴 FIXED (was IS_ONLINE)
    if (!runSaved) {
      runSaved = true;
      endRunAndSave("You died!");
    }
    return;
  }

  // ONLINE: no page reload. Quick respawn so you can steal your own pellets.
  if (respawning) return;
  respawning = true;

  paused = true;
  // tiny delay so other clients can receive your "dead position" pellets drop
  setTimeout(() => {
    respawnPlayer();
    paused = false;
    started = true;
    respawning = false;
  }, 1200);
}

function dropPelletsSafe(x, y, valueFt) {
  // Build the same pellets everywhere; in ONLINE mode we send drops to the server
  // so everyone sees the same food and anyone can steal it (including you after respawn).
  const pelletCount = clamp(Math.floor(valueFt / 2), 6, MAX_PELLETS_PER_DROP);
  const loopPoly = getPlayerLoopPolygon();
  const drops = [];

  for (let i = 0; i < pelletCount; i++) {
    const ang = Math.random() * Math.PI * 2;
    const r = 14 + Math.random() * 34;
    let px = clamp(x + Math.cos(ang) * r, 16, ARENA_SIZE - 16);
    let py = clamp(y + Math.sin(ang) * r, 16, ARENA_SIZE - 16);

    // if pellet ends up inside player's closed loop, move it outside so it can be claimed
    if (loopPoly && pointInPolygon(px, py, loopPoly)) {
      const relocated = findNearestFreeOutsideLoop(px, py, loopPoly);
      if (relocated) {
        px = relocated.x;
        py = relocated.y;
      } else {
        // offline fallback: mark unreachable so NPCs ignore it
        if (!IS_ONLINE) pellets.push({ x: px, y: py, valueFt: 1, unreachable: true });
        continue;
      }
    }

    // If it's on top of bodies, relocate to empty spawn
    if (isPointNearBodies(px, py, -25)) {
      const pos = findEmptySpawn();
      px = pos.x; py = pos.y;
    }

    const v = Math.max(1, Math.floor(valueFt / pelletCount));
    drops.push({ x: px, y: py, value: v });

    if (!IS_ONLINE) {
      pellets.push({ x: px, y: py, valueFt: v, unreachable: false });
    }
  }

  if (IS_ONLINE && drops.length) {
    queueDrops(drops);
  }

  return drops;
}

// ==========================
// Movement
// ==========================
function moveSnake(s, isPlayer) {
  let spd = s.speed;

  if (isPlayer && boostHeld) {
    spd *= BOOST_MULT;
    s.sprintTravel += spd;
    if (s.sprintTravel >= BOOST_DRAIN_DISTANCE) {
      s.sprintTravel = 0;
      s.lengthFt = Math.max(5, s.lengthFt * (1 - BOOST_DRAIN_PERCENT));
    }
  }

  const nx = s.x + s.dirX * spd;
  const ny = s.y + s.dirY * spd;

  if (nx <= 0 || nx >= ARENA_SIZE || ny <= 0 || ny >= ARENA_SIZE) {
    dieSnake(s);
    return;
  }

  s.x = nx; s.y = ny;

  const head = s.body[0];
  if (!head || dist(head.x, head.y, s.x, s.y) >= SEG_SPACING) {
    s.body.unshift({ x: s.x, y: s.y });
  }

  const maxPoints = Math.floor((s.lengthFt * 10) / SEG_SPACING);
  while (s.body.length > maxPoints) s.body.pop();
}

// ==========================
// Collisions (NPC ONLY)
// (remote players are VISUAL ONLY for now)
// ==========================
function headHitsBody(headSnake, bodySnake) {
  const start = 10;
  for (let i = start; i < bodySnake.body.length; i++) {
    const p = bodySnake.body[i];
    if (dist(headSnake.x, headSnake.y, p.x, p.y) < HIT_RADIUS) return true;
  }
  return false;
}

function handleCollisions() {

  // =========================
  // HUMAN vs HUMAN
  // =========================
  for (const other of remotePlayers.values()) {
    if (!other || !other.alive) continue;
    if (!Array.isArray(other.body) || other.body.length < 5) continue;

    // MY head hits THEIR body => I DIE
    if (headHitsBody(player, other)) {
      dieSnake(player);
      return;
    }

    // THEIR head hits MY body => THEY DIE (I GET KILL)
    if (headHitsBody(other, player)) {
      dieSnake(other);
      kills++; // ✅ HUMAN KILL COUNTS
    }
  }

  // =========================
  // HUMAN vs NPC
  // =========================

  // MY head hits NPC body => I DIE
  for (const bot of npcs) {
    if (!bot.alive) continue;
    if (headHitsBody(player, bot)) {
      dieSnake(player);
      return;
    }
  }

  // NPC head hits MY body => NPC DIES (I GET KILL)
  for (const bot of npcs) {
    if (!bot.alive) continue;
    if (headHitsBody(bot, player)) {
      dieSnake(bot);
      kills++; // ✅ NPC KILL COUNTS
    }
  }

  // =========================
  // NPC vs NPC
  // =========================
  for (let i = 0; i < npcs.length; i++) {
    const a = npcs[i];
    if (!a.alive) continue;

    for (let j = 0; j < npcs.length; j++) {
      if (i === j) continue;
      const b = npcs[j];
      if (!b.alive) continue;

      if (headHitsBody(a, b)) {
        dieSnake(a);
        break;
      }
    }
  }

  // =========================
  // PLAYER LOOP KILLS NPCs
  // =========================
  const loopPoly = getPlayerLoopPolygon();
  if (loopPoly) {
    for (const bot of npcs) {
      if (!bot.alive) continue;
      if (pointInPolygon(bot.x, bot.y, loopPoly)) {
        dieSnake(bot);
        kills++; // ✅ COUNTS
      }
    }
  }

  // =========================
  // EAT PELLETS (FOOD)
  // =========================

  // PLAYER eats
  pellets = pellets.filter(p => {
    if (p.unreachable) return true;

    if (dist(player.x, player.y, p.x, p.y) < 18) {
      player.lengthFt += p.valueFt;

      // ONLINE shared pellet: remove globally
      if (p.shared && typeof p.id === 'number') {
        eatSharedPellet(p.id);
      }
      return false;
    }
    return true;
  });

  // NPCs eat
  for (const bot of npcs) {
    if (!bot.alive) continue;

    pellets = pellets.filter(p => {
      if (p.unreachable) return true;

      if (dist(bot.x, bot.y, p.x, p.y) < 18) {
        bot.lengthFt += p.valueFt;

        if (p.shared && typeof p.id === 'number') {
          eatSharedPellet(p.id);
        }
        return false;
      }
      return true;
    });
  }

  // =========================
  // CLEANUP / RESPAWN NPCs
  // =========================
  npcs = npcs.filter(b => b.alive);
  while (npcs.length < EFFECTIVE_NPC_COUNT) spawnNPC();
}

function npcAI(bot) {
  if (bot.x < NPC_WALL_AVOID) bot.dirX = Math.abs(bot.dirX);
  if (bot.y < NPC_WALL_AVOID) bot.dirY = Math.abs(bot.dirY);
  if (bot.x > ARENA_SIZE - NPC_WALL_AVOID) bot.dirX = -Math.abs(bot.dirX);
  if (bot.y > ARENA_SIZE - NPC_WALL_AVOID) bot.dirY = -Math.abs(bot.dirY);

  bot.aiTimer--;

  const reachable = pellets.filter(p => !p.unreachable);
  if (reachable.length > 0 && Math.random() < 0.22) {
    let best = reachable[0];
    let bestD = dist(bot.x, bot.y, best.x, best.y);
    for (let i = 1; i < reachable.length; i++) {
      const f = reachable[i];
      const d = dist(bot.x, bot.y, f.x, f.y);
      if (d < bestD) { bestD = d; best = f; }
    }
    steerTowards(bot, best.x, best.y);
  } else if (bot.aiTimer <= 0) {
    bot.aiTimer = randInt(80, 220);

    if (Math.random() < NPC_AGGRESSION) {
      if (Math.random() < 0.55) steerTowards(bot, player.x, player.y);
      else if (npcs.length > 1) {
        const other = npcs[randInt(0, npcs.length - 1)];
        if (other !== bot) steerTowards(bot, other.x, other.y);
      }
    } else {
      const a = Math.random() * Math.PI * 2;
      bot.dirX = Math.cos(a);
      bot.dirY = Math.sin(a);
    }
  }

  const d = Math.hypot(bot.dirX, bot.dirY);
  if (d > 0.01) { bot.dirX /= d; bot.dirY /= d; }
}

// ==========================
// Draw
// ==========================
function drawArena() {
  ctx.strokeStyle = "white";
  ctx.lineWidth = WALL_LINE;
  ctx.strokeRect(0, 0, ARENA_SIZE, ARENA_SIZE);
}

function drawPellets() {
  ctx.fillStyle = "orange";
  for (const p of pellets) {
    if (p.unreachable) continue;
    ctx.beginPath();
    ctx.arc(p.x, p.y, 8, 0, Math.PI * 2);
    ctx.fill();
  }
}

function segmentColor(def, t01) {
  if (def.type === 'kurdistan') {
    const band = Math.floor((t01 * 12)) % 3;
    if (band === 0) return '#d90000';
    if (band === 1) return '#ffffff';
    return '#0b8a2a';
  }
  if (def.type === 'custom') {
    const c = (def.data && def.data.colors) ? def.data.colors : {};
    const head = c.head || '#ffd400';
    const neck = c.neck || '#d90000';
    const mid  = c.mid  || '#ffffff';
    const end  = c.end  || '#0b8a2a';
    const tail = c.tail || end;
    if (t01 < 0.18) return head;
    if (t01 < 0.36) return neck;
    if (t01 < 0.62) return mid;
    if (t01 < 0.82) return end;
    return tail;
  }
  const d = def.data || {};
  if (t01 < 0.25) return d.a || '#ffd400';
  if (t01 < 0.50) return d.b || '#d90000';
  if (t01 < 0.75) return d.c || '#ffffff';
  return d.d || '#0b8a2a';
}

function drawFace(x, y, angle, radius) {
  ctx.save();
  ctx.translate(x, y);
  ctx.rotate(angle);

  ctx.fillStyle = '#ffffff';
  ctx.beginPath();
  ctx.arc(radius * 0.55, -radius * 0.35, radius * 0.35, 0, Math.PI * 2);
  ctx.arc(radius * 0.55,  radius * 0.35, radius * 0.35, 0, Math.PI * 2);
  ctx.fill();

  ctx.fillStyle = '#000000';
  ctx.beginPath();
  ctx.arc(radius * 0.65, -radius * 0.35, radius * 0.17, 0, Math.PI * 2);
  ctx.arc(radius * 0.65,  radius * 0.35, radius * 0.17, 0, Math.PI * 2);
  ctx.fill();

  ctx.strokeStyle = 'rgba(0,0,0,0.7)';
  ctx.lineWidth = Math.max(2, radius * 0.15);
  ctx.beginPath();
  ctx.arc(radius * 0.15, 0, radius * 0.55, -0.5, 0.5);
  ctx.stroke();

  ctx.restore();
}

function drawSnake(s) {
  const body = s.body;
  if (!body || body.length === 0) return;

  // Resolve skin
  let def = null;
  if (s.skinKey === 'kurdistan') {
    def = { type: 'kurdistan' };
  } else if (isCustomKey(s.skinKey) && customSkinDefs.has(s.skinKey)) {
    def = { type: 'custom', data: customSkinDefs.get(s.skinKey) };
  } else if (s.npcColors) {
    def = { type: 'npc', data: s.npcColors };
  } else {
    def = { type: 'npc', data: { a:'#ffd400', b:'#d90000', c:'#ffffff', d:'#0b8a2a' } };
  }

  // Draw segments
  for (let i = body.length - 1; i >= 0; i--) {
    const p = body[i];
    const t = i / Math.max(1, body.length - 1);
    const radius = (i === 0) ? (BODY_RADIUS * 2.2) : (BODY_RADIUS * (0.7 + (1 - t) * 0.6));
    ctx.fillStyle = segmentColor(def, t);
    ctx.beginPath();
    ctx.arc(p.x, p.y, radius, 0, Math.PI * 2);
    ctx.fill();
  }

  const head = body[0];
  const angle = Math.atan2(s.dirY, s.dirX);
  drawFace(head.x, head.y, angle, BODY_RADIUS * 2.2);

  // Label
  ctx.fillStyle = "white";
  ctx.font = "18px Arial";
  const label = (s === player) ? "YOU" : (s.username || s.name || "");
  if (label) ctx.fillText(label, head.x + 12, head.y - 12);
}

// ==========================
// HUD + Save
// ==========================
function updateHUD() {
  if (hudLength)  hudLength.textContent  = Math.floor(player.lengthFt);
  if (hudKills)   hudKills.textContent   = kills;
  if (hudTime)    hudTime.textContent    = formatTime(timeAlive);
  if (hudCredits) hudCredits.textContent = (baseCredits + kills).toString();
}

let saving = false;
async function saveRun() {
  if (!ONLINE) return;        
  if (saving) return;

  saving = true;
  try {
    await fetch("api/save_run.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        kills,
        time_seconds: timeAlive,
        length_ft: Math.floor(player.lengthFt),
        mode: GAME_MODE,
      })
    });
  } catch (e) {
  } finally {
    saving = false;
  }
}

async function endRunAndSave(msg) {
  paused = true;
  await saveRun();
  alert(msg);
  location.reload();
}

window.addEventListener("beforeunload", () => {
  try {
    const payload = JSON.stringify({
      kills,
      time_seconds: timeAlive,
      length_ft: Math.floor(player.lengthFt),
      mode: GAME_MODE
    });
    navigator.sendBeacon("api/save_run.php", payload);
  } catch (e) {}
});

// ==========================
// ONLINE ROOM SYNC
// ==========================
async function syncRoom() {
  if (!IS_ONLINE || paused) return;

  // if you're dead we still sync a bit (so drops can be sent), but we don't spam
  const canSendState = player && typeof player.x === 'number';

  const dropsToSend = pendingDrops.length ? pendingDrops.splice(0, pendingDrops.length) : [];

  try {
    const res = await fetch("api/room_sync.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        state: canSendState ? {
          x: player.x,
          y: player.y,
          dirX: player.dirX,
          dirY: player.dirY,
          body: player.body.slice(0, 160),
          alive: !!player.alive,
          skinKey: equippedSkinKey
        } : null,
        drops: dropsToSend
      })
    });

    if (!res.ok) return;
    const data = await res.json();
    if (!data || !data.ok) return;

    // Update remote players (other humans)
    if (Array.isArray(data.players)) {
      for (const p of data.players) {
        let s = remotePlayers.get(p.user_id);
        if (!s) {
          s = makeSnake(false);
          s.isPlayer = false;
          s.name = p.username;
          s.username = p.username;
          remotePlayers.set(p.user_id, s);
        }

        const st = p.state || {};
        if (Array.isArray(st.body)) s.body = st.body;
        if (typeof st.x === "number") s.x = st.x;
        if (typeof st.y === "number") s.y = st.y;
        if (typeof st.dirX === "number") s.dirX = st.dirX;
        if (typeof st.dirY === "number") s.dirY = st.dirY;
        if (typeof st.skinKey === "string") s.skinKey = st.skinKey;
        s.alive = st.alive !== false;
      }

      const aliveIds = new Set(data.players.map(p => p.user_id));
      for (const id of remotePlayers.keys()) {
        if (!aliveIds.has(id)) remotePlayers.delete(id);
      }
    }

    // Shared pellets from server
    if (Array.isArray(data.pellets)) {
      sharedPellets.clear();
      for (const p of data.pellets) {
        if (!p) continue;
        const id = Number(p.id);
        if (!Number.isFinite(id)) continue;
        sharedPellets.set(id, { id, x: Number(p.x), y: Number(p.y), value: Number(p.value || 1) });
      }
      rebuildPelletsFromShared();
    }

    // Keep AI setting in sync (server is source of truth)
    if (typeof data.allow_ai === 'boolean') {
      window.ROOM_ALLOW_AI = data.allow_ai ? 1 : 0;
    }
  } catch (e) {
    // ignore
  }
}

// ==========================
// Game start behavior
// ==========================
if (overlay) overlay.style.display = "flex";
if (startBtn) startBtn.textContent = "Start";

// ==========================
// MAIN LOOP
// ==========================
function tick() {
  // update
  if (started && !paused && player.alive) {
    updatePlayerDirection();

    // move local player + NPCs
    moveSnake(player, true);
    for (const bot of npcs) {
      if (!bot.alive) continue;
      npcAI(bot);
      moveSnake(bot, false);
    }

    handleCollisions();
    updateHUD();

    // online sync ~10x/second AFTER movement
    if (GAME_MODE === 'online') {
      const now = performance.now();
      if (now - lastSyncAt > 100) {
        lastSyncAt = now;
        syncRoom();
      }
    }
  } else {
    updateHUD();
  }

  // draw
  resetCanvasTransform();
  ctx.clearRect(0, 0, canvas.width, canvas.height);
  applyArenaTransform();

  drawArena();
  drawPellets();

  // draw order: local -> remote -> npcs (so you always see yourself)
  drawSnake(player);

  for (const s of remotePlayers.values()) {
    if (s && s.alive) drawSnake(s);
  }

  for (const bot of npcs) drawSnake(bot);

  requestAnimationFrame(tick);
}
tick();
