<?php
declare(strict_types=1);
require __DIR__ . '/guard.php';
?>
<!DOCTYPE html>
<html>
<head>
  <title>Store</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page bg-home">
  <a class="topLeft" href="home.php">Back</a>
  <a class="topRight" href="logout.php">Logout</a>

  <div class="card wide">
    <h2>Store</h2>
    <p><b>Kurdistan</b> skin costs <b>200</b> credits. Creating your own skin also costs <b>200</b> credits.</p>

    <div id="storeInfo"></div>

    <h3>Premade</h3>
    <div class="skins">
      <div class="skin">
        <div class="skinPreview" data-preview="kurdistan"></div>
        <div class="skinMeta">
          <div class="skinTitle">Kurdistan</div>
          <button data-skin="kurdistan">Buy 200</button>
        </div>
      </div>
    </div>

    <h3>Your Custom Skins</h3>
    <div id="customWrap" class="skins"></div>

    <div style="margin-top:16px; display:flex; gap:10px; flex-wrap:wrap;">
      <a class="secondaryBtn" href="create_skin.php">Create New Skin (200)</a>
    </div>
  </div>

<script>
function renderKurdistanPreview(el){
  // simple preview using gradients
  el.style.background = "linear-gradient(90deg, #d90000 0 33%, #ffffff 33% 66%, #0b8a2a 66% 100%)";
  el.style.borderRadius = "999px";
  el.style.border = "2px solid rgba(255,255,255,0.25)";
}

function renderCustomPreview(el, data){
  const c = (data && data.colors) ? data.colors : {};
  const head = c.head || "#ffd400";
  const neck = c.neck || "#d90000";
  const mid  = c.mid  || "#ffffff";
  const end  = c.end  || "#0b8a2a";
  const tail = c.tail || "#0b8a2a";
  el.style.background = `linear-gradient(90deg, ${head} 0 18%, ${neck} 18% 36%, ${mid} 36% 60%, ${end} 60% 82%, ${tail} 82% 100%)`;
  el.style.borderRadius = "999px";
  el.style.border = "2px solid rgba(255,255,255,0.25)";
}

async function loadMe(){
  const r = await fetch("api/me.php", {cache:"no-store"});
  const j = await r.json();

  document.getElementById("storeInfo").innerHTML =
    `<b>User:</b> ${j.user.username} &nbsp; | &nbsp; <b>Credits:</b> ${j.user.credits}`;

  const owned = new Set(j.owned_skins || []);
  const equipped = localStorage.getItem("equippedSkin") || "kurdistan";

  // premade button
  const premBtn = document.querySelector("button[data-skin='kurdistan']");
  if (owned.has("kurdistan")) {
    if (equipped === "kurdistan") {
      premBtn.textContent = "Selected";
      premBtn.disabled = true;
      premBtn.dataset.mode = "selected";
      premBtn.classList.add("btnSelected");
    } else {
      premBtn.textContent = "Select";
      premBtn.disabled = false;
      premBtn.dataset.mode = "select";
      premBtn.classList.add("btnOwned");
    }
  } else {
    premBtn.textContent = "Buy 200";
    premBtn.disabled = false;
    premBtn.dataset.mode = "buy";
  }

  // custom skins
  const wrap = document.getElementById("customWrap");
  wrap.innerHTML = "";
  const list = j.custom_skins || [];
  if (!list.length) {
    wrap.innerHTML = `<div style="opacity:0.85; padding:8px 2px;">No custom skins yet.</div>`;
  } else {
    for (const s of list) {
      const key = `custom_${s.id}`;
      const card = document.createElement("div");
      card.className = "skin";

      const prev = document.createElement("div");
      prev.className = "skinPreview";
      renderCustomPreview(prev, s.data);

      const meta = document.createElement("div");
      meta.className = "skinMeta";

      const title = document.createElement("div");
      title.className = "skinTitle";
      title.textContent = s.name || `Custom #${s.id}`;

      const btn = document.createElement("button");
      btn.dataset.skin = key;
      btn.textContent = (equipped === key) ? "Selected" : "Select";
      btn.disabled = (equipped === key);
      if (equipped === key) btn.classList.add("btnSelected");
      else btn.classList.add("btnOwned");

      btn.addEventListener("click", () => {
        localStorage.setItem("equippedSkin", key);
        loadMe();
      });

      meta.appendChild(title);
      meta.appendChild(btn);

      card.appendChild(prev);
      card.appendChild(meta);
      wrap.appendChild(card);
    }
  }

  // preview
  document.querySelectorAll(".skinPreview[data-preview='kurdistan']").forEach(renderKurdistanPreview);
}

async function buy(){
  const r = await fetch("api/buy_skin.php",{
    method:"POST",
    headers:{"Content-Type":"application/json"},
    body: JSON.stringify({skin_key:"kurdistan"})
  });
  const j = await r.json();
  if(!r.ok) alert(j.error || "Buy failed");
  loadMe();
}

document.querySelector("button[data-skin='kurdistan']")?.addEventListener("click", (e)=>{
  const btn = e.currentTarget;
  const mode = btn.dataset.mode || "buy";
  if (mode === "buy") buy();
  if (mode === "select") { localStorage.setItem("equippedSkin","kurdistan"); loadMe(); }
});

loadMe();
</script>
</body>
</html>
