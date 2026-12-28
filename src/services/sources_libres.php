<?php
/**
 * Fichiers libres : tout fichier inconnu peut être stocké dans sa propre table
 * MySQL (zdyn_…), consulté et publié par l'API. Il n'entre dans aucun calcul.
 */
declare(strict_types=1);

function source_libre(string $slot): ?array
{
    $s = ligne('SELECT * FROM custom_sources WHERE slot = ?', [$slot]);
    if ($s === null) {
        return null;
    }
    // Le nom de table est placé dans les requêtes : on n'accepte que la forme attendue.
    if (!preg_match('/^zdyn_[a-z0-9_]+$/D', $s['table_name'])) {
        throw new RuntimeException('Nom de table inattendu dans custom_sources.');
    }
    $s['columns'] = lire_json($s['columns']) ?: [];
    return $s;
}

function identifiant_source(string $nom): string
{
    $s = preg_replace('/\.(csv|xlsx|xlsm|xls)$/', '', strtolower(sans_accents($nom)));
    $s = trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
    $base = substr($s === '' ? 'source' : $s, 0, 48);
    $slot = $base;
    for ($n = 2; valeur('SELECT 1 FROM custom_sources WHERE slot = ?', [$slot]) !== null || isset(SOURCES[$slot]); $n++) {
        $slot = substr($base, 0, 48 - strlen("_$n")) . "_$n";
    }
    return $slot;
}

