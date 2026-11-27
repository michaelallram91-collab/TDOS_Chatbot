<?php
/**
 * Admin-Dashboard – Übersicht über den Quest-Fortschritt aller Schüler.
 *
 * Zeigt:
 *  - Gesamtstatistik (User gesamt, fertig, offen)
 *  - Pro Quest, wie viele User sie erledigt haben
 *  - Eine Tabelle mit jedem User und dessen Fortschritt
 *
 * Login: Benutzername + Passwort (aus config.php -> 'admin').
 * Aufruf: admin.php
 */

require __DIR__ . '/lib/helpers.php';

session_start();

$config = loadConfig();
$adminCfg = $config['admin'] ?? ['username' => 'admin', 'password' => ''];

$error = null;
$loggedIn = !empty($_SESSION['admin_logged_in']);

/* ---------- Login ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if ($user !== '' && hash_equals((string)$adminCfg['username'], $user) && hash_equals((string)$adminCfg['password'], $pass)) {
        $_SESSION['admin_logged_in'] = true;
        $loggedIn = true;
    } else {
        $error = 'Ungültiger Benutzername oder falsches Passwort.';
    }
}

/* ---------- Logout ---------- */
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_logged_in']);
    session_destroy();
    header('Location: admin.php');
    exit;
}

$quests = loadQuests();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard &middot; BHAK/BHAS Schwaz</title>
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0;
    background: #f1f5f9;
    font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    color: #0f172a;
  }
  .topbar {
    background: #0f172a; color: #fff; padding: 14px 22px;
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
  }
  .topbar h1 { font-size: 17px; margin: 0; font-weight: 600; }
  .topbar .sub { font-size: 12px; color: #cbd5e1; }
  .topbar a.logout {
    background: #e11d48; color: #fff; padding: 8px 16px; border-radius: 8px;
    text-decoration: none; font-size: 13px; font-weight: 600;
  }
  .topbar a.logout:hover { background: #be123c; }

  /* Login */
  .login-wrap { display: flex; align-items: center; justify-content: center; min-height: calc(100vh - 60px); padding: 20px; }
  .login-card { background: #fff; border-radius: 14px; box-shadow: 0 8px 30px rgba(0,0,0,.10); padding: 32px; width: 100%; max-width: 380px; }
  .login-card h2 { margin: 0 0 4px; font-size: 20px; }
  .login-card p.sub { margin: 0 0 20px; color: #64748b; font-size: 14px; }
  .login-card label { display: block; font-size: 13px; font-weight: 600; margin: 12px 0 4px; }
  .login-card input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 15px; }
  .login-card button { width: 100%; margin-top: 20px; background: #0ea5e9; color: #fff; border: none; padding: 12px; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; }
  .login-error { background: #fee2e2; color: #b91c1c; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-top: 12px; }

  .wrap { max-width: 1100px; margin: 0 auto; padding: 24px; }
  .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 24px; }
  .card { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); padding: 18px 20px; }
  .card .label { font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
  .card .value { font-size: 30px; font-weight: 700; margin-top: 4px; }
  .card.green .value { color: #059669; }
  .card.blue .value { color: #0284c7; }
  .card.amber .value { color: #d97706; }

  h2 { font-size: 16px; margin: 24px 0 12px; }
  .quest-breakdown { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; margin-bottom: 24px; }
  .qb { background: #fff; border-radius: 12px; padding: 14px 16px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
  .qb .qt { font-size: 13px; font-weight: 600; margin-bottom: 6px; }
  .qb .bar { height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
  .qb .bar > div { height: 100%; background: #22c55e; }
  .qb .qm { font-size: 12px; color: #64748b; margin-top: 6px; }

  table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
  thead th { background: #f8fafc; text-align: left; padding: 12px 14px; font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: .3px; }
  tbody td { padding: 12px 14px; font-size: 14px; border-top: 1px solid #f1f5f9; }
  .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
  .badge.done { background: #dcfce7; color: #15803d; }
  .badge.progress { background: #fef3c7; color: #b45309; }
  .badge.none { background: #f1f5f9; color: #64748b; }
  .muted { color: #94a3b8; }
  .refresh { color: #64748b; font-size: 12px; margin-top: 16px; }
  .empty { color: #94a3b8; text-align: center; padding: 40px 0; }

  .req-summary { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
  .req-summary .chip { background: #fff; border-radius: 999px; padding: 6px 14px; font-size: 12px; color: #475569; box-shadow: 0 1px 4px rgba(0,0,0,.05); }
  .req-summary .chip strong { color: #0f172a; }
  table.req td.mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
  .tag { display: inline-block; padding: 1px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; }
  .tag.text { background: #e0f2fe; color: #0369a1; }
  .tag.vision { background: #ede9fe; color: #6d28d9; }

  /* ---------- Foto-Galerie ---------- */
  .folder-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
  .folder-chip {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 999px;
    padding: 7px 14px; font-size: 13px; font-weight: 600; cursor: pointer;
    color: #334155; transition: all .15s; display: inline-flex; align-items: center; gap: 7px;
  }
  .folder-chip:hover { border-color: #0ea5e9; color: #0284c7; }
  .folder-chip.active { background: #0ea5e9; border-color: #0ea5e9; color: #fff; }
  .folder-chip .count {
    background: rgba(0,0,0,.08); border-radius: 999px; padding: 0 7px; font-size: 11px;
  }
  .folder-chip.active .count { background: rgba(255,255,255,.25); }

  .gallery-folder { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); padding: 16px 18px; margin-bottom: 16px; }
  .gallery-folder-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
  .gallery-folder-head .fname { font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
  .gallery-folder-head .fmeta { font-size: 12px; color: #64748b; font-weight: 400; }
  .photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; }
  .photo-card { position: relative; border-radius: 10px; overflow: hidden; background: #f1f5f9; border: 1px solid #e2e8f0; }
  .photo-card img { width: 100%; height: 120px; object-fit: cover; display: block; cursor: zoom-in; }
  .photo-card .pcap { font-size: 11px; color: #64748b; padding: 6px 8px; background: #fff; display: flex; justify-content: space-between; gap: 6px; }
  .photo-del {
    position: absolute; top: 6px; right: 6px; width: 26px; height: 26px; border-radius: 50%;
    background: rgba(225,29,72,.92); color: #fff; border: none; cursor: pointer;
    font-size: 13px; line-height: 1; display: flex; align-items: center; justify-content: center;
    opacity: .9; transition: transform .12s, opacity .12s;
  }
  .photo-del:hover { opacity: 1; transform: scale(1.1); }
  .photo-empty { color: #94a3b8; font-size: 13px; padding: 10px 0; }

  /* Lightbox */
  .lightbox {
    position: fixed; inset: 0; background: rgba(15,23,42,.9); z-index: 999;
    display: flex; align-items: center; justify-content: center; padding: 20px;
  }
  .lightbox[hidden] { display: none; }
  .lightbox img { max-width: 100%; max-height: 100%; border-radius: 10px; box-shadow: 0 20px 60px rgba(0,0,0,.5); }
  .lightbox .lb-close {
    position: absolute; top: 16px; right: 16px; background: #fff; color: #0f172a; border: none;
    width: 40px; height: 40px; border-radius: 50%; font-size: 18px; cursor: pointer; font-weight: 700;
  }
</style>
</head>
<body>

<?php if (!$loggedIn): ?>
  <div class="topbar">
    <h1>📊 Dashboard</h1>
    <span class="sub">Tag der offenen Tür &middot; BHAK/BHAS Schwaz</span>
  </div>
  <div class="login-wrap">
    <div class="login-card">
      <h2>Admin-Login</h2>
      <p class="sub">Bitte anmelden, um die Fortschritts-Übersicht zu sehen.</p>
      <form method="post" action="admin.php" autocomplete="off">
        <input type="hidden" name="action" value="login">
        <label for="username">Benutzername</label>
        <input type="text" id="username" name="username" required autocomplete="off">
        <label for="password">Passwort</label>
        <input type="password" id="password" name="password" required autocomplete="off">
        <button type="submit">Anmelden</button>
        <?php if ($error): ?><div class="login-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      </form>
    </div>
  </div>

<?php else: ?>
  <div class="topbar">
    <div>
      <h1>📊 Dashboard &middot; Quest-Fortschritt</h1>
      <span class="sub">Tag der offenen Tür &middot; BHAK/BHAS Schwaz</span>
    </div>
    <div style="display:flex; align-items:center; gap:12px;">
      <button onclick="loadData(); loadRequests(); loadGallery();" style="background:#0ea5e9;color:#fff;border:none;padding:8px 16px;border-radius:8px;font-weight:600;cursor:pointer;">🔄 Aktualisieren</button>
      <a class="logout" href="admin.php?logout=1">Abmelden</a>
    </div>
  </div>

  <div class="wrap">
    <div class="cards">
      <div class="card"><div class="label">User gesamt</div><div class="value blue" id="statTotal">–</div></div>
      <div class="card green"><div class="label">Alles erledigt</div><div class="value" id="statDone">–</div></div>
      <div class="card amber"><div class="label">In Arbeit</div><div class="value" id="statProgress">–</div></div>
      <div class="card"><div class="label">Noch nichts</div><div class="value" id="statNone">–</div></div>
    </div>

    <h2>Erledigung pro Quest</h2>
    <div class="quest-breakdown" id="questBreakdown"></div>

    <h2>Schüler-Übersicht</h2>
    <div id="studentTable"></div>

    <h2>Hochgeladene Fotos</h2>
    <div class="req-summary" id="gallerySummary"></div>
    <div class="folder-chips" id="folderChips"></div>
    <div id="galleryFolders"></div>

    <h2>Abgesendete KI-Requests</h2>
    <div class="req-summary" id="reqSummary"></div>
    <div id="requestTable"></div>

    <div class="refresh" id="lastUpdated"></div>
  </div>
<?php endif; ?>

<?php if ($loggedIn): ?>
<script>
  const QUESTS = <?= json_encode(array_values($quests), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

  function esc(s) {
    const d = document.createElement('div');
    d.textContent = String(s ?? '');
    return d.innerHTML;
  }

  function statusBadge(s) {
    if (s.done) return '<span class="badge done">✓ Alles erledigt</span>';
    if (s.completed > 0) return '<span class="badge progress">' + s.completed + ' / ' + s.total + '</span>';
    return '<span class="badge none">Noch nichts</span>';
  }

  function render(data) {
    const students = data.students || [];
    const totalQuests = data.total_quests || 0;

    const doneCount = students.filter((s) => s.done).length;
    const progressCount = students.filter((s) => !s.done && s.completed > 0).length;
    const noneCount = students.filter((s) => s.completed === 0).length;

    document.getElementById('statTotal').textContent = students.length;
    document.getElementById('statDone').textContent = doneCount;
    document.getElementById('statProgress').textContent = progressCount;
    document.getElementById('statNone').textContent = noneCount;

    // Erledigung pro Quest (exakt über per_quest vom Server).
    renderQuestBreakdown(data);

    // Tabelle
    const table = document.getElementById('studentTable');
    if (students.length === 0) {
      table.innerHTML = '<div class="empty">Noch keine Schüler aktiv.</div>';
      return;
    }
    let rows = '<table><thead><tr>' +
      '<th>User-ID</th>' +
      '<th>Fortschritt</th>' +
      '<th>Status</th>' +
      '<th>Fotos</th>' +
      '<th>Erstellt</th>' +
      '</tr></thead><tbody>';
    students.forEach((s) => {
      const created = s.created ? new Date(s.created * 1000).toLocaleString('de-AT') : '–';
      rows += '<tr>' +
        '<td>' + (s.user_id ? '<strong>' + esc(s.user_id) + '</strong>' : '<span class="muted">–</span>') + '</td>' +
        '<td>' + esc(s.completed) + ' / ' + esc(s.total) + '</td>' +
        '<td>' + statusBadge(s) + '</td>' +
        '<td>' + (s.images > 0 ? '📷 ' + esc(s.images) : '–') + '</td>' +
        '<td class="muted">' + esc(created) + '</td>' +
        '</tr>';
    });
    rows += '</tbody></table>';
    table.innerHTML = rows;

    const lu = document.getElementById('lastUpdated');
    lu.textContent = 'Zuletzt aktualisiert: ' + new Date().toLocaleTimeString('de-AT');
  }

  function renderQuestBreakdown(data) {
    const qb = document.getElementById('questBreakdown');
    const perQuest = data.per_quest || {};
    const total = data.total_quests || 0;
    const studentsLen = (data.students || []).length;
    qb.innerHTML = QUESTS.map((q) => {
      const solved = perQuest[q.id] || 0;
      const pct = studentsLen > 0 ? Math.round((solved / studentsLen) * 100) : 0;
      return '<div class="qb">' +
        '<div class="qt">Quest ' + esc(q.id) + ': ' + esc(q.title) + '</div>' +
        '<div class="bar"><div style="width:' + pct + '%"></div></div>' +
        '<div class="qm">' + solved + ' von ' + studentsLen + ' Schülern (' + pct + '%)</div>' +
        '</div>';
    }).join('');
  }

  function fmtDuration(ms) {
    const n = Number(ms);
    if (ms == null || !isFinite(n)) return '–';
    if (n < 1000) return n + ' ms';
    return (n / 1000).toFixed(2) + ' s';
  }

  function fmtSpeed(tokens, ms) {
    const t = Number(tokens);
    const n = Number(ms);
    if (!t || !isFinite(n) || n <= 0) return '–';
    return (t / (n / 1000)).toFixed(1) + ' tok/s';
  }

  function renderRequests(rows) {
    const box = document.getElementById('requestTable');
    const sum = document.getElementById('reqSummary');

    if (!rows || rows.length === 0) {
      sum.innerHTML = '';
      box.innerHTML = '<div class="empty">Noch keine KI-Requests protokolliert.</div>';
      return;
    }

    const total = rows.length;
    const okCount = rows.filter((r) => r.ok).length;
    const errCount = total - okCount;
    const totalTokens = rows.reduce((a, r) => a + (Number(r.total_tokens) || 0), 0);
    const totalMs = rows.reduce((a, r) => a + (Number(r.duration_ms) || 0), 0);

    sum.innerHTML =
      '<span class="chip">Requests: <strong>' + total + '</strong></span>' +
      '<span class="chip">Erfolgreich: <strong>' + okCount + '</strong></span>' +
      '<span class="chip">Fehler: <strong>' + errCount + '</strong></span>' +
      '<span class="chip">Tokens gesamt: <strong>' + totalTokens + '</strong></span>' +
      '<span class="chip">Ø Dauer: <strong>' + fmtDuration(total > 0 ? Math.round(totalMs / total) : 0) + '</strong></span>';

    let html = '<table class="req"><thead><tr>' +
      '<th>Zeit</th>' +
      '<th>Provider</th>' +
      '<th>Modell</th>' +
      '<th>Typ</th>' +
      '<th>Quest</th>' +
      '<th>Schüler</th>' +
      '<th>Kontext</th>' +
      '<th>Tokens (in/out)</th>' +
      '<th>Dauer</th>' +
      '<th>Geschwindigkeit</th>' +
      '<th>Status</th>' +
      '</tr></thead><tbody>';

    rows.forEach((r) => {
      const t = r.time ? new Date(r.time * 1000).toLocaleString('de-AT') : '–';
      const quest = r.quest_id ? 'Q' + esc(r.quest_id) : '–';
      const sid = r.student_id ? esc(String(r.student_id).slice(-8)) : '–';
      const ctx = r.context_chars != null ? esc(String(r.context_chars)) + ' Z.' : '–';
      const tok = (r.prompt_tokens != null ? esc(String(r.prompt_tokens)) : '–') + ' / ' + (r.completion_tokens != null ? esc(String(r.completion_tokens)) : '–');
      const status = r.ok ? '<span class="badge done">OK</span>' : '<span class="badge none">Fehler</span>';
      const typeTag = r.type === 'vision' ? '<span class="tag vision">Bild</span>' : '<span class="tag text">Text</span>';

      html += '<tr>' +
        '<td class="muted">' + esc(t) + '</td>' +
        '<td>' + esc(r.provider || '–') + '</td>' +
        '<td class="mono">' + esc(r.model || '–') + '</td>' +
        '<td>' + typeTag + '</td>' +
        '<td>' + quest + '</td>' +
        '<td class="muted mono">' + sid + '</td>' +
        '<td>' + ctx + '</td>' +
        '<td class="mono">' + tok + '</td>' +
        '<td>' + fmtDuration(r.duration_ms) + '</td>' +
        '<td>' + fmtSpeed(r.completion_tokens, r.duration_ms) + '</td>' +
        '<td>' + status + '</td>' +
        '</tr>';
    });
    html += '</tbody></table>';
    box.innerHTML = html;
  }

  async function loadRequests() {
    try {
      const resp = await fetch('api/requests.php?limit=300');
      if (resp.status === 401) {
        window.location.href = 'admin.php';
        return;
      }
      const data = await resp.json();
      renderRequests(data.requests || []);
    } catch (e) {
      console.error(e);
    }
  }

  async function loadData() {
    try {
      const resp = await fetch('api/admin.php');
      if (resp.status === 401) {
        // Session abgelaufen → einmalig auf die Login-Seite wechseln.
        window.location.href = 'admin.php';
        return;
      }
      const data = await resp.json();
      render(data);
    } catch (e) {
      console.error(e);
    }
  }

  /* ---------- Foto-Galerie ---------- */
  let galleryFolders = [];
  let activeFolder = null; // null = alle Ordner anzeigen

  function fmtSize(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) return (n / 1024).toFixed(0) + ' KB';
    return (n / (1024 * 1024)).toFixed(1) + ' MB';
  }

  function renderGallery() {
    const chips = document.getElementById('folderChips');
    const box = document.getElementById('galleryFolders');
    const sum = document.getElementById('gallerySummary');

    const totalImages = galleryFolders.reduce((a, f) => a + f.images.length, 0);

    if (galleryFolders.length === 0) {
      sum.innerHTML = '';
      chips.innerHTML = '';
      box.innerHTML = '<div class="empty">Noch keine Foto-Ordner vorhanden.</div>';
      return;
    }

    sum.innerHTML =
      '<span class="chip">Ordner: <strong>' + galleryFolders.length + '</strong></span>' +
      '<span class="chip">Fotos gesamt: <strong>' + totalImages + '</strong></span>';

    // Ordner-Auswahl (Chips)
    chips.innerHTML = '<button class="folder-chip' + (activeFolder === null ? ' active' : '') + '" data-folder="">Alle Ordner</button>' +
      galleryFolders.map((f) =>
        '<button class="folder-chip' + (activeFolder === f.folder ? ' active' : '') + '" data-folder="' + esc(f.folder) + '">' +
          '📁 ' + esc(f.folder) + ' <span class="count">' + f.images.length + '</span>' +
        '</button>'
      ).join('');

    chips.querySelectorAll('.folder-chip').forEach((btn) => {
      btn.addEventListener('click', () => {
        const f = btn.getAttribute('data-folder');
        activeFolder = f === '' ? null : f;
        renderGallery();
      });
    });

    // Ordner-Inhalte
    const visible = activeFolder === null
      ? galleryFolders
      : galleryFolders.filter((f) => f.folder === activeFolder);

    box.innerHTML = visible.map((f) => {
      const head =
        '<div class="gallery-folder-head">' +
          '<div class="fname">📁 ' + esc(f.folder) +
            ' <span class="fmeta">' + (f.student_id ? esc(f.student_id) : 'kein Konto') + ' · ' + f.images.length + ' Foto(s)</span>' +
          '</div>' +
        '</div>';

      let grid;
      if (f.images.length === 0) {
        grid = '<div class="photo-empty">Keine Fotos in diesem Ordner.</div>';
      } else {
        grid = '<div class="photo-grid">' + f.images.map((img) => {
          const date = new Date(img.time * 1000).toLocaleString('de-AT');
          return '<div class="photo-card">' +
            '<img src="' + esc(img.url) + '" alt="' + esc(img.file) + '" loading="lazy" ' +
              'data-full="' + esc(img.url) + '">' +
            '<button class="photo-del" title="Foto löschen" ' +
              'data-folder="' + esc(f.folder) + '" data-file="' + esc(img.file) + '">🗑</button>' +
            '<div class="pcap"><span>' + esc(date) + '</span><span>' + fmtSize(img.size) + '</span></div>' +
            '</div>';
        }).join('') + '</div>';
      }

      return '<div class="gallery-folder">' + head + grid + '</div>';
    }).join('');

    // Klick auf Bild → Lightbox
    box.querySelectorAll('.photo-card img').forEach((img) => {
      img.addEventListener('click', () => openLightbox(img.getAttribute('data-full')));
    });

    // Klick auf Löschen
    box.querySelectorAll('.photo-del').forEach((btn) => {
      btn.addEventListener('click', () => {
        const folder = btn.getAttribute('data-folder');
        const file = btn.getAttribute('data-file');
        deletePhoto(folder, file);
      });
    });
  }

  async function deletePhoto(folder, file) {
    if (!confirm('Foto "' + file + '" aus Ordner ' + folder + ' wirklich löschen?')) {
      return;
    }
    try {
      const resp = await fetch('api/admin_images.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete', folder: folder, file: file }),
      });
      if (resp.status === 401) {
        window.location.href = 'admin.php';
        return;
      }
      const data = await resp.json();
      if (!resp.ok) {
        alert('Löschen fehlgeschlagen: ' + (data.error || 'Unbekannter Fehler'));
        return;
      }
      // Lokal entfernen und neu zeichnen (kein komplettes Reload nötig).
      galleryFolders = galleryFolders.map((f) => {
        if (f.folder !== folder) return f;
        const images = f.images.filter((i) => i.file !== file);
        return { ...f, images: images, latest: images.length ? images[0].time : 0 };
      });
      renderGallery();
      loadData(); // Statistik/Foto-Zähler aktualisieren
    } catch (e) {
      console.error(e);
      alert('Löschen fehlgeschlagen. Bitte erneut versuchen.');
    }
  }

  function openLightbox(url) {
    const lb = document.getElementById('lightbox');
    if (!lb) return;
    document.getElementById('lbImg').src = url;
    lb.hidden = false;
  }

  function closeLightbox() {
    const lb = document.getElementById('lightbox');
    if (!lb) return;
    lb.hidden = true;
    document.getElementById('lbImg').src = '';
  }

  // Event-Handler erst nach dem Laden des DOM registrieren: Die Lightbox
  // steht im HTML erst UNTER diesem <script>, ist hier also noch nicht vorhanden.
  function initLightbox() {
    const lb = document.getElementById('lightbox');
    const lbClose = document.getElementById('lbClose');
    if (!lb || !lbClose) return;

    lbClose.addEventListener('click', closeLightbox);
    lb.addEventListener('click', (e) => {
      if (e.target.id === 'lightbox') closeLightbox();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeLightbox();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLightbox);
  } else {
    initLightbox();
  }

  async function loadGallery() {
    try {
      const resp = await fetch('api/admin_images.php');
      if (resp.status === 401) {
        window.location.href = 'admin.php';
        return;
      }
      const data = await resp.json();
      galleryFolders = data.folders || [];
      renderGallery();
    } catch (e) {
      console.error(e);
    }
  }

  loadData();
  loadRequests();
  loadGallery();
  setInterval(loadData, 15000); // alle 15 Sekunden automatisch aktualisieren
  setInterval(loadRequests, 15000);
  setInterval(loadGallery, 60000); // Fotos seltener neu laden (nicht störend)
</script>
<?php endif; ?>

<!-- Lightbox für Fotos -->
<div class="lightbox" id="lightbox" hidden>
  <button class="lb-close" id="lbClose">✕</button>
  <img id="lbImg" alt="Foto">
</div>
</body>
</html>
