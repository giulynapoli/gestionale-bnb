<?php 
$current_page = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Caricamento nome B&B dinamico dalle impostazioni
$config_path = dirname(__DIR__) . '/config_impostazioni.json';
$bnb_name = "GESTIONALE BNB";
if (file_exists($config_path)) {
    $settings = json_decode(file_get_contents($config_path), true);
    if (!empty($settings['bnb_name'])) {
        $bnb_name = $settings['bnb_name'];
    }
}

// Suddivisione bicolore
$words = explode(' ', $bnb_name);
if (count($words) > 1) {
    $last_word = array_pop($words);
    $first_part = implode(' ', $words);
    $brand_html = htmlspecialchars($first_part) . ' <span class="text-accent-primary">' . htmlspecialchars($last_word) . '</span>';
} else {
    $brand_html = '<span class="text-accent-primary">' . htmlspecialchars($bnb_name) . '</span>';
}
?>

<!-- OVERLAY -->
<div id="sidebar-overlay"></div>

<!-- SIDEBAR -->
<div id="sidebar" class="sidebar">
    <div class="sidebar-header">
        <h4>Menu</h4>
        <button id="closeSidebar" class="btn-close-sidebar">×</button>
    </div>

    <ul class="sidebar-menu">
        <li><a href="/index.php" class="<?= ($current_page === 'index.php') ? 'active' : '' ?>">Home</a></li>
        
        <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
            <li><a href="/pages/ospiti.php" class="<?= ($current_page === 'ospiti.php') ? 'active' : '' ?>">Ospiti</a></li>
            <li><a href="/pages/inserisci_ospite.php" class="<?= ($current_page === 'inserisci_ospite.php') ? 'active' : '' ?>">Inserisci ospite</a></li>
        <?php endif; ?>
        
        <?php if ($_SESSION['ruolo'] === 'Manager'): ?>
            <li><a href="/pages/personale.php" class="<?= (in_array($current_page, ['personale.php', 'inserisci_personale.php', 'modifica_personale.php'])) ? 'active' : '' ?>">Personale</a></li>
        <?php endif; ?>
        
        <li><a href="/pages/camere.php" class="<?= (in_array($current_page, ['camere.php', 'inserisci_camera.php', 'modifica_camera.php'])) ? 'active' : '' ?>">Camere</a></li>
        
        <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
            <li><a href="/pages/servizi_extra.php" class="<?= (in_array($current_page, ['servizi_extra.php', 'inserisci_servizio.php', 'modifica_servizio.php'])) ? 'active' : '' ?>">Servizi extra</a></li>
            <li><a href="/pages/prenotazioni.php" class="<?= (in_array($current_page, ['prenotazioni.php', 'inserisci_prenotazione.php', 'modifica_prenotazione.php', 'servizi_prenotazione.php', 'pagamenti_prenotazione.php'])) ? 'active' : '' ?>">Prenotazioni</a></li>
            <li><a href="/pages/planner.php" class="<?= (in_array($current_page, ['planner.php'])) ? 'active' : '' ?>">Planner</a></li>
            <li><a href="/pages/questura_istat.php" class="<?= ($current_page === 'questura_istat.php') ? 'active' : '' ?>">Questura & ISTAT</a></li>
        <?php endif; ?>
        
        <?php if ($_SESSION['ruolo'] === 'Manager'): ?>
            <li><a href="/pages/report.php" class="<?= ($current_page === 'report.php') ? 'active' : '' ?>">Report di Gestione</a></li>
            <li><a href="/pages/impostazioni.php" class="<?= ($current_page === 'impostazioni.php') ? 'active' : '' ?>">Impostazioni</a></li>
        <?php endif; ?>
    </ul>
</div>

<!-- NAVBAR SUPERIORE -->
<nav class="top-navbar">
    <div class="nav-left">
        <button id="openSidebar" class="hamburger">≡</button>
    </div>

    <div class="nav-center">
        <a href="/index.php" class="brand-logo-link text-decoration-none d-flex align-items-center gap-2">
            <!-- Icona SVG logo BnB (casa + letto minimal) -->
            <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-primary)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="brand-logo-icon">
                <path d="M3 10L12 3l9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                <path d="M7 14h10M7 17h10M7 14v3M17 15v2"/>
                <circle cx="9" cy="12.5" r="1"/>
            </svg>
            <span class="brand-title"><?= $brand_html ?></span>
        </a>
    </div>

    <div class="nav-right">
        <div class="admin-dropdown">
            <button class="admin-btn">👤</button>
            <div class="admin-menu">
                <a href="/pages/profilo.php">Profilo</a>
                <?php if ($_SESSION['ruolo'] === 'Manager'): ?>
                    <a href="/pages/report.php">Report di Gestione</a>
                    <a href="/pages/impostazioni.php">Impostazioni</a>
                <?php endif; ?>
                <a href="/logout.php">Logout</a>
            </div>
        </div>
    </div>
</nav>

<script>
// Sidebar open
document.getElementById("openSidebar").onclick = () => {
    document.getElementById("sidebar").classList.add("open");
    document.getElementById("sidebar-overlay").classList.add("show");
};

// Sidebar close
document.getElementById("closeSidebar").onclick = () => {
    document.getElementById("sidebar").classList.remove("open");
    document.getElementById("sidebar-overlay").classList.remove("show");
};

// Close clicking overlay
document.getElementById("sidebar-overlay").onclick = () => {
    document.getElementById("sidebar").classList.remove("open");
    document.getElementById("sidebar-overlay").classList.remove("show");
};

// Admin dropdown
document.querySelector(".admin-btn").onclick = () => {
    document.querySelector(".admin-menu").classList.toggle("show");
};
</script>
