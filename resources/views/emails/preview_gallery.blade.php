<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>All Email Previews — {{ config('app.name', 'Pristine Agro') }}</title>
    <style>
        :root {
            --bg: #f1f5f9;
            --panel: #ffffff;
            --border: #dbe3ee;
            --text: #0f172a;
            --muted: #64748b;
            --accent: #0d7a43;
            --accent-soft: #ecfdf5;
            --sidebar-width: 310px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            height: 100vh;
            display: flex;
            overflow: hidden;
        }
        .sidebar {
            width: var(--sidebar-width);
            background: var(--panel);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }
        .sidebar-header {
            padding: 18px 18px 14px;
            border-bottom: 1px solid var(--border);
        }
        .sidebar-header h1 {
            margin: 0 0 4px;
            font-size: 16px;
            font-weight: 700;
            color: #0a4d29;
        }
        .sidebar-header p {
            margin: 0;
            font-size: 12px;
            color: var(--muted);
        }
        .filter-wrap {
            padding: 10px 14px;
            border-bottom: 1px solid var(--border);
        }
        .filter-input {
            width: 100%;
            padding: 8px 10px;
            font-size: 12.5px;
            border: 1px solid var(--border);
            border-radius: 6px;
            outline: none;
        }
        .filter-input:focus { border-color: var(--accent); }
        .nav-list {
            flex: 1;
            overflow-y: auto;
            padding: 8px 10px 24px;
        }
        .group-title {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--muted);
            padding: 12px 8px 6px;
        }
        .mail-item {
            display: block;
            width: 100%;
            text-align: left;
            background: transparent;
            border: 1px solid transparent;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 2px;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }
        .mail-item:hover {
            background: #f8fafc;
            border-color: var(--border);
        }
        .mail-item.active {
            background: var(--accent-soft);
            border-color: #a7f3d0;
        }
        .mail-item .name {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
        }
        .mail-item.active .name { color: #065f46; }
        .mail-item .meta {
            display: block;
            font-size: 11px;
            color: var(--muted);
            margin-top: 2px;
            font-family: ui-monospace, Consolas, monospace;
        }
        .main {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .toolbar {
            background: var(--panel);
            border-bottom: 1px solid var(--border);
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .toolbar-info {
            min-width: 0;
            flex: 1;
        }
        .toolbar-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .toolbar-sub {
            font-size: 11.5px;
            color: var(--muted);
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }
        .btn {
            border: 1px solid var(--border);
            background: var(--panel);
            color: var(--text);
            font-size: 12px;
            font-weight: 600;
            padding: 6px 11px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn:hover { background: #f8fafc; }
        .btn.active {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
        }
        .stage {
            flex: 1;
            overflow: auto;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 18px;
            background: #e2e8f0;
        }
        .frame-shell {
            width: 100%;
            height: calc(100vh - 96px);
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
            transition: width 0.2s ease;
        }
        .frame-shell.mobile { width: 390px; }
        .frame-shell iframe {
            width: 100%;
            height: 100%;
            border: 0;
            background: #ffffff;
        }
        @media (max-width: 820px) {
            body { flex-direction: column; overflow: auto; height: auto; }
            .sidebar { width: 100%; max-height: 280px; border-right: 0; border-bottom: 1px solid var(--border); }
            .frame-shell { height: 75vh; }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div class="sidebar-header">
            <h1>All Email Previews</h1>
            <p>{{ $totalCount }} templates &amp; variants &bull; Local/Testing only</p>
        </div>
        <div class="filter-wrap">
            <input type="search" id="mail-filter" class="filter-input" placeholder="Filter templates..." autocomplete="off" />
        </div>
        <nav class="nav-list" id="mail-nav">
            @foreach($groups as $group)
                <div class="mail-group">
                    <div class="group-title">{{ $group['category'] }}</div>
                    @foreach($group['items'] as $item)
                        <a
                            href="{{ route('mail.preview.all', ['type' => $item['key']]) }}"
                            class="mail-item {{ $selectedItem['key'] === $item['key'] ? 'active' : '' }}"
                            data-key="{{ $item['key'] }}"
                            data-label="{{ $item['label'] }}"
                            data-class="{{ $item['class'] }}"
                            data-view="{{ $item['view'] }}"
                            data-subject="{{ $item['subject'] }}"
                            data-url="{{ $item['url'] }}"
                            data-text-url="{{ $item['text_url'] }}"
                        >
                            <span class="name">{{ $item['label'] }}</span>
                            <span class="meta">{{ $item['class'] }} &bull; {{ $item['view'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    </aside>

    <main class="main">
        <header class="toolbar">
            <div class="toolbar-info">
                <div class="toolbar-title" id="preview-title">{{ $selectedItem['label'] }}</div>
                <div class="toolbar-sub" id="preview-sub">{{ $selectedItem['subject'] }} &bull; {{ $selectedItem['class'] }} ({{ $selectedItem['view'] }})</div>
            </div>
            <div class="toolbar-actions">
                <button type="button" class="btn active" data-mode="desktop">Desktop</button>
                <button type="button" class="btn" data-mode="mobile">Mobile (390px)</button>
                <button type="button" class="btn" data-mode="text">Plain Text</button>
                <a href="{{ $selectedItem['url'] }}" target="_blank" rel="noopener" class="btn" id="open-raw">Open Tab</a>
            </div>
        </header>

        <section class="stage">
            <div class="frame-shell" id="frame-shell">
                <iframe id="preview-frame" src="{{ $selectedItem['url'] }}" title="Email preview"></iframe>
            </div>
        </section>
    </main>

    <script>
        (function () {
            const frame = document.getElementById('preview-frame');
            const shell = document.getElementById('frame-shell');
            const title = document.getElementById('preview-title');
            const sub = document.getElementById('preview-sub');
            const openRaw = document.getElementById('open-raw');
            const filter = document.getElementById('mail-filter');
            const modeButtons = document.querySelectorAll('[data-mode]');
            const items = document.querySelectorAll('.mail-item');

            let currentMode = 'desktop';
            let activeItem = document.querySelector('.mail-item.active');

            function updateFrame() {
                if (!activeItem) {
                    return;
                }
                const htmlUrl = activeItem.dataset.url;
                const textUrl = activeItem.dataset.textUrl;
                const targetUrl = currentMode === 'text' ? textUrl : htmlUrl;

                shell.classList.toggle('mobile', currentMode === 'mobile');
                if (frame.getAttribute('src') !== targetUrl) {
                    frame.setAttribute('src', targetUrl);
                }

                title.textContent = activeItem.dataset.label;
                sub.textContent = activeItem.dataset.subject + ' • ' + activeItem.dataset.class + ' (' + activeItem.dataset.view + ')';
                openRaw.setAttribute('href', targetUrl);
            }

            items.forEach(function (el) {
                el.addEventListener('click', function (event) {
                    event.preventDefault();
                    items.forEach(function (other) {
                        other.classList.remove('active');
                    });
                    el.classList.add('active');
                    activeItem = el;
                    window.history.replaceState({}, '', el.getAttribute('href'));
                    updateFrame();
                });
            });

            modeButtons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    modeButtons.forEach(function (other) {
                        other.classList.remove('active');
                    });
                    btn.classList.add('active');
                    currentMode = btn.dataset.mode;
                    updateFrame();
                });
            });

            filter.addEventListener('input', function () {
                const query = filter.value.trim().toLowerCase();
                document.querySelectorAll('.mail-group').forEach(function (group) {
                    let visible = 0;
                    group.querySelectorAll('.mail-item').forEach(function (el) {
                        const hay = (el.dataset.label + ' ' + el.dataset.class + ' ' + el.dataset.view + ' ' + el.dataset.subject).toLowerCase();
                        const match = !query || hay.includes(query);
                        el.style.display = match ? '' : 'none';
                        if (match) {
                            visible++;
                        }
                    });
                    group.style.display = visible > 0 ? '' : 'none';
                });
            });
        })();
    </script>
</body>
</html>
