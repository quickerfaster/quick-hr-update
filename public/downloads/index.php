<?php
/**
 * APK Downloads Index
 *
 * Lists all .apk files in this directory for download.
 *
 * Served directly by Apache for /downloads/ — the physical directory
 * exists, so Laravel's front-controller rewrite is skipped and
 * DirectoryIndex serves this file.
 *
 * APKs are gitignored (see .gitignore: public/downloads/*.apk) and are
 * uploaded separately via cPanel File Manager or the Android build script.
 * This page auto-lists whatever APKs are present.
 */

$dir  = __DIR__;
$apks = glob($dir . '/*.apk') ?: [];

// Newest first
usort($apks, fn ($a, $b) => filemtime($b) <=> filemtime($a));

/**
 * Format bytes into a human-readable size.
 */
function human_size(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 1) . ' ' . $units[$i];
}

/**
 * Friendly metadata for known apps, with a sensible fallback.
 */
function app_meta(string $filename): array
{
    $slug = basename($filename, '.apk');

    $known = [
        'widelyhr-clock-app' => [
            'name'  => 'WidelyHR Clock App',
            'desc'  => 'Clock in/out from your phone with GPS, view your attendance history, and access the Employee Self-Service portal.',
            'icon'  => '🕐',
            'badge' => 'For employees',
        ],
        'widelyhr-kiosk-app' => [
            'name'  => 'WidelyHR Kiosk App',
            'desc'  => 'Shared office tablet kiosk with face recognition and PIN clock-in for all staff.',
            'icon'  => '🖥️',
            'badge' => 'For office tablets',
        ],
    ];

    return $known[$slug] ?? [
        'name'  => ucwords(str_replace(['-', '_'], ' ', $slug)),
        'desc'  => 'Android application package.',
        'icon'  => '📦',
        'badge' => 'Android',
    ];
}

$appName = 'WidelyHR';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>App Downloads — <?= htmlspecialchars($appName) ?></title>
    <style>
        :root {
            --brand: #1565C0;
            --brand-dark: #0D47A1;
            --bg: #f4f6fb;
            --card: #ffffff;
            --text: #1a2233;
            --muted: #64748b;
            --border: #e2e8f0;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            min-height: 100vh;
            padding: 24px 16px 64px;
        }
        .wrap { max-width: 720px; margin: 0 auto; }
        header { text-align: center; margin-bottom: 32px; }
        header .logo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 64px; height: 64px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--brand), var(--brand-dark));
            color: #fff;
            font-size: 30px;
            margin-bottom: 16px;
        }
        header h1 { font-size: 26px; font-weight: 700; }
        header p { color: var(--muted); margin-top: 6px; font-size: 15px; }

        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            display: flex;
            gap: 16px;
            align-items: flex-start;
            margin-bottom: 16px;
            transition: box-shadow .15s ease, transform .15s ease;
        }
        .card:hover {
            box-shadow: 0 8px 24px rgba(21, 101, 192, .12);
            transform: translateY(-2px);
        }
        .card .icon {
            flex: 0 0 auto;
            width: 52px; height: 52px;
            border-radius: 12px;
            background: #eef4fd;
            display: flex; align-items: center; justify-content: center;
            font-size: 26px;
        }
        .card .body { flex: 1 1 auto; min-width: 0; }
        .card .title-row {
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
        }
        .card h2 { font-size: 17px; font-weight: 600; }
        .badge {
            font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: .03em;
            color: var(--brand);
            background: #eef4fd;
            padding: 2px 8px; border-radius: 999px;
        }
        .card p { color: var(--muted); font-size: 14px; margin-top: 6px; }
        .meta {
            display: flex; gap: 14px; flex-wrap: wrap;
            margin-top: 10px; font-size: 12.5px; color: var(--muted);
        }
        .meta span { display: inline-flex; align-items: center; gap: 4px; }

        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            margin-top: 14px;
            background: var(--brand);
            color: #fff;
            text-decoration: none;
            font-weight: 600; font-size: 14px;
            padding: 10px 18px;
            border-radius: 10px;
            transition: background .15s ease;
        }
        .btn:hover { background: var(--brand-dark); }
        .btn svg { width: 16px; height: 16px; }

        .empty {
            background: var(--card);
            border: 1px dashed var(--border);
            border-radius: 16px;
            padding: 48px 24px;
            text-align: center;
            color: var(--muted);
        }
        .empty .big { font-size: 40px; margin-bottom: 12px; }

        footer {
            text-align: center;
            margin-top: 40px;
            color: var(--muted);
            font-size: 12.5px;
        }
        footer a { color: var(--brand); text-decoration: none; }
    </style>
</head>
<body>
    <div class="wrap">
        <header>
            <div class="logo">📱</div>
            <h1>App Downloads</h1>
            <p>Download the <?= htmlspecialchars($appName) ?> Android apps</p>
        </header>

        <?php if (empty($apks)): ?>
            <div class="empty">
                <div class="big">📭</div>
                <p>No apps are available for download right now.</p>
                <p style="margin-top:6px;font-size:13px;">Please check back later or contact your administrator.</p>
            </div>
        <?php else: ?>
            <?php foreach ($apks as $path): ?>
                <?php
                    $file = basename($path);
                    $meta = app_meta($file);
                    $size = human_size((int) filesize($path));
                    $date = date('M j, Y', filemtime($path));
                ?>
                <div class="card">
                    <div class="icon"><?= $meta['icon'] ?></div>
                    <div class="body">
                        <div class="title-row">
                            <h2><?= htmlspecialchars($meta['name']) ?></h2>
                            <span class="badge"><?= htmlspecialchars($meta['badge']) ?></span>
                        </div>
                        <p><?= htmlspecialchars($meta['desc']) ?></p>
                        <div class="meta">
                            <span>📦 <?= htmlspecialchars($size) ?></span>
                            <span>🗓️ Updated <?= htmlspecialchars($date) ?></span>
                            <span>🤖 Android</span>
                        </div>
                        <a class="btn" href="<?= htmlspecialchars(rawurlencode($file)) ?>" download>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="7 10 12 15 17 10"/>
                                <line x1="12" y1="15" x2="12" y2="3"/>
                            </svg>
                            Download APK
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <footer>
            <p>Need help installing? See the <a href="/docs/user/devices/README.md">Devices Guide</a> or contact your administrator.</p>
            <p style="margin-top:6px;">&copy; <?= date('Y') ?> <?= htmlspecialchars($appName) ?>. All rights reserved.</p>
        </footer>
    </div>
</body>
</html>
