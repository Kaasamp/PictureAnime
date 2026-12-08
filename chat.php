<?php
session_start();
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");

require_once 'funtion.php';
ensureBorderSchema($conn);

$userId   = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;
$username = $_SESSION['username'] ?? $_SESSION['user'] ?? null;
$navUser  = null;

if (!empty($userId)) {
    $q = mysqli_query($conn, "SELECT * FROM users WHERE id = '" . intval($userId) . "' LIMIT 1");
    if ($q && mysqli_num_rows($q) > 0) $navUser = mysqli_fetch_assoc($q);
} elseif (!empty($username)) {
    $safeU = mysqli_real_escape_string($conn, $username);
    $q = mysqli_query($conn, "SELECT * FROM users WHERE username = '$safeU' LIMIT 1");
    if ($q && mysqli_num_rows($q) > 0) $navUser = mysqli_fetch_assoc($q);
}
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Global Komunitas - PicterAnime</title>
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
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
                        accentNeon: '#ec4899',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-darkBg dark:text-slate-100 min-h-screen flex flex-col justify-between transition-colors duration-300">

    <header class="sticky top-0 z-50 bg-white/85 dark:bg-darkBg/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between gap-4">
            <a href="index.php" class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-lg shadow-primaryNeon/30">
                    <i class="fa-solid fa-play text-white text-lg"></i>
                </div>
                <span class="text-xl sm:text-2xl font-extrabold tracking-wider bg-gradient-to-r from-slate-900 via-slate-700 to-primaryNeon dark:from-white dark:via-slate-200 dark:to-primaryNeon bg-clip-text text-transparent">
                    Picter<span class="text-accentNeon">Anime</span>
                </span>
            </a>

            <div class="flex items-center gap-3">
                <button id="themeToggleBtn" type="button" class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-amber-400 hover:border-primaryNeon transition-all">
                    <i id="themeIcon" class="fa-solid fa-sun"></i>
                </button>
                <a href="index.php" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 hover:border-primaryNeon text-xs font-bold transition-all flex items-center gap-2">
                    <i class="fa-solid fa-arrow-left"></i> Beranda
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-8 flex-grow w-full">
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-xl flex flex-col h-[72vh]">
            
            <!-- Header Chat -->
            <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-primaryNeon/15 text-primaryNeon flex items-center justify-center">
                        <i class="fa-solid fa-comments"></i>
                    </span>
                    <div>
                        <h1 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white">Obrolan Global Komunitas</h1>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Ngobrol santai soal anime ongoing, rekomendasi, dan teori.</p>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-400 text-[10px] font-extrabold flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span> Live
                </span>
            </div>

            <!-- Area Daftar Pesan -->
            <div id="chatBox" class="flex-1 overflow-y-auto p-5 space-y-4">
                <p id="chatEmpty" class="text-center text-xs text-slate-400 py-10">Memuat obrolan...</p>
            </div>

            <!-- Form Kirim Pesan -->
            <?php if ($navUser): ?>
                <form id="chatForm" class="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60 flex items-center gap-3">
                    <input type="text" id="chatInput" maxlength="500" placeholder="Tulis pesan ke komunitas..." autocomplete="off" required
                        class="flex-1 bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl px-4 py-2.5 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:border-primaryNeon">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon hover:opacity-90 text-white text-xs font-extrabold shadow-lg shadow-primaryNeon/25 flex items-center gap-2 transition-all">
                        <i class="fa-solid fa-paper-plane"></i> <span class="hidden sm:inline">Kirim</span>
                    </button>
                </form>
            <?php else: ?>
                <div class="p-4 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60 text-center text-xs text-slate-500 dark:text-slate-400">
                    <a href="login.php" class="text-primaryNeon font-extrabold underline">Masuk akun</a> dulu untuk ikut mengobrol di chat global.
                </div>
            <?php endif; ?>

        </div>
    </main>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
        const chatBox   = document.getElementById('chatBox');
        const chatEmpty = document.getElementById('chatEmpty');
        const chatForm  = document.getElementById('chatForm');
        const chatInput = document.getElementById('chatInput');
        let lastId      = 0;

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function appendMessage(msg) {
            if (chatEmpty) chatEmpty.remove();
            if (msg.id <= lastId) return;
            lastId = msg.id;

            const isNearBottom = chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight < 120;

            const item = document.createElement('div');
            item.className = 'flex items-start gap-3';
            const adminBadge = msg.role === 'admin'
                ? '<span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-400 text-[9px] font-black uppercase">Admin</span>'
                : '';

            item.innerHTML = `
                <div class="flex-shrink-0 pt-0.5">${msg.avatar_html}</div>
                <div class="flex-1 min-w-0 bg-slate-100 dark:bg-slate-900/80 border border-slate-200/80 dark:border-slate-800 rounded-2xl px-4 py-2.5">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-extrabold text-slate-900 dark:text-white">${escapeHtml(msg.username)}</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-black text-white bg-gradient-to-r ${msg.rank_badge}">Rank ${escapeHtml(msg.rank)}</span>
                        ${adminBadge}
                        <span class="text-[10px] text-slate-400 ml-auto">${escapeHtml(msg.time)}</span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-700 dark:text-slate-200 mt-1 break-words">${escapeHtml(msg.message)}</p>
                </div>
            `;

            chatBox.appendChild(item);
            if (isNearBottom || lastId === msg.id) {
                chatBox.scrollTop = chatBox.scrollHeight;
            }
        }

        function fetchMessages() {
            fetch(`chat_api.php?action=fetch&after_id=${lastId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && Array.isArray(data.messages)) {
                        if (data.messages.length === 0 && lastId === 0 && chatEmpty) {
                            chatEmpty.textContent = 'Belum ada pesan. Mulai obrolan pertama!';
                        }
                        data.messages.forEach(appendMessage);
                    }
                })
                .catch(() => {});
        }

        if (chatForm && chatInput) {
            chatForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const text = chatInput.value.trim();
                if (!text) return;

                const body = new URLSearchParams();
                body.append('message', text);

                chatInput.disabled = true;
                fetch('chat_api.php?action=send', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        chatInput.value = '';
                        fetchMessages();
                    } else if (data.message) {
                        alert(data.message);
                    }
                })
                .finally(() => {
                    chatInput.disabled = false;
                    chatInput.focus();
                });
            });
        }

        fetchMessages();
        setInterval(fetchMessages, 2500);

        const themeToggleBtn = document.getElementById('themeToggleBtn');
        const themeIcon = document.getElementById('themeIcon');
        const htmlEl = document.documentElement;
        function updateThemeIcon() {
            themeIcon.className = htmlEl.classList.contains('dark') ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
        }
        updateThemeIcon();
        themeToggleBtn.addEventListener('click', () => {
            htmlEl.classList.toggle('dark');
            localStorage.setItem('theme', htmlEl.classList.contains('dark') ? 'dark' : 'light');
            updateThemeIcon();
        });
    </script>
</body>
</html>