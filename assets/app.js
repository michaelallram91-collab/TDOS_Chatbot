'use strict';

/* ============================================================
 * TDOS Chatbot – Frontend-Logik
 * ============================================================ */

/* ---------- Quest-Definitionen (dynamisch vom Server) ---------- */
let QUESTS = []; // wird über /api/quests.php geladen

/* ---------- State ---------- */
const STORAGE_KEY_HISTORY = 'tdos_chat_history';
const STORAGE_KEY_QUESTS = 'tdos_completed_quests';
const STORAGE_KEY_NAME = 'tdos_student_name';
const STORAGE_KEY_STUDENT_ID = 'tdos_student_id';
const STORAGE_KEY_ACTIVE_QUEST = 'tdos_active_quest';

let history = loadJSON(STORAGE_KEY_HISTORY, []);
let completedQuests = loadJSON(STORAGE_KEY_QUESTS, []);
let pendingImage = null; // { file, dataUrl }
let studentId = loadStudentId();
let pendingTan = null; // { questId, title, row } – wartet auf TAN-Eingabe
let activeQuestId = loadJSON(STORAGE_KEY_ACTIVE_QUEST, null); // gerade bearbeitete Aufgabe

/* ---------- DOM ---------- */
const $ = (sel) => document.querySelector(sel);
const messagesEl = $('#messages');
const chatForm = $('#chatForm');
const chatInput = $('#chatInput');
const sendBtn = $('#sendBtn');
const fileInput = $('#fileInput');
const imagePreview = $('#imagePreview');
const previewImg = $('#previewImg');
const removeImgBtn = $('#removeImg');
const searchInput = $('#searchInput');
const questModal = $('#questModal');
const questList = $('#questList');
const questBadge = $('#questBadge');
const progressText = $('#progressText');
const accountModal = $('#accountModal');
const accountUserId = $('#accountUserId');
const accountPin = $('#accountPin');
const toastEl = $('#toast');

/* ---------- Utilities ---------- */
function loadJSON(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
  }
}
function saveJSON(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {}
}

function showToast(msg, type = '') {
  toastEl.textContent = msg;
  toastEl.className = 'toast ' + type;
  toastEl.hidden = false;
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => { toastEl.hidden = true; }, 3200);
}

/* Schüler-ID (pro Browser) – zur Zuordnung der Bilder beim Druck */
function loadStudentId() {
  let id = localStorage.getItem(STORAGE_KEY_STUDENT_ID);
  if (!id) {
    id = 's_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    localStorage.setItem(STORAGE_KEY_STUDENT_ID, id);
  }
  return id;
}

function normalize(s) {
  return String(s || '').toLowerCase().replace(/\s+/g, ' ').trim();
}

/* ---------- Quests ---------- */
function isQuestDone(id) {
  return completedQuests.includes(id);
}

/**
 * Liefert die aktuell "aktive" (vom Schüler gewählte) Aufgabe.
 * Ist keine gesetzt oder ist sie bereits erledigt, wird die nächste offene
 * Aufgabe gewählt (Fallback). Gibt null zurück, wenn alles erledigt ist.
 */
function getActiveQuest() {
  // Gewählte Aufgabe gültig und noch offen?
  if (activeQuestId != null && !isQuestDone(activeQuestId)) {
    const chosen = QUESTS.find((q) => q.id === activeQuestId);
    if (chosen) return chosen;
  }
  // Sonst: nächste offene Aufgabe.
  return QUESTS.find((q) => !isQuestDone(q.id)) || null;
}

/**
 * Setzt die aktive Aufgabe (z. B. per Klick im Quest-Popup).
 */
function setActiveQuest(id) {
  activeQuestId = id;
  saveJSON(STORAGE_KEY_ACTIVE_QUEST, activeQuestId);
  renderQuests();
}

/**
 * Wählt eine Aufgabe über das Quest-Popup aus und macht den Wechsel im Chat
 * sichtbar (freundliche Bestätigung + Fokus auf die neue Aufgabe).
 */
function selectQuest(q) {
  const previous = getActiveQuest();
  const changed = !previous || previous.id !== q.id;

  setActiveQuest(q.id);
  questModal.hidden = true;

  if (!changed) {
    showToast(`Quest ${q.id} ist bereits deine aktive Aufgabe.`, 'success');
    return;
  }

  // Sichtbare Bestätigung im Chat, damit der Wechsel nicht unbemerkt bleibt.
  history.push({
    role: 'assistant',
    content: `Dann lass uns mit **Aufgabe ${q.id}: ${q.title}** weitermachen – gute Entscheidung! 😊`,
  });
  saveJSON(STORAGE_KEY_HISTORY, history);
  renderAll();
  scrollToBottom();
  showToast(`Quest ${q.id} als aktive Aufgabe gewählt.`, 'success');
}