function creer_table_libre(string $table): void
{
    requete("CREATE TABLE IF NOT EXISTS `$table` (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        period VARCHAR(7), departement INT, row_data JSON NOT NULL, imported_at DATETIME NOT NULL,
        KEY ix_period (period), KEY ix_departement (departement)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Première colonne dont les valeurs ressemblent à un mois (« 2026-M10 »). */
function deviner_colonne_mois(Tableau $t): ?string
{
    $vus = array_fill(0, count($t->colonnes), 0);
    $ok = $vus;
    foreach ($t->lignes() as $n => $l) {
        foreach ($l as $i => $v) {
            if ($v !== null && $vus[$i] < 50) {
                $vus[$i]++;
                $ok[$i] += lire_mois($v) !== null ? 1 : 0;
            }
        }
        if ($n > 5000) {
            break;
        }
    }
    $premier = null;
    foreach ($t->colonnes as $i => $c) {
        if ($vus[$i] && $ok[$i] / $vus[$i] >= 0.8) {
            if (preg_match('/cohorte|anneemois|annee mois|mois|periode/', normaliser($c))) {
                return $c;
            }
            $premier = $premier ?? $c;
        }
    }
    return $premier;
}

function deviner_colonne_departement(array $colonnes): ?string
{
    foreach ($colonnes as $c) {
        if (in_array(normaliser($c), ['code departement', 'departement', 'code postal'], true)) {
            return $c;
        }
    }
    return null;
}

/** Département depuis un numéro ou un code postal. @param mixed $v */
function departement_libre($v): ?int
{
    $s = preg_replace('/\D/', '', preg_replace('/\.0$/', '', $v === null ? '' : texte($v)));
    if ($s === '') {
        return null;
    }
    $n = (int) substr($s, 0, 5);
    if ($n > 999) {
        $n = (int) substr(str_pad((string) $n, 5, '0', STR_PAD_LEFT), 0, 2);
    }
    return $n >= 1 && $n <= 99 ? $n : null;
}

function importer_source_libre(string $chemin, string $nom, ?string $libelle, ?string $moisChoisi, int $userId): array
{
    $t = lire_fichier($chemin);
    if ($t->nb === 0) {
        throw new ErreurMetier('Fichier vide ou illisible.');
    }
    // Un fichier déjà connu stocké ici resterait sans effet sur la Prime.
    try {
        $connu = detecter_source($nom, $t->colonnes);
    } catch (ErreurMetier $e) {
        $connu = null;
    }
    if ($connu !== null) {
        throw new ErreurMetier('Ce fichier est reconnu comme « ' . SOURCES[$connu]['label'] . ' ». Importez-le avec la '
            . "zone « Importer un fichier » de Données Zouheir pour qu'il soit pris en compte "
            . "dans les calculs (l'import « fichier libre » ne sert qu'aux fichiers inconnus).");
    }
    // Réimport : une source ayant exactement les mêmes colonnes est réutilisée.
    $signature = function (array $colonnes): array {
        $c = array_unique(array_map('normaliser', $colonnes));
        sort($c);
        return $c;
    };
    $source = null;
    foreach (colonne('SELECT slot FROM custom_sources ORDER BY slot') as $slot) {
        $s = source_libre((string) $slot);
        if ($source === null && $signature($s['columns']) === $signature($t->colonnes)) {
            $source = $s;
        }
    }
    $creee = $source === null;
    if ($creee) {
        $slot = identifiant_source($libelle ?: $nom);
        $source = ['slot' => $slot, 'label' => mb_substr(trim($libelle ?: $nom), 0, 160),
            'table_name' => "zdyn_$slot", 'period_col' => null, 'dept_col' => null];
    }
    $source['period_col'] = $source['period_col'] ?: deviner_colonne_mois($t);
    $source['dept_col'] = $source['dept_col'] ?: deviner_colonne_departement($t->colonnes);
    $table = $source['table_name'];
    creer_table_libre($table); // avant la transaction : MySQL valide implicitement un CREATE TABLE

    $iMois = $source['period_col'] === null ? null : $t->position($source['period_col']);
    $iDept = $source['dept_col'] === null ? null : $t->position($source['dept_col']);
    $moisDe = function (array $l) use ($iMois, $moisChoisi) {
        return $moisChoisi ?? ($iMois === null ? null : lire_mois($l[$iMois]));
    };
    $mois = [];
    foreach ($t->lignes() as $l) {
        if (($m = $moisDe($l)) !== null) {
            $mois[$m] = true;
        }
    }
    $mois = array_keys($mois);
    sort($mois);

    return transaction(function () use ($t, $source, $creee, $table, $mois, $moisDe, $iDept, $userId) {
        $date = maintenant();
        $ligne = ['columns' => json($t->colonnes), 'period_col' => $source['period_col'],
            'dept_col' => $source['dept_col'], 'updated_at' => $date];
        if ($creee) {
            inserer('custom_sources', ['slot' => $source['slot'], 'label' => $source['label'], 'table_name' => $table,
                'created_by' => $userId, 'created_at' => $date] + $ligne);
        } else {
            requete('UPDATE custom_sources SET `columns` = ?, period_col = ?, dept_col = ?, updated_at = ? WHERE slot = ?',
                array_merge(array_values($ligne), [$source['slot']]));
        }
        // Les autres mois sont conservés ; sans aucun mois, tout est remplacé.
        $where = $mois ? 'WHERE period IN (' . marqueurs(count($mois)) . ')' : '';
        $remplacees = requete("DELETE FROM `$table` $where", $mois)->rowCount();
        $ins = new InsertionParLots($table, ['period', 'departement', 'row_data', 'imported_at']);
        foreach ($t->lignes() as $l) {
            $data = [];
            foreach ($t->colonnes as $i => $c) {
                $data[$c] = valeur_json($l[$i]);
            }
            $ins->ajouter([$moisDe($l), $iDept === null ? null : departement_libre($l[$iDept]), objet_json($data), $date]);
        }
        $ins->vider();
        return ['slot' => $source['slot'], 'label' => $source['label'], 'table_name' => $table, 'created' => $creee,
            'rows_imported' => $t->nb, 'rows_replaced' => $remplacees, 'periods' => $mois,
            'period_col' => $source['period_col'], 'columns' => $t->colonnes];
    });
}

function mois_source_libre(array $s): array
{
    try {
        return colonne("SELECT DISTINCT period FROM `{$s['table_name']}` WHERE period IS NOT NULL ORDER BY period DESC");
    } catch (PDOException $e) {
        return []; // table absente : base restaurée partiellement
    }
}

function lister_sources_libres(): array
{
    $r = [];
    foreach (colonne('SELECT slot FROM custom_sources ORDER BY label') as $slot) {
        $s = source_libre((string) $slot);
        try {
            $nb = (int) valeur("SELECT COUNT(*) FROM `{$s['table_name']}`");
        } catch (PDOException $e) {
            $nb = 0;
        }
        $r[] = ['slot' => $s['slot'], 'label' => $s['label'], 'table_name' => $s['table_name'],
            'category' => 'custom', 'computed' => false,
            'description' => "Source personnalisée · table SQL {$s['table_name']}",
            'columns' => $s['columns'], 'nb_rows' => $nb, 'periods' => mois_source_libre($s),
            'period_col' => $s['period_col'], 'last_import' => iso($s['updated_at'])];
    }
    return $r;
}

/** @return array{0:int,1:array} nombre total, lignes de la page */
function lire_source_libre(array $s, ?string $mois, ?int $dept, int $page, int $taille): array
{
    $where = '1 = 1';
    $params = [];
    if ($mois !== null) {
        $where .= ' AND period = ?';
        $params[] = $mois;
    }
    if ($dept !== null) {
        $where .= ' AND departement = ?';
        $params[] = $dept;
    }
    return [(int) valeur("SELECT COUNT(*) FROM `{$s['table_name']}` WHERE $where", $params),
        array_map('lire_json', colonne("SELECT row_data FROM `{$s['table_name']}` WHERE $where ORDER BY id
            LIMIT $taille OFFSET " . ($page - 1) * $taille, $params))];
}
