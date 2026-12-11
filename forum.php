<?php
require_once __DIR__ . '/session_config.php';
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = @mysqli_connect($host, $user, $pass, $db);
if ($conn) {
    mysqli_set_charset($conn, "utf8mb4");
    if (file_exists('funtion.php')) {
        require_once 'funtion.php';
        if (function_exists('ensureBorderSchema')) {
            ensureBorderSchema($conn);
        }
    }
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
        <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-xl p-4 sm:p-6">

            <div class="flex items-center justify-between mb-4 pb-4 border-b border-slate-200 dark:border-slate-800">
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

            <div id="chatBox" class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-slate-900/70 p-4 h-96 overflow-y-auto space-y-3 mb-4">
                <p class="text-center text-xs text-slate-400">Memuat obrolan...</p>
            </div>

            <form id="chatForm" class="flex gap-2">
                <input id="chatInput" type="text" placeholder="Tulis pesan..." required
                    class="flex-1 px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-sm focus:outline-none focus:border-primaryNeon">
                <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-primaryNeon to-accentNeon text-white text-sm font-bold hover:opacity-95 transition">
                    Kirim
                </button>
            </form>

        </div>
    </main>

    <?php if (file_exists('footer.php')) include 'footer.php'; ?>

    <script>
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

        const API_URL = 'forum_api.php';
        const chatBox = document.getElementById('chatBox');
        const chatForm = document.getElementById('chatForm');
        const chatInput = document.getElementById('chatInput');

        let lastId = 0;
        const renderedIds = new Set();

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text ?? '';
            return div.innerHTML;
        }

        function renderMessage(item) {
            return `
                <div class="bg-white dark:bg-cardBg border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 flex items-start gap-3">
                    <div class="shrink-0">${item.avatar_html || ''}</div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-xs font-bold text-primaryNeon">${escapeHtml(item.username)}</span>
                                ${item.rank ? `<span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold">${escapeHtml(item.rank)}</span>` : ''}
                            </div>
                            <span class="text-[10px] text-slate-400 shrink-0">${escapeHtml(item.time)}</span>
                        </div>
                        <p class="text-sm text-slate-800 dark:text-slate-200 break-words">${escapeHtml(item.message)}</p>
                    </div>
                </div>
            `;
        }

        async function loadMessages() {
            try {
                const url = lastId > 0
                    ? `${API_URL}?action=fetch&after_id=${lastId}`
                    : `${API_URL}?action=fetch`;

                const res = await fetch(url, { cache: 'no-store' });
                const rawText = await res.text();
                let json;
                try {
                    json = JSON.parse(rawText);
                } catch {
                    throw new Error('Respons API bukan JSON valid');
                }

                if (json.status !== 'success') {
                    throw new Error(json.message || 'Gagal memuat pesan');
                }

                const list = Array.isArray(json.messages) ? json.messages : [];
                if (lastId === 0 && list.length === 0) {
                    chatBox.innerHTML = '<p class="text-center text-xs text-slate-400">Belum ada pesan. Mulai obrolan pertama!</p>';
                    return;
                }

                const newItems = list.filter(item => !renderedIds.has(item.id));
                if (newItems.length > 0) {
                    if (lastId === 0) {
                        chatBox.innerHTML = '';
                    }
                    newItems.forEach(item => {
                        renderedIds.add(item.id);
                        if (item.id > lastId) lastId = item.id;
                        chatBox.insertAdjacentHTML('beforeend', renderMessage(item));
                    });
                    chatBox.scrollTop = chatBox.scrollHeight;
                }
            } catch (err) {
                if (lastId === 0) {
                    chatBox.innerHTML = `<p class="text-center text-xs text-rose-400">Gagal memuat obrolan: ${escapeHtml(err.message)}</p>`;
                }
            }
        }

        chatForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const message = chatInput.value.trim();
            if (!message) return;

            const formData = new URLSearchParams();
            formData.append('message', message);

            const res = await fetch(`${API_URL}?action=send`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            });
            const data = await res.json();

            if (data.status === 'success') {
                chatInput.value = '';
                await loadMessages();
                chatBox.scrollTop = chatBox.scrollHeight;
            } else {
                alert(data.message || 'Gagal mengirim pesan');
            }
        });

        loadMessages();
        setInterval(loadMessages, 3000);
    </script>
</body>
</html>