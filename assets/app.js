const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const pollMs = 2000;
let logsPageTimer = null;

function toast(message) {
  const el = document.getElementById('toast') || document.getElementById('create-message');
  if (!el) return;
  el.textContent = message;
  setTimeout(() => { if (el.textContent === message) el.textContent = ''; }, 5000);
}

async function apiGet(action, params = {}) {
  const qs = new URLSearchParams({ action, ...params });
  const res = await fetch(`/api.php?${qs.toString()}`, { credentials: 'same-origin' });
  const data = await res.json().catch(() => ({ ok: false, error: 'Invalid JSON response' }));
  if (!res.ok || !data.ok) throw new Error(data.error || `Request failed: ${res.status}`);
  return data;
}

async function apiPost(action, payload = {}) {
  const form = payload instanceof FormData ? payload : new FormData();
  if (!(payload instanceof FormData)) {
    Object.entries(payload).forEach(([k, v]) => form.append(k, v));
  }
  form.append('action', action);
  const res = await fetch(`/api.php?action=${encodeURIComponent(action)}`, {
    method: 'POST',
    headers: { 'X-CSRF-Token': csrf },
    body: form,
    credentials: 'same-origin'
  });
  const data = await res.json().catch(() => ({ ok: false, error: 'Invalid JSON response' }));
  if (!res.ok || !data.ok) throw new Error(data.error || `Request failed: ${res.status}`);
  return data;
}

function pct(v) {
  v = Number(v) || 0;
  return Math.max(0, Math.min(100, v));
}

function setMetric(id, value) {
  const el = document.getElementById(id);
  if (el) el.textContent = value;
}

function setBar(id, value) {
  const el = document.getElementById(id);
  if (el) el.style.width = `${pct(value)}%`;
}

async function refreshMetrics() {
  if (!document.getElementById('metrics-grid')) return;
  try {
    const { metrics } = await apiGet('metrics');
    setMetric('cpu-value', metrics.cpu);
    setBar('cpu-bar', metrics.cpu);
    setMetric('ram-value', metrics.ram.percent);
    setMetric('ram-meta', `${metrics.ram.used} / ${metrics.ram.total}`);
    setBar('ram-bar', metrics.ram.percent);
    setMetric('disk-value', metrics.disk.percent);
    setMetric('disk-meta', `${metrics.disk.used} / ${metrics.disk.total}`);
    setBar('disk-bar', metrics.disk.percent);
    setMetric('upload-value', metrics.network.upload);
    setMetric('download-value', metrics.network.download);
    setMetric('uptime-value', metrics.uptime);
    setMetric('ffmpeg-count', metrics.ffmpeg_count);
    setMetric('metric-time', metrics.time);
  } catch (err) {
    toast(err.message);
  }
}

function streamTypeLabel(type) {
  if (type === 'video_loop') return 'Infinite video loop';
  if (type === 'video_once') return 'Single video stream';
  if (type === 'website') return 'Website stream';
  return type || 'Stream';
}

function statusClass(status) {
  if (status === 'running') return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30';
  if (status === 'failed') return 'bg-rose-500/15 text-rose-300 border-rose-500/30';
  return 'bg-slate-500/15 text-slate-300 border-slate-500/30';
}

function streamSource(stream) {
  if (stream.type === 'website') return stream.website_url || '';
  return stream.video_path || '';
}

