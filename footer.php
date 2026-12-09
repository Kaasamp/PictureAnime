<!-- Footer Minimalis Picter Anime -->
<footer class="bg-white dark:bg-cardBg border-t border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400 mt-16 py-8 transition-colors duration-300">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between gap-6">

        <!-- Bagian Kiri: Logo, Copyright & Disclaimer Singkat -->
        <div class="flex flex-col items-center md:items-start text-center md:text-left gap-2">
            <div class="flex items-center gap-3 flex-wrap justify-center md:justify-start">
                <a href="index.php" class="inline-flex items-center gap-2 flex-shrink-0">
                    <img src="assets/img/PicterAnimeLogo.png" alt="PicterAnime Logo" class="h-14 sm:h-16 w-auto object-contain">
                </a>
                <span class="text-xs text-slate-500 dark:text-slate-400">
                    &copy; <?= date('Y'); ?> PicterAnime. All rights reserved.
                </span>
            </div>
            <p class="text-[11px] text-slate-500 max-w-md leading-relaxed">
                Disclaimer: This site does not store any files on its server. All contents are provided by non-affiliated third parties.
            </p>
        </div>

        <!-- Bagian Kanan: Menu Tautan -->
        <div class="flex flex-wrap items-center justify-center gap-6 text-xs font-semibold">
            <a href="https://wa.me/6283114537189" target="_blank" rel="noopener noreferrer" class="hover:text-primaryNeon transition-colors flex items-center gap-1.5">
                <i class="fa-solid fa-headset text-primaryNeon"></i> Customer Service (CS)
            </a>

            <a href="assets/master/contact.php" class="hover:text-primaryNeon transition-colors">
                Contact Us
            </a>

            <a href="assets/master/faq.php" class="hover:text-primaryNeon transition-colors">
                FAQ
            </a>

            <a href="assets/master/privacy_policy.php" class="hover:text-primaryNeon transition-colors">
                Privacy Policy
            </a>
        </div>

    </div>
</footer>