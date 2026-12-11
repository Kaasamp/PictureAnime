<?php
require_once __DIR__ . '/session_config.php';
require_once 'funtion.php';

if (!isset($conn) || !$conn) {
    $conn = mysqli_connect("localhost", "root", "", "db_picteranime");
    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
    mysqli_set_charset($conn, "utf8mb4");
}

// Auto-create tabel komentar episode jika belum ada
@$conn->query("
    CREATE TABLE IF NOT EXISTS episode_comments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        episode_key VARCHAR(255) NOT NULL,
        user_id INT NOT NULL,
        username VARCHAR(100) NOT NULL,
        comment TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_episode_key (episode_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$baseApi = "https://www.sankavollerei.web.id";

// Helper deteksi kolom di tabel `users` secara aman
function detectUserColumns($conn) {
    $res = @$conn->query("SHOW COLUMNS FROM `users`");
    $cols = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[strtolower((string)$row['Field'])] = (string)$row['Field'];
            }
        }
    }

    $avatarCol = null;
    foreach (['avatar', 'photo', 'foto', 'profile_pic', 'profile_picture', 'profile_photo', 'pp', 'image'] as $c) {
        if (isset($cols[$c])) {
            $avatarCol = $cols[$c];
            break;
        }
    }

    $rankCol = null;
    foreach (['rank', 'user_rank', 'tier', 'badge', 'role_rank'] as $r) {
        if (isset($cols[$r])) {
            $rankCol = $cols[$r];
            break;
        }
    }

    $xpCol = null;
    foreach (['xp', 'exp', 'watch_xp', 'total_xp'] as $x) {
        if (isset($cols[$x])) {
            $xpCol = $cols[$x];
            break;
        }
    }

    return ['avatar' => $avatarCol, 'rank' => $rankCol, 'xp' => $xpCol];
}

function resolveProfileRank($rowLocal) {
    if (!empty($rowLocal['user_rank'])) {
        return trim((string)$rowLocal['user_rank']);
    }
    if (isset($rowLocal['user_xp']) && is_numeric($rowLocal['user_xp'])) {
        $xp = (int)$rowLocal['user_xp'];
        if ($xp >= 50000) return 'SSS+';
        if ($xp >= 25000) return 'SSS';
        if ($xp >= 10000) return 'SS';
        if ($xp >= 5000)  return 'S';
        if ($xp >= 2000)  return 'A';
    }
    return '';
}

function getProfileAvatarBorderClass($rankStr) {
    $r = strtoupper(trim((string)$rankStr));
    if (strpos($r, 'SSS+') !== false) {
        return 'border-2 border-amber-300 ring-2 ring-[#8b5cf6]/80 shadow-lg shadow-[#8b5cf6]/35';
    }
    if (strpos($r, 'SSS') !== false) {
        return 'border-2 border-amber-400 ring-2 ring-amber-500/60 shadow-md shadow-amber-500/25';
    }
    if (strpos($r, 'SS') !== false) {
        return 'border-2 border-[#8b5cf6] ring-2 ring-[#8b5cf6]/60 shadow-md shadow-[#8b5cf6]/25';
    }
    if (strpos($r, 'S') !== false) {
        return 'border-2 border-purple-400 ring-2 ring-indigo-500/50';
    }
    if ($r === 'A') {
        return 'border-2 border-cyan-400 ring-1 ring-cyan-400/50';
    }
    return 'border-2 border-[#8b5cf6]/70 ring-1 ring-white/15';
}

function resolveAvatarSrc($rawVal) {
    $raw = trim((string)$rawVal);
    if ($raw === '') return '';
    if (filter_var($raw, FILTER_VALIDATE_URL)) {
        return $raw;
    }
    $clean = ltrim($raw, '/');
    if (file_exists(__DIR__ . '/' . $clean)) {
        return $clean;
    }
    $baseName = basename($clean);
    foreach (['uploads/', 'uploads/avatars/', 'assets/img/', 'assets/img/avatars/', 'assets/img/avatar/'] as $dir) {
        if (file_exists(__DIR__ . '/' . $dir . $baseName)) {
            return $dir . $baseName;
        }
    }
    return $clean;
}

