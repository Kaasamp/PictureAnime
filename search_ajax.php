<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_picteranime";

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    exit('Koneksi gagal');
}

$keyword = isset($_GET['q']) ? mysqli_real_escape_string($conn, $_GET['q']) : '';

if (strlen($keyword) > 0) {
    $query = "SELECT * FROM anime_list WHERE title LIKE '%$keyword%' LIMIT 5";
    $result = mysqli_query($conn, $query);

    if (mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            echo '<a href="detail.php?id=' . $row['id'] . '" class="flex items-center gap-3 p-2 hover:bg-slate-800 rounded-xl transition-all group">
                    <img src="' . htmlspecialchars($row['image_url']) . '" class="w-10 h-14 object-cover rounded-lg flex-shrink-0" onerror="this.src=\'https://placehold.co/40x56/131b2e/ffffff?text=?\'">
                    <div class="overflow-hidden">
                        <h4 class="text-xs font-bold text-white group-hover:text-primaryNeon truncate">' . htmlspecialchars($row['title']) . '</h4>
                        <p class="text-[10px] text-slate-400 mt-0.5">Rating: ' . (!empty($row['score']) ? $row['score'] : '8.0') . '</p>
                    </div>
                  </a>';
        }
    } else {
        echo '<div class="text-xs text-slate-400 text-center py-3">Anime tidak ditemukan</div>';
    }
}
?>