function markQuestDone(id) {
  if (!isQuestDone(id)) {
    completedQuests.push(id);
    saveJSON(STORAGE_KEY_QUESTS, completedQuests);
    // Wenn gerade die aktive Aufgabe erledigt wurde, aktive Auswahl zurücksetzen,
    // damit automatisch die nächste offene Aufgabe aktiv wird.
    if (activeQuestId === id) {
      activeQuestId = null;
      saveJSON(STORAGE_KEY_ACTIVE_QUEST, activeQuestId);
    }
    renderQuests();
    const q = QUESTS.find((x) => x.id === id);
    showToast(`🎉 Quest ${id} erfüllt: ${q ? q.title : ''}`, 'success');
  }
}

/**
 * Abschluss: Wird aufgerufen, sobald die letzte Quest (inkl. TAN) erfüllt ist.
 * Holt User-ID + PIN vom Server (jederzeit abfragbar) und zeigt:
 *  - Glückwunsch + Hinweis auf das Geschenk im Sekretariat
 *  - Hinweis auf die (freiwillige) Ausdruck-Möglichkeit
 *  - User-ID und PIN für den Mitarbeiter-Login
 *  - Datenschutz-Hinweis
 */
async function promptCompletion() {
  let account = null;
  try {
    const resp = await fetch('api/account.php?student_id=' + encodeURIComponent(studentId));
    if (resp.ok) {
      account = await resp.json();
    }
  } catch (e) {
    console.error(e);
  }

  const lines = [];
  lines.push('🎉 **Glückwunsch, du hast alle Aufgaben gelöst!**');
  lines.push('');
  lines.push('Im **Sekretariat** wartet ein kleines Geschenk auf dich – zeig dort einfach deine erfüllten Quests vor. 😊');

  if (account && account.user_id) {
    lines.push('');
    lines.push('Wenn du möchtest, kannst du deine hochgeladenen Fotos **freiwillig** ausdrucken lassen:');
    lines.push('- Geh dazu zur **Ausdruck-Station** neben dem Sekretariat.');
    lines.push('- Dort sitzt ein Mitarbeiter, der deine Fotos (falls vorhanden) für dich ausdruckt.');
    lines.push('');
    lines.push('Zeige dem Mitarbeiter dafür diese Zugangsdaten:');
    lines.push('- **User-ID:** `' + account.user_id + '`');
    lines.push('- **PIN:** `' + account.pin + '`');
  }

  lines.push('');
  lines.push('🔒 **Zum Datenschutz:** Alle Daten (Nachrichten und Fotos) bleiben **im Haus** und werden ausschließlich über unsere lokale KI verarbeitet.');

  const msg = { role: 'assistant', content: lines.join('\n') };
  history.push(msg);
  saveJSON(STORAGE_KEY_HISTORY, history);
  renderAll();
}

/**
 * Zeigt die Zugangsdaten (User-ID + PIN) JEDERZEIT im Popup an.
 * Wird über den "🔑 Zugangsdaten"-Button im Header aufgerufen.
 */
async function showAccount() {
  accountUserId.textContent = '…';
  accountPin.textContent = '…';
  accountModal.hidden = false;

  try {
    const resp = await fetch('api/account.php?student_id=' + encodeURIComponent(studentId));
    if (resp.ok) {
      const data = await resp.json();
      if (data.user_id) {
        accountUserId.textContent = data.user_id;
        accountPin.textContent = data.pin;
      }
    } else {
      accountUserId.textContent = '–';
      accountPin.textContent = '–';
    }
  } catch (e) {
    console.error(e);
    accountUserId.textContent = '–';
    accountPin.textContent = '–';
  }
}

function renderQuests() {
  questList.innerHTML = '';
  const active = getActiveQuest();
  QUESTS.forEach((q) => {
    const done = isQuestDone(q.id);
    const isActive = active && active.id === q.id;
    const li = document.createElement('li');
    li.className = 'quest-item' + (done ? ' done' : '') + (isActive ? ' active' : '');
    let imgReq = '';
    let questImg = '';
    if (q.imageUrl) {
      questImg = `<div class="quest-image"><img src="${escapeHtml(q.imageUrl)}" alt="Quest-Bild" loading="lazy"></div>`;
    }
    // Aktive Aufgabe erhalten einen Hinweis-Badge; alle offenen sind anklickbar.
    const activeBadge = isActive ? '<span class="quest-active-badge">▶ aktiv</span>' : '';
    li.innerHTML = `
      <span class="quest-check">${done ? '✓' : ''}</span>
      <div class="quest-info">
        <div class="quest-title">Quest ${q.id}: ${escapeHtml(q.title)} ${activeBadge}</div>
        <div class="quest-desc">${escapeHtml(q.description || '')}</div>
        ${imgReq}
      </div>
    `;
    if (questImg) {
      const imgWrap = document.createElement('div');
      imgWrap.className = 'quest-image-full';
      imgWrap.innerHTML = questImg;
      li.appendChild(imgWrap);
    }
    // Offene Aufgaben anklickbar machen → als aktive Aufgabe setzen.
    if (!done) {
      li.style.cursor = 'pointer';
      li.addEventListener('click', () => {
        selectQuest(q);
      });
    }
    questList.appendChild(li);
  });
  const total = QUESTS.length;
  const done = completedQuests.filter((id) => QUESTS.some((q) => q.id === id)).length;
  if (total === 0) {
    // Quests noch nicht geladen (z. B. Seite lädt gerade)
    questBadge.textContent = '…';
    progressText.textContent = 'Quests werden geladen …';
    return;
  }
  questBadge.textContent = `${done}/${total}`;
  progressText.textContent = `${done} von ${total} erledigt`;
}

