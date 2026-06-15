<?php
include '../config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}

// Gestione cambio rapido dello stato di pulizia
if (isset($_GET['cambia_stato']) && isset($_GET['id'])) {
    $id_cam = (int)$_GET['id'];
    $nuovo_stato = $_GET['cambia_stato'];
    $current_view = $_GET['view'] ?? 'grid';
    if (in_array($nuovo_stato, ['Pulita', 'Da pulire', 'In manutenzione'])) {
        $stmt = $conn->prepare("UPDATE camere SET StatoPulizia = :stato WHERE ID_Camere = :id");
        $stmt->execute([':stato' => $nuovo_stato, ':id' => $id_cam]);
        header("Location: camere.php?view=" . urlencode($current_view));
        exit;
    }
}

// Paginazione
$per_page = 12; // Aumentato a 12 per una griglia più bilanciata (multipli di 3 o 4)
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Mappa colonne sicura
$columns_map = [
    'ID_Camere' => '`ID_Camere`',
    'NomeNumero' => '`NomeNumero`',
    'Tipologia' => '`Tipologia`',
    'CapienzaMax' => '`CapienzaMax`',
    'PrezzoBaseNotte' => '`PrezzoBaseNotte`',
    'StatoPulizia' => '`StatoPulizia`'
];

$sort_key = $_GET['sort'] ?? 'Default';
$order = ($_GET['order'] ?? 'ASC') === 'ASC' ? 'ASC' : 'DESC';

// Costruiamo la clausola ORDER BY: per default ordiniamo secondo l'ordine logico delle tipologie delle camere.
if ($sort_key === 'Default' || $sort_key === 'Tipologia') {
    $sort_expr = "FIELD(Tipologia, 'Singola', 'Doppia', 'Matrimoniale', 'Tripla', 'Suite') $order";
} else {
    if (!array_key_exists($sort_key, $columns_map)) {
        $sort_key = 'ID_Camere';
    }
    $sort_column = $columns_map[$sort_key];
    $sort_expr = "$sort_column $order";
}

$view = $_GET['view'] ?? 'grid';

// Filtri
$where = [];
$params = [];
if (!empty($_GET['nome'])) {
    $nome = $_GET['nome'];
    $where[] = "NomeNumero LIKE :nome";
    $params[':nome'] = "%$nome%";
}
if (!empty($_GET['tipologia'])) {
    $tipologia = $_GET['tipologia'];
    $where[] = "Tipologia = :tipologia";
    $params[':tipologia'] = $tipologia;
}
if (!empty($_GET['stato_pulizia'])) {
    $stato_pulizia = $_GET['stato_pulizia'];
    $where[] = "StatoPulizia = :stato_pulizia";
    $params[':stato_pulizia'] = $stato_pulizia;
}

// Query principale
$sql = "SELECT * FROM camere";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY $sort_expr LIMIT $per_page OFFSET $offset";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$result = $stmt->fetchAll();

