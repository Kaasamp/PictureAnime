<!-- Footer Minimalis Picter Anime -->
<footer class="bg-cardBg border-t border-slate-800 text-slate-400 mt-16 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between gap-6">
        
        <!-- Bagian Kiri: Copyright & Disclaimer Singkat -->
        <div class="flex flex-col items-center md:items-start text-center md:text-left gap-1">
            <div class="flex items-center gap-2">
                <div class="w-6 h-6 rounded-lg bg-gradient-to-tr from-primaryNeon to-accentNeon flex items-center justify-center shadow-md">
                    <i class="fa-solid fa-play text-white text-[10px]"></i>
                </div>
                <span class="text-white font-bold tracking-wider text-sm">Picter<span class="text-accentNeon">Anime</span></span>
                <span class="text-xs text-slate-500 ml-2">&copy; <?= date('Y'); ?> All rights reserved.</span>
            </div>
            <p class="text-[11px] text-slate-500 max-w-md">
                Disclaimer: This site does not store any files on its server. All contents are provided by non-affiliated third parties.
            </p>
        </div>

        <!-- Bagian Kanan: Menu Tautan (Contact Us, CS, FAQ) -->
<!-- Bagian Tautan di footer.php -->
<div class="flex flex-wrap items-center justify-center gap-6 text-xs font-semibold">
    <!-- Tombol CS (Contoh mengarah ke WhatsApp admin, pakai target="_blank" biar buka tab baru) -->
    <a href="https://wa.me/6283114537189" target="_blank" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
        <i class="fa-solid fa-headset text-primaryNeon"></i> Customer Service (CS)
    </a>

    <!-- Tombol Contact Us -->
    <a href="assets/master/contact.php" class="hover:text-primaryNeon transition-colors">
        Contact Us
    </a>

    <!-- Tombol FAQ -->
    <a href="assets/master/faq.php" class="hover:text-primaryNeon transition-colors">
        FAQ
    </a>

    <!-- Tombol Privacy Policy -->
    <a href="assets/master/privacy_policy.php" class="hover:text-primaryNeon transition-colors">
        Privacy Policy
    </a>
</div>

    </div>
</footer>