/* ---------- Quest-Erkennung (serverseitig) ---------- */
async function verifyAnswer(text, hasImage) {
  try {
    const resp = await fetch('api/verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ message: text, hasImage: hasImage, student_id: studentId }),
    });
    const data = await resp.json();
    if (!resp.ok) return null;
    return data.matched ? data : null;
  } catch (e) {
    console.error(e);
    return null;
  }
}

/* ---------- TAN prüfen (serverseitig) ---------- */
async function verifyTan(tan, questId, row) {
  try {
    const resp = await fetch('api/verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ tan: tan, questId: questId, student_id: studentId, row: row }),
    });
    const data = await resp.json();
    if (!resp.ok) return { tanOk: false };
    return data;
  } catch (e) {
    console.error(e);
    return { tanOk: false };
  }
}

/* ---------- Begrüßungsnachricht ---------- */
function ensureWelcome() {
  if (history.length === 0) {
    history.push({
      role: 'assistant',
      content: 'Herzlich Willkommen an der BHAK/BHAS Schwaz – deine Reise beginnt jetzt. Löse alle Aufgaben, um das Rätsel zu lösen. Wie ist dein Name? 😊\n\nTipp: Alle Aufgaben und der Wechsel zwischen den Quests findest du oben über den Button „🏆 Quests".',
    });
    saveJSON(STORAGE_KEY_HISTORY, history);
  }
}

/* ---------- Rendering ---------- */
function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

function urlifyAndImages(text) {
  return renderMarkdown(text);
}

/**
 * Minimaler Markdown-Renderer (sicher, ohne externe Bibliothek).
 * Unterstützt: **Fett**, *kursiv*, `code`, Zeilenumbrüche, Listen (- bzw. 1.),
 * klickbare Links und eingebettete Bild-URLs.
 */