// Helper panggil API dengan cache & timeout cepat agar anti-blank
function fetchWatchApi($url, $ttl = 600, $timeout = 4) {
    $cacheDir = __DIR__ . '/cache_watch';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/' . md5($url) . '.json';
    $staleData = null;

    if (file_exists($cacheFile)) {
        $age    = time() - filemtime($cacheFile);
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            if ($age < $ttl) return $cached;
            $staleData = $cached;
        }
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json, text/plain, */*',
            'Referer: https://www.sankavollerei.web.id/'
        ]
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $decoded = json_decode($res, true);
        if (is_array($decoded) && !empty($decoded)) {
            @file_put_contents($cacheFile, json_encode($decoded), LOCK_EX);
            return $decoded;
        }
    }

    return $staleData ?? [];
}

function resolveServerStreamUrl($baseApi, $serverId) {
    if ($serverId === '') return '';
    $resServer = fetchWatchApi("{$baseApi}/anime/server/" . urlencode($serverId), 600, 4);
    $data      = $resServer['data'] ?? $resServer;

    if (is_string($data) && filter_var($data, FILTER_VALIDATE_URL)) {
        return $data;
    }

    return $data['url']
        ?? $data['embedUrl']
        ?? $data['embed']
        ?? $data['streamUrl']
        ?? $data['link']
        ?? '';
}

function normalizeStreamQualities($data) {
    if (!empty($data['server']['qualities']) && is_array($data['server']['qualities'])) {
        return $data['server']['qualities'];
    }

    $mirrors = $data['mirrors'] ?? $data['sources'] ?? [];
    if (!is_array($mirrors) || empty($mirrors)) {
        return [];
    }

    $serverList = [];
    foreach ($mirrors as $m) {
        if (!is_array($m)) continue;
        $directUrl = $m['url'] ?? $m['embedUrl'] ?? $m['streamUrl'] ?? $m['link'] ?? '';
        $sId       = $m['serverId'] ?? $m['id'] ?? '';
        $label     = $m['title'] ?? $m['name'] ?? $m['server'] ?? 'Mirror';

        if ($sId !== '' || $directUrl !== '') {
            $serverList[] = [
                'title'     => $label,
                'serverId'  => $sId,
                'directUrl' => $directUrl
            ];
        }
    }

    if (empty($serverList)) {
        return [];
    }

    return [[
        'title'      => 'Mirror',
        'serverList' => $serverList
    ]];
}

function normalizeDownloadGroups($data) {
    if (!empty($data['downloadUrl']['qualities']) && is_array($data['downloadUrl']['qualities'])) {
        return $data['downloadUrl']['qualities'];
    }

    $rawDownloads = $data['downloads'] ?? $data['download'] ?? [];
    if (!is_array($rawDownloads) || empty($rawDownloads)) {
        return [];
    }

    $groups = [];
    foreach ($rawDownloads as $key => $val) {
        if (!is_array($val)) continue;

        if (isset($val['urls']) && is_array($val['urls'])) {
            $groups[] = [
                'title' => $val['title'] ?? (is_string($key) ? $key : 'Resolusi'),
                'urls'  => $val['urls']
            ];
            continue;
        }

        $urls = [];
        foreach ($val as $item) {
            if (is_array($item) && !empty($item['url'])) {
                $urls[] = [
                    'title' => $item['title'] ?? $item['host'] ?? $item['server'] ?? 'Download',
                    'url'   => $item['url']
                ];
            }
        }
        if (!empty($urls)) {
            $groups[] = [
                'title' => is_string($key) ? $key : 'Download',
                'urls'  => $urls
            ];
        }
    }

    return $groups;
}

// ==================== ENDPOINT AJAX GANTI SERVER (TANPA RELOAD) ====================
if (isset($_GET['ajax_server']) && $_GET['ajax_server'] === '1') {
    header('Content-Type: application/json');
    $reqServerId = trim($_GET['server'] ?? '');
    $directUrl   = trim($_GET['url'] ?? '');

    if ($directUrl !== '' && filter_var($directUrl, FILTER_VALIDATE_URL)) {
        echo json_encode(['status' => 'ok', 'url' => $directUrl]);
        exit;
    }

    $streamUrl = resolveServerStreamUrl($baseApi, $reqServerId);
    if ($streamUrl !== '') {
        echo json_encode(['status' => 'ok', 'url' => $streamUrl]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Server tidak merespons atau URL tidak ditemukan.']);
    }
    exit;
}

// ==================== 1. DETEKSI MODE, USER & PARAMETER ====================
$epSlug    = trim($_GET['ep_slug'] ?? $_GET['episode_slug'] ?? '');
$animeSlug = trim($_GET['slug'] ?? '');
$serverId  = trim($_GET['server'] ?? '');
$id        = isset($_GET['id']) ? intval($_GET['id']) : 0;
$ep        = isset($_GET['ep']) ? max(1, intval($_GET['ep'])) : 1;

if ($epSlug === '' && $animeSlug !== '') {
    $resAutoDetail = fetchWatchApi("{$baseApi}/anime/anime/" . urlencode($animeSlug), 900, 3);
    $autoEpList    = array_reverse($resAutoDetail['data']['episodeList'] ?? []);
    if (!empty($autoEpList)) {
        $targetIndex = min(count($autoEpList) - 1, max(0, $ep - 1));
        $epSlug      = $autoEpList[$targetIndex]['episodeId'] ?? ($autoEpList[0]['episodeId'] ?? '');
    }
}

$isApi = ($epSlug !== '');

// Resolusi User ID & Username yang akurat
$uid      = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$sessUser = trim((string)($_SESSION['username'] ?? $_SESSION['user'] ?? ''));
if ($uid <= 0 && $sessUser !== '') {
    $safeU = mysqli_real_escape_string($conn, $sessUser);
    $qU    = mysqli_query($conn, "SELECT id, username FROM users WHERE username = '$safeU' LIMIT 1");
    if ($qU && $rowU = mysqli_fetch_assoc($qU)) {
        $uid = (int)$rowU['id'];
        $sessUser = $rowU['username'];
        $_SESSION['user_id'] = $uid;
    }
} elseif ($uid > 0 && $sessUser === '') {
    $qU = mysqli_query($conn, "SELECT username FROM users WHERE id = $uid LIMIT 1");
    if ($qU && $rowU = mysqli_fetch_assoc($qU)) {
        $sessUser = $rowU['username'];
    }
}

$episodeCommentKey = $epSlug !== ''
    ? "api:{$epSlug}"
    : ($id > 0 ? "db:{$id}:ep{$ep}" : '');

// ==================== PROSES SIMPAN KOMENTAR KE DB ====================
$commentError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_comment']) && $episodeCommentKey !== '') {
    if ($uid <= 0) {
        $commentError = 'Silakan login terlebih dahulu untuk mengirim komentar.';
    } else {
        $commentText = trim((string)($_POST['comment_text'] ?? ''));
        if ($commentText === '') {
            $commentError = 'Komentar tidak boleh kosong.';
        } elseif (mb_strlen($commentText) > 600) {
            $commentError = 'Komentar maksimal 600 karakter.';
        } else {
            $authorName = $sessUser !== '' ? $sessUser : "User #{$uid}";
            $stmtCmt = @$conn->prepare("INSERT INTO episode_comments (episode_key, user_id, username, comment) VALUES (?, ?, ?, ?)");
            if ($stmtCmt) {
                $stmtCmt->bind_param("siss", $episodeCommentKey, $uid, $authorName, $commentText);
                $stmtCmt->execute();
                $stmtCmt->close();
            }
            $redirect = $_SERVER['REQUEST_URI'];
            if (strpos($redirect, '#episode-comments') === false) {
                $redirect .= '#episode-comments';
            }
            header("Location: " . $redirect);
            exit;
        }
    }
}

// ==================== 2. TAMBAH +25 EXP OTOMATIS ====================
$xpAddedInfo = null;
if ($uid > 0 && ($isApi || $id > 0) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($serverId === '' && function_exists('addWatchExp')) {
        $xpAddedInfo = addWatchExp($conn, $uid, 25);
    }
}

// Variabel standar tampilan
$pageTitle       = 'Nonton Anime';
$animeTitleOnly  = 'Anime';
$animePoster     = '';
$favTargetId     = '';
$backUrl         = 'index.php';
$embedUrl        = '';
$prevUrl         = '';
$nextUrl         = '';
$qualities       = [];
$downloads       = [];
$apiEpisodes     = [];
$episodeComments = [];
$dbUploaded      = [];
$max_episode     = 0;

// ==================== 3. LOGIKA PENGAMBILAN DATA VIDEO ====================
if ($isApi) {
    $resEp  = fetchWatchApi("{$baseApi}/anime/episode/" . urlencode($epSlug), 600, 4);
    $epData = $resEp['data'] ?? [];

    $kompiData = [];
    if (empty($epData['defaultStreamingUrl']) && empty($epData['server']['qualities'])) {
        $resKompiEp = fetchWatchApi("{$baseApi}/anime/animekompi/episode/" . rawurlencode($epSlug), 600, 3);
        $kompiData  = $resKompiEp['data'] ?? $resKompiEp ?? [];
    }

    $mergedEpData = is_array($kompiData) && !empty($kompiData)
        ? array_merge($epData, $kompiData)
        : $epData;

    $pageTitle   = $mergedEpData['title'] ?? $epData['title'] ?? $epSlug;
    $animeSlug   = $epData['animeId'] ?? $mergedEpData['animeId'] ?? $animeSlug;
    $favTargetId = $animeSlug !== '' ? $animeSlug : $epSlug;

    $embedUrl = $epData['defaultStreamingUrl']
             ?? $kompiData['defaultStreamingUrl']
             ?? $kompiData['defaultIframe']
             ?? $kompiData['iframe']
             ?? '';

    $qualities = !empty($epData['server']['qualities'])
        ? $epData['server']['qualities']
        : normalizeStreamQualities($mergedEpData);

    $downloads = !empty($epData['downloadUrl']['qualities'])
        ? $epData['downloadUrl']['qualities']
        : normalizeDownloadGroups($mergedEpData);

    $prevSlug = $epData['prevEpisode']['episodeId'] ?? $mergedEpData['prevEpisode']['episodeId'] ?? '';
    $nextSlug = $epData['nextEpisode']['episodeId'] ?? $mergedEpData['nextEpisode']['episodeId'] ?? '';

    if ($prevSlug !== '') {
        $prevUrl = "watch.php?ep_slug=" . urlencode($prevSlug);
    }
    if ($nextSlug !== '') {
        $nextUrl = "watch.php?ep_slug=" . urlencode($nextSlug);
    }

    if ($serverId !== '') {
        $customUrl = resolveServerStreamUrl($baseApi, $serverId);
        if ($customUrl !== '') {
            $embedUrl = $customUrl;
        }
    } elseif ($embedUrl === '' && !empty($qualities)) {
        foreach ($qualities as $q) {
            $firstSrv = $q['serverList'][0] ?? [];
            $firstId  = $firstSrv['serverId'] ?? '';
            $firstUrl = $firstSrv['directUrl'] ?? '';

            if ($firstUrl !== '' && filter_var($firstUrl, FILTER_VALIDATE_URL)) {
                $embedUrl = $firstUrl;
                break;
            }
            if ($firstId !== '') {
                $fallbackUrl = resolveServerStreamUrl($baseApi, $firstId);
                if ($fallbackUrl !== '') {
                    $embedUrl = $fallbackUrl;
                    $serverId = $firstId;
                    break;
                }
            }
        }
    }

    if ($animeSlug !== '') {
        $backUrl        = "detail.php?slug=" . urlencode($animeSlug);
        $resDetail      = fetchWatchApi("{$baseApi}/anime/anime/" . urlencode($animeSlug), 1200, 3);
        $detailData     = $resDetail['data'] ?? [];
        $animeTitleOnly = $detailData['title'] ?? $pageTitle;
        $animePoster    = $detailData['poster'] ?? '';
        $apiEpisodes    = array_reverse($detailData['episodeList'] ?? []);
    }

    $resComments = fetchWatchApi("{$baseApi}/anime/animekompi/episode/" . rawurlencode($epSlug) . "/comments", 300, 2);
    $apiCmts     = $resComments['data']['comments']
                ?? $resComments['comments']
                ?? (is_array($resComments['data'] ?? null) ? $resComments['data'] : []);
    if (is_array($apiCmts)) {
        foreach ($apiCmts as $c) {
            if (is_array($c)) $episodeComments[] = $c;
        }
    }

    $epNumStr = '1';
    if (preg_match('/(?:episode|ep)[\s\-_]*(\d+)/i', $pageTitle . ' ' . $epSlug, $mEp)) {
        $epNumStr = $mEp[1];
    }

    if ($uid > 0 && $favTargetId !== '' && function_exists('saveWatchHistory')) {
        saveWatchHistory($conn, $uid, [
            'anime_slug' => $favTargetId,
            'title'      => $animeTitleOnly,
            'image_url'  => $animePoster,
            'episode'    => $epNumStr,
            'watch_time' => 0,
        ]);
    }

} else {
    $backUrl     = ($id > 0) ? "detail.php?id={$id}" : "index.php";
    $favTargetId = $id > 0 ? (string)$id : '';

    $dbAnime = null;
    if ($id > 0 && ($stmt = $conn->prepare("SELECT title, image_url, embed_url FROM anime_list WHERE id = ? LIMIT 1"))) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $dbAnime = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if (!$dbAnime) {
        header("Location: index.php");
        exit;
    }

    $animeTitleOnly = $dbAnime['title'];
    $animePoster    = $dbAnime['image_url'] ?? '';
    $pageTitle      = "{$animeTitleOnly} - Episode {$ep}";

    $epMap = [];
    if ($id > 0 && ($epListStmt = $conn->prepare("SELECT episode_number, embed_url FROM episodes WHERE anime_id = ? ORDER BY episode_number ASC"))) {
        $epListStmt->bind_param("i", $id);
        $epListStmt->execute();
        $epRes = $epListStmt->get_result();
        while ($row = $epRes->fetch_assoc()) {
            $num = intval($row['episode_number']);
            $epMap[$num]  = $row['embed_url'];
            $dbUploaded[] = $num;
        }
        $epListStmt->close();
    }

    if (!empty($dbUploaded)) {
        $max_episode = max($dbUploaded);
    }

    if (isset($epMap[$ep]) && !empty($epMap[$ep])) {
        $embedUrl = $epMap[$ep];
    } elseif ($ep > 1 && isset($epMap[1])) {
        header("Location: watch.php?id={$id}&ep=1");
        exit;
    } else {
        $embedUrl = $epMap[1] ?? ($dbAnime['embed_url'] ?? '');
    }

    if ($ep > 1 && $max_episode > 0) {
        $prevUrl = "watch.php?id={$id}&ep=" . ($ep - 1);
    }
    if ($ep < $max_episode) {
        $nextUrl = "watch.php?id={$id}&ep=" . ($ep + 1);
    }

    if ($uid > 0 && $id > 0 && function_exists('saveWatchHistory')) {
        saveWatchHistory($conn, $uid, [
            'anime_id'   => $id,
            'title'      => $animeTitleOnly,
            'image_url'  => $animePoster,
            'episode'    => (string)$ep,
            'watch_time' => 0,
        ]);
    }
}

// Ambil komentar lokal + PP + border rank profil dari tabel `users`
if ($episodeCommentKey !== '') {
    $uCols    = detectUserColumns($conn);
    $selectU  = [];
    if ($uCols['avatar'] !== null) $selectU[] = "u.`{$uCols['avatar']}` AS user_avatar";
    if ($uCols['rank'] !== null)   $selectU[] = "u.`{$uCols['rank']}` AS user_rank";
    if ($uCols['xp'] !== null)     $selectU[] = "u.`{$uCols['xp']}` AS user_xp";

    $extraSql = !empty($selectU) ? ', ' . implode(', ', $selectU) : '';
    $joinSql  = !empty($selectU) ? 'LEFT JOIN users u ON u.id = ec.user_id' : '';

    $qLocal = @$conn->prepare("
        SELECT ec.username, ec.comment, ec.created_at{$extraSql}
        FROM episode_comments ec
        {$joinSql}
        WHERE ec.episode_key = ?
        ORDER BY ec.id DESC
    ");

    if ($qLocal) {
        $qLocal->bind_param("s", $episodeCommentKey);
        $qLocal->execute();
        $resLocal = $qLocal->get_result();
        while ($rowLocal = $resLocal->fetch_assoc()) {
            $ppSrc      = isset($rowLocal['user_avatar']) ? resolveAvatarSrc($rowLocal['user_avatar']) : '';
            $rankLabel  = resolveProfileRank($rowLocal);
            array_unshift($episodeComments, [
                'author'    => $rowLocal['username'],
                'avatar'    => $ppSrc,
                'rank'      => $rankLabel,
                'message'   => $rowLocal['comment'],
                'createdAt' => $rowLocal['created_at']
            ]);
        }
        $qLocal->close();
    }
}

// ==================== 4. CEK STATUS FAVORIT USER ====================
$isFavorited = false;
if ($uid > 0 && $favTargetId !== '') {
    $cekFav = @$conn->prepare("SELECT id FROM favorites WHERE user_id = ? AND anime_id = ? LIMIT 1");
    if ($cekFav) {
        $cekFav->bind_param("is", $uid, $favTargetId);
        $cekFav->execute();
        $isFavorited = $cekFav->get_result()->num_rows > 0;
        $cekFav->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f19">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Nonton <?= htmlspecialchars($pageTitle); ?> - PicterAnime</title>
    <script>
        document.documentElement.classList.toggle('dark', localStorage.getItem('theme') !== 'light');
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        darkBg: '#0b0f19',
                        cardBg: '#131b2e',
                        primaryNeon: '#8b5cf6',
                        accentNeon: '#8b5cf6',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
            overscroll-behavior-y: contain;
            touch-action: manipulation;
        }
        button, a { -webkit-tap-highlight-color: transparent; user-select: none; }
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b0f19; }
        ::-webkit-scrollbar-thumb { background: #1f293d; border-radius: 4px; }

        /* ==================== PURE CSS INSTANT LOADER & CURTAIN ==================== */
        #pageLoader {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: #0b0f19;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.35s ease, visibility 0.35s ease;
        }
        #pageLoader.loader-done {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }
        #pageTransitionCurtain {
            position: fixed;
            inset: 0;
            z-index: 9998;
            background: linear-gradient(180deg, #0b0f19 0%, #17122b 100%);
            border-bottom: 2px solid #8b5cf6;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transform-origin: top;
            transform: scaleY(0);
            pointer-events: none;
            transition: transform 0.36s cubic-bezier(0.77, 0, 0.175, 1);
        }
        #pageTransitionCurtain.is-entering {
            transform-origin: bottom;
            transform: scaleY(1);
        }
        .pure-ring-wrap {
            position: relative;
            width: 72px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }
        .pure-ring-outer {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 3px solid rgba(139, 92, 246, 0.18);
            border-top-color: #8b5cf6;
            animation: pureSpin 0.85s linear infinite;
        }
        .pure-ring-inner {
            position: absolute;
            inset: 10px;
            border-radius: 50%;
            border: 3px solid transparent;
            border-bottom-color: #a78bfa;
            animation: pureSpin 1.2s linear infinite reverse;
        }
        .pure-play-core {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #8b5cf6;
            box-shadow: 0 0 20px rgba(139, 92, 246, 0.65);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .pure-play-triangle {
            width: 0;
            height: 0;
            margin-left: 3px;
            border-top: 6px solid transparent;
            border-bottom: 6px solid transparent;
            border-left: 10px solid #ffffff;
        }
        @keyframes pureSpin { to { transform: rotate(360deg); } }
        @keyframes loaderBar {
            0% { width: 0%; transform: translateX(-20%); }
            50% { width: 75%; }
            100% { width: 100%; transform: translateX(0%); }
        }
        .animate-loader-bar { animation: loaderBar 1.2s ease-in-out infinite; }

        /* ==================== AMBIENT & ANIMASI ==================== */
        @keyframes ambientPulse {
            0%, 100% { transform: scale(1.22) translate3d(0, 0, 0); opacity: 0.42; }
            50%      { transform: scale(1.30) translate3d(0, -1%, 0); opacity: 0.58; }
        }
        .ambient-glow-anim { animation: ambientPulse 10s ease-in-out infinite; }

        @keyframes navDrop {
            0% { opacity: 0; transform: translateY(-100%); }
            100% { opacity: 1; transform: translateY(0); }
        }
        @keyframes panelEntrance {
            0% { opacity: 0; transform: translateY(20px) scale(0.985); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes heartBurst {
            0% { transform: scale(1); }
            35% { transform: scale(1.42) rotate(-10deg); }
            65% { transform: scale(0.9) rotate(8deg); }
            100% { transform: scale(1) rotate(0deg); }
        }
        @keyframes sparkFloat {
            0% { transform: translateY(100vh) scale(0) rotate(0deg); opacity: 0; }
            15% { opacity: 0.65; }
            85% { opacity: 0.45; }
            100% { transform: translateY(-12vh) scale(1.2) rotate(360deg); opacity: 0; }
        }
        @keyframes themeSpin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.22); }
            100% { transform: rotate(360deg) scale(1); }
        }
        @keyframes commentSlideIn {
            0% { opacity: 0; transform: translateY(14px) scale(0.98); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes toastSlideUp {
            0% { opacity: 0; transform: translateY(24px) scale(0.92); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes modalPopIn {
            0% { opacity: 0; transform: scale(0.88) translateY(18px); }
            65% { opacity: 1; transform: scale(1.02) translateY(-2px); }
            100% { opacity: 1; transform: scale(1) translateY(0); }
        }

        #scrollProgressBar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 0%;
            z-index: 999;
            background: #8b5cf6;
            box-shadow: 0 0 12px rgba(139, 92, 246, 0.75);
            pointer-events: none;
            transition: width 0.08s linear;
        }

        header {
            animation: navDrop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
            transition: box-shadow 0.35s ease, border-color 0.35s ease;
        }
        header.header-scrolled {
            box-shadow: 0 10px 30px -10px rgba(139, 92, 246, 0.25);
            border-bottom-color: rgba(139, 92, 246, 0.35) !important;
        }

        .watch-panel-anim {
            opacity: 0;
            transform: translateY(20px) scale(0.985);
            transition: opacity 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        transform 0.6s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.3s ease,
                        box-shadow 0.35s ease;
        }
        .watch-panel-anim.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        .player-glow-box {
            animation: panelEntrance 0.65s cubic-bezier(0.22, 1, 0.36, 1) both;
            transition: box-shadow 0.45s ease, border-color 0.35s ease;
        }
        @media (hover: hover) and (pointer: fine) {
            .player-glow-box:hover {
                border-color: rgba(139, 92, 246, 0.55);
                box-shadow: 0 24px 100px -12px rgba(139, 92, 246, 0.55);
            }
        }

        .heart-burst-anim { animation: heartBurst 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) both; }
        .comment-card-anim { opacity: 0; animation: commentSlideIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards; }
        #xpToast { animation: toastSlideUp 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) both; }
        #loginPromptModal:not(.hidden) > div { animation: modalPopIn 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both; }
        .spark-dot { position: absolute; border-radius: 9999px; pointer-events: none; animation: sparkFloat linear infinite; }
        .theme-spin { animation: themeSpin 0.5s cubic-bezier(0.34, 1.56, 0.64, 1); }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ==================== ANDROID APK NATIVE MOBILE UI ==================== */
        @media (max-width: 767px) {
            body {
                padding-top: env(safe-area-inset-top, 0px);
                padding-bottom: calc(82px + env(safe-area-inset-bottom, 0px));
            }
            header {
                position: sticky;
                top: 0;
                z-index: 60;
                background: rgba(11, 15, 25, 0.94) !important;
                border-bottom: 1px solid rgba(148, 163, 184, 0.14) !important;
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
            }
            header > div {
                height: 58px !important;
                padding-left: 12px !important;
                padding-right: 12px !important;
            }
            #ambientPosterGlow { filter: blur(70px) saturate(125%) !important; }
            #ambientVideoCanvas { display: none !important; }
            .spark-dot { display: none !important; }
            #scrollProgressBar { height: 2px !important; }
        }
    </style>
</head>
<body class="relative bg-slate-100 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen transition-colors duration-300 overflow-x-hidden">

    <!-- ==================== 1. SMOOTH PAGE TRANSITION CURTAIN ==================== -->
    <div id="pageTransitionCurtain" aria-hidden="true">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <span style="color:#f8fafc;font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase;">
            Memuat <span style="color:#8b5cf6;">Episode...</span>
        </span>
    </div>

    <!-- ==================== 2. PURE CSS INSTANT PAGE LOADER ==================== -->
    <div id="pageLoader">
        <div class="pure-ring-wrap">
            <div class="pure-ring-outer"></div>
            <div class="pure-ring-inner"></div>
            <div class="pure-play-core">
                <div class="pure-play-triangle"></div>
            </div>
        </div>
        <p style="color:#f8fafc;font-size:13px;font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:10px;">
            Picter <span style="color:#8b5cf6;">Anime</span>
        </p>
        <div style="width:150px;height:4px;background:#1e293b;border-radius:999px;overflow:hidden;">
            <div class="animate-loader-bar" style="height:100%;background:#8b5cf6;border-radius:999px;"></div>
        </div>
    </div>

    <!-- ==================== TOP SCROLL PROGRESS BAR ==================== -->
    <div id="scrollProgressBar" aria-hidden="true"></div>

    <!-- ==================== AMBIENT GLOW BACKGROUND & SPARKS ==================== -->
    <div id="ambientParticles" class="fixed inset-0 -z-10 overflow-hidden pointer-events-none select-none">
        <?php if (!empty($animePoster)): ?>
            <img id="ambientPosterGlow"
                 src="<?= htmlspecialchars($animePoster); ?>"
                 alt=""
                 aria-hidden="true"
                 class="w-full h-full object-cover blur-[95px] saturate-150 ambient-glow-anim transition-opacity duration-700">
        <?php else: ?>
            <div class="absolute -top-24 left-1/4 w-[520px] h-[520px] rounded-full bg-[#8b5cf6]/25 blur-[130px] ambient-glow-anim"></div>
            <div class="absolute top-1/3 right-1/4 w-[460px] h-[460px] rounded-full bg-[#8b5cf6]/20 blur-[130px] ambient-glow-anim"></div>
        <?php endif; ?>

        <canvas id="ambientVideoCanvas"
                class="hidden fixed inset-0 w-full h-full scale-125 blur-[100px] opacity-60 saturate-150 transition-opacity duration-700"></canvas>

        <div class="absolute inset-0 bg-gradient-to-b from-white/55 via-white/75 to-white/90 dark:from-darkBg/40 dark:via-darkBg/65 dark:to-darkBg/90"></div>
    </div>

    <!-- ==================== APP BAR / HEADER (DESKTOP & ANDROID) ==================== -->
    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-xl border-b border-slate-900/10 dark:border-white/10">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 h-16 md:h-20 flex items-center justify-between gap-2">
            <!-- Mobile Back + Judul Episode -->
            <div class="flex items-center gap-2.5 min-w-0 flex-1 md:flex-initial">
                <a href="<?= htmlspecialchars($backUrl); ?>" aria-label="Kembali ke Detail" class="md:hidden w-9 h-9 rounded-xl bg-slate-800/80 border border-slate-700/80 text-slate-100 flex items-center justify-center active:scale-90 transition-transform flex-shrink-0">
                    <i class="fa-solid fa-arrow-left text-xs"></i>
                </a>
                <span class="md:hidden text-xs sm:text-sm font-extrabold text-white truncate">
                    <?= htmlspecialchars($pageTitle); ?>
                </span>

                <!-- Logo Desktop -->
                <a href="index.php" class="hidden md:flex items-center gap-3 group">
                    <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-24 w-auto object-contain transition-transform duration-300 group-hover:scale-105" onerror="this.style.display='none'">
                </a>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <a href="pengaturan.php?tab=tampilan" class="w-9 h-9 md:w-10 md:h-10 rounded-xl md:rounded-full bg-white/60 dark:bg-white/10 backdrop-blur-md border border-slate-900/10 dark:border-white/15 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:border-[#8b5cf6] hover:text-[#8b5cf6] active:scale-90 transition-all" title="Pengaturan Tampilan">
                    <i class="fa-solid fa-gear text-xs md:text-sm"></i>
                </a>
                <button id="themeToggleBtn" type="button" class="w-9 h-9 md:w-10 md:h-10 rounded-xl md:rounded-full bg-white/60 dark:bg-white/10 backdrop-blur-md border border-slate-900/10 dark:border-white/15 flex items-center justify-center text-slate-700 dark:text-amber-400 hover:border-[#8b5cf6] active:scale-90 transition-all" title="Ganti Mode Gelap / Terang">
                    <i id="themeIcon" class="fa-solid fa-sun text-xs md:text-sm"></i>
                </button>
                <a href="<?= htmlspecialchars($backUrl); ?>" class="hidden md:flex group px-5 py-2.5 bg-white/60 hover:bg-white/80 dark:bg-white/10 dark:hover:bg-white/20 hover:-translate-x-0.5 backdrop-blur-md text-slate-800 dark:text-slate-100 text-sm font-semibold rounded-xl border border-slate-900/10 dark:border-white/15 items-center gap-2 transition-all">
                    <i class="fa-solid fa-arrow-left transition-transform duration-300 group-hover:-translate-x-1"></i> Kembali ke Detail
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-0 md:px-6 lg:px-8 pt-0 md:py-8 space-y-4 sm:space-y-6">

        <!-- Pemutar Video Stream Online (Edge-to-edge di Android APK) -->
        <div class="player-glow-box relative w-full aspect-video bg-black rounded-none md:rounded-3xl overflow-hidden border-y md:border border-white/15 shadow-[0_20px_90px_-15px_rgba(139,92,246,0.45)]">
            <div id="playerLoader" class="hidden absolute inset-0 z-20 bg-black/85 backdrop-blur-sm flex flex-col items-center justify-center text-white gap-3">
                <i class="fa-solid fa-circle-notch fa-spin text-3xl text-[#8b5cf6]"></i>
                <p class="text-xs font-semibold text-slate-300 animate-pulse">Menghubungkan ke server stream...</p>
            </div>

            <?php if (!empty($embedUrl)): ?>
                <iframe id="streamIframe"
                        src="<?= htmlspecialchars($embedUrl); ?>" 
                        class="w-full h-full border-0 absolute inset-0" 
                        allowfullscreen 
                        allow="autoplay; encrypted-media; picture-in-picture"
                        scrolling="no">
                </iframe>
            <?php else: ?>
                <iframe id="streamIframe" src="" class="hidden w-full h-full border-0 absolute inset-0" allowfullscreen scrolling="no"></iframe>
                <div id="emptyStreamNotice" class="w-full h-full flex flex-col items-center justify-center text-slate-300 text-sm gap-2 p-6 text-center">
                    <i class="fa-solid fa-video-slash text-3xl text-slate-500 animate-bounce"></i>
                    <p class="font-bold text-slate-200">Stream video tidak tersedia.</p>
                    <p class="text-xs text-slate-400">
                        <?= $isApi ? 'Silakan pilih server cadangan di bawah.' : 'Episode ini belum memiliki link video.'; ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <div class="px-3 md:px-0 space-y-4 sm:space-y-6">

            <!-- Pilihan Server & Resolusi -->
            <?php if ($isApi && !empty($qualities)): ?>
            <div class="watch-panel-anim bg-white/75 dark:bg-cardBg/65 backdrop-blur-xl border border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/40 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-xl">
                <div class="flex items-center justify-between mb-3.5 gap-2">
                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                        <i class="fa-solid fa-server text-[#8b5cf6]"></i> Pilih Server / Resolusi
                    </h3>
                    <p>
                        <span class="text-[10px] sm:text-[11px] font-semibold text-slate-500 dark:text-slate-300">
                            Disarankan menggunakan <span class="text-[#8b5cf6] font-extrabold">Server mega</span>  agar tidak error
                        </span>
                    <span id="serverStatusText" class="text-[10px] sm:text-[11px] font-semibold text-slate-500 dark:text-slate-300 truncate"></span>
                </div>
                <div class="space-y-2.5">
                    <?php foreach ($qualities as $q): ?>
                        <div class="flex items-center flex-wrap gap-2">
                            <span class="px-2.5 py-1.5 rounded-lg bg-slate-900/10 dark:bg-white/10 text-[11px] font-extrabold min-w-[60px] text-center">
                                <?= htmlspecialchars($q['title'] ?? 'Server'); ?>
                            </span>
                            <?php foreach ($q['serverList'] ?? [] as $srv): 
                                $sId       = $srv['serverId'] ?? '';
                                $directUrl = $srv['directUrl'] ?? '';
                                $isActive  = ($serverId !== '' && $serverId === $sId);
                            ?>
                                <button type="button"
                                   data-server-id="<?= htmlspecialchars($sId); ?>"
                                   data-direct-url="<?= htmlspecialchars($directUrl); ?>"
                                   class="server-btn min-h-[36px] px-3 py-1.5 rounded-xl text-[11px] sm:text-xs font-bold border active:scale-95 transition-all cursor-pointer <?= $isActive ? 'bg-emerald-500 text-white border-emerald-400 shadow-md shadow-emerald-500/30' : 'bg-white/60 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]'; ?>">
                                    <?= htmlspecialchars($srv['title'] ?? 'Mirror'); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Info & Navigasi Episode -->
            <div class="watch-panel-anim bg-white/75 dark:bg-cardBg/65 backdrop-blur-xl border border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/40 rounded-2xl sm:rounded-3xl p-4 sm:p-8 shadow-xl">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-5 pb-5 border-b border-slate-300/70 dark:border-white/15">
                    <div>
                        <span class="px-2.5 py-1 bg-[#8b5cf6]/20 text-[#8b5cf6] border border-[#8b5cf6]/30 rounded-full text-[11px] font-bold inline-block">Sub Indo</span>
                        <h1 class="text-base sm:text-2xl font-extrabold text-slate-900 dark:text-white mt-2 leading-snug"><?= htmlspecialchars($pageTitle); ?></h1>
                    </div>

                    <!-- Tombol Aksi Desktop (Mobile menggunakan Sticky Bottom Action Bar) -->
                    <div class="hidden md:flex items-center gap-2.5">
                        <?php if ($favTargetId !== ''): ?>
                            <button type="button"
                                data-fav-btn="1"
                                data-id="<?= htmlspecialchars($favTargetId); ?>"
                                data-title="<?= htmlspecialchars($animeTitleOnly); ?>"
                                data-image="<?= htmlspecialchars($animePoster); ?>"
                                data-score="8.5"
                                class="fav-action-btn min-h-[42px] px-4 py-2 rounded-xl text-xs font-bold border hover:scale-105 active:scale-95 transition-all flex items-center justify-center gap-1.5 cursor-pointer <?= $isFavorited ? 'bg-[#8b5cf6]/20 border-[#8b5cf6] text-[#8b5cf6]' : 'bg-white/60 dark:bg-white/10 border-slate-300/80 dark:border-white/15 text-slate-800 dark:text-slate-100 hover:border-[#8b5cf6] hover:text-[#8b5cf6]'; ?>">
                                <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-[#8b5cf6] fav-icon"></i>
                                <span class="fav-text"><?= $isFavorited ? 'Difavoritkan' : 'Favorit'; ?></span>
                            </button>
                        <?php endif; ?>

                        <?php if ($prevUrl !== ''): ?>
                            <a href="<?= htmlspecialchars($prevUrl); ?>" class="min-h-[42px] group px-4 py-2 bg-white/60 hover:bg-white/80 dark:bg-white/10 dark:hover:bg-white/20 hover:-translate-x-0.5 active:scale-95 text-slate-800 dark:text-slate-100 border border-slate-300/80 dark:border-white/15 rounded-xl text-xs font-bold transition-all flex items-center justify-center">
                                <i class="fa-solid fa-chevron-left mr-1 transition-transform group-hover:-translate-x-0.5"></i> Prev Ep
                            </a>
                        <?php endif; ?>

                        <?php if ($nextUrl !== ''): ?>
                            <a href="<?= htmlspecialchars($nextUrl); ?>" class="min-h-[42px] group px-4 py-2 bg-[#8b5cf6] hover:bg-[#7c3aed] hover:translate-x-0.5 active:scale-95 text-white rounded-xl text-xs font-bold transition-all shadow-lg shadow-[#8b5cf6]/30 flex items-center justify-center">
                                Next Ep <i class="fa-solid fa-chevron-right ml-1 transition-transform group-hover:translate-x-0.5"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Grid Pemilihan Episode -->
                <?php if ($isApi): ?>
                    <?php if (!empty($apiEpisodes)): ?>
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-200">Pilih Episode Lain:</h3>
                            <span class="text-[11px] font-semibold text-slate-400"><?= count($apiEpisodes); ?> Episode</span>
                        </div>
                        <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 max-h-60 overflow-y-auto pr-1">
                            <?php foreach ($apiEpisodes as $epIdx => $epItem): 
                                $itemSlug  = $epItem['episodeId'] ?? '';
                                $itemTitle = $epItem['title'] ?? 'Episode';
                                if (preg_match('/Episode\s+\d+/i', $itemTitle, $m)) {
                                    $shortLabel = $m[0];
                                } else {
                                    $shortLabel = $itemTitle;
                                }
                                $isCurrent = ($itemSlug === $epSlug);
                            ?>
                                <a href="watch.php?ep_slug=<?= urlencode($itemSlug); ?>"
                                   title="<?= htmlspecialchars($itemTitle); ?>"
                                   style="transition-delay: <?= min($epIdx * 20, 350); ?>ms;"
                                   class="min-h-[42px] py-2.5 px-2 text-center rounded-xl text-[11px] sm:text-xs font-bold border active:scale-95 transition-all flex items-center justify-center truncate <?= $isCurrent ? 'bg-[#8b5cf6] text-white border-[#8b5cf6] shadow-md shadow-[#8b5cf6]/40' : 'bg-white/60 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/60'; ?>">
                                    <?= htmlspecialchars($shortLabel); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php elseif ($max_episode > 0): ?>
                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-200 mb-3">Pilih Episode Lain (1 - <?= $max_episode; ?>):</h3>
                    <div class="grid grid-cols-5 sm:grid-cols-12 gap-2">
                        <?php for ($i = 1; $i <= $max_episode; $i++): 
                            $is_uploaded = in_array($i, $dbUploaded);
                            $is_active   = ($i === $ep);
                        ?>
                            <?php if ($is_uploaded): ?>
                                <a href="watch.php?id=<?= $id; ?>&ep=<?= $i; ?>" class="min-h-[42px] py-2.5 text-center rounded-xl text-xs font-bold border active:scale-95 transition-all flex items-center justify-center <?= $is_active ? 'bg-[#8b5cf6] text-white border-[#8b5cf6] shadow-md shadow-[#8b5cf6]/40' : 'bg-white/60 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/60'; ?>">
                                    <?= $i; ?>
                                </a>
                            <?php else: ?>
                                <span class="min-h-[42px] py-2.5 text-center rounded-xl text-xs font-bold bg-slate-900/5 dark:bg-white/[0.02] text-slate-400 dark:text-slate-600 border border-slate-900/5 dark:border-white/5 cursor-not-allowed select-none flex items-center justify-center" title="Episode belum dirilis">
                                    <?= $i; ?>
                                </span>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Link Download -->
            <?php if ($isApi && !empty($downloads)): ?>
            <div class="watch-panel-anim bg-white/75 dark:bg-cardBg/65 backdrop-blur-xl border border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/40 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-xl">
                <h3 class="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-100 mb-3.5 flex items-center gap-2">
                    <i class="fa-solid fa-download text-[#8b5cf6] animate-bounce"></i> Link Download Episode
                </h3>
                <div class="space-y-2.5">
                    <?php foreach ($downloads as $dl): ?>
                        <div class="flex items-center flex-wrap gap-2">
                            <span class="px-2.5 py-1.5 rounded-lg bg-slate-900/10 dark:bg-white/10 text-[11px] font-extrabold min-w-[60px] text-center">
                                <?= htmlspecialchars($dl['title'] ?? ''); ?>
                            </span>
                            <?php foreach ($dl['urls'] ?? [] as $u): ?>
                                <a href="<?= htmlspecialchars($u['url'] ?? '#'); ?>" target="_blank" rel="noopener"
                                   class="min-h-[36px] px-3 py-1.5 rounded-xl bg-white/60 dark:bg-white/5 hover:border-[#8b5cf6] active:scale-95 border border-slate-300/80 dark:border-white/15 text-[11px] sm:text-xs font-semibold transition-all flex items-center">
                                    <?= htmlspecialchars($u['title'] ?? 'Download'); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- ==================== DISKUSI / KOMENTAR EPISODE ==================== -->
            <section id="episode-comments" class="watch-panel-anim bg-white/75 dark:bg-cardBg/65 backdrop-blur-xl border border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]/40 rounded-2xl sm:rounded-3xl p-4 sm:p-6 shadow-xl">
                <div class="flex items-center justify-between gap-3 mb-4 pb-3.5 border-b border-slate-300/70 dark:border-white/15">
                    <h3 class="text-xs sm:text-base font-extrabold text-slate-800 dark:text-slate-100 flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-[#8b5cf6]/20 text-[#8b5cf6] flex items-center justify-center text-xs">
                            <i class="fa-solid fa-comments"></i>
                        </span>
                        Diskusi Penonton (<?= count($episodeComments); ?>)
                    </h3>
                    <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-slate-900/10 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                        Komentar Episode
                    </span>
                </div>

                <!-- Form Kirim Komentar -->
                <?php if ($uid > 0): ?>
                    <form method="POST" action="#episode-comments" class="mb-5 space-y-2.5">
                        <?php if ($commentError !== ''): ?>
                            <p class="text-xs font-bold text-rose-400 animate-pulse"><?= htmlspecialchars($commentError); ?></p>
                        <?php endif; ?>
                        <textarea name="comment_text" rows="2" maxlength="600" required
                                  placeholder="Tulis komentar kamu tentang episode ini..."
                                  class="w-full rounded-2xl bg-white/80 dark:bg-slate-900/80 border border-slate-300 dark:border-slate-700 p-3 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-[#8b5cf6] focus:ring-2 focus:ring-[#8b5cf6]/25 transition-all"></textarea>
                        <div class="flex justify-end">
                            <button type="submit" name="submit_comment" value="1"
                                    class="min-h-[40px] px-4 py-2 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-95 text-white text-xs font-extrabold shadow-md shadow-[#8b5cf6]/25 cursor-pointer transition-all">
                                <i class="fa-solid fa-paper-plane mr-1"></i> Kirim Komentar
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="mb-5 p-3.5 rounded-2xl bg-slate-900/5 dark:bg-white/[0.03] border border-slate-300/80 dark:border-white/15 text-xs text-slate-600 dark:text-slate-300 flex items-center justify-between gap-2 flex-wrap">
                        <span>Login dulu untuk mengirim komentar di episode ini.</span>
                        <a href="login.php" class="px-3.5 py-2 rounded-xl bg-[#8b5cf6] active:scale-95 text-white font-bold transition-transform">Login</a>
                    </div>
                <?php endif; ?>

                <!-- Daftar Komentar -->
                <?php if (!empty($episodeComments)): ?>
                    <div class="space-y-3.5 max-h-[480px] overflow-y-auto pr-1">
                        <?php foreach ($episodeComments as $cmtIdx => $cmt): 
                            if (!is_array($cmt)) continue;
                            $author      = $cmt['author'] ?? $cmt['username'] ?? $cmt['user']['name'] ?? 'Penonton';
                            $avatar      = $cmt['avatar'] ?? $cmt['user']['avatar'] ?? '';
                            $rankBadge   = $cmt['rank'] ?? '';
                            $borderClass = getProfileAvatarBorderClass($rankBadge);
                            $message     = $cmt['content'] ?? $cmt['comment'] ?? $cmt['message'] ?? $cmt['text'] ?? '';
                            $date        = $cmt['createdAt'] ?? $cmt['date'] ?? $cmt['time'] ?? '';
                            $replies     = $cmt['replies'] ?? [];
                            if (trim((string)$message) === '') continue;
                        ?>
                            <div style="animation-delay: <?= min($cmtIdx * 60, 480); ?>ms;" class="comment-card-anim p-3.5 sm:p-4 rounded-2xl bg-white/70 dark:bg-white/[0.04] hover:bg-white/90 dark:hover:bg-white/[0.07] border border-slate-300/70 dark:border-white/15 hover:border-[#8b5cf6]/40 transition-all">
                                <div class="flex items-start gap-3">
                                    <?php if (!empty($avatar)): ?>
                                        <img src="<?= htmlspecialchars($avatar); ?>"
                                             alt="<?= htmlspecialchars($author); ?>"
                                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                             class="w-9 h-9 rounded-full object-cover flex-shrink-0 <?= htmlspecialchars($borderClass); ?>">
                                        <div style="display:none;" class="w-9 h-9 rounded-full bg-[#8b5cf6] text-white font-extrabold text-xs items-center justify-center flex-shrink-0 uppercase <?= htmlspecialchars($borderClass); ?>">
                                            <?= htmlspecialchars(mb_substr($author, 0, 1)); ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="w-9 h-9 rounded-full bg-[#8b5cf6] text-white font-extrabold text-xs flex items-center justify-center flex-shrink-0 uppercase <?= htmlspecialchars($borderClass); ?>">
                                            <?= htmlspecialchars(mb_substr($author, 0, 1)); ?>
                                        </div>
                                    <?php endif; ?>

                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-xs font-extrabold text-slate-900 dark:text-white">
                                                    <?= htmlspecialchars($author); ?>
                                                </span>
                                                <?php if ($rankBadge !== ''): ?>
                                                    <span class="text-[9px] font-extrabold px-2 py-0.5 rounded-full bg-[#8b5cf6]/20 text-[#8b5cf6] border border-[#8b5cf6]/30">
                                                        <?= htmlspecialchars($rankBadge); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($date)): ?>
                                                <span class="text-[10px] text-slate-500 dark:text-slate-400">
                                                    <?= htmlspecialchars($date); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <p class="text-xs text-slate-700 dark:text-slate-200 mt-1.5 leading-relaxed break-words">
                                            <?= nl2br(htmlspecialchars($message)); ?>
                                        </p>

                                        <?php if (!empty($replies) && is_array($replies)): ?>
                                            <div class="mt-3 pl-3 border-l-2 border-[#8b5cf6]/40 space-y-2">
                                                <?php foreach ($replies as $rep): 
                                                    if (!is_array($rep)) continue;
                                                    $repAuthor = $rep['author'] ?? $rep['username'] ?? $rep['user']['name'] ?? 'Penonton';
                                                    $repText   = $rep['content'] ?? $rep['comment'] ?? $rep['message'] ?? $rep['text'] ?? '';
                                                    $repDate   = $rep['createdAt'] ?? $rep['date'] ?? $rep['time'] ?? '';
                                                    if (trim((string)$repText) === '') continue;
                                                ?>
                                                    <div class="p-2.5 rounded-xl bg-slate-900/5 dark:bg-white/[0.03] border border-slate-300/60 dark:border-white/10">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span class="text-[11px] font-bold text-[#8b5cf6]"><?= htmlspecialchars($repAuthor); ?></span>
                                                            <?php if (!empty($repDate)): ?>
                                                                <span class="text-[9px] text-slate-400"><?= htmlspecialchars($repDate); ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <p class="text-[11px] text-slate-700 dark:text-slate-300 mt-1 break-words">
                                                            <?= nl2br(htmlspecialchars($repText)); ?>
                                                        </p>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-8 text-xs text-slate-500 dark:text-slate-400">
                        <i class="fa-regular fa-comment-dots text-2xl mb-2 block opacity-60 animate-bounce"></i>
                        Belum ada komentar diskusi untuk episode ini.
                    </div>
                <?php endif; ?>
            </section>
        </div>

    </main>

    <!-- ==================== STICKY BOTTOM EPISODE BAR (KHUSUS ANDROID APK) ==================== -->
    <div class="md:hidden fixed bottom-0 inset-x-0 z-50 bg-white/95 dark:bg-darkBg/95 backdrop-blur-xl border-t border-slate-200 dark:border-slate-800/90 px-3 pt-2.5" style="padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px));">
        <div class="grid grid-cols-3 gap-2 max-w-lg mx-auto">
            <?php if ($prevUrl !== ''): ?>
                <a href="<?= htmlspecialchars($prevUrl); ?>" class="h-11 rounded-2xl bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-bold text-xs active:scale-90 transition-all flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-chevron-left"></i>
                    <span>Prev Ep</span>
                </a>
            <?php else: ?>
                <span class="h-11 rounded-2xl bg-slate-100/50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-800 text-slate-400 dark:text-slate-600 font-bold text-xs flex items-center justify-center gap-1.5 cursor-not-allowed">
                    <i class="fa-solid fa-chevron-left"></i>
                    <span>Prev Ep</span>
                </span>
            <?php endif; ?>

            <?php if ($favTargetId !== ''): ?>
                <button type="button"
                    data-fav-btn="1"
                    data-id="<?= htmlspecialchars($favTargetId); ?>"
                    data-title="<?= htmlspecialchars($animeTitleOnly); ?>"
                    data-image="<?= htmlspecialchars($animePoster); ?>"
                    data-score="8.5"
                    class="fav-action-btn h-11 rounded-2xl border font-bold text-xs active:scale-90 transition-all flex items-center justify-center gap-1.5 <?= $isFavorited ? 'bg-[#8b5cf6]/15 border-[#8b5cf6] text-[#8b5cf6]' : 'bg-slate-100 dark:bg-slate-900 border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-100'; ?>">
                    <i class="<?= $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-heart text-[#8b5cf6] fav-icon"></i>
                    <span class="fav-text"><?= $isFavorited ? 'Favorit' : 'Simpan'; ?></span>
                </button>
            <?php else: ?>
                <a href="<?= htmlspecialchars($backUrl); ?>" class="h-11 rounded-2xl bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-bold text-xs flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-list"></i>
                    <span>Detail</span>
                </a>
            <?php endif; ?>

            <?php if ($nextUrl !== ''): ?>
                <a href="<?= htmlspecialchars($nextUrl); ?>" class="h-11 rounded-2xl bg-[#8b5cf6] hover:bg-[#7c3aed] active:scale-90 text-white font-extrabold text-xs shadow-lg shadow-[#8b5cf6]/35 flex items-center justify-center gap-1.5 transition-all">
                    <span>Next Ep</span>
                    <i class="fa-solid fa-chevron-right"></i>
                </a>
            <?php else: ?>
                <span class="h-11 rounded-2xl bg-slate-100/50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-800 text-slate-400 dark:text-slate-600 font-bold text-xs flex items-center justify-center gap-1.5 cursor-not-allowed">
                    <span>Next Ep</span>
                    <i class="fa-solid fa-chevron-right"></i>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================== MODAL LOGIN FAVORIT (PENGGANTI ALERT BROWSER) ==================== -->
    <div id="loginPromptModal" class="hidden fixed inset-0 z-[110] flex items-center justify-center p-4 bg-black/75 backdrop-blur-md">
        <div class="relative w-full max-w-sm bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl overflow-hidden">
            <div class="p-6 text-center">
                <div class="w-14 h-14 mx-auto mb-4 rounded-2xl bg-[#8b5cf6]/15 border border-[#8b5cf6]/30 text-[#8b5cf6] flex items-center justify-center text-2xl shadow-lg shadow-[#8b5cf6]/20">
                    <i class="fa-solid fa-heart"></i>
                </div>
                <h3 class="text-lg font-extrabold text-slate-900 dark:text-white">Simpan ke Favorit</h3>
                <p id="loginPromptText" class="text-xs text-slate-600 dark:text-slate-300 mt-2 leading-relaxed">
                    Silakan masuk ke akun PicterAnime terlebih dahulu untuk menyimpan anime ke daftar favoritmu.
                </p>
                <div class="mt-6 flex items-center gap-2.5">
                    <button type="button" id="closeLoginPromptBtn" class="flex-1 py-3 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all active:scale-95 cursor-pointer">
                        Nanti Saja
                    </button>
                    <a href="login.php" class="flex-1 py-3 rounded-xl bg-[#8b5cf6] hover:bg-[#7c3aed] text-white text-xs font-extrabold shadow-lg shadow-[#8b5cf6]/30 transition-all active:scale-95 flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-right-to-bracket"></i> Masuk Sekarang
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Notifikasi +25 EXP saat halaman dibuka -->
    <?php if ($xpAddedInfo): ?>
    <div id="xpToast" class="fixed bottom-20 md:bottom-6 left-3 right-3 md:left-auto md:right-6 z-50 bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl border border-[#8b5cf6] text-slate-900 dark:text-white px-4 sm:px-5 py-3.5 rounded-2xl shadow-2xl flex items-center gap-3 transition-all duration-500">
        <div class="w-8 h-8 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center flex-shrink-0 animate-pulse">
            <i class="fa-solid fa-bolt"></i>
        </div>
        <div class="text-xs">
            <p class="font-bold text-[#8b5cf6]">+25 EXP Nonton!</p>
            <p class="text-slate-600 dark:text-slate-300">Rank <?= htmlspecialchars($xpAddedInfo['rank']); ?> (<?= number_format($xpAddedInfo['current_xp']); ?> XP)</p>
        </div>
    </div>
    <?php endif; ?>

    <script>
        // ==================== FAST PAGE LOADER (ANTI BLANK) ====================
        (function () {
            const loader = document.getElementById('pageLoader');
            if (!loader) return;

            function hideLoader() {
                if (loader.dataset.hidden) return;
                loader.dataset.hidden = '1';
                loader.classList.add('loader-done');
                setTimeout(() => loader.remove(), 400);
            }

            if (document.readyState === 'interactive' || document.readyState === 'complete') {
                setTimeout(hideLoader, 150);
            } else {
                document.addEventListener('DOMContentLoaded', () => setTimeout(hideLoader, 150));
            }
            setTimeout(hideLoader, 1200);
        })();

        // ==================== SCROLL PROGRESS, TRANSITION, SPARKS & PANEL REVEAL ====================
        document.addEventListener('DOMContentLoaded', () => {
            const isAmbientEnabled  = localStorage.getItem('picter_ambient') !== '0';
            const particleContainer = document.getElementById('ambientParticles');
            const mainHeader        = document.querySelector('header');
            const progressBar       = document.getElementById('scrollProgressBar');

            if (!isAmbientEnabled && particleContainer) {
                particleContainer.style.display = 'none';
            }

            window.addEventListener('scroll', () => {
                if (mainHeader) {
                    mainHeader.classList.toggle('header-scrolled', window.scrollY > 30);
                }
                if (progressBar) {
                    const docHeight = document.documentElement.scrollHeight - window.innerHeight;
                    const scrolled = docHeight > 0 ? (window.scrollY / docHeight) * 100 : 0;
                    progressBar.style.width = scrolled + '%';
                }
            }, { passive: true });

            // Smooth Page Transition Curtain saat klik link internal
            const curtain = document.getElementById('pageTransitionCurtain');
            if (curtain) {
                document.querySelectorAll('a[href]').forEach(link => {
                    const href = link.getAttribute('href');
                    if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;

                    link.addEventListener('click', (e) => {
                        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                        e.preventDefault();
                        curtain.classList.add('is-entering');
                        setTimeout(() => {
                            window.location.href = href;
                        }, 330);
                    });
                });

                window.addEventListener('pageshow', (e) => {
                    if (e.persisted) curtain.classList.remove('is-entering');
                });
            }

            if (isAmbientEnabled && particleContainer && window.innerWidth >= 768) {
                const colors = ['rgba(139,92,246,0.55)', 'rgba(167,139,250,0.5)', 'rgba(56,189,248,0.45)', 'rgba(251,191,36,0.45)'];
                for (let i = 0; i < 14; i++) {
                    const dot = document.createElement('span');
                    const size = Math.floor(Math.random() * 5) + 3;
                    dot.className = 'spark-dot';
                    dot.style.width = size + 'px';
                    dot.style.height = size + 'px';
                    dot.style.left = (Math.random() * 100) + '%';
                    dot.style.background = colors[i % colors.length];
                    dot.style.boxShadow = `0 0 ${size * 3}px ${colors[i % colors.length]}`;
                    dot.style.animationDuration = (Math.random() * 12 + 12) + 's';
                    dot.style.animationDelay = '-' + (Math.random() * 15) + 's';
                    particleContainer.appendChild(dot);
                }
            }

            const panels = document.querySelectorAll('.watch-panel-anim');
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries, obs) => {
                    entries.forEach((entry, i) => {
                        if (entry.isIntersecting) {
                            setTimeout(() => entry.target.classList.add('is-visible'), i * 60);
                            obs.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.05, rootMargin: '0px 0px -20px 0px' });
                panels.forEach(el => observer.observe(el));
            } else {
                panels.forEach(el => el.classList.add('is-visible'));
            }
        });

        // 1. Toggle Dark / Light Mode
        const themeToggleBtn = document.getElementById('themeToggleBtn');
        const themeIcon = document.getElementById('themeIcon');
        const htmlEl = document.documentElement;

        function updateThemeIcon() {
            const isDark = htmlEl.classList.contains('dark');
            themeIcon.classList.toggle('fa-sun', isDark);
            themeIcon.classList.toggle('fa-moon', !isDark);
        }
        updateThemeIcon();

        themeToggleBtn?.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            updateThemeIcon();
            themeIcon.classList.remove('theme-spin');
            void themeIcon.offsetWidth;
            themeIcon.classList.add('theme-spin');
        });

        // 2. Hilangkan notifikasi +25 EXP otomatis setelah 4 detik
        const xpToast = document.getElementById('xpToast');
        if (xpToast) {
            setTimeout(() => {
                xpToast.classList.add('opacity-0', 'translate-y-4');
                setTimeout(() => xpToast.remove(), 500);
            }, 4000);
        }

        // 3. Ganti Server Streaming via AJAX tanpa reload halaman
        const serverBtns       = document.querySelectorAll('.server-btn');
        const streamIframe     = document.getElementById('streamIframe');
        const playerLoader     = document.getElementById('playerLoader');
        const emptyNotice      = document.getElementById('emptyStreamNotice');
        const openNewTabBtn    = document.getElementById('openNewTabBtn');
        const serverStatusText = document.getElementById('serverStatusText');

        const activeBtnClass   = 'server-btn min-h-[36px] px-3 py-1.5 rounded-xl text-[11px] sm:text-xs font-bold border active:scale-95 transition-all cursor-pointer bg-emerald-500 text-white border-emerald-400 shadow-md shadow-emerald-500/30';
        const inactiveBtnClass = 'server-btn min-h-[36px] px-3 py-1.5 rounded-xl text-[11px] sm:text-xs font-bold border active:scale-95 transition-all cursor-pointer bg-white/60 dark:bg-white/5 text-slate-800 dark:text-slate-200 border-slate-300/80 dark:border-white/15 hover:border-[#8b5cf6]';

        function applyStreamUrl(url, labelText) {
            if (emptyNotice) emptyNotice.classList.add('hidden');
            streamIframe.classList.remove('hidden');
            streamIframe.src = url;
            if (openNewTabBtn) {
                openNewTabBtn.href = url;
                openNewTabBtn.classList.remove('hidden');
            }
            if (serverStatusText) serverStatusText.textContent = 'Aktif: ' + labelText;
        }

        serverBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const sId       = btn.dataset.serverId || '';
                const directUrl = btn.dataset.directUrl || '';
                const label     = btn.textContent.trim();

                if (!sId && !directUrl) return;

                serverBtns.forEach(b => b.className = inactiveBtnClass);
                btn.className = activeBtnClass;

                if (directUrl) {
                    applyStreamUrl(directUrl, label);
                    return;
                }

                if (playerLoader) playerLoader.classList.remove('hidden');
                if (serverStatusText) serverStatusText.textContent = 'Memuat...';

                const nextUrl = new URL(window.location.href);
                nextUrl.searchParams.set('server', sId);
                window.history.replaceState({}, '', nextUrl);

                fetch(`watch.php?ajax_server=1&server=${encodeURIComponent(sId)}`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'ok' && data.url) {
                            applyStreamUrl(data.url, label);
                        } else {
                            if (serverStatusText) serverStatusText.textContent = 'Server gagal, coba mirror lain.';
                        }
                    })
                    .catch(() => {
                        if (serverStatusText) serverStatusText.textContent = 'Koneksi gagal.';
                    })
                    .finally(() => {
                        if (playerLoader) playerLoader.classList.add('hidden');
                    });
            });
        });

        // 4. Custom Login Modal & Tombol Favorit (Sync Desktop + Mobile Bottom Bar)
        const loginPromptModal    = document.getElementById('loginPromptModal');
        const loginPromptText     = document.getElementById('loginPromptText');
        const closeLoginPromptBtn = document.getElementById('closeLoginPromptBtn');

        function openLoginPrompt(msg) {
            if (!loginPromptModal) return;
            if (msg && loginPromptText) loginPromptText.textContent = msg;
            loginPromptModal.classList.remove('hidden');
        }

        closeLoginPromptBtn?.addEventListener('click', () => loginPromptModal?.classList.add('hidden'));
        loginPromptModal?.addEventListener('click', (e) => {
            if (e.target === loginPromptModal) loginPromptModal.classList.add('hidden');
        });

        function syncAllFavButtons(isAdded) {
            document.querySelectorAll('.fav-action-btn').forEach(btn => {
                const icon = btn.querySelector('.fav-icon');
                const text = btn.querySelector('.fav-text');
                const isMobileBar = btn.classList.contains('h-11');

                if (isAdded) {
                    btn.classList.remove('bg-white/60', 'dark:bg-white/10', 'bg-slate-100', 'dark:bg-slate-900', 'border-slate-300/80', 'dark:border-white/15', 'border-slate-300', 'dark:border-slate-700', 'text-slate-800', 'dark:text-slate-100');
                    btn.classList.add('bg-[#8b5cf6]/20', 'border-[#8b5cf6]', 'text-[#8b5cf6]');
                    if (icon) icon.className = 'fa-solid fa-heart text-[#8b5cf6] heart-burst-anim fav-icon';
                    if (text) text.textContent = isMobileBar ? 'Favorit' : 'Difavoritkan';
                } else {
                    btn.classList.remove('bg-[#8b5cf6]/20', 'border-[#8b5cf6]', 'text-[#8b5cf6]');
                    btn.classList.add('bg-slate-100', 'dark:bg-slate-900', 'border-slate-300', 'dark:border-slate-700', 'text-slate-800', 'dark:text-slate-100');
                    if (icon) icon.className = 'fa-regular fa-heart text-[#8b5cf6] fav-icon';
                    if (text) text.textContent = isMobileBar ? 'Simpan' : 'Favorit';
                }
            });
        }

        document.querySelectorAll('[data-fav-btn]').forEach(btn => {
            btn.addEventListener('click', function () {
                const formData = new FormData();
                formData.append('anime_id', this.dataset.id);
                formData.append('title', this.dataset.title);
                formData.append('image_url', this.dataset.image);
                formData.append('score', this.dataset.score);

                fetch('toggle_favorite.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'unauthorized') {
                        openLoginPrompt(data.message || 'Silakan login terlebih dahulu untuk menyimpan favorit!');
                        return;
                    }
                    if (data.status === 'added') {
                        syncAllFavButtons(true);
                    } else if (data.status === 'removed') {
                        syncAllFavButtons(false);
                    }
                })
                .catch(() => {});
            });
        });

        // 5. Real-Time Ambient Glow
        document.addEventListener('DOMContentLoaded', () => {
            if (localStorage.getItem('picter_ambient') === '0') return;

            const video  = document.querySelector('video');
            const canvas = document.getElementById('ambientVideoCanvas');
            const poster = document.getElementById('ambientPosterGlow');

            if (!video || !canvas) return;

            const ctx = canvas.getContext('2d');
            canvas.width  = 32;
            canvas.height = 18;
            let ambientTimer = null;

            function syncAmbientFrame() {
                if (video.paused || video.ended) return;
                try {
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                    canvas.classList.remove('hidden');
                    if (poster) poster.classList.add('opacity-0');
                } catch (e) {
                    clearInterval(ambientTimer);
                }
            }

            video.addEventListener('play', () => {
                clearInterval(ambientTimer);
                ambientTimer = setInterval(syncAmbientFrame, 200);
            });
            video.addEventListener('pause', () => clearInterval(ambientTimer));
            video.addEventListener('ended', () => clearInterval(ambientTimer));
        });
    </script>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>
</body>
</html>