// Conteggio totale
$sql_count = "SELECT COUNT(*) AS total FROM camere";
if (!empty($where)) {
    $sql_count .= " WHERE " . implode(" AND ", $where);
}
$stmt_count = $conn->prepare($sql_count);
$stmt_count->execute($params);
$total_rows = $stmt_count->fetch()['total'];
$total_pages = max(1, ceil($total_rows / $per_page));
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Gestione Camere</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <!-- INTESTAZIONE PAGINA -->
    <div class="card border-0 bg-transparent mb-4">
        <div class="card-body p-0 d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h3 class="mb-1 font-bold text-main" style="font-weight: 800;">Catalogo Camere</h3>
                <p class="text-soft mb-0" style="font-size: 0.9rem;">Gestisci le stanze, lo stato delle pulizie e visualizza le foto</p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <!-- Selettore visualizzazione -->
                <div class="btn-group shadow-sm" role="group" aria-label="Visualizzazione">
                    <a href="?<?= http_build_query(array_merge($_GET, ['view' => 'grid'])) ?>" class="btn btn-sm <?= $view === 'grid' ? 'btn-insert text-white' : 'btn-edit' ?>" style="font-size: 0.85rem; font-weight: 600;">
                        ⚃ Griglia
                    </a>
                    <a href="?<?= http_build_query(array_merge($_GET, ['view' => 'table'])) ?>" class="btn btn-sm <?= $view === 'table' ? 'btn-insert text-white' : 'btn-edit' ?>" style="font-size: 0.85rem; font-weight: 600;">
                        ☰ Tabella
                    </a>
                </div>
                <a href="../index.php" class="btn btn-edit btn-sm shadow-sm" style="font-size: 0.85rem; font-weight: 600;">Dashboard</a>
                <button class="btn btn-filters btn-sm shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#filterCard" style="font-size: 0.85rem; font-weight: 600;">
                    &#9881; Filtri
                </button>
                <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
                <a href="inserisci_camera.php" class="btn btn-insert btn-sm shadow-sm" style="font-size: 0.85rem; font-weight: 600;">
                    &#10010; Aggiungi Camera
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- FILTRI -->
    <div class="collapse mb-4" id="filterCard">
        <div class="card p-4 border-0 shadow-sm" style="border-radius: 16px;">
            <form method="GET" class="row g-3">
                <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">
                <div class="col-md-4">
                    <label class="form-label">Nome o Numero Camera</label>
                    <input type="text" name="nome" class="form-control" value="<?= htmlspecialchars($_GET['nome'] ?? '') ?>" placeholder="Cerca camera...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tipologia</label>
                    <select name="tipologia" class="form-select">
                        <option value="">Tutte</option>
                        <option value="Singola" <?= (($_GET['tipologia'] ?? '') === "Singola") ? 'selected' : '' ?>>Singola</option>
                        <option value="Doppia" <?= (($_GET['tipologia'] ?? '') === "Doppia") ? 'selected' : '' ?>>Doppia</option>
                        <option value="Matrimoniale" <?= (($_GET['tipologia'] ?? '') === "Matrimoniale") ? 'selected' : '' ?>>Matrimoniale</option>
                        <option value="Tripla" <?= (($_GET['tipologia'] ?? '') === "Tripla") ? 'selected' : '' ?>>Tripla</option>
                        <option value="Suite" <?= (($_GET['tipologia'] ?? '') === "Suite") ? 'selected' : '' ?>>Suite</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Stato Pulizia</label>
                    <select name="stato_pulizia" class="form-select">
                        <option value="">Tutti</option>
                        <option value="Pulita" <?= (($_GET['stato_pulizia'] ?? '') === "Pulita") ? 'selected' : '' ?>>Pulita</option>
                        <option value="Da pulire" <?= (($_GET['stato_pulizia'] ?? '') === "Da pulire") ? 'selected' : '' ?>>Da pulire</option>
                        <option value="In manutenzione" <?= (($_GET['stato_pulizia'] ?? '') === "In manutenzione") ? 'selected' : '' ?>>In manutenzione</option>
                    </select>
                </div>
                <div class="col-12 d-flex justify-content-end gap-2 mt-3">
                    <button type="submit" class="btn btn-filters py-2 px-4">Applica Filtri</button>
                    <a href="camere.php?view=<?= $view ?>" class="btn btn-edit py-2 px-4 d-inline-flex align-items-center justify-content-center">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- VISTA GRIGLIA (CARDS) -->
    <?php if ($view === 'grid'): ?>
        <div class="row g-4">
            <?php if ($result && count($result) > 0): ?>
                <?php foreach ($result as $row): ?>
                    <div class="col-md-6 col-lg-4 col-xl-3">
                        <div class="card h-100 border-0 shadow-sm room-card" style="border-radius: 20px; transition: all 0.3s ease; overflow: hidden; background: var(--bg-card);">
                            <!-- Immagine con badge -->
                            <div class="position-relative" style="height: 190px; overflow: hidden;">
                                <?php if (!empty($row['Foto'])): ?>
                                    <img src="/images/<?= htmlspecialchars($row['Foto']) ?>" class="w-100 h-100 room-img" style="object-fit: cover; transition: transform 0.4s ease;" alt="<?= htmlspecialchars($row['NomeNumero']) ?>">
                                <?php else: ?>
                                    <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-light text-muted" style="background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%) !important;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="currentColor" class="bi bi-image text-soft mb-2" viewBox="0 0 16 16">
                                            <path d="M6.002 5.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0z"/>
                                            <path d="M2.002 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2h-12zm12 1a1 1 0 0 1 1 1v6.5l-3.777-1.947a.5.5 0 0 0-.577.093l-3.71 3.71-2.66-1.772a.5.5 0 0 0-.63.062L1.002 12V3a1 1 0 0 1 1-1h12z"/>
                                        </svg>
                                        <span style="font-size: 0.8rem; font-weight: 500;">Nessuna foto caricata</span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="position-absolute top-0 start-0 m-3">
                                    <span class="badge bg-dark bg-opacity-75" style="backdrop-filter: blur(4px); font-size: 0.72rem; font-weight: 700; border-radius: 6px; padding: 6px 10px;">
                                        <?= htmlspecialchars($row['Tipologia']) ?>
                                    </span>
                                </div>
                                <div class="position-absolute top-0 end-0 m-3">
                                    <span class="badge bg-light text-dark shadow-sm" style="font-size: 0.72rem; font-weight: 700; border-radius: 6px; padding: 6px 10px;">
                                        👤 × <?= htmlspecialchars($row['CapienzaMax']) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Corpo Card -->
                            <div class="card-body d-flex flex-column p-4">
                                <h5 class="card-title font-bold text-main mb-2" style="font-size: 1.1rem; font-weight: 700;"><?= htmlspecialchars($row['NomeNumero']) ?></h5>
                                <p class="card-text text-soft mb-3" style="font-size: 0.82rem; line-height: 1.5; height: 4.5em; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical;">
                                    <?= htmlspecialchars($row['Descrizione'] ?? 'Nessuna descrizione fornita per questa camera.') ?>
                                </p>

                                <!-- Servizi Inclusi -->
                                <div class="mb-3" style="min-height: 38px;">
                                    <?php if (!empty($row['ServiziInclusi'])): 
                                        $servizi = explode(',', $row['ServiziInclusi']);
                                        foreach (array_slice($servizi, 0, 3) as $servizio): 
                                    ?>
                                            <span class="service-badge">
                                                <?= trim(htmlspecialchars($servizio)) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (count($servizi) > 3): ?>
                                            <span class="service-badge" style="background-color: var(--border-soft) !important; color: var(--text-soft) !important;">
                                                +<?= count($servizi) - 3 ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-soft" style="font-size: 0.75rem; font-style: italic;">Nessun servizio extra incluso</span>
                                    <?php endif; ?>
                                </div>

                                <!-- Prezzo e Stato Pulizie -->
                                <div class="d-flex justify-content-between align-items-center mt-auto pt-3 border-top">
                                    <div>
                                        <small class="text-soft d-block" style="font-size: 0.7rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Prezzo base</small>
                                        <span class="text-accent-primary" style="font-weight: 800; font-size: 1.25rem;"><?= number_format($row['PrezzoBaseNotte'], 2, ',', '.') ?> €</span>
                                    </div>
                                    
                                    <div class="dropdown">
                                        <?php
                                        $stato = $row['StatoPulizia'];
                                        $badge_class = 'bg-success';
                                        if ($stato === 'Da pulire') {
                                            $badge_class = 'bg-warning text-dark';
                                        } elseif ($stato === 'In manutenzione') {
                                            $badge_class = 'bg-danger';
                                        }
                                        ?>
                                        <button class="btn btn-sm <?= $badge_class ?> dropdown-toggle font-semibold" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.72rem; border-radius: 6px; padding: 5px 10px; font-weight: 700;">
                                            <?= $stato ?>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow" style="border-radius: 10px; border: 1px solid var(--border-soft); font-size: 0.82rem;">
                                            <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=Pulita&view=grid">Pulita</a></li>
                                            <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=Da+pulire&view=grid">Da pulire</a></li>
                                            <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=In+manutenzione&view=grid">In manutenzione</a></li>
                                        </ul>
                                    </div>
                                </div>

                                <!-- Azioni (Manager/Receptionist) -->
                                <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
                                    <div class="d-flex gap-2 mt-4 pt-3 border-top justify-content-end">
                                        <a href="modifica_camera.php?id=<?= urlencode($row['ID_Camere']) ?>" class="btn btn-edit btn-sm flex-fill text-center py-2 px-3 d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.78rem; font-weight: 600; border-radius: 8px;">
                                            ✎ Modifica
                                        </a>
                                        <a href="elimina_camera.php?id=<?= urlencode($row['ID_Camere']) ?>" class="btn btn-delete btn-sm flex-fill text-center py-2 px-3 d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.78rem; font-weight: 600; border-radius: 8px;"
                                           onclick="return confirm('Sei sicura di voler eliminare questa camera?');">
                                            🗑 Elimina
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12 text-center py-5">
                    <p class="text-muted mb-0">Nessuna camera registrata nel catalogo</p>
                </div>
            <?php endif; ?>
        </div>

    <!-- VISTA TABELLA -->
    <?php else: ?>
        <div class="card border-0 shadow-sm" style="border-radius: 16px;">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <?php
                                function sort_link($label, $key, $order) {
                                    $new_order = ($order === 'ASC') ? 'DESC' : 'ASC';
                                    $params = array_merge($_GET, ['sort' => $key, 'order' => $new_order, 'page' => 1]);
                                    return '<a href="?' . http_build_query($params) . '">' . $label . '</a>';
                                }
                                ?>
                                <th><?= sort_link('ID', 'ID_Camere', $order) ?></th>
                                <th>Foto</th>
                                <th><?= sort_link('Nome e Numero', 'NomeNumero', $order) ?></th>
                                <th><?= sort_link('Tipologia', 'Tipologia', $order) ?></th>
                                <th><?= sort_link('Capienza Max', 'CapienzaMax', $order) ?></th>
                                <th><?= sort_link('Prezzo Notte', 'PrezzoBaseNotte', $order) ?></th>
                                <th>Servizi Inclusi</th>
                                <th><?= sort_link('Stato Pulizia', 'StatoPulizia', $order) ?></th>
                                <th class="actions">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result && count($result) > 0): ?>
                                <?php foreach ($result as $row): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['ID_Camere']) ?></td>
                                        <td>
                                            <?php if (!empty($row['Foto'])): ?>
                                                <img src="/images/<?= htmlspecialchars($row['Foto']) ?>" style="width: 50px; height: 35px; object-fit: cover; border-radius: 6px; border: 1px solid var(--border-soft);" alt="">
                                            <?php else: ?>
                                                <div style="width: 50px; height: 35px; border-radius: 6px; background: #f1f5f9; display: flex; align-items: center; justify-content: center;" class="text-muted">
                                                    <small style="font-size: 0.6rem;">N/D</small>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="font-bold text-main"><?= htmlspecialchars($row['NomeNumero']) ?></td>
                                        <td>
                                            <span class="badge bg-secondary"><?= htmlspecialchars($row['Tipologia']) ?></span>
                                        </td>
                                        <td>👤 × <?= htmlspecialchars($row['CapienzaMax']) ?></td>
                                        <td class="font-semibold text-accent-primary"><?= number_format($row['PrezzoBaseNotte'], 2, ',', '.') ?> €</td>
                                        <td class="text-truncate-custom" title="<?= htmlspecialchars($row['ServiziInclusi']) ?>">
                                            <small class="text-soft"><?= htmlspecialchars($row['ServiziInclusi']) ?></small>
                                        </td>
                                        <td>
                                            <!-- Stato di pulizia interattivo -->
                                            <div class="dropdown">
                                                <?php
                                                $stato = $row['StatoPulizia'];
                                                $badge_class = 'bg-success';
                                                if ($stato === 'Da pulire') {
                                                    $badge_class = 'bg-warning text-dark';
                                                } elseif ($stato === 'In manutenzione') {
                                                    $badge_class = 'bg-danger';
                                                }
                                                ?>
                                                <button class="btn btn-sm <?= $badge_class ?> dropdown-toggle font-semibold" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.75rem; border-radius: 6px; padding: 4px 8px;">
                                                    <?= $stato ?>
                                                </button>
                                                <ul class="dropdown-menu shadow" style="border-radius: 8px; box-shadow: var(--shadow-md); font-size: 0.85rem;">
                                                    <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=Pulita&view=table">Pulita</a></li>
                                                    <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=Da+pulire&view=table">Da pulire</a></li>
                                                    <li><a class="dropdown-menu-item dropdown-item" href="?id=<?= $row['ID_Camere'] ?>&cambia_stato=In+manutenzione&view=table">In manutenzione</a></li>
                                                </ul>
                                            </div>
                                        </td>
                                        <td class="actions">
                                            <?php if ($_SESSION['ruolo'] !== 'Housekeeping'): ?>
                                            <a href="modifica_camera.php?id=<?= urlencode($row['ID_Camere']) ?>" class="btn btn-edit btn-sm" title="Modifica">
                                                ✎
                                            </a>
                                            <a href="elimina_camera.php?id=<?= urlencode($row['ID_Camere']) ?>" class="btn btn-delete btn-sm" title="Elimina"
                                               onclick="return confirm('Sei sicura di voler eliminare questa camera?');">
                                                🗑
                                            </a>
                                            <?php else: ?>
                                                <span class="text-soft" style="font-size: 0.85rem;">Nessuna</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4">Nessuna camera registrata nel catalogo</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- PAGINAZIONE (CONDIVISA) -->
    <nav class="mt-4">
        <ul class="pagination justify-content-center">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link shadow-sm" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" style="border-radius: 8px; margin: 0 2px;">«</a>
            </li>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                    <a class="page-link shadow-sm" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" style="border-radius: 8px; margin: 0 2px;"><?= $i ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                <a class="page-link shadow-sm" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" style="border-radius: 8px; margin: 0 2px;">»</a>
            </li>
        </ul>
    </nav>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