function renderStreams(streams) {
  const box = document.getElementById('streams-list');
  if (!box) return;
  if (!streams.length) {
    box.innerHTML = `<div class="glass rounded-3xl p-7 lg:col-span-2 text-center">
      <div class="text-2xl font-black">No streams yet</div>
      <p class="mt-2 text-slate-400">Create your first YouTube livestream from a video or website.</p>
      <a class="btn-primary mt-5" href="/create-stream.php">Create Stream</a>
    </div>`;
    return;
  }
  box.innerHTML = streams.map(stream => `
    <article class="glass card-hover rounded-3xl p-6" data-stream-id="${stream.id}">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="text-xl font-black">${escapeHtml(stream.name)}</h3>
            <span class="rounded-full border px-3 py-1 text-xs font-bold ${statusClass(stream.status)}">${escapeHtml(stream.status)}</span>
          </div>
          <p class="mt-1 text-sm text-cyan-200/80">${escapeHtml(streamTypeLabel(stream.type))}</p>
        </div>
        <div class="rounded-2xl border border-slate-700/50 bg-slate-950/40 px-3 py-2 text-xs text-slate-400">${escapeHtml(stream.masked_key || '****')}</div>
      </div>
      <div class="mt-5 rounded-2xl border border-slate-700/40 bg-slate-950/50 p-4">
        <div class="text-xs uppercase tracking-widest text-slate-500">Source</div>
        <div class="mt-1 truncate text-sm text-slate-300" title="${escapeHtml(streamSource(stream))}">${escapeHtml(streamSource(stream))}</div>
      </div>
      <div class="mt-5 flex flex-wrap gap-3">
        <button class="btn-soft btn-success" onclick="controlStream('${stream.id}','start_stream')">Start</button>
        <button class="btn-soft btn-danger" onclick="controlStream('${stream.id}','stop_stream')">Stop</button>
        <button class="btn-soft" onclick="openStreamLogs('${stream.id}')">Logs</button>
        <button class="btn-soft btn-danger" onclick="deleteStream('${stream.id}')">Delete</button>
      </div>
      <pre id="log-${stream.id}" class="mono-log mt-4 hidden max-h-80 overflow-auto rounded-2xl border border-slate-700/40 bg-slate-950/70 p-4 text-xs text-slate-300"></pre>
    </article>
  `).join('');
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>'"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]));
}

async function refreshStreams() {
  if (!document.getElementById('streams-list')) return;
  try {
    const data = await apiGet('streams');
    renderStreams(data.streams || []);
  } catch (err) {
    toast(err.message);
  }
}

async function refreshPanelLog() {
  const el = document.getElementById('panel-log');
  if (!el) return;
  try {
    const data = await apiGet('panel_logs', { lines: 80 });
    el.textContent = data.logs || 'No logs yet.';
  } catch (err) {
    el.textContent = err.message;
  }
}

async function refreshAll() {
  await Promise.allSettled([refreshMetrics(), refreshStreams(), refreshPanelLog()]);
}

async function controlStream(id, action) {
  try {
    toast('Working...');
    const data = await apiPost(action, { id });
    toast(data.message || 'Done');
    await refreshStreams();
  } catch (err) {
    toast(err.message);
  }
}

async function deleteStream(id) {
  if (!confirm('Delete this stream? This stops the service and removes it from the panel.')) return;
  try {
    toast('Deleting...');
    const data = await apiPost('delete_stream', { id });
    toast(data.message || 'Deleted');
    await refreshStreams();
  } catch (err) {
    toast(err.message);
  }
}

async function openStreamLogs(id) {
  const el = document.getElementById(`log-${id}`);
  if (!el) return;
  el.classList.toggle('hidden');
  if (el.classList.contains('hidden')) return;
  el.textContent = 'Loading logs...';
  try {
    const data = await apiGet('stream_logs', { id, lines: 160 });
    el.textContent = data.logs || 'No logs yet.';
  } catch (err) {
    el.textContent = err.message;
  }
}

function initDashboard() {
  if (!document.getElementById('metrics-grid')) return;
  refreshAll();
  setInterval(refreshMetrics, pollMs);
  setInterval(refreshStreams, pollMs * 3);
  setInterval(refreshPanelLog, pollMs * 5);
}

function initCreateStreamPage() {
  const form = document.getElementById('create-form');
  if (!form) return;
  const type = document.getElementById('type');
  const videoFields = document.getElementById('video-fields');
  const websiteFields = document.getElementById('website-fields');
  const message = document.getElementById('create-message');
  const button = document.getElementById('create-btn');

  function toggleType() {
    const isWebsite = type.value === 'website';
    videoFields.classList.toggle('hidden', isWebsite);
    websiteFields.classList.toggle('hidden', !isWebsite);
  }
  type.addEventListener('change', toggleType);
  toggleType();

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(form);
    button.disabled = true;
    message.textContent = 'Creating stream...';
    try {
      const data = await apiPost('create_stream', fd);
      message.textContent = data.message || 'Created';
      setTimeout(() => window.location.href = '/index.php', 900);
    } catch (err) {
      message.textContent = err.message;
    } finally {
      button.disabled = false;
    }
  });

  setupWebsitePreview();
}

