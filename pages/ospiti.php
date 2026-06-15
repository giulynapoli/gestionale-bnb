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
    'ID_Ospite' => '`ID_Ospite`',
    'Nome' => '`Nome`',
    'Cognome' => '`Cognome`',
    'TipoDocumento' => '`TipoDocumento`',
    'NumeroDocumento' => '`NumeroDocumento`',
    'Nazionalità' => '`Nazionalità`',
    'Telefono' => '`Telefono`',
    'Email' => '`Email`',
    'DataNascita' => '`DataNascita`',
    'Indirizzo' => '`Indirizzo`',
    'Note' => '`Note`',
    'DataRegistrazione' => '`DataRegistrazione`'
];

$sort_key = $_GET['sort'] ?? 'ID_Ospite';
$order = ($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
if (!array_key_exists($sort_key, $columns_map)) {
    $sort_key = 'ID_Ospite';
}
$sort_column = $columns_map[$sort_key];

// Filtri
$where = [];
$params = [];
$filter_map = [
    'nome' => 'Nome',
    'cognome' => 'Cognome',
    'tipo_doc' => 'TipoDocumento',
    'num_doc' => 'NumeroDocumento',
    'nazionalita' => 'Nazionalità',
    'telefono' => 'Telefono',
    'email' => 'Email'
];

foreach ($filter_map as $get => $col) {
    if (!empty($_GET[$get])) {
        $val = $_GET[$get];
        if ($get === 'tipo_doc') {
            $where[] = "$col = :$get";
            $params[":$get"] = $val;
        } else {
            $where[] = "$col LIKE :$get";
            $params[":$get"] = "%$val%";
        }
    }
}

// Query principale
$sql = "SELECT * FROM ospiti";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY $sort_column $order LIMIT $per_page OFFSET $offset";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$result = $stmt->fetchAll();

// Conteggio totale
$sql_count = "SELECT COUNT(*) AS total FROM ospiti";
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
    <title>Elenco Ospiti</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom Theme CSS -->
    <link rel="stylesheet" href="/css/theme.css?v=1.5">
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="container-fluid main-content p-4">

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px; font-weight: 500;">
            <strong>✓</strong> <?= htmlspecialchars($_SESSION['success_message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Elenco Ospiti</h5>
            <div class="d-flex align-items-center gap-2">
                <a href="../index.php" class="btn btn-edit btn-sm">Indietro alla Dashboard</a>
                <button class="btn btn-filters" type="button" data-bs-toggle="collapse" data-bs-target="#filterCard">
                    &#9881; Filtri
                </button>
                <a href="inserisci_ospite.php" class="btn btn-insert">
                    &#10010; Inserisci
                </a>
            </div>
        </div>

        <div class="card-body">

            <!-- FILTRI -->
            <div class="collapse mb-3" id="filterCard">
                <div class="card p-3">
                    <form method="GET" class="row g-3">
                        <?php
                        $labels = [
                            'nome' => 'Nome',
                            'cognome' => 'Cognome',
                            'tipo_doc' => 'Tipo Documento',
                            'num_doc' => 'Numero Documento',
                            'nazionalita' => 'Nazionalità',
                            'telefono' => 'Telefono',
                            'email' => 'Email'
                        ];
                        foreach ($labels as $key => $label):
                        ?>
                            <div class="col-md-3">
                                <label class="form-label"><?= $label ?></label>
                                <?php if ($key === 'tipo_doc'): ?>
                                    <select name="tipo_doc" class="form-select">
                                        <option value="">Tutti</option>
                                        <option value="Carta d'Identità" <?= (($_GET['tipo_doc'] ?? '') === "Carta d'Identità") ? 'selected' : '' ?>>Carta d'Identità</option>
                                        <option value="Passaporto" <?= (($_GET['tipo_doc'] ?? '') === "Passaporto") ? 'selected' : '' ?>>Passaporto</option>
                                        <option value="Patente" <?= (($_GET['tipo_doc'] ?? '') === "Patente") ? 'selected' : '' ?>>Patente</option>
                                    </select>
                                <?php else: ?>
                                    <input type="text" name="<?= $key ?>" class="form-control"
                                           value="<?= htmlspecialchars($_GET[$key] ?? '') ?>">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="col-md-3 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-filters flex-fill">Applica</button>
                            <a href="ospiti.php" class="btn btn-edit flex-fill text-center d-flex align-items-center justify-content-center">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- TABELLA -->
            <div class="table-responsive">
                <table class="table align-middle table-compact-custom">
                    <thead>
                        <tr>
                            <?php
                            function sort_link($label, $key, $order) {
                                $new_order = ($order === 'ASC') ? 'DESC' : 'ASC';
                                $params = array_merge($_GET, ['sort' => $key, 'order' => $new_order, 'page' => 1]);
                                return '<a href="?' . http_build_query($params) . '">' . $label . '</a>';
                            }
                            ?>
                            <th><?= sort_link('ID', 'ID_Ospite', $order) ?></th>
                            <th><?= sort_link('Ospite', 'Cognome', $order) ?></th>
                            <th><?= sort_link('Documento', 'NumeroDocumento', $order) ?></th>
                            <th><?= sort_link('Nazionalità', 'Nazionalità', $order) ?></th>
                            <th><?= sort_link('Telefono', 'Telefono', $order) ?></th>
                            <th><?= sort_link('Email', 'Email', $order) ?></th>
                            <th><?= sort_link('Nascita', 'DataNascita', $order) ?></th>
                            <th><?= sort_link('Indirizzo', 'Indirizzo', $order) ?></th>
                            <th><?= sort_link('Note', 'Note', $order) ?></th>
                            <th><?= sort_link('Registrazione', 'DataRegistrazione', $order) ?></th>
                            <th>Storico</th>
                            <th class="actions"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && count($result) > 0): ?>
                            <?php foreach ($result as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['ID_Ospite']) ?></td>
                                    <td class="text-truncate-custom font-bold">
                                        <?= htmlspecialchars($row['Cognome'] . ' ' . $row['Nome']) ?>
                                    </td>
                                    <td class="text-truncate-custom">
                                        <small class="text-soft"><?= htmlspecialchars($row['TipoDocumento']) ?></small>
                                        <br>
                                        <strong><?= htmlspecialchars($row['NumeroDocumento']) ?></strong>
                                    </td>
                                    <td><?= htmlspecialchars($row['Nazionalità']) ?></td>
                                    <td><?= htmlspecialchars($row['Telefono']) ?></td>
                                    <td class="text-truncate-custom">
                                        <a href="mailto:<?= htmlspecialchars($row['Email']) ?>" class="text-decoration-none text-dark"><?= htmlspecialchars($row['Email']) ?></a>
                                    </td>
                                    <td><?= !empty($row['DataNascita']) ? date('d/m/Y', strtotime($row['DataNascita'])) : '' ?></td>
                                    <td class="text-truncate-custom"><?= htmlspecialchars($row['Indirizzo']) ?></td>
                                    <td class="text-truncate-custom"><?= htmlspecialchars($row['Note']) ?></td>
                                    <td><?= !empty($row['DataRegistrazione']) ? date('d/m/Y H:i', strtotime($row['DataRegistrazione'])) : '' ?></td>
                                    <td>
                                        <a href="storico_ospite.php?id=<?= urlencode($row['ID_Ospite']) ?>" class="btn btn-edit btn-sm px-2" title="Storico Soggiorni">
                                            📋
                                        </a>
                                    </td>
                                    <td class="actions">
                                        <div class="d-flex gap-1">
                                            <a href="modifica_ospite.php?id=<?= urlencode($row['ID_Ospite']) ?>" class="btn btn-edit btn-sm" title="Modifica">
                                                ✎
                                            </a>
                                            <a href="elimina_ospite.php?id=<?= urlencode($row['ID_Ospite']) ?>" class="btn btn-delete btn-sm" title="Elimina"
                                               onclick="return confirm('Sei sicura di voler eliminare questo ospite?');">
                                                🗑
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="12" class="text-center">Nessun risultato</td>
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