function renderMarkdown(text) {
  let s = String(text || '');

  // 1) Inline-Code zuerst schützen (Platzhalter), damit URLs darin nicht verändert werden
  const codeBlocks = [];
  s = s.replace(/`([^`]+)`/g, (m, code) => {
    const idx = codeBlocks.push(code) - 1;
    return "\u0000CODE" + idx + "\u0000";
  });

  // 2) Zeilen normalisieren
  s = s.replace(/\r\n/g, '\n');

  // 3) Zeilenweise verarbeiten (Listen, Absätze)
  const lines = s.split('\n');
  let html = '';
  let inList = false;

  const flushList = () => {
    if (inList) {
      html += '</ul>';
      inList = false;
    }
  };

  for (const rawLine of lines) {
    const line = rawLine.trim();

    if (line === '') {
      flushList();
      continue;
    }

    // Unsortierte Liste: "- " oder "• "
    const ulMatch = line.match(/^[-*•]\s+(.*)$/);
    if (ulMatch) {
      if (!inList) {
        html += '<ul class="md-list">';
        inList = true;
      }
      html += '<li>' + inlineFormat(ulMatch[1]) + '</li>';
      continue;
    }

    // Nummerierte Liste: "1. " usw.
    const olMatch = line.match(/^\d+[.)]\s+(.*)$/);
    if (olMatch) {
      flushList();
      // Pro Listenelement ein einzelnes <li>; einfache Annäherung ohne <ol>-Verschachtelung
      html += '<div class="md-list-item">' + inlineFormat(olMatch[1]) + '</div>';
      continue;
    }

    flushList();
    html += '<p>' + inlineFormat(line) + '</p>';
  }
  flushList();

  // 4) Inline-Code-Platzhalter zurückwandeln
  html = html.replace(/\u0000CODE(\d+)\u0000/g, (m, i) => {
    return '<code>' + escapeHtml(codeBlocks[parseInt(i, 10)]) + '</code>';
  });

  return html;
}

/**
 * Inline-Formatierung: Fett, kursiv, Links, Bild-URLs.
 * Arbeitet auf bereits HTML-eskaptem-safe Basis (Escape erst danach für Text).
 */
function inlineFormat(text) {
  // Erst HTML-escapen, damit Markdown-Zeichen sicher ersetzt werden können
  let t = escapeHtml(text);

  // Bilder per URL (png/jpg/jpeg/gif/webp) zuerst – mit Platzhalter schützen,
  // damit die späteren Link-/Kursiv-Ersetzungen die fertige <img> nicht kaputt machen.
  const imgPlaceholders = [];
  t = t.replace(
    /(https?:\/\/[^\s<>"']+\.(?:png|jpe?g|gif|webp)(?:\?[^\s<>"']*)?)/gi,
    (m, url) => {
      const idx = imgPlaceholders.push(
        '<a class="img-link" href="' + url + '" target="_blank" rel="noopener"><img class="msg-image" src="' + url + '" alt="Bild" onerror="this.onerror=null;this.outerHTML=\'<a class=&quot;img-link&quot; href=&quot;' + url + '&quot; target=&quot;_blank&quot; rel=&quot;noopener&quot;>🖼️ Bild ansehen (Link öffnen)</a>\';"></a>'
      ) - 1;
      return "\u0000IMG" + idx + "\u0000";
    }
  );

  // Fett **text**
  t = t.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

  // Kursiv *text*
  t = t.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');

  // Links (verbleibende http(s) URLs)
  t = t.replace(
    /(https?:\/\/[^\s<>"']+)/gi,
    '<a href="$1" target="_blank" rel="noopener">$1</a>'
  );

  // Bild-Platzhalter zurückwandeln
  t = t.replace(/\u0000IMG(\d+)\u0000/g, (m, i) => imgPlaceholders[parseInt(i, 10)]);

  return t;
}

function renderMessage(msg, { highlight = false } = {}) {
  const el = document.createElement('div');
  el.className = 'msg ' + (msg.role === 'user' ? 'user' : 'ai');
  if (highlight) el.classList.add('highlight');

  // Eigene hochgeladene Bilder (lokale URL)
  let contentHtml = urlifyAndImages(msg.content || '');
  if (msg.images && msg.images.length) {
    for (const img of msg.images) {
      contentHtml += `<a class="img-link" href="${img}" target="_blank" rel="noopener"><img class="msg-image" src="${img}" alt="Hochgeladenes Bild"></a>`;
    }
  }
  el.innerHTML = contentHtml;
  messagesEl.appendChild(el);

  if (msg.restartPrompt) {
    renderRestartActions();
  }
  return el;
}

function renderAll() {
  // Merken ob gescrollt
  const shouldScroll = isNearBottom();
  messagesEl.innerHTML = '';
  const w = document.createElement('div');
  w.className = 'welcome';
  w.id = 'welcome';
  w.innerHTML = `
    <img src="assets/logo.png" alt="Logo" class="welcome-logo" id="welcomeLogo">
    <h2>Herzlich Willkommen!</h2>
    <p>Löse alle Quests, um das Rätsel zu lösen.</p>
  `;
  messagesEl.appendChild(w);

  history.forEach((m) => renderMessage(m));

  if (shouldScroll) scrollToBottom();
}

function isNearBottom() {
  return messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight < 120;
}
function scrollToBottom() {
  messagesEl.scrollTop = messagesEl.scrollHeight;
}

function addTypingIndicator() {
  const el = document.createElement('div');
  el.className = 'msg ai typing';
  el.id = 'typingIndicator';
  el.innerHTML = '<span></span><span></span><span></span>';
  messagesEl.appendChild(el);
  scrollToBottom();
  return el;
}

/* ---------- Chat senden ---------- */
async function sendMessage(forceHint = false) {
  const text = chatInput.value.trim();
  // Bei einer reinen Hinweis-Anfrage darf der Text leer sein.
  if (!text && !pendingImage && !forceHint) return;

  const hasImage = !!pendingImage;
  const imageFile = hasImage ? pendingImage.file : null;
  const imageDataUrl = hasImage ? pendingImage.url : null;

  // Bei Hinweis-Klick: sichtbare Nachricht "💡 Hinweis" erzeugen.
  const messageText = forceHint ? (text || '💡 Hinweis') : text;

  const userMsg = {
    role: 'user',
    content: messageText,
  };
  if (hasImage) {
    userMsg.images = [imageDataUrl]; // Platzhalter, wird nach Upload ersetzt
  }

  history.push(userMsg);
  saveJSON(STORAGE_KEY_HISTORY, history);

  // Neustart/Verlauf-löschen erkennen → lokale Bestätigung statt KI-Aufruf
  if (!hasImage && isRestartRequest(text)) {
    chatInput.value = '';
    clearPendingImage();
    renderAll();
    history.push({
      role: 'assistant',
      content: 'Möchtest du wirklich den gesamten Verlauf löschen und von vorne beginnen? Dann werden alle bisherigen Nachrichten und Fortschritte zurückgesetzt.',
      restartPrompt: true,
    });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
    return;
  }

  // UI aktualisieren
  chatInput.value = '';
  clearPendingImage();
  renderAll();
  const typing = addTypingIndicator();
  sendBtn.disabled = true;

  // Fall 1: Es wird auf eine TAN-Eingabe gewartet (nach richtiger Antwort)
  if (pendingTan && !hasImage) {
    // Nur wenn die Eingabe wie ein TAN aussieht (nur Ziffern), wird sie als
    // TAN-Versuch gewertet. Bei einer Zwischenfrage antwortet die KI normal
    // und pendingTan bleibt erhalten.
    const isTanInput = looksLikeTan(text);

    if (isTanInput) {
      const ok = await verifyTan(text, pendingTan.questId, pendingTan.row);
      typing.remove();

      if (ok && ok.tanOk) {
        const questId = pendingTan.questId;
        // Quest NUR nach richtiger Antwort UND richtigem TAN als erfüllt markieren.
        markQuestDone(questId);
        pendingTan = null;

        // Serverseitig verbindliche Liste übernehmen (Quelle der Wahrheit).
        if (Array.isArray(ok.completed)) {
          completedQuests = ok.completed.slice();
          saveJSON(STORAGE_KEY_QUESTS, completedQuests);
          renderQuests();
        }

        // If everything (server-verified) is now done, show the completion flow.
        const allDone = ok.totalQuests > 0 && ok.completed.length >= ok.totalQuests;
        if (allDone) {
          await promptCompletion();
        } else {
          // KI die Erfüllung mitteilen und zur nächsten Aufgabe übergehen lassen
          const aiReply = await callChat(
            `TAN-Code korrekt! Aufgabe ${questId} ist damit offiziell erfüllt. Bitte gratuliere kurz und führe zur nächsten Aufgabe über.`
          );
          history.push({
            role: 'assistant',
            content: aiReply || `TAN-Code korrekt! ✅ Aufgabe ${questId} ist erfüllt. Weiter so!`,
          });
        }
        saveJSON(STORAGE_KEY_HISTORY, history);
      } else {
        // TAN ungültig – pendingTan bleibt bestehen, damit es erneut versucht werden kann
        if (ok && ok.locked) {
          history.push({
            role: 'assistant',
            content: `Du hast zu oft einen falschen Code eingegeben. Bitte wende dich an einen Betreuer oder die Lehrperson, um fortzufahren. 🙏`,
          });
        } else {
          history.push({
            role: 'assistant',
            content: `Das war leider der falsche TAN-Code. Frag einen Buddy oder Betreuer nach dem Code aus Zeile ${pendingTan.row} und versuche es erneut.`,
          });
        }
      }
      saveJSON(STORAGE_KEY_HISTORY, history);
      renderAll();
      sendBtn.disabled = false;
      return;
    }

    // Keine TAN-Eingabe → der Schüler muss ZUERST den TAN nennen, bevor es
    // mit der nächsten Aufgabe weitergeht. Wir lassen die KI nicht in freie
    // Antworten abdriften, sonst gerät der Quest-Fortschritt aus dem Takt.
    const lower = normalize(text);

    // Reine Zahlenfolge, die aber KEIN gültiges TAN-Format hat (nicht 4-stellig):
    // NIEMALS an die KI geben, sonst bestätigt sie die Zahl fälschlich.
    if (/^\d+$/.test(lower)) {
      typing.remove();
      history.push({
        role: 'assistant',
        content: `Der TAN-Code ist genau **4 Ziffern** lang. Frag bitte einen Buddy oder eine Lehrperson nach dem Code aus **Zeile ${pendingTan.row}**. 🙏`,
      });
      saveJSON(STORAGE_KEY_HISTORY, history);
      renderAll();
      sendBtn.disabled = false;
      return;
    }

    const isSkipWord = ['weiter', 'ok', 'okay', 'danke', 'naechster', 'nächster'].includes(lower);
    if (isSkipWord) {
      typing.remove();
      history.push({
        role: 'assistant',
        content: `Bitte nenne mir zuerst den TAN-Code aus **Zeile ${pendingTan.row}**, dann geht es weiter. 🙏`,
      });
      saveJSON(STORAGE_KEY_HISTORY, history);
      renderAll();
      sendBtn.disabled = false;
      return;
    }

    // Sonst: normale Nachricht, aber das Quest wird NICHT abgehakt, solange
    // der TAN fehlt.
    const aiReply = await callChat(text, forceHint);
    typing.remove();
    history.push({
      role: 'assistant',
      content: (aiReply ? aiReply + '\n\n' : '') +
        `Zur Erinnerung: Ich warte noch auf den TAN-Code aus **Zeile ${pendingTan.row}**, damit die Aufgabe als erfüllt gilt.`,
    });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
    sendBtn.disabled = false;
    return;
  }

  let aiReply = null;

  // Serverseitige Quest-Erkennung ZUERST, damit die Reihenfolge (TAN vor
  // Fortsetzung) korrekt ist und die KI nicht vorzeitig gratuliert.
  const verified = hasImage ? null : await verifyAnswer(text, hasImage);

  if (verified && verified.requireTan) {
    // Richtige Antwort → Quest MERKEN, aber noch nicht erfüllen.
    // KEINE KI-Antwort anzeigen; stattdessen sofort nach dem TAN fragen.
    pendingTan = { questId: verified.questId, title: verified.title, row: verified.row };
    typing.remove();
    history.push({
      role: 'assistant',
      content: `Sehr gut, das sieht richtig aus! 🔒 Bevor wir weitermachen, brauche ich zur Sicherheit noch einen TAN-Code: Bitte nenne mir den Code aus **Zeile ${verified.row}** der TAN-Liste.`,
    });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
    sendBtn.disabled = false;
    return;
  }

  if (hasImage) {
    // Bild uploaden + KI-Auswertung (Vision)
    const uploadResult = await uploadAndChat(text, imageFile);
    aiReply = uploadResult.content;

    // Fehlerfall: konkrete Meldung anzeigen
    if (uploadResult.error) {
      aiReply = '⚠️ ' + uploadResult.error;
    } else if (!uploadResult.accepted && !aiReply) {
      aiReply = 'Dein Bild wurde hochgeladen, aber ich konnte es nicht auswerten. Bitte versuche es erneut oder nenne das Codewort.';
    }

    // Wenn die KI das gesuchte Ziel erkannt hat → TAN-Abfrage wie bei Text-Aufgaben.
    // Das Quest wird erst NACH dem korrekten TAN als erfüllt markiert.
    if (uploadResult.accepted && uploadResult.require_tan) {
      const questId = uploadResult.quest_id;
      const q = QUESTS.find((x) => x.id === questId);
      pendingTan = { questId, title: q ? q.title : '', row: uploadResult.row };
      typing.remove();

      // Antwort der KI + TAN-Hinweis anzeigen
      history.push({
        role: 'assistant',
        content: (aiReply ? aiReply + '\n\n' : '') +
          `Das Foto passt! 🔒 Zur Sicherheit brauche ich noch einen TAN-Code: Bitte nenne mir den Code aus **Zeile ${uploadResult.row}** der TAN-Liste.`,
      });
      saveJSON(STORAGE_KEY_HISTORY, history);
      renderAll();
      sendBtn.disabled = false;
      return;
    }
  } else {
    aiReply = await callChat(text, forceHint);
  }

  typing.remove();

  // Antwort ohne TAN-Pflicht: ggf. Quest direkt erfüllen
  if (verified && verified.questId) {
    markQuestDone(verified.questId);
  }

  if (aiReply) {
    history.push({ role: 'assistant', content: aiReply });
  } else {
    history.push({
      role: 'assistant',
      content: 'Entschuldigung, ich konnte gerade keine Antwort erhalten. Bitte versuche es erneut.',
    });
  }

  saveJSON(STORAGE_KEY_HISTORY, history);

  renderAll();
  sendBtn.disabled = false;
}

async function callChat(text, hint = false) {
  try {
    // Aktive (vom Schüler gewählte bzw. nächste offene) Aufgabe ermitteln.
    const activeQuest = getActiveQuest();
    const payload = {
      message: text,
      history: history.slice(0, -1),
      student_id: studentId,
    };
    if (activeQuest) {
      payload.quest_id = activeQuest.id;
    }
    if (hint) {
      payload.hint = true;
    }
    const resp = await fetch('api/chat.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await resp.json();
    if (!resp.ok) throw new Error(data.error || 'Fehler');

    // Serverseitig erkannten Aufgabenwechsel übernehmen (z. B. "mit Aufgabe 4
    // beginnen") → Popup und Folgenachrichten konzentrieren sich auf diese Quest.
    if (data.quest_id != null) {
      const q = QUESTS.find((x) => x.id === data.quest_id);
      if (q && !isQuestDone(q.id)) {
        setActiveQuest(q.id);
      }
    }

    return data.content;
  } catch (e) {
    console.error(e);
    return null;
  }
}

/**
 * Fordert den nächsten Hinweis zur aktiven Aufgabe an – OHNE KI.
 * Der Hint-Text kommt deterministisch vom Server (api/hint.php).
 */
async function requestHint() {
  const activeQuest = getActiveQuest();
  if (!activeQuest) {
    showToast('Es gibt keine offene Aufgabe mehr. 🎉', 'success');
    return;
  }

  sendBtn.disabled = true;
  const typing = addTypingIndicator();

  // Sichtbare User-Nachricht "💡 Hinweis" in den Verlauf aufnehmen.
  history.push({ role: 'user', content: '💡 Hinweis' });
  saveJSON(STORAGE_KEY_HISTORY, history);

  try {
    const resp = await fetch('api/hint.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ quest_id: activeQuest.id, student_id: studentId }),
    });
    const data = await resp.json();

    typing.remove();

    let reply;
    if (!resp.ok) {
      reply = '⚠️ ' + (data.error || 'Hinweis konnte nicht geladen werden.');
    } else if (data.exhausted) {
      // Alle Hinweise schon vergeben.
      reply = `${data.hint}\n\n(Das war der letzte Hinweis – frag sonst am besten einen Buddy oder eine Lehrperson.)`;
    } else {
      reply = `💡 ${data.hint}`;
    }

    history.push({ role: 'assistant', content: reply });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
  } catch (e) {
    console.error(e);
    typing.remove();
    history.push({ role: 'assistant', content: '⚠️ Der Hinweis konnte nicht geladen werden. Bitte versuche es erneut.' });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
  }

  sendBtn.disabled = false;
}

async function uploadAndChat(text, imageFile) {
  const fd = new FormData();
  fd.append('file', imageFile);
  fd.append('message', text);
  fd.append('student_id', studentId);
  fd.append('history', JSON.stringify(history.slice(0, -1)));
  // Die aktuell aktive Foto-Quest mitgeben, damit die richtige Aufgabe geprüft wird.
  // Bevorzugt die vom Schüler gewählte Aufgabe (wenn sie eine Foto-Aufgabe ist).
  const activeQuest = getActiveQuest();
  let imgQuest = null;
  if (activeQuest && activeQuest.imageBased) {
    imgQuest = activeQuest;
  } else {
    imgQuest = QUESTS.find((q) => q.imageBased && !isQuestDone(q.id)) || null;
  }
  if (imgQuest) {
    fd.append('quest_id', String(imgQuest.id));
  }
  try {
    const resp = await fetch('api/upload.php', { method: 'POST', body: fd });
    const data = await resp.json();
    if (!resp.ok) {
      return { content: null, accepted: false, error: data.error || 'Upload-Fehler' };
    }

    // URLs ersetzen: bereits gespeicherte URL verwenden
    const last = history[history.length - 1];
    if (last && last.images) {
      last.images = [data.url];
    }

    return {
      content: data.ai || null,
      accepted: !!data.accepted,
      quest_id: data.quest_id ?? null,
      require_tan: !!data.require_tan,
      row: data.row ?? null,
      error: null,
    };
  } catch (e) {
    console.error(e);
    return { content: null, accepted: false, error: 'Netzwerk- oder Serverfehler.' };
  }
}

/* ---------- Neustart-Erkennung ---------- */
function isRestartRequest(text) {
  const t = normalize(text);
  const keywords = ['neustart', 'neu starten', 'von vorne', 'neu beginnen', 'alles löschen', 'verlauf löschen', 'zurücksetzen', 'reset', 'neu anfangen'];
  return keywords.some((k) => t === k || t.includes(k));
}

/* Erkennt, ob eine Eingabe wie ein TAN-Code aussieht.
 * Die TAN-Liste (tans.php) enthält ausschließlich 4-stellige Codes. Daher
 * wird NUR eine reine 4-stellige Ziffernfolge als TAN-Versuch gewertet –
 * alle anderen Zahlen (z. B. "3", "123") gehen normal an die KI und werden
 * NICHT fälschlich als TAN bestätigt. */
function looksLikeTan(text) {
  const t = text.trim();
  return /^\d{4}$/.test(t);
}

function doRestart() {
  history = [];
  completedQuests = [];
  pendingTan = null;
  activeQuestId = null;
  saveJSON(STORAGE_KEY_HISTORY, history);
  saveJSON(STORAGE_KEY_QUESTS, completedQuests);
  saveJSON(STORAGE_KEY_ACTIVE_QUEST, activeQuestId);

  // Auch den SERVERSEITIGEN Fortschritt zurücksetzen, damit nach einem Reload
  // nicht sofort wieder alle Quest als gelöst angezeigt werden. Fire-and-forget.
  fetch('api/reset.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ student_id: studentId }),
  }).catch((e) => console.error('Reset fehlgeschlagen.', e));

  ensureWelcome();
  renderQuests();
  renderAll();
  showToast('Verlauf gelöscht – wir beginnen neu.', 'success');
}

/* ---------- Bestätigungs-Buttons (Ja/Nein) ---------- */
function renderRestartActions() {
  const actions = document.createElement('div');
  actions.className = 'msg-actions';

  const yesBtn = document.createElement('button');
  yesBtn.className = 'btn btn-primary btn-sm';
  yesBtn.textContent = '✅ Ja, alles löschen';
  yesBtn.addEventListener('click', () => doRestart());

  const noBtn = document.createElement('button');
  noBtn.className = 'btn btn-ghost btn-sm';
  noBtn.textContent = 'Nein, abbrechen';
  noBtn.addEventListener('click', () => {
    history.push({ role: 'assistant', content: 'Alles klar, dein Verlauf bleibt erhalten. 🙂' });
    saveJSON(STORAGE_KEY_HISTORY, history);
    renderAll();
  });

  actions.appendChild(yesBtn);
  actions.appendChild(noBtn);
  messagesEl.appendChild(actions);
  scrollToBottom();
}

/* ---------- Bild-Vorschau ---------- */
function setPendingImage(file) {
  const reader = new FileReader();
  reader.onload = (e) => {
    pendingImage = { file, url: e.target.result, dataUrl: e.target.result };
    previewImg.src = e.target.result;
    imagePreview.hidden = false;
  };
  reader.readAsDataURL(file);
}
function clearPendingImage() {
  pendingImage = null;
  fileInput.value = '';
  imagePreview.hidden = true;
  previewImg.src = '';
}

/* ---------- Suche ---------- */
function applySearch(term) {
  term = normalize(term);
  const cards = messagesEl.querySelectorAll('.msg');
  cards.forEach((card) => {
    if (!term) {
      card.classList.remove('highlight');
      card.style.display = '';
      return;
    }
    if (normalize(card.textContent).includes(term)) {
      card.classList.add('highlight');
      card.style.display = '';
    } else {
      card.style.display = 'none';
    }
  });
}

/* ---------- Auto-Resize Textarea ---------- */
function autoResize() {
  chatInput.style.height = 'auto';
  chatInput.style.height = Math.min(chatInput.scrollHeight, 140) + 'px';
}

/* ---------- Events ---------- */
chatForm.addEventListener('submit', (e) => {
  e.preventDefault();

  // Falls Bild ausgewählt, nicht sofort senden, sondern zuerst uploaden
  if (pendingImage) {
    sendMessage();
    return;
  }
  sendMessage();
});

chatInput.addEventListener('input', autoResize);
chatInput.addEventListener('keydown', (e) => {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault();
    chatForm.dispatchEvent(new Event('submit'));
  }
});

// Eigener Hinweis-Button: fordert gezielt einen Hinweis zur aktuellen Aufgabe an.
// Der Hinweis wird serverseitig OHNE KI geliefert (deterministisch, zuverlässig).
const hintBtn = $('#hintBtn');
if (hintBtn) {
  hintBtn.addEventListener('click', () => {
    if (sendBtn.disabled) return; // laufende Anfrage abwarten
    requestHint();
  });
}

fileInput.addEventListener('change', () => {
  if (fileInput.files && fileInput.files[0]) {
    setPendingImage(fileInput.files[0]);
  }
});
removeImgBtn.addEventListener('click', clearPendingImage);

searchInput.addEventListener('input', () => applySearch(searchInput.value));

$('#btnQuests').addEventListener('click', () => {
  renderQuests();
  questModal.hidden = false;
});
$('#btnCloseModal').addEventListener('click', () => { questModal.hidden = true; });
$('#btnCloseModal2').addEventListener('click', () => { questModal.hidden = true; });
questModal.addEventListener('click', (e) => {
  if (e.target === questModal) questModal.hidden = true;
});

// Zugangsdaten (User-ID + PIN) jederzeit anzeigen
$('#btnAccount').addEventListener('click', () => showAccount());
$('#btnCloseAccountModal').addEventListener('click', () => { accountModal.hidden = true; });
$('#btnCloseAccountModal2').addEventListener('click', () => { accountModal.hidden = true; });
accountModal.addEventListener('click', (e) => {
  if (e.target === accountModal) accountModal.hidden = true;
});

// Datenschutz-Popup (statischer Link im Footer)
const privacyModal = $('#privacyModal');
$('#btnPrivacy').addEventListener('click', () => { privacyModal.hidden = false; });
$('#btnClosePrivacyModal').addEventListener('click', () => { privacyModal.hidden = true; });
$('#btnClosePrivacyModal2').addEventListener('click', () => { privacyModal.hidden = true; });
privacyModal.addEventListener('click', (e) => {
  if (e.target === privacyModal) privacyModal.hidden = true;
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    questModal.hidden = true;
    accountModal.hidden = true;
    privacyModal.hidden = true;
    syncBodyScrollLock();
  }
});

/* ---------- Scroll-Sperre bei offenem Popup ----------
 * Verhindert, dass auf Smartphones der Chat im Hintergrund mitscrollt,
 * während ein Popup (Quests, Zugangsdaten, Datenschutz) offen ist.
 * So bleibt das Scrollen immer im Popup selbst. */
function syncBodyScrollLock() {
  const anyOpen = [questModal, accountModal, privacyModal].some((m) => m && !m.hidden);
  document.body.style.overflow = anyOpen ? 'hidden' : '';
}
[questModal, accountModal, privacyModal].forEach((m) => {
  if (!m) return;
  new MutationObserver(syncBodyScrollLock).observe(m, {
    attributes: true,
    attributeFilter: ['hidden'],
  });
});

$('#btnClearHistory').addEventListener('click', () => {
  if (confirm('Möchtest du den Chatverlauf wirklich zurücksetzen?')) {
    doRestart();
  }
});

/* ---------- Init ---------- */
function initLogoFallback() {
  // Falls kein Logo vorhanden, zeige einen Platzhalter (Inline-SVG als Data-URI)
  const logoImg = $('#logoImg');
  logoImg.onerror = () => {
    const svg = encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" rx="12" fill="#0ea5e9"/><text x="32" y="42" font-size="30" font-family="Arial" font-weight="bold" fill="#fff" text-anchor="middle">B</text></svg>');
    logoImg.src = 'data:image/svg+xml;charset=utf-8,' + svg;
  };
  const welcomeLogo = $('#welcomeLogo');
  if (welcomeLogo) {
    welcomeLogo.onerror = () => {
      const svg = encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" rx="12" fill="#0ea5e9"/><text x="32" y="42" font-size="30" font-family="Arial" font-weight="bold" fill="#fff" text-anchor="middle">B</text></svg>');
      welcomeLogo.src = 'data:image/svg+xml;charset=utf-8,' + svg;
    };
  }
}

async function loadQuestsFromServer() {
  try {
    const resp = await fetch('api/quests.php?student_id=' + encodeURIComponent(studentId));
    const data = await resp.json();
    if (resp.ok && Array.isArray(data.quests)) {
      QUESTS = data.quests;
    }
    // Serverseitig erledigte Quests sind die verbindliche Quelle.
    // Sie werden mit dem lokalen Stand zusammengeführt, damit das Popup
    // auch nach einem Reload garantiert korrekt anzeigt.
    if (resp.ok && Array.isArray(data.completed)) {
      data.completed.forEach((id) => {
        if (!completedQuests.includes(id)) {
          completedQuests.push(id);
        }
      });
      saveJSON(STORAGE_KEY_QUESTS, completedQuests);
    }
  } catch (e) {
    console.error('Quests konnten nicht geladen werden.', e);
  }
  renderQuests();
}

(async function init() {
  initLogoFallback();
  await loadQuestsFromServer();
  ensureWelcome();
  renderAll();
  autoResize();
})();
