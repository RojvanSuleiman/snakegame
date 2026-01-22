<?php
declare(strict_types=1);
require __DIR__ . '/guard.php';
?>
<!DOCTYPE html>
<html>
<head>
  <title>Create Skin</title>
  <link rel="stylesheet" href="style.css">
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="page bg-home">
  <a class="topLeft" href="store.php">Back</a>
  <a class="topRight" href="logout.php">Logout</a>

  <div class="card wide">
    <h2>Create Your Skin</h2>
    <p>Cost: <b>200</b> credits</p>

    <div class="skinBuilder">
      <div class="builderLeft">
        <label>Skin Name</label>
        <input id="skinName" maxlength="32" placeholder="My Skin">

        <div class="grid2">
          <div>
            <label>Head</label>
            <input id="cHead" type="color" value="#ffd400">
          </div>
          <div>
            <label>Neck</label>
            <input id="cNeck" type="color" value="#d90000">
          </div>
          <div>
            <label>Mid</label>
            <input id="cMid" type="color" value="#ffffff">
          </div>
          <div>
            <label>End</label>
            <input id="cEnd" type="color" value="#0b8a2a">
          </div>
          <div>
            <label>Tail</label>
            <input id="cTail" type="color" value="#0b8a2a">
          </div>
        </div>

        <h3 style="margin-top:14px;">Sticker</h3>
        <div class="grid2">
          <div>
            <label>Sticker Type</label>
            <select id="stickerType">
              <option value="none">None</option>
              <option value="sun">Sun (Kurdistan)</option>
            </select>
          </div>
          <div>
            <label>Sticker Coloring</label>
            <select id="stickerMode">
              <option value="none">No color</option>
              <option value="fill">Fill whole sticker</option>
            </select>
          </div>
          <div>
            <label>Sticker Color</label>
            <input id="stickerColor" type="color" value="#ffd400">
          </div>
        </div>

        <button id="saveSkinBtn" style="margin-top:14px;">Create Skin (200)</button>
        <div id="msg" class="hint" style="margin-top:10px;"></div>
      </div>

      <div class="builderRight">
        <div class="previewTitle">Preview</div>
        <canvas id="preview" width="520" height="180" style="width:100%; max-width:520px;"></canvas>
        <div class="hint">This is a preview. In-game it will be a snake with a bigger head, eyes, smile and smaller tail.</div>
      </div>
    </div>
  </div>

<script>
const els = {
  name: document.getElementById('skinName'),
  head: document.getElementById('cHead'),
  neck: document.getElementById('cNeck'),
  mid: document.getElementById('cMid'),
  end: document.getElementById('cEnd'),
  tail: document.getElementById('cTail'),
  stType: document.getElementById('stickerType'),
  stMode: document.getElementById('stickerMode'),
  stColor: document.getElementById('stickerColor'),
  msg: document.getElementById('msg'),
  btn: document.getElementById('saveSkinBtn'),
};

const canvas = document.getElementById('preview');
const ctx = canvas.getContext('2d');

function drawSun(x,y,r, color){
  ctx.save();
  ctx.translate(x,y);
  ctx.fillStyle = color;
  for(let i=0;i<16;i++){
    ctx.rotate((Math.PI*2)/16);
    ctx.beginPath();
    ctx.moveTo(r*0.6,0);
    ctx.lineTo(r*1.1, r*0.18);
    ctx.lineTo(r*1.1,-r*0.18);
    ctx.closePath();
    ctx.fill();
  }
  ctx.beginPath();
  ctx.arc(0,0,r*0.55,0,Math.PI*2);
  ctx.fill();
  ctx.restore();
}

function preview(){
  ctx.clearRect(0,0,canvas.width,canvas.height);

  const colors = {
    head: els.head.value,
    neck: els.neck.value,
    mid: els.mid.value,
    end: els.end.value,
    tail: els.tail.value,
  };

  const y = 90;
  const segs = [colors.head, colors.neck, colors.mid, colors.end, colors.tail];
  const widths = [90, 90, 130, 110, 80];
  let x = 40;
  for(let i=0;i<segs.length;i++){
    ctx.fillStyle = segs[i];
    const w = widths[i];
    const h = (i===0?46:(i===4?26:34));
    const rr = h/2;
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(x, y-h/2, w, h, rr);
    else {
      // fallback (rare): simple rect
      ctx.rect(x, y-h/2, w, h);
    }
    ctx.fill();
    x += w - 6;
  }

  // eyes + smile on head
  ctx.fillStyle = "rgba(0,0,0,0.25)";
  ctx.beginPath(); ctx.arc(95, 78, 8, 0, Math.PI*2); ctx.fill();
  ctx.beginPath(); ctx.arc(125, 78, 8, 0, Math.PI*2); ctx.fill();
  ctx.fillStyle = "white";
  ctx.beginPath(); ctx.arc(93, 76, 4, 0, Math.PI*2); ctx.fill();
  ctx.beginPath(); ctx.arc(123, 76, 4, 0, Math.PI*2); ctx.fill();
  ctx.strokeStyle = "rgba(0,0,0,0.35)";
  ctx.lineWidth = 3;
  ctx.beginPath(); ctx.arc(110, 98, 18, 0.15*Math.PI, 0.85*Math.PI); ctx.stroke();

  if (els.stType.value === 'sun'){
    const mode = els.stMode.value;
    const col = els.stColor.value;
    if (mode === 'fill') drawSun(150, 92, 18, col);
    else drawSun(150, 92, 18, "rgba(0,0,0,0.0)");
  }
}

[els.head,els.neck,els.mid,els.end,els.tail,els.stType,els.stMode,els.stColor,els.name].forEach(e=>{
  e.addEventListener('input', preview);
  e.addEventListener('change', preview);
});
preview();

async function save(){
  els.btn.disabled = true;
  els.msg.textContent = "";
  els.msg.className = "hint";

  try{
    const payload = {
      name: (els.name.value.trim() || "My Skin"),
      colors: {
        head: els.head.value,
        neck: els.neck.value,
        mid:  els.mid.value,
        end:  els.end.value,
        tail: els.tail.value,
      },
      sticker: {
        type: els.stType.value,
        color_mode: els.stMode.value,
        color: els.stColor.value,
      }
    };

    const r = await fetch('api/create_skin.php', {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify(payload)
    });

    // If PHP fatal/error returns HTML, JSON parse will fail -> show useful message
    const text = await r.text();
    let j = null;
    try { j = JSON.parse(text); } catch(e) {}

    if(!r.ok){
      const msg = (j && j.error) ? j.error : ('Failed: ' + text.slice(0, 120));
      els.msg.textContent = msg;
      els.msg.className = 'err';
      return;
    }

    if(!j || !j.id){
      els.msg.textContent = 'Server error: Missing skin id';
      els.msg.className = 'err';
      return;
    }

    // auto-equip
    localStorage.setItem('equippedSkin', `custom_${j.id}`);
    window.location.href = 'store.php';
  } catch(e){
    els.msg.textContent = 'Network error';
    els.msg.className = 'err';
  } finally {
    els.btn.disabled = false;
  }
}

els.btn.addEventListener('click', (e)=>{ e.preventDefault(); save(); });
</script>
</body>
</html>
