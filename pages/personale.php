<?php
include '../config.php';
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../login.php");
    exit;
}
if ($_SESSION['ruolo'] !== 'Manager') {
    header("Location: ../index.php?error=accesso_negato");
    exit;
}

// Paginazione
$per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Mappa colonne sicura
$columns_map = [
    'ID_Personale' => '`ID_Personale`',
    'Nome' => '`Nome`',
    'Cognome' => '`Cognome`',
    'Ruolo' => '`Ruolo`',
    'Telefono' => '`Telefono`',
    'Email' => '`Email`',
    'Stipendio' => '`Stipendio`',
    'DataAssunzione' => '`DataAssunzione`'
];

$sort_key = $_GET['sort'] ?? 'ID_Personale';
$order = ($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
if (!array_key_exists($sort_key, $columns_map)) {
    $sort_key = 'ID_Personale';
}
$sort_column = $columns_map[$sort_key];

// Filtri con prepared statements
$where = [];
$params = [];
$filter_map = [
    'nome' => 'Nome',
    'cognome' => 'Cognome',
    'ruolo' => 'Ruolo',
    'telefono' => 'Telefono',
    'email' => 'Email'
];

foreach ($filter_map as $get => $col) {
    if (!empty($_GET[$get])) {
        $val = $_GET[$get];
        if ($get === 'ruolo') {
            $where[] = "$col = ?";
            $params[] = $val;
        } else {
            $where[] = "$col LIKE ?";
            $params[] = "%$val%";
        }
    }
}

// Query principale
$sql = "SELECT * FROM personale";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY $sort_column $order LIMIT $per_page OFFSET $offset";
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$result = $stmt->fetchAll();

// Conteggio totale
$sql_count = "SELECT COUNT(*) AS total FROM personale";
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
    <title>Gestione Personale</title>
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
            <h5 class="mb-0">Gestione Personale</h5>
            <div class="d-flex align-items-center gap-2">
                <a href="../index.php" class="btn btn-edit btn-sm">Indietro alla Dashboard</a>
                <button class="btn btn-filters" type="button" data-bs-toggle="collapse" data-bs-target="#filterCard">
                    &#9881; Filtri
                </button>
                <a href="inserisci_personale.php" class="btn btn-insert">
                    &#10010; Aggiungi Dipendente
                </a>
            </div>
        </div>

        <div class="card-body">

            <!-- FILTRI -->
            <div class="collapse mb-3" id="filterCard">
                <div class="card p-3">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Nome</label>
                            <input type="text" name="nome" class="form-control" value="<?= htmlspecialchars($_GET['nome'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Cognome</label>
                            <input type="text" name="cognome" class="form-control" value="<?= htmlspecialchars($_GET['cognome'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Ruolo</label>
                            <select name="ruolo" class="form-select">
                                <option value="">Tutti</option>
                                <option value="Reception" <?= (($_GET['ruolo'] ?? '') === "Reception") ? 'selected' : '' ?>>Reception</option>
                                <option value="Housekeeping" <?= (($_GET['ruolo'] ?? '') === "Housekeeping") ? 'selected' : '' ?>>Housekeeping</option>
                                <option value="Manager" <?= (($_GET['ruolo'] ?? '') === "Manager") ? 'selected' : '' ?>>Manager</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Email</label>
                            <input type="text" name="email" class="form-control" value="<?= htmlspecialchars($_GET['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-3 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-filters flex-fill">Applica</button>
                            <a href="personale.php" class="btn btn-edit flex-fill text-center d-flex align-items-center justify-content-center">Reset</a>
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
                            <th><?= sort_link('ID', 'ID_Personale', $order) ?></th>
                            <th><?= sort_link('Nome', 'Nome', $order) ?></th>
                            <th><?= sort_link('Cognome', 'Cognome', $order) ?></th>
                            <th><?= sort_link('Ruolo', 'Ruolo', $order) ?></th>
                            <th><?= sort_link('Telefono', 'Telefono', $order) ?></th>
                            <th><?= sort_link('Email', 'Email', $order) ?></th>
                            <th><?= sort_link('Stipendio (€)', 'Stipendio', $order) ?></th>
                            <th><?= sort_link('Data Assunzione', 'DataAssunzione', $order) ?></th>
                            <th class="actions">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($result)): ?>
                            <?php foreach ($result as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['ID_Personale']) ?></td>
                                    <td class="text-truncate-custom"><?= htmlspecialchars($row['Nome']) ?></td>
                                    <td class="text-truncate-custom"><?= htmlspecialchars($row['Cognome']) ?></td>
                                    <td>
                                        <span class="badge bg-secondary"><?= htmlspecialchars($row['Ruolo']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($row['Telefono']) ?></td>
                                    <td class="text-truncate-custom"><?= htmlspecialchars($row['Email']) ?></td>
                                    <td><?= number_format($row['Stipendio'], 2, ',', '.') ?> €</td>
                                    <td><?= date('d-m-Y', strtotime($row['DataAssunzione'])) ?></td>
                                    <td class="actions">
                                        <a href="modifica_personale.php?id=<?= urlencode($row['ID_Personale']) ?>" class="btn btn-edit btn-sm" title="Modifica">
                                            ✎
                                        </a>
                                        <a href="elimina_personale.php?id=<?= urlencode($row['ID_Personale']) ?>" class="btn btn-delete btn-sm" title="Elimina"
                                           onclick="return confirm('Sei sicura di voler eliminare questo dipendente?');">
                                            🗑
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center">Nessun dipendente registrato</td>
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