function setupWebsitePreview() {
  const loadBtn = document.getElementById('load-preview');
  const iframe = document.getElementById('site-preview');
  const urlInput = document.getElementById('website_url');
  const cropBox = document.getElementById('crop-box');
  const cropEnabled = document.getElementById('crop_enabled');
  const overlay = document.getElementById('overlay-preview');
  const overlayText = document.getElementById('overlay_text');
  const overlayPosition = document.getElementById('overlay_position');
  const overlaySize = document.getElementById('overlay_size');
  const ratioSelect = document.getElementById('crop_ratio');
  const shell = document.getElementById('preview-shell');
  const fieldIds = ['width','height','crop_x','crop_y','crop_w','crop_h'];
  const fields = fieldIds.map(id => document.getElementById(id));
  if (!loadBtn || !shell || !cropBox) return;

  function num(id, fallback) {
    const v = Number(document.getElementById(id)?.value);
    return Number.isFinite(v) && v > 0 ? v : fallback;
  }

  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  function model() {
    const width = num('width', 1280);
    const height = num('height', 720);
    let x = Number(document.getElementById('crop_x').value) || 0;
    let y = Number(document.getElementById('crop_y').value) || 0;
    let w = Number(document.getElementById('crop_w').value) || width;
    let h = Number(document.getElementById('crop_h').value) || height;
    x = clamp(x, 0, width - 1);
    y = clamp(y, 0, height - 1);
    w = clamp(w, 100, width - x);
    h = clamp(h, 100, height - y);
    return { width, height, x, y, w, h };
  }

  function setModel(m) {
    document.getElementById('crop_x').value = Math.round(m.x);
    document.getElementById('crop_y').value = Math.round(m.y);
    document.getElementById('crop_w').value = Math.round(m.w);
    document.getElementById('crop_h').value = Math.round(m.h);
    updatePreview();
  }

  loadBtn.addEventListener('click', () => {
    const url = urlInput.value.trim();
    if (url) iframe.src = url;
  });

  ratioSelect?.addEventListener('change', () => {
    const m = model();
    const ratio = ratioSelect.value;
    if (ratio === 'free') return;
    const [a, b] = ratio.split(':').map(Number);
    if (!a || !b) return;
    const target = a / b;
    let w = m.w;
    let h = w / target;
    if (h > m.height - m.y) {
      h = m.height - m.y;
      w = h * target;
    }
    setModel({ ...m, w, h });
  });

  function updatePreview() {
    const m = model();
    const enabled = cropEnabled.checked;
    cropBox.classList.toggle('hidden', !enabled);
    if (enabled) {
      cropBox.style.left = `${(m.x / m.width) * 100}%`;
      cropBox.style.top = `${(m.y / m.height) * 100}%`;
      cropBox.style.width = `${(m.w / m.width) * 100}%`;
      cropBox.style.height = `${(m.h / m.height) * 100}%`;
    }

    const text = overlayText.value.trim();
    overlay.classList.toggle('hidden', !text);
    overlay.textContent = text || 'Overlay';
    overlay.style.fontSize = `${Math.max(12, (Number(overlaySize.value) || 34) / 2.3)}px`;
    overlay.style.left = '';
    overlay.style.right = '';
    overlay.style.top = '';
    overlay.style.bottom = '';
    const pos = overlayPosition.value;
    if (pos.includes('top')) overlay.style.top = '5%'; else overlay.style.bottom = '5%';
    if (pos.includes('left')) overlay.style.left = '5%'; else overlay.style.right = '5%';
  }

  function pointerToModel(e) {
    const r = shell.getBoundingClientRect();
    const m = model();
    return {
      x: clamp(((e.clientX - r.left) / r.width) * m.width, 0, m.width),
      y: clamp(((e.clientY - r.top) / r.height) * m.height, 0, m.height),
    };
  }

  let drag = null;

  cropBox.addEventListener('pointerdown', (e) => {
    if (!cropEnabled.checked) return;
    e.preventDefault();
    cropBox.setPointerCapture(e.pointerId);
    const handle = [...e.target.classList].find(c => c.startsWith('crop-handle-'));
    const m = model();
    const p = pointerToModel(e);
    drag = { mode: handle ? handle.replace('crop-handle-', '') : 'move', start: p, initial: m };
  });

  cropBox.addEventListener('pointermove', (e) => {
    if (!drag) return;
    const p = pointerToModel(e);
    const dx = p.x - drag.start.x;
    const dy = p.y - drag.start.y;
    const m = { ...drag.initial };

    if (drag.mode === 'move') {
      m.x = clamp(drag.initial.x + dx, 0, drag.initial.width - drag.initial.w);
      m.y = clamp(drag.initial.y + dy, 0, drag.initial.height - drag.initial.h);
      return setModel(m);
    }

    let left = drag.initial.x;
    let top = drag.initial.y;
    let right = drag.initial.x + drag.initial.w;
    let bottom = drag.initial.y + drag.initial.h;

    if (drag.mode.includes('nw')) { left += dx; top += dy; }
    if (drag.mode.includes('ne')) { right += dx; top += dy; }
    if (drag.mode.includes('sw')) { left += dx; bottom += dy; }
    if (drag.mode.includes('se')) { right += dx; bottom += dy; }

    left = clamp(left, 0, drag.initial.width - 100);
    top = clamp(top, 0, drag.initial.height - 100);
    right = clamp(right, left + 100, drag.initial.width);
    bottom = clamp(bottom, top + 100, drag.initial.height);

    const ratio = ratioSelect?.value || 'free';
    if (ratio !== 'free') {
      const [a, b] = ratio.split(':').map(Number);
      const target = a / b;
      let w = right - left;
      let h = bottom - top;
      if (w / h > target) w = h * target; else h = w / target;
      if (drag.mode.includes('w')) left = right - w; else right = left + w;
      if (drag.mode.includes('n')) top = bottom - h; else bottom = top + h;
      left = clamp(left, 0, drag.initial.width - 100);
      top = clamp(top, 0, drag.initial.height - 100);
      right = clamp(right, left + 100, drag.initial.width);
      bottom = clamp(bottom, top + 100, drag.initial.height);
    }

    setModel({
      width: drag.initial.width,
      height: drag.initial.height,
      x: left,
      y: top,
      w: right - left,
      h: bottom - top
    });
  });

  cropBox.addEventListener('pointerup', () => { drag = null; });
  cropBox.addEventListener('pointercancel', () => { drag = null; });

  [...fields, cropEnabled, overlayText, overlayPosition, overlaySize].forEach(el => el && el.addEventListener('input', updatePreview));
  [...fields, cropEnabled, overlayText, overlayPosition, overlaySize].forEach(el => el && el.addEventListener('change', updatePreview));

  cropEnabled.addEventListener('change', () => {
    if (cropEnabled.checked) {
      const m = model();
      if (!Number(document.getElementById('crop_w').value) || !Number(document.getElementById('crop_h').value)) {
        setModel({ ...m, x: 0, y: 0, w: m.width, h: m.height });
      }
    }
    updatePreview();
  });

  updatePreview();
}

function initLogsPage() {
  if (!document.getElementById('logs-output')) return;
  refreshLogsPage();
  logsPageTimer = setInterval(() => {
    const auto = document.getElementById('auto-log-refresh');
    if (auto?.checked) refreshLogsPage();
  }, 4000);
}

async function refreshLogsPage() {
  const source = document.getElementById('log-source')?.value || 'panel';
  const lines = document.getElementById('log-lines')?.value || 200;
  const out = document.getElementById('logs-output');
  if (!out) return;
  out.textContent = 'Loading...';
  try {
    const data = source === 'panel'
      ? await apiGet('panel_logs', { lines })
      : await apiGet('stream_logs', { id: source, lines });
    out.textContent = data.logs || 'No logs yet.';
  } catch (err) {
    out.textContent = err.message;
  }
}

initDashboard();
