<?php
include '../config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}
if ($_SESSION['ruolo'] === 'Housekeeping') {
    header("Location: ../index.php?error=accesso_negato");
    exit;
}

// Paginazione
$per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Mappa colonne sicura
$columns_map = [
    'ID_Servizio' => '`ID_Servizio`',
    'NomeServizio' => '`NomeServizio`',
    'Costo' => '`Costo`',
    'UnitàMisura' => '`UnitàMisura`'
];

$sort_key = $_GET['sort'] ?? 'ID_Servizio';
$order = ($_GET['order'] ?? 'ASC') === 'ASC' ? 'ASC' : 'DESC';
if (!array_key_exists($sort_key, $columns_map)) {
    $sort_key = 'ID_Servizio';
}
$sort_column = $columns_map[$sort_key];

// Filtri con prepared statements
$where = [];
$params = [];
if (!empty($_GET['nome'])) {
    $nome = $_GET['nome'];
    $where[] = "NomeServizio LIKE ?";
    $params[] = "%$nome%";
}
if (!empty($_GET['unita_misura'])) {
    $unita = $_GET['unita_misura'];
    $where[] = "UnitàMisura = ?";
    $params[] = $unita;
}

// Query principale
$sql = "SELECT * FROM servizi_extra";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY $sort_column $order LIMIT $per_page OFFSET $offset";
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$result = $stmt->fetchAll();

// Conteggio totale
$sql_count = "SELECT COUNT(*) AS total FROM servizi_extra";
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
    <title>Gestione Servizi Extra</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.2">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container main-content p-4">

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Gestione Servizi Extra Aggiuntivi</h5>
            <div class="d-flex align-items-center gap-2">
                <a href="../index.php" class="btn btn-edit btn-sm">Indietro alla Dashboard</a>
                <button class="btn btn-filters" type="button" data-bs-toggle="collapse" data-bs-target="#filterCard">
                    &#9881; Filtri
                </button>
                <a href="inserisci_servizio.php" class="btn btn-insert">
                    &#10010; Aggiungi Servizio
                </a>
            </div>
        </div>

        <div class="card-body">

            <!-- FILTRI -->
            <div class="collapse mb-3" id="filterCard">
                <div class="card p-3">
                    <form method="GET" class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Nome Servizio</label>
                            <input type="text" name="nome" class="form-control" value="<?= htmlspecialchars($_GET['nome'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Unità di Misura</label>
                            <select name="unita_misura" class="form-select">
                                <option value="">Tutte</option>
                                <option value="a notte" <?= (($_GET['unita_misura'] ?? '') === "a notte") ? 'selected' : '' ?>>a notte</option>
                                <option value="a persona" <?= (($_GET['unita_misura'] ?? '') === "a persona") ? 'selected' : '' ?>>a persona</option>
                                <option value="una tantum" <?= (($_GET['unita_misura'] ?? '') === "una tantum") ? 'selected' : '' ?>>una tantum</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-filters flex-fill">Applica</button>
                            <a href="servizi_extra.php" class="btn btn-edit flex-fill text-center d-flex align-items-center justify-content-center">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- TABELLA -->
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <?php
                            function sort_link($label, $key, $order) {
                                $new_order = ($order === 'ASC') ? 'DESC' : 'ASC';
                                $params = array_merge($_GET, ['sort' => $key, 'order' => $new_order, 'page' => 1]);
                                return '<a href="?' . http_build_query($params) . '">' . $label . '</a>';
                            }
                            ?>
                            <th><?= sort_link('ID', 'ID_Servizio', $order) ?></th>
                            <th><?= sort_link('Nome Servizio', 'NomeServizio', $order) ?></th>
                            <th>Descrizione</th>
                            <th><?= sort_link('Costo', 'Costo', $order) ?></th>
                            <th><?= sort_link('Addebito', 'UnitàMisura', $order) ?></th>
                            <th class="actions">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($result)): ?>
                            <?php foreach ($result as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['ID_Servizio']) ?></td>
                                    <td class="font-bold text-accent-primary"><?= htmlspecialchars($row['NomeServizio']) ?></td>
                                    <td><small class="text-soft"><?= htmlspecialchars($row['Descrizione']) ?></small></td>
                                    <td><?= number_format($row['Costo'], 2, ',', '.') ?> €</td>
                                    <td>
                                        <span class="badge bg-secondary"><?= htmlspecialchars($row['UnitàMisura']) ?></span>
                                    </td>
                                    <td class="actions">
                                        <a href="modifica_servizio.php?id=<?= urlencode($row['ID_Servizio']) ?>" class="btn btn-edit btn-sm" title="Modifica">
                                            ✎
                                        </a>
                                        <a href="elimina_servizio.php?id=<?= urlencode($row['ID_Servizio']) ?>" class="btn btn-delete btn-sm" title="Elimina"
                                           onclick="return confirm('Sei sicura di voler eliminare questo servizio?');">
                                            🗑
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center">Nessun servizio aggiuntivo registrato</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINAZIONE -->
            <nav>
                <ul class="pagination justify-content-center mt-3">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">«</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">»</a>
                    </li>
                </ul>
            </nav>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
