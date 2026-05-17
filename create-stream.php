<?php
require_once __DIR__ . '/auth.php';
$uploads = uploaded_videos();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Create Stream - <?= e(panel_config('app_name')) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="min-h-screen premium-bg text-white">
<div class="mx-auto max-w-7xl px-5 py-6 lg:px-8">
    <header class="mb-7 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <p class="text-sm uppercase tracking-[0.35em] text-cyan-300/80">Create Stream</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight md:text-4xl">New Live Stream</h1>
            <p class="mt-2 text-slate-400">Create loop, one-time video or website stream.</p>
        </div>
        <div class="flex gap-3">
            <a href="/index.php" class="btn-soft">Dashboard</a>
            <a href="/logout.php" class="btn-soft btn-danger">Logout</a>
        </div>
    </header>

    <form id="create-form" class="grid gap-6 lg:grid-cols-5" enctype="multipart/form-data">
        <section class="glass rounded-3xl p-6 lg:col-span-2">
            <h2 class="text-xl font-black">Basic Setup</h2>
            <div class="mt-5 space-y-5">
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-300">Stream name</label>
                    <input name="name" class="input-premium" required placeholder="Website Promo Stream">
                </div>
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-300">YouTube stream key</label>
                    <input name="stream_key" class="input-premium" required placeholder="xxxx-xxxx-xxxx-xxxx-xxxx">
                    <p class="mt-2 text-xs text-slate-500">Your key is saved in JSON and masked in UI.</p>
                </div>
                <div>
                    <label class="mb-2 block text-sm font-medium text-slate-300">Stream type</label>
                    <select name="type" id="type" class="select-premium">
                        <option value="video_loop">Infinite video loop</option>
                        <option value="video_once">Single video stream</option>
                        <option value="website">Website stream</option>
                    </select>
                </div>
                <label class="flex items-center gap-3 rounded-2xl border border-slate-700/50 bg-slate-950/40 p-4">
                    <input type="checkbox" name="auto_start" value="1" checked class="h-5 w-5 rounded border-slate-600 bg-slate-900 text-cyan-500">
                    <span>
                        <span class="block font-bold">Start after create</span>
                        <span class="block text-sm text-slate-400">Create systemd service and start live stream immediately.</span>
                    </span>
                </label>
            </div>
        </section>

        <section class="glass rounded-3xl p-6 lg:col-span-3">
            <div id="video-fields">
                <h2 class="text-xl font-black">Video Source</h2>
                <div class="mt-5 grid gap-5 md:grid-cols-2">
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Upload MP4 video</label>
                        <input type="file" name="video_upload" accept="video/mp4" class="input-premium">
                        <p class="mt-2 text-xs text-slate-500">If selected, this file will be used for stream.</p>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Or select uploaded video</label>
                        <select name="existing_video" class="select-premium">
                            <option value="">No uploaded video selected</option>
                            <?php foreach ($uploads as $file): ?>
                                <option value="<?= e($file['path']) ?>"><?= e($file['name']) ?> - <?= e($file['size']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-medium text-slate-300">Or existing server video path</label>
                        <input name="video_path" class="input-premium" placeholder="/opt/stream-panel/uploads/final-loop.mp4">
                    </div>
                </div>
                <div class="mt-5 rounded-2xl border border-cyan-400/20 bg-cyan-500/10 p-4 text-sm text-cyan-100">
                    Infinite loop keeps running until you stop it. Single video stream ends automatically when video finishes.
                </div>
            </div>

            <div id="website-fields" class="hidden">
                <h2 class="text-xl font-black">Website Stream</h2>
                <div class="mt-5 grid gap-5 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-medium text-slate-300">Website URL</label>
                        <input name="website_url" id="website_url" class="input-premium" placeholder="https://example.com">
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Width</label>
                        <input name="width" id="width" type="number" value="1280" min="640" max="1920" class="input-premium">
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Height</label>
                        <input name="height" id="height" type="number" value="720" min="360" max="1920" class="input-premium">
                    </div>
                    <div class="md:col-span-2 rounded-2xl border border-amber-400/20 bg-amber-500/10 p-4 text-sm text-amber-100">
                        <strong>Note:</strong> Website preview below is only for crop planning. If the website blocks iframe preview, use browser screenshot/manual values. The final stream is captured by Chromium on the VPS.
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Browser load delay before stream starts</label>
                        <input name="start_delay" id="start_delay" type="number" value="15" min="3" max="300" class="input-premium">
                        <p class="mt-2 text-xs text-slate-500">Useful for heavy pages. The browser loads first, then FFmpeg starts streaming.</p>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-slate-300">Crop ratio helper</label>
                        <select id="crop_ratio" class="select-premium">
                            <option value="free">Free crop</option>
                            <option value="16:9">16:9 horizontal</option>
                            <option value="9:16">9:16 vertical</option>
                            <option value="1:1">1:1 square</option>
                            <option value="4:5">4:5 portrait</option>
                        </select>
                    </div>
                    <label class="md:col-span-2 flex items-center gap-3 rounded-2xl border border-slate-700/50 bg-slate-950/40 p-4">
                        <input type="checkbox" name="crop_enabled" id="crop_enabled" value="1" class="h-5 w-5 rounded border-slate-600 bg-slate-900 text-cyan-500">
                        <span>
                            <span class="block font-bold">Enable crop</span>
                            <span class="block text-sm text-slate-400">Crop the browser screen, then scale back to stream resolution.</span>
                        </span>
                    </label>
                    <div><label class="mb-2 block text-sm text-slate-300">Crop X</label><input name="crop_x" id="crop_x" type="number" value="0" min="0" class="input-premium"></div>
                    <div><label class="mb-2 block text-sm text-slate-300">Crop Y</label><input name="crop_y" id="crop_y" type="number" value="0" min="0" class="input-premium"></div>
                    <div><label class="mb-2 block text-sm text-slate-300">Crop Width</label><input name="crop_w" id="crop_w" type="number" value="1280" min="100" class="input-premium"></div>
                    <div><label class="mb-2 block text-sm text-slate-300">Crop Height</label><input name="crop_h" id="crop_h" type="number" value="720" min="100" class="input-premium"></div>
                    <div class="md:col-span-2">
                        <label class="mb-2 block text-sm font-medium text-slate-300">Overlay text</label>
                        <input name="overlay_text" id="overlay_text" class="input-premium" maxlength="140" placeholder="LIVE GRANADA">
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-300">Overlay position</label>
                        <select name="overlay_position" id="overlay_position" class="select-premium">
                            <option value="top-left">Top left</option>
                            <option value="top-right">Top right</option>
                            <option value="bottom-left">Bottom left</option>
                            <option value="bottom-right">Bottom right</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-300">Overlay size</label>
                        <input name="overlay_size" id="overlay_size" type="number" value="34" min="16" max="96" class="input-premium">
                    </div>
                </div>

                <div class="mt-6">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="font-bold">Interactive crop editor</h3>
                        <button type="button" class="btn-soft" id="load-preview">Load Website Preview</button>
                    </div>
                    <div class="preview-shell" id="preview-shell">
                        <iframe id="site-preview" src="about:blank" referrerpolicy="no-referrer"></iframe>
                        <div id="crop-box" class="crop-box hidden">
                            <span class="crop-handle crop-handle-nw"></span>
                            <span class="crop-handle crop-handle-ne"></span>
                            <span class="crop-handle crop-handle-sw"></span>
                            <span class="crop-handle crop-handle-se"></span>
                        </div>
                        <div id="overlay-preview" class="overlay-preview hidden">Overlay</div>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">Drag the cyan box to crop. Resize from corners. The numeric crop fields update automatically. Some websites block iframe preview; VPS capture can still work.</p>
                </div>
            </div>

            <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                <button class="btn-primary" id="create-btn" type="submit">Create Stream</button>
                <a href="/index.php" class="btn-soft">Cancel</a>
                <span id="create-message" class="self-center text-sm text-slate-400"></span>
            </div>
        </section>
    </form>
</div>
<script src="/assets/app.js"></script>
<script>
initCreateStreamPage();
</script>
</body>
</html>
